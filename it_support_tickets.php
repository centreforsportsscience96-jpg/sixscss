<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$effective_role = rbac_session_effective_role();
if ($effective_role !== 'IT Support' && $effective_role !== 'Super Admin' && !rbac_is_super_user_super_admin_view() && !rbac_is_super_user_it_support_view()) {
    header('Location: login.html');
    exit;
}

// Database connection
$servername = 'localhost';
$db_user = 'ilitmysport_admin';
$db_pass = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $db_user, $db_pass, $dbname);
if ($conn->connect_error) {
    die('Database Connection Failed.');
}

$conn->query("CREATE TABLE IF NOT EXISTS it_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    user_role VARCHAR(100) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    reason TEXT NOT NULL,
    status ENUM('Pending', 'Completed') DEFAULT 'Pending',
    resolution_remarks TEXT NULL,
    resolved_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_it_tickets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_status (status),
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$ticketHasRemarks = $conn->query("SHOW COLUMNS FROM it_tickets LIKE 'resolution_remarks'");
if (!$ticketHasRemarks || $ticketHasRemarks->num_rows === 0) {
    $conn->query("ALTER TABLE it_tickets ADD COLUMN resolution_remarks TEXT NULL AFTER status");
}
$ticketHasResolvedAt = $conn->query("SHOW COLUMNS FROM it_tickets LIKE 'resolved_at'");
if (!$ticketHasResolvedAt || $ticketHasResolvedAt->num_rows === 0) {
    $conn->query("ALTER TABLE it_tickets ADD COLUMN resolved_at DATETIME NULL AFTER resolution_remarks");
}

// Handle AJAX Completion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'complete_ticket') {
    header('Content-Type: application/json');
    $ticket_id = (int)($_POST['ticket_id'] ?? 0);
    $remarks = trim((string)($_POST['remarks'] ?? ''));
    $actor_user_id = (int)($_SESSION['user_id'] ?? 0);
    if ($ticket_id > 0) {
        if ($remarks === '') {
            echo json_encode(['success' => false, 'error' => 'Remarks are required.']);
            exit;
        }
        $recipient_user_id = 0;
        $ticket_subject = '';
        $lookup = $conn->prepare("SELECT user_id, subject FROM it_tickets WHERE id = ? LIMIT 1");
        if ($lookup) {
            $lookup->bind_param("i", $ticket_id);
            if ($lookup->execute()) {
                $lookup->bind_result($lookup_user_id, $lookup_subject);
                if ($lookup->fetch()) {
                    $recipient_user_id = (int)($lookup_user_id ?? 0);
                    $ticket_subject = trim((string)($lookup_subject ?? ''));
                }
            }
            $lookup->close();
        }

        $stmt = $conn->prepare("UPDATE it_tickets SET status = 'Completed', resolution_remarks = ?, resolved_at = NOW() WHERE id = ?");
        if (!$stmt) {
            echo json_encode(['success' => false, 'error' => 'Unable to update ticket right now.']);
            exit;
        }
        $stmt->bind_param("si", $remarks, $ticket_id);
        if ($stmt->execute()) {
            if ($recipient_user_id > 0 && $actor_user_id > 0) {
                $conn->query("CREATE TABLE IF NOT EXISTS system_messages (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    sender_user_id INT NOT NULL,
                    recipient_type ENUM('all', 'role', 'department', 'user') NOT NULL,
                    recipient_id VARCHAR(80) NOT NULL,
                    subject VARCHAR(255) NOT NULL,
                    body TEXT NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY idx_recipient (recipient_type, recipient_id),
                    KEY idx_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                $notice_subject = 'IT Ticket Resolved';
                if ($ticket_subject !== '') {
                    $notice_subject .= ': ' . $ticket_subject;
                }
                $notice_body = "Your ticket has been marked as completed by IT Support.\n\nRemarks:\n" . $remarks;
                $recipient_as_string = (string)$recipient_user_id;

                $msgStmt = $conn->prepare("INSERT INTO system_messages (sender_user_id, recipient_type, recipient_id, subject, body) VALUES (?, 'user', ?, ?, ?)");
                if ($msgStmt) {
                    $msgStmt->bind_param("isss", $actor_user_id, $recipient_as_string, $notice_subject, $notice_body);
                    $msgStmt->execute();
                    $msgStmt->close();
                }
            }
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Database error.']);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid ticket ID.']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'ticket_poll') {
    header('Content-Type: application/json');

    $pending_count = 0;
    $latest_pending_id = 0;
    $latest_subject = '';
    $latest_raised_by = '';

    $countRes = $conn->query("SELECT COUNT(*) AS c FROM it_tickets WHERE status = 'Pending'");
    if ($countRes && ($countRow = $countRes->fetch_assoc())) {
        $pending_count = (int)($countRow['c'] ?? 0);
    }

    $latestSql = "
        SELECT t.id, t.subject, COALESCE(u.full_name, u.username, 'User') AS raised_by
        FROM it_tickets t
        LEFT JOIN users u ON u.id = t.user_id
        WHERE t.status = 'Pending'
        ORDER BY t.created_at DESC, t.id DESC
        LIMIT 1
    ";
    $latestRes = $conn->query($latestSql);
    if ($latestRes && ($latestRow = $latestRes->fetch_assoc())) {
        $latest_pending_id = (int)($latestRow['id'] ?? 0);
        $latest_subject = trim((string)($latestRow['subject'] ?? ''));
        $latest_raised_by = trim((string)($latestRow['raised_by'] ?? 'User'));
    }

    echo json_encode([
        'ok' => true,
        'pending_count' => $pending_count,
        'latest_pending_id' => $latest_pending_id,
        'latest_subject' => $latest_subject,
        'latest_raised_by' => $latest_raised_by,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'ticket_live') {
    header('Content-Type: application/json');

    $liveTickets = [];
    $liveSql = "
        SELECT t.*, COALESCE(u.full_name, u.username) AS display_name, u.username
        FROM it_tickets t
        JOIN users u ON t.user_id = u.id
        ORDER BY CASE WHEN t.status = 'Pending' THEN 0 ELSE 1 END, t.created_at DESC
        LIMIT 300
    ";
    $liveRes = $conn->query($liveSql);
    if ($liveRes) {
        while ($row = $liveRes->fetch_assoc()) {
            $liveTickets[] = [
                'id' => (int)($row['id'] ?? 0),
                'raised_by' => (string)($row['display_name'] ?? ''),
                'user_role' => (string)($row['user_role'] ?? ''),
                'subject' => (string)($row['subject'] ?? ''),
                'reason' => (string)($row['reason'] ?? ''),
                'resolution_remarks' => (string)($row['resolution_remarks'] ?? ''),
                'status' => (string)($row['status'] ?? ''),
                'created_at' => (string)($row['created_at'] ?? ''),
            ];
        }
    }

    $pending_count_live = 0;
    foreach ($liveTickets as $lt) {
        if (($lt['status'] ?? '') === 'Pending') {
            $pending_count_live++;
        }
    }

    echo json_encode([
        'ok' => true,
        'pending_count' => $pending_count_live,
        'tickets' => $liveTickets,
    ]);
    exit;
}

$it_nav_active = 'it_tickets';
$it_on_dashboard = false;

// Fetch all tickets with user names
$tickets = [];
$res = $conn->query("
    SELECT t.*, u.full_name, u.username 
    FROM it_tickets t 
    JOIN users u ON t.user_id = u.id 
    ORDER BY CASE WHEN t.status = 'Pending' THEN 0 ELSE 1 END, t.created_at DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $tickets[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Tickets | IT Support</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Outfit', sans-serif; background: #f4f7fb; }
        .card { background: white; border-radius: 20px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
    </style>
</head>
<body class="text-slate-800 antialiased flex h-screen overflow-hidden">
    
    <?php require 'includes/it_sidebar.php'; ?>

    <main class="flex-1 overflow-y-auto custom-scrollbar p-6 lg:p-10">
        <div class="max-w-7xl mx-auto">
            <!-- Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-6 mb-10">
                <div>
                    <h1 class="text-3xl font-black text-slate-800 tracking-tight">IT Support Tickets</h1>
                    <p class="text-sm font-bold text-slate-400 uppercase tracking-widest mt-1">Manage and resolve user technical issues</p>
                </div>
            </div>

            <!-- Tickets Table -->
            <div class="card overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <h2 class="font-bold text-slate-700">All Raised Tickets</h2>
                    <div class="flex gap-2">
                        <span id="pending-count-badge" class="px-3 py-1 bg-amber-100 text-amber-700 text-[10px] font-bold uppercase rounded-full">Pending: <?php 
                            echo count(array_filter($tickets, function($t) { return $t['status'] === 'Pending'; })); 
                        ?></span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500 text-[10px] font-bold uppercase tracking-widest border-b border-slate-100">
                                <th class="px-6 py-4">Raised By</th>
                                <th class="px-6 py-4">Subject</th>
                                <th class="px-6 py-4">Description</th>
                                <th class="px-6 py-4">Remarks</th>
                                <th class="px-6 py-4">Date</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody id="it-ticket-tbody" class="divide-y divide-slate-100">
                            <?php foreach ($tickets as $t): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="px-6 py-5">
                                    <div class="text-sm font-bold text-slate-800"><?php echo htmlspecialchars($t['full_name'] ?: $t['username']); ?></div>
                                    <div class="text-[10px] font-bold text-blue-500 uppercase"><?php echo htmlspecialchars($t['user_role']); ?></div>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="text-sm font-semibold text-slate-700"><?php echo htmlspecialchars($t['subject']); ?></div>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="text-xs text-slate-500 max-w-sm"><?php echo nl2br(htmlspecialchars($t['reason'])); ?></div>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="text-xs text-slate-500 max-w-sm"><?php echo !empty($t['resolution_remarks']) ? nl2br(htmlspecialchars((string) $t['resolution_remarks'])) : '<span class="text-slate-300">—</span>'; ?></div>
                                </td>
                                <td class="px-6 py-5 text-xs text-slate-400">
                                    <?php echo date('d M Y', strtotime($t['created_at'])); ?><br>
                                    <?php echo date('h:i A', strtotime($t['created_at'])); ?>
                                </td>
                                <td class="px-6 py-5">
                                    <?php if ($t['status'] === 'Completed'): ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-emerald-50 text-emerald-600 text-[10px] font-bold uppercase rounded-lg border border-emerald-100">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Completed
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-amber-50 text-amber-600 text-[10px] font-bold uppercase rounded-lg border border-amber-100">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                            Pending
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-5 text-right">
                                    <?php if ($t['status'] === 'Pending'): ?>
                                    <button onclick="openCompleteModal(<?php echo $t['id']; ?>)" class="px-4 py-2 bg-blue-600 text-white text-[10px] font-bold uppercase rounded-xl hover:bg-blue-700 shadow-lg shadow-blue-500/20 transition-all">Mark Complete</button>
                                    <?php else: ?>
                                    <span class="text-[10px] font-bold text-slate-400 italic">Resolved</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($tickets)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-slate-400 text-sm italic">No tickets found in the system.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <div id="complete-modal" class="hidden fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[100] flex items-center justify-center p-4">
        <div class="bg-white rounded-[28px] w-full max-w-lg shadow-2xl overflow-hidden">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                <div>
                    <h3 class="font-black text-xl text-slate-800">Complete Ticket</h3>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-1">Add remarks for the requester</p>
                </div>
                <button type="button" id="complete-modal-close" class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-slate-200 text-slate-400 transition-colors">&times;</button>
            </div>

            <form id="complete-ticket-form" class="p-6 space-y-5">
                <input type="hidden" id="complete-ticket-id" value="">
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Completion Remarks</label>
                    <textarea id="complete-remarks" rows="4" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-sm focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all resize-none" placeholder="Write a clear update for the requester..."></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" id="complete-cancel" class="px-4 py-2 bg-slate-100 text-slate-600 text-xs font-bold uppercase rounded-xl hover:bg-slate-200 transition-all">Cancel</button>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-xs font-bold uppercase rounded-xl hover:bg-blue-700 shadow-lg shadow-blue-500/20 transition-all">Mark Complete</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            if (!('Notification' in window)) return;

            let seeded = false;
            let lastSeenPendingId = 0;

            function notifyNewTicket(subject, raisedBy) {
                if (Notification.permission !== 'granted') return;
                const title = 'New IT Ticket Received';
                const bodyParts = [];
                if (subject) bodyParts.push('Subject: ' + subject);
                if (raisedBy) bodyParts.push('Raised by: ' + raisedBy);
                const body = bodyParts.length ? bodyParts.join(' | ') : 'A new pending ticket has arrived.';
                try {
                    new Notification(title, { body: body });
                } catch (e) {}
            }

            function pollTickets() {
                fetch('it_support_tickets.php?action=ticket_poll', { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data || !data.ok) return;

                        const latestId = parseInt(data.latest_pending_id || 0, 10) || 0;
                        if (!seeded) {
                            lastSeenPendingId = latestId;
                            seeded = true;
                            return;
                        }

                        if (latestId > lastSeenPendingId) {
                            lastSeenPendingId = latestId;
                            notifyNewTicket(data.latest_subject || '', data.latest_raised_by || '');
                        }
                    })
                    .catch(function () {});
            }

            if (Notification.permission === 'default') {
                Notification.requestPermission().then(function () {
                    pollTickets();
                });
            } else {
                pollTickets();
            }

            setInterval(pollTickets, 30000);
        })();

        const pendingCountBadge = document.getElementById('pending-count-badge');
        const itTicketTbody = document.getElementById('it-ticket-tbody');
        let liveSeeded = false;
        let seenTicketIds = {};

        function escapeHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function formatDateParts(value) {
            const date = new Date(value.replace(' ', 'T'));
            if (isNaN(date.getTime())) {
                return { d: '-', t: '-' };
            }
            const d = date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
            const t = date.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
            return { d: d, t: t };
        }

        function nl2brSafe(value) {
            return escapeHtml(value).replace(/\n/g, '<br>');
        }

        function renderTicketRows(tickets) {
            if (!Array.isArray(tickets) || tickets.length === 0) {
                itTicketTbody.innerHTML = '<tr><td colspan="7" class="px-6 py-12 text-center text-slate-400 text-sm italic">No tickets found in the system.</td></tr>';
                return;
            }

            const rowsHtml = tickets.map(function(t) {
                const status = (t.status || '').trim();
                const isPending = status === 'Pending';
                const dt = formatDateParts(String(t.created_at || ''));
                const remarksHtml = t.resolution_remarks ? nl2brSafe(t.resolution_remarks) : '<span class="text-slate-300">—</span>';
                const statusHtml = isPending
                    ? '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-amber-50 text-amber-600 text-[10px] font-bold uppercase rounded-lg border border-amber-100"><span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>Pending</span>'
                    : '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-emerald-50 text-emerald-600 text-[10px] font-bold uppercase rounded-lg border border-emerald-100"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Completed</span>';
                const actionHtml = isPending
                    ? '<button onclick="openCompleteModal(' + Number(t.id || 0) + ')" class="px-4 py-2 bg-blue-600 text-white text-[10px] font-bold uppercase rounded-xl hover:bg-blue-700 shadow-lg shadow-blue-500/20 transition-all">Mark Complete</button>'
                    : '<span class="text-[10px] font-bold text-slate-400 italic">Resolved</span>';

                return '' +
                    '<tr class="hover:bg-slate-50/50 transition-colors">' +
                        '<td class="px-6 py-5">' +
                            '<div class="text-sm font-bold text-slate-800">' + escapeHtml(t.raised_by || '') + '</div>' +
                            '<div class="text-[10px] font-bold text-blue-500 uppercase">' + escapeHtml(t.user_role || '') + '</div>' +
                        '</td>' +
                        '<td class="px-6 py-5"><div class="text-sm font-semibold text-slate-700">' + escapeHtml(t.subject || '') + '</div></td>' +
                        '<td class="px-6 py-5"><div class="text-xs text-slate-500 max-w-sm">' + nl2brSafe(t.reason || '') + '</div></td>' +
                        '<td class="px-6 py-5"><div class="text-xs text-slate-500 max-w-sm">' + remarksHtml + '</div></td>' +
                        '<td class="px-6 py-5 text-xs text-slate-400">' + escapeHtml(dt.d) + '<br>' + escapeHtml(dt.t) + '</td>' +
                        '<td class="px-6 py-5">' + statusHtml + '</td>' +
                        '<td class="px-6 py-5 text-right">' + actionHtml + '</td>' +
                    '</tr>';
            }).join('');

            itTicketTbody.innerHTML = rowsHtml;
        }

        function showNewTicketDesktopNotification(ticket) {
            if (!('Notification' in window) || Notification.permission !== 'granted') return;
            const subject = ticket && ticket.subject ? String(ticket.subject) : '';
            const raisedBy = ticket && ticket.raised_by ? String(ticket.raised_by) : '';
            const bodyParts = [];
            if (subject) bodyParts.push('Subject: ' + subject);
            if (raisedBy) bodyParts.push('Raised by: ' + raisedBy);
            const body = bodyParts.length ? bodyParts.join(' | ') : 'A new ticket has been received.';
            try {
                new Notification('New IT Ticket Received', { body: body });
            } catch (e) {}
        }

        function pollLiveTickets() {
            fetch('it_support_tickets.php?action=ticket_live', { credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data || !data.ok || !Array.isArray(data.tickets)) return;

                    const pendingCount = Number(data.pending_count || 0);
                    pendingCountBadge.textContent = 'Pending: ' + pendingCount;
                    renderTicketRows(data.tickets);

                    if (!liveSeeded) {
                        data.tickets.forEach(function(t) {
                            const tid = Number(t.id || 0);
                            if (tid > 0) {
                                seenTicketIds[String(tid)] = true;
                            }
                        });
                        liveSeeded = true;
                        return;
                    }

                    data.tickets.forEach(function(t) {
                        const tid = Number(t.id || 0);
                        if (tid <= 0) return;
                        const key = String(tid);
                        if (seenTicketIds[key]) return;
                        seenTicketIds[key] = true;
                        if ((t.status || '') === 'Pending') {
                            showNewTicketDesktopNotification(t);
                        }
                    });
                })
                .catch(function() {});
        }

        pollLiveTickets();
        setInterval(pollLiveTickets, 5000);

        const completeModal = document.getElementById('complete-modal');
        const completeModalClose = document.getElementById('complete-modal-close');
        const completeCancel = document.getElementById('complete-cancel');
        const completeForm = document.getElementById('complete-ticket-form');
        const completeTicketId = document.getElementById('complete-ticket-id');
        const completeRemarks = document.getElementById('complete-remarks');

        function openCompleteModal(id) {
            completeTicketId.value = id;
            completeRemarks.value = '';
            completeModal.classList.remove('hidden');
            setTimeout(function() { completeRemarks.focus(); }, 30);
        }

        function closeCompleteModal() {
            completeModal.classList.add('hidden');
            completeTicketId.value = '';
            completeRemarks.value = '';
        }

        completeModalClose.addEventListener('click', closeCompleteModal);
        completeCancel.addEventListener('click', closeCompleteModal);
        completeModal.addEventListener('click', function(e) {
            if (e.target === completeModal) {
                closeCompleteModal();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !completeModal.classList.contains('hidden')) {
                closeCompleteModal();
            }
        });

        completeForm.addEventListener('submit', function(e) {
            e.preventDefault();

            const id = parseInt(completeTicketId.value, 10);
            const cleanRemarks = completeRemarks.value.trim();

            if (!id) {
                alert('Invalid ticket ID.');
                return;
            }
            if (!cleanRemarks) {
                alert('Remarks are required to complete the ticket.');
                completeRemarks.focus();
                return;
            }
            if (!confirm('Mark this ticket as completed?')) return;

            const formData = new FormData();
            formData.append('action', 'complete_ticket');
            formData.append('ticket_id', id);
            formData.append('remarks', cleanRemarks);
            
            fetch('it_support_tickets.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    closeCompleteModal();
                    location.reload();
                } else {
                    alert('Error: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(err => {
                console.error(err);
                alert('An error occurred.');
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>

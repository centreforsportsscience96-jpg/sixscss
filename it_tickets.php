<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$effective_role = rbac_session_effective_role();
$user_id = (int)$_SESSION['user_id'];

// Database connection
$servername = 'localhost';
$db_user = 'ilitmysport_admin';
$db_pass = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $db_user, $db_pass, $dbname);
if ($conn->connect_error) {
    die('Database Connection Failed.');
}

// Create table if not exists (just in case)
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

// Handle AJAX submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'raise_ticket') {
    $subject = trim((string)($_POST['subject'] ?? ''));
    $reason = trim((string)($_POST['reason'] ?? ''));
    
    if ($subject === '' || $reason === '') {
        echo json_encode(['success' => false, 'error' => 'Please fill all fields.']);
        exit;
    }
    
    $stmt = $conn->prepare("INSERT INTO it_tickets (user_id, user_role, subject, reason) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $user_id, $effective_role, $subject, $reason);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to raise ticket.']);
    }
    $stmt->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'ticket_live') {
    header('Content-Type: application/json');

    $liveTickets = [];
    $liveRes = $conn->query("SELECT id, subject, reason, status, resolution_remarks, created_at FROM it_tickets WHERE user_id = $user_id ORDER BY created_at DESC LIMIT 300");
    if ($liveRes) {
        while ($row = $liveRes->fetch_assoc()) {
            $liveTickets[] = [
                'id' => (int)($row['id'] ?? 0),
                'subject' => (string)($row['subject'] ?? ''),
                'reason' => (string)($row['reason'] ?? ''),
                'status' => (string)($row['status'] ?? ''),
                'resolution_remarks' => (string)($row['resolution_remarks'] ?? ''),
                'created_at' => (string)($row['created_at'] ?? ''),
            ];
        }
    }

    echo json_encode([
        'ok' => true,
        'tickets' => $liveTickets,
    ]);
    exit;
}

// Determine which sidebar to use
$sidebar_file = 'includes/admin_sidebar.php'; // Default
if ($effective_role === 'Director') {
    $sidebar_file = 'includes/director_sidebar.php';
} elseif ($effective_role === 'Super Admin') {
    $sidebar_file = 'includes/super_admin_sidebar.php';
} elseif (rbac_user_is_specialist_equivalent($effective_role)) {
    $sidebar_file = 'includes/specialist_sidebar.php';
}

$nav_active = 'it_tickets';

// Fetch tickets for this user
$tickets = [];
$res = $conn->query("SELECT * FROM it_tickets WHERE user_id = $user_id ORDER BY created_at DESC");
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
    <title>IT Tickets | Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Outfit', sans-serif; background: #f8fafc; }
        .card { background: rgba(255, 255, 255, 0.8); backdrop-filter: blur(12px); border: 1px solid rgba(255, 255, 255, 0.5); border-radius: 24px; }
        .btn-blue { background: linear-gradient(135deg, #005af5 0%, #0035b8 100%); color: white; transition: all 0.3s ease; }
        .btn-blue:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0, 90, 245, 0.25); }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden">
    
    <?php require $sidebar_file; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <!-- Header -->
        <header class="h-[100px] min-h-[100px] bg-white/90 backdrop-blur-2xl shadow-sm border-b border-white/50 z-10 relative px-6 flex justify-between items-center shrink-0">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" class="md:hidden mr-2 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">IT Support Tickets</h1>
                        <?php if (!empty($specialist_display_dept_name)): ?>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-50 text-blue-600 border border-blue-100">
                                🏢 <?php echo htmlspecialchars($specialist_display_dept_name); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Report technical issues directly to IT</p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <button onclick="document.getElementById('ticket-modal').classList.remove('hidden')" class="bg-blue-600 hover:bg-blue-500 text-white px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-wider shadow-lg shadow-blue-500/20 transition-all flex items-center gap-2">
                    <span>🎫</span> Raise Ticket
                </button>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar relative">
            <!-- Background Decorations -->
            <div class="fixed top-0 right-0 w-96 h-96 bg-blue-50/50 rounded-full blur-3xl -z-10 -mr-48 -mt-48 pointer-events-none"></div>
            <div class="fixed bottom-0 left-0 w-96 h-96 bg-purple-50/50 rounded-full blur-3xl -z-10 -ml-48 -mb-48 pointer-events-none"></div>

            <div class="max-w-6xl mx-auto">

            <!-- Tickets List -->
            <div class="card p-6 lg:p-8">
                <div class="flex items-center gap-3 mb-8">
                    <div class="w-2 h-8 bg-blue-500 rounded-full"></div>
                    <h2 class="text-xl font-bold text-slate-800">Your Ticket History</h2>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500 text-[11px] font-bold uppercase tracking-wider border-y border-slate-100">
                                <th class="px-6 py-4">Date</th>
                                <th class="px-6 py-4">Subject</th>
                                <th class="px-6 py-4">Reason</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4">IT Remarks</th>
                            </tr>
                        </thead>
                        <tbody id="requester-ticket-tbody" class="divide-y divide-slate-100">
                            <?php foreach ($tickets as $t): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="px-6 py-5 text-sm text-slate-500"><?php echo date('d M Y, h:i A', strtotime($t['created_at'])); ?></td>
                                <td class="px-6 py-5">
                                    <div class="text-sm font-bold text-slate-800"><?php echo htmlspecialchars($t['subject']); ?></div>
                                </td>
                                <td class="px-6 py-5">
                                    <p class="text-sm text-slate-600 max-w-md"><?php echo nl2br(htmlspecialchars($t['reason'])); ?></p>
                                </td>
                                <td class="px-6 py-5">
                                    <?php if ($t['status'] === 'Completed'): ?>
                                        <span class="px-3 py-1 bg-emerald-50 text-emerald-600 text-[10px] font-black uppercase rounded-full border border-emerald-100">Completed</span>
                                    <?php else: ?>
                                        <span class="px-3 py-1 bg-amber-50 text-amber-600 text-[10px] font-black uppercase rounded-full border border-amber-100">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-5">
                                    <p class="text-sm text-slate-600 max-w-md"><?php echo !empty($t['resolution_remarks']) ? nl2br(htmlspecialchars((string) $t['resolution_remarks'])) : '<span class="text-slate-300">—</span>'; ?></p>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($tickets)): ?>
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-slate-400 text-sm italic">No tickets raised yet.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    </main>

    <!-- Raise Ticket Modal -->
    <div id="ticket-modal" class="hidden fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[100] flex items-center justify-center p-4">
        <div class="bg-white rounded-[32px] w-full max-w-lg shadow-2xl overflow-hidden animate-in fade-in zoom-in duration-200">
            <div class="p-8 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                <div>
                    <h3 class="font-black text-xl text-slate-800">Raise IT Ticket</h3>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-1">Provide details of the technical issue</p>
                </div>
                <button onclick="document.getElementById('ticket-modal').classList.add('hidden')" class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-slate-200 text-slate-400 transition-colors">&times;</button>
            </div>
            
            <form id="ticket-form" class="p-8 space-y-6">
                <input type="hidden" name="action" value="raise_ticket">
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Issue Subject</label>
                    <input required type="text" name="subject" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-4 text-sm focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all" placeholder="e.g. Login issue, Page error">
                </div>
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Detailed Reason</label>
                    <textarea required name="reason" rows="4" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-4 text-sm focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all resize-none" placeholder="Explain the problem in detail..."></textarea>
                </div>
                
                <div class="pt-4">
                    <button type="submit" class="w-full btn-blue py-5 rounded-2xl font-black text-sm uppercase tracking-widest shadow-xl shadow-blue-500/30">Send Ticket</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const requesterTicketTbody = document.getElementById('requester-ticket-tbody');
        let liveSeeded = false;
        const ticketState = {};

        function esc(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function nl2brSafe(str) {
            return esc(str).replace(/\n/g, '<br>');
        }

        function formatTicketDate(value) {
            const d = new Date(String(value || '').replace(' ', 'T'));
            if (isNaN(d.getTime())) return '-';
            const datePart = d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
            const timePart = d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
            return datePart + ', ' + timePart;
        }

        function renderRequesterTickets(tickets) {
            if (!Array.isArray(tickets) || tickets.length === 0) {
                requesterTicketTbody.innerHTML = '<tr><td colspan="5" class="px-6 py-10 text-center text-slate-400 text-sm italic">No tickets raised yet.</td></tr>';
                return;
            }

            const html = tickets.map(function(t) {
                const isCompleted = String(t.status || '') === 'Completed';
                const statusHtml = isCompleted
                    ? '<span class="px-3 py-1 bg-emerald-50 text-emerald-600 text-[10px] font-black uppercase rounded-full border border-emerald-100">Completed</span>'
                    : '<span class="px-3 py-1 bg-amber-50 text-amber-600 text-[10px] font-black uppercase rounded-full border border-amber-100">Pending</span>';
                const remarksHtml = t.resolution_remarks ? nl2brSafe(t.resolution_remarks) : '<span class="text-slate-300">—</span>';

                return '' +
                    '<tr class="hover:bg-slate-50/50 transition-colors">' +
                        '<td class="px-6 py-5 text-sm text-slate-500">' + esc(formatTicketDate(t.created_at)) + '</td>' +
                        '<td class="px-6 py-5"><div class="text-sm font-bold text-slate-800">' + esc(t.subject || '') + '</div></td>' +
                        '<td class="px-6 py-5"><p class="text-sm text-slate-600 max-w-md">' + nl2brSafe(t.reason || '') + '</p></td>' +
                        '<td class="px-6 py-5">' + statusHtml + '</td>' +
                        '<td class="px-6 py-5"><p class="text-sm text-slate-600 max-w-md">' + remarksHtml + '</p></td>' +
                    '</tr>';
            }).join('');

            requesterTicketTbody.innerHTML = html;
        }

        function showCompletionDesktopNotice(ticket) {
            if (!('Notification' in window) || Notification.permission !== 'granted') return;
            const title = 'IT Ticket Completed';
            const subject = ticket && ticket.subject ? String(ticket.subject) : '';
            const remarks = ticket && ticket.resolution_remarks ? String(ticket.resolution_remarks) : '';
            const body = (subject ? ('Subject: ' + subject + '\n') : '') + (remarks ? ('Remarks: ' + remarks) : 'Your ticket has been resolved.');
            try {
                new Notification(title, { body: body });
            } catch (e) {}
        }

        function pollRequesterTicketsLive() {
            fetch('it_tickets.php?action=ticket_live', { credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data || !data.ok || !Array.isArray(data.tickets)) return;

                    renderRequesterTickets(data.tickets);

                    if (!liveSeeded) {
                        data.tickets.forEach(function(t) {
                            const key = String(Number(t.id || 0));
                            if (key !== '0') {
                                ticketState[key] = {
                                    status: String(t.status || ''),
                                    remarks: String(t.resolution_remarks || '')
                                };
                            }
                        });
                        liveSeeded = true;
                        return;
                    }

                    data.tickets.forEach(function(t) {
                        const id = Number(t.id || 0);
                        if (!id) return;
                        const key = String(id);
                        const nowStatus = String(t.status || '');
                        const nowRemarks = String(t.resolution_remarks || '');
                        const prev = ticketState[key] || null;

                        if (prev && prev.status !== 'Completed' && nowStatus === 'Completed') {
                            showCompletionDesktopNotice(t);
                        }

                        ticketState[key] = { status: nowStatus, remarks: nowRemarks };
                    });
                })
                .catch(function() {});
        }

        (function () {
            if (!('Notification' in window)) return;

            var seenNotificationIds = {};
            var seeded = false;

            function rememberCurrentUnread(list) {
                if (!Array.isArray(list)) return;
                list.forEach(function (msg) {
                    if (!msg || typeof msg.id === 'undefined') return;
                    if (msg.read_at) return;
                    seenNotificationIds[String(msg.id)] = true;
                });
            }

            function showDesktopNotice(msg) {
                if (!msg) return;
                var title = (msg.subject && String(msg.subject).trim() !== '') ? String(msg.subject) : 'New Notification';
                var body = (msg.body && String(msg.body).trim() !== '') ? String(msg.body) : 'You have an update.';
                try {
                    new Notification(title, { body: body });
                } catch (e) {}
            }

            function fetchAndNotify() {
                fetch('api_get_notifications.php', { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data || !data.ok || !Array.isArray(data.messages)) return;

                        if (!seeded) {
                            rememberCurrentUnread(data.messages);
                            seeded = true;
                            return;
                        }

                        data.messages.forEach(function (msg) {
                            if (!msg || typeof msg.id === 'undefined') return;
                            var key = String(msg.id);
                            var unread = !msg.read_at;
                            if (!unread) {
                                seenNotificationIds[key] = true;
                                return;
                            }
                            if (seenNotificationIds[key]) return;

                            seenNotificationIds[key] = true;
                            if (Notification.permission === 'granted') {
                                showDesktopNotice(msg);
                            }
                        });
                    })
                    .catch(function () {});
            }

            if (Notification.permission === 'default') {
                Notification.requestPermission().then(function () {
                    fetchAndNotify();
                });
            } else {
                fetchAndNotify();
            }

            setInterval(fetchAndNotify, 5000);
        })();

        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission().catch(function () {});
        }

        pollRequesterTicketsLive();
        setInterval(pollRequesterTicketsLive, 3000);

        document.getElementById('ticket-form').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            
            fetch('it_tickets.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    alert('Ticket raised successfully!');
                    location.reload();
                } else {
                    alert('Error: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(err => {
                console.error(err);
                alert('An error occurred. Please try again.');
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>

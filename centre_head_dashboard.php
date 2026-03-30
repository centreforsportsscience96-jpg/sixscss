<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_has_centre_head_dashboard()) {
    header('Location: login.html');
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';

$servername = 'localhost';
$username = 'ilitmysport_admin';
$password = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die('Database Connection Failed.');
}
$conn->set_charset('utf8mb4');

$conn->query("CREATE TABLE IF NOT EXISTS leave_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    reason TEXT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_leave_user (user_id),
    KEY idx_leave_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$conn->query("CREATE TABLE IF NOT EXISTS promotions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_by INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    target_audience VARCHAR(200) NULL,
    status ENUM('Draft', 'Pending Management Approval', 'Approved', 'Rejected') NOT NULL DEFAULT 'Draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_promo_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$conn->query("CREATE TABLE IF NOT EXISTS transfer_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id INT NOT NULL,
    from_specialist_id INT NOT NULL,
    to_specialist_id INT NOT NULL,
    reason TEXT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    approved_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_tr_patient (patient_id),
    KEY idx_tr_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$conn->query("CREATE TABLE IF NOT EXISTS cross_department_meetings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_by INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    meeting_at DATETIME NOT NULL,
    location VARCHAR(200) NULL,
    notes TEXT NULL,
    departments_csv VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cdm_time (meeting_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

require_once __DIR__ . '/billing_calculator.php';
ensure_billing_schema($conn);

$since = date('Y-m-d', strtotime('-30 days'));

$dept_labels = [
    'Physiotherapy' => ['Physio', 'physio', 'Physiotherapy'],
    'Biomechanics' => ['Biomechanics', 'biomech'],
    'Strength & Conditioning' => ['Strength', 'Conditioning', 'S&C', 'SnC'],
    'Psychology' => ['Psychology', 'psych'],
    'Nutrition' => ['Nutrition'],
];

$dept_sessions = array_fill_keys(array_keys($dept_labels), 0);
$has_appt_dept = $conn->query("SHOW COLUMNS FROM appointments LIKE 'department_id'")->num_rows > 0;
if ($has_appt_dept) {
    $ap = $conn->query(
        "SELECT d.id, d.name FROM departments d"
    );
    $dept_id_to_bucket = [];
    if ($ap) {
        while ($row = $ap->fetch_assoc()) {
            $nm = strtolower((string) ($row['name'] ?? ''));
            foreach ($dept_labels as $bucket => $needles) {
                foreach ($needles as $n) {
                    if ($nm !== '' && stripos($nm, strtolower($n)) !== false) {
                        $dept_id_to_bucket[(int) $row['id']] = $bucket;
                        break 2;
                    }
                }
            }
        }
    }
    $cnt = $conn->query(
        "SELECT department_id, COUNT(*) AS c FROM appointments
         WHERE department_id IS NOT NULL AND department_id > 0
         AND start_time >= '" . $conn->real_escape_string($since) . " 00:00:00'
         AND LOWER(TRIM(status)) NOT IN ('cancelled')
         GROUP BY department_id"
    );
    if ($cnt) {
        while ($row = $cnt->fetch_assoc()) {
            $did = (int) ($row['department_id'] ?? 0);
            $c = (int) ($row['c'] ?? 0);
            if (isset($dept_id_to_bucket[$did])) {
                $dept_sessions[$dept_id_to_bucket[$did]] += $c;
            }
        }
    }
}

$revenue_total = 0.0;
$inv = $conn->query(
    "SELECT COALESCE(SUM(total_amount),0) AS t FROM invoices WHERE created_at >= '" . $conn->real_escape_string($since) . " 00:00:00'"
);
if ($inv && ($r = $inv->fetch_assoc())) {
    $revenue_total = (float) ($r['t'] ?? 0);
}

$pending_leaves = [];
$pl = $conn->query(
    "SELECT l.*, COALESCE(u.full_name, u.username) AS staff_name, u.username AS staff_email
     FROM leave_requests l
     INNER JOIN users u ON u.id = l.user_id
     WHERE l.status = 'Pending'
     ORDER BY l.created_at DESC
     LIMIT 50"
);
if ($pl) {
    while ($row = $pl->fetch_assoc()) {
        $pending_leaves[] = $row;
    }
}

$pending_transfers = [];
$pt = $conn->query(
    "SELECT t.*, r.full_name AS patient_name,
            COALESCE(u1.full_name, u1.username) AS from_name,
            COALESCE(u2.full_name, u2.username) AS to_name
     FROM transfer_requests t
     INNER JOIN registrations r ON r.id = t.patient_id
     LEFT JOIN staff sf ON sf.staff_id = t.from_specialist_id
     LEFT JOIN users u1 ON u1.id = sf.user_id
     LEFT JOIN staff st ON st.staff_id = t.to_specialist_id
     LEFT JOIN users u2 ON u2.id = st.user_id
     WHERE t.status = 'Pending'
     ORDER BY t.created_at DESC
     LIMIT 50"
);
if ($pt) {
    while ($row = $pt->fetch_assoc()) {
        $pending_transfers[] = $row;
    }
}

$recent_promotions = [];
$rp = $conn->query(
    "SELECT id, title, status, created_at FROM promotions ORDER BY created_at DESC LIMIT 8"
);
if ($rp) {
    while ($row = $rp->fetch_assoc()) {
        $recent_promotions[] = $row;
    }
}

$meetings_upcoming = [];
$mu = $conn->query(
    "SELECT id, title, meeting_at, location FROM cross_department_meetings
     WHERE meeting_at >= NOW() ORDER BY meeting_at ASC LIMIT 10"
);
if ($mu) {
    while ($row = $mu->fetch_assoc()) {
        $meetings_upcoming[] = $row;
    }
}

$conn->close();

$page_title = 'Centre Head';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> — Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', system-ui, sans-serif; }
    </style>
</head>
<body class="bg-[#0b1120] text-slate-100 min-h-screen antialiased">
    <div class="fixed inset-0 bg-[radial-gradient(ellipse_at_top,_#1e293b_0%,_#0b1120_55%)] pointer-events-none"></div>
    <div class="relative z-10 max-w-7xl mx-auto px-4 py-6 md:py-10">
        <header class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-10 border-b border-slate-700/80 pb-6">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.25em] text-cyan-400/90 mb-1">Operations</p>
                <h1 class="text-2xl md:text-3xl font-black text-white tracking-tight">Centre Head Dashboard</h1>
                <p class="text-slate-400 text-sm mt-1">Cross-department monitoring, approvals, and campaigns (last 30 days for activity metrics).</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="specialist_dashboard.php" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-sm font-semibold border border-slate-600">Specialist workspace</a>
                <a href="admin_staff_attendance_hub.php" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-sm font-bold text-slate-950">Staff attendance registry</a>
                <a href="my_profile.php" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-sm font-semibold border border-slate-600">My profile</a>
            </div>
        </header>

        <section class="mb-10">
            <h2 class="text-sm font-bold uppercase tracking-widest text-slate-500 mb-4">Departmental productivity &amp; revenue</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4">
                <?php foreach ($dept_labels as $label => $_needles): ?>
                <div class="rounded-2xl border border-slate-700/80 bg-slate-900/60 p-4 backdrop-blur-sm">
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-1"><?php echo htmlspecialchars($label); ?></p>
                    <p class="text-3xl font-black text-white"><?php echo (int) ($dept_sessions[$label] ?? 0); ?></p>
                    <p class="text-xs text-slate-500 mt-1">Sessions (30d)</p>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-4 rounded-2xl border border-emerald-500/30 bg-emerald-950/40 px-5 py-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-emerald-400/90">Clinic revenue (30d)</p>
                    <p class="text-2xl font-black text-emerald-300">₹<?php echo number_format($revenue_total, 2); ?></p>
                </div>
                <p class="text-xs text-slate-500 max-w-md">Totals from <code class="text-slate-400">invoices</code>. Department revenue split requires line-level department tags — session counts above are from scheduled appointments by department.</p>
            </div>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-10">
            <section class="rounded-2xl border border-slate-700 bg-slate-900/50 p-5">
                <h2 class="text-lg font-bold text-white mb-4 flex items-center gap-2">Pending approvals</h2>
                <div class="space-y-6">
                    <div>
                        <h3 class="text-sm font-semibold text-cyan-300 mb-2">Leave requests</h3>
                        <?php if (empty($pending_leaves)): ?>
                        <p class="text-slate-500 text-sm">No pending leave requests.</p>
                        <?php else: ?>
                        <ul class="space-y-3 max-h-64 overflow-y-auto pr-1">
                            <?php foreach ($pending_leaves as $L): ?>
                            <li class="rounded-xl border border-slate-700/80 bg-slate-950/50 p-3 text-sm">
                                <div class="font-semibold text-white"><?php echo htmlspecialchars((string) ($L['staff_name'] ?? $L['staff_email'] ?? 'User')); ?></div>
                                <div class="text-slate-400 text-xs mt-1"><?php echo htmlspecialchars((string) ($L['start_date'] ?? '')); ?> → <?php echo htmlspecialchars((string) ($L['end_date'] ?? '')); ?></div>
                                <div class="text-slate-500 mt-1"><?php echo htmlspecialchars((string) ($L['reason'] ?? '')); ?></div>
                                <div class="flex gap-2 mt-2">
                                    <button type="button" class="lv-btn px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-xs font-bold" data-id="<?php echo (int) $L['id']; ?>" data-act="approve">Approve</button>
                                    <button type="button" class="lv-btn px-3 py-1 rounded-lg bg-rose-700 hover:bg-rose-600 text-xs font-bold" data-id="<?php echo (int) $L['id']; ?>" data-act="reject">Reject</button>
                                </div>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-amber-300 mb-2">Patient / session transfers</h3>
                        <?php if (empty($pending_transfers)): ?>
                        <p class="text-slate-500 text-sm">No pending transfer requests.</p>
                        <?php else: ?>
                        <ul class="space-y-3 max-h-64 overflow-y-auto pr-1">
                            <?php foreach ($pending_transfers as $T): ?>
                            <li class="rounded-xl border border-slate-700/80 bg-slate-950/50 p-3 text-sm">
                                <div class="font-semibold text-white"><?php echo htmlspecialchars((string) ($T['patient_name'] ?? 'Patient')); ?></div>
                                <div class="text-slate-400 text-xs mt-1">From: <?php echo htmlspecialchars(trim((string) ($T['from_name'] ?? '')) ?: 'Specialist #' . (int) ($T['from_specialist_id'] ?? 0)); ?> → To: <?php echo htmlspecialchars(trim((string) ($T['to_name'] ?? '')) ?: 'Specialist #' . (int) ($T['to_specialist_id'] ?? 0)); ?></div>
                                <div class="text-slate-500 mt-1"><?php echo htmlspecialchars((string) ($T['reason'] ?? '')); ?></div>
                                <div class="flex gap-2 mt-2">
                                    <button type="button" class="tr-btn px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-xs font-bold" data-id="<?php echo (int) $T['id']; ?>" data-act="approve">Approve</button>
                                    <button type="button" class="tr-btn px-3 py-1 rounded-lg bg-rose-700 hover:bg-rose-600 text-xs font-bold" data-id="<?php echo (int) $T['id']; ?>" data-act="reject">Reject</button>
                                </div>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-700 bg-slate-900/50 p-5">
                <h2 class="text-lg font-bold text-white mb-4">Meeting scheduler</h2>
                <button type="button" id="btnOpenMeeting" class="w-full md:w-auto px-4 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 font-bold text-sm mb-4">Schedule cross-department meeting</button>
                <h3 class="text-xs font-bold uppercase text-slate-500 mb-2">Upcoming</h3>
                <?php if (empty($meetings_upcoming)): ?>
                <p class="text-slate-500 text-sm">No upcoming meetings logged.</p>
                <?php else: ?>
                <ul class="space-y-2 text-sm">
                    <?php foreach ($meetings_upcoming as $m): ?>
                    <li class="flex justify-between gap-2 border-b border-slate-800 pb-2">
                        <span class="text-white font-medium"><?php echo htmlspecialchars($m['title'] ?? ''); ?></span>
                        <span class="text-slate-400 whitespace-nowrap"><?php echo htmlspecialchars((string) ($m['meeting_at'] ?? '')); ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </section>
        </div>

        <section class="rounded-2xl border border-slate-700 bg-slate-900/50 p-5 mb-10">
            <h2 class="text-lg font-bold text-white mb-2">Promotions manager</h2>
            <p class="text-slate-500 text-sm mb-4">Draft a campaign, then submit it for management approval.</p>
            <form id="promoForm" class="grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-500 mb-1">Title</label>
                    <input name="title" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm" placeholder="Campaign title">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-500 mb-1">Description</label>
                    <textarea name="description" rows="3" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm" placeholder="Details"></textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 mb-1">Target audience</label>
                    <input name="target_audience" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm" placeholder="e.g. Athletes, corporate">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full px-4 py-3 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-sm">Submit to management for approval</button>
                </div>
            </form>
            <div id="promoMsg" class="mt-3 text-sm hidden"></div>
            <?php if (!empty($recent_promotions)): ?>
            <h3 class="text-xs font-bold uppercase text-slate-500 mt-6 mb-2">Recent</h3>
            <ul class="text-sm space-y-1">
                <?php foreach ($recent_promotions as $p): ?>
                <li class="text-slate-400"><?php echo htmlspecialchars((string) ($p['title'] ?? '')); ?> — <span class="text-cyan-400"><?php echo htmlspecialchars((string) ($p['status'] ?? '')); ?></span></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>

        <p class="text-center text-slate-600 text-xs pb-8">
            <a href="login.html" class="underline hover:text-slate-400">Logout</a>
        </p>
    </div>

    <div id="meetingModal" class="fixed inset-0 z-50 hidden">
        <div class="absolute inset-0 bg-black/70" id="meetingModalBg"></div>
        <div class="relative max-w-md mx-auto mt-20 rounded-2xl border border-slate-600 bg-slate-900 p-6 shadow-xl">
            <h3 class="text-lg font-bold text-white mb-4">Schedule meeting</h3>
            <form id="meetingForm" class="space-y-3">
                <div>
                    <label class="text-xs text-slate-500">Title</label>
                    <input name="title" required class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="text-xs text-slate-500">Date &amp; time</label>
                    <input name="meeting_at" type="datetime-local" required class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="text-xs text-slate-500">Location</label>
                    <input name="location" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="text-xs text-slate-500">Departments (comma-separated)</label>
                    <input name="departments_csv" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" placeholder="Physio, S&amp;C, Psychology">
                </div>
                <div>
                    <label class="text-xs text-slate-500">Notes</label>
                    <textarea name="notes" rows="2" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" id="meetingCancel" class="px-4 py-2 rounded-lg bg-slate-800 text-sm">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-sm font-bold">Save</button>
                </div>
            </form>
            <p id="meetingMsg" class="mt-2 text-sm hidden"></p>
        </div>
    </div>

    <script>
    (function() {
        function postJson(url, body) {
            return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
                .then(function(r) { return r.json(); });
        }
        document.querySelectorAll('.lv-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = parseInt(btn.getAttribute('data-id'), 10);
                var act = btn.getAttribute('data-act');
                postJson('ajax_handle_leave.php', { leave_id: id, action: act }).then(function(d) {
                    alert(d.message || (d.ok ? 'Updated' : 'Failed'));
                    if (d.ok) location.reload();
                }).catch(function() { alert('Network error'); });
            });
        });
        document.querySelectorAll('.tr-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = parseInt(btn.getAttribute('data-id'), 10);
                var act = btn.getAttribute('data-act');
                postJson('ajax_handle_transfer.php', { transfer_id: id, action: act }).then(function(d) {
                    alert(d.message || (d.ok ? 'Updated' : 'Failed'));
                    if (d.ok) location.reload();
                }).catch(function() { alert('Network error'); });
            });
        });
        var pf = document.getElementById('promoForm');
        if (pf) {
            pf.addEventListener('submit', function(e) {
                e.preventDefault();
                var fd = new FormData(pf);
                var msg = document.getElementById('promoMsg');
                postJson('ajax_submit_promotion.php', {
                    title: fd.get('title'),
                    description: fd.get('description'),
                    target_audience: fd.get('target_audience')
                }).then(function(d) {
                    msg.classList.remove('hidden', 'text-red-400', 'text-emerald-400');
                    msg.classList.add(d.ok ? 'text-emerald-400' : 'text-red-400');
                    msg.textContent = d.message || '';
                    if (d.ok) pf.reset();
                });
            });
        }
        var mm = document.getElementById('meetingModal');
        document.getElementById('btnOpenMeeting').addEventListener('click', function() { mm.classList.remove('hidden'); });
        document.getElementById('meetingModalBg').addEventListener('click', function() { mm.classList.add('hidden'); });
        document.getElementById('meetingCancel').addEventListener('click', function() { mm.classList.add('hidden'); });
        document.getElementById('meetingForm').addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(e.target);
            postJson('ajax_centre_head_meeting.php', {
                title: fd.get('title'),
                meeting_at: fd.get('meeting_at'),
                location: fd.get('location'),
                departments_csv: fd.get('departments_csv'),
                notes: fd.get('notes')
            }).then(function(d) {
                var el = document.getElementById('meetingMsg');
                el.classList.remove('hidden', 'text-red-400', 'text-emerald-400');
                el.classList.add(d.ok ? 'text-emerald-400' : 'text-red-400');
                el.textContent = d.message || '';
                if (d.ok) { mm.classList.add('hidden'); location.reload(); }
            });
        });
    })();
    </script>
</body>
</html>

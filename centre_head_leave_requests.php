<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_has_centre_head_dashboard()) {
    header('Location: login.html');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
require_once __DIR__ . '/includes/consultant_leave_helper.php';
require_once __DIR__ . '/includes/leave_policy_settings.php';
consultant_leave_ensure_schema($conn);

$rows = [];
$q = $conn->query(
    "SELECT c.*, COALESCE(u.full_name, u.username) AS applicant_name, u.role AS applicant_role,
            COALESCE(rv.full_name, rv.username) AS reviewed_by_name
     FROM consultant_leave_applications c
     INNER JOIN users u ON u.id = c.user_id
     LEFT JOIN users rv ON rv.id = c.reviewed_by
     WHERE LOWER(TRIM(c.status)) != 'withdrawn'
     ORDER BY FIELD(c.status, 'pending', 'approved', 'rejected'), c.created_at DESC
     LIMIT 200"
);
if ($q) {
    while ($r = $q->fetch_assoc()) {
        $rows[] = $r;
    }
}
$nav_active = 'leave_requests';

$user_id = (int) ($_SESSION['user_id'] ?? 0);

// Quick notification count for bell badge
$_notif_leave = 0;
$_nq_leave = $conn->query("SELECT COUNT(*) AS c FROM consultant_leave_applications WHERE LOWER(TRIM(status)) = 'pending'");
if ($_nq_leave && ($_nr = $_nq_leave->fetch_assoc())) {
    $_notif_leave = (int) ($_nr['c'] ?? 0);
}

require_once __DIR__ . '/includes/dashboard_notification_ack.php';
$ack_leave_page = dashboard_notification_ack_get($conn, $user_id, 'centre_head_leave');
$_notif_leave_badge = $_notif_leave > 0 && ($ack_leave_page === null || $_notif_leave > (int) ($ack_leave_page['n'] ?? -1));

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Requests — Centre Head</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Inter', system-ui, sans-serif; background: #f1f5f9; }
        .page-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.06);
            overflow: hidden;
        }
        .dash-table thead th {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: #94a3b8;
            padding: 11px 16px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }
        .dash-table tbody td {
            padding: 11px 16px;
            font-size: 13px;
            color: #334155;
            border-bottom: 1px solid #f1f5f9;
        }
        .dash-table tbody tr:hover { background: #f8fafc; }
        .dash-table tbody tr:last-child td { border-bottom: none; }
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 10px;
            border-radius: 99px;
            font-size: 11px;
            font-weight: 700;
        }
    </style>
</head>
<body class="antialiased flex h-screen min-h-0 overflow-hidden">
    <?php include __DIR__ . '/includes/centre_head_context_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 min-h-0 overflow-y-auto" style="background:#f1f5f9;">
        <div class="max-w-7xl mx-auto px-4 md:px-8 py-8 w-full">

            <!-- Header -->
            <header class="flex items-start gap-3 mb-8 pb-6 border-b border-slate-200">
                <button type="button" id="mobile-menu-btn" class="md:hidden shrink-0 p-2 rounded-xl text-slate-500 hover:bg-slate-100 border border-slate-200" aria-label="Open menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-1">Operations</p>
                    <h1 class="text-2xl font-black text-slate-800">Leave Requests</h1>
                    <p class="text-slate-500 text-sm mt-1">Staff leave applications (EL / SL / UPL). Super Admin approves or rejects; approved leave appears on the Scheduler.</p>
                </div>
                <!-- Notification Bell -->
                <div class="relative flex-shrink-0" id="notifWrapper">
                    <button id="notifBtn" type="button"
                        class="relative w-10 h-10 flex items-center justify-center rounded-xl border border-slate-200 bg-white hover:bg-slate-50 shadow-sm transition-colors"
                        aria-label="Notifications">
                        <svg class="w-5 h-5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <?php if ($_notif_leave_badge): ?>
                        <span id="ch-sub-notif-badge" class="absolute -top-1 -right-1 w-5 h-5 flex items-center justify-center rounded-full bg-red-500 text-white text-[10px] font-black shadow">
                            <?php echo min($_notif_leave, 9); ?>
                        </span>
                        <?php endif; ?>
                    </button>
                    <!-- Dropdown -->
                    <div id="notifPanel" class="absolute right-0 mt-2 w-72 bg-white border border-slate-200 rounded-2xl shadow-xl z-50 hidden" style="top:100%;">
                        <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                            <p class="text-sm font-bold text-slate-800">Notifications</p>
                            <?php if ($_notif_leave > 0): ?>
                            <span class="text-xs font-bold bg-red-100 text-red-600 px-2 py-0.5 rounded-full"><?php echo $_notif_leave; ?> pending</span>
                            <?php else: ?>
                            <span class="text-xs text-slate-400">All clear</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($_notif_leave > 0): ?>
                        <div class="px-4 py-3">
                            <p class="text-sm text-slate-700 font-medium"><?php echo $_notif_leave; ?> leave request<?php echo $_notif_leave > 1 ? 's' : ''; ?> awaiting review.</p>
                        </div>
                        <?php else: ?>
                        <div class="px-4 py-5 text-center">
                            <span class="text-2xl block mb-1">✅</span>
                            <p class="text-sm text-slate-400">No pending leave requests</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </header>

            <!-- Table -->
            <div class="page-card">
                <div class="overflow-x-auto">
                    <table class="min-w-full dash-table">
                        <thead>
                            <tr>
                                <th>Applicant</th>
                                <th>Role</th>
                                <th>Type</th>
                                <th>From</th>
                                <th>To</th>
                                <th>Days</th>
                                <th>Status</th>
                                <th>Submitted</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $R): ?>
                            <?php
                            $st  = strtolower((string) ($R['status'] ?? ''));
                            $badgeCls = 'bg-slate-100 text-slate-500';
                            if ($st === 'approved')      $badgeCls = 'bg-green-100 text-green-700';
                            elseif ($st === 'rejected')  $badgeCls = 'bg-red-100 text-red-600';
                            elseif ($st === 'pending')   $badgeCls = 'bg-amber-100 text-amber-700';
                            ?>
                            <tr>
                                <td class="font-semibold text-slate-800"><?php echo htmlspecialchars((string) ($R['applicant_name'] ?? '')); ?></td>
                                <td class="text-slate-500"><?php echo htmlspecialchars((string) ($R['applicant_role'] ?? '')); ?></td>
                                <td class="font-medium text-slate-700"><?php echo htmlspecialchars((string) ($R['leave_type'] ?? '')); ?></td>
                                <td class="text-slate-500"><?php echo htmlspecialchars((string) ($R['start_date'] ?? '')); ?></td>
                                <td class="text-slate-500"><?php echo htmlspecialchars((string) ($R['end_date'] ?? '')); ?></td>
                                <td class="text-slate-700 font-semibold"><?php echo htmlspecialchars(leave_policy_format_days_value($R['no_of_days'] ?? 0)); ?></td>
                                <td><span class="badge <?php echo $badgeCls; ?>"><?php echo htmlspecialchars((string) ($R['status'] ?? '')); ?></span></td>
                                <td class="text-slate-400 text-xs"><?php echo htmlspecialchars((string) ($R['created_at'] ?? '')); ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="8" style="padding:40px 16px;text-align:center;color:#94a3b8;font-size:14px;">No leave applications yet.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <p class="text-center text-slate-400 text-xs mt-8 pb-6">
                <a href="centre_head_dashboard.php" class="underline hover:text-blue-600 transition-colors">← Back to dashboard</a>
            </p>
        </div>
    </main>
    <script>
    // Notification bell toggle
    (function() {
        var btn   = document.getElementById('notifBtn');
        var panel = document.getElementById('notifPanel');
        if (!btn || !panel) return;
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var wasHidden = panel.classList.contains('hidden');
            panel.classList.toggle('hidden');
            if (wasHidden && !panel.classList.contains('hidden')) {
                fetch('api_ack_dashboard_notifications.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'context=centre_head_leave'
                }).then(function() {
                    var b = document.getElementById('ch-sub-notif-badge');
                    if (b) b.classList.add('hidden');
                }).catch(function() {});
            }
        });
        document.addEventListener('click', function(e) {
            if (!panel.contains(e.target) && e.target !== btn) panel.classList.add('hidden');
        });
    })();
    </script>
</body>
</html>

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

require_once __DIR__ . '/includes/centre_head_meeting_helper.php';
centre_head_meeting_ensure_schema($conn);

$meeting_departments = [];
$dq = $conn->query('SELECT id, name FROM departments ORDER BY name ASC');
if ($dq) {
    while ($dr = $dq->fetch_assoc()) {
        $meeting_departments[] = $dr;
    }
}
$meeting_staff_users = [];
$uq = $conn->query(
    "SELECT u.id, COALESCE(NULLIF(TRIM(u.full_name),''), u.username) AS display_name, COALESCE(d.name,'') AS dept_name
     FROM users u
     LEFT JOIN departments d ON d.id = u.department_id
     WHERE LOWER(TRIM(COALESCE(u.role,''))) IN ('specialist','department head')
     ORDER BY dept_name ASC, display_name ASC
     LIMIT 500"
);
if ($uq) {
    while ($ur = $uq->fetch_assoc()) {
        $meeting_staff_users[] = $ur;
    }
}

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

date_default_timezone_set('Asia/Kolkata');
$conn->query("SET time_zone = '+05:30'");
$tbl_att = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
if (!$tbl_att || $tbl_att->num_rows === 0) {
    $conn->query("CREATE TABLE staff_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        role VARCHAR(50) NOT NULL,
        attendance_date DATE NOT NULL,
        start_ts DATETIME NULL,
        end_ts DATETIME NULL,
        status ENUM('Present','Absent','On Leave') NOT NULL DEFAULT 'Present',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_user_date (user_id, attendance_date),
        KEY idx_date (attendance_date),
        KEY idx_role (role)
    )");
}
$conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
    holiday_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_holiday_date (holiday_date)
)");

$attendance_date_filter = isset($_GET['att_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['att_date'])
    ? $_GET['att_date']
    : date('Y-m-d');
$is_sunday_att = date('w', strtotime($attendance_date_filter)) === '0';
$is_holiday_att = false;
$hStmtCh = $conn->prepare('SELECT 1 FROM staff_holidays WHERE holiday_date = ? LIMIT 1');
if ($hStmtCh) {
    $hStmtCh->bind_param('s', $attendance_date_filter);
    $hStmtCh->execute();
    $hResCh = $hStmtCh->get_result();
    $is_holiday_att = ($hResCh && $hResCh->num_rows > 0);
    $hStmtCh->close();
}
$staff_attendance_rows = [];
$sql_att = "SELECT u.id AS user_id, u.role, COALESCE(u.full_name, u.username) AS staff_name,
        sa.attendance_date, sa.start_ts, sa.end_ts, sa.status
        FROM users u
        LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = ?
        WHERE u.role IN ('Specialist', 'Admin', 'IT Support', 'Department Head', 'Frontdesk', 'Super Admin', 'Centre Head')
        ORDER BY FIELD(u.role, 'Super Admin', 'Admin', 'Department Head', 'Frontdesk', 'Centre Head', 'Specialist', 'IT Support'), staff_name";
$stmt_att = $conn->prepare($sql_att);
if ($stmt_att) {
    $stmt_att->bind_param('s', $attendance_date_filter);
    $stmt_att->execute();
    $res_att = $stmt_att->get_result();
    while ($row = $res_att->fetch_assoc()) {
        $row['attendance_date'] = $attendance_date_filter;
        $rawStatus = $row['status'] === null ? 'Absent' : (string) $row['status'];
        if ($is_holiday_att && $rawStatus === 'Absent') {
            $rawStatus = 'Holiday';
        }
        if (!$is_holiday_att && $is_sunday_att && $rawStatus === 'Absent') {
            $rawStatus = 'Sunday';
        }
        $row['status'] = $rawStatus;
        $staff_attendance_rows[] = $row;
    }
    $stmt_att->close();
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
<body class="bg-[#0b1120] text-slate-100 antialiased flex h-screen min-h-0 overflow-hidden">
    <?php
    $nav_active = 'dashboard';
    include __DIR__ . '/includes/centre_head_context_sidebar.php';
    ?>
    <main class="flex-1 flex flex-col min-w-0 min-h-0 overflow-y-auto relative">
    <div class="fixed inset-0 bg-[radial-gradient(ellipse_at_top,_#1e293b_0%,_#0b1120_55%)] pointer-events-none"></div>
    <div class="relative z-10 max-w-7xl mx-auto px-4 py-6 md:py-10 w-full">
        <header class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-10 border-b border-slate-700/80 pb-6">
            <div class="flex items-start gap-3 min-w-0">
                <button type="button" id="mobile-menu-btn" class="md:hidden shrink-0 mt-0.5 p-2 rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white border border-slate-700 focus:outline-none focus:ring-2 focus:ring-cyan-500/40" aria-label="Open menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-[0.25em] text-cyan-400/90 mb-1">Operations</p>
                <h1 class="text-2xl md:text-3xl font-black text-white tracking-tight">Centre Head Dashboard</h1>
                <p class="text-slate-400 text-sm mt-1">Cross-department monitoring, approvals, and campaigns (last 30 days for activity metrics).</p>
                </div>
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

        <section class="mb-10 rounded-2xl border border-slate-700 bg-slate-900/50 p-5">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-4">
                <div>
                    <h2 class="text-lg font-bold text-white">Staff attendance</h2>
                    <p class="text-slate-500 text-sm mt-1">Cross-department presence for the selected date (same data as the staff registry).</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <form method="get" class="flex items-center gap-2">
                        <?php
                        foreach ($_GET as $k => $v) {
                            if ($k === 'att_date') {
                                continue;
                            }
                            echo '<input type="hidden" name="' . htmlspecialchars((string) $k) . '" value="' . htmlspecialchars((string) $v) . '">';
                        }
                        ?>
                        <label class="text-xs font-bold text-slate-500">Date</label>
                        <input type="date" name="att_date" value="<?php echo htmlspecialchars($attendance_date_filter); ?>"
                            onchange="this.form.submit()"
                            class="rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                    </form>
                </div>
            </div>
            <div class="overflow-x-auto rounded-xl border border-slate-800">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs font-bold uppercase tracking-wider text-slate-500 border-b border-slate-800">
                            <th class="px-3 py-2">Staff</th>
                            <th class="px-3 py-2">Role</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">In</th>
                            <th class="px-3 py-2">Out</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($staff_attendance_rows as $ar): ?>
                        <?php
                        $st = (string) ($ar['status'] ?? '');
                        $stCls = 'text-slate-300';
                        if ($st === 'Present') {
                            $stCls = 'text-emerald-400 font-semibold';
                        } elseif ($st === 'Absent' || $st === 'Sunday' || $st === 'Holiday') {
                            $stCls = 'text-amber-300';
                        } elseif ($st === 'On Leave') {
                            $stCls = 'text-rose-400';
                        }
                        ?>
                        <tr class="border-b border-slate-800/80 hover:bg-slate-800/40">
                            <td class="px-3 py-2 text-white font-medium"><?php echo htmlspecialchars((string) ($ar['staff_name'] ?? '')); ?></td>
                            <td class="px-3 py-2 text-slate-400"><?php echo htmlspecialchars((string) ($ar['role'] ?? '')); ?></td>
                            <td class="px-3 py-2 <?php echo $stCls; ?>"><?php echo htmlspecialchars($st); ?></td>
                            <td class="px-3 py-2 text-slate-400"><?php echo $ar['start_ts'] ? htmlspecialchars((string) $ar['start_ts']) : '—'; ?></td>
                            <td class="px-3 py-2 text-slate-400"><?php echo $ar['end_ts'] ? htmlspecialchars((string) $ar['end_ts']) : '—'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($staff_attendance_rows)): ?>
                        <tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">No staff rows for this filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-10">
            <section class="rounded-2xl border border-slate-700 bg-slate-900/50 p-5">
                <h2 class="text-lg font-bold text-white mb-4 flex items-center gap-2">Pending approvals</h2>
                <div class="space-y-6">
                    <div>
                        <h3 class="text-sm font-semibold text-cyan-300 mb-2">Leave applications</h3>
                        <p class="text-slate-500 text-sm">View all staff leave applications on <a href="centre_head_leave_requests.php" class="text-cyan-400 hover:text-cyan-300 font-semibold underline">Leave requests</a>. Only Super Admin can approve or reject.</p>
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

        <p class="text-center text-slate-600 text-xs pb-8">
            <a href="login.html" class="underline hover:text-slate-400">Logout</a>
        </p>
    </div>
    </main>

    <div id="meetingModal" class="fixed inset-0 z-50 hidden overflow-y-auto">
        <div class="absolute inset-0 bg-black/70" id="meetingModalBg"></div>
        <div class="relative max-w-md mx-auto mt-12 mb-12 rounded-2xl border border-slate-600 bg-slate-900 p-6 shadow-xl">
            <h3 class="text-lg font-bold text-white mb-4">Schedule meeting</h3>
            <p class="text-xs text-slate-400 mb-3">Department: blocks allocations to the whole department for that window. One person: only that user’s slots are blocked.</p>
            <form id="meetingForm" class="space-y-3">
                <div>
                    <label class="text-xs text-slate-500">Title</label>
                    <input name="title" required class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                </div>
                <div>
                    <span class="text-xs text-slate-500 block mb-1">Who</span>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-200 mr-4"><input type="radio" name="scope" value="department" checked class="rounded border-slate-600"> Department</label>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-200"><input type="radio" name="scope" value="user" class="rounded border-slate-600"> One person</label>
                </div>
                <div id="meetingDeptWrap">
                    <label class="text-xs text-slate-500">Department</label>
                    <select name="department_id" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                        <option value="">— Select —</option>
                        <?php foreach ($meeting_departments as $d): ?>
                        <option value="<?php echo (int) $d['id']; ?>"><?php echo htmlspecialchars((string) ($d['name'] ?? '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="meetingUserWrap" class="hidden">
                    <label class="text-xs text-slate-500">Team member</label>
                    <select name="target_user_id" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                        <option value="">— Select —</option>
                        <?php foreach ($meeting_staff_users as $su): ?>
                        <option value="<?php echo (int) $su['id']; ?>"><?php echo htmlspecialchars(trim(($su['dept_name'] ?? '') !== '' ? ($su['dept_name'] . ' — ') : '') . (string) ($su['display_name'] ?? '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="text-xs text-slate-500">Start</label>
                    <input name="meeting_at" type="datetime-local" required class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                </div>
                <div>
                    <label class="text-xs text-slate-500">End</label>
                    <input name="meeting_end" type="datetime-local" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                </div>
                <div>
                    <label class="text-xs text-slate-500">Location</label>
                    <input name="location" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white">
                </div>
                <div>
                    <label class="text-xs text-slate-500">Notes</label>
                    <textarea name="notes" rows="2" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-white"></textarea>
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
        var mm = document.getElementById('meetingModal');
        document.getElementById('btnOpenMeeting').addEventListener('click', function() { mm.classList.remove('hidden'); });
        document.getElementById('meetingModalBg').addEventListener('click', function() { mm.classList.add('hidden'); });
        document.getElementById('meetingCancel').addEventListener('click', function() { mm.classList.add('hidden'); });
        function syncMeetingScopeUi() {
            var dept = document.getElementById('meetingDeptWrap');
            var usr = document.getElementById('meetingUserWrap');
            var scope = (document.querySelector('input[name="scope"]:checked') || {}).value || 'department';
            if (dept) dept.classList.toggle('hidden', scope !== 'department');
            if (usr) usr.classList.toggle('hidden', scope !== 'user');
        }
        document.querySelectorAll('input[name="scope"]').forEach(function(r) {
            r.addEventListener('change', syncMeetingScopeUi);
        });
        syncMeetingScopeUi();
        document.getElementById('meetingForm').addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(e.target);
            var scope = (document.querySelector('input[name="scope"]:checked') || {}).value || 'department';
            var payload = {
                title: fd.get('title'),
                meeting_at: fd.get('meeting_at'),
                meeting_end: fd.get('meeting_end') || '',
                location: fd.get('location'),
                notes: fd.get('notes'),
                scope: scope,
                department_id: scope === 'department' ? parseInt(fd.get('department_id'), 10) || 0 : 0,
                target_user_id: scope === 'user' ? parseInt(fd.get('target_user_id'), 10) || 0 : 0
            };
            postJson('ajax_centre_head_meeting.php', payload).then(function(d) {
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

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

// Filters shared with "Other Revenue" card so departmental KPI cards stay in sync.
$month_now = date('Y-m');
$revenue_month_filter = isset($_GET['rev_month']) ? (string) $_GET['rev_month'] : $month_now;
if ($revenue_month_filter !== 'all_time' && !preg_match('/^\d{4}-\d{2}$/', $revenue_month_filter)) {
    $revenue_month_filter = $month_now;
}
$revenue_department_filter = isset($_GET['rev_department']) ? (int) $_GET['rev_department'] : 0;
if ($revenue_department_filter < 0) {
    $revenue_department_filter = 0;
}

$dept_kpi_period_start = null;
$dept_kpi_period_end = null;
if ($revenue_month_filter === 'all_time') {
    // No date boundary in all-time mode.
    $dept_kpi_period_start = null;
    $dept_kpi_period_end = null;
} else {
    $dept_kpi_period_start = $revenue_month_filter . '-01';
    $dept_kpi_period_end = date('Y-m-d', strtotime($dept_kpi_period_start . ' +1 month'));
}
$dept_kpi_caption = $revenue_month_filter === 'all_time'
    ? 'Sessions (all time)'
    : ('Sessions (' . date('M Y', strtotime($revenue_month_filter . '-01')) . ')');

$dept_labels = [
    'Physiotherapy' => ['Physio', 'physio', 'Physiotherapy'],
    'Biomechanics' => ['Biomechanics', 'biomech'],
    'Strength & Conditioning' => ['Strength', 'Conditioning', 'S&C', 'SnC'],
    'Psychology' => ['Psychology', 'psych'],
    'Nutrition' => ['Nutrition'],
];

$dept_sessions = array_fill_keys(array_keys($dept_labels), 0);
$dept_id_to_bucket = [];
$ap = $conn->query("SELECT d.id, d.name FROM departments d");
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

// KPI source 1: appointments (department_id present)
$has_appt_dept = $conn->query("SHOW COLUMNS FROM appointments LIKE 'department_id'")->num_rows > 0;
if ($has_appt_dept) {
    $appt_where = ["department_id IS NOT NULL", "department_id > 0", "LOWER(TRIM(status)) NOT IN ('cancelled')"];
    if ($dept_kpi_period_start !== null && $dept_kpi_period_end !== null) {
        $appt_where[] = "start_time >= '" . $conn->real_escape_string($dept_kpi_period_start) . " 00:00:00'";
        $appt_where[] = "start_time < '" . $conn->real_escape_string($dept_kpi_period_end) . " 00:00:00'";
    } else {
        $appt_where[] = "start_time >= '" . $conn->real_escape_string($since) . " 00:00:00'";
    }
    if ($revenue_department_filter > 0) {
        $appt_where[] = "department_id = " . (int) $revenue_department_filter;
    }
    $cnt = $conn->query(
        "SELECT department_id, COUNT(*) AS c FROM appointments
         WHERE " . implode(' AND ', $appt_where) . "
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

// KPI source 2: session_allocations (regular sessions) mapped via specialist's user.department_id
$sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($sa_tbl && $sa_tbl->num_rows > 0) {
    $sa_where = ["LOWER(TRIM(COALESCE(sa.session_type,''))) = 'regular'"];
    if ($dept_kpi_period_start !== null && $dept_kpi_period_end !== null) {
        $sa_where[] = "sa.scheduled_date >= '" . $conn->real_escape_string($dept_kpi_period_start) . "'";
        $sa_where[] = "sa.scheduled_date < '" . $conn->real_escape_string($dept_kpi_period_end) . "'";
    } else {
        $sa_where[] = "sa.scheduled_date >= '" . $conn->real_escape_string($since) . "'";
    }
    if ($revenue_department_filter > 0) {
        $sa_where[] = "u.department_id = " . (int) $revenue_department_filter;
    }
    $sa = $conn->query(
        "SELECT u.department_id, COUNT(*) AS c
         FROM session_allocations sa
         INNER JOIN staff s ON s.staff_id = sa.staff_id
         INNER JOIN users u ON u.id = s.user_id
         WHERE " . implode(' AND ', $sa_where) . "
         GROUP BY u.department_id"
    );
    if ($sa) {
        while ($row = $sa->fetch_assoc()) {
            $did = (int) ($row['department_id'] ?? 0);
            $c = (int) ($row['c'] ?? 0);
            if ($did > 0 && isset($dept_id_to_bucket[$did])) {
                $dept_sessions[$dept_id_to_bucket[$did]] += $c;
            }
        }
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

// -------- Revenue KPIs (intern + non-intern with specialist split) --------
function money_sum_sql_expr(): string
{
    return "COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(r.amount_paid,'')),''),'N/A') AS DECIMAL(12,2))), 0)";
}

$intern_month_filter = isset($_GET['intern_month']) ? (string) $_GET['intern_month'] : $month_now;
if ($intern_month_filter !== 'all_time' && !preg_match('/^\d{4}-\d{2}$/', $intern_month_filter)) {
    $intern_month_filter = $month_now;
}

$month_options = [];
$mres = $conn->query(
    "SELECT DATE_FORMAT(reg_date, '%Y-%m') AS ym
     FROM registrations
     WHERE reg_date IS NOT NULL AND TRIM(COALESCE(reg_date,'')) != ''
     GROUP BY ym
     ORDER BY ym DESC
     LIMIT 24"
);
if ($mres) {
    while ($mr = $mres->fetch_assoc()) {
        $ym = (string) ($mr['ym'] ?? '');
        if (preg_match('/^\d{4}-\d{2}$/', $ym)) {
            $month_options[] = $ym;
        }
    }
}
if (!in_array($month_now, $month_options, true)) {
    array_unshift($month_options, $month_now);
}
$month_options = array_values(array_unique($month_options));

$intern_revenue = 0.0;
$intern_sql = "SELECT " . money_sum_sql_expr() . " AS total
               FROM registrations r
               WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'";
if ($intern_month_filter !== 'all_time') {
    $intern_sql .= " AND DATE_FORMAT(r.reg_date, '%Y-%m') = '" . $conn->real_escape_string($intern_month_filter) . "'";
}
$ir = $conn->query($intern_sql);
if ($ir && ($irow = $ir->fetch_assoc())) {
    $intern_revenue = (float) ($irow['total'] ?? 0);
}

$other_revenue_total = 0.0;
$other_sql = "SELECT " . money_sum_sql_expr() . " AS total
              FROM registrations r
              LEFT JOIN staff s ON s.staff_id = COALESCE(NULLIF(r.allotted_staff_id, 0), NULLIF(r.counsellor_staff_id, 0))
              LEFT JOIN users u ON u.id = s.user_id
              WHERE LOWER(TRIM(COALESCE(r.category,''))) <> 'intern'";
if ($revenue_month_filter !== 'all_time') {
    $other_sql .= " AND DATE_FORMAT(r.reg_date, '%Y-%m') = '" . $conn->real_escape_string($revenue_month_filter) . "'";
}
if ($revenue_department_filter > 0) {
    $other_sql .= " AND u.department_id = " . (int) $revenue_department_filter;
}
$or = $conn->query($other_sql);
if ($or && ($orow = $or->fetch_assoc())) {
    $other_revenue_total = (float) ($orow['total'] ?? 0);
}

$specialist_breakdown = [];
$sp_sql = "SELECT
                COALESCE(NULLIF(TRIM(s.full_name),''), NULLIF(TRIM(u.full_name),''), u.username, 'Unassigned') AS specialist_name,
                " . money_sum_sql_expr() . " AS total
           FROM registrations r
           LEFT JOIN staff s ON s.staff_id = COALESCE(NULLIF(r.allotted_staff_id, 0), NULLIF(r.counsellor_staff_id, 0))
           LEFT JOIN users u ON u.id = s.user_id
           WHERE LOWER(TRIM(COALESCE(r.category,''))) <> 'intern'";
if ($revenue_month_filter !== 'all_time') {
    $sp_sql .= " AND DATE_FORMAT(r.reg_date, '%Y-%m') = '" . $conn->real_escape_string($revenue_month_filter) . "'";
}
if ($revenue_department_filter > 0) {
    $sp_sql .= " AND u.department_id = " . (int) $revenue_department_filter;
}
$sp_sql .= " GROUP BY specialist_name
             HAVING total > 0
             ORDER BY total DESC";
$spq = $conn->query($sp_sql);
if ($spq) {
    while ($sr = $spq->fetch_assoc()) {
        $specialist_breakdown[] = [
            'name' => (string) ($sr['specialist_name'] ?? 'Unassigned'),
            'total' => (float) ($sr['total'] ?? 0),
        ];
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                <a href="my_profile.php" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-sm font-semibold border border-slate-600">My profile</a>
            </div>
        </header>

        <section class="mb-10">
            <h2 class="text-sm font-bold uppercase tracking-widest text-slate-500 mb-4">Departmental productivity</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4">
                <?php foreach ($dept_labels as $label => $_needles): ?>
                <div class="rounded-2xl border border-slate-700/80 bg-slate-900/60 p-4 backdrop-blur-sm">
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-1"><?php echo htmlspecialchars($label); ?></p>
                    <p class="text-3xl font-black text-white"><?php echo (int) ($dept_sessions[$label] ?? 0); ?></p>
                    <p class="text-xs text-slate-500 mt-1"><?php echo htmlspecialchars($dept_kpi_caption); ?></p>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 mt-4">
                <div class="rounded-2xl border border-slate-700/80 bg-slate-900/60 p-4 backdrop-blur-sm">
                    <div class="flex items-start justify-between gap-3 mb-3">
                        <div>
                            <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Intern Revenue</p>
                            <p class="text-3xl font-black text-emerald-300">₹<?php echo number_format($intern_revenue, 2); ?></p>
                        </div>
                        <form method="get" class="flex items-center gap-2">
                            <?php
                            foreach ($_GET as $k => $v) {
                                if ($k === 'intern_month') continue;
                                echo '<input type="hidden" name="' . htmlspecialchars((string) $k) . '" value="' . htmlspecialchars((string) $v) . '">';
                            }
                            ?>
                            <label class="text-xs font-bold text-slate-500">Month</label>
                            <select name="intern_month" class="rounded-lg bg-slate-950 border border-slate-700 px-2 py-1.5 text-xs text-white" onchange="this.form.submit()">
                                <option value="all_time" <?php echo $intern_month_filter === 'all_time' ? 'selected' : ''; ?>>All time</option>
                                <?php foreach ($month_options as $ym): ?>
                                    <option value="<?php echo htmlspecialchars($ym); ?>" <?php echo $intern_month_filter === $ym ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(date('M Y', strtotime($ym . '-01'))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                    <p class="text-xs text-slate-500">Intern registration revenue for the selected month window.</p>
                </div>

                <div class="rounded-2xl border border-slate-700/80 bg-slate-900/60 p-4 backdrop-blur-sm">
                    <div class="flex items-start justify-between gap-3 mb-3">
                        <div>
                            <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Other Revenue (Non-Intern)</p>
                            <p class="text-3xl font-black text-cyan-300">₹<?php echo number_format($other_revenue_total, 2); ?></p>
                        </div>
                        <form method="get" class="flex flex-wrap items-center gap-2">
                            <?php
                            foreach ($_GET as $k => $v) {
                                if ($k === 'rev_month' || $k === 'rev_department') continue;
                                echo '<input type="hidden" name="' . htmlspecialchars((string) $k) . '" value="' . htmlspecialchars((string) $v) . '">';
                            }
                            ?>
                            <label class="text-xs font-bold text-slate-500">Department</label>
                            <select name="rev_department" class="rounded-lg bg-slate-950 border border-slate-700 px-2 py-1.5 text-xs text-white" onchange="this.form.submit()">
                                <option value="0" <?php echo $revenue_department_filter === 0 ? 'selected' : ''; ?>>All departments</option>
                                <?php foreach ($meeting_departments as $d): ?>
                                    <?php $did = (int) ($d['id'] ?? 0); ?>
                                    <option value="<?php echo $did; ?>" <?php echo $revenue_department_filter === $did ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string) ($d['name'] ?? 'Department')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <label class="text-xs font-bold text-slate-500">Month</label>
                            <select name="rev_month" class="rounded-lg bg-slate-950 border border-slate-700 px-2 py-1.5 text-xs text-white" onchange="this.form.submit()">
                                <option value="all_time" <?php echo $revenue_month_filter === 'all_time' ? 'selected' : ''; ?>>All time</option>
                                <?php foreach ($month_options as $ym): ?>
                                    <option value="<?php echo htmlspecialchars($ym); ?>" <?php echo $revenue_month_filter === $ym ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(date('M Y', strtotime($ym . '-01'))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                    <p class="text-xs text-slate-500 mb-3">Specialist-wise split for selected department and month.</p>
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 items-center">
                        <div class="rounded-xl border border-slate-800 bg-slate-950/50 p-3 min-h-[220px]">
                            <canvas id="deptRevenuePieChart" class="w-full h-[200px]"></canvas>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500 mb-2">Total revenue in selected filter</p>
                            <p class="text-2xl font-black text-white mb-3">₹<?php echo number_format($other_revenue_total, 2); ?></p>
                            <div class="max-h-40 overflow-y-auto rounded-xl border border-slate-800 divide-y divide-slate-800">
                                <?php if (empty($specialist_breakdown)): ?>
                                    <p class="px-3 py-3 text-xs text-slate-500">No specialist-linked revenue for selected filters.</p>
                                <?php else: ?>
                                    <?php foreach ($specialist_breakdown as $sp): ?>
                                        <div class="px-3 py-2 flex items-center justify-between gap-2 text-xs">
                                            <span class="text-slate-300"><?php echo htmlspecialchars((string) ($sp['name'] ?? 'Specialist')); ?></span>
                                            <span class="font-semibold text-white">₹<?php echo number_format((float) ($sp['total'] ?? 0), 2); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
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
                        <tr class="border-b border-slate-800/80 hover:bg-slate-800/40 cursor-pointer" data-attendance-user="<?php echo (int)($ar['user_id'] ?? 0); ?>" data-attendance-date="<?php echo htmlspecialchars($attendance_date_filter, ENT_QUOTES, 'UTF-8'); ?>">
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

        <div class="mb-10">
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
    <?php include __DIR__ . '/includes/staff_attendance_detail_modal.php'; ?>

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
        var specialistRevenueBreakdown = <?php echo json_encode($specialist_breakdown, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        var deptRevenuePieChart = null;

        function renderDeptRevenuePie() {
            var canvas = document.getElementById('deptRevenuePieChart');
            if (!canvas || typeof Chart === 'undefined') return;
            var labels = specialistRevenueBreakdown.map(function(x) { return x.name; });
            var data = specialistRevenueBreakdown.map(function(x) { return parseFloat(x.total || 0); });
            if (deptRevenuePieChart) {
                deptRevenuePieChart.destroy();
                deptRevenuePieChart = null;
            }
            if (!labels.length) {
                var ctxEmpty = canvas.getContext('2d');
                if (ctxEmpty) {
                    ctxEmpty.clearRect(0, 0, canvas.width, canvas.height);
                    ctxEmpty.fillStyle = '#94a3b8';
                    ctxEmpty.font = '12px Inter, sans-serif';
                    ctxEmpty.fillText('No data for selected filters', 16, 24);
                }
                return;
            }
            var colors = ['#22d3ee', '#60a5fa', '#a78bfa', '#f472b6', '#fb7185', '#f59e0b', '#34d399', '#818cf8', '#c084fc', '#2dd4bf'];
            deptRevenuePieChart = new Chart(canvas.getContext('2d'), {
                type: 'pie',
                data: {
                    labels: labels,
                    datasets: [{
                        data: data,
                        backgroundColor: labels.map(function(_, i) { return colors[i % colors.length]; }),
                        borderColor: '#0f172a',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { color: '#cbd5e1', boxWidth: 10, boxHeight: 10, padding: 12, font: { size: 11 } }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(ctx) {
                                    var val = Number(ctx.raw || 0);
                                    return ctx.label + ': ₹' + val.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                }
                            }
                        }
                    }
                }
            });
        }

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

        renderDeptRevenuePie();
    })();
    </script>
</body>
</html>

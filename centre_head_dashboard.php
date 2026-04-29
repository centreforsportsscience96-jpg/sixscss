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
        holiday_name VARCHAR(120) NULL DEFAULT '',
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
            'name'  => (string) ($sr['specialist_name'] ?? 'Unassigned'),
            'total' => (float)  ($sr['total'] ?? 0),
        ];
    }
}

// -------- Notifications --------
$notifs = [];
$c1 = 0;
$c2 = 0;
$c3 = 0;
$c4 = 0;

// 1. Pending leave requests
$nq1 = $conn->query("SELECT COUNT(*) AS c FROM consultant_leave_applications WHERE LOWER(TRIM(status)) = 'pending'");
if ($nq1 && ($nrow = $nq1->fetch_assoc())) {
    $c1 = (int)($nrow['c'] ?? 0);
    if ($c1 > 0) {
        $notifs[] = [
            'icon'  => '📋',
            'label' => $c1 . ' pending leave request' . ($c1 > 1 ? 's' : ''),
            'href'  => 'centre_head_leave_requests.php',
            'type'  => 'warning',
        ];
    }
}

// 2. Pending promotions
$nq2 = $conn->query("SELECT COUNT(*) AS c FROM promotions WHERE LOWER(TRIM(status)) = 'pending management approval'");
if ($nq2 && ($nrow = $nq2->fetch_assoc())) {
    $c2 = (int)($nrow['c'] ?? 0);
    if ($c2 > 0) {
        $notifs[] = [
            'icon'  => '📣',
            'label' => $c2 . ' promotion' . ($c2 > 1 ? 's' : '') . ' awaiting approval',
            'href'  => 'centre_head_promotions.php',
            'type'  => 'info',
        ];
    }
}

// 3. Upcoming meetings (next 7 days)
$nq3 = $conn->query("SELECT COUNT(*) AS c FROM cross_department_meetings WHERE meeting_at >= NOW() AND meeting_at <= DATE_ADD(NOW(), INTERVAL 7 DAY)");
if ($nq3 && ($nrow = $nq3->fetch_assoc())) {
    $c3 = (int)($nrow['c'] ?? 0);
    if ($c3 > 0) {
        $notifs[] = [
            'icon'  => '📅',
            'label' => $c3 . ' meeting' . ($c3 > 1 ? 's' : '') . ' in the next 7 days',
            'href'  => '#meet',
            'type'  => 'success',
        ];
    }
}

// 4. Draft promotions reminder
$nq4 = $conn->query("SELECT COUNT(*) AS c FROM promotions WHERE LOWER(TRIM(status)) = 'draft'");
if ($nq4 && ($nrow = $nq4->fetch_assoc())) {
    $c4 = (int)($nrow['c'] ?? 0);
    if ($c4 > 0) {
        $notifs[] = [
            'icon'  => '✏️',
            'label' => $c4 . ' draft campaign' . ($c4 > 1 ? 's' : '') . ' not yet submitted',
            'href'  => 'centre_head_promotions.php',
            'type'  => 'neutral',
        ];
    }
}

require_once __DIR__ . '/includes/centre_head_notification_ack_logic.php';
$snap_ch = centre_head_notification_ack_snapshot($conn);
$ack_ch = dashboard_notification_ack_get($conn, $user_id, 'centre_head');
$notif_count = centre_head_notification_unread_badge_count(
    $ack_ch,
    $snap_ch,
    $c1 > 0 ? 1 : 0,
    $c2 > 0 ? 1 : 0,
    $c3 > 0 ? 1 : 0,
    $c4 > 0 ? 1 : 0
);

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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Inter', system-ui, sans-serif; background: #f1f5f9; }
        .kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 20px 22px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.06);
            transition: box-shadow 0.2s, transform 0.2s;
        }
        .kpi-card:hover {
            box-shadow: 0 4px 16px rgba(37,99,235,0.10);
            transform: translateY(-2px);
        }
        .section-title {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 14px;
        }
        .card-label {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.15em;
            text-transform: uppercase;
            color: #94a3b8;
            margin-bottom: 6px;
        }
        .kpi-number {
            font-size: 2.25rem;
            font-weight: 900;
            line-height: 1;
            color: #1e293b;
        }
        .kpi-caption {
            font-size: 11px;
            color: #94a3b8;
            margin-top: 5px;
        }
        .revenue-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 20px 22px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.06);
        }
        .section-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 22px 24px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.06);
        }
        .dash-select {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 12px;
            color: #334155;
            outline: none;
        }
        .dash-select:focus { border-color: #3b82f6; }
        .dash-input {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 7px 12px;
            font-size: 13px;
            color: #334155;
            outline: none;
        }
        .dash-input:focus { border-color: #3b82f6; }
        .dash-table thead th {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: #94a3b8;
            padding: 10px 16px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .dash-table tbody td {
            padding: 10px 16px;
            font-size: 13px;
            color: #334155;
            border-bottom: 1px solid #f1f5f9;
        }
        .dash-table tbody tr:hover { background: #f8fafc; }
        .dash-table tbody tr:last-child td { border-bottom: none; }
        .status-present { color: #16a34a; font-weight: 600; }
        .status-absent  { color: #d97706; font-weight: 600; }
        .status-leave   { color: #dc2626; font-weight: 600; }
    </style>
</head>
<body class="antialiased flex h-screen min-h-0 overflow-hidden">
    <?php
    $is_project_module_page = (($_GET['page'] ?? '') === 'projects');
    $nav_active = $is_project_module_page ? 'projects' : 'dashboard';
    include __DIR__ . '/includes/centre_head_context_sidebar.php';
    ?>
    <main class="flex-1 flex flex-col min-w-0 min-h-0 overflow-y-auto" style="background:#f1f5f9;">
    <div class="max-w-7xl mx-auto px-4 md:px-8 py-6 md:py-8 w-full">
        <?php if ($is_project_module_page): ?>
            <?php include __DIR__ . '/project_module/project_router.php'; ?>
        <?php else: ?>

        <!-- Page header -->
        <header class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8 pb-6 border-b border-slate-200">
            <div class="flex items-start gap-3 min-w-0">
                <button type="button" id="mobile-menu-btn" class="md:hidden shrink-0 mt-0.5 p-2 rounded-xl text-slate-500 hover:bg-slate-100 border border-slate-200" aria-label="Open menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-1">Operations</p>
                    <h1 class="text-2xl md:text-3xl font-black text-slate-800 tracking-tight leading-tight">Centre Head Dashboard</h1>
                    <p class="text-slate-500 text-sm mt-1">Cross-department monitoring, approvals, and campaigns <span class="text-slate-400">(last 30 days for activity metrics)</span></p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <!-- Notification Bell -->
                <div class="relative" id="notifWrapper">
                    <button id="notifBtn" type="button"
                        class="relative w-10 h-10 flex items-center justify-center rounded-xl border border-slate-200 bg-white hover:bg-slate-50 shadow-sm transition-colors"
                        aria-label="Notifications">
                        <svg class="w-5 h-5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <?php if ($notif_count > 0): ?>
                        <span id="ch-notif-badge" class="absolute -top-1 -right-1 w-5 h-5 flex items-center justify-center rounded-full bg-red-500 text-white text-[10px] font-black shadow">
                            <?php echo min($notif_count, 9); ?>
                        </span>
                        <?php endif; ?>
                    </button>

                    <!-- Dropdown panel -->
                    <div id="notifPanel"
                        class="absolute right-0 mt-2 w-80 bg-white border border-slate-200 rounded-2xl shadow-xl z-50 hidden"
                        style="top:100%;">
                        <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                            <p class="text-sm font-bold text-slate-800">Notifications</p>
                            <?php if ($notif_count > 0): ?>
                            <span id="ch-notif-new-label" class="text-xs font-bold bg-red-100 text-red-600 px-2 py-0.5 rounded-full"><?php echo $notif_count; ?> new</span>
                            <?php else: ?>
                            <span id="ch-notif-new-label" class="text-xs text-slate-400">All clear</span>
                            <?php endif; ?>
                        </div>
                        <?php if (empty($notifs)): ?>
                        <div class="px-4 py-6 text-center">
                            <span class="text-2xl block mb-2">✅</span>
                            <p class="text-sm text-slate-400 font-medium">No pending notifications</p>
                        </div>
                        <?php else: ?>
                        <ul class="divide-y divide-slate-50 max-h-72 overflow-y-auto">
                            <?php foreach ($notifs as $n): ?>
                            <?php
                                $iconBg = 'bg-slate-100';
                                if ($n['type'] === 'warning') $iconBg = 'bg-amber-100';
                                elseif ($n['type'] === 'info')    $iconBg = 'bg-blue-100';
                                elseif ($n['type'] === 'success') $iconBg = 'bg-green-100';
                            ?>
                            <li>
                                <a href="<?php echo htmlspecialchars($n['href']); ?>"
                                   class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                                    <span class="w-9 h-9 flex-shrink-0 flex items-center justify-center rounded-xl <?php echo $iconBg; ?> text-lg"><?php echo $n['icon']; ?></span>
                                    <span class="text-sm text-slate-700 font-medium leading-snug"><?php echo htmlspecialchars($n['label']); ?></span>
                                </a>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="px-4 py-3 border-t border-slate-100 text-center">
                            <p class="text-xs text-slate-400">Click an item to view details</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <button type="button" disabled aria-disabled="true" title="Specialist workspace is currently disabled"
                    class="px-4 py-2 rounded-xl bg-slate-100 border border-slate-200 text-slate-400 text-sm font-semibold shadow-sm cursor-not-allowed">
                    Specialist workspace
                </button>
                <a href="my_profile.php" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow-sm transition-colors">My profile</a>
            </div>
        </header>

        <!-- Departmental Productivity -->
        <section class="mb-8">
            <h2 class="section-title">Departmental Productivity</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                <?php foreach ($dept_labels as $label => $_needles): ?>
                <div class="kpi-card">
                    <p class="card-label"><?php echo htmlspecialchars($label); ?></p>
                    <p class="kpi-number"><?php echo (int) ($dept_sessions[$label] ?? 0); ?></p>
                    <p class="kpi-caption"><?php echo htmlspecialchars($dept_kpi_caption); ?></p>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 mt-5">
                <!-- Intern Revenue -->
                <div class="revenue-card">
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div>
                            <p class="card-label">Intern Revenue</p>
                            <p class="text-3xl font-black text-slate-800">₹<?php echo number_format($intern_revenue, 2); ?></p>
                        </div>
                        <form method="get" class="flex items-center gap-2">
                            <?php
                            foreach ($_GET as $k => $v) {
                                if ($k === 'intern_month') continue;
                                echo '<input type="hidden" name="' . htmlspecialchars((string) $k) . '" value="' . htmlspecialchars((string) $v) . '">';
                            }
                            ?>
                            <label class="text-xs font-semibold text-slate-500">Month</label>
                            <select name="intern_month" class="dash-select" onchange="this.form.submit()">
                                <option value="all_time" <?php echo $intern_month_filter === 'all_time' ? 'selected' : ''; ?>>All time</option>
                                <?php foreach ($month_options as $ym): ?>
                                    <option value="<?php echo htmlspecialchars($ym); ?>" <?php echo $intern_month_filter === $ym ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(date('M Y', strtotime($ym . '-01'))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                    <p class="text-sm text-slate-400">Intern registration revenue for the selected month window.</p>
                </div>

                <!-- Other Revenue -->
                <div class="revenue-card">
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div>
                            <p class="card-label">Other Revenue (Non-Intern)</p>
                            <p class="text-3xl font-black text-blue-600">₹<?php echo number_format($other_revenue_total, 2); ?></p>
                        </div>
                        <form method="get" class="flex flex-wrap items-center gap-2">
                            <?php
                            foreach ($_GET as $k => $v) {
                                if ($k === 'rev_month' || $k === 'rev_department') continue;
                                echo '<input type="hidden" name="' . htmlspecialchars((string) $k) . '" value="' . htmlspecialchars((string) $v) . '">';
                            }
                            ?>
                            <label class="text-xs font-semibold text-slate-500">Department</label>
                            <select name="rev_department" class="dash-select" onchange="this.form.submit()">
                                <option value="0" <?php echo $revenue_department_filter === 0 ? 'selected' : ''; ?>>All departments</option>
                                <?php foreach ($meeting_departments as $d): ?>
                                    <?php $did = (int) ($d['id'] ?? 0); ?>
                                    <option value="<?php echo $did; ?>" <?php echo $revenue_department_filter === $did ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string) ($d['name'] ?? 'Department')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <label class="text-xs font-semibold text-slate-500">Month</label>
                            <select name="rev_month" class="dash-select" onchange="this.form.submit()">
                                <option value="all_time" <?php echo $revenue_month_filter === 'all_time' ? 'selected' : ''; ?>>All time</option>
                                <?php foreach ($month_options as $ym): ?>
                                    <option value="<?php echo htmlspecialchars($ym); ?>" <?php echo $revenue_month_filter === $ym ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(date('M Y', strtotime($ym . '-01'))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                    <p class="text-sm text-slate-400 mb-4">Specialist-wise split for selected department and month.</p>
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-center">
                        <div style="border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;padding:12px;min-height:220px;display:flex;align-items:center;justify-content:center;">
                            <canvas id="deptRevenuePieChart" class="w-full h-[200px]"></canvas>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-slate-400 mb-1">Total revenue in selected filter</p>
                            <p class="text-2xl font-black text-slate-800 mb-3">₹<?php echo number_format($other_revenue_total, 2); ?></p>
                            <div class="max-h-40 overflow-y-auto rounded-xl" style="border:1px solid #e2e8f0;">
                                <?php if (empty($specialist_breakdown)): ?>
                                    <p class="px-3 py-3 text-sm text-slate-400">No specialist-linked revenue for selected filters.</p>
                                <?php else: ?>
                                    <?php foreach ($specialist_breakdown as $sp): ?>
                                        <div class="px-3 py-2 flex items-center justify-between gap-2 text-sm" style="border-bottom:1px solid #f1f5f9;">
                                            <span class="text-slate-600"><?php echo htmlspecialchars((string) ($sp['name'] ?? 'Specialist')); ?></span>
                                            <span class="font-bold text-slate-800">₹<?php echo number_format((float) ($sp['total'] ?? 0), 2); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Staff Attendance -->
        <section class="mb-8 section-card">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-5">
                <div>
                    <h2 class="text-lg font-bold text-slate-800 leading-tight">Staff Attendance</h2>
                    <p class="text-slate-500 text-sm mt-1">Cross-department presence for the selected date.</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <form method="get" class="flex items-center gap-2">
                        <?php
                        foreach ($_GET as $k => $v) {
                            if ($k === 'att_date') continue;
                            echo '<input type="hidden" name="' . htmlspecialchars((string) $k) . '" value="' . htmlspecialchars((string) $v) . '">';
                        }
                        ?>
                        <label class="text-xs font-semibold text-slate-500">Date</label>
                        <input type="date" name="att_date" value="<?php echo htmlspecialchars($attendance_date_filter); ?>"
                            onchange="this.form.submit()" class="dash-input">
                    </form>
                </div>
            </div>
            <div class="overflow-x-auto rounded-xl" style="border:1px solid #e2e8f0;">
                <table class="min-w-full dash-table">
                    <thead>
                        <tr>
                            <th class="text-left">Staff</th>
                            <th class="text-left">Role</th>
                            <th class="text-left">Status</th>
                            <th class="text-left">In</th>
                            <th class="text-left">Out</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($staff_attendance_rows as $ar): ?>
                        <?php
                        $st = (string) ($ar['status'] ?? '');
                        $stCls = '';
                        if ($st === 'Present')     { $stCls = 'status-present'; }
                        elseif ($st === 'Absent' || $st === 'Sunday' || $st === 'Holiday') { $stCls = 'status-absent'; }
                        elseif ($st === 'On Leave') { $stCls = 'status-leave'; }
                        ?>
                        <tr style="cursor:pointer;" data-attendance-user="<?php echo (int)($ar['user_id'] ?? 0); ?>" data-attendance-date="<?php echo htmlspecialchars($attendance_date_filter, ENT_QUOTES, 'UTF-8'); ?>">
                            <td class="font-semibold text-slate-800"><?php echo htmlspecialchars((string) ($ar['staff_name'] ?? '')); ?></td>
                            <td class="text-slate-500"><?php echo htmlspecialchars((string) ($ar['role'] ?? '')); ?></td>
                            <td class="<?php echo $stCls; ?>"><?php echo htmlspecialchars($st); ?></td>
                            <td class="text-slate-500"><?php echo $ar['start_ts'] ? htmlspecialchars((string) $ar['start_ts']) : '<span style="color:#cbd5e1">—</span>'; ?></td>
                            <td class="text-slate-500"><?php echo $ar['end_ts'] ? htmlspecialchars((string) $ar['end_ts']) : '<span style="color:#cbd5e1">—</span>'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($staff_attendance_rows)): ?>
                        <tr><td colspan="5" style="padding:28px 16px;text-align:center;color:#94a3b8;">No staff rows for this filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Meeting Scheduler -->
        <div class="mb-8">
            <section class="section-card">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-5">
                    <h2 class="text-lg font-bold text-slate-800">Meeting Scheduler</h2>
                    <button type="button" id="btnOpenMeeting" class="w-full md:w-auto px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm transition-colors shadow-sm">+ Schedule Meeting</button>
                </div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-3">Upcoming Meetings</p>
                <?php if (empty($meetings_upcoming)): ?>
                <p class="text-slate-400 text-sm">No upcoming meetings logged.</p>
                <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($meetings_upcoming as $m): ?>
                    <li class="flex justify-between gap-2 pb-3" style="border-bottom:1px solid #f1f5f9;">
                        <span class="text-slate-700 font-semibold text-sm"><?php echo htmlspecialchars($m['title'] ?? ''); ?></span>
                        <span class="text-slate-400 text-sm whitespace-nowrap"><?php echo htmlspecialchars((string) ($m['meeting_at'] ?? '')); ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </section>
        </div>

        <p class="text-center text-slate-400 text-xs pb-8">
            <a href="login.html" class="underline hover:text-blue-600 transition-colors">Logout</a>
        </p>
        <?php endif; ?>
    </div>
    </main>
    <?php include __DIR__ . '/includes/staff_attendance_detail_modal.php'; ?>
    <div id="meetingModal" class="fixed inset-0 z-50 hidden overflow-y-auto">
        <div class="absolute inset-0 bg-black/40" id="meetingModalBg"></div>
        <div class="relative max-w-md mx-auto mt-12 mb-12 rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl">
            <h3 class="text-lg font-bold text-slate-800 mb-4">Schedule Meeting</h3>
            <p class="text-xs text-slate-500 mb-4">Department: blocks allocations to the whole department for that window. One person: only that user's slots are blocked.</p>
            <form id="meetingForm" class="space-y-3">
                <div>
                    <label class="text-xs font-semibold text-slate-500 block mb-1">Title</label>
                    <input name="title" required class="w-full dash-input">
                </div>
                <div>
                    <span class="text-xs font-semibold text-slate-500 block mb-1">Who</span>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 mr-4"><input type="radio" name="scope" value="department" checked> Department</label>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700"><input type="radio" name="scope" value="user"> One person</label>
                </div>
                <div id="meetingDeptWrap">
                    <label class="text-xs font-semibold text-slate-500 block mb-1">Department</label>
                    <select name="department_id" class="w-full dash-select">
                        <option value="">— Select —</option>
                        <?php foreach ($meeting_departments as $d): ?>
                        <option value="<?php echo (int) $d['id']; ?>"><?php echo htmlspecialchars((string) ($d['name'] ?? '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="meetingUserWrap" class="hidden">
                    <label class="text-xs font-semibold text-slate-500 block mb-1">Team member</label>
                    <select name="target_user_id" class="w-full dash-select">
                        <option value="">— Select —</option>
                        <?php foreach ($meeting_staff_users as $su): ?>
                        <option value="<?php echo (int) $su['id']; ?>"><?php echo htmlspecialchars(trim(($su['dept_name'] ?? '') !== '' ? ($su['dept_name'] . ' — ') : '') . (string) ($su['display_name'] ?? '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="text-xs font-semibold text-slate-500 block mb-1">Start</label>
                    <input name="meeting_at" type="datetime-local" required class="w-full dash-input">
                </div>
                <div>
                    <label class="text-xs font-semibold text-slate-500 block mb-1">End</label>
                    <input name="meeting_end" type="datetime-local" class="w-full dash-input">
                </div>
                <div>
                    <label class="text-xs font-semibold text-slate-500 block mb-1">Location</label>
                    <input name="location" class="w-full dash-input">
                </div>
                <div>
                    <label class="text-xs font-semibold text-slate-500 block mb-1">Notes</label>
                    <textarea name="notes" rows="2" class="w-full dash-input"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" id="meetingCancel" class="px-4 py-2 rounded-lg bg-slate-100 text-slate-700 text-sm font-semibold hover:bg-slate-200">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-bold hover:bg-blue-700">Save</button>
                </div>
            </form>
            <p id="meetingMsg" class="mt-2 text-sm hidden"></p>
        </div>
    </div>        </div>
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
            var colors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#f97316', '#84cc16', '#ec4899', '#14b8a6'];
            deptRevenuePieChart = new Chart(canvas.getContext('2d'), {
                type: 'pie',
                data: {
                    labels: labels,
                    datasets: [{
                        data: data,
                        backgroundColor: labels.map(function(_, i) { return colors[i % colors.length]; }),
                        borderColor: '#ffffff',
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { color: '#64748b', boxWidth: 10, boxHeight: 10, padding: 12, font: { size: 11 } }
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

        // ---- Notification bell toggle ----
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
                        body: 'context=centre_head'
                    }).then(function() {
                        var b = document.getElementById('ch-notif-badge');
                        if (b) b.classList.add('hidden');
                        var hdr = document.getElementById('ch-notif-new-label');
                        if (hdr) {
                            hdr.textContent = 'All clear';
                            hdr.className = 'text-xs text-slate-400';
                        }
                    }).catch(function() {});
                }
            });
            document.addEventListener('click', function(e) {
                if (!panel.contains(e.target) && e.target !== btn) {
                    panel.classList.add('hidden');
                }
            });
            // Close when a notification link is clicked
            panel.querySelectorAll('a').forEach(function(a) {
                a.addEventListener('click', function() {
                    panel.classList.add('hidden');
                });
            });
        })();

    })();
    </script>
</body>
</html>

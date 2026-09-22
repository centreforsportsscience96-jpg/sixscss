<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

$eff_role = rbac_session_effective_role();
if (!isset($_SESSION['is_logged_in']) || !in_array($eff_role, ['Super Admin', 'Director'], true)) {
    http_response_code(403);
    exit('Unauthorized');
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    http_response_code(500);
    exit('Database connection failed.');
}
$conn->query("SET time_zone = '+05:30'");

require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
$super_admin_enabled = attendance_is_super_admin_enabled($conn);

$sa_roles_list = $super_admin_enabled
    ? "('Specialist', 'Admin', 'IT Support', 'Department Head', 'Centre Head', 'Frontdesk', 'Super Admin')"
    : "('Specialist', 'Admin', 'IT Support', 'Department Head', 'Centre Head', 'Frontdesk')";

$sa_excluded_list = $super_admin_enabled
    ? "('director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')"
    : "('director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')";

// Ensure holiday table exists (used to override Absent -> Holiday in dashboards/exports)
$conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
    holiday_date DATE NOT NULL,
    holiday_name VARCHAR(120) NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_holiday_date (holiday_date)
)");

$type = isset($_GET['type']) ? strtolower(trim((string)$_GET['type'])) : 'today';
$today = date('Y-m-d');
$requestedDate = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['date']) ? (string)$_GET['date'] : '';
$startDate = $today;
$endDate = $today;

if ($type === 'range') {
    $startDate = isset($_GET['start_date']) ? trim((string)$_GET['start_date']) : '';
    $endDate = isset($_GET['end_date']) ? trim((string)$_GET['end_date']) : '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        http_response_code(400);
        exit('Invalid date range.');
    }
    if ($startDate > $endDate) {
        $tmp = $startDate;
        $startDate = $endDate;
        $endDate = $tmp;
    }
} else {
    $type = 'today';
    if ($requestedDate !== '') {
        $today = $requestedDate;
        $startDate = $today;
        $endDate = $today;
    }
}

// Build all dates in the selected window as column headers.
$dateColumns = [];
$cursorDate = new DateTime($startDate);
$lastDate = new DateTime($endDate);
while ($cursorDate <= $lastDate) {
    $dateColumns[] = $cursorDate->format('Y-m-d');
    $cursorDate->modify('+1 day');
}

// Default Sundays (day=0 in PHP date('w')) should display as Sunday (not Absent) when not marked as holiday.
$sundaySet = [];
foreach ($dateColumns as $d) {
    $isSunday = date('w', strtotime($d)) === '0';
    if ($isSunday) $sundaySet[$d] = true;
}

// Optional suspension columns (added by it_dashboard.php).
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
$hasSuspendedCol = ($colChk && $colChk->num_rows > 0);
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended_at'");
$hasSuspendedAtCol = ($colChk && $colChk->num_rows > 0);
$suspendSelect = ($hasSuspendedCol ? ", COALESCE(u.suspended, 0) AS suspended" : ", 0 AS suspended")
    . ($hasSuspendedAtCol ? ", u.suspended_at" : ", NULL AS suspended_at");

if (!function_exists('clean_staff_display_name')) {
    function clean_staff_display_name(?string $name, ?string $username = ''): string
    {
        $n = trim((string)$name);
        if ($n === '' || strpos($n, '@') !== false) {
            $raw = ($n !== '' && strpos($n, '@') !== false) ? $n : (string)$username;
            $c = preg_replace('/@(css\.com|gmail\.com|ilitmysport\.com|[\w\.-]+)$/i', '', $raw);
            $c = preg_replace('/[._]+/', ' ', $c);
            $c = preg_replace('/[0-9]+/', '', $c);
            $c = trim($c);
            return $c !== '' ? ucwords($c) : 'Staff Member';
        }
        return $n;
    }
}

// Fetch all staff that should appear as rows.
$users = [];
$usersSql = "SELECT u.id AS user_id, u.username, u.active,
             COALESCE(
                 NULLIF(TRIM(up.full_name), ''),
                 NULLIF(TRIM((SELECT s.full_name FROM staff s WHERE s.user_id = u.id AND s.full_name != '' AND s.full_name NOT LIKE '%@%' LIMIT 1)), ''),
                 NULLIF(TRIM(u.full_name), ''),
                 NULLIF(TRIM((SELECT r.full_name FROM registrations r WHERE (r.id = u.registration_id OR r.email = u.username) AND r.full_name != '' AND r.full_name NOT LIKE '%@%' LIMIT 1)), '')
             ) AS staff_name,
             u.role $suspendSelect
             FROM users u
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE u.role IN {$sa_roles_list}
               AND (u.active IS NULL OR u.active != 0)
               AND u.username NOT LIKE 'INT%'
               AND LOWER(TRIM(COALESCE(u.role, ''))) NOT IN {$sa_excluded_list}
               AND (u.registration_id IS NULL OR u.registration_id = 0 OR u.registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))
             ORDER BY FIELD(u.role, 'Admin', 'Department Head', 'Frontdesk', 'Centre Head', 'Specialist', 'IT Support', 'Super Admin'), staff_name";
$usersRes = $conn->query($usersSql);
if ($usersRes) {
    $sa_bad_keys = ['director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users'];
    if (!$super_admin_enabled) {
        $sa_bad_keys[] = 'superadmin';
        $sa_bad_keys[] = 'super admin';
    }
    while ($u = $usersRes->fetch_assoc()) {
        if (isset($u['active']) && (int)$u['active'] === 0) {
            continue;
        }
        $u['staff_name'] = clean_staff_display_name($u['staff_name'] ?? '', $u['username'] ?? '');
        $sname = strtoupper(trim((string)($u['staff_name'] ?? '')));
        $uname = strtoupper(trim((string)($u['username'] ?? '')));
        if (strpos($sname, 'INT') === 0 || strpos($uname, 'INT') === 0 || in_array(strtolower($u['role'] ?? ''), $sa_bad_keys, true)) {
            continue;
        }
        // Suspended users are completely excluded from the exported report.
        if (!empty($u['suspended'])) {
            continue;
        }
        $users[] = $u;
    }
}

// Fetch attendance once and map as user_id + date => "Status (start time)".
$attendanceMap = [];
$attSql = "SELECT sa.user_id, sa.attendance_date, sa.start_ts, sa.status
           FROM staff_attendance sa
           INNER JOIN users u ON u.id = sa.user_id
           WHERE sa.attendance_date BETWEEN ? AND ?
             AND u.role IN {$sa_roles_list}";

$firstInTimes = [];
$specLogTbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance_log'");
if ($specLogTbl && $specLogTbl->num_rows > 0) {
    $specLogQuery = "SELECT user_id, attendance_date, MIN(logged_at) AS first_in 
                     FROM specialist_attendance_log 
                     WHERE attendance_date BETWEEN ? AND ?
                       AND action IN ('start_in_office', 'start_out_of_office', 'switch_in_office')
                     GROUP BY user_id, attendance_date";
    $stLog = $conn->prepare($specLogQuery);
    if ($stLog) {
        $stLog->bind_param("ss", $startDate, $endDate);
        $stLog->execute();
        $resLog = $stLog->get_result();
        while ($row = $resLog->fetch_assoc()) {
            $uid = (int)$row['user_id'];
            $d = $row['attendance_date'];
            $firstInTimes[$uid][$d] = $row['first_in'];
        }
        $stLog->close();
    }
}
$staffLogTbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
if ($staffLogTbl && $staffLogTbl->num_rows > 0) {
    $staffLogQuery = "SELECT user_id, attendance_date, MIN(logged_at) AS first_in 
                     FROM staff_attendance_log 
                     WHERE attendance_date BETWEEN ? AND ?
                       AND action IN ('start_in_office', 'start_out_of_office', 'switch_in_office')
                     GROUP BY user_id, attendance_date";
    $stLog = $conn->prepare($staffLogQuery);
    if ($stLog) {
        $stLog->bind_param("ss", $startDate, $endDate);
        $stLog->execute();
        $resLog = $stLog->get_result();
        while ($row = $resLog->fetch_assoc()) {
            $uid = (int)$row['user_id'];
            $d = $row['attendance_date'];
            if (!isset($firstInTimes[$uid][$d]) || $row['first_in'] < $firstInTimes[$uid][$d]) {
                $firstInTimes[$uid][$d] = $row['first_in'];
            }
        }
        $stLog->close();
    }
}

$stmt = $conn->prepare($attSql);
if ($stmt) {
    $stmt->bind_param("ss", $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $uid = (int)$row['user_id'];
        $d = (string)$row['attendance_date'];
        $status = trim((string)($row['status'] ?? 'Absent'));
        $resolved_start = $firstInTimes[$uid][$d] ?? $row['start_ts'];
        $startTime = !empty($resolved_start) ? date('g:i A', strtotime((string)$resolved_start)) : '';
        $cellValue = $status;
        if ($startTime !== '') {
            $cellValue .= ' (' . $startTime . ')';
        }
        if (!isset($attendanceMap[$uid])) $attendanceMap[$uid] = [];
        $attendanceMap[$uid][$d] = $cellValue;
    }
    $stmt->close();
}

// Fetch holidays in the same window to override "Absent" cells.
$holidaySet = [];
$holStmt = $conn->prepare("SELECT holiday_date FROM staff_holidays WHERE holiday_date BETWEEN ? AND ?");
if ($holStmt) {
    $holStmt->bind_param("ss", $startDate, $endDate);
    $holStmt->execute();
    $holRes = $holStmt->get_result();
    while ($hrow = $holRes->fetch_assoc()) {
        $d = (string)$hrow['holiday_date'];
        if ($d !== '') $holidaySet[$d] = true;
    }
    $holStmt->close();
}

$filename = $type === 'range'
    ? "staff_attendance_{$startDate}_to_{$endDate}.xls"
    : "staff_attendance_{$today}.xls";

header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');
header("Pragma: no-cache");
header("Expires: 0");
echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <style>
        table { border-collapse: collapse; }
        td, th { border: 1px solid #000000; padding: 6px 8px; font-family: 'Calibri', sans-serif; font-size: 10pt; vertical-align: middle; }
        .header-row { background-color: #335b8e; color: #ffffff; font-weight: bold; text-align: center; font-size: 12pt; }
        .date-header { background-color: #fce4d6; font-weight: bold; text-align: center; }
        .name-cell { font-weight: bold; background-color: #f2f2f2; }
        .sun-cell { color: #ff0000; text-align: center; font-weight: bold; background-color: #fff2cc; }
        .hol-cell { color: #d97706; text-align: center; font-weight: bold; background-color: #fef3c7; }
        .absent-cell { color: #dc2626; text-align: center; font-weight: bold; }
        .present-cell { color: #166534; text-align: center; font-weight: bold; }
        .status-cell { text-align: center; }
    </style>
</head>
<body>
    <table>
        <tr>
            <th colspan="<?php echo count($dateColumns) + 1; ?>" class="header-row">Staff Attendance Report</th>
        </tr>
        <tr>
            <th class="date-header">Staff Name (Role)</th>
            <?php foreach ($dateColumns as $d): ?>
                <th class="date-header"><?php echo date('d/m/Y', strtotime($d)); ?></th>
            <?php endforeach; ?>
        </tr>
        <?php foreach ($users as $u):
            $uid = (int)$u['user_id'];
            $roleLabel = ((string)$u['role'] === 'IT Support') ? 'IT Control' : (string)$u['role'];
            $suspendCutoff = $u['suspend_cutoff'] ?? null;
        ?>
        <tr>
            <td class="name-cell"><?php echo htmlspecialchars((string)$u['staff_name'] . ' (' . $roleLabel . ')'); ?></td>
            <?php foreach ($dateColumns as $d):
                if ($suspendCutoff !== null && $d >= $suspendCutoff) {
                    echo "<td class=\"status-cell\">&mdash;</td>";
                    continue;
                }
                $cell = $attendanceMap[$uid][$d] ?? 'Absent';
                $cellClass = "present-cell";
                if ($cell === 'Absent') {
                    if (!empty($holidaySet[$d])) {
                        $cell = 'Holiday';
                        $cellClass = 'hol-cell';
                    } elseif (!empty($sundaySet[$d])) {
                        $cell = 'Sunday';
                        $cellClass = 'sun-cell';
                    } else {
                        $cellClass = 'absent-cell';
                    }
                }
                echo "<td class=\"$cellClass\">" . htmlspecialchars($cell) . "</td>";
            endforeach; ?>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>
<?php
$conn->close();
exit;

?>

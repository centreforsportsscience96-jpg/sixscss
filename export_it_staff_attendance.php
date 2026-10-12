<?php
/**
 * CSV export of Admin/Staff attendance for a date (opens in Excel).
 */
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

if (!rbac_session_has_it_console_access()) {
    header('HTTP/1.1 403 Forbidden');
    exit('Forbidden');
}

$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('Database error');
}
$conn->query("SET time_zone = '+05:30'");
$tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
$has_table = ($tbl && $tbl->num_rows > 0);

require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
$super_admin_enabled = attendance_is_super_admin_enabled($conn);

$sa_roles_list = $super_admin_enabled
    ? "('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'IT Support', 'IT', 'Centre Head', 'Super Admin')"
    : "('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'IT Support', 'IT', 'Centre Head')";

$sa_excluded_list = $super_admin_enabled
    ? "('director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')"
    : "('director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')";

// Exclude users suspended on or before the reported date (active only until suspension).
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
$has_suspended_col = ($colChk && $colChk->num_rows > 0);
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended_at'");
$has_suspended_at_col = ($colChk && $colChk->num_rows > 0);
$suspend_clause = '';
if ($has_suspended_col) {
    $suspend_clause = " AND COALESCE(u.suspended, 0) = 0";
}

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

$list = [];
if ($has_table) {
$sql = "SELECT u.id AS user_id, u.username, u.role, u.active,
        COALESCE(
            NULLIF(TRIM(up.full_name), ''),
            NULLIF(TRIM((SELECT s.full_name FROM staff s WHERE s.user_id = u.id AND s.full_name != '' AND s.full_name NOT LIKE '%@%' LIMIT 1)), ''),
            NULLIF(TRIM(u.full_name), ''),
            NULLIF(TRIM((SELECT r.full_name FROM registrations r WHERE (r.id = u.registration_id OR r.email = u.username) AND r.full_name != '' AND r.full_name NOT LIKE '%@%' LIMIT 1)), '')
        ) AS staff_name,
        sa.attendance_date, sa.start_ts, sa.end_ts, sa.status
        FROM users u
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = ?
        WHERE u.role IN {$sa_roles_list}
        AND (u.active IS NULL OR u.active != 0)
        AND u.username NOT LIKE 'INT%'
        AND LOWER(TRIM(COALESCE(u.role, ''))) NOT IN {$sa_excluded_list}
        AND (u.registration_id IS NULL OR u.registration_id = 0 OR u.registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))
        $suspend_clause
        ORDER BY FIELD(u.role, 'Admin', 'Frontdesk', 'Department Head', 'Specialist', 'IT Support', 'Centre Head', 'Super Admin'), staff_name";

$firstInTimes = [];
$specLogTbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance_log'");
if ($specLogTbl && $specLogTbl->num_rows > 0) {
    $specLogQuery = "SELECT user_id, MIN(logged_at) AS first_in 
                     FROM specialist_attendance_log 
                     WHERE attendance_date = ?
                       AND action IN ('start_in_office', 'start_out_of_office', 'switch_in_office')
                     GROUP BY user_id";
    $stLog = $conn->prepare($specLogQuery);
    if ($stLog) {
        $stLog->bind_param("s", $date_filter);
        $stLog->execute();
        $resLog = $stLog->get_result();
        while ($row = $resLog->fetch_assoc()) {
            $uid = (int)$row['user_id'];
            $firstInTimes[$uid] = $row['first_in'];
        }
        $stLog->close();
    }
}
$staffLogTbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
if ($staffLogTbl && $staffLogTbl->num_rows > 0) {
    $staffLogQuery = "SELECT user_id, MIN(logged_at) AS first_in 
                     FROM staff_attendance_log 
                     WHERE attendance_date = ?
                       AND action IN ('start_in_office', 'start_out_of_office', 'switch_in_office')
                     GROUP BY user_id";
    $stLog = $conn->prepare($staffLogQuery);
    if ($stLog) {
        $stLog->bind_param("s", $date_filter);
        $stLog->execute();
        $resLog = $stLog->get_result();
        while ($row = $resLog->fetch_assoc()) {
            $uid = (int)$row['user_id'];
            if (!isset($firstInTimes[$uid]) || $row['first_in'] < $firstInTimes[$uid]) {
                $firstInTimes[$uid] = $row['first_in'];
            }
        }
        $stLog->close();
    }
}

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("s", $date_filter);
    $stmt->execute();
    $res = $stmt->get_result();
    $sa_bad_keys = ['director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users'];
    if (!$super_admin_enabled) {
        $sa_bad_keys[] = 'superadmin';
        $sa_bad_keys[] = 'super admin';
    }
    while ($row = $res->fetch_assoc()) {
        if (isset($row['active']) && (int)$row['active'] === 0) {
            continue;
        }
        $row['staff_name'] = clean_staff_display_name($row['staff_name'] ?? '', $row['username'] ?? '');
        $uname = strtoupper(trim((string)($row['username'] ?? '')));
        $sname = strtoupper(trim((string)($row['staff_name'] ?? '')));
        if (strpos($uname, 'INT') === 0 || strpos($sname, 'INT') === 0 || in_array(strtolower($row['role'] ?? ''), $sa_bad_keys, true)) {
            continue;
        }
        if ($row['status'] === null) {
            $row['status'] = 'Absent';
        }
        $list[] = $row;
    }
    $stmt->close();
}
}
$conn->close();

$filename = 'staff_attendance_' . $date_filter . '.xls';
header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');
header("Pragma: no-cache");
header("Expires: 0");
echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel

$date_disp = date('M j, Y', strtotime($date_filter));
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <style>
        table { border-collapse: collapse; width: 100%; }
        td, th { border: 1px solid #000000; padding: 6px 10px; font-family: 'Calibri', sans-serif; font-size: 10pt; vertical-align: middle; }
        .header-row { background-color: #335b8e; color: #ffffff; font-weight: bold; text-align: center; font-size: 12pt; }
        .col-header { background-color: #fce4d6; font-weight: bold; text-align: center; }
        .status-present { color: #2e7d32; font-weight: bold; text-align: center; }
        .status-absent { color: #c62828; font-weight: bold; text-align: center; }
        .text-center { text-align: center; }
    </style>
</head>
<body>
    <table>
        <tr>
            <th colspan="6" class="header-row">Staff Attendance Report — <?php echo htmlspecialchars($date_disp); ?></th>
        </tr>
        <tr>
            <th class="col-header">Staff Name</th>
            <th class="col-header">Role</th>
            <th class="col-header">Date</th>
            <th class="col-header">Start Time</th>
            <th class="col-header">End Time</th>
            <th class="col-header">Status</th>
        </tr>
        <?php foreach ($list as $r):
            $uid = (int)($r['user_id'] ?? 0);
            $resolved_start = $firstInTimes[$uid] ?? $r['start_ts'];
            $start = '';
            if (!empty($resolved_start)) {
                $start = date('g:i A', strtotime($resolved_start));
            }
            $end = '';
            $end_ts = isset($r['end_ts']) ? trim((string)$r['end_ts']) : '';
            if ($end_ts !== '' && strtotime($end_ts) !== false) {
                $end = date('g:i A', strtotime($end_ts));
            }
            $status = $r['status'] ?? 'Absent';
            $statusClass = strtolower($status) === 'present' ? 'status-present' : 'status-absent';
        ?>
        <tr>
            <td><strong><?php echo htmlspecialchars($r['staff_name'] ?? ''); ?></strong></td>
            <td class="text-center"><?php echo htmlspecialchars($r['role'] ?? ''); ?></td>
            <td class="text-center"><?php echo htmlspecialchars($date_disp); ?></td>
            <td class="text-center"><?php echo htmlspecialchars($start); ?></td>
            <td class="text-center"><?php echo htmlspecialchars($end); ?></td>
            <td class="<?php echo $statusClass; ?>"><?php echo htmlspecialchars($status); ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>
<?php
exit;


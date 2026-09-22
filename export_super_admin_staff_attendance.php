<?php
/**
 * CSV export — Super Admin Staff Attendance (same scope as super_admin_staff_attendance.php).
 */
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || !in_array(rbac_session_effective_role(), ['Super Admin', 'Director'], true)) {
    header('HTTP/1.1 403 Forbidden');
    exit('Forbidden');
}

$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('Database error');
}
$conn->query("SET time_zone = '+05:30'");

require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
$super_admin_enabled = attendance_is_super_admin_enabled($conn);

$sa_roles_clause = $super_admin_enabled
    ? "('specialist', 'itsupport', 'it', 'admin', 'departmenthead', 'centrehead', 'adminfrontdesk', 'frontdesk', 'superadmin', 'hod', 'centerhead')"
    : "('specialist', 'itsupport', 'it', 'admin', 'departmenthead', 'centrehead', 'adminfrontdesk', 'frontdesk', 'hod', 'centerhead')";

$sa_excluded_clause = $super_admin_enabled
    ? "('director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')"
    : "('director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')";

$tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
$has_table = ($tbl && $tbl->num_rows > 0);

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
    $has_log_table = false;
    $log_tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
    if ($log_tbl && $log_tbl->num_rows > 0) {
        $has_log_table = true;
    }

    $log_join = "";
    if ($has_log_table) {
        $log_join = "LEFT JOIN (
            SELECT user_id, 
                   MIN(CASE WHEN action IN ('start_in_office', 'start_out_of_office', 'switch_in_office') THEN logged_at END) as first_in,
                   MAX(CASE WHEN action IN ('switch_out_of_office', 'end_of_day') THEN logged_at END) as last_out
            FROM staff_attendance_log
            WHERE attendance_date = ?
            GROUP BY user_id
        ) sal ON sal.user_id = u.id";
    }
    $sql = "SELECT u.id AS user_id, u.username,
        COALESCE(NULLIF(TRIM(u.role), ''), (SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1)) AS role,
        COALESCE(
            NULLIF(TRIM(up.full_name), ''),
            NULLIF(TRIM((SELECT s.full_name FROM staff s WHERE s.user_id = u.id AND s.full_name != '' AND s.full_name NOT LIKE '%@%' LIMIT 1)), ''),
            NULLIF(TRIM(u.full_name), ''),
            NULLIF(TRIM((SELECT r.full_name FROM registrations r WHERE (r.id = u.registration_id OR r.email = u.username) AND r.full_name != '' AND r.full_name NOT LIKE '%@%' LIMIT 1)), '')
        ) AS staff_name,
        COALESCE(sa.attendance_date, spa.attendance_date) AS attendance_date,
        COALESCE(
            " . ($has_log_table ? "sal.first_in," : "") . "
            CASE
                WHEN LOWER(REPLACE(TRIM(COALESCE(NULLIF(TRIM(u.role), ''), (SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1))), ' ', '')) IN ('specialist', 'departmenthead', 'centrehead') AND spa.user_id IS NOT NULL THEN spa.start_ts
                ELSE sa.start_ts
            END
        ) AS start_ts,
        COALESCE(
            " . ($has_log_table ? "sal.last_out," : "") . "
            CASE
                WHEN LOWER(REPLACE(TRIM(COALESCE(NULLIF(TRIM(u.role), ''), (SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1))), ' ', '')) IN ('specialist', 'departmenthead', 'centrehead') AND spa.user_id IS NOT NULL THEN spa.end_ts
                ELSE sa.end_ts
            END
        ) AS end_ts,
        CASE
            WHEN LOWER(REPLACE(TRIM(COALESCE(NULLIF(TRIM(u.role), ''), (SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1))), ' ', '')) IN ('specialist', 'departmenthead', 'centrehead') AND spa.user_id IS NOT NULL THEN IF(spa.start_type = 'leave', 'On Leave', 'Present')
            ELSE sa.status
        END AS status,
        CASE
            WHEN LOWER(REPLACE(TRIM(COALESCE(NULLIF(TRIM(u.role), ''), (SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1))), ' ', '')) IN ('specialist', 'departmenthead', 'centrehead') AND spa.user_id IS NOT NULL THEN spa.start_type
            ELSE sa.start_type
        END AS start_type,
        sa.location, sa.reason, sa.location_name, sa.lat, sa.lng, sa.accuracy, sa.is_verified
            FROM users u
            LEFT JOIN user_profiles up ON up.user_id = u.id
            LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = ?
            LEFT JOIN specialist_attendance spa ON spa.user_id = u.id AND spa.attendance_date = ?
            $log_join
            WHERE LOWER(REPLACE(REPLACE(TRIM(COALESCE(NULLIF(TRIM(u.role), ''), (SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1))), ' ', ''), '/', '')) IN {$sa_roles_clause}
            AND (u.active IS NULL OR u.active != 0)
            AND u.username NOT LIKE 'INT%'
            AND LOWER(TRIM(COALESCE(u.role, ''))) NOT IN {$sa_excluded_clause}
            AND (u.registration_id IS NULL OR u.registration_id = 0 OR u.registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))
            $suspend_clause
            ORDER BY FIELD(LOWER(REPLACE(REPLACE(TRIM(COALESCE(NULLIF(TRIM(u.role), ''), (SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1), '')), ' ', ''), '/', '')), 'itsupport', 'it', 'admin', 'accountant', 'adminfrontdesk', 'departmenthead', 'centrehead', 'frontdesk', 'specialist', 'superadmin'), COALESCE(NULLIF(TRIM((SELECT s.full_name FROM staff s WHERE s.user_id = u.id AND s.full_name != '' LIMIT 1)), ''), NULLIF(TRIM(up.full_name), ''), u.username)";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($has_log_table) {
            $stmt->bind_param('sss', $date_filter, $date_filter, $date_filter);
        } else {
            $stmt->bind_param('ss', $date_filter, $date_filter);
        }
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
            $sname = strtoupper(trim((string)($row['staff_name'] ?? '')));
            $uname = strtoupper(trim((string)($row['username'] ?? '')));
            if (strpos($sname, 'INT') === 0 || strpos($uname, 'INT') === 0 || in_array(strtolower($row['role'] ?? ''), $sa_bad_keys, true)) {
                continue;
            }
            $roleVisible = trim((string)($row['role'] ?? ''));
            
            // Canonical role
            $roleCanonical = $roleVisible;
            if ($roleVisible === 'Super Admin') {
                if (!$super_admin_enabled) {
                    continue;
                }
                $roleCanonical = 'Super Admin';
            } elseif ($roleVisible === 'Frontdesk' || $roleVisible === 'Department Head' || $roleVisible === 'Centre Head') {
                $roleCanonical = 'Specialist';
            } elseif ($roleVisible === 'IT' || $roleVisible === 'IT Support') {
                $roleCanonical = 'IT Support';
            } elseif ($roleVisible === 'Admin') {
                $roleCanonical = 'Admin';
            }
            
            if (!in_array($roleCanonical, ['Admin', 'Specialist', 'IT Support', 'Super Admin'], true)) {
                continue;
            }
            
            $row['role'] = $roleCanonical;
            if ($row['status'] === null) {
                $row['status'] = 'Absent';
            }
            $list[] = $row;
        }
        $stmt->close();
    }
}

// Sort the list by Role (Admin -> Specialist -> IT Support)
usort($list, function($a, $b) {
    $order = ['Admin' => 1, 'Specialist' => 2, 'IT Support' => 3];
    $weightA = $order[$a['role']] ?? 4;
    $weightB = $order[$b['role']] ?? 4;
    if ($weightA === $weightB) {
        return strcmp($a['staff_name'], $b['staff_name']);
    }
    return $weightA <=> $weightB;
});

require_once __DIR__ . '/includes/super_admin_staff_out_in_helper.php';
$out_in_map = super_admin_fetch_out_in_map($conn, $list, $date_filter);
$conn->close(); // map includes start_of_day for Start Time column

$filename = 'staff_attendance_super_admin_' . $date_filter . '.xls';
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
            <th colspan="8" class="header-row">Super Admin Staff Attendance Report — <?php echo htmlspecialchars($date_disp); ?></th>
        </tr>
        <tr>
            <th class="col-header">Staff Name</th>
            <th class="col-header">Role</th>
            <th class="col-header">Date</th>
            <th class="col-header">Start Time</th>
            <th class="col-header">Out Office</th>
            <th class="col-header">In Office</th>
            <th class="col-header">End Time</th>
            <th class="col-header">Status</th>
        </tr>
        <?php foreach ($list as $r):
            $uid = (int)($r['user_id'] ?? 0);
            $oi = $out_in_map[$uid] ?? ['out_office' => '', 'in_office' => '', 'start_of_day' => ''];
            $role_disp = ($r['role'] ?? '') === 'IT Support' ? 'IT Control' : ($r['role'] ?? '');
            $start = super_admin_display_start_time($r, $oi);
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
            <td class="text-center"><?php echo htmlspecialchars($role_disp); ?></td>
            <td class="text-center"><?php echo htmlspecialchars($date_disp); ?></td>
            <td class="text-center"><?php echo htmlspecialchars($start); ?></td>
            <td class="text-center"><?php echo htmlspecialchars($oi['out_office']); ?></td>
            <td class="text-center"><?php echo htmlspecialchars($oi['in_office']); ?></td>
            <td class="text-center"><?php echo htmlspecialchars($end); ?></td>
            <td class="<?php echo $statusClass; ?>"><?php echo htmlspecialchars($status); ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>
<?php
exit;


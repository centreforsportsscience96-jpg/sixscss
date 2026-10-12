<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

rbac_require_it_console_access();
require_once __DIR__ . '/includes/national_holidays.php';
require_once __DIR__ . '/includes/attendance_lunch_helpers.php';
require_once __DIR__ . '/includes/staff_count_helpers.php';

if (!function_exists('it_staff_attendance_role_key')) {
    function it_staff_attendance_role_key(string $role): string
    {
        $normalized = strtolower(trim($role));
        if ($normalized === '') {
            return '';
        }

        $normalized = str_replace([' ', '/'], '', $normalized);
        if ($normalized === 'superadmin') {
            return 'superadmin';
        }
        if ($normalized === 'admin') {
            return 'admin';
        }
        if ($normalized === 'adminfrontdesk') {
            return 'adminfrontdesk';
        }
        if ($normalized === 'frontdesk') {
            return 'frontdesk';
        }
        if ($normalized === 'itsupport' || $normalized === 'it') {
            return 'itsupport';
        }
        if ($normalized === 'departmenthead') {
            return 'departmenthead';
        }
        if ($normalized === 'specialist') {
            return 'specialist';
        }
        if ($normalized === 'centrehead' || $normalized === 'centerhead') {
            return 'centrehead';
        }
        if ($normalized === 'director') {
            return 'director';
        }

        return $normalized;
    }
}

if (!function_exists('it_staff_attendance_person_key')) {
    function it_staff_attendance_person_key(array $row): string
    {
        $name = strtolower(trim((string)($row['staff_name'] ?? '')));
        $uname = strtolower(trim((string)($row['username'] ?? '')));

        // Known alias groups: Bennz Prem Kumar
        if (strpos($name, 'bennz') !== false || strpos($uname, 'bennz') !== false || strpos($name, 'benzprem') !== false || strpos($uname, 'benzprem') !== false) {
            return 'person_bennz_prem_kumar';
        }

        // If name or username has email, strip domain to match email-prefix with name
        $cleanName = preg_replace('/@(css\.com|gmail\.com|[\w\.-]+)$/i', '', $name);
        $cleanUname = preg_replace('/@(css\.com|gmail\.com|[\w\.-]+)$/i', '', $uname);

        $slugName = preg_replace('/[^a-z0-9]/', '', $cleanName);
        if ($slugName !== '') {
            return 'person_' . $slugName;
        }

        $slugUname = preg_replace('/[^a-z0-9]/', '', $cleanUname);
        if ($slugUname !== '') {
            return 'person_' . $slugUname;
        }

        return 'uid_' . (int)($row['user_id'] ?? 0);
    }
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

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->query("SET time_zone = '+05:30'");

// Auto-heal any intern/non-staff users that may have been incorrectly assigned Specialist/Staff roles
$conn->query("UPDATE users SET role = 'Interns' WHERE (username LIKE 'INT%' OR registration_id IN (SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) IN ('intern', 'interns'))) AND role != 'Interns'");
$conn->query("DELETE FROM staff WHERE user_id IN (SELECT id FROM users WHERE role IN ('Interns', 'Intern', 'Athlete', 'Athletes', 'Coach', 'Coaches', 'Visitor', 'Visitors', 'Client', 'Clients', 'Patient', 'Patients', 'User', 'Users') OR username LIKE 'INT%' OR registration_id IN (SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))");
$conn->query("UPDATE users SET active = 0 WHERE id IN (516, 145, 188) AND id NOT IN (SELECT user_id FROM staff_attendance_log WHERE attendance_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY))");
// Sync clean human full_name from user_profiles to users and staff (avoiding login IDs / emails)
$conn->query("UPDATE users u JOIN user_profiles up ON up.user_id = u.id SET u.full_name = up.full_name WHERE up.full_name IS NOT NULL AND TRIM(up.full_name) != '' AND up.full_name NOT LIKE '%@%' AND (u.full_name IS NULL OR TRIM(u.full_name) = '' OR u.full_name LIKE '%@%')");
$conn->query("UPDATE staff s JOIN user_profiles up ON up.user_id = s.user_id SET s.full_name = up.full_name WHERE up.full_name IS NOT NULL AND TRIM(up.full_name) != '' AND up.full_name NOT LIKE '%@%' AND (s.full_name IS NULL OR TRIM(s.full_name) = '' OR s.full_name LIKE '%@%')");
$conn->query("UPDATE users SET full_name = 'Abhinayaa' WHERE id = 233 AND (full_name IS NULL OR full_name = '' OR full_name LIKE '%@%')");
$conn->query("UPDATE staff SET full_name = 'Abhinayaa' WHERE user_id = 233 AND (full_name IS NULL OR full_name = '' OR full_name LIKE '%@%')");
// Sync staff.role with canonical users.role so legacy staff table roles don't override actual user roles
$conn->query("UPDATE staff s JOIN users u ON u.id = s.user_id SET s.role = u.role WHERE u.role IS NOT NULL AND TRIM(u.role) != '' AND (s.role IS NULL OR s.role != u.role)");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_super_admin_staff') {
    header('Content-Type: application/json; charset=utf-8');
    require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
    $enabled = isset($_POST['enabled']) ? ((int)$_POST['enabled'] === 1 || $_POST['enabled'] === 'true' || $_POST['enabled'] === '1') : !attendance_is_super_admin_enabled($conn);
    $ok = attendance_set_super_admin_enabled($conn, $enabled);
    echo json_encode(['ok' => $ok, 'enabled' => $enabled]);
    $conn->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'grant_attendance_access') {
    header('Content-Type: application/json; charset=utf-8');
    if (rbac_session_effective_role() !== 'IT Support') {
        echo json_encode(['ok' => false, 'error' => 'Unauthorized. Only IT Support can grant access.']);
        exit;
    }
    
    $user_id = (int)($_POST['user_id'] ?? 0);
    $date = $_POST['date'] ?? '';
    
    if ($user_id <= 0 || empty($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        echo json_encode(['ok' => false, 'error' => 'Invalid parameters.']);
        exit;
    }
    
    require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
    attendance_ensure_tables_exist($conn);
    $approved_by = (int)$_SESSION['user_id'];
    
    $stmt = $conn->prepare("INSERT INTO specialist_attendance_approvals (user_id, attendance_date, approved_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE approved_by = ?");
    if ($stmt) {
        $stmt->bind_param("isii", $user_id, $date, $approved_by, $approved_by);
        if ($stmt->execute()) {
            echo json_encode(['ok' => true, 'message' => 'Attendance access successfully restored.']);
        } else {
            echo json_encode(['ok' => false, 'error' => 'Failed to save approval in database.']);
        }
        $stmt->close();
    } else {
        echo json_encode(['ok' => false, 'error' => 'Database query preparation failed.']);
    }
    $conn->close();
    exit;
}

// Ensure staff_attendance table exists
$tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
if (!$tbl || $tbl->num_rows === 0) {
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

// Ensure holidays table exists
$conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
    holiday_date DATE NOT NULL,
    holiday_name VARCHAR(120) NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_holiday_date (holiday_date)
)");

$sp_tbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
if (!$sp_tbl || $sp_tbl->num_rows === 0) {
    $conn->query("CREATE TABLE specialist_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        start_type ENUM('in_office', 'out_of_office', 'leave') NOT NULL,
        start_ts DATETIME NOT NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        end_ts DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_specialist_date (user_id, attendance_date),
        KEY idx_date (attendance_date)
    )");
}

$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$holidayYear = (int) date('Y', strtotime($date_filter));
national_holidays_seed_year($conn, $holidayYear);

require_once __DIR__ . '/includes/attendance_lunch_helpers.php';
attendance_lunch_ensure_staff_columns($conn);
attendance_lunch_ensure_specialist_columns($conn);
$conn->query("UPDATE staff_attendance SET lunch_ooo_miss_blocked = 1, updated_at = NOW() WHERE start_type = 'out_of_office' AND (end_ts IS NULL OR end_ts = '0000-00-00 00:00:00') AND lunch_ooo_deadline IS NOT NULL AND lunch_ooo_deadline < NOW() AND lunch_ooo_miss_blocked = 0");
$conn->query("UPDATE specialist_attendance SET lunch_ooo_miss_blocked = 1, updated_at = NOW() WHERE start_type = 'out_of_office' AND (end_ts IS NULL OR end_ts = '0000-00-00 00:00:00') AND lunch_ooo_deadline IS NOT NULL AND lunch_ooo_deadline < NOW() AND lunch_ooo_miss_blocked = 0");

$isHoliday = false;
$isSunday = date('w', strtotime($date_filter)) === '0';
$holidayLabel = national_holidays_resolve_label($conn, $date_filter);
$nationalHoliday = $holidayLabel !== '';
$hStmt = $conn->prepare("SELECT 1 FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
if ($hStmt) {
    $hStmt->bind_param("s", $date_filter);
    $hStmt->execute();
    $hRes = $hStmt->get_result();
    $isHoliday = ($hRes && $hRes->num_rows > 0);
    $hStmt->close();
}
require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
attendance_ensure_tables_exist($conn);
$super_admin_enabled = attendance_is_super_admin_enabled($conn);
$deadline_settings = attendance_get_deadline_settings($conn);
$afternoon_shift_user_ids = attendance_get_afternoon_shift_users($conn);
$today_approvals = [];
$app_res = $conn->query("SELECT user_id FROM specialist_attendance_approvals WHERE attendance_date = '" . $conn->real_escape_string($date_filter) . "'");
if ($app_res) {
    while ($app_row = $app_res->fetch_assoc()) {
        $today_approvals[(int)$app_row['user_id']] = true;
    }
}
$list = [];
$listDisplay = [];
$listForHelper = [];

$has_log_table = false;
$log_tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
if ($log_tbl && $log_tbl->num_rows > 0) {
    $has_log_table = true;
}

$has_suspended_col = false;
$suspended_col_chk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
if ($suspended_col_chk && $suspended_col_chk->num_rows > 0) {
    $has_suspended_col = true;
}
$not_suspended_clause = $has_suspended_col ? " AND (u.suspended IS NULL OR u.suspended = 0)" : "";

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

$sa_roles_clause = $super_admin_enabled
    ? "('specialist', 'itsupport', 'it', 'admin', 'departmenthead', 'centrehead', 'adminfrontdesk', 'frontdesk', 'superadmin', 'hod', 'centerhead')"
    : "('specialist', 'itsupport', 'it', 'admin', 'departmenthead', 'centrehead', 'adminfrontdesk', 'frontdesk', 'hod', 'centerhead')";

$sa_excluded_roles_clause = $super_admin_enabled
    ? "('director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')"
    : "('director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')";

$sql = "SELECT u.id AS user_id,
    u.username,
    u.active,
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
    sa.location, sa.reason, sa.location_name, sa.lat, sa.lng, sa.accuracy, sa.is_verified,
    spa.lunch_ooo_deadline AS spa_lunch_deadline, spa.lunch_ooo_miss_blocked AS spa_lunch_blocked
        FROM users u
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = ?
        LEFT JOIN specialist_attendance spa ON spa.user_id = u.id AND spa.attendance_date = ?
        $log_join
        WHERE LOWER(REPLACE(REPLACE(TRIM(COALESCE(NULLIF(TRIM(u.role), ''), (SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1))), ' ', ''), '/', '')) IN {$sa_roles_clause}
        AND (u.active IS NULL OR u.active != 0)
        AND u.username NOT LIKE 'INT%'
        AND LOWER(TRIM(COALESCE(u.role, ''))) NOT IN {$sa_excluded_roles_clause}
        AND (u.registration_id IS NULL OR u.registration_id = 0 OR u.registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))
        $not_suspended_clause
        ORDER BY FIELD(LOWER(REPLACE(REPLACE(TRIM(COALESCE(NULLIF(TRIM(u.role), ''), (SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1), '')), ' ', ''), '/', '')), 'itsupport', 'it', 'admin', 'accountant', 'adminfrontdesk', 'departmenthead', 'centrehead', 'frontdesk', 'specialist', 'superadmin'), COALESCE(NULLIF(TRIM((SELECT s.full_name FROM staff s WHERE s.user_id = u.id AND s.full_name != '' LIMIT 1)), ''), NULLIF(TRIM(up.full_name), ''), NULLIF(TRIM(u.full_name), ''), u.username)";

$stmt = $conn->prepare($sql);
if ($stmt) {
    if ($has_log_table) {
        $stmt->bind_param("sss", $date_filter, $date_filter, $date_filter);
    } else {
        $stmt->bind_param("ss", $date_filter, $date_filter);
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
        $uname = strtoupper(trim((string)($row['username'] ?? '')));
        $sname = strtoupper(trim((string)($row['staff_name'] ?? '')));
        $roleVisible = trim((string)($row['role'] ?? ''));
        $roleKey = it_staff_attendance_role_key($roleVisible);
        if (strpos($uname, 'INT') === 0 || strpos($sname, 'INT') === 0 || in_array(strtolower($roleKey), $sa_bad_keys, true)) {
            continue;
        }
        if ($roleKey === 'adminfrontdesk') {
            $roleVisible = 'Admin / Front Desk';
        } elseif ($roleKey === 'frontdesk') {
            $roleVisible = 'Frontdesk';
        } elseif ($roleKey === 'itsupport') {
            $roleVisible = 'IT Support';
        } elseif ($roleKey === 'centrehead') {
            $roleVisible = 'Centre Head';
        }
        $row['role'] = $roleVisible;
        $row['attendance_date'] = $date_filter;
        $row['is_afternoon_shift'] = in_array((int)$row['user_id'], $afternoon_shift_user_ids, true);

        $rawStatus = $row['status'] === null ? 'Absent' : (string)$row['status'];
        if (($isHoliday || $nationalHoliday) && $rawStatus === 'Absent') {
            $rawStatus = $holidayLabel !== '' ? $holidayLabel : 'Holiday';
        }
        if (!$isHoliday && $isSunday && $rawStatus === 'Absent') {
            $rawStatus = 'Sunday';
        }
        $row['status'] = $rawStatus;

        if (in_array($roleKey, ['specialist', 'departmenthead', 'centrehead'], true)) {
            $row['lunch_ooo_miss_blocked'] = (int)($row['spa_lunch_blocked'] ?? 0);
        } else {
            $row['lunch_ooo_miss_blocked'] = 0;
        }

        $listDisplay[] = $row;
        $helperRow = $row;
        $helperRow['role'] = $roleVisible;
        $listForHelper[] = $helperRow;
        $list[] = $row;
    }
    $stmt->close();
}
// ── Working Days: count Present days in the current month for each user ──
$workingDays = [];
$monthStart = date('Y-m-01', strtotime($date_filter));
$monthEnd = $date_filter; // up to the selected date (inclusive)

$conn2 = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn2->connect_error) {
    $conn2->query("SET time_zone = '+05:30'");

    // staff_attendance table (non-specialist roles)
    $wdSql = "SELECT user_id, COUNT(*) AS cnt
              FROM staff_attendance
              WHERE attendance_date BETWEEN ? AND ?
                AND status = 'Present'
              GROUP BY user_id";
    $wdStmt = $conn2->prepare($wdSql);
    if ($wdStmt) {
        $wdStmt->bind_param("ss", $monthStart, $monthEnd);
        $wdStmt->execute();
        $wdRes = $wdStmt->get_result();
        while ($wdRow = $wdRes->fetch_assoc()) {
            $workingDays[$wdRow['user_id']] = (int) $wdRow['cnt'];
        }
        $wdStmt->close();
    }

    // specialist_attendance table (Specialist / Dept Head / Centre Head)
    $spWdSql = "SELECT user_id, COUNT(*) AS cnt
               FROM specialist_attendance
               WHERE attendance_date BETWEEN ? AND ?
                 AND start_type != 'leave'
               GROUP BY user_id";
    $spWdStmt = $conn2->prepare($spWdSql);
    if ($spWdStmt) {
        $spWdStmt->bind_param("ss", $monthStart, $monthEnd);
        $spWdStmt->execute();
        $spWdRes = $spWdStmt->get_result();
        while ($spWdRow = $spWdRes->fetch_assoc()) {
            // Use specialist count only if it's higher (or the only source)
            $uid = $spWdRow['user_id'];
            if (!isset($workingDays[$uid]) || $spWdRow['cnt'] > $workingDays[$uid]) {
                $workingDays[$uid] = (int) $spWdRow['cnt'];
            }
        }
        $spWdStmt->close();
    }

    $conn2->close();
}

// ── Deduplicate staff members (merge duplicate accounts for the same person) ──
$personMap = [];
foreach ($list as $row) {
    $uid = (int)$row['user_id'];
    $pKey = it_staff_attendance_person_key($row);
    $wDays = (int)($workingDays[$uid] ?? 0);
    $isPresent = (($row['status'] ?? '') === 'Present');
    $hasPunch = (!empty($row['start_ts']) && $row['start_ts'] !== '00:00:00' && strpos((string)$row['start_ts'], '0000') === false);
    
    // Scoring: Present account wins, then punches today, then higher working days, then smaller UID
    $score = ($isPresent ? 1000 : 0) + ($hasPunch ? 500 : 0) + $wDays;

    if (!isset($personMap[$pKey])) {
        $personMap[$pKey] = [
            'row' => $row,
            'score' => $score,
            'user_id' => $uid,
            'working_days' => $wDays
        ];
    } else {
        $personMap[$pKey]['working_days'] = max($personMap[$pKey]['working_days'], $wDays);
        if ($score > $personMap[$pKey]['score'] || ($score === $personMap[$pKey]['score'] && $uid < $personMap[$pKey]['user_id'])) {
            $personMap[$pKey]['row'] = $row;
            $personMap[$pKey]['score'] = $score;
            $personMap[$pKey]['user_id'] = $uid;
        }
    }
}

$list = [];
foreach ($personMap as $pKey => $data) {
    $row = $data['row'];
    $uid = $data['user_id'];
    $workingDays[$uid] = $data['working_days'];
    if ($pKey === 'person_bennz_prem_kumar') {
        $row['staff_name'] = 'BENNZ PREM KUMAR';
    } else {
        $row['staff_name'] = clean_staff_display_name($row['staff_name'] ?? '', $row['username'] ?? '');
    }
    $list[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Admin / Staff Attendance | IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        ::-webkit-scrollbar {
            height: 6px;
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        * {
            -webkit-tap-highlight-color: transparent;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $it_nav_active = 'attendance';
    include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Staff Attendance Hub';
        $it_header_subtitle = 'Cross-departmental presence monitoring for specialists and administrative teams.';
        $it_header_extra = '<a href="it_dashboard.php" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div
                class="mb-8 bg-white/80 backdrop-blur-xl border border-white/50 p-4 rounded-2xl shadow-sm inline-flex flex-wrap items-center gap-6">
                <div class="flex items-center gap-3">
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-2">Cycle
                        Date</label>
                    <input type="date" id="attendance-date" value="<?php echo htmlspecialchars($date_filter); ?>"
                        onchange="window.location.href='it_staff_attendance.php?date='+this.value"
                        class="bg-transparent border-none text-sm font-bold text-[#0a192f] focus:ring-0 cursor-pointer">
                </div>
                <div class="hidden md:block h-6 w-px bg-slate-200"></div>
                <div class="flex items-center gap-3">
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Status Filter</label>
                    <select id="attendance-status-filter"
                        class="bg-transparent border-none text-sm font-bold text-[#0a192f] focus:ring-0 cursor-pointer outline-none">
                        <option value="all">All Staff</option>
                        <option value="present">Present Only</option>
                        <option value="absent">Absent Only</option>
                    </select>
                </div>
                <div class="hidden md:block h-6 w-px bg-slate-200"></div>
                <div class="flex items-center gap-3">
                    <button type="button" id="btn-import-excel"
                        class="px-4 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Import Excel
                    </button>
                    <input type="file" id="excel-import-input" class="hidden" accept=".xlsx, .xls">
                </div>
                <div class="hidden md:block h-6 w-px bg-slate-200"></div>
                <div class="flex items-center gap-3">
                    <button type="button" id="btn-download-report"
                        class="px-4 py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a2 2 0 002 2h12a2 2 0 002-2v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                        </svg>
                        Download Report
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3 ml-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                </div>
                <div class="hidden md:block h-6 w-px bg-slate-200"></div>
                <div class="flex items-center gap-3">
                    <button type="button" onclick="toggleSuperAdminStaff()"
                        class="px-4 py-2 <?php echo $super_admin_enabled ? 'bg-purple-50 hover:bg-purple-100 text-purple-700 border-purple-200' : 'bg-slate-100 hover:bg-slate-200 text-slate-600 border-slate-300'; ?> border rounded-xl text-[10px] font-black uppercase tracking-widest transition-all flex items-center gap-2"
                        title="Toggle inclusion of Super Admin in Staff Presence and Attendance">
                        <span class="w-2 h-2 rounded-full <?php echo $super_admin_enabled ? 'bg-purple-600' : 'bg-slate-400'; ?>"></span>
                        Super Admin as Staff: <?php echo $super_admin_enabled ? 'ON' : 'OFF'; ?>
                    </button>
                </div>
                <?php
                $currentUser = strtolower(trim((string)($_SESSION['login_username'] ?? '')));
                if (in_array($currentUser, ['bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com'], true)):
                ?>
                <div class="hidden md:block h-6 w-px bg-slate-200"></div>
                <div class="flex items-center gap-3">
                    <a href="it_salary_management.php?month=<?php echo date('Y-m', strtotime($date_filter)); ?>"
                       class="px-4 py-2 bg-violet-50 hover:bg-violet-100 text-violet-700 border border-violet-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Salary Report
                    </a>
                </div>
                <?php endif; ?>
            </div>


            <div
                class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                <div class="p-8 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-black text-[#0a192f]">Presence Manifest</h2>
                        <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Diagnostic Log •
                            <?php echo date('M d, Y', strtotime($date_filter)); ?>
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr
                                class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                <th class="p-5">Staff Identity</th>
                                <th class="p-5 text-center">Authorization</th>
                                <th class="p-5 text-center">Current Status</th>
                                <th class="p-5 text-center">Log Intervals</th>
                                <th class="p-5 text-center">Working Days</th>
                                <th class="p-5 text-center">Attendance Access</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($list)): ?>
                                <tr>
                                    <td colspan="6" class="p-20 text-center">
                                        <p class="text-sm font-bold text-slate-400">No staff data records found for this
                                            cycle.</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($list as $row):
                                    $s = $row['status'];
                                    $stStyle = "bg-slate-50 text-slate-400 border-slate-100";
                                    if ($s === 'Present')
                                        $stStyle = "bg-emerald-50 text-emerald-600 border-emerald-100 font-black";
                                    if ($s === 'Absent')
                                        $stStyle = "bg-red-50 text-red-600 border-red-100 font-black";
                                    ?>
                                    <tr class="js-attendance-row hover:bg-slate-50/50 transition-colors cursor-pointer"
                                        data-status="<?php echo strtolower($s); ?>"
                                        data-attendance-user="<?php echo (int) $row['user_id']; ?>"
                                        data-attendance-date="<?php echo htmlspecialchars($date_filter, ENT_QUOTES, 'UTF-8'); ?>">
                                        <td class="p-5">
                                            <div class="flex items-center gap-3">
                                                <div
                                                    class="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-bold text-xs uppercase">
                                                    <?php echo strtoupper(substr($row['staff_name'], 0, 1)); ?>
                                                </div>
                                                <div class="flex flex-col">
                                                    <?php
                                                    $canManageSalary = in_array($currentUser, ['bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com'], true);
                                                    if ($canManageSalary):
                                                     ?>
                                                     <span
                                                          class="text-sm font-bold text-[#0a192f] uppercase tracking-tight hover:underline cursor-pointer js-open-bank-details"
                                                          data-user-id="<?php echo (int) $row['user_id']; ?>"
                                                          data-user-name="<?php echo htmlspecialchars($row['staff_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                          data-user-month="<?php echo htmlspecialchars(substr($date_filter, 0, 7), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($row['staff_name']); ?></span>
                                                     <?php else: ?>
                                                     <span
                                                          class="text-sm font-bold text-[#0a192f] uppercase tracking-tight"><?php echo htmlspecialchars($row['staff_name']); ?></span>
                                                     <?php endif; ?>
                                                    <div class="flex flex-wrap items-center gap-2 mt-0.5">
                                                        <span
                                                            class="text-[10px] text-slate-400 font-bold uppercase tracking-widest">UID:
                                                            #<?php echo str_pad($row['user_id'], 3, '0', STR_PAD_LEFT); ?></span>
                                                        <?php if (in_array($row['role'], ['Specialist', 'Department Head', 'Centre Head'], true)): ?>
                                                            <?php if (!empty($row['is_afternoon_shift'])): ?>
                                                                <span class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-amber-50 text-amber-600 border border-amber-200/50 uppercase tracking-wider">Afternoon Shift</span>
                                                            <?php else: ?>
                                                                <span class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-sky-50 text-sky-600 border border-sky-200/50 uppercase tracking-wider">Morning Shift</span>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="p-5 text-center">
                                            <span
                                                class="px-3 py-1 bg-slate-100 text-slate-500 rounded-lg text-[9px] font-black uppercase tracking-widest border border-slate-200">
                                                <?php echo htmlspecialchars($row['role']); ?>
                                            </span>
                                        </td>
                                        <td class="p-5 text-center">
                                            <div class="flex flex-col items-center gap-1.5">
                                                <span
                                                    class="px-3 py-1 <?php echo $stStyle; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border">
                                                    <?php echo strtoupper($s); ?>
                                                </span>
                                                <?php if (!empty($row['show_lunch_override'])): ?>
                                                    <button type="button"
                                                        class="js-clear-lunch-lock px-3 py-1 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-xl text-[9px] font-black uppercase tracking-widest transition-all"
                                                        data-user-id="<?php echo (int) $row['user_id']; ?>"
                                                        data-date="<?php echo htmlspecialchars($date_filter, ENT_QUOTES, 'UTF-8'); ?>">Clear Lock</button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="p-5 text-center">
                                            <div
                                                class="text-[10px] font-black text-[#0a192f] tracking-widest uppercase flex items-center justify-center gap-2">
                                                <span class="text-slate-400">IN</span>
                                                <?php echo $row['start_ts'] ? date('G:i', strtotime($row['start_ts'])) : '--:--'; ?>
                                                <span class="text-slate-200">|</span>
                                                <span class="text-slate-400">OUT</span>
                                                <?php echo $row['end_ts'] ? date('G:i', strtotime($row['end_ts'])) : '--:--'; ?>
                                            </div>
                                        </td>
                                        <td class="p-5 text-center">
                                            <?php
                                            $wd = $workingDays[$row['user_id']] ?? 0;
                                            $wdColor = $wd >= 20 ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                : ($wd >= 10 ? 'bg-blue-50 text-blue-700 border-blue-200'
                                                    : ($wd > 0 ? 'bg-amber-50 text-amber-700 border-amber-200'
                                                        : 'bg-slate-50 text-slate-400 border-slate-200'));
                                            ?>
                                            <span
                                                class="inline-flex items-center gap-1 px-3 py-1 <?php echo $wdColor; ?> rounded-lg border text-[10px] font-black uppercase tracking-widest"
                                                title="Total Present days this month (<?php echo date('M Y', strtotime($date_filter)); ?>)">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none"
                                                    viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                </svg>
                                                <?php echo $wd; ?> day<?php echo $wd !== 1 ? 's' : ''; ?>
                                            </span>
                                            <div class="text-[9px] text-slate-400 font-bold mt-1 uppercase tracking-widest">
                                                <?php echo date('M Y', strtotime($date_filter)); ?>
                                            </div>
                                        </td>
                                        <td class="p-5 text-center">
                                            <?php
                                            $is_specialist = in_array($row['role'], ['Specialist', 'Department Head', 'Centre Head'], true);
                                            if ($is_specialist):
                                                $uid = (int)$row['user_id'];
                                                $access_status = attendance_get_specialist_status($conn, $uid, $date_filter);
                                                
                                                if ($access_status === 'Approved') {
                                                    $access_badge_class = 'bg-emerald-50 text-emerald-600 border-emerald-100';
                                                } elseif ($access_status === 'Blocked') {
                                                    $access_badge_class = 'bg-red-50 text-red-600 border-red-100';
                                                } else {
                                                    $access_badge_class = 'bg-amber-50 text-amber-600 border-amber-100';
                                                }
                                                ?>
                                                <div class="flex items-center justify-center gap-2">
                                                    <span class="px-2.5 py-1 <?php echo $access_badge_class; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border animate-pulse-subtle">
                                                        <?php echo $access_status; ?>
                                                    </span>
                                                    <?php if ($access_status === 'Blocked' && rbac_session_effective_role() === 'IT Support'): ?>
                                                        <button type="button"
                                                                class="js-grant-access-btn px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg text-[9px] font-black uppercase tracking-widest transition-all"
                                                                data-user-id="<?php echo $uid; ?>"
                                                                data-date="<?php echo htmlspecialchars($date_filter); ?>">
                                                            Grant Access
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-slate-300 text-xs">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="text-center text-slate-400 text-[10px] font-black uppercase tracking-[0.3em] mt-12 mb-8 italic">
                End of Cross-Departmental Presence Diagnostic Registry</p>
        </div>
    </main>
    <?php include __DIR__ . '/includes/staff_attendance_detail_modal.php'; ?>
    <script>
        const btnImport = document.getElementById('btn-import-excel');
        const fileInput = document.getElementById('excel-import-input');

        // Download Report dropdown — appended to <body> so it escapes overflow:hidden ancestors
        (function() {
            var btnDownload = document.getElementById('btn-download-report');
            if (!btnDownload) return;

            var weeklyHref = 'admin_staff_attendance_export.php?type=weekly&date=<?php echo urlencode($date_filter); ?>';
            var monthlyHref = 'admin_staff_attendance_export.php?type=monthly&date=<?php echo urlencode($date_filter); ?>';

            // Build the menu element and attach it to body
            var menu = document.createElement('div');
            menu.id = 'download-report-menu';
            menu.style.cssText = 'display:none;position:fixed;z-index:9999;width:208px;background:#fff;border-radius:1rem;box-shadow:0 10px 40px rgba(0,0,0,0.13);border:1px solid #f1f5f9;padding:6px 0;';
            menu.innerHTML =
                '<a href="' + weeklyHref + '" style="display:flex;align-items:center;gap:10px;padding:12px 16px;font-size:10px;font-weight:900;color:#475569;text-decoration:none;text-transform:uppercase;letter-spacing:.1em;" ' +
                'onmouseover="this.style.background=\'#eff6ff\';this.style.color=\'#1d4ed8\'" onmouseout="this.style.background=\'\';this.style.color=\'#475569\'">' +
                '<span style="font-size:16px">📅</span> Weekly Sheet</a>' +
                '<a href="' + monthlyHref + '" style="display:flex;align-items:center;gap:10px;padding:12px 16px;font-size:10px;font-weight:900;color:#475569;text-decoration:none;text-transform:uppercase;letter-spacing:.1em;border-top:1px solid #f8fafc;" ' +
                'onmouseover="this.style.background=\'#eff6ff\';this.style.color=\'#1d4ed8\'" onmouseout="this.style.background=\'\';this.style.color=\'#475569\'">' +
                '<span style="font-size:16px">🗓️</span> Monthly Audit</a>';
            document.body.appendChild(menu);

            function positionMenu() {
                var rect = btnDownload.getBoundingClientRect();
                menu.style.top = (rect.bottom + 6) + 'px';
                menu.style.left = rect.left + 'px';
            }

            function openMenu() {
                positionMenu();
                menu.style.display = 'block';
            }

            function closeMenu() {
                menu.style.display = 'none';
            }

            btnDownload.addEventListener('click', function(e) {
                e.stopPropagation();
                menu.style.display === 'none' ? openMenu() : closeMenu();
            });

            document.addEventListener('click', function(e) {
                if (menu.style.display !== 'none' && !btnDownload.contains(e.target) && !menu.contains(e.target)) {
                    closeMenu();
                }
            });

            window.addEventListener('resize', function() {
                if (menu.style.display !== 'none') positionMenu();
            });
        })();

        if (btnImport && fileInput) {
            btnImport.addEventListener('click', () => fileInput.click());

            fileInput.addEventListener('change', function (e) {
                const file = e.target.files[0];
                if (!file) return;

                const reader = new FileReader();
                reader.onload = function (evt) {
                    try {
                        const data = evt.target.result;
                        const workbook = XLSX.read(data, { type: 'binary', cellDates: true, dateNF: 'yyyy-mm-dd' });
                        const firstSheetName = workbook.SheetNames[0];
                        const worksheet = workbook.Sheets[firstSheetName];
                        const jsonData = XLSX.utils.sheet_to_json(worksheet, { header: 1, defval: '' });

                        if (!jsonData || jsonData.length === 0) {
                            alert("The uploaded Excel file is empty.");
                            return;
                        }

                        if (!confirm(`Found ${jsonData.length} rows. Proceed with import?`)) {
                            fileInput.value = '';
                            return;
                        }

                        btnImport.disabled = true;
                        btnImport.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Importing...';

                        fetch('ajax_import_staff_attendance.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ rows: jsonData })
                        })
                            .then(r => r.json())
                            .then(res => {
                                alert(res.message);
                                if (res.ok) window.location.reload();
                                else {
                                    btnImport.disabled = false;
                                    btnImport.innerHTML = 'Import Excel';
                                }
                            })
                            .catch(err => {
                                console.error(err);
                                alert("An error occurred during import.");
                                btnImport.disabled = false;
                                btnImport.innerHTML = 'Import Excel';
                            });

                    } catch (err) {
                        console.error('Excel Parse Error:', err);
                        alert("Failed to parse the Excel file.");
                    }
                    fileInput.value = '';
                };
                reader.readAsBinaryString(file);
            });
        }

        document.querySelectorAll('.js-clear-lunch-lock').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!confirm('Clear the lunch overtime lock for this staff member? They will be able to Mark In Office again.')) return;
                var fd = new FormData();
                fd.append('user_id', btn.getAttribute('data-user-id'));
                fd.append('attendance_date', btn.getAttribute('data-date'));
                btn.disabled = true;
                fetch('save_it_lunch_attendance_override.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        alert(d.message || (d.ok ? 'Done.' : 'Failed.'));
                        if (d.ok) window.location.reload();
                        else btn.disabled = false;
                    })
                    .catch(function () {
                        alert('Request failed.');
                        btn.disabled = false;
                    });
            });
        });
        var statusFilter = document.getElementById('attendance-status-filter');
        if (statusFilter) {
            statusFilter.addEventListener('change', function () {
                var filterVal = this.value;
                document.querySelectorAll('.js-attendance-row').forEach(function (row) {
                    var rowStatus = row.getAttribute('data-status');
                    if (filterVal === 'all' || rowStatus === filterVal) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            });
        }
        document.querySelectorAll('.js-grant-access-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var userId = this.getAttribute('data-user-id');
                var date = this.getAttribute('data-date');
                if (confirm("Are you sure you want to restore attendance and dashboard access for this Specialist?")) {
                    btn.disabled = true;
                    btn.textContent = 'Granting...';
                    
                    var fd = new FormData();
                    fd.append('action', 'grant_attendance_access');
                    fd.append('user_id', userId);
                    fd.append('date', date);
                    
                    fetch('it_staff_attendance.php', {
                        method: 'POST',
                        body: fd
                    })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d.ok) {
                            alert(d.message || "Access granted.");
                            location.reload();
                        } else {
                            alert(d.error || "Failed to grant access.");
                            btn.disabled = false;
                            btn.textContent = 'Grant Access';
                        }
                    })
                    .catch(function () {
                        alert("Network error.");
                        btn.disabled = false;
                        btn.textContent = 'Grant Access';
                    });
                }
            });
        });

        // Open Bank Details Modal
        document.querySelectorAll('.js-open-bank-details').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.stopPropagation(); // Prevent opening attendance details modal
                var uid = el.getAttribute('data-user-id');
                var uname = el.getAttribute('data-user-name');
                var umonth = el.getAttribute('data-user-month');
                openBankDetailsModal(uid, uname, umonth);
            });
        });
        function toggleSuperAdminStaff() {
            fetch('ajax_toggle_super_admin_staff.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=toggle_super_admin_staff'
            })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.ok !== false) {
                    window.location.reload();
                } else {
                    alert('Could not update Super Admin setting.');
                }
            })
            .catch(function () {
                window.location.reload();
            });
        }
    </script>
    <?php include __DIR__ . '/includes/bank_details_modal.php'; ?>
</body>

</html>
<?php if (isset($conn)) $conn->close(); ?>
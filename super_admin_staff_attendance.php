<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
require_once __DIR__ . '/includes/national_holidays.php';

rbac_require_super_admin_or_director();

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->query("SET time_zone = '+05:30'");
require_once __DIR__ . '/includes/attendance_lunch_helpers.php';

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
        start_type VARCHAR(32) NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        lat DECIMAL(10, 8) NULL,
        lng DECIMAL(11, 8) NULL,
        accuracy DECIMAL(8, 2) NULL,
        is_verified TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_user_date (user_id, attendance_date),
        KEY idx_date (attendance_date),
        KEY idx_role (role)
    )");
}
    attendance_geo_ensure_staff_columns($conn);

// Ensure holidays table exists
$conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
    holiday_date DATE NOT NULL,
    holiday_name VARCHAR(120) NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_holiday_date (holiday_date)
)");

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

$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['date'])
    ? (string)$_GET['date']
    : date('Y-m-d');
$holidayYear = (int)date('Y', strtotime($date_filter));
national_holidays_seed_year($conn, $holidayYear);
$status_filter = isset($_GET['status']) ? (string)$_GET['status'] : 'All';
$allow_visible_super_admin_users = rbac_session_effective_role() === 'Director';
$page_role_label = rbac_session_effective_role() === 'Director' ? 'Director' : 'Super Admin';
if (!function_exists('super_admin_staff_attendance_role_key')) {
    function super_admin_staff_attendance_role_key(string $role): string
    {
        $key = strtolower(trim($role));
        if ($key === '') {
            return '';
        }
        return str_replace([' ', '/'], '', $key);
    }
}
$isSunday = date('w', strtotime($date_filter)) === '0';
$isHoliday = false;
$holidayLabel = national_holidays_resolve_label($conn, $date_filter);
$nationalHoliday = $holidayLabel !== '';
// Fetch staff-declared holidays for the selected year (IT declarations)
$staff_declared_rows = [];
$shStmt = $conn->prepare("SELECT holiday_date, holiday_name FROM staff_holidays WHERE YEAR(holiday_date) = ? ORDER BY holiday_date ASC");
if ($shStmt) {
    $shStmt->bind_param('i', $holidayYear);
    $shStmt->execute();
    $shRes = $shStmt->get_result();
    while ($r = $shRes->fetch_assoc()) $staff_declared_rows[] = $r;
    $shStmt->close();
}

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
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
$has_suspended_col = ($colChk && $colChk->num_rows > 0);
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended_at'");
$has_suspended_at_col = ($colChk && $colChk->num_rows > 0);
$suspend_clause = '';
if ($has_suspended_col) {
    if ($has_suspended_at_col) {
        $suspend_clause = " AND NOT (COALESCE(u.suspended, 0) = 1 AND (u.suspended_at IS NULL OR DATE(u.suspended_at) <= '" . $conn->real_escape_string($date_filter) . "'))";
    } else {
        $suspend_clause = " AND COALESCE(u.suspended, 0) = 0";
    }
}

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

$staff_role_sql = "(SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1)";
$staff_role_key_sql = "LOWER(REPLACE(REPLACE(TRIM(COALESCE($staff_role_sql, '')), ' ', ''), '/', ''))";
$user_role_key_sql = "LOWER(REPLACE(REPLACE(TRIM(COALESCE(u.role, '')), ' ', ''), '/', ''))";
$staff_department_sql = "(SELECT s.department FROM staff s WHERE s.user_id = u.id AND s.department != '' LIMIT 1)";
$staff_department_key_sql = "LOWER(REPLACE(REPLACE(REPLACE(TRIM(COALESCE($staff_department_sql, '')), ' ', ''), '/', ''), '&', 'and'))";
$attendance_role_keys_sql = $super_admin_enabled
    ? "'specialist', 'specialists', 'specialistuser', 'specialistusers', 'itsupport', 'itsupportuser', 'itsupportusers', 'it', 'admin', 'administrator', 'administrators', 'adminuser', 'adminusers', 'staff', 'adminfrontdesk', 'frontdesk', 'frontdeskadmin', 'departmenthead', 'hod', 'centrehead', 'centerhead', 'superadmin'"
    : "'specialist', 'specialists', 'specialistuser', 'specialistusers', 'itsupport', 'itsupportuser', 'itsupportusers', 'it', 'admin', 'administrator', 'administrators', 'adminuser', 'adminusers', 'staff', 'adminfrontdesk', 'frontdesk', 'frontdeskadmin', 'departmenthead', 'hod', 'centrehead', 'centerhead'";

$non_staff_role_keys_sql = $super_admin_enabled
    ? "'director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users'"
    : "'director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users'";

$admin_department_keys_sql = "'', 'general', 'administration', 'admin', 'management', 'frontdesk', 'frontdeskadmin'";
$effective_role_sql = "CASE

        WHEN $user_role_key_sql IN ($attendance_role_keys_sql) THEN u.role
        WHEN $staff_role_key_sql IN ($attendance_role_keys_sql) THEN $staff_role_sql
        WHEN $user_role_key_sql != '' AND $user_role_key_sql NOT IN ($non_staff_role_keys_sql) THEN u.role
        WHEN $staff_role_key_sql != '' AND $staff_role_key_sql NOT IN ($non_staff_role_keys_sql) THEN
            CASE
                WHEN $staff_department_key_sql IN ('it', 'itsupport', 'technicalsupport') THEN 'IT Support'
                WHEN $staff_department_key_sql NOT IN ($admin_department_keys_sql) THEN 'Specialist'
                ELSE 'Admin'
            END
        ELSE u.role
    END";
$effective_role_key_sql = "LOWER(REPLACE(REPLACE(TRIM(COALESCE($effective_role_sql, '')), ' ', ''), '/', ''))";
$specialist_role_keys_sql = "'specialist', 'specialists', 'specialistuser', 'specialistusers', 'departmenthead', 'hod', 'centrehead', 'centerhead', 'frontdesk'";

$sql = "SELECT u.id AS user_id,
    u.username,
    u.active,
    $effective_role_sql AS role,
    u.role AS login_role,
    $staff_role_sql AS profile_role,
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
            WHEN $effective_role_key_sql IN ($specialist_role_keys_sql) AND spa.user_id IS NOT NULL THEN spa.start_ts
            ELSE sa.start_ts
        END
    ) AS start_ts,
    COALESCE(
        " . ($has_log_table ? "sal.last_out," : "") . "
        CASE
            WHEN $effective_role_key_sql IN ($specialist_role_keys_sql) AND spa.user_id IS NOT NULL THEN spa.end_ts
            ELSE sa.end_ts
        END
    ) AS end_ts,
    CASE
        WHEN $effective_role_key_sql IN ($specialist_role_keys_sql) AND spa.user_id IS NOT NULL THEN IF(spa.start_type = 'leave', 'On Leave', 'Present')
        ELSE sa.status
    END AS status,
    CASE
        WHEN $effective_role_key_sql IN ($specialist_role_keys_sql) AND spa.user_id IS NOT NULL THEN spa.start_type
        ELSE sa.start_type
    END AS start_type,
    sa.location, sa.reason, sa.location_name, sa.lat, sa.lng, sa.accuracy, sa.is_verified
        FROM users u
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = ?
        LEFT JOIN specialist_attendance spa ON spa.user_id = u.id AND spa.attendance_date = ?
        $log_join
        WHERE $effective_role_key_sql IN ($attendance_role_keys_sql)
          AND (u.active IS NULL OR u.active != 0)
          AND u.username NOT LIKE 'INT%'
          AND LOWER(TRIM(COALESCE(u.role, ''))) NOT IN ('intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')
          AND (u.registration_id IS NULL OR u.registration_id = 0 OR u.registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))
          {$suspend_clause}
        ORDER BY FIELD($effective_role_key_sql, 'itsupport', 'itsupportuser', 'itsupportusers', 'it', 'admin', 'administrator', 'administrators', 'adminuser', 'adminusers', 'staff', 'adminfrontdesk', 'frontdeskadmin', 'superadmin', 'departmenthead', 'hod', 'centrehead', 'centerhead', 'frontdesk', 'specialist', 'specialists', 'specialistuser', 'specialistusers'), COALESCE(NULLIF(TRIM((SELECT s.full_name FROM staff s WHERE s.user_id = u.id AND s.full_name != '' LIMIT 1)), ''), NULLIF(TRIM(up.full_name), ''), NULLIF(TRIM(u.full_name), ''), u.username)";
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
        $roleKey = super_admin_staff_attendance_role_key($roleVisible);

        // Canonical category used for inclusion checks + helper mapping.
        if ($roleKey === 'superadmin') {
            if (!$allow_visible_super_admin_users) {
                continue; // Default Super Admin view hides them.
            }
            $roleCanonical = 'Admin';
        } elseif (in_array($roleKey, ['frontdesk', 'departmenthead', 'hod', 'centrehead', 'centerhead', 'specialist', 'specialists', 'specialistuser', 'specialistusers'], true)) {
            $roleCanonical = 'Specialist';
        } elseif (in_array($roleKey, ['adminfrontdesk', 'frontdeskadmin', 'admin', 'administrator', 'administrators', 'adminuser', 'adminusers', 'staff'], true)) {
            $roleCanonical = 'Admin';
        } elseif (in_array($roleKey, ['it', 'itsupport', 'itsupportuser', 'itsupportusers'], true)) {
            $roleCanonical = 'IT Support';
        } else {
            continue;
        }

        if (!in_array($roleCanonical, ['Admin', 'Specialist', 'IT Support'], true)) {
            continue;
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

        // Apply Status Filter
        if ($status_filter !== 'All') {
            if ($status_filter === 'Present' && $rawStatus !== 'Present') continue;
            if ($status_filter === 'Absent' && $rawStatus !== 'Absent') continue;
        }

        // For Holiday/Sunday, hide timestamps.
        if ($rawStatus === 'Holiday' || $rawStatus === 'Sunday') {
            $row['start_ts'] = null;
            $row['end_ts'] = null;
        }

        $listDisplay[] = $row;

        // Helper needs canonical role categories only.
        $helperRow = $row;
        $helperRow['role'] = $roleCanonical;
        if (in_array($helperRow['role'], ['Admin', 'Specialist', 'IT Support'], true)) {
            $listForHelper[] = $helperRow;
        }
    }
    $stmt->close();
}

// Sort the listDisplay by Role (Admin -> Specialist -> IT Support)
usort($listDisplay, function($a, $b) {
    $order = ['Admin' => 1, 'Specialist' => 2, 'IT Support' => 3];
    $normalizeForSort = static function ($role) {
        $key = super_admin_staff_attendance_role_key((string)$role);
        if (in_array($key, ['frontdesk', 'departmenthead', 'hod', 'centrehead', 'centerhead', 'specialist', 'specialists', 'specialistuser', 'specialistusers'], true)) {
            return 'Specialist';
        }
        if (in_array($key, ['it', 'itsupport', 'itsupportuser', 'itsupportusers'], true)) {
            return 'IT Support';
        }
        if (in_array($key, ['admin', 'administrator', 'administrators', 'adminuser', 'adminusers', 'staff', 'adminfrontdesk', 'frontdeskadmin', 'superadmin'], true)) {
            return 'Admin';
        }
        return (string)$role;
    };

    $roleA = $normalizeForSort($a['role'] ?? '');
    $roleB = $normalizeForSort($b['role'] ?? '');

    $weightA = $order[$roleA] ?? 4;
    $weightB = $order[$roleB] ?? 4;
    if ($weightA === $weightB) {
        return strcmp($a['staff_name'], $b['staff_name']);
    }
    return $weightA <=> $weightB;
});

require_once __DIR__ . '/includes/super_admin_staff_out_in_helper.php';
$out_in_map = super_admin_fetch_out_in_map($conn, $listForHelper, $date_filter);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Staff Attendance – <?php echo htmlspecialchars($page_role_label); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $nav_active = 'staff_attendance'; include __DIR__ . '/includes/super_admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Staff Attendance Hub';
        $it_header_subtitle = 'Cross-departmental presence monitoring for all staff roles.';
        
        ob_start();
        ?>
            <form method="GET" class="flex items-center gap-2 bg-white/80 backdrop-blur-xl border border-slate-200 p-1.5 rounded-lg shadow-sm">
                <input
                    type="date"
                    name="date"
                    value="<?php echo htmlspecialchars($date_filter); ?>"
                    onchange="this.form.submit()"
                    class="bg-transparent border-none text-xs font-bold text-[#0a192f] focus:ring-0 cursor-pointer outline-none max-w-[120px]"
                />
                <div class="w-px h-4 bg-slate-200 mx-1"></div>
                <select name="status" onchange="this.form.submit()" class="bg-transparent border-none text-xs font-bold text-[#0a192f] focus:ring-0 cursor-pointer outline-none pr-8">
                    <option value="All" <?php echo $status_filter === 'All' ? 'selected' : ''; ?>>All Status</option>
                    <option value="Present" <?php echo $status_filter === 'Present' ? 'selected' : ''; ?>>Present</option>
                    <option value="Absent" <?php echo $status_filter === 'Absent' ? 'selected' : ''; ?>>Absent</option>
                </select>
            </form>
            <div class="relative">
                <button type="button" id="superExportExcelBtn" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-bold shadow-sm transition-all flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a2 2 0 002 2h12a2 2 0 002-2v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                    Export
                </button>
                <div id="superExportMenu" class="hidden absolute z-50 right-0 mt-2 w-48 rounded-lg border border-slate-200 bg-white shadow-xl overflow-hidden text-left">
                    <button type="button" id="superExportTodayBtn" class="w-full text-left px-4 py-2 text-xs font-bold text-slate-900 hover:bg-slate-50">
                        Today's report
                    </button>
                    <button type="button" id="superExportRangeBtn" class="w-full text-left px-4 py-2 text-xs font-bold text-slate-900 hover:bg-slate-50 border-t border-slate-100">
                        Custom date range
                    </button>
                </div>
            </div>
            <button type="button" onclick="toggleSuperAdminStaff()"
                class="px-3 py-1.5 <?php echo $super_admin_enabled ? 'bg-purple-50 hover:bg-purple-100 text-purple-700 border-purple-200' : 'bg-slate-100 hover:bg-slate-200 text-slate-600 border-slate-300'; ?> border rounded-lg text-xs font-bold shadow-sm transition-all flex items-center gap-1.5"
                title="Toggle inclusion of Super Admin in Staff Presence and Attendance">
                <span class="w-2 h-2 rounded-full <?php echo $super_admin_enabled ? 'bg-purple-600' : 'bg-slate-400'; ?>"></span>
                Super Admin as Staff: <?php echo $super_admin_enabled ? 'ON' : 'OFF'; ?>
            </button>
            <a href="<?php echo htmlspecialchars(rbac_super_admin_area_dashboard_href()); ?>" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 rounded-lg font-bold text-xs shadow-sm transition-all">&larr; Dashboard</a>
        <?php
        $it_header_extra = ob_get_clean();
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                <div class="p-8 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-black text-[#0a192f]">Staff Attendance Manifest</h2>
                        <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Diagnostic Log • <?php echo date('M d, Y', strtotime($date_filter)); ?></p>
                    </div>
                </div>
                
                <?php if (!empty($staff_declared_rows)): ?>
                <div class="mx-6 md:mx-8 mt-6 mb-8 rounded-[2rem] border border-amber-200 bg-[#fbf8ef] px-5 py-6 md:px-8 md:py-7 shadow-sm animate-in">
                    <div class="max-w-5xl">
                        <p class="text-[0.65rem] font-black uppercase tracking-[0.28em] text-[#f59e0b]">Declared Holidays</p>

                        <div class="mt-6 md:mt-7 space-y-2 md:space-y-2.5">
                            <?php foreach ($staff_declared_rows as $nh):
                                $holiday_name = trim((string)($nh['holiday_name'] ?? ''));
                                $holiday_date = !empty($nh['holiday_date']) ? date('d M, Y', strtotime((string)$nh['holiday_date'])) : '';
                            ?>
                                <div class="grid grid-cols-[1fr_auto_auto] items-center gap-3 text-[#6f3c0f] text-sm md:text-base font-semibold">
                                    <span class="min-w-0 truncate"><?php echo htmlspecialchars($holiday_name ?: 'Holiday'); ?></span>
                                    <span class="px-1 text-[#b58b55]">—</span>
                                    <span class="justify-self-end text-right font-black text-[#7a3c0b] whitespace-nowrap"><?php echo htmlspecialchars($holiday_date); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>

                    </div>
                </div>
                <?php endif; ?>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                <th class="p-5">Staff Identity</th>
                                <th class="p-5 text-center">Authorization</th>
                                <th class="p-5 text-center">Status</th>
                                <th class="p-5 text-center">Log Intervals</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($listDisplay as $row): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors cursor-pointer" data-attendance-user="<?php echo (int)$row['user_id']; ?>" data-attendance-date="<?php echo htmlspecialchars($date_filter, ENT_QUOTES, 'UTF-8'); ?>">
                                <td class="p-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-bold text-xs uppercase">
                                            <?php echo strtoupper(substr($row['staff_name'], 0, 1)); ?>
                                        </div>
                                        <div class="flex flex-col">
                                            <span class="text-sm font-bold text-[#0a192f] uppercase tracking-tight"><?php echo htmlspecialchars($row['staff_name']); ?></span>
                                            <div class="flex flex-wrap items-center gap-2 mt-0.5">
                                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest">ENTITY_ID: #<?php echo str_pad($row['user_id'], 3, '0', STR_PAD_LEFT); ?></span>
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
                                    <span class="px-3 py-1 bg-slate-100 text-slate-500 rounded-lg text-[9px] font-black uppercase tracking-widest border border-slate-200">
                                        <?php echo htmlspecialchars($row['role']); ?>
                                    </span>
                                </td>
                                <td class="p-5 text-center">
                                    <?php 
                                        $s = $row['status'];
                                        $stStyle = "bg-slate-50 text-slate-400 border-slate-100";
                                        if ($s === 'Present') $stStyle = "bg-emerald-50 text-emerald-600 border-emerald-100";
                                        if ($s === 'Absent') $stStyle = "bg-red-50 text-red-600 border-red-100";
                                        if ($s === 'Sunday') $stStyle = "bg-indigo-50 text-indigo-600 border-indigo-100";
                                        if ($s === 'Holiday') $stStyle = "bg-amber-50 text-amber-600 border-amber-100";
                                    ?>
                                    <span class="px-3 py-1 <?php echo $stStyle; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border">
                                        <?php echo htmlspecialchars(strtoupper((string)$s)); ?>
                                    </span>
                                    <?php if (!empty($row['start_ts']) && is_numeric($row['lat'] ?? null) && is_numeric($row['lng'] ?? null)): ?>
                                        <div class="mt-2 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[0.62rem] font-black uppercase tracking-widest border <?php echo ((int)($row['is_verified'] ?? 0) === 1) ? 'bg-emerald-50 text-emerald-700 border-emerald-100' : 'bg-red-50 text-red-700 border-red-100'; ?>">
                                            <?php if ((int)($row['is_verified'] ?? 0) === 1): ?>
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                Verified
                                            <?php else: ?>
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86l-8.49 14.69A2 2 0 003.53 21h16.94a2 2 0 001.73-3.05L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                                                Outside geofence
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="p-5 text-center">
                                    <div class="text-[10px] font-black text-[#0a192f] tracking-widest uppercase flex items-center justify-center gap-2">
                                        <span class="text-slate-400">IN</span> <?php echo $row['start_ts'] ? date('H:i', strtotime($row['start_ts'])) : '--:--'; ?>
                                        <span class="text-slate-200">|</span>
                                        <span class="text-slate-400">OUT</span> <?php echo $row['end_ts'] ? date('H:i', strtotime($row['end_ts'])) : '--:--'; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="text-center text-slate-400 text-[10px] font-black uppercase tracking-[0.3em] mt-12 mb-8 italic">End of Cross-Departmental Presence Diagnostic Archive</p>
        </div>
    </main>
    <?php include __DIR__ . '/includes/staff_attendance_detail_modal.php'; ?>

    <!-- Custom date range export modal -->
    <div id="superExportRangeModal" class="fixed inset-0 z-50 hidden" aria-modal="true" role="dialog">
        <div class="absolute inset-0 bg-black/60" id="superExportRangeBackdrop"></div>
        <div class="relative z-10 min-h-full flex items-center justify-center p-4">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white shadow-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-lg font-black text-slate-900">Custom date range export</h3>
                    <button type="button" id="superExportRangeCloseX" class="text-slate-500 hover:text-slate-900">✕</button>
                </div>
                <form id="superExportRangeForm" class="p-5 space-y-4">
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-2">Start date</label>
                        <input type="date" id="superExportRangeStart" required class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-900 focus:ring-2 focus:ring-blue-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-2">End date</label>
                        <input type="date" id="superExportRangeEnd" required class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-900 focus:ring-2 focus:ring-blue-500 outline-none">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" id="superExportRangeCancelBtn" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-black">Export</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var exportBtn = document.getElementById('superExportExcelBtn');
        var exportMenu = document.getElementById('superExportMenu');
        var exportTodayBtn = document.getElementById('superExportTodayBtn');
        var exportRangeBtn = document.getElementById('superExportRangeBtn');
        var modal = document.getElementById('superExportRangeModal');
        var backdrop = document.getElementById('superExportRangeBackdrop');
        var closeX = document.getElementById('superExportRangeCloseX');
        var cancelBtn = document.getElementById('superExportRangeCancelBtn');
        var form = document.getElementById('superExportRangeForm');
        var startInput = document.getElementById('superExportRangeStart');
        var endInput = document.getElementById('superExportRangeEnd');
        var today = '<?php echo htmlspecialchars($date_filter); ?>';

        function closeMenu() {
            if (exportMenu) exportMenu.classList.add('hidden');
        }
        function openMenu() {
            if (exportMenu) exportMenu.classList.remove('hidden');
        }
        function openRangeModal() {
            if (!modal) return;
            if (startInput && !startInput.value) startInput.value = today;
            if (endInput && !endInput.value) endInput.value = today;
            modal.classList.remove('hidden');
            closeMenu();
        }
        function closeRangeModal() {
            if (!modal) return;
            modal.classList.add('hidden');
        }

        if (exportBtn && exportMenu) {
            exportBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                exportMenu.classList.toggle('hidden');
            });
        }

        if (exportTodayBtn) {
            exportTodayBtn.addEventListener('click', function() {
                window.location.href = 'export_staff_attendance.php?type=today&date=' + encodeURIComponent(today);
            });
        }

        if (exportRangeBtn) {
            exportRangeBtn.addEventListener('click', function() {
                openRangeModal();
            });
        }

        if (backdrop) backdrop.addEventListener('click', closeRangeModal);
        if (closeX) closeX.addEventListener('click', closeRangeModal);
        if (cancelBtn) cancelBtn.addEventListener('click', closeRangeModal);

        if (form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                var startDate = startInput ? startInput.value : '';
                var endDate = endInput ? endInput.value : '';
                if (!startDate || !endDate) return;
                if (startDate > endDate) {
                    var tmp = startDate;
                    startDate = endDate;
                    endDate = tmp;
                }
                closeRangeModal();
                window.location.href = 'export_staff_attendance.php?type=range&start_date=' + encodeURIComponent(startDate) + '&end_date=' + encodeURIComponent(endDate);
            });
        }

        document.addEventListener('click', function(e) {
            if (!exportMenu || exportMenu.classList.contains('hidden')) return;
            if (exportBtn && (exportBtn === e.target || exportBtn.contains(e.target))) return;
            if (exportMenu.contains(e.target)) return;
            closeMenu();
        });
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
    })();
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
</body>
</html>

<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
require_once __DIR__ . '/includes/national_holidays.php';
require_once __DIR__ . '/includes/attendance_lunch_helpers.php';

$role = $_SESSION['role'] ?? '';
$effective = rbac_session_effective_role();
$staff_hub_allowed = isset($_SESSION['is_logged_in']) && (
    in_array($effective, ['Admin', 'Super Admin'], true)
    || (function_exists('rbac_has_centre_head_dashboard') && rbac_has_centre_head_dashboard())
);
if (!$staff_hub_allowed) {
    header('Location: login.html');
    exit;
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->query("SET time_zone = '+05:30'");

if (!function_exists('admin_staff_attendance_person_key')) {
    function admin_staff_attendance_person_key(array $row): string
    {
        $name = strtolower(trim((string)($row['staff_name'] ?? '')));
        $uname = strtolower(trim((string)($row['username'] ?? '')));

        if (strpos($name, 'bennz') !== false || strpos($uname, 'bennz') !== false || strpos($name, 'benzprem') !== false || strpos($uname, 'benzprem') !== false) {
            return 'person_bennz_prem_kumar';
        }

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

// Auto-heal any intern/non-staff users that may have been incorrectly assigned Specialist/Staff roles
$conn->query("UPDATE users SET role = 'Interns' WHERE (username LIKE 'INT%' OR registration_id IN (SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) IN ('intern', 'interns'))) AND role != 'Interns'");
$conn->query("DELETE FROM staff WHERE user_id IN (SELECT id FROM users WHERE role IN ('Interns', 'Intern', 'Athlete', 'Athletes', 'Coach', 'Coaches', 'Visitor', 'Visitors', 'Client', 'Clients', 'Patient', 'Patients', 'User', 'Users') OR username LIKE 'INT%' OR registration_id IN (SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))");
$conn->query("UPDATE users SET active = 0 WHERE id IN (516, 145, 188) AND id NOT IN (SELECT user_id FROM staff_attendance_log WHERE attendance_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY))");
// Sync clean human full_name from user_profiles to users and staff (avoiding login IDs / emails)
$conn->query("UPDATE users u JOIN user_profiles up ON up.user_id = u.id SET u.full_name = up.full_name WHERE up.full_name IS NOT NULL AND TRIM(up.full_name) != '' AND up.full_name NOT LIKE '%@%' AND (u.full_name IS NULL OR TRIM(u.full_name) = '' OR u.full_name LIKE '%@%')");
$conn->query("UPDATE staff s JOIN user_profiles up ON up.user_id = s.user_id SET s.full_name = up.full_name WHERE up.full_name IS NOT NULL AND TRIM(up.full_name) != '' AND up.full_name NOT LIKE '%@%' AND (s.full_name IS NULL OR TRIM(s.full_name) = '' OR s.full_name LIKE '%@%')");
$conn->query("UPDATE users SET full_name = 'Abhinayaa' WHERE id = 233 AND (full_name IS NULL OR full_name = '' OR full_name LIKE '%@%')");
$conn->query("UPDATE staff SET full_name = 'Abhinayaa' WHERE user_id = 233 AND (full_name IS NULL OR full_name = '' OR full_name LIKE '%@%')");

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
        location_name VARCHAR(255) NULL,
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
} else {
    foreach (['start_type', 'location', 'reason'] as $col) {
        $cr = $conn->query("SHOW COLUMNS FROM staff_attendance LIKE '" . $conn->real_escape_string($col) . "'");
        if ($cr && $cr->num_rows > 0) {
            continue;
        }
        if ($col === 'start_type') {
            $conn->query("ALTER TABLE staff_attendance ADD COLUMN start_type VARCHAR(32) NULL AFTER status");
        } elseif ($col === 'location') {
            $conn->query("ALTER TABLE staff_attendance ADD COLUMN location VARCHAR(255) NULL AFTER start_type");
        } else {
            $conn->query("ALTER TABLE staff_attendance ADD COLUMN reason TEXT NULL AFTER location");
        }
    }
}
attendance_geo_ensure_staff_columns($conn);

// Specialist-equivalent users write to specialist_attendance; the hub reads it as the source of truth for those roles.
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

// Ensure holidays table exists
$conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
    holiday_date DATE NOT NULL,
    holiday_name VARCHAR(120) NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_holiday_date (holiday_date)
)");

$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$holidayYear = (int) date('Y', strtotime($date_filter));
national_holidays_seed_year($conn, $holidayYear);
$status_filter = isset($_GET['status']) ? strtolower(trim((string) $_GET['status'])) : '';
if (!in_array($status_filter, ['present', 'absent'], true)) {
    $status_filter = '';
}
$isSunday = date('w', strtotime($date_filter)) === '0';
$isHoliday = false;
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
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
$has_suspended_col = ($colChk && $colChk->num_rows > 0);
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended_at'");
$has_suspended_at_col = ($colChk && $colChk->num_rows > 0);
$not_suspended_clause = '';
if ($has_suspended_col) {
    if ($has_suspended_at_col) {
        $not_suspended_clause = " AND NOT (COALESCE(u.suspended, 0) = 1 AND (u.suspended_at IS NULL OR DATE(u.suspended_at) <= '" . $conn->real_escape_string($date_filter) . "'))";
    } else {
        $not_suspended_clause = " AND COALESCE(u.suspended, 0) = 0";
    }
}

$sa_roles_list = $super_admin_enabled
    ? "('Specialist', 'Admin', 'IT Support', 'Department Head', 'Frontdesk', 'Centre Head', 'Super Admin')"
    : "('Specialist', 'Admin', 'IT Support', 'Department Head', 'Frontdesk', 'Centre Head')";

$sa_excluded_list = $super_admin_enabled
    ? "('director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')"
    : "('director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')";

$list = [];
$sql = "SELECT u.id AS user_id, u.username, u.role, u.active,
        COALESCE(
            NULLIF(TRIM(up.full_name), ''),
            NULLIF(TRIM((SELECT s.full_name FROM staff s WHERE s.user_id = u.id AND s.full_name != '' AND s.full_name NOT LIKE '%@%' LIMIT 1)), ''),
            NULLIF(TRIM(u.full_name), ''),
            NULLIF(TRIM((SELECT r.full_name FROM registrations r WHERE (r.id = u.registration_id OR r.email = u.username) AND r.full_name != '' AND r.full_name NOT LIKE '%@%' LIMIT 1)), '')
        ) AS staff_name,
        COALESCE(sa.attendance_date, spa.attendance_date) AS attendance_date,
        CASE
            WHEN u.role IN ('Specialist', 'Department Head', 'Centre Head') AND spa.user_id IS NOT NULL THEN spa.start_ts
            ELSE sa.start_ts
        END AS start_ts,
        CASE
            WHEN u.role IN ('Specialist', 'Department Head', 'Centre Head') AND spa.user_id IS NOT NULL THEN spa.end_ts
            ELSE sa.end_ts
        END AS end_ts,
        CASE
            WHEN u.role IN ('Specialist', 'Department Head', 'Centre Head') AND spa.user_id IS NOT NULL THEN IF(spa.start_type = 'leave', 'On Leave', 'Present')
            ELSE sa.status
        END AS status
        FROM users u
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = ?
        LEFT JOIN specialist_attendance spa ON spa.user_id = u.id AND spa.attendance_date = ?
        WHERE u.role IN {$sa_roles_list}
          AND (u.active IS NULL OR u.active != 0)
          AND u.username NOT LIKE 'INT%'
          AND LOWER(TRIM(COALESCE(u.role, ''))) NOT IN {$sa_excluded_list}
          AND (u.registration_id IS NULL OR u.registration_id = 0 OR u.registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))
          {$not_suspended_clause}
        ORDER BY FIELD(u.role, 'Admin', 'Department Head', 'Frontdesk', 'Centre Head', 'Specialist', 'IT Support', 'Super Admin'), staff_name";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("ss", $date_filter, $date_filter);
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
        $row['attendance_date'] = $date_filter;
        $row['is_afternoon_shift'] = in_array((int)$row['user_id'], $afternoon_shift_user_ids, true);
        $rawStatus = $row['status'] === null ? 'Absent' : (string) $row['status'];
        if (($isHoliday || $nationalHoliday) && $rawStatus === 'Absent')
            $rawStatus = $holidayLabel !== '' ? $holidayLabel : 'Holiday';
        if (!$isHoliday && $isSunday && $rawStatus === 'Absent')
            $rawStatus = 'Sunday';
        $row['status'] = $rawStatus;
        $list[] = $row;
    }
    $stmt->close();
}
if ($status_filter === 'present') {
    $list = array_values(array_filter($list, static function ($row) {
        return ($row['status'] ?? '') === 'Present';
    }));
} elseif ($status_filter === 'absent') {
    $list = array_values(array_filter($list, static function ($row) {
        return ($row['status'] ?? '') !== 'Present';
    }));
}

// ── Working Days: count Present days in the selected month per user ──
$workingDays = [];
$monthStart = date('Y-m-01', strtotime($date_filter));
$monthEnd = $date_filter;

$wdConn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if (!$wdConn->connect_error) {
    $wdConn->query("SET time_zone = '+05:30'");

    // staff_attendance (Admin, Frontdesk, IT Support, Super Admin …)
    $wdStmt = $wdConn->prepare(
        "SELECT user_id, COUNT(*) AS cnt FROM staff_attendance
          WHERE attendance_date BETWEEN ? AND ? AND status = 'Present'
          GROUP BY user_id"
    );
    if ($wdStmt) {
        $wdStmt->bind_param("ss", $monthStart, $monthEnd);
        $wdStmt->execute();
        $wdRes = $wdStmt->get_result();
        while ($r = $wdRes->fetch_assoc()) {
            $workingDays[$r['user_id']] = (int) $r['cnt'];
        }
        $wdStmt->close();
    }

    // specialist_attendance (Specialist / Dept Head / Centre Head)
    $spStmt = $wdConn->prepare(
        "SELECT user_id, COUNT(*) AS cnt FROM specialist_attendance
          WHERE attendance_date BETWEEN ? AND ? AND start_type != 'leave'
          GROUP BY user_id"
    );
    if ($spStmt) {
        $spStmt->bind_param("ss", $monthStart, $monthEnd);
        $spStmt->execute();
        $spRes = $spStmt->get_result();
        while ($r = $spRes->fetch_assoc()) {
            $uid = $r['user_id'];
            if (!isset($workingDays[$uid]) || $r['cnt'] > $workingDays[$uid]) {
                $workingDays[$uid] = (int) $r['cnt'];
            }
        }
        $spStmt->close();
    }

    $wdConn->close();
}

// ── Deduplicate staff members (merge duplicate accounts for the same person) ──
$personMap = [];
foreach ($list as $row) {
    $uid = (int)$row['user_id'];
    $pKey = admin_staff_attendance_person_key($row);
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
    <title>Staff Attendance Hub | Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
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

    <?php $nav_active = 'staff_attendance';
    include 'includes/admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header
            class="bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-10 relative p-6 flex flex-col md:flex-row md:items-center justify-between gap-4" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <div class="flex items-center">
                <button id="mobile-menu-btn"
                    class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-[#0a192f]">Staff Attendance Hub</h1>
                    <p class="text-slate-500 text-sm mt-1">Cross-departmental presence monitoring for all staff roles.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <form method="GET"
                    class="flex flex-wrap items-center gap-2 bg-white/80 backdrop-blur-xl border border-white/50 p-2 rounded-2xl shadow-sm">
                    <input type="date" name="date" value="<?php echo htmlspecialchars($date_filter); ?>"
                        onchange="this.form.submit()"
                        class="bg-transparent border-none text-xs font-black text-[#0a192f] focus:ring-0 cursor-pointer">
                    <label class="sr-only" for="hub-status-filter">Status</label>
                    <select id="hub-status-filter" name="status" onchange="this.form.submit()"
                        class="bg-slate-50 border border-slate-200 rounded-xl text-[10px] font-black uppercase tracking-widest text-[#0a192f] px-3 py-2 pr-8 focus:ring-2 focus:ring-blue-500/30 focus:border-blue-400 cursor-pointer">
                        <option value="" <?php echo $status_filter === '' ? ' selected' : ''; ?>>All staff</option>
                        <option value="present" <?php echo $status_filter === 'present' ? ' selected' : ''; ?>>Present
                        </option>
                        <option value="absent" <?php echo $status_filter === 'absent' ? ' selected' : ''; ?>>Absent
                        </option>
                    </select>
                </form>

                <button type="button" onclick="toggleSuperAdminStaff()"
                    class="px-4 py-2.5 <?php echo $super_admin_enabled ? 'bg-purple-50 hover:bg-purple-100 text-purple-700 border-purple-200' : 'bg-white/80 hover:bg-white text-slate-600 border-slate-200'; ?> border rounded-2xl text-[10px] font-black uppercase tracking-widest transition-all flex items-center gap-2 shadow-sm"
                    title="Toggle inclusion of Super Admin in Staff Presence and Attendance">
                    <span class="w-2 h-2 rounded-full <?php echo $super_admin_enabled ? 'bg-purple-600' : 'bg-slate-400'; ?>"></span>
                    Super Admin as Staff: <?php echo $super_admin_enabled ? 'ON' : 'OFF'; ?>
                </button>

                <div class="relative group">
                    <button
                        class="px-5 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-blue-200 transition-all flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M4 16v1a2 2 0 002 2h12a2 2 0 002-2v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                        </svg>
                        Export Excel
                    </button>
                    <div
                        class="absolute right-0 mt-2 w-48 bg-white rounded-2xl shadow-xl border border-slate-100 py-2 hidden group-hover:block z-50">
                        <a href="admin_staff_attendance_export.php?type=weekly&date=<?php echo urlencode($date_filter); ?>"
                            class="block px-4 py-3 text-[10px] font-black text-slate-600 hover:bg-slate-50 hover:text-blue-600 uppercase tracking-widest">📅
                            Weekly Sheet</a>
                        <a href="admin_staff_attendance_export.php?type=monthly&date=<?php echo urlencode($date_filter); ?>"
                            class="block px-4 py-3 text-[10px] font-black text-slate-600 hover:bg-slate-50 hover:text-blue-600 uppercase tracking-widest">🗓️
                            Monthly Audit</a>
                    </div>
                </div>

                <a href="admin_dashboard.php"
                    class="px-5 py-3 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-2xl font-bold text-[10px] uppercase tracking-widest shadow-sm transition-all">&larr;
                    Dashboard</a>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div
                class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                <div class="p-8 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-black text-[#0a192f]">Staff Attendance Manifest</h2>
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
                                <th class="p-5 text-center">Status</th>
                                <th class="p-5 text-center">Log Intervals</th>
                                <th class="p-5 text-center">Working Days</th>
                                <th class="p-5 text-center">Attendance Access</th>
                                <th class="p-5 text-right">Reference</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($list)): ?>
                                <tr>
                                    <td colspan="7"
                                        class="p-20 text-center text-slate-400 font-bold uppercase tracking-widest text-xs">
                                        <?php echo $status_filter !== '' ? 'No staff match the selected status for this date.' : 'No records found for this cycle'; ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($list as $row):
                                    $s = $row['status'];
                                    $stStyle = "bg-slate-50 text-slate-400 border-slate-100";
                                    if ($s === 'Present')
                                        $stStyle = "bg-emerald-50 text-emerald-600 border-emerald-100";
                                    if ($s === 'Absent')
                                        $stStyle = "bg-red-50 text-red-600 border-red-100";
                                    if ($s === 'Sunday')
                                        $stStyle = "bg-indigo-50 text-indigo-600 border-indigo-100";
                                    if ($s === 'Holiday')
                                        $stStyle = "bg-amber-50 text-amber-600 border-amber-100";
                                    ?>
                                    <tr class="hover:bg-slate-50/50 transition-colors cursor-pointer"
                                        data-attendance-user="<?php echo (int) $row['user_id']; ?>"
                                        data-attendance-date="<?php echo htmlspecialchars($date_filter, ENT_QUOTES, 'UTF-8'); ?>">
                                        <td class="p-5">
                                            <div class="flex items-center gap-3">
                                                <div
                                                    class="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-bold text-xs uppercase">
                                                    <?php echo strtoupper(substr($row['staff_name'], 0, 1)); ?>
                                                </div>
                                                <div class="flex flex-col">
                                                    <span
                                                        class="text-sm font-bold text-[#0a192f] uppercase tracking-tight"><?php echo htmlspecialchars($row['staff_name']); ?></span>
                                                    <div class="flex flex-wrap items-center gap-2 mt-0.5">
                                                        <span
                                                            class="text-[10px] text-slate-400 font-bold uppercase tracking-widest">ID:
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
                                            <span
                                                class="px-3 py-1 <?php echo $stStyle; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border">
                                                <?php echo strtoupper($s); ?>
                                            </span>
                                        </td>
                                        <td class="p-5 text-center">
                                            <div
                                                class="text-[10px] font-black text-[#0a192f] tracking-widest uppercase flex items-center justify-center gap-2">
                                                <span class="text-slate-400">IN</span>
                                                <?php echo $row['start_ts'] ? date('H:i', strtotime($row['start_ts'])) : '--:--'; ?>
                                                <span class="text-slate-200">|</span>
                                                <span class="text-slate-400">OUT</span>
                                                <?php echo $row['end_ts'] ? date('H:i', strtotime($row['end_ts'])) : '--:--'; ?>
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
                                                    <span class="px-2.5 py-1 <?php echo $access_badge_class; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border">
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
                                        <td class="p-5 text-right">
                                            <span
                                                class="text-[10px] text-slate-300 font-mono">STAFF_REQ_00<?php echo $row['user_id']; ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="text-center text-slate-400 text-[10px] font-black uppercase tracking-[0.3em] mt-12 mb-8 italic">
                End of Management Resource Presence Registry</p>
        </div>
    </main>
    <?php include __DIR__ . '/includes/staff_attendance_detail_modal.php'; ?>

    <script>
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
<?php if (isset($conn))
    $conn->close(); ?>
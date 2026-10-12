<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
require_once __DIR__ . '/includes/national_holidays.php';

rbac_require_director_dashboard();

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->query("SET time_zone = '+05:30'");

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

$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['date'])
    ? (string)$_GET['date']
    : date('Y-m-d');
$holidayYear = (int)date('Y', strtotime($date_filter));
national_holidays_seed_year($conn, $holidayYear);
$status_filter = isset($_GET['status']) ? (string)$_GET['status'] : 'All';
$allow_visible_super_admin_users = rbac_session_effective_role() === 'Director';
$page_role_label = 'Director';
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

$super_admin_enabled = attendance_is_super_admin_enabled($conn);
$sa_roles_list = $super_admin_enabled
    ? "('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'IT Support', 'IT', 'Centre Head', 'Super Admin')"
    : "('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'IT Support', 'IT', 'Centre Head')";

$sa_excluded_list = $super_admin_enabled
    ? "('director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')"
    : "('director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')";

// Match the query pattern used by `it_staff_attendance.php`,
// but normalize roles in PHP so the helper (`super_admin_fetch_out_in_map`) can map correctly.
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
        WHERE TRIM(u.role) IN {$sa_roles_list}
          AND (u.active IS NULL OR u.active != 0)
          AND u.username NOT LIKE 'INT%'
          AND LOWER(TRIM(COALESCE(u.role, ''))) NOT IN {$sa_excluded_list}
          AND (u.registration_id IS NULL OR u.registration_id = 0 OR u.registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))
          {$suspend_clause}
        ORDER BY FIELD(TRIM(u.role), 'Admin', 'IT Support', 'Specialist', 'Frontdesk', 'Department Head', 'IT', 'Centre Head', 'Super Admin'), staff_name";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param('s', $date_filter);
    $stmt->execute();
    $res = $stmt->get_result();
    
    while ($row = $res->fetch_assoc()) {
        if (isset($row['active']) && (int)$row['active'] === 0) {
            continue;
        }
        $row['staff_name'] = clean_staff_display_name($row['staff_name'] ?? '', $row['username'] ?? '');
        $sname = strtoupper(trim((string)($row['staff_name'] ?? '')));
        $uname = strtoupper(trim((string)($row['username'] ?? '')));
        $sa_bad_keys = ['director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users'];
        if (!$super_admin_enabled) {
            $sa_bad_keys[] = 'superadmin';
            $sa_bad_keys[] = 'super admin';
        }
        if (strpos($sname, 'INT') === 0 || strpos($uname, 'INT') === 0 || in_array(strtolower($row['role'] ?? ''), $sa_bad_keys, true)) {
            continue;
        }
        $roleVisible = (string)($row['role'] ?? '');

        // Canonical category used for inclusion checks + helper mapping.
        $roleCanonical = $roleVisible;
        if ($roleVisible === 'Super Admin') {
            if (!$super_admin_enabled) {
                continue; // Super Admin setting disabled
            }
            $roleCanonical = 'Admin';
        } else {
            // Normalize variants to what the helper expects.
            if ($roleVisible === 'Frontdesk' || $roleVisible === 'Department Head') {
                $roleCanonical = 'Specialist';
            } elseif ($roleVisible === 'IT') {
                $roleCanonical = 'IT Support';
            }
        }

        if (!in_array($roleCanonical, ['Admin', 'Specialist', 'IT Support'], true)) {
            continue;
        }
        // Keep visible role label as-is (including "Super Admin" when allowed).
        $row['role'] = $roleVisible;

        $row['attendance_date'] = $date_filter;
        $row['is_afternoon_shift'] = in_array((int)$row['user_id'], $afternoon_shift_user_ids, true);
        $rawStatus = $row['status'] === null ? 'Absent' : (string)$row['status'];
        
        if (($isHoliday || $nationalHoliday) && $rawStatus === 'Absent') $rawStatus = $holidayLabel !== '' ? $holidayLabel : 'Holiday';
        if (!$isHoliday && $isSunday && $rawStatus === 'Absent') $rawStatus = 'Sunday';
        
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

        // For the visible table we keep the role labels as in `users.role` (same as IT staff attendance page).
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

// --- ATTENDANCE REPORT PRE-CALCULATIONS ---
$startDateLimit = date('Y-m-d', strtotime('-29 days'));
$endDateLimit = date('Y-m-d');

$saMap = [];
$saStmt = $conn->prepare("SELECT user_id, attendance_date, status FROM staff_attendance WHERE attendance_date BETWEEN ? AND ?");
if ($saStmt) {
    $saStmt->bind_param('ss', $startDateLimit, $endDateLimit);
    $saStmt->execute();
    $res = $saStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $saMap[$row['user_id']][$row['attendance_date']] = $row['status'];
    }
    $saStmt->close();
}

$spaMap = [];
$spaStmt = $conn->prepare("SELECT user_id, attendance_date, start_type FROM specialist_attendance WHERE attendance_date BETWEEN ? AND ?");
if ($spaStmt) {
    $spaStmt->bind_param('ss', $startDateLimit, $endDateLimit);
    $spaStmt->execute();
    $res = $spaStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $spaMap[$row['user_id']][$row['attendance_date']] = $row['start_type'];
    }
    $spaStmt->close();
}

$leaveMap = [];
$lv_tbl = $conn->query("SHOW TABLES LIKE 'consultant_leave_applications'");
if ($lv_tbl && $lv_tbl->num_rows > 0) {
    $lvStmt = $conn->prepare("SELECT user_id, start_date, end_date FROM consultant_leave_applications WHERE status = 'approved' AND (start_date <= ? AND end_date >= ?)");
    if ($lvStmt) {
        $lvStmt->bind_param('ss', $endDateLimit, $startDateLimit);
        $lvStmt->execute();
        $res = $lvStmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $uid = (int)$row['user_id'];
            $start = $row['start_date'];
            $end = $row['end_date'];
            
            $cur = new DateTime($start);
            $last = new DateTime($end);
            while ($cur <= $last) {
                $dStr = $cur->format('Y-m-d');
                if ($dStr >= $startDateLimit && $dStr <= $endDateLimit) {
                    $leaveMap[$uid][$dStr] = true;
                }
                $cur->modify('+1 day');
            }
        }
        $lvStmt->close();
    }
}

$holidayMap = [];
$hStmt = $conn->prepare("SELECT holiday_date FROM staff_holidays WHERE holiday_date BETWEEN ? AND ?");
if ($hStmt) {
    $hStmt->bind_param('ss', $startDateLimit, $endDateLimit);
    $hStmt->execute();
    $res = $hStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $holidayMap[$row['holiday_date']] = true;
    }
    $hStmt->close();
}

if (!function_exists('calculateStats')) {
    function calculateStats(int $userId, string $userRole, int $daysCount, array $saMap, array $spaMap, array $leaveMap, array $holidayMap): array {
        $present = 0;
        $absent = 0;
        $onLeave = 0;
        
        for ($i = 0; $i < $daysCount; $i++) {
            $date = date('Y-m-d', strtotime("-$i days"));
            
            $status = 'Absent';
            if (isset($leaveMap[$userId][$date])) {
                $status = 'On Leave';
            } elseif (in_array($userRole, ['Specialist', 'Department Head', 'Centre Head'], true)) {
                if (isset($spaMap[$userId][$date])) {
                    $status = ($spaMap[$userId][$date] === 'leave') ? 'On Leave' : 'Present';
                } elseif (isset($saMap[$userId][$date])) {
                    $status = $saMap[$userId][$date];
                }
            } else {
                if (isset($saMap[$userId][$date])) {
                    $status = $saMap[$userId][$date];
                }
            }
            
            $isSunday = date('w', strtotime($date)) === '0';
            $isHoliday = isset($holidayMap[$date]);
            
            if ($status === 'Present') {
                $present++;
            } elseif ($status === 'On Leave') {
                $onLeave++;
            } else {
                if (!$isSunday && !$isHoliday) {
                    $absent++;
                }
            }
        }
        
        $total = $present + $absent + $onLeave;
        $rate = $total > 0 ? (int)round(($present / $total) * 100) : 0;
        
        return [
            'present' => $present,
            'absent' => $absent,
            'on_leave' => $onLeave,
            'rate' => $rate
        ];
    }
}

$reportList = [];
$uQuery = "SELECT u.id AS user_id, u.role, COALESCE(up.full_name, u.full_name, u.username) AS staff_name
           FROM users u
           LEFT JOIN user_profiles up ON up.user_id = u.id
           WHERE TRIM(u.role) IN {$sa_roles_list}
           ORDER BY FIELD(TRIM(u.role), 'IT Support', 'Admin', 'Department Head', 'Centre Head', 'Frontdesk', 'Specialist', 'Super Admin'), staff_name";
$uRes = $conn->query($uQuery);
if ($uRes) {
    while ($row = $uRes->fetch_assoc()) {
        $uid = (int)$row['user_id'];
        $role = $row['role'];
        $name = $row['staff_name'];
        
        $weeklyStats = calculateStats($uid, $role, 7, $saMap, $spaMap, $leaveMap, $holidayMap);
        $monthlyStats = calculateStats($uid, $role, 30, $saMap, $spaMap, $leaveMap, $holidayMap);
        
        $reportList[] = [
            'user_id' => $uid,
            'staff_name' => $name,
            'role' => $role,
            'is_afternoon_shift' => in_array($uid, $afternoon_shift_user_ids, true),
            'weekly' => $weeklyStats,
            'monthly' => $monthlyStats
        ];
    }
}
// --- END ATTENDANCE REPORT PRE-CALCULATIONS ---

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
    <?php $nav_active = 'staff_attendance'; include __DIR__ . '/includes/director_sidebar.php'; ?>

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
            <a href="director_dashboard.php" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 rounded-lg font-bold text-xs shadow-sm transition-all">&larr; Dashboard</a>
        <?php
        $it_header_extra = ob_get_clean();
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <!-- Tabs Navigation -->
            <div class="mb-6 flex gap-4 border-b border-slate-200/60 pb-px text-sm font-bold text-slate-400">
                <button type="button" id="tab-manifest-btn" class="pb-3 border-b-2 border-blue-600 text-blue-600 focus:outline-none transition-all px-2 flex items-center gap-1.5">
                    📋 Manifest
                </button>
                <button type="button" id="tab-report-btn" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all px-2 flex items-center gap-1.5">
                    📊 Attendance Report
                </button>
            </div>

            <!-- Manifest View -->
            <div id="manifest-container" class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                <div class="p-8 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-black text-[#0a192f]">Staff Attendance Manifest</h2>
                        <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Diagnostic Log • <?php echo date('M d, Y', strtotime($date_filter)); ?></p>
                    </div>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                <th class="p-5">Staff Identity</th>
                                <th class="p-5 text-center">Authorization</th>
                                <th class="p-5 text-center">Status</th>
                                <th class="p-5 text-center">Log Intervals</th>
                                <th class="p-5 text-center">Attendance Access</th>
                                <th class="p-5 text-right">Reference</th>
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
                                            <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">ENTITY_ID: #<?php echo str_pad($row['user_id'], 3, '0', STR_PAD_LEFT); ?></span>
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
                                </td>
                                <td class="p-5 text-center">
                                    <div class="text-[10px] font-black text-[#0a192f] tracking-widest uppercase flex items-center justify-center gap-2">
                                        <span class="text-slate-400">IN</span> <?php echo $row['start_ts'] ? date('H:i', strtotime($row['start_ts'])) : '--:--'; ?>
                                        <span class="text-slate-200">|</span>
                                        <span class="text-slate-400">OUT</span> <?php echo $row['end_ts'] ? date('H:i', strtotime($row['end_ts'])) : '--:--'; ?>
                                    </div>
                                </td>
                                <td class="p-5 text-center">
                                    <?php
                                    $is_specialist = ($row['role'] === 'Specialist');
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
                                    <span class="text-[10px] text-slate-300 font-mono">STAFF_REQ_00<?php echo (int)$row['user_id']; ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div> <!-- End Manifest View -->

            <!-- Report View -->
            <div id="report-container" class="hidden bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                <div class="p-8 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-black text-[#0a192f]">Staff Attendance Report</h2>
                        <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Aggregated Metrics Overview</p>
                    </div>
                    <div class="flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200/50">
                        <button type="button" id="btn-report-weekly" class="px-4 py-1.5 bg-white text-blue-600 shadow-sm rounded-lg text-xs font-black transition-all">Weekly</button>
                        <button type="button" id="btn-report-monthly" class="px-4 py-1.5 text-slate-500 rounded-lg text-xs font-bold transition-all">Monthly</button>
                    </div>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                <th class="p-5">Staff Identity</th>
                                <th class="p-5 text-center">Authorization</th>
                                <th class="p-5 text-center">Period</th>
                                <th class="p-5 text-center">Present</th>
                                <th class="p-5 text-center">Absent</th>
                                <th class="p-5 text-center">On Leave</th>
                                <th class="p-5 text-center">Attendance Rate</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($reportList as $rep): ?>
                            <!-- Weekly Row -->
                            <tr class="js-report-row-weekly hover:bg-slate-50/50 transition-colors">
                                <td class="p-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-bold text-xs uppercase">
                                            <?php echo strtoupper(substr($rep['staff_name'], 0, 1)); ?>
                                        </div>
                                        <div class="flex flex-col">
                                            <span class="text-sm font-bold text-[#0a192f] uppercase tracking-tight"><?php echo htmlspecialchars($rep['staff_name']); ?></span>
                                            <div class="flex flex-wrap items-center gap-2 mt-0.5">
                                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest">ENTITY_ID: #<?php echo str_pad((string)$rep['user_id'], 3, '0', STR_PAD_LEFT); ?></span>
                                                <?php if (in_array($rep['role'], ['Specialist', 'Department Head', 'Centre Head'], true)): ?>
                                                    <?php if (!empty($rep['is_afternoon_shift'])): ?>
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
                                        <?php echo htmlspecialchars($rep['role']); ?>
                                    </span>
                                </td>
                                <td class="p-5 text-center text-xs font-bold text-slate-500 uppercase tracking-wider">Last 7 Days</td>
                                <td class="p-5 text-center text-sm font-black text-emerald-600"><?php echo $rep['weekly']['present']; ?>d</td>
                                <td class="p-5 text-center text-sm font-black text-red-500"><?php echo $rep['weekly']['absent']; ?>d</td>
                                <td class="p-5 text-center text-sm font-black text-blue-500"><?php echo $rep['weekly']['on_leave']; ?>d</td>
                                <td class="p-5 text-center">
                                    <div class="inline-flex items-center gap-2">
                                        <span class="text-sm font-black text-slate-700"><?php echo $rep['weekly']['rate']; ?>%</span>
                                        <div class="w-16 bg-slate-100 rounded-full h-1.5 overflow-hidden">
                                            <div class="bg-emerald-500 h-1.5" style="width: <?php echo $rep['weekly']['rate']; ?>%"></div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <!-- Monthly Row -->
                            <tr class="js-report-row-monthly hidden hover:bg-slate-50/50 transition-colors">
                                <td class="p-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-bold text-xs uppercase">
                                            <?php echo strtoupper(substr($rep['staff_name'], 0, 1)); ?>
                                        </div>
                                        <div class="flex flex-col">
                                            <span class="text-sm font-bold text-[#0a192f] uppercase tracking-tight"><?php echo htmlspecialchars($rep['staff_name']); ?></span>
                                            <div class="flex flex-wrap items-center gap-2 mt-0.5">
                                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest">ENTITY_ID: #<?php echo str_pad((string)$rep['user_id'], 3, '0', STR_PAD_LEFT); ?></span>
                                                <?php if (in_array($rep['role'], ['Specialist', 'Department Head', 'Centre Head'], true)): ?>
                                                    <?php if (!empty($rep['is_afternoon_shift'])): ?>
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
                                        <?php echo htmlspecialchars($rep['role']); ?>
                                    </span>
                                </td>
                                <td class="p-5 text-center text-xs font-bold text-slate-500 uppercase tracking-wider">Last 30 Days</td>
                                <td class="p-5 text-center text-sm font-black text-emerald-600"><?php echo $rep['monthly']['present']; ?>d</td>
                                <td class="p-5 text-center text-sm font-black text-red-500"><?php echo $rep['monthly']['absent']; ?>d</td>
                                <td class="p-5 text-center text-sm font-black text-blue-500"><?php echo $rep['monthly']['on_leave']; ?>d</td>
                                <td class="p-5 text-center">
                                    <div class="inline-flex items-center gap-2">
                                        <span class="text-sm font-black text-slate-700"><?php echo $rep['monthly']['rate']; ?>%</span>
                                        <div class="w-16 bg-slate-100 rounded-full h-1.5 overflow-hidden">
                                            <div class="bg-emerald-500 h-1.5" style="width: <?php echo $rep['monthly']['rate']; ?>%"></div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div> <!-- End Report View -->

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

        // Tab switching
        var tabManifestBtn = document.getElementById('tab-manifest-btn');
        var tabReportBtn = document.getElementById('tab-report-btn');
        var manifestContainer = document.getElementById('manifest-container');
        var reportContainer = document.getElementById('report-container');

        if (tabManifestBtn && tabReportBtn && manifestContainer && reportContainer) {
            tabManifestBtn.addEventListener('click', function() {
                tabManifestBtn.classList.add('border-blue-600', 'text-blue-600');
                tabManifestBtn.classList.remove('border-transparent', 'text-slate-400');
                tabReportBtn.classList.remove('border-blue-600', 'text-blue-600');
                tabReportBtn.classList.add('border-transparent', 'text-slate-400');
                
                manifestContainer.classList.remove('hidden');
                reportContainer.classList.add('hidden');
            });

            tabReportBtn.addEventListener('click', function() {
                tabReportBtn.classList.add('border-blue-600', 'text-blue-600');
                tabReportBtn.classList.remove('border-transparent', 'text-slate-400');
                tabManifestBtn.classList.remove('border-blue-600', 'text-blue-600');
                tabManifestBtn.classList.add('border-transparent', 'text-slate-400');
                
                reportContainer.classList.remove('hidden');
                manifestContainer.classList.add('hidden');
            });
        }

        // Weekly / Monthly report filter
        var btnReportWeekly = document.getElementById('btn-report-weekly');
        var btnReportMonthly = document.getElementById('btn-report-monthly');
        var weeklyRows = document.querySelectorAll('.js-report-row-weekly');
        var monthlyRows = document.querySelectorAll('.js-report-row-monthly');

        if (btnReportWeekly && btnReportMonthly) {
            btnReportWeekly.addEventListener('click', function() {
                btnReportWeekly.classList.add('bg-white', 'text-blue-600', 'shadow-sm');
                btnReportWeekly.classList.remove('text-slate-500');
                btnReportWeekly.classList.add('font-black');
                btnReportWeekly.classList.remove('font-bold');

                btnReportMonthly.classList.remove('bg-white', 'text-blue-600', 'shadow-sm');
                btnReportMonthly.classList.add('text-slate-500');
                btnReportMonthly.classList.add('font-bold');
                btnReportMonthly.classList.remove('font-black');

                weeklyRows.forEach(row => row.classList.remove('hidden'));
                monthlyRows.forEach(row => row.classList.add('hidden'));
            });

            btnReportMonthly.addEventListener('click', function() {
                btnReportMonthly.classList.add('bg-white', 'text-blue-600', 'shadow-sm');
                btnReportMonthly.classList.remove('text-slate-500');
                btnReportMonthly.classList.add('font-black');
                btnReportMonthly.classList.remove('font-bold');

                btnReportWeekly.classList.remove('bg-white', 'text-blue-600', 'shadow-sm');
                btnReportWeekly.classList.add('text-slate-500');
                btnReportWeekly.classList.add('font-bold');
                btnReportWeekly.classList.remove('font-black');

                weeklyRows.forEach(row => row.classList.add('hidden'));
                monthlyRows.forEach(row => row.classList.remove('hidden'));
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


<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
rbac_require_it_console_access();

// Restrict access to authorized payroll managers only
$currentUser = strtolower(trim((string)($_SESSION['login_username'] ?? '')));
if (!in_array($currentUser, ['bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com'], true)) {
    header('Location: login.html');
    exit;
}
require_once __DIR__ . '/includes/national_holidays.php';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error)
    die("Database connection failed.");
$conn->query("SET time_zone = '+05:30'");

// Ensure per-month salary settings table (e.g. for PT toggle)
$conn->query("CREATE TABLE IF NOT EXISTS staff_salary_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    salary_month VARCHAR(7) DEFAULT NULL,
    deduct_pt TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_user_month (user_id, salary_month)
)");

// Migrate staff_salary_settings to be scoped per month if it still has the old user-only unique key
// (previously the PT toggle applied to a staff member for every month at once).
$checkPTMonthCol = $conn->query("SHOW COLUMNS FROM staff_salary_settings LIKE 'salary_month'");
if ($checkPTMonthCol && $checkPTMonthCol->num_rows === 0) {
    $conn->query("ALTER TABLE staff_salary_settings ADD COLUMN salary_month VARCHAR(7) DEFAULT NULL");
    $currMonthPT = date('Y-m');
    $conn->query("UPDATE staff_salary_settings SET salary_month = '$currMonthPT' WHERE salary_month IS NULL");

    $ptIndexCheck = $conn->query("SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'staff_salary_settings' AND INDEX_NAME = 'uk_user'");
    if ($ptIndexCheck && $ptIndexCheck->num_rows > 0) {
        $conn->query("ALTER TABLE staff_salary_settings DROP INDEX uk_user");
    }
    $conn->query("ALTER TABLE staff_salary_settings ADD UNIQUE KEY uk_user_month (user_id, salary_month)");
}

// Ensure staff_monthly_salary table exists
$conn->query("CREATE TABLE IF NOT EXISTS staff_monthly_salary (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    monthly_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_user (user_id)
)");

// Migrate existing PT settings to the new table if deduct_pt column still exists in staff_monthly_salary
$checkLegacyPT = $conn->query("SHOW COLUMNS FROM staff_monthly_salary LIKE 'deduct_pt'");
if ($checkLegacyPT && $checkLegacyPT->num_rows > 0) {
    $conn->query("INSERT IGNORE INTO staff_salary_settings (user_id, deduct_pt) SELECT user_id, deduct_pt FROM staff_monthly_salary");
    $conn->query("ALTER TABLE staff_monthly_salary DROP COLUMN deduct_pt");
}

// Add salary_month column to staff_monthly_salary if missing
$checkMonthCol = $conn->query("SHOW COLUMNS FROM staff_monthly_salary LIKE 'salary_month'");
if ($checkMonthCol && $checkMonthCol->num_rows === 0) {
    $conn->query("ALTER TABLE staff_monthly_salary ADD COLUMN salary_month VARCHAR(7) DEFAULT NULL");
    $currMonth = date('Y-m');
    $conn->query("UPDATE staff_monthly_salary SET salary_month = '$currMonth' WHERE salary_month IS NULL");

    // Drop unique key uk_user and add unique key uk_user_month (user_id, salary_month)
    $indexCheck = $conn->query("SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA='ilitmysport_sportdb' AND TABLE_NAME='staff_monthly_salary' AND INDEX_NAME='uk_user'");
    if ($indexCheck && $indexCheck->num_rows > 0) {
        $conn->query("ALTER TABLE staff_monthly_salary DROP INDEX uk_user");
    }
    $conn->query("ALTER TABLE staff_monthly_salary ADD UNIQUE KEY uk_user_month (user_id, salary_month)");
}

// AJAX: save salary
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_salary') {
    header('Content-Type: application/json');
    $uid = (int) ($_POST['user_id'] ?? 0);
    $sal = (float) ($_POST['salary'] ?? 0);
    $month = $_POST['month'] ?? '';
    if ($uid <= 0 || $sal < 0 || !preg_match('/^\d{4}-\d{2}$/', $month)) {
        echo json_encode(['ok' => false, 'error' => 'Invalid parameters']);
        exit;
    }
    $st = $conn->prepare("INSERT INTO staff_monthly_salary (user_id, salary_month, monthly_salary) VALUES (?,?,?) ON DUPLICATE KEY UPDATE monthly_salary=?");
    $st->bind_param('isdd', $uid, $month, $sal, $sal);
    $ok = $st->execute();
    $st->close();

    if ($ok) {
        // Synchronize with staff_bank_details
        $st2 = $conn->prepare("INSERT INTO staff_bank_details (user_id, salary_month, monthly_salary) VALUES (?,?,?) ON DUPLICATE KEY UPDATE monthly_salary=VALUES(monthly_salary)");
        if ($st2) {
            $st2->bind_param('isd', $uid, $month, $sal);
            $st2->execute();
            $st2->close();
        }
    }

    echo json_encode(['ok' => $ok]);
    exit;
}

// AJAX: save PT preference
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_pt') {
    header('Content-Type: application/json');
    $uid = (int) ($_POST['user_id'] ?? 0);
    $deduct_pt = (int) ($_POST['deduct_pt'] ?? 0);
    $ptMonth = $_POST['month'] ?? '';
    if ($uid <= 0 || !preg_match('/^\d{4}-\d{2}$/', $ptMonth)) {
        echo json_encode(['ok' => false, 'error' => 'Invalid']);
        exit;
    }
    $st = $conn->prepare("INSERT INTO staff_salary_settings (user_id, salary_month, deduct_pt) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE deduct_pt=?");
    $st->bind_param('isii', $uid, $ptMonth, $deduct_pt, $deduct_pt);
    $ok = $st->execute();
    $st->close();
    echo json_encode(['ok' => $ok]);
    exit;
}

// Month param
$month_str = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])) ? $_GET['month'] : date('Y-m');
$month_start = $month_str . '-01';
$month_end = date('Y-m-t', strtotime($month_start));
$calc_end = min($month_end, date('Y-m-d')); // don't count future days
$month_label = date('F Y', strtotime($month_start));

// Holidays for the month
$holidayYear = (int) date('Y', strtotime($month_start));
national_holidays_seed_year($conn, $holidayYear);
$holidays = [];
$hRes = $conn->query("SELECT holiday_date FROM staff_holidays WHERE holiday_date BETWEEN '$month_start' AND '$month_end'");
while ($h = $hRes->fetch_assoc())
    $holidays[$h['holiday_date']] = true;
$nhRes = $conn->query("SELECT holiday_date FROM national_holidays WHERE holiday_date BETWEEN '$month_start' AND '$month_end' AND is_active=1");
if ($nhRes)
    while ($nh = $nhRes->fetch_assoc())
        $holidays[$nh['holiday_date']] = true;

// Total calendar days in range
function count_calendar_days(string $from, string $to): int
{
    $from_time = strtotime($from);
    $to_time = strtotime($to);
    $diff = $to_time - $from_time;
    return (int) round($diff / (60 * 60 * 24)) + 1;
}

// Scheduled working days in range (Mon-Sat, excl holidays)
function count_scheduled_working_days(string $from, string $to, array $holidays): int
{
    $cnt = 0;
    $d = $from;
    while ($d <= $to) {
        if (date('w', strtotime($d)) !== '0' && !isset($holidays[$d]))
            $cnt++;
        $d = date('Y-m-d', strtotime($d . ' +1 day'));
    }
    return $cnt;
}

// Count Sundays in range
function count_sundays(string $from, string $to): int
{
    $cnt = 0;
    $d = $from;
    while ($d <= $to) {
        if (date('w', strtotime($d)) === '0') {
            $cnt++;
        }
        $d = date('Y-m-d', strtotime($d . ' +1 day'));
    }
    return $cnt;
}

$totalWorkingDays = count_calendar_days($month_start, $calc_end);
$scheduledWorkingDays = count_scheduled_working_days($month_start, $calc_end, $holidays);

require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
$super_admin_enabled = attendance_is_super_admin_enabled($conn);

$sa_roles_salary = $super_admin_enabled
    ? "('Admin','Frontdesk','Specialist','Department Head','IT Support','Super Admin','Centre Head')"
    : "('Admin','Frontdesk','Specialist','Department Head','IT Support','Centre Head')";

$sa_excluded_salary = $super_admin_enabled
    ? "('director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')"
    : "('director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')";

// Fetch staff + salary
$staff = [];
$sRes = $conn->query("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS name, u.role, u.active,
    COALESCE(sms.monthly_salary, 0) AS monthly_salary,
    COALESCE(sss.deduct_pt, 0) AS deduct_pt
    FROM users u
    LEFT JOIN user_profiles up ON up.user_id = u.id
    LEFT JOIN staff_monthly_salary sms ON (sms.user_id = u.id AND sms.salary_month = '$month_str')
    LEFT JOIN staff_salary_settings sss ON (sss.user_id = u.id AND sss.salary_month = '$month_str')
    WHERE u.role IN {$sa_roles_salary}
      AND (u.active IS NULL OR u.active != 0)
      AND u.username NOT LIKE 'INT%'
      AND LOWER(TRIM(COALESCE(u.role, ''))) NOT IN {$sa_excluded_salary}
      AND (u.registration_id IS NULL OR u.registration_id = 0 OR u.registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))
    ORDER BY FIELD(u.role,'Super Admin','IT Support','Admin','Department Head','Frontdesk','Centre Head','Specialist'), name");
$sa_bad_keys = ['director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users'];
if (!$super_admin_enabled) {
    $sa_bad_keys[] = 'superadmin';
    $sa_bad_keys[] = 'super admin';
}
while ($r = $sRes->fetch_assoc()) {
    if (isset($r['active']) && (int)$r['active'] === 0) {
        continue;
    }
    if (in_array(strtolower($r['role'] ?? ''), $sa_bad_keys, true)) {
        continue;
    }
    $staff[] = $r;
}

// Per-user calculations
foreach ($staff as &$s) {
    $uid = (int) $s['id'];

    // 1. Fetch present dates for this user in the target month
    $presentDates = [];
    $pSt = $conn->prepare("SELECT attendance_date FROM staff_attendance WHERE user_id=? AND attendance_date BETWEEN ? AND ? AND status='Present'");
    if ($pSt) {
        $pSt->bind_param('iss', $uid, $month_start, $calc_end);
        $pSt->execute();
        $pRes = $pSt->get_result();
        while ($pRow = $pRes->fetch_assoc()) {
            $presentDates[$pRow['attendance_date']] = true;
        }
        $pSt->close();
    }

    $spSt = $conn->prepare("SELECT attendance_date FROM specialist_attendance WHERE user_id=? AND attendance_date BETWEEN ? AND ? AND start_type!='leave'");
    if ($spSt) {
        $spSt->bind_param('iss', $uid, $month_start, $calc_end);
        $spSt->execute();
        $spRes = $spSt->get_result();
        while ($spRow = $spRes->fetch_assoc()) {
            $presentDates[$spRow['attendance_date']] = true;
        }
        $spSt->close();
    }

    // 2. Fetch approved leaves for this user in the target month
    $leaves = [];
    $lSt = $conn->prepare("SELECT leave_type, start_date, end_date, no_of_days FROM consultant_leave_applications WHERE user_id=? AND status='approved' AND start_date<=? AND end_date>=?");
    if ($lSt) {
        $lSt->bind_param('iss', $uid, $calc_end, $month_start);
        $lSt->execute();
        $lRes = $lSt->get_result();
        while ($lr = $lRes->fetch_assoc()) {
            $ls = max($lr['start_date'], $month_start);
            $le = min($lr['end_date'], $calc_end);

            // Compute leave weight per scheduled working day in application range
            $app_start = $lr['start_date'];
            $app_end = $lr['end_date'];
            
            $app_holidays = [];
            $ahRes = $conn->query("SELECT holiday_date FROM staff_holidays WHERE holiday_date BETWEEN '$app_start' AND '$app_end'");
            if ($ahRes) {
                while ($ah = $ahRes->fetch_assoc()) {
                    $app_holidays[$ah['holiday_date']] = true;
                }
            }
            $anhRes = $conn->query("SELECT holiday_date FROM national_holidays WHERE holiday_date BETWEEN '$app_start' AND '$app_end' AND is_active=1");
            if ($anhRes) {
                while ($anh = $anhRes->fetch_assoc()) {
                    $app_holidays[$anh['holiday_date']] = true;
                }
            }

            $total_scheduled_leave_days = count_scheduled_working_days($app_start, $app_end, $app_holidays);
            $no_of_days = $lr['no_of_days'] !== null ? (float)$lr['no_of_days'] : (float)$total_scheduled_leave_days;

            $weight = 1.0;
            if ($total_scheduled_leave_days > 0) {
                $weight = min(1.0, $no_of_days / $total_scheduled_leave_days);
            }

            $d = $ls;
            while ($d <= $le) {
                if (date('w', strtotime($d)) !== '0' && !isset($holidays[$d])) {
                    $leaves[$d] = [
                        'type' => $lr['leave_type'],
                        'weight' => $weight
                    ];
                }
                $d = date('Y-m-d', strtotime($d . ' +1 day'));
            }
        }
        $lSt->close();
    }

    // 3. Loop through scheduled working days of the month to resolve counts
    $presentDays = 0.0;
    $paidLeaveDays = 0.0;
    $uplDays = 0.0;
    $absentDays = 0.0;

    $d = $month_start;
    while ($d <= $calc_end) {
        if (date('w', strtotime($d)) === '0' || isset($holidays[$d])) {
            $d = date('Y-m-d', strtotime($d . ' +1 day'));
            continue;
        }

        $has_leave = isset($leaves[$d]);
        $is_present = isset($presentDates[$d]);

        if ($has_leave) {
            $ltype = $leaves[$d]['type'];
            $weight = $leaves[$d]['weight'];

            if ($ltype === 'UPL') {
                $uplDays += $weight;
            } else {
                $paidLeaveDays += $weight;
            }

            if ($is_present) {
                if ($weight < 1.0) {
                    $presentDays += (1.0 - $weight);
                }
            } else {
                if ($weight < 1.0) {
                    $absentDays += (1.0 - $weight);
                }
            }
        } else {
            if ($is_present) {
                $presentDays += 1.0;
            } else {
                $absentDays += 1.0;
            }
        }

        $d = date('Y-m-d', strtotime($d . ' +1 day'));
    }

    $deductionDays = $absentDays + $uplDays;
    $monthlySalary = (float) $s['monthly_salary'];
    $dailyRate = $totalWorkingDays > 0 ? $monthlySalary / $totalWorkingDays : 0;
    $deduction = $dailyRate * $deductionDays;
    
    $deductPT = isset($s['deduct_pt']) ? (int) $s['deduct_pt'] : 0;
    $ptAmount = $deductPT ? 200.00 : 0.00;
    $netSalary = $monthlySalary > 0 ? ($monthlySalary - $deduction - $ptAmount) : 0;

    // Add Sundays to present days count
    $sundaysInMonth = count_sundays($month_start, $calc_end);
    $presentDays += $sundaysInMonth;

    $s['present_days'] = $presentDays;
    $s['paid_leave_days'] = $paidLeaveDays;
    $s['upl_days'] = $uplDays;
    $s['absent_days'] = $absentDays;
    $s['deduction_days'] = $deductionDays;
    $s['daily_rate'] = $dailyRate;
    $s['deduction'] = $deduction;
    $s['pt_amount'] = $ptAmount;
    $s['net_salary'] = $netSalary;
}
unset($s);

// Navigation months
$prev_month = date('Y-m', strtotime($month_str . '-01 -1 month'));
$next_month = date('Y-m', strtotime($month_str . '-01 +1 month'));

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salary Management – IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;900&display=swap" rel="stylesheet">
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

        .salary-input:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, .2);
        }

        .save-btn {
            transition: all .15s;
        }

        .save-btn.saved {
            background: #d1fae5 !important;
            color: #065f46 !important;
            border-color: #a7f3d0 !important;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <?php $it_nav_active = 'attendance';
    include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Salary Management';
        $it_header_subtitle = 'Define monthly salary per staff and view auto-calculated net pay based on attendance.';
        $it_header_extra = '<a href="it_staff_attendance.php" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">&larr; Attendance</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6">

            <!-- Month navigator -->
            <div class="mb-6 flex flex-wrap items-center gap-4">
                <div
                    class="flex items-center gap-2 bg-white/80 border border-slate-200 rounded-2xl px-4 py-2.5 shadow-sm">
                    <a href="?month=<?php echo $prev_month; ?>"
                        class="p-1 rounded-lg hover:bg-slate-100 text-slate-500 transition">&larr;</a>
                    <form method="GET" class="flex items-center gap-2">
                        <input type="month" name="month" value="<?php echo htmlspecialchars($month_str); ?>"
                            onchange="this.form.submit()"
                            class="border-none bg-transparent font-black text-sm text-[#0a192f] focus:ring-0 cursor-pointer">
                    </form>
                    <a href="?month=<?php echo $next_month; ?>"
                        class="p-1 rounded-lg hover:bg-slate-100 text-slate-500 transition">&rarr;</a>
                </div>
                <div
                    class="flex items-center gap-3 text-xs font-bold text-slate-500 bg-white/70 border border-slate-200 rounded-2xl px-4 py-2.5 shadow-sm">
                    <span class="w-2 h-2 rounded-full bg-blue-400"></span>
                    <?php echo $totalWorkingDays; ?> working days calculated
                    <span class="text-slate-300">|</span>
                    <span class="text-slate-400">Up to <?php echo date('d M', strtotime($calc_end)); ?></span>
                </div>
                <a href="export_it_salary.php?month=<?php echo urlencode($month_str); ?>"
                    class="flex items-center gap-2 text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-2xl px-4 py-2.5 shadow-sm transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                    </svg>
                    Export to Excel
                </a>
                <!-- Legend -->
                <div class="flex flex-wrap gap-3 text-[10px] font-black uppercase tracking-widest">
                    <span
                        class="flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full">✓
                        Present</span>
                    <span
                        class="flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 border border-blue-200 rounded-full">EL/SL/RH/CMPL
                        — No deduction</span>
                    <span
                        class="flex items-center gap-1.5 px-3 py-1.5 bg-red-50 text-red-700 border border-red-200 rounded-full">UPL
                        + Absent — Deducted</span>
                </div>
            </div>

            <!-- Table -->
            <div class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-3xl shadow-xl overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-black text-[#0a192f]">Salary Report</h2>
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mt-1">
                            <?php echo strtoupper($month_label); ?>
                        </p>
                    </div>
                    <div
                        class="text-xs text-slate-500 font-semibold bg-slate-50 border border-slate-100 rounded-xl px-4 py-2">
                        <?php echo count($staff); ?> staff members
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="bg-slate-50/70 border-b border-slate-100 text-[9px] font-black text-slate-400 uppercase tracking-widest">
                                <th class="px-5 py-3">Staff</th>
                                <th class="px-4 py-3 text-center">Monthly Salary (₹)</th>
                                <th class="px-4 py-3 text-center">Present</th>
                                <th class="px-4 py-3 text-center">Paid Leave<br><span
                                        class="text-[8px] normal-case font-semibold text-slate-300">EL/SL/RH/CMPL</span>
                                </th>
                                <th class="px-4 py-3 text-center">UPL</th>
                                <th class="px-4 py-3 text-center">Absent</th>
                                <th class="px-4 py-3 text-center">Daily Rate (₹)</th>
                                <th class="px-4 py-3 text-center">Deduction (₹)</th>
                                <th class="px-4 py-3 text-center">PT (₹)</th>
                                <th class="px-4 py-3 text-center">Net Salary (₹)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php foreach ($staff as $s): ?>
                                <tr class="hover:bg-slate-50/50 transition-colors"
                                    data-user-id="<?php echo (int) $s['id']; ?>">
                                    <!-- Staff identity -->
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-3">
                                            <div
                                                class="w-9 h-9 rounded-xl bg-gradient-to-br from-slate-100 to-slate-200 flex items-center justify-center text-slate-500 font-black text-xs uppercase">
                                                <?php echo strtoupper(substr($s['name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div class="font-bold text-[#0a192f] text-xs uppercase tracking-tight hover:underline cursor-pointer js-open-bank-details"
                                                    data-user-id="<?php echo (int) $s['id']; ?>"
                                                    data-user-name="<?php echo htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-user-month="<?php echo htmlspecialchars($month_str, ENT_QUOTES, 'UTF-8'); ?>">
                                                    <?php echo htmlspecialchars($s['name']); ?></div>
                                                <div
                                                    class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">
                                                    <?php echo htmlspecialchars($s['role']); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Salary input -->
                                    <td class="px-4 py-4 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <div class="relative">
                                                <span
                                                    class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 font-bold text-xs">₹</span>
                                                <input type="number" min="0" step="100"
                                                    class="salary-input w-32 pl-7 pr-3 py-1.5 text-xs font-bold border border-slate-200 rounded-lg bg-white text-slate-800 text-right"
                                                    value="<?php echo number_format((float) $s['monthly_salary'], 2, '.', ''); ?>"
                                                    data-uid="<?php echo (int) $s['id']; ?>">
                                            </div>
                                            <button
                                                class="save-btn px-3 py-1.5 text-[9px] font-black uppercase tracking-widest border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 rounded-lg transition"
                                                data-uid="<?php echo (int) $s['id']; ?>">Save</button>
                                        </div>
                                    </td>

                                    <!-- Present -->
                                    <td class="px-4 py-4 text-center">
                                        <span
                                            class="inline-flex items-center px-2.5 py-1 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg text-[10px] font-black">
                                            <?php echo $s['present_days']; ?> d
                                        </span>
                                    </td>

                                    <!-- Paid leave -->
                                    <td class="px-4 py-4 text-center">
                                        <?php if ($s['paid_leave_days'] > 0): ?>
                                            <span
                                                class="inline-flex items-center px-2.5 py-1 bg-blue-50 text-blue-700 border border-blue-200 rounded-lg text-[10px] font-black">
                                                <?php echo $s['paid_leave_days']; ?> d
                                            </span>
                                        <?php else: ?>
                                            <span class="text-slate-300 text-xs">—</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- UPL -->
                                    <td class="px-4 py-4 text-center">
                                        <?php if ($s['upl_days'] > 0): ?>
                                            <span
                                                class="inline-flex items-center px-2.5 py-1 bg-orange-50 text-orange-700 border border-orange-200 rounded-lg text-[10px] font-black">
                                                <?php echo $s['upl_days']; ?> d
                                            </span>
                                        <?php else: ?>
                                            <span class="text-slate-300 text-xs">—</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Absent -->
                                    <td class="px-4 py-4 text-center">
                                        <?php if ($s['absent_days'] > 0): ?>
                                            <span
                                                class="inline-flex items-center px-2.5 py-1 bg-red-50 text-red-700 border border-red-200 rounded-lg text-[10px] font-black">
                                                <?php echo $s['absent_days']; ?> d
                                            </span>
                                        <?php else: ?>
                                            <span
                                                class="inline-flex items-center px-2.5 py-1 bg-slate-50 text-slate-400 border border-slate-100 rounded-lg text-[10px] font-black">0
                                                d</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Daily rate -->
                                    <td class="px-4 py-4 text-center text-[11px] font-bold text-slate-500">
                                        <?php echo $s['monthly_salary'] > 0 ? '₹' . number_format($s['daily_rate'], 2) : '—'; ?>
                                    </td>

                                    <!-- Deduction -->
                                    <td class="px-4 py-4 text-center">
                                        <?php if ($s['deduction'] > 0): ?>
                                            <span
                                                class="text-red-600 font-black text-xs">-₹<?php echo number_format($s['deduction'], 2); ?></span>
                                        <?php else: ?>
                                            <span class="text-slate-300 text-xs">—</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- PT Checkbox -->
                                    <td class="px-4 py-4 text-center">
                                        <div class="flex flex-col items-center justify-center gap-1">
                                            <input type="checkbox" 
                                                class="pt-checkbox h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer" 
                                                data-uid="<?php echo (int) $s['id']; ?>"
                                                <?php echo (isset($s['deduct_pt']) && $s['deduct_pt']) ? 'checked' : ''; ?>>
                                            <?php if (isset($s['pt_amount']) && $s['pt_amount'] > 0): ?>
                                                <span class="text-red-500 text-[10px] font-black">-₹200.00</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>

                                    <!-- Net salary -->
                                    <td class="px-4 py-4 text-center">
                                        <?php if ($s['monthly_salary'] > 0): ?>
                                            <div
                                                class="inline-flex items-center gap-1 px-3 py-1.5 bg-gradient-to-r from-emerald-50 to-teal-50 border border-emerald-200 rounded-xl">
                                                <span
                                                    class="text-emerald-700 font-black text-xs">₹<?php echo number_format($s['net_salary'], 2); ?></span>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-slate-300 text-xs font-bold">Not set</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Summary footer -->
                <?php
                $totalNet = array_sum(array_column($staff, 'net_salary'));
                $totalDed = array_sum(array_column($staff, 'deduction'));
                $totalBase = array_sum(array_column($staff, 'monthly_salary'));
                $totalPT = array_sum(array_column($staff, 'pt_amount'));
                ?>
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex flex-wrap gap-6 items-center">
                    <div class="flex flex-col">
                        <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Total Base</span>
                        <span
                            class="text-sm font-black text-slate-700">₹<?php echo number_format($totalBase, 2); ?></span>
                    </div>
                    <div class="w-px h-8 bg-slate-200"></div>
                    <div class="flex flex-col">
                        <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Total
                            Deductions</span>
                        <span
                            class="text-sm font-black text-red-600">-₹<?php echo number_format($totalDed, 2); ?></span>
                    </div>
                    <div class="w-px h-8 bg-slate-200"></div>
                    <div class="flex flex-col">
                        <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Total PT</span>
                        <span
                            class="text-sm font-black text-red-600">-₹<?php echo number_format($totalPT, 2); ?></span>
                    </div>
                    <div class="w-px h-8 bg-slate-200"></div>
                    <div class="flex flex-col">
                        <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Total Net
                            Payable</span>
                        <span
                            class="text-sm font-black text-emerald-700">₹<?php echo number_format($totalNet, 2); ?></span>
                    </div>
                </div>
            </div>

            <!-- Info card -->
            <div
                class="mt-6 p-5 bg-blue-50 border border-blue-100 rounded-2xl text-xs text-blue-800 font-semibold leading-relaxed">
                <strong>Salary Calculation Rules:</strong>
                Daily rate = Monthly salary ÷ Total days in month (e.g., 28, 29, 30, or 31 days).
                <strong class="text-emerald-700">EL, SL, RH, CMPL</strong> — no deduction.
                <strong class="text-red-600">UPL + Absent days</strong> — deducted at daily rate.
                Calculations are up to today for the current month.
            </div>
        </div>
    </main>

    <!-- Toast -->
    <div id="toast"
        class="fixed bottom-6 right-6 z-50 hidden px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl border transition-all">
    </div>

    <script>
        var currentMonth = '<?php echo $month_str; ?>';

        function showToast(msg, ok) {
            var t = document.getElementById('toast');
            t.textContent = msg;
            t.className = 'fixed bottom-6 right-6 z-50 px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl border transition-all ' +
                (ok ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-red-50 text-red-700 border-red-200');
            t.classList.remove('hidden');
            setTimeout(function () { t.classList.add('hidden'); }, 2500);
        }

        document.querySelectorAll('.save-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var uid = btn.getAttribute('data-uid');
                var input = document.querySelector('input.salary-input[data-uid="' + uid + '"]');
                var salary = parseFloat(input.value) || 0;
                btn.disabled = true;
                btn.textContent = '...';
                var fd = new FormData();
                fd.append('action', 'save_salary');
                fd.append('user_id', uid);
                fd.append('salary', salary);
                fd.append('month', currentMonth);
                fetch('it_salary_management.php', { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d.ok) {
                            btn.textContent = 'Saved';
                            btn.classList.add('saved');
                            showToast('Salary saved', true);
                            setTimeout(function () {
                                btn.textContent = 'Save';
                                btn.classList.remove('saved');
                                btn.disabled = false;
                            }, 2000);
                        } else {
                            btn.textContent = 'Save';
                            btn.disabled = false;
                            showToast('Failed to save', false);
                        }
                    })
                    .catch(function () {
                        btn.textContent = 'Save';
                        btn.disabled = false;
                        showToast('Network error', false);
                    });
            });
        });

        // PT Checkbox Toggle
        document.querySelectorAll('.pt-checkbox').forEach(function (chk) {
            chk.addEventListener('change', function () {
                var uid = chk.getAttribute('data-uid');
                var deduct = chk.checked ? 1 : 0;
                var fd = new FormData();
                fd.append('action', 'save_pt');
                fd.append('user_id', uid);
                fd.append('deduct_pt', deduct);
                fd.append('month', currentMonth);
                fetch('it_salary_management.php', { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d.ok) {
                            showToast('PT setting saved', true);
                            setTimeout(function() { window.location.reload(); }, 500);
                        } else {
                            chk.checked = !chk.checked;
                            showToast('Failed to save PT setting', false);
                        }
                    })
                    .catch(function () {
                        chk.checked = !chk.checked;
                        showToast('Network error', false);
                    });
            });
        });

        // Open Bank Details Modal
        document.querySelectorAll('.js-open-bank-details').forEach(function (el) {
            el.addEventListener('click', function () {
                var uid = el.getAttribute('data-user-id');
                var uname = el.getAttribute('data-user-name');
                var umonth = el.getAttribute('data-user-month');
                openBankDetailsModal(uid, uname, umonth);
            });
        });
    </script>
    <?php include __DIR__ . '/includes/bank_details_modal.php'; ?>
</body>

</html>
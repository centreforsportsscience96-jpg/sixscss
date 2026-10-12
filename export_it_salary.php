<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
rbac_require_it_console_access();

// Restrict access to authorized payroll managers only
$currentUser = strtolower(trim((string) ($_SESSION['login_username'] ?? '')));
if (!in_array($currentUser, ['bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com'], true)) {
    header('Location: login.html');
    exit;
}

require_once __DIR__ . '/includes/national_holidays.php';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->query("SET time_zone = '+05:30'");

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
while ($h = $hRes->fetch_assoc()) {
    $holidays[$h['holiday_date']] = true;
}
$nhRes = $conn->query("SELECT holiday_date FROM national_holidays WHERE holiday_date BETWEEN '$month_start' AND '$month_end' AND is_active=1");
if ($nhRes) {
    while ($nh = $nhRes->fetch_assoc()) {
        $holidays[$nh['holiday_date']] = true;
    }
}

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
        if (date('w', strtotime($d)) !== '0' && !isset($holidays[$d])) {
            $cnt++;
        }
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

$totalCalendarDays = count_calendar_days($month_start, $calc_end);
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
            $no_of_days = $lr['no_of_days'] !== null ? (float) $lr['no_of_days'] : (float) $total_scheduled_leave_days;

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
    $dailyRate = $totalCalendarDays > 0 ? $monthlySalary / $totalCalendarDays : 0;
    $deduction = $dailyRate * $deductionDays;

    $deductPT = isset($s['deduct_pt']) ? (int) $s['deduct_pt'] : 0;
    $ptAmount = $deductPT ? 200.00 : 0.00;
    $netSalary = $monthlySalary > 0 ? ($monthlySalary - $deduction - $ptAmount) : 0.00;
    if ($netSalary < 0) {
        $netSalary = 0.00;
    }

    // Add Sundays to present days count
    $sundaysInMonth = count_sundays($month_start, $calc_end);
    $presentDays += $sundaysInMonth;

    $s['present_days'] = $presentDays;
    $s['paid_leave_days'] = $paidLeaveDays;
    $s['upl_days'] = $uplDays;
    $s['absent_days'] = $absentDays;
    $s['daily_rate'] = $dailyRate;
    $s['deduction'] = $deduction;
    $s['pt_amount'] = $ptAmount;
    $s['net_salary'] = $netSalary;
}
unset($s);
$conn->close();

// Totals
$totals = [
    'salary' => 0.00,
    'deduction' => 0.00,
    'pt' => 0.00,
    'net' => 0.00
];
foreach ($staff as $s) {
    $totals['salary'] += $s['monthly_salary'];
    $totals['deduction'] += $s['deduction'];
    $totals['pt'] += $s['pt_amount'];
    $totals['net'] += $s['net_salary'];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salary Report | <?= htmlspecialchars($month_label) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        ::-webkit-scrollbar {
            height: 8px;
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                padding: 0 !important;
                background-color: #fff !important;
            }

            .print-shadow-none {
                box-shadow: none !important;
                border: none !important;
            }
        }
    </style>
</head>

<body class="bg-gray-50 text-slate-800 font-sans p-6 md:p-8">

    <div
        class="max-w-7xl mx-auto bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden print-shadow-none">

        <!-- Header Section -->
        <div
            class="px-6 py-5 border-b border-gray-200 flex flex-col sm:flex-row sm:items-end sm:justify-between bg-white sticky top-0 z-10">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 tracking-tight">SALARY REPORT</h1>
                <p class="text-sm text-slate-500 mt-1 flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    Month: <?= htmlspecialchars($month_label) ?>
                    <span class="text-gray-300 mx-1">|</span>
                    <?= $totalCalendarDays ?> days calculated
                </p>
            </div>

            <div class="mt-4 sm:mt-0 flex gap-2 no-print">
                <button onclick="exportTableToCSV('Salary_Report_<?= htmlspecialchars($month_str) ?>.csv')"
                    class="inline-flex items-center px-3 py-1.5 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 mr-1.5 text-gray-500" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    Export CSV
                </button>
                <button
                    class="inline-flex items-center px-3 py-1.5 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition-colors"
                    onclick="window.print()">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 mr-1.5" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Print
                </button>
            </div>
        </div>

        <!-- Table Container -->
        <div class="overflow-x-auto w-full">
            <table class="min-w-full divide-y divide-gray-200 text-sm border-collapse" id="salaryReportTable">
                <thead class="bg-[#0f172a] text-white">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-left font-semibold sticky left-0 z-20 bg-[#0f172a]">Staff
                            Name</th>
                        <th scope="col" class="px-4 py-3 text-left font-semibold">Role</th>
                        <th scope="col" class="px-4 py-3 text-right font-semibold whitespace-nowrap">Monthly<br>Salary
                            (INR)</th>
                        <th scope="col" class="px-4 py-3 text-center font-semibold border-l border-[#1e293b]">
                            Present<br>Days</th>
                        <th scope="col" class="px-4 py-3 text-center font-semibold border-l border-[#1e293b]">
                            Paid<br>Leaves</th>
                        <th scope="col" class="px-4 py-3 text-center font-semibold border-l border-[#1e293b]">
                            UPL<br>Days</th>
                        <th scope="col" class="px-4 py-3 text-center font-semibold border-l border-[#1e293b]">
                            Absent<br>Days</th>
                        <th scope="col"
                            class="px-4 py-3 text-right font-semibold whitespace-nowrap border-l border-[#1e293b]">Daily
                            Rate<br>(INR)</th>
                        <th scope="col"
                            class="px-4 py-3 text-right font-semibold whitespace-nowrap border-l border-[#1e293b]">
                            Deduction<br>(INR)</th>
                        <th scope="col"
                            class="px-4 py-3 text-right font-semibold whitespace-nowrap border-l border-[#1e293b]">PT
                            (INR)</th>
                        <th scope="col"
                            class="px-4 py-3 text-right font-semibold whitespace-nowrap bg-indigo-900 border-l border-indigo-800 rounded-tr-lg">
                            Net Salary<br>(INR)</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">

                    <?php foreach ($staff as $emp): ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <!-- Name & Role -->
                            <td class="px-4 py-2 whitespace-nowrap font-medium text-slate-900 sticky left-0 z-10 bg-white">
                                <?= htmlspecialchars($emp['name']) ?>
                            </td>
                            <td class="px-4 py-2 whitespace-nowrap text-slate-600">
                                <?= htmlspecialchars($emp['role']) ?>
                            </td>

                            <!-- Monthly Salary -->
                            <td
                                class="px-4 py-2 whitespace-nowrap text-right font-mono <?= $emp['monthly_salary'] == 0 ? 'text-slate-500' : 'text-slate-900' ?>">
                                <?= $emp['monthly_salary'] > 0 ? number_format((float) $emp['monthly_salary']) : '0' ?>
                            </td>

                            <!-- Attendance Data -->
                            <td
                                class="px-4 py-2 whitespace-nowrap text-center <?= $emp['present_days'] > 0 ? 'text-emerald-600 font-medium' : 'text-slate-500' ?>">
                                <?= $emp['present_days'] ?>
                            </td>
                            <td
                                class="px-4 py-2 whitespace-nowrap text-center <?= $emp['paid_leave_days'] > 0 ? 'text-blue-600 font-medium' : 'text-slate-500' ?>">
                                <?= $emp['paid_leave_days'] ?>
                            </td>
                            <td
                                class="px-4 py-2 whitespace-nowrap text-center <?= $emp['upl_days'] > 0 ? 'text-amber-600 font-medium' : 'text-slate-500' ?>">
                                <?= $emp['upl_days'] ?>
                            </td>
                            <td
                                class="px-4 py-2 whitespace-nowrap text-center <?= $emp['absent_days'] > 0 ? 'text-red-500 font-medium' : 'text-slate-500' ?>">
                                <?= $emp['absent_days'] ?>
                            </td>

                            <!-- Derived Math -->
                            <td class="px-4 py-2 whitespace-nowrap text-right font-mono text-slate-500">
                                <?= $emp['daily_rate'] > 0 ? number_format((float) $emp['daily_rate'], 2) : '0' ?>
                            </td>
                            <td
                                class="px-4 py-2 whitespace-nowrap text-right font-mono <?= $emp['deduction'] > 0 ? 'text-red-500' : 'text-slate-500' ?>">
                                <?= $emp['deduction'] > 0 ? number_format((float) $emp['deduction'], 2) : '0' ?>
                            </td>
                            <td class="px-4 py-2 whitespace-nowrap text-right font-mono text-slate-500">
                                <?= $emp['pt_amount'] > 0 ? number_format((float) $emp['pt_amount']) : '0' ?>
                            </td>

                            <!-- Net Salary -->
                            <td
                                class="px-4 py-2 whitespace-nowrap text-right font-mono font-semibold bg-indigo-50/30 <?= $emp['net_salary'] > 0 ? 'text-slate-900' : 'text-slate-500' ?>">
                                <?= $emp['net_salary'] > 0 ? number_format((float) $emp['net_salary'], 2) : '0' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                </tbody>

                <!-- Footer / Totals -->
                <tfoot class="bg-gray-100 font-bold border-t-2 border-gray-300">
                    <tr>
                        <td colspan="2"
                            class="px-4 py-3 text-left text-slate-900 sticky left-0 z-10 bg-gray-100 uppercase tracking-wider">
                            Total</td>

                        <td class="px-4 py-3 text-right font-mono text-slate-900">
                            <?= number_format($totals['salary'], 2) ?>
                        </td>

                        <!-- Empty span for attendance columns -->
                        <td colspan="5" class="px-4 py-3"></td>

                        <td class="px-4 py-3 text-right font-mono text-red-600">
                            <?= number_format($totals['deduction'], 2) ?>
                        </td>
                        <td class="px-4 py-3 text-right font-mono text-slate-900">
                            <?= number_format($totals['pt'], 2) ?>
                        </td>
                        <td
                            class="px-4 py-3 text-right font-mono text-indigo-700 bg-indigo-100 rounded-br-lg text-base">
                            <?= number_format($totals['net'], 2) ?>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Summary Footer -->
        <div
            class="bg-gray-50 px-6 py-4 border-t border-gray-200 text-sm text-gray-500 flex justify-between items-center print-shadow-none">
            <div>
                Showing data for <span class="font-medium text-gray-700"><?= count($staff) ?></span> employees.
            </div>
            <div>
                Report generated on <?= date('m/d/Y') ?>
            </div>
        </div>
    </div>

    <script>
        function exportTableToCSV(filename) {
            var csv = [];
            var rows = document.querySelectorAll("#salaryReportTable tr");

            for (var i = 0; i < rows.length; i++) {
                var row = [], cols = rows[i].querySelectorAll("td, th");

                for (var j = 0; j < cols.length; j++) {
                    var data = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, " ").trim();
                    data = data.replace(/"/g, '""');
                    row.push('"' + data + '"');
                }

                csv.push(row.join(","));
            }

            // Create download link and trigger download
            var csvFile = new Blob([csv.join("\n")], { type: "text/csv;charset=utf-8;" });
            var downloadLink = document.createElement("a");
            downloadLink.download = filename;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    </script>
</body>

</html>
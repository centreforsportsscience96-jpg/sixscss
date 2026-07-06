<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
rbac_require_it_console_access();
require_once __DIR__ . '/includes/national_holidays.php';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error)
  die("Database connection failed.");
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
while ($h = $hRes->fetch_assoc())
  $holidays[$h['holiday_date']] = true;

// Total calendar days and scheduled working days
function count_calendar_days(string $from, string $to): int
{
  $from_time = strtotime($from);
  $to_time = strtotime($to);
  $diff = $to_time - $from_time;
  return (int) round($diff / (60 * 60 * 24)) + 1;
}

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

$totalWorkingDays = count_calendar_days($month_start, $calc_end);
$scheduledWorkingDays = count_scheduled_working_days($month_start, $calc_end, $holidays);

// Fetch staff + salary
$staff = [];
$sRes = $conn->query("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS name, u.role,
    COALESCE(sms.monthly_salary, 0) AS monthly_salary,
    COALESCE(sss.deduct_pt, 0) AS deduct_pt
    FROM users u
    LEFT JOIN user_profiles up ON up.user_id = u.id
    LEFT JOIN staff_monthly_salary sms ON (sms.user_id = u.id AND sms.salary_month = '$month_str')
    LEFT JOIN staff_salary_settings sss ON sss.user_id = u.id
    WHERE u.role IN ('Admin','Frontdesk','Specialist','Department Head','IT Support','Super Admin','Director','Centre Head')
    ORDER BY FIELD(u.role,'Super Admin','Director','IT Support','Admin','Department Head','Frontdesk','Centre Head','Specialist'), name");
while ($r = $sRes->fetch_assoc())
  $staff[] = $r;

// Per-user calculations
foreach ($staff as &$s) {
  $uid = (int) $s['id'];

  // Present days (staff_attendance)
  $pSt = $conn->prepare("SELECT COUNT(*) AS c FROM staff_attendance WHERE user_id=? AND attendance_date BETWEEN ? AND ? AND status='Present'");
  $pSt->bind_param('iss', $uid, $month_start, $calc_end);
  $pSt->execute();
  $presentSA = (int) $pSt->get_result()->fetch_assoc()['c'];
  $pSt->close();

  // Present days (specialist_attendance)
  $spSt = $conn->prepare("SELECT COUNT(*) AS c FROM specialist_attendance WHERE user_id=? AND attendance_date BETWEEN ? AND ? AND start_type!='leave'");
  $spSt->bind_param('iss', $uid, $month_start, $calc_end);
  $spSt->execute();
  $presentSP = (int) $spSt->get_result()->fetch_assoc()['c'];
  $spSt->close();

  $presentDays = max($presentSA, $presentSP);

  // Approved leaves in range
  $lSt = $conn->prepare("SELECT leave_type, start_date, end_date, no_of_days FROM consultant_leave_applications WHERE user_id=? AND status='approved' AND start_date<=? AND end_date>=?");
  $lSt->bind_param('iss', $uid, $calc_end, $month_start);
  $lSt->execute();
  $leaveRows = $lSt->get_result()->fetch_all(MYSQLI_ASSOC);
  $lSt->close();

  $paidLeaveDays = 0;
  $uplDays = 0;
  foreach ($leaveRows as $lr) {
    $ls = max($lr['start_date'], $month_start);
    $le = min($lr['end_date'], $calc_end);
    $days = count_scheduled_working_days($ls, $le, $holidays);
    if ($lr['leave_type'] === 'UPL')
      $uplDays += $days;
    else
      $paidLeaveDays += $days;
  }

  $absentDays = max(0, $scheduledWorkingDays - $presentDays - $paidLeaveDays - $uplDays);
  $deductionDays = $absentDays + $uplDays;
  $monthlySalary = (float) $s['monthly_salary'];
  $dailyRate = $totalWorkingDays > 0 ? $monthlySalary / $totalWorkingDays : 0;
  $deduction = $dailyRate * $deductionDays;

  $deductPT = isset($s['deduct_pt']) ? (int) $s['deduct_pt'] : 0;
  $ptAmount = $deductPT ? 200.00 : 0.00;
  $netSalary = $monthlySalary > 0 ? ($monthlySalary - $deduction - $ptAmount) : 0;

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

// Calculate totals
$totalBase = 0;
$totalDed = 0;
$totalPT = 0;
$totalNet = 0;
foreach ($staff as $s) {
  $totalBase += $s['monthly_salary'];
  $totalDed += $s['deduction'];
  $totalPT += $s['pt_amount'];
  $totalNet += $s['net_salary'];
}

$filename = "salary_report_" . $month_str . ".xls";
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Cache-Control: max-age=0");

$conn->close();
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel"
  xmlns="http://www.w3.org/TR/REC-html40">

<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
  <!--[if gte mso 9]>
<xml>
 <x:ExcelWorkbook>
  <x:ExcelWorksheets>
   <x:ExcelWorksheet>
    <x:Name>Salary Report</x:Name>
    <x:WorksheetOptions>
     <x:DisplayGridlines/>
    </x:WorksheetOptions>
   </x:ExcelWorksheet>
  </x:ExcelWorksheets>
 </x:ExcelWorkbook>
</xml>
<![endif]-->
  <style>
    body {
      font-family: 'Segoe UI', Arial, sans-serif;
    }

    table {
      border-collapse: collapse;
    }

    th {
      background-color: #0F172A;
      color: #FFFFFF;
      font-weight: bold;
      font-size: 11pt;
      text-align: center;
      border: 1px solid #CBD5E1;
      padding: 8px;
    }

    td {
      border: 1px solid #E2E8F0;
      padding: 8px;
      font-size: 10pt;
      vertical-align: middle;
    }

    .text-left {
      text-align: left;
    }

    .text-center {
      text-align: center;
    }

    .text-right {
      text-align: right;
    }

    .font-bold {
      font-weight: bold;
    }

    .number-cell {
      mso-number-format: "\#\,\#\#0";
    }

    .red-text {
      color: #DC2626;
    }

    .green-text {
      color: #059669;
    }

    .header-title {
      font-size: 16pt;
      font-weight: bold;
      color: #0F172A;
      text-align: left;
    }

    .header-subtitle {
      font-size: 10pt;
      color: #64748B;
      text-align: left;
    }

    .footer-row {
      background-color: #F8FAFC;
      font-weight: bold;
    }

    .footer-row td {
      border-top: 2px solid #0F172A;
      border-bottom: 2px double #0F172A;
      font-weight: bold;
    }
  </style>
</head>

<body>
  <table>
    <tr>
      <td colspan="11" class="header-title">SALARY REPORT</td>
    </tr>
    <tr>
      <td colspan="11" class="header-subtitle">Month: <?php echo htmlspecialchars($month_label); ?> |
        <?php echo $totalWorkingDays; ?> days calculated
      </td>
    </tr>
    <tr>
      <td colspan="11"></td>
    </tr>
    <thead>
      <tr>
        <th style="width: 200px;">Staff Name</th>
        <th style="width: 150px;">Role</th>
        <th style="width: 120px;">Monthly Salary (INR)</th>
        <th style="width: 90px;">Present Days</th>
        <th style="width: 100px;">Paid Leaves</th>
        <th style="width: 80px;">UPL Days</th>
        <th style="width: 90px;">Absent Days</th>
        <th style="width: 100px;">Daily Rate (INR)</th>
        <th style="width: 120px;">Deduction (INR)</th>
        <th style="width: 100px;">PT (INR)</th>
        <th style="width: 120px;">Net Salary (INR)</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($staff as $s): ?>
        <tr>
          <td class="text-left font-bold"><?php echo htmlspecialchars($s['name']); ?></td>
          <td class="text-left"><?php echo htmlspecialchars($s['role']); ?></td>
          <td class="text-right number-cell"><?php echo round($s['monthly_salary']); ?></td>
          <td class="text-center"><?php echo $s['present_days']; ?></td>
          <td class="text-center"><?php echo $s['paid_leave_days']; ?></td>
          <td class="text-center"><?php echo $s['upl_days']; ?></td>
          <td class="text-center"><?php echo $s['absent_days']; ?></td>
          <td class="text-right number-cell"><?php echo round($s['daily_rate']); ?></td>
          <td class="text-right number-cell red-text"><?php echo round($s['deduction']); ?></td>
          <td class="text-right number-cell red-text"><?php echo round($s['pt_amount']); ?></td>
          <td class="text-right number-cell green-text font-bold">
            <?php echo $s['monthly_salary'] > 0 ? round($s['net_salary']) : 0; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <tr class="footer-row">
        <td colspan="2" class="text-left font-bold">TOTAL</td>
        <td class="text-right number-cell"><?php echo round($totalBase); ?></td>
        <td colspan="4"></td>
        <td></td>
        <td class="text-right number-cell red-text"><?php echo round($totalDed); ?></td>
        <td class="text-right number-cell red-text"><?php echo round($totalPT); ?></td>
        <td class="text-right number-cell green-text"><?php echo round($totalNet); ?></td>
      </tr>
    </tbody>
  </table>
</body>

</html>
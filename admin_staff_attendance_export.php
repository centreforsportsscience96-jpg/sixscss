<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !in_array($role, ['Admin', 'Super Admin'], true)) {
    die("Unauthorized access.");
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) die("Database connection failed.");

$type = $_GET['type'] ?? 'weekly'; // weekly or monthly
$pivot_date = $_GET['date'] ?? date('Y-m-d');

if ($type === 'monthly') {
    $start_date = date('Y-m-01', strtotime($pivot_date));
    $end_date = date('Y-m-t', strtotime($pivot_date));
    $filename = "Staff_Attendance_Monthly_" . date('M_Y', strtotime($pivot_date)) . ".xls";
} else {
    // Weekly - from Monday to Sunday of the week
    $day_of_week = date('N', strtotime($pivot_date));
    $start_date = date('Y-m-d', strtotime($pivot_date . " - " . ($day_of_week - 1) . " days"));
    $end_date = date('Y-m-d', strtotime($start_date . " + 6 days"));
    $filename = "Staff_Attendance_Weekly_" . $start_date . "_to_" . $end_date . ".xls";
}

// All staff roles
$staff_roles = ['Super Admin', 'Admin', 'IT Support', 'Department Head', 'Frontdesk', 'Specialist'];
$roles_in = "'" . implode("','", $staff_roles) . "'";

// 1. Fetch users
$users = [];
$uRes = $conn->query("SELECT id, COALESCE(full_name, username) as name, role FROM users WHERE role IN ($roles_in) ORDER BY FIELD(role, 'Super Admin', 'Admin', 'Department Head', 'Frontdesk', 'Specialist', 'IT Support'), name");
while ($row = $uRes->fetch_assoc()) {
    $users[$row['id']] = $row;
}

// 2. Fetch holidays
$holidays = [];
$hRes = $conn->query("SELECT holiday_date FROM staff_holidays WHERE holiday_date BETWEEN '$start_date' AND '$end_date'");
while ($h = $hRes->fetch_assoc()) $holidays[$h['holiday_date']] = true;

// 3. Fetch attendance
$attendance = [];
$aRes = $conn->query("SELECT user_id, attendance_date, status FROM staff_attendance WHERE attendance_date BETWEEN '$start_date' AND '$end_date'");
while ($a = $aRes->fetch_assoc()) {
    $attendance[$a['user_id']][$a['attendance_date']] = $a['status'];
}

// Dates array
$dates = [];
$curr = $start_date;
while ($curr <= $end_date) {
    $dates[] = $curr;
    $curr = date('Y-m-d', strtotime($curr . " + 1 day"));
}

header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

echo "Staff ID\tName\tRole";
foreach ($dates as $d) {
    echo "\t" . date('d-M', strtotime($d));
}
echo "\tTotal Present\tTotal Absent\n";

foreach ($users as $uid => $u) {
    echo $uid . "\t" . $u['name'] . "\t" . $u['role'];
    $presentCount = 0;
    $absentCount = 0;
    
    foreach ($dates as $d) {
        $status = 'Absent';
        $isSun = date('w', strtotime($d)) === '0';
        $isHol = isset($holidays[$d]);
        
        if (isset($attendance[$uid][$d])) {
            $status = $attendance[$uid][$d];
            if ($status === 'Present') $presentCount++;
            else if ($status === 'Absent' || $status === 'On Leave') $absentCount++;
        } else {
            if ($isHol) $status = 'Holiday';
            else if ($isSun) $status = 'Sunday';
            else $absentCount++;
        }
        echo "\t" . $status;
    }
    echo "\t" . $presentCount . "\t" . $absentCount . "\n";
}

$conn->close();
exit;

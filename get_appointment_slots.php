<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

// Align "today" and clock with clinic operations (same as registration / attendance).
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || !in_array(($_SESSION['role'] ?? ''), ['Athlete', 'Visitor'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$date = trim($_GET['date'] ?? '');
$department_id = (int)($_GET['department_id'] ?? 0);
if ($date === '' || $department_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing date or department_id']);
    exit;
}

$ts = strtotime($date . ' 12:00:00');
if (!$ts || date('Y-m-d', $ts) !== $date) {
    echo json_encode(['ok' => false, 'message' => 'Invalid date']);
    exit;
}

$today = date('Y-m-d');
if ($date < $today) {
    echo json_encode(['ok' => false, 'message' => 'Date must be today or in the future']);
    exit;
}
$is_today = ($date === $today);
/** Minutes since midnight for reliable comparison (avoids string compare quirks). */
$now_minutes_from_midnight = $is_today ? ((int) date('H') * 60 + (int) date('i')) : null;

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$dept = $conn->query("SELECT id, name FROM departments WHERE id = " . $department_id . " LIMIT 1");
if (!$dept || $dept->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Department not found']);
    exit;
}
$dept_name = $dept->fetch_assoc()['name'] ?? '';

// Strength and Conditioning: 1 hour slots; other departments: 30 min slots. All have 5 min break between.
$is_snc = (stripos($dept_name, 'Strength') !== false && stripos($dept_name, 'Conditioning') !== false);

$slot_duration_min = $is_snc ? 60 : 30;
$break_min = 5;

$start = 9 * 60;   // 9:00
$end = 19 * 60;    // 19:00 (7:00 PM)
$slots = [];
$t = $start;
while ($t + $slot_duration_min <= $end) {
    $h1 = floor($t / 60);
    $m1 = $t % 60;
    $slot_start = sprintf('%02d:%02d', $h1, $m1);
    $slot_start_minutes = $h1 * 60 + $m1;
    if ($is_today && $now_minutes_from_midnight !== null && $slot_start_minutes <= $now_minutes_from_midnight) {
        $t += $slot_duration_min + $break_min;
        continue;
    }
    $t += $slot_duration_min;
    $h2 = floor($t / 60);
    $m2 = $t % 60;
    $slot_end = sprintf('%02d:%02d', $h2, $m2);
    $slots[] = ['start' => $slot_start, 'end' => $slot_end, 'label' => $slot_start . ' – ' . $slot_end];
    $t += $break_min;
}

// Exclude already taken slots (same date, same department, status pending or assigned)
$table_check = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
if ($table_check && $table_check->num_rows > 0) {
    $taken = $conn->query("
        SELECT slot_start_time FROM appointment_requests
        WHERE requested_date = '" . $conn->real_escape_string($date) . "'
        AND department_id = " . $department_id . "
        AND status IN ('pending', 'assigned')
    ");
    $taken_times = [];
    if ($taken && $taken->num_rows > 0) {
        while ($row = $taken->fetch_assoc()) {
            $taken_times[] = $row['slot_start_time'];
        }
    }
    $slots = array_values(array_filter($slots, function ($s) use ($taken_times) {
        $t = $s['start'];
        if (strlen($t) === 5) $t .= ':00';
        return !in_array($t, $taken_times);
    }));
}

$conn->close();
echo json_encode(['ok' => true, 'slots' => $slots, 'department' => $dept_name]);
?>

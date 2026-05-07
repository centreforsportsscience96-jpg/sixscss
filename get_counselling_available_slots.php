<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'slots' => []]);
    exit;
}

$staff_id = (int) ($_GET['staff_id'] ?? $_POST['staff_id'] ?? 0);
$date = trim($_GET['date'] ?? $_POST['date'] ?? '');
$unlock_previous = (int) ($_GET['unlock_previous'] ?? $_POST['unlock_previous'] ?? 0);
if ($staff_id <= 0 || $date === '') {
    echo json_encode(['ok' => true, 'slots' => []]);
    exit;
}

$ts = strtotime($date);
if (!$ts || date('Y-m-d', $ts) !== $date) {
    echo json_encode(['ok' => false, 'slots' => []]);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'slots' => []]);
    exit;
}

// Booked start times for this staff on this date (appointment or counselling); normalize to HH:MM
$normalize_time = function($t) {
    $s = is_string($t) ? substr(trim($t), 0, 8) : (string)$t;
    if (preg_match('/^(\d{1,2}):(\d{2})/', $s, $m)) return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    return $s;
};
$booked_starts = [];
$esc_date = $conn->real_escape_string($date);
$r1 = $conn->query("SELECT appointment_time FROM registrations WHERE allotted_staff_id = $staff_id AND appointment_date = '$esc_date' AND appointment_time IS NOT NULL");
if ($r1) { while ($row = $r1->fetch_assoc()) { $booked_starts[] = $normalize_time($row['appointment_time']); } }
$cs_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_date'");
if ($cs_col && $cs_col->num_rows > 0) {
    $r2 = $conn->query("SELECT counselling_scheduled_time FROM registrations WHERE counsellor_staff_id = $staff_id AND counselling_scheduled_date = '$esc_date' AND counselling_scheduled_time IS NOT NULL");
    if ($r2) { while ($row = $r2->fetch_assoc()) { $booked_starts[] = $normalize_time($row['counselling_scheduled_time']); } }
}
$booked_starts = array_unique($booked_starts);

$today = date('Y-m-d');
$is_today = ($date === $today);
// Use client's current time when date is today so past slots are hidden in the user's timezone
$client_now = trim($_GET['now'] ?? '');
if ($client_now !== '' && preg_match('/^(\d{1,2}):(\d{2})$/', $client_now, $nm)) {
    $client_now = sprintf('%02d:%02d', (int)$nm[1], (int)$nm[2]);
}
$now_hm = $is_today ? ($client_now !== '' ? $client_now : date('H:i')) : null;

// 30-min counselling slot + 5-min break (defaults)
$session_mins = 30;
$break_mins = 5;

$c_stmt = $conn->prepare("SELECT session_duration, break_duration FROM departments WHERE name = 'Counselling' LIMIT 1");
if ($c_stmt) {
    $c_stmt->execute();
    $c_res = $c_stmt->get_result();
    if ($c_res && $cr = $c_res->fetch_assoc()) {
        $session_mins = (int)$cr['session_duration'];
        $break_mins = (int)$cr['break_duration'];
    }
    $c_stmt->close();
}
$interval_mins = $session_mins + $break_mins;
$start_mins = 9 * 60 + 0;
$end_limit_mins = 19 * 60 + 5;

$slots = [];
for ($mins = $start_mins; $mins + $session_mins <= $end_limit_mins; $mins += $interval_mins) {
    $h = (int) floor($mins / 60);
    $m = $mins % 60;
    $start_str = sprintf('%02d:%02d', $h, $m);
    $end_mins = $mins + $session_mins;
    $eh = (int) floor($end_mins / 60);
    $em = $end_mins % 60;
    $end_str = sprintf('%02d:%02d', $eh, $em);

    if (in_array($start_str, $booked_starts)) continue;
    if ($is_today && !$unlock_previous && $now_hm !== null && $start_str <= $now_hm) continue;

    $slots[] = [
        'start' => $start_str,
        'end'   => $end_str,
        'label' => $start_str . ' – ' . $end_str,
    ];
}

$conn->close();
echo json_encode(['ok' => true, 'slots' => $slots]);

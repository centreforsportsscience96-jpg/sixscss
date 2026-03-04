<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'slots' => []]);
    exit;
}

$staff_id = (int) ($_GET['staff_id'] ?? $_POST['staff_id'] ?? 0);
$date = trim($_GET['date'] ?? $_POST['date'] ?? '');
if ($staff_id <= 0 || $date === '') {
    echo json_encode(['ok' => true, 'slots' => []]);
    exit;
}

// Validate date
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

// Ensure schedule_blocks exists (table may exist with schedule_date, schedule_hour, staff_id, status)
$tbl = $conn->query("SHOW TABLES LIKE 'schedule_blocks'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->query("CREATE TABLE IF NOT EXISTS schedule_blocks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        staff_id INT NOT NULL,
        schedule_date DATE NOT NULL,
        schedule_hour TIME NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'Available',
        KEY idx_staff_date (staff_id, schedule_date)
    )");
}

// Check if registrations has appointment columns (for excluding already booked)
$has_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'")->num_rows > 0;
$has_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'")->num_rows > 0;
$booked_times = [];
if ($has_date && $has_time) {
    $esc_date = $conn->real_escape_string($date);
    $r = $conn->query("SELECT appointment_time FROM registrations WHERE allotted_staff_id = $staff_id AND appointment_date = '$esc_date' AND COALESCE(appointment_status,'') = 'Allotted' AND appointment_time IS NOT NULL");
    if ($r) while ($row = $r->fetch_assoc()) {
        $bt = $row['appointment_time'];
        $booked_times[] = is_string($bt) ? substr($bt, 0, 5) : $bt;
    }
}

// Available blocks for this staff on this date
$stmt = $conn->prepare("SELECT schedule_hour, status FROM schedule_blocks WHERE staff_id = ? AND schedule_date = ? AND status = 'Available' ORDER BY schedule_hour");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => true, 'slots' => []]);
    exit;
}
$stmt->bind_param("is", $staff_id, $date);
$stmt->execute();
$result = $stmt->get_result();

$slots = [];
while ($row = $result->fetch_assoc()) {
    $raw = $row['schedule_hour'];
    $timeStr = is_string($raw) ? substr($raw, 0, 5) : (is_object($raw) && method_exists($raw, 'format') ? $raw->format('H:i') : '');
    if ($timeStr === '' && $raw !== null && $raw !== '') $timeStr = $raw;
    $norm = preg_replace('/^(\d{1,2}):(\d{2}).*/', '$1:$2', $timeStr);
    if (in_array($norm, $booked_times)) continue;
    $slots[] = ['time' => $timeStr, 'label' => date('g:i A', strtotime($date . ' ' . $timeStr))];
}
$stmt->close();

// If no blocks in DB, offer default hourly slots 9–17 for the chosen date
if (empty($slots)) {
    for ($h = 9; $h <= 17; $h++) {
        $timeStr = sprintf('%02d:00', $h);
        if (in_array($timeStr, $booked_times)) continue;
        $slots[] = ['time' => $timeStr, 'label' => date('g:i A', strtotime($date . ' ' . $timeStr))];
    }
}
$conn->close();

echo json_encode(['ok' => true, 'slots' => $slots]);

<?php
require_once __DIR__ . '/config/db.php';
header('Content-Type: text/plain');
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$user_id = 9999;
$today = '2026-07-08';
$now = '2026-07-08 10:36:23';

// Insert into specialist_attendance_log
$log_ins = $conn->prepare("INSERT INTO specialist_attendance_log (user_id, attendance_date, logged_at, action, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, 'test', 'test', 'test', 'test', 0.0, 0.0, 0.0, 0)");
$log_ins->bind_param("iss", $user_id, $today, $now);
$log_ins->execute();
$spec_id = $conn->insert_id;
$log_ins->close();

// Insert into staff_attendance_log via helper
require_once __DIR__ . '/includes/attendance_lunch_helpers.php';
attendance_staff_log_insert($conn, $user_id, 'Specialist', $today, $now, 'test', 'test', 'test', 'test', 0.0, 0.0, 0.0, 0);
$staff_id = $conn->insert_id;

echo "Inserted specialist log ID: $spec_id\n";
echo "Inserted staff log ID: $staff_id\n";

$res1 = $conn->query("SELECT logged_at FROM specialist_attendance_log WHERE id = $spec_id");
if ($row = $res1->fetch_assoc()) {
    echo "Stored specialist logged_at: " . $row['logged_at'] . "\n";
}

$res2 = $conn->query("SELECT logged_at FROM staff_attendance_log WHERE id = $staff_id");
if ($row = $res2->fetch_assoc()) {
    echo "Stored staff logged_at: " . $row['logged_at'] . "\n";
}

// Clean up
$conn->query("DELETE FROM specialist_attendance_log WHERE user_id = $user_id");
$conn->query("DELETE FROM staff_attendance_log WHERE user_id = $user_id");

$conn->close();

<?php
require_once __DIR__ . '/config/db.php';
/**
 * Cron script for staff attendance: mark Absent (9:30 rule) and auto end-of-day (7:00 PM rule).
 * Run via cron (e.g. at 9:30 AM and 7:00 PM IST). No user input; uses current date only.
 */
date_default_timezone_set('Asia/Kolkata');

$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    exit("DB connection failed.\n");
}
$conn->query("SET time_zone = '+05:30'");

$today = date('Y-m-d');

// Ensure staff_attendance exists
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

// —— 9:30 AM rule: insert Absent for today for any Admin/Specialist with no attendance row ——
$users = [];
$users_table = $conn->query("SHOW TABLES LIKE 'users'");
if ($users_table && $users_table->num_rows > 0) {
    $stmt = $conn->prepare("SELECT id, role FROM users WHERE role IN ('Admin', 'Specialist')");
    if ($stmt) {
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $users[] = ['id' => (int)$row['id'], 'role' => $row['role']];
        }
        $stmt->close();
    }
}

$insert_absent = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status) VALUES (?, ?, ?, NULL, NULL, 'Absent')");
foreach ($users as $u) {
    $check = $conn->prepare("SELECT id FROM staff_attendance WHERE user_id = ? AND attendance_date = ?");
    if (!$check) continue;
    $check->bind_param("is", $u['id'], $today);
    $check->execute();
    $r = $check->get_result();
    $check->close();
    if ($r && $r->num_rows === 0 && $insert_absent) {
        $insert_absent->bind_param("iss", $u['id'], $u['role'], $today);
        $insert_absent->execute();
    }
}
if ($insert_absent) $insert_absent->close();

// —— Default end time rule: set end_ts for today's Present rows with end_ts NULL (from attendance_rules when available) ——
require_once __DIR__ . '/attendance_rules_config.php';
$time_config = get_attendance_time_config($conn);
$default_end_time = $time_config['default_end_time'];
$end_time = $today . ' ' . $default_end_time;
$upd = $conn->prepare("UPDATE staff_attendance SET end_ts = ?, updated_at = NOW() WHERE attendance_date = ? AND status = 'Present' AND end_ts IS NULL");
if ($upd) {
    $upd->bind_param("ss", $end_time, $today);
    $upd->execute();
    $upd->close();
}

$conn->close();
// Optional: log or output for cron logs
// echo "Cron run at " . date('Y-m-d H:i:s') . " for date $today.\n";

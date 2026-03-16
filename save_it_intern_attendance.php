<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !in_array($role, ['IT Support', 'Super Admin'], true)) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
$date = trim($_POST['date'] ?? '');
$status = strtolower(trim($_POST['status'] ?? ''));

if ($registration_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !in_array($status, ['present', 'absent', 'leave'], true)) {
    sendJson(['ok' => false, 'message' => 'Invalid parameters']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}
$conn->query("SET time_zone = '+05:30'");

// Ensure table exists
$check = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'");
if (!$check || $check->num_rows === 0) {
    $conn->query("CREATE TABLE intern_self_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        start_type ENUM('in_office', 'out_of_office', 'leave') NOT NULL,
        start_ts DATETIME NOT NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        end_ts DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_intern_date (registration_id, attendance_date),
        KEY idx_date (attendance_date),
        KEY idx_reg_date (registration_id, attendance_date)
    )");
}

$total_days = 24;

if ($status === 'absent') {
    $del = $conn->prepare("DELETE FROM intern_self_attendance WHERE registration_id = ? AND attendance_date = ?");
    $del->bind_param("is", $registration_id, $date);
    $del->execute();
    $del->close();
    $count_stmt = $conn->prepare("SELECT COUNT(DISTINCT attendance_date) AS cnt FROM intern_self_attendance WHERE registration_id = ?");
    $count_stmt->bind_param("i", $registration_id);
    $count_stmt->execute();
    $cr = $count_stmt->get_result();
    $days_attended = $cr && ($row = $cr->fetch_assoc()) ? (int)$row['cnt'] : 0;
    $count_stmt->close();
    $conn->close();
    sendJson(['ok' => true, 'message' => 'Marked absent.', 'days_attended' => $days_attended, 'total_days' => $total_days]);
}

$start_type = ($status === 'leave') ? 'leave' : 'in_office';
$start_ts = ($status === 'leave') ? ($date . ' 00:00:00') : ($date . ' 09:00:00');

$stmt = $conn->prepare("INSERT INTO intern_self_attendance (registration_id, attendance_date, start_type, start_ts, location, reason) VALUES (?, ?, ?, ?, NULL, NULL) ON DUPLICATE KEY UPDATE start_type = VALUES(start_type), start_ts = VALUES(start_ts), updated_at = NOW()");
$stmt->bind_param("isss", $registration_id, $date, $start_type, $start_ts);
$stmt->execute();
$stmt->close();

$count_stmt = $conn->prepare("SELECT COUNT(DISTINCT attendance_date) AS cnt FROM intern_self_attendance WHERE registration_id = ?");
$count_stmt->bind_param("i", $registration_id);
$count_stmt->execute();
$cr = $count_stmt->get_result();
$days_attended = $cr && ($row = $cr->fetch_assoc()) ? (int)$row['cnt'] : 0;
$count_stmt->close();
$conn->close();

sendJson(['ok' => true, 'message' => $status === 'leave' ? 'Marked leave.' : 'Marked present.', 'days_attended' => $days_attended, 'total_days' => $total_days]);

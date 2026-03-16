<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !in_array($role, ['Specialist', 'IT Support', 'Super Admin'], true)) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$date = trim($_POST['date'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    sendJson(['ok' => false, 'message' => 'Invalid date']);
}

$attendance_json = $_POST['attendance'] ?? '';
$attendance = json_decode($attendance_json, true);
if (!is_array($attendance) || empty($attendance)) {
    sendJson(['ok' => false, 'message' => 'Invalid attendance data']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}
$conn->query("SET time_zone = '+05:30'");

// Ensure intern_attendance exists (official record; specialist overrides reflected everywhere)
$check = $conn->query("SHOW TABLES LIKE 'intern_attendance'");
if (!$check || $check->num_rows === 0) {
    $conn->query("CREATE TABLE intern_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        status VARCHAR(32) NOT NULL DEFAULT 'present',
        marked_at DATETIME NULL DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_reg_date (registration_id, attendance_date),
        KEY idx_date (attendance_date),
        KEY idx_reg (registration_id)
    )");
}

$now = date('Y-m-d H:i:s');
$stmt = $conn->prepare("INSERT INTO intern_attendance (registration_id, attendance_date, status, marked_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), marked_at = VALUES(marked_at), updated_at = NOW()");
if (!$stmt) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Database error']);
}

$saved = 0;
foreach ($attendance as $item) {
    $reg_id = isset($item['registration_id']) ? (int)$item['registration_id'] : 0;
    $status = isset($item['status']) ? strtolower(trim($item['status'])) : 'absent';
    if ($reg_id <= 0) continue;
    if (!in_array($status, ['present', 'absent'], true)) $status = 'absent';
    $stmt->bind_param("isss", $reg_id, $date, $status, $now);
    if ($stmt->execute()) $saved++;
}
$stmt->close();
$conn->close();

sendJson(['ok' => true, 'message' => 'Attendance saved. Changes are reflected in Specialist view, Intern My Attendance, and exports.', 'saved' => $saved]);

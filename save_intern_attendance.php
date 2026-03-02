<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$date = trim($_POST['date'] ?? '');
if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    sendJson(['ok' => false, 'message' => 'Invalid date']);
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}

// Create table if it does not exist (so save works even if SQL was not run manually)
$check = $conn->query("SHOW TABLES LIKE 'intern_attendance'");
if (!$check || $check->num_rows === 0) {
    $create = "CREATE TABLE intern_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        attendance_date DATE NOT NULL,
        registration_id INT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'present',
        marked_by INT NULL,
        marked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_date_intern (attendance_date, registration_id),
        KEY idx_date (attendance_date),
        KEY idx_reg (registration_id)
    )";
    if (!$conn->query($create)) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not create attendance table']);
    }
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$sql = "INSERT INTO intern_attendance (attendance_date, registration_id, status, marked_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = ?, marked_by = ?, marked_at = NOW()";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Statement error: ' . $conn->error]);
}

// Batch save: POST batch=1 and attendance=JSON array of { registration_id, status }
$batch = !empty($_POST['batch']);
$attendance_json = $_POST['attendance'] ?? '';

if ($batch && $attendance_json !== '') {
    $attendance = json_decode($attendance_json, true);
    if (!is_array($attendance)) {
        $stmt->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Invalid attendance data']);
    }
    foreach ($attendance as $item) {
        $registration_id = (int) ($item['registration_id'] ?? 0);
        $status = strtolower(trim($item['status'] ?? 'present'));
        if (!in_array($status, ['present', 'absent'], true)) $status = 'present';
        if ($registration_id <= 0) continue;
        $stmt->bind_param("sisisi", $date, $registration_id, $status, $user_id, $status, $user_id);
        $stmt->execute();
    }
    $stmt->close();
    $conn->close();
    sendJson(['ok' => true]);
    exit;
}

// Single save (legacy)
$registration_id = (int) ($_POST['registration_id'] ?? 0);
$status = strtolower(trim($_POST['status'] ?? 'present'));
if (!in_array($status, ['present', 'absent'], true)) $status = 'present';

if ($registration_id <= 0) {
    $stmt->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Invalid intern']);
}

$stmt->bind_param("sisisi", $date, $registration_id, $status, $user_id, $status, $user_id);
if (!$stmt->execute()) {
    $stmt->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Save failed: ' . $stmt->error]);
}
$stmt->close();
$conn->close();
sendJson(['ok' => true]);

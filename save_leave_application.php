<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

$role = $_SESSION['role'] ?? '';
$allowed = in_array($role, ['Specialist', 'Admin', 'IT Support'], true);
if (!isset($_SESSION['is_logged_in']) || !$allowed) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Session error']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}
$conn->query("SET time_zone = '+05:30'");

// Table: consultant leave applications (CSSB Consultant Leave Policy)
$conn->query("CREATE TABLE IF NOT EXISTS consultant_leave_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    role VARCHAR(50) NOT NULL,
    leave_type ENUM('EL','SL','UPL') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    reason TEXT NULL,
    medical_certificate_path VARCHAR(500) NULL,
    notice_days INT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_user (user_id),
    KEY idx_dates (start_date, end_date),
    KEY idx_status (status)
)");

$leave_type = strtoupper(trim($_POST['leave_type'] ?? ''));
if (!in_array($leave_type, ['EL', 'SL', 'UPL'], true)) {
    sendJson(['ok' => false, 'message' => 'Invalid leave type. Use EL (Earned Leave), SL (Sick Leave), or UPL (Unpaid Leave).']);
}

$start_date = trim($_POST['start_date'] ?? '');
$end_date = trim($_POST['end_date'] ?? '');
$reason = trim($_POST['reason'] ?? '');

if ($start_date === '' || $end_date === '') {
    sendJson(['ok' => false, 'message' => 'Start date and end date are required.']);
}

$start_ts = strtotime($start_date);
$end_ts = strtotime($end_date);
if (!$start_ts || !$end_ts || $start_ts > $end_ts) {
    sendJson(['ok' => false, 'message' => 'Invalid dates. End date must be on or after start date.']);
}

$start_date = date('Y-m-d', $start_ts);
$end_date = date('Y-m-d', $end_ts);

// EL: minimum 15 days notice; otherwise treat as UPL
$notice_days = 0;
$today = date('Y-m-d');
if ($leave_type === 'EL') {
    $notice_days = (int)floor(($start_ts - strtotime($today)) / 86400);
    if ($notice_days < 15) {
        $leave_type = 'UPL';
    }
}

$medical_certificate_path = null;
if ($leave_type === 'SL' && !empty($_FILES['medical_certificate']['name']) && $_FILES['medical_certificate']['error'] === UPLOAD_ERR_OK) {
    $upload_dir = __DIR__ . '/uploads/leave_certificates/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $ext = strtolower(pathinfo($_FILES['medical_certificate']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
        sendJson(['ok' => false, 'message' => 'Medical certificate must be PDF, JPG, or PNG.']);
    }
    $filename = 'cert_' . $user_id . '_' . date('YmdHis') . '.' . $ext;
    if (move_uploaded_file($_FILES['medical_certificate']['tmp_name'], $upload_dir . $filename)) {
        $medical_certificate_path = 'uploads/leave_certificates/' . $filename;
    }
}
// For SL without file: still allow submission; policy says certificate is mandatory – we store and can remind later

$stmt = $conn->prepare("INSERT INTO consultant_leave_applications (user_id, role, leave_type, start_date, end_date, reason, medical_certificate_path, notice_days, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
if (!$stmt) {
    sendJson(['ok' => false, 'message' => 'Database error.']);
}
$role_val = $role;
$stmt->bind_param("issssssi", $user_id, $role_val, $leave_type, $start_date, $end_date, $reason, $medical_certificate_path, $notice_days);
if ($stmt->execute()) {
    $stmt->close();
    $conn->close();
    sendJson(['ok' => true, 'message' => 'Leave application submitted successfully. Approval is subject to operational schedules. You may follow up via official email.']);
}
$stmt->close();
$conn->close();
sendJson(['ok' => false, 'message' => 'Could not save leave application.']);

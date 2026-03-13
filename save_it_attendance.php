<?php
session_start();
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'IT Support') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Session error']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$action = trim($_POST['action'] ?? '');
if (!in_array($action, ['start', 'end'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid action']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->query("SET time_zone = '+05:30'");

// Ensure staff_attendance exists and has IT Support columns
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
        start_type VARCHAR(32) NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_user_date (user_id, attendance_date),
        KEY idx_date (attendance_date),
        KEY idx_role (role)
    )");
} else {
    $col = $conn->query("SHOW COLUMNS FROM staff_attendance LIKE 'start_type'");
    if (!$col || $col->num_rows === 0) {
        $conn->query("ALTER TABLE staff_attendance ADD COLUMN start_type VARCHAR(32) NULL AFTER status, ADD COLUMN location VARCHAR(255) NULL AFTER start_type, ADD COLUMN reason TEXT NULL AFTER location");
    }
}

$today = date('Y-m-d');
$now = date('Y-m-d H:i:s');

if ($action === 'start') {
    $start_type = strtolower(trim($_POST['start_type'] ?? ''));
    if (!in_array($start_type, ['in_office', 'out_of_office', 'leave', 'unscheduled_leave'], true)) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Invalid start type.']);
        exit;
    }
    $location = trim($_POST['location'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    if ($start_type === 'in_office' && $location === '') {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Location is required for In Office.']);
        exit;
    }
    if ($start_type === 'out_of_office' && $location === '') {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Location is required for Out of Office.']);
        exit;
    }
    $exists = $conn->prepare("SELECT id FROM staff_attendance WHERE user_id = ? AND attendance_date = ? AND role = 'IT Support'");
    $exists->bind_param("is", $user_id, $today);
    $exists->execute();
    $res = $exists->get_result();
    if ($res && $res->num_rows > 0) {
        $exists->close();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'You have already marked your start for today.']);
        exit;
    }
    $exists->close();
    $status = in_array($start_type, ['leave', 'unscheduled_leave'], true) ? 'On Leave' : 'Present';
    $ins = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status, start_type, location, reason) VALUES (?, 'IT Support', ?, ?, NULL, ?, ?, ?, ?)");
    $ins->bind_param("issssss", $user_id, $today, $now, $status, $start_type, $location, $reason);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Failed to save attendance.']);
        exit;
    }
    $ins->close();
    $conn->close();
    echo json_encode(['ok' => true, 'message' => 'Start of day recorded.', 'start_ts' => $now]);
    exit;
}

// action === 'end'
$row = $conn->prepare("SELECT id, end_ts FROM staff_attendance WHERE user_id = ? AND attendance_date = ? AND role = 'IT Support'");
$row->bind_param("is", $user_id, $today);
$row->execute();
$rowRes = $row->get_result();
$row->close();
if (!$rowRes || $rowRes->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Please mark your start of day before marking End of Day.']);
    exit;
}
$rec = $rowRes->fetch_assoc();
if (!empty($rec['end_ts'])) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'You have already marked End of Day for today.']);
    exit;
}
$upd = $conn->prepare("UPDATE staff_attendance SET end_ts = ?, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = 'IT Support' AND end_ts IS NULL");
$upd->bind_param("sis", $now, $user_id, $today);
if (!$upd->execute() || $upd->affected_rows === 0) {
    $upd->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to save End of Day.']);
    exit;
}
$upd->close();
$conn->close();
echo json_encode(['ok' => true, 'message' => 'End of Day recorded.', 'end_ts' => $now]);

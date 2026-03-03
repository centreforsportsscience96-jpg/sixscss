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

$user_id = (int) ($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Session error']);
}

$action = trim($_POST['action'] ?? '');
if (!in_array($action, ['start', 'end'], true)) {
    sendJson(['ok' => false, 'message' => 'Invalid action']);
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}

// Ensure specialist_attendance table exists
$check = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
if (!$check || $check->num_rows === 0) {
    $create = "CREATE TABLE specialist_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        start_type ENUM('in_office', 'out_of_office') NOT NULL,
        start_ts DATETIME NOT NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        end_ts DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_specialist_date (user_id, attendance_date),
        KEY idx_date (attendance_date),
        KEY idx_user_date (user_id, attendance_date)
    )";
    if (!$conn->query($create)) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not create specialist_attendance table']);
    }
}

$today = date('Y-m-d');
$now = date('Y-m-d H:i:s');

if ($action === 'start') {
    // One start per day: if row exists for today, reject
    $exists = $conn->prepare("SELECT id FROM specialist_attendance WHERE user_id = ? AND attendance_date = ?");
    $exists->bind_param("is", $user_id, $today);
    $exists->execute();
    $res = $exists->get_result();
    if ($res && $res->num_rows > 0) {
        $exists->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'You have already marked your start for today.']);
    }
    $exists->close();

    $start_type = strtolower(trim($_POST['start_type'] ?? ''));
    if (!in_array($start_type, ['in_office', 'out_of_office'], true)) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Please select In Office or Out of Office.']);
    }

    $location = trim($_POST['location'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    if ($start_type === 'in_office' && $location === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Please select a location for In Office.']);
    }
    if ($start_type === 'out_of_office' && $location === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Location is required when marking Out of Office.']);
    }

    $ins = $conn->prepare("INSERT INTO specialist_attendance (user_id, attendance_date, start_type, start_ts, location, reason) VALUES (?, ?, ?, ?, ?, ?)");
    $ins->bind_param("isssss", $user_id, $today, $start_type, $now, $location, $reason);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Failed to save attendance.']);
    }
    $ins->close();
    $conn->close();
    sendJson([
        'ok' => true,
        'message' => $start_type === 'in_office' ? 'You are marked In Office. You will appear as available for booking.' : 'Out of Office recorded.',
        'start_ts' => $now,
        'start_type' => $start_type
    ]);
}

// action === 'end'
$row = $conn->prepare("SELECT id, end_ts FROM specialist_attendance WHERE user_id = ? AND attendance_date = ?");
$row->bind_param("is", $user_id, $today);
$row->execute();
$rowRes = $row->get_result();
$row->close();

if (!$rowRes || $rowRes->num_rows === 0) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Please mark your start of day before marking End of Day.']);
}

$rec = $rowRes->fetch_assoc();
if (!empty($rec['end_ts'])) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'You have already marked End of Day for today.']);
}

$upd = $conn->prepare("UPDATE specialist_attendance SET end_ts = ?, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND end_ts IS NULL");
$upd->bind_param("sis", $now, $user_id, $today);
if (!$upd->execute() || $upd->affected_rows === 0) {
    $upd->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Failed to save End of Day.']);
}
$upd->close();
$conn->close();
sendJson(['ok' => true, 'message' => 'End of Day recorded.', 'end_ts' => $now]);

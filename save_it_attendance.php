<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'IT Support') {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Session error']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$action = trim($_POST['action'] ?? '');
if (!in_array($action, ['start', 'end', 'switch_out_of_office', 'switch_in_office'], true)) {
    sendJson(['ok' => false, 'message' => 'Invalid action']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}
$conn->query("SET time_zone = '+05:30'");

$today = date('Y-m-d');
$now = date('Y-m-d H:i:s');
$role = 'IT Support';

// Ensure staff_attendance has start_type, location, reason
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
    foreach (['start_type', 'location', 'reason'] as $col) {
        $cr = $conn->query("SHOW COLUMNS FROM staff_attendance LIKE '$col'");
        if (!$cr || $cr->num_rows === 0) {
            if ($col === 'start_type') $conn->query("ALTER TABLE staff_attendance ADD COLUMN start_type VARCHAR(32) NULL AFTER status");
            if ($col === 'location') $conn->query("ALTER TABLE staff_attendance ADD COLUMN location VARCHAR(255) NULL AFTER start_type");
            if ($col === 'reason') $conn->query("ALTER TABLE staff_attendance ADD COLUMN reason TEXT NULL AFTER location");
        }
    }
}

// Ensure staff_attendance_log exists
$log_tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
if (!$log_tbl || $log_tbl->num_rows === 0) {
    $conn->query("CREATE TABLE staff_attendance_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        role VARCHAR(50) NOT NULL,
        attendance_date DATE NOT NULL,
        logged_at DATETIME NOT NULL,
        action VARCHAR(32) NOT NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        KEY idx_user_role_date (user_id, role, attendance_date),
        KEY idx_logged (attendance_date, logged_at)
    )");
}

require_once __DIR__ . '/attendance_rules_config.php';
$time_config = get_attendance_time_config($conn);
$open_minutes = $time_config['open_minutes'];
$close_minutes = $time_config['close_minutes'];
$open_display = $time_config['open_display'];
$close_display = $time_config['close_display'];

$hour = (int)date('G');
$min = (int)date('i');
$current_minutes = $hour * 60 + $min;

if ($action === 'start') {
    if ($current_minutes < $open_minutes) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Attendance marking opens at ' . $open_display . '.']);
    }
    if ($current_minutes > $close_minutes) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'You failed to mark attendance before ' . $close_display . '. You have been marked Absent for today.']);
    }

    $exists = $conn->prepare("SELECT id FROM staff_attendance WHERE user_id = ? AND attendance_date = ? AND role = ?");
    $exists->bind_param("iss", $user_id, $today, $role);
    $exists->execute();
    $res = $exists->get_result();
    if ($res && $res->num_rows > 0) {
        $exists->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'You have already marked your start for today.']);
    }
    $exists->close();

    $start_type = strtolower(trim($_POST['start_type'] ?? 'in_office'));
    if (!in_array($start_type, ['in_office', 'out_of_office'], true)) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Please select In Office or Out of Office.']);
    }
    $location = trim($_POST['location'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    if ($start_type === 'in_office') {
        if ($location === '') {
            $conn->close();
            sendJson(['ok' => false, 'message' => 'Please select a location.']);
        }
        $reason = '';
    } else {
        if ($location === '') {
            $conn->close();
            sendJson(['ok' => false, 'message' => 'Location is required when marking Out of Office.']);
        }
        if ($reason === '') {
            $conn->close();
            sendJson(['ok' => false, 'message' => 'Reason is required when marking Out of Office.']);
        }
    }
    $status = 'Present';
    $ins = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status, start_type, location, reason) VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?)");
    $ins->bind_param("isssssss", $user_id, $role, $today, $now, $status, $start_type, $location, $reason);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Failed to save attendance.']);
    }
    $ins->close();
    $log_action = $start_type === 'in_office' ? 'start_in_office' : 'start_out_of_office';
    $log_ins = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $log_ins->bind_param("issssss", $user_id, $role, $today, $now, $log_action, $location, $reason);
    $log_ins->execute();
    $log_ins->close();
    $conn->close();
    sendJson(['ok' => true, 'message' => 'Start of day recorded. You can now mark Out of Office or Mark End of Day.', 'start_ts' => $now]);
}

if ($action === 'switch_out_of_office') {
    $location = trim($_POST['location'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    if ($location === '') { $conn->close(); sendJson(['ok' => false, 'message' => 'Location is required.']); }
    if ($reason === '') { $conn->close(); sendJson(['ok' => false, 'message' => 'Reason is required when marking Out of Office.']); }
    $upd = $conn->prepare("UPDATE staff_attendance SET start_type = 'out_of_office', start_ts = ?, location = ?, reason = ?, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = ? AND end_ts IS NULL AND start_type = 'in_office'");
    $upd->bind_param("sssiss", $now, $location, $reason, $user_id, $today, $role);
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already Out of Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, 'switch_out_of_office', ?, ?)");
    $log_ins->bind_param("isssss", $user_id, $role, $today, $now, $location, $reason);
    $log_ins->execute();
    $log_ins->close();
    $conn->close();
    sendJson(['ok' => true, 'message' => 'You are now marked Out of Office.']);
}

if ($action === 'switch_in_office') {
    $location = trim($_POST['location'] ?? '');
    if ($location === '') { $conn->close(); sendJson(['ok' => false, 'message' => 'Please select or enter a location for In Office.']); }
    $reason = '';
    $upd = $conn->prepare("UPDATE staff_attendance SET start_type = 'in_office', start_ts = ?, location = ?, reason = ?, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = ? AND end_ts IS NULL AND start_type = 'out_of_office'");
    $upd->bind_param("sssiss", $now, $location, $reason, $user_id, $today, $role);
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already In Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, 'switch_in_office', ?, '')");
    $log_ins->bind_param("issss", $user_id, $role, $today, $now, $location);
    $log_ins->execute();
    $log_ins->close();
    $conn->close();
    sendJson(['ok' => true, 'message' => 'You are now marked In Office.']);
}

// action === 'end'
$row = $conn->prepare("SELECT id, end_ts FROM staff_attendance WHERE user_id = ? AND attendance_date = ? AND role = ?");
$row->bind_param("iss", $user_id, $today, $role);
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

$upd = $conn->prepare("UPDATE staff_attendance SET end_ts = ?, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = ? AND end_ts IS NULL");
$upd->bind_param("siss", $now, $user_id, $today, $role);
if (!$upd->execute() || $upd->affected_rows === 0) {
    $upd->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Failed to save End of Day.']);
}
$upd->close();
$log_ins = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, 'end_of_day', NULL, NULL)");
$log_ins->bind_param("isss", $user_id, $role, $today, $now);
$log_ins->execute();
$log_ins->close();
$conn->close();
sendJson(['ok' => true, 'message' => 'End of Day recorded.', 'end_ts' => $now]);

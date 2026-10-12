<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!rbac_session_is_intern()) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$registration_id = (int) ($_SESSION['registration_id'] ?? 0);
if ($registration_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Session error']);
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
require_once __DIR__ . '/includes/attendance_lunch_helpers.php';

$geo_lat = isset($_POST['lat']) && is_numeric($_POST['lat']) ? (float)$_POST['lat'] : null;
$geo_lng = isset($_POST['lng']) && is_numeric($_POST['lng']) ? (float)$_POST['lng'] : null;

$check_log = $conn->query("SHOW TABLES LIKE 'intern_self_attendance_log'");
if (!$check_log || $check_log->num_rows === 0) {
    $conn->query("CREATE TABLE intern_self_attendance_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        logged_at DATETIME NOT NULL,
        action VARCHAR(32) NOT NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        KEY idx_reg_date (registration_id, attendance_date),
        KEY idx_logged (attendance_date, logged_at)
    )");
}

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

$today = date('Y-m-d');

$intern_college = null;
$reg_stmt = $conn->prepare("SELECT college FROM registrations WHERE id = ? LIMIT 1");
if ($reg_stmt) {
    $reg_stmt->bind_param("i", $registration_id);
    $reg_stmt->execute();
    $reg_res = $reg_stmt->get_result();
    if ($reg_res && $row = $reg_res->fetch_assoc()) $intern_college = $row['college'] ?? null;
    $reg_stmt->close();
}

if ($action === 'start') {
    require_once __DIR__ . '/attendance_rules_config.php';
    $time_config = get_attendance_time_config($conn, 'Interns', $intern_college);
    $open_minutes = $time_config['open_minutes'];
    $close_minutes = $time_config['close_minutes'];
    $open_display = $time_config['open_display'];
    $close_display = $time_config['close_display'];
    $hour = (int)date('G');
    $min = (int)date('i');
    $current_minutes = $hour * 60 + $min;
    if ($current_minutes < $open_minutes) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Attendance marking opens at ' . $open_display . '.']);
    }
    if ($current_minutes > $close_minutes) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'You failed to mark attendance before ' . $close_display . '. You have been marked Absent for today.']);
    }

    $now = date('Y-m-d H:i:s');
    $exists = $conn->prepare("SELECT id FROM intern_self_attendance WHERE registration_id = ? AND attendance_date = ?");
    $exists->bind_param("is", $registration_id, $today);
    $exists->execute();
    $res = $exists->get_result();
    if ($res && $res->num_rows > 0) {
        $exists->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'You have already marked your start for today.']);
    }
    $exists->close();

    $start_type = strtolower(trim($_POST['start_type'] ?? ''));
    if (!in_array($start_type, ['in_office', 'out_of_office', 'leave'], true)) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Please select In Office, Out of Office, or Leave.']);
    }

    $location = trim($_POST['location'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    if ($start_type === 'in_office') {
        $reason = '';
    }
    if ($start_type === 'leave') {
        $location = '';
        $reason = '';
    }
    if ($start_type === 'in_office' && $location === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Please select a location for In Office.']);
    }
    if ($start_type === 'in_office') {
        $gf = attendance_verify_geofence($conn, $action, $start_type, $location, $geo_lat, $geo_lng);
        if (!$gf['allowed']) {
            $conn->close();
            sendJson(['ok' => false, 'message' => $gf['error'] ?? 'Geo-fence verification failed.']);
        }
    }
    if ($start_type === 'out_of_office' && $location === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Location is required when marking Out of Office.']);
    }
    if ($start_type === 'out_of_office' && $reason === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Reason is required when marking Out of Office.']);
    }

    $ins = $conn->prepare("INSERT INTO intern_self_attendance (registration_id, attendance_date, start_type, start_ts, location, reason) VALUES (?, ?, ?, ?, ?, ?)");
    $ins->bind_param("isssss", $registration_id, $today, $start_type, $now, $location, $reason);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Failed to save attendance.']);
    }
    $ins->close();
    $log_action = $start_type === 'in_office' ? 'start_in_office' : ($start_type === 'leave' ? 'start_leave' : 'start_out_of_office');
    $log_ins = $conn->prepare("INSERT INTO intern_self_attendance_log (registration_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, ?, ?)");
    $log_ins->bind_param("isssss", $registration_id, $today, $now, $log_action, $location, $reason);
    $log_ins->execute();
    $log_ins->close();
    $conn->close();
    $msg = $start_type === 'in_office' ? 'You are marked In Office.' : ($start_type === 'leave' ? 'Leave recorded.' : 'Out of Office recorded.');
    sendJson(['ok' => true, 'message' => $msg, 'start_ts' => $now, 'start_type' => $start_type]);
}

if ($action === 'switch_out_of_office') {
    $location = trim($_POST['location'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    if ($location === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Location is required.']);
    }
    if ($reason === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Reason is required when marking Out of Office.']);
    }
    $now = date('Y-m-d H:i:s');
    $upd = $conn->prepare("UPDATE intern_self_attendance SET start_type = 'out_of_office', start_ts = ?, location = ?, reason = ?, updated_at = NOW() WHERE registration_id = ? AND attendance_date = CURDATE() AND end_ts IS NULL AND start_type = 'in_office'");
    $upd->bind_param("sssi", $now, $location, $reason, $registration_id);
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already Out of Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO intern_self_attendance_log (registration_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, 'switch_out_of_office', ?, ?)");
    $log_ins->bind_param("issss", $registration_id, $today, $now, $location, $reason);
    $log_ins->execute();
    $log_ins->close();
    $conn->close();
    sendJson(['ok' => true, 'message' => 'You are now marked Out of Office.', 'start_ts' => $now]);
}

if ($action === 'switch_in_office') {
    $location = trim($_POST['location'] ?? '');
    if ($location === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Please select or enter a location for In Office.']);
    }
    $gf = attendance_verify_geofence($conn, $action, 'in_office', $location, $geo_lat, $geo_lng);
    if (!$gf['allowed']) {
        $conn->close();
        sendJson(['ok' => false, 'message' => $gf['error'] ?? 'Geo-fence verification failed.']);
    }
    $now = date('Y-m-d H:i:s');
    $reason = '';
    $upd = $conn->prepare("UPDATE intern_self_attendance SET start_type = 'in_office', start_ts = ?, location = ?, reason = ?, updated_at = NOW() WHERE registration_id = ? AND attendance_date = CURDATE() AND end_ts IS NULL AND start_type = 'out_of_office'");
    $upd->bind_param("sssi", $now, $location, $reason, $registration_id);
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already In Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO intern_self_attendance_log (registration_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, 'switch_in_office', ?, '')");
    $log_ins->bind_param("isss", $registration_id, $today, $now, $location);
    $log_ins->execute();
    $log_ins->close();
    $conn->close();
    sendJson(['ok' => true, 'message' => 'You are now marked In Office.', 'start_ts' => $now]);
}

// action === 'end'
$row = $conn->prepare("SELECT id, end_ts FROM intern_self_attendance WHERE registration_id = ? AND attendance_date = ?");
$row->bind_param("is", $registration_id, $today);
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

$now = date('Y-m-d H:i:s');
$upd = $conn->prepare("UPDATE intern_self_attendance SET end_ts = ?, updated_at = NOW() WHERE registration_id = ? AND attendance_date = ? AND end_ts IS NULL");
$upd->bind_param("sis", $now, $registration_id, $today);
if (!$upd->execute() || $upd->affected_rows === 0) {
    $upd->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Failed to save End of Day.']);
}
$upd->close();
$log_ins = $conn->prepare("INSERT INTO intern_self_attendance_log (registration_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, 'end_of_day', NULL, NULL)");
$log_ins->bind_param("iss", $registration_id, $today, $now);
$log_ins->execute();
$log_ins->close();
$conn->close();
sendJson(['ok' => true, 'message' => 'End of Day recorded.', 'end_ts' => $now]);

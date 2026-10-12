<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

function sendJson(array $data) {
    echo json_encode($data);
    exit;
}

$session_role = $_SESSION['role'] ?? '';
$effective_role = rbac_session_effective_role();
if (!isset($_SESSION['is_logged_in']) || !in_array($effective_role, ['Admin', 'Frontdesk', 'Super Admin', 'Director'], true)) {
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

$CENTRE_LAT = 12.9716;
$CENTRE_LNG = 77.5946;

$today = date('Y-m-d');
$now = date('Y-m-d H:i:s');
$role = $effective_role;

// Approved Leave Check (Backend Block)
$leave_stmt = $conn->prepare("SELECT id FROM consultant_leave_applications WHERE user_id = ? AND ? BETWEEN start_date AND end_date AND status = 'approved' LIMIT 1");
if ($leave_stmt) {
    $leave_stmt->bind_param("is", $user_id, $today);
    $leave_stmt->execute();
    $leave_res = $leave_stmt->get_result();
    if ($leave_res && $leave_res->num_rows > 0) {
        $leave_stmt->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'You have an approved leave for today. Attendance marking is disabled.']);
    }
    $leave_stmt->close();
}

// Ensure staff_attendance has start_type, location, reason for Admin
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
        location_name VARCHAR(255) NULL,
        lat DECIMAL(10, 8) NULL,
        lng DECIMAL(11, 8) NULL,
        accuracy DECIMAL(8, 2) NULL,
        is_verified TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_user_date (user_id, attendance_date),
        KEY idx_date (attendance_date),
        KEY idx_role (role)
    )");
} else {
    foreach (['start_type', 'location', 'reason', 'location_name', 'lat', 'lng', 'accuracy', 'is_verified'] as $col) {
        $cr = $conn->query("SHOW COLUMNS FROM staff_attendance LIKE '$col'");
        if (!$cr || $cr->num_rows === 0) {
            if ($col === 'start_type') $conn->query("ALTER TABLE staff_attendance ADD COLUMN start_type VARCHAR(32) NULL AFTER status");
            if ($col === 'location') $conn->query("ALTER TABLE staff_attendance ADD COLUMN location VARCHAR(255) NULL AFTER start_type");
            if ($col === 'reason') $conn->query("ALTER TABLE staff_attendance ADD COLUMN reason TEXT NULL AFTER location");
            if ($col === 'location_name') $conn->query("ALTER TABLE staff_attendance ADD COLUMN location_name VARCHAR(255) NULL AFTER reason");
            if ($col === 'lat') $conn->query("ALTER TABLE staff_attendance ADD COLUMN lat DECIMAL(10, 8) NULL AFTER reason");
            if ($col === 'lng') $conn->query("ALTER TABLE staff_attendance ADD COLUMN lng DECIMAL(11, 8) NULL AFTER lat");
            if ($col === 'accuracy') $conn->query("ALTER TABLE staff_attendance ADD COLUMN accuracy DECIMAL(8, 2) NULL AFTER lng");
            if ($col === 'is_verified') $conn->query("ALTER TABLE staff_attendance ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER accuracy");
        }
    }
}

require_once __DIR__ . '/includes/attendance_lunch_helpers.php';
attendance_lunch_ensure_staff_columns($conn);
attendance_geo_ensure_staff_columns($conn);

// Ensure staff_attendance_log exists (for Admin and IT Support)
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
        location_name VARCHAR(255) NULL,
        lat DECIMAL(10, 8) NULL,
        lng DECIMAL(11, 8) NULL,
        accuracy DECIMAL(8, 2) NULL,
        is_verified TINYINT(1) NOT NULL DEFAULT 0,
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
$geo_lat = isset($_POST['lat']) && is_numeric($_POST['lat']) ? (float)$_POST['lat'] : null;
$geo_lng = isset($_POST['lng']) && is_numeric($_POST['lng']) ? (float)$_POST['lng'] : null;
$geo_acc = isset($_POST['acc']) && is_numeric($_POST['acc']) ? (float)$_POST['acc'] : null;
$geo_eval = attendance_geo_eval(
    $geo_lat !== null ? (string)$geo_lat : null,
    $geo_lng !== null ? (string)$geo_lng : null,
    $geo_acc !== null ? (string)$geo_acc : null,
    $CENTRE_LAT,
    $CENTRE_LNG,
    100.0
);
$geo_verified = (int)($geo_eval['is_verified'] ?? 0);
$geo_location_name = attendance_geo_resolve_location_name($geo_eval['lat'], $geo_eval['lng']);

if ($action === 'start') {
    // For frontdesk/Admin, do NOT enforce the 2:30 PM absent rule; they can mark start any time
    $exists = $conn->prepare("SELECT id FROM staff_attendance WHERE user_id = ? AND attendance_date = ?");
    $exists->bind_param("is", $user_id, $today);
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
        $gf = attendance_verify_geofence($conn, $action, $start_type, $location, $geo_eval['lat'], $geo_eval['lng']);
        if (!$gf['allowed']) {
            $conn->close();
            sendJson(['ok' => false, 'message' => $gf['error'] ?? 'Geo-fence verification failed.']);
        }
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
    $ins = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status, start_type, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE start_ts = VALUES(start_ts), end_ts = NULL, status = VALUES(status), start_type = VALUES(start_type), location = VALUES(location), reason = VALUES(reason), location_name = VALUES(location_name), lat = VALUES(lat), lng = VALUES(lng), accuracy = VALUES(accuracy), is_verified = VALUES(is_verified), updated_at = NOW()");
    $ins->bind_param("issssssssdddi", $user_id, $role, $today, $now, $status, $start_type, $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Failed to save attendance.']);
    }
    $ins->close();

    $log_action = $start_type === 'in_office' ? 'start_in_office' : 'start_out_of_office';
    $log_ins = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $log_ins->bind_param("isssssssdddi", $user_id, $role, $today, $now, $log_action, $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    $log_ins->execute();
    $log_ins->close();

    $conn->close();
    sendJson(['ok' => true, 'message' => 'Start of day recorded. You can now mark Out of Office or Mark End of Day.', 'start_ts' => $now]);
}

if ($action === 'switch_out_of_office') {
    $reason_category = strtolower(trim($_POST['reason_category'] ?? ''));
    $location = trim($_POST['location'] ?? '');
    $reason_other = trim($_POST['reason_other'] ?? '');
    if (!in_array($reason_category, ['lunch', 'other'], true)) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Please select Lunch or Other as the reason.']);
    }
    if ($location === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Location is required.']);
    }
    if ($reason_category === 'lunch') {
        if (attendance_staff_lunch_already_logged_today($conn, $user_id, $today, $role)) {
            $conn->close();
            sendJson(['ok' => false, 'message' => 'You have already taken your lunch break today. Use Other for additional outings.']);
        }
        $reason = 'Lunch';
        $lunch_deadline = date('Y-m-d H:i:s', strtotime('+45 minutes'));
    } else {
        if ($reason_other === '') {
            $conn->close();
            sendJson(['ok' => false, 'message' => 'Please enter a reason for Other.']);
        }
        $reason = $reason_other;
        $lunch_deadline = null;
    }
    if ($lunch_deadline === null) {
        $upd = $conn->prepare("UPDATE staff_attendance SET start_type = 'out_of_office', location = ?, reason = ?, location_name = ?, lat = ?, lng = ?, accuracy = ?, is_verified = ?, lunch_ooo_deadline = NULL, lunch_ooo_miss_blocked = 0, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = ? AND end_ts IS NULL AND start_type = 'in_office'");
        $upd->bind_param("ssssdddiiss", $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified, $user_id, $today, $role);
    } else {
        $upd = $conn->prepare("UPDATE staff_attendance SET start_type = 'out_of_office', location = ?, reason = ?, location_name = ?, lat = ?, lng = ?, accuracy = ?, is_verified = ?, lunch_ooo_deadline = ?, lunch_ooo_miss_blocked = 0, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = ? AND end_ts IS NULL AND start_type = 'in_office'");
        $upd->bind_param("ssssdddisiss", $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified, $lunch_deadline, $user_id, $today, $role);
    }
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already Out of Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, ?, 'switch_out_of_office', ?, ?, ?, ?, ?, ?, ?)");
    $log_ins->bind_param("isssssssdddi", $user_id, $role, $today, $now, $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    $log_ins->execute();
    $log_ins->close();
    $out = ['ok' => true, 'message' => 'You are now marked Out of Office.'];
    if ($lunch_deadline !== null) {
        $out['lunch_deadline_ts'] = $lunch_deadline;
    }
    $conn->close();
    sendJson($out);
}

if ($action === 'switch_in_office') {
    $location = trim($_POST['location'] ?? '');
    if ($location === '') { $conn->close(); sendJson(['ok' => false, 'message' => 'Please select or enter a location for In Office.']); }
    $gf = attendance_verify_geofence($conn, $action, 'in_office', $location, $geo_eval['lat'], $geo_eval['lng']);
    if (!$gf['allowed']) {
        $conn->close();
        sendJson(['ok' => false, 'message' => $gf['error'] ?? 'Geo-fence verification failed.']);
    }
    attendance_lunch_refresh_staff_lock($conn, $user_id, $today, $role);
    $chk = $conn->prepare("SELECT lunch_ooo_miss_blocked FROM staff_attendance WHERE user_id = ? AND attendance_date = ? AND role = ? AND end_ts IS NULL AND start_type = 'out_of_office' LIMIT 1");
    $chk->bind_param("iss", $user_id, $today, $role);
    $chk->execute();
    $chkRes = $chk->get_result();
    $blocked = ($chkRes && ($r = $chkRes->fetch_assoc())) ? (int)($r['lunch_ooo_miss_blocked'] ?? 0) : 0;
    $chk->close();
    if ($blocked === 1) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'You are considered as Absent for the rest of the day.']);
    }
    $reason = '';
    $upd = $conn->prepare("UPDATE staff_attendance SET start_type = 'in_office', start_ts = ?, location = ?, reason = ?, location_name = ?, lat = ?, lng = ?, accuracy = ?, is_verified = ?, lunch_ooo_deadline = NULL, lunch_ooo_miss_blocked = 0, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = ? AND end_ts IS NULL AND start_type = 'out_of_office'");
    $upd->bind_param("ssssdddiiss", $now, $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified, $user_id, $today, $role);
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already In Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, ?, 'switch_in_office', ?, '', ?, ?, ?, ?, ?)");
    $log_ins->bind_param("isssssssdddi", $user_id, $role, $today, $now, $location, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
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

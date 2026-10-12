<?php
require_once __DIR__ . '/includes/session_init.php';
// ADD THIS: Set PHP to use Indian Standard Time
date_default_timezone_set('Asia/Kolkata'); 

header('Content-Type: application/json; charset=utf-8');

function sendJson(array $data) {
    echo json_encode($data);
    exit;
}

// Set the MySQL session to Indian Standard Time offset
$conn_init = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn_init->connect_error) {
    $conn_init->query("SET time_zone = '+05:30'");
    $conn_init->close();
}

$CENTRE_LAT = 12.9716;
$CENTRE_LNG = 77.5946;

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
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
if (!in_array($action, ['start', 'end', 'switch_out_of_office', 'switch_in_office'], true)) {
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

// Ensure specialist_attendance_log table exists (every record shown in Today's Record)
$check_log = $conn->query("SHOW TABLES LIKE 'specialist_attendance_log'");
if (!$check_log || $check_log->num_rows === 0) {
    $conn->query("CREATE TABLE specialist_attendance_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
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
        KEY idx_user_date (user_id, attendance_date),
        KEY idx_logged (attendance_date, logged_at)
    )");
}

// Ensure specialist_attendance table exists and start_type ENUM includes 'leave'
$check = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
if (!$check || $check->num_rows === 0) {
    $create = "CREATE TABLE specialist_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        start_type ENUM('in_office', 'out_of_office', 'leave') NOT NULL,
        start_ts DATETIME NOT NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        location_name VARCHAR(255) NULL,
        lat DECIMAL(10, 8) NULL,
        lng DECIMAL(11, 8) NULL,
        accuracy DECIMAL(8, 2) NULL,
        is_verified TINYINT(1) NOT NULL DEFAULT 0,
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
} else {
    $col = $conn->query("SHOW COLUMNS FROM specialist_attendance WHERE Field = 'start_type'");
    if ($col && $col->num_rows > 0) {
        $row = $col->fetch_assoc();
        if (stripos($row['Type'] ?? '', "'leave'") === false) {
            $conn->query("ALTER TABLE specialist_attendance MODIFY start_type ENUM('in_office', 'out_of_office', 'leave') NOT NULL");
        }
    }
}

require_once __DIR__ . '/includes/attendance_lunch_helpers.php';
attendance_lunch_ensure_specialist_columns($conn);
attendance_geo_ensure_specialist_columns($conn);

// Ensure staff_attendance exists for Super Admin view (sync on start/end)
$check_staff = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
if (!$check_staff || $check_staff->num_rows === 0) {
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
    foreach (['start_type', 'location', 'reason'] as $col) {
        $cr = $conn->query("SHOW COLUMNS FROM staff_attendance LIKE '" . $conn->real_escape_string($col) . "'");
        if ($cr && $cr->num_rows > 0) {
            continue;
        }
        if ($col === 'start_type') {
            $conn->query("ALTER TABLE staff_attendance ADD COLUMN start_type VARCHAR(32) NULL AFTER status");
        } elseif ($col === 'location') {
            $conn->query("ALTER TABLE staff_attendance ADD COLUMN location VARCHAR(255) NULL AFTER start_type");
        } else {
            $conn->query("ALTER TABLE staff_attendance ADD COLUMN reason TEXT NULL AFTER location");
        }
    }
}
attendance_lunch_ensure_staff_columns($conn);
attendance_staff_log_ensure_table($conn);
attendance_geo_ensure_staff_columns($conn);

// All timestamps use server system time (not client); computed at request time
$today = date('Y-m-d');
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

if ($action === 'start') {
    // For specialists, do NOT enforce the generic attendance time window or 2:30 PM absent rule.
    // They can mark start any time as long as they have not already created a record for today.
    $now = date('Y-m-d H:i:s');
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
    if (!in_array($start_type, ['in_office', 'out_of_office', 'leave'], true)) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Please select In Office, Out of Office, or Leave.']);
    }

    $location = trim($_POST['location'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    if ($start_type === 'in_office') {
        $reason = ''; // Reason does not apply to In Office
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
        $gf = attendance_verify_geofence($conn, $action, $start_type, $location, $geo_eval['lat'], $geo_eval['lng']);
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

    $ins = $conn->prepare("INSERT INTO specialist_attendance (user_id, attendance_date, start_type, start_ts, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $ins->bind_param("issssssdddi", $user_id, $today, $start_type, $now, $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Failed to save attendance.']);
    }
    $ins->close();
    $log_action = $start_type === 'in_office' ? 'start_in_office' : ($start_type === 'leave' ? 'start_leave' : 'start_out_of_office');
    $log_ins = $conn->prepare("INSERT INTO specialist_attendance_log (user_id, attendance_date, logged_at, action, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $log_ins->bind_param("issssssdddi", $user_id, $today, $now, $log_action, $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    $log_ins->execute();
    $log_ins->close();
    attendance_staff_log_insert($conn, $user_id, 'Specialist', $today, $now, $log_action, $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    // Sync to staff_attendance for Super Admin view
    $staff_status = ($start_type === 'leave') ? 'On Leave' : 'Present';
    $ins_staff = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status, start_type, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, 'Specialist', ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE start_ts = VALUES(start_ts), end_ts = NULL, status = VALUES(status), start_type = VALUES(start_type), location = VALUES(location), reason = VALUES(reason), location_name = VALUES(location_name), lat = VALUES(lat), lng = VALUES(lng), accuracy = VALUES(accuracy), is_verified = VALUES(is_verified), updated_at = NOW()");
    if ($ins_staff) {
        $ins_staff->bind_param("isssssssdddi", $user_id, $today, $now, $staff_status, $start_type, $location, $reason, $geo_location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
        $ins_staff->execute();
        $ins_staff->close();
    }
    $conn->close();
    $msg = $start_type === 'in_office' ? 'You are marked In Office. You will appear as available for booking.' : ($start_type === 'leave' ? 'Leave recorded.' : 'Out of Office recorded.');
    sendJson([
        'ok' => true,
        'message' => $msg,
        'start_ts' => $now,
        'start_type' => $start_type,
        'is_verified' => $geo_verified
    ]);
}

// action === 'switch_out_of_office' (switch from In Office to Out of Office during the day)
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
        if (attendance_specialist_lunch_already_logged_today($conn, $user_id, $today)) {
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
    $now = date('Y-m-d H:i:s');
    $location_name = attendance_geo_resolve_location_name($geo_eval['lat'], $geo_eval['lng']);
    if ($lunch_deadline === null) {
        $upd = $conn->prepare("UPDATE specialist_attendance SET start_type = 'out_of_office', start_ts = ?, location = ?, reason = ?, location_name = ?, lat = ?, lng = ?, accuracy = ?, is_verified = ?, lunch_ooo_deadline = NULL, lunch_ooo_miss_blocked = 0, updated_at = NOW() WHERE user_id = ? AND attendance_date = CURDATE() AND end_ts IS NULL AND start_type = 'in_office'");
        $upd->bind_param("ssssdddii", $now, $location, $reason, $location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified, $user_id);
    } else {
        $upd = $conn->prepare("UPDATE specialist_attendance SET start_type = 'out_of_office', start_ts = ?, location = ?, reason = ?, location_name = ?, lat = ?, lng = ?, accuracy = ?, is_verified = ?, lunch_ooo_deadline = ?, lunch_ooo_miss_blocked = 0, updated_at = NOW() WHERE user_id = ? AND attendance_date = CURDATE() AND end_ts IS NULL AND start_type = 'in_office'");
        $upd->bind_param("ssssdddisi", $now, $location, $reason, $location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified, $lunch_deadline, $user_id);
    }
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already Out of Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO specialist_attendance_log (user_id, attendance_date, logged_at, action, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, 'switch_out_of_office', ?, ?, ?, ?, ?, ?, ?)");
    $log_ins->bind_param("isssssdddi", $user_id, $today, $now, $location, $reason, $location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    $log_ins->execute();
    $log_ins->close();
    attendance_staff_log_insert($conn, $user_id, 'Specialist', $today, $now, 'switch_out_of_office', $location, $reason, $location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    attendance_lunch_sync_staff_from_specialist($conn, $user_id, $today, 'out_of_office', $now, $location, $reason, $location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified, $lunch_deadline, 0);
    $out = ['ok' => true, 'message' => 'You are now marked Out of Office.', 'start_ts' => $now];
    if ($lunch_deadline !== null) {
        $out['lunch_deadline_ts'] = $lunch_deadline;
    }
    $conn->close();
    sendJson($out);
}

// action === 'switch_in_office' (switch from Out of Office back to In Office during the day)
if ($action === 'switch_in_office') {
    $location = trim($_POST['location'] ?? '');
    if ($location === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Please select or enter a location for In Office.']);
    }
    $gf = attendance_verify_geofence($conn, $action, 'in_office', $location, $geo_eval['lat'], $geo_eval['lng']);
    if (!$gf['allowed']) {
        $conn->close();
        sendJson(['ok' => false, 'message' => $gf['error'] ?? 'Geo-fence verification failed.']);
    }
    attendance_lunch_refresh_specialist_lock($conn, $user_id, $today);
    $chk = $conn->prepare("SELECT lunch_ooo_miss_blocked FROM specialist_attendance WHERE user_id = ? AND attendance_date = CURDATE() AND end_ts IS NULL AND start_type = 'out_of_office' LIMIT 1");
    $chk->bind_param("i", $user_id);
    $chk->execute();
    $chkRes = $chk->get_result();
    $blocked = ($chkRes && ($r = $chkRes->fetch_assoc())) ? (int)($r['lunch_ooo_miss_blocked'] ?? 0) : 0;
    $chk->close();
    if ($blocked === 1) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'You are considered as Absent for the rest of the day.']);
    }
    $now = date('Y-m-d H:i:s');
    $reason = '';
    $location_name = attendance_geo_resolve_location_name($geo_eval['lat'], $geo_eval['lng']);
    $upd = $conn->prepare("UPDATE specialist_attendance SET start_type = 'in_office', start_ts = ?, location = ?, reason = ?, location_name = ?, lat = ?, lng = ?, accuracy = ?, is_verified = ?, lunch_ooo_deadline = NULL, lunch_ooo_miss_blocked = 0, updated_at = NOW() WHERE user_id = ? AND attendance_date = CURDATE() AND end_ts IS NULL AND start_type = 'out_of_office'");
    $upd->bind_param("ssssdddii", $now, $location, $reason, $location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified, $user_id);
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already In Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO specialist_attendance_log (user_id, attendance_date, logged_at, action, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, 'switch_in_office', ?, '', ?, ?, ?, ?, ?)");
    $log_ins->bind_param("issssdddi", $user_id, $today, $now, $location, $location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    $log_ins->execute();
    $log_ins->close();
    attendance_staff_log_insert($conn, $user_id, 'Specialist', $today, $now, 'switch_in_office', $location, '', $location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified);
    attendance_lunch_sync_staff_from_specialist($conn, $user_id, $today, 'in_office', $now, $location, '', $location_name, $geo_eval['lat'], $geo_eval['lng'], $geo_eval['accuracy'], $geo_verified, null, 0);
    $conn->close();
    sendJson(['ok' => true, 'message' => 'You are now marked In Office.', 'start_ts' => $now]);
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

$now = date('Y-m-d H:i:s'); // Server system time for end of day
$upd = $conn->prepare("UPDATE specialist_attendance SET end_ts = ?, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND end_ts IS NULL");
$upd->bind_param("sis", $now, $user_id, $today);
if (!$upd->execute() || $upd->affected_rows === 0) {
    $upd->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Failed to save End of Day.']);
}
$upd->close();
$log_ins = $conn->prepare("INSERT INTO specialist_attendance_log (user_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, 'end_of_day', NULL, NULL)");
$log_ins->bind_param("iss", $user_id, $today, $now);
$log_ins->execute();
$log_ins->close();
attendance_staff_log_insert($conn, $user_id, 'Specialist', $today, $now, 'end_of_day', null, null, null, null, null, null, 0);
// Sync end_ts to staff_attendance
$upd_staff = $conn->prepare("UPDATE staff_attendance SET end_ts = ?, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = 'Specialist'");
if ($upd_staff) {
    $upd_staff->bind_param("sis", $now, $user_id, $today);
    $upd_staff->execute();
    $upd_staff->close();
}
$conn->close();
sendJson(['ok' => true, 'message' => 'End of Day recorded.', 'end_ts' => $now]);

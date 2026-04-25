<?php
require_once __DIR__ . '/includes/session_init.php';
// ADD THIS: Set PHP to use Indian Standard Time
date_default_timezone_set('Asia/Kolkata'); 

header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

// ... [Existing authorization and method checks] ...

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}

// ADD THIS: Set the MySQL session to Indian Standard Time offset
$conn->query("SET time_zone = '+05:30'");

// Ensure specialist_attendance_log table exists
$check_log = $conn->query("SHOW TABLES LIKE 'specialist_attendance_log'");
// ... [Existing table creation and logic] ...

// All timestamps now use Asia/Kolkata system time
$today = date('Y-m-d');

if ($action === 'start') {
    $now = date('Y-m-d H:i:s'); // This will now be correct IST
    // ... rest of the start logic ...
}

// ... [rest of the file remains the same] ...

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
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_user_date (user_id, attendance_date),
        KEY idx_date (attendance_date),
        KEY idx_role (role)
    )");
}
attendance_lunch_ensure_staff_columns($conn);

// All timestamps use server system time (not client); computed at request time
$today = date('Y-m-d');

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
    if ($start_type === 'out_of_office' && $location === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Location is required when marking Out of Office.']);
    }
    if ($start_type === 'out_of_office' && $reason === '') {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Reason is required when marking Out of Office.']);
    }

    $ins = $conn->prepare("INSERT INTO specialist_attendance (user_id, attendance_date, start_type, start_ts, location, reason) VALUES (?, ?, ?, ?, ?, ?)");
    $ins->bind_param("isssss", $user_id, $today, $start_type, $now, $location, $reason);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Failed to save attendance.']);
    }
    $ins->close();
    $log_action = $start_type === 'in_office' ? 'start_in_office' : ($start_type === 'leave' ? 'start_leave' : 'start_out_of_office');
    $log_ins = $conn->prepare("INSERT INTO specialist_attendance_log (user_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, ?, ?)");
    $log_ins->bind_param("isssss", $user_id, $today, $now, $log_action, $location, $reason);
    $log_ins->execute();
    $log_ins->close();
    // Sync to staff_attendance for Super Admin view
    $staff_status = ($start_type === 'leave') ? 'On Leave' : 'Present';
    $ins_staff = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status) VALUES (?, 'Specialist', ?, ?, NULL, ?) ON DUPLICATE KEY UPDATE start_ts = VALUES(start_ts), end_ts = NULL, status = VALUES(status), updated_at = NOW()");
    if ($ins_staff) {
        $ins_staff->bind_param("isss", $user_id, $today, $now, $staff_status);
        $ins_staff->execute();
        $ins_staff->close();
    }
    $conn->close();
    $msg = $start_type === 'in_office' ? 'You are marked In Office. You will appear as available for booking.' : ($start_type === 'leave' ? 'Leave recorded.' : 'Out of Office recorded.');
    sendJson([
        'ok' => true,
        'message' => $msg,
        'start_ts' => $now,
        'start_type' => $start_type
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
    if ($lunch_deadline === null) {
        $upd = $conn->prepare("UPDATE specialist_attendance SET start_type = 'out_of_office', start_ts = ?, location = ?, reason = ?, lunch_ooo_deadline = NULL, lunch_ooo_miss_blocked = 0, updated_at = NOW() WHERE user_id = ? AND attendance_date = CURDATE() AND end_ts IS NULL AND start_type = 'in_office'");
        $upd->bind_param("sssi", $now, $location, $reason, $user_id);
    } else {
        $upd = $conn->prepare("UPDATE specialist_attendance SET start_type = 'out_of_office', start_ts = ?, location = ?, reason = ?, lunch_ooo_deadline = ?, lunch_ooo_miss_blocked = 0, updated_at = NOW() WHERE user_id = ? AND attendance_date = CURDATE() AND end_ts IS NULL AND start_type = 'in_office'");
        $upd->bind_param("ssssi", $now, $location, $reason, $lunch_deadline, $user_id);
    }
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already Out of Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO specialist_attendance_log (user_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, 'switch_out_of_office', ?, ?)");
    $log_ins->bind_param("issss", $user_id, $today, $now, $location, $reason);
    $log_ins->execute();
    $log_ins->close();
    attendance_lunch_sync_staff_from_specialist($conn, $user_id, $today, 'out_of_office', $now, $location, $reason, $lunch_deadline, 0);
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
    $upd = $conn->prepare("UPDATE specialist_attendance SET start_type = 'in_office', start_ts = ?, location = ?, reason = ?, lunch_ooo_deadline = NULL, lunch_ooo_miss_blocked = 0, updated_at = NOW() WHERE user_id = ? AND attendance_date = CURDATE() AND end_ts IS NULL AND start_type = 'out_of_office'");
    $upd->bind_param("sssi", $now, $location, $reason, $user_id);
    if (!$upd->execute() || $upd->affected_rows === 0) {
        $upd->close();
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Could not update. You may have already ended the day or are already In Office.']);
    }
    $upd->close();
    $log_ins = $conn->prepare("INSERT INTO specialist_attendance_log (user_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, 'switch_in_office', ?, '')");
    $log_ins->bind_param("isss", $user_id, $today, $now, $location);
    $log_ins->execute();
    $log_ins->close();
    attendance_lunch_sync_staff_from_specialist($conn, $user_id, $today, 'in_office', $now, $location, '', null, 0);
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
// Sync end_ts to staff_attendance
$upd_staff = $conn->prepare("UPDATE staff_attendance SET end_ts = ?, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = 'Specialist'");
if ($upd_staff) {
    $upd_staff->bind_param("sis", $now, $user_id, $today);
    $upd_staff->execute();
    $upd_staff->close();
}
$conn->close();
sendJson(['ok' => true, 'message' => 'End of Day recorded.', 'end_ts' => $now]);

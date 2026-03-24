<?php
/**
 * IT Support / Super Admin: set intern daily status for a given date (intern_self_attendance).
 */
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !in_array($role, ['IT Support', 'Super Admin'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
$attendance_date = trim($_POST['attendance_date'] ?? '');
$status = strtolower(trim($_POST['status'] ?? ''));

if ($registration_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $attendance_date)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid parameters']);
    exit;
}
if (!in_array($status, ['absent', 'present', 'leave'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid status']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}
$conn->query("SET time_zone = '+05:30'");

$chk = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' LIMIT 1");
if (!$chk) {
    $conn->close();
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    exit;
}
$chk->bind_param('i', $registration_id);
$chk->execute();
if (!$chk->get_result()->fetch_assoc()) {
    $chk->close();
    $conn->close();
    echo json_encode(['ok' => false, 'error' => 'Not a valid intern registration']);
    exit;
}
$chk->close();

$tbl = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'");
if (!$tbl || $tbl->num_rows === 0) {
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

$log_tbl = $conn->query("SHOW TABLES LIKE 'intern_self_attendance_log'");
if (!$log_tbl || $log_tbl->num_rows === 0) {
    $conn->query("CREATE TABLE intern_self_attendance_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        logged_at DATETIME NOT NULL,
        action VARCHAR(32) NOT NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        KEY idx_reg_date (registration_id, attendance_date)
    )");
}

$now = date('Y-m-d H:i:s');
$it_uid = (int)($_SESSION['user_id'] ?? 0);
$audit_reason = 'IT override (user #' . $it_uid . ')';

if ($status === 'absent') {
    $del = $conn->prepare('DELETE FROM intern_self_attendance WHERE registration_id = ? AND attendance_date = ?');
    if (!$del) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not update attendance']);
        exit;
    }
    $del->bind_param('is', $registration_id, $attendance_date);
    $del->execute();
    $del->close();

    $log = $conn->prepare('INSERT INTO intern_self_attendance_log (registration_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, ?, ?)');
    if ($log) {
        $act = 'it_set_absent';
        $loc = 'IT';
        $log->bind_param('isssss', $registration_id, $attendance_date, $now, $act, $loc, $audit_reason);
        $log->execute();
        $log->close();
    }
    $conn->close();
    echo json_encode(['ok' => true, 'message' => 'Marked absent for this date.']);
    exit;
}

$start_type = $status === 'leave' ? 'leave' : 'in_office';

$ex = $conn->prepare('SELECT id FROM intern_self_attendance WHERE registration_id = ? AND attendance_date = ? LIMIT 1');
$ex->bind_param('is', $registration_id, $attendance_date);
$ex->execute();
$row = $ex->get_result()->fetch_assoc();
$ex->close();

if ($row) {
    $upd = $conn->prepare('UPDATE intern_self_attendance SET start_type = ?, start_ts = ?, location = NULL, reason = NULL, end_ts = NULL, updated_at = NOW() WHERE registration_id = ? AND attendance_date = ?');
    if (!$upd) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not update attendance']);
        exit;
    }
    $upd->bind_param('ssis', $start_type, $now, $registration_id, $attendance_date);
    $ok = $upd->execute();
    $upd->close();
    if (!$ok) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Update failed']);
        exit;
    }
} else {
    $ins = $conn->prepare('INSERT INTO intern_self_attendance (registration_id, attendance_date, start_type, start_ts, location, reason) VALUES (?, ?, ?, ?, NULL, NULL)');
    if (!$ins) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not insert attendance']);
        exit;
    }
    $ins->bind_param('isss', $registration_id, $attendance_date, $start_type, $now);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Insert failed']);
        exit;
    }
    $ins->close();
}

$log = $conn->prepare('INSERT INTO intern_self_attendance_log (registration_id, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, ?, ?)');
if ($log) {
    $act = $status === 'leave' ? 'it_set_leave' : 'it_set_present';
    $loc = 'IT';
    $log->bind_param('isssss', $registration_id, $attendance_date, $now, $act, $loc, $audit_reason);
    $log->execute();
    $log->close();
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Attendance saved.']);

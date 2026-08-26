<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

function sendJson($data)
{
    echo json_encode($data);
    exit;
}

if (!rbac_session_has_it_console_access()) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$user_id = (int) ($_POST['user_id'] ?? 0);
$date = trim($_POST['date'] ?? '');
$status = trim($_POST['status'] ?? '');

if ($user_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    sendJson(['ok' => false, 'message' => 'Invalid parameters']);
}
if (!in_array($status, ['Present', 'Absent', 'On Leave'], true)) {
    sendJson(['ok' => false, 'message' => 'Invalid status. Use Present, Absent, or On Leave.']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}
$conn->query("SET time_zone = '+05:30'");

// Get user's role — all staff roles visible in the attendance hub are allowed
$u = $conn->prepare("SELECT id, role FROM users WHERE id = ? AND role IN ('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'Centre Head', 'IT Support', 'Super Admin')");
$u->bind_param("i", $user_id);
$u->execute();
$uRes = $u->get_result();
$userRow = $uRes ? $uRes->fetch_assoc() : null;
$u->close();
if (!$userRow) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'User not found or not allowed for this attendance.']);
}

$userRole = $userRow['role'];
// Bug fix: this used to collapse every non-Specialist role (Frontdesk, IT Support, Super Admin,
// Admin) into a single stored role='Admin', which broke anything that queries staff_attendance by
// the real role — e.g. director_leave_requests.php's EL working-days count and admin_attendance.php's
// "did I mark today" check both silently failed for IT Support/Frontdesk/Super Admin. Store the real
// role instead; only the Specialist-equivalent roles are still normalized to a single 'Specialist' bucket.
$staff_attendance_role = in_array($userRole, ['Specialist', 'Department Head', 'Centre Head'], true) ? 'Specialist' : $userRole;

// Ensure staff_attendance has required columns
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
            if ($col === 'start_type')
                $conn->query("ALTER TABLE staff_attendance ADD COLUMN start_type VARCHAR(32) NULL AFTER status");
            if ($col === 'location')
                $conn->query("ALTER TABLE staff_attendance ADD COLUMN location VARCHAR(255) NULL AFTER start_type");
            if ($col === 'reason')
                $conn->query("ALTER TABLE staff_attendance ADD COLUMN reason TEXT NULL AFTER location");
        }
    }
}

$default_start_ts = $date . ' 09:00:00';

if ($status === 'Present') {
    $upd = $conn->prepare("UPDATE staff_attendance SET status = 'Present', start_ts = COALESCE(start_ts, ?), end_ts = NULL, updated_at = NOW() WHERE user_id = ? AND attendance_date = ?");
    $upd->bind_param("sis", $default_start_ts, $user_id, $date);
    $upd->execute();
    $affected = $upd->affected_rows;
    $upd->close();
    if ($affected === 0) {
        $ins = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status) VALUES (?, ?, ?, ?, NULL, 'Present') ON DUPLICATE KEY UPDATE status = 'Present', start_ts = COALESCE(start_ts, VALUES(start_ts)), end_ts = NULL, updated_at = NOW()");
        $ins->bind_param("isss", $user_id, $staff_attendance_role, $date, $default_start_ts);
        $ins->execute();
        $ins->close();
    }
} elseif ($status === 'Absent') {
    $upd = $conn->prepare("UPDATE staff_attendance SET status = 'Absent', start_ts = NULL, end_ts = NULL, updated_at = NOW() WHERE user_id = ? AND attendance_date = ?");
    $upd->bind_param("is", $user_id, $date);
    $upd->execute();
    $affected = $upd->affected_rows;
    $upd->close();
    if ($affected === 0) {
        $ins = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status) VALUES (?, ?, ?, NULL, NULL, 'Absent') ON DUPLICATE KEY UPDATE status = 'Absent', start_ts = NULL, end_ts = NULL, updated_at = NOW()");
        $ins->bind_param("iss", $user_id, $staff_attendance_role, $date);
        $ins->execute();
        $ins->close();
    }
} else {
    // On Leave
    $upd = $conn->prepare("UPDATE staff_attendance SET status = 'On Leave', start_ts = NULL, end_ts = NULL, updated_at = NOW() WHERE user_id = ? AND attendance_date = ?");
    $upd->bind_param("is", $user_id, $date);
    $upd->execute();
    $affected = $upd->affected_rows;
    $upd->close();
    if ($affected === 0) {
        $ins = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status) VALUES (?, ?, ?, NULL, NULL, 'On Leave') ON DUPLICATE KEY UPDATE status = 'On Leave', start_ts = NULL, end_ts = NULL, updated_at = NOW()");
        $ins->bind_param("iss", $user_id, $staff_attendance_role, $date);
        $ins->execute();
        $ins->close();
    }
}

// Keep specialist_attendance in sync so scheduler and dashboards (e.g. "In office" list) reflect the change
if (in_array($userRole, ['Specialist', 'Department Head', 'Centre Head'], true)) {
    $spec_tbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
    if ($spec_tbl && $spec_tbl->num_rows > 0) {
        if ($status === 'Present') {
            $spec_start = $date . ' 09:00:00';
            $ins_spec = $conn->prepare("INSERT INTO specialist_attendance (user_id, attendance_date, start_type, start_ts, location, reason) VALUES (?, ?, 'in_office', ?, NULL, NULL) ON DUPLICATE KEY UPDATE start_type = 'in_office', start_ts = IFNULL(start_ts, ?), end_ts = NULL, updated_at = NOW()");
            $ins_spec->bind_param("isss", $user_id, $date, $spec_start, $spec_start);
            $ins_spec->execute();
            $ins_spec->close();
        } elseif ($status === 'Absent') {
            $del_spec = $conn->prepare("DELETE FROM specialist_attendance WHERE user_id = ? AND attendance_date = ?");
            $del_spec->bind_param("is", $user_id, $date);
            $del_spec->execute();
            $del_spec->close();
        } else {
            $spec_start = $date . ' 00:00:00';
            $ins_spec = $conn->prepare("INSERT INTO specialist_attendance (user_id, attendance_date, start_type, start_ts, location, reason) VALUES (?, ?, 'leave', ?, NULL, NULL) ON DUPLICATE KEY UPDATE start_type = 'leave', start_ts = IFNULL(start_ts, ?), end_ts = NULL, updated_at = NOW()");
            $ins_spec->bind_param("isss", $user_id, $date, $spec_start, $spec_start);
            $ins_spec->execute();
            $ins_spec->close();
        }
    }
}

require_once __DIR__ . '/includes/leave_policy_settings.php';
$leave_policy = leave_policy_get_settings($conn);
leave_policy_sync_earned_leave_balance($conn, $user_id, $userRole, $leave_policy);

$conn->close();
sendJson(['ok' => true, 'message' => 'Attendance updated.', 'status' => $status]);

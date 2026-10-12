<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

function sendJson($data): void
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
$start_time_in = trim($_POST['start_time'] ?? '');
$end_time_in = trim($_POST['end_time'] ?? '');

if ($user_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    sendJson(['ok' => false, 'message' => 'Invalid parameters']);
}
if (!in_array($status, ['Present', 'Absent', 'On Leave'], true)) {
    sendJson(['ok' => false, 'message' => 'Invalid status. Use Present, Absent, or On Leave.']);
}

// Optional editable clock times (HH:MM or HH:MM:SS). Empty string = not provided.
function normalize_clock_time(string $t): ?string
{
    if ($t === '') {
        return '';
    }
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $t, $m)) {
        return sprintf('%02d:%02d:%02d', (int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : 0);
    }
    return null;
}
$start_time = normalize_clock_time($start_time_in);
$end_time = normalize_clock_time($end_time_in);
if ($start_time === null || $end_time === null) {
    sendJson(['ok' => false, 'message' => 'Invalid time format. Use HH:MM.']);
}
if ($start_time !== '' && $end_time !== '' && $end_time <= $start_time) {
    sendJson(['ok' => false, 'message' => 'Check-out time must be after check-in time.']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}
$conn->query("SET time_zone = '+05:30'");

require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
$super_admin_enabled = attendance_is_super_admin_enabled($conn);

$sa_roles_save = $super_admin_enabled
    ? "('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'Centre Head', 'IT Support', 'Super Admin')"
    : "('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'Centre Head', 'IT Support')";

$sa_excluded_save = $super_admin_enabled
    ? "('director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')"
    : "('director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')";

// Get user's role — all active staff roles visible in the attendance hub are allowed
$u = $conn->prepare("SELECT id, role FROM users WHERE id = ? AND role IN {$sa_roles_save} AND (active IS NULL OR active != 0) AND username NOT LIKE 'INT%' AND LOWER(TRIM(COALESCE(role, ''))) NOT IN {$sa_excluded_save}");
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

$explicit_start = ($start_time !== '');
$start_ts_val = $date . ' ' . ($explicit_start ? $start_time : '09:00:00');
$end_ts_val = ($end_time !== '') ? ($date . ' ' . $end_time) : null;

if ($status === 'Present') {
    // When IT supplies an explicit check-in time, overwrite the stored one; otherwise keep any existing punch.
    $start_expr = $explicit_start ? '?' : 'COALESCE(start_ts, ?)';
    $upd = $conn->prepare("UPDATE staff_attendance SET status = 'Present', start_ts = $start_expr, end_ts = ?, updated_at = NOW() WHERE user_id = ? AND attendance_date = ?");
    $upd->bind_param("ssis", $start_ts_val, $end_ts_val, $user_id, $date);
    $upd->execute();
    $affected = $upd->affected_rows;
    $upd->close();
    if ($affected === 0) {
        $start_dup_expr = $explicit_start ? 'VALUES(start_ts)' : 'COALESCE(start_ts, VALUES(start_ts))';
        $ins = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status) VALUES (?, ?, ?, ?, ?, 'Present') ON DUPLICATE KEY UPDATE status = 'Present', start_ts = $start_dup_expr, end_ts = VALUES(end_ts), updated_at = NOW()");
        $ins->bind_param("issss", $user_id, $staff_attendance_role, $date, $start_ts_val, $end_ts_val);
        $ins->execute();
        $ins->close();
    }

    // The staff attendance hub and detail modal derive the displayed IN/OUT from
    // staff_attendance_log (biometric / front-desk punches), which otherwise wins over
    // staff_attendance.start_ts. Reconcile the punch log so an IT time edit actually shows.
    $log_tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
    if ($log_tbl && $log_tbl->num_rows > 0) {
        if ($explicit_start) {
            $first_in = null;
            $q = $conn->prepare("SELECT id FROM staff_attendance_log WHERE user_id = ? AND attendance_date = ? AND action IN ('start_in_office','start_out_of_office','switch_in_office') ORDER BY logged_at ASC LIMIT 1");
            $q->bind_param("is", $user_id, $date);
            $q->execute();
            $r = $q->get_result()->fetch_assoc();
            $q->close();
            $first_in = $r ? (int) $r['id'] : null;
            if ($first_in) {
                $lu = $conn->prepare("UPDATE staff_attendance_log SET logged_at = ? WHERE id = ?");
                $lu->bind_param("si", $start_ts_val, $first_in);
                $lu->execute();
                $lu->close();
            } else {
                $li = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, 'start_in_office', 'IT override', 'Adjusted by IT Support')");
                $li->bind_param("isss", $user_id, $userRole, $date, $start_ts_val);
                $li->execute();
                $li->close();
            }
        }
        if ($end_time !== '') {
            $last_out = null;
            $q = $conn->prepare("SELECT id FROM staff_attendance_log WHERE user_id = ? AND attendance_date = ? AND action IN ('switch_out_of_office','end_of_day') ORDER BY logged_at DESC LIMIT 1");
            $q->bind_param("is", $user_id, $date);
            $q->execute();
            $r = $q->get_result()->fetch_assoc();
            $q->close();
            $last_out = $r ? (int) $r['id'] : null;
            if ($last_out) {
                $lu = $conn->prepare("UPDATE staff_attendance_log SET logged_at = ? WHERE id = ?");
                $lu->bind_param("si", $end_ts_val, $last_out);
                $lu->execute();
                $lu->close();
            } else {
                $li = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, 'end_of_day', 'IT override', 'Adjusted by IT Support')");
                $li->bind_param("isss", $user_id, $userRole, $date, $end_ts_val);
                $li->execute();
                $li->close();
            }
        }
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
            $spec_start = $start_ts_val;
            $spec_start_dup_expr = $explicit_start ? 'VALUES(start_ts)' : 'IFNULL(start_ts, VALUES(start_ts))';
            $ins_spec = $conn->prepare("INSERT INTO specialist_attendance (user_id, attendance_date, start_type, start_ts, end_ts, location, reason) VALUES (?, ?, 'in_office', ?, ?, NULL, NULL) ON DUPLICATE KEY UPDATE start_type = 'in_office', start_ts = $spec_start_dup_expr, end_ts = VALUES(end_ts), updated_at = NOW()");
            $ins_spec->bind_param("isss", $user_id, $date, $spec_start, $end_ts_val);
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

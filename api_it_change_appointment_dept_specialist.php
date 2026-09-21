<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = strtolower(trim((string)($_SESSION['role'] ?? '')));
$effective_role = function_exists('rbac_session_effective_role') ? strtolower(trim(rbac_session_effective_role())) : $role;
$allowed = ['it support', 'it', 'admin', 'super admin', 'director', 'centre head', 'department head', 'specialist'];
if (!in_array($role, $allowed, true) && !in_array($effective_role, $allowed, true)) {
    echo json_encode(['ok' => false, 'message' => 'Only IT Support and Admins can update appointment department and specialist']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$appointment_id = (int)($_POST['appointment_id'] ?? 0);
$new_department_id = (int)($_POST['new_department_id'] ?? 0);
$new_staff_id = (int)($_POST['new_staff_id'] ?? 0);

if ($appointment_id <= 0 || $new_department_id <= 0 || $new_staff_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Please select both department and specialist.']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');

// 1. Fetch current appointment details
$apt_stmt = $conn->prepare("
    SELECT id, registration_id, staff_id AS old_staff_id, department_id AS old_department_id, start_time, end_time, status
    FROM appointments
    WHERE id = ? LIMIT 1
");
if (!$apt_stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database query preparation failed']);
    exit;
}
$apt_stmt->bind_param("i", $appointment_id);
$apt_stmt->execute();
$apt = $apt_stmt->get_result()->fetch_assoc();
$apt_stmt->close();

if (!$apt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Appointment not found']);
    exit;
}

$status = strtolower(trim((string)($apt['status'] ?? '')));
if ($status === 'cancelled') {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Cannot update a cancelled appointment']);
    exit;
}

$old_staff_id = (int)($apt['old_staff_id'] ?? 0);
$old_department_id = (int)($apt['old_department_id'] ?? 0);
$registration_id = (int)($apt['registration_id'] ?? 0);
$start_time = (string)($apt['start_time'] ?? '');
$end_time = (string)($apt['end_time'] ?? '');

// 2. Fetch department details
$dept_stmt = $conn->prepare("SELECT id, name FROM departments WHERE id = ? LIMIT 1");
if (!$dept_stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to prepare department query']);
    exit;
}
$dept_stmt->bind_param("i", $new_department_id);
$dept_stmt->execute();
$new_dept = $dept_stmt->get_result()->fetch_assoc();
$dept_stmt->close();

if (!$new_dept) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Selected department not found']);
    exit;
}
$new_department_name = (string)($new_dept['name'] ?? '');

// 3. Fetch specialist details
$spec_stmt = $conn->prepare("
    SELECT s.staff_id, s.user_id,
           COALESCE(
               NULLIF(TRIM(CASE WHEN INSTR(COALESCE(up.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(up.full_name, '') END), ''),
               NULLIF(TRIM(CASE WHEN INSTR(COALESCE(s.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(s.full_name, '') END), ''),
               NULLIF(TRIM(CASE WHEN INSTR(COALESCE(u.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(u.full_name, '') END), ''),
               NULLIF(TRIM(u.username), ''),
               CONCAT('Staff #', s.staff_id)
           ) AS full_name
    FROM staff s
    LEFT JOIN users u ON u.id = s.user_id
    LEFT JOIN user_profiles up ON up.user_id = u.id
    WHERE s.staff_id = ? LIMIT 1
");
if (!$spec_stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to prepare specialist query']);
    exit;
}
$spec_stmt->bind_param("i", $new_staff_id);
$spec_stmt->execute();
$new_spec = $spec_stmt->get_result()->fetch_assoc();
$spec_stmt->close();

if (!$new_spec) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Selected specialist not found']);
    exit;
}
$new_specialist_name = (string)($new_spec['full_name'] ?? 'Staff #' . $new_staff_id);

// 4. Conflict Check for specialist at this time slot (only if changing to a different specialist)
if ($start_time !== '' && $end_time !== '' && $old_staff_id !== $new_staff_id) {
    $conflict_stmt = $conn->prepare("
        SELECT id FROM appointments
        WHERE staff_id = ? AND id != ? AND LOWER(COALESCE(status, '')) != 'cancelled'
          AND start_time < ? AND end_time > ?
        LIMIT 1
    ");
    if ($conflict_stmt) {
        $conflict_stmt->bind_param("iiss", $new_staff_id, $appointment_id, $end_time, $start_time);
        $conflict_stmt->execute();
        $conflict_res = $conflict_stmt->get_result()->fetch_assoc();
        $conflict_stmt->close();
        if ($conflict_res) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'The selected specialist (' . $new_specialist_name . ') already has another appointment in this time slot.']);
            exit;
        }
    }
}

// 5. Update Database in a transaction
$conn->begin_transaction();
try {
    // Update appointments
    $up_apt = $conn->prepare("UPDATE appointments SET department_id = ?, staff_id = ?, updated_at = NOW() WHERE id = ?");
    if ($up_apt) {
        $up_apt->bind_param("iii", $new_department_id, $new_staff_id, $appointment_id);
        $up_apt->execute();
        $up_apt->close();
    }

    $start_dt_ts = strtotime($start_time);
    $appt_date = $start_dt_ts ? date('Y-m-d', $start_dt_ts) : '';
    $appt_time = $start_dt_ts ? date('H:i:s', $start_dt_ts) : '';

    // Update registrations
    if ($registration_id > 0) {
        $up_reg = $conn->prepare("
            UPDATE registrations
            SET allotted_department_id = ?, allotted_staff_id = ?
            WHERE id = ?
        ");
        if ($up_reg) {
            $up_reg->bind_param("iii", $new_department_id, $new_staff_id, $registration_id);
            $up_reg->execute();
            $up_reg->close();
        }
    }

    // Update session_allocations
    $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa_tbl && $sa_tbl->num_rows > 0 && $registration_id > 0) {
        $up_sa = $conn->prepare("
            UPDATE session_allocations
            SET department_id = ?, staff_id = ?, updated_at = NOW()
            WHERE registration_id = ?
              AND (staff_id = ? OR scheduled_date = ?)
              AND LOWER(COALESCE(status, '')) != 'cancelled'
        ");
        if ($up_sa) {
            $up_sa->bind_param("iiiis", $new_department_id, $new_staff_id, $registration_id, $old_staff_id, $appt_date);
            $up_sa->execute();
            $up_sa->close();
        }
    }

    // Update appointment_requests
    $ar_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($ar_tbl && $ar_tbl->num_rows > 0 && $registration_id > 0) {
        $up_ar = $conn->prepare("
            UPDATE appointment_requests
            SET department_id = ?, assigned_staff_id = ?, assigned_at = NOW()
            WHERE registration_id = ?
              AND (assigned_staff_id = ? OR requested_date = ?)
              AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'rejected')
        ");
        if ($up_ar) {
            $up_ar->bind_param("iiiis", $new_department_id, $new_staff_id, $registration_id, $old_staff_id, $appt_date);
            $up_ar->execute();
            $up_ar->close();
        }
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to update details: ' . $e->getMessage()]);
    exit;
}

// 6. Trigger Notifications if staff changed
if ($registration_id > 0 && $appt_date !== '' && $appt_time !== '' && $old_staff_id !== $new_staff_id) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    if (function_exists('workspace_notify_allotted_to_specialist')) {
        workspace_notify_allotted_to_specialist($conn, $registration_id, $new_staff_id, $appt_date, $appt_time);
    }
}

$conn->close();

echo json_encode([
    'ok' => true,
    'message' => 'Appointment updated successfully (Department: ' . $new_department_name . ', Specialist: ' . $new_specialist_name . ').',
    'new_department_id' => $new_department_id,
    'new_department_name' => $new_department_name,
    'new_specialist_id' => $new_staff_id,
    'new_specialist_name' => $new_specialist_name,
]);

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
    echo json_encode(['ok' => false, 'message' => 'Only IT Support and Admins can change an appointment\'s department']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$appointment_id = (int)($_POST['appointment_id'] ?? 0);
$new_department_id = (int)($_POST['new_department_id'] ?? 0);

if ($appointment_id <= 0 || $new_department_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing appointment_id or new_department_id']);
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
    SELECT id, registration_id, staff_id, department_id AS old_department_id, start_time, end_time, status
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
    echo json_encode(['ok' => false, 'message' => 'Cannot change department for a cancelled appointment']);
    exit;
}

$staff_id = (int)($apt['staff_id'] ?? 0);
$old_department_id = (int)($apt['old_department_id'] ?? 0);
if ($old_department_id === $new_department_id) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Appointment is already under this department']);
    exit;
}

$registration_id = (int)($apt['registration_id'] ?? 0);
$start_time = (string)($apt['start_time'] ?? '');

// 2. Fetch the new department's name and verify the assigned specialist is actually mapped to it.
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

if ($staff_id > 0 && function_exists('dept_session_staff_is_mapped_to_department')
    && !dept_session_staff_is_mapped_to_department($conn, $staff_id, $new_department_id)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'The assigned specialist is not mapped to ' . $new_department_name . '. Change the specialist first, or pick a different department.']);
    exit;
}

// 3. Update the appointment and its related records in a transaction.
$conn->begin_transaction();
try {
    $up_apt = $conn->prepare("UPDATE appointments SET department_id = ?, updated_at = NOW() WHERE id = ?");
    if ($up_apt) {
        $up_apt->bind_param("ii", $new_department_id, $appointment_id);
        $up_apt->execute();
        $up_apt->close();
    }

    $start_dt_ts = strtotime($start_time);
    $appt_date = $start_dt_ts ? date('Y-m-d', $start_dt_ts) : '';
    $appt_time = $start_dt_ts ? date('H:i:s', $start_dt_ts) : '';

    // Update the registration's allotted department (only when it still matches the old one,
    // so we don't clobber a department that's since been changed by something else).
    if ($registration_id > 0) {
        $up_reg = $conn->prepare("
            UPDATE registrations
            SET allotted_department_id = ?
            WHERE id = ? AND (allotted_department_id = ? OR allotted_department_id IS NULL OR allotted_department_id = 0)
        ");
        if ($up_reg) {
            $up_reg->bind_param("iii", $new_department_id, $registration_id, $old_department_id);
            $up_reg->execute();
            $up_reg->close();
        }
    }

    // Update the matching session_allocations row (same registration + staff + date/time).
    $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa_tbl && $sa_tbl->num_rows > 0 && $registration_id > 0 && $appt_date !== '' && $appt_time !== '') {
        $up_sa = $conn->prepare("
            UPDATE session_allocations
            SET department_id = ?, updated_at = NOW()
            WHERE registration_id = ?
              AND staff_id = ?
              AND scheduled_date = ?
              AND TIME(scheduled_time) = ?
              AND LOWER(COALESCE(status, '')) != 'cancelled'
        ");
        if ($up_sa) {
            $up_sa->bind_param("iiiss", $new_department_id, $registration_id, $staff_id, $appt_date, $appt_time);
            $up_sa->execute();
            $up_sa->close();
        }
    }

    // Update appointment_requests, if it still points at the old department.
    $ar_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($ar_tbl && $ar_tbl->num_rows > 0 && $registration_id > 0) {
        $up_ar = $conn->prepare("
            UPDATE appointment_requests
            SET department_id = ?
            WHERE registration_id = ?
              AND department_id = ?
              AND assigned_staff_id = ?
              AND COALESCE(status,'') NOT IN ('cancelled','rejected')
        ");
        if ($up_ar) {
            $up_ar->bind_param("iiii", $new_department_id, $registration_id, $old_department_id, $staff_id);
            $up_ar->execute();
            $up_ar->close();
        }
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to update department: ' . $e->getMessage()]);
    exit;
}

$conn->close();

echo json_encode([
    'ok' => true,
    'message' => 'Department changed successfully to ' . $new_department_name,
    'new_department_id' => $new_department_id,
    'new_department_name' => $new_department_name,
]);

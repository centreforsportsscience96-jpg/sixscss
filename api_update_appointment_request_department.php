<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$effective = rbac_session_effective_role();
if (!rbac_user_is_admin_equivalent($effective) && !in_array($effective, ['Super Admin', 'IT Support', 'Director'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$request_id = (int)($_POST['request_id'] ?? 0);
$department_id = (int)($_POST['department_id'] ?? 0);
if ($request_id <= 0 || $department_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing request_id or department_id']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$dn = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
$dn->bind_param('i', $department_id);
$dn->execute();
$dept = $dn->get_result()->fetch_assoc();
$dn->close();
if (!$dept) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid department']);
    exit;
}
$department_name = trim((string)($dept['name'] ?? ''));

$rq = $conn->prepare('SELECT id, registration_id, assigned_staff_id, requested_date, slot_start_time FROM appointment_requests WHERE id = ? LIMIT 1');
$rq->bind_param('i', $request_id);
$rq->execute();
$request = $rq->get_result()->fetch_assoc();
$rq->close();
if (!$request) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Request not found']);
    exit;
}

$registration_id = (int)($request['registration_id'] ?? 0);
$staff_id = (int)($request['assigned_staff_id'] ?? 0);
$requested_date = (string)($request['requested_date'] ?? '');
$slot_start_time = (string)($request['slot_start_time'] ?? '');

if ($staff_id > 0 && !dept_session_staff_is_mapped_to_department($conn, $staff_id, $department_id)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Assigned specialist is not mapped to this department']);
    exit;
}

$conn->begin_transaction();
try {
    $up = $conn->prepare('UPDATE appointment_requests SET department_id = ? WHERE id = ?');
    $up->bind_param('ii', $department_id, $request_id);
    $up->execute();
    $up->close();

    if ($registration_id > 0 && $staff_id > 0) {
        $cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
        if (!$cr || $cr->num_rows === 0) {
            $conn->query('ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL');
        }
        $reg = $conn->prepare("UPDATE registrations SET allotted_department_id = ? WHERE id = ? AND allotted_staff_id = ?");
        if ($reg) {
            $reg->bind_param('iii', $department_id, $registration_id, $staff_id);
            $reg->execute();
            $reg->close();
        }
    }

    $saTbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($saTbl && $saTbl->num_rows > 0 && $registration_id > 0 && $staff_id > 0 && $requested_date !== '' && $slot_start_time !== '') {
        dept_session_ensure_session_allocations_department_column($conn);
        $sa = $conn->prepare("
            UPDATE session_allocations
            SET department_id = ?
            WHERE registration_id = ?
              AND staff_id = ?
              AND scheduled_date = ?
              AND TIME(scheduled_time) = TIME(?)
              AND LOWER(COALESCE(status, '')) != 'cancelled'
        ");
        if ($sa) {
            $sa->bind_param('iiiss', $department_id, $registration_id, $staff_id, $requested_date, $slot_start_time);
            $sa->execute();
            $sa->close();
        }
    }

    $apTbl = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($apTbl && $apTbl->num_rows > 0 && $registration_id > 0 && $staff_id > 0 && $requested_date !== '' && $slot_start_time !== '') {
        $ap = $conn->prepare("
            UPDATE appointments
            SET department_id = ?
            WHERE registration_id = ?
              AND staff_id = ?
              AND DATE(start_time) = ?
              AND TIME(start_time) = TIME(?)
              AND status != 'Cancelled'
        ");
        if ($ap) {
            $ap->bind_param('iiiss', $department_id, $registration_id, $staff_id, $requested_date, $slot_start_time);
            $ap->execute();
            $ap->close();
        }
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not update department']);
    exit;
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Department updated', 'department_name' => $department_name]);

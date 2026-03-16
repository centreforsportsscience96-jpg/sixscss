<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$appointment_id = (int)($_POST['id'] ?? $_POST['appointment_id'] ?? 0);
$start = trim($_POST['start'] ?? '');
$end = trim($_POST['end'] ?? '');
if ($appointment_id <= 0 || $start === '' || $end === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing id, start, or end']);
    exit;
}

$role = $_SESSION['role'] ?? '';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$can_edit = in_array($role, ['Super Admin', 'Admin', 'Frontdesk'], true);
if (!$can_edit && ($role === 'Specialist' || $role === 'Department Head')) {
    $conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    $hod = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
    $stmt = $conn->prepare("SELECT u.staff_id, u.department_id, u.is_hod FROM users u WHERE u.id = ? LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($u && $hod && !empty($u['is_hod'])) {
        $can_edit = true;
    }
    $conn->close();
}
if (!$can_edit) {
    echo json_encode(['ok' => false, 'message' => 'Only Admins and HODs can reschedule events']);
    exit;
}

$start_dt = date('Y-m-d H:i:s', strtotime($start));
$end_dt = date('Y-m-d H:i:s', strtotime($end));
if (!$start_dt || !$end_dt) {
    echo json_encode(['ok' => false, 'message' => 'Invalid start or end time']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$cur = $conn->prepare("SELECT id, resource_id FROM appointments WHERE id = ? AND status = 'Scheduled' LIMIT 1");
$cur->bind_param("i", $appointment_id);
$cur->execute();
$row = $cur->get_result()->fetch_assoc();
$cur->close();
if (!$row) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Appointment not found']);
    exit;
}

$resource_id = (int)($row['resource_id'] ?? 0);
if ($resource_id > 0) {
    $conflict = $conn->prepare("SELECT id FROM appointments WHERE resource_id = ? AND status = 'Scheduled' AND id != ? AND start_time < ? AND end_time > ?");
    $conflict->bind_param("iiss", $resource_id, $appointment_id, $end_dt, $start_dt);
    $conflict->execute();
    if ($conflict->get_result()->num_rows > 0) {
        $conflict->close();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Resource already booked for this time']);
        exit;
    }
    $conflict->close();
}

$upd = $conn->prepare("UPDATE appointments SET start_time = ?, end_time = ?, updated_at = NOW() WHERE id = ?");
$upd->bind_param("ssi", $start_dt, $end_dt, $appointment_id);
$done = $upd->execute();
$upd->close();
$conn->close();

echo json_encode($done ? ['ok' => true, 'message' => 'Rescheduled'] : ['ok' => false, 'message' => 'Update failed']);
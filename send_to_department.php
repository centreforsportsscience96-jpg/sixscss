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

$registration_id = (int)($_POST['registration_id'] ?? 0);
$department_name = trim($_POST['department'] ?? '');
$appointment_date = trim((string)($_POST['appointment_date'] ?? ''));
$appointment_time = trim((string)($_POST['appointment_time'] ?? ''));
if ($registration_id <= 0 || $department_name === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing registration_id or department']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");
}

$dept_map = ['S and C' => 'Strength & Conditioning'];
$department_name = $dept_map[$department_name] ?? $department_name;

$dept_id = null;
$stmt = $conn->prepare("SELECT id FROM departments WHERE name = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("s", $department_name);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) {
        $dept_id = (int)$res->fetch_assoc()['id'];
    }
    $stmt->close();
}

if ($dept_id === null) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Department not found']);
    exit;
}

if ($appointment_date !== '') {
    $ts = strtotime($appointment_date);
    if (!$ts || date('Y-m-d', $ts) !== $appointment_date) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Invalid appointment date']);
        exit;
    }
    $appointment_date = date('Y-m-d', $ts);
}
if ($appointment_time !== '' && preg_match('/^(\d{1,2}):(\d{2})/', $appointment_time, $m)) {
    $appointment_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
}

$upd = $conn->prepare("UPDATE registrations SET allotted_department_id = ?, allotted_staff_id = NULL, appointment_status = 'Allocated to Dept', appointment_date = ?, appointment_time = ? WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) != 'intern'");
if (!$upd) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}

$dateVal = ($appointment_date !== '') ? $appointment_date : null;
$timeVal = ($appointment_time !== '') ? $appointment_time : null;
$upd->bind_param("issi", $dept_id, $dateVal, $timeVal, $registration_id);
$ok = $upd->execute() && $upd->affected_rows > 0;
$upd->close();
if ($ok) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notify_dept_allocation($conn, $registration_id, $dept_id);
}
$conn->close();

if (!$ok) {
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}

echo json_encode(['ok' => true, 'message' => 'Department slot booked. HOD can now assign to a specialist.']);


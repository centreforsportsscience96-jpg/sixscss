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
if ($registration_id <= 0 || $department_name === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing registration_id or department']);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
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

$stmt = $conn->prepare("UPDATE registrations SET allotted_department_id = ?, allotted_staff_id = NULL, appointment_status = 'Allocated to Dept', appointment_date = NULL, appointment_time = NULL WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) != 'intern'");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
$stmt->bind_param("ii", $dept_id, $registration_id);
$done = $stmt->execute() && $stmt->affected_rows > 0;
$stmt->close();
if ($done) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notify_dept_allocation($conn, $registration_id, $dept_id);
}
$conn->close();

if (!$done) {
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}
echo json_encode(['ok' => true, 'message' => 'Allocated to department. HOD can now assign to a specialist.']);

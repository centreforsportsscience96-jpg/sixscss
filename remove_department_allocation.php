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

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($user_id <= 0 || $registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing required data']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$cr_hod = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
$cr_dept = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
if (!$cr_hod || $cr_hod->num_rows === 0 || !$cr_dept || $cr_dept->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'HOD settings are not configured']);
    exit;
}

$stmt_user = $conn->prepare("SELECT is_hod, department_id FROM users WHERE id = ? AND role = 'Specialist' LIMIT 1");
if (!$stmt_user) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not verify user']);
    exit;
}
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$user_row = $stmt_user->get_result()->fetch_assoc();
$stmt_user->close();

$is_hod = $user_row && !empty($user_row['is_hod']);
$hod_department_id = $user_row ? (int)($user_row['department_id'] ?? 0) : 0;
if (!$is_hod || $hod_department_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Only HOD can remove department allocations']);
    exit;
}

$cr_reg_dept = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
if (!$cr_reg_dept || $cr_reg_dept->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Department allocation is not configured']);
    exit;
}

$stmt_reg = $conn->prepare("
    SELECT id, allotted_department_id, allotted_staff_id
    FROM registrations
    WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) != 'intern'
    LIMIT 1
");
if (!$stmt_reg) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not verify registration']);
    exit;
}
$stmt_reg->bind_param("i", $registration_id);
$stmt_reg->execute();
$reg_row = $stmt_reg->get_result()->fetch_assoc();
$stmt_reg->close();

if (!$reg_row) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found']);
    exit;
}

$reg_dept_id = (int)($reg_row['allotted_department_id'] ?? 0);
$reg_staff_id = (int)($reg_row['allotted_staff_id'] ?? 0);
if ($reg_dept_id !== $hod_department_id) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'This patient is not allocated to your department']);
    exit;
}

if ($reg_staff_id > 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Patient is already assigned to a specialist']);
    exit;
}

$upd = $conn->prepare("
    UPDATE registrations
    SET allotted_department_id = NULL,
        appointment_status = NULL,
        appointment_date = NULL,
        appointment_time = NULL
    WHERE id = ?
      AND allotted_department_id = ?
      AND (allotted_staff_id IS NULL OR allotted_staff_id = 0)
");
if (!$upd) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not update allocation']);
    exit;
}
$upd->bind_param("ii", $registration_id, $hod_department_id);
$ok = $upd->execute() && $upd->affected_rows > 0;
$upd->close();
if ($ok) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_clear_dept_allocation_notifications($conn, $registration_id);
}
$conn->close();

if (!$ok) {
    echo json_encode(['ok' => false, 'message' => 'Could not remove allocation']);
    exit;
}

echo json_encode(['ok' => true, 'message' => 'Patient removed from department allocation']);


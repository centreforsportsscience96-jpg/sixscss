<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int) ($_POST['registration_id'] ?? 0);
$appointment_date = trim((string) ($_POST['appointment_date'] ?? ''));
$appointment_time = trim((string) ($_POST['appointment_time'] ?? ''));
if ($registration_id <= 0 || $appointment_date === '' || $appointment_time === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing registration_id, date, or time']);
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$hc_hod = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
$hc_dept = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
if (!$hc_hod || !$hc_dept || $hc_hod->num_rows === 0 || $hc_dept->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'HOD columns missing']);
    exit;
}

$stmt = $conn->prepare('SELECT is_hod, department_id FROM users WHERE id = ? AND role = ?');
$role = 'Specialist';
if ($stmt) {
    $stmt->bind_param('is', $user_id, $role);
    if ($stmt->execute()) {
        $hodVal = null;
        $deptVal = null;
        $stmt->bind_result($hodVal, $deptVal);
        $fetched = $stmt->fetch();
        $stmt->close();
        if (!$fetched || empty($hodVal)) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Only HOD can set a proposed session time']);
            exit;
        }
        $hod_dept_id = (int) $deptVal;
    } else {
        $stmt->close();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Database error']);
        exit;
    }
} else {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

if ($hod_dept_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'No department on your profile']);
    exit;
}

$ts = strtotime($appointment_date);
if (!$ts) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid date']);
    exit;
}
$appointment_date = date('Y-m-d', $ts);
if (preg_match('/^(\d{1,2}):(\d{2})/', $appointment_time, $m)) {
    $appointment_time = sprintf('%02d:%02d:00', (int) $m[1], (int) $m[2]);
}

$chk = $conn->prepare("SELECT id, allotted_department_id, allotted_staff_id FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) != 'intern' LIMIT 1");
if (!$chk) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$chk->bind_param('i', $registration_id);
if (!$chk->execute()) {
    $chk->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$rid = null;
$allocDept = null;
$allocStaff = null;
$chk->bind_result($rid, $allocDept, $allocStaff);
if (!$chk->fetch()) {
    $chk->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found']);
    exit;
}
$chk->close();

if ((int) $allocDept !== $hod_dept_id) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Patient is not allocated to your department']);
    exit;
}
if ((int) $allocStaff > 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Patient is already assigned to a specialist']);
    exit;
}

$upd = $conn->prepare('UPDATE registrations SET appointment_date = ?, appointment_time = ? WHERE id = ? AND allotted_department_id = ? AND (allotted_staff_id IS NULL OR allotted_staff_id = 0)');
if (!$upd) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$upd->bind_param('ssii', $appointment_date, $appointment_time, $registration_id, $hod_dept_id);
$ok = $upd->execute();
$upd->close();
$conn->close();

echo json_encode(['ok' => $ok, 'message' => $ok ? 'Session time saved' : 'Update failed']);

<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$activity_id = (int)($_POST['activity_id'] ?? 0);
if ($user_id <= 0 || $activity_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$staff_id = 0;
$department_id = 0;
$is_hod = false;
$uStmt = $conn->prepare("SELECT COALESCE(st.staff_id, 0) AS staff_id, COALESCE(u.department_id, 0) AS department_id, COALESCE(u.is_hod, 0) AS is_hod
                         FROM users u
                         LEFT JOIN staff st ON st.user_id = u.id
                         WHERE u.id = ?
                         LIMIT 1");
if ($uStmt) {
    $uStmt->bind_param('i', $user_id);
    $uStmt->execute();
    $row = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();
    if ($row) {
        $staff_id = (int)($row['staff_id'] ?? 0);
        $department_id = (int)($row['department_id'] ?? 0);
        $is_hod = (int)($row['is_hod'] ?? 0) === 1;
    }
}

$sel = $conn->prepare("SELECT id, user_id, COALESCE(staff_id, 0) AS staff_id, COALESCE(department_id, 0) AS department_id
                       FROM scheduler_activities
                       WHERE id = ?
                       LIMIT 1");
if (!$sel) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not load activity']);
    exit;
}
$sel->bind_param('i', $activity_id);
$sel->execute();
$activity = $sel->get_result()->fetch_assoc();
$sel->close();

if (!$activity) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Activity not found']);
    exit;
}

$can_delete = ((int)($activity['user_id'] ?? 0) === $user_id);
if (!$can_delete && $staff_id > 0 && (int)($activity['staff_id'] ?? 0) === $staff_id) {
    $can_delete = true;
}
if (!$can_delete && $is_hod && $department_id > 0 && (int)($activity['department_id'] ?? 0) === $department_id) {
    $can_delete = true;
}

if (!$can_delete) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'You do not have permission to remove this activity']);
    exit;
}

$del = $conn->prepare("DELETE FROM scheduler_activities WHERE id = ? LIMIT 1");
if (!$del) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not remove activity']);
    exit;
}
$del->bind_param('i', $activity_id);
$ok = $del->execute();
$del->close();
$conn->close();

if (!$ok) {
    echo json_encode(['ok' => false, 'message' => 'Could not remove activity']);
    exit;
}

echo json_encode(['ok' => true, 'message' => 'Activity removed.']);

<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || rbac_session_effective_role() !== 'IT Support') {
    echo json_encode(['ok' => false, 'error' => 'Unauthorized. Only IT Support can grant access.']);
    exit;
}

$user_id = (int)($_POST['user_id'] ?? 0);
$date = $_POST['date'] ?? '';

if ($user_id <= 0 || empty($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid parameters.']);
    exit;
}

require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
$conn = attendance_get_db_connection();
if (!$conn) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed.']);
    exit;
}

attendance_ensure_tables_exist($conn);
$approved_by = (int)$_SESSION['user_id'];

$stmt = $conn->prepare("INSERT INTO specialist_attendance_approvals (user_id, attendance_date, approved_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE approved_by = ?");
if ($stmt) {
    $stmt->bind_param("isii", $user_id, $date, $approved_by, $approved_by);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Attendance access successfully restored.']);
    } else {
        echo json_encode(['ok' => false, 'error' => 'Failed to save approval in database.']);
    }
    $stmt->close();
} else {
    echo json_encode(['ok' => false, 'error' => 'Database query preparation failed.']);
}
$conn->close();

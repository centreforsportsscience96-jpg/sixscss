<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';

header('Content-Type: application/json; charset=utf-8');

$allowed = ($_SESSION['role'] ?? '') === 'IT Support' || in_array(($_SESSION['role'] ?? ''), ['Super Admin', 'Director'], true);
if (!isset($_SESSION['is_logged_in']) || !$allowed) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$it_user_id = (int)($_SESSION['user_id'] ?? 0);
$request_id = (int)($_POST['request_id'] ?? 0);
$action = trim((string)($_POST['action'] ?? ''));

if ($request_id <= 0 || !in_array($action, ['approve', 'decline'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request.']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$result = report_edit_resolve($conn, $request_id, $action === 'approve', $it_user_id);
$conn->close();

echo json_encode($result);

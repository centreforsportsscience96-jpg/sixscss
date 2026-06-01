<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$hasItConsole = function_exists('rbac_session_has_it_console_access') && rbac_session_has_it_console_access();
$user_id = (int)($_SESSION['user_id'] ?? 0);
$application_id = (int)($_POST['application_id'] ?? 0);
$requested_at_raw = trim((string)($_POST['requested_at'] ?? ''));

if ($application_id <= 0 || $requested_at_raw === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing application or requested time']);
    exit;
}

require_once __DIR__ . '/includes/consultant_leave_helper.php';
$requested_at = consultant_leave_parse_requested_at($requested_at_raw);
if ($requested_at === null) {
    echo json_encode(['ok' => false, 'message' => 'Invalid date/time format']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');
consultant_leave_ensure_schema($conn);

$isCoordinator = consultant_leave_user_is_it_coordinator($conn, $user_id);
if (!$hasItConsole && !$isCoordinator) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
if (!$isCoordinator) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Only the IT leave coordinator can edit requested time.']);
    exit;
}

$chk = $conn->prepare(
    "SELECT c.id, u.role AS user_role, c.role AS app_role
     FROM consultant_leave_applications c
     INNER JOIN users u ON u.id = c.user_id
     WHERE c.id = ?
     LIMIT 1"
);
if (!$chk) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$chk->bind_param('i', $application_id);
$chk->execute();
$found = $chk->get_result()->fetch_assoc();
$chk->close();

if (!$found || !consultant_leave_application_is_it_support_scope($found)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Leave application not found']);
    exit;
}

$st = $conn->prepare('UPDATE consultant_leave_applications SET created_at = ? WHERE id = ? LIMIT 1');
if (!$st) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$st->bind_param('si', $requested_at, $application_id);
$ok = $st->execute();
$st->close();
$conn->close();

if (!$ok) {
    echo json_encode(['ok' => false, 'message' => 'Could not update requested time']);
    exit;
}

echo json_encode([
    'ok' => true,
    'message' => 'Requested time updated.',
    'created_at' => $requested_at,
]);

<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$context_type = trim((string)($_POST['context_type'] ?? ''));
$context_id = (int)($_POST['context_id'] ?? 0);
$subject = trim((string)($_POST['subject'] ?? ''));
$description = trim((string)($_POST['description'] ?? ''));

if ($context_type === '' || $context_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid report context.']);
    exit;
}
if ($subject === '' || mb_strlen($subject) > 255) {
    echo json_encode(['ok' => false, 'message' => 'Please enter a subject (max 255 characters).']);
    exit;
}
if ($description === '') {
    echo json_encode(['ok' => false, 'message' => 'Please enter a description.']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$result = report_edit_create_request($conn, $user_id, $context_type, $context_id, $subject, $description);
$conn->close();

echo json_encode($result);

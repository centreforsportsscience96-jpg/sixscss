<?php
/**
 * Send actual email to external addresses from IT/Super Admin Messages page.
 * Uses registrations@, info@, or reports@ per config.
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !$_SESSION['is_logged_in']) {
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}
if ($role !== 'IT Support' && $role !== 'Super Admin' && $role !== 'Director') {
    echo json_encode(['ok' => false, 'error' => 'Access denied. Only IT Support, Super Admin, or Director can send external email.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Invalid method']);
    exit;
}

$from_type = trim($_POST['from_type'] ?? '');
$to        = trim($_POST['to'] ?? '');
$subject   = trim($_POST['subject'] ?? '');
$body      = trim($_POST['body'] ?? '');

$allowed_from = ['registrations', 'info', 'reports'];
if (!in_array($from_type, $allowed_from, true)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid From address.']);
    exit;
}
if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid recipient email address.']);
    exit;
}
if ($subject === '') {
    echo json_encode(['ok' => false, 'error' => 'Subject is required.']);
    exit;
}
if ($body === '') {
    echo json_encode(['ok' => false, 'error' => 'Message body is required.']);
    exit;
}

require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
$body_html = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));

if (send_ilitmysport_mail($to, $subject, $body_html, $from_type, [])) {
    echo json_encode(['ok' => true, 'message' => 'Email sent successfully.']);
} else {
    echo json_encode(['ok' => false, 'error' => 'Failed to send email. Please try again or check server logs.']);
}

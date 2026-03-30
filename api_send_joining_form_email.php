<?php
/**
 * Send "Joining Form Success" confirmation email (manual resend from IT).
 * Uses from: registrations@ilitmysport.com
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !$_SESSION['is_logged_in']) {
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}
if ($role !== 'IT Support' && $role !== 'Super Admin' && $role !== 'Director') {
    echo json_encode(['ok' => false, 'error' => 'Access denied.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Invalid method']);
    exit;
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid submission ID']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}

$stmt = $conn->prepare("SELECT id, joining_date, full_name, email, position_job_title, department FROM joining_form_submissions WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
$stmt->close();
$conn->close();

if (!$row) {
    echo json_encode(['ok' => false, 'error' => 'Submission not found']);
    exit;
}

require_once __DIR__ . '/includes/send_ilitmysport_mail.php';

if (send_joining_form_submission_confirmation_email($row)) {
    echo json_encode(['ok' => true, 'message' => 'Confirmation email sent to ' . trim($row['email'] ?? '')]);
} else {
    echo json_encode(['ok' => false, 'error' => 'No valid email address for this submission, or send failed.']);
}

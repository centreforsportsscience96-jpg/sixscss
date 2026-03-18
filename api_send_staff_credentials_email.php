<?php
/**
 * Send "Account Successful Creation" / staff credentials email to a joining form submittee.
 * From: info@ilitmysport.com. Subject: Welcome to CSS! Your Staff Account Credentials ⚡
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !$_SESSION['is_logged_in']) {
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}
if ($role !== 'IT Support' && $role !== 'Super Admin') {
    echo json_encode(['ok' => false, 'error' => 'Access denied.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Invalid method']);
    exit;
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');
$employee_role = trim($_POST['role'] ?? 'Staff');

if ($id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid submission ID']);
    exit;
}
if ($username === '') {
    echo json_encode(['ok' => false, 'error' => 'Username is required']);
    exit;
}
if ($password === '') {
    echo json_encode(['ok' => false, 'error' => 'Password is required']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}

$stmt = $conn->prepare("SELECT id, full_name, email FROM joining_form_submissions WHERE id = ?");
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

$to_email = trim($row['email'] ?? '');
if ($to_email === '' || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'error' => 'No valid email address for this submission.']);
    exit;
}

$employee_name = trim($row['full_name'] ?? '') !== '' ? $row['full_name'] : 'Team Member';
$login_url = 'https://ilitmysport.com/login';

$subject = 'Welcome to CSS! Your Staff Account Credentials ⚡';

$body_html = '<p>Dear ' . htmlspecialchars($employee_name) . ',</p>'
    . '<p>Welcome to the Centre for Sports Science (CSS)! Your staff account has been successfully configured and is ready for use.</p>'
    . '<p>You have been granted access to the CSS Portal with the role of: <strong>' . htmlspecialchars($employee_role) . '</strong>.</p>'
    . '<p><strong>YOUR LOGIN CREDENTIALS:</strong></p>'
    . '<ul>'
    . '<li><strong>Username:</strong> ' . htmlspecialchars($username) . '</li>'
    . '<li><strong>Password:</strong> ' . htmlspecialchars($password) . '</li>'
    . '</ul>'
    . '<p><strong>ACCESS THE PORTAL:</strong> Please log in here: <a href="' . htmlspecialchars($login_url) . '">' . htmlspecialchars($login_url) . '</a></p>'
    . '<p>If you experience any issues logging in or do not see the correct modules for your department, please reach out to IT Support.</p>'
    . '<p>Best Regards,<br><strong>IT Department</strong><br>Centre for Sports Science</p>'
    . '<hr style="border:none;border-top:1px solid #ccc;margin:1.5em 0">'
    . '<p style="font-size:11px;color:#666">© 2026 Centre for Sports Science. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p>';

require_once __DIR__ . '/includes/send_ilitmysport_mail.php';

if (send_ilitmysport_mail($to_email, $subject, $body_html, 'info', [])) {
    echo json_encode(['ok' => true, 'message' => 'Credentials email sent to ' . $to_email]);
} else {
    echo json_encode(['ok' => false, 'error' => 'Failed to send email. Please try again or check server configuration.']);
}

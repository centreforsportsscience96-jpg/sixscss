<?php
/**
 * Send "Joining Form Success" confirmation email to a person who submitted the joining form.
 * Called from IT Control Joining Form page. Uses from: registrations@ilitmysport.com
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

$to_email = trim($row['email'] ?? '');
if ($to_email === '' || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'error' => 'No valid email address for this submission.']);
    exit;
}

$employee_name = trim($row['full_name'] ?? '') !== '' ? $row['full_name'] : 'Team Member';
$position = trim($row['position_job_title'] ?? '') !== '' ? $row['position_job_title'] : '—';
$department = trim($row['department'] ?? '') !== '' ? $row['department'] : '—';
$joining_date = $row['joining_date'] ?? '';
if ($joining_date !== '' && $joining_date !== null && $joining_date !== '0000-00-00') {
    $ts = strtotime($joining_date);
    $joining_date_display = $ts ? date('F j, Y', $ts) : $joining_date;
} else {
    $joining_date_display = '—';
}

$subject = 'Welcome to CSS! Joining Form Received 🎉';

$body_plain = "Dear {$employee_name},\n\n"
    . "Welcome to the Team! We have successfully received your Joining Information Form. Thank you for completing your onboarding paperwork promptly.\n\n"
    . "YOUR ROLE SUMMARY:\n"
    . "Position: {$position}\n"
    . "Department: {$department}\n"
    . "Joining Date: {$joining_date_display}\n\n"
    . "WHAT HAPPENS NEXT? Our IT Team is currently reviewing your submitted details.\n"
    . "If everything is in order, you will receive further instructions regarding your username and password to access your respective dashboards.\n\n"
    . "We are thrilled to have you join the CSS family and look forward to working with you!\n\n"
    . "Best Regards,\n"
    . "IT Department\n"
    . "Centre for Sports Science\n"
    . "________________________________________\n"
    . "© 2026 Centre for Sports Science. All rights reserved.\n"
    . "Gate No 8, Sree Kanteerava Stadium, Bengaluru.\n"
    . "This is an automated confirmation. Please do not reply directly to this email.";

$body_html = '<p>Dear ' . htmlspecialchars($employee_name) . ',</p>'
    . '<p>Welcome to the Team! We have successfully received your Joining Information Form. Thank you for completing your onboarding paperwork promptly.</p>'
    . '<p><strong>YOUR ROLE SUMMARY:</strong></p>'
    . '<ul>'
    . '<li><strong>Position:</strong> ' . htmlspecialchars($position) . '</li>'
    . '<li><strong>Department:</strong> ' . htmlspecialchars($department) . '</li>'
    . '<li><strong>Joining Date:</strong> ' . htmlspecialchars($joining_date_display) . '</li>'
    . '</ul>'
    . '<p><strong>WHAT HAPPENS NEXT?</strong> Our IT Team is currently reviewing your submitted details.<br>'
    . 'If everything is in order, you will receive further instructions regarding your username and password to access your respective dashboards.</p>'
    . '<p>We are thrilled to have you join the CSS family and look forward to working with you!</p>'
    . '<p>Best Regards,<br><strong>IT Department</strong><br>Centre for Sports Science</p>'
    . '<hr style="border:none;border-top:1px solid #ccc;margin:1.5em 0">'
    . '<p style="font-size:11px;color:#666">© 2026 Centre for Sports Science. All rights reserved.<br>Gate No 8, Sree Kanteerava Stadium, Bengaluru.<br>This is an automated confirmation. Please do not reply directly to this email.</p>';

require_once __DIR__ . '/includes/send_ilitmysport_mail.php';

if (send_ilitmysport_mail($to_email, $subject, $body_html, 'registrations', [])) {
    echo json_encode(['ok' => true, 'message' => 'Confirmation email sent to ' . $to_email]);
} else {
    echo json_encode(['ok' => false, 'error' => 'Failed to send email. Please try again or check server configuration.']);
}

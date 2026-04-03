<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

function cert_send_err($msg)
{
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

if (!isset($_SESSION['is_logged_in']))
    cert_send_err('Not logged in');
$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$ok_role = ($role === 'Super Admin');
if (!$ok_role && $user_id > 0) {
    $c = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$c->connect_error) {
        $p = $c->query("SELECT 1 FROM user_permissions up INNER JOIN permissions perm ON perm.id = up.permission_id WHERE up.user_id = $user_id AND perm.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0)
            $ok_role = true;
        $c->close();
    }
}
if (!$ok_role)
    cert_send_err('Permission denied');

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
    cert_send_err('Invalid method');

$reg_id = (int)($_POST['registration_id'] ?? 0);
if ($reg_id <= 0)
    cert_send_err('Invalid registration');

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error)
    cert_send_err('Database error');

$stmt = $conn->prepare("SELECT id, full_name, email, reg_date, batch_code FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' LIMIT 1");
$stmt->bind_param("i", $reg_id);
$stmt->execute();
$res = $stmt->get_result();
$intern = $res ? $res->fetch_assoc() : null;
$stmt->close();
if (!$intern) {
    $conn->close();
    cert_send_err('Intern not found');
}

require_once __DIR__ . '/includes/internship_holidays_helper.php';
$cert_start = get_intern_certificate_period_start_date($intern['reg_date'] ?? date('Y-m-d'));
$progress = get_intern_progress_excluding_sundays_only($cert_start);
if ($progress['days_elapsed'] < $progress['total_days']) {
    $conn->close();
    cert_send_err('Certificate can only be sent after ' . $progress['total_days'] . ' working days (excluding Sundays).');
}

$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}
$cr_at = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued_at'");
if (!$cr_at || $cr_at->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued_at DATETIME NULL DEFAULT NULL");
}
$chk = $conn->prepare("SELECT certificate_issued FROM registrations WHERE id = ?");
$chk->bind_param("i", $reg_id);
$chk->execute();
$row = $chk->get_result()->fetch_assoc();
$chk->close();
if ($row && !empty($row['certificate_issued'])) {
    $conn->close();
    cert_send_err('Certificate was already sent for this intern.');
}

require_once __DIR__ . '/includes/internship_certificate_data.php';
require_once __DIR__ . '/includes/internship_certificate_render.php';

$defaults = internship_cert_defaults($conn, $intern);
$saved = internship_cert_load_saved($conn, $reg_id);
$data = internship_cert_merge($defaults, $saved);

// Override from POST (current form values when sending)
if (isset($_POST['full_name']))
    $data['full_name'] = trim($_POST['full_name']) ?: $data['full_name'];
if (isset($_POST['date_from']))
    $data['date_from'] = trim($_POST['date_from']) ?: $data['date_from'];
if (isset($_POST['date_to']))
    $data['date_to'] = trim($_POST['date_to']) ?: $data['date_to'];
if (isset($_POST['issued_on']))
    $data['issued_on'] = trim($_POST['issued_on']) ?: $data['issued_on'];
if (isset($_POST['coordinator_name']))
    $data['coordinator_name'] = trim($_POST['coordinator_name']) ?: $data['coordinator_name'];
if (isset($_POST['director_name']))
    $data['director_name'] = trim($_POST['director_name']) ?: $data['director_name'];
$data['m_pre'] = isset($_POST['m_pre']) && $_POST['m_pre'] !== '' && $_POST['m_pre'] !== '0';
$data['m_w1'] = isset($_POST['m_w1']) && $_POST['m_w1'] !== '' && $_POST['m_w1'] !== '0';
$data['m_w2'] = isset($_POST['m_w2']) && $_POST['m_w2'] !== '' && $_POST['m_w2'] !== '0';
$data['m_w3'] = isset($_POST['m_w3']) && $_POST['m_w3'] !== '' && $_POST['m_w3'] !== '0';
$data['m_w4'] = isset($_POST['m_w4']) && $_POST['m_w4'] !== '' && $_POST['m_w4'] !== '0';
$data['m_final'] = isset($_POST['m_final']) && $_POST['m_final'] !== '' && $_POST['m_final'] !== '0';

require_once __DIR__ . '/includes/internship_certificate_settings.php';
$allowed_programs = internship_cert_get_program_options($conn);
$cert_text_defaults = internship_cert_get_text_defaults($conn);
$pt = trim($_POST['program_title'] ?? '');
if ($pt === '' || !in_array($pt, $allowed_programs, true)) {
    $pt = $allowed_programs[0] ?? ($data['program_title'] ?? 'Internship Program');
}
$data['program_title'] = $pt;
$data = array_merge($cert_text_defaults, $data);

if (!internship_cert_upsert_saved($conn, $reg_id, $data)) {
    error_log('internship_cert_upsert_saved failed for registration_id ' . $reg_id);
}

$body_html = internship_cert_render_email_html($data);
$subject = 'Your Internship Completion Certificate – Sports Science Engine';

$to_email = trim($intern['email'] ?? '');
$conn->close();

require_once __DIR__ . '/includes/internship_certificate_pdf.php';
require_once __DIR__ . '/includes/send_ilitmysport_mail.php';

$pdf_path = internship_cert_generate_pdf_temp_file($data);
$pdf_attach_name = 'Internship-Certificate-' . preg_replace('/[^A-Za-z0-9]+/', '-', trim($data['full_name'] ?? 'certificate'));
$pdf_attach_name = trim($pdf_attach_name, '-') ?: 'Internship-Certificate';
$pdf_attach_name .= '.pdf';

$mail_opts = [];
if ($pdf_path !== null && is_file($pdf_path)) {
    $mail_opts['attachment_path'] = $pdf_path;
    $mail_opts['attachment_name'] = $pdf_attach_name;
} else {
    error_log('Internship certificate PDF attachment skipped (install Dompdf: composer install in app root).');
}

$sent = ($to_email !== '' && filter_var($to_email, FILTER_VALIDATE_EMAIL))
    && send_ilitmysport_mail($to_email, $subject, $body_html, 'registrations', $mail_opts);

if ($pdf_path !== null && is_file($pdf_path)) {
    @unlink($pdf_path);
}

if (!$sent) {
    echo json_encode(['ok' => false, 'error' => 'Could not send email. Check the intern has a valid email address.']);
    exit;
}

$conn2 = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn2->connect_error) {
    $upd = $conn2->prepare("UPDATE registrations SET certificate_issued = 1, certificate_issued_at = NOW() WHERE id = ?");
    $upd->bind_param("i", $reg_id);
    $upd->execute();
    $upd->close();
    $conn2->close();
}
echo json_encode(['ok' => true, 'message' => 'Internship certificate emailed to ' . htmlspecialchars($to_email) . '.']);

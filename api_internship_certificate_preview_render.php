<?php
/**
 * POST: same fields as save — returns certificate HTML for live iframe preview (unsaved edits).
 */
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    http_response_code(403);
    echo '<p>Not logged in</p>';
    exit;
}
$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$ok_role = ($role === 'Super Admin');
if (!$ok_role && $user_id > 0) {
    $c = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$c->connect_error) {
        $p = $c->query("SELECT 1 FROM user_permissions up INNER JOIN permissions perm ON perm.id = up.permission_id WHERE up.user_id = $user_id AND perm.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) {
            $ok_role = true;
        }
        $c->close();
    }
}
if (!$ok_role) {
    http_response_code(403);
    echo '<p>Permission denied</p>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$reg_id = (int)($_POST['registration_id'] ?? 0);
if ($reg_id <= 0) {
    http_response_code(400);
    echo '<p>Invalid registration</p>';
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    http_response_code(500);
    echo '<p>Database error</p>';
    exit;
}
$chk = $conn->prepare("SELECT 1 FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' LIMIT 1");
$chk->bind_param("i", $reg_id);
$chk->execute();
if (!$chk->get_result()->fetch_row()) {
    $chk->close();
    $conn->close();
    http_response_code(404);
    echo '<p>Intern not found</p>';
    exit;
}
$chk->close();

require_once __DIR__ . '/includes/internship_certificate_settings.php';
$allowed_programs = internship_cert_get_program_options($conn);
$cert_text_defaults = internship_cert_get_text_defaults($conn);
$program_title = trim($_POST['program_title'] ?? '');
if ($program_title === '' || !in_array($program_title, $allowed_programs, true)) {
    $program_title = $allowed_programs[0] ?? 'Internship Program';
}
$conn->close();

$d = [
    'full_name' => trim($_POST['full_name'] ?? ''),
    'date_from' => trim($_POST['date_from'] ?? ''),
    'date_to' => trim($_POST['date_to'] ?? ''),
    'issued_on' => trim($_POST['issued_on'] ?? ''),
    'coordinator_name' => trim($_POST['coordinator_name'] ?? ''),
    'director_name' => trim($_POST['director_name'] ?? ''),
    'program_title' => $program_title,
    'm_pre' => !empty($_POST['m_pre']),
    'm_w1' => !empty($_POST['m_w1']),
    'm_w2' => !empty($_POST['m_w2']),
    'm_w3' => !empty($_POST['m_w3']),
    'm_w4' => !empty($_POST['m_w4']),
    'm_final' => !empty($_POST['m_final']),
];
$d = array_merge($cert_text_defaults, $d);

require_once __DIR__ . '/includes/internship_certificate_render.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
echo internship_cert_render_preview_html($d);

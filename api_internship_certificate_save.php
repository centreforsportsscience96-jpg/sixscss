<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

function cert_json_err($msg) {
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

if (!isset($_SESSION['is_logged_in'])) cert_json_err('Not logged in');
$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$ok_role = ($role === 'Super Admin');
if (!$ok_role && $user_id > 0) {
    $c = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$c->connect_error) {
        $p = $c->query("SELECT 1 FROM user_permissions up INNER JOIN permissions perm ON perm.id = up.permission_id WHERE up.user_id = $user_id AND perm.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) $ok_role = true;
        $c->close();
    }
}
if (!$ok_role) cert_json_err('Permission denied');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') cert_json_err('Invalid method');

$reg_id = (int)($_POST['registration_id'] ?? 0);
if ($reg_id <= 0) cert_json_err('Invalid registration');

$full_name = trim($_POST['full_name'] ?? '');
$date_from = trim($_POST['date_from'] ?? '');
$date_to = trim($_POST['date_to'] ?? '');
$issued_on = trim($_POST['issued_on'] ?? '');
$coordinator_name = trim($_POST['coordinator_name'] ?? '');
$director_name = trim($_POST['director_name'] ?? '');
$m_pre = !empty($_POST['m_pre']) ? 1 : 0;
$m_w1 = !empty($_POST['m_w1']) ? 1 : 0;
$m_w2 = !empty($_POST['m_w2']) ? 1 : 0;
$m_w3 = !empty($_POST['m_w3']) ? 1 : 0;
$m_w4 = !empty($_POST['m_w4']) ? 1 : 0;
$m_final = !empty($_POST['m_final']) ? 1 : 0;

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) cert_json_err('Database error');

require_once __DIR__ . '/includes/internship_certificate_data.php';
require_once __DIR__ . '/includes/internship_certificate_settings.php';
internship_cert_ensure_table($conn);

$allowed_programs = internship_cert_get_program_options($conn);
$program_title = trim($_POST['program_title'] ?? '');
if ($program_title === '' || !in_array($program_title, $allowed_programs, true)) {
    $program_title = $allowed_programs[0] ?? 'Internship Program';
}

$stmt = $conn->prepare("INSERT INTO internship_certificate_saved (registration_id, full_name, date_from, date_to, issued_on, coordinator_name, director_name, program_title, m_pre, m_w1, m_w2, m_w3, m_w4, m_final) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ON DUPLICATE KEY UPDATE full_name=VALUES(full_name), date_from=VALUES(date_from), date_to=VALUES(date_to), issued_on=VALUES(issued_on), coordinator_name=VALUES(coordinator_name), director_name=VALUES(director_name), program_title=VALUES(program_title), m_pre=VALUES(m_pre), m_w1=VALUES(m_w1), m_w2=VALUES(m_w2), m_w3=VALUES(m_w3), m_w4=VALUES(m_w4), m_final=VALUES(m_final)");
$stmt->bind_param("issssssiiiiii", $reg_id, $full_name, $date_from, $date_to, $issued_on, $coordinator_name, $director_name, $program_title, $m_pre, $m_w1, $m_w2, $m_w3, $m_w4, $m_final);
if (!$stmt->execute()) {
    $stmt->close();
    $conn->close();
    cert_json_err('Save failed');
}
$stmt->close();
$conn->close();
echo json_encode(['ok' => true, 'message' => 'Certificate details saved.']);

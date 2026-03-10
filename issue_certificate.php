<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function json_response($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in'])) {
    json_response(['ok' => false, 'message' => 'Not logged in']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $conn_p = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_p->connect_error) {
        $p = $conn_p->query("SELECT 1 FROM user_permissions up INNER JOIN permissions perm ON perm.id = up.permission_id WHERE up.user_id = " . $user_id . " AND perm.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) $has_coordinator_permission = true;
        $conn_p->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission) {
    json_response(['ok' => false, 'message' => 'Permission denied']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'message' => 'Invalid method']);
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    json_response(['ok' => false, 'message' => 'Invalid registration ID']);
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    json_response(['ok' => false, 'message' => 'Database error']);
}

$stmt = $conn->prepare("SELECT id, full_name, email, college, reg_date, batch_number FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' LIMIT 1");
$stmt->bind_param("i", $registration_id);
$stmt->execute();
$res = $stmt->get_result();
$intern = $res ? $res->fetch_assoc() : null;
$stmt->close();
if (!$intern) {
    $conn->close();
    json_response(['ok' => false, 'message' => 'Intern record not found']);
}

require_once __DIR__ . '/includes/internship_holidays_helper.php';
$batch_holiday_info = get_batch_holiday_info($conn);
$batch_num = isset($intern['batch_number']) ? (int)$intern['batch_number'] : 0;
$binfo = $batch_holiday_info[$batch_num] ?? null;
if ($binfo) {
    $total_working_days = $binfo['total_working_days'];
    $working_days_elapsed = get_working_days_elapsed($intern['reg_date'], $binfo['period_end'], $binfo['holiday_dates']);
} else {
    $total_working_days = 24;
    $days_since = (int)((strtotime('today') - strtotime($intern['reg_date'])) / 86400);
    $working_days_elapsed = min(max(0, $days_since), 23);
}
if ($working_days_elapsed < $total_working_days) {
    $conn->close();
    json_response(['ok' => false, 'message' => 'Certificate can be issued only after ' . $total_working_days . ' working days (currently ' . $working_days_elapsed . ').']);
}

$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}
$check = $conn->prepare("SELECT certificate_issued FROM registrations WHERE id = ? LIMIT 1");
$check->bind_param("i", $registration_id);
$check->execute();
$crr = $check->get_result();
$row = $crr ? $crr->fetch_assoc() : null;
$check->close();
if ($row && !empty($row['certificate_issued'])) {
    $conn->close();
    json_response(['ok' => false, 'message' => 'Certificate already issued for this intern']);
}

$upd = $conn->prepare("UPDATE registrations SET certificate_issued = 1 WHERE id = ?");
$upd->bind_param("i", $registration_id);
if (!$upd->execute()) {
    $conn->close();
    json_response(['ok' => false, 'message' => 'Failed to update record']);
}
$upd->close();
$conn->close();

require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
$to_email = trim($intern['email']);
$full_name = $intern['full_name'] ?? 'Intern';
$college = $intern['college'] ?? '';
$body = build_internship_certificate_email_body($full_name, $college);
$subject = 'Congratulations! Your Internship Completion Certificate – Centre for Sports Science';
$sent = false;
if ($to_email !== '' && filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
    $sent = send_ilitmysport_mail($to_email, $subject, $body, 'registrations');
}
json_response(['ok' => true, 'message' => $sent ? 'Certificate issued and email sent.' : 'Certificate marked as issued. Email could not be sent (invalid or missing email).']);

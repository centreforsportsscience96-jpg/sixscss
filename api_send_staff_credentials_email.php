<?php
/**
 * Onboard a joining-form candidate: create/update users row, then send credentials from info@.
 * Login uses admin_login.php — role + username must match login.html tiles (Admin/Frontdesk posts as "Admin").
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
$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');
$employee_role = trim($_POST['role'] ?? 'Staff');

$allowed_display_roles = ['Staff', 'IT Support', 'Admin', 'Specialist', 'Frontdesk', 'Department Head', 'Athlete', 'Visitor', 'Coach'];
if (!in_array($employee_role, $allowed_display_roles, true)) {
    $employee_role = 'Staff';
}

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

/**
 * Map IT-facing labels to the exact `users.role` value used by admin_login.php + login.html.
 */
function joining_form_role_to_db_role($display) {
    $map = [
        'Staff' => 'Admin',
        'Frontdesk' => 'Admin',
        'Department Head' => 'Admin',
        'Admin' => 'Admin',
        'IT Support' => 'IT Support',
        'Specialist' => 'Specialist',
        'Athlete' => 'Athlete',
        'Visitor' => 'Visitor',
        'Coach' => 'Admin',
    ];
    return $map[$display] ?? 'Admin';
}

/**
 * Short instructions for which tile to use on login.html.
 */
function joining_form_login_tile_instructions($db_role) {
    if ($db_role === 'Admin') {
        return 'On the login page, tap <strong>Admin/Frontdesk</strong> (Management Dashboard), then sign in with the username and password below.';
    }
    if ($db_role === 'IT Support') {
        return 'On the login page, tap <strong>IT Support</strong>, then sign in with the username and password below.';
    }
    if ($db_role === 'Specialist') {
        return 'On the login page, tap <strong>Specialist</strong>, then sign in with the username and password below.';
    }
    if ($db_role === 'Athlete') {
        return 'On the login page, tap <strong>Athlete</strong>, then sign in with the username and password below.';
    }
    if ($db_role === 'Visitor') {
        return 'On the login page, tap <strong>Visitor</strong>, then sign in with the username and password below.';
    }
    return 'Open the login page and select the account type that matches your role, then sign in with the credentials below.';
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}

$fn = $conn->query("SHOW COLUMNS FROM users LIKE 'full_name'");
if (!$fn || $fn->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN full_name VARCHAR(120) NULL DEFAULT NULL");
}
$su = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
if (!$su || $su->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN suspended TINYINT(1) NOT NULL DEFAULT 0");
}

$stmt = $conn->prepare("SELECT id, full_name, email FROM joining_form_submissions WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
$stmt->close();

if (!$row) {
    $conn->close();
    echo json_encode(['ok' => false, 'error' => 'Submission not found']);
    exit;
}

$to_email = trim($row['email'] ?? '');
if ($to_email === '' || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
    $conn->close();
    echo json_encode(['ok' => false, 'error' => 'No valid email address for this submission.']);
    exit;
}

$db_role = joining_form_role_to_db_role($employee_role);
$hash = password_hash($password, PASSWORD_DEFAULT);
$full_name = trim($row['full_name'] ?? '');
if (strlen($full_name) > 120) {
    $full_name = substr($full_name, 0, 120);
}

$sel = $conn->prepare("SELECT id FROM users WHERE username = ? AND role = ? LIMIT 1");
if (!$sel) {
    $conn->close();
    echo json_encode(['ok' => false, 'error' => 'Database error.']);
    exit;
}
$sel->bind_param("ss", $username, $db_role);
$sel->execute();
$existing = $sel->get_result()->fetch_assoc();
$sel->close();

if ($existing) {
    $uid = (int)$existing['id'];
    $upd = $conn->prepare("UPDATE users SET password_hash = ?, full_name = ?, suspended = 0 WHERE id = ?");
    if (!$upd) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not update user account.']);
        exit;
    }
    $upd->bind_param("ssi", $hash, $full_name, $uid);
    if (!$upd->execute()) {
        $upd->close();
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not save login credentials.']);
        exit;
    }
    $upd->close();
} else {
    $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, full_name) VALUES (?, ?, ?, ?)");
    if (!$ins) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not prepare user account.']);
        exit;
    }
    $ins->bind_param("ssss", $username, $hash, $db_role, $full_name);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not create user account. The username may already be in use for another role.']);
        exit;
    }
    $ins->close();
}

$cr = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'onboarded_at'");
if ($cr && $cr->num_rows > 0) {
    $up = $conn->prepare("UPDATE joining_form_submissions SET onboarded_at = NOW() WHERE id = ?");
    if ($up) {
        $up->bind_param("i", $id);
        $up->execute();
        $up->close();
    }
}

$employee_name = $full_name !== '' ? $full_name : 'Team Member';
$login_url = 'https://ilitmysport.com/login.html';
$login_hint = joining_form_login_tile_instructions($db_role);

$subject = 'Welcome to CSS! Your Staff Account Credentials ⚡';

$body_html = '<p>Dear ' . htmlspecialchars($employee_name) . ',</p>'
    . '<p>Welcome to the Sports Science Engine (CSS)! Your account has been created in our system and is ready to use.</p>'
    . '<p>Your assignment: <strong>' . htmlspecialchars($employee_role) . '</strong>.</p>'
    . '<p><strong>HOW TO LOG IN</strong></p>'
    . '<p>' . $login_hint . '</p>'
    . '<p><strong>YOUR LOGIN CREDENTIALS:</strong></p>'
    . '<ul>'
    . '<li><strong>Username:</strong> ' . htmlspecialchars($username) . '</li>'
    . '<li><strong>Password:</strong> ' . htmlspecialchars($password) . '</li>'
    . '</ul>'
    . '<p><strong>Login page:</strong> <a href="' . htmlspecialchars($login_url) . '">' . htmlspecialchars($login_url) . '</a></p>'
    . '<p>If you experience any issues logging in or do not see the correct modules for your department, please reach out to IT Support.</p>'
    . '<p>Best Regards,<br><strong>IT Department</strong><br>Sports Science Engine</p>'
    . '<hr style="border:none;border-top:1px solid #ccc;margin:1.5em 0">'
    . '<p style="font-size:11px;color:#666">© ' . date('Y') . ' Sports Science Engine. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p>';

require_once __DIR__ . '/includes/send_ilitmysport_mail.php';

if (send_ilitmysport_mail($to_email, $subject, $body_html, 'info', [])) {
    $conn->close();
    echo json_encode(['ok' => true, 'message' => 'Account created and credentials email sent to ' . $to_email]);
} else {
    $conn->close();
    echo json_encode([
        'ok' => true,
        'warning' => true,
        'message' => 'Account was created, but the email could not be sent. Please share credentials manually or check mail settings.',
    ]);
}

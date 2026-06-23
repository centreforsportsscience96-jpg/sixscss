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
        'Department Head' => 'Specialist',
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
$hd = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
if (!$hd || $hd->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN is_hod INT NOT NULL DEFAULT 0");
}
$dp = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
if (!$dp || $dp->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN department_id INT NULL DEFAULT NULL");
}

$stmt = $conn->prepare("SELECT id, full_name, email, department FROM joining_form_submissions WHERE id = ?");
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
$is_hod = ($employee_role === 'Department Head') ? 1 : 0;
$hash = password_hash($password, PASSWORD_DEFAULT);
$full_name = trim($row['full_name'] ?? '');
if (strlen($full_name) > 120) {
    $full_name = substr($full_name, 0, 120);
}
$department_str = trim($row['department'] ?? '');

$department_id = null;
if (($db_role === 'Specialist') && $department_str !== '') {
    $dept_stmt = $conn->prepare("SELECT id FROM departments WHERE LOWER(TRIM(name)) = LOWER(?) LIMIT 1");
    if ($dept_stmt) {
        $dept_stmt->bind_param("s", $department_str);
        $dept_stmt->execute();
        $dept_res = $dept_stmt->get_result();
        if ($dept_res && $dept_res->num_rows > 0) {
            $department_id = (int)$dept_res->fetch_assoc()['id'];
        }
        $dept_stmt->close();
    }

    if ($department_id === null) {
        $normalized_dept_name = ucwords(strtolower($department_str));
        $dept_stmt = $conn->prepare("SELECT id FROM departments WHERE name = ? LIMIT 1");
        if ($dept_stmt) {
            $dept_stmt->bind_param("s", $normalized_dept_name);
            $dept_stmt->execute();
            $dept_res = $dept_stmt->get_result();
            if ($dept_res && $dept_res->num_rows > 0) {
                $department_id = (int)$dept_res->fetch_assoc()['id'];
            }
            $dept_stmt->close();
        }

        if ($department_id === null) {
            $ins_dept = $conn->prepare("INSERT INTO departments (name) VALUES (?)");
            if ($ins_dept) {
                $ins_dept->bind_param("s", $normalized_dept_name);
                if ($ins_dept->execute()) {
                    $department_id = (int)$conn->insert_id;
                }
                $ins_dept->close();
            }
        }
    }
}

if ($db_role === 'IT Support') {
    $dept_stmt = $conn->prepare("SELECT id FROM departments WHERE name = 'IT Support' LIMIT 1");
    if ($dept_stmt) {
        $dept_stmt->execute();
        $dept_res = $dept_stmt->get_result();
        if ($dept_res && $dept_res->num_rows > 0) {
            $department_id = (int)$dept_res->fetch_assoc()['id'];
        }
        $dept_stmt->close();
    }
    if ($department_id === null) {
        $ins_dept = $conn->prepare("INSERT INTO departments (name) VALUES ('IT Support')");
        if ($ins_dept) {
            $ins_dept->execute();
            $department_id = (int)$conn->insert_id;
            $ins_dept->close();
        }
    }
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

$uid = null;
if ($existing) {
    $uid = (int)$existing['id'];
    $upd = $conn->prepare("UPDATE users SET password_hash = ?, full_name = ?, department_id = ?, is_hod = ?, suspended = 0 WHERE id = ?");
    if (!$upd) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not update user account.']);
        exit;
    }
    $upd->bind_param("ssiii", $hash, $full_name, $department_id, $is_hod, $uid);
    if (!$upd->execute()) {
        $upd->close();
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not save login credentials.']);
        exit;
    }
    $upd->close();
} else {
    $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, full_name, department_id, is_hod) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$ins) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not prepare user account.']);
        exit;
    }
    $ins->bind_param("ssssii", $username, $hash, $db_role, $full_name, $department_id, $is_hod);
    if (!$ins->execute()) {
        $ins->close();
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Could not create user account. The username may already be in use for another role.']);
        exit;
    }
    $uid = (int)$conn->insert_id;
    $ins->close();
}

if ($db_role === 'Specialist' && $department_id !== null) {
    $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
        $chk_map = $conn->prepare("SELECT id FROM user_department_mapping WHERE user_id = ? AND department_id = ?");
        if ($chk_map) {
            $chk_map->bind_param("ii", $uid, $department_id);
            $chk_map->execute();
            $res_map = $chk_map->get_result();
            if ($res_map && $res_map->num_rows > 0) {
                $upd_map = $conn->prepare("UPDATE user_department_mapping SET is_hod = ?, is_primary = 1 WHERE user_id = ? AND department_id = ?");
                if ($upd_map) {
                    $upd_map->bind_param("iii", $is_hod, $uid, $department_id);
                    $upd_map->execute();
                    $upd_map->close();
                }
            } else {
                $ins_map = $conn->prepare("INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod) VALUES (?, ?, 1, ?)");
                if ($ins_map) {
                    $ins_map->bind_param("iii", $uid, $department_id, $is_hod);
                    $ins_map->execute();
                    $ins_map->close();
                }
            }
            $chk_map->close();
        }
    }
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

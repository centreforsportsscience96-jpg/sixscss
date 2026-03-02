<?php
session_start();

$admin_password = "CSSsixs@123"; // Super Admin master password

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    header("Location: login.html");
    exit;
}

$role = $_POST['role'] ?? '';
$password = $_POST['password'] ?? '';
$login_username = trim($_POST['username'] ?? '');

// Super Admin: check users table first if username given, else master password
if ($role === 'Super Admin') {
    $logged_in = false;
    if ($login_username !== '') {
        $conn_sa = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
        if (!$conn_sa->connect_error) {
            $stmt_sa = $conn_sa->prepare("SELECT id, password_hash FROM users WHERE username = ? AND role = ?");
            if ($stmt_sa) {
                $stmt_sa->bind_param("ss", $login_username, $role);
                $stmt_sa->execute();
                $res_sa = $stmt_sa->get_result();
                $user_sa = $res_sa ? $res_sa->fetch_assoc() : null;
                $stmt_sa->close();
                if ($user_sa && password_verify($password, $user_sa['password_hash'])) {
                    $_SESSION['is_logged_in'] = true;
                    $_SESSION['role'] = 'Super Admin';
                    $_SESSION['is_admin'] = true;
                    $_SESSION['user_id'] = $user_sa['id'];
                    $logged_in = true;
                }
            }
            $conn_sa->close();
        }
    }
    if (!$logged_in && $password === $admin_password) {
        $_SESSION['is_logged_in'] = true;
        $_SESSION['role'] = 'Super Admin';
        $_SESSION['is_admin'] = true;
        $logged_in = true;
    }
    if ($logged_in) {
        header("Location: super_admin_dashboard.php");
        exit;
    }
    echo "<script>alert('Incorrect username or password for Super Admin.'); window.location.href='login.html';</script>";
    exit;
}

// All other roles: check users table (username + role + password)
$servername = "localhost";
$db_user = "ilitmysport_admin";
$db_pass = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $db_user, $db_pass, $dbname);

if ($conn->connect_error) {
    echo "<script>alert('Service temporarily unavailable.'); window.location.href='login.html';</script>";
    exit;
}

// Check if registration_id and active columns exist (for Interns)
$has_reg_id = false;
$has_active = false;
$cr = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
if ($cr && $cr->num_rows > 0) $has_reg_id = true;
$ca = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
if ($ca && $ca->num_rows > 0) $has_active = true;

$cols = array('id', 'password_hash');
if ($has_reg_id) $cols[] = 'registration_id';
if ($has_active) $cols[] = 'active';
$sql = "SELECT " . implode(', ', $cols) . " FROM users WHERE username = ? AND role = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    echo "<script>alert('Service temporarily unavailable.'); window.location.href='login.html';</script>";
    exit;
}
$stmt->bind_param("ss", $login_username, $role);
$stmt->execute();
$res = $stmt->get_result();
$user = $res ? $res->fetch_assoc() : null;
$stmt->close();
$conn->close();

if ($user && password_verify($password, $user['password_hash'])) {
    if ($role === 'Interns' && $has_active && isset($user['active']) && (int)$user['active'] === 0) {
        echo "<script>alert('Your account has been deactivated. Please contact the administrator.'); window.location.href='login.html';</script>";
        exit;
    }
    $_SESSION['is_logged_in'] = true;
    $_SESSION['role'] = $role;
    $_SESSION['is_admin'] = true;
    $_SESSION['user_id'] = $user['id'];
    if ($has_reg_id && isset($user['registration_id']) && $user['registration_id']) {
        $_SESSION['registration_id'] = (int) $user['registration_id'];
    }

    if ($role === 'Specialist') {
        header("Location: specialist_dashboard.php");
    } else if ($role === 'Interns') {
        header("Location: intern_dashboard.php");
    } else if ($role === 'Coach') {
        header("Location: coach_dashboard.php");
    } else {
        header("Location: admin_dashboard.php");
    }
    exit;
}

echo "<script>alert('Invalid username or password for " . addslashes($role) . ".'); window.location.href='login.html';</script>";
exit;
?>

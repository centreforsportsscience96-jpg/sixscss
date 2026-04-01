<?php
require_once __DIR__ . '/includes/session_init.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    header("Location: login.html");
    exit;
}

$role = $_POST['role'] ?? '';
$password = $_POST['password'] ?? '';
$login_username = trim($_POST['username'] ?? '');

// Super Admin / Director: check users table first (username must match + role), else allow master password fallback.
if ($role === 'Super Admin' || $role === 'Director') {
    $logged_in = false;
    $conn_sa = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_sa->connect_error) {
        $conn_sa->query("CREATE TABLE IF NOT EXISTS app_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) NOT NULL, setting_value TEXT, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uk_setting_key (setting_key))");
        $hash_row = $conn_sa->query("SELECT setting_value FROM app_settings WHERE setting_key = 'super_admin_master_password_hash' LIMIT 1");
        $master_hash = ($hash_row && $hash_row->num_rows > 0) ? $hash_row->fetch_assoc()['setting_value'] : null;
        if (!$master_hash) {
            $master_hash = password_hash('CSSsixs@123', PASSWORD_DEFAULT);
            $stmt_ins = $conn_sa->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('super_admin_master_password_hash', ?)");
            if ($stmt_ins) { $stmt_ins->bind_param("s", $master_hash); $stmt_ins->execute(); $stmt_ins->close(); }
        }
        if ($login_username !== '') {
            $stmt_sa = $conn_sa->prepare("SELECT id, password_hash FROM users WHERE username = ? AND role = ?");
            if ($stmt_sa) {
                $stmt_sa->bind_param("ss", $login_username, $role);
                $stmt_sa->execute();
                $res_sa = $stmt_sa->get_result();
                $user_sa = $res_sa ? $res_sa->fetch_assoc() : null;
                $stmt_sa->close();
                if ($user_sa && password_verify($password, $user_sa['password_hash'])) {
                    $_SESSION['is_logged_in'] = true;
                    $_SESSION['role'] = $role;
                    $_SESSION['is_admin'] = true;
                    $_SESSION['user_id'] = $user_sa['id'];
                    $_SESSION['login_username'] = $login_username;
                    $logged_in = true;
                }
            }
        }
        if (!$logged_in && $master_hash && password_verify($password, $master_hash)) {
            $_SESSION['is_logged_in'] = true;
            $_SESSION['role'] = $role;
            $_SESSION['is_admin'] = true;
            $_SESSION['login_username'] = $login_username !== '' ? $login_username : $role;
            $logged_in = true;
        }
        $conn_sa->close();
    }
    if ($logged_in) {
        header("Location: " . ($role === 'Director' ? 'director_dashboard.php' : 'super_admin_dashboard.php'));
        exit;
    }
    echo "<script>alert('Incorrect username or password for " . addslashes($role) . ".'); window.location.href='login.html';</script>";
    exit;
}

// Coach: coach_email only | College/Company: internship coordinator (coord_email) only. Shared password in app_settings.
if (($role === 'Coach' || $role === 'College/Company') && $login_username !== '') {
    $conn_cc = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_cc->connect_error) {
        $has_coach_access_active = false;
        $cac = $conn_cc->query("SHOW COLUMNS FROM registrations LIKE 'coach_access_active'");
        if ($cac && $cac->num_rows > 0) $has_coach_access_active = true;
        $conn_cc->query("CREATE TABLE IF NOT EXISTS app_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) NOT NULL, setting_value TEXT, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uk_setting_key (setting_key))");
        $hash_row = $conn_cc->query("SELECT setting_value FROM app_settings WHERE setting_key = 'coach_default_password_hash' LIMIT 1");
        $coach_password_hash = ($hash_row && $hash_row->num_rows > 0) ? $hash_row->fetch_assoc()['setting_value'] : null;
        if (!$coach_password_hash) {
            $coach_password_hash = password_hash('qwerty123', PASSWORD_DEFAULT);
            $stmt_ins = $conn_cc->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('coach_default_password_hash', ?)");
            if ($stmt_ins) { $stmt_ins->bind_param("s", $coach_password_hash); $stmt_ins->execute(); $stmt_ins->close(); }
        }
        $password_ok = $coach_password_hash && password_verify($password, $coach_password_hash);
        if ($password_ok) {
            $email_norm = strtolower(trim($login_username));
            if ($role === 'College/Company') {
                $coord_sql = "SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(coord_email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'";
                if ($has_coach_access_active) $coord_sql .= " AND COALESCE(coach_access_active, 1) = 1";
                $coord_sql .= " LIMIT 1";
                $stmt_coord = $conn_cc->prepare($coord_sql);
                $stmt_coord->bind_param("s", $email_norm);
                $stmt_coord->execute();
                $r_coord = $stmt_coord->get_result();
                $is_coordinator = $r_coord && $r_coord->num_rows > 0;
                $stmt_coord->close();
                $conn_cc->close();
                if ($is_coordinator) {
                    $_SESSION['is_logged_in'] = true;
                    $_SESSION['role'] = 'Coach';
                    $_SESSION['coach_email'] = $email_norm;
                    $_SESSION['coach_login_type'] = 'coordinator';
                    header("Location: coach_dashboard.php");
                    exit;
                }
            } else {
                $coach_sql = "SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(coach_email,''))) = ?";
                if ($has_coach_access_active) $coach_sql .= " AND COALESCE(coach_access_active, 1) = 1";
                $coach_sql .= " LIMIT 1";
                $stmt_coach = $conn_cc->prepare($coach_sql);
                $stmt_coach->bind_param("s", $email_norm);
                $stmt_coach->execute();
                $r_coach = $stmt_coach->get_result();
                $is_coach = $r_coach && $r_coach->num_rows > 0;
                $stmt_coach->close();
                $conn_cc->close();
                if ($is_coach) {
                    $_SESSION['is_logged_in'] = true;
                    $_SESSION['role'] = 'Coach';
                    $_SESSION['coach_email'] = $email_norm;
                    $_SESSION['coach_login_type'] = 'coach';
                    header("Location: coach_dashboard.php");
                    exit;
                }
            }
        } else {
            $conn_cc->close();
        }
    }
    $hint = $role === 'College/Company'
        ? ' Use your Internship Coordinator email and the configured password.'
        : ' Use the email registered as Coach/Trainer and the configured password.';
    echo "<script>alert('Invalid email or password for " . addslashes($role) . "." . addslashes($hint) . "'); window.location.href='login.html';</script>";
    exit;
}
if ($role === 'Coach' || $role === 'College/Company') {
    echo "<script>alert('Invalid email or password for " . addslashes($role) . ".'); window.location.href='login.html';</script>";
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

if ($user && password_verify($password, $user['password_hash'])) {
    if (in_array($role, ['Interns', 'Athlete', 'Visitor'], true) && $has_active && isset($user['active']) && (int)$user['active'] === 0) {
        $conn->close();
        echo "<script>alert('Your account has been deactivated. Please contact the administrator.'); window.location.href='login.html';</script>";
        exit;
    }
    $_SESSION['is_logged_in'] = true;
    $_SESSION['role'] = $role;
    $_SESSION['is_admin'] = true;
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['login_username'] = $login_username;
    $_SESSION['has_centre_head'] = false;
    $_SESSION['centre_head_permission'] = false;
    if ($has_reg_id && isset($user['registration_id']) && $user['registration_id']) {
        $_SESSION['registration_id'] = (int) $user['registration_id'];
    }

    if ($role === 'Centre Head') {
        $_SESSION['has_centre_head'] = true;
    } elseif ($role === 'Specialist') {
        $conn->query("CREATE TABLE IF NOT EXISTS permissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            display_label VARCHAR(120) NOT NULL,
            UNIQUE KEY uk_name (name)
        )");
        $conn->query("CREATE TABLE IF NOT EXISTS user_permissions (
            user_id INT NOT NULL,
            permission_id INT NOT NULL,
            PRIMARY KEY (user_id, permission_id),
            KEY idx_user (user_id),
            KEY idx_permission (permission_id)
        )");
        $uid = (int) $user['id'];
        $chk = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = {$uid} AND p.name = 'centre_head' LIMIT 1");
        if ($chk && $chk->num_rows > 0) {
            $_SESSION['has_centre_head'] = true;
            $_SESSION['centre_head_permission'] = true;
        }
    }

    $conn->close();

    if ($role === 'IT Support') {
        header("Location: it_my_attendance.php");
    } else if ($role === 'Super User') {
        header("Location: super_user_dashboard.php");
    } else if ($role === 'Specialist') {
        header("Location: specialist_dashboard.php");
    } else if ($role === 'Centre Head') {
        header("Location: centre_head_dashboard.php");
    } else if ($role === 'Interns') {
        header("Location: intern_attendance.php");
    } else if ($role === 'Coach') {
        header("Location: coach_dashboard.php");
    } else if ($role === 'Athlete' || $role === 'Visitor') {
        header("Location: athlete_dashboard.php");
    } else {
        header("Location: admin_dashboard.php");
    }
    exit;
}

$conn->close();
echo "<script>alert('Invalid username or password for " . addslashes($role) . ".'); window.location.href='login.html';</script>";
exit;
?>

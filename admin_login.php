<?php
require_once __DIR__ . '/includes/session_init.php';

$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

function login_fail($msg, $is_ajax) {
    if ($is_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $msg]);
        exit;
    }
    echo "<script>alert('" . addslashes($msg) . "'); window.location.href='login.html';</script>";
    exit;
}

function login_success($url, $is_ajax) {
    if ($is_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'redirect' => $url]);
        exit;
    }
    header('Location: ' . $url);
    exit;
}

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
            $has_suspended_sa = false;
            $cs_sa = $conn_sa->query("SHOW COLUMNS FROM users LIKE 'suspended'");
            if ($cs_sa && $cs_sa->num_rows > 0) {
                $has_suspended_sa = true;
            }
            
            $sa_cols = array('id', 'password_hash');
            if ($has_suspended_sa) {
                $sa_cols[] = 'suspended';
            }
            
            $stmt_sa = $conn_sa->prepare("SELECT " . implode(', ', $sa_cols) . " FROM users WHERE username = ? AND role = ?");
            if ($stmt_sa) {
                $stmt_sa->bind_param("ss", $login_username, $role);
                $stmt_sa->execute();
                $res_sa = $stmt_sa->get_result();
                $user_sa = $res_sa ? $res_sa->fetch_assoc() : null;
                $stmt_sa->close();
                if ($user_sa && password_verify($password, $user_sa['password_hash'])) {
                    if ($has_suspended_sa && isset($user_sa['suspended']) && (int)$user_sa['suspended'] === 1) {
                        $conn_sa->close();
                        login_fail('Your account has been suspended. Please contact the administrator.', $is_ajax);
                    }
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
            if ($login_username !== '') {
                $has_suspended_sa = false;
                $cs_sa = $conn_sa->query("SHOW COLUMNS FROM users LIKE 'suspended'");
                if ($cs_sa && $cs_sa->num_rows > 0) {
                    $has_suspended_sa = true;
                }
                if ($has_suspended_sa) {
                    $stmt_sa_chk = $conn_sa->prepare("SELECT suspended FROM users WHERE username = ? AND role = ?");
                    if ($stmt_sa_chk) {
                        $stmt_sa_chk->bind_param("ss", $login_username, $role);
                        $stmt_sa_chk->execute();
                        $res_sa_chk = $stmt_sa_chk->get_result();
                        $user_sa_chk = $res_sa_chk ? $res_sa_chk->fetch_assoc() : null;
                        $stmt_sa_chk->close();
                        if ($user_sa_chk && isset($user_sa_chk['suspended']) && (int)$user_sa_chk['suspended'] === 1) {
                            $conn_sa->close();
                            login_fail('Your account has been suspended. Please contact the administrator.', $is_ajax);
                        }
                    }
                }
            }
            $_SESSION['is_logged_in'] = true;
            $_SESSION['role'] = $role;
            $_SESSION['is_admin'] = true;
            $_SESSION['login_username'] = $login_username !== '' ? $login_username : $role;
            $logged_in = true;
        }
        $conn_sa->close();
    }
    if ($logged_in) {
        login_success($role === 'Director' ? 'director_dashboard.php' : 'super_admin_dashboard.php', $is_ajax);
    }
    login_fail('Incorrect username or password for ' . $role . '.', $is_ajax);
}

// College/Company: internship coordinator (coord_email) only. Shared password in app_settings.
// Coach: credentials are created only after IT onboard; login uses the users table (same as Athlete).
if ($role === 'College/Company' && $login_username !== '') {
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
                if ($has_coach_access_active) {
                    $coord_sql .= " AND COALESCE(coach_access_active, 1) = 1";
                }
                $coord_sql .= " LIMIT 1";
                $stmt_coord = $conn_cc->prepare($coord_sql);
                $stmt_coord->bind_param("s", $email_norm);
                $stmt_coord->execute();
                $r_coord = $stmt_coord->get_result();
                $is_coordinator = $r_coord && $r_coord->num_rows > 0;
                $stmt_coord->close();
                if ($is_coordinator) {
                    $coord_college = '';
                    $posted_college = trim((string)($_POST['coordinator_college'] ?? ''));
                    $st_col = $conn_cc->prepare(
                        "SELECT college, COUNT(*) AS cnt FROM registrations WHERE LOWER(TRIM(COALESCE(coord_email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' AND TRIM(COALESCE(college,'')) <> '' GROUP BY college ORDER BY cnt DESC, college ASC"
                    );
                    if ($st_col) {
                        $st_col->bind_param("s", $email_norm);
                        $st_col->execute();
                        $rc = $st_col->get_result();
                        $colleges = [];
                        if ($rc) {
                            while ($row_c = $rc->fetch_assoc()) {
                                $c = trim((string)($row_c['college'] ?? ''));
                                if ($c !== '') {
                                    $colleges[] = $c;
                                }
                            }
                        }
                        $st_col->close();
                        if (count($colleges) === 1) {
                            $coord_college = $colleges[0];
                        } elseif (count($colleges) > 1) {
                            if ($posted_college === '') {
                                $conn_cc->close();
                                login_fail('This coordinator email is linked to more than one college. Enter your college name in the College / Institution field on the login form, then try again.', $is_ajax);
                                exit;
                            }
                            $match = null;
                            $pl = strtolower($posted_college);
                            foreach ($colleges as $c) {
                                if (strtolower($c) === $pl) {
                                    $match = $c;
                                    break;
                                }
                            }
                            if ($match === null) {
                                foreach ($colleges as $c) {
                                    if (stripos($c, $posted_college) !== false || stripos($posted_college, $c) !== false) {
                                        $match = $c;
                                        break;
                                    }
                                }
                            }
                            if ($match === null) {
                                $conn_cc->close();
                                login_fail('College name not recognized. Enter the full college name as it appears on your interns registrations.', $is_ajax);
                                exit;
                            }
                            $coord_college = $match;
                        }
                    }
                    $conn_cc->close();
                    $_SESSION['is_logged_in'] = true;
                    $_SESSION['role'] = 'Coach';
                    $_SESSION['coach_email'] = $email_norm;
                    $_SESSION['coach_login_type'] = 'coordinator';
                    $_SESSION['coordinator_college'] = $coord_college;
                    login_success('coach_dashboard.php', $is_ajax);
                }
                $conn_cc->close();
            }
        } else {
            $conn_cc->close();
        }
    }
    login_fail('Invalid email or password for ' . $role . '. Use your Internship Coordinator email and the configured password.', $is_ajax);
}
if ($role === 'College/Company') {
    login_fail('Invalid email or password for ' . $role . '.', $is_ajax);
}

// All other roles: check users table (username + role + password)
$servername = "localhost";
$db_user = "ilitmysport_admin";
$db_pass = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $db_user, $db_pass, $dbname);

if ($conn->connect_error) {
    login_fail('Service temporarily unavailable.', $is_ajax);
}

// Check if registration_id and active columns exist (for Interns)
$has_reg_id = false;
$has_active = false;
$has_suspended = false;
$cr = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
if ($cr && $cr->num_rows > 0) $has_reg_id = true;
$ca = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
if ($ca && $ca->num_rows > 0) $has_active = true;
$cs = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
if ($cs && $cs->num_rows > 0) $has_suspended = true;

$cols = array('id', 'password_hash');
if ($has_reg_id) $cols[] = 'registration_id';
if ($has_active) $cols[] = 'active';
if ($has_suspended) $cols[] = 'suspended';
$sql = "SELECT " . implode(', ', $cols) . " FROM users WHERE username = ? AND role = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    login_fail('Service temporarily unavailable.', $is_ajax);
}
$login_lookup = ($role === 'Coach') ? strtolower(trim($login_username)) : $login_username;
$stmt->bind_param("ss", $login_lookup, $role);
$stmt->execute();
$res = $stmt->get_result();
$user = $res ? $res->fetch_assoc() : null;
$stmt->close();

if ($user && password_verify($password, $user['password_hash'])) {
    if (in_array($role, ['Interns', 'Athlete', 'Visitor', 'Coach'], true) && $has_active && isset($user['active']) && (int)$user['active'] === 0) {
        $conn->close();
        login_fail('Your account has been deactivated. Please contact the administrator.', $is_ajax);
    }
    if ($has_suspended && isset($user['suspended']) && (int)$user['suspended'] === 1) {
        $conn->close();
        login_fail('Your account has been suspended. Please contact the administrator.', $is_ajax);
    }
    $_SESSION['is_logged_in'] = true;
    $_SESSION['role'] = $role;
    $_SESSION['is_admin'] = true;
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['login_username'] = $login_username;
    if ($role === 'Coach') {
        $_SESSION['coach_email'] = $login_lookup;
        $_SESSION['coach_login_type'] = 'coach';
    }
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
    
    $_SESSION['ams_permission'] = false;
    $uid = (int) $user['id'];
    $chk_ams = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = {$uid} AND p.name = 'ams' LIMIT 1");
    if ($chk_ams && $chk_ams->num_rows > 0) {
        $_SESSION['ams_permission'] = true;
    }

    $conn->close();

    $redirect_url = 'admin_dashboard.php';
    if ($role === 'IT Support') {
        $redirect_url = 'it_my_attendance.php';
    } else if ($role === 'Specialist') {
        $redirect_url = 'specialist_dashboard.php';
    } else if ($role === 'Centre Head') {
        $redirect_url = 'centre_head_dashboard.php';
    } else if ($role === 'Interns') {
        $redirect_url = 'intern_attendance.php';
    } else if ($role === 'Coach') {
        $redirect_url = 'coach_dashboard.php';
    } else if ($role === 'Athlete' || $role === 'Visitor') {
        $redirect_url = 'athlete_dashboard.php';
    } else if ($role === 'Accountant') {
        $redirect_url = 'accountant_dashboard.php';
    }
    login_success($redirect_url, $is_ajax);
}

$conn->close();
login_fail('Invalid username or password for ' . $role . '.', $is_ajax);
?>

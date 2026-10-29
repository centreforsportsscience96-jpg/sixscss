<?php
require_once __DIR__ . '/includes/session_init.php';

$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

/**
 * Brute-force lockout: identifier = client IP + role + username. A dedicated connection is used
 * (rather than threading $conn through every branch/call site) since login_fail() is called from
 * many different scopes below, some after their own $conn has already been closed.
 */
function login_attempts_conn(): ?mysqli
{
    $c = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if ($c->connect_error) {
        return null;
    }
    $c->query("CREATE TABLE IF NOT EXISTS login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        identifier VARCHAR(191) NOT NULL,
        attempt_count INT NOT NULL DEFAULT 0,
        first_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        locked_until DATETIME NULL,
        UNIQUE KEY uq_identifier (identifier)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    return $c;
}

function login_attempt_identifier(string $role, string $username): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return substr($ip . '|' . $role . '|' . strtolower(trim($username)), 0, 191);
}

/** Returns seconds remaining if locked, or 0 if not locked. */
function login_check_lockout(string $identifier): int
{
    $conn = login_attempts_conn();
    if (!$conn) {
        return 0;
    }
    $st = $conn->prepare("SELECT locked_until FROM login_attempts WHERE identifier = ? LIMIT 1");
    if (!$st) {
        $conn->close();
        return 0;
    }
    $st->bind_param('s', $identifier);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    $conn->close();
    if (!$row || empty($row['locked_until'])) {
        return 0;
    }
    $remaining = strtotime($row['locked_until']) - time();
    return $remaining > 0 ? $remaining : 0;
}

/** Records a failed attempt; locks the identifier out for 15 minutes after 5 failures within 15 minutes. */
function login_record_failed_attempt(string $identifier): void
{
    $conn = login_attempts_conn();
    if (!$conn) {
        return;
    }
    $st = $conn->prepare("SELECT attempt_count, last_attempt_at FROM login_attempts WHERE identifier = ? LIMIT 1");
    if (!$st) {
        $conn->close();
        return;
    }
    $st->bind_param('s', $identifier);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    $decay_seconds = 900; // 15 minutes: attempts older than this don't count toward the threshold
    $threshold = 5;
    $lock_seconds = 900; // 15 minutes

    if (!$row) {
        $ins = $conn->prepare("INSERT INTO login_attempts (identifier, attempt_count, first_attempt_at, last_attempt_at) VALUES (?, 1, NOW(), NOW())");
        if ($ins) {
            $ins->bind_param('s', $identifier);
            $ins->execute();
            $ins->close();
        }
        $conn->close();
        return;
    }

    $is_stale = (time() - strtotime((string) $row['last_attempt_at'])) > $decay_seconds;
    $new_count = $is_stale ? 1 : ((int) $row['attempt_count'] + 1);

    if ($new_count >= $threshold) {
        $upd = $conn->prepare("UPDATE login_attempts SET attempt_count = 0, last_attempt_at = NOW(), locked_until = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE identifier = ?");
        if ($upd) {
            $upd->bind_param('is', $lock_seconds, $identifier);
            $upd->execute();
            $upd->close();
        }
    } else {
        $upd = $conn->prepare("UPDATE login_attempts SET attempt_count = ?, last_attempt_at = NOW() WHERE identifier = ?");
        if ($upd) {
            $upd->bind_param('is', $new_count, $identifier);
            $upd->execute();
            $upd->close();
        }
    }
    $conn->close();
}

function login_clear_attempts(string $identifier): void
{
    $conn = login_attempts_conn();
    if (!$conn) {
        return;
    }
    $del = $conn->prepare("DELETE FROM login_attempts WHERE identifier = ?");
    if ($del) {
        $del->bind_param('s', $identifier);
        $del->execute();
        $del->close();
    }
    $conn->close();
}

/**
 * @param string $msg
 * @param bool $is_ajax
 * @param string|null $identifier
 */
function login_fail(string $msg, bool $is_ajax, ?string $identifier = null): void {
    if ($identifier !== null) {
        login_record_failed_attempt($identifier);
    }
    if ($is_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $msg]);
        exit;
    }
    echo "<script>alert(" . json_encode((string) $msg) . "); window.location.href='login.html';</script>";
    exit;
}

/**
 * @param string $url
 * @param bool $is_ajax
 * @param string|null $identifier
 */
function login_success(string $url, bool $is_ajax, ?string $identifier = null): void {
    if ($identifier !== null) {
        login_clear_attempts($identifier);
    }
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

$login_id = login_attempt_identifier($role, $login_username);
$lockout_remaining = login_check_lockout($login_id);
if ($lockout_remaining > 0) {
    $mins = (int) ceil($lockout_remaining / 60);
    login_fail("Too many failed login attempts. Please try again in {$mins} minute" . ($mins === 1 ? '' : 's') . ".", $is_ajax);
}

// Super Admin / Director: users table only (username + role + password). No shared/master-password
// fallback — that path was removed because it silently defaulted to a hardcoded password shared with
// this app's own DB credentials, granting full admin access to anyone who read the source.
if ($role === 'Super Admin' || $role === 'Director') {
    $logged_in = false;
    $conn_sa = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if (!$conn_sa->connect_error) {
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
                        login_fail('Your account has been suspended. Please contact the administrator.', $is_ajax, $login_id);
                    }
                    $_SESSION['is_logged_in'] = true;
                    $_SESSION['role'] = $role;
                    $_SESSION['is_admin'] = true;
                    $_SESSION['user_id'] = $user_sa['id'];
                    $_SESSION['login_username'] = $login_username;

                    // Resolve full_name for Super Admin / Director
                    $uid_sa = (int) $user_sa['id'];
                    $login_full_name_sa = '';
                    $stf_chk_sa = $conn_sa->query("SELECT full_name FROM staff WHERE user_id = {$uid_sa} LIMIT 1");
                    if ($stf_chk_sa && ($stf_row = $stf_chk_sa->fetch_assoc())) {
                        $fn = trim((string)($stf_row['full_name'] ?? ''));
                        if ($fn !== '' && strpos($fn, '@') === false) {
                            $login_full_name_sa = $fn;
                        }
                    }
                    if ($login_full_name_sa === '') {
                        $up_chk_sa = $conn_sa->query("SELECT full_name FROM user_profiles WHERE user_id = {$uid_sa} LIMIT 1");
                        if ($up_chk_sa && ($up_row = $up_chk_sa->fetch_assoc())) {
                            $fn = trim((string)($up_row['full_name'] ?? ''));
                            if ($fn !== '' && strpos($fn, '@') === false) {
                                $login_full_name_sa = $fn;
                            }
                        }
                    }
                    if ($login_full_name_sa === '') {
                        $u_chk_sa = $conn_sa->query("SELECT full_name FROM users WHERE id = {$uid_sa} LIMIT 1");
                        if ($u_chk_sa && ($u_row = $u_chk_sa->fetch_assoc())) {
                            $fn = trim((string)($u_row['full_name'] ?? ''));
                            if ($fn !== '' && strpos($fn, '@') === false) {
                                $login_full_name_sa = $fn;
                            }
                        }
                    }
                    if ($login_full_name_sa !== '') {
                        $_SESSION['full_name'] = $login_full_name_sa;
                    }

                    $logged_in = true;
                }
            }
        }
        $conn_sa->close();
    }
    if ($logged_in) {
        login_success($role === 'Director' ? 'director_dashboard.php' : 'super_admin_dashboard.php', $is_ajax, $login_id);
    }
    login_fail('Incorrect username or password for ' . $role . '.', $is_ajax, $login_id);
}

// College/Company: internship coordinator (coord_email) only. Shared password in app_settings.
// Coach: credentials are created only after IT onboard; login uses the users table (same as Athlete).
if ($role === 'College/Company' && $login_username !== '') {
    $conn_cc = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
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
                    login_success('coach_dashboard.php', $is_ajax, $login_id);
                }
                $conn_cc->close();
            }
        } else {
            $conn_cc->close();
        }
    }
    login_fail('Invalid email or password for ' . $role . '. Use your Internship Coordinator email and the configured password.', $is_ajax, $login_id);
}
if ($role === 'College/Company') {
    login_fail('Invalid email or password for ' . $role . '.', $is_ajax, $login_id);
}

// All other roles: check users table (username + role + password)
$servername = DB_HOST;
$db_user = DB_USER;
$db_pass = DB_PASS;
$dbname = DB_NAME;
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
        login_fail('Your account has been deactivated. Please contact the administrator.', $is_ajax, $login_id);
    }
    if ($has_suspended && isset($user['suspended']) && (int)$user['suspended'] === 1) {
        $conn->close();
        login_fail('Your account has been suspended. Please contact the administrator.', $is_ajax, $login_id);
    }
    $_SESSION['is_logged_in'] = true;
    $_SESSION['role'] = $role;
    $_SESSION['is_admin'] = true;
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['login_username'] = $login_username;

    // Resolve full_name for consistent display across all pages
    $uid = (int) $user['id'];
    $login_full_name = '';
    $stf_chk = $conn->query("SELECT full_name FROM staff WHERE user_id = {$uid} LIMIT 1");
    if ($stf_chk && ($stf_row = $stf_chk->fetch_assoc())) {
        $fn = trim((string)($stf_row['full_name'] ?? ''));
        if ($fn !== '' && strpos($fn, '@') === false) {
            $login_full_name = $fn;
        }
    }
    if ($login_full_name === '') {
        $up_chk = $conn->query("SELECT full_name FROM user_profiles WHERE user_id = {$uid} LIMIT 1");
        if ($up_chk && ($up_row = $up_chk->fetch_assoc())) {
            $fn = trim((string)($up_row['full_name'] ?? ''));
            if ($fn !== '' && strpos($fn, '@') === false) {
                $login_full_name = $fn;
            }
        }
    }
    if ($login_full_name === '') {
        $u_chk = $conn->query("SELECT full_name FROM users WHERE id = {$uid} LIMIT 1");
        if ($u_chk && ($u_row = $u_chk->fetch_assoc())) {
            $fn = trim((string)($u_row['full_name'] ?? ''));
            if ($fn !== '' && strpos($fn, '@') === false) {
                $login_full_name = $fn;
            }
        }
    }
    if ($login_full_name !== '') {
        $_SESSION['full_name'] = $login_full_name;
    }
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
    login_success($redirect_url, $is_ajax, $login_id);
}

$conn->close();
login_fail('Invalid username or password for ' . $role . '.', $is_ajax, $login_id);
?>

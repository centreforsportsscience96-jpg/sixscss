<?php
/**
 * Records approximate application usage time per user per day for IT "Active Login" reports.
 * Called from session_init.php for eligible roles. Increments total_seconds by capped intervals between requests.
 */
declare(strict_types=1);

if (!function_exists('user_usage_tick')) {
    function user_usage_tick(): void
    {
        if (empty($_SESSION['is_logged_in']) || empty($_SESSION['user_id'])) {
            return;
        }
        $uid = (int)$_SESSION['user_id'];
        if ($uid <= 0) {
            return;
        }
        $servername = 'localhost';
        $username = 'ilitmysport_admin';
        $password = 'CSSsixs@123';
        $dbname = 'ilitmysport_sportdb';
        $conn = new mysqli($servername, $username, $password, $dbname);
        if ($conn->connect_error) {
            return;
        }
        $conn->set_charset('utf8mb4');

        // Check if the user is suspended and terminate session if so
        $chk_susp = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
        if ($chk_susp && $chk_susp->num_rows > 0) {
            $st_susp = $conn->prepare("SELECT suspended FROM users WHERE id = ?");
            if ($st_susp) {
                $st_susp->bind_param("i", $uid);
                $st_susp->execute();
                $res_susp = $st_susp->get_result();
                $user_susp = $res_susp ? $res_susp->fetch_assoc() : null;
                $st_susp->close();
                if ($user_susp && isset($user_susp['suspended']) && (int)$user_susp['suspended'] === 1) {
                    $conn->close();
                    $_SESSION = array();
                    if (ini_get("session.use_cookies")) {
                        $params = session_get_cookie_params();
                        setcookie(session_name(), '', time() - 42000,
                            $params["path"], $params["domain"],
                            $params["secure"], $params["httponly"]
                        );
                    }
                    session_destroy();
                    header('Location: login.html');
                    exit;
                }
            }
        }

        $role = trim((string)($_SESSION['role'] ?? ''));
        $allowed = ['Super Admin', 'IT Support', 'Admin', 'Specialist', 'Admin/Frontdesk'];
        if (!in_array($role, $allowed, true)) {
            $conn->close();
            return;
        }
        $conn->query("CREATE TABLE IF NOT EXISTS user_daily_app_usage (
            user_id INT NOT NULL,
            usage_date DATE NOT NULL,
            first_seen_at DATETIME NOT NULL,
            last_seen_at DATETIME NOT NULL,
            total_seconds INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (user_id, usage_date),
            KEY idx_usage_date (usage_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $now = time();
        $prev = (int)($_SESSION['app_usage_prev_clock'] ?? 0);
        $delta = 0;
        if ($prev > 0) {
            $delta = min(120, max(0, $now - $prev));
        }
        $_SESSION['app_usage_prev_clock'] = $now;

        $d = date('Y-m-d');
        $st = $conn->prepare(
            'INSERT INTO user_daily_app_usage (user_id, usage_date, first_seen_at, last_seen_at, total_seconds) VALUES (?, ?, NOW(), NOW(), ?) '
            . 'ON DUPLICATE KEY UPDATE last_seen_at = NOW(), total_seconds = total_seconds + ?'
        );
        if ($st) {
            $st->bind_param('isii', $uid, $d, $delta, $delta);
            $st->execute();
            $st->close();
        }
        $conn->close();
    }
}

user_usage_tick();

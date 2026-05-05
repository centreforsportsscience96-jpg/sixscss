<?php
/**
 * Central session initialization so the session cookie is sent on all dashboard requests.
 * Fixes automatic logout when navigating between dashboard pages (cookie path, SameSite, lifetime).
 * Every protected page must require this file (not raw session_start()) so cookie params stay consistent.
 *
 * IMPORTANT: Uses a dedicated session save directory so that other sites on
 * shared hosting cannot garbage-collect our sessions with their shorter gc_maxlifetime.
 */
date_default_timezone_set('Asia/Kolkata');
if (session_status() === PHP_SESSION_NONE) {
    $lifetime = 86400 * 2; // 2 days

    // Use a private session directory so shared-hosting GC doesn't purge our sessions
    $sess_dir = __DIR__ . '/../.sessions';
    if (!is_dir($sess_dir)) {
        @mkdir($sess_dir, 0700, true);
        // Protect the directory from web access
        @file_put_contents($sess_dir . '/.htaccess', "Deny from all\n");
    }
    if (is_dir($sess_dir) && is_writable($sess_dir)) {
        ini_set('session.save_path', realpath($sess_dir));
    }

    ini_set('session.gc_maxlifetime', (string)$lifetime);
    // Ensure our own GC runs occasionally (1% chance per request)
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');

    $path = '/';
    $domain = '';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    $secure = $https;
    $httponly = true;
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => $path,
            'domain' => $domain,
            'secure' => $secure,
            'httponly' => $httponly,
            'samesite' => 'Lax',
        ]);
    }
    else {
        session_set_cookie_params($lifetime, $path, $domain, $secure, $httponly);
    }
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Cache-Control: post-check=0, pre-check=0", false);
    header("Pragma: no-cache");
    session_start();

    // Regenerate session ID every 30 minutes to keep the session file fresh
    // and prevent it from being considered "stale" by any GC process
    if (!isset($_SESSION['_sess_last_regen'])) {
        $_SESSION['_sess_last_regen'] = time();
    } elseif (time() - $_SESSION['_sess_last_regen'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['_sess_last_regen'] = time();
    }
}

if (session_status() === PHP_SESSION_ACTIVE) {
    require_once __DIR__ . '/user_usage_tick.php';
    require_once __DIR__ . '/rbac.php';
}

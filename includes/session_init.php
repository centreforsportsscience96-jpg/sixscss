<?php
/**
 * Central session initialization so the session cookie is sent on all dashboard requests.
 * Fixes automatic logout when navigating between dashboard pages (cookie path, SameSite, lifetime).
 * Every protected page must require this file (not raw session_start()) so cookie params stay consistent.
 */
if (session_status() === PHP_SESSION_NONE) {
    $lifetime = 86400 * 2; // 2 days
    ini_set('session.gc_maxlifetime', (string)$lifetime);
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
    session_start();
}

if (session_status() === PHP_SESSION_ACTIVE) {
    require_once __DIR__ . '/user_usage_tick.php';
    require_once __DIR__ . '/rbac.php';
}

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

    // Check if the current user is a Specialist and is blocked today (excluding login/logout pages)
    $current_script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($current_script !== 'admin_login.php' && $current_script !== 'logout.php' && isset($_SESSION['is_logged_in']) && rbac_session_effective_role() === 'Specialist') {
        require_once __DIR__ . '/attendance_deadline_helpers.php';
        $lockout_conn = attendance_get_db_connection();
        if ($lockout_conn) {
            attendance_ensure_tables_exist($lockout_conn);
            $lockout_settings = attendance_get_deadline_settings($lockout_conn);
            
            if ($lockout_settings['restriction_enabled']) {
                $user_id = (int)($_SESSION['user_id'] ?? 0);
                $today = date('Y-m-d');
                $lockout_status = attendance_get_specialist_status($lockout_conn, $user_id, $today);
                
                if ($lockout_status === 'Blocked') {
                    $lockout_conn->close();
                    
                    // Is this an API or AJAX request?
                    $request_uri = $_SERVER['REQUEST_URI'] ?? '';
                    $is_api = (strpos($request_uri, 'api_') !== false || strpos($request_uri, 'ajax_') !== false || strpos($request_uri, 'save_') !== false);
                    
                    if ($is_api || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode([
                            'ok' => false,
                            'blocked' => true,
                            'message' => 'Attendance Access Restricted. Please contact IT Support at it.support@sixscss.com.'
                        ]);
                        exit;
                    }
                    
                    // Otherwise, render full screen layout override
                    ?>
                    <!DOCTYPE html>
                    <html lang="en">
                    <head>
                        <meta charset="UTF-8">
                        <meta name="viewport" content="width=device-width, initial-scale=1.0">
                        <title>Attendance Access Restricted</title>
                        <script src="https://cdn.tailwindcss.com"></script>
                        <style>
                            body { font-family: 'Inter', sans-serif; }
                        </style>
                    </head>
                    <body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] h-screen flex items-center justify-center p-6 antialiased">
                        <div class="max-w-md w-full bg-white rounded-3xl border border-red-100 p-8 shadow-xl text-center space-y-6 animate-in">
                            <div class="mx-auto w-16 h-16 bg-red-50 text-red-500 rounded-2xl flex items-center justify-center text-3xl">
                                🔒
                            </div>
                            
                            <div class="space-y-2">
                                <h1 class="text-xl font-black text-slate-800">Attendance Access Restricted</h1>
                                <p class="text-slate-500 text-sm leading-relaxed">
                                    You did not mark your attendance before today's attendance deadline.
                                </p>
                            </div>

                            <div class="p-4 bg-slate-50 border border-slate-100 rounded-2xl text-left text-xs space-y-2 text-slate-600">
                                <p class="font-bold text-slate-700">Your attendance has been locked.</p>
                                <p>Please contact the IT Support team at <a href="mailto:it.support@sixscss.com" class="text-blue-600 hover:underline font-semibold">it.support@sixscss.com</a> to request attendance access.</p>
                            </div>

                            <div class="flex items-center justify-center gap-2 pt-2 text-xs font-black uppercase tracking-widest text-red-600 bg-red-50/50 py-2.5 rounded-xl border border-red-100/50">
                                <span>Status: 🔴 Attendance Locked</span>
                            </div>

                            <div class="pt-4">
                                <a href="logout.php" class="inline-block px-6 py-2.5 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-bold transition shadow-sm">Logout</a>
                            </div>
                        </div>
                    </body>
                    </html>
                    <?php
                    exit;
                }
            }
            $lockout_conn->close();
        }
    }
}

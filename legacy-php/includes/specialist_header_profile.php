<?php
require_once __DIR__ . '/db.php';
/**
 * Specialist Header User Profile Component
 * Renders Notification Bell, Full User Name & Department, and Profile Avatar Icon
 * Positioned in the Top-Left section of the header.
 */
$display_user_name = '';
$display_user_photo = '';

// Pre-populate if already resolved in current page context or session
if (!empty($current_user_name) && strpos($current_user_name, '@') === false && strtolower($current_user_name) !== 'specialist') {
    $display_user_name = $current_user_name;
} elseif (!empty($my_specialist_name) && strpos($my_specialist_name, '@') === false && strtolower($my_specialist_name) !== 'specialist') {
    $display_user_name = $my_specialist_name;
} elseif (!empty($_SESSION['full_name']) && strpos($_SESSION['full_name'], '@') === false && strtolower($_SESSION['full_name']) !== 'specialist') {
    $display_user_name = $_SESSION['full_name'];
}

if (empty($display_user_name) && isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0) {
    $uid = (int)$_SESSION['user_id'];
    $db_conn = (isset($conn) && $conn instanceof mysqli) ? $conn : null;
    $created_tmp = false;
    
    $is_alive = false;
    if ($db_conn) {
        try {
            $is_alive = (bool)@$db_conn->ping();
        } catch (Throwable $e) {
            $is_alive = false;
        }
    }
    
    if (!$is_alive) {
        try {
            $db_conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
            if ($db_conn && !$db_conn->connect_error) {
                $created_tmp = true;
            } else {
                $db_conn = null;
            }
        } catch (Throwable $e) {
            $db_conn = null;
        }
    }
    
    if ($db_conn) {
        try {
            // 1. Check staff table for full_name
            $s_q = $db_conn->query("SELECT full_name FROM staff WHERE user_id = $uid LIMIT 1");
            if (!$s_q) {
                $s_q = $db_conn->query("SELECT name FROM staff WHERE user_id = $uid LIMIT 1");
            }
            if ($s_q && ($s_row = $s_q->fetch_assoc())) {
                $sn = trim((string)($s_row['full_name'] ?? ($s_row['name'] ?? '')));
                if ($sn !== '' && strpos($sn, '@') === false && strtolower($sn) !== 'specialist') {
                    $display_user_name = $sn;
                }
            }

            // 1b. Check staff table by staff_id if available
            if ($display_user_name === '' && !empty($my_staff_id)) {
                $sid = (int)$my_staff_id;
                $s_q2 = $db_conn->query("SELECT full_name FROM staff WHERE staff_id = $sid LIMIT 1");
                if ($s_q2 && ($s_row2 = $s_q2->fetch_assoc())) {
                    $sn2 = trim((string)($s_row2['full_name'] ?? ''));
                    if ($sn2 !== '' && strpos($sn2, '@') === false && strtolower($sn2) !== 'specialist') {
                        $display_user_name = $sn2;
                    }
                }
            }

            // 2. Check user_profiles table for full_name
            if ($display_user_name === '') {
                $up_q = $db_conn->query("SELECT full_name, photo_path FROM user_profiles WHERE user_id = $uid LIMIT 1");
                if ($up_q && ($up_row = $up_q->fetch_assoc())) {
                    $fn = trim((string)($up_row['full_name'] ?? ''));
                    if ($fn !== '' && strpos($fn, '@') === false && strtolower($fn) !== 'specialist') {
                        $display_user_name = $fn;
                    }
                    if ($display_user_photo === '') {
                        $display_user_photo = trim((string)($up_row['photo_path'] ?? ''));
                    }
                }
            }

            // 3. Check users table for full_name or username
            if ($display_user_name === '') {
                $u_q = $db_conn->query("SELECT full_name, username, photo FROM users WHERE id = $uid LIMIT 1");
                if ($u_q && ($u_row = $u_q->fetch_assoc())) {
                    $fn = trim((string)($u_row['full_name'] ?? ''));
                    $un = trim((string)($u_row['username'] ?? ''));
                    if ($fn !== '' && strpos($fn, '@') === false && strtolower($fn) !== 'specialist') {
                        $display_user_name = $fn;
                    } elseif ($un !== '' && strpos($un, '@') === false && strtolower($un) !== 'specialist') {
                        $display_user_name = $un;
                    }
                    if ($display_user_photo === '') {
                        $display_user_photo = trim((string)($u_row['photo'] ?? ''));
                    }
                }
            }
        } catch (Throwable $e) {}
        
        if ($created_tmp && $db_conn) {
            @$db_conn->close();
        }
    }
}

// Fallbacks if DB returns empty or generic "Specialist" / email
if ($display_user_name === '' || strtolower($display_user_name) === 'specialist' || strpos($display_user_name, '@') !== false) {
    if (!empty($_SESSION['full_name']) && strpos($_SESSION['full_name'], '@') === false && strtolower($_SESSION['full_name']) !== 'specialist') {
        $display_user_name = $_SESSION['full_name'];
    } elseif (!empty($my_specialist_name) && strpos($my_specialist_name, '@') === false && strtolower($my_specialist_name) !== 'specialist') {
        $display_user_name = $my_specialist_name;
    } elseif (!empty($current_user_name) && strpos($current_user_name, '@') === false && strtolower($current_user_name) !== 'specialist') {
        $display_user_name = $current_user_name;
    } elseif (!empty($_SESSION['user_name']) && strpos($_SESSION['user_name'], '@') === false && strtolower($_SESSION['user_name']) !== 'specialist') {
        $display_user_name = $_SESSION['user_name'];
    } elseif (!empty($_SESSION['login_username']) && strpos($_SESSION['login_username'], '@') === false && strtolower($_SESSION['login_username']) !== 'specialist') {
        $display_user_name = $_SESSION['login_username'];
    } elseif (!empty($_SESSION['login_username'])) {
        $raw_un = $_SESSION['login_username'];
        $parts = explode('@', $raw_un);
        $display_user_name = ucwords(str_replace(['.', '_', '-'], ' ', $parts[0]));
    } else {
        $display_user_name = !empty($_SESSION['role']) ? $_SESSION['role'] : 'Specialist';
    }
}

// Cache valid name to session for performance
if (!empty($display_user_name) && empty($_SESSION['full_name']) && strpos($display_user_name, '@') === false && strtolower($display_user_name) !== 'specialist') {
    $_SESSION['full_name'] = $display_user_name;
}

if ($display_user_photo === '' && !empty($current_user_photo)) {
    $display_user_photo = $current_user_photo;
}

$header_dept_display = !empty($hod_department_name) ? $hod_department_name : ($specialist_display_dept_name ?? '');
if (empty($header_dept_display) && !empty($_SESSION['specialist_dept_name'])) {
    $header_dept_display = $_SESSION['specialist_dept_name'];
}
?>
<div class="flex items-center gap-3 shrink-0">
    <!-- Notification Bell -->
    <div class="relative">
        <button type="button" id="notificationBell"
            class="p-2.5 rounded-xl text-slate-500 hover:text-[#005af5] hover:bg-blue-50 transition relative flex items-center justify-center"
            aria-label="Notifications">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            </svg>
            <span id="notificationBadge"
                class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 flex items-center justify-center text-[10px] font-bold text-white bg-red-500 rounded-full hidden">0</span>
        </button>
        <div id="notificationPanel"
            class="hidden absolute left-0 top-full mt-2 w-[360px] max-h-[420px] bg-white/95 backdrop-blur-2xl border border-slate-200 rounded-xl shadow-xl z-50 flex flex-col overflow-hidden">
            <div class="p-3 border-b border-slate-100 flex justify-between items-center">
                <span class="font-semibold text-[#0a192f]">Notifications</span>
                <button type="button" id="notificationPanelClose"
                    class="p-1 text-slate-500 hover:text-[#0a192f]">✕</button>
            </div>
            <div id="notificationList" class="flex-1 overflow-y-auto p-2 space-y-2 min-h-[120px]">
                <p id="notificationLoading" class="text-slate-500 text-sm py-4 text-center">Loading…</p>
                <p id="notificationEmpty" class="text-slate-500 text-sm py-4 text-center hidden">No notifications</p>
            </div>
        </div>
    </div>

    <!-- Vertical Line Separator after Notification Bell -->
    <div class="h-6 border-l border-slate-300/80 mx-0.5"></div>

    <!-- User Full Name & Department -->
    <div class="text-left hidden sm:block">
        <p class="text-xs font-black text-slate-800 tracking-tight leading-tight">
            <?php echo htmlspecialchars($display_user_name); ?>
        </p>
        <?php if ($header_dept_display !== ''): ?>
            <p class="text-[0.65rem] font-bold text-blue-600 uppercase tracking-widest mt-0.5">
                🏢 <?php echo htmlspecialchars($header_dept_display); ?>
            </p>
        <?php endif; ?>
    </div>

    <!-- Profile Picture Icon (Bigger w-12 h-12) -->
    <a href="my_profile.php" title="My Profile" aria-label="My Profile" class="shrink-0">
        <?php if (!empty($display_user_photo)): ?>
            <div class="w-12 h-12 rounded-full bg-white border-2 border-white shadow-md overflow-hidden flex-shrink-0 hover:ring-2 hover:ring-blue-500/30 transition">
                <img src="<?php echo htmlspecialchars($display_user_photo, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
            </div>
        <?php else: ?>
            <div class="w-12 h-12 rounded-full bg-blue-600 border-2 border-white shadow-md flex items-center justify-center text-lg font-black text-white flex-shrink-0 hover:bg-blue-700 transition">
                <?php echo htmlspecialchars(strtoupper(substr($display_user_name, 0, 1))); ?>
            </div>
        <?php endif; ?>
    </a>
</div>

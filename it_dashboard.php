<?php
require_once __DIR__ . '/includes/session_init.php';

$allowed_role = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed_role) {
    header("Location: login.html");
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}

// Once-per-day attendance redirect for IT Support and Super Admin: first visit today without a punch-in sends them to My Attendance.
$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id > 0) {
    $today = date('Y-m-d');
    $tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
    if ($tbl && $tbl->num_rows > 0) {
        $stmt = $conn->prepare("SELECT 1 FROM staff_attendance WHERE user_id = ? AND attendance_date = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("is", $user_id, $today);
            $stmt->execute();
            $res = $stmt->get_result();
            $has_record = $res && $res->num_rows > 0;
            $stmt->close();
            if (!$has_record) {
                if (($_SESSION['attendance_redirected_today'] ?? '') !== $today) {
                    $_SESSION['attendance_redirected_today'] = $today;
                    header("Location: it_my_attendance.php");
                    exit;
                }
            }
        }
    }
}

// --- Database schema (ensure tables exist) ---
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
$conn->query("CREATE TABLE IF NOT EXISTS packages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    display_name VARCHAR(150) NOT NULL,
    price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    duration_info VARCHAR(100) NULL,
    category VARCHAR(50) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
$permission_seed = [
    'view_billing' => 'View Billing',
    'manage_billing' => 'Manage Billing',
    'manage_appointments' => 'Manage Appointments',
    'access_medical_notes' => 'Access Medical Notes',
    'view_reports' => 'View Reports',
    'manage_users' => 'Manage Users',
    'manage_packages' => 'Manage Packages',
    'view_system_logs' => 'View System Logs',
    'internship_coordinator' => 'Internship Co-ordinator Role',
    'mentor' => 'Mentor',
    'counsellor' => 'Counsellor',
    'people_allocated_to_department' => 'People Allocated to the Department',
    'appointment_requests' => 'Appointment Requests',
    'centre_head' => 'Centre Head',
];
foreach ($permission_seed as $p => $label) {
    $conn->query("INSERT IGNORE INTO permissions (name, display_label) VALUES ('" . $conn->real_escape_string($p) . "', '" . $conn->real_escape_string($label) . "')");
}
$cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr_cert || $cr_cert->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}
$cr = $conn->query("SHOW COLUMNS FROM users LIKE 'full_name'");
if (!$cr || $cr->num_rows === 0) $conn->query("ALTER TABLE users ADD COLUMN full_name VARCHAR(120) NULL DEFAULT NULL");
$cr2 = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
if (!$cr2 || $cr2->num_rows === 0) $conn->query("ALTER TABLE users ADD COLUMN suspended TINYINT(1) NOT NULL DEFAULT 0");

$success_msg = '';
$error_msg = '';

// --- Redirect params from send_intern_pre_eval_reminder.php ---
if (isset($_GET['email_error'])) {
    $error_msg = 'Could not send emails. Database or mail configuration error.';
} elseif (isset($_GET['emails_sent']) || isset($_GET['no_interns']) || isset($_GET['emails_failed'])) {
    $sent = (int)($_GET['emails_sent'] ?? 0);
    $failed = (int)($_GET['emails_failed'] ?? 0);
    if (isset($_GET['no_interns']) && $_GET['no_interns']) {
        $error_msg = 'No registered interns with valid email addresses found.';
    } elseif ($sent > 0) {
        $success_msg = 'Pre-evaluation reminder emails sent to ' . $sent . ' intern(s).' . ($failed > 0 ? ' ' . $failed . ' failed.' : '');
    } elseif ($failed > 0) {
        $error_msg = 'Failed to send some or all emails (' . $failed . ' failed). Check server mail config.';
    }
}

// --- Actions (Tab 1: User management) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_user'])) {
        $name = trim($_POST['new_name'] ?? '');
        $email = trim($_POST['new_email'] ?? '');
        $role = trim($_POST['new_role'] ?? '');
        $pass = $_POST['new_password'] ?? '';
        if ($name !== '' && $email !== '' && $role !== '' && $pass !== '') {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (username, password_hash, role, full_name) VALUES (?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("ssss", $email, $hash, $role, $name);
                if ($stmt->execute()) {
                    $uid = $conn->insert_id;
                    $stmt->close();
                    if (!empty($_POST['perm']) && is_array($_POST['perm'])) {
                        $ins = $conn->prepare("INSERT INTO user_permissions (user_id, permission_id) VALUES (?, ?)");
                        foreach ($_POST['perm'] as $pid) {
                            $pid = (int)$pid;
                            if ($pid > 0) {
                                $ins->bind_param("ii", $uid, $pid);
                                $ins->execute();
                            }
                        }
                        if ($ins) $ins->close();
                    }
                    $success_msg = "User created: $name ($email) as $role.";
                } else {
                    $error_msg = "Username may already exist for this role.";
                    $stmt->close();
                }
            } else {
                $error_msg = "Could not create user.";
            }
        } else {
            $error_msg = "Fill Name, Email, Role, and Password.";
        }
    } elseif (isset($_POST['reset_password_user_id'])) {
        $uid = (int)$_POST['reset_password_user_id'];
        $new_pass = $_POST['reset_password_value'] ?? '';
        if ($uid > 0 && $new_pass !== '') {
            $hash = password_hash($new_pass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("si", $hash, $uid);
                if ($stmt->execute()) $success_msg = "Password reset for user ID $uid.";
                $stmt->close();
            }
        } else {
            $error_msg = "Provide a new password.";
        }
    } elseif (isset($_POST['suspend_user_id'])) {
        $uid = (int)$_POST['suspend_user_id'];
        $suspend = (int)($_POST['suspend_value'] ?? 1);
        if ($uid > 0) {
            $stmt = $conn->prepare("UPDATE users SET suspended = ? WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("ii", $suspend, $uid);
                $stmt->execute();
                $stmt->close();
                $success_msg = $suspend ? "User suspended." : "User activated.";
            }
        }
    } elseif (isset($_POST['save_user_permissions'])) {
        $uid = (int)$_POST['save_user_permissions'];
        $conn->query("DELETE FROM user_permissions WHERE user_id = " . $uid);
        if (!empty($_POST['perm']) && is_array($_POST['perm'])) {
            $ins = $conn->prepare("INSERT INTO user_permissions (user_id, permission_id) VALUES (?, ?)");
            foreach ($_POST['perm'] as $pid) {
                $pid = (int)$pid;
                if ($pid > 0) {
                    $ins->bind_param("ii", $uid, $pid);
                    $ins->execute();
                }
            }
            if ($ins) $ins->close();
        }
        $success_msg = "Permissions saved for user ID $uid.";
    } elseif (isset($_POST['save_package'])) {
        $pkg_id = (int)($_POST['package_id'] ?? 0);
        $pname = trim($_POST['pkg_name'] ?? '');
        $pdisp = trim($_POST['pkg_display_name'] ?? '');
        $pprice = (float)($_POST['pkg_price'] ?? 0);
        $pdur = trim($_POST['pkg_duration_info'] ?? '');
        $pcat = trim($_POST['pkg_category'] ?? '');
        if ($pdisp !== '') {
            if ($pkg_id > 0) {
                $stmt = $conn->prepare("UPDATE packages SET name = ?, display_name = ?, price = ?, duration_info = ?, category = ? WHERE id = ?");
                if ($stmt) {
                    $stmt->bind_param("ssdssi", $pname, $pdisp, $pprice, $pdur, $pcat, $pkg_id);
                    $stmt->execute();
                    $stmt->close();
                    $success_msg = "Package updated.";
                }
            } else {
                $stmt = $conn->prepare("INSERT INTO packages (name, display_name, price, duration_info, category) VALUES (?, ?, ?, ?, ?)");
                if ($stmt) {
                    $stmt->bind_param("ssdss", $pname, $pdisp, $pprice, $pdur, $pcat);
                    $stmt->execute();
                    $stmt->close();
                    $success_msg = "Package added.";
                }
            }
        } else {
            $error_msg = "Display name required.";
        }
    }
}

$permissions_list = [];
$permissions_hidden_on_it = ['access_medical_notes', 'manage_appointments', 'manage_billing', 'manage_packages', 'manage_users', 'view_billing', 'view_reports', 'view_system_logs'];
$pr = $conn->query("SELECT id, name, display_label FROM permissions ORDER BY display_label");
if ($pr && $pr->num_rows > 0) {
    while ($row = $pr->fetch_assoc()) {
        if (!in_array($row['name'], $permissions_hidden_on_it, true)) {
            $permissions_list[] = $row;
        }
    }
}

$users_list = [];
$ur = $conn->query("SELECT id, username, full_name, role, created_at, COALESCE(suspended,0) AS suspended FROM users WHERE role != 'Interns' ORDER BY role, username");
if ($ur && $ur->num_rows > 0) {
    while ($row = $ur->fetch_assoc()) $users_list[] = $row;
}

$user_permissions_map = [];
$up_res = $conn->query("SELECT user_id, permission_id FROM user_permissions");
if ($up_res && $up_res->num_rows > 0) {
    while ($r = $up_res->fetch_assoc()) {
        $user_permissions_map[$r['user_id']][] = (int)$r['permission_id'];
    }
}

// Seed packages from counselling form if not already present
$counselling_packages = [
    ['name' => 'Physio_Consultation', 'display_name' => 'Physiotherapy Consultation', 'price' => 1000, 'duration_info' => 'Single session (Typically 60 min)', 'category' => 'Physio', 'sort_order' => 1],
    ['name' => 'Follow_up_Physio', 'display_name' => 'Follow-up Physio', 'price' => 800, 'duration_info' => 'Per session', 'category' => 'Physio', 'sort_order' => 2],
    ['name' => 'Rehab_1Week', 'display_name' => 'Rehab Package (1 Week)', 'price' => 5500, 'duration_info' => '7 sessions (1 per day)', 'category' => 'Physio', 'sort_order' => 3],
    ['name' => 'Rehab_15Day', 'display_name' => 'Rehab Package (15 Days)', 'price' => 11500, 'duration_info' => '14 sessions (1 per day)', 'category' => 'Physio', 'sort_order' => 4],
    ['name' => 'Rehab_1Month', 'display_name' => 'Rehab Package (1 Month)', 'price' => 21000, 'duration_info' => '16 sessions (1 per day)', 'category' => 'Physio', 'sort_order' => 5],
    ['name' => 'Biomechanics_Assessment', 'display_name' => 'Biomechanics Assessment', 'price' => 5000, 'duration_info' => 'Single assessment', 'category' => 'Biomechanics', 'sort_order' => 6],
    ['name' => 'Psychology_Testing', 'display_name' => 'Sports Psychology Testing', 'price' => 2000, 'duration_info' => 'Single session', 'category' => 'Psychology', 'sort_order' => 7],
    ['name' => 'SNC_1Day', 'display_name' => 'S&C Session (1 Day)', 'price' => 1000, 'duration_info' => '1 session', 'category' => 'S&C', 'sort_order' => 8],
    ['name' => 'SNC_1Month', 'display_name' => 'S&C Package (1 Month)', 'price' => 15000, 'duration_info' => '16 sessions', 'category' => 'S&C', 'sort_order' => 9],
    ['name' => 'SNC_3Month', 'display_name' => 'S&C Package (3 Month)', 'price' => 45000, 'duration_info' => '48 sessions (10% OFF)', 'category' => 'S&C', 'sort_order' => 10],
    ['name' => 'SNC_6Month', 'display_name' => 'S&C Package (6 Month)', 'price' => 90000, 'duration_info' => '96 sessions (20% OFF)', 'category' => 'S&C', 'sort_order' => 11],
    ['name' => 'Integrated_Performance', 'display_name' => 'Integrated Performance Package', 'price' => 20000, 'duration_info' => '16 S&C + 4 Physio + 8–12 Psychology sessions', 'category' => 'Integrated', 'sort_order' => 12],
    ['name' => 'Massage_1000_Per_Session', 'display_name' => 'Massage (₹1,000 per session)', 'price' => 1000, 'duration_info' => 'Per session', 'category' => 'Massage', 'sort_order' => 13],
];
$existing_pkg_names = [];
$chk_pk = $conn->query("SELECT name FROM packages");
if ($chk_pk && $chk_pk->num_rows > 0) {
    while ($row = $chk_pk->fetch_assoc()) $existing_pkg_names[$row['name']] = true;
}
$ins_pkg = $conn->prepare("INSERT INTO packages (name, display_name, price, duration_info, category, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
if ($ins_pkg) {
    foreach ($counselling_packages as $p) {
        if (!isset($existing_pkg_names[$p['name']])) {
            $ins_pkg->bind_param("ssdssi", $p['name'], $p['display_name'], $p['price'], $p['duration_info'], $p['category'], $p['sort_order']);
            $ins_pkg->execute();
            $existing_pkg_names[$p['name']] = true;
        }
    }
    $ins_pkg->close();
}

$packages_list = [];
$pk = $conn->query("SELECT id, name, display_name, price, duration_info, category, is_active FROM packages ORDER BY sort_order, display_name");
if ($pk && $pk->num_rows > 0) {
    while ($row = $pk->fetch_assoc()) $packages_list[] = $row;
}

// Error log (last 50 lines)
$error_log_path = ini_get('error_log');
if ($error_log_path === '' || !is_readable($error_log_path)) {
    $error_log_path = $_SERVER['DOCUMENT_ROOT'] . '/../logs/error_log';
}
if (!is_readable($error_log_path)) {
    $error_log_path = '';
}
$error_log_lines = [];
if ($error_log_path !== '') {
    $lines = @file($error_log_path);
    if ($lines !== false) {
        $error_log_lines = array_slice(array_map('rtrim', $lines), -50);
    }
}

$log_sub = isset($_GET['log_sub']) ? trim((string)$_GET['log_sub']) : 'diagnostic';
if (!in_array($log_sub, ['diagnostic', 'active_login'], true)) {
    $log_sub = 'diagnostic';
}
$usage_date_raw = trim((string)($_GET['usage_date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $usage_date_raw)) {
    $usage_date_raw = date('Y-m-d');
}
$usage_date_filter = $usage_date_raw;

$conn->query("CREATE TABLE IF NOT EXISTS user_daily_app_usage (
    user_id INT NOT NULL,
    usage_date DATE NOT NULL,
    first_seen_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    total_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, usage_date),
    KEY idx_usage_date (usage_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$active_login_rows = [];
if ($log_sub === 'active_login') {
    $st = $conn->prepare(
        "SELECT u.id, u.username, u.full_name, u.role, du.first_seen_at, du.last_seen_at, COALESCE(du.total_seconds, 0) AS total_seconds
         FROM users u
         LEFT JOIN user_daily_app_usage du ON du.user_id = u.id AND du.usage_date = ?
         WHERE u.role IN ('Super Admin', 'IT Support', 'Admin', 'Specialist', 'Admin/Frontdesk')
         ORDER BY FIELD(u.role, 'Super Admin', 'IT Support', 'Admin', 'Admin/Frontdesk', 'Specialist'), COALESCE(NULLIF(TRIM(u.full_name), ''), u.username)"
    );
    if ($st) {
        $st->bind_param('s', $usage_date_filter);
        $st->execute();
        $ar = $st->get_result();
        while ($ar && ($row = $ar->fetch_assoc())) {
            $active_login_rows[] = $row;
        }
        $st->close();
    }
}

/**
 * @param int $sec Total seconds (non-negative).
 */
function it_format_usage_hms(int $sec): string
{
    if ($sec < 0) {
        $sec = 0;
    }
    $h = intdiv($sec, 3600);
    $m = intdiv($sec % 3600, 60);
    $s = $sec % 60;
    return $h . ' h ' . $m . ' m ' . $s . ' s';
}

$roles_for_select = ['Super Admin', 'IT Support', 'Admin', 'Specialist', 'Centre Head', 'Frontdesk', 'Department Head', 'Athlete', 'Visitor', 'Coach'];

$tab_param = isset($_GET['tab']) ? trim($_GET['tab']) : 'users';
if (!in_array($tab_param, ['users', 'logs', 'packages'], true)) $tab_param = 'users';
$it_nav_active = $tab_param === 'users' ? 'user_access' : ($tab_param === 'logs' ? 'system_logs' : 'master_data');
$it_on_dashboard = true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>IT Control Panel – Super Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        .tab-panel { display: none; }
        .tab-panel.active { display: block; }
        .terminal-box { background: #f8fafc; border: 1px solid #e2e8f0; font-family: ui-monospace, monospace; font-size: 12px; color: #334155; }
    
        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php 
    $it_on_dashboard = true;
    $it_nav_active = 'user_access';
    if ($tab_param === 'packages') $it_nav_active = 'master_data';
    if ($tab_param === 'logs') $it_nav_active = 'system_logs';
    include __DIR__ . '/includes/it_sidebar.php'; 
    ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-10 relative p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-[#0a192f]">Systems Hub</h1>
                    <p class="text-slate-500 text-sm mt-1">Lifecycle distribution, permissions, and infrastructure metrics.</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2 items-center">
                <button type="button" data-tab="packages" class="it-tab px-5 py-2.5 rounded-xl font-bold text-xs uppercase tracking-widest transition-all <?php echo $tab_param === 'packages' ? 'bg-[#0a192f] text-white shadow-lg shadow-slate-200' : 'bg-white/80 text-slate-500 hover:bg-white border border-slate-100'; ?>">Master Data</button>
                <button type="button" data-tab="logs" class="it-tab px-5 py-2.5 rounded-xl font-bold text-xs uppercase tracking-widest transition-all <?php echo $tab_param === 'logs' ? 'bg-[#0a192f] text-white shadow-lg shadow-slate-200' : 'bg-white/80 text-slate-500 hover:bg-white border border-slate-100'; ?>">Diagnostic Logs</button>

                <!-- Notification bell (IT Support / Super Admin) -->
                <div class="relative ml-2">
                    <button type="button" id="notificationBell" class="p-2 rounded-lg text-slate-500 hover:text-[#005af5] hover:bg-white transition relative" aria-label="Notifications">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8a6 6 0 10-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 01-3.46 0"/>
                        </svg>
                        <span id="notificationBadge" class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 flex items-center justify-center text-[10px] font-bold text-white bg-red-500 rounded-full hidden">0</span>
                    </button>

                    <div id="notificationPanel" class="hidden absolute right-0 top-full mt-2 w-[360px] max-h-[420px] bg-white/95 backdrop-blur-2xl border border-slate-200 rounded-xl shadow-xl z-50 flex flex-col overflow-hidden">
                        <div class="p-3 border-b border-slate-200 flex items-center justify-between">
                            <p class="text-sm font-bold text-[#0a192f]">Notifications</p>
                            <button type="button" id="notificationPanelClose" class="p-1 text-slate-500 hover:text-[#0a192f]">✕</button>
                        </div>
                        <div id="notificationList" class="flex-1 overflow-y-auto p-2 space-y-2 min-h-[120px]">
                            <p id="notificationLoading" class="text-slate-500 text-sm py-4 text-center">Loading…</p>
                            <p id="notificationEmpty" class="text-slate-500 text-sm py-4 text-center hidden">No notifications</p>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6">
            <?php if ($success_msg): ?>
                <div class="mb-4 p-4 bg-green-900/30 border border-green-500/50 text-green-800 rounded-xl"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="mb-4 p-4 bg-red-900/30 border border-red-500/50 text-red-300 rounded-xl"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <!-- Tab 1: User Onboarding & Access Control -->
            <div id="panel-users" class="tab-panel <?php echo $tab_param === 'users' ? 'active' : ''; ?>">
                <div class="mb-6 bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
                    <h2 class="text-lg font-bold text-[#0a192f] border-b border-white/50 pb-2 mb-2">📧 Send email</h2>
                    <p class="text-slate-500 text-sm mb-4">Send the Intern Pre-Evaluation Reminder email to all registered interns (to their registered email address).</p>
                    <form method="post" action="send_intern_pre_eval_reminder.php" onsubmit="return confirm('Send pre-evaluation reminder to all registered interns?');">
                        <input type="hidden" name="send_intern_pre_eval" value="1">
                        <button type="submit" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white font-medium rounded-lg transition">Send Pre-Evaluation Reminder to All Interns</button>
                    </form>
                </div>
                <div class="space-y-8">
                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6 max-w-2xl">
                        <h2 class="text-lg font-bold text-[#0a192f] border-b border-white/50 pb-2 mb-4">Create new user</h2>
                        <form method="post" class="space-y-4">
                            <input type="hidden" name="create_user" value="1">
                            <div>
                                <label class="block text-slate-500 text-sm mb-1">Name</label>
                                <input type="text" name="new_name" required class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none" placeholder="Full name">
                            </div>
                            <div>
                                <label class="block text-slate-500 text-sm mb-1">Email (username)</label>
                                <input type="email" name="new_email" required class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none" placeholder="user@example.com">
                            </div>
                            <div>
                                <label class="block text-slate-500 text-sm mb-1">Role</label>
                                <select name="new_role" required class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none">
                                    <?php foreach ($roles_for_select as $r): ?>
                                        <option value="<?php echo htmlspecialchars($r); ?>"><?php echo htmlspecialchars($r); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-500 text-sm mb-1">Password</label>
                                <input type="password" name="new_password" required class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none" placeholder="••••••••">
                            </div>
                            <div>
                                <label class="block text-slate-500 text-sm mb-2">Permissions</label>
                                <div class="flex flex-wrap gap-3">
                                    <?php foreach ($permissions_list as $p): ?>
                                        <label class="flex items-center gap-2 text-sm text-slate-600">
                                            <input type="checkbox" name="perm[]" value="<?php echo (int)$p['id']; ?>" class="rounded text-blue-500">
                                            <?php echo htmlspecialchars($p['display_label']); ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <button type="submit" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white font-medium rounded-lg transition">Create user</button>
                        </form>
                    </div>

                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                        <div class="p-4 border-b border-white/50">
                            <h2 class="text-lg font-bold text-[#0a192f]">All users</h2>
                            <p class="text-slate-500 text-sm mt-1 mb-4">Reset password, suspend, or edit permissions.</p>
                            <div class="flex flex-wrap items-center gap-4">
                                <div class="flex items-center gap-2">
                                    <label for="user-role-filter" class="text-slate-500 text-sm whitespace-nowrap">Role</label>
                                    <select id="user-role-filter" class="px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm">
                                        <option value="">All roles</option>
                                        <?php foreach ($roles_for_select as $r): ?>
                                            <option value="<?php echo htmlspecialchars($r); ?>"><?php echo htmlspecialchars($r); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="flex items-center gap-2 flex-1 min-w-[200px] max-w-md">
                                    <label for="user-search" class="text-slate-500 text-sm whitespace-nowrap">Search</label>
                                    <input type="text" id="user-search" placeholder="Search by name or email…" class="flex-1 px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-500 focus:ring-2 focus:ring-blue-500 outline-none text-sm">
                                </div>
                            </div>
                        </div>
                        <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 uppercase tracking-wider sticky top-0">
                                    <tr>
                                        <th class="p-3 font-medium">User</th>
                                        <th class="p-3 font-medium">Role</th>
                                        <th class="p-3 font-medium text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="all-users-tbody" class="divide-y divide-white/50">
                                    <?php foreach ($users_list as $u):
                                        $display_name = $u['full_name'] ?: $u['username'];
                                        $search_text = strtolower($display_name . ' ' . $u['username']);
                                    ?>
                                    <tr class="hover:bg-white/80 user-row" data-role="<?php echo htmlspecialchars($u['role']); ?>" data-search="<?php echo htmlspecialchars($search_text); ?>">
                                        <td class="p-3">
                                            <span class="font-medium text-[#0a192f]"><?php echo htmlspecialchars($display_name); ?></span>
                                            <?php if (!empty($u['suspended'])): ?>
                                                <span class="ml-2 text-xs bg-red-900/50 text-red-300 px-2 py-0.5 rounded">Suspended</span>
                                            <?php endif; ?>
                                            <br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($u['username']); ?></span>
                                        </td>
                                        <td class="p-3 text-slate-600"><?php echo htmlspecialchars($u['role']); ?></td>
                                        <td class="p-3 text-right space-x-2">
                                            <button type="button" onclick="openResetPwd(<?php echo (int)$u['id']; ?>, '<?php echo htmlspecialchars(addslashes($u['username'])); ?>')" class="text-xs px-2 py-1 rounded bg-[#005af5]/80 hover:bg-blue-700 text-white">Reset password</button>
                                            <form method="post" class="inline" onsubmit="return confirm('Suspend or activate this user?');">
                                                <input type="hidden" name="suspend_user_id" value="<?php echo (int)$u['id']; ?>">
                                                <input type="hidden" name="suspend_value" value="<?php echo !empty($u['suspended']) ? '0' : '1'; ?>">
                                                <button type="submit" class="text-xs px-2 py-1 rounded <?php echo !empty($u['suspended']) ? 'bg-green-600/80 hover:bg-green-500' : 'bg-red-600/80 hover:bg-red-500'; ?> text-[#0a192f]"><?php echo !empty($u['suspended']) ? 'Activate' : 'Suspend'; ?></button>
                                            </form>
                                            <button type="button" onclick="openEditPerm(<?php echo (int)$u['id']; ?>, '<?php echo htmlspecialchars(addslashes($u['full_name'] ?: $u['username'])); ?>', <?php echo json_encode($user_permissions_map[$u['id']] ?? []); ?>)" class="text-xs px-2 py-1 rounded bg-blue-600/80 hover:bg-blue-500 text-[#0a192f]">Edit permissions</button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p id="all-users-none" class="hidden p-4 text-slate-500 text-sm text-center">No users match the filter.</p>
                    </div>
                </div>
            </div>

            <!-- Tab 2: System Logs (sub-tabs: Diagnostic / Active Login) -->
            <div id="panel-logs" class="tab-panel <?php echo $tab_param === 'logs' ? 'active' : ''; ?>">
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                    <div class="p-4 border-b border-white/50 flex flex-wrap gap-2 items-center">
                        <a href="it_dashboard.php?tab=logs&amp;log_sub=diagnostic" class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?php echo $log_sub === 'diagnostic' ? 'bg-[#0a192f] text-white shadow' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'; ?>">System Logs &amp; Troubleshooting</a>
                        <a href="it_dashboard.php?tab=logs&amp;log_sub=active_login&amp;usage_date=<?php echo htmlspecialchars(urlencode($usage_date_filter), ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?php echo $log_sub === 'active_login' ? 'bg-[#0a192f] text-white shadow' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'; ?>">Active Login</a>
                    </div>

                    <?php if ($log_sub === 'diagnostic'): ?>
                    <div class="p-4 border-b border-white/50 flex items-center justify-between flex-wrap gap-2">
                        <h2 class="text-lg font-bold text-[#0a192f]">PHP error log (last 50 lines)</h2>
                        <span class="text-slate-500 text-sm">Last 50 lines · <?php echo $error_log_path ? htmlspecialchars($error_log_path) : 'Log file not readable'; ?></span>
                    </div>
                    <div class="terminal-box p-4 min-h-[400px] max-h-[70vh] overflow-auto rounded-b-2xl">
                        <pre class="text-slate-600 whitespace-pre-wrap break-all m-0"><?php
                        if (empty($error_log_lines)) {
                            echo $error_log_path === '' ? "Error log path not configured or file not readable. Set error_log in php.ini or ensure file exists." : "Could not read file or file is empty.";
                        } else {
                            echo htmlspecialchars(implode("\n", $error_log_lines));
                        }
                        ?></pre>
                    </div>
                    <?php else: ?>
                    <div class="p-4 md:p-6 border-b border-white/50">
                        <h2 class="text-lg font-bold text-[#0a192f] mb-1">Active Login</h2>
                        <p class="text-slate-500 text-sm mb-4">Estimated time in the application per day for staff accounts (capped between requests). Data accumulates as users use the system.</p>
                        <form method="get" class="flex flex-wrap items-end gap-3 mb-2">
                            <input type="hidden" name="tab" value="logs">
                            <input type="hidden" name="log_sub" value="active_login">
                            <div>
                                <label for="usage_date" class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-1">Date</label>
                                <input type="date" id="usage_date" name="usage_date" value="<?php echo htmlspecialchars($usage_date_filter, ENT_QUOTES, 'UTF-8'); ?>" class="px-3 py-2 border border-slate-300 rounded-lg text-[#0a192f] text-sm">
                            </div>
                            <button type="submit" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg text-sm font-semibold">Apply</button>
                        </form>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-50/50 text-slate-500 uppercase tracking-wider text-xs">
                                <tr>
                                    <th class="p-3 md:p-4 font-medium">User</th>
                                    <th class="p-3 md:p-4 font-medium">Role</th>
                                    <th class="p-3 md:p-4 font-medium">Usage time</th>
                                    <th class="p-3 md:p-4 font-medium">First activity</th>
                                    <th class="p-3 md:p-4 font-medium">Last activity</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($active_login_rows as $alr):
                                    $secs = (int)($alr['total_seconds'] ?? 0);
                                    $disp = trim((string)($alr['full_name'] ?? ''));
                                    if ($disp === '' || strpos($disp, '@') !== false) {
                                        $disp = (string)($alr['username'] ?? '');
                                    }
                                    $role_disp = (string)($alr['role'] ?? '');
                                    if ($role_disp === 'Admin/Frontdesk') {
                                        $role_disp = 'Admin / Frontdesk';
                                    }
                                ?>
                                <tr class="hover:bg-slate-50/80">
                                    <td class="p-3 md:p-4 text-[#0a192f] font-medium"><?php echo htmlspecialchars($disp !== '' ? $disp : '—'); ?><br><span class="text-xs text-slate-400 font-normal"><?php echo htmlspecialchars((string)($alr['username'] ?? '')); ?></span></td>
                                    <td class="p-3 md:p-4 text-slate-700"><?php echo htmlspecialchars($role_disp); ?></td>
                                    <td class="p-3 md:p-4 font-mono text-slate-800"><?php echo htmlspecialchars(it_format_usage_hms($secs)); ?></td>
                                    <td class="p-3 md:p-4 text-slate-600 whitespace-nowrap"><?php echo !empty($alr['first_seen_at']) ? htmlspecialchars((string)$alr['first_seen_at']) : '—'; ?></td>
                                    <td class="p-3 md:p-4 text-slate-600 whitespace-nowrap"><?php echo !empty($alr['last_seen_at']) ? htmlspecialchars((string)$alr['last_seen_at']) : '—'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($active_login_rows)): ?>
                                <tr><td colspan="5" class="p-8 text-center text-slate-500">No matching users found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tab 3: Master Data (Packages) -->
            <div id="panel-packages" class="tab-panel <?php echo $tab_param === 'packages' ? 'active' : ''; ?>">
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                    <div class="p-4 border-b border-white/50 flex flex-wrap items-center justify-between gap-4">
                        <h2 class="text-lg font-bold text-[#0a192f]">Packages & Pricing</h2>
                        <button type="button" onclick="openPackageModal(0)" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg font-medium transition">+ Add package</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 uppercase tracking-wider">
                                <tr>
                                    <th class="p-3 font-medium">Display name</th>
                                    <th class="p-3 font-medium">Name (slug)</th>
                                    <th class="p-3 font-medium">Price</th>
                                    <th class="p-3 font-medium">Duration</th>
                                    <th class="p-3 font-medium">Category</th>
                                    <th class="p-3 font-medium text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50">
                                <?php foreach ($packages_list as $pkg): ?>
                                <tr class="hover:bg-white/80">
                                    <td class="p-3 font-medium text-[#0a192f]"><?php echo htmlspecialchars($pkg['display_name']); ?></td>
                                    <td class="p-3 text-slate-500"><?php echo htmlspecialchars($pkg['name']); ?></td>
                                    <td class="p-3 text-slate-600">₹<?php echo number_format($pkg['price'], 2); ?></td>
                                    <td class="p-3 text-slate-500"><?php echo htmlspecialchars($pkg['duration_info'] ?? '—'); ?></td>
                                    <td class="p-3 text-slate-500"><?php echo htmlspecialchars($pkg['category'] ?? '—'); ?></td>
                                    <td class="p-3 text-right">
                                        <button type="button" onclick="openPackageModal(<?php echo (int)$pkg['id']; ?>, '<?php echo htmlspecialchars(addslashes($pkg['name'])); ?>', '<?php echo htmlspecialchars(addslashes($pkg['display_name'])); ?>', '<?php echo htmlspecialchars($pkg['price']); ?>', '<?php echo htmlspecialchars(addslashes($pkg['duration_info'] ?? '')); ?>', '<?php echo htmlspecialchars(addslashes($pkg['category'] ?? '')); ?>')" class="text-xs px-2 py-1 rounded bg-slate-600 hover:bg-slate-500 text-[#0a192f]">Edit</button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($packages_list)): ?>
                                <tr><td colspan="6" class="p-8 text-center text-slate-500">No packages yet. Add one above.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Reset password modal -->
    <div id="resetPwdModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="document.getElementById('resetPwdModal').classList.add('hidden')"></div>
            <div class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-md p-6">
                <h3 class="text-lg font-bold text-[#0a192f] mb-2">Reset password</h3>
                <p id="resetPwdUser" class="text-slate-500 text-sm mb-4"></p>
                <form method="post" id="resetPwdForm">
                    <input type="hidden" name="reset_password_user_id" id="resetPwdUserId" value="">
                    <input type="password" name="reset_password_value" required placeholder="New password" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] mb-4 focus:ring-2 focus:ring-blue-500 outline-none">
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="document.getElementById('resetPwdModal').classList.add('hidden')" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-white/80">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg">Reset</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit permissions modal -->
    <div id="editPermModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="document.getElementById('editPermModal').classList.add('hidden')"></div>
            <div class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-md p-6">
                <h3 class="text-lg font-bold text-[#0a192f] mb-2">Edit permissions</h3>
                <p id="editPermUser" class="text-slate-500 text-sm mb-4"></p>
                <form method="post" id="editPermForm">
                    <input type="hidden" name="save_user_permissions" id="editPermUserId" value="">
                    <div class="flex flex-wrap gap-3 mb-4" id="editPermCheckboxes"></div>
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="document.getElementById('editPermModal').classList.add('hidden')" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-white/80">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Package add/edit modal -->
    <div id="packageModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="document.getElementById('packageModal').classList.add('hidden')"></div>
            <div class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-md p-6">
                <h3 class="text-lg font-bold text-[#0a192f] mb-4" id="packageModalTitle">Add package</h3>
                <form method="post" id="packageForm">
                    <input type="hidden" name="save_package" value="1">
                    <input type="hidden" name="package_id" id="packageId" value="0">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Display name</label>
                            <input type="text" name="pkg_display_name" id="pkgDisplayName" required class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Name (slug)</label>
                            <input type="text" name="pkg_name" id="pkgName" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none" placeholder="e.g. rehab_1week">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Price (₹)</label>
                            <input type="number" name="pkg_price" id="pkgPrice" step="0.01" min="0" value="0" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Duration info</label>
                            <input type="text" name="pkg_duration_info" id="pkgDuration" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none" placeholder="e.g. 7 sessions">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Category</label>
                            <input type="text" name="pkg_category" id="pkgCategory" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none" placeholder="physio, snc, psych">
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 mt-6">
                        <button type="button" onclick="document.getElementById('packageModal').classList.add('hidden')" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-white/80">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var panels = document.querySelectorAll('.tab-panel');
        var tabs = document.querySelectorAll('.it-tab');
        function showTab(tabId) {
            panels.forEach(function(p) {
                p.classList.remove('active');
                if (p.id === 'panel-' + tabId) p.classList.add('active');
            });
            tabs.forEach(function(t) {
                t.classList.remove('bg-blue-600/20', 'border-blue-500/50', 'text-blue-800');
                t.classList.add('text-slate-500');
                if (t.dataset.tab === tabId) {
                    t.classList.remove('text-slate-500');
                    t.classList.add('bg-blue-600/20', 'border', 'border-blue-500/50', 'text-blue-800');
                }
            });
        }
        tabs.forEach(function(t) {
            t.addEventListener('click', function() {
                var tabId = this.dataset.tab;
                showTab(tabId);
                if (window.history && window.history.replaceState) {
                    var url = new URL(window.location.href);
                    url.searchParams.set('tab', tabId);
                    window.history.replaceState({}, '', url.toString());
                }
            });
        });
        var initialTab = <?php echo json_encode($tab_param); ?>;
        if (initialTab) showTab(initialTab);

        function filterAllUsers() {
            var roleFilter = document.getElementById('user-role-filter');
            var searchInput = document.getElementById('user-search');
            var rows = document.querySelectorAll('#all-users-tbody tr.user-row');
            var noneEl = document.getElementById('all-users-none');
            if (!roleFilter || !searchInput || !rows.length) return;
            var role = (roleFilter.value || '').trim().toLowerCase();
            var search = (searchInput.value || '').trim().toLowerCase();
            var visible = 0;
            rows.forEach(function(tr) {
                var r = (tr.getAttribute('data-role') || '').toLowerCase();
                var s = (tr.getAttribute('data-search') || '').toLowerCase();
                var roleMatch = !role || r === role;
                var searchMatch = !search || s.indexOf(search) !== -1;
                var show = roleMatch && searchMatch;
                tr.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            if (noneEl) noneEl.classList.toggle('hidden', visible > 0);
        }
        var roleFilterEl = document.getElementById('user-role-filter');
        var searchEl = document.getElementById('user-search');
        if (roleFilterEl) roleFilterEl.addEventListener('change', filterAllUsers);
        if (searchEl) searchEl.addEventListener('input', filterAllUsers);

        window.openResetPwd = function(uid, uname) {
            document.getElementById('resetPwdUserId').value = uid;
            document.getElementById('resetPwdUser').textContent = 'User: ' + uname;
            document.getElementById('resetPwdModal').classList.remove('hidden');
        };
        window.openEditPerm = function(uid, label, selectedIds) {
            document.getElementById('editPermUserId').value = uid;
            document.getElementById('editPermUser').textContent = 'User: ' + label;
            var container = document.getElementById('editPermCheckboxes');
            container.innerHTML = '';
            var perms = <?php echo json_encode($permissions_list); ?>;
            perms.forEach(function(p) {
                var lab = document.createElement('label');
                lab.className = 'flex items-center gap-2 text-sm text-slate-600';
                var cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.name = 'perm[]';
                cb.value = p.id;
                cb.className = 'rounded text-blue-500';
                if (selectedIds.indexOf(parseInt(p.id, 10)) !== -1) cb.checked = true;
                lab.appendChild(cb);
                lab.appendChild(document.createTextNode(p.display_label));
                container.appendChild(lab);
            });
            document.getElementById('editPermModal').classList.remove('hidden');
        };
        window.openPackageModal = function(id, name, displayName, price, duration, category) {
            document.getElementById('packageId').value = id || 0;
            document.getElementById('pkgName').value = name || '';
            document.getElementById('pkgDisplayName').value = displayName || '';
            document.getElementById('pkgPrice').value = price || '0';
            document.getElementById('pkgDuration').value = duration || '';
            document.getElementById('pkgCategory').value = category || '';
            document.getElementById('packageModalTitle').textContent = id ? 'Edit package' : 'Add package';
            document.getElementById('packageModal').classList.remove('hidden');
        };
    })();

    // Notifications UI (same flow as Specialist dashboard)
    (function() {
        var bell = document.getElementById('notificationBell');
        var badge = document.getElementById('notificationBadge');
        var panel = document.getElementById('notificationPanel');
        var listEl = document.getElementById('notificationList');
        var loadingEl = document.getElementById('notificationLoading');
        var emptyEl = document.getElementById('notificationEmpty');
        var closeBtn = document.getElementById('notificationPanelClose');
        if (!bell || !badge || !panel || !listEl || !loadingEl || !emptyEl) return;

        var cachedMessages = [];

        function markRead(messageId, source, onDone) {
            var form = new FormData();
            form.append('message_id', messageId);
            form.append('source', source || 'system');
            var xhr = new XMLHttpRequest();
            xhr.open('POST', 'api_mark_message_read.php');
            xhr.onload = function() { if (onDone) onDone(); };
            xhr.onerror = function() { if (onDone) onDone(); };
            xhr.send(form);
        }

        function renderList() {
            if (loadingEl) loadingEl.classList.add('hidden');

            listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });

            if (!cachedMessages || cachedMessages.length === 0) {
                emptyEl.classList.remove('hidden');
                return;
            }
            emptyEl.classList.add('hidden');

            cachedMessages.forEach(function(msg) {
                var isUnread = !msg.read_at;
                var src = msg.source || 'system';
                var div = document.createElement('div');
                div.className = 'notif-item p-3 rounded-lg border ' + (isUnread ? 'bg-blue-50 border-blue-200' : 'bg-white border-slate-200');
                div.setAttribute('data-id', msg.id);
                div.setAttribute('data-source', src);

                var bodyShort = (msg.body || '').replace(/</g, '&lt;').substring(0, 120) + (msg.body && msg.body.length > 120 ? '…' : '');
                var bodyFull = (msg.body || '').replace(/</g, '&lt;').replace(/\n/g, '<br>');
                var readBtnHtml = isUnread
                    ? '<button type="button" class="notif-read-btn mt-2 px-3 py-1 rounded-lg bg-[#005af5] text-white text-xs font-bold hover:bg-blue-700">Read</button>'
                    : '';

                div.innerHTML =
                    '<p class="font-medium text-[#0a192f] text-sm">' + (msg.subject || 'No subject').replace(/</g, '&lt;') + '</p>' +
                    '<p class="notif-body-short text-slate-500 text-xs mt-1">' + bodyShort + '</p>' +
                    '<p class="notif-body-full text-slate-500 text-xs mt-1 hidden whitespace-pre-wrap">' + bodyFull + '</p>' +
                    '<p class="text-slate-500 text-xs mt-1">' + (msg.sender_name || '').replace(/</g, '&lt;') + ' · ' + (msg.created_at || '').replace(/</g, '&lt;') + '</p>' +
                    readBtnHtml;

                div.style.cursor = 'pointer';
                div.addEventListener('click', function(ev) {
                    if (ev.target && ev.target.classList && ev.target.classList.contains('notif-read-btn')) return;
                    var shortP = div.querySelector('.notif-body-short');
                    var fullP = div.querySelector('.notif-body-full');
                    if (shortP && fullP) {
                        if (fullP.classList.contains('hidden')) {
                            shortP.classList.add('hidden');
                            fullP.classList.remove('hidden');
                        } else {
                            shortP.classList.remove('hidden');
                            fullP.classList.add('hidden');
                        }
                    }
                });

                var readBtn = div.querySelector('.notif-read-btn');
                if (readBtn) {
                    readBtn.addEventListener('click', function(ev) {
                        ev.stopPropagation();
                        markRead(msg.id, src, function() {
                            fetchNotifications();
                        });
                    });
                }

                listEl.appendChild(div);
            });
        }

        function fetchNotifications() {
            if (loadingEl) loadingEl.classList.remove('hidden');
            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'api_get_notifications.php');
            xhr.onload = function() {
                if (xhr.status !== 200) return;
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (!data.ok) return;
                    cachedMessages = data.messages || [];
                    var unread = data.unread_count || 0;
                    if (unread > 0) {
                        badge.textContent = unread > 99 ? '99+' : String(unread);
                        badge.classList.remove('hidden');
                    } else {
                        badge.classList.add('hidden');
                    }
                    renderList();
                } catch (e) {}
            };
            xhr.send();
        }

        bell.addEventListener('click', function(e) {
            e.stopPropagation();
            panel.classList.toggle('hidden');
            fetchNotifications();
        });
        if (closeBtn) closeBtn.addEventListener('click', function() { panel.classList.add('hidden'); });

        document.addEventListener('click', function(e) {
            if (!panel || panel.classList.contains('hidden')) return;
            if (!panel.contains(e.target) && !bell.contains(e.target)) panel.classList.add('hidden');
        });

        setInterval(fetchNotifications, 30000);
        fetchNotifications();
    })();
    </script>




</body>
</html>
<?php $conn->close(); ?>




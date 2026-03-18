<?php
require_once __DIR__ . '/includes/session_init.php';

$allowed_role = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed_role) {
    header('Location: login.html');
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}

// Ensure columns exist for athlete/visitor onboarding
$cr_reg = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
if (!$cr_reg || $cr_reg->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN registration_id INT NULL DEFAULT NULL");
}
$col_disp = $conn->query("SHOW COLUMNS FROM users LIKE 'password_display'");
if (!$col_disp || $col_disp->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN password_display VARCHAR(255) NULL DEFAULT NULL");
}
$has_password_display = $col_disp && $col_disp->num_rows > 0;
$sel_password = $has_password_display ? ", u.password_display" : "";
$sel_user_id = ", u.id AS user_id";

$onboard_msg = '';
$resend_msg = '';

// Handle Resend welcome email (for already onboarded users)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend']) && isset($_POST['registration_id'])) {
    $rid = (int) $_POST['registration_id'];
    if ($rid > 0) {
        $reg = $conn->prepare("SELECT id, full_name, email, LOWER(TRIM(COALESCE(category,''))) AS cat FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor')");
        if ($reg) {
            $reg->bind_param("i", $rid);
            $reg->execute();
            $reg->bind_result($reg_id, $reg_full_name, $reg_email, $reg_cat);
            if ($reg->fetch()) {
                $reg->close();
                $email_trim = trim($reg_email ?? '');
                $pwd = 'qwerty123';
                if ($has_password_display) {
                    $user = $conn->prepare("SELECT password_display FROM users WHERE registration_id = ? AND role IN ('Athlete', 'Visitor') LIMIT 1");
                    if ($user) {
                        $user->bind_param("i", $rid);
                        $user->execute();
                        $user->bind_result($pwd_disp);
                        if ($user->fetch() && isset($pwd_disp) && $pwd_disp !== null && $pwd_disp !== '') {
                            $pwd = $pwd_disp;
                        }
                        $user->close();
                    }
                }
                if ($email_trim !== '' && filter_var($email_trim, FILTER_VALIDATE_EMAIL)) {
                    require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
                    if (function_exists('build_athlete_welcome_email_body') && function_exists('send_ilitmysport_mail')) {
                        $welcome_subject = 'Welcome to Centre for Sports Science! Your Account is Ready ⚡';
                        $welcome_body = build_athlete_welcome_email_body($reg_full_name, $email_trim, $pwd, 'https://ilitmysport.com/login.html');
                        if (send_ilitmysport_mail($email_trim, $welcome_subject, $welcome_body, 'info')) {
                            $resend_msg = 'success';
                        } else {
                            $resend_msg = 'error';
                        }
                    } else {
                        $resend_msg = 'error';
                    }
                } else {
                    $resend_msg = 'error';
                }
            } else {
                $reg->close();
            }
        }
    }
    if ($resend_msg === '') $resend_msg = 'error';
    header('Location: it_athlete_visitors.php?resend=' . $resend_msg);
    exit;
}

// Handle Onboard action (create user + send Welcome email from info@)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['onboard']) && isset($_POST['registration_id'])) {
    $rid = (int) $_POST['registration_id'];
    if ($rid > 0) {
        $reg = $conn->prepare("SELECT id, full_name, email, LOWER(TRIM(COALESCE(category,''))) AS cat FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor')");
        if ($reg) {
            $reg->bind_param("i", $rid);
            $reg->execute();
            $reg->bind_result($reg_id, $reg_full_name, $reg_email, $reg_cat);
            if ($reg->fetch()) {
                $reg->close();
                $email_trim = trim($reg_email ?? '');
                $user_role = ($reg_cat ?? '') === 'visitor' ? 'Visitor' : 'Athlete';
                $already = false;

                // Check if a user already exists for this email+role; if so, link registration_id instead of inserting duplicate
                if ($email_trim !== '' && filter_var($email_trim, FILTER_VALIDATE_EMAIL)) {
                    $existing = $conn->prepare("SELECT id, registration_id FROM users WHERE username = ? AND role = ? LIMIT 1");
                    if ($existing) {
                        $existing->bind_param("ss", $email_trim, $user_role);
                        $existing->execute();
                        $existing->bind_result($ex_id, $ex_reg_id);
                        if ($existing->fetch()) {
                            $already = true;
                            // If this existing account isn't linked to a registration yet, update it
                            if ((int)$ex_reg_id === 0) {
                                $existing->close();
                                $upd = $conn->prepare("UPDATE users SET registration_id = ?, password_display = ? WHERE id = ?");
                                if ($upd) {
                                    $default_password = 'qwerty123';
                                    $upd->bind_param("isi", $rid, $default_password, $ex_id);
                                    $upd->execute();
                                    $upd->close();
                                }
                            } else {
                                $existing->close();
                            }
                        } else {
                            $existing->close();
                        }
                    }
                }

                if (!$already && $email_trim !== '' && filter_var($email_trim, FILTER_VALIDATE_EMAIL)) {
                    $default_password = 'qwerty123';
                    $password_hash = password_hash($default_password, PASSWORD_DEFAULT);
                    $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, registration_id, password_display) VALUES (?, ?, ?, ?, ?)");
                    if ($ins) {
                        $ins->bind_param("sssis", $email_trim, $password_hash, $user_role, $rid, $default_password);
                        if ($ins->execute()) {
                            $ins->close();
                            $email_sent = false;
                            require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
                            if (function_exists('build_athlete_welcome_email_body') && function_exists('send_ilitmysport_mail')) {
                                $welcome_subject = 'Welcome to Centre for Sports Science! Your Account is Ready ⚡';
                                $welcome_body = build_athlete_welcome_email_body($reg_full_name, $email_trim, $default_password, 'https://ilitmysport.com/login.html');
                                $email_sent = send_ilitmysport_mail($email_trim, $welcome_subject, $welcome_body, 'info');
                            }
                            $onboard_msg = $email_sent ? 'success' : 'success_no_email';
                        } else {
                            $ins->close();
                            $onboard_msg = 'error';
                        }
                    } else {
                        $onboard_msg = 'error';
                    }
                } else {
                    $onboard_msg = $already ? 'already' : 'error';
                }
            } else {
                $reg->close();
            }
        }
    }
    header('Location: it_athlete_visitors.php?onboard=' . $onboard_msg);
    exit;
}

// Read flash message from redirect (after possible redirect from POST)
if (isset($_GET['onboard'])) {
    $o = $_GET['onboard'];
    $onboard_msg = ($o === 'success') ? 'success' : (($o === 'success_no_email') ? 'success_no_email' : (($o === 'already') ? 'already' : 'error'));
}
if (isset($_GET['resend'])) {
    $resend_msg = ($_GET['resend'] === 'success') ? 'success' : 'error';
}

// Athlete, Special Athlete, Visitor: from registrations, left join users for credentials
$sql = "SELECT r.id, r.full_name, r.email, r.reg_date, LOWER(TRIM(COALESCE(r.category,''))) AS cat, u.username" . $sel_password . $sel_user_id . "
        FROM registrations r
        LEFT JOIN users u ON u.registration_id = r.id AND u.role IN ('Athlete', 'Visitor')
        WHERE LOWER(TRIM(COALESCE(r.category,''))) IN ('athlete', 'special_athlete', 'visitor')
        ORDER BY r.reg_date DESC, r.id DESC";
$res = $conn->query($sql);
$rows = [];
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
}
$conn->close();

function formatCategory($cat) {
    if ($cat === 'special_athlete') return 'Special Athlete';
    if ($cat === 'athlete') return 'Athlete';
    if ($cat === 'visitor') return 'Visitor';
    return ucwords(str_replace('_', ' ', $cat));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Athlete / Visitors – IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: #e2e8f0; font-family: ui-sans-serif, system-ui, sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    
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

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


    <?php $it_nav_active = 'athlete_visitors'; $it_on_dashboard = false; require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-slate-800 border-b border-slate-700 px-6 py-4 flex-shrink-0 flex justify-between items-center">
            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden flex-shrink-0 mr-2 text-gray-400 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            
            <div>
                <h1 class="text-2xl font-bold text-white">Athlete / Visitors</h1>
                <p class="text-slate-400 text-sm mt-1">Registered Athletes, Special Athletes and Visitors with login credentials (Name, Username, Password).</p>
            </div>
            <a href="it_dashboard.php" class="px-4 py-2 bg-slate-600 hover:bg-slate-500 text-white rounded-lg font-medium transition">← Back to IT Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6">
            <?php if ($onboard_msg === 'success'): ?>
                <div class="mb-4 p-4 bg-green-900/30 border border-green-500/50 text-green-300 rounded-xl">User onboarded successfully. Welcome email with login credentials has been sent.</div>
            <?php elseif ($onboard_msg === 'success_no_email'): ?>
                <div class="mb-4 p-4 bg-amber-900/30 border border-amber-500/50 text-amber-300 rounded-xl">User onboarded, but the welcome email could not be sent (check server mail config). Use <strong>Resend email</strong> below to try again.</div>
            <?php elseif ($onboard_msg === 'already'): ?>
                <div class="mb-4 p-4 bg-amber-900/30 border border-amber-500/50 text-amber-300 rounded-xl">This person is already onboarded.</div>
            <?php elseif ($onboard_msg === 'error'): ?>
                <div class="mb-4 p-4 bg-red-900/30 border border-red-500/50 text-red-300 rounded-xl">Onboarding failed. Please check email and try again.</div>
            <?php endif; ?>
            <?php if ($resend_msg === 'success'): ?>
                <div class="mb-4 p-4 bg-green-900/30 border border-green-500/50 text-green-300 rounded-xl">Welcome email has been resent successfully.</div>
            <?php elseif ($resend_msg === 'error'): ?>
                <div class="mb-4 p-4 bg-red-900/30 border border-red-500/50 text-red-300 rounded-xl">Failed to resend welcome email. Check server mail config.</div>
            <?php endif; ?>
            <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-slate-700/50 text-slate-300 text-sm uppercase tracking-wider">
                            <tr>
                                <th class="p-4 font-semibold">Name</th>
                                <th class="p-4 font-semibold">Category</th>
                                <th class="p-4 font-semibold">Username</th>
                                <th class="p-4 font-semibold">Password</th>
                                <th class="p-4 font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-700">
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="5" class="p-8 text-center text-slate-500">No Athlete / Special Athlete / Visitor registrations found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r): ?>
                                    <?php $is_onboarded = !empty($r['user_id']); ?>
                                    <tr class="hover:bg-slate-700/30">
                                        <td class="p-4 text-white font-medium"><?php echo htmlspecialchars($r['full_name'] ?? '—'); ?></td>
                                        <td class="p-4 text-slate-300"><?php echo htmlspecialchars(formatCategory($r['cat'] ?? '')); ?></td>
                                        <td class="p-4 text-slate-300"><?php echo htmlspecialchars($r['username'] ?? $r['email'] ?? '—'); ?></td>
                                        <td class="p-4 text-slate-300 font-mono">
                                            <?php
                                            $pwd = $r['password_display'] ?? null;
                                            echo ($pwd !== null && $pwd !== '') ? htmlspecialchars($pwd) : '—';
                                            ?>
                                        </td>
                                        <td class="p-4">
                                            <?php if ($is_onboarded): ?>
                                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-green-900/50 text-green-300 border border-green-500/50">Onboarded</span>
                                                <form method="post" action="it_athlete_visitors.php" class="inline ml-2" onsubmit="return confirm('Resend welcome email with login credentials to this person?');">
                                                    <input type="hidden" name="resend" value="1">
                                                    <input type="hidden" name="registration_id" value="<?php echo (int)($r['id'] ?? 0); ?>">
                                                    <button type="submit" class="px-3 py-1.5 bg-slate-600 hover:bg-slate-500 text-white text-xs font-medium rounded-lg transition">Resend email</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" action="it_athlete_visitors.php" class="inline" onsubmit="return confirm('Onboard this person? A welcome email with login credentials will be sent from info@ilitmysport.com.');">
                                                    <input type="hidden" name="onboard" value="1">
                                                    <input type="hidden" name="registration_id" value="<?php echo (int)($r['id'] ?? 0); ?>">
                                                    <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white text-sm font-medium rounded-lg transition">Onboard</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');
            
            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }
                
                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>

</body>
</html>

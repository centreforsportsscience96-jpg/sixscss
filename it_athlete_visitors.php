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
                        $existing->bind_result($uid, $cur_reg);
                        if ($existing->fetch()) {
                            $already = true;
                            $existing->close();
                            // If user exists but lacks registration_id link, update it
                            if ($cur_reg === null || $cur_reg === 0) {
                                $up = $conn->prepare("UPDATE users SET registration_id = ? WHERE id = ?");
                                if ($up) {
                                    $up->bind_param("ii", $rid, $uid);
                                    $up->execute();
                                    $up->close();
                                }
                            }
                            $onboard_msg = 'already';
                        } else {
                            $existing->close();
                        }
                    }
                }

                if (!$already && $email_trim !== '') {
                    $pwd = 'qwerty123';
                    $hash = password_hash($pwd, PASSWORD_DEFAULT);
                    $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, registration_id, password_display) VALUES (?, ?, ?, ?, ?)");
                    if ($ins) {
                        $ins->bind_param("sssis", $email_trim, $hash, $user_role, $rid, $pwd);
                        if ($ins->execute()) {
                            $onboard_msg = 'success';
                            if (filter_var($email_trim, FILTER_VALIDATE_EMAIL)) {
                                require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
                                if (function_exists('build_athlete_welcome_email_body') && function_exists('send_ilitmysport_mail')) {
                                    $welcome_subject = 'Welcome to Centre for Sports Science! Your Account is Ready ⚡';
                                    $welcome_body = build_athlete_welcome_email_body($reg_full_name, $email_trim, $pwd, 'https://ilitmysport.com/login.html');
                                    send_ilitmysport_mail($email_trim, $welcome_subject, $welcome_body, 'info');
                                }
                            }
                        } else {
                            $onboard_msg = 'error';
                        }
                        $ins->close();
                    }
                }
            } else {
                $reg->close();
            }
        }
    }
    header('Location: it_athlete_visitors.php?onboard=' . ($onboard_msg ?: 'error'));
    exit;
}

$get_onboard = $_GET['onboard'] ?? '';
$get_resend = $_GET['resend'] ?? '';

// Fetch only Athlete (including Special/Para) and Visitors who are NOT interns.
// Joined with users table to identify those already onboarded (system-access enabled).
$query = "
    SELECT r.id, r.full_name, r.email, r.category, r.reg_date, r.photo_path
           $sel_user_id $sel_password
    FROM registrations r
    LEFT JOIN users u ON u.registration_id = r.id AND u.role IN ('Athlete', 'Visitor')
    WHERE LOWER(TRIM(COALESCE(r.category,''))) IN ('athlete', 'special_athlete', 'visitor')
    ORDER BY r.reg_date DESC
";
$list = $conn->query($query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Athlete & Visitors Hub - IT Control | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
        @keyframes slide-up { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .animate-in { animation: slide-up 0.4s ease-out forwards; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php $it_nav_active = 'athlete_visitors'; include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-10 relative p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-[#0a192f]">Athlete & Visitor Hub</h1>
                    <p class="text-slate-500 text-sm mt-1">Lifecycle distribution, credentials and registry access.</p>
                </div>
            </div>
            <div class="relative">
                <input type="text" id="saSearch" placeholder="Filter identities..." class="w-full md:w-64 bg-white/80 border border-slate-200 rounded-xl py-2.5 px-5 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all shadow-sm">
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <?php if ($get_onboard === 'success'): ?>
                <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 rounded-2xl text-sm font-bold animate-in">Athelete onboarded successfully and credentials dispatched.</div>
            <?php elseif ($get_onboard === 'already'): ?>
                <div class="mb-6 p-4 bg-blue-500/10 border border-blue-500/20 text-blue-600 rounded-2xl text-sm font-bold animate-in">Existing identity linked to registration entry.</div>
            <?php elseif ($get_onboard === 'error'): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/20 text-red-600 rounded-2xl text-sm font-bold animate-in">Failed to provision system access. Verify email syntax.</div>
            <?php endif; ?>

            <?php if ($get_resend === 'success'): ?>
                <div class="mb-6 p-4 bg-blue-500/10 border border-blue-500/20 text-blue-600 rounded-2xl text-sm font-bold animate-in">Welcome dispatch triggered successfully.</div>
            <?php elseif ($get_resend === 'error'): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/20 text-red-600 rounded-2xl text-sm font-bold animate-in">Failed to dispatch credentials.</div>
            <?php endif; ?>

            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                <th class="p-5">Registry Identity</th>
                                <th class="p-5">Classification</th>
                                <th class="p-5 text-center">Dispatch Status</th>
                                <th class="p-5 text-right">Access Control</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($list && $list->num_rows > 0): ?>
                                <?php while ($row = $list->fetch_assoc()): ?>
                                    <?php
                                    $cat = strtolower(trim($row['category'] ?? ''));
                                    $onflow = (int)($row['user_id'] ?? 0) > 0;
                                    $searchText = strtolower(($row['full_name'] ?? '') . ' ' . ($row['email'] ?? ''));
                                    ?>
                                    <tr class="hover:bg-slate-50/50 transition-colors list-row" data-search="<?php echo htmlspecialchars($searchText); ?>">
                                        <td class="p-5">
                                            <div class="flex items-center gap-4">
                                                <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-xs font-black shrink-0 overflow-hidden">
                                                    <?php if (!empty($row['photo_path'])): ?>
                                                        <img src="<?php echo htmlspecialchars($row['photo_path']); ?>" alt="" class="w-full h-full object-cover">
                                                    <?php else: ?>
                                                        <?php echo strtoupper(substr($row['full_name'], 0, 1)); ?>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="flex flex-col">
                                                    <span class="text-sm font-black text-[#0a192f] line-clamp-1"><?php echo htmlspecialchars($row['full_name']); ?></span>
                                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($row['email']); ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="p-5">
                                            <span class="px-3 py-1 bg-white border border-slate-100 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">
                                                <?php echo strtoupper(str_replace('_', ' ', $cat)); ?>
                                            </span>
                                        </td>
                                        <td class="p-5 text-center">
                                            <?php if ($onflow): ?>
                                                <div class="flex flex-col items-center">
                                                    <span class="px-3 py-1 bg-emerald-50 text-emerald-600 border border-emerald-100 rounded-lg text-[9px] font-black uppercase tracking-widest">Access Active</span>
                                                    <span class="text-[9px] text-slate-400 font-bold mt-1">Logged: <?php echo date('M j', strtotime($row['reg_date'])); ?></span>
                                                </div>
                                            <?php else: ?>
                                                <span class="px-3 py-1 bg-slate-100 text-slate-400 border border-slate-200 rounded-lg text-[9px] font-black uppercase tracking-widest">Pending Onboard</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-5 text-right">
                                            <?php if (!$onflow): ?>
                                                <form method="POST" class="inline">
                                                    <input type="hidden" name="onboard" value="1">
                                                    <input type="hidden" name="registration_id" value="<?php echo $row['id']; ?>">
                                                    <button type="submit" class="px-6 py-2.5 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-lg shadow-slate-200 active:scale-95">Onboard Access</button>
                                                </form>
                                            <?php else: ?>
                                                <div class="flex items-center justify-end gap-2">
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="resend" value="1">
                                                        <input type="hidden" name="registration_id" value="<?php echo $row['id']; ?>">
                                                        <button type="submit" class="px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 hover:border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Resend Kit</button>
                                                    </form>
                                                    <?php if ($has_password_display && !empty($row['password_display'])): ?>
                                                        <button onclick="alert('CREDENTIAL_RECOVERY: <?php echo addslashes($row['password_display']); ?>')" class="p-2 text-slate-300 hover:text-blue-500 transition-colors">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="p-20 text-center">
                                        <div class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-4 text-slate-200">
                                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                                        </div>
                                        <p class="text-sm font-bold text-slate-400">Empty Registry</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
        document.getElementById('saSearch').addEventListener('input', function(e) {
            var q = e.target.value.toLowerCase().trim();
            document.querySelectorAll('.list-row').forEach(function(row) {
                var txt = row.getAttribute('data-search') || '';
                row.style.display = (txt.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>

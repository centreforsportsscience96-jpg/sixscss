<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !in_array(($_SESSION['role'] ?? ''), ['Super Admin', 'Director'], true)) {
    header("Location: login.html");
    exit;
}

$page_role_label = ($_SESSION['role'] ?? '') === 'Director' ? 'Director' : 'Super Admin';

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// Ensure users table exists (create if not)
$conn->query("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_username_role (username, role)
)");
$cr = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
if (!$cr || $cr->num_rows === 0) $conn->query("ALTER TABLE users ADD COLUMN department_id INT NULL");

$success_msg = "";
$error_msg = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_user'])) {
    $new_username = trim($_POST['new_username'] ?? '');
    $new_password = $_POST['new_password'] ?? '';
    $new_role = trim($_POST['new_role'] ?? '');
    if (empty($new_username) || empty($new_password) || empty($new_role)) {
        $error_msg = "Please fill Username, Password, and Role.";
    } else {
        $hash = password_hash($new_password, PASSWORD_DEFAULT);
        $department_id = null;
        if ($new_role === 'IT Support') {
            $conn->query("CREATE TABLE IF NOT EXISTS departments (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
            $dr = $conn->query("SELECT id FROM departments WHERE name = 'IT Support' LIMIT 1");
            if ($dr && $dr->num_rows > 0) {
                $department_id = (int)$dr->fetch_assoc()['id'];
            } else {
                $conn->query("INSERT INTO departments (name) VALUES ('IT Support')");
                $department_id = (int)$conn->insert_id;
            }
        }
        if ($department_id !== null) {
            $stmt = $conn->prepare("INSERT INTO users (username, password_hash, role, department_id) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("sssi", $new_username, $hash, $new_role, $department_id);
        } else {
            $stmt = $conn->prepare("INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $new_username, $hash, $new_role);
        }
        if ($stmt && $stmt->execute()) {
            $success_msg = "User '$new_username' created successfully as $new_role." . ($new_role === 'IT Support' ? ' They can log in and access the IT Control dashboard.' : '');
        } else {
            $error_msg = "Could not create user. Username may already exist for this role.";
        }
        if ($stmt) $stmt->close();
    }
}

// Delete user
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_user_id'])) {
    $del_id = (int)$_POST['delete_user_id'];
    $conn->query("DELETE FROM users WHERE id = $del_id");
    $success_msg = "User removed.";
}

$users_list = $conn->query("SELECT id, username, role, created_at FROM users WHERE role != 'Interns' ORDER BY role, username");

$batch_counts = [];
$cap_per_batch = 50;
$batch_res = $conn->query("SELECT batch_number, COUNT(*) AS c FROM registrations WHERE category = 'intern' AND batch_number IS NOT NULL GROUP BY batch_number ORDER BY batch_number");
if ($batch_res) while ($r = $batch_res->fetch_assoc()) $batch_counts[(int)$r['batch_number']] = (int)$r['c'];
$current_batch = $batch_counts ? max(array_keys($batch_counts)) : 0;
$intern_reg_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category = 'intern'")->fetch_row()[0] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title><?php echo htmlspecialchars($page_role_label); ?> Dashboard - I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    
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
    <?php $nav_active = 'dashboard'; include __DIR__ . '/includes/super_admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-[#0a192f]">Security Control</h1>
                    <p class="text-slate-500 text-sm mt-1">Identity Management & Access Distribution Hub.</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <span class="px-3 py-1 bg-blue-50 text-blue-600 rounded-xl text-[10px] font-black uppercase tracking-widest border border-blue-100 italic">SYSTEM_STABLE</span>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <?php if ($success_msg): ?>
                <div class="mb-6 p-4 bg-emerald-100 border border-emerald-200 text-emerald-700 rounded-2xl text-xs font-bold animate-in"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="mb-6 p-4 bg-red-100 border border-red-200 text-red-700 rounded-2xl text-xs font-bold animate-in"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6 items-start">
                <div>
                    <!-- Create User Card -->
                    <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-8 shadow-xl shadow-slate-200/50 animate-in">
                        <h2 class="text-lg font-black text-[#0a192f] mb-2">Provision Access</h2>
                        <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest leading-relaxed mb-6">Security Credential Injection</p>
                        
                        <form method="POST" action="super_admin_dashboard.php" class="space-y-4">
                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1 ml-1">Identity ID</label>
                                <input required type="text" name="new_username" class="w-full bg-slate-50 border border-slate-100 rounded-2xl p-4 text-sm font-bold text-[#0a192f] placeholder:text-slate-300 focus:border-blue-200 outline-none transition-all" placeholder="e.g. administrator_01">
                            </div>
                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1 ml-1">Secret Key</label>
                                <input required type="password" name="new_password" class="w-full bg-slate-50 border border-slate-100 rounded-2xl p-4 text-sm font-bold text-[#0a192f] placeholder:text-slate-300 focus:border-blue-200 outline-none transition-all" placeholder="••••••••">
                            </div>
                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1 ml-1">Authorization Role</label>
                                <select required name="new_role" class="w-full bg-slate-50 border border-slate-100 rounded-2xl p-4 text-sm font-bold text-[#0a192f] focus:border-blue-200 outline-none transition-all appearance-none cursor-pointer">
                                    <option value="">SELECT ROLE</option>
                                    <option value="Super Admin">SUPER ADMIN</option>
                                    <option value="IT Support">IT SUPPORT</option>
                                    <option value="Admin">ADMINISTRATOR</option>
                                    <option value="Specialist">SPECIALIST</option>
                                    <option value="Interns">INTERN</option>
                                    <option value="Athlete">ATHLETE</option>
                                    <option value="Coach">COACH/COLLEGE</option>
                                </select>
                            </div>
                            <button type="submit" name="create_user" class="w-full px-6 py-4 bg-[#0a192f] hover:bg-slate-800 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-slate-200 transition-all active:scale-95">Authorize Identity</button>
                        </form>
                    </div>
                </div>

                <div>
                    <div class="bg-blue-600 rounded-3xl p-8 text-white shadow-xl shadow-blue-200 animate-in">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-8 h-8 bg-white/20 rounded-lg flex items-center justify-center text-white">🎓</div>
                            <h2 class="text-sm font-black uppercase tracking-widest">Intern Clusters</h2>
                        </div>
                        <p class="text-xs text-blue-100 font-bold mb-6">Active registration cycle diagnostics.</p>
                        <div class="space-y-3">
                            <?php if ($intern_reg_count > 0 && !empty($batch_counts)): ?>
                            <?php foreach ($batch_counts as $bn => $cnt): ?>
                                <div class="flex items-center justify-between p-3 bg-white/10 border border-white/10 rounded-xl">
                                    <span class="text-[10px] font-black uppercase tracking-widest">Cluster <?php echo (int)$bn; ?></span>
                                    <span class="text-xs font-black"><?php echo (int)$cnt; ?>/<?php echo $cap_per_batch; ?></span>
                                </div>
                            <?php endforeach; ?>
                            <?php else: ?>
                                <div class="p-3 bg-white/10 border border-white/10 rounded-xl text-xs font-bold text-blue-100">No intern cluster data available.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                    <div class="p-8 border-b border-slate-100 flex items-center justify-between">
                        <div>
                            <h2 class="text-lg font-black text-[#0a192f]">Authorized Users</h2>
                            <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Managed Registry • Access Distribution</p>
                        </div>
                        <span class="px-3 py-1 bg-slate-100 text-slate-500 rounded-xl text-[10px] font-black uppercase tracking-widest border border-slate-200"><?php echo isset($users_list) ? $users_list->num_rows : 0; ?> IDENTITIES</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="p-5">User Manifest</th>
                                    <th class="p-5 text-center">Authorization</th>
                                    <th class="p-5 text-center">Stamp</th>
                                    <th class="p-5 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php
                                if ($users_list && $users_list->num_rows > 0) {
                                    while ($row = $users_list->fetch_assoc()) {
                                        $role_badge = "bg-slate-100 text-slate-500 border-slate-200";
                                        if ($row['role'] == 'Super Admin') $role_badge = "bg-blue-600 text-white border-blue-600";
                                        if ($row['role'] == 'IT Support') $role_badge = "bg-slate-800 text-white border-slate-800";
                                        if ($row['role'] == 'Admin') $role_badge = "bg-blue-50 text-blue-600 border-blue-100";
                                        if ($row['role'] == 'Specialist') $role_badge = "bg-emerald-50 text-emerald-600 border-emerald-100";
                                        ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors">
                                            <td class="p-5">
                                                <div class="flex items-center gap-3">
                                                    <div class="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-bold text-xs">
                                                        <?php echo strtoupper(substr($row['username'], 0, 1)); ?>
                                                    </div>
                                                    <div class="flex flex-col">
                                                        <span class="text-sm font-bold text-[#0a192f]"><?php echo htmlspecialchars($row['username']); ?></span>
                                                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">UID: #<?php echo str_pad($row['id'], 3, '0', STR_PAD_LEFT); ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="p-5 text-center">
                                                <span class="px-3 py-1 border <?php echo $role_badge; ?> rounded-lg text-[9px] font-black uppercase tracking-widest">
                                                    <?php echo htmlspecialchars($row['role']); ?>
                                                </span>
                                            </td>
                                            <td class="p-5 text-center font-bold text-slate-400 text-xs">
                                                <?php echo date('M j, Y', strtotime($row['created_at'])); ?>
                                            </td>
                                            <td class="p-5 text-right">
                                                <form method="POST" class="inline" onsubmit="return confirm('REVOKE_ACCESS: Confirm de-authorization?');">
                                                    <input type="hidden" name="delete_user_id" value="<?php echo (int)$row['id']; ?>">
                                                    <button type="submit" class="px-4 py-2 bg-white hover:bg-red-50 text-red-400 border border-slate-200 hover:border-red-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Revoke</button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php
                                    }
                                } else {
                                    ?>
                                    <tr>
                                        <td colspan="4" class="p-20 text-center">
                                            <div class="w-16 h-16 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4 text-slate-300">
                                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                                            </div>
                                            <p class="text-sm font-bold text-slate-400">Registry is currently empty.</p>
                                        </td>
                                    </tr>
                                    <?php
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
            </div>
        </div>
    </main>

</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>



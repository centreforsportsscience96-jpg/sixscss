<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Super Admin') {
    header("Location: login.html");
    exit;
}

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
    <title>Super Admin Dashboard - I Lit My Sport</title>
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

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden"></div>

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>

    <!-- Combined Sidebar -->
    <aside id="mobile-sidebar" class="w-64 bg-white/80 backdrop-blur-2xl border-r border-white/50 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden text-[#0a192f]">
        <div class="p-8 border-b border-white/50">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-[#005af5] rounded-xl flex items-center justify-center text-white font-black text-xl shadow-lg shadow-blue-500/20">C</div>
                <div>
                    <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Centre for Sports Science</p>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">Super Admin Dashboard</p>
                </div>
            </div>
        </div>

        <nav class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
            <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Main Menu</p>
            <a href="super_admin_dashboard.php" class="flex items-center gap-3 px-4 py-3 bg-blue-100 text-blue-600 font-bold rounded-xl transition-all text-sm">
                🏠 Dashboard
            </a>
            <a href="super_admin_staff_attendance.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                📋 Staff Attendance
            </a>
            <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                👤 My Profile
            </a>
            <a href="central_scheduler.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                📅 Live Calendar
            </a>

            <div class="pt-4 mt-4 border-t border-white/50">
                <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Management</p>
                <a href="super_admin_interns.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🎓 Interns
                </a>
                <a href="super_admin_departments.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🏢 Departments
                </a>
                <a href="super_admin_coach_colleges.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🏫 Coach/Colleges
                </a>
                <a href="super_admin_branches.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    📍 Branches
                </a>
                <a href="super_admin_revenue.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    💰 Revenue
                </a>
            </div>
        </nav>

        <div class="p-6 border-t border-white/50">
            <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-20 relative p-6">
            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
                <div>
                    <h1 class="text-2xl font-bold text-[#0a192f]">Super Admin Dashboard</h1>
                    <p class="text-slate-500 text-sm mt-1">Create and manage user accounts for Super Admin, IT Support, Admin, Specialist, Intern, and other roles.</p>
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if ($success_msg): ?>
                <div class="mb-6 p-4 bg-green-900/30 border border-green-500 text-green-400 rounded-lg"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="mb-6 p-4 bg-red-900/30 border border-red-500 text-red-400 rounded-lg"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <?php if ($intern_reg_count > 0 && !empty($batch_counts)): ?>
            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl mb-8">
                <h2 class="text-lg font-bold border-b border-white/50 pb-2 mb-3">🎓 Intern Batches (cap <?php echo $cap_per_batch; ?> per batch)</h2>
                <p class="text-slate-500 text-sm mb-3">Total intern registrations: <strong class="text-[#005af5]"><?php echo (int)$intern_reg_count; ?></strong>. Current batch: <strong class="text-[#005af5]"><?php echo $current_batch ? 'Batch ' . $current_batch : '—'; ?></strong></p>
                <div class="flex flex-wrap gap-3">
                    <?php foreach ($batch_counts as $bn => $cnt): ?>
                        <span class="px-4 py-2 bg-white/60 border border-white/50 text-[#0a192f] rounded-lg text-sm shadow-sm">Batch <?php echo (int)$bn; ?>: <strong><?php echo (int)$cnt; ?></strong>/<?php echo $cap_per_batch; ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl mb-8">
                <h2 class="text-lg font-bold mb-4 border-b border-white/50 pb-2">➕ Create New User</h2>
                <form method="POST" action="super_admin_dashboard.php" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <div>
                        <label class="block text-sm font-medium text-slate-500 mb-1">Username / Login ID</label>
                        <input required type="text" name="new_username" class="w-full bg-slate-50 border border-slate-300 rounded-lg p-3 text-[#0a192f] focus:border-[#005af5] focus:ring-2 focus:ring-blue-500/10 outline-none" placeholder="e.g. admin1">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-500 mb-1">Password</label>
                        <input required type="password" name="new_password" class="w-full bg-slate-50 border border-slate-300 rounded-lg p-3 text-[#0a192f] focus:border-[#005af5] focus:ring-2 focus:ring-blue-500/10 outline-none" placeholder="••••••••">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-500 mb-1">Role</label>
                        <select required name="new_role" class="w-full bg-slate-50 border border-slate-300 rounded-lg p-3 text-[#0a192f] focus:border-[#005af5] focus:ring-2 focus:ring-blue-500/10 outline-none">
                            <option value="">Select Role</option>
                            <option value="Super Admin">Super Admin</option>
                            <option value="IT Support">IT Support</option>
                            <option value="Admin">Admin</option>
                            <option value="Specialist">Specialist</option>
                            <option value="Interns">Intern</option>
                            <option value="Athlete">Athlete</option>
                            <option value="Coach">Coach/College</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" name="create_user" class="w-full bg-[#005af5] hover:bg-blue-700 text-white font-bold py-3 rounded-lg transition">Create User</button>
                    </div>
                </form>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-white/50">
                    <h2 class="text-lg font-bold text-[#0a192f]">Existing Users</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                <th class="p-4 font-medium">Username</th>
                                <th class="p-4 font-medium">Role</th>
                                <th class="p-4 font-medium">Created</th>
                                <th class="p-4 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/50 text-sm">
                            <?php
                            if ($users_list && $users_list->num_rows > 0) {
                                while ($row = $users_list->fetch_assoc()) {
                                    $role_badge = "bg-gray-500/20 text-slate-500";
                                    if ($row['role'] == 'Super Admin') $role_badge = "bg-[#005af5]/10 text-[#005af5]";
                                    if ($row['role'] == 'IT Support') $role_badge = "bg-slate-500/20 text-slate-300";
                                    if ($row['role'] == 'Admin') $role_badge = "bg-blue-500/20 text-blue-400";
                                    if ($row['role'] == 'Specialist') $role_badge = "bg-green-500/20 text-green-400";
                                    if ($row['role'] == 'Interns') $role_badge = "bg-[#005af5]/10 text-[#005af5]";
                                    if ($row['role'] == 'Athlete') $role_badge = "bg-[#005af5]/10 text-[#005af5]";
                                    if ($row['role'] == 'Coach') $role_badge = "bg-cyan-500/20 text-cyan-400";
                                    echo "<tr class='hover:bg-white/80 transition'>";
                                    echo "<td class='p-4 font-medium text-[#0a192f]'>" . htmlspecialchars($row['username']) . "</td>";
                                    echo "<td class='p-4'><span class='px-3 py-1 rounded-full text-xs font-medium " . $role_badge . "'>" . htmlspecialchars($row['role']) . "</span></td>";
                                    echo "<td class='p-4 text-slate-500'>" . date('M j, Y', strtotime($row['created_at'])) . "</td>";
                                    echo "<td class='p-4 text-right'>";
                                    echo "<form method='POST' class='inline' onsubmit=\"return confirm('Remove this user?');\">";
                                    echo "<input type='hidden' name='delete_user_id' value='" . (int)$row['id'] . "'>";
                                    echo "<button type='submit' class='text-red-400 hover:text-red-300 text-xs'>Remove</button>";
                                    echo "</form>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='4' class='p-8 text-center text-slate-500'>No users created yet. Use the form above to add the first user.</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
<?php require_once __DIR__ . '/includes/sop_button.php'; ?>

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
<?php if (isset($conn)) $conn->close(); ?>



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
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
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


    
    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden"></div>
<aside id="mobile-sidebar" class="w-64 bg-gray-800 border-r border-gray-700 fixed inset-y-0 left-0 z-50 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col min-h-0 overflow-hidden">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-purple-500 text-2xl">⚡</span> Super Admin
            </div>
            <p class="text-xs text-gray-400 mt-2">Centre for Sports Science</p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="super_admin_dashboard.php" class="block px-4 py-3 bg-purple-600/20 border border-purple-500/50 text-purple-400 rounded-lg font-medium transition">🏠 Dashboard</a>
            <a href="super_admin_staff_attendance.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 Staff Attendance</a>
            <a href="my_profile.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👤 My Profile</a>
            <a href="central_scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Live Calendar</a>
            <a href="super_admin_interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🎓 Interns</a>
            <a href="super_admin_departments.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📁 Departments</a>
            <a href="super_admin_coach_colleges.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏫 Coach/Colleges</a>
            <a href="super_admin_branches.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏢 Branches</a>
            <a href="super_admin_revenue.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">💰 Revenue</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6">

            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-gray-400 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center flex-1">


            <h1 class="text-2xl font-bold">Super Admin Dashboard</h1>
            <p class="text-gray-400 text-sm mt-1">Create and manage user accounts for Super Admin, IT Support, Admin, Specialist, Intern, and other roles.</p>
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
            <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg mb-8">
                <h2 class="text-lg font-bold border-b border-gray-700 pb-2 mb-3">🎓 Intern Batches (cap <?php echo $cap_per_batch; ?> per batch)</h2>
                <p class="text-gray-400 text-sm mb-3">Total intern registrations: <strong class="text-yellow-400"><?php echo (int)$intern_reg_count; ?></strong>. Current batch: <strong class="text-yellow-400"><?php echo $current_batch ? 'Batch ' . $current_batch : '—'; ?></strong></p>
                <div class="flex flex-wrap gap-3">
                    <?php foreach ($batch_counts as $bn => $cnt): ?>
                        <span class="px-4 py-2 bg-gray-700 rounded-lg text-sm">Batch <?php echo (int)$bn; ?>: <strong><?php echo (int)$cnt; ?></strong>/<?php echo $cap_per_batch; ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg mb-8">
                <h2 class="text-lg font-bold mb-4 border-b border-gray-700 pb-2">➕ Create New User</h2>
                <form method="POST" action="super_admin_dashboard.php" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <div>
                        <label class="block text-sm font-medium text-gray-400 mb-1">Username / Login ID</label>
                        <input required type="text" name="new_username" class="w-full bg-gray-900 border border-gray-600 rounded-lg p-3 text-white focus:border-purple-500 outline-none" placeholder="e.g. admin1">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-400 mb-1">Password</label>
                        <input required type="password" name="new_password" class="w-full bg-gray-900 border border-gray-600 rounded-lg p-3 text-white focus:border-purple-500 outline-none" placeholder="••••••••">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-400 mb-1">Role</label>
                        <select required name="new_role" class="w-full bg-gray-900 border border-gray-600 rounded-lg p-3 text-white focus:border-purple-500 outline-none">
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
                        <button type="submit" name="create_user" class="w-full bg-purple-600 hover:bg-purple-500 text-white font-bold py-3 rounded-lg transition">Create User</button>
                    </div>
                </form>
            </div>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 border-b border-gray-700">
                    <h2 class="text-lg font-bold">Existing Users</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-900/50 text-gray-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">Username</th>
                                <th class="p-4 font-medium">Role</th>
                                <th class="p-4 font-medium">Created</th>
                                <th class="p-4 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700 text-sm">
                            <?php
                            if ($users_list && $users_list->num_rows > 0) {
                                while ($row = $users_list->fetch_assoc()) {
                                    $role_badge = "bg-gray-500/20 text-gray-400";
                                    if ($row['role'] == 'Super Admin') $role_badge = "bg-purple-500/20 text-purple-400";
                                    if ($row['role'] == 'IT Support') $role_badge = "bg-slate-500/20 text-slate-300";
                                    if ($row['role'] == 'Admin') $role_badge = "bg-blue-500/20 text-blue-400";
                                    if ($row['role'] == 'Specialist') $role_badge = "bg-green-500/20 text-green-400";
                                    if ($row['role'] == 'Interns') $role_badge = "bg-yellow-500/20 text-yellow-400";
                                    if ($row['role'] == 'Athlete') $role_badge = "bg-orange-500/20 text-orange-400";
                                    if ($row['role'] == 'Coach') $role_badge = "bg-cyan-500/20 text-cyan-400";
                                    echo "<tr class='hover:bg-gray-700/50 transition'>";
                                    echo "<td class='p-4 font-medium text-white'>" . htmlspecialchars($row['username']) . "</td>";
                                    echo "<td class='p-4'><span class='px-3 py-1 rounded-full text-xs font-medium " . $role_badge . "'>" . htmlspecialchars($row['role']) . "</span></td>";
                                    echo "<td class='p-4 text-gray-400'>" . date('M j, Y', strtotime($row['created_at'])) . "</td>";
                                    echo "<td class='p-4 text-right'>";
                                    echo "<form method='POST' class='inline' onsubmit=\"return confirm('Remove this user?');\">";
                                    echo "<input type='hidden' name='delete_user_id' value='" . (int)$row['id'] . "'>";
                                    echo "<button type='submit' class='text-red-400 hover:text-red-300 text-xs'>Remove</button>";
                                    echo "</form>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='4' class='p-8 text-center text-gray-500'>No users created yet. Use the form above to add the first user.</td></tr>";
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


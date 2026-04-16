<?php
require_once __DIR__ . '/includes/session_init.php';

// 1. SECURITY KICK-OUT
if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$active_role = rbac_session_effective_role();
if ($active_role === '') {
    $active_role = 'Admin';
}

// 2. DATABASE CONNECTION (Update these!)
$servername = "localhost";
$username = "ilitmysport_admin"; 
$password = "CSSsixs@123";        
$dbname = "ilitmysport_sportdb";    

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// 3. HANDLE LINK STAFF REDIRECT MESSAGES
$link_msg = "";
if (isset($_GET['linked']) && (int)$_GET['linked'] === 1) {
    $link_msg = "✅ Link saved. When this specialist marks \"In Office\" in My Attendance, they will appear in the scheduler.";
}
if (isset($_GET['err'])) {
    $link_msg = "❌ Could not save link. Try again.";
}

// 4. HANDLE NEW STAFF SUBMISSION
$success_msg = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_staff'])) {
    $full_name = $_POST['full_name'];
    $role = $_POST['role'];
    $department = $_POST['department'];

    $stmt = $conn->prepare("INSERT INTO staff (full_name, role, department) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $full_name, $role, $department);
    
    if ($stmt->execute()) {
        $success_msg = "✅ $full_name successfully added as a $role in $department.";
    } else {
        $success_msg = "❌ Error adding staff member: " . $conn->error;
    }
    $stmt->close();
}

// Ensure staff has user_id for linking to login
$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE staff ADD COLUMN user_id INT NULL DEFAULT NULL");
}

// 5. FETCH CURRENT STAFF DIRECTORY (with linked login if any)
$staff_list = $conn->query("SELECT s.*, u.username AS linked_username FROM staff s LEFT JOIN users u ON s.user_id = u.id ORDER BY s.department ASC, s.role ASC");
$specialist_users = $conn->query("SELECT id, username FROM users WHERE role IN ('Specialist', 'Department Head') ORDER BY username");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Manage Staff - I Lit My Sport</title>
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
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php 
                $display_role = $active_role;
                if (in_array($active_role, ['Admin', 'Front Desk', 'Frontdesk', 'Admin/Frontdesk', 'Specialist'], true)) {
                    $display_role = 'Admin / Front Desk';
                }
                echo htmlspecialchars($display_role); 
            ?></span></p>
        </div>
        
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="admin_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard Hub</a>
            <a href="scheduler.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 Central Scheduler</a>
            <a href="interns.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🎓 Interns</a>
        </nav>

        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        
<header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]">Staff & Intern Directory</h1>
                <p class="text-slate-500 text-sm">Add and manage your clinic's personnel.</p>
            </div>
        </div>
</header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            
            <?php if ($success_msg): ?>
                <div class="mb-6 p-4 bg-green-900/30 border border-green-500 text-green-400 rounded-lg">
                    <?php echo $success_msg; ?>
                </div>
            <?php endif; ?>
            <?php if ($link_msg): ?>
                <div class="mb-6 p-4 bg-blue-900/30 border border-blue-500 text-blue-400 rounded-lg">
                    <?php echo $link_msg; ?>
                </div>
            <?php endif; ?>

            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl mb-8">
                <h2 class="text-lg font-bold mb-4 border-b border-white/50 pb-2">➕ Add New Personnel</h2>
                
                <form method="POST" action="manage_staff.php" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <div class="md:col-span-1">
                        <label class="block text-sm font-medium text-slate-500 mb-1">Full Name</label>
                        <input required type="text" name="full_name" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none" placeholder="e.g. Dr. Rajesh">
                    </div>

                    <div class="md:col-span-1">
                        <label class="block text-sm font-medium text-slate-500 mb-1">Role</label>
                        <select required name="role" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                            <option value="">Select Role</option>
                            <option value="Department Head">Department Head</option>
                            <option value="Specialist">Specialist</option>
                            <option value="Intern">Intern</option>
                        </select>
                    </div>

                    <div class="md:col-span-1">
                        <label class="block text-sm font-medium text-slate-500 mb-1">Department</label>
                        <select required name="department" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                            <option value="">Select Department</option>
                            <option value="Specialists">Specialists</option>
                            <option value="Physiotherapy">Physiotherapy</option>
                            <option value="Biomechanics">Biomechanics</option>
                            <option value="Strength & Conditioning">S and C</option>
                            <option value="Physiology">Physiology</option>
                            <option value="Psychology">Psychology</option>
                            <option value="Nutrition">Nutrition</option>
                            <option value="General">General / Front Desk</option>
                        </select>
                    </div>

                    <div class="md:col-span-1">
                        <button type="submit" name="add_staff" class="w-full bg-blue-600 hover:bg-blue-500 text-[#0a192f] font-bold py-3 rounded-lg transition-all shadow-lg shadow-blue-500/20">
                            Save to Directory
                        </button>
                    </div>
                </form>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-white/50">
                    <h2 class="text-lg font-bold text-[#0a192f]">CSS Staff List</h2>
                    <p class="text-slate-500 text-sm mt-1">Link staff to a login account so they appear as &quot;In office&quot; in the scheduler when they mark attendance.</p>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                <th class="p-4 font-medium">ID</th>
                                <th class="p-4 font-medium">Full Name</th>
                                <th class="p-4 font-medium">Department</th>
                                <th class="p-4 font-medium">Role</th>
                                <th class="p-4 font-medium">Link to login</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/50 text-sm">
                            <?php
                            if ($staff_list && $staff_list->num_rows > 0) {
                                while($row = $staff_list->fetch_assoc()) {
                                    
                                    // Badge coloring for roles
                                    $role_badge = "bg-gray-500/20 text-slate-500 border-gray-500/50";
                                    if ($row['role'] == 'Department Head') $role_badge = "bg-purple-500/20 text-purple-400 border-purple-500/50";
                                    if ($row['role'] == 'Specialist') $role_badge = "bg-blue-500/20 text-blue-400 border-blue-500/50";
                                    if ($row['role'] == 'Intern') $role_badge = "bg-yellow-500/20 text-yellow-400 border-yellow-500/50";

                                    $linked = !empty($row['linked_username']) ? htmlspecialchars($row['linked_username']) : '—';
                                    $current_uid = isset($row['user_id']) && $row['user_id'] !== null ? (int)$row['user_id'] : '';

                                    echo "<tr class='hover:bg-white/80 transition'>";
                                    echo "<td class='p-4 text-slate-500'>#" . $row['staff_id'] . "</td>";
                                    echo "<td class='p-4 font-bold text-[#0a192f]'>" . htmlspecialchars($row['full_name']) . "</td>";
                                    echo "<td class='p-4 text-slate-600'>" . htmlspecialchars($row['department']) . "</td>";
                                    echo "<td class='p-4'><span class='px-3 py-1 rounded-full text-xs font-medium border " . $role_badge . "'>" . $row['role'] . "</span></td>";
                                    echo "<td class='p-4'>";
                                    echo "<form method='post' action='link_staff_user.php' class='flex flex-wrap items-center gap-2'>";
                                    echo "<input type='hidden' name='staff_id' value='" . (int)$row['staff_id'] . "'>";
                                    echo "<select name='user_id' class='bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[#0a192f] text-sm focus:border-blue-500 outline-none min-w-[140px]'>";
                                    echo "<option value=''>— None —</option>";
                                    if ($specialist_users && $specialist_users->num_rows > 0) {
                                        $specialist_users->data_seek(0);
                                        while ($u = $specialist_users->fetch_assoc()) {
                                            $sel = ((int)$u['id'] === (int)($row['user_id'] ?? 0)) ? ' selected' : '';
                                            echo "<option value='" . (int)$u['id'] . "'" . $sel . ">" . htmlspecialchars($u['username']) . "</option>";
                                        }
                                    }
                                    echo "</select>";
                                    echo "<button type='submit' class='px-2 py-1.5 rounded bg-blue-600 hover:bg-blue-500 text-white text-xs'>Link</button>";
                                    echo "</form>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='5' class='p-8 text-center text-slate-500'>No staff members have been added yet. Use the form above to add your first member.</td></tr>";
                            }
                            ?>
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
<?php 
if (isset($conn)) $conn->close(); 
?>

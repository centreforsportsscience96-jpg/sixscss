<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $conn_check = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_check->connect_error) {
        $p = $conn_check->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) $has_coordinator_permission = true;
        $conn_check->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission) {
    header("Location: " . ($role === 'Admin' ? 'admin_dashboard.php' : 'specialist_dashboard.php'));
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database connection failed."); }

$conn->query("CREATE TABLE IF NOT EXISTS internship_colleges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    college_name VARCHAR(255) NOT NULL,
    coordinator_name VARCHAR(255) DEFAULT '',
    coordinator_phone VARCHAR(20) DEFAULT '',
    coordinator_email VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_college_name (college_name)
)");

// Seed from register.html data if table is empty
$count = $conn->query("SELECT COUNT(*) AS n FROM internship_colleges")->fetch_assoc()['n'];
if ($count == 0) {
    $seed = [
        ['Hosmat College of Physiotherapy', 'Annie', '8660781904', 'hhei.bng@gmail.com'],
        ['Sanjay Gandhi Institute', '', '', ''],
        ['R V College of Physiotherapy', '', '', ''],
        ['Hillside College of Physiotherapy', '', '', ''],
        ['Alvas College of Physiotherapy', '', '', ''],
        ['Krupanidha College of Physiotherapy', '', '', ''],
        ['Manjunatha College of Physiotherapy', '', '', ''],
        ['The Oxford College of Physiotherapy', 'Janani Radhakrishnan', '8825934550', 'jananiradhakrishnan11@gmail.com'],
        ['Tripura Institute of Paramedical science', '', '', ''],
        ['Acharya Institute', 'Dr. Meghana (PT)', '8617449290', ''],
        ['Columbia College', '', '', ''],
    ];
    $ins = $conn->prepare("INSERT INTO internship_colleges (college_name, coordinator_name, coordinator_phone, coordinator_email) VALUES (?, ?, ?, ?)");
    foreach ($seed as $row) {
        $ins->bind_param("ssss", $row[0], $row[1], $row[2], $row[3]);
        $ins->execute();
    }
    $ins->close();
}

$saved_msg = '';
if (isset($_GET['saved'])) $saved_msg = 'College added. It will appear in the registration page list.';
if (isset($_GET['updated'])) $saved_msg = 'College details updated.';
$saved_err = '';

$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$edit_college = null;
if ($edit_id > 0) {
    $st = $conn->prepare("SELECT id, college_name, coordinator_name, coordinator_phone, coordinator_email FROM internship_colleges WHERE id = ?");
    $st->bind_param("i", $edit_id);
    $st->execute();
    $rr = $st->get_result();
    if ($rr && $rr->num_rows > 0) $edit_college = $rr->fetch_assoc();
    $st->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_college'])) {
    $upd_id = (int)($_POST['college_id'] ?? 0);
    $college_name = trim($_POST['college_name'] ?? '');
    $coord_name = trim($_POST['coordinator_name'] ?? '');
    $coord_phone = preg_replace('/\D/', '', trim($_POST['coordinator_phone'] ?? ''));
    $coord_phone = substr($coord_phone, -10);
    $coord_email = trim($_POST['coordinator_email'] ?? '');
    if ($upd_id <= 0 || $college_name === '') {
        $saved_err = $college_name === '' ? 'Please enter college name.' : 'Invalid college.';
    } else {
        $stmt = $conn->prepare("UPDATE internship_colleges SET college_name = ?, coordinator_name = ?, coordinator_phone = ?, coordinator_email = ? WHERE id = ?");
        $stmt->bind_param("ssssi", $college_name, $coord_name, $coord_phone, $coord_email, $upd_id);
        if ($stmt->execute()) {
            $stmt->close();
            header('Location: manage_colleges.php?updated=1');
            exit;
        }
        $stmt->close();
        $saved_err = $conn->errno === 1062 ? 'A college with this name already exists.' : 'Could not update. Please try again.';
    }
    if ($upd_id > 0 && !$edit_college) {
        $st = $conn->prepare("SELECT id, college_name, coordinator_name, coordinator_phone, coordinator_email FROM internship_colleges WHERE id = ?");
        $st->bind_param("i", $upd_id);
        $st->execute();
        $rr = $st->get_result();
        if ($rr && $rr->num_rows > 0) $edit_college = $rr->fetch_assoc();
        $st->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_college'])) {
    $college_name = trim($_POST['college_name'] ?? '');
    $coord_name = trim($_POST['coordinator_name'] ?? '');
    $coord_phone = preg_replace('/\D/', '', trim($_POST['coordinator_phone'] ?? ''));
    $coord_phone = substr($coord_phone, -10);
    $coord_email = trim($_POST['coordinator_email'] ?? '');
    if ($college_name === '') {
        $saved_err = 'Please enter college name.';
    } else {
        $stmt = $conn->prepare("INSERT INTO internship_colleges (college_name, coordinator_name, coordinator_phone, coordinator_email) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $college_name, $coord_name, $coord_phone, $coord_email);
        if ($stmt->execute()) {
            $stmt->close();
            header('Location: manage_colleges.php?saved=1');
            exit;
        }
        $stmt->close();
        $saved_err = $conn->errno === 1062 ? 'A college with this name already exists.' : 'Could not save. Please try again.';
    }
}

$colleges = [];
$res = $conn->query("SELECT id, college_name, coordinator_name, coordinator_phone, coordinator_email FROM internship_colleges ORDER BY college_name");
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) $colleges[] = $row;
}

$dashboard_url = ($role === 'Admin') ? 'admin_dashboard.php' : 'specialist_dashboard.php';
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>College | Internship Coordinator</title>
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
    <aside id="mobile-sidebar" class="w-64 bg-white border-r border-slate-200 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 transition duration-300 flex flex-col min-h-0">
        <div class="p-6 border-b border-slate-100">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2 text-slate-800">
                <span class="text-amber-500 text-2xl">⚡</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2 font-medium">Internship Coordinator</p>
        </div>
        <nav class="p-4 space-y-2 flex-1 overflow-y-auto w-full">
            <a href="internship_coordinator.php" class="block px-4 py-3 rounded-lg text-sm transition text-slate-600 hover:text-blue-600 hover:bg-blue-50">🎓 Internship Coordinator</a>
            <a href="batch_link.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">🔗 Batch Link</a>
            <a href="manage_holidays.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">📅 Manage Holidays</a>
            <a href="manage_colleges.php" class="block px-4 py-3 rounded-lg text-sm transition bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm">🏫 College</a>
            <a href="<?php echo htmlspecialchars($dashboard_url); ?>" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">← Back to Dashboard</a>
        </nav>
        <div class="p-4 border-t border-slate-100">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-50 text-red-600 hover:bg-red-600 hover:text-white border border-red-200 rounded-lg transition font-medium text-sm">Logout</a>
        </div>
    </aside>
    <main class="flex-1 flex flex-col h-screen overflow-hidden">
        <header class="bg-white/50 backdrop-blur-md z-10 relative p-6 flex justify-between items-center border-b border-slate-200 shadow-sm">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800">College</h1>
                    <p class="text-slate-500 text-sm mt-1">Manage colleges and their Internship Coordinator details. New entries appear in the registration page.</p>
                </div>
            </div>
        </header>
        <div class="flex-1 overflow-auto p-6 bg-slate-50/50">
            <?php if ($saved_msg): ?>
            <div class="mb-4 p-4 bg-green-900/30 border border-green-500/50 text-green-300 rounded-xl text-sm"><?php echo htmlspecialchars($saved_msg); ?></div>
            <?php endif; ?>
            <?php if ($saved_err): ?>
            <div class="mb-4 p-4 bg-red-900/30 border border-red-500/50 text-red-300 rounded-xl text-sm"><?php echo htmlspecialchars($saved_err); ?></div>
            <?php endif; ?>

            <?php if ($edit_college): ?>
            <div class="bg-white border border-amber-200 shadow-sm rounded-2xl overflow-hidden mb-6 ring-1 ring-amber-500/10">
                <div class="p-5 border-b border-amber-100 bg-amber-50/30 flex items-center justify-between flex-wrap gap-4">
                    <div>
                        <h2 class="text-lg font-bold text-slate-800">Edit College</h2>
                        <p class="text-slate-500 text-sm mt-1">Update college name and Internship Coordinator details.</p>
                    </div>
                    <a href="manage_colleges.php" class="text-slate-500 hover:text-slate-800 text-sm font-semibold transition-colors">Cancel</a>
                </div>
                <form method="post" class="p-6 space-y-4">
                    <input type="hidden" name="update_college" value="1">
                    <input type="hidden" name="college_id" value="<?php echo (int)$edit_college['id']; ?>">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">College name</label>
                        <input type="text" name="college_name" required maxlength="255" value="<?php echo htmlspecialchars($edit_college['college_name']); ?>" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Coordinator name</label>
                            <input type="text" name="coordinator_name" maxlength="255" value="<?php echo htmlspecialchars($edit_college['coordinator_name'] ?? ''); ?>" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Coordinator phone (+91)</label>
                            <input type="text" name="coordinator_phone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" value="<?php echo htmlspecialchars($edit_college['coordinator_phone'] ?? ''); ?>" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Coordinator email</label>
                            <input type="email" name="coordinator_email" maxlength="255" value="<?php echo htmlspecialchars($edit_college['coordinator_email'] ?? ''); ?>" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                        </div>
                    </div>
                    <button type="submit" class="px-5 py-2.5 bg-amber-500 hover:bg-amber-600 text-white font-semibold shadow-sm rounded-lg transition-colors text-sm">Update College</button>
                </form>
            </div>
            <?php endif; ?>

            <div class="bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden mb-6">
                <div class="p-5 border-b border-slate-100 bg-slate-50/50">
                    <h2 class="text-lg font-bold text-slate-800">Add College</h2>
                    <p class="text-slate-500 text-sm mt-1">Enter college name and Internship Coordinator details. The college will appear in the registration form dropdown.</p>
                </div>
                <form method="post" class="p-6 space-y-4">
                    <input type="hidden" name="add_college" value="1">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">College name</label>
                        <input type="text" name="college_name" required maxlength="255" placeholder="e.g. ABC College of Physiotherapy" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Coordinator name</label>
                            <input type="text" name="coordinator_name" maxlength="255" placeholder="Name" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Coordinator phone (+91)</label>
                            <input type="text" name="coordinator_phone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" placeholder="10 digits" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Coordinator email</label>
                            <input type="email" name="coordinator_email" maxlength="255" placeholder="email@example.com" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                        </div>
                    </div>
                    <button type="submit" class="px-5 py-2.5 bg-amber-500 hover:bg-amber-600 text-white font-semibold shadow-sm rounded-lg transition-colors text-sm">Add College</button>
                </form>
            </div>

            <div class="bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden">
                <div class="p-5 border-b border-slate-100 bg-slate-50/50">
                    <h2 class="text-lg font-bold text-slate-800">Colleges list</h2>
                    <p class="text-slate-500 text-sm mt-1">Pre-loaded from registration data; new entries added above appear here and on the registration page.</p>
                </div>
                <div class="overflow-x-auto w-full custom-scrollbar block">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                            <tr>
                                <th class="p-4">College</th>
                                <th class="p-4">Coordinator name</th>
                                <th class="p-4">Phone (+91)</th>
                                <th class="p-4">Email</th>
                                <th class="p-4 text-right w-24">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($colleges as $c): ?>
                            <tr class="hover:bg-slate-50 transition-colors">
                                <td class="p-4 text-slate-800 font-medium bg-slate-50/50"><?php echo htmlspecialchars($c['college_name']); ?></td>
                                <td class="p-4 text-slate-700"><?php echo htmlspecialchars($c['coordinator_name'] ?: '—'); ?></td>
                                <td class="p-4 text-slate-700"><?php echo htmlspecialchars($c['coordinator_phone'] ?: '—'); ?></td>
                                <td class="p-4 text-slate-700"><?php echo htmlspecialchars($c['coordinator_email'] ?: '—'); ?></td>
                                <td class="p-4 text-right">
                                    <a href="manage_colleges.php?edit=<?php echo (int)$c['id']; ?>" class="text-blue-600 hover:text-blue-800 text-sm font-semibold transition-colors">Edit</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($colleges)): ?>
                            <tr><td colspan="5" class="p-8 text-center text-slate-500">No colleges yet. Add one above.</td></tr>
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


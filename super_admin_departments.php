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

// Ensure departments table exists
$conn->query("CREATE TABLE IF NOT EXISTS departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Ensure users has department_id and is_hod
$cr = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
if (!$cr || $cr->num_rows === 0) $conn->query("ALTER TABLE users ADD COLUMN department_id INT NULL");
$cr2 = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
if (!$cr2 || $cr2->num_rows === 0) $conn->query("ALTER TABLE users ADD COLUMN is_hod TINYINT(1) NOT NULL DEFAULT 0");

$success_msg = '';
$error_msg = '';

// Create department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_department'])) {
    $name = trim($_POST['department_name'] ?? '');
    if ($name === '') {
        $error_msg = 'Please enter a department name.';
    } else {
        $stmt = $conn->prepare("INSERT INTO departments (name) VALUES (?)");
        $stmt->bind_param("s", $name);
        if ($stmt->execute()) {
            $success_msg = "Department \"$name\" created.";
        } else {
            $error_msg = 'Could not create department. Name may already exist.';
        }
        $stmt->close();
    }
}

// Create HOD (Head of Department) - Specialist with is_hod=1 for this department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_hod'])) {
    $dept_id = (int)($_POST['department_id'] ?? 0);
    $hod_username = trim($_POST['hod_username'] ?? '');
    $hod_password = $_POST['hod_password'] ?? '';
    if ($dept_id <= 0 || $hod_username === '' || $hod_password === '') {
        $error_msg = 'Please fill Department, Username and Password for HOD.';
    } else {
        $existing = $conn->query("SELECT id FROM users WHERE role = 'Specialist' AND department_id = $dept_id AND is_hod = 1");
        if ($existing && $existing->num_rows > 0) {
            $error_msg = 'This department already has an HOD. Remove the existing HOD first if you want to replace.';
        } else {
            $check = $conn->prepare("SELECT id FROM users WHERE username = ? AND role = ?");
            $role = 'Specialist';
            $check->bind_param("ss", $hod_username, $role);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $error_msg = 'This username is already used for a Specialist.';
            } else {
                $hash = password_hash($hod_password, PASSWORD_DEFAULT);
                $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, department_id, is_hod) VALUES (?, ?, 'Specialist', ?, 1)");
                $ins->bind_param("ssi", $hod_username, $hash, $dept_id);
                if ($ins->execute()) {
                    $success_msg = "HOD \"$hod_username\" created. They can log in as Specialist.";
                } else {
                    $error_msg = 'Could not create HOD.';
                }
                $ins->close();
            }
            $check->close();
        }
    }
}

// Create Specialist under department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_specialist'])) {
    $dept_id = (int)($_POST['department_id'] ?? 0);
    $spec_username = trim($_POST['specialist_username'] ?? '');
    $spec_password = $_POST['specialist_password'] ?? '';
    if ($dept_id <= 0 || $spec_username === '' || $spec_password === '') {
        $error_msg = 'Please fill Department, Username and Password for Specialist.';
    } else {
        $check = $conn->prepare("SELECT id FROM users WHERE username = ? AND role = ?");
        $role = 'Specialist';
        $check->bind_param("ss", $spec_username, $role);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error_msg = 'This username is already used for a Specialist.';
        } else {
            $hash = password_hash($spec_password, PASSWORD_DEFAULT);
            $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, department_id, is_hod) VALUES (?, ?, 'Specialist', ?, 0)");
            $ins->bind_param("ssi", $spec_username, $hash, $dept_id);
            if ($ins->execute()) {
                $success_msg = "Specialist \"$spec_username\" created. They can log in as Specialist.";
            } else {
                $error_msg = 'Could not create Specialist.';
            }
            $ins->close();
        }
        $check->close();
    }
}

// Delete department (only if no HOD/Specialists linked, or we set their department_id to NULL)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_department'])) {
    $dept_id = (int)($_POST['delete_department'] ?? 0);
    if ($dept_id > 0) {
        $chk = $conn->query("SELECT name FROM departments WHERE id = $dept_id LIMIT 1");
        if ($chk && $chk->num_rows > 0 && $chk->fetch_assoc()['name'] === 'IT Support') {
            $error_msg = 'The IT Support department cannot be removed.';
        } else {
            $conn->query("UPDATE users SET department_id = NULL, is_hod = 0 WHERE department_id = $dept_id");
            $conn->query("DELETE FROM departments WHERE id = $dept_id");
            $success_msg = 'Department removed.';
        }
    }
}

// Remove HOD, Specialist, or IT Support user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_dept_user_id'])) {
    $uid = (int)($_POST['delete_dept_user_id'] ?? 0);
    if ($uid > 0) {
        $conn->query("DELETE FROM users WHERE id = $uid AND (role = 'Specialist' OR role = 'IT Support')");
        $success_msg = 'User removed.';
    }
}

// Ensure "IT Support" department exists (for IT Support role users; they are not Specialists)
$it_dept_row = $conn->query("SELECT id FROM departments WHERE name = 'IT Support' LIMIT 1");
if (!$it_dept_row || $it_dept_row->num_rows === 0) {
    $conn->query("INSERT INTO departments (name) VALUES ('IT Support')");
}
$it_dept_row = $conn->query("SELECT id FROM departments WHERE name = 'IT Support' LIMIT 1");
if ($it_dept_row && $it_dept_row->num_rows > 0) {
    $it_dept_id = (int)$it_dept_row->fetch_assoc()['id'];
    $conn->query("UPDATE users SET department_id = $it_dept_id WHERE role = 'IT Support' AND department_id IS NULL");
}

$departments = $conn->query("SELECT id, name, created_at FROM departments ORDER BY name");
$dept_list = [];
if ($departments && $departments->num_rows > 0) {
    while ($row = $departments->fetch_assoc()) {
        $dept_list[] = $row;
    }
}

// For each department get HOD and Specialists (users with role=Specialist and this department_id)
$hod_by_dept = [];
$specialists_by_dept = [];
$it_support_dept_id = null;
$it_support_users = [];
foreach ($dept_list as $d) {
    $did = (int)$d['id'];
    $hod_by_dept[$did] = null;
    $specialists_by_dept[$did] = [];
    if ($d['name'] === 'IT Support') {
        $it_support_dept_id = $did;
    }
}
if (count($dept_list) > 0) {
    $ids = array_map(function ($x) { return $x['id']; }, $dept_list);
    $placeholders = implode(',', array_map('intval', $ids));
    $users = $conn->query("SELECT id, username, department_id, is_hod FROM users WHERE role = 'Specialist' AND department_id IN ($placeholders) ORDER BY is_hod DESC, username");
    if ($users && $users->num_rows > 0) {
        while ($u = $users->fetch_assoc()) {
            $did = (int)$u['department_id'];
            if (!empty($u['is_hod'])) {
                $hod_by_dept[$did] = $u;
            } else {
                $specialists_by_dept[$did][] = $u;
            }
        }
    }
}
// IT Support users (role = IT Support; not Specialists) — show under IT Support department
if ($it_support_dept_id !== null) {
    $it_res = $conn->query("SELECT id, username, created_at FROM users WHERE role = 'IT Support' AND (department_id = $it_support_dept_id OR department_id IS NULL) ORDER BY username");
    if ($it_res && $it_res->num_rows > 0) {
        while ($row = $it_res->fetch_assoc()) $it_support_users[] = $row;
    }
}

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
    <title>Departments - Super Admin | I Lit My Sport</title>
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
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-6 border-b border-slate-100">
            <p class="text-xs text-slate-400 font-bold uppercase tracking-widest">Super Admin</p>
            <p class="text-slate-700 font-black text-sm mt-1">Centre for Sports Science</p>
        </div>
        <nav class="p-4 space-y-1 flex-1 min-h-0 overflow-y-auto">
            <a href="super_admin_dashboard.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                Dashboard
            </a>
            <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                My Profile
            </a>
            <a href="central_scheduler.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                Live Calendar
            </a>
            <a href="super_admin_interns.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                Interns
            </a>
            <a href="super_admin_departments.php" class="flex items-center gap-3 px-4 py-3 bg-blue-50 text-blue-600 border border-blue-100 font-black rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                Departments
            </a>
            <a href="super_admin_coach_colleges.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"/></svg>
                Coach/Colleges
            </a>
            <a href="super_admin_branches.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                Branches
            </a>
            <a href="super_admin_revenue.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Revenue
            </a>
        </nav>
        <div class="p-4 border-t border-slate-100">
            <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-2.5 bg-red-50 text-red-500 hover:bg-red-500 hover:text-white border border-red-200 rounded-xl transition font-bold text-sm">Logout</a>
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
                <h1 class="text-2xl font-bold text-[#0a192f]">Departments</h1>
                <p class="text-slate-500 text-sm mt-1">Create a department, then assign an HOD/Consultant (required). You can then add Specialists. They log in as <strong>Specialist</strong>.</p>
            </div>
            <a href="super_admin_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if ($success_msg): ?>
            <div class="mb-4 p-4 bg-green-900/30 border border-green-600/50 text-green-300 rounded-xl"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
            <div class="mb-4 p-4 bg-red-900/30 border border-red-600/50 text-red-300 rounded-xl"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <!-- Step 1: Create Department -->
            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6 mb-6">
                <div class="flex items-center gap-2 mb-1">
                    <span class="flex items-center justify-center w-8 h-8 rounded-full bg-purple-600/30 text-purple-400 text-sm font-bold">1</span>
                    <h2 class="text-lg font-bold text-slate-800">Create Department</h2>
                </div>
                <p class="text-slate-500 text-sm mb-4 ml-10">Add a new department. You must then assign an HOD/Consultant for that department; after that you can add Specialists.</p>
                <form method="post" class="flex flex-wrap items-end gap-4 ml-10">
                    <input type="hidden" name="add_department" value="1">
                    <div class="flex-1 min-w-[200px]">
                        <label class="block text-sm text-slate-500 mb-1">Department name</label>
                        <input type="text" name="department_name" required maxlength="100" placeholder="e.g. Physiotherapy" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-slate-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none">
                    </div>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-medium px-5 py-2 rounded-xl transition">Create Department</button>
                </form>
            </div>

            <?php if (empty($dept_list)): ?>
            <div class="bg-white/90/50 border border-white/50 rounded-2xl p-10 text-center text-slate-500">
                <p class="text-lg">No departments yet.</p>
                <p class="text-sm mt-2">Create a department above. For each department you must add an HOD/Consultant, then you can add Specialists.</p>
            </div>
            <?php else: ?>
            <p class="text-slate-500 text-sm mb-4">For each department, add an HOD/Consultant (required), then you can add Specialists.</p>
            <div class="space-y-4">
                <?php foreach ($dept_list as $dept):
                    $did = (int)$dept['id'];
                    $is_it_support_dept = ($dept['name'] === 'IT Support');
                    $hod = $hod_by_dept[$did] ?? null;
                    $specialists = $specialists_by_dept[$did] ?? [];
                ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl overflow-hidden">
                    <div class="p-4 flex justify-between items-center border-b border-white/50/70">
                        <h3 class="text-lg font-bold text-slate-800"><?php echo htmlspecialchars($dept['name']); ?></h3>
                        <?php if (!$is_it_support_dept): ?>
                        <form method="post" class="inline" onsubmit="return confirm('Remove this department? HOD and Specialists will be unlinked.');">
                            <input type="hidden" name="delete_department" value="<?php echo $did; ?>">
                            <button type="submit" class="text-red-400 hover:text-red-300 text-sm">Remove department</button>
                        </form>
                        <?php else: ?>
                        <span class="text-slate-500 text-sm">IT Support users (not Specialists)</span>
                        <?php endif; ?>
                    </div>
                    <div class="p-4 space-y-6">
                    <?php if ($is_it_support_dept): ?>
                        <!-- IT Support department: list IT Support users only; no HOD/Specialist -->
                        <div>
                            <h4 class="text-sm font-semibold text-[#0a192f] uppercase tracking-wider mb-3">IT Support users</h4>
                            <p class="text-slate-500 text-sm mb-3">Users with role <strong>IT Support</strong> created from the Super Admin Dashboard appear here. They log in and access the IT Control dashboard; they are not Specialists.</p>
                            <?php if (empty($it_support_users)): ?>
                            <p class="text-slate-500 text-sm p-3 bg-gray-900/30 rounded-lg border border-white/50">No IT Support users yet. Create them from the Super Admin Dashboard (Create New User → Role: IT Support).</p>
                            <?php else: ?>
                            <ul class="space-y-2">
                                <?php foreach ($it_support_users as $u): ?>
                                <li class="flex items-center justify-between p-3 bg-slate-50 rounded-xl border border-slate-100 text-sm">
                                    <span class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($u['username']); ?></span>
                                    <span class="text-slate-500 text-xs"><?php echo !empty($u['created_at']) ? date('M j, Y', strtotime($u['created_at'])) : ''; ?></span>
                                    <form method="post" class="inline" onsubmit="return confirm('Remove this IT Support user?');">
                                        <input type="hidden" name="delete_dept_user_id" value="<?php echo (int)$u['id']; ?>">
                                        <button type="submit" class="text-red-400 hover:text-red-300 text-xs">Remove</button>
                                    </form>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <!-- Step 2 (required): HOD / Consultant -->
                        <div>
                            <div class="flex items-center gap-2 mb-3">
                                <span class="flex items-center justify-center w-6 h-6 rounded-full bg-amber-600/50 text-amber-300 text-xs font-bold">2</span>
                                <h4 class="text-sm font-semibold text-[#0a192f] uppercase tracking-wider">HOD / Consultant <span class="text-amber-400 font-normal normal-case">(required)</span></h4>
                            </div>
                            <?php if ($hod): ?>
                            <div class="flex flex-wrap items-center justify-between gap-2 p-3 bg-slate-50 rounded-xl border border-slate-100">
                                <span class="text-green-400 font-medium"><?php echo htmlspecialchars($hod['username']); ?></span>
                                <span class="text-xs text-slate-500">Logs in as Specialist</span>
                                <form method="post" class="inline" onsubmit="return confirm('Remove this HOD?');">
                                    <input type="hidden" name="delete_dept_user_id" value="<?php echo (int)$hod['id']; ?>">
                                    <button type="submit" class="text-red-400 hover:text-red-300 text-sm">Remove</button>
                                </form>
                            </div>
                            <?php else: ?>
                            <div class="p-4 bg-amber-900/20 rounded-lg border border-amber-600/40">
                                <p class="text-amber-200/90 text-sm mb-3">This department must have an HOD/Consultant. Add one below.</p>
                                <form method="post" class="space-y-3 max-w-md">
                                    <input type="hidden" name="add_hod" value="1">
                                    <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                    <input type="text" name="hod_username" required placeholder="Username / email" class="w-full bg-white/90 backdrop-blur-2xl border border-white/50 rounded-lg px-3 py-2 text-white text-sm focus:border-purple-500 outline-none">
                                    <input type="password" name="hod_password" required placeholder="Password" class="w-full bg-white/90 backdrop-blur-2xl border border-white/50 rounded-lg px-3 py-2 text-white text-sm focus:border-purple-500 outline-none">
                                    <button type="submit" class="bg-green-600 hover:bg-green-500 text-white text-sm font-medium px-4 py-2 rounded-lg transition">Create HOD</button>
                                </form>
                            </div>
                            <?php endif; ?>
                        </div>
                        <!-- Step 3 (optional): Specialists - only when HOD exists -->
                        <div>
                            <div class="flex items-center gap-2 mb-3">
                                <span class="flex items-center justify-center w-6 h-6 rounded-full bg-gray-600/50 text-[#0a192f] text-xs font-bold">3</span>
                                <h4 class="text-sm font-semibold text-[#0a192f] uppercase tracking-wider">Specialists <span class="text-slate-500 font-normal normal-case">(optional)</span></h4>
                            </div>
                            <?php if ($hod): ?>
                            <?php if (!empty($specialists)): ?>
                            <ul class="space-y-2 mb-3">
                                <?php foreach ($specialists as $s): ?>
                                <li class="flex items-center justify-between p-2 bg-slate-50 rounded-xl text-sm border border-slate-100">
                                    <span class="text-slate-700"><?php echo htmlspecialchars($s['username']); ?></span>
                                    <form method="post" class="inline" onsubmit="return confirm('Remove this Specialist?');">
                                        <input type="hidden" name="delete_dept_user_id" value="<?php echo (int)$s['id']; ?>">
                                        <button type="submit" class="text-red-400 hover:text-red-300 text-xs">Remove</button>
                                    </form>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                            <details class="group">
                                <summary class="cursor-pointer list-none flex items-center gap-2 p-3 bg-gray-900/30 rounded-lg border border-white/50 hover:border-slate-200 text-[#0a192f] text-sm">
                                    <span class="text-purple-400">+</span> Add Specialist (optional)
                                </summary>
                                <div class="mt-2 p-4 bg-gray-900/30 rounded-lg border border-white/50">
                                    <form method="post" class="flex flex-wrap gap-2 max-w-2xl">
                                        <input type="hidden" name="add_specialist" value="1">
                                        <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                        <input type="text" name="specialist_username" required placeholder="Specialist username" class="flex-1 min-w-[140px] bg-white/90 backdrop-blur-2xl border border-white/50 rounded-lg px-3 py-2 text-white text-sm focus:border-purple-500 outline-none">
                                        <input type="password" name="specialist_password" required placeholder="Password" class="w-32 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-lg px-3 py-2 text-white text-sm focus:border-purple-500 outline-none">
                                        <button type="submit" class="bg-blue-600 hover:bg-blue-500 text-white text-sm font-medium px-4 py-2 rounded-lg transition">Add Specialist</button>
                                    </form>
                                </div>
                            </details>
                            <?php if (empty($specialists)): ?>
                            <p class="text-slate-500 text-xs mt-1">No specialists yet. Use “Add Specialist” above to add one.</p>
                            <?php endif; ?>
                            <?php else: ?>
                            <p class="text-slate-500 text-sm p-3 bg-gray-900/30 rounded-lg border border-white/50">Add an HOD/Consultant for this department first, then you can add Specialists.</p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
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


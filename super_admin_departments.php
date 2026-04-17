<?php
require_once __DIR__ . '/includes/session_init.php';

rbac_require_super_admin_or_director();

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
    session_duration INT DEFAULT 30,
    break_duration INT DEFAULT 5,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Update schema if columns are missing
$cr_dur = $conn->query("SHOW COLUMNS FROM departments LIKE 'session_duration'");
if (!$cr_dur || $cr_dur->num_rows === 0) $conn->query("ALTER TABLE departments ADD COLUMN session_duration INT DEFAULT 30");
$cr_brk = $conn->query("SHOW COLUMNS FROM departments LIKE 'break_duration'");
if (!$cr_brk || $cr_brk->num_rows === 0) $conn->query("ALTER TABLE departments ADD COLUMN break_duration INT DEFAULT 5");

// Ensure "Counselling" and "IT Support" departments exist
foreach (['Counselling', 'IT Support'] as $special_dept) {
    $check = $conn->prepare("SELECT id FROM departments WHERE name = ? LIMIT 1");
    $check->bind_param("s", $special_dept);
    $check->execute();
    if ($check->get_result()->num_rows === 0) {
        $ins = $conn->prepare("INSERT INTO departments (name) VALUES (?)");
        $ins->bind_param("s", $special_dept);
        $ins->execute();
        $ins->close();
    }
    $check->close();
}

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
        if ($chk && $chk->num_rows > 0) {
            $dname = $chk->fetch_assoc()['name'];
            if (in_array($dname, ['IT Support', 'Counselling'])) {
                $error_msg = "The '{$dname}' department cannot be removed.";
            } else {
                $conn->query("UPDATE users SET department_id = NULL, is_hod = 0 WHERE department_id = $dept_id");
                $conn->query("DELETE FROM departments WHERE id = $dept_id");
                $success_msg = 'Department removed.';
            }
        }
    }
}

// Update Department Durations
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_durations'])) {
    $dept_id = (int)($_POST['dept_id'] ?? 0);
    $session_dur = (int)($_POST['session_duration'] ?? 30);
    $break_dur = (int)($_POST['break_duration'] ?? 5);
    if ($dept_id > 0) {
        $stmt = $conn->prepare("UPDATE departments SET session_duration = ?, break_duration = ? WHERE id = ?");
        $stmt->bind_param("iii", $session_dur, $break_dur, $dept_id);
        if ($stmt->execute()) {
            $success_msg = "Durations updated.";
        } else {
            $error_msg = "Could not update durations.";
        }
        $stmt->close();
    }
}

// Ensure "IT Support" department ID is fetched for user mapping
$it_dept_row = $conn->query("SELECT id FROM departments WHERE name = 'IT Support' LIMIT 1");
if ($it_dept_row && $it_dept_row->num_rows > 0) {
    $it_dept_id = (int)$it_dept_row->fetch_assoc()['id'];
    $conn->query("UPDATE users SET department_id = $it_dept_id WHERE role = 'IT Support' AND department_id IS NULL");
}

$departments = $conn->query("SELECT id, name, session_duration, break_duration, created_at FROM departments ORDER BY name");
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

    <!-- Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>

    <!-- Combined Sidebar -->
    <aside id="mobile-sidebar" class="w-64 bg-white/80 backdrop-blur-2xl border-r border-white/50 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden text-[#0a192f]">
        <div class="p-8 border-b border-white/50">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-[#005af5] rounded-xl flex items-center justify-center text-white font-black text-xl shadow-lg shadow-blue-500/20">C</div>
                <div>
                    <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Sports Science Engine</p>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5"><?php echo rbac_session_effective_role() === 'Director' ? 'Director Dashboard' : 'Super Admin Dashboard'; ?></p>
                </div>
            </div>
        </div>

        <nav class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
            <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Main Menu</p>
            <a href="<?php echo htmlspecialchars(rbac_super_admin_area_dashboard_href()); ?>" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                🏠 Dashboard
            </a>
            <a href="super_admin_staff_attendance.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                📋 Staff Attendance
            </a>
            <a href="super_admin_my_attendance.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                🗓️ My Attendance
            </a>
            <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                👤 My Profile
            </a>
            <a href="central_scheduler.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                📅 Scheduler
            </a>

            <div class="pt-4 mt-4 border-t border-white/50">
                <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Management</p>
                <a href="super_admin_interns.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🎓 Interns
                </a>
                <a href="super_admin_departments.php" class="flex items-center gap-3 px-4 py-3 bg-blue-100 text-blue-600 font-bold rounded-xl transition-all text-sm">
                    🏢 Departments
                </a>
                <a href="super_admin_coach_colleges.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🏫 Coach/College/Company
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
        <?php
        $it_header_title = 'Departments';
        $it_header_subtitle = 'Manage clinical departments, HODs, and Specialists.';
        $it_header_extra = '<a href="' . rbac_super_admin_area_dashboard_href() . '" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if ($success_msg): ?>
            <div class="mb-4 p-4 bg-green-900/30 border border-green-600/50 text-green-300 rounded-xl"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
            <div class="mb-4 p-4 bg-red-900/30 border border-red-600/50 text-red-300 rounded-xl"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <!-- Tab Navigation -->
            <div class="flex gap-2 mb-6 bg-white/50 backdrop-blur-xl p-1.5 rounded-2xl border border-white/50 w-fit">
                <button onclick="switchTab('management')" id="tab-btn-management" class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all duration-300 bg-[#005af5] text-white shadow-lg shadow-blue-500/20">
                    🏢 Management
                </button>
                <button onclick="switchTab('durations')" id="tab-btn-durations" class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all duration-300 text-slate-500 hover:text-[#005af5] hover:bg-white">
                    ⏱️ Session Duration
                </button>
            </div>

            <!-- Tab: Management -->
            <div id="tab-management" class="space-y-6">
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
                            <div class="p-4 bg-amber-50 rounded-lg border border-amber-200">
                                <p class="text-amber-700 text-sm mb-3 font-medium">This department must have an HOD/Consultant. Add one below.</p>
                                <form method="post" class="space-y-3 max-w-md">
                                    <input type="hidden" name="add_hod" value="1">
                                    <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                    <input type="text" name="hod_username" required placeholder="Username / email" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-slate-700 text-sm focus:border-blue-500 outline-none">
                                    <input type="password" name="hod_password" required placeholder="Password" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-slate-700 text-sm focus:border-blue-500 outline-none">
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
                                <summary class="cursor-pointer list-none flex items-center gap-2 p-3 bg-slate-50 rounded-lg border border-slate-200 hover:border-slate-300 text-slate-700 text-sm">
                                    <span class="text-blue-600 font-bold">+</span> Add Specialist (optional)
                                </summary>
                                <div class="mt-2 p-4 bg-slate-50 border border-slate-100 rounded-lg">
                                    <form method="post" class="flex flex-wrap gap-2 max-w-2xl">
                                        <input type="hidden" name="add_specialist" value="1">
                                        <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                        <input type="text" name="specialist_username" required placeholder="Specialist username" class="flex-1 min-w-[140px] bg-white border border-slate-200 rounded-lg px-3 py-2 text-slate-700 text-sm focus:border-blue-500 outline-none">
                                        <input type="password" name="specialist_password" required placeholder="Password" class="w-32 bg-white border border-slate-200 rounded-lg px-3 py-2 text-slate-700 text-sm focus:border-blue-500 outline-none">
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
            </div> <!-- End of tab-management -->

            <!-- Tab: Session Durations -->
            <div id="tab-durations" class="hidden space-y-4">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <h2 class="text-lg font-bold text-slate-800 mb-2">Session durations</h2>
                    <p class="text-slate-500 text-sm mb-6">Manage session and break durations for all clinical departments and counselling. These values determine the time slots shown during booking.</p>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <?php foreach ($dept_list as $dept): 
                            $did = (int)$dept['id'];
                            $sdur = (int)($dept['session_duration'] ?? 30);
                            $bdur = (int)($dept['break_duration'] ?? 5);
                        ?>
                        <div class="bg-slate-50 rounded-2xl border border-slate-100 p-5 shadow-sm hover:shadow-md transition">
                            <div class="flex justify-between items-start mb-4">
                                <h3 class="font-bold text-slate-800"><?php echo htmlspecialchars($dept['name']); ?></h3>
                                <span class="bg-blue-100 text-blue-600 text-[10px] font-black px-2 py-0.5 rounded-full uppercase">Interval: <?php echo $sdur + $bdur; ?>m</span>
                            </div>
                            <form method="post" class="space-y-4">
                                <input type="hidden" name="update_durations" value="1">
                                <input type="hidden" name="dept_id" value="<?php echo $did; ?>">
                                <div>
                                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-widest mb-1.5">Session (mins)</label>
                                    <input type="number" name="session_duration" value="<?php echo $sdur; ?>" required min="5" step="5" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm focus:border-blue-500 outline-none transition">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-widest mb-1.5">Break (mins)</label>
                                    <input type="number" name="break_duration" value="<?php echo $bdur; ?>" required min="0" step="1" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm focus:border-blue-500 outline-none transition">
                                </div>
                                <button type="submit" class="w-full bg-white hover:bg-blue-600 hover:text-white text-blue-600 border border-blue-600/30 font-bold py-2 rounded-xl text-xs transition shadow-sm">Save changes</button>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        function switchTab(tabName) {
            const mgmtTab = document.getElementById('tab-management');
            const durTab = document.getElementById('tab-durations');
            const mgmtBtn = document.getElementById('tab-btn-management');
            const durBtn = document.getElementById('tab-btn-durations');

            if (tabName === 'management') {
                mgmtTab.classList.remove('hidden');
                durTab.classList.add('hidden');
                mgmtBtn.classList.add('bg-[#005af5]', 'text-white', 'shadow-lg', 'shadow-blue-500/20');
                mgmtBtn.classList.remove('text-slate-500');
                durBtn.classList.remove('bg-[#005af5]', 'text-white', 'shadow-lg', 'shadow-blue-500/20');
                durBtn.classList.add('text-slate-500');
            } else {
                mgmtTab.classList.add('hidden');
                durTab.classList.remove('hidden');
                durBtn.classList.add('bg-[#005af5]', 'text-white', 'shadow-lg', 'shadow-blue-500/20');
                durBtn.classList.remove('text-slate-500');
                mgmtBtn.classList.remove('bg-[#005af5]', 'text-white', 'shadow-lg', 'shadow-blue-500/20');
                mgmtBtn.classList.add('text-slate-500');
            }
        }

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


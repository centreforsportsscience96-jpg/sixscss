<?php
session_start();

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
        $conn->query("UPDATE users SET department_id = NULL, is_hod = 0 WHERE department_id = $dept_id");
        $conn->query("DELETE FROM departments WHERE id = $dept_id");
        $success_msg = 'Department removed.';
    }
}

// Remove HOD or Specialist (delete user)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_dept_user_id'])) {
    $uid = (int)($_POST['delete_dept_user_id'] ?? 0);
    if ($uid > 0) {
        $conn->query("DELETE FROM users WHERE id = $uid AND role = 'Specialist'");
        $success_msg = 'User removed.';
    }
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
foreach ($dept_list as $d) {
    $did = (int)$d['id'];
    $hod_by_dept[$did] = null;
    $specialists_by_dept[$did] = [];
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

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Departments - Super Admin | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-purple-500 text-2xl">⚡</span> Super Admin
            </div>
            <p class="text-xs text-gray-400 mt-2">Centre for Sports Science</p>
        </div>
        <nav class="p-4 space-y-2 flex-1">
            <a href="super_admin_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard</a>
            <a href="super_admin_interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🎓 Interns</a>
            <a href="super_admin_departments.php" class="block px-4 py-3 bg-purple-600/20 border border-purple-500/50 text-purple-400 rounded-lg font-medium transition">📁 Departments</a>
            <a href="super_admin_coach_colleges.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏫 Coach/Colleges</a>
            <a href="super_admin_branches.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏢 Branches</a>
            <a href="super_admin_revenue.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">💰 Revenue</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">Departments</h1>
                <p class="text-gray-400 text-sm mt-1">Create departments, assign HODs, and add Specialists. HODs and Specialists log in as <strong>Specialist</strong>.</p>
            </div>
            <a href="super_admin_dashboard.php" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if ($success_msg): ?>
            <div class="mb-4 p-4 bg-green-900/30 border border-green-600/50 text-green-300 rounded-xl"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
            <div class="mb-4 p-4 bg-red-900/30 border border-red-600/50 text-red-300 rounded-xl"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-8">
                <h2 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">+ Create Department</h2>
                <form method="post" class="flex flex-wrap items-end gap-4">
                    <input type="hidden" name="add_department" value="1">
                    <div class="flex-1 min-w-[200px]">
                        <label class="block text-sm text-gray-400 mb-1">Department name</label>
                        <input type="text" name="department_name" required maxlength="100" placeholder="e.g. Physiotherapy" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-4 py-2 text-white focus:border-purple-500 outline-none">
                    </div>
                    <button type="submit" class="bg-purple-600 hover:bg-purple-500 text-white font-bold px-5 py-2 rounded-lg transition">Create Department</button>
                </form>
            </div>

            <?php if (empty($dept_list)): ?>
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-8 text-center text-gray-400">
                <p>No departments yet. Create one above, then add an HOD and Specialists for that department.</p>
            </div>
            <?php else: ?>
            <div class="space-y-6">
                <?php foreach ($dept_list as $dept):
                    $did = (int)$dept['id'];
                    $hod = $hod_by_dept[$did] ?? null;
                    $specialists = $specialists_by_dept[$did] ?? [];
                ?>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden">
                    <div class="p-6 border-b border-gray-700 flex flex-wrap justify-between items-center gap-4">
                        <h3 class="text-lg font-bold text-white"><?php echo htmlspecialchars($dept['name']); ?></h3>
                        <form method="post" class="inline" onsubmit="return confirm('Remove this department? HOD and Specialists will be unlinked.');">
                            <input type="hidden" name="delete_department" value="<?php echo $did; ?>">
                            <button type="submit" class="text-red-400 hover:text-red-300 text-sm">Remove department</button>
                        </form>
                    </div>
                    <div class="p-6 grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-400 uppercase tracking-wider mb-3">Head of Department (HOD)</h4>
                            <?php if ($hod): ?>
                            <div class="flex items-center justify-between p-3 bg-gray-900/50 rounded-lg">
                                <span class="text-green-400 font-medium"><?php echo htmlspecialchars($hod['username']); ?></span>
                                <span class="text-xs text-gray-500">Logs in as Specialist</span>
                                <form method="post" class="inline" onsubmit="return confirm('Remove this HOD?');">
                                    <input type="hidden" name="delete_dept_user_id" value="<?php echo (int)$hod['id']; ?>">
                                    <button type="submit" class="text-red-400 hover:text-red-300 text-xs">Remove</button>
                                </form>
                            </div>
                            <?php else: ?>
                            <form method="post" class="space-y-3 p-4 bg-gray-900/50 rounded-lg border border-gray-700">
                                <input type="hidden" name="add_hod" value="1">
                                <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                <input type="text" name="hod_username" required placeholder="HOD username / email" class="w-full bg-gray-800 border border-gray-600 rounded-lg px-3 py-2 text-white text-sm focus:border-purple-500 outline-none">
                                <input type="password" name="hod_password" required placeholder="Password" class="w-full bg-gray-800 border border-gray-600 rounded-lg px-3 py-2 text-white text-sm focus:border-purple-500 outline-none">
                                <button type="submit" class="bg-green-600 hover:bg-green-500 text-white text-sm font-medium px-4 py-2 rounded-lg transition">Create HOD</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h4 class="text-sm font-semibold text-gray-400 uppercase tracking-wider mb-3">Specialists</h4>
                            <ul class="space-y-2 mb-3">
                                <?php foreach ($specialists as $s): ?>
                                <li class="flex items-center justify-between p-2 bg-gray-900/50 rounded-lg text-sm">
                                    <span class="text-white"><?php echo htmlspecialchars($s['username']); ?></span>
                                    <form method="post" class="inline" onsubmit="return confirm('Remove this Specialist?');">
                                        <input type="hidden" name="delete_dept_user_id" value="<?php echo (int)$s['id']; ?>">
                                        <button type="submit" class="text-red-400 hover:text-red-300 text-xs">Remove</button>
                                    </form>
                                </li>
                                <?php endforeach; ?>
                                <?php if (empty($specialists)): ?>
                                <li class="text-gray-500 text-sm p-2">No specialists yet.</li>
                                <?php endif; ?>
                            </ul>
                            <?php if ($hod): ?>
                            <form method="post" class="flex flex-wrap gap-2 p-4 bg-gray-900/50 rounded-lg border border-gray-700">
                                <input type="hidden" name="add_specialist" value="1">
                                <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                <input type="text" name="specialist_username" required placeholder="Specialist username" class="flex-1 min-w-[120px] bg-gray-800 border border-gray-600 rounded-lg px-3 py-2 text-white text-sm focus:border-purple-500 outline-none">
                                <input type="password" name="specialist_password" required placeholder="Password" class="w-28 bg-gray-800 border border-gray-600 rounded-lg px-3 py-2 text-white text-sm focus:border-purple-500 outline-none">
                                <button type="submit" class="bg-blue-600 hover:bg-blue-500 text-white text-sm font-medium px-4 py-2 rounded-lg transition">Add Specialist</button>
                            </form>
                            <?php else: ?>
                            <p class="text-gray-500 text-sm p-4">Create the HOD for this department first, then you can add Specialists.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>

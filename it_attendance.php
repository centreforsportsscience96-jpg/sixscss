<?php
session_start();

$allowed_role = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed_role) {
    header('Location: login.html');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}

// Ensure attendance_rules table exists
$conn->query("CREATE TABLE IF NOT EXISTS attendance_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_name VARCHAR(120) NOT NULL,
    rule_description TEXT NULL,
    applicable_to VARCHAR(50) NOT NULL DEFAULT 'All',
    rule_value VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_applicable (applicable_to),
    KEY idx_active (is_active)
)");

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_rule'])) {
        $rule_name = trim($_POST['rule_name'] ?? '');
        $rule_description = trim($_POST['rule_description'] ?? '');
        $applicable_to = trim($_POST['applicable_to'] ?? 'All');
        $rule_value = trim($_POST['rule_value'] ?? '');
        if ($rule_name !== '') {
            $stmt = $conn->prepare("INSERT INTO attendance_rules (rule_name, rule_description, applicable_to, rule_value) VALUES (?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("ssss", $rule_name, $rule_description, $applicable_to, $rule_value);
                if ($stmt->execute()) {
                    $success_msg = 'Attendance rule added successfully.';
                } else {
                    $error_msg = 'Could not save rule.';
                }
                $stmt->close();
            } else {
                $error_msg = 'Database error.';
            }
        } else {
            $error_msg = 'Rule name is required.';
        }
    } elseif (isset($_POST['delete_rule_id'])) {
        $id = (int)$_POST['delete_rule_id'];
        if ($id > 0) {
            $conn->query("DELETE FROM attendance_rules WHERE id = " . $id);
            $success_msg = 'Rule removed.';
        }
    } elseif (isset($_POST['toggle_rule_id'])) {
        $id = (int)$_POST['toggle_rule_id'];
        if ($id > 0) {
            $conn->query("UPDATE attendance_rules SET is_active = NOT is_active WHERE id = " . $id);
            $success_msg = 'Rule updated.';
        }
    }
}

$rules = [];
$res = $conn->query("SELECT id, rule_name, rule_description, applicable_to, rule_value, is_active, created_at FROM attendance_rules ORDER BY created_at DESC");
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) $rules[] = $row;
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance – IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: #e2e8f0; font-family: ui-sans-serif, system-ui, sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-slate-900 border-r border-slate-700 hidden md:flex flex-col flex-shrink-0">
        <div class="p-6 border-b border-slate-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-400 text-2xl">⚙</span> IT Control
            </div>
            <p class="text-xs text-slate-400 mt-2">Logged in as: <?php echo htmlspecialchars($_SESSION['login_username'] ?? $_SESSION['role'] ?? 'User'); ?></p>
        </div>
        <nav class="p-4 space-y-2 flex-1">
            <a href="it_dashboard.php" class="block px-4 py-3 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition">👥 User & Access</a>
            <a href="it_joining_form.php" class="block px-4 py-3 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition">📋 Joining Form</a>
            <a href="it_attendance.php" class="block px-4 py-3 bg-blue-600/20 border border-blue-500/50 text-blue-300 rounded-lg font-medium">📅 Attendance</a>
            <a href="it_dashboard.php" class="block px-4 py-3 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition">📋 System Logs</a>
            <a href="it_dashboard.php" class="block px-4 py-3 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition">📦 Master Data</a>
        </nav>
        <div class="p-4 border-t border-slate-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-400 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-slate-800 border-b border-slate-700 px-6 py-4 flex-shrink-0 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-white">Attendance</h1>
                <p class="text-slate-400 text-sm mt-1">Control attendance for all roles and manage attendance rules.</p>
            </div>
            <a href="it_dashboard.php" class="px-4 py-2 bg-slate-600 hover:bg-slate-500 text-white rounded-lg font-medium transition">← Back to IT Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6">
            <?php if ($success_msg): ?>
                <div class="mb-4 p-4 bg-green-900/30 border border-green-500/50 text-green-300 rounded-xl"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="mb-4 p-4 bg-red-900/30 border border-red-500/50 text-red-300 rounded-xl"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <div class="mb-8 bg-slate-800 border border-slate-700 rounded-2xl p-6">
                <h2 class="text-lg font-bold text-white border-b border-slate-600 pb-2 mb-4">Attendance control</h2>
                <p class="text-slate-400 text-sm mb-4">View and manage attendance by role. Use the links below to open the relevant attendance pages.</p>
                <div class="flex flex-wrap gap-4">
                    <a href="admin_attendance.php" class="inline-flex items-center gap-2 px-4 py-2 bg-slate-600 hover:bg-slate-500 text-white rounded-lg transition text-sm">Admin / Staff Attendance</a>
                    <a href="specialist_attendance.php" class="inline-flex items-center gap-2 px-4 py-2 bg-slate-600 hover:bg-slate-500 text-white rounded-lg transition text-sm">Specialist Attendance</a>
                    <a href="specialist_interns.php" class="inline-flex items-center gap-2 px-4 py-2 bg-slate-600 hover:bg-slate-500 text-white rounded-lg transition text-sm">Interns List &amp; Attendance</a>
                </div>
            </div>

            <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-slate-700 flex flex-wrap justify-between items-center gap-4">
                    <h2 class="text-lg font-bold text-white">Attendance rules</h2>
                    <button type="button" id="btnAddRule" class="px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-lg transition">Add Attendance rules</button>
                </div>

                <div id="addRuleForm" class="hidden p-6 border-b border-slate-700 bg-slate-800/80">
                    <h3 class="text-md font-semibold text-white mb-4">New attendance rule</h3>
                    <form method="post" class="space-y-4 max-w-xl">
                        <input type="hidden" name="add_rule" value="1">
                        <div>
                            <label class="block text-slate-400 text-sm mb-1">Rule name</label>
                            <input type="text" name="rule_name" required class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none" placeholder="e.g. Mark present window start">
                        </div>
                        <div>
                            <label class="block text-slate-400 text-sm mb-1">Description (optional)</label>
                            <textarea name="rule_description" rows="2" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none resize-none" placeholder="When staff can mark attendance start..."></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-400 text-sm mb-1">Applies to</label>
                            <select name="applicable_to" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="All">All</option>
                                <option value="Interns">Interns</option>
                                <option value="Specialist">Specialist</option>
                                <option value="Admin">Admin</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-400 text-sm mb-1">Value (optional)</label>
                            <input type="text" name="rule_value" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none" placeholder="e.g. 08:55">
                        </div>
                        <div class="flex gap-3">
                            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white font-medium rounded-lg transition">Save rule</button>
                            <button type="button" id="btnCancelRule" class="px-4 py-2 bg-slate-600 hover:bg-slate-500 text-white font-medium rounded-lg transition">Cancel</button>
                        </div>
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-900/50 text-slate-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">Rule name</th>
                                <th class="p-4 font-medium">Description</th>
                                <th class="p-4 font-medium">Applies to</th>
                                <th class="p-4 font-medium">Value</th>
                                <th class="p-4 font-medium">Status</th>
                                <th class="p-4 font-medium text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-700 text-sm">
                            <?php if (empty($rules)): ?>
                            <tr>
                                <td colspan="6" class="p-8 text-center text-slate-500">No attendance rules yet. Click <strong>Add Attendance rules</strong> to create one.</td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($rules as $r): ?>
                            <tr class="hover:bg-slate-700/30">
                                <td class="p-4 font-medium text-white"><?php echo htmlspecialchars($r['rule_name']); ?></td>
                                <td class="p-4 text-slate-400"><?php echo htmlspecialchars($r['rule_description'] ?? '—'); ?></td>
                                <td class="p-4 text-slate-300"><?php echo htmlspecialchars($r['applicable_to']); ?></td>
                                <td class="p-4 text-slate-400"><?php echo htmlspecialchars($r['rule_value'] ?? '—'); ?></td>
                                <td class="p-4">
                                    <span class="px-2 py-1 rounded text-xs font-medium <?php echo (int)$r['is_active'] ? 'bg-green-900/40 text-green-300' : 'bg-slate-600 text-slate-400'; ?>">
                                        <?php echo (int)$r['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                                <td class="p-4 text-right">
                                    <form method="post" class="inline-block" onsubmit="return confirm('Toggle active status?');">
                                        <input type="hidden" name="toggle_rule_id" value="<?php echo (int)$r['id']; ?>">
                                        <button type="submit" class="text-blue-400 hover:text-blue-300 text-sm"><?php echo (int)$r['is_active'] ? 'Deactivate' : 'Activate'; ?></button>
                                    </form>
                                    <form method="post" class="inline-block ml-2" onsubmit="return confirm('Remove this rule?');">
                                        <input type="hidden" name="delete_rule_id" value="<?php echo (int)$r['id']; ?>">
                                        <button type="submit" class="text-red-400 hover:text-red-300 text-sm">Remove</button>
                                    </form>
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

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var btnAdd = document.getElementById('btnAddRule');
        var btnCancel = document.getElementById('btnCancelRule');
        var formBlock = document.getElementById('addRuleForm');
        if (btnAdd && formBlock) {
            btnAdd.addEventListener('click', function() {
                formBlock.classList.remove('hidden');
            });
        }
        if (btnCancel && formBlock) {
            btnCancel.addEventListener('click', function() {
                formBlock.classList.add('hidden');
            });
        }
    });
    </script>
</body>
</html>

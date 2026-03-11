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

$success_msg = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_user_id'])) {
    $del_id = (int)$_POST['delete_user_id'];
    $conn->query("DELETE FROM users WHERE id = $del_id AND role = 'Interns'");
    $success_msg = "Intern user removed.";
}

$interns_list = $conn->query("SELECT u.id, u.username, u.created_at, u.registration_id, r.full_name, r.photo_path FROM users u LEFT JOIN registrations r ON r.id = u.registration_id AND LOWER(TRIM(COALESCE(r.category,''))) = 'intern' WHERE u.role = 'Interns' ORDER BY u.created_at DESC");
$intern_count = $interns_list ? $interns_list->num_rows : 0;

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Interns - Super Admin | I Lit My Sport</title>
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
            <a href="my_profile.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👤 My Profile</a>
            <a href="central_scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Live Calendar</a>
            <a href="super_admin_interns.php" class="block px-4 py-3 bg-purple-600/20 border border-purple-500/50 text-purple-400 rounded-lg font-medium transition">🎓 Interns</a>
            <a href="super_admin_departments.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📁 Departments</a>
            <a href="super_admin_coach_colleges.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏫 Coach/Colleges</a>
            <a href="super_admin_branches.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏢 Branches</a>
            <a href="super_admin_revenue.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">💰 Revenue</a>
            <a href="it_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">⚙ IT Control Panel</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">Interns</h1>
                <p class="text-gray-400 text-sm mt-1">Users with role <strong>Interns</strong> — created via registration or Super Admin.</p>
            </div>
            <a href="super_admin_dashboard.php" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if ($success_msg): ?>
                <div class="mb-6 p-4 bg-green-900/30 border border-green-500 text-green-400 rounded-lg"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>

            <div class="mb-6 flex flex-wrap items-center gap-4">
                <div class="bg-gray-800 border border-gray-700 px-6 py-3 rounded-xl">
                    <span class="text-gray-400 text-sm">Total Intern users</span>
                    <span class="text-2xl font-bold text-yellow-400 ml-2"><?php echo (int)$intern_count; ?></span>
                </div>
                <div class="bg-gray-800 border border-gray-700 px-6 py-3 rounded-xl">
                    <span class="text-gray-400 text-sm">Intern registrations</span>
                    <span class="text-2xl font-bold text-white ml-2"><?php echo (int)$intern_reg_count; ?></span>
                </div>
                <?php if (!empty($batch_counts)): ?>
                <div class="bg-gray-800 border border-gray-700 px-6 py-3 rounded-xl">
                    <span class="text-gray-400 text-sm">Current batch</span>
                    <span class="text-2xl font-bold text-white ml-2">Batch <?php echo $current_batch; ?></span>
                </div>
                <div class="text-gray-400 text-sm">Cap: <?php echo $cap_per_batch; ?> per batch</div>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($batch_counts as $bn => $cnt): ?>
                        <span class="px-3 py-1 bg-gray-700 rounded-lg text-xs">Batch <?php echo (int)$bn; ?>: <?php echo (int)$cnt; ?>/<?php echo $cap_per_batch; ?></span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 border-b border-gray-700">
                    <h2 class="text-lg font-bold">Intern Users</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-900/50 text-gray-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium w-16">Sl.no</th>
                                <th class="p-4 font-medium w-14">Photo</th>
                                <th class="p-4 font-medium">Name</th>
                                <th class="p-4 font-medium">Created</th>
                                <th class="p-4 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700 text-sm">
                            <?php
                            if ($interns_list && $interns_list->num_rows > 0) {
                                $sl = 0;
                                while ($row = $interns_list->fetch_assoc()) {
                                    $sl++;
                                    $display_name = trim($row['full_name'] ?? '') !== '' ? $row['full_name'] : $row['username'];
                                    $reg_id = (int)($row['registration_id'] ?? 0);
                                    $name_cell = $reg_id > 0
                                        ? "<a href='specialist_intern_view.php?id=" . $reg_id . "' class='text-white hover:text-purple-400 underline underline-offset-2 transition'>" . htmlspecialchars($display_name) . "</a>"
                                        : htmlspecialchars($display_name);
                                    $sa_photo = trim($row['photo_path'] ?? '');
                                    $sa_initial = $display_name !== '' ? strtoupper(substr($display_name, 0, 1)) : '?';
                                    $sa_avatar = $sa_photo
                                        ? "<div class='w-10 h-10 rounded-full bg-gray-700 border border-gray-600 overflow-hidden flex-shrink-0 relative'><img src='" . htmlspecialchars($sa_photo, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-gray-700 flex items-center justify-center text-sm font-bold text-gray-400' style='display:none'>" . htmlspecialchars($sa_initial) . "</span></div>"
                                        : "<div class='w-10 h-10 rounded-full bg-gray-700 border border-gray-600 flex items-center justify-center text-sm font-bold text-gray-400'>" . htmlspecialchars($sa_initial) . "</div>";
                                    echo "<tr class='hover:bg-gray-700/50 transition'>";
                                    echo "<td class='p-4 text-gray-400 font-medium'>" . $sl . "</td>";
                                    echo "<td class='p-4'>" . $sa_avatar . "</td>";
                                    echo "<td class='p-4 font-medium text-white'>" . $name_cell . "</td>";
                                    echo "<td class='p-4 text-gray-400'>" . date('M j, Y g:i A', strtotime($row['created_at'])) . "</td>";
                                    echo "<td class='p-4 text-right'>";
                                    echo "<form method='POST' class='inline' onsubmit=\"return confirm('Remove this intern user?');\">";
                                    echo "<input type='hidden' name='delete_user_id' value='" . (int)$row['id'] . "'>";
                                    echo "<button type='submit' class='text-red-400 hover:text-red-300 text-xs'>Remove</button>";
                                    echo "</form>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='5' class='p-8 text-center text-gray-500'>No Intern users yet. They appear here when created via registration or from the Dashboard.</td></tr>";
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

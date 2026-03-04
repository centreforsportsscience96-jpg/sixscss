<?php
session_start();

// 1. SECURITY KICK-OUT
if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Admin';

// 2. DATABASE CONNECTION (Update these!)
$servername = "localhost";
$username = "ilitmysport_admin"; 
$password = "CSSsixs@123";        
$dbname = "ilitmysport_sportdb";    

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// 3. HANDLE NEW STAFF SUBMISSION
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

// 4. FETCH CURRENT STAFF DIRECTORY
$staff_list = $conn->query("SELECT * FROM staff ORDER BY department ASC, role ASC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Staff - I Lit My Sport</title>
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
                <span class="text-blue-500 text-2xl">⚡</span> Centre for Sports
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php echo $active_role; ?></span></p>
        </div>
        
        <nav class="p-4 space-y-2 flex-1">
            <a href="admin_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard Hub</a>
            <a href="scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Central Scheduler</a>
            <a href="interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🎓 Interns</a>
        </nav>

        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">Staff & Intern Directory</h1>
                <p class="text-gray-400 text-sm">Add and manage your clinic's personnel.</p>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            
            <?php if ($success_msg): ?>
                <div class="mb-6 p-4 bg-green-900/30 border border-green-500 text-green-400 rounded-lg">
                    <?php echo $success_msg; ?>
                </div>
            <?php endif; ?>

            <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg mb-8">
                <h2 class="text-lg font-bold mb-4 border-b border-gray-700 pb-2">➕ Add New Personnel</h2>
                
                <form method="POST" action="manage_staff.php" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <div class="md:col-span-1">
                        <label class="block text-sm font-medium text-gray-400 mb-1">Full Name</label>
                        <input required type="text" name="full_name" class="w-full bg-gray-900 border border-gray-600 rounded-lg p-3 text-white focus:border-blue-500 outline-none" placeholder="e.g. Dr. Rajesh">
                    </div>

                    <div class="md:col-span-1">
                        <label class="block text-sm font-medium text-gray-400 mb-1">Role</label>
                        <select required name="role" class="w-full bg-gray-900 border border-gray-600 rounded-lg p-3 text-white focus:border-blue-500 outline-none">
                            <option value="">Select Role</option>
                            <option value="Department Head">Department Head</option>
                            <option value="Specialist">Specialist</option>
                            <option value="Intern">Intern</option>
                        </select>
                    </div>

                    <div class="md:col-span-1">
                        <label class="block text-sm font-medium text-gray-400 mb-1">Department</label>
                        <select required name="department" class="w-full bg-gray-900 border border-gray-600 rounded-lg p-3 text-white focus:border-blue-500 outline-none">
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
                        <button type="submit" name="add_staff" class="w-full bg-blue-600 hover:bg-blue-500 text-white font-bold py-3 rounded-lg transition-all shadow-lg shadow-blue-500/20">
                            Save to Directory
                        </button>
                    </div>
                </form>
            </div>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 border-b border-gray-700">
                    <h2 class="text-lg font-bold">CSS Staff List</h2>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-900/50 text-gray-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">ID</th>
                                <th class="p-4 font-medium">Full Name</th>
                                <th class="p-4 font-medium">Department</th>
                                <th class="p-4 font-medium">Role</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700 text-sm">
                            <?php
                            if ($staff_list && $staff_list->num_rows > 0) {
                                while($row = $staff_list->fetch_assoc()) {
                                    
                                    // Badge coloring for roles
                                    $role_badge = "bg-gray-500/20 text-gray-400 border-gray-500/50";
                                    if ($row['role'] == 'Department Head') $role_badge = "bg-purple-500/20 text-purple-400 border-purple-500/50";
                                    if ($row['role'] == 'Specialist') $role_badge = "bg-blue-500/20 text-blue-400 border-blue-500/50";
                                    if ($row['role'] == 'Intern') $role_badge = "bg-yellow-500/20 text-yellow-400 border-yellow-500/50";

                                    echo "<tr class='hover:bg-gray-700/50 transition'>";
                                    echo "<td class='p-4 text-gray-500'>#" . $row['staff_id'] . "</td>";
                                    echo "<td class='p-4 font-bold text-white'>" . htmlspecialchars($row['full_name']) . "</td>";
                                    echo "<td class='p-4 text-gray-300'>" . htmlspecialchars($row['department']) . "</td>";
                                    echo "<td class='p-4'><span class='px-3 py-1 rounded-full text-xs font-medium border " . $role_badge . "'>" . $row['role'] . "</span></td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='4' class='p-8 text-center text-gray-500'>No staff members have been added yet. Use the form above to add your first member.</td></tr>";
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
<?php 
if (isset($conn)) $conn->close(); 
?>
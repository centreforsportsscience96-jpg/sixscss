<?php
session_start();

// SECURITY KICK-OUT
if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Specialist';
$user_id = (int) ($_SESSION['user_id'] ?? 0);

// DATABASE CONNECTION
$servername = "localhost";
$username = "ilitmysport_admin"; 
$password = "CSSsixs@123";        
$dbname = "ilitmysport_sportdb";    

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// Ensure staff has user_id; get this specialist's staff_id (from linked staff or auto-created row)
$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) $conn->query("ALTER TABLE staff ADD COLUMN user_id INT NULL DEFAULT NULL");
foreach (['appointment_date', 'appointment_time'] as $c) {
    $rc = $conn->query("SHOW COLUMNS FROM registrations LIKE '$c'");
    if (!$rc || $rc->num_rows === 0) {
        if ($c === 'appointment_date') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_date DATE NULL DEFAULT NULL");
        if ($c === 'appointment_time') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_time TIME NULL DEFAULT NULL");
    }
}
$staff_id = 0;
if ($user_id > 0) {
    $r = $conn->query("SELECT staff_id FROM staff WHERE user_id = $user_id LIMIT 1");
    if ($r && $r->num_rows > 0) $staff_id = (int) $r->fetch_row()[0];
}

// FETCH STATS (only this specialist's allotted/completed)
$allotted_count = 0;
$completed_count = 0;
$my_patients = null;
if ($staff_id > 0) {
    $allotted_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE appointment_status='Allotted' AND allotted_staff_id = $staff_id")->fetch_row()[0] ?? 0;
    $completed_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE appointment_status='Completed' AND allotted_staff_id = $staff_id")->fetch_row()[0] ?? 0;
    $my_patients = $conn->query("
        SELECT r.*, s.full_name as specialist_name, s.department,
               r.appointment_date, r.appointment_time
        FROM registrations r
        JOIN staff s ON r.allotted_staff_id = s.staff_id
        WHERE r.appointment_status = 'Allotted' AND r.allotted_staff_id = $staff_id
        ORDER BY r.appointment_date ASC, r.appointment_time ASC, r.reg_date DESC
    ");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Specialist Portal - I Lit My Sport</title>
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
                <span class="text-blue-500 text-2xl">⚡</span> CSS Clinical
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-green-400 font-bold"><?php echo $active_role; ?></span></p>
        </div>
        
        <nav class="p-4 space-y-2 flex-1">
            <a href="specialist_dashboard.php" class="block px-4 py-3 bg-green-600/20 border border-green-500/50 text-green-400 rounded-lg font-medium transition">🏠 My Workspace</a>
            <a href="specialist_attendance.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 My Attendance</a>
            <a href="specialist_scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 My Schedule</a>
            <a href="specialist_interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👥 Interns</a>
            <a href="#" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 Patient Records</a>
            <a href="#" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🧪 Lab Data & Reports</a>
        </nav>

        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">Clinical Workspace</h1>
            </div>
            <button class="bg-gray-700 hover:bg-gray-600 text-white px-5 py-2 rounded-lg font-bold shadow-lg transition border border-gray-600">
                🔍 Search Athlete
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <a href="specialist_attendance.php" class="block mb-6 p-4 bg-green-900/20 border border-green-500/50 rounded-xl text-green-300 hover:bg-green-900/30 transition">
                <span class="font-medium">📋 My Attendance</span> — Mark start of day (In Office / Out of Office) and end of day. You appear as available for patient booking only when marked <strong>In Office</strong>.
            </a>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Today's Queue</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $allotted_count; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-400 text-2xl">⏳</div>
                </div>
                
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Completed Sessions</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $completed_count; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-green-400 text-2xl">✅</div>
                </div>

                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Pending Notes</p>
                        <p class="text-3xl font-bold text-red-400 mt-1">2</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-red-500/20 flex items-center justify-center text-red-400 text-2xl">📝</div>
                </div>
            </div>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 border-b border-gray-700 flex justify-between items-center">
                    <h2 class="text-lg font-bold">Athletes &amp; Visitors Allotted to You</h2>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-900/50 text-gray-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">Patient Name</th>
                                <th class="p-4 font-medium">Category</th>
                                <th class="p-4 font-medium">Sport / Purpose</th>
                                <th class="p-4 font-medium">Appointment</th>
                                <th class="p-4 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700 text-sm">
                            <?php
                            if ($staff_id <= 0) {
                                echo "<tr><td colspan='5' class='p-8 text-center text-gray-500'>Your account is not linked to a staff profile. Contact the front desk so they can link you in Manage Staff; then your booked appointments will appear here.</td></tr>";
                            } elseif ($my_patients && $my_patients->num_rows > 0) {
                                while($row = $my_patients->fetch_assoc()) {
                                    $purpose = $row['visit_purpose'];
                                    if (!empty($row['sport_type'])) {
                                        $purpose = $row['sport_type'] . " - " . $row['visit_purpose'];
                                    }
                                    $cat = isset($row['category']) ? ucwords(str_replace('_', ' ', $row['category'])) : '—';
                                    $apt_date = isset($row['appointment_date']) && $row['appointment_date'] ? date('M j, Y', strtotime($row['appointment_date'])) : '—';
                                    $apt_time = isset($row['appointment_time']) && $row['appointment_time'] ? date('g:i A', strtotime($row['appointment_time'])) : '—';
                                    $apt_str = $apt_date . ' · ' . $apt_time;

                                    echo "<tr class='hover:bg-gray-700/50 transition'>";
                                    echo "<td class='p-4 font-bold text-white'>" . htmlspecialchars($row['full_name']) . "</td>";
                                    echo "<td class='p-4 text-gray-400'><span class='bg-gray-700 px-2 py-1 rounded text-xs'>" . htmlspecialchars($cat) . "</span></td>";
                                    echo "<td class='p-4 text-gray-300'>" . htmlspecialchars($purpose) . "</td>";
                                    echo "<td class='p-4 text-blue-400'>" . htmlspecialchars($apt_str) . "</td>";
                                    echo "<td class='p-4 text-right'>";
                                    echo "<button class='inline-block bg-green-600 hover:bg-green-500 text-white px-3 py-2 rounded border border-green-600 text-xs transition shadow'>Start Session</button>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='5' class='p-8 text-center text-gray-500'>No one allotted to you yet. Appointments booked by the front desk will appear here.</td></tr>";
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
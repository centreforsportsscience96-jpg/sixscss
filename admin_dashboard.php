<?php
session_start();

// 1. SECURITY KICK-OUT: If they aren't logged in, send them to login.html
if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Admin';

// 2. DATABASE CONNECTION (Update these if needed)
$servername = "localhost";
$username = "ilitmysport_admin"; 
$password = "CSSsixs@123";        
$dbname = "ilitmysport_sportdb";    

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// 3. FETCH QUICK STATS
// UPDATED: Now counts BOTH 'athlete' and 'special_athlete'
$athlete_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category IN ('athlete', 'special_athlete')")->fetch_row()[0] ?? 0;
$intern_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category='intern'")->fetch_row()[0] ?? 0;
$visitor_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category='visitor'")->fetch_row()[0] ?? 0;

$batch_counts = [];
$batch_res = $conn->query("SELECT batch_number, COUNT(*) AS c FROM registrations WHERE category = 'intern' AND batch_number IS NOT NULL GROUP BY batch_number ORDER BY batch_number");
if ($batch_res) while ($r = $batch_res->fetch_assoc()) $batch_counts[(int)$r['batch_number']] = (int)$r['c'];
$current_batch = $batch_counts ? max(array_keys($batch_counts)) : 0;
$cap_per_batch = 50;

// 4. FETCH RECENT REGISTRATIONS — exclude interns; they are shown only under the Interns tab
$recent_regs = $conn->query("SELECT * FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) != 'intern' ORDER BY reg_date DESC LIMIT 5");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Front Desk Dashboard - I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        /* Custom scrollbar for the table */
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Centre for Sports Science
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php echo $active_role; ?></span></p>
        </div>
        
        <nav class="p-4 space-y-2 flex-1">
            <a href="admin_dashboard.php" class="block px-4 py-3 bg-blue-600/20 border border-blue-500/50 text-blue-400 rounded-lg font-medium transition">🏠 Dashboard Hub</a>
            <a href="scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Central Scheduler</a>
            <a href="interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🎓 Interns</a>
            <a href="billing.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">💰 Billing</a>
        </nav>

        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">Front Desk </h1>
            </div>
            <a href="register.html" target="_blank" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg font-bold shadow-lg transition flex items-center gap-2">
                <span>+ New Registration</span>
            </a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Total Athletes</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $athlete_count; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-400 text-2xl">🏃</div>
                </div>
                
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Total Interns</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $intern_count; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-400 text-2xl">🎓</div>
                </div>

                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Total Visitors</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $visitor_count; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-green-400 text-2xl">👁️</div>
                </div>
            </div>

            <?php if ($intern_count > 0): ?>
            <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg mb-8">
                <h2 class="text-lg font-bold border-b border-gray-700 pb-2 mb-3">🎓 Intern Batches (cap <?php echo $cap_per_batch; ?> per batch)</h2>
                <p class="text-gray-400 text-sm mb-3">Current batch: <span class="font-bold text-yellow-400"><?php echo $current_batch ? 'Batch ' . $current_batch : '—'; ?></span></p>
                <div class="flex flex-wrap gap-3">
                    <?php foreach ($batch_counts as $bn => $cnt): ?>
                        <span class="px-4 py-2 bg-gray-700 rounded-lg text-sm">Batch <?php echo (int)$bn; ?>: <strong><?php echo (int)$cnt; ?></strong>/<?php echo $cap_per_batch; ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 border-b border-gray-700 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-bold">Recent Walk-ins & Registrations</h2>
                    <p class="text-xs text-gray-500">Athletes, visitors &amp; other non-intern only. Interns are in <a href="interns.php" class="text-yellow-400 hover:underline font-medium">🎓 Interns</a> tab.</p>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-900/50 text-gray-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">Name</th>
                                <th class="p-4 font-medium">Category</th>
                                <th class="p-4 font-medium">Purpose/Sport</th>
                                <th class="p-4 font-medium">Contact</th>
                                <th class="p-4 font-medium">Date Registered</th>
                                <th class="p-4 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700 text-sm">
                            <?php
                            if ($recent_regs && $recent_regs->num_rows > 0) {
                                while($row = $recent_regs->fetch_assoc()) {
                                    
                                    // Set badge colors based on category
                                    $badge = "bg-gray-500/20 text-gray-300 border-gray-500/50";
                                    if ($row['category'] == 'athlete') $badge = "bg-blue-500/20 text-blue-400 border-blue-500/50";
                                    if ($row['category'] == 'special_athlete') $badge = "bg-purple-500/20 text-purple-400 border-purple-500/50"; // Purple badge for Special Athletes
                                    if ($row['category'] == 'intern') $badge = "bg-yellow-500/20 text-yellow-400 border-yellow-500/50";
                                    if ($row['category'] == 'visitor') $badge = "bg-green-500/20 text-green-400 border-green-500/50";

                                    // Determine what to show in the "Purpose" column
                                    $purpose = $row['visit_purpose'];
                                    if (($row['category'] == 'athlete' || $row['category'] == 'special_athlete') && !empty($row['sport_type'])) {
                                        $purpose = $row['sport_type'] . " - " . $row['visit_purpose'];
                                    }

                                    // Format Category text to look nice (e.g. "Special_athlete" -> "Special Athlete")
                                    $display_category = ucwords(str_replace('_', ' ', $row['category']));

                                    echo "<tr class='hover:bg-gray-700/50 transition'>";
                                    echo "<td class='p-4 font-bold text-white'>" . htmlspecialchars($row['full_name']) . "</td>";
                                    echo "<td class='p-4'><span class='px-3 py-1 rounded-full text-xs font-medium border " . $badge . "'>" . $display_category . "</span></td>";
                                    echo "<td class='p-4 text-gray-300'>" . htmlspecialchars($purpose) . "</td>";
                                    echo "<td class='p-4 text-gray-400'>" . htmlspecialchars($row['phone']) . "</td>";
                                    echo "<td class='p-4 text-gray-400'>" . date('M j, Y g:i A', strtotime($row['reg_date'])) . "</td>";
                                    echo "<td class='p-4 text-right'>";
                                    echo "<a href='scheduler.php' class='inline-block bg-blue-600 hover:bg-blue-500 text-white px-3 py-2 rounded border border-blue-600 text-xs transition shadow'>Scheduler</a>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='6' class='p-8 text-center text-gray-500'>No walk-ins or registrations (excluding interns). View <a href='interns.php' class='text-yellow-400 hover:underline'>Interns</a> for intern listings.</td></tr>";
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
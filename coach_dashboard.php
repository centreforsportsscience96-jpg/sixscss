<?php
session_start();

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Coach') {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Coach';

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// Placeholder stats – can be filtered by coach/college later
$referred_athletes = $conn->query("SELECT COUNT(*) FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete') AND TRIM(COALESCE(referred_by,'')) != ''")->fetch_row()[0] ?? 0;
$intern_total = $conn->query("SELECT COUNT(*) FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern'")->fetch_row()[0] ?? 0;
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coach/College Dashboard - I Lit My Sport</title>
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
                <span class="text-cyan-500 text-2xl">🏫</span> CSS
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-cyan-400 font-bold">Coach/College</span></p>
        </div>

        <nav class="p-4 space-y-2 flex-1">
            <a href="coach_dashboard.php" class="block px-4 py-3 bg-cyan-600/20 border border-cyan-500/50 text-cyan-400 rounded-lg font-medium transition">🏠 Dashboard</a>
        </nav>

        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">

        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">Coach / College Portal</h1>
                <p class="text-gray-400 text-sm mt-1">Welcome back. Manage your referred athletes and college information.</p>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Referred Athletes (system)</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $referred_athletes; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-cyan-500/20 flex items-center justify-center text-cyan-400 text-2xl">🏃</div>
                </div>

                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Interns (all)</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $intern_total; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-400 text-2xl">🎓</div>
                </div>
            </div>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 border-b border-gray-700">
                    <h2 class="text-lg font-bold">Quick links</h2>
                </div>
                <div class="p-6 space-y-3">
                    <p class="text-gray-400 text-sm">Use this portal to view information relevant to coaches and college coordinators. More features can be added here (e.g. list of athletes you referred, interns from your college).</p>
                    <a href="register.html" target="_blank" class="inline-block bg-cyan-600 hover:bg-cyan-500 text-white px-5 py-2 rounded-lg font-medium transition">Register new athlete / intern</a>
                </div>
            </div>
        </div>
    </main>
</body>
</html>

<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || empty($_SESSION['ams_permission'])) {
    header("Location: login.html");
    exit;
}

$active_role = rbac_session_effective_role();
$user_id = (int)($_SESSION['user_id'] ?? 0);

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

// Simple page title and breadcrumb
$page_title = "Athlete Management System (AMS)";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #cbd5e1; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <?php 
    // Determine which sidebar to include based on role
    if ($active_role === 'IT Support' || $active_role === 'Super Admin') {
        $it_nav_active = 'ams';
        include __DIR__ . '/includes/it_sidebar.php';
    } elseif ($active_role === 'Specialist' || $active_role === 'Centre Head' || $active_role === 'Department Head') {
        $nav_active = 'ams';
        include __DIR__ . '/includes/specialist_sidebar.php';
    } elseif ($active_role === 'Admin' || $active_role === 'Frontdesk') {
        $nav_active = 'ams';
        include __DIR__ . '/includes/admin_sidebar.php';
    } else {
        // Fallback for other roles if they get the permission
        $nav_active = 'ams';
        if (file_exists(__DIR__ . '/includes/admin_sidebar.php')) {
            include __DIR__ . '/includes/admin_sidebar.php';
        }
    }
    ?>

    <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <!-- Header -->
        <header class="h-[100px] min-h-[100px] bg-white/90 backdrop-blur-2xl shadow-sm border-b border-white/50 z-10 relative px-6 flex justify-between items-center shrink-0">
            <div>
                <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight"><?php echo $page_title; ?></h1>
                <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Comprehensive Athlete Performance Tracking</p>
            </div>
            
            <div class="flex items-center gap-4">
                <div class="text-right mr-2 hidden md:block">
                    <p class="text-sm font-bold text-slate-700"><?php echo htmlspecialchars($_SESSION['login_username'] ?? 'User'); ?></p>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider"><?php echo htmlspecialchars($active_role); ?></p>
                </div>
                <div class="w-10 h-10 bg-blue-100 rounded-xl flex items-center justify-center text-blue-600 font-bold shadow-sm">
                    <?php echo strtoupper(substr($_SESSION['login_username'] ?? 'U', 0, 1)); ?>
                </div>
            </div>
        </header>

        <!-- Content Area -->
        <div class="flex-1 overflow-y-auto p-8 custom-scrollbar">
            <div class="max-w-6xl mx-auto">
                <div class="bg-white rounded-3xl shadow-sm border border-slate-200 p-12 text-center">
                    <div class="w-20 h-20 bg-blue-50 rounded-2xl flex items-center justify-center text-blue-600 text-3xl mx-auto mb-6 shadow-sm">📊</div>
                    <h2 class="text-3xl font-black text-slate-800 mb-4 tracking-tight">Welcome to AMS</h2>
                    <p class="text-slate-500 max-w-lg mx-auto leading-relaxed mb-8">
                        The Athlete Management System provides advanced analytics, longitudinal performance tracking, and medical history oversight for all registered athletes.
                    </p>
                    
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 text-left">
                        <div class="p-6 bg-slate-50 rounded-2xl border border-slate-100">
                            <div class="text-xl mb-3">📈</div>
                            <h3 class="font-bold text-slate-800 mb-1">Performance Hub</h3>
                            <p class="text-xs text-slate-500 leading-relaxed">Track benchmarks, testing results, and progression charts over time.</p>
                        </div>
                        <div class="p-6 bg-slate-50 rounded-2xl border border-slate-100">
                            <div class="text-xl mb-3">🏥</div>
                            <h3 class="font-bold text-slate-800 mb-1">Medical Records</h3>
                            <p class="text-xs text-slate-500 leading-relaxed">Secure access to clinical assessments, physiotherapy reports, and injury history.</p>
                        </div>
                        <div class="p-6 bg-slate-50 rounded-2xl border border-slate-100">
                            <div class="text-xl mb-3">🗓️</div>
                            <h3 class="font-bold text-slate-800 mb-1">Training Load</h3>
                            <p class="text-xs text-slate-500 leading-relaxed">Monitor S&C sessions, training intensity, and recovery metrics.</p>
                        </div>
                    </div>
                    
                    <div class="mt-12 pt-8 border-t border-slate-100">
                        <p class="text-sm text-slate-400 italic">This module is currently being finalized with live data integration.</p>
                    </div>
                </div>
            </div>
        </div>
    </main>

</body>
</html>
<?php $conn->close(); ?>

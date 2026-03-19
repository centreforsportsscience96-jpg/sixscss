<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Super Admin') {
    header("Location: login.html");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Coach/Colleges - Super Admin | I Lit My Sport</title>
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
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-purple-500 text-2xl">⚡</span> Super Admin
            </div>
            <p class="text-xs text-slate-500 mt-2">Centre for Sports Science</p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="super_admin_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard</a>
            <a href="my_profile.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">👤 My Profile</a>
            <a href="central_scheduler.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 Live Calendar</a>
            <a href="super_admin_interns.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🎓 Interns</a>
            <a href="super_admin_departments.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📁 Departments</a>
            <a href="super_admin_coach_colleges.php" class="block px-4 py-3 bg-purple-600/20 border border-purple-500/50 text-purple-400 rounded-lg font-medium transition">🏫 Coach/Colleges</a>
            <a href="super_admin_branches.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏢 Branches</a>
            <a href="super_admin_revenue.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">💰 Revenue</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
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
                <h1 class="text-2xl font-bold text-[#0a192f]">Coach/Colleges</h1>
                <p class="text-slate-500 text-sm mt-1">Manage coaches and colleges.</p>
            </div>
            <a href="super_admin_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>
        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-8 text-center text-slate-500">
                <p class="text-lg">Coach/Colleges section — content coming soon.</p>
            </div>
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


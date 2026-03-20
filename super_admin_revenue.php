<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Super Admin') {
    header("Location: login.html");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) { die("Database connection failed."); }

// Revenue from Interns (amount_paid in registrations, category = intern)
$intern_revenue = 0;
$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(TRIM(COALESCE(amount_paid,'')),'') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern'");
if ($r && $row = $r->fetch_assoc()) $intern_revenue = (float)($row['total'] ?? 0);

$intern_payments = [];
$q = $conn->query("SELECT id, full_name, amount_paid, payment_mode, payment_bank, reg_date FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND TRIM(COALESCE(amount_paid,'')) != '' AND CAST(NULLIF(TRIM(amount_paid),'') AS DECIMAL(10,2)) > 0 ORDER BY reg_date DESC");
if ($q && $q->num_rows > 0) {
    while ($row = $q->fetch_assoc()) $intern_payments[] = $row;
}
$conn->close();

function fmtMoney($n) {
    return '₹' . number_format((float)$n, 2);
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
    <title>Revenue - Super Admin | I Lit My Sport</title>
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
                    <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Centre for Sports Science</p>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">Super Admin Dashboard</p>
                </div>
            </div>
        </div>

        <nav class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
            <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Main Menu</p>
            <a href="super_admin_dashboard.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                🏠 Dashboard
            </a>
            <a href="super_admin_staff_attendance.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                📋 Staff Attendance
            </a>
            <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                👤 My Profile
            </a>
            <a href="central_scheduler.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                📅 Live Calendar
            </a>

            <div class="pt-4 mt-4 border-t border-white/50">
                <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Management</p>
                <a href="super_admin_interns.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🎓 Interns
                </a>
                <a href="super_admin_departments.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🏢 Departments
                </a>
                <a href="super_admin_coach_colleges.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🏫 Coach/Colleges
                </a>
                <a href="super_admin_branches.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    📍 Branches
                </a>
                <a href="super_admin_revenue.php" class="flex items-center gap-3 px-4 py-3 bg-blue-100 text-blue-600 font-bold rounded-xl transition-all text-sm">
                    💰 Revenue
                </a>
            </div>
        </nav>

        <div class="p-6 border-t border-white/50">
            <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest">Logout</a>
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
                    <h1 class="text-2xl font-bold text-[#0a192f]">Revenue</h1>
                    <p class="text-slate-500 text-sm mt-1">View and manage revenue.</p>
                </div>
                <a href="super_admin_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
            </div>
        </header>
        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="mb-8">
                <h2 class="text-lg font-bold text-slate-800 border-b border-slate-100 pb-2 mb-4">Revenue from Interns</h2>
                <div id="internRevenueCard" class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6 shadow-lg flex items-center justify-between cursor-pointer hover:border-yellow-500/50 transition" role="button" tabindex="0" title="Click to show or hide recent payments list">
                    <div>
                        <p class="text-slate-500 text-sm font-medium uppercase tracking-wider">Total revenue (amount paid by Interns)</p>
                        <p class="text-3xl font-bold text-yellow-400 mt-1"><?php echo fmtMoney($intern_revenue); ?></p>
                        <p class="text-slate-500 text-xs mt-1">Click to view recent payments</p>
                    </div>
                    <div class="w-14 h-14 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-400 text-2xl">🎓</div>
                </div>
                <?php if (!empty($intern_payments)): ?>
                <div id="recentPaymentsList" class="mt-6 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl overflow-hidden hidden">
                    <h3 class="p-4 border-b border-white/50 text-sm font-medium text-slate-500">Recent payments from Interns</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-50/80 text-slate-500 uppercase tracking-wider border-b border-slate-100">
                                <tr>
                                    <th class="p-3 font-medium">Name</th>
                                    <th class="p-3 font-medium">Amount</th>
                                    <th class="p-3 font-medium">Mode</th>
                                    <th class="p-3 font-medium">Bank</th>
                                    <th class="p-3 font-medium">Date</th>
                                </tr>
                            </thead>
                             <tbody class="divide-y divide-slate-100">
                                <?php foreach (array_slice($intern_payments, 0, 50) as $p): ?>
                                <tr class="hover:bg-blue-50/50 transition">
                                    <td class="p-3 text-[#0a192f] font-medium"><?php echo htmlspecialchars($p['full_name']); ?></td>
                                    <td class="p-3 text-yellow-400 font-medium"><?php echo fmtMoney($p['amount_paid']); ?></td>
                                    <td class="p-3 text-[#0a192f]"><?php echo htmlspecialchars($p['payment_mode'] ?? '—'); ?></td>
                                    <td class="p-3 text-[#0a192f]"><?php echo htmlspecialchars($p['payment_bank'] ?? '—'); ?></td>
                                    <td class="p-3 text-slate-500"><?php echo $p['reg_date'] ? date('M j, Y', strtotime($p['reg_date'])) : '—'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (count($intern_payments) > 50): ?>
                    <p class="p-3 text-slate-500 text-xs border-t border-white/50">Showing latest 50 of <?php echo count($intern_payments); ?> payments.</p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-8 text-center text-slate-500">
                <p class="text-lg">Revenue from other sources — coming soon.</p>
            </div>
        </div>
    </main>
    <script>
    (function() {
        var card = document.getElementById('internRevenueCard');
        var list = document.getElementById('recentPaymentsList');
        if (card && list) {
            card.addEventListener('click', function() { list.classList.toggle('hidden'); });
            card.addEventListener('keydown', function(e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); list.classList.toggle('hidden'); } });
        }
    })();
    </script>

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


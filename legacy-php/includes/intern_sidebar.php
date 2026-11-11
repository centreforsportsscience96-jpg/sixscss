<?php
/**
 * Shared Intern Dashboard sidebar. Include after setting:
 *   $intern_nav_active = 'dashboard'|'attendance'|'program'
 */
$intern_nav_active = $intern_nav_active ?? 'dashboard';

$link_class = 'w-full flex items-center gap-3 px-4 py-3.5 rounded-xl transition-all font-bold text-xs group text-slate-500 hover:text-blue-500 hover:bg-white';
$active_class = 'w-full flex items-center gap-3 px-4 py-3.5 rounded-xl transition-all font-bold text-xs bg-blue-100 text-[#005af5] shadow-sm group';
?>
    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-tight flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span>
                <div class="leading-tight">
                    <span class="block text-blue-900 font-black tracking-tighter">Sports Science Engine</span>
                </div>
            </div>
            <p class="text-[0.65rem] text-slate-400 mt-4 uppercase font-black tracking-widest">
                Logged in as: <span class="text-yellow-500 font-bold">Intern</span>
            </p>
        </div>
        <nav class="p-4 space-y-1 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
            <a href="intern_dashboard.php" class="<?php echo $intern_nav_active === 'dashboard' ? $active_class : $link_class; ?>">
                <span class="<?php echo $intern_nav_active === 'dashboard' ? 'text-blue-600' : 'text-slate-400 group-hover:text-blue-500'; ?> transition-all">🏠</span>
                <span class="flex-1 text-left">Dashboard</span>
            </a>
            <a href="intern_attendance.php" class="<?php echo $intern_nav_active === 'attendance' ? $active_class : $link_class; ?>">
                <span class="<?php echo $intern_nav_active === 'attendance' ? 'text-blue-600' : 'text-slate-400 group-hover:text-blue-500'; ?> transition-all">📋</span>
                <span class="flex-1 text-left">My Attendance</span>
            </a>
            <a href="intern_internship_program.php" class="<?php echo $intern_nav_active === 'program' ? $active_class : $link_class; ?>">
                <span class="<?php echo $intern_nav_active === 'program' ? 'text-blue-600' : 'text-slate-400 group-hover:text-blue-500'; ?> transition-all">📅</span>
                <span class="flex-1 text-left">Internship Program</span>
            </a>
            <?php if (!empty($_SESSION['ams_permission'])): ?>
            <a href="ams.php" class="<?php echo ($intern_nav_active ?? '') === 'ams' ? $active_class : $link_class; ?>">
                <span class="<?php echo ($intern_nav_active ?? '') === 'ams' ? 'text-blue-600' : 'text-slate-400 group-hover:text-blue-500'; ?> transition-all">📊</span>
                <span class="flex-1 text-left">AMS</span>
            </a>
            <?php endif; ?>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="w-full flex items-center justify-center gap-2 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl font-bold transition-all text-sm uppercase">
                LOGOUT
            </a>
        </div>
    </aside>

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

<?php include __DIR__ . '/sidebar_collapse.inc.php'; ?>

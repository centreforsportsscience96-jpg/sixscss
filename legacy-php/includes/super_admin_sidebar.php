<?php
require_once __DIR__ . '/db.php';
/**
 * Global Super Admin Sidebar
 * Usage: $nav_active = 'dashboard'; include 'includes/super_admin_sidebar.php';
 */
$nav_active = $nav_active ?? '';
$sidebar_role = function_exists('rbac_session_effective_role') ? rbac_session_effective_role() : (string) ($_SESSION['role'] ?? 'Super Admin');
if (!in_array($sidebar_role, ['Super Admin', 'Director'], true)) {
    $sidebar_role = (string) ($_SESSION['role'] ?? 'Super Admin');
}
$sidebar_label = $sidebar_role === 'Director' ? 'Director Dashboard' : 'Super Admin Dashboard';
$dashboard_href = $sidebar_role === 'Director' ? 'director_dashboard.php' : 'super_admin_dashboard.php';
require_once __DIR__ . '/attendance_deadline_helpers.php';
$show_super_admin_my_attendance = false;
if ($sidebar_role === 'Super Admin') {
    try {
        $sb_conn_sa = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        if (!$sb_conn_sa->connect_error) {
            $show_super_admin_my_attendance = attendance_is_super_admin_enabled($sb_conn_sa);
            $sb_conn_sa->close();
        }
    } catch (Exception $e) {}
}

$pending_leaves_count = 0;
try {
    $sb_conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if (!$sb_conn->connect_error) {
        $res = $sb_conn->query("SELECT COUNT(*) as cnt FROM consultant_leave_applications WHERE status = 'pending'");
        if ($res && $row = $res->fetch_assoc()) {
            $pending_leaves_count = (int) $row['cnt'];
        }
        $sb_conn->close();
    }
} catch (Exception $e) {
}
?>
<!-- Sidebar Backdrop -->
<div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>

<!-- Combined Sidebar -->
<aside id="mobile-sidebar"
    class="w-64 bg-white/80 backdrop-blur-2xl border-r border-white/50 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden text-[#0a192f]">
    <div class="p-8 border-b border-white/50">
        <div class="flex items-center gap-3">
            <div
                class="w-10 h-10 bg-[#005af5] rounded-xl flex items-center justify-center text-white font-black text-xl shadow-lg shadow-blue-500/20">
                C</div>
            <div>
                <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Sports Science Engine</p>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">
                    <?php echo htmlspecialchars($sidebar_label); ?></p>
            </div>
        </div>
        <?php
        $sa_display_name = function_exists('rbac_session_display_name') ? rbac_session_display_name() : (trim((string)($_SESSION['full_name'] ?? $_SESSION['login_username'] ?? $sidebar_role)));
        ?>
        <a href="my_profile.php" class="mt-4 flex items-center gap-3 bg-white/80 hover:bg-white p-2.5 rounded-2xl border border-slate-200/60 shadow-xs transition group" title="View Profile">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white font-black flex items-center justify-center text-sm shadow-sm group-hover:scale-105 transition flex-shrink-0">
                <?php echo htmlspecialchars(strtoupper(substr($sa_display_name !== '' ? $sa_display_name : 'S', 0, 1))); ?>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-black text-slate-800 truncate group-hover:text-blue-600 transition" title="<?php echo htmlspecialchars($sa_display_name); ?>">
                    <?php echo htmlspecialchars($sa_display_name); ?>
                </p>
                <p class="text-[10px] font-bold text-blue-600 uppercase tracking-wider truncate">
                    <?php echo htmlspecialchars($sidebar_role); ?>
                </p>
            </div>
        </a>
    </div>



    <nav id="super-admin-sidebar-nav" class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Main Menu</p>
        <a href="<?php echo htmlspecialchars($dashboard_href); ?>"
            class="flex items-center gap-3 px-4 py-3 <?php echo ($nav_active === 'dashboard') ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            🏠 Dashboard
        </a>
        <a href="super_admin_staff_attendance.php"
            class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'staff_attendance' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            📋 Staff Attendance
        </a>
        <?php if ($show_super_admin_my_attendance): ?>
        <a href="admin_attendance.php"
            class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'my_attendance' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            📋 My Attendance
        </a>
        <?php endif; ?>

        <a href="my_profile.php"
            class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'profile' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            👤 My Profile
        </a>
        <a href="central_scheduler.php"
            class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'calendar' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            📅 Scheduler
        </a>
        <a href="super_admin_leave_requests.php"
            class="flex items-center justify-between px-4 py-3 <?php echo $nav_active === 'leave_requests' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm group">
            <span class="flex items-center gap-3">📋 Leave requests</span>
            <?php if ($pending_leaves_count > 0): ?>
                <span
                    class="bg-rose-500 text-white text-[10px] font-black px-2 py-0.5 rounded-full shadow-sm group-hover:bg-rose-600 transition-colors"><?php echo $pending_leaves_count; ?></span>
            <?php endif; ?>
        </a>
        <a href="internal_messages.php"
            class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'messages' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            📨 Messages
        </a>

        <div class="pt-4 mt-4 border-t border-white/50">
            <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Management</p>
            <a href="super_admin_interns.php"
                class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'interns' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
                🎓 Interns
            </a>
            <a href="super_admin_departments.php"
                class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'departments' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
                🏢 Departments
            </a>
            <a href="super_admin_coach_colleges.php"
                class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'coach_colleges' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
                🏫 Organization
            </a>
            <a href="super_admin_branches.php"
                class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'branches' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
                📍 Branches
            </a>
            <a href="super_admin_revenue.php"
                class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'revenue' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
                💰 Revenue
            </a>
            <a href="user_inventory.php"
                class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'inventory' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
                📦 Inventory
            </a>
            <a href="it_tickets.php"
                class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'it_tickets' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
                🎫 IT Tickets
            </a>
            <?php if (!empty($_SESSION['ams_permission'])): ?>
            <a href="ams.php"
                class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'ams' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
                📊 AMS
            </a>
            <?php endif; ?>
        </div>
    </nav>

    <div class="p-6 border-t border-white/50">
        <a href="login.html"
            class="flex items-center justify-center gap-2 w-full text-center px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest">Logout</a>
    </div>
</aside>

<!-- Mobile Sidebar Toggle Script (Global) -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var mobileMenuBtn = document.getElementById('mobile-menu-btn');
        var mobileSidebar = document.getElementById('mobile-sidebar');
        var sidebarBackdrop = document.getElementById('sidebar-backdrop');
        var sidebarNav = document.getElementById('super-admin-sidebar-nav');
        var sidebarScrollKey = 'superAdminSidebarScrollTop';

        if (sidebarNav) {
            var savedScrollTop = sessionStorage.getItem(sidebarScrollKey);
            if (savedScrollTop !== null) {
                requestAnimationFrame(function () {
                    sidebarNav.scrollTop = parseInt(savedScrollTop, 10) || 0;
                });
            }

            sidebarNav.addEventListener('click', function (event) {
                var link = event.target.closest('a[href]');
                if (!link) {
                    return;
                }

                sessionStorage.setItem(sidebarScrollKey, String(sidebarNav.scrollTop));
            });
        }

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

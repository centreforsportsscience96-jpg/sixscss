<?php
/**
 * Centre Head nav: use on centre_head_dashboard.php and central_scheduler.php (light theme).
 * Expects: $nav_active optional: 'calendar' | 'dashboard' | 'leave_requests' | 'promotions'
 */
$nav_active = $nav_active ?? 'calendar';
$centre_head_page = (string)($_GET['page'] ?? '');
$centre_head_dashboard_href = 'centre_head_dashboard.php';
$centre_head_project_href = $centre_head_dashboard_href . '?page=projects';
$is_super_user_centre_head = function_exists('rbac_is_super_user_centre_head_view') && rbac_is_super_user_centre_head_view();

$pending_leaves_count = 0;
try {
    $sb_conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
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

<!-- Sidebar Backdrop (Mobile) -->
<div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>

<!-- Sidebar -->
<aside id="mobile-sidebar"
    class="w-64 bg-white/80 backdrop-blur-2xl border-r border-white/50 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden text-[#0a192f]">

    <!-- Logo / Brand -->
    <div class="p-8 border-b border-white/50">
        <div class="flex items-center gap-3">
            <div
                class="w-10 h-10 bg-[#005af5] rounded-xl flex items-center justify-center text-white font-black text-xl shadow-lg shadow-blue-500/20">
                C</div>
            <div>
                <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Sports Science Engine</p>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">Centre
                    Head<?php if ($is_super_user_centre_head): ?> <span
                            class="text-amber-600 font-semibold normal-case">(Super User)</span><?php endif; ?></p>
            </div>
        </div>
    </div>

    <?php if ($is_super_user_centre_head): ?>
        <div class="px-6 pb-2 pt-6">
            <a href="super_user_clear_view.php"
                class="block w-full text-center px-3 py-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs font-bold hover:bg-amber-100 transition">←
                Super User hub</a>
        </div>
    <?php endif; ?>

    <!-- Nav -->
    <nav class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Main Menu</p>

        <a href="<?php echo htmlspecialchars($centre_head_dashboard_href); ?>" class="flex items-center gap-3 px-4 py-3 rounded-xl transition-all text-sm
                  <?php echo ($nav_active === 'dashboard' && $centre_head_page !== 'projects')
                      ? 'bg-blue-100 text-blue-600 font-bold'
                      : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?>">
            <span class="text-lg">🏛️</span> Dashboard
        </a>

        <a href="<?php echo htmlspecialchars($centre_head_project_href); ?>" class="flex items-center gap-3 px-4 py-3 rounded-xl transition-all text-sm
                  <?php echo $centre_head_page === 'projects'
                      ? 'bg-blue-100 text-blue-600 font-bold'
                      : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?>">
            <span class="text-lg">ðŸ§©</span> Project Module
        </a>

        <a href="centre_head_attendance.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition-all text-sm
                  <?php echo $nav_active === 'attendance'
                      ? 'bg-blue-100 text-blue-600 font-bold'
                      : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?>">
            <span class="text-lg">⏱️</span> My Attendance
        </a>

        <a href="central_scheduler.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition-all text-sm
                  <?php echo $nav_active === 'calendar'
                      ? 'bg-blue-100 text-blue-600 font-bold'
                      : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?>">
            <span class="text-lg">📅</span> Scheduler
        </a>

        <a href="centre_head_leave_requests.php" class="flex items-center justify-between px-4 py-3 rounded-xl transition-all text-sm group
                  <?php echo $nav_active === 'leave_requests'
                      ? 'bg-blue-100 text-blue-600 font-bold'
                      : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?>">
            <span class="flex items-center gap-3"><span class="text-lg">📋</span> Leave requests</span>
            <?php if ($pending_leaves_count > 0): ?>
                <span
                    class="bg-rose-500 text-white text-[10px] font-black px-2 py-0.5 rounded-full shadow-sm group-hover:bg-rose-600 transition-colors"><?php echo $pending_leaves_count; ?></span>
            <?php endif; ?>
        </a>

        <a href="centre_head_promotions.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition-all text-sm
                  <?php echo $nav_active === 'promotions'
                      ? 'bg-blue-100 text-blue-600 font-bold'
                      : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?>">
            <span class="text-lg">📣</span> Promotions
        </a>

        <a href="centre_head_projects.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition-all text-sm
                  <?php echo $nav_active === 'projects'
                      ? 'bg-blue-100 text-blue-600 font-bold'
                      : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?>">
            <span class="text-lg">🧪</span> Projects
        </a>
    </nav>

    <!-- Logout -->
    <div class="p-6 border-t border-white/50">
        <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-3
                  bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white
                  border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest">
            Logout
        </a>
    </div>
</aside>

<!-- Mobile Sidebar Toggle Script -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.getElementById('mobile-menu-btn');
        var side = document.getElementById('mobile-sidebar');
        var bd = document.getElementById('sidebar-backdrop');
        if (btn && side && bd && !btn.hasAttribute('data-ch-bound')) {
            btn.setAttribute('data-ch-bound', '1');
            function toggle() {
                var closed = side.classList.contains('-translate-x-full');
                if (closed) { side.classList.remove('-translate-x-full'); bd.classList.remove('hidden'); }
                else { side.classList.add('-translate-x-full'); bd.classList.add('hidden'); }
            }
            btn.addEventListener('click', toggle);
            bd.addEventListener('click', toggle);
        }
    });
</script>

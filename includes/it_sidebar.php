<?php
/**
 * Shared IT Control sidebar.
 * Usage: Set $it_nav_active and optionally $it_on_dashboard before including.
 */
$it_nav_active = $it_nav_active ?? '';
$it_on_dashboard = !empty($it_on_dashboard);

// Helper for rendering sidebar links
function it_nav_link($label, $href, $is_active, $icon = '') {
    $base_class = "flex items-center gap-3 px-4 py-3 rounded-xl transition-all text-sm font-semibold";
    if ($is_active) {
        $class = "$base_class bg-blue-100 text-blue-600 font-bold shadow-sm shadow-blue-500/10";
    } else {
        $class = "$base_class text-slate-500 hover:text-blue-600 hover:bg-blue-50";
    }
    
    $icon_html = $icon ? "<span class='text-lg'>$icon</span>" : "";
    echo '<a href="' . htmlspecialchars($href) . '" class="' . $class . '">' . $icon_html . $label . '</a>';
}

// Helper for rendering tab buttons (only on it_dashboard.php)
function it_nav_tab($label, $tab_id, $is_active, $icon = '') {
    $base_class = "it-tab flex items-center gap-3 px-4 py-3 rounded-xl transition-all text-sm font-semibold w-full text-left";
    if ($is_active) {
        $class = "$base_class bg-blue-100 text-blue-600 font-bold shadow-sm shadow-blue-500/10";
    } else {
        $class = "$base_class text-slate-500 hover:text-blue-600 hover:bg-blue-50";
    }
    
    $icon_html = $icon ? "<span class='text-lg'>$icon</span>" : "";
    echo '<button type="button" data-tab="' . htmlspecialchars($tab_id) . '" class="' . $class . '">' . $icon_html . $label . '</button>';
}
?>

<!-- Sidebar Backdrop (Mobile) -->
<div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>

<!-- Sidebar -->
<aside id="mobile-sidebar" class="w-64 bg-white/80 backdrop-blur-2xl border-r border-white/50 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden text-[#0a192f]">
    <div class="p-8 border-b border-white/50">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-[#005af5] rounded-xl flex items-center justify-center text-white font-black text-xl shadow-lg shadow-blue-500/20">⚙</div>
            <div>
                <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Sports Science Engine</p>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">IT System Control</p>
            </div>
        </div>
    </div>

    <nav class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Communications</p>
        <?php it_nav_link('Messages', 'internal_messages.php', $it_nav_active === 'messages', '📨'); ?>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-6 mb-2">Systems Management</p>
        <?php 
        if ($it_on_dashboard) {
            it_nav_tab('User & Access', 'users', $it_nav_active === 'user_access', '👥');
            it_nav_tab('Master Data', 'packages', $it_nav_active === 'master_data', '📦');
            it_nav_tab('System Logs', 'logs', $it_nav_active === 'system_logs', '📋');
        } else {
            it_nav_link('User & Access', 'it_dashboard.php?tab=users', $it_nav_active === 'user_access', '👥');
            it_nav_link('Master Data', 'it_dashboard.php?tab=packages', $it_nav_active === 'master_data', '📦');
            it_nav_link('System Logs', 'it_dashboard.php?tab=logs', $it_nav_active === 'system_logs', '📋');
        }
        ?>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-6 mb-2">Scheduling</p>
        <?php it_nav_link('Scheduler', 'central_scheduler.php', $it_nav_active === 'calendar', '📅'); ?>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-6 mb-2">Registries</p>
        <?php it_nav_link('Athlete / Visitors', 'it_athlete_visitors.php', $it_nav_active === 'athlete_visitors', '🏃'); ?>
        <?php it_nav_link('Interns', 'it_interns.php', $it_nav_active === 'interns', '🎓'); ?>
        <?php it_nav_link('Dynamic Ingestion', 'dynamic_data_ingestion.php', $it_nav_active === 'dynamic_ingestion', '📊'); ?>
        <?php it_nav_link('Forms', 'it_joining_form.php', $it_nav_active === 'joining_form', '📋'); ?>
        <?php it_nav_link('Billing', 'it_billing.php', $it_nav_active === 'it_billing', '💰'); ?>
        <?php it_nav_link('Attendance Registry', 'it_attendance.php', $it_nav_active === 'attendance', '📅'); ?>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-6 mb-2">Staff Utility</p>
        <?php it_nav_link('My Attendance', 'it_my_attendance.php', $it_nav_active === 'my_attendance', '📋'); ?>
    </nav>

    <div class="p-6 border-t border-white/50">
        <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest">Logout</a>
    </div>
</aside>

<!-- Sidebar Mobile Logic -->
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

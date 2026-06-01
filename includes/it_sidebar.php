<?php
/**
 * Shared IT Control sidebar.
 * Usage: Set $it_nav_active and optionally $it_on_dashboard before including.
 */
$it_nav_active = $it_nav_active ?? '';
$it_on_dashboard = !empty($it_on_dashboard);
$it_page = (string)($_GET['page'] ?? '');
$it_dashboard_href = 'it_main_dashboard.php';
$it_project_href = $it_dashboard_href . '?page=projects';
$it_current_script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));

$it_pending_report_requests = 0;
$it_pending_tickets = 0;
$it_pending_leave_requests = 0;
$it_show_leave_requests = false;
if (!isset($it_skip_request_count) && isset($_SESSION['is_logged_in'])) {
    $it_role_sidebar = function_exists('rbac_session_effective_role') ? rbac_session_effective_role() : (string)($_SESSION['role'] ?? '');
    if ($it_role_sidebar === 'IT Support' || $it_role_sidebar === 'Super Admin') {
        require_once __DIR__ . '/report_edit_access.php';
        $it_count_conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
        if (!$it_count_conn->connect_error) {
            $it_count_conn->set_charset('utf8mb4');
            $it_pending_report_requests = report_edit_count_pending_it($it_count_conn);
            
            // Count pending IT tickets
            $tr = $it_count_conn->query("SELECT COUNT(*) as cnt FROM it_tickets WHERE status = 'Pending'");
            if ($tr) {
                $tr_row = $tr->fetch_assoc();
                $it_pending_tickets = (int)($tr_row['cnt'] ?? 0);
            }

            require_once __DIR__ . '/consultant_leave_helper.php';
            $it_uid = (int)($_SESSION['user_id'] ?? 0);
            $it_show_leave_requests = consultant_leave_user_is_it_coordinator($it_count_conn, $it_uid);
            if ($it_show_leave_requests) {
                $it_pending_leave_requests = consultant_leave_pending_it_support_count($it_count_conn);
            }
            
            $it_count_conn->close();
        }
    }
}

// Helper for rendering sidebar links
function it_nav_link(string $label, string $href, bool $is_active, string $icon = '') {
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
function it_nav_tab(string $label, string $tab_id, bool $is_active, string $icon = '') {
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
    <a href="my_profile.php" class="p-8 border-b border-white/50 block hover:bg-blue-50/50 transition-colors">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-[#005af5] rounded-xl flex items-center justify-center text-white font-black text-xl shadow-lg shadow-blue-500/20">⚙</div>
            <div>
                <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Sports Science Engine</p>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">IT System Control</p>
            </div>
        </div>
    </a>

    <?php if (function_exists('rbac_is_super_user_it_support_view') && rbac_is_super_user_it_support_view()): ?>
    <div class="px-6 pb-2">
        <a href="super_user_clear_view.php" class="block w-full text-center px-3 py-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs font-bold hover:bg-amber-100 transition">← Super User hub</a>
    </div>
    <?php endif; ?>

    <nav class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Overview</p>
        <?php it_nav_link('Project Module', $it_project_href, $it_page === 'projects', 'Project'); ?>
        <?php it_nav_link('Dashboard', 'it_main_dashboard.php', $it_nav_active === 'overview', '📈'); ?>
        
        <?php
        $ticket_label = 'Tickets Raised';
        $ticket_base = "flex items-center justify-between px-4 py-3 rounded-xl transition-all text-sm font-semibold";
        if ($it_nav_active === 'it_tickets') {
            $ticket_class = $ticket_base . ' bg-blue-100 text-blue-600 font-bold shadow-sm shadow-blue-500/10';
        } else {
            $ticket_class = $ticket_base . ' text-slate-500 hover:text-blue-600 hover:bg-blue-50';
        }
        ?>
        <a href="it_support_tickets.php" class="<?php echo $ticket_class; ?>">
            <div class="flex items-center gap-3">
                <span class="text-lg">🎫</span>
                <span><?php echo $ticket_label; ?></span>
            </div>
            <?php if ($it_pending_tickets > 0): ?>
                <span class="relative flex h-5 w-5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex items-center justify-center rounded-full h-5 w-5 bg-red-600 text-white text-[10px] font-bold"><?php echo $it_pending_tickets; ?></span>
                </span>
            <?php endif; ?>
        </a>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-6 mb-2">Communications</p>
        <?php it_nav_link('Messages', 'internal_messages.php', $it_nav_active === 'messages', '📨'); ?>
        <?php
        $req_label = 'Requests';
        if ($it_pending_report_requests > 0) {
            $req_label .= ' (' . (int)$it_pending_report_requests . ')';
        }
        $req_base = "flex items-center gap-3 px-4 py-3 rounded-xl transition-all text-sm font-semibold";
        if ($it_nav_active === 'requests') {
            $req_class = $req_base . ' bg-blue-100 text-blue-600 font-bold shadow-sm shadow-blue-500/10';
        } else {
            $req_class = $req_base . ' text-slate-500 hover:text-blue-600 hover:bg-blue-50';
        }
        if ($it_pending_report_requests > 0) {
            $req_class .= ' ring-2 ring-amber-400 ring-offset-2 ring-offset-white bg-amber-50/90 text-amber-900 font-bold';
        }
        echo '<a href="it_requests.php" class="' . htmlspecialchars($req_class, ENT_QUOTES, 'UTF-8') . '"><span class="text-lg">📬</span>' . htmlspecialchars($req_label) . '</a>';
        ?>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-6 mb-2">Systems Management</p>
        <?php 
        if ($it_on_dashboard) { 
            it_nav_tab('User & Access', 'users', $it_nav_active === 'user_access', '👥');
            it_nav_tab('System Logs', 'logs', $it_nav_active === 'system_logs', '📋');
        } else {
            it_nav_link('User & Access', 'it_dashboard.php?tab=users', $it_nav_active === 'user_access', '👥');
            it_nav_link('System Logs', 'it_dashboard.php?tab=logs', $it_nav_active === 'system_logs', '📋');
        }
        it_nav_link('Departments', 'it_departments_management.php', $it_nav_active === 'departments', '🏢');
        ?>
        <?php it_nav_link('Reports Configuration', 'it_reports_configuration.php', $it_nav_active === 'reports_configuration', '📄'); ?>
        <?php it_nav_link('FAQ & Roles', 'it_faq_roles.php', $it_nav_active === 'faq_roles', '💡'); ?>
        <?php if (!empty($_SESSION['ams_permission'])): ?>
            <?php it_nav_link('AMS', 'ams.php', $it_nav_active === 'ams', '📊'); ?>
        <?php endif; ?>

        <?php it_nav_link('Benchmarks Library', 'biomech_benchmark_library.php', $it_nav_active === 'benchmarks' || $it_current_script === 'biomech_benchmark_library.php', 'Bench'); ?>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-6 mb-2">Scheduling</p>
        <?php it_nav_link('Scheduler', 'central_scheduler.php', $it_nav_active === 'calendar', '📅'); ?>
        <?php it_nav_link('Cancel appointments', 'it_cancel_appointments.php', $it_nav_active === 'cancel_appointments', '❌'); ?>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-6 mb-2">Registries</p>
        <?php it_nav_link('Onboard', 'it_athlete_visitors.php', $it_nav_active === 'athlete_visitors', '🏃'); ?>
        <?php it_nav_link('Projects', 'projects.php', $it_nav_active === 'projects', '🎮'); ?>
        <?php it_nav_link('Interns', 'it_interns.php', $it_nav_active === 'interns', '🎓'); ?>
        <?php it_nav_link('Dynamic Ingestion', 'dynamic_data_ingestion.php', $it_nav_active === 'dynamic_ingestion', '📊'); ?>
        <?php it_nav_link('Forms', 'it_joining_form.php', $it_nav_active === 'joining_form', '📋'); ?>
        <?php it_nav_link('Billing', 'it_billing.php', $it_nav_active === 'it_billing', '💰'); ?>
        <?php it_nav_link('Attendance Registry', 'it_attendance.php', $it_nav_active === 'attendance', '📅'); ?>
        <?php it_nav_link('Leave calendar cycle', 'it_leave_calendar_cycle.php', $it_nav_active === 'leave_calendar_cycle', '🗓️'); ?>
        <?php it_nav_link('Probation cycles', 'it_probation_cycles.php', $it_nav_active === 'probation_cycles', '⏳'); ?>
        <?php it_nav_link('Complimentary leave', 'it_complimentary_leave.php', $it_nav_active === 'complimentary_leave', '🎁'); ?>
        <?php it_nav_link('Inventory', 'user_inventory.php', $it_nav_active === 'inventory', '📦'); ?>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-6 mb-2">Staff Utility</p>
        <?php if (!empty($it_show_leave_requests)): ?>
        <?php
        $leave_req_base = "flex items-center justify-between px-4 py-3 rounded-xl transition-all text-sm font-semibold";
        if ($it_nav_active === 'leave_requests') {
            $leave_req_class = $leave_req_base . ' bg-blue-100 text-blue-600 font-bold shadow-sm shadow-blue-500/10';
        } else {
            $leave_req_class = $leave_req_base . ' text-slate-500 hover:text-blue-600 hover:bg-blue-50';
        }
        ?>
        <a href="it_leave_requests.php" class="<?php echo $leave_req_class; ?>">
            <span class="flex items-center gap-3"><span class="text-lg">📋</span> Leave requests</span>
            <?php if ($it_pending_leave_requests > 0): ?>
                <span class="relative flex h-5 min-w-[1.25rem] px-1">
                    <span class="relative inline-flex items-center justify-center rounded-full h-5 min-w-[1.25rem] px-1 bg-red-600 text-white text-[10px] font-bold"><?php echo min($it_pending_leave_requests, 99); ?></span>
                </span>
            <?php endif; ?>
        </a>
        <?php endif; ?>
        <?php it_nav_link('Messages', 'internal_messages.php', $it_nav_active === 'messages', '📨'); ?>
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

        // Scroll persistence logic
        var sidebarNav = document.querySelector('#mobile-sidebar nav');
        if (sidebarNav) {
            // Restore position
            var savedPos = localStorage.getItem('itSidebarScrollPos');
            if (savedPos !== null) {
                sidebarNav.scrollTop = parseInt(savedPos, 10);
            }
            // Save position on scroll
            sidebarNav.addEventListener('scroll', function() {
                localStorage.setItem('itSidebarScrollPos', sidebarNav.scrollTop);
            }, { passive: true });
            // Extra safety: save on link clicks
            sidebarNav.querySelectorAll('a').forEach(function(el) {
                el.addEventListener('click', function() {
                    localStorage.setItem('itSidebarScrollPos', sidebarNav.scrollTop);
                });
            });
        }
    });
</script>

<?php 
$hide_floating_faq = true;
include __DIR__ . '/floating_faq_roles.php'; 
?>

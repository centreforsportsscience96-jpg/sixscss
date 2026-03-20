<?php
/**
 * Shared sidebar for all Specialist pages (except dashboard which has role tabs).
 * Ensures the same nav links appear on every page so nothing "vanishes" when navigating.
 *
 * Expected variables (set by including page):
 *   $nav_active     - which link is active: 'dashboard'|'messages'|'profile'|'attendance'|'scheduler'|'interns'|'coordinator'
 *   $active_role    - display label (default 'Specialist')
 *   $is_it_access   - if true, show IT-style nav (for specialist_interns when accessed by IT)
 *   $has_internship_coordinator_permission - show Internship Coordinator link
 *   $is_hod         - optional, for display
 *   $hod_department_name - optional, for display
 */
$nav_active = $nav_active ?? '';
$active_role = $active_role ?? 'Specialist';
$is_it_access = $is_it_access ?? false;
$has_internship_coordinator_permission = $has_internship_coordinator_permission ?? false;
$is_hod = $is_hod ?? false;
$hod_department_name = $hod_department_name ?? '';

$nav_class = 'block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition';
$nav_active_class = 'block px-4 py-3 bg-green-600/20 border border-green-500/50 text-green-400 rounded-lg font-medium transition';
function nav_link($page, $current, $href, $label, $active_class, $inactive_class) {
    $class = ($page === $current) ? $active_class : $inactive_class;
    echo '<a href="' . htmlspecialchars($href) . '" class="' . $class . '">' . $label . '</a>';
}
?>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden"></div>
<aside id="mobile-sidebar" class="w-64 bg-gray-800 border-r border-gray-700 fixed inset-y-0 left-0 z-50 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
    <div class="p-6 border-b border-gray-700">
        <p class="text-xs text-gray-400">Logged in as: <span class="text-green-400 font-bold"><?php echo htmlspecialchars($active_role); ?><?php if ($is_hod): ?> <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-amber-500/30 text-amber-300 border border-amber-500/50">HOD</span><?php endif; ?></span></p>
        <?php if ($is_hod && $hod_department_name !== ''): ?>
        <p class="text-xs text-gray-500 mt-1"><?php echo htmlspecialchars($hod_department_name); ?></p>
        <?php endif; ?>
    </div>
    <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
        <?php if ($is_it_access): ?>
            <a href="it_dashboard.php" class="<?php echo $nav_active === 'dashboard' ? $nav_active_class : $nav_class; ?>">🏠 IT Dashboard</a>
            <a href="it_attendance.php" class="<?php echo $nav_active === 'attendance' ? $nav_active_class : $nav_class; ?>">📋 Attendance</a>
            <a href="it_interns_attendance.php" class="<?php echo $nav_active === 'interns' ? $nav_active_class : $nav_class; ?>">👥 Interns List &amp; Attendance</a>
        <?php else: ?>
            <?php if ($has_internship_coordinator_permission): ?>
            <?php nav_link('coordinator', $nav_active, 'internship_coordinator.php', '🎓 Internship Coordinator', $nav_active_class, $nav_class); ?>
            <?php endif; ?>
            <?php nav_link('dashboard', $nav_active, 'specialist_dashboard.php', '🏠 My Workspace', $nav_active_class, $nav_class); ?>
            <?php nav_link('messages', $nav_active, 'internal_messages.php', '📨 Messages &amp; Notifications', $nav_active_class, $nav_class); ?>
            <?php nav_link('profile', $nav_active, 'my_profile.php', '👤 My Profile', $nav_active_class, $nav_class); ?>
            <?php nav_link('attendance', $nav_active, 'specialist_attendance.php', '📋 My Attendance', $nav_active_class, $nav_class); ?>
            <?php nav_link('scheduler', $nav_active, 'specialist_scheduler.php', '📅 My Schedule', $nav_active_class, $nav_class); ?>
            <?php nav_link('interns', $nav_active, 'specialist_interns.php', '👥 Interns', $nav_active_class, $nav_class); ?>
        <?php endif; ?>
    </nav>
    <div class="p-4 border-t border-gray-700">
        <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
    </div>
</aside>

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

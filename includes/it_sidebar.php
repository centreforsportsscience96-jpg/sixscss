<?php
/**
 * Shared IT Control sidebar. Include after setting:
 *   $it_nav_active = 'messages'|'user_access'|'athlete_visitors'|'interns'|'joining_form'|'attendance'|'master_data'|'system_logs'|'my_attendance'
 *   $it_on_dashboard = true only on it_dashboard.php (so User & Access, System Logs, Master Data render as in-page tab buttons).
 */
$it_nav_active = $it_nav_active ?? 'messages';
$it_on_dashboard = !empty($it_on_dashboard);
$link_class = 'block px-4 py-3 text-slate-500 hover:text-[#0a192f] hover:bg-white/80 rounded-lg transition';
$active_class = 'block px-4 py-3 bg-blue-600/20 border border-blue-500/50 text-[#005af5] rounded-lg font-medium';
$btn_inactive = 'w-full text-left px-4 py-3 text-slate-500 hover:text-[#0a192f] hover:bg-white/80 rounded-lg transition';
$btn_active = 'w-full text-left px-4 py-3 rounded-lg font-medium transition bg-blue-600/20 border border-blue-500/50 text-[#005af5]';

function it_nav_link($page, $label, $href, $active, $link_class, $active_class) {
    $c = $active ? $active_class : $link_class;
    echo '<a href="' . htmlspecialchars($href) . '" class="' . $c . '">' . $label . '</a>';
}
?>
<aside class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 hidden md:flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
    <div class="p-6 border-b border-white/50">
        <div class="text-xl font-bold tracking-wider flex items-center gap-2">
            <span class="text-[#005af5] text-2xl">⚙</span> IT Control
        </div>
        <p class="text-xs text-slate-500 mt-2">Logged in as: <?php echo htmlspecialchars($_SESSION['login_username'] ?? $_SESSION['role'] ?? 'User'); ?></p>
    </div>
    <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
        <?php it_nav_link('messages', '📨 Messages &amp; Notifications', 'internal_messages.php', $it_nav_active === 'messages', $link_class, $active_class); ?>
        <?php
        if ($it_on_dashboard) {
            $t = ($it_nav_active === 'user_access') ? $btn_active : $btn_inactive;
            echo '<button type="button" data-tab="users" class="it-tab ' . $t . '">👥 User &amp; Access</button>';
        } else {
            it_nav_link('user_access', '👥 User &amp; Access', 'it_dashboard.php?tab=users', $it_nav_active === 'user_access', $link_class, $active_class);
        }
        ?>
        <?php it_nav_link('athlete_visitors', '🏃 Athlete / Visitors', 'it_athlete_visitors.php', $it_nav_active === 'athlete_visitors', $link_class, $active_class); ?>
        <?php it_nav_link('interns', '🎓 Interns', 'it_interns.php', $it_nav_active === 'interns', $link_class, $active_class); ?>
        <?php it_nav_link('joining_form', '📋 Joining Form', 'it_joining_form.php', $it_nav_active === 'joining_form', $link_class, $active_class); ?>
        <?php it_nav_link('attendance', '📅 Attendance', 'it_attendance.php', $it_nav_active === 'attendance', $link_class, $active_class); ?>
        <?php
        if ($it_on_dashboard) {
            $t = ($it_nav_active === 'master_data') ? $btn_active : $btn_inactive;
            echo '<button type="button" data-tab="packages" class="it-tab ' . $t . '">📦 Master Data</button>';
            $t = ($it_nav_active === 'system_logs') ? $btn_active : $btn_inactive;
            echo '<button type="button" data-tab="logs" class="it-tab ' . $t . '">📋 System Logs</button>';
        } else {
            it_nav_link('master_data', '📦 Master Data', 'it_dashboard.php?tab=packages', false, $link_class, $active_class);
            it_nav_link('system_logs', '📋 System Logs', 'it_dashboard.php?tab=logs', false, $link_class, $active_class);
        }
        ?>
        <?php it_nav_link('my_attendance', '📋 My Attendance', 'it_my_attendance.php', $it_nav_active === 'my_attendance', $link_class, $active_class); ?>
    </nav>
    <div class="p-4 border-t border-white/50">
        <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-400 hover:bg-red-500 hover:text-[#0a192f] border border-red-500/50 rounded-lg transition">Logout</a>
    </div>
</aside>

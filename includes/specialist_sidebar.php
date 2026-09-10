<?php
/**
 * Specialist Sidebar Component
 * Usage: <?php $nav_active = 'dashboard'; include __DIR__ . '/includes/specialist_sidebar.php'; ?>
 */
$nav_active = $nav_active ?? '';
$can_mentor = $can_mentor ?? false;
$has_internship_coordinator_permission = $has_internship_coordinator_permission ?? false;
$is_hod = $is_hod ?? false;
if (!$is_hod && isset($conn) && isset($_SESSION['user_id'])) {
    try {
        if (@$conn->ping()) {
            $uid = (int)$_SESSION['user_id'];
            $check_hod = $conn->query("SELECT 1 FROM user_department_mapping WHERE user_id = $uid AND is_hod = 1 LIMIT 1");
            if ($check_hod && $check_hod->num_rows > 0) {
                $is_hod = true;
            } else {
                $legacy_hod = $conn->query("SELECT 1 FROM users WHERE id = $uid AND (is_hod = 1 OR role = 'Department Head') LIMIT 1");
                if ($legacy_hod && $legacy_hod->num_rows > 0) {
                    $is_hod = true;
                }
            }
        }
    } catch (Throwable $e) {
        // Connection closed or invalid, silently fallback
    }
}
/** IT-granted "Centre Head" permission only (sidebar link); not the same as role Centre Head. */
$show_centre_head_sidebar = $show_centre_head_sidebar ?? !empty($_SESSION['centre_head_permission']);
$is_super_user_specialist = false;
$current_hod_department_id = (int)($hod_department_id ?? 0);
$current_role = $_SESSION['role'] ?? 'Specialist';
$workspace_href = ($current_role === 'Centre Head') ? 'centre_head_dashboard.php' : 'specialist_dashboard.php';
$scheduler_href = 'specialist_scheduler.php';
$reports_href = 'specialist_reports.php';
// Resolve Specialist Department Name if not already set
if (empty($specialist_display_dept_name) && isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0) {
    $specialist_display_dept_name = '';
    $uid = (int)$_SESSION['user_id'];
    $db_conn = (isset($conn) && $conn instanceof mysqli) ? $conn : null;
    $should_close_tmp = false;

    $db_conn_alive = false;
    if ($db_conn) {
        try {
            $db_conn_alive = (bool) @$db_conn->ping();
        } catch (Throwable $e) {
            $db_conn_alive = false;
        }
    }

    if (!$db_conn_alive) {
        try {
            $db_conn = @new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
            if ($db_conn && !$db_conn->connect_error) {
                $should_close_tmp = true;
            } else {
                $db_conn = null;
            }
        } catch (Throwable $e) {
            $db_conn = null;
        }
    }

    if ($db_conn) {
        try {
            $dept_names = [];
            $map_q = $db_conn->query("
                SELECT d.name, udm.is_primary, udm.is_hod 
                FROM user_department_mapping udm 
                INNER JOIN departments d ON d.id = udm.department_id 
                WHERE udm.user_id = $uid 
                ORDER BY udm.is_primary DESC, udm.is_hod DESC, d.name ASC
            ");
            if ($map_q && $map_q->num_rows > 0) {
                while ($m_row = $map_q->fetch_assoc()) {
                    $dname = trim((string)$m_row['name']);
                    if ($dname !== '') {
                        $dept_names[] = $dname;
                    }
                }
            }
            if (empty($dept_names)) {
                $user_dept_q = $db_conn->query("
                    SELECT d.name 
                    FROM users u 
                    INNER JOIN departments d ON d.id = u.department_id 
                    WHERE u.id = $uid LIMIT 1
                ");
                if ($user_dept_q && ($u_row = $user_dept_q->fetch_assoc())) {
                    $dname = trim((string)$u_row['name']);
                    if ($dname !== '') {
                        $dept_names[] = $dname;
                    }
                }
            }
            if (empty($dept_names)) {
                $staff_dept_q = $db_conn->query("SELECT department FROM staff WHERE user_id = $uid LIMIT 1");
                if ($staff_dept_q && ($s_row = $staff_dept_q->fetch_assoc())) {
                    $dname = trim((string)($s_row['department'] ?? ''));
                    if ($dname !== '') {
                        $dept_names[] = $dname;
                    }
                }
            }
            if (!empty($dept_names)) {
                $specialist_display_dept_name = implode(' • ', array_values(array_unique($dept_names)));
            }
        } catch (Throwable $e) {}

        if ($should_close_tmp && $db_conn) {
            @$db_conn->close();
        }
    }

    if (!empty($specialist_display_dept_name)) {
        $_SESSION['specialist_dept_name'] = $specialist_display_dept_name;
    }
}
if (empty($specialist_display_dept_name) && !empty($_SESSION['specialist_dept_name'])) {
    $specialist_display_dept_name = $_SESSION['specialist_dept_name'];
}
?>

<!-- Glass-badge inline style (sidebar-scoped, idempotent) -->
<style>
.glass-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 3px;
    min-width: 44px;
    height: 22px;
    padding: 0 8px;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 0.02em;
    color: #fff;
    background: rgba(220, 38, 38, 0.75);
    backdrop-filter: blur(12px) saturate(180%);
    -webkit-backdrop-filter: blur(12px) saturate(180%);
    border: 1px solid rgba(255, 255, 255, 0.3);
    border-radius: 9999px;
    box-shadow:
        0 2px 8px rgba(220, 38, 38, 0.35),
        inset 0 1px 2px rgba(255, 255, 255, 0.15);
    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
    transition: opacity 0.2s ease, transform 0.2s ease;
}
.glass-badge.hidden { display: none; }
</style>

<!-- Sidebar Backdrop (Mobile) -->
<div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>

<!-- Sidebar -->
<aside id="mobile-sidebar" class="w-64 bg-white/80 backdrop-blur-2xl border-r border-white/50 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden text-[#0a192f]">
    <div class="p-8 border-b border-white/50">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-[#005af5] rounded-xl flex items-center justify-center text-white font-black text-xl shadow-lg shadow-blue-500/20">C</div>
            <div>
                <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Sports Science Engine</p>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">Specialist Workspace</p>
                <?php if (!empty($specialist_display_dept_name)): ?>
                    <p class="text-[10px] font-black text-blue-600 uppercase tracking-wider mt-1 truncate max-w-[140px]" title="<?php echo htmlspecialchars($specialist_display_dept_name); ?>">
                        🏢 <?php echo htmlspecialchars($specialist_display_dept_name); ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>



    <nav class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
        <?php if ($has_internship_coordinator_permission ?? false): ?>
        <a href="internship_coordinator.php" class="flex items-center gap-3 px-4 py-3 text-amber-600 hover:text-amber-700 hover:bg-amber-50 font-bold rounded-xl border border-amber-200 transition-all text-sm mb-4">
            <span class="text-lg">🎓</span> Coordinator Hub
        </a>
        <?php endif; ?>

        <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Main Menu</p>

        <?php if ($show_centre_head_sidebar): ?>
        <a href="centre_head_dashboard.php" class="flex items-center gap-3 px-4 py-3 mb-2 text-violet-700 hover:text-violet-800 hover:bg-violet-50 font-bold rounded-xl border border-violet-200 transition-all text-sm">
            <span class="text-lg">🏛️</span> Centre Head Dashboard
        </a>
        <?php endif; ?>
        
        <a href="<?php echo htmlspecialchars($workspace_href); ?>" class="flex items-center gap-3 px-4 py-3 <?php echo ($nav_active === 'dashboard') ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">🏠</span>
            <span class="flex-1">Workspace</span>
            <span id="badge-sidebar-workspace" class="glass-badge hidden">🔴 0</span>
        </a>
        
        <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'profile' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">👤</span> My Profile
        </a>
        
        <a href="specialist_attendance.php" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'attendance' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">📋</span> My Attendance
        </a>

        <a href="specialist_book_appointment.php" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'book_appointment' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">📆</span> Book appointment
        </a>

        <a href="specialist_inventory.php" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'inventory' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">📦</span> My inventory
        </a>
        
        <a href="<?php echo htmlspecialchars($scheduler_href); ?>" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'scheduler' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">📅</span> Scheduler
        </a>

        <a href="<?php echo htmlspecialchars($reports_href); ?>" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'reports' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">🧾</span> Reports
        </a>

        <?php if ($is_hod): ?>
        <a href="hod_analytics.php" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'analytics' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">📈</span> Analytics
        </a>
        <?php endif; ?>

        <a href="projects.php" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'projects' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">🧪</span> Projects
        </a>

        <a href="it_tickets.php" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'it_tickets' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">🎫</span> IT Tickets
        </a>

        <a href="internal_messages.php" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'messages' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">📨</span> Messages
        </a>
        
        <?php if (!empty($_SESSION['ams_permission'])): ?>
        <a href="ams.php" class="flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'ams' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm">
            <span class="text-lg">📊</span> AMS
        </a>
        <?php endif; ?>

        <?php 
        $is_specialist_equivalent = ($current_role === 'Specialist' || $current_role === 'Centre Head' || stripos($current_role, 'Specialist') !== false);
        $is_intern_context = ($nav_active === 'interns' || $nav_active === 'intern_feedback');
        $mentor_nav_hidden_class = $is_intern_context ? '' : ' hidden';
        if ($is_specialist_equivalent || ($can_mentor ?? false) || ($has_internship_coordinator_permission ?? false)): 
        ?>
        <a href="specialist_interns.php?filter=interns-list#interns-list" class="js-mentor-nav flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'interns' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm<?php echo $mentor_nav_hidden_class; ?>">
            <span class="text-lg">🎓</span> Mentorship
        </a>
        <?php endif; ?>

        <?php if ($is_specialist_equivalent || ($can_mentor ?? false) || ($has_internship_coordinator_permission ?? false)): ?>
        <a href="intern_feedback_responses.php" class="js-mentor-nav flex items-center gap-3 px-4 py-3 <?php echo $nav_active === 'intern_feedback' ? 'bg-blue-100 text-blue-600 font-bold' : 'text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold'; ?> rounded-xl transition-all text-sm<?php echo $mentor_nav_hidden_class; ?>">
            <span class="text-lg">💬</span> Intern feedback
        </a>
        <?php endif; ?>
    </nav>

    <div class="p-6 border-t border-white/50">
        <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest">Logout</a>
    </div>
</aside>

<!-- Mobile Sidebar Toggle Script -->
    <script>
        (function() {
            function initSidebarToggle() {
                var mobileMenuBtn = document.getElementById('mobile-menu-btn');
                var mobileSidebar = document.getElementById('mobile-sidebar');
                var sidebarBackdrop = document.getElementById('sidebar-backdrop');
                
                if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                    mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                    function toggleSidebar(e) {
                        e.preventDefault();
                        var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                        if (isClosed) {
                            mobileSidebar.classList.remove('-translate-x-full');
                            sidebarBackdrop.classList.remove('hidden');
                            document.body.classList.add('overflow-hidden');
                        } else {
                            mobileSidebar.classList.add('-translate-x-full');
                            sidebarBackdrop.classList.add('hidden');
                            document.body.classList.remove('overflow-hidden');
                        }
                    }
                    
                    mobileMenuBtn.addEventListener('click', toggleSidebar);
                    sidebarBackdrop.addEventListener('click', toggleSidebar);
                }
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initSidebarToggle);
            } else {
                initSidebarToggle();
            }

            // Fallback polling for late-rendering header components
            var attempts = 0;
            var sidebarInterval = setInterval(function() {
                initSidebarToggle();
                attempts++;
                if (attempts > 10 || (document.getElementById('mobile-menu-btn') && document.getElementById('mobile-menu-btn').hasAttribute('data-sidebar-bound'))) {
                    clearInterval(sidebarInterval);
                }
            }, 500);
        })();
    </script>

<!-- Sidebar Workspace Badge Polling (works on ALL specialist pages) -->
<script>
(function() {
    function updateSidebarBadge() {
        var badge = document.getElementById('badge-sidebar-workspace');
        if (!badge) return;
        fetch('ajax_get_allocation_counts.php', { credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                var total = (d.workspace_total || 0);
                if (total > 0) {
                    badge.textContent = '\uD83D\uDD34 ' + (total > 99 ? '99+' : total);
                    badge.classList.remove('hidden');
                } else {
                    badge.classList.add('hidden');
                }
            })
            .catch(function() { /* silent */ });
    }
    // Run once on page load, then poll every 30s
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', updateSidebarBadge);
    } else {
        updateSidebarBadge();
    }
    setInterval(updateSidebarBadge, 30000);
})();
</script>

<!-- System Attendance Desktop Notification Poller -->
<script>
    (function() {
        if (!('Notification' in window)) return;

        if (Notification.permission === 'default') {
            Notification.requestPermission().catch(function() {});
        }

        var lastSeenNotifIds = {};
        try {
            lastSeenNotifIds = JSON.parse(localStorage.getItem('seen_desktop_notifs') || '{}');
        } catch(e) {}

        function checkAttendanceDesktopNotifications() {
            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'api_get_notifications.php');
            xhr.onload = function() {
                if (xhr.status !== 200) return;
                try {
                    var d = JSON.parse(xhr.responseText);
                    if (!d.ok || !d.messages) return;
                    var updated = false;
                    d.messages.forEach(function(msg) {
                        if (!msg.read_at) {
                            var key = String(msg.id);
                            if (!lastSeenNotifIds[key]) {
                                lastSeenNotifIds[key] = true;
                                updated = true;
                                if (Notification.permission === 'granted') {
                                    new Notification(msg.subject || 'New Notification', {
                                        body: msg.body || ''
                                    });
                                }
                            }
                        }
                    });
                    if (updated) {
                        localStorage.setItem('seen_desktop_notifs', JSON.stringify(lastSeenNotifIds));
                    }
                } catch(e) {}
            };
            xhr.send();
        }

        setTimeout(checkAttendanceDesktopNotifications, 1500);
        setInterval(checkAttendanceDesktopNotifications, 30000);
    })();
</script>

<?php include __DIR__ . '/floating_faq_roles.php'; ?>

<?php include __DIR__ . '/sidebar_collapse.inc.php'; ?>

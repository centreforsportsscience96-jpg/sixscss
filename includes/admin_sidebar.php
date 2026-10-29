<?php
require_once __DIR__ . '/db.php';
/**
 * Global Admin Sidebar
 * Usage: $nav_active = 'dashboard'; include 'includes/admin_sidebar.php';
 */
$nav_active = $nav_active ?? '';
$active_role = function_exists('rbac_session_effective_role') ? rbac_session_effective_role() : ($_SESSION['role'] ?? 'Admin');
$admin_user_id = (int)($_SESSION['user_id'] ?? 0);
$admin_page = (string)($_GET['page'] ?? '');
$admin_dashboard_href = 'admin_dashboard.php';

$admin_display_name = function_exists('rbac_session_display_name') ? rbac_session_display_name() : (trim((string)($_SESSION['full_name'] ?? $_SESSION['login_username'] ?? 'Admin')));
$display_role = $active_role;
if (in_array($active_role, ['Admin', 'Front Desk', 'Frontdesk', 'Admin/Frontdesk', 'Specialist'], true)) {
    $display_role = 'Admin / Front Desk';
}

// Fetch internship_coordinator flag if parent did not set it (always define before use — avoids undefined var / strict errors).
if (!isset($admin_has_internship_coordinator)) {
    $admin_has_internship_coordinator = false;
    if ($admin_user_id > 0) {
        global $conn;
        $sidebar_db = null;
        $should_close = false;
        if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
            // Avoid reusing a handle that was already closed by the parent script. On PHP 8.1+,
            // mysqli throws an Error (not a warning) for property access on a closed connection,
            // so "@" alone doesn't suppress it — a real try/catch is needed here.
            try {
                if ($conn->thread_id) {
                    $sidebar_db = $conn;
                }
            } catch (\Throwable $e) {
                $sidebar_db = null;
            }
        }
        if (!$sidebar_db) {
            $sidebar_db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
            $should_close = true;
        }

        if ($sidebar_db && !$sidebar_db->connect_error) {
            $ap = $sidebar_db->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $admin_user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
            $admin_has_internship_coordinator = ($ap && $ap->num_rows > 0);
            if ($should_close) {
                $sidebar_db->close();
            }
        }
    }
}
?>
<!-- Sidebar Backdrop -->
<div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>

<aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
    <div class="p-6 border-b border-white/50">
        <div class="text-xl font-bold tracking-wider flex items-center gap-2">
            <span class="text-blue-500 text-2xl">⚡</span> Sports Science Engine
        </div>
        <a href="my_profile.php" class="mt-4 flex items-center gap-3 bg-white/80 hover:bg-white p-2.5 rounded-2xl border border-slate-200/60 shadow-xs transition group" title="View Profile">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white font-black flex items-center justify-center text-sm shadow-sm group-hover:scale-105 transition flex-shrink-0">
                <?php echo htmlspecialchars(strtoupper(substr($admin_display_name !== '' ? $admin_display_name : 'A', 0, 1))); ?>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-black text-slate-800 truncate group-hover:text-blue-600 transition" title="<?php echo htmlspecialchars($admin_display_name); ?>">
                    <?php echo htmlspecialchars($admin_display_name); ?>
                </p>
                <p class="text-[10px] font-bold text-blue-600 uppercase tracking-wider truncate">
                    <?php echo htmlspecialchars($display_role); ?>
                </p>
            </div>
        </a>
    </div>


    
    <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
        <?php if ($admin_has_internship_coordinator): ?>
        <a href="internship_coordinator.php" class="block px-4 py-3 <?php echo $nav_active === 'coordinator' ? 'bg-amber-100 text-amber-600 font-bold' : 'text-amber-500 hover:bg-amber-50'; ?> rounded-lg border border-amber-500/20 transition text-sm">🎓 Internship Coordinator</a>
        <?php endif; ?>

        <a href="<?php echo htmlspecialchars($admin_dashboard_href); ?>" class="flex items-center justify-between px-4 py-3 <?php echo ($nav_active === 'dashboard' && $admin_page !== 'projects') ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            <span>🏠 Dashboard Hub</span>
            <?php $sidebar_urgent = (int)($registrations_urgent_count ?? 0); ?>
            <span id="registrationsUrgentBadge" class="<?php echo $sidebar_urgent > 0 ? 'inline-flex' : 'hidden'; ?> items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold"><?php echo $sidebar_urgent; ?></span>
        </a>
        <a href="admin_staff_attendance_hub.php" class="block px-4 py-3 <?php echo $nav_active === 'staff_attendance' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            📋 Staff Presence Hub
        </a>
        <a href="internal_messages.php" class="block px-4 py-3 <?php echo $nav_active === 'messages' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            📨 Messages &amp; Notifications
        </a>
        <?php
        $show_admin_my_attendance = true;
        if ($active_role === 'Director') {
            $show_admin_my_attendance = false;
        } elseif ($active_role === 'Super Admin') {
            try {
                $sb_conn_adm = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
                if (!$sb_conn_adm->connect_error) {
                    require_once __DIR__ . '/attendance_deadline_helpers.php';
                    $show_admin_my_attendance = attendance_is_super_admin_enabled($sb_conn_adm);
                    $sb_conn_adm->close();
                }
            } catch (Exception $e) {}
        }
        if ($show_admin_my_attendance):
        ?>
        <a href="admin_attendance.php" class="block px-4 py-3 <?php echo $nav_active === 'my_attendance' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            📋 My Attendance
        </a>
        <?php endif; ?>
        <a href="frontdesk_leave_requests.php" class="block px-4 py-3 <?php echo $nav_active === 'leave_requests' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            🗓️ Leave Requests
        </a>
        <a href="my_profile.php" class="block px-4 py-3 <?php echo $nav_active === 'profile' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            👤 My Profile
        </a>
        <a href="central_scheduler.php" class="block px-4 py-3 <?php echo $nav_active === 'calendar' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            📅 Scheduler
        </a>
        <a href="interns.php" class="block px-4 py-3 <?php echo $nav_active === 'interns' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            🎓 Interns
        </a>
        <a href="billing.php" class="block px-4 py-3 <?php echo $nav_active === 'billing' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            💰 Billing
        </a>
        <?php if (in_array($active_role, ['Admin', 'Front Desk', 'Frontdesk', 'Admin/Frontdesk', 'Super Admin', 'Director'], true)): ?>
        <a href="admin_payroll.php" class="block px-4 py-3 <?php echo $nav_active === 'payroll' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            💵 Payroll
        </a>
        <?php endif; ?>
        <?php 
            $inventory_url = 'frontdesk_inventory.php';
            if (in_array($active_role, ['Super Admin', 'IT Support', 'Director'], true)) {
                $inventory_url = 'user_inventory.php';
            }
        ?>
        <a href="<?php echo $inventory_url; ?>" class="block px-4 py-3 <?php echo $nav_active === 'inventory' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            📦 Inventory
        </a>
        <a href="it_tickets.php" class="block px-4 py-3 <?php echo $nav_active === 'it_tickets' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            🎫 IT Tickets
        </a>
        <a href="frontdesk_appointment_requests.php" class="block px-4 py-3 <?php echo $nav_active === 'appt_requests' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            📋 Booked Appointments
        </a>
        <?php if (!empty($_SESSION['ams_permission'])): ?>
        <a href="ams.php" class="block px-4 py-3 <?php echo $nav_active === 'ams' ? 'bg-blue-100 text-[#005af5] font-bold' : 'text-slate-500 hover:text-[#005af5] hover:bg-white'; ?> rounded-lg transition text-sm">
            📊 AMS
        </a>
        <?php endif; ?>
    </nav>

    <div class="p-4 border-t border-white/50">
        <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition font-bold text-xs uppercase tracking-widest">Logout</a>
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

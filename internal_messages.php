<?php
/**
 * Staff Messages & Notifications hub: Inbox + Compose.
 * Interns cannot access this page (they only receive via notification bell).
 */
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || empty($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$role = trim($_SESSION['role'] ?? '');
$effective_role = rbac_session_effective_role();
$is_it = ($role === 'IT Support' || $role === 'Super Admin');
if ($role === 'Interns') {
    header("Location: intern_dashboard.php");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$page_title = 'Messages & Notifications';

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}

$departments = [];
$dr = $conn->query("SELECT id, name FROM departments ORDER BY name");
if ($dr && $dr->num_rows > 0) {
    while ($row = $dr->fetch_assoc()) $departments[] = $row;
}

$roles_for_to = ['Super Admin', 'IT Support', 'Admin', 'Specialist', 'Centre Head', 'Coach'];

$admin_has_internship_coordinator = false;
if ($user_id > 0 && rbac_user_is_admin_equivalent($effective_role)) {
    $ap = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . (int)$user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
    if ($ap && $ap->num_rows > 0) $admin_has_internship_coordinator = true;
}
$can_mentor = false;
$has_internship_coordinator_permission = false;
if ($user_id > 0 && rbac_user_is_specialist_equivalent($effective_role)) {
    $conn_perm = new mysqli($servername, $username, $password, $dbname);
    if (!$conn_perm->connect_error) {
        $perm_res = $conn_perm->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . (int)$user_id);
        if ($perm_res) {
            while ($row_p = $perm_res->fetch_assoc()) {
                if (($row_p['name'] ?? '') === 'mentor') $can_mentor = true;
                if (($row_p['name'] ?? '') === 'internship_coordinator') $has_internship_coordinator_permission = true;
            }
        }
        $conn_perm->close();
    }
}
$back_url = 'it_dashboard.php';
if (rbac_is_super_user_it_support_view()) {
    $back_url = 'it_main_dashboard.php';
}
if ($effective_role === 'Centre Head') {
    $back_url = 'centre_head_dashboard.php';
} elseif (rbac_user_is_specialist_equivalent($effective_role)) {
    $back_url = 'specialist_dashboard.php';
}
elseif (rbac_user_is_admin_equivalent($effective_role)) $back_url = 'admin_dashboard.php';

$nav_active = 'internal_messages.php';
$nav_link_class = 'block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition';
$nav_active_class = 'block px-4 py-3 bg-blue-100 text-[#005af5] font-semibold rounded-lg transition';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title><?php echo htmlspecialchars($page_title); ?> - I Lit My Sport</title>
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
    <?php if ($effective_role === 'Centre Head'): ?>
        <?php
        $nav_active = 'messages';
        require __DIR__ . '/includes/centre_head_context_sidebar.php';
        ?>
    <?php elseif (rbac_user_is_specialist_equivalent($effective_role)): ?>
        <?php
        $nav_active = 'messages';
        require __DIR__ . '/includes/specialist_sidebar.php';
        ?>
    <?php elseif (rbac_user_is_admin_equivalent($effective_role)): ?>
        <?php
        $nav_active = 'messages';
        require __DIR__ . '/includes/admin_sidebar.php';
        ?>
    <?php elseif ($effective_role === 'IT Support'): ?>
        <?php
        $it_nav_active = 'messages';
        $it_on_dashboard = false;
        require __DIR__ . '/includes/it_sidebar.php';
        ?>
    <?php else: ?>
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php 
                $display_role = $role;
                if (in_array($role, ['Admin', 'Front Desk', 'Frontdesk', 'Admin/Frontdesk', 'Specialist'], true)) {
                    $display_role = 'Admin / Front Desk';
                }
                echo htmlspecialchars($display_role); 
            ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <?php
            $is_it = ($role === 'IT Support' || $role === 'Super Admin');
            $is_admin = ($effective_role === 'Admin');
            $is_super_admin = ($role === 'Super Admin');
            $is_it_support = ($role === 'IT Support');

            if ($is_super_admin):
            ?>
                <a href="super_admin_dashboard.php" class="<?php echo $nav_link_class; ?>">🏠 Users & Access</a>
                <a href="super_admin_staff_attendance.php" class="<?php echo $nav_link_class; ?>">📅 Staff Attendance</a>
                <a href="my_profile.php" class="<?php echo $nav_link_class; ?>">👤 My Profile</a>
                <a href="central_scheduler.php" class="<?php echo $nav_link_class; ?>">📅 Scheduler</a>
                <a href="super_admin_interns.php" class="<?php echo $nav_link_class; ?>">🎓 Interns</a>
                <a href="super_admin_departments.php" class="<?php echo $nav_link_class; ?>">🏢 Departments</a>
                <a href="super_admin_coach_colleges.php" class="<?php echo $nav_link_class; ?>">🏫 Coach/College/Company</a>
                <a href="super_admin_branches.php" class="<?php echo $nav_link_class; ?>">🏢 Branches</a>
                <a href="super_admin_revenue.php" class="<?php echo $nav_link_class; ?>">💰 Revenue</a>
                <a href="internal_messages.php" class="<?php echo $nav_active_class; ?>">📨 Messages & Notifications</a>
            <?php elseif ($is_it_support): ?>
                <a href="internal_messages.php" class="<?php echo $nav_active_class; ?>">📨 Messages &amp; Notifications</a>
                <a href="central_scheduler.php" class="<?php echo $nav_link_class; ?>">📅 Scheduler</a>
                <a href="it_dashboard.php?tab=users" class="<?php echo $nav_link_class; ?>">👥 User &amp; Access</a>
                <a href="it_athlete_visitors.php" class="<?php echo $nav_link_class; ?>">🏃 Onboard</a>
                <a href="it_interns.php" class="<?php echo $nav_link_class; ?>">🎓 Interns</a>
                <a href="it_joining_form.php" class="<?php echo $nav_link_class; ?>">📋 Forms</a>
                <a href="it_attendance.php" class="<?php echo $nav_link_class; ?>">📅 Attendance</a>
                <a href="it_dashboard.php?tab=packages" class="<?php echo $nav_link_class; ?>">📦 Master Data</a>
                <a href="it_dashboard.php?tab=logs" class="<?php echo $nav_link_class; ?>">📋 System Logs</a>
                <a href="it_my_attendance.php" class="<?php echo $nav_link_class; ?>">📋 My Attendance</a>
            <?php elseif ($is_admin): ?>
                <?php if ($admin_has_internship_coordinator): ?><a href="internship_coordinator.php" class="<?php echo $nav_link_class; ?>">🎓 Internship Coordinator</a><?php endif; ?>
                <a href="admin_dashboard.php" class="<?php echo $nav_link_class; ?>">🏠 Dashboard Hub</a>
                <a href="internal_messages.php" class="<?php echo $nav_active_class; ?>">📨 Messages &amp; Notifications</a>
                <a href="admin_attendance.php" class="<?php echo $nav_link_class; ?>">📋 My Attendance</a>
                <a href="my_profile.php" class="<?php echo $nav_link_class; ?>">👤 My Profile</a>
                <a href="central_scheduler.php" class="<?php echo $nav_link_class; ?>">📅 Scheduler</a>
                <a href="interns.php" class="<?php echo $nav_link_class; ?>">🎓 Interns</a>
                <a href="billing.php" class="<?php echo $nav_link_class; ?>">💰 Billing</a>
                <a href="frontdesk_inventory.php" class="<?php echo $nav_link_class; ?>">📦 Inventory</a>
            <?php else: ?>
                <a href="<?php echo htmlspecialchars($back_url); ?>" class="<?php echo $nav_link_class; ?>">← Back to Dashboard</a>
            <?php endif; ?>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>
    <?php endif; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        if ($effective_role === 'IT Support' || $role === 'Super Admin') {
            $it_header_title = $page_title;
            $it_header_subtitle = 'Inbox, sent, and compose';
            $it_header_extra = '<a href="' . htmlspecialchars($back_url) . '" class="flex-shrink-0 px-4 py-1.5 bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 rounded-lg font-medium transition text-xs shadow-sm">← Back</a>';
            require __DIR__ . '/includes/it_header.php';
        } else {
        ?>
        <header class="bg-transparent z-10 relative px-4 sm:px-6 py-4 flex-shrink-0 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center min-w-0 flex-1">
                <button type="button" id="mobile-menu-btn" class="md:hidden mr-3 text-slate-500 hover:text-[#005af5] focus:outline-none flex-shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-2xl font-bold text-[#0a192f] truncate"><?php echo htmlspecialchars($page_title); ?></h1>
                    <p class="text-slate-500 text-xs sm:text-sm mt-0.5 hidden sm:block">Inbox, sent, and compose</p>
                </div>
            </div>
            <a href="<?php echo htmlspecialchars($back_url); ?>" class="flex-shrink-0 px-4 py-2 bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 rounded-lg font-medium transition text-sm">← Back</a>
        </header>
        <?php } ?>

        <div class="flex flex-col flex-1 min-h-0 border-t border-white/50">
        <div class="flex flex-wrap border-b border-white/50 bg-white/40 flex-shrink-0 overflow-x-auto">
            <button type="button" id="tabInbox" class="msg-tab px-6 py-3 font-medium transition bg-white text-[#005af5] border-b-2 border-blue-500">Inbox</button>
            <button type="button" id="tabSent" class="msg-tab px-6 py-3 font-medium transition text-slate-500 hover:text-[#005af5] border-b-2 border-transparent">Sent</button>
            <button type="button" id="tabCompose" class="msg-tab px-6 py-3 font-medium transition text-slate-500 hover:text-[#005af5] border-b-2 border-transparent">Compose</button>
            <?php if ($is_it): ?>
            <button type="button" id="tabSendEmail" class="msg-tab px-6 py-3 font-medium transition text-slate-500 hover:text-[#005af5] border-b-2 border-transparent">Send Email</button>
            <button type="button" id="tabMailTemplates" class="msg-tab px-6 py-3 font-medium transition text-slate-500 hover:text-[#005af5] border-b-2 border-transparent">Mail Templates</button>
            <?php endif; ?>
        </div>

        <div class="flex-1 overflow-y-auto p-6">
            <!-- Inbox -->
            <div id="viewInbox" class="space-y-4">
                <p id="inboxLoading" class="text-slate-500">Loading inbox…</p>
                <p id="inboxEmpty" class="text-slate-500 hidden">No messages.</p>
                <div id="inboxList" class="space-y-2 hidden"></div>
            </div>

            <!-- Sent -->
            <div id="viewSent" class="hidden space-y-4">
                <p id="sentLoading" class="text-slate-500">Loading sent messages…</p>
                <p id="sentEmpty" class="text-slate-500 hidden">No sent messages.</p>
                <div id="sentList" class="space-y-2 hidden"></div>
            </div>

            <!-- Compose -->
            <div id="viewCompose" class="hidden max-w-2xl">
                <form id="composeForm" class="space-y-4">
                    <div>
                        <label class="block text-slate-500 text-sm mb-1">To</label>
                        <select name="to" id="composeTo" required class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                            <option value="All Staff">All Staff</option>
                            <option value="Interns">All Interns</option>
                            <optgroup label="Department">
                                <?php foreach ($departments as $d): ?>
                                    <option value="dept_<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="Role">
                                <?php foreach ($roles_for_to as $r): ?>
                                    <option value="role_<?php echo htmlspecialchars($r); ?>"><?php echo htmlspecialchars($r); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-500 text-sm mb-1">Subject</label>
                        <input type="text" name="subject" id="composeSubject" required maxlength="255" placeholder="Subject" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                    </div>
                    <div>
                        <label class="block text-slate-500 text-sm mb-1">Message</label>
                        <textarea name="body" id="composeBody" rows="6" placeholder="Write your message…" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none resize-y"></textarea>
                    </div>
                    <button type="submit" class="px-6 py-2 bg-blue-600 hover:bg-blue-500 text-[#0a192f] font-medium rounded-lg transition">Send Message</button>
                    <span id="composeStatus" class="ml-3 text-sm text-slate-400"></span>
                </form>
            </div>

            <?php if ($is_it): ?>
            <!-- Mail Templates -->
            <div id="viewMailTemplates" class="hidden max-w-4xl">
                <div class="flex items-center justify-between mb-6">
                    <p class="text-slate-400 text-sm">Create and edit email templates. Set when each template is triggered (e.g. on registration, on athlete onboard, or scheduled).</p>
                    <button type="button" id="btnNewTemplate" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-[#0a192f] font-medium rounded-lg transition">+ New template</button>
                </div>
                <p id="templatesLoading" class="text-slate-500">Loading templates…</p>
                <p id="templatesEmpty" class="text-slate-500 hidden">No templates yet. Create one to get started.</p>
                <div id="templatesList" class="space-y-3 hidden"></div>
            </div>
            <!-- Send Email (external) -->
            <div id="viewSendEmail" class="hidden max-w-2xl">
                <p class="text-slate-400 text-sm mb-4">Send an actual email to any external address using one of the organisation email accounts.</p>
                <form id="sendEmailForm" class="space-y-4">
                    <div>
                        <label class="block text-slate-500 text-sm mb-1">From</label>
                        <select name="from_type" id="sendEmailFrom" required class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                            <option value="registrations">registrations@ilitmysport.com</option>
                            <option value="info">info@ilitmysport.com</option>
                            <option value="reports">reports@ilitmysport.com</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-500 text-sm mb-1">To (email address)</label>
                        <input type="email" name="to" id="sendEmailTo" required placeholder="recipient@example.com" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                    </div>
                    <div>
                        <label class="block text-slate-500 text-sm mb-1">Subject</label>
                        <input type="text" name="subject" id="sendEmailSubject" required maxlength="255" placeholder="Subject" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                    </div>
                    <div>
                        <label class="block text-slate-500 text-sm mb-1">Message</label>
                        <textarea name="body" id="sendEmailBody" rows="6" required placeholder="Write your message…" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none resize-y"></textarea>
                    </div>
                    <button type="submit" class="px-6 py-2 bg-blue-600 hover:bg-blue-500 text-[#0a192f] font-medium rounded-lg transition">Send Email</button>
                    <span id="sendEmailStatus" class="ml-3 text-sm text-slate-400"></span>
                </form>
            </div>
            <?php endif; ?>
        </div>
        </div>
    </main>

    <!-- Mail template edit/create modal -->
    <div id="templateModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4 overflow-y-auto" aria-hidden="true">
        <div class="bg-[#f4f7fb] border border-slate-600 rounded-xl shadow-xl max-w-2xl w-full my-8 max-h-[90vh] flex flex-col overflow-hidden">
            <div class="p-4 border-b border-white/50 flex justify-between items-center">
                <h3 id="templateModalTitle" class="text-lg font-semibold text-white">Edit template</h3>
                <button type="button" id="templateModalClose" class="p-1 text-slate-400 hover:text-white">✕</button>
            </div>
            <div class="p-4 overflow-y-auto flex-1">
                <form id="templateForm" class="space-y-4">
                    <input type="hidden" name="id" id="templateId" value="">
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Name</label>
                        <input type="text" name="name" id="templateName" required maxlength="120" placeholder="e.g. Registration confirmation" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Description (optional)</label>
                        <input type="text" name="description" id="templateDescription" maxlength="255" placeholder="Short description" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Subject</label>
                        <input type="text" name="subject" id="templateSubject" required maxlength="255" placeholder="Email subject" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Body (HTML supported)</label>
                        <textarea name="body_html" id="templateBody" rows="8" required placeholder="Email body. You can use HTML." class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none resize-y font-mono text-sm"></textarea>
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Trigger / When to send</label>
                        <select name="trigger_event" id="templateTriggerEvent" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                            <option value="manual">Manual only (send from Send Email tab or other manual action)</option>
                            <option value="registration_success">On registration success</option>
                            <option value="athlete_onboard_welcome">On athlete/visitor onboard (welcome with credentials)</option>
                            <option value="intern_pre_eval_reminder">Intern pre-evaluation reminder</option>
                            <option value="scheduled">Scheduled (daily at set time)</option>
                        </select>
                    </div>
                    <div id="templateScheduledTimeWrap" class="hidden">
                        <label class="block text-slate-400 text-sm mb-1">Scheduled time (e.g. 09:00)</label>
                        <input type="text" name="scheduled_time" id="templateScheduledTime" maxlength="10" placeholder="09:00" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Send from</label>
                        <select name="from_type" id="templateFromType" class="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none">
                            <option value="registrations">registrations@ilitmysport.com</option>
                            <option value="info">info@ilitmysport.com</option>
                            <option value="reports">reports@ilitmysport.com</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="checkbox" name="is_active" id="templateIsActive" value="1" checked class="rounded text-blue-500">
                        <label for="templateIsActive" class="text-slate-500 text-sm">Active (inactive templates are not used by triggers)</label>
                    </div>
                </form>
            </div>
            <div class="p-4 border-t border-white/50 flex justify-end gap-2">
                <button type="button" id="templateModalCancel" class="px-4 py-2 text-slate-400 hover:text-white">Cancel</button>
                <button type="button" id="templateSaveBtn" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-[#0a192f] font-medium rounded-lg transition">Save template</button>
            </div>
        </div>
    </div>

    <!-- Read message modal -->
    <div id="readModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4" aria-hidden="true">
        <div class="bg-[#f4f7fb] border border-slate-600 rounded-xl shadow-xl max-w-lg w-full max-h-[80vh] flex flex-col overflow-hidden">
            <div class="p-4 border-b border-white/50 flex justify-between items-start">
                <h3 id="readModalSubject" class="text-lg font-semibold text-white"></h3>
                <button type="button" id="readModalClose" class="p-1 text-slate-400 hover:text-white">✕</button>
            </div>
            <div class="p-4 text-slate-500 text-sm overflow-y-auto flex-1">
                <p id="readModalMeta" class="text-slate-500 text-xs mb-2"></p>
                <div id="readModalBody" class="whitespace-pre-wrap"></div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var tabInbox = document.getElementById('tabInbox');
        var tabSent = document.getElementById('tabSent');
        var tabCompose = document.getElementById('tabCompose');
        var tabSendEmail = document.getElementById('tabSendEmail');
        var tabMailTemplates = document.getElementById('tabMailTemplates');
        var viewInbox = document.getElementById('viewInbox');
        var viewSent = document.getElementById('viewSent');
        var viewCompose = document.getElementById('viewCompose');
        var viewSendEmail = document.getElementById('viewSendEmail');
        var viewMailTemplates = document.getElementById('viewMailTemplates');
        var inboxLoading = document.getElementById('inboxLoading');
        var inboxEmpty = document.getElementById('inboxEmpty');
        var inboxList = document.getElementById('inboxList');
        var sentLoading = document.getElementById('sentLoading');
        var sentEmpty = document.getElementById('sentEmpty');
        var sentList = document.getElementById('sentList');
        var composeForm = document.getElementById('composeForm');
        var composeStatus = document.getElementById('composeStatus');
        var readModal = document.getElementById('readModal');
        var readModalSubject = document.getElementById('readModalSubject');
        var readModalMeta = document.getElementById('readModalMeta');
        var readModalBody = document.getElementById('readModalBody');
        var readModalClose = document.getElementById('readModalClose');

        function setActiveTab(active) {
            [tabInbox, tabSent, tabCompose, tabSendEmail, tabMailTemplates].forEach(function(t) {
                if (!t) return;
                var on = t === active;
                t.classList.toggle('bg-white', on);
                t.classList.toggle('text-[#005af5]', on);
                t.classList.toggle('border-blue-500', on);
                t.classList.toggle('border-transparent', !on);
                t.classList.toggle('text-slate-500', !on);
            });
            viewInbox.classList.toggle('hidden', active !== tabInbox);
            viewSent.classList.toggle('hidden', active !== tabSent);
            viewCompose.classList.toggle('hidden', active !== tabCompose);
            if (viewSendEmail) viewSendEmail.classList.toggle('hidden', active !== tabSendEmail);
            if (viewMailTemplates) {
                viewMailTemplates.classList.toggle('hidden', active !== tabMailTemplates);
                if (active === tabMailTemplates) loadTemplates();
            }
        }
        function showInbox() {
            setActiveTab(tabInbox);
            loadInbox();
        }
        function showSent() {
            setActiveTab(tabSent);
            loadSent();
        }
        function showCompose() {
            setActiveTab(tabCompose);
        }
        function showSendEmail() {
            if (tabSendEmail) setActiveTab(tabSendEmail);
        }
        function showMailTemplates() {
            if (tabMailTemplates) setActiveTab(tabMailTemplates);
        }

        tabInbox.addEventListener('click', showInbox);
        if (tabSent) tabSent.addEventListener('click', showSent);
        tabCompose.addEventListener('click', showCompose);
        if (tabSendEmail) tabSendEmail.addEventListener('click', showSendEmail);
        if (tabMailTemplates) tabMailTemplates.addEventListener('click', showMailTemplates);

        var triggerLabels = {
            manual: 'Manual only',
            registration_success: 'On registration success',
            athlete_onboard_welcome: 'On athlete/visitor onboard',
            intern_pre_eval_reminder: 'Intern pre-eval reminder',
            scheduled: 'Scheduled daily'
        };
        function loadTemplates() {
            var loading = document.getElementById('templatesLoading');
            var empty = document.getElementById('templatesEmpty');
            var list = document.getElementById('templatesList');
            if (!loading || !empty || !list) return;
            loading.classList.remove('hidden');
            empty.classList.add('hidden');
            list.classList.add('hidden');
            list.innerHTML = '';
            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'api_mail_templates.php');
            xhr.onload = function() {
                loading.classList.add('hidden');
                if (xhr.status !== 200) {
                    empty.textContent = 'Could not load templates.';
                    empty.classList.remove('hidden');
                    return;
                }
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (!data.ok || !data.templates || data.templates.length === 0) {
                        empty.classList.remove('hidden');
                        return;
                    }
                    list.classList.remove('hidden');
                    data.templates.forEach(function(t) {
                        var tr = document.createElement('div');
                        tr.className = 'p-4 rounded-lg border bg-white/90 border-white/50 shadow-sm hover:bg-white flex flex-wrap items-center justify-between gap-3';
                        var triggerText = triggerLabels[t.trigger_event] || t.trigger_event;
                        var extra = t.trigger_event === 'scheduled' && t.trigger_config && t.trigger_config.scheduled_time ? ' at ' + t.trigger_config.scheduled_time : '';
                        tr.innerHTML = '<div><p class="font-medium text-white">' + (t.name || 'Untitled').replace(/</g, '&lt;') + '</p>' +
                            '<p class="text-slate-500 text-sm mt-1">' + (t.subject || '').replace(/</g, '&lt;').substring(0, 60) + (t.subject && t.subject.length > 60 ? '…' : '') + '</p>' +
                            '<p class="text-slate-500 text-xs mt-1">' + triggerText + extra + ' · From: ' + (t.from_type || 'info') + (t.is_active ? '' : ' · Inactive') + '</p></div>' +
                            '<button type="button" class="edit-template px-3 py-1.5 bg-blue-600/80 hover:bg-blue-500 text-white text-sm rounded-lg transition" data-id="' + t.id + '">Edit</button>';
                        tr.querySelector('.edit-template').addEventListener('click', function() { openTemplateForm(t.id); });
                        list.appendChild(tr);
                    });
                } catch (e) {
                    empty.textContent = 'Could not load templates.';
                    empty.classList.remove('hidden');
                }
            };
            xhr.send();
        }
        function openTemplateForm(id) {
            var modal = document.getElementById('templateModal');
            var title = document.getElementById('templateModalTitle');
            document.getElementById('templateId').value = id || '';
            document.getElementById('templateForm').reset();
            document.getElementById('templateId').value = id || '';
            document.getElementById('templateIsActive').checked = true;
            var wrap = document.getElementById('templateScheduledTimeWrap');
            if (document.getElementById('templateTriggerEvent').value === 'scheduled') wrap.classList.remove('hidden'); else wrap.classList.add('hidden');
            if (id) {
                title.textContent = 'Edit template';
                var xhr = new XMLHttpRequest();
                xhr.open('GET', 'api_mail_templates.php?id=' + id);
                xhr.onload = function() {
                    if (xhr.status !== 200) return;
                    try {
                        var data = JSON.parse(xhr.responseText);
                        if (data.ok && data.template) {
                            var t = data.template;
                            document.getElementById('templateName').value = t.name || '';
                            document.getElementById('templateDescription').value = t.description || '';
                            document.getElementById('templateSubject').value = t.subject || '';
                            document.getElementById('templateBody').value = t.body_html || '';
                            document.getElementById('templateTriggerEvent').value = t.trigger_event || 'manual';
                            document.getElementById('templateFromType').value = t.from_type || 'info';
                            document.getElementById('templateIsActive').checked = t.is_active !== 0;
                            document.getElementById('templateScheduledTime').value = (t.trigger_config && t.trigger_config.scheduled_time) || '';
                            if (t.trigger_event === 'scheduled') wrap.classList.remove('hidden'); else wrap.classList.add('hidden');
                        }
                    } catch (e) {}
                };
                xhr.send();
            } else {
                title.textContent = 'New template';
            }
            modal.classList.remove('hidden');
        }
        function closeTemplateModal() {
            document.getElementById('templateModal').classList.add('hidden');
        }
        document.getElementById('templateTriggerEvent').addEventListener('change', function() {
            document.getElementById('templateScheduledTimeWrap').classList.toggle('hidden', this.value !== 'scheduled');
        });
        if (document.getElementById('btnNewTemplate')) document.getElementById('btnNewTemplate').addEventListener('click', function() { openTemplateForm(null); });
        document.getElementById('templateModalClose').addEventListener('click', closeTemplateModal);
        document.getElementById('templateModalCancel').addEventListener('click', closeTemplateModal);
        document.getElementById('templateModal').addEventListener('click', function(e) { if (e.target === document.getElementById('templateModal')) closeTemplateModal(); });
        document.getElementById('templateSaveBtn').addEventListener('click', function() {
            var form = document.getElementById('templateForm');
            var id = document.getElementById('templateId').value;
            var name = document.getElementById('templateName').value.trim();
            var subject = document.getElementById('templateSubject').value.trim();
            var body = document.getElementById('templateBody').value;
            if (!name || !subject || !body) return;
            var fd = new FormData();
            if (id) fd.append('id', id);
            fd.append('name', name);
            fd.append('description', document.getElementById('templateDescription').value.trim());
            fd.append('subject', subject);
            fd.append('body_html', body);
            fd.append('trigger_event', document.getElementById('templateTriggerEvent').value);
            fd.append('from_type', document.getElementById('templateFromType').value);
            fd.append('is_active', document.getElementById('templateIsActive').checked ? '1' : '0');
            fd.append('scheduled_time', document.getElementById('templateScheduledTime').value.trim());
            var btn = document.getElementById('templateSaveBtn');
            btn.disabled = true;
            btn.textContent = 'Saving…';
            var xhr = new XMLHttpRequest();
            xhr.open('POST', 'api_mail_templates.php');
            xhr.onload = function() {
                btn.disabled = false;
                btn.textContent = 'Save template';
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (data.ok) {
                        closeTemplateModal();
                        loadTemplates();
                    } else {
                        alert(data.error || 'Save failed.');
                    }
                } catch (e) {
                    alert('Save failed.');
                }
            };
            xhr.onerror = function() { btn.disabled = false; btn.textContent = 'Save template'; alert('Save failed.'); };
            xhr.send(fd);
        });

        function loadInbox() {
            inboxLoading.classList.remove('hidden');
            inboxEmpty.classList.add('hidden');
            inboxList.classList.add('hidden');
            inboxList.innerHTML = '';
            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'api_get_notifications.php');
            xhr.onload = function() {
                inboxLoading.classList.add('hidden');
                if (xhr.status !== 200) {
                    inboxEmpty.textContent = 'Could not load messages.';
                    inboxEmpty.classList.remove('hidden');
                    return;
                }
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (!data.ok || !data.messages || data.messages.length === 0) {
                        inboxEmpty.classList.remove('hidden');
                        return;
                    }
                    inboxList.classList.remove('hidden');
                    data.messages.forEach(function(msg) {
                        var isUnread = !msg.read_at;
                        var tr = document.createElement('div');
                        tr.className = 'p-4 rounded-lg border cursor-pointer transition ' + (isUnread ? 'bg-blue-50 border-blue-300 hover:bg-blue-100' : 'bg-white/90 border-white/50 shadow-sm hover:bg-white');
                        tr.setAttribute('data-id', msg.id);
                        tr.innerHTML = '<p class="font-medium text-[#0a192f]">' + (msg.subject || 'No subject').replace(/</g, '&lt;') + '</p>' +
                            '<p class="text-slate-500 text-sm mt-1">' + (msg.sender_name || '').replace(/</g, '&lt;') + ' · ' + (msg.created_at || '').replace(/</g, '&lt;') + '</p>';
                        tr.addEventListener('click', function() {
                            readModalSubject.textContent = msg.subject || 'No subject';
                            readModalMeta.textContent = (msg.sender_name || '') + ' · ' + (msg.created_at || '');
                            readModalBody.textContent = msg.body || '';
                            readModal.classList.remove('hidden');
                            msg.read_at = true;
                            markRead(msg.id);
                            tr.classList.remove('bg-blue-50', 'border-blue-300');
                            tr.classList.add('bg-white/90', 'border-white/50');
                        });
                        inboxList.appendChild(tr);
                    });
                } catch (e) {
                    inboxEmpty.textContent = 'Could not load messages.';
                    inboxEmpty.classList.remove('hidden');
                }
            };
            xhr.send();
        }

        function loadSent() {
            if (!sentLoading || !sentEmpty || !sentList) return;
            sentLoading.classList.remove('hidden');
            sentEmpty.classList.add('hidden');
            sentList.classList.add('hidden');
            sentList.innerHTML = '';
            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'api_get_notifications.php?type=sent');
            xhr.onload = function() {
                sentLoading.classList.add('hidden');
                if (xhr.status !== 200) {
                    sentEmpty.textContent = 'Could not load sent messages.';
                    sentEmpty.classList.remove('hidden');
                    return;
                }
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (!data.ok || !data.messages || data.messages.length === 0) {
                        sentEmpty.classList.remove('hidden');
                        return;
                    }
                    sentList.classList.remove('hidden');
                    data.messages.forEach(function(msg) {
                        var tr = document.createElement('div');
                        tr.className = 'p-4 rounded-lg border cursor-pointer transition bg-white/90 border-white/50 shadow-sm hover:bg-white';
                        tr.setAttribute('data-id', msg.id);
                        tr.innerHTML = '<p class="font-medium text-[#0a192f]">' + (msg.subject || 'No subject').replace(/</g, '&lt;') + '</p>' +
                            '<p class="text-slate-500 text-sm mt-1">' + (msg.sender_name || '').replace(/</g, '&lt;') + ' · ' + (msg.created_at || '').replace(/</g, '&lt;') + '</p>';
                        tr.addEventListener('click', function() {
                            readModalSubject.textContent = msg.subject || 'No subject';
                            readModalMeta.textContent = (msg.sender_name || '') + ' · ' + (msg.created_at || '');
                            readModalBody.textContent = msg.body || '';
                            readModal.classList.remove('hidden');
                        });
                        sentList.appendChild(tr);
                    });
                } catch (e) {
                    sentEmpty.textContent = 'Could not load sent messages.';
                    sentEmpty.classList.remove('hidden');
                }
            };
            xhr.send();
        }

        function markRead(messageId) {
            var form = new FormData();
            form.append('message_id', messageId);
            var xhr = new XMLHttpRequest();
            xhr.open('POST', 'api_mark_message_read.php');
            xhr.send(form);
        }

        readModalClose.addEventListener('click', function() { readModal.classList.add('hidden'); });
        readModal.addEventListener('click', function(e) { if (e.target === readModal) readModal.classList.add('hidden'); });

        composeForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var to = document.getElementById('composeTo').value;
            var subject = document.getElementById('composeSubject').value;
            var body = document.getElementById('composeBody').value;
            composeStatus.textContent = 'Sending…';
            var form = new FormData();
            form.append('to', to);
            form.append('subject', subject);
            form.append('body', body);
            var xhr = new XMLHttpRequest();
            xhr.open('POST', 'api_send_message.php');
            xhr.onload = function() {
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (data.ok) {
                        composeStatus.textContent = 'Message sent.';
                        composeStatus.classList.remove('text-red-400');
                        composeStatus.classList.add('text-green-400');
                        document.getElementById('composeSubject').value = '';
                        document.getElementById('composeBody').value = '';
                    } else {
                        composeStatus.textContent = data.error || 'Send failed.';
                        composeStatus.classList.add('text-red-400');
                        composeStatus.classList.remove('text-green-400');
                    }
                } catch (err) {
                    composeStatus.textContent = 'Send failed.';
                    composeStatus.classList.add('text-red-400');
                }
            };
            xhr.onerror = function() {
                composeStatus.textContent = 'Send failed.';
                composeStatus.classList.add('text-red-400');
            };
            xhr.send(form);
        });

        var sendEmailForm = document.getElementById('sendEmailForm');
        if (sendEmailForm) {
            sendEmailForm.addEventListener('submit', function(e) {
                e.preventDefault();
                var statusEl = document.getElementById('sendEmailStatus');
                var fromType = document.getElementById('sendEmailFrom').value;
                var to = document.getElementById('sendEmailTo').value.trim();
                var subject = document.getElementById('sendEmailSubject').value.trim();
                var body = document.getElementById('sendEmailBody').value.trim();
                statusEl.textContent = 'Sending…';
                statusEl.classList.remove('text-green-400', 'text-red-400');
                statusEl.classList.add('text-slate-400');
                var fd = new FormData();
                fd.append('from_type', fromType);
                fd.append('to', to);
                fd.append('subject', subject);
                fd.append('body', body);
                var xhr = new XMLHttpRequest();
                xhr.open('POST', 'api_send_external_email.php');
                xhr.onload = function() {
                    try {
                        var data = JSON.parse(xhr.responseText);
                        if (data.ok) {
                            statusEl.textContent = data.message || 'Email sent.';
                            statusEl.classList.remove('text-slate-400', 'text-red-400');
                            statusEl.classList.add('text-green-400');
                            document.getElementById('sendEmailTo').value = '';
                            document.getElementById('sendEmailSubject').value = '';
                            document.getElementById('sendEmailBody').value = '';
                        } else {
                            statusEl.textContent = data.error || 'Send failed.';
                            statusEl.classList.remove('text-slate-400', 'text-green-400');
                            statusEl.classList.add('text-red-400');
                        }
                    } catch (err) {
                        statusEl.textContent = 'Send failed.';
                        statusEl.classList.add('text-red-400');
                    }
                };
                xhr.onerror = function() {
                    statusEl.textContent = 'Send failed.';
                    statusEl.classList.add('text-red-400');
                };
                xhr.send(fd);
            });
        }

        showInbox();
    })();
    </script>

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
    <?php include __DIR__ . '/includes/floating_faq_roles.php'; ?>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>



<?php
require_once __DIR__ . '/includes/session_init.php';
if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}
$active_role = rbac_session_effective_role();
$is_director_scheduler = $active_role === 'Director';
$is_super_admin_scheduler = $active_role === 'Super Admin';
$is_hod_scheduler = $active_role === 'Department Head' || ($active_role === 'Specialist' && !empty($_SESSION['is_hod']));
$can_scheduler_meeting_tabs = $is_director_scheduler || $is_super_admin_scheduler || $is_hod_scheduler;
$can_scheduler_activity_tabs = in_array($active_role, ['Super Admin', 'Director', 'Admin', 'Frontdesk', 'IT Support', 'Specialist', 'Department Head'], true)
    || (function_exists('rbac_has_centre_head_dashboard') && rbac_has_centre_head_dashboard());
$is_centre_head_mgmt = function_exists('rbac_has_centre_head_dashboard') && rbac_has_centre_head_dashboard();
$allowed_roles = ['Super Admin', 'Director', 'Admin', 'Frontdesk', 'IT Support', 'Specialist', 'Department Head'];
if (!in_array($active_role, $allowed_roles, true) && !$is_centre_head_mgmt) {
    header("Location: login.html");
    exit;
}
$user_id = (int)($_SESSION['user_id'] ?? 0);
/** When true (e.g. iframe on Centre Head dashboard), hide side nav for a cleaner embed. */
$scheduler_embed = isset($_GET['embed']) && (string) $_GET['embed'] === '1';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn->connect_error) {
    $conn->query("CREATE TABLE IF NOT EXISTS appointments (id INT AUTO_INCREMENT PRIMARY KEY, registration_id INT NOT NULL, staff_id INT NOT NULL, department_id INT NOT NULL, service_type VARCHAR(100) NULL, resource_id INT NULL, start_time DATETIME NOT NULL, end_time DATETIME NOT NULL, status ENUM('Scheduled', 'Completed', 'Cancelled', 'No-Show') NOT NULL DEFAULT 'Scheduled', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_staff (staff_id), KEY idx_department (department_id), KEY idx_resource (resource_id), KEY idx_start (start_time))");
    $conn->query("CREATE TABLE IF NOT EXISTS resources (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, display_label VARCHAR(120) NOT NULL, department_id INT NULL, UNIQUE KEY uk_name (name))");
    $conn->query("CREATE TABLE IF NOT EXISTS service_types (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, display_label VARCHAR(120) NOT NULL, duration_mins INT NOT NULL DEFAULT 30, department_id INT NULL)");
    $conn->query("INSERT IGNORE INTO resources (name, display_label) VALUES ('motion_capture_lab', 'Motion Capture Lab'), ('biomechanics_lab', 'Biomechanics Lab'), ('physio_room_1', 'Physio Room 1'), ('snc_floor', 'S&C Floor'), ('psych_room', 'Psychology Room')");
    $conn->query("INSERT IGNORE INTO service_types (name, display_label, duration_mins) VALUES ('physiotherapy', 'Physiotherapy', 30), ('physio_vip', 'Physiotherapy (VIP)', 90), ('biomechanics_assessment', 'Biomechanics Assessment', 60), ('snc_session', 'S&C Session', 60), ('psychology_session', 'Psychology Session', 45), ('counselling', 'Counselling', 30)");
    $can_cancel_appointment = in_array($active_role, ['Super Admin', 'Director', 'Admin', 'Frontdesk', 'IT Support'], true);
    if (!$can_cancel_appointment && in_array($active_role, ['Specialist', 'Department Head'], true)) {
        $hod_cr = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
        $hod = ($hod_cr && $hod_cr->num_rows > 0);
        if ($hod) {
            $stmt = $conn->prepare('SELECT u.is_hod FROM users u WHERE u.id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $user_id);
                if ($stmt->execute()) {
                    $hodFlag = null;
                    $stmt->bind_result($hodFlag);
                    if ($stmt->fetch() && !empty($hodFlag)) {
                        $can_cancel_appointment = true;
                    }
                }
                $stmt->close();
            }
        }
    }
    $can_unlock_booking_deadline = in_array($active_role, ['Super Admin', 'Director', 'Admin', 'Frontdesk', 'IT Support'], true);
    if (!$can_unlock_booking_deadline && in_array($active_role, ['Specialist', 'Department Head'], true)) {
        $hod_unlock_cr = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
        $hod_unlock = ($hod_unlock_cr && $hod_unlock_cr->num_rows > 0);
        if ($hod_unlock) {
            $stmt_u = $conn->prepare('SELECT u.is_hod FROM users u WHERE u.id = ? LIMIT 1');
            if ($stmt_u) {
                $stmt_u->bind_param('i', $user_id);
                if ($stmt_u->execute()) {
                    $hodUnlockFlag = null;
                    $stmt_u->bind_result($hodUnlockFlag);
                    if ($stmt_u->fetch() && !empty($hodUnlockFlag)) {
                        $can_unlock_booking_deadline = true;
                    }
                }
                $stmt_u->close();
            }
        }
    }
    if ($is_centre_head_mgmt) {
        $can_cancel_appointment = true;
        $can_unlock_booking_deadline = true;
    }
    $conn->close();
    unset($conn);
} else {
    $can_cancel_appointment = false;
    $can_unlock_booking_deadline = false;
}

$is_specialist = in_array($active_role, ['Specialist', 'Department Head'], true);
$meeting_departments = [];
$meeting_staff_users = [];
if ($can_scheduler_meeting_tabs) {
    $conn_meet = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_meet->connect_error) {
        $dr = $conn_meet->query("SELECT id, name FROM departments ORDER BY name");
        if ($dr) {
            while ($row = $dr->fetch_assoc()) {
                $meeting_departments[] = $row;
            }
        }
        $ur = $conn_meet->query(
            "SELECT u.id, COALESCE(NULLIF(TRIM(u.full_name), ''), u.username) AS full_name, COALESCE(d.name, '') AS department_name
             FROM users u
             LEFT JOIN departments d ON d.id = u.department_id
             WHERE u.role IN ('Specialist', 'Department Head')
             ORDER BY full_name ASC"
        );
        if ($ur) {
            while ($row = $ur->fetch_assoc()) {
                $meeting_staff_users[] = $row;
            }
        }
        $conn_meet->close();
    }
}
/** Sidebar nav highlight for this page (overridden for Specialist / Department Head below) */
$nav_active = 'calendar';
$it_nav_active = 'calendar';
/** Show Cancel on allotted sessions in EMR modal (specialist = own only; admin/HOD = any; enforced in cancel_session_allocation.php). */
$can_cancel_allocation = !empty($can_cancel_appointment) || $is_specialist;
$can_drag = in_array($active_role, ['Super Admin', 'Director', 'Admin', 'Frontdesk', 'IT Support'], true) || ($active_role === 'Department Head' && !empty($_SESSION['is_hod'])) || $is_centre_head_mgmt;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Scheduler – Central Scheduler</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        .fc-theme-standard td, .fc-theme-standard th, .fc-theme-standard .fc-scrollgrid { border-color: #e2e8f0; }
        .fc .fc-button-primary { background: #005af5; border-color: #005af5; }
        .fc .fc-button-primary:hover { background: #0047cc; }
        .fc .fc-col-header-cell-cushion, .fc .fc-daygrid-day-number { color: #0a192f; text-decoration: none; }
        .fc-day-today { background: rgba(0, 90, 245, 0.06) !important; }
        .fc-timegrid-slot-label { color: #64748b; }
        .fc-event { cursor: pointer; }
        .fc .fc-toolbar-title { font-size: 1.25rem; color: #0a192f; }
        .fc .fc-button { background: #f1f5f9; border-color: #cbd5e1; color: #0a192f; }
        .fc .fc-button:hover { background: #e2e8f0; color: #0a192f; }
        .fc .fc-button-primary:not(:disabled).fc-button-active { background: #005af5; border-color: #005af5; }
        .fc .fc-timegrid-col.fc-day-today { background: rgba(0, 90, 245, 0.04); }
        .fc .fc-col-header-cell-cushion.fc-scrollgrid-sync-inner { padding: 10px 8px; font-weight: 500; font-size: 0.875rem; }
        .fc-direction-ltr .fc-timegrid-slot-label-frame { text-align: center; padding: 2px 4px; font-size: 0.75rem; color: #64748b; font-weight: 400; }
        .fc .fc-timegrid-slot { height: 56px; }
        /* Fill flex column so time grid scrolls inside FullCalendar (9am–9pm), not clipped at ~noon */
        #calendar { min-height: 0; }
        #calendar .fc { height: 100%; }
        .fc .fc-event .fc-event-main { padding: 4px 6px; }
        .fc .fc-event-title { font-weight: 600; font-size: 0.75rem; line-height: 1.2; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .fc .fc-event-title-container { padding: 0; }
        .fc .fc-event { border: 1px solid rgba(0, 0, 0, 0.1); }
        .fc .fc-daygrid-event { margin-bottom: 1px; }
        .fc .fc-timegrid-event { margin-right: 1px; border-radius: 3px; }
        .fab-btn { width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: white; border: 1px solid #e2e8f0; color: #64748b; box-shadow: 0 4px 12px rgba(0,0,0,0.08); transition: all 0.2s; }
        .fab-btn:hover { background: #f1f5f9; color: #0a192f; }
        .booking-input { width: 100%; padding: 10px 12px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; color: #0f172a; outline: none; }
        .booking-input:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,0.12); }
        .booking-label { display: block; color: #334155; font-size: 13px; margin-bottom: 6px; font-weight: 500; }
        .booking-slot-btn { border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 8px; text-align: center; font-size: 12px; font-weight: 600; line-height: 1.25; cursor: pointer; background: #fff; color: #0f172a; transition: border-color 0.15s, background 0.15s, box-shadow 0.15s; }
        .booking-slot-btn:hover { border-color: #2563eb; background: #eff6ff; box-shadow: 0 1px 3px rgba(37,99,235,0.12); }
        .booking-slot-btn.selected { border-color: #2563eb; background: #dbeafe; color: #1e40af; box-shadow: 0 0 0 2px rgba(37,99,235,0.2); }
        .booking-slot-btn.booking-slot-closed { opacity: 0.45; cursor: not-allowed; border-color: #e2e8f0; color: #94a3b8; background: #f8fafc; box-shadow: none; }
        .booking-slot-btn.booking-slot-closed:hover { border-color: #e2e8f0; background: #f8fafc; box-shadow: none; }
        #bookingTimeSlotGrid { min-height: 2.5rem; }
        /* Enhanced calendar event spacing and readability */
        .fc .fc-col-header-cell { padding: 5px 2px; background: #f8fafc; font-size: 0.8rem; font-weight: 500; line-height: 1.3; }
        .fc .fc-daygrid-day { min-height: 70px; padding: 0; }
        .fc .fc-daygrid-day-frame { min-height: 100%; }
        .fc .fc-daygrid-day-events { margin: 0; min-height: auto; padding: 0; }
        .fc .fc-daygrid-day-number { padding: 3px 3px; font-size: 0.8rem; font-weight: 500; }
        .fc-daygrid-event { margin: 0 1px 1px 1px; padding: 1px 2px; border-radius: 2px; font-size: 0.7rem; line-height: 1.1; }
        .fc-daygrid-event-harness { margin-bottom: 1px; }
        .fc-daygrid-event .fc-event-title { padding: 0; font-weight: 500; }
        .fc .fc-event-title { word-wrap: break-word; line-height: 1.1; overflow: hidden; white-space: normal; }
        .fc-timegrid-event .fc-event-title { white-space: normal; overflow: hidden; text-overflow: ellipsis; line-height: 1.2; }
        .fc-timegrid-event .fc-event-main { padding: 3px 5px; }
        .fc .fc-daygrid-body { border-top: 1px solid #e2e8f0; }
        .fc .fc-timegrid-body { border-top: 1px solid #e2e8f0; }
        .fc .fc-col-header { border-bottom: 2px solid #e2e8f0; background: #f8fafc; }
        .fc .fc-timegrid-slot-label { padding: 2px 3px; text-align: center; }
        .fc .fc-scrollgrid-sync-inner { padding: 5px 3px; }
        .fc-direction-ltr .fc-daygrid-body table { margin: 0; }
        .fc .fc-daygrid { margin: 0; }
        .fc-theme-standard .fc-scrollgrid { border-width: 0 0 1px 0; }
        .fc-h-event .fc-event-main { padding: 3px 4px; }
        .fc .fc-timegrid-event { border-radius: 2px; margin-right: 1px; }
        .fc .fc-button { font-size: 0.875rem; padding: 0.4rem 0.8rem; }
        .fc .fc-daygrid-day-other { background: #f8fafc; }
        .fc-popover { border-radius: 12px !important; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05) !important; border: 1px solid #e2e8f0 !important; }
        .fc-popover-header { background: #f8fafc !important; padding: 8px 12px !important; border-top-left-radius: 12px !important; border-top-right-radius: 12px !important; }
        .fc-popover-body { max-height: 400px; overflow-y: auto !important; padding: 8px !important; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php
    if (!$scheduler_embed) {
        if ($active_role === 'Super Admin') {
            include __DIR__ . '/includes/super_admin_sidebar.php';
        } elseif ($active_role === 'Director') {
            $nav_active = 'calendar';
            include __DIR__ . '/includes/director_sidebar.php';
        } elseif (in_array($active_role, ['Admin', 'Frontdesk'], true)) {
            include __DIR__ . '/includes/admin_sidebar.php';
        } elseif ($active_role === 'IT Support') {
            $it_nav_active = 'calendar';
            $it_on_dashboard = false;
            include __DIR__ . '/includes/it_sidebar.php';
        } elseif ($is_centre_head_mgmt) {
            $nav_active = 'calendar';
            include __DIR__ . '/includes/centre_head_context_sidebar.php';
        } else {
            $nav_active = 'clinic_calendar';
            include __DIR__ . '/includes/specialist_sidebar.php';
        }
    }
    ?>

    <!-- Main Content -->
    <main class="flex-1 flex flex-col h-full min-h-0 relative min-w-0">
        <?php if (($active_role === 'IT Support' || in_array($active_role, ['Super Admin', 'Director'], true)) && empty($scheduler_embed)) {
            $it_header_title = 'Scheduler';
            $it_header_subtitle = 'Central Clinic Management';
            $it_header_extra = '<button type="button" id="btnNewBooking" class="shrink-0 bg-blue-600 hover:bg-blue-500 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm transition-all flex items-center gap-1.5"><i class="ph ph-plus font-bold"></i>New Booking</button>';
            require __DIR__ . '/includes/it_header.php';
        } else { ?>
        <!-- Top Header -->
        <header class="h-[100px] min-h-[100px] bg-white/90 backdrop-blur-2xl shadow-sm border-b border-white/50 z-20 flex-shrink-0 px-6 flex justify-between items-center shrink-0">
            <div class="flex items-center gap-4 shrink-0">
                <button type="button" id="mobile-menu-btn" class="<?php echo !empty($scheduler_embed) ? 'hidden' : 'md:hidden'; ?> text-slate-500 hover:text-[#005af5] focus:outline-none" aria-label="Open menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Scheduler</h1>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Central Clinic Management</p>
                </div>
            </div>
            <div class="flex items-center gap-4 shrink-0 ml-auto">
                <button type="button" id="btnNewBooking" class="shrink-0 bg-blue-600 hover:bg-blue-500 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-lg shadow-blue-600/20 transition-all flex items-center gap-1 group">
                    <i class="ph ph-plus font-bold transition-transform group-hover:rotate-90"></i>
                    New
                </button>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>
        <?php } ?>

        <!-- Compact Filter + Controls Bar -->
        <div class="bg-white/90 backdrop-blur-xl border-b border-slate-200 z-10 px-4 md:px-8 py-1.5 flex-shrink-0">
            <form action="" method="get" id="filterForm" class="flex items-center gap-2 w-full overflow-x-auto whitespace-nowrap">
                <?php if (!empty($scheduler_embed)): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                <div class="flex items-center gap-1 shrink-0">
                    <label for="filterDepartment" class="text-[10px] font-semibold text-slate-500 uppercase tracking-wide leading-none">Department</label>
                    <select id="filterDepartment" name="department" class="w-36 bg-white border border-slate-300 text-[#0a192f] text-xs rounded-md py-1.5 pl-2 pr-6 appearance-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all cursor-pointer">
                        <option value="">All departments</option>
                    </select>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <label for="filterStaff" class="text-[10px] font-semibold text-slate-500 uppercase tracking-wide leading-none">Specialist</label>
                    <select id="filterStaff" name="specialist" class="w-36 bg-white border border-slate-300 text-[#0a192f] text-xs rounded-md py-1.5 pl-2 pr-6 appearance-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all cursor-pointer">
                        <option value="">All specialists</option>
                    </select>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <label for="filterResource" class="text-[10px] font-semibold text-slate-500 uppercase tracking-wide leading-none">Room</label>
                    <select id="filterResource" name="equipment" class="w-32 bg-white border border-slate-300 text-[#0a192f] text-xs rounded-md py-1.5 pl-2 pr-6 appearance-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all cursor-pointer">
                        <option value="">All rooms</option>
                    </select>
                </div>
                <button type="button" id="clearSchedulerFilters" class="h-8 px-3 rounded-md border border-slate-300 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50 transition-colors whitespace-nowrap shrink-0">
                    Clear filters
                </button>
                <button type="button" id="calRefresh" class="h-8 px-3 bg-slate-100 border border-slate-300 rounded-md text-xs font-semibold text-[#0a192f] hover:bg-slate-200 transition-colors whitespace-nowrap shrink-0">Refresh</button>
                <div id="viewModeBar" class="ml-auto flex bg-slate-100 rounded-md border border-slate-300 overflow-hidden text-xs font-semibold shadow-sm shrink-0">
                    <button type="button" id="viewMonth" class="view-mode-btn px-2.5 py-1.5 transition-colors text-slate-600 hover:bg-slate-200 border-r border-slate-300" data-fc-view="dayGridMonth">Month</button>
                    <button type="button" id="viewWeek" class="view-mode-btn px-2.5 py-1.5 transition-colors bg-blue-100 text-[#005af5] border-r border-slate-300" data-fc-view="dayGridWeek">Week</button>
                    <button type="button" id="viewDay" class="view-mode-btn px-2.5 py-1.5 transition-colors text-slate-600 hover:bg-slate-200" data-fc-view="timeGridDay">Day</button>
                </div>
            </form>
        </div>

        <!-- Calendar Grid (FullCalendar renders here): flex-1 + min-h-0 so height isn’t collapsed (was clipping after ~12pm) -->
        <div class="flex-1 min-h-0 flex flex-col overflow-hidden bg-white/60 relative p-2">
            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500 mb-2 shrink-0 px-2">
                <span class="font-semibold text-slate-700">Legend:</span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#2563eb]"></span><span>Appointment</span></span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#059669]"></span><span>Allotted</span></span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#7c3aed]"></span><span>Counselling</span></span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#4b5563]"></span><span>Completed</span></span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#dc2626]"></span><span>No-show</span></span>
            </div>
            <div id="calendar" class="flex-1 min-h-0 w-full bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mx-1 mb-1"></div>

            <!-- Floating action buttons (bottom-right) removed for cleaner UI -->
        </div>
    </main>

    <!-- Booking modal -->
    <div id="bookingModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60 z-0 js-close-booking" aria-label="Close"></div>
            <div class="relative z-10 bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto w-full">
                <div class="p-4 border-b border-slate-100 bg-slate-50 rounded-t-2xl flex justify-between items-center">
                    <h2 class="text-lg font-bold text-slate-800">New appointment</h2>
                    <button type="button" class="js-close-booking text-slate-500 hover:text-slate-800 transition-colors p-1" aria-label="Close">✕</button>
                </div>
                <?php if ($can_scheduler_meeting_tabs || $can_scheduler_activity_tabs): ?>
                <div class="px-4 pt-3">
                    <div class="inline-flex rounded-lg border border-slate-200 bg-white p-1 text-xs font-bold tracking-wide">
                        <button type="button" id="bookingTabAppointment" data-booking-tab="appointment" class="rounded-md px-3 py-1.5 bg-blue-600 text-white">Appointment</button>
                        <?php if ($can_scheduler_meeting_tabs): ?>
                        <button type="button" id="bookingTabMeeting" data-booking-tab="meeting" class="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100">Meeting</button>
                        <?php endif; ?>
                        <?php if ($can_scheduler_activity_tabs): ?>
                        <button type="button" id="bookingTabActivity" data-booking-tab="activity" class="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100">Activity</button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                <div id="bookingPaneAppointment">
                <form id="bookingForm" class="p-4 space-y-4">
                    <input type="hidden" name="start_time" id="bookingStartTime" value="">
                    <input type="hidden" name="service_type" id="bookingServiceType" value="physiotherapy">
                    <input type="hidden" name="duration_mins" id="bookingDuration" value="30">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label class="booking-label">Date</label>
                            <input type="date" id="bookingDate" class="booking-input max-w-md" autocomplete="off">
                        </div>
                        <div class="md:col-span-2">
                            <label class="booking-label">Time slot</label>
                            <p id="bookingDurationHint" class="text-[11px] text-slate-500 mb-2">Sessions start from <strong>9:00</strong>. Choose department for length (Physio 30 min, S&amp;C 60 min, Psychology 45 min). <strong>Physiotherapy:</strong> 5 min gap between offered slots (X−1−5). <strong>Other departments:</strong> 10 min (X−1−10). <strong>Same day:</strong> for a <strong>9:00 AM</strong> slot you must book <strong>on or before 8:19 AM</strong> or it stays blocked (41 min before start; applies to every slot time).</p>
                            <div id="bookingTimeSlotGrid" class="grid grid-cols-3 gap-2 max-h-52 overflow-y-auto pr-1 custom-scrollbar"></div>
                            <input type="hidden" id="bookingTime" value="">
                            <p class="text-[11px] text-slate-400 mt-2">Tap a slot to set start time; label shows session start – end.</p>
                            <?php if (!empty($can_unlock_booking_deadline)) : ?>
                            <div class="mt-3 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50/80 px-3 py-2">
                                <input type="checkbox" id="bookingUnlockDeadline" name="override_same_day_deadline" value="1" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                <label for="bookingUnlockDeadline" class="text-[12px] text-slate-700 leading-snug cursor-pointer">
                                    <span class="font-semibold text-amber-900">Unlock closed slots</span> (Front desk / Admin): allow booking after the same-day deadline when you need to override.
                                </label>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="md:col-span-2">
                            <label class="booking-label">Athlete</label>
                            <select name="registration_id" id="bookingAthlete" required class="booking-input">
                                <option value="">— Search / Select —</option>
                            </select>
                        </div>
                        <div>
                            <label class="booking-label">Department</label>
                            <select id="bookingDepartment" class="booking-input">
                                <option value="">— Select —</option>
                            </select>
                        </div>
                        <div>
                            <label class="booking-label">Specialist</label>
                            <select name="staff_id" id="bookingStaff" required class="booking-input">
                                <option value="">— Select department first —</option>
                            </select>
                            <p class="text-[11px] text-slate-500 mt-1">Busy specialists are disabled for strict conflict prevention.</p>
                        </div>
                        <div class="md:col-span-2">
                            <label class="booking-label">Equipment / Room (optional)</label>
                            <select name="resource_id" id="bookingResource" class="booking-input">
                                <option value="0">None</option>
                            </select>
                        </div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <h3 class="text-sm font-semibold text-slate-700 mb-2">Live Slot Snapshot</h3>
                        <p class="text-[11px] text-slate-600 leading-relaxed mb-2">
                            <strong>Booking buffer:</strong> Physiotherapy uses a <span class="font-semibold">5-minute</span> gap (X−1−5); other departments use <span class="font-semibold">10 minutes</span> (X−1−10). Clearance applies after the previous session ends and before the next starts.
                            <span class="block mt-1"><strong>Cancellation (X−1−20):</strong> previous session on the specialist must end at least <span class="font-semibold">20 minutes</span> before this appointment start (enforced on cancel).</span>
                            <span class="block mt-1"><strong>Durations:</strong> Physiotherapy 30 min · S&amp;C 60 min · Psychology 45 min (set automatically from the department you select).</span>
                        </p>
                        <div id="bookingSnapshotTime" class="text-xs text-slate-500 mb-2">Loading selected slot…</div>
                        <div id="bookingSnapshotEvents" class="space-y-1 text-xs text-slate-600 max-h-28 overflow-y-auto pr-1"></div>
                        <div id="bookingSnapshotAthlete" class="mt-2 text-xs text-slate-600 hidden"></div>
                        <div id="bookingSnapshotAvailable" class="mt-2 text-xs text-emerald-700"></div>
                    </div>
                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" class="js-close-booking px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-medium">Create appointment</button>
                    </div>
                </form>
                </div>
                <?php if ($can_scheduler_meeting_tabs): ?>
                <div id="bookingPaneMeeting" class="hidden p-4">
                    <form id="directorMeetingForm" class="space-y-3">
                        <div>
                            <label class="booking-label">Meeting title</label>
                            <input name="title" required class="booking-input" placeholder="e.g. Department sync">
                        </div>
                        <div>
                            <label class="booking-label">Scope</label>
                            <div class="flex flex-wrap gap-4 pt-1">
                                <label class="inline-flex items-center gap-2 text-sm text-slate-700"><input type="radio" name="scope" value="department" checked class="rounded border-slate-300"> Department</label>
                                <label class="inline-flex items-center gap-2 text-sm text-slate-700"><input type="radio" name="scope" value="user" class="rounded border-slate-300"> One person</label>
                            </div>
                        </div>
                        <div id="directorMeetingDeptWrap">
                            <label class="booking-label">Department</label>
                            <select name="department_id" class="booking-input">
                                <option value="0">Choose department</option>
                                <?php foreach ($meeting_departments as $d): ?>
                                    <option value="<?php echo (int) ($d['id'] ?? 0); ?>"><?php echo htmlspecialchars((string) ($d['name'] ?? '')); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="directorMeetingUserWrap" class="hidden">
                            <label class="booking-label">Team member</label>
                            <select name="target_user_id" class="booking-input">
                                <option value="0">Choose user</option>
                                <?php foreach ($meeting_staff_users as $u): ?>
                                    <option value="<?php echo (int) ($u['id'] ?? 0); ?>">
                                        <?php echo htmlspecialchars((string) ($u['full_name'] ?? 'User')); ?>
                                        <?php if (!empty($u['department_name'])): ?>
                                            (<?php echo htmlspecialchars((string) $u['department_name']); ?>)
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="booking-label">Start date & time</label>
                                <input name="meeting_at" type="datetime-local" required class="booking-input">
                            </div>
                            <div>
                                <label class="booking-label">End date & time</label>
                                <input name="meeting_end" type="datetime-local" class="booking-input">
                            </div>
                        </div>
                        <div>
                            <label class="booking-label">Location (optional)</label>
                            <input name="location" class="booking-input" placeholder="Meeting room / online link">
                        </div>
                        <div>
                            <label class="booking-label">Notes (optional)</label>
                            <textarea name="notes" class="booking-input min-h-[90px]" placeholder="Agenda or additional context"></textarea>
                        </div>
                        <p id="directorMeetingMsg" class="hidden text-sm"></p>
                        <div class="flex justify-end gap-2 pt-1">
                            <button type="button" class="js-close-booking px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg font-medium">Schedule meeting</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
                <?php if ($can_scheduler_activity_tabs): ?>
                <div id="bookingPaneActivity" class="hidden p-4">
                    <form id="schedulerActivityForm" class="space-y-3">
                        <div>
                            <label class="booking-label">Activity title</label>
                            <input name="title" required class="booking-input" placeholder="e.g. Department review, Documentation, Follow-up calls">
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="booking-label">Start</label>
                                <input name="start_at" type="datetime-local" required class="booking-input">
                            </div>
                            <div>
                                <label class="booking-label">End</label>
                                <input name="end_at" type="datetime-local" required class="booking-input">
                            </div>
                        </div>
                        <div>
                            <label class="booking-label">Notes (optional)</label>
                            <textarea name="notes" class="booking-input min-h-[90px]" placeholder="Add details for this slot activity"></textarea>
                        </div>
                        <p id="schedulerActivityMsg" class="hidden text-sm"></p>
                        <div class="flex justify-end gap-2 pt-1">
                            <button type="button" class="js-close-booking px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-teal-600 hover:bg-teal-500 text-white rounded-lg font-medium">Save activity</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- EMR / Event detail modal -->
    <div id="emrModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" onclick="closeEmrModal()"></div>
            <div class="relative bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-md">
                <div class="p-4 border-b border-slate-100 bg-slate-50 rounded-t-2xl flex justify-between items-center">
                    <h2 class="text-lg font-bold text-slate-800 flex items-center gap-2"><span class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center text-blue-600 text-sm shadow-sm">ℹ</span> Appointment Details</h2>
                    <button type="button" onclick="closeEmrModal()" class="text-slate-500 hover:text-slate-800 transition-colors p-1" aria-label="Close">✕</button>
                </div>
                <div id="emrContent" class="p-4">
                    <p class="text-slate-500">Loading…</p>
                </div>
                <div class="p-4 border-t border-slate-100 bg-slate-50 rounded-b-2xl flex flex-wrap justify-end gap-2">
                    <button type="button" id="emrCancelAllocation" class="hidden px-4 py-2 bg-red-600 hover:bg-red-500 text-white rounded-lg font-medium text-sm disabled:opacity-50 disabled:cursor-not-allowed shadow-sm transition-colors">Cancel session</button>
                    <button type="button" id="emrItExtendSession" class="hidden px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white rounded-lg font-medium text-sm shadow-sm transition-colors">IT Extend Session</button>
                    <a id="emrOpenNotes" href="#" target="_blank" class="px-4 py-2 bg-green-600 hover:bg-green-500 text-white rounded-lg font-medium inline-block shadow-sm transition-colors">Open Medical Record / Notes</a>
                    <button type="button" onclick="closeEmrModal()" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-600 hover:bg-slate-50 hover:text-slate-800 flex items-center gap-2 shadow-sm transition-colors">✕ Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Appointment actions (EMR + cancel) — scheduled appointments from calendar -->
    <div id="appointmentActionsModal" class="fixed inset-0 z-[60] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" id="appointmentActionsBackdrop" aria-label="Close"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-md border border-slate-200">
                <div class="p-4 border-b border-slate-200 flex justify-between items-center">
                    <h2 class="text-lg font-bold text-slate-800">Appointment</h2>
                    <button type="button" id="appointmentActionsClose" class="text-slate-500 hover:text-slate-700 p-1" aria-label="Close">✕</button>
                </div>
                <div class="p-4 space-y-2">
                    <p id="appointmentActionsTitle" class="text-sm font-semibold text-slate-900"></p>
                    <p id="appointmentActionsMeta" class="text-xs text-slate-600"></p>
                    <p id="appointmentActionsCancelRule" class="text-[11px] text-slate-500 leading-relaxed">Cancellations must be made on or before <strong>51 minutes before</strong> session start (e.g. 9:00 AM session → by 8:09 AM). The X−1−20 buffer rule is also checked on the server.</p>
                    <p id="appointmentActionsTimeExpired" class="text-xs text-red-600 hidden"></p>
                </div>
                <div class="p-4 border-t border-slate-200 flex flex-wrap gap-2 justify-end">
                    <button type="button" id="appointmentActionsOpenEmr" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-lg text-sm font-medium">Open Medical Record</button>
                    <button type="button" id="appointmentActionsDoCancel" class="px-4 py-2 bg-red-600 hover:bg-red-500 text-white rounded-lg text-sm font-medium disabled:opacity-50 disabled:cursor-not-allowed">Cancel appointment</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Leave / meeting details modal -->
    <div id="calendarEventInfoModal" class="fixed inset-0 z-[65] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" id="calendarEventInfoBackdrop" aria-label="Close"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-md border border-slate-200">
                <div class="p-4 border-b border-slate-200 flex justify-between items-center">
                    <h2 id="calendarEventInfoTitle" class="text-lg font-bold text-slate-800">Event details</h2>
                    <button type="button" id="calendarEventInfoClose" class="text-slate-500 hover:text-slate-700 p-1" aria-label="Close">✕</button>
                </div>
                <div class="p-4 space-y-2">
                    <p id="calendarEventInfoType" class="text-xs font-semibold uppercase tracking-wide text-indigo-600"></p>
                    <p id="calendarEventInfoWhen" class="text-sm text-slate-700"></p>
                    <div id="calendarEventInfoMeta" class="space-y-1 text-sm text-slate-600"></div>
                </div>
                <div class="p-4 border-t border-slate-200 flex justify-end">
                    <button type="button" id="calendarEventInfoDone" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-600 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Click calendar column header (date) — quick intern attendance popup -->
    <div id="dayHeaderModal" class="fixed inset-0 z-[70] hidden overflow-y-auto" aria-modal="true" role="dialog">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" onclick="closeDayHeaderModal()"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-lg border border-slate-200 p-6">
                <div class="flex items-center justify-between gap-2">
                    <button type="button" id="dayHeaderPrevDay" class="inline-flex justify-center items-center w-10 h-10 rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50 shrink-0" aria-label="Previous day" title="Previous day"><i class="ph ph-caret-left text-lg"></i></button>
                    <h2 id="dayHeaderModalTitle" class="text-lg font-bold text-slate-800 text-center flex-1 min-w-0">Day</h2>
                    <button type="button" id="dayHeaderNextDay" class="inline-flex justify-center items-center w-10 h-10 rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50 shrink-0" aria-label="Next day" title="Next day"><i class="ph ph-caret-right text-lg"></i></button>
                </div>
                <p class="text-xs text-slate-500 mt-1">Tip: click a column header (Sun, 3/15 …) on the calendar to open this menu.</p>
                <div class="mt-5 flex flex-col gap-3">
                    <button type="button" id="dayHeaderInternAttendance" class="inline-flex justify-center items-center gap-2 px-4 py-3 rounded-xl bg-amber-500 hover:bg-amber-400 text-white font-bold text-sm shadow-sm transition-colors">Intern attendance</button>
                    <div id="dayHeaderAttendanceLoading" class="hidden text-xs text-slate-500">Loading intern attendance…</div>
                    <div id="dayHeaderAttendanceSummary" class="hidden text-xs text-slate-600 bg-slate-50 border border-slate-200 rounded-lg p-2"></div>
                    <div id="dayHeaderAttendanceList" class="hidden max-h-64 overflow-y-auto border border-slate-200 rounded-lg bg-white"></div>
                    <button type="button" onclick="closeDayHeaderModal()" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 text-sm font-semibold hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var calendar;
        var currentView = 'master';
        var options = { departments: [], dept_staff: {}, service_types: [], resources: [], athletes: [] };
        var canDrag = <?php echo $can_drag ? 'true' : 'false'; ?>;
        var canUnlockBookingDeadline = <?php echo !empty($can_unlock_booking_deadline) ? 'true' : 'false'; ?>;
        var canCancelAppointment = <?php echo !empty($can_cancel_appointment) ? 'true' : 'false'; ?>;
        var canCancelAllocation = <?php echo !empty($can_cancel_allocation) ? 'true' : 'false'; ?>;
        var canUseMeetingTabScheduler = <?php echo $can_scheduler_meeting_tabs ? 'true' : 'false'; ?>;
        var canUseActivityTabScheduler = <?php echo $can_scheduler_activity_tabs ? 'true' : 'false'; ?>;
        var emrModalAllocationContext = null;
        var selectedHeaderYmd = '';
        var bookingModalTab = 'appointment';

        function formatYmdLocal(d) {
            var y = d.getFullYear();
            var m = ('0' + (d.getMonth() + 1)).slice(-2);
            var day = ('0' + d.getDate()).slice(-2);
            return y + '-' + m + '-' + day;
        }

        function parseYmdToLocalDate(ymd) {
            if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return null;
            var p = ymd.split('-');
            return new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
        }

        function escHtml(v) {
            return String(v == null ? '' : v)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function eventRangeLabel(ev) {
            if (!ev) return '—';
            var s = ev.start ? new Date(ev.start) : null;
            var e = ev.end ? new Date(ev.end) : null;
            if (ev.allDay) {
                if (s && !isNaN(s.getTime())) {
                    return s.toLocaleDateString(undefined, { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric' });
                }
                return 'All day';
            }
            if (!s || isNaN(s.getTime())) return '—';
            var startLabel = s.toLocaleString(undefined, { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
            if (e && !isNaN(e.getTime())) {
                var endLabel = e.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
                return startLabel + ' - ' + endLabel;
            }
            return startLabel;
        }

        function closeCalendarEventInfoModal() {
            var m = document.getElementById('calendarEventInfoModal');
            if (m) m.classList.add('hidden');
        }

        function openCalendarEventInfoModal(ev) {
            if (!ev) return;
            var ep = ev.extendedProps || {};
            var type = String(ep.type || '');
            var titleEl = document.getElementById('calendarEventInfoTitle');
            var typeEl = document.getElementById('calendarEventInfoType');
            var whenEl = document.getElementById('calendarEventInfoWhen');
            var metaEl = document.getElementById('calendarEventInfoMeta');
            var modal = document.getElementById('calendarEventInfoModal');
            if (!titleEl || !typeEl || !whenEl || !metaEl || !modal) return;

            titleEl.textContent = ev.title || 'Event';
            whenEl.textContent = eventRangeLabel(ev);

            var typeLabel = 'Event';
            if (type === 'approved_leave') typeLabel = 'Approved Leave';
            else if (type === 'centre_head_meeting') typeLabel = 'Meeting';
            else if (type === 'scheduler_activity') typeLabel = 'Activity';
            typeEl.textContent = typeLabel;

            var metaRows = [];
            if (type === 'approved_leave') {
                if (ep.staffName) metaRows.push('<p><span class="font-semibold text-slate-700">Staff:</span> ' + escHtml(ep.staffName) + '</p>');
                if (ep.leaveType) metaRows.push('<p><span class="font-semibold text-slate-700">Leave type:</span> ' + escHtml(ep.leaveType) + '</p>');
                if (ep.leaveFrom && ep.leaveTo) metaRows.push('<p><span class="font-semibold text-slate-700">Duration:</span> ' + escHtml(ep.leaveFrom + ' to ' + ep.leaveTo) + '</p>');
            } else if (type === 'centre_head_meeting') {
                var scopeLabel = String(ep.scope || '').toLowerCase() === 'user' ? 'One person' : 'Department';
                metaRows.push('<p><span class="font-semibold text-slate-700">Scope:</span> ' + escHtml(scopeLabel) + '</p>');
                if (ep.departmentName) metaRows.push('<p><span class="font-semibold text-slate-700">Department:</span> ' + escHtml(ep.departmentName) + '</p>');
                if (ep.targetUserName) metaRows.push('<p><span class="font-semibold text-slate-700">With:</span> ' + escHtml(ep.targetUserName) + '</p>');
                if (ep.location) metaRows.push('<p><span class="font-semibold text-slate-700">Location:</span> ' + escHtml(ep.location) + '</p>');
                if (ep.notes) metaRows.push('<p><span class="font-semibold text-slate-700">Notes:</span> ' + escHtml(ep.notes) + '</p>');
            } else if (type === 'scheduler_activity') {
                if (ep.createdByName) metaRows.push('<p><span class="font-semibold text-slate-700">By:</span> ' + escHtml(ep.createdByName) + '</p>');
                if (ep.departmentName) metaRows.push('<p><span class="font-semibold text-slate-700">Department:</span> ' + escHtml(ep.departmentName) + '</p>');
                if (ep.notes) metaRows.push('<p><span class="font-semibold text-slate-700">Notes:</span> ' + escHtml(ep.notes) + '</p>');
            } else {
                metaRows.push('<p class="text-slate-600">No additional details available.</p>');
            }
            metaEl.innerHTML = metaRows.join('');
            modal.classList.remove('hidden');
        }

        window.closeDayHeaderModal = function() {
            var m = document.getElementById('dayHeaderModal');
            if (m) m.classList.add('hidden');
        };

        window.openDayHeaderModal = function(ymd, dateObj) {
            var m = document.getElementById('dayHeaderModal');
            var titleEl = document.getElementById('dayHeaderModalTitle');
            var d = dateObj;
            if ((!d || isNaN(d.getTime())) && ymd && /^\d{4}-\d{2}-\d{2}$/.test(ymd)) {
                var p = ymd.split('-');
                d = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
            }
            if (titleEl) {
                titleEl.textContent = (d && !isNaN(d.getTime()))
                    ? d.toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })
                    : (ymd || 'Selected day');
            }
            selectedHeaderYmd = ymd || '';
            var loadingEl = document.getElementById('dayHeaderAttendanceLoading');
            var summaryEl = document.getElementById('dayHeaderAttendanceSummary');
            var listEl = document.getElementById('dayHeaderAttendanceList');
            if (loadingEl) loadingEl.classList.add('hidden');
            if (summaryEl) { summaryEl.classList.add('hidden'); summaryEl.textContent = ''; }
            if (listEl) { listEl.classList.add('hidden'); listEl.innerHTML = ''; }
            if (m) m.classList.remove('hidden');
        };

        (function setupDayHeaderAttendanceLoader() {
            var btn = document.getElementById('dayHeaderInternAttendance');
            var prevBtn = document.getElementById('dayHeaderPrevDay');
            var nextBtn = document.getElementById('dayHeaderNextDay');
            var loadingEl = document.getElementById('dayHeaderAttendanceLoading');
            var summaryEl = document.getElementById('dayHeaderAttendanceSummary');
            var listEl = document.getElementById('dayHeaderAttendanceList');
            if (!btn) return;

            function loadDayHeaderInternAttendance() {
                if (!selectedHeaderYmd) return;
                btn.disabled = true;
                if (prevBtn) prevBtn.disabled = true;
                if (nextBtn) nextBtn.disabled = true;
                if (loadingEl) loadingEl.classList.remove('hidden');
                if (summaryEl) { summaryEl.classList.add('hidden'); summaryEl.textContent = ''; }
                if (listEl) { listEl.classList.add('hidden'); listEl.innerHTML = ''; }
                fetch('get_intern_attendance_snapshot.php?date=' + encodeURIComponent(selectedHeaderYmd), { credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        btn.disabled = false;
                        if (prevBtn) prevBtn.disabled = false;
                        if (nextBtn) nextBtn.disabled = false;
                        if (loadingEl) loadingEl.classList.add('hidden');
                        if (!data || !data.ok) {
                            var msg = data && data.message ? data.message : 'Could not load intern attendance.';
                            if (summaryEl) {
                                summaryEl.textContent = msg;
                                summaryEl.classList.remove('hidden');
                            }
                            return;
                        }
                        var s = data.summary || {};
                        if (summaryEl) {
                            summaryEl.innerHTML = 'Date: <strong>' + escHtml(data.date || selectedHeaderYmd) + '</strong> · Total: <strong>' + escHtml(s.total || 0) + '</strong> · Present: <strong>' + escHtml(s.present || 0) + '</strong> · Leave: <strong>' + escHtml(s.leave || 0) + '</strong> · Holiday: <strong>' + escHtml(s.holiday != null ? s.holiday : 0) + '</strong> · Absent: <strong>' + escHtml(s.absent || 0) + '</strong>';
                            summaryEl.classList.remove('hidden');
                        }
                        var rows = Array.isArray(data.rows) ? data.rows : [];
                        if (listEl) {
                            if (!rows.length) {
                                listEl.innerHTML = '<div class="p-3 text-xs text-slate-500">No interns found.</div>';
                                listEl.classList.remove('hidden');
                                return;
                            }
                            var html = '<table class="w-full text-xs"><thead class="sticky top-0 bg-slate-50"><tr><th class="text-left p-2 border-b">Intern</th><th class="text-left p-2 border-b">Status</th></tr></thead><tbody>';
                            rows.forEach(function(row) {
                                var st = String(row.status || '').toLowerCase();
                                var badge = st === 'present' ? 'bg-emerald-100 text-emerald-700' : (st === 'leave' ? 'bg-amber-100 text-amber-700' : (st === 'holiday' ? 'bg-sky-100 text-sky-700' : 'bg-slate-100 text-slate-600'));
                                html += '<tr><td class="p-2 border-b">' + escHtml(row.full_name || '') + '</td><td class="p-2 border-b"><span class="inline-flex px-2 py-0.5 rounded-full ' + badge + '">' + escHtml(row.status || 'absent') + '</span></td></tr>';
                            });
                            html += '</tbody></table>';
                            listEl.innerHTML = html;
                            listEl.classList.remove('hidden');
                        }
                    })
                    .catch(function() {
                        btn.disabled = false;
                        if (prevBtn) prevBtn.disabled = false;
                        if (nextBtn) nextBtn.disabled = false;
                        if (loadingEl) loadingEl.classList.add('hidden');
                        if (summaryEl) {
                            summaryEl.textContent = 'Request failed while loading intern attendance.';
                            summaryEl.classList.remove('hidden');
                        }
                    });
            }

            window.shiftDayHeaderModal = function(delta) {
                var d = parseYmdToLocalDate(selectedHeaderYmd);
                if (!d || isNaN(d.getTime())) return;
                d.setDate(d.getDate() + delta);
                selectedHeaderYmd = formatYmdLocal(d);
                var titleEl = document.getElementById('dayHeaderModalTitle');
                if (titleEl) {
                    titleEl.textContent = d.toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
                }
                loadDayHeaderInternAttendance();
            };

            btn.addEventListener('click', loadDayHeaderInternAttendance);
            if (prevBtn) prevBtn.addEventListener('click', function() { window.shiftDayHeaderModal(-1); });
            if (nextBtn) nextBtn.addEventListener('click', function() { window.shiftDayHeaderModal(1); });
        })();
        /** Must match CANCELLATION_CUTOFF_MINS_BEFORE_START in includes/scheduling_buffer_rules.php */
        var CANCEL_CUTOFF_MINS_BEFORE_START = 51;
        var appointmentActionsContext = null;

        function eventStartIso(ev) {
            if (!ev) return '';
            if (ev.startStr) {
                var s = String(ev.startStr);
                return s.indexOf('T') !== -1 ? s.replace('T', ' ').slice(0, 19) : s.slice(0, 19);
            }
            if (ev.start) {
                if (typeof ev.start === 'string') {
                    var t = ev.start;
                    return t.indexOf('T') !== -1 ? t.replace('T', ' ').slice(0, 19) : t.slice(0, 19);
                }
                if (ev.start.toISOString) return ev.start.toISOString().slice(0, 19).replace('T', ' ');
            }
            return '';
        }

        function canCancelAppointmentByTime(startSqlOrIso) {
            if (!startSqlOrIso) return false;
            var d = new Date(String(startSqlOrIso).replace(' ', 'T'));
            if (isNaN(d.getTime())) return false;
            var deadline = new Date(d.getTime() - CANCEL_CUTOFF_MINS_BEFORE_START * 60000);
            return new Date() <= deadline;
        }

        function closeAppointmentActionsModal() {
            var m = document.getElementById('appointmentActionsModal');
            if (m) m.classList.add('hidden');
            appointmentActionsContext = null;
        }

        function openAppointmentActionsModal(ev) {
            var ep = ev.extendedProps || {};
            var regId = ep.registrationId;
            var appId = ep.appointmentId;
            var startStr = eventStartIso(ev);
            appointmentActionsContext = {
                appointmentId: appId,
                registrationId: regId,
                startStr: startStr,
                title: ev.title || '',
                serviceType: ep.serviceType || '',
                status: ep.status || '',
                type: ep.type || '',
                patientName: ep.patientName || '',
                specialistName: ep.specialistName || ep.counsellorName || ''
            };
            var titleEl = document.getElementById('appointmentActionsTitle');
            var metaEl = document.getElementById('appointmentActionsMeta');
            var expiredEl = document.getElementById('appointmentActionsTimeExpired');
            var btnCancel = document.getElementById('appointmentActionsDoCancel');
            if (titleEl) titleEl.textContent = ep.patientName ? (ep.patientName + ' — ' + (ep.serviceType || 'Session')) : (ev.title || 'Appointment');
            if (metaEl) metaEl.textContent = formatEventTime(ev) + (ep.specialistName ? ' · ' + ep.specialistName : '');
            var canTime = canCancelAppointmentByTime(startStr);
            if (expiredEl) {
                if (!canTime) {
                    expiredEl.classList.remove('hidden');
                    expiredEl.textContent = 'Cancellation deadline has passed for this session (must cancel on or before ' + CANCEL_CUTOFF_MINS_BEFORE_START + ' minutes before start).';
                } else {
                    expiredEl.classList.add('hidden');
                    expiredEl.textContent = '';
                }
            }
            if (btnCancel) {
                btnCancel.disabled = !canCancelAppointment || !canTime;
                btnCancel.title = !canCancelAppointment ? 'Your role cannot cancel appointments' : (!canTime ? 'Past cancellation deadline' : '');
            }
            var modal = document.getElementById('appointmentActionsModal');
            if (modal) modal.classList.remove('hidden');
        }
        window.closeAppointmentActionsModal = closeAppointmentActionsModal;

        function buildEventsUrl(info) {
            var params = new URLSearchParams();
            params.set('view', currentView);
            var sid = (document.getElementById('filterStaff') || {}).value || '';
            var did = (document.getElementById('filterDepartment') || {}).value || '';
            var rid = (document.getElementById('filterResource') || {}).value || '';
            if (sid) params.set('staff_id', sid);
            if (did) params.set('department_id', did);
            if (rid) params.set('resource_id', rid);
            if (info && info.startStr) params.set('start', info.startStr);
            if (info && info.endStr) params.set('end', info.endStr);
            return 'fetch_calendar_events.php?' + params.toString();
        }

        function buildEventsUrlForRange(startStr, endStr) {
            var params = new URLSearchParams();
            params.set('view', currentView);
            var sid = (document.getElementById('filterStaff') || {}).value || '';
            var did = (document.getElementById('filterDepartment') || {}).value || '';
            var rid = (document.getElementById('filterResource') || {}).value || '';
            if (sid) params.set('staff_id', sid);
            if (did) params.set('department_id', did);
            if (rid) params.set('resource_id', rid);
            if (startStr) params.set('start', startStr);
            if (endStr) params.set('end', endStr);
            return 'fetch_calendar_events.php?' + params.toString();
        }

        function normalizeSchedulerEvents(events) {
            if (!Array.isArray(events)) return [];
            var seen = Object.create(null);
            return events.filter(function(ev) {
                if (!ev) return false;
                var ep = ev.extendedProps || {};
                var type = String(ep.type || '').toLowerCase();
                var start = String(ev.start || '').replace(' ', 'T');
                var end = String(ev.end || '').replace(' ', 'T');
                var key = '';

                if (type === 'appointment' || type === 'allotted' || type === 'counselling' || type === 'appointment_request') {
                    key = [
                        type,
                        ep.registrationId || '',
                        ep.staffId || '',
                        start.slice(0, 16),
                        end.slice(0, 16)
                    ].join('|');
                } else {
                    key = String(ev.id || '') || [
                        type,
                        String(ev.title || '').trim().toLowerCase(),
                        start.slice(0, 16),
                        end.slice(0, 16)
                    ].join('|');
                }

                if (seen[key]) return false;
                seen[key] = true;
                return true;
            });
        }

        var PIXELS_PER_MINUTE = 1.4;
        var GRID_START_HOUR = 8;
        var GRID_END_HOUR = 21;
        var GRID_TOTAL_MINUTES = (GRID_END_HOUR - GRID_START_HOUR) * 60;
        var currentWeekStart = null;
        var modalGroup = [];

        function getCustomWeekGridBounds(events) {
            var defaultStartMins = GRID_START_HOUR * 60;
            var defaultEndMins = GRID_END_HOUR * 60;
            var earliest = null;
            var latest = null;
            (events || []).forEach(function(ev) {
                var s = ev && ev.start ? (typeof ev.start === 'string' ? new Date(ev.start) : ev.start) : null;
                var e = ev && ev.end ? (typeof ev.end === 'string' ? new Date(ev.end) : ev.end) : null;
                if (!s || !e || isNaN(s.getTime()) || isNaN(e.getTime())) return;
                var sm = s.getHours() * 60 + s.getMinutes();
                var em = e.getHours() * 60 + e.getMinutes();
                if (earliest === null || sm < earliest) earliest = sm;
                if (latest === null || em > latest) latest = em;
            });
            if (earliest === null || latest === null) {
                return { startMins: defaultStartMins, endMins: defaultEndMins };
            }
            var startMins = Math.floor((Math.max(0, earliest - 30)) / 60) * 60;
            var endMins = Math.ceil((Math.min(24 * 60, latest + 30)) / 60) * 60;
            startMins = Math.max(6 * 60, startMins);
            endMins = Math.min(23 * 60, endMins);
            if ((endMins - startMins) < (4 * 60)) {
                endMins = Math.min(23 * 60, startMins + (4 * 60));
            }
            return { startMins: startMins, endMins: endMins };
        }

        function processOverlappingEvents(dayEvents, gridStartMins, ppm) {
            if (!dayEvents || dayEvents.length === 0) return [];
            var clusters = [];
            dayEvents.forEach(function(ev) {
                var startM = ev.startMins;
                var endM = ev.endMins;
                var placed = false;
                for (var c = 0; c < clusters.length; c++) {
                    if (endM > clusters[c].startMins && startM < clusters[c].endMins) {
                        clusters[c].events.push(ev);
                        clusters[c].startMins = Math.min(clusters[c].startMins, startM);
                        clusters[c].endMins = Math.max(clusters[c].endMins, endM);
                        placed = true;
                        break;
                    }
                }
                if (!placed) clusters.push({ events: [ev], startMins: startM, endMins: endM });
            });
            var result = [];
            var MAX_COLUMNS = 3;
            clusters.forEach(function(cluster) {
                var n = cluster.events.length;
                var totalCols = n <= MAX_COLUMNS ? n : MAX_COLUMNS;
                var w = 100 / totalCols;
                var clusterTop = (cluster.startMins - gridStartMins) * ppm;
                var clusterH = (cluster.endMins - cluster.startMins) * ppm;
                if (n <= MAX_COLUMNS) {
                    cluster.events.forEach(function(ev, idx) {
                        result.push({
                            event: ev,
                            leftPct: idx * w,
                            widthPct: w,
                            topPx: (ev.startMins - gridStartMins) * ppm,
                            heightPx: (ev.endMins - ev.startMins) * ppm,
                            isMoreBlock: false
                        });
                    });
                } else {
                    cluster.events.slice(0, 2).forEach(function(ev, idx) {
                        result.push({
                            event: ev,
                            leftPct: idx * w,
                            widthPct: w,
                            topPx: (ev.startMins - gridStartMins) * ppm,
                            heightPx: (ev.endMins - ev.startMins) * ppm,
                            isMoreBlock: false
                        });
                    });
                    result.push({
                        isMoreBlock: true,
                        events: cluster.events,
                        leftPct: 2 * w,
                        widthPct: w,
                        topPx: clusterTop,
                        heightPx: clusterH
                    });
                }
            });
            return result;
        }

        function getEventTypeClass(ev) {
            var type = (ev.extendedProps && ev.extendedProps.type) ? ev.extendedProps.type : '';
            var status = (ev.extendedProps && ev.extendedProps.status) ? String(ev.extendedProps.status) : '';
            if (status === 'No-Show') return 'type-noshow';
            if (type === 'counselling') return (ev.extendedProps && ev.extendedProps.completed) ? 'type-completed' : 'type-counselling';
            if (type === 'allotted' || type === 'appointment_request') return 'type-allotted';
            if (type === 'appointment') return (status === 'Completed') ? 'type-completed' : 'type-appointment';
            return 'type-appointment';
        }

        function getEventColorHex(ev) {
            var c = getEventTypeClass(ev);
            if (c === 'type-allotted') return '#059669';
            if (c === 'type-counselling') return '#7c3aed';
            if (c === 'type-completed' || c === 'type-noshow') return c === 'type-noshow' ? '#dc2626' : '#4b5563';
            return '#2563eb';
        }

        function formatEventTime(ev) {
            if (!ev.start || !ev.end) return '';
            var s = ev.start, e = ev.end;
            if (typeof s === 'string') s = new Date(s);
            if (typeof e === 'string') e = new Date(e);
            var sh = s.getHours(), sm = s.getMinutes(), eh = e.getHours(), em = e.getMinutes();
            var am = function(h) { return h < 12 ? ' AM' : ' PM'; };
            return (sh % 12 || 12) + ':' + (sm < 10 ? '0' : '') + sm + am(sh) + ' - ' + (eh % 12 || 12) + ':' + (em < 10 ? '0' : '') + em + am(eh);
        }

        function formatClockLabel(dt) {
            if (!dt || isNaN(dt.getTime())) return '';
            var h = dt.getHours();
            var m = dt.getMinutes();
            return (h % 12 || 12) + ':' + (m < 10 ? '0' : '') + m + (h < 12 ? ' AM' : ' PM');
        }

        function getSchedulerEventDisplayTitle(ev) {
            var ep = (ev && ev.extendedProps) ? ev.extendedProps : {};
            var type = String(ep.type || '').toLowerCase();
            var patient = String(ep.patientName || '').trim();
            var specialist = String(ep.specialistName || ep.counsellorName || '').trim();
            if ((type === 'appointment' || type === 'allotted' || type === 'counselling') && patient) {
                return specialist ? (patient + ' - ' + specialist) : patient;
            }
            return (ev && ev.title) ? ev.title : 'Event';
        }

        function openMoreModal(events) {
            modalGroup = events || [];
            var body = document.getElementById('moreModalBody');
            if (!body) return;
            var modal = document.getElementById('moreModal');
            if (!modal) return;
            body.innerHTML = '';
            modalGroup.forEach(function(ev) {
                var div = document.createElement('div');
                div.className = 'modal-event-item';
                var dot = document.createElement('span');
                dot.className = 'modal-event-dot';
                dot.style.background = getEventColorHex(ev);
                var title = document.createElement('span');
                title.textContent = getSchedulerEventDisplayTitle(ev) + ' — ' + formatEventTime(ev);
                title.style.flex = '1';
                div.appendChild(dot);
                div.appendChild(title);
                div.style.cursor = 'pointer';
                div.onclick = function() {
                    closeMoreModal();
                    var ep = ev.extendedProps || {};
                    var startStr = ev.startStr || (ev.start && ev.start.toISOString ? ev.start.toISOString() : '');
                    if (typeof startStr === 'string' && startStr.indexOf('T') !== -1) startStr = startStr.replace('T', ' ').slice(0, 19);
                    var st = String(ep.status || '').toLowerCase();
                    if (ep.type === 'appointment' && ep.appointmentId && st === 'scheduled') {
                        openAppointmentActionsModal(ev);
                        return;
                    }
                    if (ep.registrationId) openEmrModal(ep.registrationId, startStr, ep.serviceType || '', ep.status || '', ep.type || '', { patientName: ep.patientName, specialistName: ep.specialistName || ep.counsellorName });
                };
                body.appendChild(div);
            });
            modal.classList.remove('hidden');
            modal.style.display = 'flex';
        }

        function closeMoreModal() {
            modalGroup = [];
            var modal = document.getElementById('moreModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.style.display = 'none';
        }

        function renderCustomWeekGrid(events) {
            var gutter = document.getElementById('customWeekTimeGutter');
            var dayCols = document.getElementById('customWeekDayCols');
            if (!gutter || !dayCols) return;
            gutter.innerHTML = '';
            gutter.style.display = 'none';

            var weekStart = new Date(currentWeekStart);
            weekStart.setHours(0, 0, 0, 0);
            dayCols.innerHTML = '';
            var today = new Date();
            today.setHours(0, 0, 0, 0);

            for (var d = 0; d < 7; d++) {
                var dayDate = new Date(weekStart);
                dayDate.setDate(weekStart.getDate() + d);
                var dayStr = dayDate.toISOString().slice(0, 10);
                var col = document.createElement('div');
                col.className = 'custom-week-day-col';
                col.style.minHeight = 'auto';
                col.style.display = 'flex';
                col.style.flexDirection = 'column';
                col.style.gap = '4px';
                col.style.padding = '4px';
                if (dayDate.getTime() === today.getTime()) col.classList.add('today');
                var dayEvents = (events || []).filter(function(ev) {
                    var s = ev.start;
                    if (typeof s === 'string') s = s.slice(0, 10);
                    else if (s && s.toISOString) s = s.toISOString().slice(0, 10);
                    return s === dayStr;
                }).map(function(ev) {
                    var start = ev.start ? (typeof ev.start === 'string' ? new Date(ev.start) : ev.start) : null;
                    var end = ev.end ? (typeof ev.end === 'string' ? new Date(ev.end) : ev.end) : null;
                    if (!start || !end) return null;
                    return {
                        startMins: start.getHours() * 60 + start.getMinutes(),
                        start: start,
                        end: end,
                        title: ev.title,
                        extendedProps: ev.extendedProps || {},
                        startStr: ev.startStr || (start.toISOString && start.toISOString())
                    };
                }).filter(Boolean);
                dayEvents.sort(function(a, b) { return a.startMins - b.startMins; });
                dayEvents.forEach(function(evRow) {
                    var card = document.createElement('div');
                    card.className = 'custom-week-event ' + getEventTypeClass(evRow);
                    card.style.position = 'relative';
                    card.style.left = '0';
                    card.style.top = '0';
                    card.style.width = '100%';
                    card.style.height = 'auto';
                    card.style.minHeight = '20px';
                    card.style.padding = '3px 6px';
                    var eventLabel = getSchedulerEventDisplayTitle(evRow).replace(/</g, '&lt;');
                    var timeLabel = formatEventTime(evRow).replace(/</g, '&lt;');
                    card.innerHTML = '<span class="event-title truncate block"><span class="font-bold">' + timeLabel + '</span> - ' + eventLabel + '</span>';
                    var regId = (evRow.extendedProps && evRow.extendedProps.registrationId) || 0;
                    var startStr = evRow.startStr || (evRow.start && evRow.start.toISOString ? evRow.start.toISOString() : '');
                    var serviceType = (evRow.extendedProps && evRow.extendedProps.serviceType) || '';
                    var status = (evRow.extendedProps && evRow.extendedProps.status) || '';
                    var evType = (evRow.extendedProps && evRow.extendedProps.type) || '';
                    var pName = (evRow.extendedProps && evRow.extendedProps.patientName) || '';
                    var sName = (evRow.extendedProps && (evRow.extendedProps.specialistName || evRow.extendedProps.counsellorName)) || '';
                    card.onclick = function(e) {
                        e.stopPropagation();
                        var ep2 = evRow.extendedProps || {};
                        var st2 = String(status || '').toLowerCase();
                        if (evType === 'appointment' && ep2.appointmentId && st2 === 'scheduled') {
                            openAppointmentActionsModal(evRow);
                            return;
                        }
                        if (regId) openEmrModal(regId, startStr, serviceType, status, evType, { patientName: pName, specialistName: sName });
                    };
                    col.appendChild(card);
                });
                dayCols.appendChild(col);
            }
        }

        function getWeekRange(d) {
            var start = new Date(d);
            var day = start.getDay();
            start.setDate(start.getDate() - day);
            start.setHours(0, 0, 0, 0);
            var end = new Date(start);
            end.setDate(end.getDate() + 7);
            return { start: start, end: end };
        }

        function isCustomWeekVisible() {
            var wrap = document.getElementById('customWeekWrap');
            return !!(wrap && !wrap.classList.contains('hidden'));
        }

        function updateCustomWeekTitle() {
            if (!currentWeekStart) return;
            var range = getWeekRange(currentWeekStart);
            var titleEl = document.getElementById('customWeekTitle');
            if (!titleEl) return;
            var startLabel = range.start.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
            var endDate = new Date(range.end);
            endDate.setDate(endDate.getDate() - 1);
            var endLabel = endDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            titleEl.textContent = startLabel + ' – ' + endLabel;
        }

        function refreshSchedulerView() {
            if (calendar) {
                calendar.refetchEvents();
            }
        }

        function fetchAndRenderCustomWeek() {
            if (!currentWeekStart) return;
            var range = getWeekRange(currentWeekStart);
            var startStr = range.start.toISOString().slice(0, 10);
            var endStr = range.end.toISOString().slice(0, 10);
            var url = buildEventsUrlForRange(startStr, endStr) + '&_=' + Date.now();
            fetch(url)
                .then(function(r) { if (!r.ok) throw new Error('Fetch failed'); return r.text(); })
                .then(function(text) {
                    var data;
                    try { data = JSON.parse(text); } catch (e) { data = []; }
                    var list = normalizeSchedulerEvents(Array.isArray(data) ? data : (data && Array.isArray(data.events) ? data.events : []));
                    renderCustomWeekGrid(list);
                })
                .catch(function() { renderCustomWeekGrid([]); });
        }

        function showCustomWeekView() {
            var wrap = document.getElementById('customWeekWrap');
            var cal = document.getElementById('calendar');
            if (!wrap) return; // Custom-week markup isn't present in this template build.
            if (wrap) wrap.classList.remove('hidden');
            if (cal) cal.style.display = 'none';
            if (calendar) currentWeekStart = new Date(calendar.getDate());
            updateCustomWeekTitle();
            // Only attempt rendering if the required containers exist.
            if (document.getElementById('customWeekTimeGutter') && document.getElementById('customWeekDayCols')) {
                fetchAndRenderCustomWeek();
            }
        }

        function hideCustomWeekView() {
            var wrap = document.getElementById('customWeekWrap');
            var cal = document.getElementById('calendar');
            if (!wrap) return;
            if (wrap) wrap.classList.add('hidden');
            if (cal) cal.style.display = '';
            if (calendar) {
                requestAnimationFrame(function() { calendar.updateSize(); });
            }
        }

        function loadOptions() {
            fetch('get_scheduler_options.php')
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.ok) {
                        options = data;
                        var fd = document.getElementById('filterDepartment');
                        fd.innerHTML = '<option value="">All Departments</option>';
                        data.departments.forEach(function(d) {
                            var o = document.createElement('option');
                            o.value = d.id;
                            o.textContent = d.name;
                            fd.appendChild(o);
                        });
                        var fr = document.getElementById('filterResource');
                        fr.innerHTML = '<option value="">All Facilities</option>';
                        (data.resources || []).forEach(function(r) {
                            var o = document.createElement('option');
                            o.value = r.id;
                            o.textContent = r.display_label;
                            fr.appendChild(o);
                        });
                        var bd = document.getElementById('bookingDepartment');
                        bd.innerHTML = '<option value="">— Select —</option>';
                        data.departments.forEach(function(d) {
                            var o = document.createElement('option');
                            o.value = d.id;
                            o.textContent = d.name;
                            bd.appendChild(o);
                        });
                        var br = document.getElementById('bookingResource');
                        br.innerHTML = '<option value="0">None</option>';
                        (data.resources || []).forEach(function(r) {
                            var o = document.createElement('option');
                            o.value = r.id;
                            o.textContent = r.display_label;
                            br.appendChild(o);
                        });
                        var ba = document.getElementById('bookingAthlete');
                        ba.innerHTML = '<option value="">— Search / Select —</option>';
                        (data.athletes || []).forEach(function(a) {
                            var o = document.createElement('option');
                            o.value = a.id;
                            o.textContent = (a.full_name || '') + (a.email ? ' (' + a.email + ')' : '');
                            ba.appendChild(o);
                        });
                        updateStaffFilters();
                        syncBookingHiddenServiceDuration();
                        renderBookingTimeSlotGrid();
                    }
                });
        }

        function inferServiceFromDepartmentName(name) {
            var n = (name || '').toLowerCase();
            if (n.indexOf('strength') !== -1 || n.indexOf('conditioning') !== -1 || n === 's and c' || n.indexOf('s&c') !== -1 || n.indexOf('s & c') !== -1) {
                return { service: 'snc_session', duration: 60 };
            }
            if (n.indexOf('psych') !== -1) {
                return { service: 'psychology_session', duration: 45 };
            }
            if (n.indexOf('biomech') !== -1 || n.indexOf('bio mech') !== -1) {
                return { service: 'biomechanics_assessment', duration: 60 };
            }
            if (n.indexOf('physio') !== -1) {
                return { service: 'physiotherapy', duration: 30 };
            }
            return { service: 'physiotherapy', duration: 30 };
        }

        function syncBookingHiddenServiceDuration() {
            var svcEl = document.getElementById('bookingServiceType');
            var durEl = document.getElementById('bookingDuration');
            var hintEl = document.getElementById('bookingDurationHint');
            if (!svcEl || !durEl) return;
            var did = (document.getElementById('bookingDepartment') || {}).value || '';
            var name = '';
            (options.departments || []).forEach(function(d) {
                if (String(d.id) === String(did)) name = d.name || '';
            });
            if (!did) {
                svcEl.value = 'physiotherapy';
                durEl.value = '30';
                if (hintEl) hintEl.textContent = 'Sessions from 9:00. Same day: e.g. 9:00 AM slot only if you book on or before 8:19 AM (41 min before). Select a department for session length and buffer (Physio 5 min gap, others 10 min).';
                return;
            }
            var inf = inferServiceFromDepartmentName(name);
            svcEl.value = inf.service;
            durEl.value = String(inf.duration);
            if (hintEl) {
                var label = name || 'This department';
                var nm = (name || '').toLowerCase();
                var gapBuf = nm.indexOf('physio') !== -1 ? 5 : 10;
                hintEl.textContent = label + ': session length ' + inf.duration + ' min — offered slots use ' + gapBuf + '-minute spacing (X−1−' + gapBuf + ') for the booking buffer.';
            }
        }

        function updateStaffFilters() {
            var did = document.getElementById('filterDepartment').value;
            var list = options.dept_staff[did] || options.specialists || [];
            var fs = document.getElementById('filterStaff');
            fs.innerHTML = '<option value="">All Specialists</option>';
            list.forEach(function(s) {
                var o = document.createElement('option');
                o.value = s.staff_id;
                o.textContent = s.full_name;
                fs.appendChild(o);
            });
        }

        document.getElementById('filterDepartment').addEventListener('change', function() {
            updateStaffFilters();
            refreshSchedulerView();
        });
        document.getElementById('filterStaff').addEventListener('change', function() {
            refreshSchedulerView();
        });
        document.getElementById('filterResource').addEventListener('change', function() {
            refreshSchedulerView();
        });

        var latestSnapshot = null;

        /** Default gap between consecutive offered slots (minutes) when department not yet chosen */
        var BOOKING_SLOT_GAP_MIN = 10;

        function getBookingSlotGapMinutes() {
            var did = (document.getElementById('bookingDepartment') || {}).value || '';
            var name = '';
            (options.departments || []).forEach(function(d) {
                if (String(d.id) === String(did)) name = (d.name || '').toLowerCase();
            });
            if (name.indexOf('physio') !== -1) return 5;
            return 10;
        }
        /** First bookable session start (local) */
        var BOOKING_DAY_START_H = 9;
        var BOOKING_DAY_END_H = 21;
        /** 9:00 AM slot → book on or before 8:19 AM or slot is blocked (41 min before that slot’s start). */
        var BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START = 41;

        function isDeadlineOverrideOn() {
            var el = document.getElementById('bookingUnlockDeadline');
            return !!(el && el.checked);
        }

        /** Latest moment you may book this slot (same calendar day only); before session start. */
        function sameDayBookingDeadline(slotStart) {
            return new Date(slotStart.getTime() - BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START * 60000);
        }

        function fmtHM(d) {
            var h = d.getHours(), m = d.getMinutes();
            return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
        }

        function buildSlotList(dateStr, durationMins, gapMin) {
            var slots = [];
            if (!dateStr || !/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return slots;
            var gap = (typeof gapMin === 'number' && gapMin > 0) ? gapMin : BOOKING_SLOT_GAP_MIN;
            var parts = dateStr.split('-');
            var y = parseInt(parts[0], 10), mo = parseInt(parts[1], 10) - 1, da = parseInt(parts[2], 10);
            var cur = new Date(y, mo, da, BOOKING_DAY_START_H, 0, 0, 0);
            var dayEnd = new Date(y, mo, da, BOOKING_DAY_END_H, 0, 0, 0);
            var dm = durationMins || 30;
            while (true) {
                var end = new Date(cur.getTime() + dm * 60000);
                if (end > dayEnd) break;
                slots.push({
                    start: new Date(cur),
                    end: end,
                    startStr: fmtHM(cur),
                    endStr: fmtHM(end)
                });
                cur = new Date(end.getTime() + gap * 60000);
            }
            return slots;
        }

        function pickNearestSlot(slots, preferredHM) {
            if (!slots.length) return null;
            if (!preferredHM) return slots[0];
            var exact = slots.filter(function(s) { return s.startStr === preferredHM; });
            if (exact.length) return exact[0];
            var pm = parseInt(preferredHM.slice(0, 2), 10) * 60 + parseInt(preferredHM.slice(3, 5), 10);
            var best = slots[0], bestDiff = Infinity;
            slots.forEach(function(s) {
                var sm = parseInt(s.startStr.slice(0, 2), 10) * 60 + parseInt(s.startStr.slice(3, 5), 10);
                var d = Math.abs(sm - pm);
                if (d < bestDiff) { bestDiff = d; best = s; }
            });
            return best;
        }

        function pad2(n) { return (n < 10 ? '0' : '') + n; }
        function todayLocalYmd() {
            var now = new Date();
            return now.getFullYear() + '-' + pad2(now.getMonth() + 1) + '-' + pad2(now.getDate());
        }

        /** Same calendar day: booking allowed only if now is on or before (slot start − 41 min), unless Front desk override is on. */
        function isSlotBookableSameDay(dateStr, slotStart) {
            if (isDeadlineOverrideOn()) return true;
            if (!dateStr || !slotStart || isNaN(slotStart.getTime())) return true;
            if (dateStr !== todayLocalYmd()) return true;
            var deadline = sameDayBookingDeadline(slotStart);
            return new Date() <= deadline;
        }

        function filterBookableSlots(dateStr, slots) {
            return slots.filter(function(s) { return isSlotBookableSameDay(dateStr, s.start); });
        }

        function renderBookingTimeSlotGrid() {
            var grid = document.getElementById('bookingTimeSlotGrid');
            var dateIn = document.getElementById('bookingDate');
            var timeHidden = document.getElementById('bookingTime');
            var hiddenStart = document.getElementById('bookingStartTime');
            if (!grid || !dateIn || !timeHidden) return;
            var previousStart = timeHidden.value;
            grid.innerHTML = '';
            if (!dateIn.value) {
                grid.innerHTML = '<p class="text-xs text-slate-500 col-span-3 py-2">Select a date to see time slots.</p>';
                return;
            }
            syncBookingHiddenServiceDuration();
            var dur = parseInt(document.getElementById('bookingDuration').value, 10) || 30;
            var slots = buildSlotList(dateIn.value, dur, getBookingSlotGapMinutes());
            if (slots.length === 0) {
                grid.innerHTML = '<p class="text-xs text-amber-700 col-span-3 py-2">No slots fit before ' + BOOKING_DAY_END_H + ':00 for this session length.</p>';
                return;
            }
            var bookable = filterBookableSlots(dateIn.value, slots);
            var isToday = (dateIn.value === todayLocalYmd());
            if (isToday && bookable.length < slots.length && !isDeadlineOverrideOn()) {
                var hint = document.createElement('p');
                hint.className = 'text-[11px] text-slate-500 col-span-3 mb-2';
                hint.textContent = bookable.length === 0
                    ? ('All times shown are past the same-day cutoff (e.g. 9:00 AM slot requires booking on or before 8:19 AM).')
                    : ('Greyed slots: same-day booking closed (e.g. 9:00 AM → by 8:19 AM).');
                grid.appendChild(hint);
            }
            if (isToday && isDeadlineOverrideOn()) {
                var ov = document.createElement('p');
                ov.className = 'text-[11px] text-amber-800 col-span-3 mb-2 font-medium';
                ov.textContent = 'Deadline override is on — all slots are selectable for Front desk.';
                grid.appendChild(ov);
            }
            if (bookable.length === 0 && !isDeadlineOverrideOn()) {
                slots.forEach(function(s) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.disabled = true;
                    btn.className = 'booking-slot-btn booking-slot-closed';
                    btn.setAttribute('data-start', s.startStr);
                    btn.textContent = s.startStr + ' – ' + s.endStr;
                    var dl = sameDayBookingDeadline(s.start);
                    btn.title = 'Same-day booking closed (must book on or before ' + fmtHM(dl) + ').';
                    grid.appendChild(btn);
                });
                timeHidden.value = '';
                if (hiddenStart) hiddenStart.value = '';
                return;
            }
            var chosen = pickNearestSlot(bookable, previousStart);
            slots.forEach(function(s) {
                var ok = isSlotBookableSameDay(dateIn.value, s.start);
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'booking-slot-btn' + (ok ? '' : ' booking-slot-closed');
                btn.setAttribute('data-start', s.startStr);
                btn.textContent = s.startStr + ' – ' + s.endStr;
                if (!ok) {
                    btn.disabled = true;
                    var dl = sameDayBookingDeadline(s.start);
                    btn.title = 'Same-day booking closed (must book on or before ' + fmtHM(dl) + ').';
                }
                btn.addEventListener('click', function(ev) {
                    ev.preventDefault();
                    if (btn.disabled) return;
                    grid.querySelectorAll('.booking-slot-btn').forEach(function(b) { b.classList.remove('selected'); });
                    btn.classList.add('selected');
                    timeHidden.value = s.startStr;
                    syncStartTimeFromDateTimePickers();
                    loadSlotSnapshot();
                });
                grid.appendChild(btn);
            });
            timeHidden.value = chosen.startStr;
            grid.querySelectorAll('.booking-slot-btn').forEach(function(b) {
                if (!b.disabled && b.getAttribute('data-start') === chosen.startStr) b.classList.add('selected');
            });
            syncStartTimeFromDateTimePickers();
        }

        function updateBookingSlotLabelFromDate(dt) {
            var slotLabel = document.getElementById('bookingSlotLabel');
            if (!slotLabel || isNaN(dt.getTime())) return;
            var pretty = dt.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }) +
                ' ' + dt.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
            slotLabel.textContent = 'Selected slot: ' + pretty;
        }

        function setBookingStartInputs(startSql) {
            var dt = new Date(String(startSql).replace(' ', 'T'));
            if (isNaN(dt.getTime())) dt = new Date();
            var y = dt.getFullYear();
            var m = String(dt.getMonth() + 1).padStart(2, '0');
            var d = String(dt.getDate()).padStart(2, '0');
            var hh = String(dt.getHours()).padStart(2, '0');
            var mm = String(dt.getMinutes()).padStart(2, '0');
            document.getElementById('bookingStartTime').value = y + '-' + m + '-' + d + ' ' + hh + ':' + mm + ':00';
            var dateIn = document.getElementById('bookingDate');
            var timeIn = document.getElementById('bookingTime');
            if (dateIn) dateIn.value = y + '-' + m + '-' + d;
            if (timeIn) timeIn.value = hh + ':' + mm;
            updateBookingSlotLabelFromDate(dt);
            renderBookingTimeSlotGrid();
        }

        /** Push date + time inputs into hidden start_time and header label */
        function syncStartTimeFromDateTimePickers() {
            var dateIn = document.getElementById('bookingDate');
            var timeIn = document.getElementById('bookingTime');
            var hidden = document.getElementById('bookingStartTime');
            if (!dateIn || !timeIn || !hidden) return;
            if (!dateIn.value || !timeIn.value) return;
            var t = String(timeIn.value).slice(0, 5);
            var startSql = dateIn.value + ' ' + t + ':00';
            hidden.value = startSql;
            var dt = new Date(startSql.replace(' ', 'T'));
            updateBookingSlotLabelFromDate(dt);
        }

        function renderBookingStaffOptions() {
            var did = document.getElementById('bookingDepartment').value;
            var sel = document.getElementById('bookingStaff');
            sel.innerHTML = '<option value="">— Select —</option>';
            var base = options.dept_staff[did] || [];
            var snapById = {};
            if (latestSnapshot && Array.isArray(latestSnapshot.specialists)) {
                latestSnapshot.specialists.forEach(function(s) { snapById[String(s.staff_id)] = s; });
            }
            base.forEach(function(s) {
                var o = document.createElement('option');
                var sid = String(s.staff_id);
                o.value = sid;
                var snap = snapById[sid];
                if (snap && snap.is_busy) {
                    o.disabled = true;
                    o.textContent = s.full_name + ' — ' + (snap.busy_reason || 'Busy');
                } else {
                    o.textContent = s.full_name;
                }
                sel.appendChild(o);
            });
        }

        function renderSlotSnapshotUI(data) {
            latestSnapshot = data || null;
            var timeEl = document.getElementById('bookingSnapshotTime');
            var eventsEl = document.getElementById('bookingSnapshotEvents');
            var availEl = document.getElementById('bookingSnapshotAvailable');
            var athEl = document.getElementById('bookingSnapshotAthlete');
            if (!timeEl || !eventsEl || !availEl) return;
            if (!data || !data.ok) {
                timeEl.textContent = 'Unable to load slot snapshot. Ensure get_slot_snapshot.php and includes/scheduling_buffer_rules.php are deployed.';
                eventsEl.innerHTML = '';
                availEl.textContent = '';
                if (athEl) { athEl.textContent = ''; athEl.classList.add('hidden'); }
                renderBookingStaffOptions();
                return;
            }
            timeEl.textContent = 'Slot: ' + data.slot_start + ' → ' + data.slot_end + (data.duration_mins ? ' (' + data.duration_mins + ' min)' : '');
            eventsEl.innerHTML = '';
            var list = Array.isArray(data.ongoing_events) ? data.ongoing_events : [];
            if (list.length === 0) {
                eventsEl.innerHTML = '<div class="text-emerald-700">No ongoing sessions/counselling in this slot.</div>';
            } else {
                list.forEach(function(ev) {
                    var row = document.createElement('div');
                    row.className = 'px-2 py-1 rounded border border-slate-200 bg-slate-50';
                    row.textContent = (ev.athlete_name || 'Athlete') + ' — ' + (ev.service_type || ev.type || 'Session') + ' (' + (ev.specialist_name || 'Specialist') + ')';
                    eventsEl.appendChild(row);
                });
            }
            var availableCount = Array.isArray(data.available_specialists) ? data.available_specialists.length : 0;
            var bufSnap = Number(data.booking_buffer_minutes);
            if (isNaN(bufSnap)) bufSnap = 10;
            availEl.textContent = availableCount + ' specialist(s) available for this slot (includes X−1−' + bufSnap + ' buffer).';
            if (athEl) {
                if (data.athlete_slot_status && data.athlete_slot_message) {
                    athEl.classList.remove('hidden');
                    var ok = data.athlete_slot_status === 'Approved';
                    athEl.className = 'mt-2 text-xs ' + (ok ? 'text-emerald-700' : 'text-red-600');
                    athEl.textContent = 'Athlete check (' + data.athlete_slot_status + '): ' + data.athlete_slot_message;
                } else {
                    athEl.textContent = '';
                    athEl.classList.add('hidden');
                }
            }
            renderBookingStaffOptions();
        }

        function loadSlotSnapshot() {
            syncStartTimeFromDateTimePickers();
            syncBookingHiddenServiceDuration();
            var durationVal = parseInt(document.getElementById('bookingDuration').value || '30', 10);
            if (!durationVal || durationVal <= 0) durationVal = 30;
            var startSql = document.getElementById('bookingStartTime').value || '';
            if (!startSql) return;
            var did = document.getElementById('bookingDepartment').value || '';
            var regEl = document.getElementById('bookingAthlete');
            var regId = regEl && regEl.value ? regEl.value : '';
            var svcEl = document.getElementById('bookingServiceType');
            var svc = svcEl && svcEl.value ? svcEl.value : '';
            var params = new URLSearchParams();
            params.set('start_time', startSql);
            params.set('duration_mins', String(durationVal));
            if (did) params.set('department_id', did);
            if (regId) params.set('registration_id', regId);
            if (svc) params.set('service_type', svc);
            fetch('get_slot_snapshot.php?' + params.toString(), { credentials: 'same-origin' })
                .then(function(r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(function(data) { renderSlotSnapshotUI(data); })
                .catch(function() { renderSlotSnapshotUI(null); });
        }

        function openBookingModalForSlot(startSql) {
            var unlock = document.getElementById('bookingUnlockDeadline');
            if (unlock) unlock.checked = false;
            setBookingStartInputs(startSql);
            if (canUseMeetingTabScheduler) {
                var meetingStart = document.querySelector('#directorMeetingForm input[name="meeting_at"]');
                if (meetingStart && startSql) {
                    meetingStart.value = String(startSql).replace(' ', 'T').slice(0, 16);
                }
            }
            if (canUseActivityTabScheduler) {
                var activityStart = document.querySelector('#schedulerActivityForm input[name="start_at"]');
                var activityEnd = document.querySelector('#schedulerActivityForm input[name="end_at"]');
                if (activityStart && startSql) {
                    var st = String(startSql).replace(' ', 'T').slice(0, 16);
                    activityStart.value = st;
                    var end = new Date(st);
                    if (!isNaN(end.getTime())) {
                        end = new Date(end.getTime() + (60 * 60000));
                        activityEnd.value = end.getFullYear() + '-' + String(end.getMonth() + 1).padStart(2, '0') + '-' + String(end.getDate()).padStart(2, '0') + 'T' + String(end.getHours()).padStart(2, '0') + ':' + String(end.getMinutes()).padStart(2, '0');
                    }
                }
            }
            latestSnapshot = null;
            renderBookingStaffOptions();
            setBookingModalTab('appointment');
            document.getElementById('bookingModal').classList.remove('hidden');
            loadSlotSnapshot();
        }

        document.getElementById('btnNewBooking').addEventListener('click', function() {
            var base = calendar ? new Date(calendar.getDate()) : new Date();
            base.setMinutes(Math.floor(base.getMinutes() / 15) * 15, 0, 0);
            openBookingModalForSlot(
                base.getFullYear() + '-' + String(base.getMonth() + 1).padStart(2, '0') + '-' + String(base.getDate()).padStart(2, '0')
                + ' ' + String(base.getHours()).padStart(2, '0') + ':' + String(base.getMinutes()).padStart(2, '0') + ':00'
            );
        });


        document.getElementById('bookingDepartment').addEventListener('change', function() {
            syncBookingHiddenServiceDuration();
            renderBookingTimeSlotGrid();
            renderBookingStaffOptions();
            loadSlotSnapshot();
        });
        var bookingAthleteEl = document.getElementById('bookingAthlete');
        if (bookingAthleteEl) bookingAthleteEl.addEventListener('change', loadSlotSnapshot);
        var bookingDateEl = document.getElementById('bookingDate');
        if (bookingDateEl) bookingDateEl.addEventListener('change', function() {
            renderBookingTimeSlotGrid();
            loadSlotSnapshot();
        });
        var bookingUnlockEl = document.getElementById('bookingUnlockDeadline');
        if (bookingUnlockEl) bookingUnlockEl.addEventListener('change', function() {
            renderBookingTimeSlotGrid();
            loadSlotSnapshot();
        });

        document.getElementById('bookingForm').addEventListener('submit', function(e) {
            e.preventDefault();
            syncStartTimeFromDateTimePickers();
            var bd = document.getElementById('bookingDate');
            var bt = document.getElementById('bookingTime');
            if ((bd && !bd.value) || (bt && !bt.value)) {
                alert('Please select both date and time slot.');
                return;
            }
            var start = document.getElementById('bookingStartTime').value;
            if (!start && calendar) {
                var d = calendar.getDate();
                start = FullCalendar.formatDate(d, { hour: '2-digit', minute: '2-digit', hour12: false });
                var dateStr = FullCalendar.formatDate(d, { year: 'numeric', month: '2-digit', day: '2-digit' });
                start = dateStr + ' ' + start + ':00';
            }
            if (!start) start = new Date().toISOString().slice(0, 19).replace('T', ' ');
            syncBookingHiddenServiceDuration();
            var fd = new FormData(this);
            fd.set('start_time', start);
            fd.set('department_id', document.getElementById('bookingDepartment').value || 0);
            fd.set('service_type', document.getElementById('bookingServiceType').value || 'physiotherapy');
            fd.set('duration_mins', document.getElementById('bookingDuration').value || '30');
            if (!fd.get('resource_id') || fd.get('resource_id') === '') fd.set('resource_id', '0');
            
            // Explicitly ensure override flag is sent if checked
            var unlockCheck = document.getElementById('bookingUnlockDeadline');
            if (unlockCheck && unlockCheck.checked) {
                fd.set('override_same_day_deadline', '1');
            }

            fetch('create_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) {
                    return r.text().then(function(text) {
                        var data = null;
                        try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
                        if (!data) {
                            throw new Error(r.ok ? 'Invalid server response' : ('HTTP ' + r.status + (text ? ': ' + text.slice(0, 200) : '')));
                        }
                        return data;
                    });
                })
                .then(function(data) {
                    if (data.ok) {
                        closeBookingModal();
                        if (calendar) calendar.refetchEvents();
                        if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) fetchAndRenderCustomWeek();
                        alert((data.status || 'Approved') + ': ' + (data.message || 'Appointment created.'));
                    } else {
                        var rej = (data.status || 'Rejected') + ': ' + (data.message || 'Failed to create appointment.');
                        if (data.rule) rej += ' [Rule: ' + data.rule + ']';
                        alert(rej);
                        loadSlotSnapshot();
                    }
                })
                .catch(function(err) {
                    alert('Request failed: ' + (err && err.message ? err.message : 'Network or server error'));
                });
        });

        function closeBookingModal() {
            document.getElementById('bookingModal').classList.add('hidden');
            var unlock = document.getElementById('bookingUnlockDeadline');
            if (unlock) unlock.checked = false;
            setBookingModalTab('appointment');
        }
        function closeEmrModal() {
            document.getElementById('emrModal').classList.add('hidden');
            emrModalAllocationContext = null;
            var b = document.getElementById('emrCancelAllocation');
            if (b) { b.classList.add('hidden'); b.disabled = false; }
            var bExt = document.getElementById('emrItExtendSession');
            if (bExt) { bExt.classList.add('hidden'); bExt.disabled = false; }
        }
        window.closeBookingModal = closeBookingModal;
        window.closeEmrModal = closeEmrModal;

        (function setupAppointmentActionsModal() {
            var mClose = document.getElementById('appointmentActionsClose');
            var mBack = document.getElementById('appointmentActionsBackdrop');
            var mEmr = document.getElementById('appointmentActionsOpenEmr');
            var mCan = document.getElementById('appointmentActionsDoCancel');
            if (mClose) mClose.addEventListener('click', function(e) { e.preventDefault(); closeAppointmentActionsModal(); });
            if (mBack) mBack.addEventListener('click', function() { closeAppointmentActionsModal(); });
            if (mEmr) mEmr.addEventListener('click', function() {
                var ctx = appointmentActionsContext;
                if (!ctx || !ctx.registrationId) return;
                closeAppointmentActionsModal();
                var ss = ctx.startStr || '';
                if (ss.indexOf(' ') !== -1) ss = ss.replace(' ', 'T');
                if (typeof window.openEmrModal === 'function') {
                    window.openEmrModal(ctx.registrationId, ss, ctx.serviceType || '', ctx.status || '', ctx.type || '', { patientName: ctx.patientName, specialistName: ctx.specialistName });
                }
            });
            if (mCan) mCan.addEventListener('click', function() {
                var ctx = appointmentActionsContext;
                if (!ctx || !ctx.appointmentId) return;
                if (!canCancelAppointment) { alert('You do not have permission to cancel appointments.'); return; }
                if (!canCancelAppointmentByTime(ctx.startStr)) { alert('Cancellation deadline has passed.'); return; }
                if (!confirm('Cancel this appointment?')) return;
                var fd = new FormData();
                fd.append('id', String(ctx.appointmentId));
                fetch('cancel_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            closeAppointmentActionsModal();
                            if (calendar) calendar.refetchEvents();
                            if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) fetchAndRenderCustomWeek();
                            alert(data.message || 'Cancelled.');
                        } else {
                            var rej = (data.message || 'Could not cancel') + (data.rule ? ' [' + data.rule + ']' : '');
                            alert(rej);
                        }
                    })
                    .catch(function() { alert('Request failed.'); });
            });
        })();

        document.querySelectorAll('#bookingModal .js-close-booking').forEach(function(el) {
            el.addEventListener('click', function(e) { e.preventDefault(); closeBookingModal(); });
        });

        function setBookingModalTab(tab) {
            if (!canUseMeetingTabScheduler && !canUseActivityTabScheduler) {
                bookingModalTab = 'appointment';
            }
            bookingModalTab = tab === 'meeting' ? 'meeting' : (tab === 'activity' ? 'activity' : 'appointment');
            var appBtn = document.getElementById('bookingTabAppointment');
            var meetBtn = document.getElementById('bookingTabMeeting');
            var actBtn = document.getElementById('bookingTabActivity');
            var appPane = document.getElementById('bookingPaneAppointment');
            var meetPane = document.getElementById('bookingPaneMeeting');
            var actPane = document.getElementById('bookingPaneActivity');
            if (appBtn) {
                appBtn.className = 'rounded-md px-3 py-1.5 ' + (bookingModalTab === 'appointment' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100');
            }
            if (meetBtn) {
                meetBtn.className = 'rounded-md px-3 py-1.5 ' + (bookingModalTab === 'meeting' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100');
            }
            if (actBtn) {
                actBtn.className = 'rounded-md px-3 py-1.5 ' + (bookingModalTab === 'activity' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100');
            }
            if (appPane) appPane.classList.toggle('hidden', bookingModalTab !== 'appointment');
            if (meetPane) meetPane.classList.toggle('hidden', !canUseMeetingTabScheduler || bookingModalTab !== 'meeting');
            if (actPane) actPane.classList.toggle('hidden', !canUseActivityTabScheduler || bookingModalTab !== 'activity');
        }

        if (canUseMeetingTabScheduler || canUseActivityTabScheduler) {
            document.querySelectorAll('[data-booking-tab]').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    setBookingModalTab(btn.getAttribute('data-booking-tab'));
                });
            });
        }
        if (canUseMeetingTabScheduler) {
            var directorMeetingForm = document.getElementById('directorMeetingForm');
            var directorMeetingMsg = document.getElementById('directorMeetingMsg');
            function toggleDirectorMeetingScope() {
                var scopeEl = document.querySelector('#directorMeetingForm input[name="scope"]:checked');
                var scope = scopeEl ? scopeEl.value : 'department';
                var deptWrap = document.getElementById('directorMeetingDeptWrap');
                var userWrap = document.getElementById('directorMeetingUserWrap');
                if (deptWrap) deptWrap.classList.toggle('hidden', scope !== 'department');
                if (userWrap) userWrap.classList.toggle('hidden', scope !== 'user');
            }
            document.querySelectorAll('#directorMeetingForm input[name="scope"]').forEach(function(r) {
                r.addEventListener('change', toggleDirectorMeetingScope);
            });
            toggleDirectorMeetingScope();
            if (directorMeetingForm) {
                directorMeetingForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    var fd = new FormData(directorMeetingForm);
                    var scope = (fd.get('scope') || 'department').toString();
                    var payload = {
                        title: (fd.get('title') || '').toString(),
                        meeting_at: (fd.get('meeting_at') || '').toString(),
                        meeting_end: (fd.get('meeting_end') || '').toString(),
                        location: (fd.get('location') || '').toString(),
                        notes: (fd.get('notes') || '').toString(),
                        scope: scope,
                        department_id: scope === 'department' ? (parseInt(fd.get('department_id'), 10) || 0) : 0,
                        target_user_id: scope === 'user' ? (parseInt(fd.get('target_user_id'), 10) || 0) : 0
                    };
                    fetch('ajax_director_meeting.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        credentials: 'same-origin',
                        body: JSON.stringify(payload)
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (!directorMeetingMsg) return;
                        directorMeetingMsg.classList.remove('hidden');
                        if (data && data.ok) {
                            directorMeetingMsg.className = 'text-sm text-emerald-700';
                            directorMeetingMsg.textContent = data.message || 'Meeting scheduled.';
                            directorMeetingForm.reset();
                            toggleDirectorMeetingScope();
                            if (calendar) calendar.refetchEvents();
                            if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) fetchAndRenderCustomWeek();
                        } else {
                            directorMeetingMsg.className = 'text-sm text-red-600';
                            directorMeetingMsg.textContent = (data && data.message) ? data.message : 'Could not schedule meeting.';
                        }
                    })
                    .catch(function() {
                        if (!directorMeetingMsg) return;
                        directorMeetingMsg.className = 'text-sm text-red-600';
                        directorMeetingMsg.classList.remove('hidden');
                        directorMeetingMsg.textContent = 'Request failed.';
                    });
                });
            }
        }

        if (canUseActivityTabScheduler) {
            var schedulerActivityForm = document.getElementById('schedulerActivityForm');
            var schedulerActivityMsg = document.getElementById('schedulerActivityMsg');
            if (schedulerActivityForm) {
                schedulerActivityForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    var fd = new FormData(schedulerActivityForm);
                    var payload = {
                        title: (fd.get('title') || '').toString(),
                        start_at: (fd.get('start_at') || '').toString(),
                        end_at: (fd.get('end_at') || '').toString(),
                        notes: (fd.get('notes') || '').toString()
                    };
                    fetch('ajax_save_scheduler_activity.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        credentials: 'same-origin',
                        body: JSON.stringify(payload)
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (!schedulerActivityMsg) return;
                        schedulerActivityMsg.classList.remove('hidden');
                        if (data && data.ok) {
                            schedulerActivityMsg.className = 'text-sm text-emerald-700';
                            schedulerActivityMsg.textContent = data.message || 'Activity saved.';
                            schedulerActivityForm.reset();
                            if (calendar) calendar.refetchEvents();
                            if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) fetchAndRenderCustomWeek();
                            closeBookingModal();
                        } else {
                            schedulerActivityMsg.className = 'text-sm text-red-600';
                            schedulerActivityMsg.textContent = (data && data.message) ? data.message : 'Could not save activity.';
                        }
                    })
                    .catch(function() {
                        if (!schedulerActivityMsg) return;
                        schedulerActivityMsg.className = 'text-sm text-red-600';
                        schedulerActivityMsg.classList.remove('hidden');
                        schedulerActivityMsg.textContent = 'Request failed.';
                    });
                });
            }
        }

        function formatAppointmentDate(isoStr) {
            if (!isoStr) return '—';
            var d = new Date(isoStr);
            if (isNaN(d.getTime())) return isoStr;
            return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        }
        function formatAppointmentTime(isoStr) {
            if (!isoStr) return '—';
            var d = new Date(isoStr);
            if (isNaN(d.getTime())) return isoStr;
            var h = d.getHours(), m = d.getMinutes();
            return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
        }
        function buildAppointmentDetailsCards(athlete, startStr, specialistName, status, patientNameFromEvent) {
            var patientName = (patientNameFromEvent && patientNameFromEvent.trim()) ? patientNameFromEvent.trim() : (athlete && athlete.full_name ? athlete.full_name : '—');
            var therapist = (specialistName && specialistName.trim()) ? specialistName.trim() : (athlete && athlete.specialist_name ? athlete.specialist_name : '—');
            var dateStr = formatAppointmentDate(startStr);
            var timeStr = formatAppointmentTime(startStr);
            if (!dateStr || dateStr === '—') dateStr = athlete && athlete.appointment_date ? formatAppointmentDate(athlete.appointment_date) : '—';
            if (!timeStr || timeStr === '—') timeStr = athlete && athlete.appointment_time ? (String(athlete.appointment_time).substring(0, 5)) : '—';
            var statusVal = (status && String(status).trim()) ? String(status).trim() : (athlete && athlete.appointment_status ? athlete.appointment_status : 'Scheduled');
            var patientId = (athlete && athlete.patient_id) ? athlete.patient_id : ('REG-' + (athlete && athlete.id ? athlete.id : ''));
            var statusClass = statusVal.toLowerCase() === 'completed' ? 'bg-emerald-600 text-white' : (statusVal.toLowerCase() === 'no-show' ? 'bg-red-600 text-white' : 'bg-slate-600 text-white');
            var html = '<div class="grid grid-cols-2 gap-3 text-sm">';
            html += '<div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm hover:shadow transition-shadow"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Patient</p><p class="text-slate-800 font-semibold">' + (patientName || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm hover:shadow transition-shadow"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Patient ID</p><p class="text-slate-800 font-semibold">' + (patientId || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm hover:shadow transition-shadow"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Therapist</p><p class="text-slate-800 font-semibold">' + (therapist || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm hover:shadow transition-shadow"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Date</p><p class="text-slate-800 font-semibold">' + (dateStr || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm hover:shadow transition-shadow"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Time</p><p class="text-slate-800 font-semibold">' + (timeStr || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm hover:shadow transition-shadow"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Status</p><p><span class="inline-block px-3 py-1 rounded-full text-xs font-semibold ' + statusClass + '">' + (statusVal || 'Scheduled').replace(/</g, '&lt;') + '</span></p></div>';
            html += '</div>';
            return html;
        }

        window.openEmrModal = function(regId, startStr, serviceType, status, eventType, eventProps) {
            eventProps = eventProps || {};
            var patientNameFromEvent = eventProps.patientName || '';
            var specialistNameFromEvent = eventProps.specialistName || '';
            emrModalAllocationContext = null;
            var btnAlloc = document.getElementById('emrCancelAllocation');
            var btnItExt = document.getElementById('emrItExtendSession');
            var evTypeLower = (eventType || '').toString().toLowerCase();
            var showCancelAlloc = evTypeLower === 'allotted' && canCancelAllocation;
            if (btnAlloc) {
                if (showCancelAlloc) {
                    btnAlloc.classList.remove('hidden');
                    var canT = canCancelAppointmentByTime(startStr);
                    btnAlloc.disabled = !canT;
                    btnAlloc.title = !canT ? ('Cancellation deadline: on or before ' + CANCEL_CUTOFF_MINS_BEFORE_START + ' min before session start') : '';
                    emrModalAllocationContext = {
                        registrationId: regId,
                        startStr: startStr || '',
                        staffId: eventProps.staffId || 0,
                        requestId: eventProps.requestId || 0,
                        appointmentId: eventProps.appointmentId || 0
                    };
                } else {
                    btnAlloc.classList.add('hidden');
                }
            }
            if (btnItExt) {
                var canItExt = <?php echo ($active_role === 'IT Support' || $active_role === 'Super Admin' || $active_role === 'Director' || $active_role === 'Admin') ? 'true' : 'false'; ?>;
                if (canItExt && evTypeLower === 'allotted') {
                    btnItExt.classList.remove('hidden');
                    emrModalAllocationContext = {
                        registrationId: regId,
                        startStr: startStr || '',
                        staffId: eventProps.staffId || 0,
                        requestId: eventProps.requestId || 0,
                        appointmentId: eventProps.appointmentId || 0
                    };
                } else {
                    btnItExt.classList.add('hidden');
                }
            }
            document.getElementById('emrContent').innerHTML = '<p class="text-slate-500">Loading…</p>';
            document.getElementById('emrModal').classList.remove('hidden');
            var notesBtn = document.getElementById('emrOpenNotes');
            var sType = (serviceType || '').toString().toLowerCase();
            var isCounselling = sType.indexOf('counselling') !== -1 || (eventType || '').toString().toLowerCase() === 'counselling';
            if (isCounselling) {
                notesBtn.textContent = 'Open Counselling notes';
                notesBtn.href = 'counselling_notes_view.php?registration_id=' + regId;
            } else {
                notesBtn.textContent = 'Open Medical Record / Notes';
                notesBtn.href = 'view_profile.php?id=' + regId;
            }
            fetch('get_athlete_info.php?registration_id=' + regId)
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    var html = '';
                    if (data.ok && data.athlete) {
                        html = buildAppointmentDetailsCards(data.athlete, startStr, specialistNameFromEvent, status, patientNameFromEvent);
                        if (data.package) {
                            html += '<div class="mt-4 p-3 rounded-xl border border-slate-200 bg-white shadow-sm"><p class="text-slate-500 text-xs font-bold uppercase tracking-wider mb-1">Package</p><p class="text-slate-800 font-semibold">' + (data.package.package_name || '—') + '</p>';
                            if (data.package.physio_total > 0) html += '<p class="text-slate-500 text-xs mt-1">Physio: ' + data.package.physio_remaining + '/' + data.package.physio_total + ' left</p>';
                            if (data.package.snc_total > 0) html += '<p class="text-slate-500 text-xs">S&C: ' + data.package.snc_remaining + '/' + data.package.snc_total + ' left</p>';
                            if (data.package.psych_total > 0) html += '<p class="text-slate-500 text-xs">Psych: ' + data.package.psych_remaining + '/' + data.package.psych_total + ' left</p>';
                            html += '</div>';
                        }
                    } else {
                        html = buildAppointmentDetailsCards(null, startStr, specialistNameFromEvent, status, patientNameFromEvent);
                    }
                    document.getElementById('emrContent').innerHTML = html;
                })
                .catch(function() {
                    document.getElementById('emrContent').innerHTML = buildAppointmentDetailsCards(null, startStr, specialistNameFromEvent, status, patientNameFromEvent) || '<p class="text-red-400">Error loading info.</p>';
                });
        };

        (function setupEmrCancelAllocation() {
            var btn = document.getElementById('emrCancelAllocation');
            if (!btn) return;
            btn.addEventListener('click', function() {
                if (!emrModalAllocationContext || !emrModalAllocationContext.registrationId) return;
                if (!canCancelAllocation) { alert('You do not have permission to cancel this session.'); return; }
                if (!canCancelAppointmentByTime(emrModalAllocationContext.startStr)) {
                    alert('Cancellation deadline has passed (must cancel on or before ' + CANCEL_CUTOFF_MINS_BEFORE_START + ' minutes before session start).');
                    return;
                }
                if (!confirm('Cancel this allotted session? The slot will be freed for the athlete.')) return;
                btn.disabled = true;
                var fd = new FormData();
                fd.append('registration_id', String(emrModalAllocationContext.registrationId));
                if (emrModalAllocationContext.staffId) fd.append('staff_id', String(emrModalAllocationContext.staffId));
                if (emrModalAllocationContext.requestId) fd.append('request_id', String(emrModalAllocationContext.requestId));
                if (emrModalAllocationContext.appointmentId) fd.append('appointment_id', String(emrModalAllocationContext.appointmentId));
                if (emrModalAllocationContext.startStr) {
                    var parts = emrModalAllocationContext.startStr.split('T');
                    if (parts.length === 2) {
                        fd.append('scheduled_date', parts[0]);
                        fd.append('scheduled_time', parts[1].slice(0, 8));
                    }
                }
                fetch('cancel_session_allocation.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        btn.disabled = false;
                        if (data.ok) {
                            closeEmrModal();
                            if (calendar) calendar.refetchEvents();
                            if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) fetchAndRenderCustomWeek();
                            alert(data.message || 'Session cancelled.');
                        } else {
                            alert((data.message || 'Could not cancel') + (data.rule ? ' [' + data.rule + ']' : ''));
                        }
                    })
                    .catch(function() {
                        btn.disabled = false;
                        alert('Request failed.');
                    });
            });
        })();

        (function setupEmrItExtendSession() {
            var btn = document.getElementById('emrItExtendSession');
            if (!btn) return;
            btn.addEventListener('click', function() {
                if (!emrModalAllocationContext || !emrModalAllocationContext.registrationId) return;
                if (!confirm('Force extend this session as IT Support? The athlete will be notified.')) return;
                btn.disabled = true;
                var fd = new FormData();
                fd.append('registration_id', String(emrModalAllocationContext.registrationId));
                fetch('it_extend_session.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        btn.disabled = false;
                        if (data.ok) {
                            closeEmrModal();
                            alert(data.message || 'Session extended.');
                        } else {
                            alert((data.message || 'Could not extend session'));
                        }
                    })
                    .catch(function() {
                        btn.disabled = false;
                        alert('Request failed.');
                    });
            });
        })();

        function setViewBtnActive(viewName) {
            var map = { viewMonth: 'dayGridMonth', viewWeek: 'dayGridWeek', viewDay: 'timeGridDay' };
            ['viewMonth', 'viewWeek', 'viewDay'].forEach(function(id, idx) {
                var btn = document.getElementById(id);
                if (!btn) return;
                var isActive = map[id] === viewName;
                var borderClass = idx < 2 ? ' border-r border-slate-300' : '';
                btn.className = 'view-mode-btn px-3 py-1.5 transition-colors text-xs md:text-sm font-semibold' + borderClass + ' ' + (isActive ? 'bg-blue-100 text-[#005af5]' : 'text-slate-600 hover:bg-slate-200');
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            loadOptions();
            var calendarEl = document.getElementById('calendar');
            calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridWeek',
                timeZone: 'local',
                headerToolbar: { left: 'prev,next today', center: 'title', right: '' },
                height: '100%',
                expandRows: true,
                slotMinTime: '08:00:00',
                slotMaxTime: '21:00:00',
                slotLabelFormat: { hour: 'numeric', minute: '2-digit', hour12: true },
                slotLabelInterval: '01:00:00',
                slotDuration: '00:30:00',
                allDaySlot: false,
                nowIndicator: true,
                editable: canDrag,
                slotEventOverlap: false,
                eventMaxStack: 3,
                eventMinHeight: 26,
                dayMaxEvents: false,
                views: {
                    dayGridMonth: {
                        dayMaxEvents: 3
                    }
                },
                dayHeaderContent: function(arg) {
                    var d = arg.date;
                    var now = new Date();
                    var isToday = d.getDate() === now.getDate() && d.getMonth() === now.getMonth() && d.getFullYear() === now.getFullYear();
                    var api = arg.view && arg.view.calendar ? arg.view.calendar : calendar;
                    var label = api && api.formatDate ? api.formatDate(d, { weekday: 'short', month: 'numeric', day: 'numeric' }) : '';
                    var cls = isToday ? ' bg-blue-600/20 text-blue-400 rounded px-2 py-1 font-medium' : '';
                    return { html: '<div class="font-medium text-slate-500 cursor-pointer hover:opacity-80' + cls + '" title="Click for options">' + label + '</div>' };
                },
                dayHeaderDidMount: function(arg) {
                    var el = arg.el;
                    if (!el) return;
                    el.style.cursor = 'pointer';
                    el.setAttribute('title', 'Click for intern attendance and options');
                    el.addEventListener('click', function(ev) {
                        ev.preventDefault();
                        ev.stopPropagation();
                        var d = arg.date;
                        var ymd = formatYmdLocal(d);
                        if (typeof window.openDayHeaderModal === 'function') {
                            window.openDayHeaderModal(ymd, d);
                        }
                    });
                },
                datesSet: function(arg) {
                    setViewBtnActive(arg.view.type);
                },
                eventContent: function(arg) {
                    var timeStr = '';
                    var eventDurationMins = 0;
                    var ep = arg.event.extendedProps || {};
                    var evType = String(ep.type || '').toLowerCase();
                    var showSingleLineOnly = evType === 'appointment' || evType === 'allotted' || evType === 'counselling';
                    if (arg.event.start && arg.event.end) {
                        var s = arg.event.start, e = arg.event.end;
                        eventDurationMins = Math.max(0, Math.round((e.getTime() - s.getTime()) / 60000));
                        timeStr = (s.getHours() % 12 || 12) + ':' + (s.getMinutes() < 10 ? '0' : '') + s.getMinutes() + (s.getHours() < 12 ? ' AM' : ' PM') + ' - ' + (e.getHours() % 12 || 12) + ':' + (e.getMinutes() < 10 ? '0' : '') + e.getMinutes() + (e.getHours() < 12 ? ' AM' : ' PM');
                    }
                    var wrap = document.createElement('div');
                    wrap.className = 'flex flex-col gap-0.5 overflow-hidden';
                    var t = document.createElement('span');
                    t.className = 'fc-event-title font-semibold text-[11px] truncate';
                    if (showSingleLineOnly && timeStr) {
                        t.textContent = getSchedulerEventDisplayTitle(arg.event) + ' (' + timeStr + ')';
                    } else {
                        t.textContent = getSchedulerEventDisplayTitle(arg.event);
                    }
                    wrap.appendChild(t);
                    if (!showSingleLineOnly && timeStr && eventDurationMins >= 35) {
                        var sub = document.createElement('span');
                        sub.className = 'text-[10px] opacity-90';
                        sub.textContent = timeStr;
                        wrap.appendChild(sub);
                    }
                    return { domNodes: [wrap] };
                },
                eventDidMount: function(arg) {
                    var ev = arg.event;
                    var ep = ev.extendedProps || {};
                    var type = String(ep.type || '').toLowerCase();
                    var status = String(ep.status || '').toLowerCase();
                    var tooltip = getSchedulerEventDisplayTitle(ev);
                    if (ev.start && ev.end) {
                        var s = ev.start, e = ev.end;
                        var range = (s.getHours() % 12 || 12) + ':' + (s.getMinutes() < 10 ? '0' : '') + s.getMinutes() + (s.getHours() < 12 ? ' AM' : ' PM')
                            + ' - ' + (e.getHours() % 12 || 12) + ':' + (e.getMinutes() < 10 ? '0' : '') + e.getMinutes() + (e.getHours() < 12 ? ' AM' : ' PM');
                        tooltip += ' (' + range + ')';
                    }
                    arg.el.setAttribute('title', tooltip);
                    // Colorful, high-contrast cards by event type/status
                    var bg = '#2563eb';
                    if (status === 'completed') bg = '#4b5563';
                    else if (status === 'no-show') bg = '#dc2626';
                    else if (type === 'allotted') bg = '#059669';
                    else if (type === 'counselling') bg = '#7c3aed';
                    else if (type === 'scheduler_activity') bg = '#0f766e';
                    else if (type === 'centre_head_meeting') bg = '#7c3aed';
                    arg.el.style.backgroundColor = bg;
                    arg.el.style.borderColor = bg;
                    arg.el.style.color = '#ffffff';
                    arg.el.style.borderWidth = '1px';
                    arg.el.style.borderRadius = '6px';
                    arg.el.style.boxShadow = '0 1px 2px rgba(0,0,0,0.18)';
                },
                events: function(info, successCallback, failureCallback) {
                    var url = buildEventsUrl(info) + '&_=' + Date.now();
                    fetch(url)
                        .then(function(r) {
                            if (!r.ok) throw new Error('Fetch failed ' + r.status);
                            return r.text();
                        })
                        .then(function(text) {
                            var data;
                            try {
                                data = JSON.parse(text);
                            } catch (e) {
                                console.warn('Calendar events: invalid JSON', e);
                                successCallback([]);
                                return;
                            }
                            var list = normalizeSchedulerEvents(Array.isArray(data) ? data : (data && Array.isArray(data.events) ? data.events : []));
                            successCallback(list);
                        })
                        .catch(function(err) {
                            console.warn('Calendar events fetch error', err);
                            failureCallback(err);
                        });
                },
                eventClick: function(arg) {
                    arg.jsEvent.preventDefault();
                    var ep = arg.event.extendedProps || {};
                    var regId = ep.registrationId;
                    var evType = ep.type || '';
                    if (evType === 'approved_leave' || evType === 'centre_head_meeting' || evType === 'scheduler_activity') {
                        openCalendarEventInfoModal(arg.event);
                        return;
                    }
                    var st = String(ep.status || '').toLowerCase();
                    if (evType === 'appointment' && ep.appointmentId && st === 'scheduled') {
                        openAppointmentActionsModal(arg.event);
                        return;
                    }
                    if (regId) openEmrModal(regId, arg.event.startStr, ep.serviceType || '', ep.status || '', ep.type || '', { patientName: ep.patientName, specialistName: ep.specialistName || ep.counsellorName });
                },
                dateClick: function(arg) {
                    var s = arg.dateStr;
                    if (s.indexOf('T') !== -1) {
                        s = s.replace('T', ' ').slice(0, 19);
                    } else {
                        // dayGrid views return date-only values; default new bookings to 9:00 AM
                        s = s + ' 09:00:00';
                    }
                    openBookingModalForSlot(s);
                },
                eventDrop: function(arg) {
                    var id = arg.event.extendedProps && arg.event.extendedProps.appointmentId;
                    if (!id) return;
                    var fd = new FormData();
                    fd.append('id', id);
                    fd.append('start', arg.event.startStr);
                    fd.append('end', arg.event.endStr);
                    fetch('update_appointment.php', { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            if (!data.ok) {
                                arg.revert();
                                var m = (data.status || 'Rejected') + ': ' + (data.message || 'Could not reschedule');
                                if (data.rule) m += ' [Rule: ' + data.rule + ']';
                                alert(m);
                            }
                        })
                        .catch(function() { arg.revert(); alert('Request failed.'); });
                },
                eventResize: function(arg) {
                    var id = arg.event.extendedProps && arg.event.extendedProps.appointmentId;
                    if (!id) return;
                    var fd = new FormData();
                    fd.append('id', id);
                    fd.append('start', arg.event.startStr);
                    fd.append('end', arg.event.endStr);
                    fetch('update_appointment.php', { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            if (!data.ok) {
                                arg.revert();
                                var m2 = (data.status || 'Rejected') + ': ' + (data.message || 'Could not update');
                                if (data.rule) m2 += ' [Rule: ' + data.rule + ']';
                                alert(m2);
                            }
                        })
                        .catch(function() { arg.revert(); });
                },
            });
            calendar.render();

            function syncCalendarSize() {
                if (calendar) {
                    calendar.updateSize();
                }
            }
            requestAnimationFrame(syncCalendarSize);
            setTimeout(syncCalendarSize, 50);
            setTimeout(syncCalendarSize, 300);
            window.addEventListener('resize', syncCalendarSize);
            if (typeof ResizeObserver !== 'undefined' && calendarEl) {
                var calResizeObs = new ResizeObserver(syncCalendarSize);
                calResizeObs.observe(calendarEl);
            }

            currentWeekStart = new Date(calendar.getDate());
            hideCustomWeekView();

            var refreshBtn = document.getElementById('calRefresh');
            if (refreshBtn) refreshBtn.addEventListener('click', function() {
                refreshSchedulerView();
            });
            var clearFiltersBtn = document.getElementById('clearSchedulerFilters');
            if (clearFiltersBtn) {
                clearFiltersBtn.addEventListener('click', function() {
                    var dep = document.getElementById('filterDepartment');
                    var staff = document.getElementById('filterStaff');
                    var room = document.getElementById('filterResource');
                    if (dep) dep.value = '';
                    updateStaffFilters();
                    if (staff) staff.value = '';
                    if (room) room.value = '';
                    refreshSchedulerView();
                });
            }
            window.addEventListener('focus', function() {
                refreshSchedulerView();
            });

            document.getElementById('viewModeBar').addEventListener('click', function(e) {
                var btn = e.target.closest('button[data-fc-view]');
                if (!btn || !calendar) return;
                e.preventDefault();
                var view = btn.getAttribute('data-fc-view');
                if (view === 'dayGridWeek') {
                    currentWeekStart = new Date(calendar.getDate());
                    calendar.changeView('dayGridWeek', currentWeekStart);
                    setViewBtnActive('dayGridWeek');
                    hideCustomWeekView();
                } else {
                    hideCustomWeekView();
                    if (view) {
                        calendar.changeView(view);
                        setViewBtnActive(view);
                    }
                    requestAnimationFrame(syncCalendarSize);
                }
            });

            var customWeekPrev = document.getElementById('customWeekPrev');
            if (customWeekPrev) customWeekPrev.addEventListener('click', function() {
                if (!currentWeekStart) return;
                currentWeekStart.setDate(currentWeekStart.getDate() - 7);
                currentWeekStart = new Date(currentWeekStart);
                if (calendar) calendar.gotoDate(currentWeekStart);
                updateCustomWeekTitle();
                fetchAndRenderCustomWeek();
            });

            var customWeekNext = document.getElementById('customWeekNext');
            if (customWeekNext) customWeekNext.addEventListener('click', function() {
                if (!currentWeekStart) return;
                currentWeekStart.setDate(currentWeekStart.getDate() + 7);
                currentWeekStart = new Date(currentWeekStart);
                if (calendar) calendar.gotoDate(currentWeekStart);
                updateCustomWeekTitle();
                fetchAndRenderCustomWeek();
            });

            var customWeekToday = document.getElementById('customWeekToday');
            if (customWeekToday) customWeekToday.addEventListener('click', function() {
                currentWeekStart = new Date();
                if (calendar) calendar.today();
                updateCustomWeekTitle();
                fetchAndRenderCustomWeek();
            });

            var eventInfoBackdrop = document.getElementById('calendarEventInfoBackdrop');
            var eventInfoClose = document.getElementById('calendarEventInfoClose');
            var eventInfoDone = document.getElementById('calendarEventInfoDone');
            if (eventInfoBackdrop) eventInfoBackdrop.addEventListener('click', closeCalendarEventInfoModal);
            if (eventInfoClose) eventInfoClose.addEventListener('click', closeCalendarEventInfoModal);
            if (eventInfoDone) eventInfoDone.addEventListener('click', closeCalendarEventInfoModal);

            var moreModalClose = document.getElementById('moreModalClose');
            if (moreModalClose) moreModalClose.addEventListener('click', closeMoreModal);
            var moreModalBackdrop = document.getElementById('moreModalBackdrop');
            if (moreModalBackdrop) moreModalBackdrop.addEventListener('click', closeMoreModal);
        });

    })();
    </script>

</body>
</html>




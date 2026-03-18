<?php
require_once __DIR__ . '/includes/session_init.php';
if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}
$active_role = $_SESSION['role'] ?? '';
$user_id = (int)($_SESSION['user_id'] ?? 0);

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn->connect_error) {
    $conn->query("CREATE TABLE IF NOT EXISTS appointments (id INT AUTO_INCREMENT PRIMARY KEY, registration_id INT NOT NULL, staff_id INT NOT NULL, department_id INT NOT NULL, service_type VARCHAR(100) NULL, resource_id INT NULL, start_time DATETIME NOT NULL, end_time DATETIME NOT NULL, status ENUM('Scheduled', 'Completed', 'Cancelled', 'No-Show') NOT NULL DEFAULT 'Scheduled', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_staff (staff_id), KEY idx_department (department_id), KEY idx_resource (resource_id), KEY idx_start (start_time))");
    $conn->query("CREATE TABLE IF NOT EXISTS resources (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, display_label VARCHAR(120) NOT NULL, department_id INT NULL, UNIQUE KEY uk_name (name))");
    $conn->query("CREATE TABLE IF NOT EXISTS service_types (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, display_label VARCHAR(120) NOT NULL, duration_mins INT NOT NULL DEFAULT 30, department_id INT NULL)");
    $conn->query("INSERT IGNORE INTO resources (name, display_label) VALUES ('motion_capture_lab', 'Motion Capture Lab'), ('biomechanics_lab', 'Biomechanics Lab'), ('physio_room_1', 'Physio Room 1'), ('snc_floor', 'S&C Floor'), ('psych_room', 'Psychology Room')");
    $conn->query("INSERT IGNORE INTO service_types (name, display_label, duration_mins) VALUES ('physiotherapy', 'Physiotherapy', 30), ('physio_vip', 'Physiotherapy (VIP)', 90), ('biomechanics_assessment', 'Biomechanics Assessment', 60), ('snc_session', 'S&C Session', 60), ('psychology_session', 'Psychology Session', 45), ('counselling', 'Counselling', 30)");
    $conn->close();
}

$is_specialist = in_array($active_role, ['Specialist', 'Department Head'], true);
$can_drag = in_array($active_role, ['Super Admin', 'Admin', 'Frontdesk'], true) || ($active_role === 'Department Head' && !empty($_SESSION['is_hod']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Live Calendar – Central Scheduler</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
    <style>
        :root {
            --scheduler-bg-primary: #0f1423;
            --scheduler-bg-secondary: #161a2d;
            --scheduler-border: #1f2937;
            --scheduler-emerald: #059669;
            --scheduler-emerald-border: #047857;
            --scheduler-purple: #7c3aed;
            --scheduler-purple-border: #6d28d9;
            --scheduler-gray: #4b5563;
            --scheduler-gray-border: #374151;
            --scheduler-blue: #2563eb;
            --scheduler-red: #dc2626;
            --scheduler-pixels-per-minute: 2;
        }
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: var(--scheduler-bg-primary); }
        ::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #475569; }
        .fc-theme-standard td, .fc-theme-standard th, .fc-theme-standard .fc-scrollgrid { border-color: var(--scheduler-border); }
        .fc .fc-button-primary { background: #2563eb; border-color: #2563eb; }
        .fc .fc-button-primary:hover { background: #1d4ed8; }
        .fc .fc-col-header-cell-cushion, .fc .fc-daygrid-day-number { color: #94a3b8; text-decoration: none; }
        .fc-day-today { background: rgba(37, 99, 235, 0.08) !important; }
        .fc-timegrid-slot-label { color: #64748b; }
        .fc-event { cursor: pointer; }
        .scheduler-tab.tab-active { background: #2563eb; color: white; }
        .fc .fc-toolbar-title { font-size: 1.25rem; color: #f1f5f9; }
        .fc .fc-button { background: #334155; border-color: #475569; color: #e2e8f0; }
        .fc .fc-button:hover { background: #475569; color: #fff; }
        .fc .fc-button-primary:not(:disabled).fc-button-active { background: #2563eb; border-color: #2563eb; }
        .fc .fc-timegrid-col.fc-day-today { background: rgba(37, 99, 235, 0.06); }
        .fc .fc-col-header-cell-cushion.fc-scrollgrid-sync-inner { padding: 10px 8px; font-weight: 500; font-size: 0.875rem; }
        .fc-direction-ltr .fc-timegrid-slot-label-frame { text-align: center; padding: 2px 4px; font-size: 0.8125rem; color: #64748b; }
        .fc .fc-timegrid-slot { height: 48px; }
        .fc .fc-event .fc-event-main { padding: 6px 8px; }
        .fc .fc-event-title { font-weight: 600; font-size: 0.8125rem; }
        .fab-btn { width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #1e293b; border: 1px solid #334155; color: #94a3b8; box-shadow: 0 4px 12px rgba(0,0,0,0.3); transition: all 0.2s; }
        .fab-btn:hover { background: #334155; color: white; }

        /* Custom week grid */
        .custom-week-wrap { display: flex; flex-direction: column; background: var(--scheduler-bg-primary); border: 1px solid var(--scheduler-border); border-radius: 0.75rem; overflow: hidden; }
        .custom-week-wrap.hidden { display: none !important; }
        .custom-week-toolbar { display: flex; align-items: center; gap: 0.5rem; padding: 0.5rem 0.75rem; border-bottom: 1px solid var(--scheduler-border); background: var(--scheduler-bg-secondary); }
        .custom-week-toolbar .nav-btn { padding: 0.35rem 0.75rem; border: 1px solid var(--scheduler-border); border-radius: 0.5rem; background: var(--scheduler-bg-primary); color: #e2e8f0; font-size: 0.875rem; cursor: pointer; }
        .custom-week-toolbar .nav-btn:hover { background: #1f2937; }
        .custom-week-toolbar .week-title { font-weight: 600; color: #f1f5f9; font-size: 1rem; margin-left: 0.5rem; }
        .custom-week-grid { display: flex; min-height: 0; }
        .custom-week-time-gutter { width: 56px; flex-shrink: 0; border-right: 1px solid var(--scheduler-border); background: var(--scheduler-bg-secondary); }
        .custom-week-time-slot { height: calc(var(--scheduler-pixels-per-minute) * 60px); border-bottom: 1px solid var(--scheduler-border); font-size: 0.75rem; color: #94a3b8; padding: 2px 4px; }
        .custom-week-days { flex: 1; display: flex; min-width: 0; }
        .custom-week-day-col { flex: 1; min-width: 0; position: relative; border-right: 1px solid var(--scheduler-border); }
        .custom-week-day-col:last-child { border-right: none; }
        .custom-week-day-col.today { background: rgba(37, 99, 235, 0.06); }
        .custom-week-event { position: absolute; left: 2px; right: 2px; border-radius: 6px; padding: 6px 8px; overflow: hidden; cursor: pointer; font-size: 0.8125rem; font-weight: 600; box-sizing: border-box; }
        .custom-week-event .event-time { font-size: 0.75rem; opacity: 0.95; margin-top: 2px; }
        .custom-week-event.type-appointment { background: var(--scheduler-blue); border: 1px solid #1d4ed8; color: #fff; }
        .custom-week-event.type-allotted { background: var(--scheduler-emerald); border: 1px solid var(--scheduler-emerald-border); color: #fff; }
        .custom-week-event.type-counselling { background: var(--scheduler-purple); border: 1px solid var(--scheduler-purple-border); color: #fff; }
        .custom-week-event.type-completed { background: var(--scheduler-gray); border: 1px solid var(--scheduler-gray-border); color: #e2e8f0; }
        .custom-week-event.type-noshow { background: var(--scheduler-red); border: 1px solid #b91c1c; color: #fff; }
        .custom-week-more-block { position: absolute; left: 2px; right: 2px; border-radius: 6px; padding: 8px; cursor: pointer; font-size: 0.8125rem; font-weight: 600; color: #94a3b8; background: var(--scheduler-bg-secondary); border: 2px dashed var(--scheduler-border); display: flex; align-items: center; justify-content: center; box-sizing: border-box; }
        .custom-week-more-block:hover { background: #1f2937; color: #e2e8f0; border-color: #475569; }
        #moreModalBackdrop { position: fixed; inset: 0; background: rgba(0,0,0,0.5); backdrop-filter: blur(4px); z-index: 40; }
        #moreModal { position: fixed; inset: 0; z-index: 50; display: flex; align-items: center; justify-content: center; padding: 1rem; pointer-events: none; }
        #moreModal .modal-inner { pointer-events: auto; background: var(--scheduler-bg-secondary); border: 1px solid var(--scheduler-border); border-radius: 1rem; max-width: 24rem; w-full; max-height: 80vh; overflow: hidden; display: flex; flex-direction: column; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); }
        #moreModal .modal-header { padding: 1rem 1.25rem; border-bottom: 1px solid var(--scheduler-border); display: flex; justify-content: space-between; align-items: center; }
        #moreModal .modal-header h3 { font-size: 1.125rem; font-weight: 700; color: #f1f5f9; }
        #moreModal .modal-close { padding: 0.25rem; color: #94a3b8; background: none; border: none; cursor: pointer; font-size: 1.25rem; line-height: 1; }
        #moreModal .modal-close:hover { color: #fff; }
        #moreModal .modal-body { padding: 1rem 1.25rem; overflow-y: auto; }
        #moreModal .modal-event-item { display: flex; align-items: flex-start; gap: 0.75rem; padding: 0.5rem 0; border-bottom: 1px solid var(--scheduler-border); font-size: 0.875rem; }
        #moreModal .modal-event-item:last-child { border-bottom: none; }
        #moreModal .modal-event-dot { width: 10px; height: 10px; border-radius: 4px; flex-shrink: 0; margin-top: 4px; }
    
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

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>
 relative

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


    <!-- Sidebar -->
    
    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden"></div>
<aside id="mobile-sidebar" class="w-64 bg-slate-900/50 border-r border-slate-800/60 flex flex-col flex-shrink-0 backdrop-blur-xl z-20 fixed inset-y-0 left-0 z-50 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out md:flex">
        <div class="p-6 border-b border-slate-800/60">
            <h1 class="text-xl font-bold text-white flex items-center gap-2">
                <i class="ph ph-calendar-blank text-blue-500 text-2xl"></i>
                Live Calendar
            </h1>
            <p class="text-[10px] text-slate-500 mt-1 font-bold tracking-widest uppercase"><?php echo in_array($active_role, ['Admin', 'Frontdesk', 'Super Admin'], true) ? 'ADMIN PORTAL' : strtoupper(htmlspecialchars($active_role)); ?></p>
        </div>
        <div class="p-6 space-y-8 flex-1 overflow-y-auto">
            <form action="" method="GET" class="space-y-8" id="filterForm">
                <div class="space-y-3">
                    <label class="text-[10px] font-bold text-slate-500 uppercase tracking-widest flex items-center gap-2">
                        <i class="ph ph-buildings"></i> Department
                    </label>
                    <div class="relative">
                        <select id="filterDepartment" name="department" class="w-full bg-slate-800/50 border border-slate-700/50 text-slate-200 text-sm rounded-lg p-2.5 appearance-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all cursor-pointer">
                            <option value="">All Departments</option>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center px-2 pointer-events-none text-slate-400">
                            <i class="ph ph-caret-down"></i>
                        </div>
                    </div>
                </div>
                <div class="space-y-3">
                    <label class="text-[10px] font-bold text-slate-500 uppercase tracking-widest flex items-center gap-2">
                        <i class="ph ph-users"></i> Specialist
                    </label>
                    <div class="relative">
                        <select id="filterStaff" name="specialist" class="w-full bg-slate-800/50 border border-slate-700/50 text-slate-200 text-sm rounded-lg p-2.5 appearance-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all cursor-pointer">
                            <option value="">All Specialists</option>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center px-2 pointer-events-none text-slate-400">
                            <i class="ph ph-caret-down"></i>
                        </div>
                    </div>
                </div>
                <div class="space-y-3">
                    <label class="text-[10px] font-bold text-slate-500 uppercase tracking-widest flex items-center gap-2">
                        <i class="ph ph-barbell"></i> Equipment / Room
                    </label>
                    <div class="relative">
                        <select id="filterResource" name="equipment" class="w-full bg-slate-800/50 border border-slate-700/50 text-slate-200 text-sm rounded-lg p-2.5 appearance-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all cursor-pointer">
                            <option value="">All Facilities</option>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center px-2 pointer-events-none text-slate-400">
                            <i class="ph ph-caret-down"></i>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <div class="p-4 border-t border-slate-800/60 space-y-2">
            <a href="<?php echo in_array($active_role, ['Super Admin'], true) ? 'super_admin_dashboard.php' : (in_array($active_role, ['Admin', 'Frontdesk'], true) ? 'admin_dashboard.php' : 'specialist_dashboard.php'); ?>" class="flex items-center gap-2 text-slate-400 hover:text-white transition-colors text-sm w-full p-2 rounded-lg hover:bg-slate-800/50">
                <i class="ph ph-arrow-left"></i> Back to Dashboard
            </a>
            <a href="login.html" class="flex items-center gap-2 text-rose-400 hover:text-rose-300 transition-colors text-sm w-full p-2 rounded-lg hover:bg-rose-500/10">
                <i class="ph ph-sign-out"></i> Logout
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="flex-1 flex flex-col h-full relative min-w-0">
        <!-- Top Header -->
        <header class="h-20 border-b border-slate-800/60 flex items-center justify-between px-8 bg-[#0B1120] z-20 flex-shrink-0">
            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden flex-shrink-0 mr-2 text-gray-400 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            
            <div class="flex items-center gap-8">
                <h2 class="text-2xl font-bold text-white tracking-tight">Central Scheduler</h2>
                <nav class="flex bg-slate-800/40 rounded-lg p-1 border border-slate-700/50">
                    <button type="button" id="tabMine" class="scheduler-tab tab-active px-4 py-1.5 text-sm font-medium rounded-md transition-all duration-200" data-view="mine">My Schedule</button>
                    <button type="button" id="tabDept" class="scheduler-tab px-4 py-1.5 text-sm font-medium rounded-md transition-all duration-200 text-slate-400 hover:text-slate-200 hover:bg-slate-700/30" data-view="department">Department View</button>
                    <button type="button" id="tabMaster" class="scheduler-tab px-4 py-1.5 text-sm font-medium rounded-md transition-all duration-200 text-slate-400 hover:text-slate-200 hover:bg-slate-700/30" data-view="master">Clinic Master View</button>
                </nav>
            </div>
            <button type="button" id="btnNewBooking" class="bg-blue-600 hover:bg-blue-500 text-white px-5 py-2.5 rounded-lg text-sm font-semibold shadow-lg shadow-blue-600/20 transition-all flex items-center gap-2 group">
                <i class="ph ph-plus font-bold transition-transform group-hover:rotate-90"></i>
                New Booking
            </button>
        </header>

        <!-- Calendar Controls: Refresh + View mode. Prev/Next/Title come from FullCalendar toolbar below. -->
        <div class="flex items-center justify-between px-8 py-3 border-b border-slate-800/60 bg-[#0B1120]/80 flex-shrink-0">
            <button type="button" id="calRefresh" class="px-4 py-2 bg-slate-700/80 border border-slate-600 rounded-lg text-sm font-medium text-slate-200 hover:bg-slate-600 transition-colors">↻ Refresh events</button>
            <div id="viewModeBar" class="flex bg-slate-800/50 rounded-lg border border-slate-700/50 overflow-hidden text-sm font-medium shadow-sm">
                <button type="button" id="viewMonth" class="view-mode-btn px-4 py-1.5 transition-colors text-slate-400 hover:bg-slate-700/50 border-r border-slate-700/50" data-fc-view="dayGridMonth">Month</button>
                <button type="button" id="viewWeek" class="view-mode-btn px-4 py-1.5 transition-colors bg-blue-600/20 text-blue-400 border-r border-slate-700/50" data-fc-view="timeGridWeek">Week</button>
                <button type="button" id="viewDay" class="view-mode-btn px-4 py-1.5 transition-colors text-slate-400 hover:bg-slate-700/50" data-fc-view="timeGridDay">Day</button>
            </div>
        </div>

        <!-- Calendar Grid -->
        <div class="flex-1 overflow-auto relative p-4" style="background: var(--scheduler-bg-primary, #0f1423);">
            <div class="flex flex-wrap items-center gap-4 text-xs text-slate-500 mb-3">
                <span class="font-semibold text-slate-400">Legend</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#2563eb]"></span>Appointment</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#059669]"></span>Allotted</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#7c3aed]"></span>Counselling</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#4b5563]"></span>Completed</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#dc2626]"></span>No-show</span>
            </div>
            <div id="calendarWrap" class="h-[calc(100%-2.5rem)] min-h-[500px] relative">
                <div id="calendar" class="h-full min-h-[500px] rounded-xl border border-slate-700/50" style="background: var(--scheduler-bg-secondary, #161a2d); border-color: var(--scheduler-border);"></div>
                <div id="customWeekWrap" class="custom-week-wrap h-full min-h-[500px] hidden">
                    <div class="custom-week-toolbar flex-shrink-0">
                        <button type="button" id="customWeekPrev" class="nav-btn">← Prev</button>
                        <button type="button" id="customWeekNext" class="nav-btn">Next →</button>
                        <button type="button" id="customWeekToday" class="nav-btn">Today</button>
                        <span id="customWeekTitle" class="week-title">—</span>
                    </div>
                    <div class="custom-week-grid flex-1 overflow-auto">
                        <div id="customWeekTimeGutter" class="custom-week-time-gutter"></div>
                        <div id="customWeekDayCols" class="custom-week-days flex-1"></div>
                    </div>
                </div>
            </div>

            <!-- +X More modal -->
            <div id="moreModal" class="hidden" aria-hidden="true">
                <div id="moreModalBackdrop" class="fixed inset-0 bg-black/50 backdrop-blur-sm"></div>
                <div class="modal-inner w-full max-w-md">
                    <div class="modal-header">
                        <h3>Events in this time slot</h3>
                        <button type="button" id="moreModalClose" class="modal-close" aria-label="Close">✕</button>
                    </div>
                    <div id="moreModalBody" class="modal-body"></div>
                </div>
            </div>

            <!-- Floating action buttons (bottom-right) -->
            <div class="fixed bottom-8 right-8 z-10 flex flex-col gap-3">
                <button type="button" class="fab-btn text-xl" title="More options" aria-label="More options"><i class="ph ph-dots-three"></i></button>
                <button type="button" class="fab-btn text-xl" title="Quick action" aria-label="Quick action"><i class="ph ph-sparkle"></i></button>
                <button type="button" class="fab-btn text-xl" title="Shortcuts" aria-label="Shortcuts"><i class="ph ph-key"></i></button>
            </div>
        </div>
    </main>

    <!-- Booking modal -->
    <div id="bookingModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60 z-0 js-close-booking" aria-label="Close"></div>
            <div class="relative z-10 bg-slate-800 border border-slate-600 rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
                <div class="p-4 border-b border-slate-700 flex justify-between items-center">
                    <h2 class="text-lg font-bold text-white">New appointment</h2>
                    <button type="button" class="js-close-booking text-slate-400 hover:text-white p-1" aria-label="Close">✕</button>
                </div>
                <form id="bookingForm" class="p-4 space-y-4">
                    <input type="hidden" name="start_time" id="bookingStartTime" value="">
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Athlete</label>
                        <select name="registration_id" id="bookingAthlete" required class="w-full px-3 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                            <option value="">— Search / Select —</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Department</label>
                        <select id="bookingDepartment" class="w-full px-3 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                            <option value="">— Select —</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Specialist</label>
                        <select name="staff_id" id="bookingStaff" required class="w-full px-3 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                            <option value="">— Select department first —</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Service / Package</label>
                        <select name="service_type" id="bookingService" class="w-full px-3 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                            <option value="">— Select —</option>
                        </select>
                        <p class="text-xs text-slate-500 mt-1">Duration auto-filled from service</p>
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Equipment / Room (optional)</label>
                        <select name="resource_id" id="bookingResource" class="w-full px-3 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                            <option value="0">None</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 text-sm mb-1">Duration (minutes)</label>
                        <input type="number" name="duration_mins" id="bookingDuration" min="15" step="15" value="30" class="w-full px-3 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="js-close-booking px-4 py-2 rounded-lg border border-slate-600 text-slate-300 hover:bg-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-medium">Create appointment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- EMR / Event detail modal -->
    <div id="emrModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" onclick="closeEmrModal()"></div>
            <div class="relative bg-slate-800 border border-slate-600 rounded-2xl shadow-xl w-full max-w-lg">
                <div class="p-4 border-b border-slate-700 flex justify-between items-center">
                    <h2 class="text-lg font-bold text-white flex items-center gap-2"><span class="w-8 h-8 rounded-full bg-blue-600/30 flex items-center justify-center text-blue-400 text-sm">ℹ</span> Appointment Details</h2>
                    <button type="button" onclick="closeEmrModal()" class="text-slate-400 hover:text-white p-1">✕</button>
                </div>
                <div id="emrContent" class="p-4">
                    <p class="text-slate-500">Loading…</p>
                </div>
                <div class="p-4 border-t border-slate-700 flex justify-end gap-2">
                    <a id="emrOpenNotes" href="#" target="_blank" class="px-4 py-2 bg-green-600 hover:bg-green-500 text-white rounded-lg font-medium inline-block">Open Medical Record / Notes</a>
                    <button type="button" onclick="closeEmrModal()" class="px-4 py-2 rounded-lg border border-slate-600 text-slate-300 hover:bg-slate-700 flex items-center gap-2">✕ Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var calendar;
        var tabEl = document.querySelector('.scheduler-tab.tab-active');
        var currentView = (tabEl && tabEl.dataset.view) ? tabEl.dataset.view : 'master';
        var options = { departments: [], dept_staff: {}, service_types: [], resources: [], athletes: [] };
        var canDrag = <?php echo $can_drag ? 'true' : 'false'; ?>;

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

        var PIXELS_PER_MINUTE = 2;
        var GRID_START_HOUR = 6;
        var GRID_END_HOUR = 21;
        var GRID_TOTAL_MINUTES = (GRID_END_HOUR - GRID_START_HOUR) * 60;
        var currentWeekStart = null;
        var modalGroup = [];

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
            if (type === 'allotted') return 'type-allotted';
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

        function openMoreModal(events) {
            modalGroup = events || [];
            var body = document.getElementById('moreModalBody');
            if (!body) return;
            body.innerHTML = '';
            modalGroup.forEach(function(ev) {
                var div = document.createElement('div');
                div.className = 'modal-event-item';
                var dot = document.createElement('span');
                dot.className = 'modal-event-dot';
                dot.style.background = getEventColorHex(ev);
                var title = document.createElement('span');
                title.textContent = (ev.title || 'Event') + ' — ' + formatEventTime(ev);
                title.style.flex = '1';
                div.appendChild(dot);
                div.appendChild(title);
                div.style.cursor = 'pointer';
                div.onclick = function() {
                    closeMoreModal();
                    var ep = ev.extendedProps || {};
                    var startStr = ev.startStr || (ev.start && ev.start.toISOString ? ev.start.toISOString() : '');
                    if (ep.registrationId) openEmrModal(ep.registrationId, startStr, ep.serviceType || '', ep.status || '', ep.type || '', { patientName: ep.patientName, specialistName: ep.specialistName || ep.counsellorName });
                };
                body.appendChild(div);
            });
            document.getElementById('moreModal').classList.remove('hidden');
            document.getElementById('moreModal').style.display = 'flex';
        }

        function closeMoreModal() {
            modalGroup = [];
            document.getElementById('moreModal').classList.add('hidden');
            document.getElementById('moreModal').style.display = 'none';
        }

        function renderCustomWeekGrid(events) {
            var gutter = document.getElementById('customWeekTimeGutter');
            var dayCols = document.getElementById('customWeekDayCols');
            if (!gutter || !dayCols) return;
            var ppm = PIXELS_PER_MINUTE;
            var gridStartMins = GRID_START_HOUR * 60;
            var totalH = GRID_TOTAL_MINUTES * ppm;

            gutter.innerHTML = '';
            for (var h = GRID_START_HOUR; h < GRID_END_HOUR; h++) {
                var slot = document.createElement('div');
                slot.className = 'custom-week-time-slot';
                slot.style.height = (60 * ppm) + 'px';
                slot.textContent = (h === 12 ? 12 : h % 12) + (h < 12 ? 'am' : 'pm');
                gutter.appendChild(slot);
            }

            var weekStart = new Date(currentWeekStart);
            weekStart.setHours(0, 0, 0, 0);
            var dayLabels = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
            dayCols.innerHTML = '';
            var today = new Date();
            today.setHours(0, 0, 0, 0);

            for (var d = 0; d < 7; d++) {
                var dayDate = new Date(weekStart);
                dayDate.setDate(weekStart.getDate() + d);
                var dayStr = dayDate.toISOString().slice(0, 10);
                var col = document.createElement('div');
                col.className = 'custom-week-day-col';
                col.style.minHeight = totalH + 'px';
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
                    var startMins = start.getHours() * 60 + start.getMinutes();
                    var endMins = end.getHours() * 60 + end.getMinutes();
                    return { startMins: startMins, endMins: endMins, start: start, end: end, title: ev.title, extendedProps: ev.extendedProps || {}, startStr: ev.startStr || (start.toISOString && start.toISOString()) };
                }).filter(Boolean);
                dayEvents.sort(function(a, b) { return a.startMins - b.startMins; });
                var placements = processOverlappingEvents(dayEvents, gridStartMins, ppm);
                placements.forEach(function(pl) {
                    if (pl.isMoreBlock) {
                        var more = document.createElement('div');
                        more.className = 'custom-week-more-block';
                        more.style.top = pl.topPx + 'px';
                        more.style.height = pl.heightPx + 'px';
                        more.style.left = pl.leftPct + '%';
                        more.style.width = pl.widthPct + '%';
                        more.textContent = '+' + pl.events.length + ' More';
                        more.onclick = function(e) { e.stopPropagation(); openMoreModal(pl.events); };
                        col.appendChild(more);
                    } else {
                        var card = document.createElement('div');
                        card.className = 'custom-week-event ' + getEventTypeClass(pl.event);
                        card.style.top = pl.topPx + 'px';
                        card.style.height = pl.heightPx + 'px';
                        card.style.left = pl.leftPct + '%';
                        card.style.width = pl.widthPct + '%';
                        card.innerHTML = '<span class="event-title truncate block">' + (pl.event.title || '').replace(/</g, '&lt;') + '</span><span class="event-time">' + formatEventTime(pl.event).replace(/</g, '&lt;') + '</span>';
                        var regId = (pl.event.extendedProps && pl.event.extendedProps.registrationId) || 0;
                        var startStr = pl.event.startStr || (pl.event.start && pl.event.start.toISOString ? pl.event.start.toISOString() : '');
                        var serviceType = (pl.event.extendedProps && pl.event.extendedProps.serviceType) || '';
                        var status = (pl.event.extendedProps && pl.event.extendedProps.status) || '';
                        var evType = (pl.event.extendedProps && pl.event.extendedProps.type) || '';
                        var pName = (pl.event.extendedProps && pl.event.extendedProps.patientName) || '';
                        var sName = (pl.event.extendedProps && (pl.event.extendedProps.specialistName || pl.event.extendedProps.counsellorName)) || '';
                        card.onclick = function(e) {
                            e.stopPropagation();
                            if (regId) openEmrModal(regId, startStr, serviceType, status, evType, { patientName: pName, specialistName: sName });
                        };
                        col.appendChild(card);
                    }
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
                    var list = Array.isArray(data) ? data : (data && Array.isArray(data.events) ? data.events : []);
                    renderCustomWeekGrid(list);
                })
                .catch(function() { renderCustomWeekGrid([]); });
        }

        function showCustomWeekView() {
            var wrap = document.getElementById('customWeekWrap');
            var cal = document.getElementById('calendar');
            if (wrap) wrap.classList.remove('hidden');
            if (cal) cal.style.display = 'none';
            if (calendar) currentWeekStart = new Date(calendar.getDate());
            var range = getWeekRange(currentWeekStart);
            document.getElementById('customWeekTitle').textContent = range.start.toLocaleDateString('en-US', { month: 'short' }) + ' ' + range.start.getDate() + ' – ' + range.end.getDate() + ', ' + range.start.getFullYear();
            fetchAndRenderCustomWeek();
        }

        function hideCustomWeekView() {
            var wrap = document.getElementById('customWeekWrap');
            var cal = document.getElementById('calendar');
            if (wrap) wrap.classList.add('hidden');
            if (cal) cal.style.display = '';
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
                        var bs = document.getElementById('bookingService');
                        bs.innerHTML = '<option value="">— Select —</option>';
                        (data.service_types || []).forEach(function(s) {
                            var o = document.createElement('option');
                            o.value = s.name;
                            o.dataset.duration = s.duration_mins;
                            o.textContent = s.display_label + ' (' + s.duration_mins + ' min)';
                            bs.appendChild(o);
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
                    }
                });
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
            if (calendar) calendar.refetchEvents();
            if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) fetchAndRenderCustomWeek();
        });
        document.getElementById('filterStaff').addEventListener('change', function() {
            if (calendar) calendar.refetchEvents();
            if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) fetchAndRenderCustomWeek();
        });
        document.getElementById('filterResource').addEventListener('change', function() {
            if (calendar) calendar.refetchEvents();
            if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) fetchAndRenderCustomWeek();
        });

        document.querySelectorAll('.scheduler-tab').forEach(function(btn) {
            btn.addEventListener('click', function() {
                currentView = this.dataset.view;
                document.querySelectorAll('.scheduler-tab').forEach(function(b) {
                    b.classList.remove('tab-active');
                    b.classList.add('text-slate-400');
                });
                this.classList.add('tab-active');
                this.classList.remove('text-slate-400');
                if (calendar) calendar.refetchEvents();
                if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) fetchAndRenderCustomWeek();
            });
        });

        document.getElementById('btnNewBooking').addEventListener('click', function() {
            document.getElementById('bookingStartTime').value = '';
            document.getElementById('bookingModal').classList.remove('hidden');
        });


        document.getElementById('bookingDepartment').addEventListener('change', function() {
            var did = this.value;
            var sel = document.getElementById('bookingStaff');
            sel.innerHTML = '<option value="">— Select —</option>';
            (options.dept_staff[did] || []).forEach(function(s) {
                var o = document.createElement('option');
                o.value = s.staff_id;
                o.textContent = s.full_name;
                sel.appendChild(o);
            });
        });

        document.getElementById('bookingService').addEventListener('change', function() {
            var opt = this.options[this.selectedIndex];
            if (opt && opt.dataset.duration) document.getElementById('bookingDuration').value = opt.dataset.duration;
        });

        document.getElementById('bookingForm').addEventListener('submit', function(e) {
            e.preventDefault();
            var start = document.getElementById('bookingStartTime').value;
            if (!start && calendar) {
                var d = calendar.getDate();
                start = FullCalendar.formatDate(d, { hour: '2-digit', minute: '2-digit', hour12: false });
                var dateStr = FullCalendar.formatDate(d, { year: 'numeric', month: '2-digit', day: '2-digit' });
                start = dateStr + ' ' + start + ':00';
            }
            if (!start) start = new Date().toISOString().slice(0, 19).replace('T', ' ');
            var fd = new FormData(this);
            fd.set('start_time', start);
            fd.set('department_id', document.getElementById('bookingDepartment').value || 0);
            if (!fd.get('resource_id') || fd.get('resource_id') === '') fd.set('resource_id', '0');
            fetch('create_appointment.php', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.ok) {
                        closeBookingModal();
                        if (calendar) calendar.refetchEvents();
                        alert('Appointment created.');
                    } else {
                        alert(data.message || 'Failed to create appointment.');
                    }
                })
                .catch(function() { alert('Request failed.'); });
        });

        function closeBookingModal() {
            document.getElementById('bookingModal').classList.add('hidden');
        }
        function closeEmrModal() {
            document.getElementById('emrModal').classList.add('hidden');
        }
        window.closeBookingModal = closeBookingModal;
        window.closeEmrModal = closeEmrModal;

        document.querySelectorAll('#bookingModal .js-close-booking').forEach(function(el) {
            el.addEventListener('click', function(e) { e.preventDefault(); closeBookingModal(); });
        });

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
            html += '<div class="rounded-xl border border-slate-600 bg-slate-700/50 p-3"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Patient</p><p class="text-white font-semibold">' + (patientName || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-600 bg-slate-700/50 p-3"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Patient ID</p><p class="text-white font-semibold">' + (patientId || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-600 bg-slate-700/50 p-3"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Therapist</p><p class="text-white font-semibold">' + (therapist || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-600 bg-slate-700/50 p-3"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Date</p><p class="text-white font-semibold">' + (dateStr || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-600 bg-slate-700/50 p-3"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Time</p><p class="text-white font-semibold">' + (timeStr || '—').replace(/</g, '&lt;') + '</p></div>';
            html += '<div class="rounded-xl border border-slate-600 bg-slate-700/50 p-3"><p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Status</p><p><span class="inline-block px-3 py-1 rounded-full text-xs font-semibold ' + statusClass + '">' + (statusVal || 'Scheduled').replace(/</g, '&lt;') + '</span></p></div>';
            html += '</div>';
            return html;
        }

        window.openEmrModal = function(regId, startStr, serviceType, status, eventType, eventProps) {
            eventProps = eventProps || {};
            var patientNameFromEvent = eventProps.patientName || '';
            var specialistNameFromEvent = eventProps.specialistName || '';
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
                            html += '<div class="mt-4 p-3 rounded-xl border border-slate-600 bg-slate-700/50"><p class="text-slate-400 text-xs font-medium mb-1">Package</p><p class="text-slate-300">' + (data.package.package_name || '—') + '</p>';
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

        function setViewBtnActive(viewName) {
            var map = { viewMonth: 'dayGridMonth', viewWeek: 'timeGridWeek', viewDay: 'timeGridDay' };
            ['viewMonth', 'viewWeek', 'viewDay'].forEach(function(id, idx) {
                var btn = document.getElementById(id);
                if (!btn) return;
                var isActive = map[id] === viewName;
                var borderClass = idx < 2 ? ' border-r border-slate-700/50' : '';
                btn.className = 'view-mode-btn px-4 py-1.5 transition-colors' + borderClass + ' ' + (isActive ? 'bg-blue-600/20 text-blue-400' : 'text-slate-400 hover:bg-slate-700/50');
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            loadOptions();
            var calendarEl = document.getElementById('calendar');
            calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'timeGridWeek',
                timeZone: 'local',
                headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay' },
                slotMinTime: '06:00:00',
                slotMaxTime: '21:00:00',
                allDaySlot: false,
                nowIndicator: true,
                editable: canDrag,
                dayHeaderContent: function(arg) {
                    var d = arg.date;
                    var now = new Date();
                    var isToday = d.getDate() === now.getDate() && d.getMonth() === now.getMonth() && d.getFullYear() === now.getFullYear();
                    var label = calendar.formatDate(d, { weekday: 'short', month: 'numeric', day: 'numeric' });
                    var cls = isToday ? ' bg-blue-600/20 text-blue-400 rounded px-2 py-1 font-medium' : '';
                    return { html: '<div class="font-medium text-slate-300' + cls + '">' + label + '</div>' };
                },
                datesSet: function(arg) {
                    setViewBtnActive(arg.view.type);
                },
                eventContent: function(arg) {
                    var timeStr = '';
                    if (arg.event.start && arg.event.end) {
                        var s = arg.event.start, e = arg.event.end;
                        timeStr = (s.getHours() % 12 || 12) + ':' + (s.getMinutes() < 10 ? '0' : '') + s.getMinutes() + (s.getHours() < 12 ? ' AM' : ' PM') + ' - ' + (e.getHours() % 12 || 12) + ':' + (e.getMinutes() < 10 ? '0' : '') + e.getMinutes() + (e.getHours() < 12 ? ' AM' : ' PM');
                    }
                    var wrap = document.createElement('div');
                    wrap.className = 'flex flex-col gap-0.5 overflow-hidden';
                    var t = document.createElement('span');
                    t.className = 'fc-event-title font-semibold text-sm truncate';
                    t.textContent = arg.event.title || '';
                    wrap.appendChild(t);
                    if (timeStr) {
                        var sub = document.createElement('span');
                        sub.className = 'text-xs opacity-90 truncate';
                        sub.textContent = timeStr;
                        wrap.appendChild(sub);
                    }
                    return { domNodes: [wrap] };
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
                            var list = Array.isArray(data) ? data : (data && Array.isArray(data.events) ? data.events : []);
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
                    if (regId) openEmrModal(regId, arg.event.startStr, ep.serviceType || '', ep.status || '', ep.type || '', { patientName: ep.patientName, specialistName: ep.specialistName || ep.counsellorName });
                },
                dateClick: function(arg) {
                    var s = arg.dateStr;
                    if (s.indexOf('T') !== -1) s = s.replace('T', ' ').slice(0, 19);
                    document.getElementById('bookingStartTime').value = s;
                    document.getElementById('bookingModal').classList.remove('hidden');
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
                                alert(data.message || 'Could not reschedule');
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
                                alert(data.message || 'Could not update');
                            }
                        })
                        .catch(function() { arg.revert(); });
                },
            });
            calendar.render();
            calendar.refetchEvents();

            currentWeekStart = new Date(calendar.getDate());
            showCustomWeekView();

            var refreshBtn = document.getElementById('calRefresh');
            if (refreshBtn) refreshBtn.addEventListener('click', function() {
                if (calendar) calendar.refetchEvents();
                if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) {
                    fetchAndRenderCustomWeek();
                }
            });
            window.addEventListener('focus', function() {
                if (calendar) calendar.refetchEvents();
                if (document.getElementById('customWeekWrap') && !document.getElementById('customWeekWrap').classList.contains('hidden')) {
                    fetchAndRenderCustomWeek();
                }
            });

            document.getElementById('viewModeBar').addEventListener('click', function(e) {
                var btn = e.target.closest('button[data-fc-view]');
                if (!btn || !calendar) return;
                e.preventDefault();
                var view = btn.getAttribute('data-fc-view');
                if (view === 'timeGridWeek') {
                    setViewBtnActive('timeGridWeek');
                    currentWeekStart = new Date(calendar.getDate());
                    showCustomWeekView();
                } else {
                    hideCustomWeekView();
                    if (view) {
                        calendar.changeView(view);
                        setViewBtnActive(view);
                    }
                }
            });

            document.getElementById('customWeekPrev').addEventListener('click', function() {
                if (!currentWeekStart) return;
                currentWeekStart.setDate(currentWeekStart.getDate() - 7);
                currentWeekStart = new Date(currentWeekStart);
                if (calendar) calendar.gotoDate(currentWeekStart);
                var range = getWeekRange(currentWeekStart);
                document.getElementById('customWeekTitle').textContent = range.start.toLocaleDateString('en-US', { month: 'short' }) + ' ' + range.start.getDate() + ' – ' + range.end.getDate() + ', ' + range.start.getFullYear();
                fetchAndRenderCustomWeek();
            });
            document.getElementById('customWeekNext').addEventListener('click', function() {
                if (!currentWeekStart) return;
                currentWeekStart.setDate(currentWeekStart.getDate() + 7);
                currentWeekStart = new Date(currentWeekStart);
                if (calendar) calendar.gotoDate(currentWeekStart);
                var range = getWeekRange(currentWeekStart);
                document.getElementById('customWeekTitle').textContent = range.start.toLocaleDateString('en-US', { month: 'short' }) + ' ' + range.start.getDate() + ' – ' + range.end.getDate() + ', ' + range.start.getFullYear();
                fetchAndRenderCustomWeek();
            });
            document.getElementById('customWeekToday').addEventListener('click', function() {
                currentWeekStart = new Date();
                if (calendar) calendar.today();
                var range = getWeekRange(currentWeekStart);
                document.getElementById('customWeekTitle').textContent = range.start.toLocaleDateString('en-US', { month: 'short' }) + ' ' + range.start.getDate() + ' – ' + range.end.getDate() + ', ' + range.start.getFullYear();
                fetchAndRenderCustomWeek();
            });

            document.getElementById('moreModalClose').addEventListener('click', closeMoreModal);
            document.getElementById('moreModalBackdrop').addEventListener('click', closeMoreModal);
        });

    })();
    </script>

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
</body>
</html>




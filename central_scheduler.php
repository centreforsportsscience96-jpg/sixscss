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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Calendar – Central Scheduler</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
    <style>
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: #0F172A; }
        ::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #475569; }
        .fc-theme-standard td, .fc-theme-standard th, .fc-theme-standard .fc-scrollgrid { border-color: #334155; }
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
    <aside class="w-64 bg-slate-900/50 border-r border-slate-800/60 flex flex-col flex-shrink-0 backdrop-blur-xl z-20 hidden md:flex">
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

        <!-- Calendar Grid (FullCalendar renders here) -->
        <div class="flex-1 overflow-auto bg-[#0F172A] relative p-4">
            <div class="flex flex-wrap items-center gap-4 text-xs text-slate-500 mb-3">
                <span class="font-semibold text-slate-400">Legend</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#2563eb]"></span>Appointment</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#059669]"></span>Allotted</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#7c3aed]"></span>Counselling</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#4b5563]"></span>Completed</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[#dc2626]"></span>No-show</span>
            </div>
            <div id="calendar" class="h-[calc(100%-2.5rem)] min-h-[500px] bg-slate-800/20 rounded-xl border border-slate-700/50"></div>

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
            <div class="relative bg-slate-800 border border-slate-600 rounded-2xl shadow-xl w-full max-w-md">
                <div class="p-4 border-b border-slate-700 flex justify-between items-center">
                    <h2 class="text-lg font-bold text-white">Appointment details</h2>
                    <button type="button" onclick="closeEmrModal()" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <div id="emrContent" class="p-4 space-y-3 text-sm">
                    <p class="text-slate-500">Loading…</p>
                </div>
                <div class="p-4 border-t border-slate-700 flex justify-end gap-2">
                    <a id="emrOpenNotes" href="#" target="_blank" class="px-4 py-2 bg-green-600 hover:bg-green-500 text-white rounded-lg font-medium inline-block">Open Medical Record / Notes</a>
                    <button type="button" onclick="closeEmrModal()" class="px-4 py-2 rounded-lg border border-slate-600 text-slate-300 hover:bg-slate-700">Close</button>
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
        });
        document.getElementById('filterStaff').addEventListener('change', function() { if (calendar) calendar.refetchEvents(); });
        document.getElementById('filterResource').addEventListener('change', function() { if (calendar) calendar.refetchEvents(); });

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

        window.openEmrModal = function(regId, startStr, serviceType, status, eventType) {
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
                        html += '<p class="text-white font-medium">' + (data.athlete.full_name || '—') + '</p>';
                        html += '<p class="text-slate-400">Email: ' + (data.athlete.email || '—') + '</p>';
                        html += '<p class="text-slate-400">Phone: ' + (data.athlete.phone || '—') + '</p>';
                        if (data.package) {
                            html += '<div class="mt-3 p-3 bg-slate-700/50 rounded-lg"><p class="text-slate-300 font-medium">Package: ' + (data.package.package_name || '—') + '</p>';
                            if (data.package.physio_total > 0) html += '<p class="text-slate-400 text-xs">Physio: ' + data.package.physio_remaining + '/' + data.package.physio_total + ' left</p>';
                            if (data.package.snc_total > 0) html += '<p class="text-slate-400 text-xs">S&C: ' + data.package.snc_remaining + '/' + data.package.snc_total + ' left</p>';
                            if (data.package.psych_total > 0) html += '<p class="text-slate-400 text-xs">Psych: ' + data.package.psych_remaining + '/' + data.package.psych_total + ' left</p>';
                            html += '</div>';
                        }
                    } else {
                        html = '<p class="text-slate-500">Could not load athlete info.</p>';
                    }
                    document.getElementById('emrContent').innerHTML = html;
                })
                .catch(function() {
                    document.getElementById('emrContent').innerHTML = '<p class="text-red-400">Error loading info.</p>';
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
                    if (regId) openEmrModal(regId, arg.event.startStr, ep.serviceType || '', ep.status || '', ep.type || '');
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

            var refreshBtn = document.getElementById('calRefresh');
            if (refreshBtn) refreshBtn.addEventListener('click', function() { calendar.refetchEvents(); });
            window.addEventListener('focus', function() { if (calendar) calendar.refetchEvents(); });

            document.getElementById('viewModeBar').addEventListener('click', function(e) {
                var btn = e.target.closest('button[data-fc-view]');
                if (!btn || !calendar) return;
                e.preventDefault();
                var view = btn.getAttribute('data-fc-view');
                if (view) calendar.changeView(view);
            });
        });
    })();
    </script>
</body>
</html>




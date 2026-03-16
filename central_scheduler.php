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
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
    <style>
        body { background: #0f172a; color: #e2e8f0; font-family: ui-sans-serif, system-ui, sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 3px; }
        .fc-theme-standard td, .fc-theme-standard th, .fc-theme-standard .fc-scrollgrid { border-color: #334155; }
        .fc .fc-button-primary { background: #2563eb; border-color: #2563eb; }
        .fc .fc-button-primary:hover { background: #1d4ed8; }
        .fc .fc-col-header-cell-cushion, .fc .fc-daygrid-day-number { color: #94a3b8; text-decoration: none; }
        .fc-day-today { background: rgba(37, 99, 235, 0.08) !important; }
        .fc-timegrid-slot-label { color: #64748b; }
        .fc-event { cursor: pointer; }
        .tab-active { background: rgba(37, 99, 235, 0.2); border-color: #3b82f6; color: #93c5fd; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-56 bg-slate-900 border-r border-slate-700 flex flex-col flex-shrink-0 min-h-0 overflow-hidden hidden md:flex">
        <div class="p-4 border-b border-slate-700">
            <div class="font-bold text-slate-100 flex items-center gap-2"><span class="text-blue-400">📅</span> Live Calendar</div>
            <p class="text-xs text-slate-500 mt-1"><?php echo htmlspecialchars($active_role); ?></p>
        </div>
        <div class="p-3 space-y-3 flex-1 min-h-0 overflow-y-auto">
            <div>
                <label class="block text-xs font-medium text-slate-400 uppercase tracking-wider mb-2">Department</label>
                <select id="filterDepartment" class="w-full px-3 py-2 bg-slate-800 border border-slate-600 rounded-lg text-slate-200 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                    <option value="">All</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-400 uppercase tracking-wider mb-2">Specialist</label>
                <select id="filterStaff" class="w-full px-3 py-2 bg-slate-800 border border-slate-600 rounded-lg text-slate-200 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                    <option value="">All</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-400 uppercase tracking-wider mb-2">Equipment / Room</label>
                <select id="filterResource" class="w-full px-3 py-2 bg-slate-800 border border-slate-600 rounded-lg text-slate-200 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                    <option value="">All</option>
                </select>
            </div>
        </div>
        <div class="p-3 border-t border-slate-700">
            <a href="<?php echo in_array($active_role, ['Super Admin'], true) ? 'super_admin_dashboard.php' : (in_array($active_role, ['Admin', 'Frontdesk'], true) ? 'admin_dashboard.php' : 'specialist_dashboard.php'); ?>" class="block text-center py-2 text-slate-400 hover:text-white text-sm">← Back</a>
            <a href="login.html" class="block text-center py-2 text-red-400 hover:text-red-300 text-sm mt-1">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-slate-800 border-b border-slate-700 px-4 py-3 flex flex-wrap items-center justify-between gap-2 flex-shrink-0">
            <div class="flex items-center gap-3">
                <h1 class="text-xl font-bold text-white">Central Scheduler</h1>
                <div class="flex rounded-lg border border-slate-600 overflow-hidden">
                    <button type="button" id="tabMine" class="scheduler-tab tab-active px-4 py-2 text-sm font-medium" data-view="mine">My Schedule</button>
                    <button type="button" id="tabDept" class="scheduler-tab px-4 py-2 text-sm font-medium text-slate-400 hover:text-white" data-view="department">Department View</button>
                    <button type="button" id="tabMaster" class="scheduler-tab px-4 py-2 text-sm font-medium text-slate-400 hover:text-white" data-view="master">Clinic Master View</button>
                </div>
            </div>
            <button type="button" id="btnNewBooking" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white text-sm font-medium rounded-lg transition">+ New Booking</button>
        </header>

        <div class="flex-1 overflow-hidden p-4 space-y-3">
            <div class="flex flex-wrap items-center gap-3 text-xs text-slate-400">
                <span class="font-semibold mr-1">Legend:</span>
                <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-[#2563eb]"></span>Scheduled</span>
                <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-[#4b5563]"></span>Completed</span>
                <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-[#dc2626]"></span>No-show</span>
            </div>
            <div id="calendar" class="h-full min-h-[600px] bg-slate-800 rounded-xl border border-slate-700 p-2"></div>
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

        function buildEventsUrl() {
            var params = new URLSearchParams();
            params.set('view', currentView);
            var sid = document.getElementById('filterStaff').value;
            var did = document.getElementById('filterDepartment').value;
            var rid = document.getElementById('filterResource').value;
            if (sid) params.set('staff_id', sid);
            if (did) params.set('department_id', did);
            if (rid) params.set('resource_id', rid);
            return 'fetch_calendar_events.php?' + params.toString();
        }

        function loadOptions() {
            fetch('get_scheduler_options.php')
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.ok) {
                        options = data;
                        var fd = document.getElementById('filterDepartment');
                        fd.innerHTML = '<option value="">All</option>';
                        data.departments.forEach(function(d) {
                            var o = document.createElement('option');
                            o.value = d.id;
                            o.textContent = d.name;
                            fd.appendChild(o);
                        });
                        var fr = document.getElementById('filterResource');
                        fr.innerHTML = '<option value="">All</option>';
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
            fs.innerHTML = '<option value="">All</option>';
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
                events: function(info, successCallback, failureCallback) {
                    fetch(buildEventsUrl())
                        .then(function(r) { return r.json(); })
                        .then(successCallback)
                        .catch(failureCallback);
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
        });
    })();
    </script>
</body>
</html>

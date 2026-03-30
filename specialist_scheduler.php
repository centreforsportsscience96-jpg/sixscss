<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Specialist';
$nav_active = 'scheduler';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$can_mentor = false;
$has_internship_coordinator_permission = false;
$is_hod = false;
$hod_department_name = '';
$hod_department_id = 0;
$my_staff_id = 0;
$hod_dept_specialists = [];

if ($user_id > 0) {
    $servername = "localhost";
    $username = "ilitmysport_admin";
    $password = "CSSsixs@123";
    $dbname = "ilitmysport_sportdb";
    $conn = new mysqli($servername, $username, $password, $dbname);
    if (!$conn->connect_error) {
        $perm_res = $conn->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = $user_id");
        if ($perm_res) {
            while ($row = $perm_res->fetch_assoc()) {
                if ($row['name'] === 'mentor') $can_mentor = true;
                if ($row['name'] === 'internship_coordinator') $has_internship_coordinator_permission = true;
            }
        }

        $stmt = $conn->prepare("SELECT u.is_hod, u.department_id, d.name AS dept_name FROM users u LEFT JOIN departments d ON u.department_id = d.id WHERE u.id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            if ($stmt->execute()) {
                $hodFlag = null;
                $deptId = null;
                $deptName = null;
                $stmt->bind_result($hodFlag, $deptId, $deptName);
                if ($stmt->fetch()) {
                    $is_hod = !empty($hodFlag);
                    $hod_department_id = (int) $deptId;
                    $hod_department_name = (string) ($deptName ?? '');
                }
            }
            $stmt->close();
        }

        $stf = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
        if ($stf) {
            $stf->bind_param("i", $user_id);
            if ($stf->execute()) {
                $sid = null;
                $stf->bind_result($sid);
                if ($stf->fetch()) {
                    $my_staff_id = (int) $sid;
                }
            }
            $stf->close();
        }

        if ($is_hod && $hod_department_id > 0) {
            $st = $conn->prepare("SELECT s.staff_id, s.full_name, s.user_id FROM staff s INNER JOIN users u ON u.id = s.user_id WHERE u.role = 'Specialist' AND u.department_id = ? ORDER BY s.full_name ASC");
            if ($st) {
                $st->bind_param("i", $hod_department_id);
                if ($st->execute()) {
                    $bsid = null;
                    $bfn = null;
                    $buid = null;
                    $st->bind_result($bsid, $bfn, $buid);
                    while ($st->fetch()) {
                        $hod_dept_specialists[] = [
                            'staff_id' => (int) $bsid,
                            'full_name' => (string) $bfn,
                            'user_id' => (int) $buid,
                        ];
                    }
                }
                $st->close();
            }
        }

        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title><?php echo !empty($is_hod) ? 'HOD scheduler' : 'My Schedule'; ?> | Specialist</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js'></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        @supports (padding-top: env(safe-area-inset-top)) {
            body { padding-top: env(safe-area-inset-top); padding-bottom: env(safe-area-inset-bottom); padding-left: env(safe-area-inset-left); padding-right: env(safe-area-inset-right); }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Specialist Sidebar Include -->
    <?php
    $nav_active = 'scheduler';
    require __DIR__ . '/includes/specialist_sidebar.php';
    ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <!-- Header -->
        <header class="bg-transparent z-10 relative p-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight"><?php echo !empty($is_hod) ? 'HOD scheduler' : 'My Schedule'; ?></h1>
                    <p class="text-[0.65rem] font-bold text-slate-400 uppercase tracking-widest mt-1">
                        Clinic blocks &amp; availability <?php if ($is_hod): ?> <span class="text-blue-600 ml-1 font-black">(<?php echo htmlspecialchars($hod_department_name); ?> HOD)</span><?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-4 w-full sm:w-auto">
                <?php if ($is_hod): ?>
                <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto sm:items-center">
                    <div class="w-full sm:min-w-[220px] sm:max-w-xs">
                        <label for="hodSpecialistFilter" class="block text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest mb-1">Specialist</label>
                        <select id="hodSpecialistFilter" class="w-full pl-3 pr-9 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:border-blue-500 focus:ring-blue-500/20 bg-white shadow-sm appearance-none cursor-pointer">
                            <option value="">All specialists (department)</option>
                            <?php foreach ($hod_dept_specialists as $spec): ?>
                            <option value="<?php echo (int) $spec['staff_id']; ?>"><?php echo htmlspecialchars($spec['full_name']); ?><?php echo ((int) $spec['user_id'] === $user_id) ? ' (me)' : ''; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="w-full sm:w-64">
                        <label for="patientFilter" class="block text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest mb-1">Athlete</label>
                        <div class="relative">
                            <input type="text" id="patientFilter" placeholder="Filter by athlete name..." class="pl-9 pr-4 py-2 w-full rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:border-blue-500 bg-white shadow-sm" autocomplete="off">
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <a href="specialist_dashboard.php" class="bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-6 py-2.5 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all flex items-center justify-center gap-2 flex-shrink-0">&#8592; Workspace</a>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="bg-white/90 backdrop-blur-2xl border border-white/60 rounded-[2rem] shadow-sm p-6 animate-in">
                <div id='calendar'></div>
            </div>
        </div>
    </main>

    <!-- Session allocation detail / cancel (must match CANCELLATION_CUTOFF_MINS_BEFORE_START in includes/scheduling_buffer_rules.php) -->
    <div id="allocationModal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6 border border-slate-200">
            <h3 id="allocationModalTitle" class="text-lg font-bold text-slate-800">Session</h3>
            <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-1.5 text-sm text-slate-700">
                <p><span class="font-semibold text-slate-800">Athlete:</span> <span id="allocationAthleteName">—</span></p>
                <p><span class="font-semibold text-slate-800">Assigned Specialist:</span> <span id="allocationSpecialistName">—</span></p>
                <p><span class="font-semibold text-slate-800">Department:</span> <span id="allocationDepartmentName">—</span></p>
                <p><span class="font-semibold text-slate-800">Slot Date:</span> <span id="allocationSlotDate">—</span></p>
                <p><span class="font-semibold text-slate-800">Slot Time:</span> <span id="allocationSlotTime">—</span></p>
            </div>
            <p id="allocationModalMeta" class="text-sm text-slate-600 mt-2"></p>
            <p id="allocationModalExpired" class="text-xs text-red-600 mt-2 hidden"></p>
            <div class="mt-6 flex flex-wrap gap-2 justify-end">
                <button type="button" id="allocationModalClose" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 font-semibold text-sm hover:bg-slate-50">Close</button>
                <button type="button" id="allocationModalCancel" class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-500 text-white font-semibold text-sm disabled:opacity-50 disabled:cursor-not-allowed">Cancel session</button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            /** Same as central_scheduler / cancel_session_allocation.php */
            var CANCEL_CUTOFF_MINS_BEFORE_START = <?php echo (int) (defined('CANCELLATION_CUTOFF_MINS_BEFORE_START') ? CANCELLATION_CUTOFF_MINS_BEFORE_START : 51); ?>;

            function eventStartDate(infoEvent) {
                if (!infoEvent) return null;
                if (infoEvent.start) {
                    return infoEvent.start instanceof Date ? infoEvent.start : new Date(infoEvent.start);
                }
                return null;
            }

            function canCancelByTimeCutoff(startDate) {
                if (!startDate || isNaN(startDate.getTime())) return false;
                var deadline = new Date(startDate.getTime() - CANCEL_CUTOFF_MINS_BEFORE_START * 60000);
                return new Date() <= deadline;
            }

            function formatDeadline(startDate) {
                if (!startDate) return '—';
                var d = new Date(startDate.getTime() - CANCEL_CUTOFF_MINS_BEFORE_START * 60000);
                var h = d.getHours(), m = d.getMinutes();
                var am = h < 12;
                h = h % 12;
                if (h === 0) h = 12;
                return h + ':' + (m < 10 ? '0' : '') + m + ' ' + (am ? 'AM' : 'PM');
            }

            var allocationModal = document.getElementById('allocationModal');
            var allocationModalTitle = document.getElementById('allocationModalTitle');
            var allocationModalMeta = document.getElementById('allocationModalMeta');
            var allocationModalExpired = document.getElementById('allocationModalExpired');
            var allocationDeadlineLabel = document.getElementById('allocationDeadlineLabel');
            var allocationModalCancel = document.getElementById('allocationModalCancel');
            var allocationModalClose = document.getElementById('allocationModalClose');
            var allocationAthleteName = document.getElementById('allocationAthleteName');
            var allocationSpecialistName = document.getElementById('allocationSpecialistName');
            var allocationDepartmentName = document.getElementById('allocationDepartmentName');
            var allocationSlotDate = document.getElementById('allocationSlotDate');
            var allocationSlotTime = document.getElementById('allocationSlotTime');
            var pendingAllocation = null;

            function closeAllocationModal() {
                if (allocationModal) allocationModal.classList.add('hidden');
                pendingAllocation = null;
            }

            if (allocationModalClose) allocationModalClose.addEventListener('click', closeAllocationModal);
            if (allocationModal) allocationModal.addEventListener('click', function(e) {
                if (e.target === allocationModal) closeAllocationModal();
            });

            if (allocationModalCancel) allocationModalCancel.addEventListener('click', function() {
                if (!pendingAllocation || !pendingAllocation.registrationId) return;
                allocationModalCancel.disabled = true;
                var fd = new FormData();
                fd.append('registration_id', pendingAllocation.registrationId);
                fetch('cancel_session_allocation.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        allocationModalCancel.disabled = false;
                        if (data.ok) {
                            closeAllocationModal();
                            if (window.calendarRef) window.calendarRef.refetchEvents();
                        } else {
                            alert(data.message || 'Could not cancel');
                        }
                    })
                    .catch(function() {
                        allocationModalCancel.disabled = false;
                        alert('Network error');
                    });
            });

            var calendarEl = document.getElementById('calendar');
            var allEventsCache = null;
            var allEventsCacheKey = '';
            
            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'timeGridWeek',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                slotMinTime: '06:00:00',
                slotMaxTime: '21:00:00',
                allDaySlot: true,
                nowIndicator: true,
                height: 'auto',
                contentHeight: 680,
                events: function(info, successCallback, failureCallback) {
                    function applyFilter(data) {
                        var patientFilter = document.getElementById('patientFilter') ? document.getElementById('patientFilter').value.toLowerCase().trim() : '';
                        if (!patientFilter) return data;
                        return data.filter(function(e) {
                            if (e.extendedProps && e.extendedProps.type === 'approved_leave') return true;
                            return e.title && e.title.toLowerCase().includes(patientFilter);
                        });
                    }
                    function specialistFilterQuery() {
                        var sel = document.getElementById('hodSpecialistFilter');
                        if (!sel || !sel.value) return '';
                        return '?filter_staff_id=' + encodeURIComponent(sel.value);
                    }
                    var cacheKey = specialistFilterQuery();
                    if (allEventsCache !== null && allEventsCacheKey === cacheKey) {
                        successCallback(applyFilter(allEventsCache));
                    } else {
                        fetch('fetch_events_specialist.php' + cacheKey)
                            .then(function(r) { return r.json(); })
                            .then(function(data) {
                                allEventsCache = data;
                                allEventsCacheKey = cacheKey;
                                successCallback(applyFilter(data));
                            })
                            .catch(function(e) {
                                console.error('Error fetching events', e);
                                failureCallback(e);
                            });
                    }
                },
                eventClick: function(info) {
                    info.jsEvent.preventDefault();
                    var ep = info.event.extendedProps || {};
                    var t = ep.type || '';
                    if (t === 'allotted' && ep.registrationId) {
                        var deptName = String(ep.departmentName || '').toLowerCase();
                        if (deptName.indexOf('physio') !== -1) {
                            var qs = '?registration_id=' + encodeURIComponent(ep.registrationId);
                            window.location.href = 'specialist_clinical_workspace.php' + qs;
                            return;
                        }
                        var startD = eventStartDate(info.event);
                        var canTime = canCancelByTimeCutoff(startD);
                        pendingAllocation = { registrationId: ep.registrationId };
                        if (allocationModalTitle) allocationModalTitle.textContent = ep.patientName || info.event.title || 'Session';
                        if (allocationModalMeta) {
                            var range = '';
                            if (info.event.start) {
                                var s = info.event.start;
                                if (typeof s === 'string') s = new Date(s);
                                var e = info.event.end;
                                if (typeof e === 'string') e = new Date(e);
                                if (s && !isNaN(s.getTime())) {
                                    range = s.toLocaleString(undefined, { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
                                    if (e && !isNaN(e.getTime())) range += ' – ' + e.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
                                }
                            }
                            allocationModalMeta.textContent = range || 'Allotted session';
                        }
                        if (allocationAthleteName) allocationAthleteName.textContent = ep.patientName || info.event.title || '—';
                        if (allocationSpecialistName) allocationSpecialistName.textContent = ep.specialistName || '—';
                        if (allocationDepartmentName) allocationDepartmentName.textContent = ep.departmentName || '—';
                        if (allocationSlotDate || allocationSlotTime) {
                            var sDate = info.event.start ? new Date(info.event.start) : null;
                            var eDate = info.event.end ? new Date(info.event.end) : null;
                            if (allocationSlotDate) allocationSlotDate.textContent = (sDate && !isNaN(sDate.getTime())) ? sDate.toLocaleDateString(undefined, { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric' }) : '—';
                            if (allocationSlotTime) {
                                if (sDate && !isNaN(sDate.getTime())) {
                                    var startLabel = sDate.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
                                    var endLabel = (eDate && !isNaN(eDate.getTime())) ? eDate.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }) : '';
                                    allocationSlotTime.textContent = endLabel ? (startLabel + ' – ' + endLabel) : startLabel;
                                } else {
                                    allocationSlotTime.textContent = '—';
                                }
                            }
                        }
                        if (allocationDeadlineLabel) allocationDeadlineLabel.textContent = formatDeadline(startD);
                        if (allocationModalExpired) {
                            if (!canTime) {
                                allocationModalExpired.classList.remove('hidden');
                                allocationModalExpired.textContent = 'Cancellation deadline has passed for this session (must cancel on or before ' + formatDeadline(startD) + ').';
                            } else {
                                allocationModalExpired.classList.add('hidden');
                                allocationModalExpired.textContent = '';
                            }
                        }
                        if (allocationModalCancel) allocationModalCancel.disabled = !canTime;
                        if (allocationModal) allocationModal.classList.remove('hidden');
                        return;
                    }
                    if (t === 'approved_leave') {
                        alert('Approved leave' + (ep.leaveType ? ' (' + ep.leaveType + ')' : '') + '.');
                        return;
                    }
                    alert(t === 'schedule_block' ? 'Availability / clinic block (not an allotted patient session).' : ('Event: ' + info.event.title));
                }
            });
            calendar.render();
            window.calendarRef = calendar;
            
            var pcFilter = document.getElementById('patientFilter');
            if (pcFilter) {
                pcFilter.addEventListener('input', function() {
                    calendar.refetchEvents();
                });
            }
            var hodSpecFilter = document.getElementById('hodSpecialistFilter');
            if (hodSpecFilter) {
                hodSpecFilter.addEventListener('change', function() {
                    allEventsCache = null;
                    allEventsCacheKey = '';
                    calendar.refetchEvents();
                });
            }
        });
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

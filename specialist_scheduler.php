<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Specialist';
$nav_active = 'scheduler';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$can_mentor = false;
$has_internship_coordinator_permission = false;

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
    <title>My Schedule | Specialist</title>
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

    <!-- Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>

    <!-- Combined Sidebar -->
    <aside id="mobile-sidebar" class="w-64 bg-white/80 backdrop-blur-2xl border-r border-white/50 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-8 border-b border-white/50">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-[#005af5] rounded-xl flex items-center justify-center text-white font-black text-xl shadow-lg shadow-blue-500/20">C</div>
                <div>
                    <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Centre for Sports Science</p>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($active_role); ?></p>
                </div>
            </div>
        </div>

        <nav class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
            <?php if ($has_internship_coordinator_permission): ?>
            <a href="internship_coordinator.php" class="flex items-center gap-3 px-4 py-3 text-amber-600 hover:text-amber-700 hover:bg-amber-50 font-bold rounded-xl border border-amber-200 transition-all text-sm mb-4">
                🎓 Internship Coordinator
            </a>
            <?php endif; ?>

            <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Main Menu</p>
            <a href="specialist_dashboard.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                🏠 Workspace
            </a>
            <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                👤 My Profile
            </a>
            <a href="specialist_attendance.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                📋 My Attendance
            </a>
            <a href="specialist_scheduler.php" class="flex items-center gap-3 px-4 py-3 bg-blue-100 text-blue-600 font-bold rounded-xl transition-all text-sm">
                📅 My Schedule
            </a>
            <?php if ($can_mentor): ?>
            <a href="specialist_interns.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                🎓 Interns
            </a>
            <?php endif; ?>
        </nav>

        <div class="p-6 border-t border-white/50">
            <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <!-- Header -->
        <header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">My Schedule</h1>
                    <p class="text-[0.65rem] font-bold text-slate-400 uppercase tracking-widest mt-1">Clinic blocks &amp; availability</p>
                </div>
            </div>
            <a href="specialist_dashboard.php" class="bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-6 py-2.5 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all flex items-center gap-2">&#8592; Workspace</a>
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
            <p id="allocationModalMeta" class="text-sm text-slate-600 mt-2"></p>
            <p id="allocationModalRule" class="text-xs text-slate-500 mt-3 leading-relaxed">You may cancel on or before <strong id="allocationDeadlineLabel">—</strong> (<?php echo (int) (defined('CANCELLATION_CUTOFF_MINS_BEFORE_START') ? CANCELLATION_CUTOFF_MINS_BEFORE_START : 51); ?> minutes before session start). The X−1−20 buffer rule is also checked on the server.</p>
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
            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'timeGridWeek',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                slotMinTime: '06:00:00',
                slotMaxTime: '21:00:00',
                allDaySlot: false,
                nowIndicator: true,
                height: 'auto',
                contentHeight: 680,
                events: 'fetch_events_specialist.php',
                eventClick: function(info) {
                    info.jsEvent.preventDefault();
                    var ep = info.event.extendedProps || {};
                    var t = ep.type || '';
                    if (t === 'allotted' && ep.registrationId) {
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
                    alert(t === 'schedule_block' ? 'Availability / clinic block (not an allotted patient session).' : ('Event: ' + info.event.title));
                }
            });
            calendar.render();
            window.calendarRef = calendar;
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

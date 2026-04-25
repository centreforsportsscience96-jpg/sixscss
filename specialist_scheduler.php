<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$active_role = rbac_session_effective_role();
$nav_active = 'scheduler';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$is_super_user_specialist_view = function_exists('rbac_is_super_user_specialist_view') && rbac_is_super_user_specialist_view();
$forced_hod_department_id = $is_super_user_specialist_view
    ? (int)($_GET['hod_department_id'] ?? ($_SESSION['super_user_hod_department_id'] ?? 0))
    : 0;
$can_mentor = false;
$has_internship_coordinator_permission = false;
$is_hod = false;
$hod_department_name = '';
$hod_department_id = 0;
$my_staff_id = 0;
$hod_dept_specialists = [];
$hod_department_options = [];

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

        if ($is_super_user_specialist_view && $forced_hod_department_id > 0) {
            $is_hod = true;
            $hod_department_id = $forced_hod_department_id;
            $deptStmt = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
            if ($deptStmt) {
                $deptStmt->bind_param("i", $hod_department_id);
                if ($deptStmt->execute()) {
                    $deptNameResult = $deptStmt->get_result();
                    if ($deptNameResult && ($deptRow = $deptNameResult->fetch_assoc())) {
                        $hod_department_name = (string)($deptRow['name'] ?? '');
                    }
                }
                $deptStmt->close();
            }
            if ($hod_department_id > 0) {
                $_SESSION['super_user_hod_department_id'] = $hod_department_id;
            }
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
            $hod_department_options[] = ['id' => $hod_department_id, 'name' => $hod_department_name];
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
        .booking-input { width: 100%; padding: 10px 12px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; color: #0f172a; outline: none; }
        .booking-input:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,0.12); }
        .booking-label { display: block; color: #334155; font-size: 13px; margin-bottom: 6px; font-weight: 600; }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        @supports (padding-top: env(safe-area-inset-top)) {
            body { padding-top: env(safe-area-inset-top); padding-bottom: env(safe-area-inset-bottom); padding-left: env(safe-area-inset-left); padding-right: env(safe-area-inset-right); }
        }
        * { -webkit-tap-highlight-color: transparent; }
        @media (max-width: 640px) {
            .fc-header-toolbar { flex-direction: column !important; gap: 0.75rem !important; }
            .fc-toolbar-chunk { display: flex !important; justify-content: center !important; width: 100% !important; flex-wrap: wrap !important; gap: 4px !important; }
            .fc-toolbar-title { font-size: 1rem !important; margin: 0.25rem 0 !important; }
            .fc-button { padding: 0.35rem 0.6rem !important; font-size: 0.7rem !important; height: auto !important; }
            .fc-button .fc-icon { font-size: 0.8rem !important; }
            .fc-button-group { display: flex !important; flex-wrap: wrap !important; justify-content: center !important; }
        }
        @media (max-width: 768px) {
            .fc .fc-toolbar { flex-direction: column; gap: 0.75rem; }
            .fc .fc-toolbar-title { font-size: 1.1rem !important; }
            .fc .fc-button { padding: 0.4rem 0.6rem !important; font-size: 0.75rem !important; }
            #calendar { min-height: 500px; }
            .fc .fc-view-harness { height: auto !important; min-height: 450px !important; }
        }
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
        <header class="bg-transparent z-10 relative p-4 md:p-6 flex flex-col xl:flex-row justify-between items-start xl:items-center gap-4">
            <div class="flex items-center w-full xl:w-auto">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div class="flex-1">
                    <h1 class="text-xl md:text-2xl font-black text-slate-800 tracking-tight leading-tight"><?php echo !empty($is_hod) ? 'HOD scheduler' : 'My Schedule'; ?></h1>
                    <p class="text-[0.6rem] md:text-[0.65rem] font-bold text-slate-400 uppercase tracking-widest mt-0.5">
                        Clinic blocks &amp; availability <?php if ($is_hod): ?> <span class="text-blue-600 ml-1 font-black">(<?php echo htmlspecialchars($hod_department_name); ?> HOD)</span><?php endif; ?>
                    </p>
                </div>
                <a href="<?php echo htmlspecialchars('specialist_dashboard.php' . (($is_super_user_specialist_view && $hod_department_id > 0) ? ('?hod_department_id=' . (int)$hod_department_id) : '')); ?>" class="xl:hidden bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-4 py-2 rounded-xl font-black text-[0.6rem] uppercase tracking-widest shadow-sm transition-all flex items-center justify-center gap-2 flex-shrink-0">Workspace</a>
            </div>
            <div class="flex flex-col lg:flex-row items-stretch lg:items-end gap-3 w-full xl:w-auto">
                <?php if ($is_hod): ?>
                <div class="flex flex-col md:flex-row gap-3 w-full lg:w-auto md:items-end">
                    <div class="w-full md:w-56">
                        <label for="hodSpecialistFilter" class="block text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest mb-1 ml-1">Specialist</label>
                        <select id="hodSpecialistFilter" class="w-full pl-3 pr-9 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:border-blue-500 focus:ring-blue-500/20 bg-white shadow-sm appearance-none cursor-pointer">
                            <option value="">All specialists (department)</option>
                            <?php foreach ($hod_dept_specialists as $spec): ?>
                            <option value="<?php echo (int) $spec['staff_id']; ?>"><?php echo htmlspecialchars($spec['full_name']); ?><?php echo ((int) $spec['user_id'] === $user_id) ? ' (me)' : ''; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="w-full md:w-52">
                        <label for="patientFilter" class="block text-[0.6rem] font-bold text-slate-400 uppercase tracking-widest mb-1 ml-1">Athlete</label>
                        <div class="relative">
                            <input type="text" id="patientFilter" placeholder="Search name..." class="pl-9 pr-4 py-2 w-full rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:border-blue-500 bg-white shadow-sm" autocomplete="off">
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars('specialist_dashboard.php' . (($is_super_user_specialist_view && $hod_department_id > 0) ? ('?hod_department_id=' . (int)$hod_department_id) : '')); ?>" class="hidden xl:flex bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-6 py-2.5 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all flex items-center justify-center gap-2 flex-shrink-0">&#8592; Workspace</a>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="bg-white/90 backdrop-blur-2xl border border-white/60 rounded-[2rem] shadow-sm p-6 animate-in">
                <div id='calendar'></div>
            </div>
        </div>
    </main>

    <?php if ($is_hod): ?>
    <div id="hodSlotModal" class="fixed inset-0 z-[95] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60 js-close-hod-slot"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-lg border border-slate-200">
                <div class="p-4 border-b border-slate-100 bg-slate-50 rounded-t-2xl flex justify-between items-center">
                    <h2 class="text-lg font-bold text-slate-800">New entry</h2>
                    <button type="button" class="js-close-hod-slot text-slate-500 hover:text-slate-700 p-1" aria-label="Close">✕</button>
                </div>
                <div class="px-4 pt-3">
                    <div class="inline-flex rounded-lg border border-slate-200 bg-white p-1 text-xs font-bold tracking-wide">
                        <button type="button" id="hodTabAppointment" data-hod-tab="appointment" class="rounded-md px-3 py-1.5 bg-blue-600 text-white">Appointment</button>
                        <button type="button" id="hodTabMeeting" data-hod-tab="meeting" class="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100">Meeting</button>
                        <button type="button" id="hodTabActivity" data-hod-tab="activity" class="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100">Activity</button>
                    </div>
                </div>
                <div id="hodPaneAppointment" class="p-4">
                    <form id="hodAppointmentForm" class="space-y-3">
                        <div>
                            <label class="booking-label">Start date & time</label>
                            <input id="hodAppointmentDateTime" type="datetime-local" required class="booking-input">
                        </div>
                        <div>
                            <label class="booking-label">Athlete</label>
                            <select id="hodAppointmentAthlete" required class="booking-input">
                                <option value="">Choose athlete</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="booking-label">Department</label>
                                <select id="hodAppointmentDepartment" class="booking-input" disabled>
                                    <?php foreach ($hod_department_options as $d): ?>
                                        <option value="<?php echo (int)($d['id'] ?? 0); ?>"><?php echo htmlspecialchars((string)($d['name'] ?? '')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="booking-label">Specialist</label>
                                <select id="hodAppointmentStaff" required class="booking-input">
                                    <option value="">Choose specialist</option>
                                    <?php foreach ($hod_dept_specialists as $s): ?>
                                        <option value="<?php echo (int)($s['staff_id'] ?? 0); ?>"><?php echo htmlspecialchars((string)($s['full_name'] ?? '')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <p id="hodAppointmentMsg" class="hidden text-sm"></p>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" class="js-close-hod-slot px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-medium">Create appointment</button>
                        </div>
                    </form>
                </div>
                <div id="hodPaneMeeting" class="hidden p-4">
                    <form id="hodMeetingForm" class="space-y-3">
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
                        <div id="hodMeetingDeptWrap">
                            <label class="booking-label">Department</label>
                            <select name="department_id" class="booking-input">
                                <?php foreach ($hod_department_options as $d): ?>
                                    <option value="<?php echo (int)($d['id'] ?? 0); ?>"><?php echo htmlspecialchars((string)($d['name'] ?? '')); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="hodMeetingUserWrap" class="hidden">
                            <label class="booking-label">Team member</label>
                            <select name="target_user_id" class="booking-input">
                                <option value="0">Choose specialist</option>
                                <?php foreach ($hod_dept_specialists as $s): ?>
                                    <option value="<?php echo (int)($s['user_id'] ?? 0); ?>"><?php echo htmlspecialchars((string)($s['full_name'] ?? '')); ?></option>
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
                            <textarea name="notes" class="booking-input min-h-[90px]"></textarea>
                        </div>
                        <p id="hodMeetingMsg" class="hidden text-sm"></p>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" class="js-close-hod-slot px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg font-medium">Schedule meeting</button>
                        </div>
                    </form>
                </div>
                <div id="hodPaneActivity" class="hidden p-4">
                    <form id="hodActivityForm" class="space-y-3">
                        <div>
                            <label class="booking-label">Activity title</label>
                            <input name="title" required class="booking-input" placeholder="e.g. Documentation, team review, athlete follow-up">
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
                            <textarea name="notes" class="booking-input min-h-[90px]" placeholder="Add notes"></textarea>
                        </div>
                        <p id="hodActivityMsg" class="hidden text-sm"></p>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" class="js-close-hod-slot px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-teal-600 hover:bg-teal-500 text-white rounded-lg font-medium">Save activity</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div id="specialistActivityModal" class="fixed inset-0 z-[97] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60 js-close-specialist-activity"></div>
            <div class="relative z-10 bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
                <div class="p-4 border-b border-slate-100 bg-slate-50 rounded-t-2xl flex justify-between items-center">
                    <h3 class="text-lg font-bold text-slate-800">Add activity</h3>
                    <button type="button" class="js-close-specialist-activity text-slate-500 hover:text-slate-800 p-1">✕</button>
                </div>
                <form id="specialistActivityForm" class="p-4 space-y-3">
                    <div>
                        <label class="booking-label">Activity title</label>
                        <input name="title" required class="booking-input" placeholder="e.g. Documentation, athlete follow-up">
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
                        <textarea name="notes" class="booking-input min-h-[90px]" placeholder="Add notes"></textarea>
                    </div>
                    <p id="specialistActivityMsg" class="hidden text-sm"></p>
                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" class="js-close-specialist-activity px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-teal-600 hover:bg-teal-500 text-white rounded-lg font-medium">Save activity</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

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

    <div id="schedulerEventInfoModal" class="fixed inset-0 z-[101] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" id="schedulerEventInfoBackdrop" aria-label="Close"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-md border border-slate-200">
                <div class="p-4 border-b border-slate-200 flex justify-between items-center">
                    <h3 id="schedulerEventInfoTitle" class="text-lg font-bold text-slate-800">Event details</h3>
                    <button type="button" id="schedulerEventInfoClose" class="text-slate-500 hover:text-slate-700 p-1" aria-label="Close">✕</button>
                </div>
                <div class="p-4 space-y-2">
                    <p id="schedulerEventInfoType" class="text-xs font-semibold uppercase tracking-wide text-indigo-600"></p>
                    <p id="schedulerEventInfoWhen" class="text-sm text-slate-700"></p>
                    <div id="schedulerEventInfoMeta" class="space-y-1 text-sm text-slate-600"></div>
                </div>
                <div class="p-4 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" id="schedulerEventInfoDelete" class="hidden px-4 py-2 rounded-lg bg-rose-600 text-white hover:bg-rose-500">Remove activity</button>
                    <button type="button" id="schedulerEventInfoDone" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-600 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var isHodScheduler = <?php echo $is_hod ? 'true' : 'false'; ?>;
            var hodDepartmentId = <?php echo (int)$hod_department_id; ?>;
            var hodDepartmentName = <?php echo json_encode((string)$hod_department_name); ?>;
            /** Same as central_scheduler / cancel_session_allocation.php */
            var CANCEL_CUTOFF_MINS_BEFORE_START = <?php echo (int) (defined('CANCELLATION_CUTOFF_MINS_BEFORE_START') ? CANCELLATION_CUTOFF_MINS_BEFORE_START : 51); ?>;
            function inferHodServiceAndDuration() {
                var n = (hodDepartmentName || '').toLowerCase();
                if (n.indexOf('strength') !== -1 || n.indexOf('conditioning') !== -1 || n.indexOf('s&c') !== -1 || n.indexOf('s & c') !== -1) return { service_type: 'snc_session', duration_mins: 60 };
                if (n.indexOf('psych') !== -1) return { service_type: 'psychology_session', duration_mins: 45 };
                if (n.indexOf('biomech') !== -1) return { service_type: 'biomechanics_assessment', duration_mins: 60 };
                return { service_type: 'physiotherapy', duration_mins: 30 };
            }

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

            function escHtml(v) {
                return String(v == null ? '' : v)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function schedulerEventRangeLabel(ev) {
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
            var schedulerEventInfoModal = document.getElementById('schedulerEventInfoModal');
            var schedulerEventInfoDelete = document.getElementById('schedulerEventInfoDelete');
            var specialistActivityModal = document.getElementById('specialistActivityModal');
            var pendingAllocation = null;
            var pendingSchedulerActivityId = 0;

            function closeAllocationModal() {
                if (allocationModal) allocationModal.classList.add('hidden');
                pendingAllocation = null;
            }

            function closeSchedulerEventInfoModal() {
                if (schedulerEventInfoModal) schedulerEventInfoModal.classList.add('hidden');
                pendingSchedulerActivityId = 0;
                if (schedulerEventInfoDelete) {
                    schedulerEventInfoDelete.classList.add('hidden');
                    schedulerEventInfoDelete.disabled = false;
                }
            }

            function invalidateSchedulerEventCache() {
                allEventsCache = null;
                allEventsCacheKey = '';
            }

            function resetSpecialistActivityForm(startSql) {
                var form = document.getElementById('specialistActivityForm');
                var msg = document.getElementById('specialistActivityMsg');
                if (!form) return;
                form.reset();
                if (msg) {
                    msg.className = 'hidden text-sm';
                    msg.textContent = '';
                }
                var startInput = form.querySelector('input[name="start_at"]');
                var endInput = form.querySelector('input[name="end_at"]');
                var st = startSql ? String(startSql).replace(' ', 'T').slice(0, 16) : '';
                if (!st) {
                    var now = new Date();
                    now.setSeconds(0, 0);
                    st = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0') + 'T' + String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
                }
                if (startInput) startInput.value = st;
                if (endInput) {
                    var ed = new Date(st);
                    if (!isNaN(ed.getTime())) {
                        ed = new Date(ed.getTime() + 60 * 60000);
                        endInput.value = ed.getFullYear() + '-' + String(ed.getMonth() + 1).padStart(2, '0') + '-' + String(ed.getDate()).padStart(2, '0') + 'T' + String(ed.getHours()).padStart(2, '0') + ':' + String(ed.getMinutes()).padStart(2, '0');
                    }
                }
            }

            function openSchedulerEventInfoModal(ev) {
                if (!schedulerEventInfoModal || !ev) return;
                var ep = ev.extendedProps || {};
                var type = String(ep.type || '');
                var titleEl = document.getElementById('schedulerEventInfoTitle');
                var typeEl = document.getElementById('schedulerEventInfoType');
                var whenEl = document.getElementById('schedulerEventInfoWhen');
                var metaEl = document.getElementById('schedulerEventInfoMeta');
                if (!titleEl || !typeEl || !whenEl || !metaEl) return;

                titleEl.textContent = ev.title || 'Event';
                whenEl.textContent = schedulerEventRangeLabel(ev);
                typeEl.textContent = type === 'approved_leave' ? 'Approved Leave' : (type === 'centre_head_meeting' ? 'Meeting' : (type === 'scheduler_activity' ? 'Activity' : 'Event'));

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
                    if (ep.notes) metaRows.push('<p><span class="font-semibold text-slate-700">Notes:</span> ' + escHtml(ep.notes) + '</p>');
                    pendingSchedulerActivityId = parseInt(ep.activityId || '0', 10) || 0;
                    if (schedulerEventInfoDelete && pendingSchedulerActivityId > 0) schedulerEventInfoDelete.classList.remove('hidden');
                } else {
                    pendingSchedulerActivityId = 0;
                    if (schedulerEventInfoDelete) schedulerEventInfoDelete.classList.add('hidden');
                    metaRows.push('<p class="text-slate-600">No additional details available.</p>');
                }
                metaEl.innerHTML = metaRows.join('');
                schedulerEventInfoModal.classList.remove('hidden');
            }

            if (allocationModalClose) allocationModalClose.addEventListener('click', closeAllocationModal);
            if (allocationModal) allocationModal.addEventListener('click', function(e) {
                if (e.target === allocationModal) closeAllocationModal();
            });
            var schedulerEventInfoBackdrop = document.getElementById('schedulerEventInfoBackdrop');
            var schedulerEventInfoClose = document.getElementById('schedulerEventInfoClose');
            var schedulerEventInfoDone = document.getElementById('schedulerEventInfoDone');
            if (schedulerEventInfoBackdrop) schedulerEventInfoBackdrop.addEventListener('click', closeSchedulerEventInfoModal);
            if (schedulerEventInfoClose) schedulerEventInfoClose.addEventListener('click', closeSchedulerEventInfoModal);
            if (schedulerEventInfoDone) schedulerEventInfoDone.addEventListener('click', closeSchedulerEventInfoModal);
            if (schedulerEventInfoDelete) {
                schedulerEventInfoDelete.addEventListener('click', function() {
                    if (!pendingSchedulerActivityId) return;
                    if (!confirm('Remove this activity from the scheduler?')) return;
                    schedulerEventInfoDelete.disabled = true;
                    var fdDelete = new FormData();
                    fdDelete.append('activity_id', String(pendingSchedulerActivityId));
                    fetch('ajax_delete_scheduler_activity.php', { method: 'POST', body: fdDelete, credentials: 'same-origin' })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            schedulerEventInfoDelete.disabled = false;
                            if (data && data.ok) {
                                closeSchedulerEventInfoModal();
                                invalidateSchedulerEventCache();
                                if (window.calendarRef) window.calendarRef.refetchEvents();
                            } else {
                                alert((data && data.message) ? data.message : 'Could not remove activity.');
                            }
                        })
                        .catch(function() {
                            schedulerEventInfoDelete.disabled = false;
                            alert('Request failed.');
                        });
                });
            }

            function openSpecialistActivityModal(startSql) {
                if (!specialistActivityModal) return;
                resetSpecialistActivityForm(startSql);
                specialistActivityModal.classList.remove('hidden');
            }
            function closeSpecialistActivityModal() {
                if (specialistActivityModal) specialistActivityModal.classList.add('hidden');
                resetSpecialistActivityForm('');
            }
            document.querySelectorAll('.js-close-specialist-activity').forEach(function(el) {
                el.addEventListener('click', function(e) { e.preventDefault(); closeSpecialistActivityModal(); });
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
            var hodModalTab = 'appointment';
            var hodSelectedStartSql = '';

            function toLocalDatetimeValue(sql) {
                if (!sql) return '';
                return String(sql).replace(' ', 'T').slice(0, 16);
            }
            function toSqlDatetime(localVal) {
                if (!localVal) return '';
                return String(localVal).replace('T', ' ') + ':00';
            }
            function nowLocalInputValue() {
                var n = new Date();
                var y = n.getFullYear();
                var m = String(n.getMonth() + 1).padStart(2, '0');
                var d = String(n.getDate()).padStart(2, '0');
                var hh = String(n.getHours()).padStart(2, '0');
                var mm = String(n.getMinutes()).padStart(2, '0');
                return y + '-' + m + '-' + d + 'T' + hh + ':' + mm;
            }
            function isPastLocalDatetime(localVal) {
                if (!localVal) return true;
                var dt = new Date(localVal);
                if (isNaN(dt.getTime())) return true;
                return dt.getTime() < Date.now();
            }
            function applyHodDateTimeMins() {
                var minVal = nowLocalInputValue();
                var apptStart = document.getElementById('hodAppointmentDateTime');
                var meetingStart = document.querySelector('#hodMeetingForm input[name="meeting_at"]');
                var meetingEnd = document.querySelector('#hodMeetingForm input[name="meeting_end"]');
                var activityStart = document.querySelector('#hodActivityForm input[name="start_at"]');
                var activityEnd = document.querySelector('#hodActivityForm input[name="end_at"]');
                if (apptStart) apptStart.setAttribute('min', minVal);
                if (meetingStart) meetingStart.setAttribute('min', minVal);
                if (meetingEnd) meetingEnd.setAttribute('min', minVal);
                if (activityStart) activityStart.setAttribute('min', minVal);
                if (activityEnd) activityEnd.setAttribute('min', minVal);
            }
            function setHodTab(tab) {
                if (!isHodScheduler) return;
                hodModalTab = tab === 'meeting' ? 'meeting' : (tab === 'activity' ? 'activity' : 'appointment');
                var appBtn = document.getElementById('hodTabAppointment');
                var meetBtn = document.getElementById('hodTabMeeting');
                var actBtn = document.getElementById('hodTabActivity');
                var appPane = document.getElementById('hodPaneAppointment');
                var meetPane = document.getElementById('hodPaneMeeting');
                var actPane = document.getElementById('hodPaneActivity');
                if (appBtn) appBtn.className = 'rounded-md px-3 py-1.5 ' + (hodModalTab === 'appointment' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100');
                if (meetBtn) meetBtn.className = 'rounded-md px-3 py-1.5 ' + (hodModalTab === 'meeting' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100');
                if (actBtn) actBtn.className = 'rounded-md px-3 py-1.5 ' + (hodModalTab === 'activity' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100');
                if (appPane) appPane.classList.toggle('hidden', hodModalTab !== 'appointment');
                if (meetPane) meetPane.classList.toggle('hidden', hodModalTab !== 'meeting');
                if (actPane) actPane.classList.toggle('hidden', hodModalTab !== 'activity');
            }
            function closeHodSlotModal() {
                var m = document.getElementById('hodSlotModal');
                if (m) m.classList.add('hidden');
                setHodTab('appointment');
            }
            function openHodSlotModal(startSql) {
                hodSelectedStartSql = startSql || '';
                var m = document.getElementById('hodSlotModal');
                var apptStart = document.getElementById('hodAppointmentDateTime');
                var meetStart = document.querySelector('#hodMeetingForm input[name="meeting_at"]');
                var actStart = document.querySelector('#hodActivityForm input[name="start_at"]');
                var actEnd = document.querySelector('#hodActivityForm input[name="end_at"]');
                applyHodDateTimeMins();
                var minVal = nowLocalInputValue();
                var slotLocal = toLocalDatetimeValue(hodSelectedStartSql);
                var chosen = slotLocal && !isPastLocalDatetime(slotLocal) ? slotLocal : minVal;
                if (apptStart) apptStart.value = chosen;
                if (meetStart) meetStart.value = chosen;
                if (actStart) actStart.value = chosen;
                if (actEnd) {
                    var ed = new Date(chosen);
                    if (!isNaN(ed.getTime())) {
                        ed = new Date(ed.getTime() + 60 * 60000);
                        actEnd.value = ed.getFullYear() + '-' + String(ed.getMonth() + 1).padStart(2, '0') + '-' + String(ed.getDate()).padStart(2, '0') + 'T' + String(ed.getHours()).padStart(2, '0') + ':' + String(ed.getMinutes()).padStart(2, '0');
                    }
                }
                setHodTab('appointment');
                if (m) m.classList.remove('hidden');
            }
            function toggleHodMeetingScope() {
                var scopeEl = document.querySelector('#hodMeetingForm input[name="scope"]:checked');
                var scope = scopeEl ? scopeEl.value : 'department';
                var deptWrap = document.getElementById('hodMeetingDeptWrap');
                var userWrap = document.getElementById('hodMeetingUserWrap');
                if (deptWrap) deptWrap.classList.toggle('hidden', scope !== 'department');
                if (userWrap) userWrap.classList.toggle('hidden', scope !== 'user');
            }

            if (isHodScheduler) {
                fetch('get_scheduler_options.php', { credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        var athleteSel = document.getElementById('hodAppointmentAthlete');
                        if (!athleteSel || !data || !data.ok || !Array.isArray(data.athletes)) return;
                        athleteSel.innerHTML = '<option value="">Choose athlete</option>';
                        data.athletes.forEach(function(a) {
                            var o = document.createElement('option');
                            o.value = String(a.id || '');
                            o.textContent = (a.full_name || '') + (a.email ? ' (' + a.email + ')' : '');
                            athleteSel.appendChild(o);
                        });
                    });
                document.querySelectorAll('[data-hod-tab]').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        setHodTab(btn.getAttribute('data-hod-tab'));
                    });
                });
                document.querySelectorAll('.js-close-hod-slot').forEach(function(el) {
                    el.addEventListener('click', function(e) {
                        e.preventDefault();
                        closeHodSlotModal();
                    });
                });
                document.querySelectorAll('#hodMeetingForm input[name="scope"]').forEach(function(el) {
                    el.addEventListener('change', toggleHodMeetingScope);
                });
                toggleHodMeetingScope();

                var hodAppointmentForm = document.getElementById('hodAppointmentForm');
                if (hodAppointmentForm) {
                    hodAppointmentForm.addEventListener('submit', function(e) {
                        e.preventDefault();
                        var msg = document.getElementById('hodAppointmentMsg');
                        var athlete = document.getElementById('hodAppointmentAthlete');
                        var staff = document.getElementById('hodAppointmentStaff');
                        var startLocal = document.getElementById('hodAppointmentDateTime');
                        var fd = new FormData();
                        fd.set('registration_id', athlete && athlete.value ? athlete.value : '');
                        fd.set('staff_id', staff && staff.value ? staff.value : '');
                        fd.set('department_id', String(hodDepartmentId || 0));
                        if (!startLocal || !startLocal.value || isPastLocalDatetime(startLocal.value)) {
                            if (msg) {
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'Please choose a current or future time slot.';
                            }
                            return;
                        }
                        fd.set('start_time', toSqlDatetime(startLocal.value));
                        var cfg = inferHodServiceAndDuration();
                        fd.set('service_type', cfg.service_type);
                        fd.set('duration_mins', String(cfg.duration_mins));
                        fd.set('resource_id', '0');
                        fetch('create_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                            .then(function(r) { return r.json(); })
                            .then(function(data) {
                                if (!msg) return;
                                msg.classList.remove('hidden');
                                if (data && data.ok) {
                                    msg.className = 'text-sm text-emerald-700';
                                    msg.textContent = (data.status || 'Approved') + ': ' + (data.message || 'Appointment created.');
                                    if (window.calendarRef) window.calendarRef.refetchEvents();
                                } else {
                                    msg.className = 'text-sm text-red-600';
                                    msg.textContent = (data && data.message) ? data.message : 'Could not create appointment.';
                                }
                            })
                            .catch(function() {
                                if (!msg) return;
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'Request failed.';
                            });
                    });
                }

                var hodMeetingForm = document.getElementById('hodMeetingForm');
                if (hodMeetingForm) {
                    var meetStartInput = document.querySelector('#hodMeetingForm input[name="meeting_at"]');
                    var meetEndInput = document.querySelector('#hodMeetingForm input[name="meeting_end"]');
                    if (meetStartInput && meetEndInput) {
                        meetStartInput.addEventListener('change', function() {
                            meetEndInput.setAttribute('min', meetStartInput.value || nowLocalInputValue());
                        });
                    }
                    hodMeetingForm.addEventListener('submit', function(e) {
                        e.preventDefault();
                        var msg = document.getElementById('hodMeetingMsg');
                        var fd = new FormData(hodMeetingForm);
                        var startVal = (fd.get('meeting_at') || '').toString();
                        var endVal = (fd.get('meeting_end') || '').toString();
                        if (!startVal || isPastLocalDatetime(startVal)) {
                            if (msg) {
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'Start time must be current or future.';
                            }
                            return;
                        }
                        if (endVal) {
                            var s = new Date(startVal);
                            var eDt = new Date(endVal);
                            if (isNaN(eDt.getTime()) || eDt.getTime() <= s.getTime()) {
                                if (msg) {
                                    msg.classList.remove('hidden');
                                    msg.className = 'text-sm text-red-600';
                                    msg.textContent = 'End time must be later than start time.';
                                }
                                return;
                            }
                        }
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
                            if (!msg) return;
                            msg.classList.remove('hidden');
                            if (data && data.ok) {
                                msg.className = 'text-sm text-emerald-700';
                                msg.textContent = data.message || 'Meeting scheduled.';
                                if (window.calendarRef) window.calendarRef.refetchEvents();
                            } else {
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = (data && data.message) ? data.message : 'Could not schedule meeting.';
                            }
                        })
                        .catch(function() {
                            if (!msg) return;
                            msg.classList.remove('hidden');
                            msg.className = 'text-sm text-red-600';
                            msg.textContent = 'Request failed.';
                        });
                    });
                }
                var hodActivityForm = document.getElementById('hodActivityForm');
                if (hodActivityForm) {
                    hodActivityForm.addEventListener('submit', function(e) {
                        e.preventDefault();
                        var msg = document.getElementById('hodActivityMsg');
                        var fd = new FormData(hodActivityForm);
                        var startVal = (fd.get('start_at') || '').toString();
                        var endVal = (fd.get('end_at') || '').toString();
                        if (!startVal || isPastLocalDatetime(startVal)) {
                            if (msg) {
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'Start time must be current or future.';
                            }
                            return;
                        }
                        if (!endVal || new Date(endVal).getTime() <= new Date(startVal).getTime()) {
                            if (msg) {
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'End time must be later than start time.';
                            }
                            return;
                        }
                        var payload = {
                            title: (fd.get('title') || '').toString(),
                            start_at: startVal,
                            end_at: endVal,
                            notes: (fd.get('notes') || '').toString()
                        };
                        fetch('ajax_save_scheduler_activity.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            credentials: 'same-origin',
                            body: JSON.stringify(payload)
                        }).then(function(r) { return r.json(); })
                          .then(function(data) {
                              if (!msg) return;
                              msg.classList.remove('hidden');
                              if (data && data.ok) {
                                  msg.className = 'text-sm text-emerald-700';
                                  msg.textContent = data.message || 'Activity saved.';
                                  closeHodSlotModal();
                                  invalidateSchedulerEventCache();
                                  if (window.calendarRef) window.calendarRef.refetchEvents();
                              } else {
                                  msg.className = 'text-sm text-red-600';
                                  msg.textContent = (data && data.message) ? data.message : 'Could not save activity.';
                              }
                          }).catch(function() {
                              if (!msg) return;
                              msg.classList.remove('hidden');
                              msg.className = 'text-sm text-red-600';
                              msg.textContent = 'Request failed.';
                          });
                    });
                }
            }

            var specialistActivityForm = document.getElementById('specialistActivityForm');
            if (specialistActivityForm) {
                specialistActivityForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    var msg = document.getElementById('specialistActivityMsg');
                    var fd = new FormData(specialistActivityForm);
                    var startVal = (fd.get('start_at') || '').toString();
                    var endVal = (fd.get('end_at') || '').toString();
                    if (!startVal || isPastLocalDatetime(startVal)) {
                        if (msg) {
                            msg.classList.remove('hidden');
                            msg.className = 'text-sm text-red-600';
                            msg.textContent = 'Start time must be current or future.';
                        }
                        return;
                    }
                    if (!endVal || new Date(endVal).getTime() <= new Date(startVal).getTime()) {
                        if (msg) {
                            msg.classList.remove('hidden');
                            msg.className = 'text-sm text-red-600';
                            msg.textContent = 'End time must be later than start time.';
                        }
                        return;
                    }
                    var payload = {
                        title: (fd.get('title') || '').toString(),
                        start_at: startVal,
                        end_at: endVal,
                        notes: (fd.get('notes') || '').toString()
                    };
                    fetch('ajax_save_scheduler_activity.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        credentials: 'same-origin',
                        body: JSON.stringify(payload)
                    }).then(function(r) { return r.json(); })
                      .then(function(data) {
                          if (!msg) return;
                          msg.classList.remove('hidden');
                          if (data && data.ok) {
                              msg.className = 'text-sm text-emerald-700';
                              msg.textContent = data.message || 'Activity saved.';
                              closeSpecialistActivityModal();
                              invalidateSchedulerEventCache();
                              if (window.calendarRef) window.calendarRef.refetchEvents();
                          } else {
                              msg.className = 'text-sm text-red-600';
                              msg.textContent = (data && data.message) ? data.message : 'Could not save activity.';
                          }
                      }).catch(function() {
                          if (!msg) return;
                          msg.classList.remove('hidden');
                          msg.className = 'text-sm text-red-600';
                          msg.textContent = 'Request failed.';
                      });
                });
            }
            
            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: window.innerWidth < 768 ? 'listWeek' : 'timeGridWeek',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: window.innerWidth < 768 ? 'dayGridMonth,timeGridWeek,timeGridDay,listWeek' : 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                windowResize: function(arg) {
                    if (window.innerWidth < 768) {
                        calendar.changeView('listWeek');
                        calendar.setOption('headerToolbar', {
                            left: 'prev,next today',
                            center: 'title',
                            right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
                        });
                    } else {
                        calendar.changeView('timeGridWeek');
                        calendar.setOption('headerToolbar', {
                            left: 'prev,next today',
                            center: 'title',
                            right: 'dayGridMonth,timeGridWeek,timeGridDay'
                        });
                    }
                },
                slotMinTime: '06:00:00',
                slotMaxTime: '21:00:00',
                allDaySlot: true,
                nowIndicator: true,
                height: 'auto',
                contentHeight: 680,
                dayMaxEvents: 3,
                dateClick: function(info) {
                    var s = info.date;
                    if (!(s instanceof Date) || isNaN(s.getTime())) return;
                    var y = s.getFullYear();
                    var m = String(s.getMonth() + 1).padStart(2, '0');
                    var d = String(s.getDate()).padStart(2, '0');
                    var hh = String(s.getHours()).padStart(2, '0');
                    var mm = String(s.getMinutes()).padStart(2, '0');
                    var slotSql = y + '-' + m + '-' + d + ' ' + hh + ':' + mm + ':00';
                    if (isHodScheduler) openHodSlotModal(slotSql);
                    else openSpecialistActivityModal(slotSql);
                },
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
                        var q = [];
                        if (isHodScheduler && hodDepartmentId > 0) {
                            q.push('hod_department_id=' + encodeURIComponent(String(hodDepartmentId)));
                        }
                        if (sel && sel.value) {
                            q.push('filter_staff_id=' + encodeURIComponent(sel.value));
                        }
                        return q.length ? ('?' + q.join('&')) : '';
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
                    if (t === 'approved_leave' || t === 'centre_head_meeting' || t === 'scheduler_activity') {
                        openSchedulerEventInfoModal(info.event);
                        return;
                    }
                    alert(t === 'schedule_block' ? 'Availability / clinic block (not an allotted client session).' : ('Event: ' + info.event.title));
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

</body>
</html>

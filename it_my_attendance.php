<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
require_once __DIR__ . '/includes/national_holidays.php';

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_SESSION['is_logged_in']) || rbac_session_effective_role() !== 'IT Support') {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$today = date('Y-m-d');
$today_record = null;
$today_log = [];
$lunch_already_used_today = false;
$attendance_config = null;
$today_holiday_label = '';
$is_national_holiday_today = false;
$national_holiday_rows = [];
$declared_holiday_rows = [];

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn->connect_error) {
    $conn->query("SET time_zone = '+05:30'");
    $holidayYear = (int)date('Y');
    national_holidays_seed_year($conn, $holidayYear);
    $tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
    if (!$tbl || $tbl->num_rows === 0) {
        $conn->query("CREATE TABLE staff_attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            role VARCHAR(50) NOT NULL,
            attendance_date DATE NOT NULL,
            start_ts DATETIME NULL,
            end_ts DATETIME NULL,
            status ENUM('Present','Absent','On Leave') NOT NULL DEFAULT 'Present',
            start_type VARCHAR(32) NULL,
            location VARCHAR(255) NULL,
            reason TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_user_date (user_id, attendance_date),
            KEY idx_date (attendance_date),
            KEY idx_role (role)
        )");
    }
    foreach (['start_type', 'location', 'reason'] as $col) {
        $cr = $conn->query("SHOW COLUMNS FROM staff_attendance LIKE '$col'");
        if (!$cr || $cr->num_rows === 0) {
            if ($col === 'start_type') $conn->query("ALTER TABLE staff_attendance ADD COLUMN start_type VARCHAR(32) NULL AFTER status");
            if ($col === 'location') $conn->query("ALTER TABLE staff_attendance ADD COLUMN location VARCHAR(255) NULL AFTER start_type");
            if ($col === 'reason') $conn->query("ALTER TABLE staff_attendance ADD COLUMN reason TEXT NULL AFTER location");
        }
    }
    require_once __DIR__ . '/includes/attendance_lunch_helpers.php';
    attendance_lunch_ensure_staff_columns($conn);
    attendance_lunch_refresh_staff_lock($conn, $user_id, $today, 'IT Support');
    $stmt = $conn->prepare("SELECT attendance_date, start_type, start_ts, location, reason, end_ts, lunch_ooo_deadline, lunch_ooo_miss_blocked FROM staff_attendance WHERE user_id = ? AND attendance_date = ?");
    if ($stmt) {
        $stmt->bind_param("is", $user_id, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $today_record = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
        $stmt->close();
    }
    $log_tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
    if ($log_tbl && $log_tbl->num_rows > 0) {
        $log_stmt = $conn->prepare("SELECT logged_at, action, location, reason FROM staff_attendance_log WHERE user_id = ? AND role = 'IT Support' AND attendance_date = ? ORDER BY logged_at ASC");
        if ($log_stmt) {
            $log_stmt->bind_param("is", $user_id, $today);
            $log_stmt->execute();
            $log_res = $log_stmt->get_result();
            while ($log_res && $row = $log_res->fetch_assoc()) $today_log[] = $row;
            $log_stmt->close();
        }
    }
    foreach ($today_log as $le) {
        if (($le['action'] ?? '') === 'switch_out_of_office' && strcasecmp(trim((string)($le['reason'] ?? '')), 'Lunch') === 0) {
            $lunch_already_used_today = true;
            break;
        }
    }
    require_once __DIR__ . '/attendance_rules_config.php';
    $attendance_config = get_attendance_time_config($conn);
    $today_holiday_label = national_holidays_resolve_label($conn, $today);
    $is_national_holiday_today = $today_holiday_label !== '';
    $national_holiday_rows = national_holidays_fetch_year($conn, $holidayYear);
    $declared_tbl = $conn->query("SHOW TABLES LIKE 'staff_holidays'");
    if ($declared_tbl && $declared_tbl->num_rows > 0) {
        $declared_res = $conn->query("SELECT holiday_date, holiday_name FROM staff_holidays ORDER BY holiday_date ASC");
        if ($declared_res) {
            while ($declared_row = $declared_res->fetch_assoc()) $declared_holiday_rows[] = $declared_row;
        }
    }
    // Check for approved leave today
    $approved_leave_today = false;
    $leave_stmt = $conn->prepare("SELECT id FROM consultant_leave_applications WHERE user_id = ? AND ? BETWEEN start_date AND end_date AND status = 'approved' LIMIT 1");
    if ($leave_stmt) {
        $leave_stmt->bind_param("is", $user_id, $today);
        $leave_stmt->execute();
        $leave_res = $leave_stmt->get_result();
        if ($leave_res && $leave_res->num_rows > 0) {
            $approved_leave_today = true;
        }
        $leave_stmt->close();
    }
    $conn->close();
}

if (empty($attendance_config)) {
    $attendance_config = ['open_minutes' => 8*60+55, 'close_minutes' => 9*60+30, 'open_display' => '8:55 AM', 'close_display' => '9:30 AM'];
}
$open_minutes = $attendance_config['open_minutes'];
$close_minutes = $attendance_config['close_minutes'];
$open_display = $attendance_config['open_display'];
$close_display = $attendance_config['close_display'];

$hour = (int)date('G');
$min = (int)date('i');
$current_minutes = $hour * 60 + $min;
$before_open = $current_minutes < $open_minutes;
$window_open = $current_minutes >= $open_minutes && $current_minutes <= $close_minutes;
$after_close = $current_minutes > $close_minutes;
$show_start_ui = ($today_record === null && ($window_open || $before_open) && !$approved_leave_today && !$is_national_holiday_today);
$show_locked_absent = ($today_record === null && $after_close);
$can_mark_start = ($today_record === null && $window_open && !$approved_leave_today && !$is_national_holiday_today);

$start_type_labels = ['in_office' => 'In Office', 'out_of_office' => 'Out of Office', 'leave' => 'Leave', 'unscheduled_leave' => 'Unscheduled Leave'];

$lunch_ooo_miss_blocked = 0; // IT users are exempted from being marked absent
$lunch_ooo_deadline = $today_record ? ($today_record['lunch_ooo_deadline'] ?? null) : null;
$lunch_timer_active = false;
if ($today_record && ($today_record['start_type'] ?? '') === 'out_of_office' && !$lunch_ooo_miss_blocked && !empty($lunch_ooo_deadline)) {
    if (strtotime($lunch_ooo_deadline) > time()) {
        $lunch_timer_active = true;
    }
}
$lunch_deadline_epoch_ms = ($lunch_timer_active && $lunch_ooo_deadline) ? (int) round(strtotime($lunch_ooo_deadline) * 1000) : 0;
$start_type = '';
$start_ts = null;
$location = '';
$end_ts = null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>My Attendance | IT Support</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        @keyframes slide-up { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .animate-in { animation: slide-up 0.4s ease-out forwards; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $it_nav_active = 'my_attendance'; $it_on_dashboard = false; require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">

        <!-- Header -->
        <?php
        $it_header_title = 'My Attendance';
        $it_header_subtitle = 'IT Support — Daily Logging';
        $it_header_extra = '<a href="it_dashboard.php" class="bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-6 py-2.5 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all flex items-center gap-2">&#8592; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div id="att-scroll-inner" class="max-w-5xl mx-auto">

                <!-- Date / Status Badge Card -->
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-[2rem] p-6 shadow-sm mb-8 animate-in">
                    <p class="text-[0.6rem] font-black text-slate-400 uppercase tracking-[0.2em] mb-2">Active Session</p>
                    <div class="flex items-center justify-between flex-wrap gap-3">
                        <p class="text-xl font-black text-slate-800 tracking-tight"><?php echo date('l, F j, Y', strtotime($today)); ?></p>
                        <?php
                        $badge_label = 'Pending';
                        $badge_cls   = 'bg-blue-50 text-blue-600 border-blue-100';
                        if ($today_record === null && $is_national_holiday_today) {
                            $badge_label = 'Holiday';
                            $badge_cls   = 'bg-amber-50 text-amber-700 border-amber-100';
                        }
                        if ($show_locked_absent) {
                            $badge_label = 'Absent'; $badge_cls = 'bg-red-50 text-red-600 border-red-100';
                        } elseif ($today_record !== null) {
                            if (!($today_record['end_ts'] ?? null)) { $badge_label = 'Online';    $badge_cls = 'bg-emerald-50 text-emerald-600 border-emerald-100'; }
                            else                                     { $badge_label = 'Completed'; $badge_cls = 'bg-slate-100 text-slate-500 border-slate-200'; }
                        }
                        ?>
                        <span class="px-4 py-1.5 rounded-full text-[0.65rem] font-black uppercase tracking-widest border <?php echo $badge_cls; ?>"><?php echo $badge_label; ?></span>
                    </div>
                    <p class="text-xs text-slate-400 mt-2">Window: <?php echo htmlspecialchars($open_display); ?> &ndash; <?php echo htmlspecialchars($close_display); ?></p>
                </div>

                <?php if (!empty($declared_holiday_rows)): ?>
                <div class="mx-6 md:mx-8 mt-6 mb-8 rounded-[1.25rem] border border-amber-200 bg-[#fbf8ef] px-5 py-4 md:px-6 md:py-5 shadow-sm animate-in">
                    <div class="max-w-5xl">
                        <p class="text-[0.65rem] font-black uppercase tracking-[0.28em] text-[#f59e0b]">Declared Holidays</p>

                        <div class="mt-4 space-y-2">
                            <?php foreach ($declared_holiday_rows as $hrow):
                                $holiday_name = (string)($hrow['holiday_name'] ?? '');
                                $holiday_date = !empty($hrow['holiday_date']) ? date('d M, Y', strtotime((string)$hrow['holiday_date'])) : '';
                            ?>
                                <div class="grid grid-cols-[1fr_auto_auto] items-center gap-3 text-[#6f3c0f] text-sm font-semibold">
                                    <span class="min-w-0 truncate"><?php echo htmlspecialchars($holiday_name !== '' ? $holiday_name : 'Holiday'); ?></span>
                                    <span class="px-1 text-[#b58b55]">—</span>
                                    <span class="justify-self-end text-right font-black text-[#7a3c0b] whitespace-nowrap"><?php echo htmlspecialchars($holiday_date); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="flex flex-wrap gap-3 mb-4">
                    <a href="it_attendance.php#leave-policies" class="px-4 py-2 rounded-xl font-medium border-2 transition bg-slate-700 border-slate-600 text-white hover:bg-slate-600">Edit Leave Policies</a>
                </div>

                <?php $leave_apply_role = 'IT Support'; require_once __DIR__ . '/includes/leave_apply_ui.php'; ?>

                <div id="message" class="hidden mb-6 p-4 rounded-xl text-sm"></div>

                <?php if ($approved_leave_today): ?>
                <div class="bg-amber-50 border border-amber-200 rounded-[2.5rem] p-10 shadow-sm mb-8 animate-in text-center">
                    <div class="w-16 h-16 bg-amber-100 text-amber-600 rounded-3xl flex items-center justify-center mx-auto mb-5">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    </div>
                    <h3 class="text-2xl font-black text-amber-900 mb-2 tracking-tight">Leave Approved</h3>
                    <p class="text-sm font-bold text-amber-700/80 max-w-md mx-auto leading-relaxed">You had applied for a Leave and that Leave has been Approved. So, You can't mark attendance for today.</p>
                </div>
                <?php endif; ?>

                <div id="att-marking-grid" class="grid grid-cols-1 lg:grid-cols-12 gap-8">

                    <!-- Left: Action Area -->
                    <div class="lg:col-span-7 space-y-6">

                    <?php if (!empty($today_holiday_label)): ?>
                        <div class="bg-amber-50 border border-amber-200 rounded-[2rem] p-8 animate-in">
                            <div class="w-12 h-12 bg-amber-100 text-amber-600 rounded-2xl flex items-center justify-center mb-4">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            </div>
                            <h3 class="font-black text-amber-900 text-lg mb-1"><?php echo htmlspecialchars($today_holiday_label); ?></h3>
                            <p class="text-amber-800 text-sm">This is a mandatory national holiday for all employees.</p>
                        </div>

                    <?php elseif ($show_locked_absent): ?>
                        <div class="bg-red-50 border border-red-200 rounded-[2rem] p-8 animate-in">
                            <div class="w-12 h-12 bg-red-100 text-red-500 rounded-2xl flex items-center justify-center mb-4">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <h3 class="font-black text-red-700 text-lg mb-1">Marked Absent</h3>
                            <p class="text-red-600 text-sm">You failed to mark attendance before <?php echo htmlspecialchars($close_display); ?>.</p>
                            <p class="text-red-500 text-xs mt-2">You have been marked Absent for today.</p>
                        </div>

                    <?php elseif ($today_record === null && $before_open): ?>
                        <div class="bg-amber-50 border border-amber-200 rounded-[2rem] p-8 animate-in">
                            <div class="w-12 h-12 bg-amber-100 text-amber-500 rounded-2xl flex items-center justify-center mb-4">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <h3 class="font-black text-amber-700 text-lg mb-1">Not Open Yet</h3>
                            <p class="text-amber-600 text-sm">Attendance marking opens at <?php echo htmlspecialchars($open_display); ?>.</p>
                            <p class="text-amber-500 text-xs mt-2">Please return between <?php echo htmlspecialchars($open_display); ?> and <?php echo htmlspecialchars($close_display); ?> to mark your start of day.</p>
                        </div>

                    <?php elseif ($today_record === null && $can_mark_start): ?>
                        <!-- START OF DAY -->
                        <div class="bg-white/95 backdrop-blur-2xl border border-white/50 rounded-[2.5rem] shadow-sm p-8 animate-in">
                            <h2 class="text-xl font-black text-slate-800 border-b border-slate-100 pb-5 mb-7 flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-emerald-100 flex items-center justify-center text-emerald-600 shadow-sm">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                Start of Day
                            </h2>
                            <p class="text-slate-500 text-sm mb-6">Choose how you are starting today (between <?php echo htmlspecialchars($open_display); ?> and <?php echo htmlspecialchars($close_display); ?>).</p>
                            <div class="space-y-6">
                                <div class="flex flex-wrap gap-4">
                                    <button type="button" id="btnStartInOffice" class="px-8 py-3.5 font-black text-xs uppercase tracking-widest rounded-2xl border-2 transition active:scale-[0.98] bg-emerald-50 text-emerald-700 border-emerald-100 hover:bg-emerald-100">In Office</button>
                                    <button type="button" id="btnStartOutOfOffice" class="px-8 py-3.5 font-black text-xs uppercase tracking-widest rounded-2xl border-2 transition active:scale-[0.98] bg-amber-50 text-amber-700 border-amber-100 hover:bg-amber-100">Out of Office</button>
                                </div>
                                <div id="inOfficeFieldsStart" class="hidden space-y-4 pt-6 border-t border-slate-50 animate-in">
                                    <div>
                                        <label for="locationSelectStart" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Workstation Location <span class="text-red-500">*</span></label>
                                        <select id="locationSelectStart" class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3.5 px-5 font-semibold text-sm text-slate-700 appearance-none cursor-pointer focus:ring-2 focus:ring-blue-500 outline-none">
                                            <option value="">&mdash; Select location &mdash;</option>
                                            <option value="Others">Others</option>
                                        </select>
                                        <div id="locationOthersWrapStart" class="mt-3 hidden">
                                            <input type="text" id="locationOthersTextStart" placeholder="Specify location" class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3.5 px-5 font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none" maxlength="255">
                                        </div>
                                    </div>
                                </div>
                                <div id="outOfOfficeFieldsStart" class="hidden space-y-4 pt-6 border-t border-slate-50 animate-in">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                        <div>
                                            <label for="startOutOfOfficeLocation" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Field Location <span class="text-red-500">*</span></label>
                                            <input type="text" id="startOutOfOfficeLocation" placeholder="e.g. Field visit, Home" class="w-full px-5 py-3.5 bg-slate-50 border border-slate-100 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none" maxlength="255">
                                        </div>
                                        <div>
                                            <label for="startOutOfOfficeReason" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Reason <span class="text-red-500">*</span></label>
                                            <textarea id="startOutOfOfficeReason" rows="2" placeholder="Purpose of visit" class="w-full px-5 py-3.5 bg-slate-50 border border-slate-100 rounded-2xl font-semibold text-sm text-slate-700 resize-none focus:ring-2 focus:ring-blue-500 outline-none" maxlength="2000"></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div id="saveStartWrap" class="hidden pt-6 border-t border-slate-50">
                                    <button type="button" id="btnSubmitStart" class="bg-blue-600 hover:bg-blue-700 text-white px-10 py-4 rounded-[1.5rem] font-black text-xs uppercase tracking-widest shadow-lg shadow-blue-500/20 transition-all flex items-center gap-3">
                                        Start Recording
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                    <p class="text-xs text-slate-400 mt-3">After saving, you can mark Out of Office or Mark End of Day.</p>
                                </div>
                            </div>
                        </div>

                    <?php elseif ($today_record === null): ?>
                        <div class="bg-amber-50 border border-amber-200 rounded-[2rem] p-8 animate-in">
                            <p class="text-amber-700 font-semibold">Attendance marking opens at <?php echo htmlspecialchars($open_display); ?> and closes at <?php echo htmlspecialchars($close_display); ?>.</p>
                        </div>

                    <?php else:
                        $start_type = strtolower(trim((string)($today_record['start_type'] ?? '')));
                        $start_ts   = $today_record['start_ts'];
                        $location   = $today_record['location'] ?? '';
                        $reason     = $today_record['reason'] ?? '';
                        $end_ts     = $today_record['end_ts'] ?? null;
                        $action_labels = [
                            'start_in_office'       => 'In Office',
                            'start_out_of_office'   => 'Out of Office',
                            'start_leave'           => 'Leave',
                            'start_unscheduled_leave'=> 'Unscheduled Leave',
                            'switch_in_office'      => 'In Office',
                            'switch_out_of_office'  => 'Out of Office',
                            'end_of_day'            => 'End of Day'
                        ];
                    ?>

                        <?php if (!$end_ts): ?>
                        <!-- ONGOING ACTIONS -->
                        <div class="bg-white/95 backdrop-blur-2xl border border-white/50 rounded-[2.5rem] shadow-sm p-8 animate-in">
                            <h2 class="text-xl font-black text-slate-800 mb-1">Shift in Progress</h2>
                            <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-7">What would you like to do next?</p>
                            <?php if ($lunch_timer_active): ?>
                            <div id="lunchCountdownBanner" class="mb-6 p-4 rounded-2xl border border-amber-200 bg-amber-50/90 text-amber-900 text-sm font-bold leading-relaxed">
                                <p class="text-[0.65rem] font-black uppercase tracking-widest text-amber-700 mb-2">Lunch &mdash; time remaining</p>
                                <p id="lunchCountdownText" class="text-lg font-black tabular-nums mb-2">--:--</p>
                                <p class="text-xs font-semibold text-amber-800/90">You should mark In Office within 45 minutes. Otherwise you will not be able to Mark In Office if the time exceeds, and you will not be available on the Scheduler to book slots.</p>
                            </div>
                            <?php endif; ?>
                            <?php if ($start_type === 'out_of_office' && $lunch_ooo_miss_blocked): ?>
                            <div class="mb-6 p-4 rounded-2xl border border-red-200 bg-red-50 text-red-800 text-sm font-bold">
                                You are considered as Absent for the rest of the day.
                            </div>
                            <?php endif; ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <?php if ($start_type === 'in_office'): ?>
                                <button type="button" id="btnOutOfOffice" class="flex items-center justify-center gap-3 p-5 rounded-[1.5rem] border-2 border-amber-100 bg-amber-50 text-amber-700 hover:bg-amber-100 transition-all font-black text-[0.65rem] uppercase tracking-widest">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    Out of Office
                                </button>
                                <?php elseif ($start_type === 'out_of_office' && !$lunch_ooo_miss_blocked): ?>
                                <button type="button" id="btnBackToInOffice" class="flex items-center justify-center gap-3 p-5 rounded-[1.5rem] border-2 border-emerald-100 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 transition-all font-black text-[0.65rem] uppercase tracking-widest">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                    Return to Office
                                </button>
                                <?php elseif ($start_type === 'out_of_office' && $lunch_ooo_miss_blocked): ?>
                                <div class="flex items-center justify-center gap-3 p-5 rounded-[1.5rem] border-2 border-slate-100 bg-slate-50 text-slate-400 font-black text-[0.65rem] uppercase tracking-widest cursor-not-allowed">
                                    Mark In Office unavailable
                                </div>
                                <?php endif; ?>
                                <button type="button" id="btnEndOfDay" class="flex items-center justify-center gap-3 p-5 rounded-[1.5rem] border-2 border-slate-100 bg-slate-50 text-slate-600 hover:bg-slate-100 transition-all font-black text-[0.65rem] uppercase tracking-widest">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                    Mark End of Day
                                </button>
                            </div>

                            <?php if ($start_type === 'in_office'): ?>
                            <div id="outOfOfficeFields" class="hidden mt-8 pt-8 border-t border-slate-100 animate-in">
                                <div class="mb-5">
                                    <label for="switchReasonCategory" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Reason <span class="text-red-500">*</span></label>
                                    <select id="switchReasonCategory" class="w-full px-5 py-3.5 bg-slate-50 border border-slate-100 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                                        <option value="">&mdash; Select reason &mdash;</option>
                                        <?php if (!$lunch_already_used_today): ?><option value="lunch">Lunch</option><?php endif; ?>
                                        <option value="other">Other</option>
                                    </select>
                                    <?php if ($lunch_already_used_today): ?>
                                    <p class="text-xs text-slate-500 mt-2">Your lunch break for today is already recorded. Use Other for additional outings.</p>
                                    <?php endif; ?>
                                </div>
                                <div id="switchReasonOtherWrap" class="mb-5 hidden">
                                    <label for="switchReasonOther" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Other (describe) <span class="text-red-500">*</span></label>
                                    <textarea id="switchReasonOther" rows="2" placeholder="e.g. External camp" class="w-full px-5 py-3.5 bg-slate-50 border border-slate-100 rounded-2xl font-semibold text-sm text-slate-700 resize-none focus:ring-2 focus:ring-blue-500 outline-none"></textarea>
                                </div>
                                <div id="switchLocationWrap" class="mb-5 hidden">
                                    <label for="switchLocation" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">New Location <span class="text-red-500">*</span></label>
                                    <input type="text" id="switchLocation" placeholder="e.g. Field visit, Home" class="w-full px-5 py-3.5 bg-slate-50 border border-slate-100 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none" maxlength="255">
                                </div>
                                <button type="button" id="btnSwitchOutOfOffice" class="bg-amber-500 hover:bg-amber-600 text-white px-8 py-3.5 rounded-2xl font-black text-xs uppercase tracking-widest shadow-lg transition-all">Confirm &mdash; Mark Out of Office</button>
                            </div>
                            <?php endif; ?>

                            <?php if ($start_type === 'out_of_office' && !$lunch_ooo_miss_blocked): ?>
                            <div id="backToInOfficeFields" class="hidden mt-8 pt-8 border-t border-slate-100 animate-in">
                                <div class="mb-5">
                                    <label for="backToInOfficeLocationSelect" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">New Location <span class="text-red-500">*</span></label>
                                    <select id="backToInOfficeLocationSelect" class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3.5 px-5 font-semibold text-sm text-slate-700 appearance-none cursor-pointer focus:ring-2 focus:ring-blue-500 outline-none">
                                        <option value="">&mdash; Select location &mdash;</option>
                                        <option value="Others">Others</option>
                                    </select>
                                    <div id="backToInOfficeLocationOtherWrap" class="mt-3 hidden">
                                        <input type="text" id="backToInOfficeLocationOther" placeholder="Specify location" class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3.5 px-5 font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none" maxlength="255">
                                    </div>
                                </div>
                                <button type="button" id="btnMarkInOffice" class="bg-emerald-600 hover:bg-emerald-700 text-white px-8 py-3.5 rounded-2xl font-black text-xs uppercase tracking-widest shadow-lg transition-all">Confirm &mdash; Mark In Office</button>
                            </div>
                            <?php endif; ?>

                            <?php if ($start_type !== 'in_office' && $start_type !== 'out_of_office'): ?>
                            <div class="mt-6 pt-6 border-t border-slate-100">
                                <p class="text-xs text-slate-400">Saves and displays in today's record. You can mark end of day only once per day.</p>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php else: ?>
                        <!-- COMPLETED -->
                        <div class="bg-emerald-50/60 backdrop-blur-xl border border-emerald-100 p-10 rounded-[2.5rem] text-center shadow-sm animate-in">
                            <div class="w-16 h-16 bg-emerald-500 text-white rounded-3xl flex items-center justify-center mx-auto mb-5 shadow-lg shadow-emerald-200">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <h3 class="text-2xl font-black text-emerald-900 mb-2">Workday Finalized</h3>
                            <p class="text-sm font-bold text-emerald-600">Your total hours and activities have been submitted.</p>
                        </div>
                        <?php endif; ?>

                    <?php endif; ?>
                    </div>

                    <!-- Right: Timeline -->
                    <div class="lg:col-span-5">
                        <div class="bg-white/60 backdrop-blur-xl rounded-[2.5rem] border border-white/50 p-7 shadow-sm h-full">
                            <h3 class="text-lg font-black text-slate-800 mb-7 flex items-center gap-3">
                                <div class="w-8 h-8 rounded-lg bg-blue-100 flex items-center justify-center text-blue-600">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                Today's Record
                            </h3>
                            <?php if (empty($today_log) && $today_record === null): ?>
                            <div class="py-16 text-center opacity-30 flex flex-col items-center gap-3">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-12 h-12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <p class="text-xs font-black uppercase tracking-[0.2em]">No Activity Logged</p>
                            </div>
                            <?php elseif (!empty($today_log)): ?>
                            <div class="space-y-6 relative before:absolute before:left-[23px] before:top-4 before:bottom-4 before:w-[2px] before:bg-slate-100">
                                <?php
                                $al = ['start_in_office'=>'In Office','start_out_of_office'=>'Out of Office','start_leave'=>'Leave','start_unscheduled_leave'=>'Unscheduled Leave','switch_in_office'=>'In Office','switch_out_of_office'=>'Out of Office','end_of_day'=>'End of Day'];
                                foreach ($today_log as $entry) {
                                    $ts  = $entry['logged_at'];
                                    $act = $entry['action'] ?? '';
                                    $loc = trim($entry['location'] ?? '');
                                    $rea = trim($entry['reason']  ?? '');
                                    $label  = $al[$act] ?? $act;
                                    $is_end = ($act === 'end_of_day');
                                    $dot    = $is_end ? 'bg-red-500' : 'bg-blue-600';
                                    echo '<div class="relative pl-14">';
                                    echo '<div class="absolute left-0 top-1 w-12 h-12 rounded-full border-4 border-white shadow-sm flex items-center justify-center z-10 ' . $dot . ' text-white">';
                                    echo $is_end
                                        ? '<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>'
                                        : '<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
                                    echo '</div>';
                                    echo '<div class="flex justify-between items-start mb-1"><h4 class="font-black text-slate-800 text-sm leading-tight">' . htmlspecialchars($label) . '</h4><span class="text-[0.6rem] font-black text-blue-500 bg-blue-50 px-2 py-1 rounded-full whitespace-nowrap">' . date('g:i A', strtotime($ts)) . '</span></div>';
                                    if ($loc !== '') echo '<p class="text-[0.7rem] font-bold text-slate-400 flex items-center gap-1 mt-1"><svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg> ' . htmlspecialchars($loc) . '</p>';
                                    if ($rea !== '') echo '<div class="mt-2 p-3 bg-slate-50/80 rounded-2xl text-[0.7rem] font-medium text-slate-500 border border-slate-100 italic leading-relaxed">&ldquo;' . htmlspecialchars($rea) . '&rdquo;</div>';
                                    echo '</div>';
                                }
                                ?>
                            </div>
                            <?php elseif ($today_record !== null):
                                $st  = strtolower(trim((string)($today_record['start_type'] ?? '')));
                                $sts = $today_record['start_ts'];
                                $etl = $today_record['end_ts'] ?? null;
                                $stl = ['in_office'=>'In Office','out_of_office'=>'Out of Office','leave'=>'Leave','unscheduled_leave'=>'Unscheduled Leave'];
                            ?>
                            <div class="space-y-6 relative before:absolute before:left-[23px] before:top-4 before:bottom-4 before:w-[2px] before:bg-slate-100">
                                <div class="relative pl-14">
                                    <div class="absolute left-0 top-1 w-12 h-12 rounded-full border-4 border-white shadow-sm flex items-center justify-center z-10 bg-blue-600 text-white">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </div>
                                    <div class="flex justify-between items-start mb-1">
                                        <h4 class="font-black text-slate-800 text-sm"><?php echo $stl[$st] ?? $st ?: '&mdash;'; ?></h4>
                                        <span class="text-[0.6rem] font-black text-blue-500 bg-blue-50 px-2 py-1 rounded-full whitespace-nowrap"><?php echo date('g:i A', strtotime($sts)); ?></span>
                                    </div>
                                    <?php if (!empty($today_record['location'])): ?>
                                    <p class="text-[0.7rem] font-bold text-slate-400 mt-1"><?php echo htmlspecialchars($today_record['location']); ?></p>
                                    <?php endif; ?>
                                </div>
                                <?php if ($etl): ?>
                                <div class="relative pl-14">
                                    <div class="absolute left-0 top-1 w-12 h-12 rounded-full border-4 border-white shadow-sm flex items-center justify-center z-10 bg-red-500 text-white">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    </div>
                                    <div class="flex justify-between items-start">
                                        <h4 class="font-black text-slate-800 text-sm">End of Day</h4>
                                        <span class="text-[0.6rem] font-black text-blue-500 bg-blue-50 px-2 py-1 rounded-full whitespace-nowrap"><?php echo date('g:i A', strtotime($etl)); ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                </div><!-- end grid -->
            </div><!-- end max-w -->
        </div><!-- end scroll -->
    </main>

    <script>
(function() {
    var officeLocationsMap = {};

    function calculateGeoDistanceMeters(lat1, lon1, lat2, lon2) {
        var R = 6371000;
        var dLat = (lat2 - lat1) * Math.PI / 180;
        var dLon = (lon2 - lon1) * Math.PI / 180;
        var a = Math.sin(dLat/2) * Math.sin(dLat/2) +
                Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                Math.sin(dLon/2) * Math.sin(dLon/2);
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));
    }

    function verifyOfficeGeofence(locName, userLat, userLng) {
        if (!locName || locName === 'Other' || locName === 'Others') {
            return { allowed: true };
        }
        var loc = officeLocationsMap[locName];
        if (!loc || loc.latitude === null || loc.longitude === null) {
            return { allowed: true };
        }
        var radius = loc.geofence_radius || 100;
        var dist = calculateGeoDistanceMeters(parseFloat(loc.latitude), parseFloat(loc.longitude), userLat, userLng);
        if (dist > radius) {
            return {
                allowed: false,
                distance: Math.round(dist),
                radius: radius,
                message: 'Geo-fence restriction: You are ' + Math.round(dist) + 'm away from "' + locName + '". "In Office" is only permitted within ' + radius + ' meters.'
            };
        }
        return { allowed: true, distance: Math.round(dist), radius: radius };
    }

    // Dynamic office locations loader
    function loadOfficeLocations() {
        fetch('get_office_locations.php')
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (!d.ok || !d.locations) return;
                d.locations.forEach(function(loc) {
                    officeLocationsMap[loc.location_name] = loc;
                });
                var selectors = ['locationSelectStart', 'backToInOfficeLocationSelect'];
                selectors.forEach(function(selId) {
                    var sel = document.getElementById(selId);
                    if (!sel) return;
                    var otherOpt = sel.querySelector('option[value="Others"]');
                    d.locations.forEach(function(loc) {
                        var opt = document.createElement('option');
                        opt.value = loc.location_name;
                        opt.textContent = loc.location_name;
                        if (loc.latitude !== null && loc.longitude !== null) {
                            opt.setAttribute('data-lat', loc.latitude);
                            opt.setAttribute('data-lng', loc.longitude);
                            opt.setAttribute('data-radius', loc.geofence_radius || 100);
                        }
                        if (otherOpt) sel.insertBefore(opt, otherOpt);
                        else sel.appendChild(opt);
                    });
                });
            });
    }
    loadOfficeLocations();

    var locationSelectStart = document.getElementById('locationSelectStart');
    var locationOthersWrapStart = document.getElementById('locationOthersWrapStart');
    var locationOthersTextStart = document.getElementById('locationOthersTextStart');
    var btnSubmitStart = document.getElementById('btnSubmitStart');
    var btnStartInOffice = document.getElementById('btnStartInOffice');
    var btnStartOutOfOffice = document.getElementById('btnStartOutOfOffice');
    var inOfficeFieldsStart = document.getElementById('inOfficeFieldsStart');
    var outOfOfficeFieldsStart = document.getElementById('outOfOfficeFieldsStart');
    var saveStartWrap = document.getElementById('saveStartWrap');
    var messageEl = document.getElementById('message');
    var outOfOfficeFields = document.getElementById('outOfOfficeFields');
    var startType = '';
    var switchReasonCategory = document.getElementById('switchReasonCategory');
    var switchReasonOtherWrap = document.getElementById('switchReasonOtherWrap');
    var switchLocationWrap = document.getElementById('switchLocationWrap');
    var lunchDeadlineMs = <?php echo (int) $lunch_deadline_epoch_ms; ?>;

    function syncSwitchOooFieldVisibility() {
        var cat = switchReasonCategory ? switchReasonCategory.value : '';
        if (switchReasonOtherWrap) switchReasonOtherWrap.classList.toggle('hidden', cat !== 'other');
        if (switchLocationWrap) switchLocationWrap.classList.toggle('hidden', cat !== 'lunch' && cat !== 'other');
    }
    if (switchReasonCategory) switchReasonCategory.addEventListener('change', syncSwitchOooFieldVisibility);

    function showMessage(text, isError) {
        if (!messageEl) return;
        messageEl.textContent = text;
        messageEl.className = 'mb-6 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-50 border border-red-200 text-red-700' : 'bg-emerald-50 border border-emerald-200 text-emerald-700');
        messageEl.classList.remove('hidden');
    }

    function showStartInOffice() {
        startType = 'in_office';
        if (btnStartInOffice) { btnStartInOffice.classList.add('bg-green-600/40', 'border-green-400'); }
        if (btnStartOutOfOffice) btnStartOutOfOffice.classList.remove('bg-amber-600/40', 'border-amber-400');
        if (inOfficeFieldsStart) inOfficeFieldsStart.classList.remove('hidden');
        if (outOfOfficeFieldsStart) outOfOfficeFieldsStart.classList.add('hidden');
        if (saveStartWrap) saveStartWrap.classList.remove('hidden');
    }
    function showStartOutOfOffice() {
        startType = 'out_of_office';
        if (btnStartOutOfOffice) { btnStartOutOfOffice.classList.add('bg-amber-600/40', 'border-amber-400'); }
        if (btnStartInOffice) btnStartInOffice.classList.remove('bg-green-600/40', 'border-green-400');
        if (outOfOfficeFieldsStart) outOfOfficeFieldsStart.classList.remove('hidden');
        if (inOfficeFieldsStart) inOfficeFieldsStart.classList.add('hidden');
        if (saveStartWrap) saveStartWrap.classList.remove('hidden');
    }
    if (btnStartInOffice) btnStartInOffice.addEventListener('click', showStartInOffice);
    if (btnStartOutOfOffice) btnStartOutOfOffice.addEventListener('click', showStartOutOfOffice);

    if (locationSelectStart && locationOthersWrapStart) {
        locationSelectStart.addEventListener('change', function() {
            if (this.value === 'Others') locationOthersWrapStart.classList.remove('hidden');
            else { locationOthersWrapStart.classList.add('hidden'); if (locationOthersTextStart) locationOthersTextStart.value = ''; }
        });
    }
    if (btnSubmitStart) {
        btnSubmitStart.addEventListener('click', function() {
            var location = '', reason = '';
            if (startType === 'in_office') {
                var locVal = locationSelectStart ? locationSelectStart.value : '';
                if (!locVal) { showMessage('Please select a location.', true); return; }
                location = (locVal === 'Others') ? (locationOthersTextStart ? locationOthersTextStart.value.trim() : '') : locVal;
                if (locVal === 'Others' && !location) { showMessage('Please enter the location (mandatory for Others).', true); return; }
            } else if (startType === 'out_of_office') {
                location = document.getElementById('startOutOfOfficeLocation') ? document.getElementById('startOutOfOfficeLocation').value.trim() : '';
                reason = document.getElementById('startOutOfOfficeReason') ? document.getElementById('startOutOfOfficeReason').value.trim() : '';
                if (!location) { showMessage('Location is required when marking Out of Office.', true); return; }
                if (!reason) { showMessage('Reason is required when marking Out of Office.', true); return; }
            } else {
                showMessage('Please select In Office or Out of Office first.', true);
                return;
            }
            var sendStart = function(userLat, userLng, userAcc) {
                var fd = new FormData();
                fd.append('action', 'start');
                fd.append('start_type', startType);
                fd.append('location', location);
                fd.append('reason', reason);
                if (userLat !== undefined && userLat !== null) {
                    fd.append('lat', String(userLat));
                    fd.append('lng', String(userLng));
                    fd.append('acc', String(userAcc || 0));
                }
                fetch('save_it_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.ok) { showMessage(d.message || 'Saved.'); setTimeout(function() { window.location.reload(); }, 800); }
                        else { showMessage(d.message || 'Failed.', true); btnSubmitStart.disabled = false; }
                    })
                    .catch(function() { showMessage('Request failed.', true); btnSubmitStart.disabled = false; });
            };

            btnSubmitStart.disabled = true;

            if (startType === 'in_office') {
                if (!navigator.geolocation) {
                    showMessage('Location services are not available in this browser.', true);
                    btnSubmitStart.disabled = false;
                    return;
                }
                navigator.geolocation.getCurrentPosition(function(pos) {
                    var gf = verifyOfficeGeofence(location, pos.coords.latitude, pos.coords.longitude);
                    if (!gf.allowed) {
                        showMessage(gf.message, true);
                        btnSubmitStart.disabled = false;
                        return;
                    }
                    sendStart(pos.coords.latitude, pos.coords.longitude, pos.coords.accuracy);
                }, function(err) {
                    showMessage('Location permission is required to mark In Office attendance: ' + (err.message || 'Permission denied'), true);
                    btnSubmitStart.disabled = false;
                }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
            } else {
                sendStart();
            }
        });
    }
    var btnOutOfOffice = document.getElementById('btnOutOfOffice');
    if (btnOutOfOffice && outOfOfficeFields) {
        btnOutOfOffice.addEventListener('click', function() {
            outOfOfficeFields.classList.toggle('hidden');
            if (!outOfOfficeFields.classList.contains('hidden')) {
                if (switchReasonCategory) switchReasonCategory.value = '';
                var so = document.getElementById('switchReasonOther');
                var sl = document.getElementById('switchLocation');
                if (so) so.value = '';
                if (sl) sl.value = '';
                syncSwitchOooFieldVisibility();
            }
        });
    }
    var btnSwitchOutOfOffice = document.getElementById('btnSwitchOutOfOffice');
    if (btnSwitchOutOfOffice) {
        btnSwitchOutOfOffice.addEventListener('click', function() {
            var cat = switchReasonCategory ? switchReasonCategory.value : '';
            var location = document.getElementById('switchLocation') ? document.getElementById('switchLocation').value.trim() : '';
            var reasonOther = document.getElementById('switchReasonOther') ? document.getElementById('switchReasonOther').value.trim() : '';
            if (!cat || (cat !== 'lunch' && cat !== 'other')) { showMessage('Please select Lunch or Other.', true); return; }
            if (!location) { showMessage('Location is required.', true); return; }
            if (cat === 'other' && !reasonOther) { showMessage('Please enter a reason for Other.', true); return; }
            var fd = new FormData();
            fd.append('action', 'switch_out_of_office');
            fd.append('reason_category', cat);
            fd.append('location', location);
            fd.append('reason_other', reasonOther);
            btnSwitchOutOfOffice.disabled = true;
            fetch('save_it_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) { showMessage(d.message || 'Updated.'); setTimeout(function() { window.location.reload(); }, 800); }
                    else { showMessage(d.message || 'Failed.', true); btnSwitchOutOfOffice.disabled = false; }
                })
                .catch(function() { showMessage('Request failed.', true); btnSwitchOutOfOffice.disabled = false; });
        });
    }
    var backToInOfficeLocationSelect = document.getElementById('backToInOfficeLocationSelect');
    var backToInOfficeLocationOtherWrap = document.getElementById('backToInOfficeLocationOtherWrap');
    var backToInOfficeLocationOther = document.getElementById('backToInOfficeLocationOther');
    var btnBackToInOffice = document.getElementById('btnBackToInOffice');
    var btnMarkInOffice = document.getElementById('btnMarkInOffice');
    if (backToInOfficeLocationSelect && backToInOfficeLocationOtherWrap) {
        backToInOfficeLocationSelect.addEventListener('change', function() {
            if (this.value === 'Others') backToInOfficeLocationOtherWrap.classList.remove('hidden');
            else { backToInOfficeLocationOtherWrap.classList.add('hidden'); if (backToInOfficeLocationOther) backToInOfficeLocationOther.value = ''; }
        });
    }
    if (btnBackToInOffice && document.getElementById('backToInOfficeFields')) {
        btnBackToInOffice.addEventListener('click', function() { document.getElementById('backToInOfficeFields').classList.toggle('hidden'); });
    }
    if (btnMarkInOffice) {
        btnMarkInOffice.addEventListener('click', function() {
            var locVal = backToInOfficeLocationSelect ? backToInOfficeLocationSelect.value : '';
            if (!locVal) { showMessage('Please select a location.', true); return; }
            var location = (locVal === 'Others') ? (backToInOfficeLocationOther ? backToInOfficeLocationOther.value.trim() : '') : locVal;
            if (locVal === 'Others' && !location) { showMessage('Please enter the location (mandatory for Others).', true); return; }
            btnMarkInOffice.disabled = true;
            if (!navigator.geolocation) {
                showMessage('Location services are not available in this browser.', true);
                btnMarkInOffice.disabled = false;
                return;
            }
            navigator.geolocation.getCurrentPosition(function(pos) {
                var gf = verifyOfficeGeofence(location, pos.coords.latitude, pos.coords.longitude);
                if (!gf.allowed) {
                    showMessage(gf.message, true);
                    btnMarkInOffice.disabled = false;
                    return;
                }
                var fd = new FormData();
                fd.append('action', 'switch_in_office');
                fd.append('location', location);
                fd.append('lat', String(pos.coords.latitude));
                fd.append('lng', String(pos.coords.longitude));
                fd.append('acc', String(pos.coords.accuracy || 0));
                fetch('save_it_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.ok) { showMessage(d.message || 'Updated.'); setTimeout(function() { window.location.reload(); }, 800); }
                        else { showMessage(d.message || 'Failed.', true); btnMarkInOffice.disabled = false; }
                    })
                    .catch(function() { showMessage('Request failed.', true); btnMarkInOffice.disabled = false; });
            }, function(err) {
                showMessage('Location permission is required to return to office: ' + (err.message || 'Permission denied'), true);
                btnMarkInOffice.disabled = false;
            }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
        });
    }
    var btnEndOfDay = document.getElementById('btnEndOfDay');
    if (btnEndOfDay) {
        btnEndOfDay.addEventListener('click', function() {
            var fd = new FormData();
            fd.append('action', 'end');
            btnEndOfDay.disabled = true;
            fetch('save_it_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) { showMessage(d.message || 'End of day recorded.'); setTimeout(function() { window.location.reload(); }, 800); }
                    else { showMessage(d.message || 'Failed.', true); btnEndOfDay.disabled = false; }
                })
                .catch(function() { showMessage('Request failed.', true); btnEndOfDay.disabled = false; });
        });
    }
    if (lunchDeadlineMs > 0) {
        var lunchEl = document.getElementById('lunchCountdownText');
        function lunchTick() {
            var left = Math.max(0, Math.floor((lunchDeadlineMs - Date.now()) / 1000));
            var m = Math.floor(left / 60), s = left % 60;
            if (lunchEl) lunchEl.textContent = m + ':' + (s < 10 ? '0' : '') + s;
            if (left <= 0) { window.location.reload(); return; }
            setTimeout(lunchTick, 1000);
        }
        lunchTick();
    }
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


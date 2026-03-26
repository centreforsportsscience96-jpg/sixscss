<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

// Enable error output only for debugging (avoid exposing errors for normal users).
if (isset($_GET['debug']) && $_GET['debug'] == '1') {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
}

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
    header("Location: login.html");
    exit;
}

$registration_id = (int) ($_SESSION['registration_id'] ?? 0);
if ($registration_id <= 0) {
    header("Location: intern_dashboard.php");
    exit;
}

// Mark that intern has visited My Attendance today (so they can access rest of dashboard even if they don't mark within time limit)
$_SESSION['intern_attendance_visited_date'] = date('Y-m-d');

$today = date('Y-m-d');
$today_record = null;
$today_log = [];
$attendance_config = null;
$days_attended = 0;
$total_attendance_days = 24;

{
    $conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn->connect_error) {
        $conn->query("SET time_zone = '+05:30'");
        $tbl = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'");
        if (!$tbl || $tbl->num_rows === 0) {
            $conn->query("CREATE TABLE intern_self_attendance (
                id INT AUTO_INCREMENT PRIMARY KEY,
                registration_id INT NOT NULL,
                attendance_date DATE NOT NULL,
                start_type ENUM('in_office', 'out_of_office', 'leave') NOT NULL,
                start_ts DATETIME NOT NULL,
                location VARCHAR(255) NULL,
                reason TEXT NULL,
                end_ts DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_intern_date (registration_id, attendance_date),
                KEY idx_date (attendance_date),
                KEY idx_reg_date (registration_id, attendance_date)
            )");
        }
        $stmt = $conn->prepare("SELECT attendance_date, start_type, start_ts, location, reason, end_ts FROM intern_self_attendance WHERE registration_id = ? AND attendance_date = ?");
        if ($stmt) {
            $stmt->bind_param("is", $registration_id, $today);
            $stmt->execute();
            $res = $stmt->get_result();
            $today_record = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
            $stmt->close();
        }
        $log_table = $conn->query("SHOW TABLES LIKE 'intern_self_attendance_log'");
        if ($log_table && $log_table->num_rows > 0) {
            $log_stmt = $conn->prepare("SELECT logged_at, action, location, reason FROM intern_self_attendance_log WHERE registration_id = ? AND attendance_date = ? ORDER BY logged_at ASC");
            if ($log_stmt) {
                $log_stmt->bind_param("is", $registration_id, $today);
                $log_stmt->execute();
                $log_res = $log_stmt->get_result();
                while ($log_res && $row = $log_res->fetch_assoc()) $today_log[] = $row;
                $log_stmt->close();
            }
        }
        $intern_college = null;
        $reg_stmt = $conn->prepare("SELECT college FROM registrations WHERE id = ? LIMIT 1");
        if ($reg_stmt) {
            $reg_stmt->bind_param("i", $registration_id);
            $reg_stmt->execute();
            $reg_res = $reg_stmt->get_result();
            if ($reg_res && $row = $reg_res->fetch_assoc()) $intern_college = $row['college'] ?? null;
            $reg_stmt->close();
        }
        require_once __DIR__ . '/attendance_rules_config.php';
        $attendance_config = get_attendance_time_config($conn, 'Interns', $intern_college);
        // Official days present: specialist override (intern_attendance present) OR intern marked start of day (intern_self_attendance, no override)
        $t_ia = $conn->query("SHOW TABLES LIKE 'intern_attendance'");
        $has_ia = $t_ia && $t_ia->num_rows > 0;
        if ($has_ia) {
            $count_stmt = $conn->prepare("SELECT COUNT(DISTINCT d) AS cnt FROM (
                SELECT attendance_date AS d FROM intern_attendance WHERE registration_id = ? AND LOWER(TRIM(COALESCE(status,''))) = 'present'
                UNION
                SELECT s.attendance_date AS d FROM intern_self_attendance s WHERE s.registration_id = ? AND NOT EXISTS (SELECT 1 FROM intern_attendance a WHERE a.registration_id = s.registration_id AND a.attendance_date = s.attendance_date)
            ) t");
            if ($count_stmt) {
                $count_stmt->bind_param("ii", $registration_id, $registration_id);
                $count_stmt->execute();
                $count_res = $count_stmt->get_result();
                if ($count_res && $row = $count_res->fetch_assoc()) $days_attended = (int)($row['cnt'] ?? 0);
                $count_stmt->close();
            }
        } else {
            $count_stmt = $conn->prepare("SELECT COUNT(DISTINCT attendance_date) AS cnt FROM intern_self_attendance WHERE registration_id = ?");
            if ($count_stmt) {
                $count_stmt->bind_param("i", $registration_id);
                $count_stmt->execute();
                $count_res = $count_stmt->get_result();
                if ($count_res && $row = $count_res->fetch_assoc()) $days_attended = (int)($row['cnt'] ?? 0);
                $count_stmt->close();
            }
        }
        $conn->close();
    }
}
if (empty($attendance_config)) {
    $attendance_config = [
        'open_minutes' => 8 * 60 + 55,
        'close_minutes' => 9 * 60 + 30,
        'open_display' => '8:55 AM',
        'close_display' => '9:30 AM',
    ];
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
$show_locked_absent = $today_record === null && $after_close;
$can_mark_start = $today_record === null && $window_open;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>My Attendance | Intern</title>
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
<body class="bg-[#f4f8fb] text-[#0a192f] antialiased flex h-screen overflow-hidden relative font-sans">

    <?php if (isset($_GET['debug']) && $_GET['debug'] == '1'): ?>
        <div style="position:fixed;top:0;left:0;right:0;z-index:9999;background:#111827;color:#fff;padding:8px 12px;font:12px/1.4 monospace;white-space:pre-wrap;box-shadow:0 2px 10px rgba(0,0,0,0.2)">
DEBUG intern_attendance.php
show_locked_absent=<?php echo $show_locked_absent ? '1' : '0'; ?>
today_record=<?php echo $today_record ? '1' : '0'; ?>
before_open=<?php echo $before_open ? '1' : '0'; ?>
can_mark_start=<?php echo $can_mark_start ? '1' : '0'; ?>
open_minutes=<?php echo htmlspecialchars((string)$open_minutes); ?>
close_minutes=<?php echo htmlspecialchars((string)$close_minutes); ?>
        </div>
    <?php endif; ?>

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php 
    $intern_nav_active = 'attendance';
    require_once __DIR__ . '/includes/intern_sidebar.php'; 
    ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">

        <header class="bg-transparent z-10 relative p-4 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
                <div class="flex items-center gap-2">
                    <span class="text-[#005af5] text-2xl">⚡</span>
                    <span class="font-bold">Sports Science Engine</span>
                </div>
                <div class="relative">
                    <button type="button" id="notificationBell" class="p-2 rounded-lg text-slate-500 hover:text-[#005af5] hover:bg-white transition relative" aria-label="Notifications">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        <span id="notificationBadge" class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 flex items-center justify-center text-[10px] font-bold text-white bg-red-500 rounded-full hidden">0</span>
                    </button>
                    <div id="notificationPanel" class="hidden absolute right-0 top-full mt-2 w-[360px] max-h-[420px] bg-white/80 backdrop-blur-2xl border border-white rounded-xl shadow-xl z-50 flex flex-col overflow-hidden">
                        <div class="p-3 border-b border-white/50 flex justify-between items-center">
                            <span class="font-semibold text-[#0a192f]">Notifications</span>
                            <button type="button" id="notificationPanelClose" class="p-1 text-slate-500 hover:text-white">✕</button>
                        </div>
                        <div id="notificationList" class="flex-1 overflow-y-auto p-2 space-y-2 min-h-[120px]">
                            <p id="notificationLoading" class="text-slate-500 text-sm py-4 text-center">Loading…</p>
                            <p id="notificationEmpty" class="text-slate-500 text-sm py-4 text-center hidden">No notifications</p>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="max-w-5xl mx-auto">
                
                <div class="mb-8 p-2">
                    <h1 class="text-3xl font-black text-slate-800 tracking-tight leading-tight">My Attendance</h1>
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mt-1">Daily logging &amp; official records</p>
                </div>

                <!-- Date / Status Badge Card -->
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-[2rem] p-6 shadow-sm mb-8 animate-in">
                    <p class="text-[0.6rem] font-black text-slate-400 uppercase tracking-[0.2em] mb-2">Active Session</p>
                    <div class="flex items-center justify-between flex-wrap gap-3">
                        <p class="text-xl font-black text-slate-800 tracking-tight"><?php echo date('l, F j, Y'); ?></p>
                        <?php
                        $badge_label = 'Pending';
                        $badge_cls = 'bg-blue-50 text-blue-600 border-blue-100';
                        if ($today_record !== null) {
                            if (!($today_record['end_ts'] ?? null)) { $badge_label = 'Online'; $badge_cls = 'bg-emerald-50 text-emerald-600 border-emerald-100'; }
                            else { $badge_label = 'Completed'; $badge_cls = 'bg-slate-100 text-slate-500 border-slate-200'; }
                        } elseif ($show_locked_absent) {
                            $badge_label = 'Absent'; $badge_cls = 'bg-red-50 text-red-600 border-red-100';
                        }
                        ?>
                        <span class="px-4 py-1.5 rounded-full text-[0.65rem] font-black uppercase tracking-widest border <?php echo $badge_cls; ?>"><?php echo $badge_label; ?></span>
                    </div>
                    <p class="text-xs text-slate-400 mt-3">Days attended: <span class="font-black text-slate-700"><?php echo $days_attended; ?> / <?php echo $total_attendance_days; ?></span></p>
                </div>

                <div id="message" class="hidden mb-6 p-4 rounded-xl text-sm"></div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">

                    <!-- Left: Action Area -->
                    <div class="lg:col-span-7 space-y-6">

                    <?php if ($show_locked_absent): ?>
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
                                Mark Start of Day
                            </h2>
                            <p class="text-slate-500 text-sm mb-6">Choose how you are starting today (between <?php echo htmlspecialchars($open_display); ?> and <?php echo htmlspecialchars($close_display); ?>).</p>
                            <div class="space-y-6">
                                <div class="flex flex-wrap gap-4">
                                    <button type="button" id="btnInOffice" class="px-8 py-3.5 font-black text-xs uppercase tracking-widest rounded-2xl border-2 transition active:scale-[0.98] bg-emerald-50 text-emerald-700 border-emerald-100 hover:bg-emerald-100">In Office</button>
                                    <button type="button" id="btnOutOfOffice" class="px-8 py-3.5 font-black text-xs uppercase tracking-widest rounded-2xl border-2 transition active:scale-[0.98] bg-amber-50 text-amber-700 border-amber-100 hover:bg-amber-100">Out of Office</button>
                                </div>
                                <input type="hidden" id="startType" name="start_type" value="">
                                <div id="inOfficeFields" class="hidden space-y-4 pt-6 border-t border-slate-50 animate-in">
                                    <div>
                                        <label for="locationSelectInOffice" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Workstation Location <span class="text-red-500">*</span></label>
                                        <select id="locationSelectInOffice" class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3.5 px-5 font-semibold text-sm text-slate-700 appearance-none cursor-pointer focus:ring-2 focus:ring-blue-500 outline-none">
                                            <option value="">— Select location —</option>
                                            <option value="CSS Kanteerva">CSS Kanteerva</option>
                                            <option value="Other">Other</option>
                                        </select>
                                        <div id="locationOtherWrapInOffice" class="mt-3 hidden">
                                            <input type="text" id="locationOtherInOffice" placeholder="Enter specific location" class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3.5 px-5 font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none" maxlength="255">
                                        </div>
                                    </div>
                                </div>
                                <div id="outOfOfficeFields" class="hidden space-y-4 pt-6 border-t border-slate-50 animate-in">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                        <div>
                                            <label for="location" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Field Location <span class="text-red-500">*</span></label>
                                            <input type="text" id="location" placeholder="e.g. Field visit, Home" class="w-full px-5 py-3.5 bg-slate-50 border border-slate-100 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none" maxlength="255">
                                        </div>
                                        <div>
                                            <label for="reason" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Reason <span class="text-red-500">*</span></label>
                                            <textarea id="reason" rows="2" placeholder="e.g. External camp" class="w-full px-5 py-3.5 bg-slate-50 border border-slate-100 rounded-2xl font-semibold text-sm text-slate-700 resize-none focus:ring-2 focus:ring-blue-500 outline-none" maxlength="2000"></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div class="pt-6 border-t border-slate-50 flex gap-3 flex-wrap">
                                    <button type="button" id="btnSubmitStartGenericIn" class="bg-blue-600 hover:bg-blue-700 text-white px-10 py-4 rounded-[1.5rem] font-black text-xs uppercase tracking-widest shadow-lg shadow-blue-500/20 transition-all flex items-center gap-3">
                                        Save Start of Day
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                    <button type="button" id="btnSubmitStartGenericOut" class="hidden bg-blue-600 hover:bg-blue-700 text-white px-10 py-4 rounded-[1.5rem] font-black text-xs uppercase tracking-widest shadow-lg shadow-blue-500/20 transition-all flex items-center gap-3">
                                        Save Start of Day
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                    <?php elseif ($today_record !== null):
                        $start_type = $today_record['start_type'];
                        $start_ts = $today_record['start_ts'];
                        $location = $today_record['location'] ?? '';
                        $reason = $today_record['reason'] ?? '';
                        $end_ts = $today_record['end_ts'] ?? null;
                        $action_labels = ['start_in_office' => 'In Office', 'start_out_of_office' => 'Out of Office', 'start_leave' => 'Leave', 'switch_in_office' => 'In Office', 'switch_out_of_office' => 'Out of Office', 'end_of_day' => 'End of Day'];
                    ?>

                        <?php if (!$end_ts): ?>
                        <!-- ONGOING ACTIONS -->
                        <div class="bg-white/95 backdrop-blur-2xl border border-white/50 rounded-[2.5rem] shadow-sm p-8 animate-in">
                            <h2 class="text-xl font-black text-slate-800 mb-1">Shift in Progress</h2>
                            <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-7">What would you like to do next?</p>
                            <?php if ($start_type === 'in_office'): ?>
                            <div class="space-y-5">
                                <div class="p-5 rounded-[1.5rem] border-2 border-amber-100 bg-amber-50">
                                    <p class="text-[0.6rem] font-black uppercase tracking-widest text-amber-600 mb-3">Going Out of Office?</p>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                        <div>
                                            <label for="switchLocation" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Location <span class="text-red-500">*</span></label>
                                            <input type="text" id="switchLocation" placeholder="e.g. Field visit" class="w-full px-4 py-3 bg-white border border-amber-100 rounded-xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-amber-400 outline-none" maxlength="255">
                                        </div>
                                        <div>
                                            <label for="switchReason" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Reason <span class="text-red-500">*</span></label>
                                            <textarea id="switchReason" rows="2" placeholder="e.g. External camp" class="w-full px-4 py-3 bg-white border border-amber-100 rounded-xl font-semibold text-sm text-slate-700 resize-none focus:ring-2 focus:ring-amber-400 outline-none"></textarea>
                                        </div>
                                    </div>
                                    <button type="button" id="btnSwitchOutOfOffice" class="bg-amber-500 hover:bg-amber-600 text-white px-8 py-3 rounded-xl font-black text-xs uppercase tracking-widest shadow-lg transition-all">Save — Mark Out of Office</button>
                                </div>
                                <button type="button" id="btnEndOfDay" class="w-full flex items-center justify-center gap-3 p-5 rounded-[1.5rem] border-2 border-slate-100 bg-slate-50 text-slate-600 hover:bg-slate-100 transition-all font-black text-[0.65rem] uppercase tracking-widest">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                    Mark End of Day
                                </button>
                            </div>
                            <?php elseif ($start_type === 'out_of_office'): ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                                <button type="button" id="btnBackToInOffice" class="flex items-center justify-center gap-3 p-5 rounded-[1.5rem] border-2 border-emerald-100 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 transition-all font-black text-[0.65rem] uppercase tracking-widest">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                    Return to Office
                                </button>
                                <button type="button" id="btnEndOfDay" class="flex items-center justify-center gap-3 p-5 rounded-[1.5rem] border-2 border-slate-100 bg-slate-50 text-slate-600 hover:bg-slate-100 transition-all font-black text-[0.65rem] uppercase tracking-widest">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                    Mark End of Day
                                </button>
                            </div>
                            <div id="backToInOfficeFields" class="hidden pt-6 border-t border-slate-100 animate-in">
                                <label for="backToInOfficeLocationSelect" class="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">Location <span class="text-red-500">*</span></label>
                                <select id="backToInOfficeLocationSelect" class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3.5 px-5 font-semibold text-sm text-slate-700 appearance-none cursor-pointer focus:ring-2 focus:ring-blue-500 outline-none mb-3">
                                    <option value="">— Select location —</option>
                                    <option value="CSS Kanteerva">CSS Kanteerva</option>
                                    <option value="Other">Other</option>
                                </select>
                                <div id="backToInOfficeLocationOtherWrap" class="mb-4 hidden">
                                    <input type="text" id="backToInOfficeLocationOther" placeholder="Enter specific location" class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3.5 px-5 font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none" maxlength="255">
                                </div>
                                <button type="button" id="btnMarkInOffice" class="bg-emerald-600 hover:bg-emerald-700 text-white px-8 py-3.5 rounded-2xl font-black text-xs uppercase tracking-widest shadow-lg transition-all">Save — Mark In Office</button>
                            </div>
                            <?php else: ?>
                            <button type="button" id="btnEndOfDay" class="w-full flex items-center justify-center gap-3 p-5 rounded-[1.5rem] border-2 border-slate-100 bg-slate-50 text-slate-600 hover:bg-slate-100 transition-all font-black text-[0.65rem] uppercase tracking-widest">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                Mark End of Day
                            </button>
                            <?php endif; ?>
                        </div>
                        <?php else: ?>
                        <!-- COMPLETED -->
                        <div class="bg-emerald-50/60 backdrop-blur-xl border border-emerald-100 p-10 rounded-[2.5rem] text-center shadow-sm animate-in">
                            <div class="w-16 h-16 bg-emerald-500 text-white rounded-3xl flex items-center justify-center mx-auto mb-5 shadow-lg shadow-emerald-200">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <h3 class="text-2xl font-black text-emerald-900 mb-2">Workday Finalized</h3>
                            <p class="text-sm font-bold text-emerald-600">Your attendance has been submitted for today.</p>
                        </div>
                        <?php endif; ?>

                    <?php else: ?>
                        <div class="bg-amber-50 border border-amber-200 rounded-[2rem] p-8 animate-in">
                            <p class="text-amber-700 font-semibold">No attendance data found for today. Please try again later.</p>
                        </div>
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
                                $act_map = ['start_in_office' => 'In Office', 'start_out_of_office' => 'Out of Office', 'start_leave' => 'Leave', 'switch_in_office' => 'In Office', 'switch_out_of_office' => 'Out of Office', 'end_of_day' => 'End of Day'];
                                foreach ($today_log as $entry) {
                                    $ts = $entry['logged_at']; $act = $entry['action'] ?? ''; $loc = trim($entry['location'] ?? ''); $rea = trim($entry['reason'] ?? '');
                                    $label = $act_map[$act] ?? $act;
                                    $is_end = ($act === 'end_of_day');
                                    $dot = $is_end ? 'bg-red-500' : 'bg-blue-600';
                                    echo '<div class="relative pl-14">';
                                    echo '<div class="absolute left-0 top-1 w-12 h-12 rounded-full border-4 border-white shadow-sm flex items-center justify-center z-10 ' . $dot . ' text-white">';
                                    echo $is_end ? '<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>' : '<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
                                    echo '</div>';
                                    echo '<div class="flex justify-between items-start mb-1"><h4 class="font-black text-slate-800 text-sm leading-tight">' . htmlspecialchars($label) . '</h4><span class="text-[0.6rem] font-black text-blue-500 bg-blue-50 px-2 py-1 rounded-full whitespace-nowrap">' . date('g:i A', strtotime($ts)) . '</span></div>';
                                    if ($loc !== '') echo '<p class="text-[0.7rem] font-bold text-slate-400 mt-1">' . htmlspecialchars($loc) . '</p>';
                                    if ($rea !== '') echo '<div class="mt-2 p-3 bg-slate-50/80 rounded-2xl text-[0.7rem] font-medium text-slate-500 border border-slate-100 italic leading-relaxed">&ldquo;' . htmlspecialchars($rea) . '&rdquo;</div>';
                                    echo '</div>';
                                }
                                ?>
                            </div>
                            <?php elseif ($today_record !== null): ?>
                            <div class="space-y-6 relative before:absolute before:left-[23px] before:top-4 before:bottom-4 before:w-[2px] before:bg-slate-100">
                                <div class="relative pl-14">
                                    <div class="absolute left-0 top-1 w-12 h-12 rounded-full border-4 border-white shadow-sm flex items-center justify-center z-10 bg-blue-600 text-white">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </div>
                                    <div class="flex justify-between items-start mb-1">
                                        <h4 class="font-black text-slate-800 text-sm"><?php echo ($today_record['start_type'] === 'in_office' ? 'In Office' : ($today_record['start_type'] === 'leave' ? 'Leave' : 'Out of Office')); ?></h4>
                                        <span class="text-[0.6rem] font-black text-blue-500 bg-blue-50 px-2 py-1 rounded-full whitespace-nowrap"><?php echo date('g:i A', strtotime($today_record['start_ts'])); ?></span>
                                    </div>
                                    <?php if (!empty($today_record['location'])): ?><p class="text-[0.7rem] font-bold text-slate-400 mt-1"><?php echo htmlspecialchars($today_record['location']); ?></p><?php endif; ?>
                                </div>
                                <?php if (!empty($today_record['end_ts'])): ?>
                                <div class="relative pl-14">
                                    <div class="absolute left-0 top-1 w-12 h-12 rounded-full border-4 border-white shadow-sm flex items-center justify-center z-10 bg-red-500 text-white">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    </div>
                                    <div class="flex justify-between items-start">
                                        <h4 class="font-black text-slate-800 text-sm">End of Day</h4>
                                        <span class="text-[0.6rem] font-black text-blue-500 bg-blue-50 px-2 py-1 rounded-full whitespace-nowrap"><?php echo date('g:i A', strtotime($today_record['end_ts'])); ?></span>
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
    var startTypeInput = document.getElementById('startType');
    var btnInOffice = document.getElementById('btnInOffice');
    var btnOutOfOffice = document.getElementById('btnOutOfOffice');
    var inOfficeFields = document.getElementById('inOfficeFields');
    var outOfOfficeFields = document.getElementById('outOfOfficeFields');
    var btnSubmitStartGenericIn = document.getElementById('btnSubmitStartGenericIn');
    var btnSubmitStartGenericOut = document.getElementById('btnSubmitStartGenericOut');
    var btnEndOfDay = document.getElementById('btnEndOfDay');
    var messageEl = document.getElementById('message');
    var locationSelectInOffice = document.getElementById('locationSelectInOffice');
    var locationOtherWrapInOffice = document.getElementById('locationOtherWrapInOffice');
    var locationOtherInOffice = document.getElementById('locationOtherInOffice');

    function showMessage(text, isError) {
        if (!messageEl) return;
        messageEl.textContent = text;
        messageEl.className = 'mb-6 p-4 rounded-xl text-sm font-bold animate-in ' + (isError ? 'bg-red-50 text-red-600 border border-red-100' : 'bg-emerald-50 text-emerald-600 border border-emerald-100');
        messageEl.classList.remove('hidden');
        messageEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    if (locationSelectInOffice && locationOtherWrapInOffice) {
        locationSelectInOffice.addEventListener('change', function() {
            if (this.value === 'Other') locationOtherWrapInOffice.classList.remove('hidden');
            else { locationOtherWrapInOffice.classList.add('hidden'); if (locationOtherInOffice) locationOtherInOffice.value = ''; }
        });
    }
    if (btnInOffice) btnInOffice.addEventListener('click', function() {
        if (startTypeInput) startTypeInput.value = 'in_office';
        this.classList.add('bg-emerald-600', 'text-white', 'border-emerald-600', 'shadow-lg');
        this.classList.remove('bg-emerald-50', 'text-emerald-700', 'border-emerald-100');
        if (btnOutOfOffice) {
            btnOutOfOffice.classList.remove('bg-amber-600', 'text-white', 'border-amber-600', 'shadow-lg');
            btnOutOfOffice.classList.add('bg-amber-50', 'text-amber-700', 'border-amber-100');
        }
        if (inOfficeFields) inOfficeFields.classList.remove('hidden');
        if (outOfOfficeFields) outOfOfficeFields.classList.add('hidden');
        if (btnSubmitStartGenericIn) btnSubmitStartGenericIn.classList.remove('hidden');
        if (btnSubmitStartGenericOut) btnSubmitStartGenericOut.classList.add('hidden');
    });
    if (btnOutOfOffice) btnOutOfOffice.addEventListener('click', function() {
        if (startTypeInput) startTypeInput.value = 'out_of_office';
        this.classList.add('bg-amber-600', 'text-white', 'border-amber-600', 'shadow-lg');
        this.classList.remove('bg-amber-50', 'text-amber-700', 'border-amber-100');
        if (btnInOffice) {
            btnInOffice.classList.remove('bg-emerald-600', 'text-white', 'border-emerald-600', 'shadow-lg');
            btnInOffice.classList.add('bg-emerald-50', 'text-emerald-700', 'border-emerald-100');
        }
        if (inOfficeFields) inOfficeFields.classList.add('hidden');
        if (outOfOfficeFields) outOfOfficeFields.classList.remove('hidden');
        if (btnSubmitStartGenericIn) btnSubmitStartGenericIn.classList.add('hidden');
        if (btnSubmitStartGenericOut) btnSubmitStartGenericOut.classList.remove('hidden');
    });

    const triggerSubmit = () => {
        var startType = startTypeInput ? startTypeInput.value : '';
        if (startType !== 'in_office' && startType !== 'out_of_office') { showMessage('Please select In Office or Out of Office.', true); return; }
        var location = '';
        var reason = '';
        if (startType === 'in_office') {
            var locVal = locationSelectInOffice ? locationSelectInOffice.value : '';
            if (!locVal) { showMessage('Please select a location.', true); return; }
            location = (locVal === 'Other') ? (locationOtherInOffice ? locationOtherInOffice.value.trim() : '') : locVal;
            if (locVal === 'Other' && !location) { showMessage('Please enter the specific location.', true); return; }
        } else if (startType === 'out_of_office') {
            location = document.getElementById('location') ? document.getElementById('location').value.trim() : '';
            if (!location) { showMessage('Location is required when marking Out of Office.', true); return; }
            reason = document.getElementById('reason') ? document.getElementById('reason').value.trim() : '';
            if (!reason) { showMessage('Reason is required when marking Out of Office.', true); return; }
        }
        var fd = new FormData();
        fd.append('action', 'start');
        fd.append('start_type', startType);
        fd.append('location', location);
        fd.append('reason', reason);
        if (btnSubmitStartGenericIn) btnSubmitStartGenericIn.disabled = true;
        if (btnSubmitStartGenericOut) btnSubmitStartGenericOut.disabled = true;
        fetch('save_intern_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok) { showMessage(d.message || 'Saved.'); setTimeout(function() { window.location.reload(); }, 800); }
                else { showMessage(d.message || 'Failed.', true); if (btnSubmitStartGenericIn) btnSubmitStartGenericIn.disabled = false; if (btnSubmitStartGenericOut) btnSubmitStartGenericOut.disabled = false; }
            })
            .catch(function() { showMessage('Request failed.', true); if (btnSubmitStartGenericIn) btnSubmitStartGenericIn.disabled = false; if (btnSubmitStartGenericOut) btnSubmitStartGenericOut.disabled = false; });
    };

    if (btnSubmitStartGenericIn) btnSubmitStartGenericIn.addEventListener('click', triggerSubmit);
    if (btnSubmitStartGenericOut) btnSubmitStartGenericOut.addEventListener('click', triggerSubmit);

    var btnSwitchOutOfOffice = document.getElementById('btnSwitchOutOfOffice');
    if (btnSwitchOutOfOffice) btnSwitchOutOfOffice.addEventListener('click', function() {
        var location = document.getElementById('switchLocation') ? document.getElementById('switchLocation').value.trim() : '';
        var reason = document.getElementById('switchReason') ? document.getElementById('switchReason').value.trim() : '';
        if (!location) { showMessage('Location is required.', true); return; }
        if (!reason) { showMessage('Reason is required when marking Out of Office.', true); return; }
        var fd = new FormData();
        fd.append('action', 'switch_out_of_office');
        fd.append('location', location);
        fd.append('reason', reason);
        btnSwitchOutOfOffice.disabled = true;
        fetch('save_intern_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok) { showMessage(d.message || 'Updated.'); setTimeout(function() { window.location.reload(); }, 800); }
                else { showMessage(d.message || 'Failed.', true); btnSwitchOutOfOffice.disabled = false; }
            })
            .catch(function() { showMessage('Request failed.', true); btnSwitchOutOfOffice.disabled = false; });
    });
    var backToInOfficeLocationSelect = document.getElementById('backToInOfficeLocationSelect');
    var backToInOfficeLocationOtherWrap = document.getElementById('backToInOfficeLocationOtherWrap');
    var backToInOfficeLocationOther = document.getElementById('backToInOfficeLocationOther');
    var btnBackToInOffice = document.getElementById('btnBackToInOffice');
    var btnMarkInOffice = document.getElementById('btnMarkInOffice');
    if (backToInOfficeLocationSelect && backToInOfficeLocationOtherWrap) {
        backToInOfficeLocationSelect.addEventListener('change', function() {
            if (this.value === 'Other') backToInOfficeLocationOtherWrap.classList.remove('hidden');
            else { backToInOfficeLocationOtherWrap.classList.add('hidden'); if (backToInOfficeLocationOther) backToInOfficeLocationOther.value = ''; }
        });
    }
    if (btnBackToInOffice) btnBackToInOffice.addEventListener('click', function() { 
        var fieldsO = document.getElementById('switchOutOfOfficeFields');
        var fieldsI = document.getElementById('backToInOfficeFields');
        if (fieldsO) fieldsO.classList.toggle('hidden');
        if (fieldsI) fieldsI.classList.toggle('hidden');
    });
    if (btnMarkInOffice) btnMarkInOffice.addEventListener('click', function() {
        var locVal = backToInOfficeLocationSelect ? backToInOfficeLocationSelect.value : '';
        if (!locVal) { showMessage('Please select a location.', true); return; }
        var location = (locVal === 'Other') ? (backToInOfficeLocationOther ? backToInOfficeLocationOther.value.trim() : '') : locVal;
        if (locVal === 'Other' && !location) { showMessage('Please enter the specific location.', true); return; }
        var fd = new FormData();
        fd.append('action', 'switch_in_office');
        fd.append('location', location);
        btnMarkInOffice.disabled = true;
        fetch('save_intern_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok) { showMessage(d.message || 'Updated.'); setTimeout(function() { window.location.reload(); }, 800); }
                else { showMessage(d.message || 'Failed.', true); btnMarkInOffice.disabled = false; }
            })
            .catch(function() { showMessage('Request failed.', true); btnMarkInOffice.disabled = false; });
    });
    if (btnEndOfDay) btnEndOfDay.addEventListener('click', function() {
        var fd = new FormData();
        fd.append('action', 'end');
        btnEndOfDay.disabled = true;
        fetch('save_intern_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok) { showMessage(d.message || 'End of day recorded.'); setTimeout(function() { window.location.reload(); }, 800); }
                else { showMessage(d.message || 'Failed.', true); btnEndOfDay.disabled = false; }
            })
            .catch(function() { showMessage('Request failed.', true); btnEndOfDay.disabled = false; });
    });
})();

// Notifications: poll every 30s, show badge, panel with list, mark read on click
(function() {
    var bell = document.getElementById('notificationBell');
    var badge = document.getElementById('notificationBadge');
    var panel = document.getElementById('notificationPanel');
    var listEl = document.getElementById('notificationList');
    var loadingEl = document.getElementById('notificationLoading');
    var emptyEl = document.getElementById('notificationEmpty');
    var closeBtn = document.getElementById('notificationPanelClose');
    if (!bell || !badge || !panel || !listEl) return;

    var cachedMessages = [];
    function fetchNotifications() {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'api_get_notifications.php');
        xhr.onload = function() {
            if (xhr.status !== 200) return;
            try {
                var data = JSON.parse(xhr.responseText);
                if (!data.ok) return;
                cachedMessages = data.messages || [];
                var unread = data.unread_count || 0;
                if (unread > 0) {
                    badge.textContent = unread > 99 ? '99+' : unread;
                    badge.classList.remove('hidden');
                    badge.classList.add('animate-pulse');
                } else {
                    badge.classList.add('hidden');
                    badge.classList.remove('animate-pulse');
                }
                renderList();
            } catch (e) {}
        };
        xhr.send();
    }
    function renderList() {
        loadingEl.classList.add('hidden');
        if (cachedMessages.length === 0) {
            emptyEl.classList.remove('hidden');
            listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });
            return;
        }
        emptyEl.classList.add('hidden');
        var existing = listEl.querySelectorAll('.notif-item');
        existing.forEach(function(n) { n.remove(); });
        cachedMessages.forEach(function(msg) {
            var isUnread = !msg.read_at;
            var div = document.createElement('div');
            div.className = 'notif-item p-3 rounded-lg border ' + (isUnread ? 'bg-blue-100 border-blue-500/40' : 'bg-white/80 border-slate-300');
            div.setAttribute('data-id', msg.id);
            var bodyShort = (msg.body || '').replace(/</g, '&lt;').substring(0, 120) + (msg.body && msg.body.length > 120 ? '…' : '');
            var bodyFull = (msg.body || '').replace(/</g, '&lt;').replace(/\n/g, '<br>');
            div.innerHTML = '<p class="font-medium text-[#0a192f] text-sm">' + (msg.subject || 'No subject').replace(/</g, '&lt;') + '</p>' +
                '<p class="notif-body-short text-slate-500 text-xs mt-1">' + bodyShort + '</p>' +
                '<p class="notif-body-full text-slate-500 text-xs mt-1 hidden whitespace-pre-wrap">' + bodyFull + '</p>' +
                '<p class="text-slate-500 text-xs mt-1">' + (msg.sender_name || '').replace(/</g, '&lt;') + ' · ' + (msg.created_at || '').replace(/</g, '&lt;') + '</p>';
            div.style.cursor = 'pointer';
            div.addEventListener('click', function() {
                markRead(msg.id);
                div.classList.remove('bg-blue-100', 'border-blue-500/40');
                div.classList.add('bg-white/80', 'border-slate-300');
                var shortP = div.querySelector('.notif-body-short');
                var fullP = div.querySelector('.notif-body-full');
                if (shortP && fullP) { shortP.classList.add('hidden'); fullP.classList.remove('hidden'); }
                msg.read_at = new Date().toISOString().slice(0, 19).replace('T', ' ');
                var b = document.getElementById('notificationBadge');
                var c = parseInt(b.textContent, 10) || 0;
                if (c > 1) b.textContent = c - 1; else { b.classList.add('hidden'); b.classList.remove('animate-pulse'); }
            });
            listEl.appendChild(div);
        });
    }
    function markRead(messageId) {
        var form = new FormData();
        form.append('message_id', messageId);
        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'api_mark_message_read.php');
        xhr.send(form);
    }
    bell.addEventListener('click', function(e) {
        e.stopPropagation();
        loadingEl.classList.remove('hidden');
        emptyEl.classList.add('hidden');
        listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });
        fetchNotifications();
        panel.classList.toggle('hidden');
    });
    closeBtn.addEventListener('click', function() { panel.classList.add('hidden'); });
    document.addEventListener('click', function(e) {
        if (panel && !panel.classList.contains('hidden') && !panel.contains(e.target) && !bell.contains(e.target)) panel.classList.add('hidden');
    });
    setInterval(fetchNotifications, 30000);
    fetchNotifications();
})();
    </script>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>

</body>
</html>


<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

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

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> CSS
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-yellow-400 font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="intern_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 bg-yellow-600/20 border border-yellow-500/50 text-yellow-400 rounded-lg font-medium transition">📋 My Attendance</a>
            <a href="intern_internship_program.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 Internship Program</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]">My Attendance</h1>
                <p class="text-slate-500 text-sm mt-1">Mark start and end of day. One entry per day. Timestamps are recorded server-side.</p>
            </div>
            <a href="intern_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-2xl">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <p class="text-slate-500 text-sm uppercase tracking-wider">Today</p>
                    <p class="text-xl font-bold text-white mt-1"><?php echo date('l, F j, Y', strtotime($today)); ?></p>
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <p class="text-slate-500 text-sm uppercase tracking-wider">Attendance</p>
                    <p class="text-xl font-bold text-yellow-400 mt-1"><?php echo (int)$days_attended; ?> / <?php echo (int)$total_attendance_days; ?> days</p>
                </div>
            </div>

            <div id="message" class="hidden mb-6 p-4 rounded-xl text-sm"></div>

            <?php if ($show_locked_absent): ?>
                <div class="bg-red-900/20 border border-red-500/50 rounded-2xl p-6">
                    <p class="text-red-300 font-medium">You failed to mark attendance before <?php echo htmlspecialchars($close_display); ?>.</p>
                    <p class="text-red-200/80 text-sm mt-2">You have been marked Absent for today.</p>
                </div>
            <?php elseif ($today_record === null && $before_open): ?>
                <div class="bg-amber-900/20 border border-amber-500/50 rounded-2xl p-6">
                    <p class="text-amber-300 font-medium">Attendance marking opens at <?php echo htmlspecialchars($open_display); ?>.</p>
                    <p class="text-amber-200/80 text-sm mt-2">Please return between <?php echo htmlspecialchars($open_display); ?> and <?php echo htmlspecialchars($close_display); ?> to mark your start of day.</p>
                </div>
            <?php elseif ($today_record === null && $can_mark_start): ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Mark Start of Day</h2>
                    <p class="text-slate-500 text-sm mb-4">Choose how you are starting today. You can only mark start once per day (between <?php echo htmlspecialchars($open_display); ?> and <?php echo htmlspecialchars($close_display); ?>).</p>
                    <div class="space-y-4">
                        <div class="flex flex-wrap gap-3">
                            <button type="button" id="btnInOffice" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-green-600/20 border-green-500 text-green-400 hover:bg-green-600/40">In Office</button>
                            <button type="button" id="btnOutOfOffice" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-amber-600/20 border-amber-500 text-amber-400 hover:bg-amber-600/40">Out of Office</button>
                        </div>
                        <div id="inOfficeFields" class="hidden space-y-3 pt-2 border-t border-white/50">
                            <div>
                                <label for="locationSelectInOffice" class="block text-sm font-medium text-slate-500 mb-1">Location <span class="text-red-400">*</span></label>
                                <select id="locationSelectInOffice" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                    <option value="">— Select location —</option>
                                    <option value="CSS Kanteerva">CSS Kanteerva</option>
                                    <option value="Other">Other</option>
                                </select>
                                <div id="locationOtherWrapInOffice" class="mt-3 hidden">
                                    <label for="locationOtherInOffice" class="block text-sm font-medium text-slate-500 mb-1">Specify location</label>
                                    <input type="text" id="locationOtherInOffice" placeholder="Enter specific location" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white" maxlength="255">
                                </div>
                            </div>
                        </div>
                        <div id="outOfOfficeFields" class="hidden space-y-3 pt-2 border-t border-white/50">
                            <div>
                                <label for="location" class="block text-sm font-medium text-slate-500 mb-1">Location <span class="text-red-400">*</span></label>
                                <input type="text" id="location" placeholder="e.g. Field visit, Home" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white" maxlength="255">
                            </div>
                            <div>
                                <label for="reason" class="block text-sm font-medium text-slate-500 mb-1">Reason <span class="text-red-400">*</span></label>
                                <textarea id="reason" rows="2" placeholder="e.g. External camp" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white resize-none"></textarea>
                            </div>
                        </div>
                        <div id="submitStartWrap" class="pt-4 mt-4 border-t border-white/50">
                            <button type="button" id="btnSubmitStart" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-[#0a192f] font-medium rounded-xl transition">Save Start of Day</button>
                        </div>
                    </div>
                    <input type="hidden" id="startType" name="start_type" value="">
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6 mt-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Today's saved record</h2>
                    <p class="text-slate-500 py-2">No record saved yet for today.</p>
                </div>
            <?php elseif ($today_record === null): ?>
                <div class="bg-amber-900/20 border border-amber-500/50 rounded-2xl p-6">
                    <p class="text-amber-300 font-medium">Attendance marking opens at <?php echo htmlspecialchars($open_display); ?> and closes at <?php echo htmlspecialchars($close_display); ?>.</p>
                </div>
            <?php else:
                $start_type = $today_record['start_type'];
                $start_ts = $today_record['start_ts'];
                $location = $today_record['location'] ?? '';
                $reason = $today_record['reason'] ?? '';
                $end_ts = $today_record['end_ts'] ?? null;
            ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6 mb-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Today's saved record</h2>
                    <div class="space-y-3 text-sm">
                        <?php
                        $action_labels = ['start_in_office' => 'In Office', 'start_out_of_office' => 'Out of Office', 'start_leave' => 'Leave', 'switch_in_office' => 'In Office', 'switch_out_of_office' => 'Out of Office', 'end_of_day' => 'End of Day'];
                        if (!empty($today_log)) {
                            foreach ($today_log as $entry) {
                                $ts = $entry['logged_at'];
                                $act = $entry['action'] ?? '';
                                $loc = trim($entry['location'] ?? '');
                                $rea = trim($entry['reason'] ?? '');
                                $label = $action_labels[$act] ?? $act;
                                echo '<div class="flex flex-col gap-0.5 py-2 border-b border-white/50 last:border-0">';
                                echo '<div class="flex justify-between items-start"><span class="text-slate-500 font-medium">' . date('M j, Y g:i A', strtotime($ts)) . '</span><span class="text-[#0a192f] font-medium">' . htmlspecialchars($label) . '</span></div>';
                                if ($loc !== '') echo '<div class="text-slate-500 text-xs mt-0.5">Location: <span class="text-[#0a192f]">' . htmlspecialchars($loc) . '</span></div>';
                                if ($rea !== '') echo '<div class="text-slate-500 text-xs mt-0.5">Reason: <span class="text-[#0a192f]">' . nl2br(htmlspecialchars($rea)) . '</span></div>';
                                echo '</div>';
                            }
                        } else {
                            echo '<div class="flex flex-col gap-0.5 py-2 border-b border-white/50">';
                            echo '<div class="flex justify-between items-start"><span class="text-slate-500 font-medium">' . date('M j, Y g:i A', strtotime($start_ts)) . '</span><span class="text-[#0a192f] font-medium">' . ($start_type === 'in_office' ? 'In Office' : ($start_type === 'leave' ? 'Leave' : 'Out of Office')) . '</span></div>';
                            if ($location !== '') echo '<div class="text-slate-500 text-xs mt-0.5">Location: <span class="text-[#0a192f]">' . htmlspecialchars($location) . '</span></div>';
                            if ($start_type === 'out_of_office' && $reason !== '') echo '<div class="text-slate-500 text-xs mt-0.5">Reason: <span class="text-[#0a192f]">' . nl2br(htmlspecialchars($reason)) . '</span></div>';
                            if ($end_ts) {
                                echo '</div><div class="flex flex-col gap-0.5 py-2">';
                                echo '<div class="flex justify-between items-start"><span class="text-slate-500 font-medium">' . date('M j, Y g:i A', strtotime($end_ts)) . '</span><span class="text-[#0a192f] font-medium">End of Day</span></div>';
                            }
                            echo '</div>';
                        }
                        ?>
                    </div>
                    <?php if (!$end_ts): ?>
                        <?php if ($start_type === 'in_office'): ?>
                        <div class="mt-6 pt-4 border-t border-white/50">
                            <h3 class="text-sm font-bold text-[#0a192f] mb-3">Going Out of Office?</h3>
                            <div class="space-y-3">
                                <div>
                                    <label for="switchLocation" class="block text-sm font-medium text-slate-500 mb-1">Location <span class="text-red-400">*</span></label>
                                    <input type="text" id="switchLocation" placeholder="e.g. Field visit" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white" maxlength="255">
                                </div>
                                <div>
                                    <label for="switchReason" class="block text-sm font-medium text-slate-500 mb-1">Reason <span class="text-red-400">*</span></label>
                                    <textarea id="switchReason" rows="2" placeholder="e.g. External camp" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white resize-none"></textarea>
                                </div>
                                <button type="button" id="btnSwitchOutOfOffice" class="px-6 py-3 bg-amber-600 hover:bg-amber-500 text-[#0a192f] font-medium rounded-xl transition">Save — Mark Out of Office</button>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ($start_type === 'out_of_office'): ?>
                        <div class="mt-6 pt-4 border-t border-white/50">
                            <h3 class="text-sm font-bold text-[#0a192f] mb-3">What would you like to do?</h3>
                            <div class="flex flex-wrap gap-3 mb-4">
                                <button type="button" id="btnBackToInOffice" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-green-600/20 border-green-500 text-green-400 hover:bg-green-600/40">In Office</button>
                                <button type="button" id="btnEndOfDay" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-amber-600/20 border-amber-500 text-amber-400 hover:bg-amber-600/40">Mark End of Day</button>
                            </div>
                            <div id="backToInOfficeFields" class="hidden space-y-3 pt-2 border-t border-white/50 mt-4">
                                <div>
                                    <label for="backToInOfficeLocationSelect" class="block text-sm font-medium text-slate-500 mb-1">Location <span class="text-red-400">*</span></label>
                                    <select id="backToInOfficeLocationSelect" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white">
                                        <option value="">— Select location —</option>
                                        <option value="CSS Kanteerva">CSS Kanteerva</option>
                                        <option value="Other">Other</option>
                                    </select>
                                    <div id="backToInOfficeLocationOtherWrap" class="mt-3 hidden">
                                        <input type="text" id="backToInOfficeLocationOther" placeholder="Enter specific location" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white" maxlength="255">
                                    </div>
                                </div>
                                <button type="button" id="btnMarkInOffice" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-[#0a192f] font-medium rounded-xl transition">Save — Mark In Office</button>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="mt-6 pt-4 border-t border-white/50">
                            <button type="button" id="btnEndOfDay" class="px-6 py-3 bg-amber-600 hover:bg-amber-500 text-[#0a192f] font-medium rounded-xl transition">Save — Mark End of Day</button>
                        </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-slate-500 text-sm mt-4">You have completed today's attendance.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
(function() {
    var startTypeInput = document.getElementById('startType');
    var btnInOffice = document.getElementById('btnInOffice');
    var btnOutOfOffice = document.getElementById('btnOutOfOffice');
    var inOfficeFields = document.getElementById('inOfficeFields');
    var outOfOfficeFields = document.getElementById('outOfOfficeFields');
    var submitStartWrap = document.getElementById('submitStartWrap');
    var btnSubmitStart = document.getElementById('btnSubmitStart');
    var btnEndOfDay = document.getElementById('btnEndOfDay');
    var messageEl = document.getElementById('message');
    var locationSelectInOffice = document.getElementById('locationSelectInOffice');
    var locationOtherWrapInOffice = document.getElementById('locationOtherWrapInOffice');
    var locationOtherInOffice = document.getElementById('locationOtherInOffice');

    function showMessage(text, isError) {
        if (!messageEl) return;
        messageEl.textContent = text;
        messageEl.className = 'mb-6 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-900/30 border border-red-500 text-red-400' : 'bg-green-900/30 border border-green-500 text-green-400');
        messageEl.classList.remove('hidden');
    }
    if (locationSelectInOffice && locationOtherWrapInOffice) {
        locationSelectInOffice.addEventListener('change', function() {
            if (this.value === 'Other') locationOtherWrapInOffice.classList.remove('hidden');
            else { locationOtherWrapInOffice.classList.add('hidden'); if (locationOtherInOffice) locationOtherInOffice.value = ''; }
        });
    }
    if (btnInOffice) btnInOffice.addEventListener('click', function() {
        if (startTypeInput) startTypeInput.value = 'in_office';
        if (inOfficeFields) inOfficeFields.classList.remove('hidden');
        if (outOfOfficeFields) outOfOfficeFields.classList.add('hidden');
        if (submitStartWrap) submitStartWrap.classList.remove('hidden');
    });
    if (btnOutOfOffice) btnOutOfOffice.addEventListener('click', function() {
        if (startTypeInput) startTypeInput.value = 'out_of_office';
        if (inOfficeFields) inOfficeFields.classList.add('hidden');
        if (outOfOfficeFields) outOfOfficeFields.classList.remove('hidden');
        if (submitStartWrap) submitStartWrap.classList.remove('hidden');
    });
    if (btnSubmitStart) btnSubmitStart.addEventListener('click', function() {
        var startType = startTypeInput ? startTypeInput.value : '';
        if (startType !== 'in_office' && startType !== 'out_of_office') { showMessage('Please select In Office or Out of Office.', true); return; }
        var location = '';
        if (startType === 'in_office') {
            var locVal = locationSelectInOffice ? locationSelectInOffice.value : '';
            if (!locVal) { showMessage('Please select a location.', true); return; }
            location = (locVal === 'Other') ? (locationOtherInOffice ? locationOtherInOffice.value.trim() : '') : locVal;
            if (locVal === 'Other' && !location) { showMessage('Please enter the specific location.', true); return; }
        } else if (startType === 'out_of_office') {
            location = document.getElementById('location') ? document.getElementById('location').value.trim() : '';
            if (!location) { showMessage('Location is required when marking Out of Office.', true); return; }
        }
        var reason = document.getElementById('reason') ? document.getElementById('reason').value.trim() : '';
        if (startType === 'out_of_office' && !reason) { showMessage('Reason is required when marking Out of Office.', true); return; }
        var fd = new FormData();
        fd.append('action', 'start');
        fd.append('start_type', startType);
        fd.append('location', location);
        fd.append('reason', startType === 'out_of_office' ? reason : '');
        btnSubmitStart.disabled = true;
        fetch('save_intern_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok) { showMessage(d.message || 'Saved.'); setTimeout(function() { window.location.reload(); }, 800); }
                else { showMessage(d.message || 'Failed.', true); btnSubmitStart.disabled = false; }
            })
            .catch(function() { showMessage('Request failed.', true); btnSubmitStart.disabled = false; });
    });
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
    if (btnBackToInOffice && document.getElementById('backToInOfficeFields')) btnBackToInOffice.addEventListener('click', function() { document.getElementById('backToInOfficeFields').classList.toggle('hidden'); });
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
    </script>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>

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


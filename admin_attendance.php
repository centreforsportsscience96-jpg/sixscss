<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$today = date('Y-m-d');
$today_record = null;
$today_log = [];
$attendance_config = null;

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn->connect_error) {
    $conn->query("SET time_zone = '+05:30'");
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
    $stmt = $conn->prepare("SELECT attendance_date, start_type, start_ts, location, reason, end_ts FROM staff_attendance WHERE user_id = ? AND attendance_date = ? AND role = 'Admin'");
    if ($stmt) {
        $stmt->bind_param("is", $user_id, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $today_record = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
        $stmt->close();
    }
    $log_tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
    if ($log_tbl && $log_tbl->num_rows > 0) {
        $log_stmt = $conn->prepare("SELECT logged_at, action, location, reason FROM staff_attendance_log WHERE user_id = ? AND role = 'Admin' AND attendance_date = ? ORDER BY logged_at ASC");
        if ($log_stmt) {
            $log_stmt->bind_param("is", $user_id, $today);
            $log_stmt->execute();
            $log_res = $log_stmt->get_result();
            while ($log_res && $row = $log_res->fetch_assoc()) $today_log[] = $row;
            $log_stmt->close();
        }
    }
    require_once __DIR__ . '/attendance_rules_config.php';
    $attendance_config = get_attendance_time_config($conn);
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

// For frontdesk/Admin, do NOT enforce the closing-time absent rule.
// They can mark start once per day at any time (no 2:30 PM message).
$before_open = false;
$window_open = true;
$after_close = false;
$show_start_ui = $today_record === null;
$show_locked_absent = false;
$can_mark_start = $today_record === null;

$active_role = 'Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>My Attendance | Front Desk</title>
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
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden"></div>

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Centre for Sports Science
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php echo htmlspecialchars($active_role); ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="admin_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard Hub</a>
            <a href="admin_attendance.php" class="block px-4 py-3 bg-green-600/20 border border-green-500/50 text-green-400 rounded-lg font-medium transition">📋 My Attendance</a>
            <a href="my_profile.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">👤 My Profile</a>
            <a href="scheduler.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 Central Scheduler</a>
            <a href="interns.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🎓 Interns</a>
            <a href="billing.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">💰 Billing</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-20 relative p-6 flex justify-between items-center">
            <!-- Mobile Menu Button -->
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
            <a href="admin_dashboard.php" class="bg-white hover:bg-slate-50 text-[#0a192f] border border-slate-200 shadow-sm px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-2xl">
            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6 mb-6">
                <p class="text-slate-500 text-sm uppercase tracking-wider">Today</p>
                <p class="text-xl font-bold text-white mt-1"><?php echo date('l, F j, Y', strtotime($today)); ?></p>
            </div>

            <?php $leave_apply_role = 'Admin'; require_once __DIR__ . '/includes/leave_apply_ui.php'; ?>

            <div id="message" class="hidden mb-6 p-4 rounded-xl text-sm"></div>

            <?php if ($today_record === null && $show_start_ui && $can_mark_start): ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Start of Day</h2>
                    <p class="text-slate-500 text-sm mb-4">Choose how you are starting today. You can only mark start once per day.</p>
                    <div class="space-y-4">
                        <div class="flex flex-wrap gap-3">
                            <button type="button" id="btnStartInOffice" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-green-600/20 border-green-500 text-green-400 hover:bg-green-600/40">In Office</button>
                            <button type="button" id="btnStartOutOfOffice" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-amber-600/20 border-amber-500 text-amber-400 hover:bg-amber-600/40">Out of Office</button>
                        </div>
                        <div id="inOfficeFieldsStart" class="hidden space-y-3 pt-2 border-t border-white/50">
                            <div>
                                <label for="locationSelectStart" class="block text-sm font-medium text-slate-500 mb-1">Location <span class="text-red-400">*</span></label>
                                <select id="locationSelectStart" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]">
                                    <option value="">— Select location —</option>
                                    <option value="CSS Kanteerva">CSS Kanteerva</option>
                                    <option value="Others">Others</option>
                                </select>
                                <div id="locationOthersWrapStart" class="mt-3 hidden">
                                    <label for="locationOthersTextStart" class="block text-sm font-medium text-slate-500 mb-1">Specify location <span class="text-red-400">*</span></label>
                                    <input type="text" id="locationOthersTextStart" placeholder="Enter location" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" maxlength="255">
                                </div>
                            </div>
                        </div>
                        <div id="outOfOfficeFieldsStart" class="hidden space-y-3 pt-2 border-t border-white/50">
                            <div>
                                <label for="startOutOfOfficeLocation" class="block text-sm font-medium text-slate-500 mb-1">Location <span class="text-red-400">*</span></label>
                                <input type="text" id="startOutOfOfficeLocation" placeholder="e.g. Field visit, Home" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" maxlength="255">
                            </div>
                            <div>
                                <label for="startOutOfOfficeReason" class="block text-sm font-medium text-slate-500 mb-1">Reason <span class="text-red-400">*</span></label>
                                <textarea id="startOutOfOfficeReason" rows="2" placeholder="e.g. External camp" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] resize-none" maxlength="2000"></textarea>
                            </div>
                        </div>
                        <div id="saveStartWrap" class="hidden pt-2">
                            <button type="button" id="btnSubmitStart" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-white font-medium rounded-xl transition shadow-lg">Save Start of Day</button>
                            <p class="text-xs text-slate-500 mt-2">After saving, you can mark Out of Office or Mark End of Day.</p>
                        </div>
                    </div>
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6 mt-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Today's saved record</h2>
                    <p class="text-slate-500 text-sm">Save your start of day above. Your saved record for today will appear here.</p>
                    <div id="attendanceLogList" class="space-y-3 text-sm min-h-[48px] mt-4 text-slate-500">
                        <p class="text-slate-500 py-2">No record saved yet for today.</p>
                    </div>
                </div>
            <?php else:
                $start_type = strtolower(trim((string)($today_record['start_type'] ?? '')));
                $start_ts = $today_record['start_ts'];
                $location = $today_record['location'] ?? '';
                $reason = $today_record['reason'] ?? '';
                $end_ts = $today_record['end_ts'] ?? null;
                // If day started but no end_ts and start_type is empty/unknown, treat as in_office so Out of Office + Mark End of Day options show
                if (!$end_ts && $start_type !== 'in_office' && $start_type !== 'out_of_office') {
                    $start_type = 'in_office';
                }
                $start_type_labels = ['in_office' => 'In Office', 'out_of_office' => 'Out of Office', 'leave' => 'Leave'];
                $action_labels = [
                    'start_in_office' => 'In Office', 'start_out_of_office' => 'Out of Office', 'start_leave' => 'Leave',
                    'switch_in_office' => 'In Office', 'switch_out_of_office' => 'Out of Office', 'end_of_day' => 'End of Day'
                ];
            ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6 mb-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Today's saved record</h2>
                    <p class="text-slate-500 text-xs mb-3">Saved and displayed for the day. Each action below is saved automatically.</p>
                    <div class="space-y-3 text-sm">
                        <?php
                        if (!empty($today_log)) {
                            foreach ($today_log as $entry) {
                                $ts = $entry['logged_at']; $act = $entry['action'] ?? ''; $loc = trim($entry['location'] ?? ''); $rea = trim($entry['reason'] ?? '');
                                $label = $action_labels[$act] ?? ($act === 'start' ? ($start_type_labels[$start_type] ?? 'Start') : $act);
                                echo '<div class="flex flex-col gap-0.5 py-2 border-b border-white/50 last:border-0">';
                                echo '<div class="flex justify-between items-start"><span class="text-slate-500 font-medium">' . date('M j, Y g:i A', strtotime($ts)) . '</span><span class="text-[#0a192f] font-medium">' . htmlspecialchars($label) . '</span></div>';
                                if ($loc !== '') echo '<div class="text-slate-500 text-xs mt-0.5">Location: <span class="text-[#0a192f]">' . htmlspecialchars($loc) . '</span></div>';
                                if ($rea !== '') echo '<div class="text-slate-500 text-xs mt-0.5">Reason: <span class="text-[#0a192f]">' . nl2br(htmlspecialchars($rea)) . '</span></div>';
                                echo '</div>';
                            }
                        } else {
                            echo '<div class="flex flex-col gap-0.5 py-2 border-b border-white/50">';
                            echo '<div class="flex justify-between items-start"><span class="text-slate-500 font-medium">' . date('M j, Y g:i A', strtotime($start_ts)) . '</span><span class="text-[#0a192f] font-medium">' . ($start_type_labels[$start_type] ?? $start_type ?: '—') . '</span></div>';
                            if ($location !== '') echo '<div class="text-slate-500 text-xs mt-0.5">Location: <span class="text-[#0a192f]">' . htmlspecialchars($location) . '</span></div>';
                            if ($start_type === 'out_of_office' && $reason !== '') echo '<div class="text-slate-500 text-xs mt-0.5">Reason: <span class="text-[#0a192f]">' . nl2br(htmlspecialchars($reason)) . '</span></div>';
                            if ($end_ts) { echo '</div><div class="flex flex-col gap-0.5 py-2">'; echo '<div class="flex justify-between items-start"><span class="text-slate-500 font-medium">' . date('M j, Y g:i A', strtotime($end_ts)) . '</span><span class="text-[#0a192f] font-medium">End of Day</span></div>'; }
                            echo '</div>';
                        }
                        ?>
                    </div>
                    <?php if (!$end_ts): ?>
                        <?php if ($start_type === 'in_office'): ?>
                        <div class="mt-6 pt-4 border-t border-white/50">
                            <h3 class="text-sm font-bold text-[#0a192f] mb-3">What would you like to do?</h3>
                            <div class="flex flex-wrap gap-3 mb-4">
                                <button type="button" id="btnOutOfOffice" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-amber-600/20 border-amber-500 text-amber-400 hover:bg-amber-600/40">Out of Office</button>
                                <button type="button" id="btnEndOfDay" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-amber-600/20 border-amber-500 text-amber-400 hover:bg-amber-600/40">Mark End of Day</button>
                            </div>
                            <div id="outOfOfficeFields" class="hidden space-y-3 pt-2 border-t border-white/50 mt-4">
                                <div>
                                    <label for="switchLocation" class="block text-sm font-medium text-slate-500 mb-1">Location <span class="text-red-400">*</span></label>
                                    <input type="text" id="switchLocation" placeholder="e.g. Field visit, Home" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white" maxlength="255">
                                </div>
                                <div>
                                    <label for="switchReason" class="block text-sm font-medium text-slate-500 mb-1">Reason <span class="text-red-400">*</span></label>
                                    <textarea id="switchReason" rows="2" placeholder="e.g. External camp" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white resize-none"></textarea>
                                </div>
                                <button type="button" id="btnSwitchOutOfOffice" class="px-6 py-3 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-xl transition">Save — Mark Out of Office</button>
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
                                        <option value="Others">Others</option>
                                    </select>
                                    <div id="backToInOfficeLocationOtherWrap" class="mt-3 hidden">
                                        <label for="backToInOfficeLocationOther" class="block text-sm font-medium text-slate-500 mb-1">Specify location <span class="text-red-400">*</span></label>
                                        <input type="text" id="backToInOfficeLocationOther" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white" maxlength="255">
                                    </div>
                                </div>
                                <button type="button" id="btnMarkInOffice" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-white font-medium rounded-xl transition">Save — Mark In Office</button>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ($start_type !== 'in_office' && $start_type !== 'out_of_office'): ?>
                        <div class="mt-6 pt-4 border-t border-white/50">
                            <button type="button" id="btnEndOfDay" class="px-6 py-3 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-xl transition">Save — Mark End of Day</button>
                            <p class="text-xs text-slate-500 mt-2">Saves and displays in today's record. You can mark end of day only once per day.</p>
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

    function showMessage(text, isError) {
        if (!messageEl) return;
        messageEl.textContent = text;
        messageEl.className = 'mb-6 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-900/30 border border-red-500 text-red-400' : 'bg-green-900/30 border border-green-500 text-green-400');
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
            var fd = new FormData();
            fd.append('action', 'start');
            fd.append('start_type', startType);
            fd.append('location', location);
            fd.append('reason', reason);
            btnSubmitStart.disabled = true;
            fetch('save_admin_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) { showMessage(d.message || 'Saved.'); setTimeout(function() { window.location.reload(); }, 800); }
                    else { showMessage(d.message || 'Failed.', true); btnSubmitStart.disabled = false; }
                })
                .catch(function() { showMessage('Request failed.', true); btnSubmitStart.disabled = false; });
        });
    }
    var btnOutOfOffice = document.getElementById('btnOutOfOffice');
    if (btnOutOfOffice && outOfOfficeFields) {
        btnOutOfOffice.addEventListener('click', function() { outOfOfficeFields.classList.toggle('hidden'); });
    }
    var btnSwitchOutOfOffice = document.getElementById('btnSwitchOutOfOffice');
    if (btnSwitchOutOfOffice) {
        btnSwitchOutOfOffice.addEventListener('click', function() {
            var location = document.getElementById('switchLocation') ? document.getElementById('switchLocation').value.trim() : '';
            var reason = document.getElementById('switchReason') ? document.getElementById('switchReason').value.trim() : '';
            if (!location) { showMessage('Location is required.', true); return; }
            if (!reason) { showMessage('Reason is required when marking Out of Office.', true); return; }
            var fd = new FormData();
            fd.append('action', 'switch_out_of_office');
            fd.append('location', location);
            fd.append('reason', reason);
            btnSwitchOutOfOffice.disabled = true;
            fetch('save_admin_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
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
            var fd = new FormData();
            fd.append('action', 'switch_in_office');
            fd.append('location', location);
            btnMarkInOffice.disabled = true;
            fetch('save_admin_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) { showMessage(d.message || 'Updated.'); setTimeout(function() { window.location.reload(); }, 800); }
                    else { showMessage(d.message || 'Failed.', true); btnMarkInOffice.disabled = false; }
                })
                .catch(function() { showMessage('Request failed.', true); btnMarkInOffice.disabled = false; });
        });
    }
    var btnEndOfDay = document.getElementById('btnEndOfDay');
    if (btnEndOfDay) {
        btnEndOfDay.addEventListener('click', function() {
            var fd = new FormData();
            fd.append('action', 'end');
            btnEndOfDay.disabled = true;
            fetch('save_admin_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) { showMessage(d.message || 'End of day recorded.'); setTimeout(function() { window.location.reload(); }, 800); }
                    else { showMessage(d.message || 'Failed.', true); btnEndOfDay.disabled = false; }
                })
                .catch(function() { showMessage('Request failed.', true); btnEndOfDay.disabled = false; });
        });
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



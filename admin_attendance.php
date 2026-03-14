<?php
session_start();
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
$attendance_config = null;

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    $today_record = null;
} else {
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
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_user_date (user_id, attendance_date),
            KEY idx_date (attendance_date),
            KEY idx_role (role)
        )");
    }
    $stmt = $conn->prepare("SELECT attendance_date, start_ts, end_ts, status FROM staff_attendance WHERE user_id = ? AND attendance_date = ? AND role = 'Admin'");
    if ($stmt) {
        $stmt->bind_param("is", $user_id, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $today_record = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
        $stmt->close();
    } else {
        $today_record = null;
    }
    require_once __DIR__ . '/attendance_rules_config.php';
    $attendance_config = get_attendance_time_config($conn);
    $conn->close();
}

// Strict time rules (server time Asia/Kolkata) — from attendance rules when available
$hour = (int)date('G');
$min = (int)date('i');
$current_minutes = $hour * 60 + $min;
if (!empty($attendance_config)) {
    $open_minutes = $attendance_config['open_minutes'];
    $close_minutes = $attendance_config['close_minutes'];
    $open_display = $attendance_config['open_display'];
    $close_display = $attendance_config['close_display'];
} else {
    $open_minutes = 8 * 60 + 55;
    $close_minutes = 9 * 60 + 30;
    $open_display = '8:55 AM';
    $close_display = '9:30 AM';
}
$before_open = $current_minutes < $open_minutes;
$window_open = $current_minutes >= $open_minutes && $current_minutes <= $close_minutes;
$after_close = $current_minutes > $close_minutes;
$show_start_ui = $today_record === null && ($window_open || $before_open);
$show_locked_absent = $today_record === null && $after_close;
$can_mark_start = $today_record === null && $window_open;
$active_role = 'Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Attendance | Front Desk</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col min-h-0 overflow-hidden">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Centre for Sports Science
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php echo htmlspecialchars($active_role); ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="admin_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard Hub</a>
            <a href="admin_attendance.php" class="block px-4 py-3 bg-green-600/20 border border-green-500/50 text-green-400 rounded-lg font-medium transition">📋 My Attendance</a>
            <a href="my_profile.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👤 My Profile</a>
            <a href="central_scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Live Calendar</a>
            <a href="interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🎓 Interns</a>
            <a href="billing.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">💰 Billing</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">My Attendance</h1>
                <p class="text-gray-400 text-sm mt-1">Mark start and end of day. Attendance marking opens at <?php echo htmlspecialchars($open_display); ?> and closes at <?php echo htmlspecialchars($close_display); ?>.</p>
            </div>
            <a href="admin_dashboard.php" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-2xl">
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-6">
                <p class="text-gray-400 text-sm uppercase tracking-wider font-semibold">TODAY</p>
                <p class="text-xl font-bold text-white mt-1"><?php echo date('l, F j, Y', strtotime($today)); ?></p>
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
            <?php elseif ($show_start_ui && $can_mark_start): ?>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-6">
                    <h2 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Mark Start of Day</h2>
                    <p class="text-gray-400 text-sm mb-4">Choose how you are starting today. You can only mark start once per day (between <?php echo htmlspecialchars($open_display); ?> and <?php echo htmlspecialchars($close_display); ?>).</p>
                    <div class="flex flex-wrap gap-3">
                        <button type="button" id="btnInOffice" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-green-600/20 border-green-500 text-green-400 hover:bg-green-600/40">In Office</button>
                        <button type="button" id="btnOutOfOffice" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-amber-600/20 border-amber-500 text-amber-400 hover:bg-amber-600/40">Out of Office</button>
                        <button type="button" id="btnLeave" class="px-6 py-3 rounded-xl font-medium border-2 transition bg-red-600/20 border-red-500 text-red-400 hover:bg-red-600/40">Leave</button>
                    </div>
                    <div id="outOfOfficeFields" class="mt-4 space-y-3 pt-4 border-t border-gray-700">
                        <div>
                            <label for="location" class="block text-sm font-medium text-gray-400 mb-1">Location <span class="text-red-400">*</span></label>
                            <input type="text" id="location" placeholder="e.g. Field visit, Home" class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg text-white" maxlength="255">
                        </div>
                        <div>
                            <label for="reason" class="block text-sm font-medium text-gray-400 mb-1">Reason (optional)</label>
                            <textarea id="reason" rows="2" placeholder="e.g. External visit" class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg text-white resize-none"></textarea>
                        </div>
                    </div>
                    <div class="mt-4 pt-4 border-t border-gray-700">
                        <button type="button" id="btnSubmitStart" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-white font-medium rounded-xl transition">Save Start of Day</button>
                        <p class="text-xs text-gray-500 mt-2">Saves to the database and displays in today's record below.</p>
                    </div>
                </div>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Today's record</h2>
                    <p class="text-gray-400 text-sm mb-3">Save your start of day above. Your record for today will appear here.</p>
                    <div class="space-y-2 text-sm text-gray-500">
                        <p>Start: —</p>
                        <p>End: —</p>
                        <p>Status: —</p>
                    </div>
                </div>
            <?php elseif ($today_record === null && !$can_mark_start && !$before_open && !$show_locked_absent): ?>
                <div class="bg-amber-900/20 border border-amber-500/50 rounded-2xl p-6">
                    <p class="text-amber-300 font-medium">Attendance marking opens at <?php echo htmlspecialchars($open_display); ?> and closes at <?php echo htmlspecialchars($close_display); ?>.</p>
                </div>
            <?php elseif ($today_record !== null): ?>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-6">
                    <h2 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Today's record</h2>
                    <div class="space-y-2 text-sm">
                        <p class="text-gray-400">Start: <span class="text-white"><?php echo $today_record['start_ts'] ? date('M j, Y g:i A', strtotime($today_record['start_ts'])) : '—'; ?></span></p>
                        <p class="text-gray-400">End: <span class="text-white"><?php echo $today_record['end_ts'] ? date('M j, Y g:i A', strtotime($today_record['end_ts'])) : '—'; ?></span></p>
                        <p class="text-gray-400">Status: <span class="text-green-400"><?php echo htmlspecialchars($today_record['status'] ?? 'Present'); ?></span></p>
                    </div>
                    <?php if (!$today_record['end_ts']): ?>
                    <div class="mt-6 pt-4 border-t border-gray-700">
                        <button type="button" id="btnEndOfDay" class="px-6 py-3 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-xl transition">Mark End of Day</button>
                        <p class="text-xs text-gray-500 mt-2">Saves and completes today's attendance.</p>
                    </div>
                    <?php else: ?>
                    <p class="text-gray-500 text-sm mt-4">You have completed today's attendance.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
(function() {
    var btnInOffice = document.getElementById('btnInOffice');
    var btnOutOfOffice = document.getElementById('btnOutOfOffice');
    var btnLeave = document.getElementById('btnLeave');
    var btnSubmitStart = document.getElementById('btnSubmitStart');
    var btnEndOfDay = document.getElementById('btnEndOfDay');
    var messageEl = document.getElementById('message');
    var startType = 'in_office';

    function showMessage(text, isError) {
        if (!messageEl) return;
        messageEl.textContent = text;
        messageEl.className = 'mb-6 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-900/30 border border-red-500 text-red-400' : 'bg-green-900/30 border border-green-500 text-green-400');
        messageEl.classList.remove('hidden');
    }

    if (btnInOffice) btnInOffice.addEventListener('click', function() {
        startType = 'in_office';
        btnInOffice.classList.add('bg-green-600/40', 'border-green-400');
        if (btnOutOfOffice) btnOutOfOffice.classList.remove('bg-amber-600/40', 'border-amber-400');
        if (btnLeave) btnLeave.classList.remove('bg-red-600/40', 'border-red-400');
    });
    if (btnOutOfOffice) btnOutOfOffice.addEventListener('click', function() {
        startType = 'out_of_office';
        btnOutOfOffice.classList.add('bg-amber-600/40', 'border-amber-400');
        if (btnInOffice) btnInOffice.classList.remove('bg-green-600/40', 'border-green-400');
        if (btnLeave) btnLeave.classList.remove('bg-red-600/40', 'border-red-400');
    });
    if (btnLeave) btnLeave.addEventListener('click', function() {
        startType = 'leave';
        btnLeave.classList.add('bg-red-600/40', 'border-red-400');
        if (btnInOffice) btnInOffice.classList.remove('bg-green-600/40', 'border-green-400');
        if (btnOutOfOffice) btnOutOfOffice.classList.remove('bg-amber-600/40', 'border-amber-400');
    });

    if (btnSubmitStart) btnSubmitStart.addEventListener('click', function() {
        var location = document.getElementById('location') ? document.getElementById('location').value.trim() : '';
        if (startType === 'out_of_office' && !location) {
            showMessage('Location is required when marking Out of Office.', true);
            return;
        }
        var fd = new FormData();
        fd.append('action', 'start');
        fd.append('start_type', startType);
        fd.append('location', startType === 'leave' ? '' : location);
        fd.append('reason', document.getElementById('reason') ? document.getElementById('reason').value.trim() : '');
        btnSubmitStart.disabled = true;
        fetch('save_admin_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok) {
                    showMessage(d.message || 'Saved.');
                    setTimeout(function() { window.location.reload(); }, 800);
                } else {
                    showMessage(d.message || 'Failed.', true);
                    btnSubmitStart.disabled = false;
                }
            })
            .catch(function() {
                showMessage('Request failed.', true);
                btnSubmitStart.disabled = false;
            });
    });

    if (btnEndOfDay) btnEndOfDay.addEventListener('click', function() {
        var fd = new FormData();
        fd.append('action', 'end');
        btnEndOfDay.disabled = true;
        fetch('save_admin_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok) {
                    if (messageEl) { messageEl.textContent = d.message; messageEl.className = 'mb-6 p-4 rounded-xl text-sm bg-green-900/30 border border-green-500 text-green-400'; messageEl.classList.remove('hidden'); }
                    setTimeout(function() { window.location.reload(); }, 800);
                } else {
                    if (messageEl) { messageEl.textContent = d.message || 'Failed.'; messageEl.className = 'mb-6 p-4 rounded-xl text-sm bg-red-900/30 border border-red-500 text-red-400'; messageEl.classList.remove('hidden'); }
                    btnEndOfDay.disabled = false;
                }
            })
            .catch(function() {
                if (messageEl) { messageEl.textContent = 'Request failed.'; messageEl.className = 'mb-6 p-4 rounded-xl text-sm bg-red-900/30 border border-red-500 text-red-400'; messageEl.classList.remove('hidden'); }
                btnEndOfDay.disabled = false;
            });
    });
})();
    </script>
</body>
</html>

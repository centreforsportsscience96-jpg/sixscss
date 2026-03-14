<?php
session_start();
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'IT Support') {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$today = date('Y-m-d');
$today_record = null;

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
    } else {
        $col = $conn->query("SHOW COLUMNS FROM staff_attendance LIKE 'start_type'");
        if (!$col || $col->num_rows === 0) {
            $conn->query("ALTER TABLE staff_attendance ADD COLUMN start_type VARCHAR(32) NULL AFTER status, ADD COLUMN location VARCHAR(255) NULL AFTER start_type, ADD COLUMN reason TEXT NULL AFTER location");
        }
    }
    $stmt = $conn->prepare("SELECT attendance_date, start_ts, end_ts, status, start_type, location, reason FROM staff_attendance WHERE user_id = ? AND attendance_date = ? AND role = 'IT Support'");
    if ($stmt) {
        $stmt->bind_param("is", $user_id, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $today_record = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
        $stmt->close();
    }
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Attendance – IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: #e2e8f0; font-family: ui-sans-serif, system-ui, sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-slate-900 border-r border-slate-700 hidden md:flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-6 border-b border-slate-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-400 text-2xl">⚙</span> IT Control
            </div>
            <p class="text-xs text-slate-400 mt-2">Logged in as: <?php echo htmlspecialchars($_SESSION['login_username'] ?? $_SESSION['role'] ?? 'User'); ?></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="it_dashboard.php" class="block px-4 py-3 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition">👥 User & Access</a>
            <a href="it_joining_form.php" class="block px-4 py-3 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition">📋 Joining Form</a>
            <a href="it_attendance.php" class="block px-4 py-3 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition">📅 Attendance</a>
            <a href="it_my_attendance.php" class="block px-4 py-3 bg-blue-600/20 border border-blue-500/50 text-blue-300 rounded-lg font-medium">📋 My Attendance</a>
            <a href="it_dashboard.php" class="block px-4 py-3 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition">📋 System Logs</a>
            <a href="it_dashboard.php" class="block px-4 py-3 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition">📦 Master Data</a>
        </nav>
        <div class="p-4 border-t border-slate-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-400 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-slate-800 border-b border-slate-700 px-6 py-4 flex-shrink-0 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-white">My Attendance</h1>
                <p class="text-slate-400 text-sm mt-1">Mark start and end of day. In Office, Out of Office, Leave, or Unscheduled Leave.</p>
            </div>
            <a href="it_dashboard.php" class="px-4 py-2 bg-slate-600 hover:bg-slate-500 text-white rounded-lg font-medium transition">← Back to IT Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-2xl">
            <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 mb-6">
                <p class="text-slate-400 text-sm uppercase tracking-wider">Today</p>
                <p class="text-xl font-bold text-white mt-1"><?php echo date('l, F j, Y', strtotime($today)); ?></p>
            </div>

            <div id="message" class="hidden mb-6 p-4 rounded-xl text-sm"></div>

            <?php if ($today_record === null): ?>
                <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6">
                    <h2 class="text-lg font-bold text-white border-b border-slate-600 pb-3 mb-4">Mark Start of Day</h2>
                    <p class="text-slate-400 text-sm mb-4">Choose how you are starting today. You can only mark start once per day.</p>
                    <div class="space-y-4">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3" id="startOptionsWrap">
                            <button type="button" id="btnInOffice" class="px-4 py-3 rounded-xl font-medium border-2 transition bg-green-600/20 border-green-500 text-green-400 hover:bg-green-600/40">In Office</button>
                            <button type="button" id="btnOutOffice" class="px-4 py-3 rounded-xl font-medium border-2 transition bg-amber-600/20 border-amber-500 text-amber-400 hover:bg-amber-600/40">Out of Office</button>
                            <button type="button" id="btnLeave" class="px-4 py-3 rounded-xl font-medium border-2 transition bg-blue-600/20 border-blue-500 text-blue-400 hover:bg-blue-600/40">Leave</button>
                            <button type="button" id="btnUnscheduledLeave" class="px-4 py-3 rounded-xl font-medium border-2 transition bg-red-600/20 border-red-500 text-red-400 hover:bg-red-600/40">Unscheduled Leave</button>
                        </div>
                        <div id="inOfficeFields" class="hidden space-y-3 pt-2 border-t border-slate-600">
                            <div>
                                <label for="locationSelectInOffice" class="block text-sm font-medium text-slate-400 mb-1">Location <span class="text-red-400">*</span></label>
                                <select id="locationSelectInOffice" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">— Select location —</option>
                                    <option value="CSS Kanteerva">CSS Kanteerva</option>
                                    <option value="Other">Other</option>
                                </select>
                                <div id="locationOtherWrapInOffice" class="mt-3 hidden">
                                    <label for="locationOtherInOffice" class="block text-sm font-medium text-slate-400 mb-1">Specify location</label>
                                    <input type="text" id="locationOtherInOffice" placeholder="Enter specific location" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white placeholder-slate-500 focus:ring-2 focus:ring-blue-500 outline-none" maxlength="255">
                                </div>
                            </div>
                        </div>
                        <div id="outOfficeFields" class="hidden space-y-3 pt-2 border-t border-slate-600">
                            <div>
                                <label for="locationSelectOutOffice" class="block text-sm font-medium text-slate-400 mb-1">Location <span class="text-red-400">*</span></label>
                                <select id="locationSelectOutOffice" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">— Select location —</option>
                                    <option value="CSS Kanteerva">CSS Kanteerva</option>
                                    <option value="Other">Other</option>
                                </select>
                                <div id="locationOtherWrapOutOffice" class="mt-3 hidden">
                                    <label for="locationOtherOutOffice" class="block text-sm font-medium text-slate-400 mb-1">Specify location</label>
                                    <input type="text" id="locationOtherOutOffice" placeholder="Enter specific location" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white placeholder-slate-500 focus:ring-2 focus:ring-blue-500 outline-none" maxlength="255">
                                </div>
                            </div>
                            <div>
                                <label for="reasonOutOffice" class="block text-sm font-medium text-slate-400 mb-1">Reason <span class="text-slate-500">(optional)</span></label>
                                <textarea id="reasonOutOffice" rows="2" placeholder="e.g. External work, meeting" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white placeholder-slate-500 focus:ring-2 focus:ring-blue-500 outline-none resize-none"></textarea>
                            </div>
                        </div>
                        <div id="leaveReasonWrap" class="hidden space-y-3 pt-2 border-t border-slate-600">
                            <div>
                                <label for="reasonLeave" class="block text-sm font-medium text-slate-400 mb-1">Reason (optional)</label>
                                <textarea id="reasonLeave" rows="2" placeholder="e.g. Personal leave" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white placeholder-slate-500 focus:ring-2 focus:ring-blue-500 outline-none resize-none"></textarea>
                            </div>
                        </div>
                        <div id="unscheduledReasonWrap" class="hidden space-y-3 pt-2 border-t border-slate-600">
                            <div>
                                <label for="reasonUnscheduled" class="block text-sm font-medium text-slate-400 mb-1">Reason (optional)</label>
                                <textarea id="reasonUnscheduled" rows="2" placeholder="e.g. Emergency" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white placeholder-slate-500 focus:ring-2 focus:ring-blue-500 outline-none resize-none"></textarea>
                            </div>
                        </div>
                        <div class="pt-4 mt-4 border-t border-slate-600">
                            <button type="button" id="btnSubmitStart" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-white font-medium rounded-xl transition">Save Start of Day</button>
                        </div>
                    </div>
                </div>
            <?php else:
                $start_type = $today_record['start_type'] ?? '';
                $start_label = ['in_office' => 'In Office', 'out_of_office' => 'Out of Office', 'leave' => 'Leave', 'unscheduled_leave' => 'Unscheduled Leave'][$start_type] ?? $start_type;
            ?>
                <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 mb-6">
                    <h2 class="text-lg font-bold text-white border-b border-slate-600 pb-3 mb-4">Today's record</h2>
                    <div class="space-y-2 text-sm">
                        <p class="text-slate-400">Start type: <span class="text-white"><?php echo htmlspecialchars($start_label); ?></span></p>
                        <p class="text-slate-400">Start: <span class="text-white"><?php echo $today_record['start_ts'] ? date('M j, Y g:i A', strtotime($today_record['start_ts'])) : '—'; ?></span></p>
                        <?php if (!empty(trim($today_record['location'] ?? ''))): ?>
                        <p class="text-slate-400">Location: <span class="text-white"><?php echo htmlspecialchars($today_record['location']); ?></span></p>
                        <?php endif; ?>
                        <?php if (!empty(trim($today_record['reason'] ?? ''))): ?>
                        <p class="text-slate-400">Reason: <span class="text-white"><?php echo htmlspecialchars($today_record['reason']); ?></span></p>
                        <?php endif; ?>
                        <p class="text-slate-400">Status: <span class="text-green-400"><?php echo htmlspecialchars($today_record['status'] ?? 'Present'); ?></span></p>
                        <p class="text-slate-400">End: <span class="text-white"><?php echo $today_record['end_ts'] ? date('M j, Y g:i A', strtotime($today_record['end_ts'])) : '—'; ?></span></p>
                    </div>
                    <?php if (empty($today_record['end_ts'])): ?>
                    <div class="mt-6 pt-4 border-t border-slate-600">
                        <button type="button" id="btnEndOfDay" class="px-6 py-3 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-xl transition">Mark End of Day</button>
                    </div>
                    <?php else: ?>
                    <p class="text-slate-500 text-sm mt-4">You have completed today's attendance.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
document.addEventListener('DOMContentLoaded', function() {
    var startType = '';
    var messageEl = document.getElementById('message');

    function showMessage(text, isError) {
        if (!messageEl) return;
        messageEl.textContent = text;
        messageEl.className = 'mb-6 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-900/30 border border-red-500 text-red-400' : 'bg-green-900/30 border border-green-500 text-green-400');
        messageEl.classList.remove('hidden');
    }

    function setActiveButton(activeId) {
        var ids = ['btnInOffice', 'btnOutOffice', 'btnLeave', 'btnUnscheduledLeave'];
        var styles = {
            btnInOffice: ['bg-green-600/40', 'border-green-400'],
            btnOutOffice: ['bg-amber-600/40', 'border-amber-400'],
            btnLeave: ['bg-blue-600/40', 'border-blue-400'],
            btnUnscheduledLeave: ['bg-red-600/40', 'border-red-400']
        };
        ids.forEach(function(id) {
            var b = document.getElementById(id);
            if (!b) return;
            b.classList.remove('bg-green-600/40', 'border-green-400', 'bg-amber-600/40', 'border-amber-400', 'bg-blue-600/40', 'border-blue-400', 'bg-red-600/40', 'border-red-400');
            if (id === activeId && styles[id]) b.classList.add(styles[id][0], styles[id][1]);
        });
    }

    function toggleFields() {
        var wrapIn = document.getElementById('inOfficeFields');
        var wrapOut = document.getElementById('outOfficeFields');
        var wrapLeave = document.getElementById('leaveReasonWrap');
        var wrapUnsched = document.getElementById('unscheduledReasonWrap');
        if (wrapIn) wrapIn.classList.add('hidden');
        if (wrapOut) wrapOut.classList.add('hidden');
        if (wrapLeave) wrapLeave.classList.add('hidden');
        if (wrapUnsched) wrapUnsched.classList.add('hidden');
        if (startType === 'in_office' && wrapIn) {
            wrapIn.classList.remove('hidden');
            var selIn = document.getElementById('locationSelectInOffice');
            var otherWrapIn = document.getElementById('locationOtherWrapInOffice');
            if (otherWrapIn) otherWrapIn.classList.toggle('hidden', !(selIn && selIn.value === 'Other'));
        }
        if (startType === 'out_of_office' && wrapOut) {
            wrapOut.classList.remove('hidden');
            var selOut = document.getElementById('locationSelectOutOffice');
            var otherWrapOut = document.getElementById('locationOtherWrapOutOffice');
            if (otherWrapOut) otherWrapOut.classList.toggle('hidden', !(selOut && selOut.value === 'Other'));
        }
        if (startType === 'leave' && wrapLeave) wrapLeave.classList.remove('hidden');
        if (startType === 'unscheduled_leave' && wrapUnsched) wrapUnsched.classList.remove('hidden');
    }

    var optionsWrap = document.getElementById('startOptionsWrap');
    if (optionsWrap) {
        optionsWrap.addEventListener('click', function(e) {
            var btn = e.target;
            if (!btn || btn.nodeName !== 'BUTTON') return;
            var id = btn.id;
            if (id === 'btnInOffice') { startType = 'in_office'; setActiveButton(id); toggleFields(); }
            else if (id === 'btnOutOffice') { startType = 'out_of_office'; setActiveButton(id); toggleFields(); }
            else if (id === 'btnLeave') { startType = 'leave'; setActiveButton(id); toggleFields(); }
            else if (id === 'btnUnscheduledLeave') { startType = 'unscheduled_leave'; setActiveButton(id); toggleFields(); }
        });
    }

    var locationSelectInOffice = document.getElementById('locationSelectInOffice');
    var locationOtherWrapInOffice = document.getElementById('locationOtherWrapInOffice');
    var locationOtherInOffice = document.getElementById('locationOtherInOffice');
    if (locationSelectInOffice && locationOtherWrapInOffice) {
        locationSelectInOffice.addEventListener('change', function() {
            if (locationSelectInOffice.value === 'Other') {
                locationOtherWrapInOffice.classList.remove('hidden');
            } else {
                locationOtherWrapInOffice.classList.add('hidden');
                if (locationOtherInOffice) locationOtherInOffice.value = '';
            }
        });
    }
    var locationSelectOutOffice = document.getElementById('locationSelectOutOffice');
    var locationOtherWrapOutOffice = document.getElementById('locationOtherWrapOutOffice');
    var locationOtherOutOffice = document.getElementById('locationOtherOutOffice');
    if (locationSelectOutOffice && locationOtherWrapOutOffice) {
        locationSelectOutOffice.addEventListener('change', function() {
            if (locationSelectOutOffice.value === 'Other') {
                locationOtherWrapOutOffice.classList.remove('hidden');
            } else {
                locationOtherWrapOutOffice.classList.add('hidden');
                if (locationOtherOutOffice) locationOtherOutOffice.value = '';
            }
        });
    }

    var btnSubmitStart = document.getElementById('btnSubmitStart');
    if (btnSubmitStart) btnSubmitStart.addEventListener('click', function() {
        if (!startType) {
            showMessage('Please select an option (In Office, Out of Office, Leave, or Unscheduled Leave).', true);
            return;
        }
        var location = '';
        var reason = '';
        if (startType === 'in_office') {
            var locVal = locationSelectInOffice ? locationSelectInOffice.value : '';
            if (!locVal) { showMessage('Please select a location.', true); return; }
            if (locVal === 'Other') {
                location = locationOtherInOffice ? locationOtherInOffice.value.trim() : '';
                if (!location) { showMessage('Please enter the specific location.', true); return; }
            } else {
                location = locVal;
            }
        } else if (startType === 'out_of_office') {
            var locValOut = locationSelectOutOffice ? locationSelectOutOffice.value : '';
            if (!locValOut) { showMessage('Please select a location.', true); return; }
            if (locValOut === 'Other') {
                location = locationOtherOutOffice ? locationOtherOutOffice.value.trim() : '';
                if (!location) { showMessage('Please enter the specific location.', true); return; }
            } else {
                location = locValOut;
            }
            reason = document.getElementById('reasonOutOffice') ? document.getElementById('reasonOutOffice').value.trim() : '';
        } else if (startType === 'leave') {
            reason = document.getElementById('reasonLeave') ? document.getElementById('reasonLeave').value.trim() : '';
        } else if (startType === 'unscheduled_leave') {
            reason = document.getElementById('reasonUnscheduled') ? document.getElementById('reasonUnscheduled').value.trim() : '';
        }
        var fd = new FormData();
        fd.append('action', 'start');
        fd.append('start_type', startType);
        fd.append('location', location);
        fd.append('reason', reason);
        btnSubmitStart.disabled = true;
        fetch('save_it_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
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

    var btnEndOfDay = document.getElementById('btnEndOfDay');
    if (btnEndOfDay) btnEndOfDay.addEventListener('click', function() {
        var fd = new FormData();
        fd.append('action', 'end');
        btnEndOfDay.disabled = true;
        fetch('save_it_attendance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok) {
                    showMessage(d.message || 'Saved.');
                    setTimeout(function() { window.location.reload(); }, 800);
                } else {
                    showMessage(d.message || 'Failed.', true);
                    btnEndOfDay.disabled = false;
                }
            })
            .catch(function() {
                showMessage('Request failed.', true);
                btnEndOfDay.disabled = false;
            });
    });
});
    </script>
</body>
</html>

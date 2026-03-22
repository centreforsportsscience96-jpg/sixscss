<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $conn_check = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_check->connect_error) {
        $p = $conn_check->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) $has_coordinator_permission = true;
        $conn_check->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission) {
    header("Location: " . ($role === 'Admin' ? 'admin_dashboard.php' : 'specialist_dashboard.php'));
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database connection failed."); }

$conn->query("CREATE TABLE IF NOT EXISTS internship_holidays (
    id INT AUTO_INCREMENT PRIMARY KEY,
    batch_number INT NOT NULL,
    holiday_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_batch_date (batch_number, holiday_date),
    KEY idx_batch (batch_number)
)");

$saved_msg = isset($_GET['saved']) ? 'Holidays saved successfully.' : '';
$saved_err = '';

// POST: Save custom holidays for a batch
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_holidays'])) {
    $batch_number = (int)($_POST['batch_number'] ?? 0);
    $holidays_raw = $_POST['holidays'] ?? '';
    $holidays_arr = array_filter(array_map('trim', explode(',', $holidays_raw)));
    if ($batch_number <= 0) {
        $saved_err = 'Select a batch first.';
    } else {
        $min_res = $conn->prepare("SELECT MIN(reg_date) AS period_start FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND batch_number = ?");
        $min_res->bind_param("i", $batch_number);
        $min_res->execute();
        $min_row = $min_res->get_result()->fetch_assoc();
        $min_res->close();
        $period_start = $min_row && $min_row['period_start'] ? $min_row['period_start'] : null;
        if (!$period_start) {
            $saved_err = 'No interns found for this batch.';
        } else {
            $period_end = date('Y-m-d', strtotime($period_start . ' +23 days'));
            $valid_dates = [];
            foreach ($holidays_arr as $d) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) continue;
                $ts = strtotime($d);
                $day_of_week = (int)date('w', $ts);
                if ($day_of_week === 0) continue;
                if ($d >= $period_start && $d <= $period_end) {
                    $valid_dates[] = $d;
                }
            }
            $valid_dates = array_unique($valid_dates);
            sort($valid_dates);
            $conn->query("DELETE FROM internship_holidays WHERE batch_number = " . (int)$batch_number);
            $ins = $conn->prepare("INSERT INTO internship_holidays (batch_number, holiday_date) VALUES (?, ?)");
            foreach ($valid_dates as $d) {
                $ins->bind_param("is", $batch_number, $d);
                $ins->execute();
            }
            $ins->close();
            header('Location: manage_holidays.php?batch=' . (int)$batch_number . '&saved=1');
            exit;
        }
    }
}

$batches = [];
$br = $conn->query("SELECT DISTINCT batch_number FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND batch_number IS NOT NULL AND batch_number > 0 ORDER BY batch_number");
if ($br && $br->num_rows > 0) {
    while ($b = $br->fetch_assoc()) $batches[] = (int)$b['batch_number'];
}

$selected_batch = isset($_GET['batch']) ? (int)$_GET['batch'] : (count($batches) > 0 ? $batches[0] : 0);
$period_start = null;
$period_end = null;
$sundays = [];
$custom_holidays = [];

if ($selected_batch > 0) {
    $min_r = $conn->prepare("SELECT MIN(reg_date) AS period_start FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND batch_number = ?");
    $min_r->bind_param("i", $selected_batch);
    $min_r->execute();
    $mr = $min_r->get_result()->fetch_assoc();
    $min_r->close();
    if ($mr && $mr['period_start']) {
        $period_start = $mr['period_start'];
        $period_end = date('Y-m-d', strtotime($period_start . ' +23 days'));
        $start_ts = strtotime($period_start);
        $end_ts = strtotime($period_end);
        for ($t = $start_ts; $t <= $end_ts; $t += 86400) {
            if ((int)date('w', $t) === 0) $sundays[] = date('Y-m-d', $t);
        }
        $cust = $conn->prepare("SELECT holiday_date FROM internship_holidays WHERE batch_number = ? ORDER BY holiday_date");
        $cust->bind_param("i", $selected_batch);
        $cust->execute();
        $cr = $cust->get_result();
        while ($row = $cr->fetch_assoc()) $custom_holidays[] = $row['holiday_date'];
        $cust->close();
    }
}

$dashboard_url = ($role === 'Admin') ? 'admin_dashboard.php' : 'specialist_dashboard.php';
$conn->close();

$all_holiday_dates = array_merge($sundays, $custom_holidays);
$all_holiday_dates = array_unique($all_holiday_dates);
sort($all_holiday_dates);
$total_days = 24;
$holiday_count = count($all_holiday_dates);
$working_days = $total_days - $holiday_count;

// Period end = date when 24th working day is reached (based on holidays list)
$period_end_display = $period_end;
if ($period_start) {
    $custom_set = array_flip($custom_holidays);
    $count = 0;
    $t = strtotime($period_start);
    while ($count < 24) {
        $d = date('Y-m-d', $t);
        $is_sunday = ((int)date('w', $t) === 0);
        $is_custom = isset($custom_set[$d]);
        if (!$is_sunday && !$is_custom) $count++;
        $period_end_display = $d;
        $t += 86400;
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
    <title>Manage Holidays | Internship Coordinator</title>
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
    <aside id="mobile-sidebar" class="w-64 bg-white border-r border-slate-200 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 transition duration-300 flex flex-col min-h-0">
        <div class="p-6 border-b border-slate-100">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2 text-slate-800">
                <span class="text-amber-500 text-2xl">⚡</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2 font-medium">Internship Coordinator</p>
        </div>
        <nav class="p-4 space-y-2 flex-1 overflow-y-auto w-full">
            <a href="internship_coordinator.php" class="block px-4 py-3 rounded-lg text-sm transition text-slate-600 hover:text-blue-600 hover:bg-blue-50">🎓 Internship Coordinator</a>
            <a href="batch_link.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">🔗 Batch Link</a>
            <a href="manage_holidays.php" class="block px-4 py-3 rounded-lg text-sm transition bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm">📅 Manage Holidays</a>
            <a href="manage_colleges.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">🏫 College</a>
            <a href="<?php echo htmlspecialchars($dashboard_url); ?>" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">← Back to Dashboard</a>
        </nav>
        <div class="p-4 border-t border-slate-100">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-50 text-red-600 hover:bg-red-600 hover:text-white border border-red-200 rounded-lg transition font-medium text-sm">Logout</a>
        </div>
    </aside>
    <main class="flex-1 flex flex-col h-screen overflow-hidden">
        <header class="bg-white/50 backdrop-blur-md z-10 relative p-6 flex justify-between items-center border-b border-slate-200 shadow-sm">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800">Manage Holidays</h1>
                    <p class="text-slate-500 text-sm mt-1">Configure holidays for the 24-day internship period by batch. Sundays are holidays by default.</p>
                </div>
            </div>
        </header>
        <div class="flex-1 overflow-auto p-6 bg-slate-50/50">
            <?php if ($saved_msg): ?>
            <div class="mb-4 p-4 bg-green-900/30 border border-green-500/50 text-green-300 rounded-xl text-sm"><?php echo htmlspecialchars($saved_msg); ?></div>
            <?php endif; ?>
            <?php if ($saved_err): ?>
            <div class="mb-4 p-4 bg-red-900/30 border border-red-500/50 text-red-300 rounded-xl text-sm"><?php echo htmlspecialchars($saved_err); ?></div>
            <?php endif; ?>

            <div class="bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden mb-6">
                <div class="p-5 border-b border-slate-100 bg-slate-50/50">
                    <h2 class="text-lg font-bold text-slate-800">Select Batch</h2>
                    <p class="text-slate-500 text-sm mt-1">Holidays apply to the 24-day period starting from the earliest registration date in that batch.</p>
                </div>
                <div class="p-5 flex flex-wrap items-center gap-4 bg-white">
                    <label class="text-slate-700 font-medium text-sm shadow-none">Batch</label>
                    <select id="batchSelect" class="px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none text-sm font-medium shadow-sm transition-shadow">
                        <?php foreach ($batches as $bn): ?>
                        <option value="<?php echo $bn; ?>" <?php echo $selected_batch === $bn ? 'selected' : ''; ?>>Batch <?php echo $bn; ?></option>
                        <?php endforeach; ?>
                        <?php if (empty($batches)): ?>
                        <option value="">No batches</option>
                        <?php endif; ?>
                    </select>
                    <button type="button" id="btnLoadBatch" class="px-5 py-2.5 bg-amber-500 hover:bg-amber-600 text-white font-semibold shadow-sm rounded-lg transition-colors text-sm">Load</button>
                </div>
            </div>

            <?php if ($selected_batch > 0 && $period_start): ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                <div class="bg-white border border-slate-200 shadow-sm rounded-xl p-5">
                    <p class="text-slate-500 text-sm font-medium">Period (24 working days)</p>
                    <p class="text-slate-800 font-bold mt-2 text-lg"><?php echo date('M j, Y', strtotime($period_start)); ?> – <?php echo date('M j, Y', strtotime($period_end_display)); ?></p>
                </div>
                <div class="bg-white border border-slate-200 shadow-sm rounded-xl p-5">
                    <p class="text-slate-500 text-sm font-medium">Working days</p>
                    <p class="text-emerald-500 font-bold text-3xl mt-2">24</p>
                </div>
                <div class="bg-white border border-slate-200 shadow-sm rounded-xl p-5">
                    <p class="text-slate-500 text-sm font-medium">Holidays</p>
                    <p class="text-amber-500 font-bold text-3xl mt-2"><?php echo $holiday_count; ?></p>
                </div>
            </div>

            <div class="bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden mb-6">
                <div class="p-5 border-b border-slate-100 bg-slate-50/50 flex flex-wrap items-center justify-between gap-4">
                    <h2 class="text-lg font-bold text-slate-800">Holiday list</h2>
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="text-slate-600 text-sm font-semibold">Add custom date</label>
                        <input type="date" id="newHolidayDate" class="px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-800 focus:ring-2 focus:ring-amber-500 outline-none text-sm transition-shadow shadow-sm" min="<?php echo $period_start; ?>" max="<?php echo $period_end; ?>">
                        <button type="button" id="btnAddHoliday" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 shadow-sm font-semibold rounded-lg transition-colors text-sm">Add</button>
                    </div>
                </div>
                <div class="overflow-x-auto w-full custom-scrollbar block">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                            <tr>
                                <th class="p-4">Date</th>
                                <th class="p-4">Day</th>
                                <th class="p-4">Type</th>
                                <th class="p-4 text-right w-24">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100" id="holidayTableBody">
                            <?php
                            $sunday_dates_set = array_flip($sundays);
                            $custom_set = array_flip($custom_holidays);
                            foreach ($all_holiday_dates as $d):
                                $is_sunday = isset($sunday_dates_set[$d]);
                                $day_name = date('l', strtotime($d));
                            ?>
                            <tr class="hover:bg-slate-50 transition-colors" data-date="<?php echo $d; ?>" data-type="<?php echo $is_sunday ? 'sunday' : 'custom'; ?>">
                                <td class="p-4 text-slate-800 font-medium"><?php echo date('M j, Y', strtotime($d)); ?></td>
                                <td class="p-4 text-slate-600 font-medium"><?php echo $day_name; ?></td>
                                <td class="p-4"><?php if ($is_sunday): ?><span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">Sunday (default)</span><?php else: ?><span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200 shadow-sm">Custom</span><?php endif; ?></td>
                                <td class="p-4 text-right"><?php if (!$is_sunday): ?><button type="button" class="remove-holiday text-red-500 hover:text-red-700 font-semibold text-xs transition-colors" data-date="<?php echo $d; ?>">Remove</button><?php else: ?><span class="text-slate-400 text-xs">—</span><?php endif; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="p-5 border-t border-slate-100 bg-slate-50/50">
                    <form method="post" id="saveHolidaysForm">
                        <input type="hidden" name="save_holidays" value="1">
                        <input type="hidden" name="batch_number" value="<?php echo $selected_batch; ?>">
                        <input type="hidden" name="holidays" id="holidaysInput" value="<?php echo htmlspecialchars(implode(',', $custom_holidays)); ?>">
                        <button type="submit" class="px-6 py-2.5 bg-amber-500 hover:bg-amber-600 text-white font-bold rounded-xl shadow-sm transition-colors text-sm">Save Holidays</button>
                    </form>
                </div>
            </div>
            <?php elseif ($selected_batch > 0): ?>
            <p class="text-slate-500">No registration period found for this batch.</p>
            <?php endif; ?>
        </div>
    </main>
    <script>
    (function() {
        document.getElementById('batchSelect').addEventListener('change', function() {
            var batch = this.value;
            if (batch) window.location = 'manage_holidays.php?batch=' + encodeURIComponent(batch);
        });
        var batchSelect = document.getElementById('batchSelect');
        if (batchSelect) document.getElementById('btnLoadBatch').addEventListener('click', function() { if (batchSelect.value) window.location = 'manage_holidays.php?batch=' + encodeURIComponent(batchSelect.value); });

        var periodStart = '<?php echo $period_start ? $period_start : ''; ?>';
        var periodEnd = '<?php echo $period_end ? $period_end : ''; ?>';
        var customDates = <?php echo json_encode($custom_holidays); ?>;
        var sundayDates = <?php echo json_encode($sundays); ?>;

        function getCustomDates() {
            var rows = document.querySelectorAll('#holidayTableBody tr[data-type="custom"]');
            var arr = [];
            rows.forEach(function(r) { arr.push(r.getAttribute('data-date')); });
            return arr.sort();
        }
        function updateHolidaysInput() {
            var el = document.getElementById('holidaysInput');
            if (el) el.value = getCustomDates().join(',');
        }
        function addHolidayRow(date, isNewCustom) {
            if (!date) return;
            var tbody = document.getElementById('holidayTableBody');
            if (!tbody) return;
            var dayName = new Date(date + 'T12:00:00').toLocaleDateString('en-US', { weekday: 'long' });
            var isSunday = (new Date(date + 'T12:00:00').getDay() === 0);
            var type = isSunday ? 'sunday' : 'custom';
            var displayDate = new Date(date + 'T12:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            var typeLabel = isSunday ? '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">Sunday (default)</span>' : '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200 shadow-sm">Custom</span>';
            var action = isSunday ? '<span class="text-slate-400 text-xs">—</span>' : '<button type="button" class="remove-holiday text-red-500 hover:text-red-700 font-semibold text-xs transition-colors" data-date="' + date + '">Remove</button>';
            var tr = document.createElement('tr');
            tr.className = 'hover:bg-slate-50 transition-colors';
            tr.setAttribute('data-date', date);
            tr.setAttribute('data-type', type);
            tr.innerHTML = '<td class="p-4 text-slate-800 font-medium">' + displayDate + '</td><td class="p-4 text-slate-600 font-medium">' + dayName + '</td><td class="p-4">' + typeLabel + '</td><td class="p-4 text-right">' + action + '</td>';
            tbody.appendChild(tr);
            if (isNewCustom && type === 'custom') customDates.push(date);
            customDates.sort();
            updateHolidaysInput();
            var removeBtn = tr.querySelector('.remove-holiday');
            if (removeBtn) removeBtn.addEventListener('click', function() { removeCustom(date); });
        }
        function removeCustom(date) {
            var row = document.querySelector('#holidayTableBody tr[data-date="' + date + '"][data-type="custom"]');
            if (row) row.remove();
            customDates = customDates.filter(function(d) { return d !== date; });
            updateHolidaysInput();
        }
        document.getElementById('holidayTableBody') && document.getElementById('holidayTableBody').addEventListener('click', function(e) {
            var btn = e.target.closest('.remove-holiday');
            if (btn) removeCustom(btn.getAttribute('data-date'));
        });
        var btnAdd = document.getElementById('btnAddHoliday');
        var inputDate = document.getElementById('newHolidayDate');
        if (btnAdd && inputDate && periodStart && periodEnd) {
            inputDate.min = periodStart;
            inputDate.max = periodEnd;
            btnAdd.addEventListener('click', function() {
                var d = inputDate.value;
                if (!d) { alert('Select a date.'); return; }
                if (d < periodStart || d > periodEnd) { alert('Date must be within the internship period.'); return; }
                var dayOfWeek = new Date(d + 'T12:00:00').getDay();
                if (dayOfWeek === 0) { alert('Sundays are already holidays by default.'); return; }
                var already = document.querySelector('#holidayTableBody tr[data-date="' + d + '"]');
                if (already) { alert('This date is already in the holiday list.'); return; }
                addHolidayRow(d, true);
                inputDate.value = '';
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


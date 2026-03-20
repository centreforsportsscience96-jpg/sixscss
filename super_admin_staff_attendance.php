<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Super Admin') {
    header('Location: login.html');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->query("SET time_zone = '+05:30'");

// Ensure staff_attendance table exists (unified for Specialist + Admin)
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

// Ensure holidays table exists (overrides Absent -> Holiday in dashboards/exports)
$conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
    holiday_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_holiday_date (holiday_date)
)");

// Fetch all Admin + Specialist users and left join attendance for the selected date
$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$isSunday = date('w', strtotime($date_filter)) === '0';
$isHoliday = false;
$hStmt = $conn->prepare("SELECT 1 FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
if ($hStmt) {
    $hStmt->bind_param("s", $date_filter);
    $hStmt->execute();
    $hRes = $hStmt->get_result();
    $isHoliday = ($hRes && $hRes->num_rows > 0);
    $hStmt->close();
}
$list = [];
$sql = "SELECT u.id AS user_id, u.role, COALESCE(u.full_name, u.username) AS staff_name,
        sa.attendance_date, sa.start_ts, sa.end_ts, sa.status
        FROM users u
        LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = ?
        WHERE u.role IN ('Specialist', 'Admin', 'IT Support')
        ORDER BY FIELD(u.role, 'Admin', 'Specialist', 'IT Support'), staff_name";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("s", $date_filter);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $row['attendance_date'] = $date_filter;
        $rawStatus = $row['status'] === null ? 'Absent' : (string)$row['status'];
        // Holiday override: Absent becomes Holiday for declared dates.
        if ($isHoliday && $rawStatus === 'Absent') $rawStatus = 'Holiday';
        // Sunday default (only when not a holiday): Absent becomes Sunday.
        if (!$isHoliday && $isSunday && $rawStatus === 'Absent') $rawStatus = 'Sunday';
        $row['status'] = $rawStatus;
        $list[] = $row;
    }
    $stmt->close();
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Attendance – Super Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: #e2e8f0; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-purple-500 text-2xl">⚡</span> Super Admin
            </div>
            <p class="text-xs text-gray-400 mt-2">Centre for Sports Science</p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="super_admin_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard</a>
            <a href="super_admin_staff_attendance.php" class="block px-4 py-3 bg-purple-600/20 border border-purple-500/50 text-purple-400 rounded-lg font-medium transition">📋 Staff Attendance</a>
            <a href="my_profile.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👤 My Profile</a>
            <a href="central_scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Live Calendar</a>
            <a href="super_admin_interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🎓 Interns</a>
            <a href="super_admin_departments.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📁 Departments</a>
            <a href="super_admin_coach_colleges.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏫 Coach/Colleges</a>
            <a href="super_admin_branches.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏢 Branches</a>
            <a href="super_admin_revenue.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">💰 Revenue</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-gray-800 border-b border-gray-700 px-6 py-4 flex-shrink-0">
            <h1 class="text-2xl font-bold text-white">📋 Staff Attendance</h1>
            <p class="text-slate-400 text-sm mt-1">Attendance records for Specialists, Front Desk (Admin), and IT Control.</p>
        </header>

        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6 flex flex-wrap items-center gap-4">
                <label class="text-slate-400 text-sm font-medium">Date</label>
                <form method="get" class="flex items-center gap-2">
                    <input type="date" name="date" value="<?php echo htmlspecialchars($date_filter); ?>" class="px-4 py-2 bg-slate-800 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-purple-500">
                    <button type="submit" class="px-4 py-2 bg-purple-600 hover:bg-purple-500 text-white rounded-lg font-medium">View</button>
                </form>
                <div class="relative">
                    <button type="button" id="exportExcelBtn" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg font-medium">Export Excel</button>
                    <div id="exportMenu" class="hidden absolute z-20 mt-2 w-64 rounded-xl border border-slate-600 bg-slate-800 shadow-xl overflow-hidden">
                        <button type="button" id="exportTodayBtn" class="w-full text-left px-4 py-3 text-sm text-slate-100 hover:bg-slate-700">Export today's report</button>
                        <button type="button" id="exportRangeBtn" class="w-full text-left px-4 py-3 text-sm text-slate-100 hover:bg-slate-700 border-t border-slate-700">Custom date range</button>
                    </div>
                </div>
                <a href="super_admin_staff_attendance.php" class="text-slate-500 hover:text-white text-sm">Reset to today</a>
            </div>

            <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-900/80 text-slate-400 uppercase tracking-wider">
                            <tr>
                                <th class="p-3 font-medium">Staff Name</th>
                                <th class="p-3 font-medium">Role</th>
                                <th class="p-3 font-medium">Date</th>
                                <th class="p-3 font-medium">Start Time</th>
                                <th class="p-3 font-medium">End Time</th>
                                <th class="p-3 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-700">
                            <?php foreach ($list as $r): ?>
                            <tr class="hover:bg-slate-700/30">
                                <td class="p-3 font-medium text-white"><?php echo htmlspecialchars($r['staff_name'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-300"><?php echo $r['role'] === 'IT Support' ? 'IT Control' : htmlspecialchars($r['role']); ?></td>
                                <td class="p-3 text-slate-400"><?php echo date('M j, Y', strtotime($r['attendance_date'])); ?></td>
                                <td class="p-3 text-slate-400"><?php echo ($r['status'] === 'Holiday' || $r['status'] === 'Sunday') ? '—' : ($r['start_ts'] ? date('g:i A', strtotime($r['start_ts'])) : '—'); ?></td>
                                <td class="p-3 text-slate-400"><?php
                                    $end_ts = isset($r['end_ts']) ? trim((string)$r['end_ts']) : '';
                                    if ($end_ts !== '' && strtotime($end_ts) !== false) {
                                        echo ($r['status'] === 'Holiday' || $r['status'] === 'Sunday') ? '—' : date('g:i A', strtotime($end_ts));
                                    } else {
                                        echo '—';
                                    }
                                ?></td>
                                <td class="p-3">
                                    <?php
                                    $st = $r['status'];
                                    if ($st === 'Present') echo '<span class="px-2 py-1 rounded text-xs font-medium bg-green-500/20 text-green-400">Present</span>';
                                    elseif ($st === 'Absent') echo '<span class="px-2 py-1 rounded text-xs font-medium bg-red-500/20 text-red-400">Absent</span>';
                                    elseif ($st === 'Holiday') echo '<span class="px-2 py-1 rounded text-xs font-medium bg-blue-500/20 text-blue-300">Holiday</span>';
                                    elseif ($st === 'Sunday') echo '<span class="px-2 py-1 rounded text-xs font-medium bg-slate-500/20 text-slate-200">Sunday</span>';
                                    elseif ($st === 'On Leave') echo '<span class="px-2 py-1 rounded text-xs font-medium bg-amber-500/20 text-amber-400">On Leave</span>';
                                    else echo '<span class="text-slate-500">—</span>';
                                    ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($list)): ?>
                            <tr><td colspan="6" class="p-8 text-center text-slate-500">No attendance records for this date. Records appear when staff mark attendance or after the 9:30 AM cron run.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
    <div id="rangeModal" class="fixed inset-0 z-50 hidden">
        <div class="absolute inset-0 bg-black/60" id="rangeModalBackdrop"></div>
        <div class="relative z-10 min-h-full flex items-center justify-center p-4">
            <div class="w-full max-w-md rounded-2xl border border-slate-600 bg-slate-800 shadow-2xl">
                <div class="px-5 py-4 border-b border-slate-700">
                    <h3 class="text-lg font-semibold text-white">Custom date range export</h3>
                </div>
                <form id="rangeExportForm" class="p-5 space-y-4">
                    <div>
                        <label class="block text-sm text-slate-300 mb-2">Start date</label>
                        <input type="date" id="startDate" required class="w-full px-4 py-2 bg-slate-900 border border-slate-600 rounded-lg text-white">
                    </div>
                    <div>
                        <label class="block text-sm text-slate-300 mb-2">End date</label>
                        <input type="date" id="endDate" required class="w-full px-4 py-2 bg-slate-900 border border-slate-600 rounded-lg text-white">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" id="cancelRangeBtn" class="px-4 py-2 rounded-lg border border-slate-600 text-slate-300 hover:bg-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-medium">Export</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
    (function() {
        var exportBtn = document.getElementById('exportExcelBtn');
        var exportMenu = document.getElementById('exportMenu');
        var exportTodayBtn = document.getElementById('exportTodayBtn');
        var exportRangeBtn = document.getElementById('exportRangeBtn');
        var rangeModal = document.getElementById('rangeModal');
        var rangeModalBackdrop = document.getElementById('rangeModalBackdrop');
        var cancelRangeBtn = document.getElementById('cancelRangeBtn');
        var rangeExportForm = document.getElementById('rangeExportForm');
        var startDateInput = document.getElementById('startDate');
        var endDateInput = document.getElementById('endDate');

        function closeExportMenu() {
            exportMenu.classList.add('hidden');
        }

        function openRangeModal() {
            var today = '<?php echo date('Y-m-d'); ?>';
            startDateInput.value = startDateInput.value || today;
            endDateInput.value = endDateInput.value || today;
            rangeModal.classList.remove('hidden');
        }

        function closeRangeModal() {
            rangeModal.classList.add('hidden');
        }

        exportBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            exportMenu.classList.toggle('hidden');
        });

        exportTodayBtn.addEventListener('click', function() {
            window.location.href = 'export_staff_attendance.php?type=today';
        });

        exportRangeBtn.addEventListener('click', function() {
            closeExportMenu();
            openRangeModal();
        });

        rangeModalBackdrop.addEventListener('click', closeRangeModal);
        cancelRangeBtn.addEventListener('click', closeRangeModal);

        rangeExportForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var startDate = startDateInput.value;
            var endDate = endDateInput.value;
            if (!startDate || !endDate) return;
            if (startDate > endDate) {
                var tmp = startDate;
                startDate = endDate;
                endDate = tmp;
            }
            window.location.href = 'export_staff_attendance.php?type=range&start_date=' + encodeURIComponent(startDate) + '&end_date=' + encodeURIComponent(endDate);
            closeRangeModal();
        });

        document.addEventListener('click', function(e) {
            if (!exportMenu.classList.contains('hidden') && !exportMenu.contains(e.target) && e.target !== exportBtn) {
                closeExportMenu();
            }
        });
    })();
    </script>
</body>
</html>


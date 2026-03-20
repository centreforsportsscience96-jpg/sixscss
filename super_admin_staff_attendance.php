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

require_once __DIR__ . '/includes/super_admin_staff_out_in_helper.php';
$out_in_map = super_admin_fetch_out_in_map($conn, $list, $date_filter);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Staff Attendance – Super Admin</title>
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

    <!-- Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>

    <!-- Combined Sidebar -->
    <aside id="mobile-sidebar" class="w-64 bg-white/80 backdrop-blur-2xl border-r border-white/50 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden text-[#0a192f]">
        <div class="p-8 border-b border-white/50">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-[#005af5] rounded-xl flex items-center justify-center text-white font-black text-xl shadow-lg shadow-blue-500/20">C</div>
                <div>
                    <p class="font-black text-slate-800 tracking-tight leading-tight text-sm">Centre for Sports Science</p>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">Super Admin Dashboard</p>
                </div>
            </div>
        </div>

        <nav class="p-6 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
            <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Main Menu</p>
            <a href="super_admin_dashboard.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                🏠 Dashboard
            </a>
            <a href="super_admin_staff_attendance.php" class="flex items-center gap-3 px-4 py-3 bg-blue-100 text-blue-600 font-bold rounded-xl transition-all text-sm">
                📋 Staff Attendance
            </a>
            <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                👤 My Profile
            </a>
            <a href="central_scheduler.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                📅 Live Calendar
            </a>

            <div class="pt-4 mt-4 border-t border-white/50">
                <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mb-2">Management</p>
                <a href="super_admin_interns.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🎓 Interns
                </a>
                <a href="super_admin_departments.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🏢 Departments
                </a>
                <a href="super_admin_coach_colleges.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    🏫 Coach/Colleges
                </a>
                <a href="super_admin_branches.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    📍 Branches
                </a>
                <a href="super_admin_revenue.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm">
                    💰 Revenue
                </a>
            </div>
        </nav>

        <div class="p-6 border-t border-white/50">
            <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
<header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <div class="flex items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-blue-600 focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div>
                <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Staff Attendance</h1>
                <p class="text-[0.65rem] font-bold text-slate-400 uppercase tracking-widest mt-1">Specialists, Front Desk &amp; IT Control</p>
            </div>
            </div>
            <a href="super_admin_dashboard.php" class="bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-6 py-2.5 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all">&#8592; Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6 flex flex-wrap items-center gap-4">
                <label class="text-slate-500 text-sm font-medium">Date</label>
                <form method="get" id="saStaffDateForm" class="flex items-center gap-2">
                    <input type="date" name="date" id="saStaffDateInput" value="<?php echo htmlspecialchars($date_filter); ?>" class="px-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none text-sm">
                    <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-semibold text-sm transition">View</button>
                </form>
                <a href="export_super_admin_staff_attendance.php?date=<?php echo urlencode($date_filter); ?>" id="saStaffExportExcel" class="inline-flex items-center px-4 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-xl font-semibold text-sm transition">Export Excel</a>
                <a href="super_admin_staff_attendance.php" class="text-slate-400 hover:text-blue-600 text-sm transition">Reset to today</a>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl border border-white/60 rounded-2xl overflow-hidden shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50/80 text-slate-500 uppercase tracking-wider border-b border-slate-100">
                            <tr>
                                <th class="p-3 font-medium">Staff Name</th>
                                <th class="p-3 font-medium">Role</th>
                                <th class="p-3 font-medium">Date</th>
                                <th class="p-3 font-medium">Start Time</th>
                                <th class="p-3 font-medium">Out Office</th>
                                <th class="p-3 font-medium">In Office</th>
                                <th class="p-3 font-medium">End Time</th>
                                <th class="p-3 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($list as $r):
                                $uid = (int)($r['user_id'] ?? 0);
                                $oi = $out_in_map[$uid] ?? ['out_office' => '', 'in_office' => '', 'start_of_day' => ''];
                                $startDisp = super_admin_display_start_time($r, $oi);
                            ?>
                            <tr class="hover:bg-blue-50/50 transition">
                                <td class="p-3 font-semibold text-slate-800"><?php echo htmlspecialchars($r['staff_name'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo $r['role'] === 'IT Support' ? 'IT Control' : htmlspecialchars($r['role']); ?></td>
                                <td class="p-3 text-slate-500"><?php echo date('M j, Y', strtotime($r['attendance_date'])); ?></td>
                                <td class="p-3 text-slate-500"><?php echo $startDisp !== '' ? htmlspecialchars($startDisp) : '—'; ?></td>
                                <td class="p-3 text-slate-500"><?php echo $oi['out_office'] !== '' ? htmlspecialchars($oi['out_office']) : '—'; ?></td>
                                <td class="p-3 text-slate-500"><?php echo $oi['in_office'] !== '' ? htmlspecialchars($oi['in_office']) : '—'; ?></td>
                                <td class="p-3 text-slate-500"><?php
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
                                    if ($st === 'Present') echo '<span class="px-2 py-1 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">Present</span>';
                                    elseif ($st === 'Absent') echo '<span class="px-2 py-1 rounded-full text-xs font-medium bg-red-50 text-red-600 border border-red-200">Absent</span>';
                                    elseif ($st === 'On Leave') echo '<span class="px-2 py-1 rounded-full text-xs font-medium bg-amber-50 text-amber-700 border border-amber-200">On Leave</span>';
                                    else echo '<span class="text-slate-400">—</span>';
                                    ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($list)): ?>
                            <tr><td colspan="8" class="p-8 text-center text-slate-400">No attendance records for this date. Records appear when staff mark attendance or after the 9:30 AM cron run.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
    (function() {
        var dateEl = document.getElementById('saStaffDateInput');
        var exportLink = document.getElementById('saStaffExportExcel');
        if (dateEl && exportLink) {
            dateEl.addEventListener('change', function() {
                var d = (dateEl.value || '').trim();
                if (/^\d{4}-\d{2}-\d{2}$/.test(d)) {
                    exportLink.href = 'export_super_admin_staff_attendance.php?date=' + encodeURIComponent(d);
                }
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


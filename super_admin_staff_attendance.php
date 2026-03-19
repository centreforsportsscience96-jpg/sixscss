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

// Fetch all Admin + Specialist users and left join attendance for the selected date
$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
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
        if ($row['status'] === null) $row['status'] = 'Absent';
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

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-purple-500 text-2xl">⚡</span> Super Admin
            </div>
            <p class="text-xs text-slate-500 mt-2">Centre for Sports Science</p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="super_admin_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard</a>
            <a href="super_admin_staff_attendance.php" class="block px-4 py-3 bg-purple-600/20 border border-purple-500/50 text-purple-400 rounded-lg font-medium transition">📋 Staff Attendance</a>
            <a href="my_profile.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">👤 My Profile</a>
            <a href="central_scheduler.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 Live Calendar</a>
            <a href="super_admin_interns.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🎓 Interns</a>
            <a href="super_admin_departments.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📁 Departments</a>
            <a href="super_admin_coach_colleges.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏫 Coach/Colleges</a>
            <a href="super_admin_branches.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏢 Branches</a>
            <a href="super_admin_revenue.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">💰 Revenue</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
<header class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 border-b border-white/50 px-6 py-4 flex-shrink-0">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <h1 class="text-2xl font-bold text-[#0a192f]">📋 Staff Attendance</h1>
            <p class="text-slate-500 text-sm mt-1">Attendance records for Specialists, Front Desk (Admin), and IT Control.</p>
        </div>
</header>

        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6 flex flex-wrap items-center gap-4">
                <label class="text-slate-500 text-sm font-medium">Date</label>
                <form method="get" id="saStaffDateForm" class="flex items-center gap-2">
                    <input type="date" name="date" id="saStaffDateInput" value="<?php echo htmlspecialchars($date_filter); ?>" class="px-4 py-2 bg-[#f4f7fb] border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-purple-500">
                    <button type="submit" class="px-4 py-2 bg-purple-600 hover:bg-purple-500 text-white rounded-lg font-medium">View</button>
                </form>
                <a href="export_super_admin_staff_attendance.php?date=<?php echo urlencode($date_filter); ?>" id="saStaffExportExcel" class="inline-flex items-center px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg font-medium transition shadow-sm">Export Excel</a>
                <a href="super_admin_staff_attendance.php" class="text-slate-500 hover:text-white text-sm">Reset to today</a>
            </div>

            <div class="bg-[#f4f7fb] border border-white/50 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-900/80 text-slate-500 uppercase tracking-wider">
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
                        <tbody class="divide-y divide-slate-700">
                            <?php foreach ($list as $r):
                                $uid = (int)($r['user_id'] ?? 0);
                                $oi = $out_in_map[$uid] ?? ['out_office' => '', 'in_office' => '', 'start_of_day' => ''];
                                $startDisp = super_admin_display_start_time($r, $oi);
                            ?>
                            <tr class="hover:bg-white/60/30">
                                <td class="p-3 font-medium text-white"><?php echo htmlspecialchars($r['staff_name'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo $r['role'] === 'IT Support' ? 'IT Control' : htmlspecialchars($r['role']); ?></td>
                                <td class="p-3 text-slate-500"><?php echo date('M j, Y', strtotime($r['attendance_date'])); ?></td>
                                <td class="p-3 text-slate-500"><?php echo $startDisp !== '' ? htmlspecialchars($startDisp) : '—'; ?></td>
                                <td class="p-3 text-slate-500"><?php echo $oi['out_office'] !== '' ? htmlspecialchars($oi['out_office']) : '—'; ?></td>
                                <td class="p-3 text-slate-500"><?php echo $oi['in_office'] !== '' ? htmlspecialchars($oi['in_office']) : '—'; ?></td>
                                <td class="p-3 text-slate-500"><?php
                                    $end_ts = isset($r['end_ts']) ? trim((string)$r['end_ts']) : '';
                                    if ($end_ts !== '' && strtotime($end_ts) !== false) {
                                        echo date('g:i A', strtotime($end_ts));
                                    } else {
                                        echo '—';
                                    }
                                ?></td>
                                <td class="p-3">
                                    <?php
                                    $st = $r['status'];
                                    if ($st === 'Present') echo '<span class="px-2 py-1 rounded text-xs font-medium bg-green-500/20 text-green-400">Present</span>';
                                    elseif ($st === 'Absent') echo '<span class="px-2 py-1 rounded text-xs font-medium bg-red-500/20 text-red-400">Absent</span>';
                                    elseif ($st === 'On Leave') echo '<span class="px-2 py-1 rounded text-xs font-medium bg-amber-500/20 text-amber-400">On Leave</span>';
                                    else echo '<span class="text-slate-500">—</span>';
                                    ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($list)): ?>
                            <tr><td colspan="8" class="p-8 text-center text-slate-500">No attendance records for this date. Records appear when staff mark attendance or after the 9:30 AM cron run.</td></tr>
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


<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !in_array($role, ['IT Support', 'Super Admin'], true)) {
    header('Location: login.html');
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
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

// Fetch Frontdesk (Admin, Frontdesk) + Specialists (Specialist, Department Head) and left join attendance
$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$isHoliday = false;
$isSunday = date('w', strtotime($date_filter)) === '0';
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
        WHERE u.role IN ('Admin', 'Frontdesk', 'Specialist', 'Department Head')
        ORDER BY FIELD(u.role, 'Admin', 'Frontdesk', 'Department Head', 'Specialist'), staff_name";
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
    <title>Admin / Staff Attendance | IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $it_nav_active = 'attendance'; $it_on_dashboard = false; require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-[#f4f7fb] border-b border-white/50 px-6 py-4 flex-shrink-0 flex flex-wrap justify-between items-center gap-4">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]">Admin / Staff Attendance</h1>
                <p class="text-slate-500 text-sm mt-1">View attendance for Frontdesk (Admin) and Specialists for the selected date.</p>
            </div>
            <a href="it_attendance.php" class="bg-slate-600 hover:bg-slate-500 text-[#0a192f] px-5 py-2 rounded-lg font-medium transition">← Back to Attendance</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6 flex flex-wrap items-center gap-4">
                <label class="text-slate-500 text-sm font-medium">Date</label>
                <form method="get" id="itStaffDateForm" class="flex items-center gap-2">
                    <input type="date" name="date" id="itStaffDateInput" value="<?php echo htmlspecialchars($date_filter); ?>" class="px-4 py-2 bg-white/60 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                    <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-medium transition">View</button>
                </form>
                <a href="export_it_staff_attendance.php?date=<?php echo urlencode($date_filter); ?>" id="itStaffExportExcel" class="inline-flex items-center px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg font-medium transition shadow-sm">Export Excel</a>
                <a href="it_staff_attendance.php" class="text-slate-500 hover:text-white text-sm">Reset to today</a>
            </div>

            <div class="bg-[#f4f7fb] border border-white/50 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm border-collapse">
                        <thead class="bg-slate-900/80 text-slate-500 uppercase tracking-wider">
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
                            <?php foreach ($list as $r):
                                $st = $r['status'];
                                $stDisplay = ($isHoliday && $st === 'Absent') ? 'Holiday' : (($isSunday && $st === 'Absent') ? 'Sunday' : $st);
                                $uid = (int)$r['user_id'];
                            ?>
                            <tr class="hover:bg-white/60/30 transition it-staff-row" data-user-id="<?php echo $uid; ?>">
                                <td class="p-3 font-medium text-white"><?php echo htmlspecialchars($r['staff_name'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($r['role']); ?></td>
                                <td class="p-3 text-slate-500"><?php echo date('M j, Y', strtotime($r['attendance_date'])); ?></td>
                                <td class="p-3 text-slate-500 it-start-ts"><?php echo $r['start_ts'] ? date('g:i A', strtotime($r['start_ts'])) : '—'; ?></td>
                                <td class="p-3 text-slate-500 it-end-ts"><?php
                                    $end_ts = isset($r['end_ts']) ? trim((string)$r['end_ts']) : '';
                                    if ($end_ts !== '' && strtotime($end_ts) !== false) {
                                        echo ($stDisplay === 'Holiday' || $stDisplay === 'Sunday') ? '—' : date('g:i A', strtotime($end_ts));
                                    } else {
                                        echo '—';
                                    }
                                ?></td>
                                <td class="p-3">
                                    <select class="it-staff-status-select w-full max-w-[140px] px-3 py-2 bg-white/60 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none cursor-pointer" data-user-id="<?php echo $uid; ?>">
                                        <option value="Present" <?php echo $st === 'Present' ? 'selected' : ''; ?>>Present</option>
                                        <option value="Absent" <?php echo $st === 'Absent' ? 'selected' : ''; ?>><?php echo ($isHoliday && $st === 'Absent') ? 'Holiday' : (($isSunday && $st === 'Absent') ? 'Sunday' : 'Absent'); ?></option>
                                        <option value="On Leave" <?php echo $st === 'On Leave' ? 'selected' : ''; ?>>On Leave</option>
                                    </select>
                                    <span class="it-save-status ml-2 text-xs text-slate-500"></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($list)): ?>
                            <tr><td colspan="6" class="p-8 text-center text-slate-500">No staff in this role set for this date. Records appear when staff mark attendance or after the 9:30 AM cron run.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
(function() {
    var dateEl = document.getElementById('itStaffDateInput');
    var exportLink = document.getElementById('itStaffExportExcel');
    if (dateEl && exportLink) {
        function syncExportHref() {
            var d = (dateEl.value || '').trim();
            if (/^\d{4}-\d{2}-\d{2}$/.test(d)) {
                exportLink.href = 'export_it_staff_attendance.php?date=' + encodeURIComponent(d);
            }
        }
        dateEl.addEventListener('change', syncExportHref);
    }
    dateEl = dateEl || document.querySelector('form[method="get"] input[name="date"]');
    document.querySelectorAll('.it-staff-status-select').forEach(function(sel) {
        sel.addEventListener('change', function() {
            var userId = sel.getAttribute('data-user-id');
            var status = sel.value;
            var row = sel.closest('tr');
            var statusSpan = row ? row.querySelector('.it-save-status') : null;
            var startCell = row ? row.querySelector('.it-start-ts') : null;
            var endCell = row ? row.querySelector('.it-end-ts') : null;
            if (statusSpan) statusSpan.textContent = 'Saving…';
            var form = new FormData();
            form.append('user_id', userId);
            form.append('date', dateEl ? dateEl.value : '');
            form.append('status', status);
            fetch('save_it_staff_attendance.php', { method: 'POST', body: form, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (statusSpan) statusSpan.textContent = data.ok ? 'Saved' : (data.message || 'Error');
                    if (data.ok && startCell && endCell) {
                        if (status === 'Present') {
                            startCell.textContent = '9:00 AM';
                            endCell.textContent = '—';
                        } else if (status === 'Absent' || status === 'On Leave') {
                            startCell.textContent = '—';
                            endCell.textContent = '—';
                        }
                    }
                    if (statusSpan) setTimeout(function() { statusSpan.textContent = ''; }, 2000);
                })
                .catch(function() {
                    if (statusSpan) { statusSpan.textContent = 'Failed'; setTimeout(function() { statusSpan.textContent = ''; }, 2000); }
                });
        });
    });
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


<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Coach') {
    header("Location: login.html");
    exit;
}

$coach_email = $_SESSION['coach_email'] ?? '';
$login_type = $_SESSION['coach_login_type'] ?? 'coach';
$role_display_label = ($login_type === 'coordinator') ? 'College / Company' : 'Coach';
$reg_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
if ($reg_id <= 0 || $coach_email === '') {
    header("Location: coach_dashboard.php");
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { header("Location: coach_dashboard.php"); exit; }

$intern = null;
$stmt = $conn->prepare("SELECT id, full_name, batch_code, coord_email, college FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
$stmt->bind_param("i", $reg_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res && $res->num_rows > 0) $intern = $res->fetch_assoc();
$stmt->close();

if (!$intern || $login_type !== 'coordinator' || strtolower(trim($intern['coord_email'] ?? '')) !== $coach_email) {
    $conn->close();
    header("Location: coach_dashboard.php");
    exit;
}
$sess_col = trim((string)($_SESSION['coordinator_college'] ?? ''));
if ($sess_col !== '') {
    $intern_col = trim((string)($intern['college'] ?? ''));
    if (strcasecmp($intern_col, $sess_col) !== 0) {
        $conn->close();
        header("Location: coach_dashboard.php");
        exit;
    }
}

// Resolved attendance: intern_attendance (specialist override) else Present if intern marked start of day (intern_self_attendance)
$attendance_list = [];
$by_date = [];
$tbl = $conn->query("SHOW TABLES LIKE 'intern_attendance'");
if ($tbl && $tbl->num_rows > 0) {
    $st = $conn->prepare("SELECT attendance_date, status, marked_at FROM intern_attendance WHERE registration_id = ?");
    if ($st) {
        $st->bind_param("i", $reg_id);
        $st->execute();
        $rs = $st->get_result();
        while ($r = $rs->fetch_assoc()) {
            $by_date[$r['attendance_date']] = ['attendance_date' => $r['attendance_date'], 'status' => $r['status'], 'marked_at' => $r['marked_at']];
        }
        $st->close();
    }
}
$tbl_self = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'");
if ($tbl_self && $tbl_self->num_rows > 0) {
    $st_s = $conn->prepare("SELECT attendance_date, start_ts FROM intern_self_attendance WHERE registration_id = ?");
    if ($st_s) {
        $st_s->bind_param("i", $reg_id);
        $st_s->execute();
        $rs_s = $st_s->get_result();
        while ($r = $rs_s->fetch_assoc()) {
            $d = $r['attendance_date'];
            if (!isset($by_date[$d])) {
                $by_date[$d] = ['attendance_date' => $d, 'status' => 'present', 'marked_at' => $r['start_ts']];
            }
        }
        $st_s->close();
    }
}
krsort($by_date);
$attendance_list = array_values($by_date);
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
    <title>Attendance – <?php echo htmlspecialchars($intern['full_name']); ?> | Coach</title>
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
                <span class="text-cyan-500 text-2xl">🏫</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-cyan-400 font-bold"><?php echo htmlspecialchars($role_display_label); ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="coach_dashboard.php" class="block px-4 py-3 bg-cyan-600/20 border border-cyan-500/50 text-cyan-400 rounded-lg font-medium transition">🏠 Dashboard</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 border-b border-white/50 p-4 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div>
                <h1 class="text-xl font-bold">Attendance – <?php echo htmlspecialchars($intern['full_name']); ?></h1>
                <p class="text-slate-500 text-sm"><?php echo htmlspecialchars($intern['batch_code'] ?? ''); ?></p>
            </div>
            <a href="coach_dashboard.php" class="bg-white hover:bg-slate-50 text-[#0a192f] border border-slate-200 shadow-sm px-5 py-2 rounded-lg font-medium transition text-sm">← Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-white/50">
                    <h2 class="text-lg font-bold text-[#0a192f]">Attendance records</h2>
                </div>
                <div class="overflow-x-auto">
                    <?php if (empty($attendance_list)): ?>
                    <p class="p-8 text-center text-slate-500">No attendance records yet.</p>
                    <?php else: ?>
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                <th class="p-4 font-medium">Date</th>
                                <th class="p-4 font-medium">Status</th>
                                <th class="p-4 font-medium">Marked at</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/50 text-sm">
                            <?php foreach ($attendance_list as $a): ?>
                            <tr class="hover:bg-slate-50 transition">
                                <td class="p-4 font-medium text-[#0a192f]"><?php echo date('M j, Y', strtotime($a['attendance_date'])); ?></td>
                                <td class="p-4"><span class="px-3 py-1 rounded-lg text-xs font-medium <?php echo strtolower($a['status'] ?? '') === 'absent' ? 'bg-red-600/30 text-red-400' : 'bg-green-600/30 text-green-400'; ?>"><?php echo htmlspecialchars(ucfirst($a['status'] ?? 'present')); ?></span></td>
                                <td class="p-4 text-slate-500"><?php echo !empty($a['marked_at']) ? date('M j, Y g:i A', strtotime($a['marked_at'])) : '—'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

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



<?php
require_once __DIR__ . '/includes/session_init.php';

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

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

$cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr_cert || $cr_cert->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}

$has_self_attendance = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'")->num_rows > 0;
$has_batch_assessments = $conn->query("SHOW TABLES LIKE 'batch_assessments'")->num_rows > 0;

$total_attendance_days = 24; // Total working days required for certificate

$interns = [];
$sql = "SELECT r.id, r.full_name, r.email, r.phone, r.reg_date, r.batch_code, r.batch_number, r.college,
        COALESCE(r.certificate_issued, 0) AS certificate_issued,
        DATEDIFF(CURRENT_DATE(), r.reg_date) AS days_since_reg,
        e.total_marks AS pre_eval_marks, e.submitted_at AS pre_eval_submitted
        FROM registrations r
        LEFT JOIN intern_pre_evaluation e ON e.registration_id = r.id
        WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
        ORDER BY r.batch_number ASC, r.full_name";
$res = $conn->query($sql);
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $interns[] = $row;
    }
}

// Attendance (Days Present) from Intern's My Attendance page (intern_self_attendance: one row per day)
$attendance_counts = [];
if ($has_self_attendance && !empty($interns)) {
    $ids = array_map(function ($i) { return (int)$i['id']; }, $interns);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT registration_id, COUNT(DISTINCT attendance_date) AS cnt FROM intern_self_attendance WHERE registration_id IN ($placeholders) GROUP BY registration_id");
    if ($stmt) {
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $stmt->execute();
        $ar = $stmt->get_result();
        while ($r = $ar->fetch_assoc()) $attendance_counts[(int)$r['registration_id']] = (int)$r['cnt'];
        $stmt->close();
    }
}

$batch_status = [];
if ($has_batch_assessments) {
    $ba = $conn->query("SELECT batch_code, status FROM batch_assessments");
    if ($ba && $ba->num_rows > 0) {
        while ($b = $ba->fetch_assoc()) $batch_status[trim($b['batch_code'])] = $b['status'];
    }
}

require_once __DIR__ . '/includes/internship_holidays_helper.php';
// Resolve program start date for each intern (batch-link batches use batch_start_dates; else reg_date)
foreach ($interns as &$i) {
    $i['program_start_date'] = get_intern_program_start_date($conn, $i['batch_code'] ?? null, $i['reg_date'] ?? date('Y-m-d'));
}
unset($i);

// Mentor Management: specialists list and current assignments
$conn->query("CREATE TABLE IF NOT EXISTS intern_mentor_assignments (
    registration_id INT NOT NULL PRIMARY KEY,
    week_1_mentor_id INT NULL,
    week_2_mentor_id INT NULL,
    week_3_mentor_id INT NULL,
    week_4_mentor_id INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_week1 (week_1_mentor_id),
    KEY idx_week2 (week_2_mentor_id),
    KEY idx_week3 (week_3_mentor_id),
    KEY idx_week4 (week_4_mentor_id)
)");
$specialists = [];
$sr = $conn->query("
    SELECT u.id, COALESCE(NULLIF(TRIM(u.full_name),''), u.username) AS display_name
    FROM users u
    INNER JOIN user_permissions up ON up.user_id = u.id
    INNER JOIN permissions p ON p.id = up.permission_id AND p.name = 'mentor'
    WHERE u.role = 'Specialist'
    ORDER BY display_name
");
if ($sr && $sr->num_rows > 0) {
    while ($row = $sr->fetch_assoc()) {
        $specialists[] = ['id' => (int)$row['id'], 'display_name' => $row['display_name']];
    }
}
$mentor_assignments = [];
$mar = $conn->query("SELECT registration_id, week_1_mentor_id, week_2_mentor_id, week_3_mentor_id, week_4_mentor_id FROM intern_mentor_assignments");
if ($mar && $mar->num_rows > 0) {
    while ($row = $mar->fetch_assoc()) {
        $mentor_assignments[(int)$row['registration_id']] = $row;
    }
}

$coord_view = isset($_GET['view']) && $_GET['view'] === 'mentor' ? 'mentor' : 'interns';
$dashboard_url = ($role === 'Admin') ? 'admin_dashboard.php' : 'specialist_dashboard.php';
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
    <title>Internship Coordinator | CSS</title>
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
                <span class="text-amber-500 text-2xl">⚡</span> CSS
            </div>
            <p class="text-xs text-slate-500 mt-2">Internship Coordinator</p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="internship_coordinator.php" class="block px-4 py-3 rounded-lg transition <?php echo $coord_view === 'interns' ? 'bg-amber-600/20 border border-amber-500/50 text-amber-400 font-medium' : 'text-slate-500 hover:text-white hover:bg-gray-700'; ?>">🎓 Internship Coordinator</a>
            <a href="internship_coordinator.php?view=mentor" class="block px-4 py-3 rounded-lg transition <?php echo $coord_view === 'mentor' ? 'bg-amber-600/20 border border-amber-500/50 text-amber-400 font-medium' : 'text-slate-500 hover:text-white hover:bg-gray-700'; ?>">👥 Mentor Management</a>
            <a href="batch_link.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🔗 Batch Link</a>
            <a href="manage_holidays.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 Manage Holidays</a>
            <a href="manage_colleges.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏫 College</a>
            <a href="<?php echo htmlspecialchars($dashboard_url); ?>" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">← Back to Dashboard</a>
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
                <h1 class="text-2xl font-bold text-[#0a192f]">Internship Coordinator</h1>
                <p class="text-slate-500 text-sm mt-1">Manage interns, track progress, and issue completion certificates.</p>
            </div>
        </header>
        <div class="px-6 pt-4 flex gap-2 border-b border-white/50 bg-white/90/50">
            <a href="internship_coordinator.php" class="coord-tab px-5 py-3 rounded-t-lg font-medium transition <?php echo $coord_view === 'interns' ? 'bg-amber-600/20 border border-b-0 border-amber-500/50 text-amber-400' : 'text-slate-500 hover:text-white hover:bg-gray-700/50'; ?>">All Interns</a>
            <a href="internship_coordinator.php?view=mentor" class="coord-tab px-5 py-3 rounded-t-lg font-medium transition <?php echo $coord_view === 'mentor' ? 'bg-amber-600/20 border border-b-0 border-amber-500/50 text-amber-400' : 'text-slate-500 hover:text-white hover:bg-gray-700/50'; ?>">Mentor Management</a>
        </div>
        <div class="flex-1 overflow-auto p-6">
            <?php if ($coord_view === 'mentor'): ?>
            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-white/50">
                    <h2 class="text-lg font-bold text-white">Mentor Management</h2>
                    <p class="text-slate-500 text-sm mt-1">Assign a mentor (Specialist) for each 6-working-day block. Interns have 4 blocks (Days 1-6, 7-12, 13-18, 19-24). Use Auto-Rotate to fill 4 different specialists for an intern, then Save Schedule.</p>
                    <div class="mt-3">
                        <label class="sr-only" for="mentorSearch">Search interns</label>
                        <input type="text" id="mentorSearch" placeholder="Search by name, email, or phone..." class="bg-slate-50 border border-slate-200 text-white rounded-lg px-3 py-2 text-sm w-72 max-w-full focus:border-amber-500 outline-none placeholder-slate-400">
                    </div>
                </div>
                <div class="overflow-x-auto max-h-[calc(100vh-16rem)] overflow-y-auto">
                    <table class="w-full text-left text-sm border-collapse">
                        <thead class="bg-gray-900/80 text-slate-500 uppercase tracking-wider sticky top-0 z-10">
                            <tr>
                                <th class="p-3 font-medium">Sl.no</th>
                                <th class="p-3 font-medium">Intern Name &amp; Contact</th>
                                <th class="p-3 font-medium">Week 1 (Days 1-6)</th>
                                <th class="p-3 font-medium">Week 2 (Days 7-12)</th>
                                <th class="p-3 font-medium">Week 3 (Days 13-18)</th>
                                <th class="p-3 font-medium">Week 4 (Days 19-24)</th>
                                <th class="p-3 font-medium text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/50">
                            <?php
                            function mentor_options($specialists, $selected_id) {
                                $out = '<option value="">— Select —</option>';
                                foreach ($specialists as $s) {
                                    $id = (int)$s['id'];
                                    $sel = ($id > 0 && $id === (int)$selected_id) ? ' selected' : '';
                                    $out .= '<option value="' . $id . '"' . $sel . '>' . htmlspecialchars($s['display_name']) . '</option>';
                                }
                                return $out;
                            }
                            foreach ($interns as $idx => $i):
                                $rid = (int)$i['id'];
                                $ma = $mentor_assignments[$rid] ?? null;
                                $w1 = $ma ? (int)($ma['week_1_mentor_id'] ?? 0) : 0;
                                $w2 = $ma ? (int)($ma['week_2_mentor_id'] ?? 0) : 0;
                                $w3 = $ma ? (int)($ma['week_3_mentor_id'] ?? 0) : 0;
                                $w4 = $ma ? (int)($ma['week_4_mentor_id'] ?? 0) : 0;
                                $search_text = strtolower(($i['full_name'] ?? '') . ' ' . ($i['email'] ?? '') . ' ' . ($i['phone'] ?? ''));
                            ?>
                            <tr class="hover:bg-gray-700/30 mentor-intern-row" data-search="<?php echo htmlspecialchars($search_text, ENT_QUOTES); ?>" data-reg-id="<?php echo $rid; ?>">
                                <td class="p-3 text-slate-500 font-medium"><?php echo $idx + 1; ?></td>
                                <td class="p-3">
                                    <span class="font-medium text-white"><?php echo htmlspecialchars($i['full_name']); ?></span>
                                    <br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['email']); ?></span>
                                    <?php if (!empty($i['phone'])): ?><br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['phone']); ?></span><?php endif; ?>
                                </td>
                                <td class="p-3">
                                    <select class="mentor-select w-full max-w-[140px] bg-gray-700 border border-slate-200 text-white rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500" data-week="1"><?php echo mentor_options($specialists, $w1); ?></select>
                                </td>
                                <td class="p-3">
                                    <select class="mentor-select w-full max-w-[140px] bg-gray-700 border border-slate-200 text-white rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500" data-week="2"><?php echo mentor_options($specialists, $w2); ?></select>
                                </td>
                                <td class="p-3">
                                    <select class="mentor-select w-full max-w-[140px] bg-gray-700 border border-slate-200 text-white rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500" data-week="3"><?php echo mentor_options($specialists, $w3); ?></select>
                                </td>
                                <td class="p-3">
                                    <select class="mentor-select w-full max-w-[140px] bg-gray-700 border border-slate-200 text-white rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500" data-week="4"><?php echo mentor_options($specialists, $w4); ?></select>
                                </td>
                                <td class="p-3 text-right">
                                    <button type="button" class="auto-rotate-btn inline-block px-3 py-1.5 rounded-lg text-xs font-medium bg-gray-600 hover:bg-gray-500 text-white border border-gray-500 transition mr-2" data-reg-id="<?php echo $rid; ?>">Auto-Rotate</button>
                                    <button type="button" class="save-schedule-btn inline-block px-3 py-1.5 rounded-lg text-xs font-medium bg-amber-600 hover:bg-amber-500 text-gray-900 border border-amber-500 transition" data-reg-id="<?php echo $rid; ?>">Save Schedule</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($interns)): ?>
                            <tr><td colspan="7" class="p-8 text-center text-slate-500">No interns registered yet.</td></tr>
                            <?php endif; ?>
                            <tr id="mentorNoMatchRow" class="hidden"><td colspan="7" class="p-8 text-center text-slate-500">No matching interns.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <script>
            (function() {
                var specialists = <?php echo json_encode(array_column($specialists, 'id')); ?>;
                document.getElementById('mentorSearch').addEventListener('input', function() {
                    var q = (this.value || '').trim().toLowerCase();
                    var visible = 0;
                    document.querySelectorAll('.mentor-intern-row').forEach(function(tr) {
                        var show = q === '' || (tr.getAttribute('data-search') || '').indexOf(q) !== -1;
                        tr.style.display = show ? '' : 'none';
                        if (show) visible++;
                    });
                    document.getElementById('mentorNoMatchRow').classList.toggle('hidden', visible > 0 || q === '');
                });
                document.querySelectorAll('.auto-rotate-btn').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        var tr = this.closest('tr');
                        var selects = tr.querySelectorAll('.mentor-select');
                        var used = [];
                        var shuffled = specialists.slice().sort(function() { return Math.random() - 0.5; });
                        var idx = 0;
                        selects.forEach(function(sel) {
                            while (idx < shuffled.length && used.indexOf(shuffled[idx]) !== -1) idx++;
                            if (idx < shuffled.length) {
                                sel.value = shuffled[idx];
                                used.push(shuffled[idx]);
                                idx++;
                            }
                        });
                    });
                });
                document.querySelectorAll('.save-schedule-btn').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        var regId = this.getAttribute('data-reg-id');
                        var tr = this.closest('tr');
                        var w1 = tr.querySelector('.mentor-select[data-week="1"]').value;
                        var w2 = tr.querySelector('.mentor-select[data-week="2"]').value;
                        var w3 = tr.querySelector('.mentor-select[data-week="3"]').value;
                        var w4 = tr.querySelector('.mentor-select[data-week="4"]').value;
                        var fd = new FormData();
                        fd.append('registration_id', regId);
                        fd.append('week_1_mentor_id', w1);
                        fd.append('week_2_mentor_id', w2);
                        fd.append('week_3_mentor_id', w3);
                        fd.append('week_4_mentor_id', w4);
                        var el = this;
                        el.disabled = true;
                        el.textContent = 'Saving…';
                        fetch('save_mentor_assignments.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                el.disabled = false;
                                el.textContent = 'Save Schedule';
                                if (d.ok) alert('Schedule saved.');
                                else alert(d.message || 'Failed to save.');
                            })
                            .catch(function() {
                                el.disabled = false;
                                el.textContent = 'Save Schedule';
                                alert('Request failed.');
                            });
                    });
                });
            })();
            </script>
            <?php else: ?>
            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-white/50">
                    <h2 class="text-lg font-bold text-white">All Interns</h2>
                    <p class="text-slate-500 text-sm mt-1">Certificate can be issued after 24 working days (excluding Sundays). Coordinator-declared holidays are part of the 24 days. Certificate is sent by email.</p>
                    <div class="mt-3">
                        <label class="sr-only" for="coordInternSearch">Search interns</label>
                        <input type="text" id="coordInternSearch" placeholder="Search by name, email, or phone..." class="bg-slate-50 border border-slate-200 text-white rounded-lg px-3 py-2 text-sm w-72 max-w-full focus:border-amber-500 outline-none placeholder-slate-400">
                    </div>
                </div>
                <div class="overflow-x-auto max-h-[calc(100vh-16rem)] overflow-y-auto">
                    <table class="w-full text-left text-sm border-collapse">
                        <thead class="bg-gray-900/80 text-slate-500 uppercase tracking-wider sticky top-0 z-10">
                            <tr>
                                <th class="p-3 font-medium">Sl.no</th>
                                <th class="p-3 font-medium">Intern Name &amp; Contact</th>
                                <th class="p-3 font-medium">Registration Date</th>
                                <th class="p-3 font-medium">Attendance (Days Present)</th>
                                <th class="p-3 font-medium">Pre-Evaluation Score</th>
                                <th class="p-3 font-medium">Weekly Assessment Reports</th>
                                <th class="p-3 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/50">
                            <?php foreach ($interns as $idx => $i):
                                $sl = $idx + 1;
                                $rid = (int)$i['id'];
                                $progress = get_intern_progress_excluding_sundays_only($i['program_start_date']);
                                $total_days = $progress['total_days'];
                                $day_display = min($progress['days_elapsed'], $total_days);
                                $cert_done = !empty($i['certificate_issued']);
                                $can_issue = ($progress['days_elapsed'] >= $total_days && !$cert_done);
                                $present_days = (int)($attendance_counts[$rid] ?? 0);
                                $batch_code = trim($i['batch_code'] ?? '');
                                $weekly_status = $has_batch_assessments && $batch_code !== '' ? ($batch_status[$batch_code] ?? '—') : '—';
                                $pre_marks = isset($i['pre_eval_marks']) && $i['pre_eval_marks'] !== null ? (int)$i['pre_eval_marks'] . ' / 20' : '—';
                            ?>
                            <tr class="hover:bg-gray-700/30 coord-intern-row" data-search="<?php echo htmlspecialchars(strtolower(($i['full_name'] ?? '') . ' ' . ($i['email'] ?? '') . ' ' . ($i['phone'] ?? '')), ENT_QUOTES); ?>">
                                <td class="p-3 text-slate-500 font-medium"><?php echo $sl; ?></td>
                                <td class="p-3">
                                    <span class="font-medium text-white"><?php echo htmlspecialchars($i['full_name']); ?></span>
                                    <br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['email']); ?></span>
                                    <?php if (!empty($i['phone'])): ?><br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['phone']); ?></span><?php endif; ?>
                                </td>
                                <td class="p-3 text-[#0a192f]"><?php echo $i['reg_date'] ? date('M j, Y', strtotime($i['reg_date'])) : '—'; ?></td>
                                <td class="p-3 text-[#0a192f]"><?php echo $has_self_attendance ? $present_days . ' / ' . $total_attendance_days : '—'; ?></td>
                                <td class="p-3 text-[#0a192f]"><?php echo $pre_marks; ?></td>
                                <td class="p-3 text-[#0a192f]"><?php echo htmlspecialchars($weekly_status); ?></td>
                                <td class="p-3 text-right">
                                    <?php if ($cert_done): ?>
                                    <span class="inline-block px-3 py-1 rounded-full text-xs font-medium bg-green-900/50 text-green-400 border border-green-500/50">Certificate Sent</span>
                                    <?php elseif ($can_issue): ?>
                                    <button type="button" class="issue-cert-btn inline-block px-3 py-2 rounded-lg text-xs font-medium bg-amber-600 hover:bg-amber-500 text-gray-900 transition" data-reg-id="<?php echo $rid; ?>" data-name="<?php echo htmlspecialchars($i['full_name']); ?>">Issue Internship Certificate</button>
                                    <?php else: ?>
                                    <span class="inline-block px-3 py-1 rounded-full text-xs font-medium bg-gray-700 text-slate-500 border border-slate-200">In Progress (Day <?php echo $day_display; ?> of <?php echo $total_days; ?>)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($interns)): ?>
                            <tr id="coordNoInternsRow"><td colspan="7" class="p-8 text-center text-slate-500">No interns registered yet.</td></tr>
                            <?php endif; ?>
                            <?php if (!empty($interns)): ?>
                            <tr id="coordNoMatchRow" class="hidden"><td colspan="7" class="p-8 text-center text-slate-500">No matching interns.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>
    <script>
    (function() {
        var searchEl = document.getElementById('coordInternSearch');
        var rows = document.querySelectorAll('.coord-intern-row');
        var noMatchRow = document.getElementById('coordNoMatchRow');
        if (searchEl && rows.length > 0) {
            searchEl.addEventListener('input', function() {
                var q = (this.value || '').trim().toLowerCase();
                var visible = 0;
                rows.forEach(function(tr) {
                    var text = (tr.getAttribute('data-search') || '');
                    var show = q === '' || text.indexOf(q) !== -1;
                    tr.style.display = show ? '' : 'none';
                    if (show) visible++;
                });
                if (noMatchRow) noMatchRow.classList.toggle('hidden', visible > 0 || q === '');
            });
        }
        document.querySelectorAll('.issue-cert-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var regId = this.getAttribute('data-reg-id');
                var name = this.getAttribute('data-name');
                if (!regId || !confirm('Issue internship completion certificate to ' + name + '? An email will be sent to their registered email address.')) return;
                var el = this;
                el.disabled = true;
                el.textContent = 'Sending…';
                var fd = new FormData();
                fd.append('registration_id', regId);
                fetch('issue_certificate.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.ok) {
                            el.outerHTML = '<span class="inline-block px-3 py-1 rounded-full text-xs font-medium bg-green-900/50 text-green-400 border border-green-500/50">Certificate Sent</span>';
                        } else {
                            el.disabled = false;
                            el.textContent = 'Issue Internship Certificate';
                            alert(d.message || 'Failed to issue certificate.');
                        }
                    })
                    .catch(function() {
                        el.disabled = false;
                        el.textContent = 'Issue Internship Certificate';
                        alert('Request failed.');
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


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

$selected_date = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$total_attendance_days = 24;

$intern_list = [];
$sql = "SELECT id, full_name, batch_code, batch_number, photo_path FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' ORDER BY batch_number ASC, full_name";
$res = $conn->query($sql);
if ($res && $res->num_rows > 0) {
    while ($r = $res->fetch_assoc()) $intern_list[] = $r;
}

$status_today = [];
$tbl = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'");
if ($tbl && $tbl->num_rows > 0) {
    $stmt = $conn->prepare("SELECT registration_id, start_type FROM intern_self_attendance WHERE attendance_date = ?");
    $stmt->bind_param("s", $selected_date);
    $stmt->execute();
    $sr = $stmt->get_result();
    while ($row = $sr->fetch_assoc()) {
        $rid = (int)$row['registration_id'];
        $st = strtolower(trim($row['start_type'] ?? ''));
        $status_today[$rid] = ($st === 'leave') ? 'leave' : 'present';
    }
    $stmt->close();
}

$days_attended_by_reg = [];
if ($tbl && $tbl->num_rows > 0 && !empty($intern_list)) {
    $ids = array_map(function ($i) { return (int)$i['id']; }, $intern_list);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT registration_id, COUNT(DISTINCT attendance_date) AS cnt FROM intern_self_attendance WHERE registration_id IN ($placeholders) GROUP BY registration_id");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $dr = $stmt->get_result();
    while ($row = $dr->fetch_assoc()) $days_attended_by_reg[(int)$row['registration_id']] = (int)$row['cnt'];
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
    <title>Interns List &amp; Attendance | IT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: #e2e8f0; font-family: ui-sans-serif, system-ui, sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    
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


    <?php $it_nav_active = 'attendance'; $it_on_dashboard = false; require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-slate-800 border-b border-slate-700 p-6 flex flex-wrap justify-between items-center gap-4">
            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden flex-shrink-0 mr-2 text-gray-400 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            
            <div>
                <h1 class="text-2xl font-bold text-white">Interns List &amp; Attendance</h1>
                <p class="text-slate-400 text-sm mt-1">View and update intern attendance for the selected date. Changes are reflected on the intern dashboard and coordinator view.</p>
            </div>
            <a href="it_attendance.php" class="bg-slate-600 hover:bg-slate-500 text-white px-5 py-2 rounded-lg font-medium transition">← Back to Attendance</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6 flex flex-wrap items-center gap-4">
                <div class="flex items-center gap-2">
                    <label for="attendance-date" class="text-slate-400 text-sm font-medium">Date</label>
                    <input type="date" id="attendance-date" value="<?php echo htmlspecialchars($selected_date); ?>" class="bg-slate-700 border border-slate-600 text-white px-3 py-2 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none">
                </div>
                <div class="flex-1 min-w-[200px] max-w-md">
                    <label for="intern-search" class="sr-only">Search interns</label>
                    <input type="text" id="intern-search" placeholder="Search by name, batch, or batch code…" class="w-full px-4 py-2.5 bg-slate-700 border border-slate-600 rounded-lg text-white placeholder-slate-500 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
                </div>
            </div>

            <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-900/80 text-slate-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">#</th>
                                <th class="p-4 font-medium w-14">Photo</th>
                                <th class="p-4 font-medium">Intern Name</th>
                                <th class="p-4 font-medium">Batch</th>
                                <th class="p-4 font-medium">Status (for this day)</th>
                                <th class="p-4 font-medium">Days attended</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-700 text-sm">
                            <?php
                            foreach ($intern_list as $i => $intern):
                                $reg_id = (int)$intern['id'];
                                $current = $status_today[$reg_id] ?? 'absent';
                                $days = $days_attended_by_reg[$reg_id] ?? 0;
                                $batch_num = isset($intern['batch_number']) && $intern['batch_number'] !== null && $intern['batch_number'] !== '' ? (int)$intern['batch_number'] : null;
                                $batch_display = $batch_num !== null ? 'Batch ' . $batch_num : '—';
                                $batch_code = trim($intern['batch_code'] ?? '') !== '' ? $intern['batch_code'] : '—';
                                $search_text = strtolower(($intern['full_name'] ?? '') . ' ' . $batch_display . ' ' . $batch_code);
                                $photo = trim($intern['photo_path'] ?? '');
                                $initial = strtoupper(substr($intern['full_name'] ?? '?', 0, 1));
                            ?>
                            <tr class="it-intern-row hover:bg-slate-700/30 transition" data-reg-id="<?php echo $reg_id; ?>" data-search="<?php echo htmlspecialchars($search_text, ENT_QUOTES); ?>">
                                <td class="p-4 text-slate-400 font-medium"><?php echo $i + 1; ?></td>
                                <td class="p-4">
                                    <?php if ($photo): ?>
                                    <div class="w-10 h-10 rounded-full bg-slate-700 border border-slate-600 overflow-hidden flex-shrink-0 relative">
                                        <img src="<?php echo htmlspecialchars($photo, ENT_QUOTES); ?>" alt="" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                        <span class="absolute inset-0 rounded-full bg-slate-700 flex items-center justify-center text-sm font-bold text-slate-400" style="display:none"><?php echo htmlspecialchars($initial); ?></span>
                                    </div>
                                    <?php else: ?>
                                    <div class="w-10 h-10 rounded-full bg-slate-700 border border-slate-600 flex items-center justify-center text-sm font-bold text-slate-400"><?php echo htmlspecialchars($initial); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="p-4 font-medium text-white"><?php echo htmlspecialchars($intern['full_name']); ?></td>
                                <td class="p-4 text-slate-300"><?php echo htmlspecialchars($batch_display); ?> · <?php echo htmlspecialchars($batch_code); ?></td>
                                <td class="p-4">
                                    <select class="it-status-select w-full max-w-[140px] px-3 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none cursor-pointer" data-reg-id="<?php echo $reg_id; ?>">
                                        <option value="present" <?php echo $current === 'present' ? 'selected' : ''; ?>>Present</option>
                                        <option value="absent" <?php echo $current === 'absent' ? 'selected' : ''; ?>>Absent</option>
                                        <option value="leave" <?php echo $current === 'leave' ? 'selected' : ''; ?>>Leave</option>
                                    </select>
                                    <span class="it-save-status ml-2 text-xs text-slate-500"></span>
                                </td>
                                <td class="p-4">
                                    <span class="it-days-cell font-medium text-blue-300"><?php echo $days; ?> / <?php echo $total_attendance_days; ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (empty($intern_list)): ?>
                <div class="p-8 text-center text-slate-500">No interns found.</div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
(function() {
    var dateEl = document.getElementById('attendance-date');
    var searchEl = document.getElementById('intern-search');
    var rows = document.querySelectorAll('.it-intern-row');
    var selectedDate = dateEl ? dateEl.value : '';

    function applySearch() {
        var q = (searchEl && searchEl.value) ? searchEl.value.trim().toLowerCase() : '';
        rows.forEach(function(tr) {
            var text = (tr.getAttribute('data-search') || '');
            tr.style.display = (!q || text.indexOf(q) !== -1) ? '' : 'none';
        });
    }

    if (dateEl) {
        dateEl.addEventListener('change', function() {
            selectedDate = dateEl.value;
            if (selectedDate) {
                window.location = 'it_interns_attendance.php?date=' + encodeURIComponent(selectedDate);
            }
        });
    }
    if (searchEl) {
        searchEl.addEventListener('input', applySearch);
    }

    document.querySelectorAll('.it-status-select').forEach(function(sel) {
        sel.addEventListener('change', function() {
            var regId = sel.getAttribute('data-reg-id');
            var status = sel.value;
            var row = sel.closest('tr');
            var statusSpan = row ? row.querySelector('.it-save-status') : null;
            var daysCell = row ? row.querySelector('.it-days-cell') : null;
            if (statusSpan) statusSpan.textContent = 'Saving…';
            var form = new FormData();
            form.append('registration_id', regId);
            form.append('date', dateEl ? dateEl.value : '');
            form.append('status', status);
            fetch('save_it_intern_attendance.php', { method: 'POST', body: form, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (statusSpan) statusSpan.textContent = data.ok ? 'Saved' : (data.message || 'Error');
                    if (data.ok && data.days_attended !== undefined && daysCell) {
                        daysCell.textContent = data.days_attended + ' / ' + (data.total_days || 24);
                    }
                    if (statusSpan) {
                        setTimeout(function() { statusSpan.textContent = ''; }, 2000);
                    }
                })
                .catch(function() {
                    if (statusSpan) statusSpan.textContent = 'Failed';
                    setTimeout(function() { statusSpan.textContent = ''; }, 2000);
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


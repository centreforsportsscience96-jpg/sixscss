<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_batch_month_helper.php';
date_default_timezone_set('Asia/Kolkata');

rbac_require_it_console_access();

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->query("SET time_zone = '+05:30'");

$selected_date = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$total_attendance_days = 24;

// Month cohort filter (same pattern as specialist_interns.php)
$active_batch_default = getActiveBatchMonth();
$selected_batch = resolveInternCohortBatch(isset($_GET['batch']) ? (string)$_GET['batch'] : null, $active_batch_default);
$batch_month_options = fetchInternCohortMonthOptions($conn);
$batch_month_options[$selected_batch] = formatInternCohortMonthLabel($selected_batch);
uksort($batch_month_options, function ($a, $b) { return strcmp($b, $a); });

$intern_list = [];
$sql = "SELECT id, full_name, batch_code, batch_number, photo_path, reg_date FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND DATE_FORMAT(reg_date, '%Y-%m') = ? ORDER BY batch_number ASC, full_name";
$st_il = $conn->prepare($sql);
if ($st_il) {
    $st_il->bind_param('s', $selected_batch);
    $st_il->execute();
    $res = $st_il->get_result();
    if ($res && $res->num_rows > 0) {
        while ($r = $res->fetch_assoc()) $intern_list[] = $r;
    }
    $st_il->close();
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
    <title>Interns List &amp; Attendance | IT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $it_nav_active = 'attendance'; include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Internship Registry';
        $it_header_subtitle = 'Managed tracking for academic and clinical intern cohorts.';
        $it_header_extra = '<a href="it_dashboard.php" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div id="it-scroll-container" class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
                <div class="bg-white/80 backdrop-blur-xl border border-white/50 p-4 rounded-2xl shadow-sm flex items-center gap-3">
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-2">Cycle Date</label>
                    <input type="date" id="attendance-date" value="<?php echo htmlspecialchars($selected_date); ?>" class="flex-1 bg-transparent border-none text-sm font-bold text-[#0a192f] focus:ring-0 cursor-pointer">
                </div>
                <div class="bg-white/80 backdrop-blur-xl border border-white/50 p-4 rounded-2xl shadow-sm flex items-center gap-3">
                    <label for="month-filter" class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-2 whitespace-nowrap">Reg. Month</label>
                    <select id="month-filter" class="flex-1 bg-transparent border-none text-sm font-bold text-[#0a192f] focus:ring-0 cursor-pointer outline-none">
                        <?php foreach ($batch_month_options as $ym => $label): ?>
                            <option value="<?php echo htmlspecialchars($ym, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $ym === $selected_batch ? ' selected' : ''; ?>><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="bg-white/80 backdrop-blur-xl border border-white/50 p-4 rounded-2xl shadow-sm flex items-center gap-3">
                    <svg class="w-4 h-4 text-slate-400 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    <input type="text" id="intern-search" placeholder="Filter by Name, ID, or Cluster…" class="flex-1 bg-transparent border-none text-sm font-bold text-[#0a192f] placeholder:text-slate-300 focus:ring-0 outline-none">
                </div>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                <div class="p-8 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-black text-[#0a192f]">Current Enrollment</h2>
                        <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Registry Log • <?php echo count($intern_list); ?> Active Entities · <?php echo htmlspecialchars(formatInternCohortMonthLabel($selected_batch)); ?></p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left" id="interns-table">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                <th class="p-5 w-14 text-center">Sl.No</th>
                                <th class="p-5 whitespace-nowrap">Registration Date</th>
                                <th class="p-5">Intern Manifest</th>
                                <th class="p-5 text-center">Batch Mapping</th>
                                <th class="p-5 text-center">Daily Status</th>
                                <th class="p-5 text-center">Credit Meter</th>
                                <th class="p-5 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($intern_list)): ?>
                                <tr>
                                    <td colspan="7" class="p-20 text-center">
                                        <p class="text-sm font-bold text-slate-400">No intern data records found.</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($intern_list as $idx => $intern): 
                                    $rid = (int)$intern['id'];
                                    $today = $status_today[$rid] ?? 'absent';
                                    $attended = $days_attended_by_reg[$rid] ?? 0;
                                    $pct = $total_attendance_days > 0 ? round(($attended / $total_attendance_days) * 100) : 0;
                                    $reg_ts = !empty($intern['reg_date']) ? strtotime($intern['reg_date']) : false;
                                    $reg_display = $reg_ts ? date('M j, Y', $reg_ts) : '—';
                                ?>
                                <tr class="hover:bg-slate-50/50 transition-colors intern-row">
                                    <td class="p-5 text-center text-sm font-bold text-slate-500 tabular-nums"><?php echo $idx + 1; ?></td>
                                    <td class="p-5 text-sm font-semibold text-slate-700 whitespace-nowrap"><?php echo htmlspecialchars($reg_display); ?></td>
                                    <td class="p-5">
                                        <div class="flex items-center gap-3">
                                            <div class="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-bold text-xs overflow-hidden uppercase">
                                                <?php if (!empty($intern['photo_path'])): ?>
                                                    <img src="<?php echo htmlspecialchars($intern['photo_path']); ?>" alt="" class="w-full h-full object-cover">
                                                <?php else: ?>
                                                    <?php echo strtoupper(substr($intern['full_name'], 0, 1)); ?>
                                                <?php endif; ?>
                                            </div>
                                            <div class="flex flex-col">
                                                <span class="text-sm font-bold text-[#0a192f] uppercase tracking-tight intern-name"><?php echo htmlspecialchars($intern['full_name']); ?></span>
                                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars(trim($intern['batch_code'] ?? '') !== '' ? $intern['batch_code'] : 'GENERAL'); ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="p-5 text-center">
                                        <span class="text-[10px] font-black text-blue-600 bg-blue-50 border border-blue-100 px-3 py-1 rounded-lg uppercase tracking-widest intern-batch">
                                            CLUSTER #<?php echo (int)($intern['batch_number'] ?? 0); ?>
                                        </span>
                                    </td>
                                    <td class="p-5 text-center">
                                        <select
                                            class="it-daily-status w-full max-w-[11rem] mx-auto px-2 py-2 rounded-xl text-[10px] font-black uppercase tracking-widest border border-slate-200 bg-white text-[#0a192f] shadow-sm focus:ring-2 focus:ring-blue-500/30 focus:border-blue-400 outline-none cursor-pointer"
                                            data-rid="<?php echo $rid; ?>"
                                            title="Set attendance for <?php echo htmlspecialchars($selected_date); ?>"
                                            aria-label="Daily attendance for <?php echo htmlspecialchars($intern['full_name']); ?>">
                                            <option value="absent" <?php echo $today === 'absent' ? 'selected' : ''; ?>>Absent</option>
                                            <option value="present" <?php echo $today === 'present' ? 'selected' : ''; ?>>Present</option>
                                            <option value="leave" <?php echo $today === 'leave' ? 'selected' : ''; ?>>Leave</option>
                                        </select>
                                    </td>
                                    <td class="p-5 text-center">
                                        <div class="flex flex-col items-center gap-1.5">
                                            <div class="w-24 h-1 bg-slate-100 rounded-full overflow-hidden">
                                                <div class="h-full bg-blue-500 rounded-full" style="width: <?php echo min(100, $pct); ?>%"></div>
                                            </div>
                                            <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest italic"><?php echo $attended; ?> / <?php echo $total_attendance_days; ?> CREDITS</span>
                                        </div>
                                    </td>
                                    <td class="p-5 text-right">
                                        <a href="it_intern_view.php?id=<?php echo $rid; ?>" class="px-4 py-2 bg-white hover:bg-slate-50 text-slate-400 hover:text-blue-600 border border-slate-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Diagnostic View</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="text-center text-slate-400 text-[10px] font-black uppercase tracking-[0.3em] mt-12 mb-8 italic">End of Academic Internship Diagnostic Registry</p>
        </div>
    </main>

    <script>
    var IT_INTERN_ATTENDANCE_DATE = <?php echo json_encode($selected_date); ?>;
    document.addEventListener('DOMContentLoaded', function() {
        var scrollKey = 'it_interns_scroll_y';
        var scrollContainer = document.getElementById('it-scroll-container');
        var currentParams = new URLSearchParams(window.location.search || '');
        
        if (currentParams.get('restore_scroll') === '1') {
            var savedY = parseInt(sessionStorage.getItem(scrollKey) || '', 10);
            if (!isNaN(savedY) && savedY >= 0) {
                setTimeout(function() {
                    if (scrollContainer) scrollContainer.scrollTop = savedY;
                }, 100);
            }
            sessionStorage.removeItem(scrollKey);
            currentParams.delete('restore_scroll');
            var newUrl = window.location.pathname + (currentParams.toString() ? '?' + currentParams.toString() : '');
            if (window.history && window.history.replaceState) window.history.replaceState({}, '', newUrl);
        }

        var dateInp = document.getElementById('attendance-date');
        var searchInp = document.getElementById('intern-search');
        var rows = document.querySelectorAll('.intern-row');

        var monthSel = document.getElementById('month-filter');
        var currentBatch = <?php echo json_encode($selected_batch); ?>;
        function buildUrl(date, batch) {
            var params = [];
            if (date) params.push('date=' + encodeURIComponent(date));
            if (batch) params.push('batch=' + encodeURIComponent(batch));
            return 'it_interns_attendance.php' + (params.length ? '?' + params.join('&') : '');
        }
        if (dateInp) {
            dateInp.addEventListener('change', function() {
                var d = this.value;
                if (/^\d{4}-\d{2}-\d{2}$/.test(d)) {
                    window.location.href = buildUrl(d, monthSel ? monthSel.value : currentBatch);
                }
            });
        }
        if (monthSel) {
            monthSel.addEventListener('change', function() {
                window.location.href = buildUrl(dateInp ? dateInp.value : '', this.value);
            });
        }

        if (searchInp) {
            searchInp.addEventListener('input', function() {
                var q = this.value.toLowerCase().trim();
                rows.forEach(function(r) {
                    var name = r.querySelector('.intern-name').textContent.toLowerCase();
                    var batch = r.querySelector('.intern-batch').textContent.toLowerCase();
                    if (name.includes(q) || batch.includes(q)) {
                        r.style.display = '';
                    } else {
                        r.style.display = 'none';
                    }
                });
            });
        }

        document.querySelectorAll('.it-daily-status').forEach(function(sel) {
            sel.addEventListener('change', function() {
                var rid = this.getAttribute('data-rid');
                var status = this.value;
                var prev = this.getAttribute('data-prev') || '';
                var el = this;
                sel.disabled = true;
                var fd = new FormData();
                fd.append('registration_id', rid);
                fd.append('attendance_date', IT_INTERN_ATTENDANCE_DATE);
                fd.append('status', status);
                fetch('api_it_intern_daily_status.php', { method: 'POST', credentials: 'same-origin', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        sel.disabled = false;
                        if (data.ok) {
                            el.setAttribute('data-prev', status);
                            var y = scrollContainer ? scrollContainer.scrollTop : 0;
                            sessionStorage.setItem(scrollKey, String(y));
                            window.location.href = buildUrl(IT_INTERN_ATTENDANCE_DATE, monthSel ? monthSel.value : currentBatch) + '&restore_scroll=1';
                            return;
                        }
                        alert(data.error || 'Could not save attendance.');
                        if (prev) {
                            el.value = prev;
                        } else {
                            window.location.reload();
                        }
                    })
                    .catch(function() {
                        sel.disabled = false;
                        alert('Network error. Please try again.');
                        window.location.reload();
                    });
            });
            sel.setAttribute('data-prev', sel.value);
        });
    });
    </script>
</body>
</html>

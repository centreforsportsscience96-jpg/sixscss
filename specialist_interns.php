<?php
session_start();

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Specialist';
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

$intern_list = [];
$sql = "SELECT id, full_name, batch_code, batch_number, college, photo_path FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' ORDER BY batch_number ASC, full_name";
$interns = $conn->query($sql);
if ($interns && $interns->num_rows > 0) while ($r = $interns->fetch_assoc()) $intern_list[] = $r;

$attendance_table_exists = false;
$cr = $conn->query("SHOW TABLES LIKE 'intern_attendance'");
if ($cr && $cr->num_rows > 0) $attendance_table_exists = true;

$selected_date = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$attendance_by_reg = [];
if ($attendance_table_exists) {
    $stmt = $conn->prepare("SELECT registration_id, status FROM intern_attendance WHERE attendance_date = ?");
    $stmt->bind_param("s", $selected_date);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $attendance_by_reg[(int)$row['registration_id']] = $row['status'];
    $stmt->close();
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Interns – Attendance | Specialist</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> CSS Clinical
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-green-400 font-bold"><?php echo htmlspecialchars($active_role); ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1">
            <a href="specialist_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 My Workspace</a>
            <a href="specialist_attendance.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 My Attendance</a>
            <a href="scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 My Schedule</a>
            <a href="specialist_interns.php" class="block px-4 py-3 bg-green-600/20 border border-green-500/50 text-green-400 rounded-lg font-medium transition">👥 Interns</a>
            <a href="#" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 Patient Records</a>
            <a href="#" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🧪 Lab Data & Reports</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex flex-wrap justify-between items-center gap-4">
            <div>
                <h1 class="text-2xl font-bold">Interns – Attendance</h1>
                <p class="text-gray-400 text-sm mt-1">Mark daily attendance. By default each intern is <strong>Present</strong>; use the button to mark <strong>Absent</strong>.</p>
            </div>
            <a href="specialist_dashboard.php" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition">← Back</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if (!$attendance_table_exists): ?>
                <div class="mb-6 p-4 bg-amber-900/30 border border-amber-600/50 rounded-xl text-amber-200">
                    Attendance table not found. Run <code class="bg-gray-800 px-1 rounded">create_intern_attendance_table.sql</code> in your database.
                </div>
            <?php endif; ?>

            <section class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden mb-6">
                <div class="p-6 border-b border-gray-700 flex flex-wrap items-center justify-between gap-4">
                    <h2 class="text-lg font-bold">Attendance</h2>
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="flex items-center gap-2">
                            <label for="date" class="text-gray-400 text-sm">Date</label>
                            <input type="date" id="date" value="<?php echo htmlspecialchars($selected_date); ?>" class="bg-gray-700 border border-gray-600 text-white px-3 py-2 rounded-lg">
                        </div>
                        <div class="relative inline-block" id="exportExcelDropdown">
                            <button type="button" id="exportExcelBtn" class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-4 py-2 rounded-lg font-medium transition border border-green-500/50">
                                Export Excel <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div id="exportExcelMenu" class="hidden absolute right-0 mt-1 w-56 bg-gray-800 border border-gray-600 rounded-lg shadow-xl z-10 py-1">
                                <a href="#" id="exportTodayLink" class="block px-4 py-3 text-left text-sm text-gray-200 hover:bg-gray-700 hover:text-white transition">1. Export Today's Attendance</a>
                                <a href="#" id="exportOverallLink" class="block px-4 py-3 text-left text-sm text-gray-200 hover:bg-gray-700 hover:text-white transition">2. Export Overall Batch's Attendance</a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-900/50 text-gray-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">#</th>
                                <th class="p-4 font-medium w-14">Photo</th>
                                <th class="p-4 font-medium">Intern Name</th>
                                <th class="p-4 font-medium">Batch No.</th>
                                <th class="p-4 font-medium">Batch code</th>
                                <th class="p-4 font-medium text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700 text-sm">
                            <?php
                            if (empty($intern_list)) {
                                echo "<tr><td colspan='6' class='p-8 text-center text-gray-500'>No interns registered.</td></tr>";
                            } else {
                                foreach ($intern_list as $i => $intern) {
                                    $reg_id = (int)$intern['id'];
                                    $current = isset($attendance_by_reg[$reg_id]) ? $attendance_by_reg[$reg_id] : 'present';
                                    $is_present = (strtolower($current) === 'present');
                                    $batch_code = trim($intern['batch_code'] ?? '') !== '' ? $intern['batch_code'] : '—';
                                    $batch_num = isset($intern['batch_number']) && $intern['batch_number'] !== null && $intern['batch_number'] !== '' ? (int)$intern['batch_number'] : null;
                                    $batch_display = $batch_num !== null ? 'Batch ' . $batch_num : '—';
                                    $si_photo = trim($intern['photo_path'] ?? '');
                                    $si_initial = strtoupper(substr($intern['full_name'] ?? '?', 0, 1));
                                    $si_avatar = $si_photo
                                        ? "<div class='w-10 h-10 rounded-full bg-gray-700 border border-gray-600 overflow-hidden flex-shrink-0 relative'><img src='" . htmlspecialchars($si_photo, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-gray-700 flex items-center justify-center text-sm font-bold text-gray-400' style='display:none'>" . htmlspecialchars($si_initial) . "</span></div>"
                                        : "<div class='w-10 h-10 rounded-full bg-gray-700 border border-gray-600 flex items-center justify-center text-sm font-bold text-gray-400'>" . htmlspecialchars($si_initial) . "</div>";
                                    echo "<tr class='hover:bg-gray-700/50 transition' data-reg-id='" . $reg_id . "'>";
                                    echo "<td class='p-4 text-gray-400'>" . ($i + 1) . "</td>";
                                    echo "<td class='p-4'>" . $si_avatar . "</td>";
                                    echo "<td class='p-4 font-medium'><a href='specialist_intern_view.php?id=" . $reg_id . "' class='text-white hover:text-green-400 underline underline-offset-2 transition'>" . htmlspecialchars($intern['full_name']) . "</a></td>";
                                    echo "<td class='p-4 text-gray-300'>" . htmlspecialchars($batch_display) . "</td>";
                                    echo "<td class='p-4 text-gray-300'>" . htmlspecialchars($batch_code) . "</td>";
                                    echo "<td class='p-4 text-right'>";
                                    echo "<button type='button' class='attendance-btn cursor-pointer inline-block min-w-[100px] px-4 py-2 rounded-lg font-medium border transition " . ($is_present ? "bg-green-600/30 border-green-500/50 text-green-400 hover:bg-green-600/50" : "bg-red-600/30 border-red-500/50 text-red-400 hover:bg-red-600/50") . "' data-status='" . ($is_present ? 'present' : 'absent') . "' title='Click to toggle Present / Absent (save with Save Attendance)'>";
                                    echo $is_present ? 'Present' : 'Absent';
                                    echo "</button>";
                                    echo "</td></tr>";
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
                <?php if (!empty($intern_list)): ?>
                <div class="p-6 border-t border-gray-700 flex justify-end">
                    <button type="button" id="saveAttendanceBtn" class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-6 py-3 rounded-lg font-bold transition border border-green-500/50 shadow-lg">
                        Save Attendance
                    </button>
                </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <script>
document.addEventListener('DOMContentLoaded', function() {
    var dateEl = document.getElementById('date');
    function buildUrl() {
        var date = dateEl ? dateEl.value : '';
        return 'specialist_interns.php?date=' + encodeURIComponent(date);
    }
    if (dateEl) dateEl.addEventListener('change', function() { window.location = buildUrl(); });

    // Export Excel dropdown
    var exportBtn = document.getElementById('exportExcelBtn');
    var exportMenu = document.getElementById('exportExcelMenu');
    var exportTodayLink = document.getElementById('exportTodayLink');
    var exportOverallLink = document.getElementById('exportOverallLink');
    if (exportBtn && exportMenu) {
        exportBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            exportMenu.classList.toggle('hidden');
        });
        document.addEventListener('click', function() { exportMenu.classList.add('hidden'); });
        exportMenu.addEventListener('click', function(e) { e.stopPropagation(); });
    }
    if (exportTodayLink) {
        exportTodayLink.addEventListener('click', function(e) {
            e.preventDefault();
            var date = dateEl ? dateEl.value : '';
            if (!date) date = new Date().toISOString().slice(0, 10);
            window.location = 'export_intern_attendance.php?type=today&date=' + encodeURIComponent(date);
        });
    }
    if (exportOverallLink) {
        exportOverallLink.addEventListener('click', function(e) {
            e.preventDefault();
            window.location = 'export_intern_attendance.php?type=overall';
        });
    }

    function getAttendanceDate() { return dateEl ? dateEl.value : ''; }
    var baseClass = 'attendance-btn cursor-pointer inline-block min-w-[100px] px-4 py-2 rounded-lg font-medium border transition ';

    // Toggle Present/Absent locally only (no save until Save Attendance)
    document.querySelectorAll('.attendance-btn').forEach(function(btn) {
        btn.addEventListener('click', function(ev) {
            ev.preventDefault();
            var currentStatus = this.getAttribute('data-status');
            var nextStatus = (currentStatus === 'present') ? 'absent' : 'present';
            this.setAttribute('data-status', nextStatus);
            this.textContent = nextStatus === 'present' ? 'Present' : 'Absent';
            this.className = baseClass + (nextStatus === 'present' ? 'bg-green-600/30 border-green-500/50 text-green-400 hover:bg-green-600/50' : 'bg-red-600/30 border-red-500/50 text-red-400 hover:bg-red-600/50');
        });
    });

    // Save Attendance: send all rows for current date in one request
    var saveBtn = document.getElementById('saveAttendanceBtn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function() {
            var attendanceDate = getAttendanceDate();
            if (!attendanceDate) {
                alert('Please select a date.');
                return;
            }
            var rows = document.querySelectorAll('tbody tr[data-reg-id]');
            if (rows.length === 0) {
                alert('No interns to save.');
                return;
            }
            var attendance = [];
            rows.forEach(function(row) {
                var regId = row.getAttribute('data-reg-id');
                var btn = row.querySelector('.attendance-btn');
                var status = btn ? btn.getAttribute('data-status') : 'present';
                attendance.push({ registration_id: parseInt(regId, 10), status: status });
            });

            var form = new FormData();
            form.append('date', attendanceDate);
            form.append('batch', '1');
            form.append('attendance', JSON.stringify(attendance));

            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving…';
            fetch('save_intern_attendance.php', { method: 'POST', body: form })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save Attendance';
                    if (data.ok) {
                        alert('Attendance saved successfully.');
                    } else {
                        alert(data.message || 'Could not save attendance.');
                    }
                })
                .catch(function() {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save Attendance';
                    alert('Could not save attendance. Please try again.');
                });
        });
    }
});
    </script>
</body>
</html>

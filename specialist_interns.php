<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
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

$intern_list_batch1 = array_filter($intern_list, function ($i) { $n = isset($i['batch_number']) && $i['batch_number'] !== null && $i['batch_number'] !== '' ? (int)$i['batch_number'] : null; return $n === 1; });
$intern_list_batch2 = array_filter($intern_list, function ($i) { $n = isset($i['batch_number']) && $i['batch_number'] !== null && $i['batch_number'] !== '' ? (int)$i['batch_number'] : null; return $n === 2; });
$intern_list_batch1 = array_values($intern_list_batch1);
$intern_list_batch2 = array_values($intern_list_batch2);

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

// Pre-evaluation list (for Interns List section on this page)
$pre_eval_list = [];
$pre_sql = "SELECT r.id AS registration_id, r.full_name, r.batch_code, r.batch_number, r.college, r.photo_path, e.total_marks, e.submitted_at FROM registrations r LEFT JOIN intern_pre_evaluation e ON e.registration_id = r.id WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern' ORDER BY r.batch_number ASC, r.full_name";
$pre_res = $conn->query($pre_sql);
if ($pre_res && $pre_res->num_rows > 0) while ($row = $pre_res->fetch_assoc()) $pre_eval_list[] = $row;

// Batch assessment statuses for Pre-Evaluation Start/End control (Mentor)
$conn->query("CREATE TABLE IF NOT EXISTS batch_assessments (id INT AUTO_INCREMENT PRIMARY KEY, batch_code VARCHAR(50) NOT NULL, status ENUM('pending', 'active', 'completed') NOT NULL DEFAULT 'pending', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY unique_batch (batch_code))");
$batch_numbers_in_use = [];
foreach ($intern_list as $i) {
    $bn = isset($i['batch_number']) && $i['batch_number'] !== null && $i['batch_number'] !== '' ? (int)$i['batch_number'] : null;
    if ($bn !== null) $batch_numbers_in_use[$bn] = true;
}
if (empty($batch_numbers_in_use)) $batch_numbers_in_use = [1 => true, 2 => true];
$assessment_status = [];
foreach (array_keys($batch_numbers_in_use) as $bn) {
    $bc = (string)$bn;
    $conn->query("INSERT IGNORE INTO batch_assessments (batch_code, status) VALUES ('" . $conn->real_escape_string($bc) . "', 'pending')");
    $r = $conn->query("SELECT status FROM batch_assessments WHERE batch_code = '" . $conn->real_escape_string($bc) . "'");
    $assessment_status[$bn] = ($r && $row = $r->fetch_assoc()) ? $row['status'] : 'pending';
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
        @keyframes pulse-red { 0%, 100% { opacity: 1; box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.5); } 50% { opacity: 0.9; box-shadow: 0 0 0 8px rgba(239, 68, 68, 0); } }
        .assessment-btn-active { animation: pulse-red 1.5s ease-in-out infinite; }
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
            <a href="my_profile.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👤 My Profile</a>
            <a href="specialist_attendance.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 My Attendance</a>
            <a href="specialist_scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 My Schedule</a>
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
                <h1 class="text-2xl font-bold">Interns</h1>
                <p class="text-gray-400 text-sm mt-1">Interns list (pre-evaluation) and daily attendance.</p>
            </div>
            <a href="specialist_dashboard.php" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition">← Back</a>
        </header>

        <div class="px-6 pt-4 flex gap-2 border-b border-gray-700 bg-gray-800/50">
            <button type="button" id="tabBtnInternsList" class="tab-btn px-5 py-3 rounded-t-lg font-medium transition text-gray-400 hover:text-white hover:bg-gray-700/50" data-tab="interns-list">Interns List</button>
            <button type="button" id="tabBtnAttendance" class="tab-btn px-5 py-3 rounded-t-lg font-medium transition bg-green-600/20 border border-b-0 border-green-500/50 text-green-400" data-tab="attendance">Attendance</button>
        </div>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <!-- Pre-Evaluation Assessment Control (Mentor): Start/End per batch -->
            <section class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden mb-6">
                <div class="p-4 border-b border-gray-700">
                    <h2 class="text-lg font-bold">Pre-Evaluation Assessment Control</h2>
                    <p class="text-gray-400 text-sm mt-1">Start or end the pre-evaluation for each batch. Interns see the form only when status is <strong>Active</strong>.</p>
                </div>
                <div class="p-4 flex flex-wrap items-center gap-4">
                    <?php foreach (array_keys($assessment_status) as $bn): $st = $assessment_status[$bn]; ?>
                    <div class="flex items-center gap-3 bg-gray-700/50 rounded-xl px-4 py-3 border border-gray-600">
                        <span class="font-medium text-white">Batch <?php echo (int)$bn; ?></span>
                        <span class="assessment-status-text text-xs text-gray-400 uppercase"><?php echo htmlspecialchars($st); ?></span>
                        <button type="button" class="assessment-toggle-btn inline-flex items-center gap-2 px-4 py-2 rounded-lg font-medium transition text-sm <?php echo $st === 'active' ? 'border border-red-500/50 bg-red-600 hover:bg-red-500 text-white assessment-btn-active' : 'border border-green-500/50 bg-green-600 hover:bg-green-500 text-white'; ?>" data-batch-code="<?php echo (int)$bn; ?>" data-status="<?php echo htmlspecialchars($st); ?>">
                            <span class="btn-label"><?php echo $st === 'active' ? 'End Assessment' : 'Start Assessment'; ?></span>
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <div id="tab-interns-list" class="tab-panel hidden">
            <section class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 border-b border-gray-700">
                    <h2 class="text-lg font-bold">Interns List</h2>
                    <p class="text-gray-400 text-sm mt-1">Pre-evaluation marks and answers. Click <strong>View answers</strong> to see full submission.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-900/50 text-gray-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium w-16">Photo</th>
                                <th class="p-4 font-medium">Name</th>
                                <th class="p-4 font-medium">Batch</th>
                                <th class="p-4 font-medium">College</th>
                                <th class="p-4 font-medium">Marks</th>
                                <th class="p-4 font-medium">Submitted</th>
                                <th class="p-4 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700 text-sm">
                            <?php
                            foreach ($pre_eval_list as $row):
                                $has_submission = $row['submitted_at'] !== null;
                                $marks = $has_submission ? (int)$row['total_marks'] : '—';
                                $pe_photo = trim($row['photo_path'] ?? '');
                                $pe_photo_url = $pe_photo ? htmlspecialchars($pe_photo, ENT_QUOTES, 'UTF-8') : '';
                                $pe_initial = strtoupper(substr($row['full_name'] ?? '?', 0, 1));
                            ?>
                            <tr class="hover:bg-gray-700/50 transition">
                                <td class="p-4">
                                    <?php if ($pe_photo_url): ?>
                                    <span class="inline-flex w-10 h-10 rounded-full bg-gray-700 border border-gray-600 overflow-hidden flex-shrink-0">
                                        <img src="<?php echo $pe_photo_url; ?>" alt="" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                        <span class="w-full h-full rounded-full bg-gray-700 flex items-center justify-center text-sm font-bold text-gray-400" style="display:none"><?php echo htmlspecialchars($pe_initial); ?></span>
                                    </span>
                                    <?php else: ?>
                                    <span class="inline-flex w-10 h-10 rounded-full bg-gray-700 border border-gray-600 items-center justify-center text-sm font-bold text-gray-500"><?php echo htmlspecialchars($pe_initial); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-4 font-medium"><a href="specialist_intern_view.php?id=<?php echo (int)$row['registration_id']; ?>" class="text-white hover:text-green-400 underline underline-offset-2 transition"><?php echo htmlspecialchars($row['full_name']); ?></a></td>
                                <td class="p-4 text-yellow-400"><?php echo $row['batch_code'] ? htmlspecialchars($row['batch_code']) : '—'; ?></td>
                                <td class="p-4 text-gray-400"><?php echo htmlspecialchars($row['college'] ?? '—'); ?></td>
                                <td class="p-4 font-medium"><?php echo $has_submission ? $marks . ' / 20' : '<span class="text-gray-500">Not submitted</span>'; ?></td>
                                <td class="p-4 text-gray-400"><?php echo $has_submission ? date('M j, Y g:i A', strtotime($row['submitted_at'])) : '—'; ?></td>
                                <td class="p-4 text-right">
                                    <?php if ($has_submission): ?>
                                    <a href="specialist_intern_pre_evaluation_view.php?registration_id=<?php echo (int)$row['registration_id']; ?>" class="inline-block bg-blue-600 hover:bg-blue-500 text-white px-3 py-2 rounded border border-blue-600 text-xs transition">View answers</a>
                                    <?php else: ?>
                                    <span class="text-gray-500">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            </div>

            <div id="tab-attendance" class="tab-panel">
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

                <!-- Batch 1 / Batch 2 sub-tabs: separate attendance per batch -->
                <div class="border-b border-gray-700 bg-gray-800/30">
                    <p class="px-6 pt-3 text-xs text-gray-500 uppercase tracking-wider">Attendance by batch</p>
                    <div class="px-6 pt-1 flex gap-2">
                        <button type="button" id="batchTab1" class="batch-tab-btn px-5 py-3 rounded-t-lg font-medium transition bg-green-600/20 border border-b-0 border-green-500/50 text-green-400" data-batch="1">Batch 1</button>
                        <button type="button" id="batchTab2" class="batch-tab-btn px-5 py-3 rounded-t-lg font-medium transition text-gray-400 hover:text-white hover:bg-gray-700/50" data-batch="2">Batch 2</button>
                    </div>
                </div>

                <div id="batch-panel-1" class="batch-panel">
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
                                if (empty($intern_list_batch1)) {
                                    echo "<tr><td colspan='6' class='p-8 text-center text-gray-500'>No interns in Batch 1.</td></tr>";
                                } else {
                                    foreach ($intern_list_batch1 as $i => $intern) {
                                        $reg_id = (int)$intern['id'];
                                        $current = isset($attendance_by_reg[$reg_id]) ? $attendance_by_reg[$reg_id] : 'present';
                                        $is_present = (strtolower($current) === 'present');
                                        $batch_code = trim($intern['batch_code'] ?? '') !== '' ? $intern['batch_code'] : '—';
                                        $batch_display = 'Batch 1';
                                        $si_photo = trim($intern['photo_path'] ?? '');
                                        $si_initial = strtoupper(substr($intern['full_name'] ?? '?', 0, 1));
                                        $si_avatar = $si_photo
                                            ? "<div class='w-10 h-10 rounded-full bg-gray-700 border border-gray-600 overflow-hidden flex-shrink-0 relative'><img src='" . htmlspecialchars($si_photo, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-gray-700 flex items-center justify-center text-sm font-bold text-gray-400' style='display:none'>" . htmlspecialchars($si_initial) . "</span></div>"
                                            : "<div class='w-10 h-10 rounded-full bg-gray-700 border border-gray-600 flex items-center justify-center text-sm font-bold text-gray-400'>" . htmlspecialchars($si_initial) . "</div>";
                                        echo "<tr class='hover:bg-gray-700/50 transition' data-reg-id='" . $reg_id . "'>";
                                        echo "<td class='p-4 text-gray-400'>" . ($i + 1) . "</td>";
                                        echo "<td class='p-4'>" . $si_avatar . "</td>";
                                        echo "<td class='p-4 font-medium text-white'>" . htmlspecialchars($intern['full_name']) . "</td>";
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
                    <?php if (!empty($intern_list_batch1)): ?>
                    <div class="p-6 border-t border-gray-700 flex justify-end">
                        <button type="button" class="saveAttendanceBatchBtn inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-6 py-3 rounded-lg font-bold transition border border-green-500/50 shadow-lg" data-batch="1">
                            Save Attendance
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <div id="batch-panel-2" class="batch-panel hidden">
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
                                if (empty($intern_list_batch2)) {
                                    echo "<tr><td colspan='6' class='p-8 text-center text-gray-500'>No interns in Batch 2.</td></tr>";
                                } else {
                                    foreach ($intern_list_batch2 as $i => $intern) {
                                        $reg_id = (int)$intern['id'];
                                        $current = isset($attendance_by_reg[$reg_id]) ? $attendance_by_reg[$reg_id] : 'present';
                                        $is_present = (strtolower($current) === 'present');
                                        $batch_code = trim($intern['batch_code'] ?? '') !== '' ? $intern['batch_code'] : '—';
                                        $batch_display = 'Batch 2';
                                        $si_photo = trim($intern['photo_path'] ?? '');
                                        $si_initial = strtoupper(substr($intern['full_name'] ?? '?', 0, 1));
                                        $si_avatar = $si_photo
                                            ? "<div class='w-10 h-10 rounded-full bg-gray-700 border border-gray-600 overflow-hidden flex-shrink-0 relative'><img src='" . htmlspecialchars($si_photo, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-gray-700 flex items-center justify-center text-sm font-bold text-gray-400' style='display:none'>" . htmlspecialchars($si_initial) . "</span></div>"
                                            : "<div class='w-10 h-10 rounded-full bg-gray-700 border border-gray-600 flex items-center justify-center text-sm font-bold text-gray-400'>" . htmlspecialchars($si_initial) . "</div>";
                                        echo "<tr class='hover:bg-gray-700/50 transition' data-reg-id='" . $reg_id . "'>";
                                        echo "<td class='p-4 text-gray-400'>" . ($i + 1) . "</td>";
                                        echo "<td class='p-4'>" . $si_avatar . "</td>";
                                        echo "<td class='p-4 font-medium text-white'>" . htmlspecialchars($intern['full_name']) . "</td>";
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
                    <?php if (!empty($intern_list_batch2)): ?>
                    <div class="p-6 border-t border-gray-700 flex justify-end">
                        <button type="button" class="saveAttendanceBatchBtn inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-6 py-3 rounded-lg font-bold transition border border-green-500/50 shadow-lg" data-batch="2">
                            Save Attendance
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
            </section>
            </div>
        </div>
    </main>

    <script>
document.addEventListener('DOMContentLoaded', function() {
    var tabInternsList = document.getElementById('tab-interns-list');
    var tabAttendance = document.getElementById('tab-attendance');
    var btnInternsList = document.getElementById('tabBtnInternsList');
    var btnAttendance = document.getElementById('tabBtnAttendance');
    var activeTabClass = 'bg-green-600/20 border border-b-0 border-green-500/50 text-green-400';
    var inactiveTabClass = 'text-gray-400 hover:text-white hover:bg-gray-700/50';

    function showTab(tabName) {
        if (tabName === 'interns-list') {
            if (tabInternsList) tabInternsList.classList.remove('hidden');
            if (tabAttendance) tabAttendance.classList.add('hidden');
            if (btnInternsList) { btnInternsList.className = 'tab-btn px-5 py-3 rounded-t-lg font-medium transition ' + activeTabClass; }
            if (btnAttendance) { btnAttendance.className = 'tab-btn px-5 py-3 rounded-t-lg font-medium transition ' + inactiveTabClass; }
            window.location.hash = 'interns-list';
        } else {
            if (tabInternsList) tabInternsList.classList.add('hidden');
            if (tabAttendance) tabAttendance.classList.remove('hidden');
            if (btnInternsList) { btnInternsList.className = 'tab-btn px-5 py-3 rounded-t-lg font-medium transition ' + inactiveTabClass; }
            if (btnAttendance) { btnAttendance.className = 'tab-btn px-5 py-3 rounded-t-lg font-medium transition ' + activeTabClass; }
            window.location.hash = '';
        }
    }
    if (btnInternsList) btnInternsList.addEventListener('click', function() { showTab('interns-list'); });
    if (btnAttendance) btnAttendance.addEventListener('click', function() { showTab('attendance'); });
    var hash = (window.location.hash || '').replace('#', '');
    if (hash === 'interns-list' || hash === 'pre-evaluation') showTab('interns-list');
    else showTab('attendance');

    var batchTab1 = document.getElementById('batchTab1');
    var batchTab2 = document.getElementById('batchTab2');
    var batchPanel1 = document.getElementById('batch-panel-1');
    var batchPanel2 = document.getElementById('batch-panel-2');
    var batchTabBaseClass = 'batch-tab-btn px-5 py-3 rounded-t-lg font-medium transition ';
    var batchActiveClass = 'bg-green-600/20 border border-b-0 border-green-500/50 text-green-400';
    var batchInactiveClass = 'text-gray-400 hover:text-white hover:bg-gray-700/50';
    function showBatchTab(batchNum) {
        if (batchNum === 1) {
            if (batchPanel1) batchPanel1.classList.remove('hidden');
            if (batchPanel2) batchPanel2.classList.add('hidden');
            if (batchTab1) batchTab1.className = batchTabBaseClass + batchActiveClass;
            if (batchTab2) batchTab2.className = batchTabBaseClass + batchInactiveClass;
        } else {
            if (batchPanel1) batchPanel1.classList.add('hidden');
            if (batchPanel2) batchPanel2.classList.remove('hidden');
            if (batchTab1) batchTab1.className = batchTabBaseClass + batchInactiveClass;
            if (batchTab2) batchTab2.className = batchTabBaseClass + batchActiveClass;
        }
    }
    if (batchTab1) batchTab1.addEventListener('click', function() { showBatchTab(1); });
    if (batchTab2) batchTab2.addEventListener('click', function() { showBatchTab(2); });

    // Pre-Evaluation Assessment Control: Start/End via AJAX
    document.querySelectorAll('.assessment-toggle-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var batchCode = this.getAttribute('data-batch-code');
            if (!batchCode) return;
            var btnEl = this;
            var statusSpan = this.closest('div').querySelector('.assessment-status-text');
            btnEl.disabled = true;
            var formData = new FormData();
            formData.append('batch_code', batchCode);
            fetch('toggle_assessment.php', { method: 'POST', body: formData })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    btnEl.disabled = false;
                    if (data.ok && data.status) {
                        btnEl.setAttribute('data-status', data.status);
                        if (statusSpan) statusSpan.textContent = data.status.toUpperCase();
                        var label = btnEl.querySelector('.btn-label');
                        if (label) label.textContent = data.status === 'active' ? 'End Assessment' : 'Start Assessment';
                        btnEl.classList.remove('bg-green-600', 'hover:bg-green-500', 'border-green-500/50', 'bg-red-600', 'hover:bg-red-500', 'border-red-500/50', 'assessment-btn-active');
                        if (data.status === 'active') {
                            btnEl.classList.add('bg-red-600', 'hover:bg-red-500', 'border-red-500/50', 'assessment-btn-active');
                        } else {
                            btnEl.classList.add('bg-green-600', 'hover:bg-green-500', 'border-green-500/50');
                        }
                    }
                })
                .catch(function() { btnEl.disabled = false; });
        });
    });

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

    // Save Attendance: send only the visible batch's rows
    document.querySelectorAll('.saveAttendanceBatchBtn').forEach(function(saveBtn) {
        saveBtn.addEventListener('click', function() {
            var batchNum = this.getAttribute('data-batch') || '1';
            var panel = document.getElementById('batch-panel-' + batchNum);
            if (!panel) return;
            var attendanceDate = getAttendanceDate();
            if (!attendanceDate) {
                alert('Please select a date.');
                return;
            }
            var rows = panel.querySelectorAll('tbody tr[data-reg-id]');
            if (rows.length === 0) {
                alert('No interns to save for this batch.');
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
            form.append('batch', batchNum);
            form.append('attendance', JSON.stringify(attendance));

            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving…';
            var btnEl = saveBtn;
            fetch('save_intern_attendance.php', { method: 'POST', body: form })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    btnEl.disabled = false;
                    btnEl.textContent = 'Save Attendance';
                    if (data.ok) {
                        alert('Attendance saved successfully for Batch ' + batchNum + '.');
                    } else {
                        alert(data.message || 'Could not save attendance.');
                    }
                })
                .catch(function() {
                    btnEl.disabled = false;
                    btnEl.textContent = 'Save Attendance';
                    alert('Could not save attendance. Please try again.');
                });
        });
    });
});
    </script>
</body>
</html>

<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_batch_month_helper.php';

$role = $_SESSION['role'] ?? '';
$allowed_roles = ['Specialist', 'IT Support', 'Super Admin'];
if (!isset($_SESSION['is_logged_in']) || !in_array($role, $allowed_roles, true)) {
    header("Location: login.html");
    exit;
}

$active_role = $role;
$is_it_access = in_array($role, ['IT Support', 'Super Admin'], true);
$nav_active = 'interns';
$has_internship_coordinator_permission = false;
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }
$conn->set_charset('utf8mb4');
$specialist_user_id = (int)($_SESSION['user_id'] ?? 0);

if (!$is_it_access && $specialist_user_id > 0) {
    $has_user_permissions_table = false;
    $has_permissions_table = false;
    $tbl_user_permissions = $conn->query("SHOW TABLES LIKE 'user_permissions'");
    if ($tbl_user_permissions && $tbl_user_permissions->num_rows > 0) {
        $has_user_permissions_table = true;
    }
    $tbl_permissions = $conn->query("SHOW TABLES LIKE 'permissions'");
    if ($tbl_permissions && $tbl_permissions->num_rows > 0) {
        $has_permissions_table = true;
    }
    if ($has_user_permissions_table && $has_permissions_table) {
        $perm_res = $conn->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $specialist_user_id);
        if ($perm_res) {
            while ($perm_row = $perm_res->fetch_assoc()) {
                if (($perm_row['name'] ?? '') === 'internship_coordinator') {
                    $has_internship_coordinator_permission = true;
                    break;
                }
            }
        }
    }
}

require_once __DIR__ . '/includes/internship_holidays_helper.php';

$active_batch_default = getActiveBatchMonth();
$selected_batch = resolveInternCohortBatch(isset($_GET['batch']) ? (string) $_GET['batch'] : null, $active_batch_default);
/**
 * Past cohort: bypass mentor-management (show all interns in the selected month on Interns list + Attendance).
 * True if cohort is before the app's active batch month OR before the current calendar month (covers month-boundary weeks).
 */
$calendar_cohort_ym = date('Y-m');
$is_past_cohort_month = (strcmp($selected_batch, $active_batch_default) < 0)
    || (strcmp($selected_batch, $calendar_cohort_ym) < 0);
$batch_month_options = fetchInternCohortMonthOptions($conn);
$batch_month_options[$selected_batch] = formatInternCohortMonthLabel($selected_batch);
uksort($batch_month_options, function ($a, $b) {
    return strcmp($b, $a);
});

$cohort_sel_year = (int) date('Y');
$cohort_sel_month = (int) date('n');
if (preg_match('/^(\d{4})-(\d{2})$/', $selected_batch, $cohort_m)) {
    $cohort_sel_year = (int) $cohort_m[1];
    $cohort_sel_month = (int) $cohort_m[2];
}
$cohort_year_set = [];
foreach (array_keys($batch_month_options) as $cohort_ym_key) {
    if (preg_match('/^(\d{4})-\d{2}$/', $cohort_ym_key, $cy)) {
        $cohort_year_set[(int) $cy[1]] = true;
    }
}
$cohort_year_set[(int) date('Y')] = true;
$cohort_year_set[$cohort_sel_year] = true;
$cohort_years_sorted = array_keys($cohort_year_set);
sort($cohort_years_sorted, SORT_NUMERIC);
$cohort_month_labels = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June',
    7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
];

$selected_date = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$intern_list = [];
$sql = "SELECT id, full_name, batch_code, batch_number, college, photo_path, reg_date FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND DATE_FORMAT(reg_date, '%Y-%m') = ? ORDER BY batch_number ASC, full_name";
$st_il = $conn->prepare($sql);
if ($st_il) {
    $st_il->bind_param('s', $selected_batch);
    $st_il->execute();
    $interns = $st_il->get_result();
    if ($interns && $interns->num_rows > 0) {
        while ($r = $interns->fetch_assoc()) {
            $intern_list[] = $r;
        }
    }
    $st_il->close();
}

$filtered_list = [];
foreach ($intern_list as $i) {
    $reg_date = substr($i['reg_date'], 0, 10);
    $prog = get_intern_progress_excluding_sundays_only($reg_date);
    $end_date = $prog['period_end'];
    if ($selected_date >= $reg_date && $selected_date <= $end_date) {
        $filtered_list[] = $i;
    }
}
$intern_list = $filtered_list;

$cohort_total_count = count($intern_list);
$show_cohort_visibility_empty = shouldShowCohortVisibilityEmptyMessage($selected_batch, $cohort_total_count);

$mentor_assignments = [];
$t_mentor = $conn->query("SHOW TABLES LIKE 'intern_mentor_assignments'");
$has_mentor_table = $t_mentor && $t_mentor->num_rows > 0;
if ($has_mentor_table) {
    $mar = $conn->query("SELECT registration_id, week_1_mentor_id, week_2_mentor_id, week_3_mentor_id, week_4_mentor_id FROM intern_mentor_assignments");
    if ($mar && $mar->num_rows > 0) {
        while ($row = $mar->fetch_assoc()) {
            $mentor_assignments[(int)$row['registration_id']] = $row;
        }
    }
}

// Mentor Management: when enabled (default), specialists see only assigned interns; when disabled, all see all
$mentor_management_enabled = 1;
$conn->query("CREATE TABLE IF NOT EXISTS app_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) NOT NULL, setting_value TEXT, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uk_setting_key (setting_key))");
$ar = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'mentor_management_enabled' LIMIT 1");
if ($ar && $ar->num_rows > 0) {
    $mentor_management_enabled = (int)($ar->fetch_assoc()['setting_value'] ?? 1);
}

$current_phase_badge = [];
// Bypass weekly mentor filtering for the general intern list used in the Attendance tab
// to ensure the attendance of all active interns in the batch is displayed.

$intern_list_batch1 = array_filter($intern_list, function ($i) { $n = isset($i['batch_number']) && $i['batch_number'] !== null && $i['batch_number'] !== '' ? (int)$i['batch_number'] : null; return $n === 1; });
$intern_list_batch2 = array_filter($intern_list, function ($i) { $n = isset($i['batch_number']) && $i['batch_number'] !== null && $i['batch_number'] !== '' ? (int)$i['batch_number'] : null; return $n === 2; });
$intern_list_batch1 = array_values($intern_list_batch1);
$intern_list_batch2 = array_values($intern_list_batch2);

// Official attendance: intern_attendance (specialist overrides) else derived from intern_self_attendance (intern marked start of day = Present, else Absent)
$has_intern_attendance = false;
$cr = $conn->query("SHOW TABLES LIKE 'intern_attendance'");
if ($cr && $cr->num_rows > 0) $has_intern_attendance = true;
$has_self = false;
$cr_self = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'");
if ($cr_self && $cr_self->num_rows > 0) $has_self = true;
$attendance_table_exists = $has_intern_attendance; // UI message still uses this

// $selected_date is resolved at the top of the file
$attendance_by_reg = [];

// 1) Specialist overrides for this date (intern_attendance)
if ($has_intern_attendance) {
    $stmt = $conn->prepare("SELECT registration_id, status FROM intern_attendance WHERE attendance_date = ?");
    $stmt->bind_param("s", $selected_date);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $attendance_by_reg[(int)$row['registration_id']] = $row['status'];
    $stmt->close();
}

// 2) For any intern not in intern_attendance: Present only if they saved start of day (intern_self_attendance)
if ($has_self) {
    $stmt_self = $conn->prepare("SELECT registration_id FROM intern_self_attendance WHERE attendance_date = ?");
    $stmt_self->bind_param("s", $selected_date);
    $stmt_self->execute();
    $res_self = $stmt_self->get_result();
    while ($row = $res_self->fetch_assoc()) {
        $rid = (int)$row['registration_id'];
        if (!isset($attendance_by_reg[$rid])) {
            $attendance_by_reg[$rid] = 'present';
        }
    }
    $stmt_self->close();
}

// 3) All interns in $intern_list without an entry are Absent (did not mark start of day and no override)
// (We don't pre-fill absent here; we show absent when displaying if not set)

// Pre-evaluation list (for Interns List section); when Specialist, only interns assigned to them this week
$pre_eval_list = [];
$pre_sql = "SELECT r.id AS registration_id, r.full_name, r.batch_code, r.batch_number, r.college, r.photo_path, r.reg_date, e.total_marks, e.submitted_at FROM registrations r LEFT JOIN intern_pre_evaluation e ON e.registration_id = r.id WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern' AND DATE_FORMAT(r.reg_date, '%Y-%m') = ? ORDER BY r.batch_number ASC, r.full_name";
$st_pre = $conn->prepare($pre_sql);
if ($st_pre) {
    $st_pre->bind_param('s', $selected_batch);
    $st_pre->execute();
    $pre_res = $st_pre->get_result();
    if ($pre_res && $pre_res->num_rows > 0) {
        while ($row = $pre_res->fetch_assoc()) {
            if ($is_it_access) {
                $pre_eval_list[] = $row;
            } elseif ($has_mentor_table && $specialist_user_id > 0 && $mentor_management_enabled && !$is_past_cohort_month) {
                $rid = (int)$row['registration_id'];
                $ma = $mentor_assignments[$rid] ?? null;
                if (!$ma) {
                    continue;
                }
                $program_start = get_intern_program_start_date($conn, $row['batch_code'] ?? null, $row['reg_date'] ?? date('Y-m-d'));
                $batch_num = isset($row['batch_number']) && $row['batch_number'] !== null && $row['batch_number'] !== '' ? (int)$row['batch_number'] : null;
                $week_info = getCurrentInternWeek($conn, $program_start, $batch_num);
                $col = 'week_' . $week_info['week'] . '_mentor_id';
                $assigned_mentor_id = isset($ma[$col]) ? (int)$ma[$col] : 0;
                if ($assigned_mentor_id === $specialist_user_id) {
                    $pre_eval_list[] = $row;
                    if (!isset($current_phase_badge[$rid])) {
                        $current_phase_badge[$rid] = 'Week ' . $week_info['week'] . ' (Days ' . $week_info['day_start'] . '-' . $week_info['day_end'] . ')';
                    }
                }
            } else {
                $pre_eval_list[] = $row;
            }
        }
    }
    $st_pre->close();
}

// Assessment status per intern: Pre-eval (intern), Weekly (specialist) — which types done, Final (intern/specialist)
$assessment_pre = [];
$assessment_weekly_done = []; // registration_id => ['Sports Science', 'Sports Physio', ...]
$assessment_final = [];
$weekly_buttons = [
    'weekly_1' => 'Sports Science',
    'weekly_2' => 'Sports Physio',
    'weekly_3' => 'Clinical Physio',
    'weekly_4' => 'Strength & Cond.',
];
$weekly_type_labels = [
    'specialist_sports_science_weekly_eval' => 'Sports Science',
    'specialist_sports_physio_weekly_eval'  => 'Sports Physio',
    'specialist_clinical_physio_weekly_eval' => 'Clinical Physio',
    'specialist_snc_weekly_eval'             => 'Strength & Conditioning',
];
if (!empty($pre_eval_list)) {
    $reg_ids = array_values(array_unique(array_map(function ($r) { return (int)$r['registration_id']; }, $pre_eval_list)));
    foreach ($reg_ids as $rid) {
        $assessment_pre[$rid] = false;
        $assessment_weekly_done[$rid] = [];
        $assessment_final[$rid] = false;
    }
    foreach ($pre_eval_list as $r) {
        if (!empty($r['submitted_at'])) {
            $assessment_pre[(int)$r['registration_id']] = true;
        }
    }
    $placeholders = implode(',', array_fill(0, count($reg_ids), '?'));
    $tbl_final = $conn->query("SHOW TABLES LIKE 'specialist_intern_assessments'");
    if ($tbl_final && $tbl_final->num_rows > 0) {
        $st = $conn->prepare("SELECT registration_id FROM specialist_intern_assessments WHERE assessment_type = 'final' AND completed_at IS NOT NULL AND registration_id IN ($placeholders)");
        if ($st) {
            $st->bind_param(str_repeat('i', count($reg_ids)), ...$reg_ids);
            $st->execute();
            $res = $st->get_result();
            while ($res && $row = $res->fetch_assoc()) {
                $assessment_final[(int)$row['registration_id']] = true;
            }
            $st->close();
        }
    }
    foreach ($weekly_type_labels as $tname => $label) {
        $t_exists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tname) . "'");
        if (!$t_exists || $t_exists->num_rows === 0) continue;
        $st = $conn->prepare("SELECT registration_id FROM `" . str_replace('`', '``', $tname) . "` WHERE registration_id IN ($placeholders) GROUP BY registration_id");
        if (!$st) continue;
        $st->bind_param(str_repeat('i', count($reg_ids)), ...$reg_ids);
        $st->execute();
        $res = $st->get_result();
        while ($res && $row = $res->fetch_assoc()) {
            $rid = (int)$row['registration_id'];
            if (!in_array($label, $assessment_weekly_done[$rid], true)) {
                $assessment_weekly_done[$rid][] = $label;
            }
        }
        $st->close();
    }
}

$specialist_mentor_filtered_empty = (!$is_it_access && !empty($mentor_management_enabled) && $cohort_total_count > 0 && empty($pre_eval_list));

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
    <title>Interns – Attendance<?php echo $is_it_access ? ' | IT' : ' | Specialist'; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        @supports (padding-top: env(safe-area-inset-top)) {
            body { padding-top: env(safe-area-inset-top); padding-bottom: env(safe-area-inset-bottom); padding-left: env(safe-area-inset-left); padding-right: env(safe-area-inset-right); }
        }
        * { -webkit-tap-highlight-color: transparent; }
        @keyframes slide-up { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .animate-in { animation: slide-up 0.4s ease-out forwards; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Combined Sidebar -->
    <?php
    if ($is_it_access) {
        $it_nav_active = 'interns';
        $it_on_dashboard = false;
        require __DIR__ . '/includes/it_sidebar.php';
    } else {
        $nav_active = 'interns';
        $can_mentor = true;
        require __DIR__ . '/includes/specialist_sidebar.php';
    }
    ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <!-- Header -->
        <header class="h-[100px] min-h-[100px] specialist-header bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-10 relative px-6 flex justify-between items-center shrink-0" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" class="md:hidden mr-2 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Interns</h1>
                        <?php if (!$is_it_access && !empty($specialist_display_dept_name)): ?>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-50 text-blue-600 border border-blue-100">
                                🏢 <?php echo htmlspecialchars($specialist_display_dept_name); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Interns list &amp; daily attendance</p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <a href="<?php echo $is_it_access ? 'it_attendance.php' : 'specialist_dashboard.php'; ?>" class="bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-4 py-2 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all flex items-center gap-2"><?php echo $is_it_access ? '&#8592; Attendance' : '&#8592; Workspace'; ?></a>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <?php if (!$is_it_access): ?>
        <div class="px-6 pt-4 pb-0">
            <div class="inline-flex items-center gap-1 p-1 rounded-2xl bg-slate-100/80 border border-slate-200/70">
                <a href="specialist_dashboard.php?role=specialist"
                   class="role-tab inline-flex items-center px-5 py-2 rounded-xl text-sm font-semibold transition text-slate-500 hover:text-slate-800">
                    Specialist
                </a>
                <a href="specialist_interns.php?filter=interns-list#interns-list"
                   aria-current="page"
                   class="role-tab relative inline-flex items-center gap-2 px-5 py-2 rounded-xl text-sm font-semibold transition bg-white text-slate-900 shadow-sm">
                    Mentor
                </a>
                <a href="specialist_dashboard.php?role=counsellor"
                   class="role-tab inline-flex items-center px-5 py-2 rounded-xl text-sm font-semibold transition text-slate-500 hover:text-slate-800">
                    Counsellor
                </a>
            </div>
        </div>
        <?php endif; ?>

        <div class="px-6 pt-4 pb-0 flex flex-wrap gap-1 border-b border-white/50">
            <button type="button" id="tabBtnInternsList" class="tab-btn flex-1 sm:flex-none px-4 py-2.5 rounded-xl font-bold transition flex items-center justify-center gap-2 text-slate-500 hover:text-[#005af5] hover:bg-white" data-tab="interns-list">Interns List</button>
            <button type="button" id="tabBtnAttendance" class="tab-btn flex-1 sm:flex-none px-4 py-2.5 rounded-xl font-bold transition flex items-center justify-center gap-2 bg-[#005af5]/10 border border-[#005af5]/20 text-[#005af5] shadow-sm" data-tab="attendance">Attendance</button>
        </div>

        <div id="internsPageScrollContainer" class="flex-1 min-h-0 overflow-y-auto overflow-x-hidden p-6 md:p-8 custom-scrollbar">
            <div id="tab-interns-list" class="tab-panel hidden">
            <section class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 border-b border-white/50">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0 flex-1">
                            <h2 class="text-lg font-bold text-[#0a192f]">Interns List</h2>
                            <p class="text-slate-500 text-sm mt-1">Pre-evaluation marks. Use the weekly assessment buttons to open each assessment; green = completed, red = not completed.</p>
                            <div class="mt-4 flex flex-wrap items-end gap-3">
                                <input type="hidden" id="specInternListDateHidden" value="<?php echo htmlspecialchars($selected_date, ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="min-w-[140px]">
                                    <label for="cohortMonthInternsList" class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Month</label>
                                    <select id="cohortMonthInternsList" class="w-full bg-slate-50 border border-slate-200 text-slate-800 rounded-xl px-4 py-2.5 text-sm font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none">
                                        <?php for ($mi = 1; $mi <= 12; $mi++):
                                            $mv = str_pad((string) $mi, 2, '0', STR_PAD_LEFT);
                                        ?>
                                            <option value="<?php echo htmlspecialchars($mv, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $mi === $cohort_sel_month ? ' selected' : ''; ?>><?php echo htmlspecialchars($cohort_month_labels[$mi] ?? $mv, ENT_QUOTES, 'UTF-8'); ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="min-w-[100px]">
                                    <label for="cohortYearInternsList" class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Year</label>
                                    <select id="cohortYearInternsList" class="w-full bg-slate-50 border border-slate-200 text-slate-800 rounded-xl px-4 py-2.5 text-sm font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none">
                                        <?php foreach ($cohort_years_sorted as $yy): ?>
                                            <option value="<?php echo (int) $yy; ?>"<?php echo (int) $yy === $cohort_sel_year ? ' selected' : ''; ?>><?php echo (int) $yy; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <p class="text-[10px] text-slate-400 self-end pb-2 max-w-xs">Cohort is interns who registered in this calendar month.</p>
                            </div>
                        </div>
                        <div class="flex-shrink-0 w-full sm:w-72">
                            <label for="internsSearch" class="sr-only">Search interns</label>
                            <input type="text" id="internsSearch" placeholder="Search by name, batch, or college..." class="w-full bg-slate-50 border border-slate-200 text-slate-700 rounded-xl px-4 py-2.5 placeholder-slate-400 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none text-sm">
                        </div>
                    </div>
                </div>
                <div class="hidden md:block">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                    <th class="p-4 font-medium w-16">Photo</th>
                                    <th class="p-4 font-medium">Name</th>
                                    <th class="p-4 font-medium">Batch</th>
                                    <th class="p-4 font-medium">College</th>
                                    <th class="p-4 font-medium">Marks</th>
                                    <th class="p-4 font-medium text-right">Assessments</th>
                                </tr>
                            </thead>
                            <tbody id="interns-list-tbody" class="divide-y divide-white/50 text-sm">
                                <?php
                                foreach ($pre_eval_list as $row):
                                    $has_submission = $row['submitted_at'] !== null;
                                    $marks = $has_submission ? (int)$row['total_marks'] : '—';
                                    $pe_photo = trim($row['photo_path'] ?? '');
                                    $pe_photo_url = $pe_photo ? htmlspecialchars($pe_photo, ENT_QUOTES, 'UTF-8') : '';
                                    $pe_initial = strtoupper(substr($row['full_name'] ?? '?', 0, 1));
                                ?>
                                <tr class="hover:bg-blue-50/50 transition intern-row" data-name="<?php echo htmlspecialchars(strtolower($row['full_name'] ?? '')); ?>" data-batch="<?php echo htmlspecialchars(strtolower($row['batch_code'] ?? '')); ?>" data-college="<?php echo htmlspecialchars(strtolower($row['college'] ?? '')); ?>">
                                    <td class="p-4">
                                        <?php if ($pe_photo_url): ?>
                                        <span class="inline-flex w-10 h-10 rounded-full bg-slate-100 border border-slate-200 overflow-hidden flex-shrink-0">
                                            <img src="<?php echo $pe_photo_url; ?>" alt="" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                            <span class="w-full h-full rounded-full bg-slate-100 flex items-center justify-center text-sm font-bold text-slate-500" style="display:none"><?php echo htmlspecialchars($pe_initial); ?></span>
                                        </span>
                                        <?php else: ?>
                                        <span class="inline-flex w-10 h-10 rounded-full bg-slate-100 border border-slate-200 items-center justify-center text-sm font-bold text-slate-500"><?php echo htmlspecialchars($pe_initial); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 font-medium">
                                        <a href="specialist_intern_view.php?id=<?php echo (int)$row['registration_id']; ?>" class="intern-nav-link text-slate-800 hover:text-blue-600 font-semibold underline underline-offset-2 transition"><?php echo htmlspecialchars($row['full_name']); ?></a>
                                        <?php if (!$is_it_access && isset($current_phase_badge[$row['registration_id']])): ?>
                                        <span class="ml-2 inline-block px-2 py-0.5 rounded text-xs font-medium bg-blue-50 text-blue-600 border border-blue-100">Current Phase: <?php echo htmlspecialchars($current_phase_badge[$row['registration_id']]); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 text-amber-600 font-semibold text-sm"><?php echo $row['batch_code'] ? htmlspecialchars($row['batch_code']) : '—'; ?></td>
                                    <td class="p-4 text-slate-500 text-sm"><?php echo htmlspecialchars($row['college'] ?? '—'); ?></td>
                                    <td class="p-4 font-semibold text-sm text-slate-700"><?php echo $has_submission ? $marks . ' / 20' : '<span class="text-slate-400">Not submitted</span>'; ?></td>
                                    <td class="p-4 text-right">
                                        <?php
                                        $rid = (int)$row['registration_id'];
                                        $weekly_done = $assessment_weekly_done[$rid] ?? [];
                                        ?>
                                        <div class="flex flex-wrap gap-2 justify-end">
                                            <?php foreach ($weekly_buttons as $wtype => $wlabel):
                                                $done = in_array($wlabel, $weekly_done, true) || ($wlabel === 'Strength & Cond.' && in_array('Strength & Conditioning', $weekly_done, true));
                                                $btnClass = $done ? 'bg-green-600 hover:bg-green-500 border-green-600' : 'bg-red-600 hover:bg-red-500 border-red-600';
                                            ?>
                                            <a href="specialist_intern_assessments.php?registration_id=<?php echo $rid; ?>&type=<?php echo htmlspecialchars($wtype); ?>&back_to=<?php echo urlencode('specialist_interns.php?filter=interns-list&batch=' . urlencode($selected_batch) . '&date=' . urlencode($selected_date) . '&restore_scroll=1#interns-list'); ?>" class="intern-nav-link inline-block <?php echo $btnClass; ?> text-white px-3 py-1.5 rounded border text-xs font-medium transition" title="<?php echo $done ? 'Completed' : 'Not completed'; ?>"><?php echo htmlspecialchars($wlabel); ?></a>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($pre_eval_list)): ?>
                                <tr class="intern-empty-cohort">
                                    <td colspan="6" class="p-12 text-center text-slate-500 font-medium">No results found for current filters.</td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Mobile Card View -->
                <div class="md:hidden p-4 space-y-4" id="interns-mobile-cards">
                    <?php
                    foreach ($pre_eval_list as $row):
                        $has_submission = $row['submitted_at'] !== null;
                        $marks = $has_submission ? (int)$row['total_marks'] : '—';
                        $pe_photo = trim($row['photo_path'] ?? '');
                        $pe_photo_url = $pe_photo ? htmlspecialchars($pe_photo, ENT_QUOTES, 'UTF-8') : '';
                        $pe_initial = strtoupper(substr($row['full_name'] ?? '?', 0, 1));
                        $rid = (int)$row['registration_id'];
                        $weekly_done = $assessment_weekly_done[$rid] ?? [];
                    ?>
                    <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-4 intern-row" 
                         data-name="<?php echo htmlspecialchars(strtolower($row['full_name'] ?? '')); ?>" 
                         data-batch="<?php echo htmlspecialchars(strtolower($row['batch_code'] ?? '')); ?>" 
                         data-college="<?php echo htmlspecialchars(strtolower($row['college'] ?? '')); ?>">
                        <div class="flex items-center gap-4">
                            <?php if ($pe_photo_url): ?>
                            <span class="inline-flex w-12 h-12 rounded-full bg-white border border-slate-200 overflow-hidden flex-shrink-0">
                                <img src="<?php echo $pe_photo_url; ?>" alt="" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                <span class="w-full h-full rounded-full bg-slate-100 flex items-center justify-center text-sm font-bold text-slate-500" style="display:none"><?php echo htmlspecialchars($pe_initial); ?></span>
                            </span>
                            <?php else: ?>
                            <span class="inline-flex w-12 h-12 rounded-full bg-white border border-slate-200 items-center justify-center text-lg font-bold text-slate-500"><?php echo htmlspecialchars($pe_initial); ?></span>
                            <?php endif; ?>
                            <div class="min-w-0">
                                <a href="specialist_intern_view.php?id=<?php echo $rid; ?>" class="text-slate-800 font-bold hover:text-blue-600 truncate block"><?php echo htmlspecialchars($row['full_name']); ?></a>
                                <p class="text-amber-600 text-[0.65rem] font-black uppercase tracking-widest"><?php echo $row['batch_code'] ? htmlspecialchars($row['batch_code']) : '—'; ?></p>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-2 gap-3 text-xs">
                            <div class="bg-white p-2 rounded-xl border border-slate-100">
                                <p class="text-slate-400 font-bold uppercase text-[0.55rem] tracking-widest mb-1">College</p>
                                <p class="text-slate-700 font-semibold truncate"><?php echo htmlspecialchars($row['college'] ?? '—'); ?></p>
                            </div>
                            <div class="bg-white p-2 rounded-xl border border-slate-100">
                                <p class="text-slate-400 font-bold uppercase text-[0.55rem] tracking-widest mb-1">Marks</p>
                                <p class="text-slate-700 font-semibold"><?php echo $has_submission ? $marks . ' / 20' : '—'; ?></p>
                            </div>
                        </div>

                        <?php if (!$is_it_access && isset($current_phase_badge[$rid])): ?>
                        <div class="bg-blue-50/50 border border-blue-100 p-2 rounded-xl">
                            <p class="text-blue-600 font-bold text-[0.6rem] uppercase tracking-widest mb-0.5">Current Phase</p>
                            <p class="text-blue-800 text-xs font-semibold"><?php echo htmlspecialchars($current_phase_badge[$rid]); ?></p>
                        </div>
                        <?php endif; ?>

                        <div class="space-y-2">
                            <p class="text-slate-400 font-bold uppercase text-[0.55rem] tracking-widest px-1">Weekly Assessments</p>
                            <div class="grid grid-cols-2 gap-2">
                                <?php foreach ($weekly_buttons as $wtype => $wlabel):
                                    $done = in_array($wlabel, $weekly_done, true) || ($wlabel === 'Strength & Cond.' && in_array('Strength & Conditioning', $weekly_done, true));
                                    $btnClass = $done ? 'bg-green-600 border-green-600' : 'bg-red-600 border-red-600';
                                ?>
                                <a href="specialist_intern_assessments.php?registration_id=<?php echo $rid; ?>&type=<?php echo htmlspecialchars($wtype); ?>&back_to=<?php echo urlencode('specialist_interns.php?filter=interns-list&batch=' . urlencode($selected_batch) . '&date=' . urlencode($selected_date) . '&restore_scroll=1#interns-list'); ?>" 
                                   class="text-white text-[0.65rem] font-bold py-2 px-3 rounded-lg text-center transition <?php echo $btnClass; ?>">
                                    <?php echo htmlspecialchars($wlabel); ?>
                                </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    
                    <?php if (empty($pre_eval_list)): ?>
                        <div class="p-8 text-center text-slate-500 font-medium">
                            No result found.
                        </div>
                    <?php endif; ?>
                    
                    <div id="interns-no-results-mobile" class="hidden p-8 text-center text-slate-500 font-medium">
                        No interns match your search.
                    </div>
                </div>
            </section>
            </div>

            <div id="tab-attendance" class="tab-panel">
            <?php if (!$attendance_table_exists): ?>
                <div class="mb-6 p-4 bg-amber-900/30 border border-amber-600/50 rounded-xl text-amber-200">
                    The official attendance table will be created automatically when you save attendance. Status below is from interns who marked start of day; you can change any status and save.
                </div>
            <?php endif; ?>

            <section class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-lg overflow-hidden mb-6">
                <div class="p-6 border-b border-white/50 flex flex-wrap items-center justify-between gap-4">
                    <h2 class="text-lg font-bold text-[#0a192f]">Attendance</h2>
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="flex flex-wrap items-end gap-2">
                            <div class="flex flex-col gap-1">
                                <label for="cohortMonthAttendance" class="text-slate-500 text-sm">Month</label>
                                <select id="cohortMonthAttendance" class="bg-slate-50 border border-slate-200 text-slate-700 px-3 py-2 rounded-xl text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 min-w-[140px]">
                                    <?php for ($mi = 1; $mi <= 12; $mi++):
                                        $mv = str_pad((string) $mi, 2, '0', STR_PAD_LEFT);
                                    ?>
                                        <option value="<?php echo htmlspecialchars($mv, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $mi === $cohort_sel_month ? ' selected' : ''; ?>><?php echo htmlspecialchars($cohort_month_labels[$mi] ?? $mv, ENT_QUOTES, 'UTF-8'); ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="flex flex-col gap-1">
                                <label for="cohortYearAttendance" class="text-slate-500 text-sm">Year</label>
                                <select id="cohortYearAttendance" class="bg-slate-50 border border-slate-200 text-slate-700 px-3 py-2 rounded-xl text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 min-w-[88px]">
                                    <?php foreach ($cohort_years_sorted as $yy): ?>
                                        <option value="<?php echo (int) $yy; ?>"<?php echo (int) $yy === $cohort_sel_year ? ' selected' : ''; ?>><?php echo (int) $yy; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="date" class="text-slate-500 text-sm">Date</label>
                            <input type="date" id="date" value="<?php echo htmlspecialchars($selected_date); ?>" class="bg-slate-50 border border-slate-200 text-slate-700 px-3 py-2 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500/20">
                        </div>
                        <div class="relative inline-block" id="exportExcelDropdown">
                            <button type="button" id="exportExcelBtn" class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-4 py-2 rounded-lg font-medium transition border border-green-500/50">
                                Export Excel <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div id="exportExcelMenu" class="hidden absolute right-0 mt-1 w-56 bg-white backdrop-blur-2xl border border-slate-100 rounded-xl shadow-xl z-10 py-1">
                                <a href="#" id="exportTodayLink" class="block px-4 py-3 text-left text-sm text-slate-600 hover:bg-blue-50 hover:text-blue-600 transition">1. Export Today's Attendance</a>
                                <a href="#" id="exportOverallLink" class="block px-4 py-3 text-left text-sm text-slate-600 hover:bg-blue-50 hover:text-blue-600 transition">2. Export Overall Batch's Attendance</a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Batch 1 / Batch 2 sub-tabs: separate attendance per batch -->
                <div class="border-b border-white/50 bg-white/90/30">
                    <p class="px-6 pt-3 text-xs text-slate-500 uppercase tracking-wider">Attendance by batch</p>
                    <div class="px-6 pt-1 flex gap-2">
                        <button type="button" id="batchTab1" class="batch-tab-btn px-5 py-3 rounded-t-lg font-bold text-sm transition bg-blue-50 border border-b-0 border-blue-100 text-blue-600" data-batch="1">Batch 1</button>
                        <button type="button" id="batchTab2" class="batch-tab-btn px-5 py-3 rounded-t-lg font-bold text-sm transition text-slate-500 hover:text-blue-600 hover:bg-blue-50" data-batch="2">Batch 2</button>
                    </div>
                </div>

                <div id="batch-panel-1" class="batch-panel">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                    <th class="p-4 font-medium">#</th>
                                    <th class="p-4 font-medium w-14">Photo</th>
                                    <th class="p-4 font-medium">Intern Name</th>
                                    <th class="p-4 font-medium">Batch No.</th>
                                    <th class="p-4 font-medium">Batch code</th>
                                    <th class="p-4 font-medium text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50 text-sm">
                                <?php
                                if (empty($intern_list_batch1)) {
                                    echo "<tr><td colspan='6' class='p-8 text-center text-slate-500'>No interns in Batch 1.</td></tr>";
                                } else {
                                    foreach ($intern_list_batch1 as $i => $intern) {
                                        $reg_id = (int)$intern['id'];
                                        $current = isset($attendance_by_reg[$reg_id]) ? $attendance_by_reg[$reg_id] : 'absent';
                                        $is_present = (strtolower($current) === 'present');
                                        $batch_code = trim($intern['batch_code'] ?? '') !== '' ? $intern['batch_code'] : '—';
                                        $batch_display = 'Batch 1';
                                        $si_photo = trim($intern['photo_path'] ?? '');
                                        $si_initial = strtoupper(substr($intern['full_name'] ?? '?', 0, 1));
                                        $si_avatar = $si_photo
                                            ? "<div class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 overflow-hidden flex-shrink-0 relative'><img src='" . htmlspecialchars($si_photo, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-slate-100 flex items-center justify-center text-sm font-bold text-slate-500' style='display:none'>" . htmlspecialchars($si_initial) . "</span></div>"
                                            : "<div class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-sm font-bold text-slate-500'>" . htmlspecialchars($si_initial) . "</div>";
                                        echo "<tr class='hover:bg-blue-50/50 transition' data-reg-id='" . $reg_id . "'>";
                                        echo "<td class='p-4 text-slate-400 text-sm'>" . ($i + 1) . "</td>";
                                        echo "<td class='p-4'>" . $si_avatar . "</td>";
                                        echo "<td class='p-4 font-semibold text-slate-800 text-sm'>" . htmlspecialchars($intern['full_name']) . "</td>";
                                        echo "<td class='p-4 text-slate-500 text-sm'>" . htmlspecialchars($batch_display) . "</td>";
                                        echo "<td class='p-4 text-slate-500 text-sm'>" . htmlspecialchars($batch_code) . "</td>";
                                        echo "<td class='p-4 text-right'>";
                                        echo "<button type='button' class='attendance-btn cursor-pointer inline-block min-w-[100px] px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-wide border transition " . ($is_present ? "bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100" : "bg-red-50 border-red-200 text-red-600 hover:bg-red-100") . "' data-status='" . ($is_present ? 'present' : 'absent') . "' title='Click to toggle Present / Absent (save with Save Attendance)'>";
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
                    <div class="p-6 border-t border-white/50 flex justify-end">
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
                                <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                    <th class="p-4 font-medium">#</th>
                                    <th class="p-4 font-medium w-14">Photo</th>
                                    <th class="p-4 font-medium">Intern Name</th>
                                    <th class="p-4 font-medium">Batch No.</th>
                                    <th class="p-4 font-medium">Batch code</th>
                                    <th class="p-4 font-medium text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50 text-sm">
                                <?php
                                if (empty($intern_list_batch2)) {
                                    echo "<tr><td colspan='6' class='p-8 text-center text-slate-500'>No interns in Batch 2.</td></tr>";
                                } else {
                                    foreach ($intern_list_batch2 as $i => $intern) {
                                        $reg_id = (int)$intern['id'];
                                        $current = isset($attendance_by_reg[$reg_id]) ? $attendance_by_reg[$reg_id] : 'absent';
                                        $is_present = (strtolower($current) === 'present');
                                        $batch_code = trim($intern['batch_code'] ?? '') !== '' ? $intern['batch_code'] : '—';
                                        $batch_display = 'Batch 2';
                                        $si_photo = trim($intern['photo_path'] ?? '');
                                        $si_initial = strtoupper(substr($intern['full_name'] ?? '?', 0, 1));
                                        $si_avatar = $si_photo
                                            ? "<div class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 overflow-hidden flex-shrink-0 relative'><img src='" . htmlspecialchars($si_photo, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-slate-100 flex items-center justify-center text-sm font-bold text-slate-500' style='display:none'>" . htmlspecialchars($si_initial) . "</span></div>"
                                            : "<div class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-sm font-bold text-slate-500'>" . htmlspecialchars($si_initial) . "</div>";
                                        echo "<tr class='hover:bg-blue-50/50 transition' data-reg-id='" . $reg_id . "'>";
                                        echo "<td class='p-4 text-slate-400 text-sm'>" . ($i + 1) . "</td>";
                                        echo "<td class='p-4'>" . $si_avatar . "</td>";
                                        echo "<td class='p-4 font-semibold text-slate-800 text-sm'>" . htmlspecialchars($intern['full_name']) . "</td>";
                                        echo "<td class='p-4 text-slate-500 text-sm'>" . htmlspecialchars($batch_display) . "</td>";
                                        echo "<td class='p-4 text-slate-500 text-sm'>" . htmlspecialchars($batch_code) . "</td>";
                                        echo "<td class='p-4 text-right'>";
                                        echo "<button type='button' class='attendance-btn cursor-pointer inline-block min-w-[100px] px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-wide border transition " . ($is_present ? "bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100" : "bg-red-50 border-red-200 text-red-600 hover:bg-red-100") . "' data-status='" . ($is_present ? 'present' : 'absent') . "' title='Click to toggle Present / Absent (save with Save Attendance)'>";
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
                    <div class="p-6 border-t border-white/50 flex justify-end">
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
    var scrollKey = 'interns_list_scroll_y';
    var scrollContainer = document.getElementById('internsPageScrollContainer');
    var currentParams = new URLSearchParams(window.location.search || '');
    if (currentParams.get('restore_scroll') === '1') {
        var savedY = parseInt(sessionStorage.getItem(scrollKey) || '', 10);
        if (!isNaN(savedY) && savedY >= 0) {
            // Restore after layout/tab render so the scroll position is applied reliably.
            setTimeout(function() {
                if (scrollContainer) {
                    scrollContainer.scrollTop = savedY;
                } else {
                    window.scrollTo(0, savedY);
                }
            }, 120);
        }
        sessionStorage.removeItem(scrollKey);
        currentParams.delete('restore_scroll');
        var newQuery = currentParams.toString();
        var newUrl = window.location.pathname + (newQuery ? ('?' + newQuery) : '') + (window.location.hash || '');
        if (window.history && window.history.replaceState) {
            window.history.replaceState({}, '', newUrl);
        }
    }
    document.querySelectorAll('a.intern-nav-link').forEach(function(link) {
        link.addEventListener('click', function() {
            var y = scrollContainer ? scrollContainer.scrollTop : (window.scrollY || window.pageYOffset || 0);
            sessionStorage.setItem(scrollKey, String(y));
        });
    });

    var tabInternsList = document.getElementById('tab-interns-list');
    var tabAttendance = document.getElementById('tab-attendance');
    var btnInternsList = document.getElementById('tabBtnInternsList');
    var btnAttendance = document.getElementById('tabBtnAttendance');
    var activeTabClass = 'bg-[#005af5]/10 border border-[#005af5]/20 text-[#005af5] shadow-sm';
    var inactiveTabClass = 'text-slate-500 hover:text-[#005af5] hover:bg-white';
    var subtabBaseClass = 'tab-btn flex-1 sm:flex-none px-4 py-2.5 rounded-xl font-bold transition flex items-center justify-center gap-2 ';
    var defaultTab = <?php echo $is_it_access ? "'attendance'" : "'interns-list'"; ?>;

    function showTab(tabName) {
        if (tabName === 'interns-list') {
            if (tabInternsList) tabInternsList.classList.remove('hidden');
            if (tabAttendance) tabAttendance.classList.add('hidden');
            if (btnInternsList) { btnInternsList.className = subtabBaseClass + activeTabClass; }
            if (btnAttendance) { btnAttendance.className = subtabBaseClass + inactiveTabClass; }
            window.location.hash = 'interns-list';
        } else {
            if (tabInternsList) tabInternsList.classList.add('hidden');
            if (tabAttendance) tabAttendance.classList.remove('hidden');
            if (btnInternsList) { btnInternsList.className = subtabBaseClass + inactiveTabClass; }
            if (btnAttendance) { btnAttendance.className = subtabBaseClass + activeTabClass; }
            window.location.hash = 'attendance';
        }
    }
    if (btnInternsList) btnInternsList.addEventListener('click', function() { showTab('interns-list'); });
    if (btnAttendance) btnAttendance.addEventListener('click', function() { showTab('attendance'); });
    var hash = (window.location.hash || '').replace('#', '');
    var pageParams = new URLSearchParams(window.location.search || '');
    if (pageParams.get('filter') === 'interns-list' || hash === 'interns-list' || hash === 'pre-evaluation') {
        showTab('interns-list');
    } else if (pageParams.get('filter') === 'attendance' || hash === 'attendance') {
        showTab('attendance');
    } else {
        showTab(defaultTab);
    }

    function specNavigateInternsListCohort() {
        var m = document.getElementById('cohortMonthInternsList');
        var y = document.getElementById('cohortYearInternsList');
        var dEl = document.getElementById('specInternListDateHidden');
        if (!m || !y) return;
        var batch = y.value + '-' + m.value;
        var date = dEl ? dEl.value : '';
        window.location.href = 'specialist_interns.php?date=' + encodeURIComponent(date) + '&batch=' + encodeURIComponent(batch) + '&filter=interns-list#interns-list';
    }
    var cohortMonthInternsList = document.getElementById('cohortMonthInternsList');
    var cohortYearInternsList = document.getElementById('cohortYearInternsList');
    if (cohortMonthInternsList) cohortMonthInternsList.addEventListener('change', specNavigateInternsListCohort);
    if (cohortYearInternsList) cohortYearInternsList.addEventListener('change', specNavigateInternsListCohort);

    // Interns list search
    var internsSearch = document.getElementById('internsSearch');
    var noResultsRowDesk = document.getElementById('interns-no-results');
    var noResultsRowMob = document.getElementById('interns-no-results-mobile');

    function filterInternsList() {
        var q = (internsSearch && internsSearch.value) ? internsSearch.value.trim().toLowerCase() : '';
        var visible = 0;
        var internRows = document.querySelectorAll('.intern-row');
        
        if (internRows) {
            internRows.forEach(function(el) {
                if (!q) {
                    el.classList.remove('hidden');
                    visible++;
                } else {
                    var name = (el.getAttribute('data-name') || '').toLowerCase();
                    var batch = (el.getAttribute('data-batch') || '').toLowerCase();
                    var college = (el.getAttribute('data-college') || '').toLowerCase();
                    var match = name.indexOf(q) !== -1 || batch.indexOf(q) !== -1 || college.indexOf(q) !== -1;
                    el.classList.toggle('hidden', !match);
                    if (match) visible++;
                }
            });
        }
        
        if (noResultsRowDesk) noResultsRowDesk.classList.toggle('hidden', visible > 0);
        if (noResultsRowMob) noResultsRowMob.classList.toggle('hidden', visible > 0);
    }
    if (internsSearch) internsSearch.addEventListener('input', filterInternsList);

    var batchTab1 = document.getElementById('batchTab1');
    var batchTab2 = document.getElementById('batchTab2');
    var batchPanel1 = document.getElementById('batch-panel-1');
    var batchPanel2 = document.getElementById('batch-panel-2');
    var batchTabBaseClass = 'batch-tab-btn px-5 py-3 rounded-t-lg font-bold text-sm transition ';
    var batchActiveClass = 'bg-blue-50 border border-b-0 border-blue-100 text-blue-600';
    var batchInactiveClass = 'text-slate-500 hover:text-blue-600 hover:bg-blue-50';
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

    var dateEl = document.getElementById('date');
    var cohortMonthAttendance = document.getElementById('cohortMonthAttendance');
    var cohortYearAttendance = document.getElementById('cohortYearAttendance');
    var cohortBatchDefault = <?php echo json_encode($selected_batch, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    function specBatchFromAttendanceCohortSelects() {
        if (cohortYearAttendance && cohortMonthAttendance) {
            return cohortYearAttendance.value + '-' + cohortMonthAttendance.value;
        }
        return cohortBatchDefault;
    }
    function buildUrl() {
        var date = dateEl ? dateEl.value : '';
        var batch = specBatchFromAttendanceCohortSelects();
        return 'specialist_interns.php?date=' + encodeURIComponent(date) + '&batch=' + encodeURIComponent(batch) + '&filter=attendance#attendance';
    }
    if (dateEl) dateEl.addEventListener('change', function() { window.location = buildUrl(); });
    if (cohortMonthAttendance) cohortMonthAttendance.addEventListener('change', function() { window.location = buildUrl(); });
    if (cohortYearAttendance) cohortYearAttendance.addEventListener('change', function() { window.location = buildUrl(); });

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
    var baseClass = 'attendance-btn cursor-pointer inline-block min-w-[100px] px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-wide border transition ';

    // Toggle Present/Absent locally only (no save until Save Attendance)
    document.querySelectorAll('.attendance-btn').forEach(function(btn) {
        btn.addEventListener('click', function(ev) {
            ev.preventDefault();
            var currentStatus = this.getAttribute('data-status');
            var nextStatus = (currentStatus === 'present') ? 'absent' : 'present';
            this.setAttribute('data-status', nextStatus);
            this.textContent = nextStatus === 'present' ? 'Present' : 'Absent';
            this.className = baseClass + (nextStatus === 'present' ? 'bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100' : 'bg-red-50 border-red-200 text-red-600 hover:bg-red-100');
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
            fetch('save_specialist_intern_attendance.php', { method: 'POST', body: form })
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


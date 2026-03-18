<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html");
    exit;
}

$reg_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
if ($reg_id <= 0) {
    header("Location: specialist_interns.php");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    header("Location: specialist_interns.php");
    exit;
}

$intern = null;
$stmt = $conn->prepare("SELECT id, full_name, batch_code, photo_path FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
if ($stmt) {
    $stmt->bind_param("i", $reg_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) $intern = $res->fetch_assoc();
    $stmt->close();
}
if (!$intern) {
    $conn->close();
    header("Location: specialist_interns.php");
    exit;
}

$assessment_types = [
    'weekly_1' => 'Weekly Assessment - Sports Science',
    'weekly_2' => 'Weekly Assessment - Sports Physiotherapy',
    'weekly_3' => 'Weekly Assessment - Clinical Physiotherapy',
    'weekly_4' => 'Weekly Assessment - Strength and Conditioning',
    'final'    => 'Final Evaluation',
];

$type = isset($_GET['type']) ? trim($_GET['type']) : '';
$valid_type = isset($assessment_types[$type]);

// Check if pre-evaluation submission exists (for Pre-evaluation link)
$has_pre_eval = false;
$pe_table = $conn->query("SHOW TABLES LIKE 'intern_pre_evaluation'");
if ($pe_table && $pe_table->num_rows > 0) {
    $pe = $conn->prepare("SELECT 1 FROM intern_pre_evaluation WHERE registration_id = ?");
    if ($pe) {
        $pe->bind_param("i", $reg_id);
        $pe->execute();
        if ($pe->get_result()->num_rows > 0) $has_pre_eval = true;
        $pe->close();
    }
}

// Load existing assessment for this type (if any) and completion status
$existing_basis = '';
$is_completed = false;
if ($valid_type) {
    $tbl = $conn->query("SHOW TABLES LIKE 'specialist_intern_assessments'");
    if ($tbl && $tbl->num_rows > 0) {
        $col = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'specialist_intern_assessments' AND COLUMN_NAME = 'completed_at'");
        if (!$col || $col->num_rows === 0) {
            $conn->query("ALTER TABLE specialist_intern_assessments ADD COLUMN completed_at DATETIME NULL");
        }
        $sel = $conn->prepare("SELECT basis, completed_at FROM specialist_intern_assessments WHERE registration_id = ? AND assessment_type = ? ORDER BY created_at DESC LIMIT 1");
        if ($sel) {
            $sel->bind_param("is", $reg_id, $type);
            $sel->execute();
            $r = $sel->get_result();
            if ($r && $r->num_rows > 0) {
                $row = $r->fetch_assoc();
                $existing_basis = (string)($row['basis'] ?? '');
                $is_completed = !empty($row['completed_at']);
            }
            $sel->close();
        }
    }
}

// Load completed weeks per weekly assessment type (completed = cannot edit again)
$completed_weeks = ['weekly_1' => [], 'weekly_2' => [], 'weekly_3' => [], 'weekly_4' => []];
$weekly_tables = [
    'weekly_1' => 'specialist_sports_science_weekly_eval',
    'weekly_2' => 'specialist_sports_physio_weekly_eval',
    'weekly_3' => 'specialist_clinical_physio_weekly_eval',
    'weekly_4' => 'specialist_snc_weekly_eval',
];
foreach ($weekly_tables as $wkey => $tname) {
    $exists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tname) . "'");
    if (!$exists || $exists->num_rows === 0) continue;
    $st = $conn->prepare("SELECT week_number FROM `" . str_replace('`', '``', $tname) . "` WHERE registration_id = ?");
    if (!$st) continue;
    $st->bind_param("i", $reg_id);
    $st->execute();
    $res = $st->get_result();
    $weeks = [];
    while ($res && $row = $res->fetch_assoc()) {
        $wn = trim((string)($row['week_number'] ?? ''));
        if ($wn === '') continue;
        $n = preg_match('/^\d+$/', $wn) ? (int)$wn : (int)preg_replace('/^Week\s*/i', '', $wn);
        if ($n >= 1 && $n <= 4) $weeks[$n] = true;
    }
    $st->close();
    $completed_weeks[$wkey] = array_keys($weeks);
    sort($completed_weeks[$wkey]);
}

// Current specialist (mentor) display name from My Profile only (never username/email)
$mentor_display_name = '';
$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id > 0) {
    // Prefer My Profile (user_profiles.full_name)
    $prof = $conn->query("SHOW TABLES LIKE 'user_profiles'");
    if ($prof && $prof->num_rows > 0) {
        $st = $conn->prepare("SELECT full_name FROM user_profiles WHERE user_id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $fn = trim($row['full_name'] ?? '');
                if ($fn !== '' && strpos($fn, '@') === false) $mentor_display_name = $fn;
            }
            $st->close();
        }
    }
    // Fallback to users.full_name only (never username/email)
    if ($mentor_display_name === '') {
        $st = $conn->prepare("SELECT full_name FROM users WHERE id = ? AND role = 'Specialist' LIMIT 1");
        if ($st) {
            $st->bind_param("i", $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $fn = trim($row['full_name'] ?? '');
                if ($fn !== '' && strpos($fn, '@') === false) $mentor_display_name = $fn;
            }
            $st->close();
        }
    }
}
if ($mentor_display_name === '') $mentor_display_name = 'Specialist';
$eval_date_today = date('Y-m-d');

// Specialist's department for Department field
$specialist_department_name = '';
$dept_col = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
if ($user_id > 0 && $dept_col && $dept_col->num_rows > 0) {
    $st = $conn->prepare("SELECT department_id FROM users WHERE id = ? LIMIT 1");
    if ($st) {
        $st->bind_param("i", $user_id);
        $st->execute();
        $r = $st->get_result();
        if ($r && ($row = $r->fetch_assoc()) && isset($row['department_id']) && (int)$row['department_id'] > 0) {
            $dept_id = (int)$row['department_id'];
            $d = $conn->query("SELECT name FROM departments WHERE id = " . $dept_id . " LIMIT 1");
            if ($d && $d->num_rows > 0) {
                $drow = $d->fetch_assoc();
                $specialist_department_name = trim($drow['name'] ?? '');
            }
        }
        $st->close();
    }
}

$conn->close();

$intern_photo_path = trim($intern['photo_path'] ?? '');
$intern_photo_url = $intern_photo_path ? htmlspecialchars($intern_photo_path, ENT_QUOTES, 'UTF-8') : '';
$intern_initial = strtoupper(substr($intern['full_name'] ?? '?', 0, 1));
$intern_photo_html = '<div class="flex items-center gap-4 mb-4 p-3 rounded-xl bg-gray-700/50 border border-slate-200">';
$intern_photo_html .= '<div class="relative w-16 h-16 rounded-full bg-gray-600 border-2 border-gray-500 flex items-center justify-center text-xl font-bold text-slate-500 overflow-hidden flex-shrink-0">';
if ($intern_photo_url) {
    $intern_photo_html .= '<img src="' . $intern_photo_url . '" alt="" class="w-full h-full object-cover" onerror="this.style.display=\'none\';var s=this.nextElementSibling;if(s)s.style.display=\'flex\';"><span class="absolute inset-0 rounded-full bg-gray-600 flex items-center justify-center text-xl font-bold text-slate-500" style="display:none">' . htmlspecialchars($intern_initial) . '</span>';
} else {
    $intern_photo_html .= '<span>' . htmlspecialchars($intern_initial) . '</span>';
}
$intern_photo_html .= '</div>';
$intern_photo_html .= '<div><p class="font-semibold text-white">' . htmlspecialchars($intern['full_name'] ?? '') . '</p><p class="text-slate-500 text-sm">' . htmlspecialchars($intern['batch_code'] ?? '') . '</p></div>';
$intern_photo_html .= '</div>';

$active_role = 'Specialist';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Assessments – <?php echo htmlspecialchars($intern['full_name']); ?> | Specialist</title>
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
    <aside class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 hidden md:flex flex-col min-h-0 overflow-hidden">
        <div class="p-6 border-b border-white/50">
            <p class="text-xs text-slate-500">Logged in as: <span class="text-green-400 font-bold"><?php echo htmlspecialchars($active_role); ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="specialist_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 My Workspace</a>
            <a href="my_profile.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">👤 My Profile</a>
            <a href="specialist_attendance.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📋 My Attendance</a>
            <a href="specialist_scheduler.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 My Schedule</a>
            <a href="specialist_interns.php" class="block px-4 py-3 bg-green-600/20 border border-green-500/50 text-green-400 rounded-lg font-medium transition">👥 Interns</a>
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
            <div>
                <h1 class="text-xl font-bold">Assessments – <?php echo htmlspecialchars($intern['full_name']); ?></h1>
                <p class="text-slate-500 text-sm"><?php echo htmlspecialchars($intern['batch_code'] ?? ''); ?></p>
            </div>
            <a href="<?php echo $valid_type ? 'specialist_intern_assessments.php?registration_id=' . $reg_id : 'specialist_interns.php'; ?>" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition text-sm"><?php echo $valid_type ? '← Back to options' : '← Interns'; ?></a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-3xl">
            <?php if (!$valid_type): ?>
            <p class="text-slate-500 text-sm mb-6">Select an assessment type below.</p>
            <div class="space-y-3">
                <a href="<?php echo $has_pre_eval ? 'specialist_intern_pre_evaluation_view.php?registration_id=' . $reg_id : '#'; ?>" class="block p-4 rounded-xl border border-white/50 bg-white/90 hover:bg-gray-700/80 transition <?php echo !$has_pre_eval ? 'opacity-60 cursor-not-allowed' : ''; ?>">
                    <span class="font-medium text-white">Pre-evaluation</span>
                    <?php if ($has_pre_eval): ?>
                    <span class="text-slate-500 text-sm block mt-1">View result and answers</span>
                    <?php else: ?>
                    <span class="text-slate-500 text-sm block mt-1">Not submitted yet</span>
                    <?php endif; ?>
                </a>
                <?php foreach ($assessment_types as $key => $label): ?>
                <a href="specialist_intern_assessments.php?registration_id=<?php echo $reg_id; ?>&type=<?php echo urlencode($key); ?>" class="block p-4 rounded-xl border border-white/50 bg-white/90 hover:bg-gray-700/80 transition">
                    <span class="font-medium text-white"><?php echo htmlspecialchars($label); ?></span>
                    <?php if (isset($completed_weeks[$key]) && !empty($completed_weeks[$key])): ?>
                    <span class="text-green-400 text-sm block mt-1">Completed weeks: <?php echo implode(', ', $completed_weeks[$key]); ?> (locked – cannot edit)</span>
                    <?php else: ?>
                    <span class="text-slate-500 text-sm block mt-1"><?php echo in_array($key, ['weekly_1','weekly_2','weekly_3','weekly_4'], true) ? 'Add evaluation for a week (once submitted, that week cannot be edited)' : 'Create assessment and enter basis'; ?></span>
                    <?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
            
            <?php elseif ($type === 'weekly_1'): ?>
            <h2 class="text-lg font-bold text-yellow-400 mb-2">Sports Science – Weekly Intern Evaluation</h2>
            <?php
            $cw = $completed_weeks['weekly_1'] ?? [];
            if (!empty($cw)): ?>
            <div class="mb-4 px-4 py-2 bg-amber-900/30 border border-amber-500/50 text-amber-200 rounded-xl text-sm">Completed for week(s): <?php echo implode(', ', $cw); ?> — these cannot be edited. Select only a week that is not yet completed below.</div>
            <?php endif;
            $available_weeks = array_diff([1, 2, 3, 4], $cw);
            if (empty($available_weeks)): ?>
            <div class="mb-6 p-4 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl text-[#0a192f]">All weeks (1–4) are completed for this assessment type. You cannot add or edit.</div>
            <?php else: ?>
            <form id="sportsScienceForm" class="space-y-6 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                <input type="hidden" name="registration_id" value="<?php echo $reg_id; ?>">
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Intern Details</h3>
                    <?php echo $intern_photo_html; ?>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Intern Name</label>
                            <input type="text" name="intern_name" value="<?php echo htmlspecialchars($intern['full_name'] ?? ''); ?>" readonly class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white cursor-not-allowed">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Week Number</label>
                            <select name="week_number" required class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <option value="">— Select week —</option>
                                <?php foreach ($available_weeks as $w): ?><option value="<?php echo $w; ?>">Week <?php echo $w; ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Mentor Name</label>
                            <input type="text" name="mentor_name" value="<?php echo htmlspecialchars($mentor_display_name); ?>" placeholder="Mentor name" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Department</label>
                            <input type="text" name="department" value="<?php echo htmlspecialchars($specialist_department_name); ?>" placeholder="Department" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Date</label>
                            <input type="date" name="eval_date" value="<?php echo htmlspecialchars($eval_date_today); ?>" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                    </div>
                </div>
                <?php
                $core_skills = ['Professionalism' => 'professionalism', 'Communication with athletes and staff' => 'communication_athletes_staff', 'Proactiveness in learning' => 'proactiveness_learning', 'Responsibility in assigned tasks' => 'responsibility_tasks', 'Accountability for data and reporting' => 'accountability_data'];
                $science_comp = ['Understanding of testing protocols' => 'understanding_testing_protocols', 'Accuracy during data collection' => 'accuracy_data_collection', 'Familiarity with sports science equipment' => 'familiarity_equipment', 'Attention to measurement detail' => 'attention_measurement_detail', 'Ability to assist in testing sessions' => 'ability_assist_testing', 'Basic interpretation of collected data' => 'interpretation_collected_data'];
                $work_approach = ['Analytical thinking' => 'analytical_thinking', 'Ability to follow scientific procedures' => 'follow_scientific_procedures', 'Curiosity to understand performance metrics' => 'curiosity_performance_metrics', 'Responsiveness to mentor feedback' => 'responsiveness_mentor_feedback'];
                $rating_opts = '<option value="">—</option>';
                for ($i = 1; $i <= 5; $i++) $rating_opts .= '<option value="' . $i . '">' . $i . '</option>';
                ?>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Core Professional Skills (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($core_skills as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Sports Science Competencies (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($science_comp as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Work Approach (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($work_approach as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Mentor Comments</h3>
                    <div class="space-y-3">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Strengths demonstrated</label>
                            <textarea name="strengths_demonstrated" rows="2" placeholder="Strengths demonstrated…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Areas needing development</label>
                            <textarea name="areas_needing_development" rows="2" placeholder="Areas needing development…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Learning recommendation</label>
                            <textarea name="learning_recommendation" rows="2" placeholder="Learning recommendation…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                    </div>
                </div>
                <div class="pt-4 border-t border-white/50">
                    <p class="text-[#0a192f] font-semibold mb-1">Final Score <span class="text-slate-500 font-normal text-sm">(auto-calculated from ratings)</span></p>
                    <p id="finalScoreDisplay1" class="text-xl font-bold text-yellow-400">—</p>
                </div>
                <div class="pt-4 border-t border-white/50">
                    <button type="submit" id="btnCompleteEval" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-[#0a192f] font-medium rounded-xl transition">Complete Evaluation</button>
                </div>
            </form>
            <div id="message" class="hidden mt-4 p-4 rounded-xl text-sm"></div>
            <?php endif; ?>
            
            <?php elseif ($type === 'weekly_2'): ?>
            <h2 class="text-lg font-bold text-yellow-400 mb-2">Sports Physiotherapy – Weekly Intern Evaluation</h2>
            <?php
            $cw = $completed_weeks['weekly_2'] ?? [];
            if (!empty($cw)): ?>
            <div class="mb-4 px-4 py-2 bg-amber-900/30 border border-amber-500/50 text-amber-200 rounded-xl text-sm">Completed for week(s): <?php echo implode(', ', $cw); ?> — these cannot be edited. Select only a week that is not yet completed below.</div>
            <?php endif;
            $available_weeks = array_diff([1, 2, 3, 4], $cw);
            if (empty($available_weeks)): ?>
            <div class="mb-6 p-4 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl text-[#0a192f]">All weeks (1–4) are completed for this assessment type. You cannot add or edit.</div>
            <?php else: ?>
            <form id="sportsPhysioForm" class="space-y-6 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                <input type="hidden" name="registration_id" value="<?php echo $reg_id; ?>">
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Intern Details</h3>
                    <?php echo $intern_photo_html; ?>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Intern Name</label>
                            <input type="text" name="intern_name" value="<?php echo htmlspecialchars($intern['full_name'] ?? ''); ?>" readonly class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white cursor-not-allowed">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Week Number</label>
                            <select name="week_number" required class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <option value="">— Select week —</option>
                                <?php foreach ($available_weeks as $w): ?><option value="<?php echo $w; ?>">Week <?php echo $w; ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Mentor Name</label>
                            <input type="text" name="mentor_name" value="<?php echo htmlspecialchars($mentor_display_name); ?>" placeholder="Mentor name" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Department</label>
                            <input type="text" name="department" value="<?php echo htmlspecialchars($specialist_department_name); ?>" placeholder="Department" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Date</label>
                            <input type="date" name="eval_date" value="<?php echo htmlspecialchars($eval_date_today); ?>" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                    </div>
                </div>
                <?php
                $core_physio = ['Professionalism' => 'professionalism', 'Rapport with athletes' => 'rapport_athletes', 'Proactiveness in learning' => 'proactiveness_learning', 'Responsibility during sessions' => 'responsibility_sessions', 'Accountability for assigned tasks' => 'accountability_tasks'];
                $physio_comp = ['Understanding of sports injury management' => 'understanding_injury_management', 'Ability to assist in rehabilitation sessions' => 'assist_rehab_sessions', 'Exercise instruction for rehab programs' => 'exercise_instruction_rehab', 'Observation of movement and biomechanics' => 'observation_movement_biomechanics', 'Safety awareness during rehab exercises' => 'safety_awareness_rehab', 'Readiness during on-field / gym sessions' => 'readiness_onfield_gym'];
                $engagement_physio = ['Initiative during injury management discussions' => 'initiative_injury_discussions', 'Communication with athletes' => 'communication_athletes', 'Ability to follow rehab protocols' => 'follow_rehab_protocols', 'Application of mentor feedback' => 'application_mentor_feedback'];
                $rating_opts_physio = '<option value="">—</option>';
                for ($i = 1; $i <= 5; $i++) $rating_opts_physio .= '<option value="' . $i . '">' . $i . '</option>';
                ?>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Core Professional Skills (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($core_physio as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts_physio; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Sports Physio Competencies (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($physio_comp as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts_physio; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Engagement & Learning (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($engagement_physio as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts_physio; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Mentor Comments</h3>
                    <div class="space-y-3">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Strongest skill shown this week</label>
                            <textarea name="strongest_skill_this_week" rows="2" placeholder="Strongest skill shown this week…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Area needing improvement</label>
                            <textarea name="area_needing_improvement" rows="2" placeholder="Area needing improvement…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Recommended focus for next week</label>
                            <textarea name="recommended_focus_next_week" rows="2" placeholder="Recommended focus for next week…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                    </div>
                </div>
                <div class="pt-4 border-t border-white/50">
                    <p class="text-[#0a192f] font-semibold mb-1">Final Score <span class="text-slate-500 font-normal text-sm">(auto-calculated from ratings)</span></p>
                    <p id="finalScoreDisplay2" class="text-xl font-bold text-yellow-400">—</p>
                </div>
                <div class="pt-4 border-t border-white/50">
                    <button type="submit" id="btnCompleteEvalPhysio" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-[#0a192f] font-medium rounded-xl transition">Complete Evaluation</button>
                </div>
            </form>
            <div id="message" class="hidden mt-4 p-4 rounded-xl text-sm"></div>
            <?php endif; ?>
            
            <?php elseif ($type === 'weekly_3'): ?>
            <h2 class="text-lg font-bold text-yellow-400 mb-2">Clinical Physiotherapy – Weekly Intern Evaluation</h2>
            <?php
            $cw = $completed_weeks['weekly_3'] ?? [];
            if (!empty($cw)): ?>
            <div class="mb-4 px-4 py-2 bg-amber-900/30 border border-amber-500/50 text-amber-200 rounded-xl text-sm">Completed for week(s): <?php echo implode(', ', $cw); ?> — these cannot be edited. Select only a week that is not yet completed below.</div>
            <?php endif;
            $available_weeks = array_diff([1, 2, 3, 4], $cw);
            if (empty($available_weeks)): ?>
            <div class="mb-6 p-4 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl text-[#0a192f]">All weeks (1–4) are completed for this assessment type. You cannot add or edit.</div>
            <?php else: ?>
            <form id="clinicalPhysioForm" class="space-y-6 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                <input type="hidden" name="registration_id" value="<?php echo $reg_id; ?>">
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Intern Details</h3>
                    <?php echo $intern_photo_html; ?>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Intern Name</label>
                            <input type="text" name="intern_name" value="<?php echo htmlspecialchars($intern['full_name'] ?? ''); ?>" readonly class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white cursor-not-allowed">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Week Number</label>
                            <select name="week_number" required class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <option value="">— Select week —</option>
                                <?php foreach ($available_weeks as $w): ?><option value="<?php echo $w; ?>">Week <?php echo $w; ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Mentor Name</label>
                            <input type="text" name="mentor_name" value="<?php echo htmlspecialchars($mentor_display_name); ?>" placeholder="Mentor name" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Department</label>
                            <input type="text" name="department" value="<?php echo htmlspecialchars($specialist_department_name); ?>" placeholder="Department" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Date</label>
                            <input type="date" name="eval_date" value="<?php echo htmlspecialchars($eval_date_today); ?>" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                    </div>
                </div>
                <?php
                $core_clinical = ['Professionalism and clinic etiquette' => 'professionalism_clinic_etiquette', 'Rapport with patients' => 'rapport_patients', 'Proactiveness in learning' => 'proactiveness_learning', 'Responsibility in patient handling' => 'responsibility_patient_handling', 'Accountability for assigned work' => 'accountability_assigned_work'];
                $clinical_comp = ['Observation skills during patient assessment' => 'observation_skills_patient_assessment', 'Understanding of basic clinical conditions' => 'understanding_basic_clinical_conditions', 'Assistance during treatment procedures' => 'assistance_treatment_procedures', 'Ability to explain exercises to patients' => 'ability_explain_exercises_patients', 'Hygiene and patient safety awareness' => 'hygiene_patient_safety_awareness', 'Documentation and case note understanding' => 'documentation_case_note_understanding'];
                $learning_behaviour = ['Curiosity and questioning during cases' => 'curiosity_questioning_cases', 'Ability to connect theory with practice' => 'connect_theory_practice', 'Attention to patient comfort' => 'attention_patient_comfort', 'Responsiveness to mentor feedback' => 'responsiveness_mentor_feedback'];
                $rating_opts_clinical = '<option value="">—</option>';
                for ($i = 1; $i <= 5; $i++) $rating_opts_clinical .= '<option value="' . $i . '">' . $i . '</option>';
                ?>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Core Professional Skills (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($core_clinical as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts_clinical; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Clinical Competencies (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($clinical_comp as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts_clinical; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Learning Behaviour (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($learning_behaviour as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts_clinical; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Mentor Comments</h3>
                    <div class="space-y-3">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Best learning moment observed</label>
                            <textarea name="best_learning_moment_observed" rows="2" placeholder="Best learning moment observed…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Clinical skill needing improvement</label>
                            <textarea name="clinical_skill_needing_improvement" rows="2" placeholder="Clinical skill needing improvement…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Suggested learning focus</label>
                            <textarea name="suggested_learning_focus" rows="2" placeholder="Suggested learning focus…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                    </div>
                </div>
                <div class="pt-4 border-t border-white/50">
                    <p class="text-[#0a192f] font-semibold mb-1">Final Score <span class="text-slate-500 font-normal text-sm">(auto-calculated from ratings)</span></p>
                    <p id="finalScoreDisplay3" class="text-xl font-bold text-yellow-400">—</p>
                </div>
                <div class="pt-4 border-t border-white/50">
                    <button type="submit" id="btnCompleteEvalClinical" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-[#0a192f] font-medium rounded-xl transition">Complete Evaluation</button>
                </div>
            </form>
            <div id="message" class="hidden mt-4 p-4 rounded-xl text-sm"></div>
            <?php endif; ?>
            
            <?php elseif ($type === 'weekly_4'): ?>
            <h2 class="text-lg font-bold text-yellow-400 mb-2">Strength & Conditioning (SnC) – Weekly Intern Evaluation</h2>
            <?php
            $cw = $completed_weeks['weekly_4'] ?? [];
            if (!empty($cw)): ?>
            <div class="mb-4 px-4 py-2 bg-amber-900/30 border border-amber-500/50 text-amber-200 rounded-xl text-sm">Completed for week(s): <?php echo implode(', ', $cw); ?> — these cannot be edited. Select only a week that is not yet completed below.</div>
            <?php endif;
            $available_weeks = array_diff([1, 2, 3, 4], $cw);
            if (empty($available_weeks)): ?>
            <div class="mb-6 p-4 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl text-[#0a192f]">All weeks (1–4) are completed for this assessment type. You cannot add or edit.</div>
            <?php else: ?>
            <form id="sncForm" class="space-y-6 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                <input type="hidden" name="registration_id" value="<?php echo $reg_id; ?>">
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Intern Details</h3>
                    <?php echo $intern_photo_html; ?>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Intern Name</label>
                            <input type="text" name="intern_name" value="<?php echo htmlspecialchars($intern['full_name'] ?? ''); ?>" readonly class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white cursor-not-allowed">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Week Number</label>
                            <select name="week_number" required class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <option value="">— Select week —</option>
                                <?php foreach ($available_weeks as $w): ?><option value="<?php echo $w; ?>">Week <?php echo $w; ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Mentor Name</label>
                            <input type="text" name="mentor_name" value="<?php echo htmlspecialchars($mentor_display_name); ?>" placeholder="Mentor name" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Department</label>
                            <input type="text" name="department" value="<?php echo htmlspecialchars($specialist_department_name); ?>" placeholder="Department" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Date</label>
                            <input type="date" name="eval_date" value="<?php echo htmlspecialchars($eval_date_today); ?>" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                        </div>
                    </div>
                </div>
                <?php
                $core_snc = ['Professionalism (punctuality, attire, communication)' => 'professionalism_punctuality_attire', 'Rapport with athletes/clients' => 'rapport_athletes_clients', 'Proactiveness in learning' => 'proactiveness_learning', 'Responsibility & reliability' => 'responsibility_reliability', 'Accountability for assigned tasks' => 'accountability_assigned_tasks'];
                $snc_technical = ['Understanding of exercise techniques' => 'understanding_exercise_techniques', 'Ability to demonstrate exercises correctly' => 'ability_demonstrate_exercises', 'Coaching cues and communication during training' => 'coaching_cues_communication_training', 'Awareness of safety during training sessions' => 'awareness_safety_training_sessions', 'Ability to assist in session setup' => 'ability_assist_session_setup', 'Understanding of basic program structure' => 'understanding_basic_program_structure'];
                $engagement_snc = ['Initiative to ask questions' => 'initiative_ask_questions', 'Attention to detail during sessions' => 'attention_detail_sessions', 'Willingness to help team members' => 'willingness_help_team_members', 'Ability to receive and apply feedback' => 'ability_receive_apply_feedback'];
                $rating_opts_snc = '<option value="">—</option>';
                for ($i = 1; $i <= 5; $i++) $rating_opts_snc .= '<option value="' . $i . '">' . $i . '</option>';
                ?>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Core Professional Skills (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($core_snc as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts_snc; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">SnC Technical Competencies (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($snc_technical as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts_snc; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Engagement & Work Ethic (Rate 1–5)</h3>
                    <div class="space-y-2">
                        <?php foreach ($engagement_snc as $label => $name): ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[#0a192f] text-sm"><?php echo htmlspecialchars($label); ?></span>
                            <select name="<?php echo $name; ?>" class="rating-input px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-green-500">
                                <?php echo $rating_opts_snc; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h3 class="text-md font-semibold text-gray-200 mb-3">Mentor Comments</h3>
                    <div class="space-y-3">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Key strengths observed this week</label>
                            <textarea name="key_strengths_observed_this_week" rows="2" placeholder="Key strengths observed this week…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Areas needing improvement</label>
                            <textarea name="areas_needing_improvement" rows="2" placeholder="Areas needing improvement…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Recommended focus for next week</label>
                            <textarea name="recommended_focus_next_week" rows="2" placeholder="Recommended focus for next week…" class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        </div>
                    </div>
                </div>
                <div class="pt-4 border-t border-white/50">
                    <p class="text-[#0a192f] font-semibold mb-1">Final Score <span class="text-slate-500 font-normal text-sm">(auto-calculated from ratings)</span></p>
                    <p id="finalScoreDisplay4" class="text-xl font-bold text-yellow-400">—</p>
                </div>
                <div class="pt-4 border-t border-white/50">
                    <button type="submit" id="btnCompleteEvalSnC" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-[#0a192f] font-medium rounded-xl transition">Complete Evaluation</button>
                </div>
            </form>
            <div id="message" class="hidden mt-4 p-4 rounded-xl text-sm"></div>
            <?php endif; ?>
            
            <?php else: ?>
            <h2 class="text-lg font-bold text-yellow-400 mb-4"><?php echo htmlspecialchars($assessment_types[$type]); ?></h2>
            <?php if ($is_completed): ?>
            <div class="mb-6 inline-flex items-center gap-2 px-4 py-2 bg-green-900/30 border border-green-500/50 text-green-400 rounded-xl">✓ Completed</div>
            <?php endif; ?>
            <div id="createBlock" class="mb-6">
                <button type="button" id="btnCreateAssessment" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-[#0a192f] font-medium rounded-xl transition">Create Assessment</button>
            </div>
            <div id="basisFormBlock" class="hidden bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                <p class="text-[#0a192f] font-medium mb-2">On what basis are you assessing?</p>
                <form id="basisForm" class="space-y-4">
                    <input type="hidden" name="registration_id" value="<?php echo $reg_id; ?>">
                    <input type="hidden" name="assessment_type" value="<?php echo htmlspecialchars($type); ?>">
                    <div>
                        <label class="block text-slate-500 text-sm mb-1">Refer to department</label>
                        <select name="refer_to_department" id="counselReferToDept" class="w-full bg-gray-700 border border-slate-200 text-white px-3 py-2 rounded-lg">
                            <option value="">— None —</option>
                            <option value="Strength and conditioning">Strength and conditioning</option>
                            <option value="Physiotherapy">Physiotherapy</option>
                            <option value="Biomechanics">Biomechanics</option>
                            <option value="Nutrition">Nutrition</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-500 text-sm mb-1">Notes</label>
                        <textarea name="basis" id="basisText" rows="6" placeholder="Enter the basis/notes for this assessment..." class="w-full px-4 py-3 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-green-500 resize-none" required><?php echo htmlspecialchars($existing_basis); ?></textarea>
                    </div>
                    <div class="flex gap-3 mt-4">
                        <button type="submit" class="px-6 py-3 bg-green-600 hover:bg-green-500 text-[#0a192f] font-medium rounded-xl transition">Save Assessment</button>
                        <button type="button" id="btnCancelBasis" class="px-6 py-3 bg-gray-600 hover:bg-gray-500 text-[#0a192f] font-medium rounded-xl transition">Cancel</button>
                    </div>
                </form>
                <div id="completeAssessmentBlock" class="mt-4 pt-4 border-t border-white/50 <?php echo ($existing_basis !== '' && !$is_completed) ? '' : 'hidden'; ?>">
                    <button type="button" id="btnCompleteAssessment" class="px-6 py-3 bg-blue-600 hover:bg-blue-500 text-[#0a192f] font-medium rounded-xl transition disabled:opacity-50 disabled:cursor-not-allowed" <?php echo $is_completed ? ' disabled' : ''; ?>>Complete assessment</button>
                </div>
            </div>
            <div id="message" class="hidden mt-4 p-4 rounded-xl text-sm"></div>
            <?php if ($existing_basis !== ''): ?>
            <div class="mt-6 p-4 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl">
                <p class="text-slate-500 text-sm mb-2">Saved basis:</p>
                <p class="text-white"><?php echo nl2br(htmlspecialchars($existing_basis)); ?></p>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <?php if ($valid_type && $type === 'weekly_1'): ?>
    <script>
    (function() {
        var form = document.getElementById('sportsScienceForm');
        var messageEl = document.getElementById('message');
        var scoreEl = document.getElementById('finalScoreDisplay1');
        function updateFinalScore() {
            if (!form || !scoreEl) return;
            var selects = form.querySelectorAll('select.rating-input');
            var sum = 0, count = 0;
            for (var i = 0; i < selects.length; i++) {
                var v = parseInt(selects[i].value, 10);
                if (v >= 1 && v <= 5) { sum += v; count++; }
            }
            scoreEl.textContent = count ? (sum + ' / ' + (count * 5)) : '—';
        }
        if (form) {
            form.querySelectorAll('select.rating-input').forEach(function(s) { s.addEventListener('change', updateFinalScore); });
            updateFinalScore();
        }
        function showMessage(text, isError) {
            if (!messageEl) return;
            messageEl.textContent = text;
            messageEl.className = 'mt-4 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-900/30 border border-red-500 text-red-400' : 'bg-green-900/30 border border-green-500 text-green-400');
            messageEl.classList.remove('hidden');
        }
        if (form) form.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(form);
            var btn = document.getElementById('btnCompleteEval');
            if (btn) btn.disabled = true;
            fetch('save_sports_science_weekly_eval.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) {
                        showMessage(d.message || 'Evaluation saved.');
                        setTimeout(function() { window.location.reload(); }, 1500);
                    } else {
                        showMessage(d.message || 'Failed to save.', true);
                        if (btn) btn.disabled = false;
                    }
                })
                .catch(function() {
                    showMessage('Request failed.', true);
                    if (btn) btn.disabled = false;
                });
        });
    })();
    </script>
    <?php elseif ($valid_type && $type === 'weekly_2'): ?>
    <script>
    (function() {
        var form = document.getElementById('sportsPhysioForm');
        var messageEl = document.getElementById('message');
        var scoreEl = document.getElementById('finalScoreDisplay2');
        function updateFinalScore() {
            if (!form || !scoreEl) return;
            var selects = form.querySelectorAll('select.rating-input');
            var sum = 0, count = 0;
            for (var i = 0; i < selects.length; i++) {
                var v = parseInt(selects[i].value, 10);
                if (v >= 1 && v <= 5) { sum += v; count++; }
            }
            scoreEl.textContent = count ? (sum + ' / ' + (count * 5)) : '—';
        }
        if (form) {
            form.querySelectorAll('select.rating-input').forEach(function(s) { s.addEventListener('change', updateFinalScore); });
            updateFinalScore();
        }
        function showMessage(text, isError) {
            if (!messageEl) return;
            messageEl.textContent = text;
            messageEl.className = 'mt-4 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-900/30 border border-red-500 text-red-400' : 'bg-green-900/30 border border-green-500 text-green-400');
            messageEl.classList.remove('hidden');
        }
        if (form) form.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(form);
            var btn = document.getElementById('btnCompleteEvalPhysio');
            if (btn) btn.disabled = true;
            fetch('save_sports_physio_weekly_eval.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) {
                        showMessage(d.message || 'Evaluation saved.');
                        setTimeout(function() { window.location.reload(); }, 1500);
                    } else {
                        showMessage(d.message || 'Failed to save.', true);
                        if (btn) btn.disabled = false;
                    }
                })
                .catch(function() {
                    showMessage('Request failed.', true);
                    if (btn) btn.disabled = false;
                });
        });
    })();
    </script>
    <?php elseif ($valid_type && $type === 'weekly_3'): ?>
    <script>
    (function() {
        var form = document.getElementById('clinicalPhysioForm');
        var messageEl = document.getElementById('message');
        var scoreEl = document.getElementById('finalScoreDisplay3');
        function updateFinalScore() {
            if (!form || !scoreEl) return;
            var selects = form.querySelectorAll('select.rating-input');
            var sum = 0, count = 0;
            for (var i = 0; i < selects.length; i++) {
                var v = parseInt(selects[i].value, 10);
                if (v >= 1 && v <= 5) { sum += v; count++; }
            }
            scoreEl.textContent = count ? (sum + ' / ' + (count * 5)) : '—';
        }
        if (form) {
            form.querySelectorAll('select.rating-input').forEach(function(s) { s.addEventListener('change', updateFinalScore); });
            updateFinalScore();
        }
        function showMessage(text, isError) {
            if (!messageEl) return;
            messageEl.textContent = text;
            messageEl.className = 'mt-4 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-900/30 border border-red-500 text-red-400' : 'bg-green-900/30 border border-green-500 text-green-400');
            messageEl.classList.remove('hidden');
        }
        if (form) form.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(form);
            var btn = document.getElementById('btnCompleteEvalClinical');
            if (btn) btn.disabled = true;
            fetch('save_clinical_physio_weekly_eval.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) {
                        showMessage(d.message || 'Evaluation saved.');
                        setTimeout(function() { window.location.reload(); }, 1500);
                    } else {
                        showMessage(d.message || 'Failed to save.', true);
                        if (btn) btn.disabled = false;
                    }
                })
                .catch(function() {
                    showMessage('Request failed.', true);
                    if (btn) btn.disabled = false;
                });
        });
    })();
    </script>
    <?php elseif ($valid_type && $type === 'weekly_4'): ?>
    <script>
    (function() {
        var form = document.getElementById('sncForm');
        var messageEl = document.getElementById('message');
        var scoreEl = document.getElementById('finalScoreDisplay4');
        function updateFinalScore() {
            if (!form || !scoreEl) return;
            var selects = form.querySelectorAll('select.rating-input');
            var sum = 0, count = 0;
            for (var i = 0; i < selects.length; i++) {
                var v = parseInt(selects[i].value, 10);
                if (v >= 1 && v <= 5) { sum += v; count++; }
            }
            scoreEl.textContent = count ? (sum + ' / ' + (count * 5)) : '—';
        }
        if (form) {
            form.querySelectorAll('select.rating-input').forEach(function(s) { s.addEventListener('change', updateFinalScore); });
            updateFinalScore();
        }
        function showMessage(text, isError) {
            if (!messageEl) return;
            messageEl.textContent = text;
            messageEl.className = 'mt-4 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-900/30 border border-red-500 text-red-400' : 'bg-green-900/30 border border-green-500 text-green-400');
            messageEl.classList.remove('hidden');
        }
        if (form) form.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(form);
            var btn = document.getElementById('btnCompleteEvalSnC');
            if (btn) btn.disabled = true;
            fetch('save_strength_conditioning_weekly_eval.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) {
                        showMessage(d.message || 'Evaluation saved.');
                        setTimeout(function() { window.location.reload(); }, 1500);
                    } else {
                        showMessage(d.message || 'Failed to save.', true);
                        if (btn) btn.disabled = false;
                    }
                })
                .catch(function() {
                    showMessage('Request failed.', true);
                    if (btn) btn.disabled = false;
                });
        });
    })();
    </script>
    <?php elseif ($valid_type): ?>
    <script>
    (function() {
        var btnCreate = document.getElementById('btnCreateAssessment');
        var formBlock = document.getElementById('basisFormBlock');
        var createBlock = document.getElementById('createBlock');
        var form = document.getElementById('basisForm');
        var btnCancel = document.getElementById('btnCancelBasis');
        var messageEl = document.getElementById('message');
        
        function showMessage(text, isError) {
            if (!messageEl) return;
            messageEl.textContent = text;
            messageEl.className = 'mt-4 p-4 rounded-xl text-sm ' + (isError ? 'bg-red-900/30 border border-red-500 text-red-400' : 'bg-green-900/30 border border-green-500 text-green-400');
            messageEl.classList.remove('hidden');
        }
        
        if (btnCreate) btnCreate.addEventListener('click', function() {
            if (formBlock) formBlock.classList.remove('hidden');
            if (createBlock) createBlock.classList.add('hidden');
        });
        
        if (btnCancel) btnCancel.addEventListener('click', function() {
            if (formBlock) formBlock.classList.add('hidden');
            if (createBlock) createBlock.classList.remove('hidden');
        });
        
        var btnComplete = document.getElementById('btnCompleteAssessment');
        if (btnComplete && !btnComplete.disabled) btnComplete.addEventListener('click', function() {
            if (btnComplete.disabled) return;
            btnComplete.disabled = true;
            var fd = new FormData();
            fd.append('registration_id', '<?php echo (int)$reg_id; ?>');
            fd.append('assessment_type', '<?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>');
            fetch('complete_specialist_intern_assessment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) {
                        showMessage(d.message || 'Assessment marked complete.');
                        setTimeout(function() { window.location.reload(); }, 1000);
                    } else {
                        showMessage(d.message || 'Failed.', true);
                        btnComplete.disabled = false;
                    }
                })
                .catch(function() {
                    showMessage('Request failed.', true);
                    btnComplete.disabled = false;
                });
        });
        
        var completeBlock = document.getElementById('completeAssessmentBlock');
        if (form) form.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(form);
            var btn = form.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            fetch('save_specialist_intern_assessment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) {
                        showMessage(d.message || 'Assessment saved.');
                        if (completeBlock) completeBlock.classList.remove('hidden');
                        if (btn) btn.disabled = false;
                    } else {
                        showMessage(d.message || 'Failed to save.', true);
                        if (btn) btn.disabled = false;
                    }
                })
                .catch(function() {
                    showMessage('Request failed.', true);
                    if (btn) btn.disabled = false;
                });
        });
    })();
    </script>
    <?php endif; ?>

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

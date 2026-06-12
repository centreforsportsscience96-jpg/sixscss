<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_batch_month_helper.php';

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
if (!$is_super_admin && !$has_coordinator_permission && !rbac_is_super_user_admin_view()) {
    $eff = rbac_session_effective_role();
    header("Location: " . ($eff === 'Admin' ? 'admin_dashboard.php' : 'specialist_dashboard.php'));
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database connection failed."); }
$conn->set_charset('utf8mb4');

$cert_settings_saved = isset($_GET['cert_saved']) && $_GET['cert_saved'] === '1';
$cert_settings_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['internship_cert_settings_save'])) {
    require_once __DIR__ . '/includes/internship_certificate_settings.php';
    $raw = (string)($_POST['internship_cert_program_options'] ?? '');
    $lines = preg_split('/\r\n|\r|\n/', $raw);
    $opts = [];
    foreach ($lines as $line) {
        $t = trim((string)$line);
        if ($t !== '') {
            $opts[] = $t;
        }
    }
    $general = [
        'coordinator_name' => trim((string)($_POST['cert_general_coordinator'] ?? '')),
        'director_name' => trim((string)($_POST['cert_general_director'] ?? '')),
    ];
    $texts = [
        'institution_title' => trim((string)($_POST['cert_text_institution_title'] ?? '')),
        'association_line' => trim((string)($_POST['cert_text_association_line'] ?? '')),
        'address_line' => trim((string)($_POST['cert_text_address_line'] ?? '')),
        'certificate_title' => trim((string)($_POST['cert_text_certificate_title'] ?? '')),
        'certificate_subtitle' => trim((string)($_POST['cert_text_certificate_subtitle'] ?? '')),
        'certify_line' => trim((string)($_POST['cert_text_certify_line'] ?? '')),
        'completion_line' => trim((string)($_POST['cert_text_completion_line'] ?? '')),
        'held_from_prefix' => trim((string)($_POST['cert_text_held_from_prefix'] ?? '')),
        'held_to_connector' => trim((string)($_POST['cert_text_held_to_connector'] ?? '')),
        'milestone_heading' => trim((string)($_POST['cert_text_milestone_heading'] ?? '')),
        'milestone_status_heading' => trim((string)($_POST['cert_text_milestone_status_heading'] ?? '')),
        'milestone_pre_label' => trim((string)($_POST['cert_text_milestone_pre_label'] ?? '')),
        'milestone_w1_label' => trim((string)($_POST['cert_text_milestone_w1_label'] ?? '')),
        'milestone_w2_label' => trim((string)($_POST['cert_text_milestone_w2_label'] ?? '')),
        'milestone_w3_label' => trim((string)($_POST['cert_text_milestone_w3_label'] ?? '')),
        'milestone_w4_label' => trim((string)($_POST['cert_text_milestone_w4_label'] ?? '')),
        'milestone_final_label' => trim((string)($_POST['cert_text_milestone_final_label'] ?? '')),
        'coordinator_designation' => trim((string)($_POST['cert_text_coordinator_designation'] ?? '')),
        'director_designation' => trim((string)($_POST['cert_text_director_designation'] ?? '')),
        'seal_text' => trim((string)($_POST['cert_text_seal_text'] ?? '')),
        'issued_on_prefix' => trim((string)($_POST['cert_text_issued_on_prefix'] ?? '')),
        'watermark_text' => trim((string)($_POST['cert_text_watermark_text'] ?? '')),
    ];
    if (internship_cert_save_global_settings($conn, $opts, $general, $texts)) {
        $batch_redir = resolveInternCohortBatch(isset($_GET['batch']) ? (string)$_GET['batch'] : null, getActiveBatchMonth());
        header('Location: internship_coordinator.php?view=certificate&batch=' . rawurlencode($batch_redir) . '&cert_saved=1');
        exit;
    }
    $cert_settings_error = 'Could not save certificate settings.';
}

$active_batch_default = getActiveBatchMonth();
$selected_batch = resolveInternCohortBatch(isset($_GET['batch']) ? (string) $_GET['batch'] : null, $active_batch_default);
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
        AND DATE_FORMAT(r.reg_date, '%Y-%m') = ?
        ORDER BY r.batch_number ASC, r.full_name";
$st_interns = $conn->prepare($sql);
if ($st_interns) {
    $st_interns->bind_param('s', $selected_batch);
    $st_interns->execute();
    $res = $st_interns->get_result();
    if ($res && $res->num_rows > 0) {
        while ($row = $res->fetch_assoc()) {
            $interns[] = $row;
        }
    }
    $st_interns->close();
}

$cohort_total_count = count($interns);
$show_cohort_visibility_empty = shouldShowCohortVisibilityEmptyMessage($selected_batch, $cohort_total_count);

// Split cohort interns into active vs past (certificate issued) — All Interns + Mentor views
$interns_past = array_values(array_filter($interns, function ($i) {
    return ((int)($i['certificate_issued'] ?? 0)) === 1;
}));
$interns_active = array_values(array_filter($interns, function ($i) {
    return ((int)($i['certificate_issued'] ?? 0)) === 0;
}));
$interns = $interns_active;

// Past Interns tab: certificate-issued interns for the selected cohort.
$interns_past = [];
$sql_past_all = "SELECT r.id, r.full_name, r.email, r.phone, r.reg_date, r.batch_code, r.batch_number, r.college,
        COALESCE(r.certificate_issued, 0) AS certificate_issued,
        DATEDIFF(CURRENT_DATE(), r.reg_date) AS days_since_reg,
        e.total_marks AS pre_eval_marks, e.submitted_at AS pre_eval_submitted
        FROM registrations r
        LEFT JOIN intern_pre_evaluation e ON e.registration_id = r.id
        WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
        AND COALESCE(r.certificate_issued, 0) = 1
        AND DATE_FORMAT(r.reg_date, '%Y-%m') = ?
        ORDER BY r.reg_date DESC, r.full_name";
$st_past = $conn->prepare($sql_past_all);
if ($st_past) {
    $st_past->bind_param('s', $selected_batch);
    $st_past->execute();
    $res_past = $st_past->get_result();
    if ($res_past && $res_past->num_rows > 0) {
        while ($row = $res_past->fetch_assoc()) {
            $interns_past[] = $row;
        }
    }
    $st_past->close();
}

// For the All Interns view: show final assessment score + completed weekly assessments.
$final_assessments = [];
$has_final_assessment = $conn->query("SHOW TABLES LIKE 'intern_final_assessment'")->num_rows > 0;
if ($has_final_assessment && !empty($interns)) {
    $ids = array_map(function ($i) { return (int)$i['id']; }, $interns);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT registration_id, score, total_questions, submitted_at FROM intern_final_assessment WHERE registration_id IN ($placeholders)");
    if ($stmt) {
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $rid = (int)$row['registration_id'];
            $final_assessments[$rid] = [
                'submitted' => !empty($row['submitted_at']),
                'score' => $row['score'] !== null ? (int)$row['score'] : null,
                'total' => $row['total_questions'] !== null ? (int)$row['total_questions'] : 20,
            ];
        }
        $stmt->close();
    }
}

foreach ($interns as &$i) {
    $rid = (int)($i['id'] ?? 0);
    $fa = $final_assessments[$rid] ?? null;
    $i['final_score'] = ($fa && !empty($fa['submitted'])) ? ($fa['score'] ?? null) : null;
    $i['final_total_questions'] = $fa ? (int)($fa['total'] ?? 20) : 20;
}
unset($i);

// Each completed weekly eval (per discipline) → link to coordinator_weekly_evaluation_view.php
$weekly_completion_items = []; // [registration_id] => [ ['week'=>1..4, 'type'=>key, 'id'=>row_id], ... ]
$weekly_completion_link_labels = [
    'sports_science' => 'Sports Science',
    'sports_physio' => 'Sports Physio',
    'clinical_physio' => 'Clinical Physio',
    'snc' => 'S&C',
];
if (!empty($interns)) {
    $ids = array_map(function ($i) { return (int)$i['id']; }, $interns);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $weekly_eval_tables_map = [
        'specialist_sports_science_weekly_eval' => 'sports_science',
        'specialist_sports_physio_weekly_eval' => 'sports_physio',
        'specialist_clinical_physio_weekly_eval' => 'clinical_physio',
        'specialist_snc_weekly_eval' => 'snc',
    ];
    $week_in_list = "'1','2','3','4','Week 1','Week 2','Week 3','Week 4'";

    foreach ($weekly_eval_tables_map as $tbl => $typeKey) {
        $tbl_safe = $conn->real_escape_string($tbl);
        $exists = $conn->query("SHOW TABLES LIKE '{$tbl_safe}'");
        if (!$exists || $exists->num_rows === 0) {
            continue;
        }

        $sqlw = "SELECT id, registration_id, week_number
                 FROM `{$tbl_safe}`
                 WHERE registration_id IN ($placeholders)
                   AND final_score IS NOT NULL
                   AND week_number IN ($week_in_list)";
        $stmt = $conn->prepare($sqlw);
        if (!$stmt) {
            continue;
        }
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $rid = (int)$row['registration_id'];
            $wn = trim((string)($row['week_number'] ?? ''));
            $weekNum = 0;
            if ($wn !== '' && ctype_digit($wn)) {
                $weekNum = (int)$wn;
            } elseif (preg_match('/(\d+)/', $wn, $m)) {
                $weekNum = (int)$m[1];
            }
            if ($weekNum >= 1 && $weekNum <= 4) {
                if (!isset($weekly_completion_items[$rid])) {
                    $weekly_completion_items[$rid] = [];
                }
                $weekly_completion_items[$rid][] = [
                    'week' => $weekNum,
                    'type' => $typeKey,
                    'id' => (int)$row['id'],
                ];
            }
        }
        $stmt->close();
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
    SELECT u.id, COALESCE(NULLIF(TRIM(u.full_name),''), NULLIF(TRIM(REPLACE(REPLACE(SUBSTRING_INDEX(u.username,'@',1),'.',' '),'_',' ')),''), u.username) AS display_name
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

$view = $_GET['view'] ?? '';
$coord_view = $view === 'mentor' ? 'mentor' : ($view === 'past' ? 'past' : ($view === 'certificate' ? 'certificate' : 'interns'));
$dashboard_url = (rbac_session_effective_role() === 'Admin') ? 'admin_dashboard.php' : 'specialist_dashboard.php';

$cohort_has_only_completed = ($cohort_total_count > 0 && empty($interns));

require_once __DIR__ . '/includes/internship_certificate_settings.php';
$cert_program_options = internship_cert_get_program_options($conn);
$cert_general_defaults = internship_cert_get_general_defaults($conn);
$cert_text_defaults = internship_cert_get_text_defaults($conn);
$cert_options_textarea = implode("\n", $cert_program_options);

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

    <?php
    $coord_nav_active = 'coordinator';
    require __DIR__ . '/includes/internship_coordinator_sidebar.php';
    ?>
    <main class="flex-1 flex flex-col h-screen overflow-hidden">
<header class="bg-white/50 backdrop-blur-md z-10 relative p-6 flex justify-between items-center border-b border-slate-200 shadow-sm">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Internship Coordinator</h1>
                <p class="text-slate-500 text-sm mt-1">Manage interns, track progress, and issue completion certificates.</p>
            </div>
            </div>
        </header>
        <div class="px-6 pt-6 flex gap-2 border-b border-slate-200 bg-white/80 backdrop-blur-md">
            <a href="internship_coordinator.php?<?php echo htmlspecialchars(http_build_query(['batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>" class="px-5 py-3 rounded-t-xl font-semibold text-sm transition <?php echo $coord_view === 'interns' ? 'bg-white border text-amber-600 border-x-slate-200 border-t-slate-200 border-b-transparent relative top-[1px]' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-50 border border-transparent'; ?>">All Interns</a>
            <a href="internship_coordinator.php?<?php echo htmlspecialchars(http_build_query(['view' => 'past', 'batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>" class="px-5 py-3 rounded-t-xl font-semibold text-sm transition <?php echo $coord_view === 'past' ? 'bg-white border text-amber-600 border-x-slate-200 border-t-slate-200 border-b-transparent relative top-[1px]' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-50 border border-transparent'; ?>">Past Interns</a>
            <a href="internship_coordinator.php?<?php echo htmlspecialchars(http_build_query(['view' => 'mentor', 'batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>" class="px-5 py-3 rounded-t-xl font-semibold text-sm transition <?php echo $coord_view === 'mentor' ? 'bg-white border text-amber-600 border-x-slate-200 border-t-slate-200 border-b-transparent relative top-[1px]' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-50 border border-transparent'; ?>">Mentor Management</a>
            <a href="internship_coordinator.php?<?php echo htmlspecialchars(http_build_query(['view' => 'certificate', 'batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>" class="px-5 py-3 rounded-t-xl font-semibold text-sm transition <?php echo $coord_view === 'certificate' ? 'bg-white border text-amber-600 border-x-slate-200 border-t-slate-200 border-b-transparent relative top-[1px]' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-50 border border-transparent'; ?>">Certificate</a>
        </div>
        <div class="flex-1 overflow-auto p-6 bg-slate-50/50">
            <?php if ($coord_view === 'certificate'): ?>
            <div class="max-w-3xl mx-auto bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                    <h2 class="text-lg font-bold text-slate-800">Certificate</h2>
                    <p class="text-slate-500 text-sm mt-1">Edit the general internship certificate defaults. Options listed below appear in the <strong>Internship program</strong> dropdown when editing or issuing a certificate.</p>
                </div>
                <div class="p-6 space-y-6">
                    <?php if ($cert_settings_saved): ?>
                        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold">Certificate settings saved. They apply to all new certificate previews and emails.</div>
                    <?php endif; ?>
                    <?php if ($cert_settings_error !== ''): ?>
                        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm font-semibold"><?php echo htmlspecialchars($cert_settings_error); ?></div>
                    <?php endif; ?>
                    <form method="post" action="internship_coordinator.php?<?php echo htmlspecialchars(http_build_query(['view' => 'certificate', 'batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>" class="space-y-6">
                        <input type="hidden" name="internship_cert_settings_save" value="1">
                        <div>
                            <label for="internship_cert_program_options" class="block text-sm font-bold text-slate-700 mb-2">Internship program — dropdown options</label>
                            <p class="text-xs text-slate-500 mb-2">One option per line. The first line is the default option for new certificates.</p>
                            <textarea name="internship_cert_program_options" id="internship_cert_program_options" rows="8" class="w-full px-4 py-3 text-sm border border-slate-200 rounded-xl font-mono focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none"><?php echo htmlspecialchars($cert_options_textarea); ?></textarea>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label for="cert_general_coordinator" class="block text-sm font-bold text-slate-700 mb-2">Default coordinator name</label>
                                <input type="text" name="cert_general_coordinator" id="cert_general_coordinator" value="<?php echo htmlspecialchars($cert_general_defaults['coordinator_name']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                            </div>
                            <div>
                                <label for="cert_general_director" class="block text-sm font-bold text-slate-700 mb-2">Default director name</label>
                                <input type="text" name="cert_general_director" id="cert_general_director" value="<?php echo htmlspecialchars($cert_general_defaults['director_name']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                            </div>
                        </div>
                        <div class="border-t border-slate-100 pt-6">
                            <h3 class="text-sm font-bold text-slate-800 mb-3">Certificate text content</h3>
                            <p class="text-xs text-slate-500 mb-4">These values are used in certificate preview and certificate email globally.</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="cert_text_institution_title" class="block text-sm font-bold text-slate-700 mb-2">Institution title</label>
                                    <input type="text" name="cert_text_institution_title" id="cert_text_institution_title" value="<?php echo htmlspecialchars($cert_text_defaults['institution_title']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_watermark_text" class="block text-sm font-bold text-slate-700 mb-2">Watermark text</label>
                                    <input type="text" name="cert_text_watermark_text" id="cert_text_watermark_text" value="<?php echo htmlspecialchars($cert_text_defaults['watermark_text']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div class="md:col-span-2">
                                    <label for="cert_text_association_line" class="block text-sm font-bold text-slate-700 mb-2">Association line</label>
                                    <input type="text" name="cert_text_association_line" id="cert_text_association_line" value="<?php echo htmlspecialchars($cert_text_defaults['association_line']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div class="md:col-span-2">
                                    <label for="cert_text_address_line" class="block text-sm font-bold text-slate-700 mb-2">Address line</label>
                                    <input type="text" name="cert_text_address_line" id="cert_text_address_line" value="<?php echo htmlspecialchars($cert_text_defaults['address_line']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_certificate_title" class="block text-sm font-bold text-slate-700 mb-2">Certificate title</label>
                                    <input type="text" name="cert_text_certificate_title" id="cert_text_certificate_title" value="<?php echo htmlspecialchars($cert_text_defaults['certificate_title']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_certificate_subtitle" class="block text-sm font-bold text-slate-700 mb-2">Certificate subtitle</label>
                                    <input type="text" name="cert_text_certificate_subtitle" id="cert_text_certificate_subtitle" value="<?php echo htmlspecialchars($cert_text_defaults['certificate_subtitle']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_certify_line" class="block text-sm font-bold text-slate-700 mb-2">Certify line</label>
                                    <input type="text" name="cert_text_certify_line" id="cert_text_certify_line" value="<?php echo htmlspecialchars($cert_text_defaults['certify_line']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_completion_line" class="block text-sm font-bold text-slate-700 mb-2">Completion line</label>
                                    <input type="text" name="cert_text_completion_line" id="cert_text_completion_line" value="<?php echo htmlspecialchars($cert_text_defaults['completion_line']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_held_from_prefix" class="block text-sm font-bold text-slate-700 mb-2">Held-from prefix</label>
                                    <input type="text" name="cert_text_held_from_prefix" id="cert_text_held_from_prefix" value="<?php echo htmlspecialchars($cert_text_defaults['held_from_prefix']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_held_to_connector" class="block text-sm font-bold text-slate-700 mb-2">Held-to connector</label>
                                    <input type="text" name="cert_text_held_to_connector" id="cert_text_held_to_connector" value="<?php echo htmlspecialchars($cert_text_defaults['held_to_connector']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_milestone_heading" class="block text-sm font-bold text-slate-700 mb-2">Milestone heading</label>
                                    <input type="text" name="cert_text_milestone_heading" id="cert_text_milestone_heading" value="<?php echo htmlspecialchars($cert_text_defaults['milestone_heading']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_milestone_status_heading" class="block text-sm font-bold text-slate-700 mb-2">Milestone status heading</label>
                                    <input type="text" name="cert_text_milestone_status_heading" id="cert_text_milestone_status_heading" value="<?php echo htmlspecialchars($cert_text_defaults['milestone_status_heading']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_milestone_pre_label" class="block text-sm font-bold text-slate-700 mb-2">Pre-evaluation label</label>
                                    <input type="text" name="cert_text_milestone_pre_label" id="cert_text_milestone_pre_label" value="<?php echo htmlspecialchars($cert_text_defaults['milestone_pre_label']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_milestone_w1_label" class="block text-sm font-bold text-slate-700 mb-2">Weekly-1 label</label>
                                    <input type="text" name="cert_text_milestone_w1_label" id="cert_text_milestone_w1_label" value="<?php echo htmlspecialchars($cert_text_defaults['milestone_w1_label']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_milestone_w2_label" class="block text-sm font-bold text-slate-700 mb-2">Weekly-2 label</label>
                                    <input type="text" name="cert_text_milestone_w2_label" id="cert_text_milestone_w2_label" value="<?php echo htmlspecialchars($cert_text_defaults['milestone_w2_label']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_milestone_w3_label" class="block text-sm font-bold text-slate-700 mb-2">Weekly-3 label</label>
                                    <input type="text" name="cert_text_milestone_w3_label" id="cert_text_milestone_w3_label" value="<?php echo htmlspecialchars($cert_text_defaults['milestone_w3_label']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_milestone_w4_label" class="block text-sm font-bold text-slate-700 mb-2">Weekly-4 label</label>
                                    <input type="text" name="cert_text_milestone_w4_label" id="cert_text_milestone_w4_label" value="<?php echo htmlspecialchars($cert_text_defaults['milestone_w4_label']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_milestone_final_label" class="block text-sm font-bold text-slate-700 mb-2">Final milestone label</label>
                                    <input type="text" name="cert_text_milestone_final_label" id="cert_text_milestone_final_label" value="<?php echo htmlspecialchars($cert_text_defaults['milestone_final_label']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_coordinator_designation" class="block text-sm font-bold text-slate-700 mb-2">Coordinator designation</label>
                                    <input type="text" name="cert_text_coordinator_designation" id="cert_text_coordinator_designation" value="<?php echo htmlspecialchars($cert_text_defaults['coordinator_designation']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_director_designation" class="block text-sm font-bold text-slate-700 mb-2">Director designation</label>
                                    <input type="text" name="cert_text_director_designation" id="cert_text_director_designation" value="<?php echo htmlspecialchars($cert_text_defaults['director_designation']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                                <div>
                                    <label for="cert_text_seal_text" class="block text-sm font-bold text-slate-700 mb-2">Seal text (use new line if needed)</label>
                                    <textarea name="cert_text_seal_text" id="cert_text_seal_text" rows="2" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none"><?php echo htmlspecialchars($cert_text_defaults['seal_text']); ?></textarea>
                                </div>
                                <div>
                                    <label for="cert_text_issued_on_prefix" class="block text-sm font-bold text-slate-700 mb-2">Issued-on prefix</label>
                                    <input type="text" name="cert_text_issued_on_prefix" id="cert_text_issued_on_prefix" value="<?php echo htmlspecialchars($cert_text_defaults['issued_on_prefix']); ?>" class="w-full px-4 py-2.5 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-3 items-center">
                            <button type="submit" class="px-6 py-3 bg-amber-500 hover:bg-amber-600 text-white font-bold rounded-xl text-sm shadow-sm transition">Save certificate settings</button>
                        </div>
                    </form>
                </div>
            </div>
            <?php elseif ($coord_view === 'mentor'): ?>
            <div class="bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden">
                <div class="p-5 border-b border-slate-100 bg-slate-50/50">
                    <h2 class="text-lg font-bold text-slate-800">Mentor Management</h2>
                    <p class="text-slate-500 text-sm mt-1">Assign a mentor (Specialist) for each 6-working-day block. Use the <strong>bulk bar</strong> to set Week 1–4 globally, apply to selected interns, auto-rotate multiple rows, and <strong>save selected schedules</strong> in one request. Per-row Auto-Rotate and Save Schedule remain available.</p>
                    <div class="mt-4 flex flex-wrap items-end gap-3">
                        <div class="min-w-[140px]">
                            <label for="cohortMonthCoordMentor" class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Month</label>
                            <select id="cohortMonthCoordMentor" class="w-full bg-white border border-slate-200 text-slate-800 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                <?php for ($mi = 1; $mi <= 12; $mi++):
                                    $mv = str_pad((string) $mi, 2, '0', STR_PAD_LEFT);
                                ?>
                                    <option value="<?php echo htmlspecialchars($mv, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $mi === $cohort_sel_month ? ' selected' : ''; ?>><?php echo htmlspecialchars($cohort_month_labels[$mi] ?? $mv, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="min-w-[100px]">
                            <label for="cohortYearCoordMentor" class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Year</label>
                            <select id="cohortYearCoordMentor" class="w-full bg-white border border-slate-200 text-slate-800 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                <?php foreach ($cohort_years_sorted as $yy): ?>
                                    <option value="<?php echo (int) $yy; ?>"<?php echo (int) $yy === $cohort_sel_year ? ' selected' : ''; ?>><?php echo (int) $yy; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <p class="text-[10px] text-slate-400 self-end pb-2 max-w-xs">Interns who registered in this calendar month.</p>
                    </div>
                    <div class="mt-4 max-w-sm">
                        <div class="relative">
                            <label class="sr-only" for="mentorSearch">Search interns</label>
                            <span class="absolute inset-y-0 left-3 flex items-center text-slate-400">🔍</span>
                            <input type="text" id="mentorSearch" placeholder="Search by name, email, or phone..." class="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 text-slate-800 rounded-lg text-sm focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                        </div>
                    </div>
                </div>
                <?php
                if (!function_exists('ic_coord_mentor_options_html')) {
                    function ic_coord_mentor_options_html(array $specialists, $selected_id) {
                        $out = '<option value="">— Select —</option>';
                        foreach ($specialists as $s) {
                            $sid = (int) $s['id'];
                            $sel = ($sid > 0 && $sid === (int) $selected_id) ? ' selected' : '';
                            $out .= '<option value="' . $sid . '"' . $sel . '>' . htmlspecialchars($s['display_name']) . '</option>';
                        }
                        return $out;
                    }
                }
                $ic_mentor_global_opts = ic_coord_mentor_options_html($specialists, 0);
                $ic_spec_ids_for_js = array_values(array_filter(array_map(function ($s) {
                    return (int) ($s['id'] ?? 0);
                }, $specialists), function ($id) {
                    return $id > 0;
                }));
                ?>
                <div id="mentorBulkToast" class="fixed top-20 right-4 z-[100] max-w-sm rounded-xl border px-4 py-3 text-sm font-semibold shadow-lg pointer-events-none opacity-0 translate-y-2 transition-all duration-300 hidden" role="status" aria-live="polite"></div>
                <div class="mentor-global-action-bar sticky top-0 z-20 border-y border-amber-200/80 bg-gradient-to-r from-amber-50 via-white to-slate-50 px-4 py-4 shadow-md">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <h3 class="text-sm font-black text-slate-800 uppercase tracking-wider">Bulk selection &amp; global actions</h3>
                        <p class="text-[11px] text-slate-500 max-w-xl">Master checkbox affects <strong>visible rows only</strong> (search filter). Other actions use <strong>all checked rows</strong>.</p>
                    </div>
                    <div class="flex flex-wrap items-end gap-3 gap-y-3">
                        <div class="flex flex-col min-w-[140px]">
                            <label for="mentorGlobalW1" class="text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">Week 1</label>
                            <select id="mentorGlobalW1" class="mentor-global-select w-full bg-white border border-slate-300 text-slate-800 rounded-lg px-2 py-2 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none shadow-sm"><?php echo $ic_mentor_global_opts; ?></select>
                        </div>
                        <div class="flex flex-col min-w-[140px]">
                            <label for="mentorGlobalW2" class="text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">Week 2</label>
                            <select id="mentorGlobalW2" class="mentor-global-select w-full bg-white border border-slate-300 text-slate-800 rounded-lg px-2 py-2 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none shadow-sm"><?php echo $ic_mentor_global_opts; ?></select>
                        </div>
                        <div class="flex flex-col min-w-[140px]">
                            <label for="mentorGlobalW3" class="text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">Week 3</label>
                            <select id="mentorGlobalW3" class="mentor-global-select w-full bg-white border border-slate-300 text-slate-800 rounded-lg px-2 py-2 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none shadow-sm"><?php echo $ic_mentor_global_opts; ?></select>
                        </div>
                        <div class="flex flex-col min-w-[140px]">
                            <label for="mentorGlobalW4" class="text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">Week 4</label>
                            <select id="mentorGlobalW4" class="mentor-global-select w-full bg-white border border-slate-300 text-slate-800 rounded-lg px-2 py-2 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none shadow-sm"><?php echo $ic_mentor_global_opts; ?></select>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pt-1 border-t border-slate-200/80 sm:border-t-0 sm:pt-0 sm:pl-2 sm:border-l sm:border-slate-200">
                            <button type="button" id="mentorApplyGlobalBtn" class="inline-flex items-center justify-center px-3 py-2 rounded-lg text-xs font-bold bg-white border border-slate-300 text-slate-800 hover:bg-slate-50 shadow-sm transition-colors">Apply to selected</button>
                            <button type="button" id="mentorBulkAutoRotateBtn" class="inline-flex items-center justify-center px-3 py-2 rounded-lg text-xs font-bold bg-white border border-slate-300 text-slate-800 hover:bg-slate-50 shadow-sm transition-colors">Auto-rotate selected</button>
                            <button type="button" id="mentorBulkSaveBtn" class="inline-flex items-center justify-center px-4 py-2 rounded-lg text-xs font-black bg-amber-500 hover:bg-amber-600 text-white shadow-md border border-amber-600/30 transition-colors">Save selected schedules</button>
                            <input type="file" id="mentorImportFile" class="hidden" accept=".xlsx,.csv">
                            <button type="button" id="mentorImportBtn" class="inline-flex items-center justify-center px-3 py-2 rounded-lg text-xs font-bold bg-white border border-emerald-300 text-emerald-800 hover:bg-emerald-50 shadow-sm transition-colors">Import Mentor Allocation</button>
                            <a href="download_mentor_allocation_template.php?<?php echo htmlspecialchars(http_build_query(['batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>" class="inline-flex items-center justify-center px-3 py-2 rounded-lg text-xs font-bold bg-white border border-slate-300 text-slate-800 hover:bg-slate-50 shadow-sm transition-colors">Download Sample Template</a>
                        </div>
                    </div>
                </div>
                <div id="mentorImportPreview" class="hidden border-b border-emerald-200 bg-emerald-50/60 px-4 py-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-black text-slate-800 uppercase tracking-wider">Import preview</h3>
                            <p class="text-xs text-slate-600 mt-1">Review the populated Week 1-4 mentor fields below, fix any invalid names if needed, then save the imported assignments.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" id="mentorImportSaveBtn" class="inline-flex items-center justify-center px-4 py-2 rounded-lg text-xs font-black bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition-colors">Save imported assignments</button>
                            <button type="button" id="mentorImportClearBtn" class="inline-flex items-center justify-center px-3 py-2 rounded-lg text-xs font-bold bg-white border border-slate-300 text-slate-800 hover:bg-slate-50 shadow-sm transition-colors">Clear preview</button>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 md:grid-cols-5 gap-2 mt-4 text-xs" id="mentorImportSummary"></div>
                    <div id="mentorImportErrors" class="mt-3 space-y-2"></div>
                    <div class="mt-4 overflow-x-auto rounded-xl border border-emerald-200 bg-white max-h-64 overflow-y-auto">
                        <table class="w-full text-left text-xs whitespace-nowrap">
                            <thead class="bg-slate-50 text-slate-600 sticky top-0">
                                <tr>
                                    <th class="px-3 py-2">Row</th>
                                    <th class="px-3 py-2">Intern</th>
                                    <th class="px-3 py-2">Week 1</th>
                                    <th class="px-3 py-2">Week 2</th>
                                    <th class="px-3 py-2">Week 3</th>
                                    <th class="px-3 py-2">Week 4</th>
                                    <th class="px-3 py-2">Status</th>
                                </tr>
                            </thead>
                            <tbody id="mentorImportPreviewBody" class="divide-y divide-slate-100"></tbody>
                        </table>
                    </div>
                </div>
                <div class="overflow-x-auto max-h-[calc(100vh-20rem)] overflow-y-auto w-full custom-scrollbar block">
                    <table class="w-full text-left text-sm whitespace-nowrap" id="mentorMgmtTable">
                        <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200 sticky top-0 z-10 shadow-sm">
                            <tr>
                                <th class="p-3 w-12 text-center align-middle">
                                    <input type="checkbox" id="mentorMasterCheck" class="mentor-master-check h-4 w-4 rounded border-slate-300 text-amber-600 focus:ring-amber-500 cursor-pointer" title="Select / clear all visible rows (respects search)" aria-label="Select all visible interns">
                                </th>
                                <th class="p-4">Sl.no</th>
                                <th class="p-4">Intern Name &amp; Contact</th>
                                <th class="p-4">Week 1 (Days 1-6)</th>
                                <th class="p-4">Week 2 (Days 7-12)</th>
                                <th class="p-4">Week 3 (Days 13-18)</th>
                                <th class="p-4">Week 4 (Days 19-24)</th>
                                <th class="p-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="mentorTableBody" class="divide-y divide-slate-100">
                            <?php foreach ($interns as $idx => $i):
                                $rid = (int)$i['id'];
                                $ma = $mentor_assignments[$rid] ?? null;
                                $w1 = $ma ? (int)($ma['week_1_mentor_id'] ?? 0) : 0;
                                $w2 = $ma ? (int)($ma['week_2_mentor_id'] ?? 0) : 0;
                                $w3 = $ma ? (int)($ma['week_3_mentor_id'] ?? 0) : 0;
                                $w4 = $ma ? (int)($ma['week_4_mentor_id'] ?? 0) : 0;
                                $search_text = strtolower(($i['full_name'] ?? '') . ' ' . ($i['email'] ?? '') . ' ' . ($i['phone'] ?? ''));
                            ?>
                            <tr class="hover:bg-slate-50 transition-colors mentor-intern-row" data-search="<?php echo htmlspecialchars($search_text, ENT_QUOTES); ?>" data-reg-id="<?php echo $rid; ?>">
                                <td class="p-3 w-12 text-center align-middle">
                                    <input type="checkbox" class="mentor-row-check h-4 w-4 rounded border-slate-300 text-amber-600 focus:ring-amber-500 cursor-pointer" aria-label="Select for bulk actions">
                                </td>
                                <td class="p-4 text-slate-500 font-medium"><?php echo $idx + 1; ?></td>
                                <td class="p-4">
                                    <span class="font-bold text-slate-800"><?php echo htmlspecialchars($i['full_name']); ?></span>
                                    <br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['email']); ?></span>
                                    <?php if (!empty($i['phone'])): ?><br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['phone']); ?></span><?php endif; ?>
                                </td>
                                <td class="p-4">
                                    <select class="mentor-select w-full min-w-[130px] bg-white border border-slate-300 text-slate-800 rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none shadow-sm transition-shadow" data-week="1"><?php echo ic_coord_mentor_options_html($specialists, $w1); ?></select>
                                </td>
                                <td class="p-4">
                                    <select class="mentor-select w-full min-w-[130px] bg-white border border-slate-300 text-slate-800 rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none shadow-sm transition-shadow" data-week="2"><?php echo ic_coord_mentor_options_html($specialists, $w2); ?></select>
                                </td>
                                <td class="p-4">
                                    <select class="mentor-select w-full min-w-[130px] bg-white border border-slate-300 text-slate-800 rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none shadow-sm transition-shadow" data-week="3"><?php echo ic_coord_mentor_options_html($specialists, $w3); ?></select>
                                </td>
                                <td class="p-4">
                                    <select class="mentor-select w-full min-w-[130px] bg-white border border-slate-300 text-slate-800 rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none shadow-sm transition-shadow" data-week="4"><?php echo ic_coord_mentor_options_html($specialists, $w4); ?></select>
                                </td>
                                <td class="p-4 text-right whitespace-nowrap">
                                    <button type="button" class="auto-rotate-btn inline-block px-3 py-1.5 rounded-lg text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 transition-colors shadow-sm mr-2" data-reg-id="<?php echo $rid; ?>">Auto-Rotate</button>
                                    <button type="button" class="save-schedule-btn inline-block px-3 py-1.5 rounded-lg text-xs font-semibold bg-amber-500 hover:bg-amber-600 text-white shadow-sm transition-colors" data-reg-id="<?php echo $rid; ?>">Save Schedule</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($interns)): ?>
                            <tr>
                                <td colspan="8" class="p-12 text-center bg-slate-50/50">
                                    <?php if ($show_cohort_visibility_empty): ?>
                                        <div class="max-w-md mx-auto rounded-2xl border border-amber-200 bg-amber-50/80 px-6 py-8">
                                            <p class="text-slate-800 font-bold text-base">The intern batch for <span class="text-amber-700"><?php echo htmlspecialchars(formatInternCohortMonthLabel($selected_batch)); ?></span> will be visible starting on the 1st Monday of the month.</p>
                                            <p class="text-slate-600 text-sm mt-3">Cohort visibility begins <?php echo htmlspecialchars(formatFirstMondayOfCohortMonth($selected_batch)); ?>.</p>
                                        </div>
                                    <?php elseif ($cohort_has_only_completed): ?>
                                        <p class="text-slate-600 font-medium">No active interns in this cohort — all registered interns for this month have already received their certificate.</p>
                                    <?php else: ?>
                                        <p class="text-slate-500 font-medium">No interns registered for this cohort month.</p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <tr id="mentorNoMatchRow" class="hidden"><td colspan="8" class="p-8 text-center text-slate-500 font-medium bg-slate-50/50">No matching interns.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <script>
            (function() {
                var specialistIds = <?php echo json_encode($ic_spec_ids_for_js); ?>;
                var selectedMentorBatch = <?php echo json_encode($selected_batch); ?>;
                var importedMentorRegIds = [];
                function icMentorToast(msg, isError) {
                    var t = document.getElementById('mentorBulkToast');
                    if (!t) return;
                    t.textContent = msg;
                    t.classList.remove('hidden', 'opacity-0', 'translate-y-2', 'border-emerald-200', 'bg-emerald-50', 'text-emerald-900', 'border-rose-200', 'bg-rose-50', 'text-rose-900');
                    if (isError) {
                        t.classList.add('border-rose-200', 'bg-rose-50', 'text-rose-900');
                    } else {
                        t.classList.add('border-emerald-200', 'bg-emerald-50', 'text-emerald-900');
                    }
                    t.classList.remove('hidden');
                    requestAnimationFrame(function() {
                        t.classList.remove('opacity-0', 'translate-y-2');
                    });
                    clearTimeout(t._hideTimer);
                    t._hideTimer = setTimeout(function() {
                        t.classList.add('opacity-0', 'translate-y-2');
                        setTimeout(function() { t.classList.add('hidden'); }, 320);
                    }, 3800);
                }
                function getVisibleMentorRows() {
                    return Array.prototype.slice.call(document.querySelectorAll('.mentor-intern-row')).filter(function(tr) {
                        return tr.style.display !== 'none';
                    });
                }
                function getCheckedMentorRows() {
                    return Array.prototype.slice.call(document.querySelectorAll('.mentor-intern-row .mentor-row-check:checked')).map(function(cb) {
                        return cb.closest('tr');
                    }).filter(Boolean);
                }
                function setRowSelectedVisual(tr, on) {
                    if (!tr) return;
                    tr.classList.toggle('bg-blue-50/80', on);
                    tr.classList.toggle('ring-1', on);
                    tr.classList.toggle('ring-inset', on);
                    tr.classList.toggle('ring-blue-200/90', on);
                }
                function syncMentorMasterFromVisible() {
                    var master = document.getElementById('mentorMasterCheck');
                    if (!master) return;
                    var rows = getVisibleMentorRows();
                    var boxes = rows.map(function(tr) { return tr.querySelector('.mentor-row-check'); }).filter(Boolean);
                    var n = boxes.length;
                    var checked = boxes.filter(function(c) { return c.checked; }).length;
                    if (n === 0) {
                        master.checked = false;
                        master.indeterminate = false;
                        return;
                    }
                    if (checked === 0) {
                        master.checked = false;
                        master.indeterminate = false;
                    } else if (checked === n) {
                        master.checked = true;
                        master.indeterminate = false;
                    } else {
                        master.checked = false;
                        master.indeterminate = true;
                    }
                }
                function runAutoRotateOnRow(tr) {
                    var selects = tr.querySelectorAll('.mentor-select');
                    var ids = specialistIds.filter(function(id) { return id > 0; });
                    if (ids.length === 0) return;
                    var used = [];
                    var shuffled = ids.slice().sort(function() { return Math.random() - 0.5; });
                    var si = 0;
                    selects.forEach(function(sel) {
                        while (si < shuffled.length && used.indexOf(shuffled[si]) !== -1) si++;
                        if (si < shuffled.length) {
                            sel.value = String(shuffled[si]);
                            used.push(shuffled[si]);
                            si++;
                        }
                    });
                }
                function mentorEscapeHtml(value) {
                    return String(value == null ? '' : value)
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;')
                        .replace(/'/g, '&#039;');
                }
                function getMentorRowByRegId(regId) {
                    return document.querySelector('.mentor-intern-row[data-reg-id="' + String(regId).replace(/"/g, '\\"') + '"]');
                }
                function setMentorRowChecked(tr, on) {
                    if (!tr) return;
                    var cb = tr.querySelector('.mentor-row-check');
                    if (cb) cb.checked = !!on;
                    setRowSelectedVisual(tr, !!on);
                }
                function setMentorSelectValue(tr, week, mentorId) {
                    if (!tr) return;
                    var sel = tr.querySelector('.mentor-select[data-week="' + week + '"]');
                    if (!sel) return;
                    var val = mentorId ? String(mentorId) : '';
                    sel.value = val;
                    if (sel.value !== val) {
                        sel.value = '';
                    }
                }
                function collectMentorAssignmentsFromRows(rows) {
                    var assignments = [];
                    rows.forEach(function(tr) {
                        var rid = tr && tr.getAttribute('data-reg-id');
                        if (!rid) return;
                        var w1 = tr.querySelector('.mentor-select[data-week="1"]');
                        var w2 = tr.querySelector('.mentor-select[data-week="2"]');
                        var w3 = tr.querySelector('.mentor-select[data-week="3"]');
                        var w4 = tr.querySelector('.mentor-select[data-week="4"]');
                        assignments.push({
                            intern_id: parseInt(rid, 10),
                            week_1_mentor_id: w1 ? parseInt(w1.value, 10) || 0 : 0,
                            week_2_mentor_id: w2 ? parseInt(w2.value, 10) || 0 : 0,
                            week_3_mentor_id: w3 ? parseInt(w3.value, 10) || 0 : 0,
                            week_4_mentor_id: w4 ? parseInt(w4.value, 10) || 0 : 0
                        });
                    });
                    return assignments;
                }
                function mentorWeekPreviewCell(week, row, weekNumber) {
                    if (!week || week.status === 'blank') {
                        return '<span class="text-slate-400">Unassigned</span>';
                    }
                    if (week.status === 'valid') {
                        return '<span class="font-semibold text-emerald-800">' + mentorEscapeHtml(week.mentor_name || week.raw) + '</span>';
                    }
                    if (week.status === 'department_choice') {
                        var candidates = week.candidates || [];
                        var options = '<option value="">Choose S&amp;C mentor</option>' + candidates.map(function(candidate) {
                            return '<option value="' + mentorEscapeHtml(candidate.id) + '">' + mentorEscapeHtml(candidate.name) + '</option>';
                        }).join('');
                        return '<select class="mentor-import-candidate-select bg-white border border-amber-300 text-slate-800 rounded px-2 py-1 text-xs min-w-[160px]" data-reg-id="' + mentorEscapeHtml(row.intern_id || '') + '" data-week="' + mentorEscapeHtml(weekNumber) + '">' + options + '</select><div class="text-[10px] text-amber-700 mt-1">' + mentorEscapeHtml(week.message || 'Choose a mentor') + '</div>';
                    }
                    return '<span class="font-semibold text-rose-700">Invalid: ' + mentorEscapeHtml(week.raw) + '</span>';
                }
                function renderMentorImportPreview(data) {
                    var panel = document.getElementById('mentorImportPreview');
                    var summaryEl = document.getElementById('mentorImportSummary');
                    var errorsEl = document.getElementById('mentorImportErrors');
                    var body = document.getElementById('mentorImportPreviewBody');
                    if (!panel || !summaryEl || !errorsEl || !body) return;

                    var s = data.summary || {};
                    var summaryCards = [
                        ['Total rows processed', s.total_rows_processed || 0],
                        ['Successfully matched interns', s.successfully_matched_interns || 0],
                        ['Unmatched interns', s.unmatched_interns || 0],
                        ['Invalid mentor names', s.invalid_mentor_names || 0],
                        ['Successful assignments', s.successful_assignments || 0]
                    ];
                    summaryEl.innerHTML = summaryCards.map(function(card) {
                        return '<div class="rounded-lg border border-white/70 bg-white px-3 py-2 shadow-sm"><div class="text-[10px] font-bold uppercase text-slate-500">' + mentorEscapeHtml(card[0]) + '</div><div class="text-lg font-black text-slate-800">' + mentorEscapeHtml(card[1]) + '</div></div>';
                    }).join('');

                    var errorHtml = '';
                    if (data.unmatched_interns && data.unmatched_interns.length) {
                        errorHtml += '<div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"><div class="font-black mb-1">Unmatched interns</div>';
                        errorHtml += data.unmatched_interns.slice(0, 8).map(function(item) {
                            return '<div>Row ' + mentorEscapeHtml(item.row_number) + ': ' + mentorEscapeHtml(item.intern_name) + ' - ' + mentorEscapeHtml(item.message || 'Not found') + '</div>';
                        }).join('');
                        if (data.unmatched_interns.length > 8) errorHtml += '<div>+' + (data.unmatched_interns.length - 8) + ' more</div>';
                        errorHtml += '</div>';
                    }
                    if (data.invalid_mentors && data.invalid_mentors.length) {
                        errorHtml += '<div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-900"><div class="font-black mb-1">Invalid mentor names</div>';
                        errorHtml += data.invalid_mentors.slice(0, 8).map(function(item) {
                            return '<div>Row ' + mentorEscapeHtml(item.row_number) + ', Week ' + mentorEscapeHtml(item.week) + ': ' + mentorEscapeHtml(item.mentor_name) + ' - ' + mentorEscapeHtml(item.message || 'Invalid') + '</div>';
                        }).join('');
                        if (data.invalid_mentors.length > 8) errorHtml += '<div>+' + (data.invalid_mentors.length - 8) + ' more</div>';
                        errorHtml += '</div>';
                    }
                    errorsEl.innerHTML = errorHtml;

                    body.innerHTML = (data.preview_rows || []).map(function(row) {
                        var status = row.matched ? '<span class="text-emerald-700 font-bold">Matched</span>' : '<span class="text-amber-700 font-bold">' + mentorEscapeHtml(row.message || 'Not matched') + '</span>';
                        var weeks = row.weeks || {};
                        return '<tr>'
                            + '<td class="px-3 py-2 text-slate-500">' + mentorEscapeHtml(row.row_number || '') + '</td>'
                            + '<td class="px-3 py-2 font-semibold text-slate-800">' + mentorEscapeHtml(row.intern_name || row.excel_intern_name || '') + '</td>'
                            + '<td class="px-3 py-2">' + mentorWeekPreviewCell(weeks['1'], row, 1) + '</td>'
                            + '<td class="px-3 py-2">' + mentorWeekPreviewCell(weeks['2'], row, 2) + '</td>'
                            + '<td class="px-3 py-2">' + mentorWeekPreviewCell(weeks['3'], row, 3) + '</td>'
                            + '<td class="px-3 py-2">' + mentorWeekPreviewCell(weeks['4'], row, 4) + '</td>'
                            + '<td class="px-3 py-2">' + status + '</td>'
                            + '</tr>';
                    }).join('');
                    panel.classList.remove('hidden');
                }
                function applyMentorImportPreview(data) {
                    importedMentorRegIds = [];
                    (data.preview_rows || []).forEach(function(row) {
                        if (!row || !row.matched || !row.intern_id) return;
                        var tr = getMentorRowByRegId(row.intern_id);
                        if (!tr) return;
                        setMentorSelectValue(tr, 1, row.week_1_mentor_id || 0);
                        setMentorSelectValue(tr, 2, row.week_2_mentor_id || 0);
                        setMentorSelectValue(tr, 3, row.week_3_mentor_id || 0);
                        setMentorSelectValue(tr, 4, row.week_4_mentor_id || 0);
                        setMentorRowChecked(tr, true);
                        importedMentorRegIds.push(String(row.intern_id));
                    });
                    syncMentorMasterFromVisible();
                }
                function saveMentorAssignments(assignments, btn, busyText) {
                    if (!assignments || assignments.length === 0) {
                        icMentorToast('No valid rows to save.', true);
                        return;
                    }
                    var prev = btn ? btn.textContent : '';
                    if (btn) {
                        btn.disabled = true;
                        btn.textContent = busyText || 'Saving...';
                    }
                    fetch('ajax_save_bulk_mentors.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ assignments: assignments }),
                        credentials: 'same-origin'
                    })
                        .then(function(r) { return r.json(); })
                        .then(function(d) {
                            if (btn) {
                                btn.disabled = false;
                                btn.textContent = prev;
                            }
                            if (d.ok) icMentorToast(d.message || 'Schedules saved.', false);
                            else icMentorToast(d.message || 'Save failed.', true);
                        })
                        .catch(function() {
                            if (btn) {
                                btn.disabled = false;
                                btn.textContent = prev;
                            }
                            icMentorToast('Request failed.', true);
                        });
                }

                var mentorSearch = document.getElementById('mentorSearch');
                if (mentorSearch) {
                    mentorSearch.addEventListener('input', function() {
                        var q = (this.value || '').trim().toLowerCase();
                        var visible = 0;
                        document.querySelectorAll('.mentor-intern-row').forEach(function(tr) {
                            var show = q === '' || (tr.getAttribute('data-search') || '').indexOf(q) !== -1;
                            tr.style.display = show ? '' : 'none';
                            if (show) visible++;
                        });
                        var nmr = document.getElementById('mentorNoMatchRow');
                        if (nmr) nmr.classList.toggle('hidden', visible > 0 || q === '');
                        syncMentorMasterFromVisible();
                    });
                }

                var master = document.getElementById('mentorMasterCheck');
                if (master) {
                    master.addEventListener('change', function() {
                        var v = this.checked;
                        getVisibleMentorRows().forEach(function(tr) {
                            var cb = tr.querySelector('.mentor-row-check');
                            if (cb) {
                                cb.checked = v;
                                setRowSelectedVisual(tr, v);
                            }
                        });
                        this.indeterminate = false;
                    });
                }

                var tbody = document.getElementById('mentorTableBody');
                if (tbody) {
                    tbody.addEventListener('change', function(e) {
                        if (e.target && e.target.classList.contains('mentor-row-check')) {
                            var tr = e.target.closest('tr');
                            setRowSelectedVisual(tr, e.target.checked);
                            syncMentorMasterFromVisible();
                        }
                    });
                }

                document.getElementById('mentorApplyGlobalBtn') && document.getElementById('mentorApplyGlobalBtn').addEventListener('click', function() {
                    var g1 = document.getElementById('mentorGlobalW1');
                    var g2 = document.getElementById('mentorGlobalW2');
                    var g3 = document.getElementById('mentorGlobalW3');
                    var g4 = document.getElementById('mentorGlobalW4');
                    var rows = getCheckedMentorRows();
                    if (rows.length === 0) {
                        icMentorToast('Select at least one intern (checkbox).', true);
                        return;
                    }
                    rows.forEach(function(tr) {
                        var s1 = tr.querySelector('.mentor-select[data-week="1"]');
                        var s2 = tr.querySelector('.mentor-select[data-week="2"]');
                        var s3 = tr.querySelector('.mentor-select[data-week="3"]');
                        var s4 = tr.querySelector('.mentor-select[data-week="4"]');
                        if (s1 && g1) s1.value = g1.value;
                        if (s2 && g2) s2.value = g2.value;
                        if (s3 && g3) s3.value = g3.value;
                        if (s4 && g4) s4.value = g4.value;
                    });
                    icMentorToast('Applied global Week 1–4 choices to ' + rows.length + ' row(s).', false);
                });

                document.getElementById('mentorBulkAutoRotateBtn') && document.getElementById('mentorBulkAutoRotateBtn').addEventListener('click', function() {
                    var rows = getCheckedMentorRows();
                    if (rows.length === 0) {
                        icMentorToast('Select at least one intern (checkbox).', true);
                        return;
                    }
                    rows.forEach(runAutoRotateOnRow);
                    icMentorToast('Auto-rotate applied to ' + rows.length + ' row(s).', false);
                });

                document.getElementById('mentorBulkSaveBtn') && document.getElementById('mentorBulkSaveBtn').addEventListener('click', function() {
                    var btn = this;
                    var rows = getCheckedMentorRows();
                    if (rows.length === 0) {
                        icMentorToast('Select at least one intern to save.', true);
                        return;
                    }
                    var assignments = [];
                    rows.forEach(function(tr) {
                        var rid = tr.getAttribute('data-reg-id');
                        if (!rid) return;
                        var w1 = tr.querySelector('.mentor-select[data-week="1"]');
                        var w2 = tr.querySelector('.mentor-select[data-week="2"]');
                        var w3 = tr.querySelector('.mentor-select[data-week="3"]');
                        var w4 = tr.querySelector('.mentor-select[data-week="4"]');
                        assignments.push({
                            intern_id: parseInt(rid, 10),
                            week_1_mentor_id: w1 ? parseInt(w1.value, 10) || 0 : 0,
                            week_2_mentor_id: w2 ? parseInt(w2.value, 10) || 0 : 0,
                            week_3_mentor_id: w3 ? parseInt(w3.value, 10) || 0 : 0,
                            week_4_mentor_id: w4 ? parseInt(w4.value, 10) || 0 : 0
                        });
                    });
                    if (assignments.length === 0) {
                        icMentorToast('No valid rows to save.', true);
                        return;
                    }
                    btn.disabled = true;
                    var prev = btn.textContent;
                    btn.textContent = 'Saving…';
                    fetch('ajax_save_bulk_mentors.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ assignments: assignments }),
                        credentials: 'same-origin'
                    })
                        .then(function(r) { return r.json(); })
                        .then(function(d) {
                            btn.disabled = false;
                            btn.textContent = prev;
                            if (d.ok) icMentorToast(d.message || 'Schedules saved.', false);
                            else icMentorToast(d.message || 'Save failed.', true);
                        })
                        .catch(function() {
                            btn.disabled = false;
                            btn.textContent = prev;
                            icMentorToast('Request failed.', true);
                        });
                });

                var importBtn = document.getElementById('mentorImportBtn');
                var importInput = document.getElementById('mentorImportFile');
                if (importBtn && importInput) {
                    importBtn.addEventListener('click', function() {
                        importInput.click();
                    });
                    importInput.addEventListener('change', function() {
                        var file = this.files && this.files[0] ? this.files[0] : null;
                        if (!file) return;
                        var fd = new FormData();
                        fd.append('mentor_allocation_file', file);
                        fd.append('batch', selectedMentorBatch);
                        importBtn.disabled = true;
                        var prev = importBtn.textContent;
                        importBtn.textContent = 'Importing...';
                        fetch('ajax_import_mentor_allocation.php', {
                            method: 'POST',
                            body: fd,
                            credentials: 'same-origin'
                        })
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                importBtn.disabled = false;
                                importBtn.textContent = prev;
                                importInput.value = '';
                                if (!d.ok) {
                                    icMentorToast(d.message || 'Import failed.', true);
                                    return;
                                }
                                renderMentorImportPreview(d);
                                applyMentorImportPreview(d);
                                var matched = d.summary && d.summary.successfully_matched_interns ? d.summary.successfully_matched_interns : 0;
                                icMentorToast('Import preview ready. Populated ' + matched + ' matched row(s).', false);
                            })
                            .catch(function() {
                                importBtn.disabled = false;
                                importBtn.textContent = prev;
                                importInput.value = '';
                                icMentorToast('Import request failed.', true);
                            });
                    });
                }

                document.getElementById('mentorImportSaveBtn') && document.getElementById('mentorImportSaveBtn').addEventListener('click', function() {
                    var rows = importedMentorRegIds.map(function(id) {
                        return getMentorRowByRegId(id);
                    }).filter(Boolean);
                    if (rows.length === 0) {
                        icMentorToast('Import a file with matched interns before saving.', true);
                        return;
                    }
                    saveMentorAssignments(collectMentorAssignmentsFromRows(rows), this, 'Saving...');
                });

                document.getElementById('mentorImportClearBtn') && document.getElementById('mentorImportClearBtn').addEventListener('click', function() {
                    var panel = document.getElementById('mentorImportPreview');
                    if (panel) panel.classList.add('hidden');
                    importedMentorRegIds = [];
                    icMentorToast('Import preview cleared. Current table selections were left as-is.', false);
                });

                var importPreviewBody = document.getElementById('mentorImportPreviewBody');
                if (importPreviewBody) {
                    importPreviewBody.addEventListener('change', function(e) {
                        if (!e.target || !e.target.classList.contains('mentor-import-candidate-select')) {
                            return;
                        }
                        var regId = e.target.getAttribute('data-reg-id') || '';
                        var week = e.target.getAttribute('data-week') || '';
                        var tr = getMentorRowByRegId(regId);
                        if (!tr || !week) {
                            return;
                        }
                        setMentorSelectValue(tr, week, parseInt(e.target.value, 10) || 0);
                        setMentorRowChecked(tr, true);
                        if (importedMentorRegIds.indexOf(String(regId)) === -1) {
                            importedMentorRegIds.push(String(regId));
                        }
                        syncMentorMasterFromVisible();
                    });
                }

                document.querySelectorAll('.auto-rotate-btn').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        runAutoRotateOnRow(this.closest('tr'));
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
                                if (d.ok) icMentorToast('Schedule saved.', false);
                                else icMentorToast(d.message || 'Failed to save.', true);
                            })
                            .catch(function() {
                                el.disabled = false;
                                el.textContent = 'Save Schedule';
                                icMentorToast('Request failed.', true);
                            });
                    });
                });

                syncMentorMasterFromVisible();
            })();
            </script>
            <?php elseif ($coord_view === 'past'): ?>
            <div class="bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden">
                <div class="p-5 border-b border-slate-100 bg-slate-50/50">
                    <h2 class="text-lg font-bold text-slate-800">Past Interns</h2>
                    <p class="text-slate-500 text-sm mt-1">Interns whose internship certificates have already been issued.</p>
                    <div class="mt-4 flex flex-wrap items-end gap-3">
                        <div class="min-w-[140px]">
                            <label for="cohortMonthCoordPast" class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Month</label>
                            <select id="cohortMonthCoordPast" class="w-full bg-white border border-slate-200 text-slate-800 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                <?php for ($mi = 1; $mi <= 12; $mi++):
                                    $mv = str_pad((string) $mi, 2, '0', STR_PAD_LEFT);
                                ?>
                                    <option value="<?php echo htmlspecialchars($mv, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $mi === $cohort_sel_month ? ' selected' : ''; ?>><?php echo htmlspecialchars($cohort_month_labels[$mi] ?? $mv, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="min-w-[100px]">
                            <label for="cohortYearCoordPast" class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Year</label>
                            <select id="cohortYearCoordPast" class="w-full bg-white border border-slate-200 text-slate-800 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                <?php foreach ($cohort_years_sorted as $yy): ?>
                                    <option value="<?php echo (int) $yy; ?>"<?php echo (int) $yy === $cohort_sel_year ? ' selected' : ''; ?>><?php echo (int) $yy; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <p class="text-[10px] text-slate-400 self-end pb-2 max-w-xs">Past interns from this registration month.</p>
                    </div>
                    <div class="mt-4 relative max-w-sm">
                        <label class="sr-only" for="coordPastSearch">Search past interns</label>
                        <span class="absolute inset-y-0 left-3 flex items-center text-slate-400">🔍</span>
                        <input type="text" id="coordPastSearch" placeholder="Search by name, email, phone, or college..." class="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 text-slate-800 rounded-lg text-sm focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                    </div>
                </div>
                <div class="overflow-x-auto max-h-[calc(100vh-20rem)] overflow-y-auto w-full custom-scrollbar block">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200 sticky top-0 z-10 shadow-sm">
                            <tr>
                                <th class="p-4">Sl.no</th>
                                <th class="p-4">Intern Name &amp; Contact</th>
                                <th class="p-4">Batch</th>
                                <th class="p-4">Certificate</th>
                                <th class="p-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($interns_past as $idx => $i):
                                $sl = $idx + 1;
                                $rid = (int)($i['id'] ?? 0);
                                $batch_code = trim($i['batch_code'] ?? '');
                                $batch_number = trim($i['batch_number'] ?? '');
                                $college = $i['college'] ?? '';
                                $searchText = strtolower(($i['full_name'] ?? '') . ' ' . ($i['email'] ?? '') . ' ' . ($i['phone'] ?? '') . ' ' . ($college ?? '') . ' ' . ($batch_code ?? ''));
                            ?>
                            <tr class="hover:bg-slate-50 transition-colors coord-past-intern-row" data-search="<?php echo htmlspecialchars($searchText, ENT_QUOTES); ?>">
                                <td class="p-4 text-slate-500 font-medium"><?php echo $sl; ?></td>
                                <td class="p-4">
                                    <span class="font-bold text-slate-800"><?php echo htmlspecialchars($i['full_name'] ?? ''); ?></span>
                                    <br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['email'] ?? ''); ?></span>
                                    <?php if (!empty($i['phone'])): ?>
                                        <br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['phone']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-4 text-slate-700 font-medium">
                                    <?php
                                        $batch_disp = $batch_code !== '' ? $batch_code : '—';
                                        if ($batch_number !== '' && $batch_number !== $batch_code) {
                                            echo htmlspecialchars($batch_disp);
                                        } else {
                                            echo htmlspecialchars($batch_disp);
                                        }
                                    ?>
                                </td>
                                <td class="p-4">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-600 border border-emerald-200 shadow-sm">Sent</span>
                                </td>
                                <td class="p-4 text-right whitespace-nowrap">
                                    <a href="internship_certificate_preview.php?<?php echo htmlspecialchars(http_build_query(['registration_id' => $rid, 'return_batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>" class="inline-block px-3 py-1.5 rounded-lg text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 transition-colors shadow-sm">
                                        View certificate
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>

                            <?php if (empty($interns_past)): ?>
                                <tr id="coordNoPastInternsRow">
                                    <td colspan="5" class="p-8 text-center text-slate-500 font-medium bg-slate-50/50">No past interns found.</td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($interns_past)): ?>
                                <tr id="coordNoPastMatchRow" class="hidden">
                                    <td colspan="5" class="p-8 text-center text-slate-500 font-medium bg-slate-50/50">No matching past interns.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php else: ?>
            <div class="bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden">
                <div class="p-5 border-b border-slate-100 bg-slate-50/50">
                    <h2 class="text-lg font-bold text-slate-800">All Interns</h2>
                    <p class="text-slate-500 text-sm mt-1">Certificate can be issued after 24 working days from each intern&apos;s <strong>registration date</strong> (Sundays excluded). Coordinator-declared holidays count as working days toward the 24. Certificate is sent by email.</p>
                    <div class="mt-4 flex flex-wrap items-end gap-3">
                        <div class="min-w-[140px]">
                            <label for="cohortMonthCoordInterns" class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Month</label>
                            <select id="cohortMonthCoordInterns" class="w-full bg-white border border-slate-200 text-slate-800 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                <?php for ($mi = 1; $mi <= 12; $mi++):
                                    $mv = str_pad((string) $mi, 2, '0', STR_PAD_LEFT);
                                ?>
                                    <option value="<?php echo htmlspecialchars($mv, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $mi === $cohort_sel_month ? ' selected' : ''; ?>><?php echo htmlspecialchars($cohort_month_labels[$mi] ?? $mv, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="min-w-[100px]">
                            <label for="cohortYearCoordInterns" class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Year</label>
                            <select id="cohortYearCoordInterns" class="w-full bg-white border border-slate-200 text-slate-800 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm focus:ring-2 focus:ring-amber-500/30 focus:border-amber-400 outline-none">
                                <?php foreach ($cohort_years_sorted as $yy): ?>
                                    <option value="<?php echo (int) $yy; ?>"<?php echo (int) $yy === $cohort_sel_year ? ' selected' : ''; ?>><?php echo (int) $yy; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <p class="text-[10px] text-slate-400 self-end pb-2 max-w-xs">Interns who registered in this calendar month.</p>
                    </div>
                    <div class="mt-4 flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-3">
                        <div class="relative flex-1 min-w-[200px] max-w-sm">
                            <label class="sr-only" for="coordInternSearch">Search interns</label>
                            <span class="absolute inset-y-0 left-3 flex items-center text-slate-400">🔍</span>
                            <input type="text" id="coordInternSearch" placeholder="Search by name, email, or phone..." class="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 text-slate-800 rounded-lg text-sm focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm">
                        </div>
                        <a href="export_intern_coordinator_intern_names.php?<?php echo htmlspecialchars(http_build_query(['batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>"
                            class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-sm font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm border border-emerald-700/20 transition-colors whitespace-nowrap shrink-0">
                            <span aria-hidden="true">📊</span> Export Excel
                        </a>
                    </div>
                </div>
                <div class="overflow-x-auto max-h-[calc(100vh-20rem)] overflow-y-auto w-full custom-scrollbar block">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200 sticky top-0 z-10 shadow-sm">
                            <tr>
                                <th class="p-4">Sl.no</th>
                                <th class="p-4">Intern Name &amp; Contact</th>
                                <th class="p-4">Registration Date</th>
                                <th class="p-4">Attendance (Days Present)</th>
                                <th class="p-4">Assessment Result</th>
                                <th class="p-4">Completed Weekly Assessments</th>
                                <th class="p-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($interns as $idx => $i):
                                $sl = $idx + 1;
                                $rid = (int)$i['id'];
                                $progress = get_intern_progress_excluding_sundays_only(get_intern_certificate_period_start_date($i['reg_date'] ?? ''));
                                $total_days = $progress['total_days'];
                                $day_display = min($progress['days_elapsed'], $total_days);
                                $cert_done = !empty($i['certificate_issued']);
                                $can_issue = ($progress['days_elapsed'] >= $total_days && !$cert_done);
                                $present_days = (int)($attendance_counts[$rid] ?? 0);
                                $pre_marks = isset($i['pre_eval_marks']) && $i['pre_eval_marks'] !== null ? (int)$i['pre_eval_marks'] . ' / 20' : '—';
                                $pre_has_submission = isset($i['pre_eval_marks']) && $i['pre_eval_marks'] !== null;
                                $final_score = $i['final_score'] ?? null;
                                $final_total = isset($i['final_total_questions']) ? (int)$i['final_total_questions'] : 20;
                                $final_marks = $final_score !== null ? ((int)$final_score) . ' / ' . $final_total : '—';
                                $final_has_submission = ($final_score !== null);

                                $weekly_items = $weekly_completion_items[$rid] ?? [];
                                if (!empty($weekly_items)) {
                                    usort($weekly_items, function ($a, $b) {
                                        if ($a['week'] !== $b['week']) {
                                            return $a['week'] - $b['week'];
                                        }
                                        return strcmp($a['type'], $b['type']);
                                    });
                                }
                            ?>
                            <tr class="hover:bg-slate-50 transition-colors coord-intern-row" data-search="<?php echo htmlspecialchars(strtolower(($i['full_name'] ?? '') . ' ' . ($i['email'] ?? '') . ' ' . ($i['phone'] ?? '')), ENT_QUOTES); ?>">
                                <td class="p-4 text-slate-500 font-medium"><?php echo $sl; ?></td>
                                <td class="p-4">
                                    <span class="font-bold text-slate-800"><?php echo htmlspecialchars($i['full_name']); ?></span>
                                    <br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['email']); ?></span>
                                    <?php if (!empty($i['phone'])): ?><br><span class="text-slate-500 text-xs"><?php echo htmlspecialchars($i['phone']); ?></span><?php endif; ?>
                                </td>
                                <td class="p-4 text-slate-700 font-medium"><?php echo $i['reg_date'] ? date('M j, Y', strtotime($i['reg_date'])) : '—'; ?></td>
                                <td class="p-4 text-slate-700 font-medium"><?php echo $has_self_attendance ? $present_days . ' / ' . $total_attendance_days : '—'; ?></td>
                                <td class="p-4 text-slate-700 font-medium">
                                    <div>Pre: <?php if ($pre_has_submission): ?>
                                        <button type="button" class="ic-assess-score font-semibold text-amber-700 hover:text-amber-900 underline decoration-amber-400 underline-offset-2 cursor-pointer bg-transparent border-0 p-0 align-baseline" data-rid="<?php echo $rid; ?>" data-type="pre"><?php echo htmlspecialchars($pre_marks); ?></button>
                                    <?php else: ?>—<?php endif; ?></div>
                                    <div class="text-slate-500 text-xs mt-1">Final: <?php if ($final_has_submission): ?>
                                        <button type="button" class="ic-assess-score font-semibold text-amber-700 hover:text-amber-900 underline decoration-amber-400 underline-offset-2 cursor-pointer bg-transparent border-0 p-0 align-baseline" data-rid="<?php echo $rid; ?>" data-type="final"><?php echo htmlspecialchars($final_marks); ?></button>
                                    <?php else: ?>—<?php endif; ?></div>
                                </td>
                                <td class="p-4 text-slate-700 font-medium whitespace-normal align-top">
                                    <?php if (empty($weekly_items)): ?>
                                        —
                                    <?php else: ?>
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1.5 max-w-md">
                                            <?php foreach ($weekly_items as $wi):
                                                $wtype = $wi['type'];
                                                $wlabel = $weekly_completion_link_labels[$wtype] ?? $wtype;
                                                $wurl = 'coordinator_weekly_evaluation_view.php?' . http_build_query([
                                                    'registration_id' => $rid,
                                                    'type' => $wtype,
                                                    'id' => (int)$wi['id'],
                                                ], '', '&', PHP_QUERY_RFC3986);
                                            ?>
                                                <a href="<?php echo htmlspecialchars($wurl, ENT_QUOTES, 'UTF-8'); ?>" class="inline-flex items-center rounded-lg border border-amber-200 bg-amber-50/90 px-2.5 py-1 text-xs font-bold text-amber-900 hover:bg-amber-100 hover:border-amber-300 transition-colors shadow-sm">W<?php echo (int)$wi['week']; ?> · <?php echo htmlspecialchars($wlabel, ENT_QUOTES, 'UTF-8'); ?></a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="p-4 text-right whitespace-nowrap">
                                    <?php if ($cert_done): ?>
                                    <a href="internship_certificate_preview.php?<?php echo htmlspecialchars(http_build_query(['registration_id' => $rid, 'return_batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>" class="inline-block px-3 py-1.5 rounded-lg text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 transition-colors shadow-sm mr-2">View certificate</a>
                                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-600 border border-emerald-200 shadow-sm">Sent</span>
                                    <?php elseif ($can_issue): ?>
                                    <a href="internship_certificate_preview.php?<?php echo htmlspecialchars(http_build_query(['registration_id' => $rid, 'return_batch' => $selected_batch]), ENT_QUOTES, 'UTF-8'); ?>" class="inline-block px-3 py-1.5 rounded-lg text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 transition-colors shadow-sm mr-2">Preview</a>
                                    <button type="button" class="coord-issue-cert-btn inline-block px-3 py-1.5 rounded-lg text-xs font-semibold bg-amber-500 hover:bg-amber-600 disabled:bg-amber-300 text-white shadow-sm transition-colors" data-rid="<?php echo $rid; ?>" data-email="<?php echo htmlspecialchars($i['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">Issue &amp; send</button>
                                    <?php else: ?>
                                    <span class="inline-block px-3 py-1 rounded-full text-xs font-medium bg-slate-50 text-slate-600 border border-slate-200 shadow-sm">In Progress (Day <?php echo $day_display; ?> of <?php echo $total_days; ?>)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($interns)): ?>
                            <tr id="coordNoInternsRow">
                                <td colspan="7" class="p-12 text-center bg-slate-50/50">
                                    <?php if ($show_cohort_visibility_empty): ?>
                                        <div class="max-w-md mx-auto rounded-2xl border border-amber-200 bg-amber-50/80 px-6 py-8">
                                            <p class="text-slate-800 font-bold text-base">The intern batch for <span class="text-amber-700"><?php echo htmlspecialchars(formatInternCohortMonthLabel($selected_batch)); ?></span> will be visible starting on the 1st Monday of the month.</p>
                                            <p class="text-slate-600 text-sm mt-3">Cohort visibility begins <?php echo htmlspecialchars(formatFirstMondayOfCohortMonth($selected_batch)); ?>.</p>
                                        </div>
                                    <?php elseif ($cohort_has_only_completed): ?>
                                        <p class="text-slate-600 font-medium">No active interns in this cohort — all registered interns for this month have already received their certificate.</p>
                                    <?php else: ?>
                                        <p class="text-slate-500 font-medium">No interns registered for this cohort month.</p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <?php if (!empty($interns)): ?>
                            <tr id="coordNoMatchRow" class="hidden"><td colspan="7" class="p-8 text-center text-slate-500 font-medium bg-slate-50/50">No matching interns.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <div id="icAssessModal" class="fixed inset-0 z-[70] hidden" aria-hidden="true">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" id="icAssessModalBackdrop"></div>
        <div class="fixed inset-0 flex items-center justify-center p-4 pointer-events-none">
            <div class="pointer-events-auto bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-2xl max-h-[90vh] flex flex-col" role="dialog" aria-modal="true" aria-labelledby="icAssessModalTitle">
                <div class="flex items-start justify-between gap-4 p-5 border-b border-slate-100 shrink-0">
                    <div>
                        <h2 id="icAssessModalTitle" class="text-lg font-bold text-slate-800">Assessment answers</h2>
                        <p id="icAssessModalMeta" class="text-sm text-slate-500 mt-1"></p>
                    </div>
                    <button type="button" id="icAssessModalClose" class="text-slate-400 hover:text-slate-700 p-2 rounded-lg hover:bg-slate-100 text-xl leading-none" aria-label="Close">&times;</button>
                </div>
                <div id="icAssessModalBody" class="p-5 overflow-y-auto flex-1 min-h-0 text-sm text-slate-700 custom-scrollbar"></div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        function icEsc(s) {
            if (s == null) return '';
            return String(s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }
        function icNl2br(s) {
            return icEsc(s).replace(/\n/g, '<br>');
        }
        function icCloseAssessModal() {
            var m = document.getElementById('icAssessModal');
            if (m) {
                m.classList.add('hidden');
                m.setAttribute('aria-hidden', 'true');
            }
            document.body.style.overflow = '';
        }
        function icOpenAssessModal() {
            var m = document.getElementById('icAssessModal');
            if (m) {
                m.classList.remove('hidden');
                m.setAttribute('aria-hidden', 'false');
            }
            document.body.style.overflow = 'hidden';
        }
        function icRenderAssessDetail(data) {
            var body = document.getElementById('icAssessModalBody');
            var meta = document.getElementById('icAssessModalMeta');
            var titleEl = document.getElementById('icAssessModalTitle');
            if (!body || !meta || !titleEl) return;
            titleEl.textContent = data.assessment_title || 'Assessment';
            var metaParts = [];
            if (data.intern_name) metaParts.push(data.intern_name);
            if (data.score_label) metaParts.push('Score: ' + data.score_label);
            if (data.submitted_at) {
                try {
                    var d = new Date(data.submitted_at.replace(' ', 'T'));
                    if (!isNaN(d.getTime())) metaParts.push('Submitted: ' + d.toLocaleString());
                } catch (e) {
                    metaParts.push('Submitted: ' + data.submitted_at);
                }
            }
            meta.textContent = metaParts.join(' · ');

            var html = '';
            var sections = data.sections || [];
            for (var si = 0; si < sections.length; si++) {
                var sec = sections[si];
                html += '<div class="mb-6 last:mb-0">';
                html += '<h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-3 border-b border-slate-100 pb-2">' + icEsc(sec.title) + '</h3>';
                html += '<dl class="space-y-4">';
                var items = sec.items || [];
                for (var ii = 0; ii < items.length; ii++) {
                    var it = items[ii];
                    var right = it.is_correct;
                    var ddClass = right ? 'text-emerald-700' : 'text-rose-700';
                    var chosen = it.chosen || '';
                    var line = chosen ? (chosen + (it.chosen_label ? '. ' + it.chosen_label : '')) : '—';
                    if (!right && it.correct) line += ' (Correct: ' + it.correct + ')';
                    if (right && chosen) line += ' ✓';
                    html += '<div class="border-b border-slate-100 pb-3 last:border-0">';
                    html += '<dt class="text-slate-600 mb-1"><span class="font-semibold text-slate-800">' + icEsc(it.num) + '.</span> ' + icEsc(it.question) + '</dt>';
                    html += '<dd class="' + ddClass + ' font-medium">' + icEsc(line) + '</dd>';
                    html += '</div>';
                }
                html += '</dl></div>';
            }
            var subj = data.subjective || [];
            if (subj.length) {
                html += '<div class="mt-6 pt-6 border-t border-slate-200">';
                html += '<h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-3">Subjective</h3>';
                for (var sj = 0; sj < subj.length; sj++) {
                    var s = subj[sj];
                    html += '<div class="mb-4 last:mb-0">';
                    html += '<p class="text-slate-500 text-xs mb-1">' + icEsc(s.num) + '. ' + icEsc(s.prompt) + '</p>';
                    html += '<div class="bg-slate-50 border border-slate-100 rounded-xl p-3 text-slate-800">' + icNl2br(s.text || '—') + '</div>';
                    html += '</div>';
                }
                html += '</div>';
            }
            body.innerHTML = html || '<p class="text-slate-500">No answer details available.</p>';
        }
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.ic-assess-score');
            if (!btn) return;
            var rid = btn.getAttribute('data-rid');
            var typ = btn.getAttribute('data-type');
            if (!rid || !typ) return;
            var body = document.getElementById('icAssessModalBody');
            var meta = document.getElementById('icAssessModalMeta');
            var titleEl = document.getElementById('icAssessModalTitle');
            if (titleEl) titleEl.textContent = 'Loading…';
            if (meta) meta.textContent = '';
            if (body) body.innerHTML = '<p class="text-slate-500 py-8 text-center">Loading answers…</p>';
            icOpenAssessModal();
            var url = 'get_intern_coordinator_assessment_detail.php?registration_id=' + encodeURIComponent(rid) + '&type=' + encodeURIComponent(typ);
            fetch(url, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.ok) {
                        if (body) body.innerHTML = '<p class="text-rose-600">' + icEsc(data.message || 'Could not load answers.') + '</p>';
                        if (titleEl) titleEl.textContent = 'Error';
                        return;
                    }
                    icRenderAssessDetail(data);
                })
                .catch(function () {
                    if (body) body.innerHTML = '<p class="text-rose-600">Could not load answers.</p>';
                    if (titleEl) titleEl.textContent = 'Error';
                });
        });
        document.getElementById('icAssessModalClose') && document.getElementById('icAssessModalClose').addEventListener('click', icCloseAssessModal);
        document.getElementById('icAssessModalBackdrop') && document.getElementById('icAssessModalBackdrop').addEventListener('click', icCloseAssessModal);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                var m = document.getElementById('icAssessModal');
                if (m && !m.classList.contains('hidden')) icCloseAssessModal();
            }
        });
    })();
    </script>
    <script>
    (function() {
        var selectedBatch = <?php echo json_encode($selected_batch); ?>;
        function wireSearch(searchId, rowClass, noMatchId) {
            var searchEl = document.getElementById(searchId);
            var rows = document.querySelectorAll(rowClass);
            var noMatchRow = document.getElementById(noMatchId);
            if (!searchEl || rows.length === 0) return;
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

        wireSearch('coordInternSearch', '.coord-intern-row', 'coordNoMatchRow');
        wireSearch('coordPastSearch', '.coord-past-intern-row', 'coordNoPastMatchRow');

        document.querySelectorAll('.coord-issue-cert-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var rid = btn.getAttribute('data-rid') || '';
                var email = btn.getAttribute('data-email') || 'this intern';
                if (!rid) return;
                if (!confirm('Issue and send the internship certificate email to ' + email + '? This can only be done once.')) return;

                var originalText = btn.textContent;
                var fd = new FormData();
                fd.append('registration_id', rid);
                btn.disabled = true;
                btn.textContent = 'Sending...';

                fetch('api_internship_certificate_send.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) {
                        return r.text().then(function(text) {
                            try {
                                return JSON.parse(text);
                            } catch (e) {
                                return { ok: false, error: text ? text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim() : 'Request failed.' };
                            }
                        });
                    })
                    .then(function(data) {
                        if (data.ok) {
                            alert(data.message || 'Certificate emailed.');
                            window.location.href = 'internship_coordinator.php?batch=' + encodeURIComponent(selectedBatch);
                            return;
                        }
                        alert(data.error || data.message || 'Could not issue certificate.');
                        btn.disabled = false;
                        btn.textContent = originalText;
                    })
                    .catch(function() {
                        alert('Request failed.');
                        btn.disabled = false;
                        btn.textContent = originalText;
                    });
            });
        });

        function coordBatchFromMonthYear(monthEl, yearEl) {
            if (!monthEl || !yearEl) return '';
            return yearEl.value + '-' + monthEl.value;
        }
        function coordNavigateAllInternsCohort() {
            var m = document.getElementById('cohortMonthCoordInterns');
            var y = document.getElementById('cohortYearCoordInterns');
            var batch = coordBatchFromMonthYear(m, y);
            if (!batch) return;
            window.location.href = 'internship_coordinator.php?batch=' + encodeURIComponent(batch);
        }
        function coordNavigateMentorCohort() {
            var m = document.getElementById('cohortMonthCoordMentor');
            var y = document.getElementById('cohortYearCoordMentor');
            var batch = coordBatchFromMonthYear(m, y);
            if (!batch) return;
            window.location.href = 'internship_coordinator.php?view=mentor&batch=' + encodeURIComponent(batch);
        }
        function coordNavigatePastCohort() {
            var m = document.getElementById('cohortMonthCoordPast');
            var y = document.getElementById('cohortYearCoordPast');
            var batch = coordBatchFromMonthYear(m, y);
            if (!batch) return;
            window.location.href = 'internship_coordinator.php?view=past&batch=' + encodeURIComponent(batch);
        }
        var cmI = document.getElementById('cohortMonthCoordInterns');
        var cyI = document.getElementById('cohortYearCoordInterns');
        if (cmI) cmI.addEventListener('change', coordNavigateAllInternsCohort);
        if (cyI) cyI.addEventListener('change', coordNavigateAllInternsCohort);
        var cmM = document.getElementById('cohortMonthCoordMentor');
        var cyM = document.getElementById('cohortYearCoordMentor');
        if (cmM) cmM.addEventListener('change', coordNavigateMentorCohort);
        if (cyM) cyM.addEventListener('change', coordNavigateMentorCohort);
        var cmP = document.getElementById('cohortMonthCoordPast');
        var cyP = document.getElementById('cohortYearCoordPast');
        if (cmP) cmP.addEventListener('change', coordNavigatePastCohort);
        if (cyP) cyP.addEventListener('change', coordNavigatePastCohort);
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


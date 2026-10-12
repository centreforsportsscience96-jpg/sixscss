<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$role = trim((string) ($_SESSION['role'] ?? ''));
$user_id = (int) ($_SESSION['user_id'] ?? 0);
$report_id = (int) ($_GET['report_id'] ?? 0);
$source = trim((string) ($_GET['source'] ?? 'dashboard'));
$athlete_mode = in_array($role, ['Athlete', 'Visitor'], true);

if ($report_id <= 0) {
    header('Location: ' . ($athlete_mode ? 'athlete_dashboard.php?page=reports' : 'specialist_dashboard.php#specialist'));
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
report_edit_ensure_tables($conn);
report_edit_ensure_specialist_free_edit_column($conn, 'snc_session_reports');
dept_session_ensure_report_department_column($conn, 'snc_session_reports');

// Ensure snc_session_reports table exists and has all required columns
$snc_tbl_ok = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
if ($snc_tbl_ok && $snc_tbl_ok->num_rows > 0) {
    // Add missing columns if they don't exist
    $required_cols = [
        'training_type' => "VARCHAR(50) NULL COMMENT 'Strength, Power, Agility, Speed, Endurance, Recovery'",
        'duration_mins' => "INT NULL COMMENT 'Duration in minutes'",
        'session_rpe' => "INT NULL COMMENT 'Session RPE (1-10)'",
        'intensity' => "VARCHAR(80) NULL COMMENT 'Low / Moderate / High'",
        'fatigue_level' => "INT NULL COMMENT 'Fatigue level (1-10)'",
        'coach_notes' => "TEXT NULL COMMENT 'Coach notes and observations'",
        'performance_metrics' => "JSON NULL COMMENT 'Stores performance data and metrics'",
        'report_payload' => "LONGTEXT NULL COMMENT 'Full report snapshot as JSON'"
    ];
    
    foreach ($required_cols as $col_name => $col_def) {
        $col_check = $conn->query("SHOW COLUMNS FROM snc_session_reports LIKE '$col_name'");
        if (!$col_check || $col_check->num_rows === 0) {
            $conn->query("ALTER TABLE snc_session_reports ADD COLUMN $col_name $col_def");
        }
    }
}

$athlete_id = 0;
$can_edit_report = false;
$pending_edit_request = false;
$show_request_edit_access = false;
$back_url = 'specialist_dashboard.php#specialist';

if ($athlete_mode) {
    if ($user_id <= 0) {
        $conn->close();
        header('Location: login.html');
        exit;
    }
    $stmtReg = $conn->prepare("SELECT r.id FROM registrations r INNER JOIN users u ON LOWER(TRIM(COALESCE(r.email, ''))) = LOWER(TRIM(COALESCE(u.username, ''))) WHERE u.id = ? AND u.role IN ('Athlete', 'Visitor') AND LOWER(TRIM(COALESCE(r.category, ''))) IN ('athlete', 'special_athlete', 'visitor') AND (r.project_id IS NULL OR r.project_id = 0) ORDER BY r.reg_date DESC LIMIT 1");
    if (!$stmtReg) {
        $conn->close();
        header('Location: athlete_dashboard.php?page=reports');
        exit;
    }
    $stmtReg->bind_param('i', $user_id);
    $stmtReg->execute();
    $regRow = $stmtReg->get_result()->fetch_assoc();
    $stmtReg->close();
    $reg_id = (int) ($regRow['id'] ?? 0);
    if ($reg_id <= 0) {
        $conn->close();
        header('Location: athlete_dashboard.php?page=reports');
        exit;
    }

    $rq = $conn->prepare("
        SELECT sr.*,
               reg.full_name AS athlete_name,
               reg.phone, reg.email, reg.sport_type,
               reg.dob AS registration_dob,
               reg.gender AS registration_gender,
               reg.dominant_side AS registration_dominant_side,
               reg.level AS registration_level,
               s.full_name AS specialist_coach_name
        FROM snc_session_reports sr
        INNER JOIN registrations reg ON reg.id = sr.athlete_id
        LEFT JOIN staff s ON s.staff_id = sr.specialist_id
        WHERE sr.id = ? AND sr.athlete_id = ? AND sr.specialist_id IS NOT NULL AND sr.specialist_id > 0
        LIMIT 1
    ");
    $rq->bind_param('ii', $report_id, $reg_id);
    $rq->execute();
    $report = $rq->get_result()->fetch_assoc();
    $rq->close();
    if (!$report) {
        $conn->close();
        header('Location: athlete_dashboard.php?page=reports');
        exit;
    }
    $dept_name = '';
    $dept_id = (int) ($report['department_id'] ?? 0);
    if ($dept_id > 0) {
        $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
        if ($dq) {
            $dq->bind_param('i', $dept_id);
            $dq->execute();
            $dr = $dq->get_result()->fetch_assoc();
            $dq->close();
            $dept_name = trim((string) ($dr['name'] ?? ''));
        }
    }
    if ($dept_name === '') {
        if ((int) ($report['appointment_id'] ?? 0) > 0) {
            [, $dept_name] = dept_session_appointment_department($conn, (int) ($report['appointment_id'] ?? 0));
        }
    }
    if ($dept_name !== '' && !dept_session_kind_matches_name('snc', $dept_name)) {
        $conn->close();
        header('Location: athlete_dashboard.php?page=reports');
        exit;
    }

    $athlete_id = (int) ($report['athlete_id'] ?? 0);
    $spec_name = trim((string) ($report['specialist_coach_name'] ?? '')) !== ''
        ? (string) $report['specialist_coach_name']
        : 'Strength & conditioning coach';
    $back_url = 'athlete_dashboard.php?page=reports';

    $history = [];
    $hq = $conn->prepare('
        SELECT id, created_at, report_date, training_type
        FROM snc_session_reports
        WHERE athlete_id = ? AND specialist_id IS NOT NULL AND specialist_id > 0
        ORDER BY created_at DESC
    ');
    $hq->bind_param('i', $athlete_id);
    $hq->execute();
    $hs = $hq->get_result();
    while ($hs && ($h = $hs->fetch_assoc())) {
        $history[] = $h;
    }
    $hq->close();
    $conn->close();
} else {
    if (!rbac_user_is_specialist_equivalent($role)) {
        $conn->close();
        header('Location: login.html');
        exit;
    }

    $st = $conn->prepare("
        SELECT s.staff_id, s.full_name, COALESCE(d.name, s.department, '') AS dept_name
        FROM staff s
        INNER JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE u.id = ? AND u.role = 'Specialist'
        LIMIT 1
    ");
    $st->bind_param('i', $user_id);
    $st->execute();
    $spec = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$spec) {
        $conn->close();
        header('Location: specialist_dashboard.php#specialist');
        exit;
    }

    $staff_id = (int) ($spec['staff_id'] ?? 0);
    $spec_name = (string) ($spec['full_name'] ?? 'Specialist');
    $dept = strtolower(trim((string) ($spec['dept_name'] ?? '')));
    $is_snc_profile = false;
    foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
        if (dept_session_kind_matches_name('snc', (string) ($mapped_department['name'] ?? ''))) {
            $is_snc_profile = true;
            break;
        }
    }
    $is_snc_profile = $is_snc_profile || dept_session_kind_matches_name('snc', $dept);

    $rq = $conn->prepare("
        SELECT sr.*,
               reg.full_name AS athlete_name,
               reg.phone, reg.email, reg.sport_type,
               reg.dob AS registration_dob,
               reg.gender AS registration_gender,
               reg.dominant_side AS registration_dominant_side,
               reg.level AS registration_level
        FROM snc_session_reports sr
        INNER JOIN registrations reg ON reg.id = sr.athlete_id
        WHERE sr.id = ?
        LIMIT 1
    ");
    $rq->bind_param('i', $report_id);
    $rq->execute();
    $report = $rq->get_result()->fetch_assoc();
    $rq->close();
    if (!$report) {
        $conn->close();
        header('Location: specialist_dashboard.php#specialist');
        exit;
    }

    // Session-based: never infer department from the athlete's current allotment.
    // Use immutable report.department_id; otherwise derive from appointment.department_id.
    $report_dept_id = (int) ($report['department_id'] ?? 0);
    $dept_name = $report_dept_id > 0 ? dept_session_department_name_by_id($conn, $report_dept_id) : '';
    if ($dept_name === '' && (int)($report['appointment_id'] ?? 0) > 0) {
        [$report_dept_id, $dept_name] = dept_session_appointment_department($conn, (int)($report['appointment_id'] ?? 0));
    }
    $is_snc_report = $dept_name !== '' && dept_session_kind_matches_name('snc', $dept_name);
    if (!$is_snc_profile && !$is_snc_report) {
        $conn->close();
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }
    if ($dept_name !== '' && !dept_session_kind_matches_name('snc', $dept_name)) {
        $conn->close();
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }

    $is_report_owner = ((int) $report['specialist_id'] === $staff_id);
    $is_hod_report_view = dept_session_user_is_hod_of_department($conn, $user_id, $report_dept_id);
    if (!$is_report_owner && !$is_hod_report_view) {
        $conn->close();
        header('Location: specialist_dashboard.php#specialist');
        exit;
    }

    $athlete_id = (int) ($report['athlete_id'] ?? 0);
    $ctx_type = 'snc_session_report';
    $has_edit_grant_snc = report_edit_has_active_grant($conn, $user_id, $ctx_type, $report_id);
    $snc_free_used = (int) ($report['specialist_free_edit_used'] ?? 0);
    $can_edit_report = $is_report_owner && ($has_edit_grant_snc || $snc_free_used === 0);
    $pending_edit_request = report_edit_has_pending_request($conn, $user_id, $ctx_type, $report_id);
    $show_request_edit_access = $is_report_owner && !$can_edit_report && !$pending_edit_request;
    $back_url = 'snc_session_report.php?registration_id=' . $athlete_id . '&source=' . urlencode($source);

    $history = [];
    $hq = $conn->prepare('
        SELECT id, created_at, report_date, training_type
        FROM snc_session_reports
        WHERE athlete_id = ? AND specialist_id = ?
        ORDER BY created_at DESC
    ');
    $hq->bind_param('ii', $athlete_id, $staff_id);
    $hq->execute();
    $hs = $hq->get_result();
    while ($hs && ($h = $hs->fetch_assoc())) {
        $history[] = $h;
    }
    $hq->close();
    $conn->close();
}

$payload = [];
$raw = trim((string)($report['report_payload'] ?? ''));
if ($raw !== '') {
    $d = json_decode($raw, true);
    if (is_array($d)) {
        $payload = $d;
    }
}
$snc_decode_json_assoc = static function ($rawValue): array {
    if (!is_string($rawValue) || trim($rawValue) === '') {
        return [];
    }
    $decoded = json_decode($rawValue, true);
    return is_array($decoded) ? $decoded : [];
};
if (!isset($payload['training_type']) || $payload['training_type'] === '') {
    $payload['training_type'] = (string)($report['training_type'] ?? '');
}
if (!isset($payload['basic_report_date']) || $payload['basic_report_date'] === '') {
    $savedDate = trim((string)($report['report_date'] ?? ''));
    if ($savedDate === '') {
        $savedDate = substr((string)($report['created_at'] ?? ''), 0, 10);
    }
    if ($savedDate !== '') {
        $payload['basic_report_date'] = $savedDate;
    }
}
if (!isset($payload['duration_mins']) || $payload['duration_mins'] === '') {
    $payload['duration_mins'] = (string)(int)($report['duration_mins'] ?? 0);
}
if (!isset($payload['session_rpe']) || $payload['session_rpe'] === '') {
    $payload['session_rpe'] = (string)(int)($report['session_rpe'] ?? 0);
}
if (!isset($payload['session_load']) || $payload['session_load'] === '') {
    $payload['session_load'] = (string)(int)($report['session_load'] ?? 0);
}
if (!isset($payload['intensity'])) {
    $payload['intensity'] = (string)($report['intensity'] ?? '');
}
if (!isset($payload['coach_notes'])) {
    $payload['coach_notes'] = (string)($report['coach_notes'] ?? '');
}
if (!isset($payload['sleep_quality'])) {
    $payload['sleep_quality'] = (string)(int)($report['sleep_quality'] ?? 5);
}
if (!isset($payload['fatigue_level'])) {
    $payload['fatigue_level'] = (string)(int)($report['fatigue_level'] ?? 5);
}
if (!isset($payload['muscle_soreness'])) {
    $payload['muscle_soreness'] = (string)(int)($report['muscle_soreness'] ?? 5);
}
if (!isset($payload['wellness_sleep_duration']) || $payload['wellness_sleep_duration'] === '') {
    $payload['wellness_sleep_duration'] = (string)($report['sleep_duration'] ?? '');
}
if (!isset($payload['acwr_acute']) || $payload['acwr_acute'] === '') {
    $payload['acwr_acute'] = (string)($report['acute_workload'] ?? '');
}
if (!isset($payload['acwr_chronic']) || $payload['acwr_chronic'] === '') {
    $payload['acwr_chronic'] = (string)($report['chronic_workload'] ?? '');
}
if (!isset($payload['screen_deep_squat']) || $payload['screen_deep_squat'] === '') {
    $payload['screen_deep_squat'] = (string)($report['deep_squat'] ?? '');
}
if (!isset($payload['screen_pushup']) || $payload['screen_pushup'] === '') {
    $payload['screen_pushup'] = (string)($report['pushup'] ?? '');
}
if (!isset($payload['screen_fms']) || $payload['screen_fms'] === '') {
    $payload['screen_fms'] = (string)($report['fms_score'] ?? '');
}

$matchDates = $snc_decode_json_assoc($report['match_dates'] ?? '');
if (empty($payload['match_date']) && !empty($matchDates)) {
    $payload['match_date'] = array_values(array_map('strval', $matchDates));
}

$skillData = $snc_decode_json_assoc($report['skill_training_data'] ?? '');
if (!isset($payload['skill_training_type']) || $payload['skill_training_type'] === '') {
    $payload['skill_training_type'] = (string)($skillData['type'] ?? '');
}
if (!isset($payload['skill_duration_hours']) || $payload['skill_duration_hours'] === '') {
    $payload['skill_duration_hours'] = (string)($skillData['duration'] ?? '');
}
if (!isset($payload['skill_rpe_planned']) || $payload['skill_rpe_planned'] === '') {
    $payload['skill_rpe_planned'] = (string)($skillData['rpe_planned'] ?? '');
}
if (!isset($payload['skill_prpe']) || $payload['skill_prpe'] === '') {
    $payload['skill_prpe'] = (string)($skillData['rpe_perceived'] ?? '');
}

$scData = $snc_decode_json_assoc($report['sc_training_data'] ?? '');
if (!isset($payload['sc_training_type']) || $payload['sc_training_type'] === '') {
    $payload['sc_training_type'] = (string)($scData['type'] ?? '');
}
if (!isset($payload['sc_duration_hours']) || $payload['sc_duration_hours'] === '') {
    $payload['sc_duration_hours'] = (string)($scData['duration'] ?? '');
}
if (!isset($payload['sc_rpe_planned']) || $payload['sc_rpe_planned'] === '') {
    $payload['sc_rpe_planned'] = (string)($scData['rpe_planned'] ?? '');
}
if (!isset($payload['sc_prpe']) || $payload['sc_prpe'] === '') {
    $payload['sc_prpe'] = (string)($scData['rpe_perceived'] ?? '');
}

$exerciseLog = $snc_decode_json_assoc($report['exercise_log'] ?? '');
if (!empty($exerciseLog) && empty($payload['exercise_name'])) {
    $payload['exercise_name'] = [];
    $payload['exercise_sets'] = [];
    $payload['exercise_reps'] = [];
    $payload['exercise_load'] = [];
    $payload['exercise_rest'] = [];
    $payload['exercise_time'] = [];
    $payload['exercise_distance'] = [];
    foreach ($exerciseLog as $ex) {
        if (!is_array($ex)) {
            continue;
        }
        $payload['exercise_name'][] = (string)($ex['exercise_name'] ?? $ex['name'] ?? '');
        $payload['exercise_sets'][] = (string)($ex['sets'] ?? '');
        $payload['exercise_reps'][] = (string)($ex['reps'] ?? '');
        $payload['exercise_load'][] = (string)($ex['load'] ?? $ex['load_kg'] ?? '');
        $payload['exercise_rest'][] = (string)($ex['rest'] ?? $ex['rest_sec'] ?? '');
        $payload['exercise_time'][] = (string)($ex['time'] ?? $ex['time_seconds'] ?? '');
        $payload['exercise_distance'][] = (string)($ex['distance'] ?? $ex['distance_m'] ?? '');
    }
}
if (!empty($exerciseLog)) {
    foreach (['exercise_time' => 'time', 'exercise_distance' => 'distance'] as $field => $key) {
        if (!isset($payload[$field]) || !is_array($payload[$field])) {
            $payload[$field] = [];
        }
        foreach ($exerciseLog as $i => $ex) {
            if (!is_array($ex) || (isset($payload[$field][$i]) && trim((string)$payload[$field][$i]) !== '')) {
                continue;
            }
            $aliases = $key === 'time' ? ['time', 'time_seconds', 'time_sec'] : ['distance', 'distance_m', 'distance_meters'];
            foreach ($aliases as $alias) {
                if (isset($ex[$alias]) && trim((string)$ex[$alias]) !== '') {
                    $payload[$field][$i] = (string)$ex[$alias];
                    break;
                }
            }
        }
    }
}

$screeningMaps = [
    'upper_body_screening' => [
        'Upper Limb Flexibility' => ['right' => 'screen_ub_flex_r', 'left' => 'screen_ub_flex_l'],
        'Shoulder Internal Rotation' => ['right' => 'screen_sh_ir_r', 'left' => 'screen_sh_ir_l'],
        'Shoulder External Rotation' => ['right' => 'screen_sh_er_r', 'left' => 'screen_sh_er_l'],
    ],
    'lower_body_screening' => [
        'Single Leg Squat' => ['right' => 'screen_sls_r', 'left' => 'screen_sls_l'],
        'Weight Bearing Lunge Test' => ['right' => 'screen_wblt_r', 'left' => 'screen_wblt_l'],
        'Hamstrings Flexibility' => ['right' => 'screen_ham_r', 'left' => 'screen_ham_l'],
        'Quadriceps Flexibility' => ['right' => 'screen_quad_r', 'left' => 'screen_quad_l'],
        'Hip External Rotation' => ['right' => 'screen_hip_er_r', 'left' => 'screen_hip_er_l'],
        'Hip Internal Rotation' => ['right' => 'screen_hip_ir_r', 'left' => 'screen_hip_ir_l'],
        'Hip Extension' => ['right' => 'screen_hip_ext_r', 'left' => 'screen_hip_ext_l'],
        'Active SLR' => ['right' => 'screen_slr_r', 'left' => 'screen_slr_l'],
    ],
    'stability_screening' => [
        'Side Plank' => ['right' => 'screen_side_plank_r', 'left' => 'screen_side_plank_l'],
        'Stork Standing Balance Test' => ['right' => 'screen_stork_r', 'left' => 'screen_stork_l'],
    ],
];
foreach ($screeningMaps as $columnName => $fieldMap) {
    $screeningData = $snc_decode_json_assoc($report[$columnName] ?? '');
    foreach ($fieldMap as $label => $fieldNames) {
        $item = $screeningData[$label] ?? null;
        if (!is_array($item)) {
            continue;
        }
        if (!isset($payload[$fieldNames['right']]) || $payload[$fieldNames['right']] === '') {
            $payload[$fieldNames['right']] = (string)($item['right'] ?? '');
        }
        if (!isset($payload[$fieldNames['left']]) || $payload[$fieldNames['left']] === '') {
            $payload[$fieldNames['left']] = (string)($item['left'] ?? '');
        }
    }
}
$perf = $report['performance_metrics'] ?? '';
if (is_string($perf) && $perf !== '') {
    $pj = json_decode($perf, true);
    if (is_array($pj) && !empty($pj['exercises']) && empty($payload['exercise_name'])) {
        $payload['exercise_name'] = [];
        $payload['exercise_sets'] = [];
        $payload['exercise_reps'] = [];
        $payload['exercise_load'] = [];
        $payload['exercise_rest'] = [];
        $payload['exercise_time'] = [];
        $payload['exercise_distance'] = [];
        foreach ($pj['exercises'] as $ex) {
            $payload['exercise_name'][] = (string)($ex['exercise_name'] ?? $ex['name'] ?? '');
            $payload['exercise_sets'][] = (string)(int)($ex['sets'] ?? 0);
            $payload['exercise_reps'][] = (string)(int)($ex['reps'] ?? 0);
            $payload['exercise_load'][] = (string)($ex['load'] ?? '');
            $payload['exercise_rest'][] = (string)(int)($ex['rest'] ?? 0);
            $payload['exercise_time'][] = (string)($ex['time'] ?? $ex['time_seconds'] ?? '');
            $payload['exercise_distance'][] = (string)($ex['distance'] ?? $ex['distance_m'] ?? '');
        }
    }
}

$snc_merge_basic_from_reg = static function (string $v): string {
    return trim($v);
};
$dob_reg = trim((string)($report['registration_dob'] ?? ''));
if ($dob_reg !== '') {
    $ts = strtotime($dob_reg);
    if ($ts !== false) {
        $dob_reg = date('Y-m-d', $ts);
    }
}
$merge_pairs = [
    'basic_dob' => $dob_reg,
    'basic_gender' => $snc_merge_basic_from_reg((string)($report['registration_gender'] ?? '')),
    'basic_dominant_side' => $snc_merge_basic_from_reg((string)($report['registration_dominant_side'] ?? '')),
    'basic_competition_level' => $snc_merge_basic_from_reg((string)($report['registration_level'] ?? '')),
];
foreach ($merge_pairs as $pk => $pv) {
    $cur = isset($payload[$pk]) ? trim((string)$payload[$pk]) : '';
    if ($cur === '' && $pv !== '') {
        $payload[$pk] = $pv;
    }
}

$snc_athlete_prefill = [
    'id' => $athlete_id,
    'full_name' => (string)($report['athlete_name'] ?? ''),
    'phone' => (string)($report['phone'] ?? ''),
    'email' => (string)($report['email'] ?? ''),
    'sport_type' => (string)($report['sport_type'] ?? ''),
    'dob' => (string)($report['registration_dob'] ?? ''),
    'gender' => (string)($report['registration_gender'] ?? ''),
    'dominant_side' => (string)($report['registration_dominant_side'] ?? ''),
    'level' => (string)($report['registration_level'] ?? ''),
    'training_age_years' => isset($payload['basic_training_age']) ? (string)$payload['basic_training_age'] : '',
];
$snc_specialist_name = $spec_name;
$snc_assessment_readonly = !$can_edit_report;

require_once __DIR__ . '/includes/report_branding.php';
$report_branding = report_branding_load();

// ---- Print template data prep (mirrors physio_report_view.php's print layout/CSS) ----
if (!function_exists('snc_view_print_row')) {
    function snc_view_print_row(string $label, $value): string
    {
        if (is_array($value)) {
            $value = implode(', ', array_filter(array_map('strval', $value)));
        }
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        return '<tr><th>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</th><td>' . nl2br(htmlspecialchars($value, ENT_QUOTES, 'UTF-8')) . '</td></tr>';
    }
}
if (!function_exists('snc_view_print_rl_row')) {
    // One row for a left/right paired screening test, e.g. "Upper Limb Flexibility" -> "R: 5  |  L: 6".
    function snc_view_print_rl_row(string $label, $right, $left): string
    {
        $right = trim((string) $right);
        $left = trim((string) $left);
        if ($right === '' && $left === '') {
            return '';
        }
        $parts = [];
        if ($right !== '') {
            $parts[] = 'R: ' . $right;
        }
        if ($left !== '') {
            $parts[] = 'L: ' . $left;
        }
        return snc_view_print_row($label, implode('  |  ', $parts));
    }
}
if (!function_exists('snc_view_print_section')) {
    function snc_view_print_section(string $title, string $rows): string
    {
        if (trim($rows) === '') {
            return '';
        }
        return '<section class="print-section"><h3>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3><table class="print-table"><tbody>' . $rows . '</tbody></table></section>';
    }
}
if (!function_exists('snc_view_print_pair_section')) {
    // Two label/value pairs per row (e.g. Basic Information) instead of one — more compact on paper
    // than a single tall label/value column. Pairs are consumed two at a time; a leftover odd field
    // spans the full row width so its cell isn't left half-empty.
    function snc_view_print_pair_section(string $title, array $pairs): string
    {
        $rows = '';
        $count = count($pairs);
        for ($i = 0; $i < $count; $i += 2) {
            [$label1, $value1] = $pairs[$i];
            $value1 = is_array($value1) ? implode(', ', array_filter(array_map('strval', $value1))) : trim((string) $value1);
            if (!isset($pairs[$i + 1])) {
                if ($value1 === '') {
                    continue;
                }
                $rows .= '<tr><th>' . htmlspecialchars($label1, ENT_QUOTES, 'UTF-8') . '</th><td colspan="3">' . nl2br(htmlspecialchars($value1, ENT_QUOTES, 'UTF-8')) . '</td></tr>';
                continue;
            }
            [$label2, $value2] = $pairs[$i + 1];
            $value2 = is_array($value2) ? implode(', ', array_filter(array_map('strval', $value2))) : trim((string) $value2);
            if ($value1 === '' && $value2 === '') {
                continue;
            }
            $rows .= '<tr>'
                . '<th>' . htmlspecialchars($label1, ENT_QUOTES, 'UTF-8') . '</th><td>' . ($value1 !== '' ? nl2br(htmlspecialchars($value1, ENT_QUOTES, 'UTF-8')) : '—') . '</td>'
                . '<th>' . htmlspecialchars($label2, ENT_QUOTES, 'UTF-8') . '</th><td>' . ($value2 !== '' ? nl2br(htmlspecialchars($value2, ENT_QUOTES, 'UTF-8')) : '—') . '</td>'
                . '</tr>';
        }
        if (trim($rows) === '') {
            return '';
        }
        return '<section class="print-section"><h3>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3><table class="print-table print-table-2col"><tbody>' . $rows . '</tbody></table></section>';
    }
}

$print_report_date_raw = trim((string) ($payload['basic_report_date'] ?? $report['created_at'] ?? ''));
$print_report_date_fmt = $print_report_date_raw !== '' ? date('d M Y', strtotime($print_report_date_raw)) : '';
$print_branding_footer = trim((string) ($report_branding['footer'] ?? ''));
$print_branding_watermark = trim((string) ($report_branding['watermark'] ?? ''));

$print_age_str = '';
$dob_for_age = trim((string) ($payload['basic_dob'] ?? ''));
if ($dob_for_age !== '') {
    try {
        $print_age_str = (new DateTime())->diff(new DateTime($dob_for_age))->y . ' years';
    } catch (Exception $e) {
    }
}

$print_basic_pairs = [
    ['Athlete Name', $report['athlete_name'] ?? ''],
    ['Athlete ID', $athlete_id],
    ['Date of Birth', $payload['basic_dob'] ?? ''],
    ['Age', $print_age_str],
    ['Gender', $payload['basic_gender'] ?? ''],
    ['Phone', $report['phone'] ?? ''],
    ['Email', $report['email'] ?? ''],
    ['Sport', $report['sport_type'] ?? ''],
    ['Training Age (years)', $payload['basic_training_age'] ?? ''],
    ['Competition Level', $payload['basic_competition_level'] ?? ''],
    ['Dominant Side', $payload['basic_dominant_side'] ?? ''],
    ['Report Date', $print_report_date_fmt],
    ['Injury History', $payload['basic_injury_history'] ?? ''],
];

$print_session_pairs = [
    ['Training Type', $payload['training_type'] ?? ''],
    ['Duration (mins)', $payload['duration_mins'] ?? ''],
    ['Session RPE (1–10)', $payload['session_rpe'] ?? ''],
    ['Intensity', $payload['intensity'] ?? ''],
    ['Session Load (duration × RPE)', $payload['session_load'] ?? ''],
];

$print_training = snc_view_print_row('Season Phase', str_replace('_', ' ', (string) ($payload['periodization_phase'] ?? '')))
    . snc_view_print_row('Match Dates', $payload['match_date'] ?? [])
    . snc_view_print_row('Skill Training — Type', $payload['skill_training_type'] ?? '')
    . snc_view_print_row('Skill Training — Duration (hrs)', $payload['skill_duration_hours'] ?? '')
    . snc_view_print_row('Skill Training — RPE (Planned/Perceived)', trim((string) ($payload['skill_rpe_planned'] ?? '') . ' / ' . (string) ($payload['skill_prpe'] ?? ''), ' /'))
    . snc_view_print_row('S&C Training — Type', $payload['sc_training_type'] ?? '')
    . snc_view_print_row('S&C Training — Duration (hrs)', $payload['sc_duration_hours'] ?? '')
    . snc_view_print_row('S&C Training — RPE (Planned/Perceived)', trim((string) ($payload['sc_rpe_planned'] ?? '') . ' / ' . (string) ($payload['sc_prpe'] ?? ''), ' /'));

$print_wellness_pairs = [
    ['Sleep Duration (hours)', $payload['wellness_sleep_duration'] ?? ''],
    ['Sleep Quality (1–10)', $payload['sleep_quality'] ?? ''],
    ['Stress / Fatigue (1–10)', $payload['fatigue_level'] ?? ''],
    ['Soreness (1–10)', $payload['muscle_soreness'] ?? ''],
];

// ACWR is entered as a trio (acute/chronic feed a computed ratio) and defaults to 0.00 when the
// specialist never touched that section — a value of exactly 0 across all three is "not entered",
// not a real reading, so the whole section is omitted rather than showing a row of zeros.
$acwr_acute_val = (float) ($payload['acwr_acute'] ?? 0);
$acwr_chronic_val = (float) ($payload['acwr_chronic'] ?? 0);
$acwr_ratio_val = (float) ($report['acwr_ratio'] ?? 0);
$print_acwr = '';
if ($acwr_acute_val > 0 || $acwr_chronic_val > 0 || $acwr_ratio_val > 0) {
    $print_acwr = snc_view_print_row('Acute Workload', $acwr_acute_val)
        . snc_view_print_row('Chronic Workload', $acwr_chronic_val)
        . snc_view_print_row('ACWR Ratio', $acwr_ratio_val);
}

$print_screening = snc_view_print_row('Scapular Dyskinesia Test', $payload['screening_scapular'] ?? '')
    . snc_view_print_rl_row('Upper Limb Flexibility', $payload['screen_ub_flex_r'] ?? '', $payload['screen_ub_flex_l'] ?? '')
    . snc_view_print_rl_row('Shoulder Internal Rotation', $payload['screen_sh_ir_r'] ?? '', $payload['screen_sh_ir_l'] ?? '')
    . snc_view_print_rl_row('Shoulder External Rotation', $payload['screen_sh_er_r'] ?? '', $payload['screen_sh_er_l'] ?? '')
    . snc_view_print_row('Thoracic Rotation', $payload['screen_thor_rot'] ?? '')
    . snc_view_print_row('Sit And Reach Test', $payload['screen_sit_reach'] ?? '')
    . snc_view_print_rl_row('Single Leg Squat', $payload['screen_sls_r'] ?? '', $payload['screen_sls_l'] ?? '')
    . snc_view_print_rl_row('Weight Bearing Lunge Test', $payload['screen_wblt_r'] ?? '', $payload['screen_wblt_l'] ?? '')
    . snc_view_print_rl_row('Hamstrings Flexibility', $payload['screen_ham_r'] ?? '', $payload['screen_ham_l'] ?? '')
    . snc_view_print_rl_row('Quadriceps Flexibility', $payload['screen_quad_r'] ?? '', $payload['screen_quad_l'] ?? '')
    . snc_view_print_rl_row('Hip External Rotation', $payload['screen_hip_er_r'] ?? '', $payload['screen_hip_er_l'] ?? '')
    . snc_view_print_rl_row('Hip Internal Rotation', $payload['screen_hip_ir_r'] ?? '', $payload['screen_hip_ir_l'] ?? '')
    . snc_view_print_rl_row('Hip Extension', $payload['screen_hip_ext_r'] ?? '', $payload['screen_hip_ext_l'] ?? '')
    . snc_view_print_rl_row('Active SLR', $payload['screen_slr_r'] ?? '', $payload['screen_slr_l'] ?? '')
    . snc_view_print_row('Prone Plank', $payload['screen_prone_plank'] ?? '')
    . snc_view_print_rl_row('Side Plank', $payload['screen_side_plank_r'] ?? '', $payload['screen_side_plank_l'] ?? '')
    . snc_view_print_rl_row('Stork Standing Balance Test', $payload['screen_stork_r'] ?? '', $payload['screen_stork_l'] ?? '')
    . snc_view_print_row('Deep Squat', $payload['screen_deep_squat'] ?? '')
    . snc_view_print_row('Pushup', $payload['screen_pushup'] ?? '')
    . snc_view_print_row('FMS Score', $payload['screen_fms'] ?? '')
    . snc_view_print_row('Screening Summary', $payload['screening_summary'] ?? '');

$print_exercise_rows = '';
if (!empty($payload['exercise_name']) && is_array($payload['exercise_name'])) {
    foreach ($payload['exercise_name'] as $i => $exName) {
        $exName = trim((string) $exName);
        if ($exName === '') {
            continue;
        }
        $print_exercise_rows .= '<tr>'
            . '<td>' . htmlspecialchars($exName, ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) ($payload['exercise_sets'][$i] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) ($payload['exercise_reps'][$i] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) ($payload['exercise_load'][$i] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) ($payload['exercise_rest'][$i] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) ($payload['exercise_time'][$i] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) ($payload['exercise_distance'][$i] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
            . '</tr>';
    }
}

$print_other = snc_view_print_row('Coach Notes', $payload['coach_notes'] ?? '')
    . snc_view_print_row('Other Assessment Details', $payload['other_assessment_details'] ?? '');

$print_specialist_name = trim((string) ($payload['basic_therapist_name'] ?? '')) !== ''
    ? (string) $payload['basic_therapist_name']
    : (string) $spec_name;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SnC Report View</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .card-base {
            border-radius: 0.75rem;
            border: 1px solid #e2e8f0;
            background-color: #ffffff;
            padding: 1.5rem;
            position: relative;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }
        .card-title {
            margin-bottom: 1rem;
            font-size: 1.125rem;
            line-height: 1.75rem;
            font-weight: 600;
            color: #0f172a;
            border-bottom: 2px solid #f1f5f9;
            padding-bottom: 0.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .input-base {
            margin-top: 0.25rem;
            display: block;
            width: 100%;
            border-radius: 0.375rem;
            border: 1px solid #cbd5e1;
            padding: 0.5rem 0.75rem;
            font-size: 0.875rem;
            line-height: 1.25rem;
            color: #0f172a;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            transition: border-color 0.2s;
        }
        .input-base:focus {
            border-color: #0ea5e9;
            outline: 2px solid transparent;
            outline-offset: 2px;
            box-shadow: 0 0 0 1px #0ea5e9;
        }
        .input-base:disabled {
            background-color: #f8fafc;
            color: #64748b;
        }
        .input-base::placeholder {
            color: #94a3b8;
        }
        .select-base {
            margin-top: 0.25rem;
            display: block;
            width: 100%;
            border-radius: 0.375rem;
            border: 1px solid #cbd5e1;
            padding: 0.5rem 0.75rem;
            font-size: 0.875rem;
            line-height: 1.25rem;
            color: #0f172a;
            background-color: #ffffff;
            cursor: pointer;
        }
        .select-base:focus {
            border-color: #0ea5e9;
            outline: 0;
            box-shadow: 0 0 0 1px #0ea5e9;
        }
        .textarea-base {
            margin-top: 0.25rem;
            display: block;
            width: 100%;
            border-radius: 0.375rem;
            border: 1px solid #cbd5e1;
            padding: 0.5rem 0.75rem;
            font-size: 0.875rem;
            line-height: 1.25rem;
            color: #0f172a;
        }
        .textarea-base:focus {
            border-color: #0ea5e9;
            outline: 0;
            box-shadow: 0 0 0 1px #0ea5e9;
        }
        .btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border-radius: 0.375rem;
            background-color: #0284c7;
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            line-height: 1.25rem;
            font-weight: 600;
            color: #ffffff;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            transition: background-color 0.2s;
            border: none;
            cursor: pointer;
        }
        .btn-primary:hover {
            background-color: #0369a1;
        }
        .btn-secondary {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border-radius: 0.375rem;
            border: 1px solid #cbd5e1;
            background-color: #ffffff;
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            line-height: 1.25rem;
            font-weight: 500;
            color: #334155;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            transition: background-color 0.2s;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-secondary:hover {
            background-color: #f8fafc;
        }
        .btn-remove {
            color: #94a3b8;
            transition: color 0.2s, background-color 0.2s;
            padding: 0.25rem;
            border-radius: 0.375rem;
            background: transparent;
            border: none;
            cursor: pointer;
        }
        .btn-remove:hover {
            color: #ef4444;
            background-color: #fef2f2;
        }
        .form-label {
            display: block;
            font-size: 0.875rem;
            line-height: 1.25rem;
            font-weight: 500;
            color: #334155;
            margin-bottom: 0.25rem;
        }
        @keyframes fade-in { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in { animation: fade-in 0.3s ease-out forwards; }
        /* ---- Print template (mirrors physio_report_view.php's layout) ---- */
        #snc-print-template { display: none; }
        #snc-print-template { color: #0f172a; font-family: Arial, sans-serif; }
        #snc-print-template .print-page { background: #fff; max-width: 210mm; margin: 0 auto; padding: 16mm; position: relative; overflow: hidden; }
        /* "fixed" (not "absolute") is what makes this repeat cleanly on every printed page — an
           absolutely-positioned watermark is placed once against the whole flowing document, so on
           a multi-page report it lands wherever that midpoint happens to fall, often getting sliced
           in half right at a page break. "fixed" is repainted fresh on each physical page instead. */
        .print-watermark {
            position: fixed; inset: 0; display: flex; align-items: center; justify-content: center;
            text-align: center; font-size: 40px; font-weight: 900; line-height: 1.3; letter-spacing: 0.02em;
            transform: rotate(-30deg); color: rgba(15, 23, 42, 0.14);
            z-index: 0; pointer-events: none; user-select: none; white-space: nowrap;
        }
        #snc-print-template .print-section { position: relative; z-index: 2; }
        .print-brand-footer { margin-top: 14px; padding-top: 10px; border-top: 1px solid #e2e8f0; font-size: 10px; color: #64748b; text-align: center; position: relative; z-index: 2; white-space: pre-wrap; }
        .print-header { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 14px; }
        .print-header-branding { display: flex; align-items: center; gap: 12px; }
        .print-logo { max-height: 54px; max-width: 160px; object-fit: contain; display: block; }
        .print-header h1 { margin: 2px 0 4px; font-size: 16px; font-weight: 900; text-transform: uppercase; white-space: nowrap; }
        .print-header p, .print-meta { margin: 0; font-size: 11px; color: #475569; line-height: 1.5; }
        .print-kicker { color: #0369a1 !important; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
        .print-section { break-inside: avoid; margin: 0 0 12px; }
        .print-section h3 { margin: 0; padding: 8px 10px; background: #e2e8f0; color: #0f172a; font-size: 12px; font-weight: 900; text-transform: uppercase; border: 1px solid #cbd5e1; }
        .print-table { width: 100%; border-collapse: collapse; font-size: 11px; }
        .print-table th, .print-table td { border: 1px solid #cbd5e1; padding: 7px 8px; vertical-align: top; line-height: 1.45; }
        .print-table th { width: 32%; background: #f8fafc; text-align: left; }
        .print-table-2col th { width: 18%; }
        .print-table-2col td { width: 32%; }
        .print-signature { margin-top: 28px; display: flex; justify-content: flex-end; }
        .print-signature div { min-width: 220px; text-align: center; }
        .print-signature span { display: block; border-top: 1px solid #0f172a; margin-bottom: 8px; }
        .print-signature small { display: block; color: #64748b; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; margin-top: 2px; }
        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            body { background: #fff !important; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body > *:not(#snc-print-template) { display: none !important; }
            #snc-print-template { display: block !important; }
            #snc-print-template .print-page { max-width: none !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-50 antialiased text-slate-900 min-h-screen">
<div id="snc-print-grid" class="min-h-screen flex flex-col lg:flex-row">
    <aside class="w-full lg:w-80 lg:flex-shrink-0 border-b lg:border-b-0 lg:border-r border-slate-200 bg-white no-print">
        <div class="p-4 border-b border-slate-100">
            <h2 class="text-base font-bold text-slate-900">History</h2>
            <p class="text-xs text-slate-500 mt-1"><?php echo !empty($athlete_mode) ? 'Your strength &amp; conditioning session reports.' : 'Reports for this athlete under your account.'; ?></p>
        </div>
        <div class="p-4 space-y-3 max-h-[60vh] lg:max-h-[calc(100vh-5.5rem)] overflow-y-auto">
            <?php foreach ($history as $h): ?>
                <article class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                    <p class="text-xs font-bold text-sky-700 uppercase"><?php echo htmlspecialchars((string)$h['training_type']); ?></p>
                    <p class="text-[11px] text-slate-500"><?php echo htmlspecialchars((string) (!empty($h['report_date']) ? $h['report_date'] : $h['created_at'])); ?></p>
                    <div class="mt-2">
                        <a href="snc_report_view.php?report_id=<?php echo (int)$h['id']; ?>&amp;source=<?php echo urlencode($source); ?>"
                           class="inline-flex items-center px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-semibold">View report</a>
                        <?php if ((int)$h['id'] === $report_id): ?>
                            <span class="ml-2 text-[10px] font-bold text-emerald-700 uppercase">Current</span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </aside>

    <div class="flex-1 min-w-0 px-4 md:px-6 py-8 space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Strength &amp; Conditioning report</h1>
                <p class="text-sm text-slate-500">Report #<?php echo $report_id; ?> · <?php echo htmlspecialchars((string)$report['athlete_name']); ?></p>
            </div>
            <div class="flex items-center gap-2 flex-wrap no-print">
                <?php if ($show_request_edit_access): ?>
                    <button type="button" id="btnRequestEditAccess" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-sm font-bold">Request edit access</button>
                <?php elseif ($can_edit_report): ?>
                    <span class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-700 border border-emerald-300">Edit mode — save when done</span>
                <?php elseif ($pending_edit_request): ?>
                    <span class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-amber-100 text-amber-700 border border-amber-300">Edit request pending IT review</span>
                <?php endif; ?>
                <button type="button" id="btnPrintSncReport" class="btn-secondary"><i class="fas fa-print text-xs"></i> Print</button>
                <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="btn-secondary">Back</a>
            </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">
            <span class="font-semibold text-slate-800">Saved:</span> <?php echo htmlspecialchars((string)$report['created_at']); ?>
            · <span class="font-semibold text-slate-800">Type:</span> <?php echo htmlspecialchars((string)$report['training_type']); ?>
        </div>

        <section id="snc-report-section" class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            <div class="p-4 border-b border-slate-100">
                <h2 class="text-base font-bold text-slate-900"><?php echo $can_edit_report ? 'Edit report' : 'Read-only report'; ?></h2>
            </div>
            <div class="p-4 md:p-6">
                    <form id="sncViewForm" method="post" action="save_snc_report_edit.php">
                        <input type="hidden" name="report_id" value="<?php echo $report_id; ?>">
                        <input type="hidden" name="report_payload" id="snc-report-payload-field" value="">
                        <fieldset <?php echo !$can_edit_report ? 'disabled="disabled"' : ''; ?> class="block border-0 p-0 m-0 min-w-0">
                        <?php
                        // Form include renders its own hidden report_payload inside root — remove duplicate by not using inner hidden for POST.
                        // Override: include wraps payload in root; we need single payload field for save. Use outer hidden only.
                        ob_start();
                        include __DIR__ . '/includes/snc_assessment_form.inc.php';
                        $form_html = ob_get_clean();
                        $form_html = preg_replace('/<input[^>]*id="snc-report-payload-field"[^>]*>/i', '', $form_html, 1);
                        echo $form_html;
                        ?>
                        <?php if ($can_edit_report): ?>
                            <div class="flex justify-end pt-4 border-t border-slate-100 mt-6 no-print">
                                <button type="submit" class="btn-primary bg-emerald-600 hover:bg-emerald-700"><i class="fas fa-save text-xs"></i> Save report</button>
                            </div>
                        <?php endif; ?>
                        </fieldset>
                    </form>
                </div>
            </section>
        </div>
    </div>

    <div id="snc-print-template" aria-hidden="true">
        <div class="print-page">
            <?php if ($print_branding_watermark !== ''): ?>
                <div class="print-watermark" aria-hidden="true">
                    <?php echo nl2br(htmlspecialchars($print_branding_watermark, ENT_QUOTES, 'UTF-8')); ?>
                </div>
            <?php endif; ?>

            <div class="print-header">
                <div class="print-header-branding">
                    <?php if (!empty($report_branding['logo_url'])): ?>
                        <img src="<?php echo htmlspecialchars((string) $report_branding['logo_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="" class="print-logo">
                    <?php endif; ?>
                    <div>
                        <?php if (trim((string) ($report_branding['header'] ?? '')) !== ''): ?>
                            <p style="font-size:11px; font-weight:800; white-space:pre-wrap; margin:0;"><?php echo nl2br(htmlspecialchars((string) $report_branding['header'], ENT_QUOTES, 'UTF-8')); ?></p>
                        <?php else: ?>
                            <p class="print-kicker">ILit My Sport</p>
                        <?php endif; ?>
                        <h1>Strength &amp; Conditioning Report</h1>
                        <p>Report #<?php echo (int) $report_id; ?> · <?php echo htmlspecialchars((string) ($report['athlete_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                </div>
                <div class="print-meta" style="text-align:right;">
                    <p><strong>Athlete:</strong> <?php echo htmlspecialchars((string) ($report['athlete_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                    <p><strong>Specialist:</strong> <?php echo htmlspecialchars($print_specialist_name, ENT_QUOTES, 'UTF-8'); ?></p>
                    <p><strong>Report Date:</strong> <?php echo htmlspecialchars($print_report_date_fmt, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            </div>

            <?php
            echo snc_view_print_pair_section('Basic Information', $print_basic_pairs);
            echo snc_view_print_pair_section('Session Summary', $print_session_pairs);
            echo snc_view_print_section('Training Details', $print_training);
            echo snc_view_print_pair_section('Wellness Score', $print_wellness_pairs);
            echo snc_view_print_section('ACWR Monitoring', $print_acwr);
            echo snc_view_print_section('Injury Risk Screening', $print_screening);
            ?>

            <?php if ($print_exercise_rows !== ''): ?>
                <section class="print-section">
                    <h3>Exercise Log</h3>
                    <table class="print-table">
                        <thead>
                            <tr>
                                <th style="width:auto;">Exercise</th>
                                <th style="width:auto;">Sets</th>
                                <th style="width:auto;">Reps</th>
                                <th style="width:auto;">Load</th>
                                <th style="width:auto;">Rest</th>
                                <th style="width:auto;">Time</th>
                                <th style="width:auto;">Distance</th>
                            </tr>
                        </thead>
                        <tbody><?php echo $print_exercise_rows; ?></tbody>
                    </table>
                </section>
            <?php endif; ?>

            <?php echo snc_view_print_section('Notes', $print_other); ?>

            <div class="print-signature">
                <div>
                    <span></span>
                    <?php echo htmlspecialchars($print_specialist_name, ENT_QUOTES, 'UTF-8'); ?>
                    <small>Strength &amp; Conditioning Specialist</small>
                </div>
            </div>

            <div style="margin-top: 24px; font-size: 9px; color: #94a3b8; text-align: center;">
                Report date <?php echo htmlspecialchars($print_report_date_fmt, ENT_QUOTES, 'UTF-8'); ?> · Sports Science Engine — Strength &amp; Conditioning
            </div>

            <?php if ($print_branding_footer !== ''): ?>
                <div class="print-brand-footer">
                    <?php echo nl2br(htmlspecialchars($print_branding_footer, ENT_QUOTES, 'UTF-8')); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php include __DIR__ . '/includes/snc_assessment_workspace_scripts.php'; ?>
<script>
<?php
// Normalize payload keys for JavaScript compatibility
if (!empty($payload['match_dates']) && !isset($payload['match_date'])) {
    if (is_string($payload['match_dates'])) {
        $decoded = json_decode($payload['match_dates'], true);
        if (is_array($decoded)) {
            $payload['match_date'] = $decoded;
        }
    } elseif (is_array($payload['match_dates'])) {
        $payload['match_date'] = $payload['match_dates'];
    }
}
?>
const sncSavedPayload = <?php echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR); ?>;
const sncCanEdit = <?php echo $can_edit_report ? 'true' : 'false'; ?>;
const sncViewReadonly = <?php echo $snc_assessment_readonly ? 'true' : 'false'; ?>;

document.addEventListener('DOMContentLoaded', function () {
    var btnPrintSncReport = document.getElementById('btnPrintSncReport');
    if (btnPrintSncReport) {
        btnPrintSncReport.addEventListener('click', function () {
            window.print();
        });
    }
    if (typeof window.applySncAssessmentPayload === 'function') {
        window.applySncAssessmentPayload(sncSavedPayload);
    }
    var sectionsContainer = document.getElementById('sections-container');
    if (sectionsContainer) {
        sectionsContainer.querySelectorAll(':scope > [id^="section-"]').forEach(function (section) {
            section.classList.remove('hidden');
        });
    }
    if (sncViewReadonly) {
        var root = document.getElementById('snc-assessment-root');
        if (root) {
            root.querySelectorAll('input, select, textarea, button').forEach(function (el) {
                if (el.id === 'btnRequestEditAccess') return;
                if (el.type === 'button' || el.type === 'submit') {
                    el.classList.add('hidden');
                    return;
                }
                el.setAttribute('disabled', 'disabled');
            });
        }

        // Logic to hide fields with no data
        const hideEmptySncFields = () => {
            const root = document.getElementById('snc-assessment-root');
            if (!root) return;

            const isEmpty = (val) => {
                if (val === null || val === undefined) return true;
                const s = String(val).trim();
                // Relaxed check: 0 and 0.00 are considered data
                return s === '' || s === '-- Select --';
            };

            // 1. Hide empty input/select/textarea containers (non-table fields)
            root.querySelectorAll('input, select, textarea').forEach(el => {
                if (el.type === 'hidden' || el.id === 'snc-report-payload-field' || el.classList.contains('sr-only')) return;
                if (el.closest('table')) return;

                let val = el.value;
                if (el.tagName === 'SELECT' && (el.selectedIndex === 0 || el.selectedIndex === -1)) val = '';
                
                if (isEmpty(val)) {
                    // Find the closest grid cell or wrapper div to hide
                    const container = el.closest('div');
                    if (container && container !== root && !container.classList.contains('card-base') && !container.id.includes('section-')) {
                        container.classList.add('hidden');
                    }
                }
            });

            // 2. Hide empty table rows
            root.querySelectorAll('tr').forEach(tr => {
                const inputs = tr.querySelectorAll('input, select, textarea');
                if (inputs.length > 0) {
                    const hasData = Array.from(inputs).some(inp => {
                        let val = inp.value;
                        if (inp.tagName === 'SELECT' && (inp.selectedIndex === 0 || inp.selectedIndex === -1)) val = '';
                        return !isEmpty(val);
                    });
                    if (!hasData) {
                        tr.classList.add('hidden');
                    }
                }
            });

            // 3. Hide empty cards/sections
            root.querySelectorAll('.card-base').forEach(card => {
                // Check if card has any visible data-carrying elements
                const visibleInputs = card.querySelectorAll('input:not(.hidden), select:not(.hidden), textarea:not(.hidden)');
                const visibleRows = card.querySelectorAll('tr:not(.hidden)');
                let hasVisibleData = false;

                visibleInputs.forEach(el => {
                    if (el.classList.contains('sr-only')) return;
                    let val = el.value;
                    if (el.tagName === 'SELECT' && (el.selectedIndex === 0 || el.selectedIndex === -1)) val = '';
                    if (!isEmpty(val)) hasVisibleData = true;
                });
                
                if (visibleRows.length > 0) hasVisibleData = true;

                // Special check for PDF label
                const pdfLabel = card.querySelector('#snc-pdf-label');
                if (pdfLabel && !pdfLabel.textContent.includes('No PDF uploaded')) hasVisibleData = true;

                // Check for canvas (charts)
                const canvas = card.querySelector('canvas');
                if (canvas) {
                    // Wellness chart: if any values are > 0, it has data
                    const sd = parseFloat(document.getElementById('wellness-sleep-duration')?.value) || 0;
                    const sq = parseFloat(document.getElementById('wellness-sleep-quality')?.value) || 0;
                    const sl = parseFloat(document.getElementById('wellness-stress-level')?.value) || 0;
                    const ms = parseFloat(document.getElementById('wellness-soreness')?.value) || 0;
                    if (sd > 0 || sq > 0 || sl > 0 || ms > 0) hasVisibleData = true;
                }

                // If no visible data, hide the whole card (except Basic Information which usually has core ID/Name)
                if (!hasVisibleData && card.id !== 'section-basic' && card.id !== 'section-snc-signature') {
                    card.classList.add('hidden');
                }
            });

            // Hide the section visibility toggles container entirely in read-only mode
            const visibilityToggles = root.querySelector('.bg-white.border.border-slate-200.rounded-xl.p-4.no-print');
            if (visibilityToggles) visibilityToggles.classList.add('hidden');
        };

        // Run after a short delay to ensure all scripts have finished updating
        setTimeout(hideEmptySncFields, 200);
    }
});

(function () {
    var form = document.getElementById('sncViewForm');
    if (!form || !sncCanEdit) return;
    form.addEventListener('submit', function (e) {
        var payloadField = document.getElementById('snc-report-payload-field');
        if (payloadField && typeof window.collectSncAssessmentPayload === 'function') {
            payloadField.value = JSON.stringify(window.collectSncAssessmentPayload());
        }
    });
})();
</script>

<?php if ($show_request_edit_access): ?>
<div id="modalRequestEdit" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
    <div class="bg-white border border-slate-200 rounded-2xl max-w-lg w-full p-6 shadow-xl">
        <h3 class="text-lg font-black text-slate-900 mb-1">Request edit access</h3>
        <p class="text-xs text-slate-500 mb-4">IT will review your request and notify you on approval/decline.</p>
        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Subject</label>
        <input type="text" id="reqSubject" maxlength="255" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm mb-3" placeholder="Short title">
        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Description</label>
        <textarea id="reqDescription" rows="4" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm mb-4" placeholder="Why you need to edit this report"></textarea>
        <p id="reqErr" class="text-sm text-red-600 mb-2 hidden"></p>
        <div class="flex justify-end gap-2">
            <button type="button" id="reqCancel" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-semibold hover:bg-slate-50">Cancel</button>
            <button type="button" id="reqSubmit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-sm font-bold text-white">Request</button>
        </div>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('modalRequestEdit');
    var btn = document.getElementById('btnRequestEditAccess');
    var cancel = document.getElementById('reqCancel');
    var submit = document.getElementById('reqSubmit');
    var err = document.getElementById('reqErr');
    function openM() { modal.classList.remove('hidden'); err.classList.add('hidden'); }
    function closeM() { modal.classList.add('hidden'); }
    if (btn) btn.addEventListener('click', openM);
    if (cancel) cancel.addEventListener('click', closeM);
    if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) closeM(); });
    if (submit) submit.addEventListener('click', function () {
        err.classList.add('hidden');
        var fd = new FormData();
        fd.append('context_type', 'snc_session_report');
        fd.append('context_id', String(<?php echo $report_id; ?>));
        fd.append('subject', (document.getElementById('reqSubject').value || '').trim());
        fd.append('description', (document.getElementById('reqDescription').value || '').trim());
        fetch('api_report_edit_request.php', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.ok) { window.location.reload(); return; }
                err.textContent = d.message || 'Request failed.';
                err.classList.remove('hidden');
            })
            .catch(function () {
                err.textContent = 'Network error.';
                err.classList.remove('hidden');
            });
    });
})();
</script>
<?php endif; ?>
    <?php include __DIR__ . '/includes/floating_faq_roles.php'; ?>
</body>
</html>

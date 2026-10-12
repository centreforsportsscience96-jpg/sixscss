<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

mysqli_report(MYSQLI_REPORT_OFF);

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$report_id = (int)($_POST['report_id'] ?? 0);
$report_json = trim((string)($_POST['report_json'] ?? ''));
$subjective = trim((string)($_POST['subjective_notes'] ?? ''));
$objective = trim((string)($_POST['objective_notes'] ?? ''));
$assessment = trim((string)($_POST['assessment'] ?? ''));
$plan = trim((string)($_POST['plan_treatment_done'] ?? ''));
$payload = json_decode($report_json, true);
if (!is_array($payload)) {
    $payload = [];
}

if ($report_id <= 0) {
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
report_edit_ensure_tables($conn);
report_edit_physio_ensure_specialist_free_edit_column($conn);
dept_session_ensure_report_department_column($conn, 'physio_session_reports');

function physio_edit_ensure_report_columns(mysqli $conn): void
{
    $cols = [
        'report_date' => 'DATE NULL',
        'chief_complaints' => 'LONGTEXT NULL',
        'hopi' => 'TEXT NULL',
        'pain_location' => 'VARCHAR(255) NULL',
        'vas_score' => 'INT NULL',
        'pain_type' => 'VARCHAR(100) NULL',
        'interactive_pain_map_data' => 'LONGTEXT NULL',
        'aggravating_factors' => 'TEXT NULL',
        'relieving_factors' => 'TEXT NULL',
        'past_medical_history' => 'TEXT NULL',
        'past_surgical_history' => 'TEXT NULL',
        'relevant_history' => 'TEXT NULL',
        'ongoing_medications' => 'TEXT NULL',
        'history_document_path' => 'VARCHAR(255) NULL',
        'local_observation' => 'LONGTEXT NULL',
        'posture' => 'VARCHAR(255) NULL',
        'gait' => 'VARCHAR(255) NULL',
        'tenderness' => 'LONGTEXT NULL',
        'temperature' => 'VARCHAR(100) NULL',
        'edema' => 'VARCHAR(255) NULL',
        'neuro_reflexes' => 'LONGTEXT NULL',
        'neuro_dynamics' => 'LONGTEXT NULL',
        'muscle_tone_data' => 'LONGTEXT NULL',
        'balance_data' => 'LONGTEXT NULL',
        'coordination_data' => 'LONGTEXT NULL',
        'rom_data' => 'LONGTEXT NULL',
        'mmt_data' => 'LONGTEXT NULL',
        'joint_play' => 'VARCHAR(255) NULL',
        'accessory_joint_movement' => 'VARCHAR(255) NULL',
        'additional_exam_notes' => 'TEXT NULL',
        'special_tests' => 'TEXT NULL',
        'final_diagnosis' => 'VARCHAR(255) NULL',
        'patient_education' => 'LONGTEXT NULL',
        'treatment_notes' => 'TEXT NULL',
        'home_advice' => 'TEXT NULL',
        'referred_by' => 'VARCHAR(255) NULL',
        'differential_diagnosis' => 'TEXT NULL',
        'investigation_assessment' => 'TEXT NULL',
        'short_term_goals' => 'TEXT NULL',
        'long_term_goals' => 'TEXT NULL',
        'treatment_given' => 'TEXT NULL',
        'sessions_required' => 'INT NULL',
        'report_json' => 'LONGTEXT NULL',
    ];
    foreach ($cols as $col => $def) {
        $safe_col = $conn->real_escape_string($col);
        $check = $conn->query("SHOW COLUMNS FROM physio_session_reports LIKE '{$safe_col}'");
        if (!$check || $check->num_rows === 0) {
            $conn->query("ALTER TABLE physio_session_reports ADD COLUMN `{$safe_col}` {$def}");
        }
    }
}

physio_edit_ensure_report_columns($conn);

function physio_edit_report_columns(mysqli $conn): array
{
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM physio_session_reports");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $field = (string)($row['Field'] ?? '');
            if ($field !== '') {
                $cols[$field] = true;
            }
        }
    }
    return $cols;
}

$report_cols = physio_edit_report_columns($conn);

$st = $conn->prepare("
    SELECT s.staff_id, COALESCE(d.name, s.department, '') AS dept_name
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
$staff_id = (int)($spec['staff_id'] ?? 0);
$physio_mapped = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('physio', (string) ($mapped_department['name'] ?? ''))) {
        $physio_mapped = true;
        break;
    }
}
if (!$physio_mapped && !dept_session_kind_matches_name('physio', (string) ($spec['dept_name'] ?? ''))) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$select_rom = !empty($report_cols['rom_data']) ? 'pr.rom_data' : "'' AS rom_data";
$select_mmt = !empty($report_cols['mmt_data']) ? 'pr.mmt_data' : "'' AS mmt_data";
$select_department = !empty($report_cols['department_id']) ? 'pr.department_id' : '0 AS department_id';
$select_free_used = !empty($report_cols['specialist_free_edit_used']) ? 'pr.specialist_free_edit_used' : '0 AS specialist_free_edit_used';
$rq = $conn->prepare("
    SELECT pr.id, pr.case_id, pr.report_status, pr.appointment_id, {$select_department}, {$select_rom}, {$select_mmt}, {$select_free_used}, pc.athlete_id, pc.specialist_id
    FROM physio_session_reports pr
    INNER JOIN physio_cases pc ON pc.id = pr.case_id
    WHERE pr.id = ?
    LIMIT 1
");
if (!$rq) {
    error_log('save_physio_report_edit report select prepare failed: ' . $conn->error);
    $conn->close();
    header('Location: physio_report_view.php?report_id=' . $report_id . '&edit_error=select_prepare');
    exit;
}
$rq->bind_param('i', $report_id);
$rq->execute();
$report = $rq->get_result()->fetch_assoc();
$rq->close();
if (!$report) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$is_owner = ((int)$report['specialist_id'] === $staff_id);
$has_edit_grant = report_edit_has_active_grant($conn, $user_id, 'physio_session_report', $report_id);
if (!$is_owner && !$has_edit_grant) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$report_department_id = (int) ($report['department_id'] ?? 0);
$report_department_name = '';
if ($report_department_id > 0) {
    $report_department_name = dept_session_department_name_by_id($conn, $report_department_id);
}
if ($report_department_name === '' && (int)($report['appointment_id'] ?? 0) > 0) {
    [, $report_department_name] = dept_session_appointment_department($conn, (int)($report['appointment_id'] ?? 0));
}
if ($report_department_name !== '' && !dept_session_kind_matches_name('physio', $report_department_name)) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$has_edit_grant = report_edit_has_active_grant($conn, $user_id, 'physio_session_report', $report_id);
$specialist_free_edit_used = (int) ($report['specialist_free_edit_used'] ?? 0);
if (!$has_edit_grant && $specialist_free_edit_used !== 0) {
    $conn->close();
    header('Location: physio_report_view.php?report_id=' . $report_id);
    exit;
}

$chief_complaints = json_encode($payload['chief_complaints'] ?? []);
$local_observation = json_encode($payload['local_observation'] ?? []);
$tenderness = json_encode($payload['tenderness'] ?? []);
$interactive_pain_map_data = json_encode($payload['interactive_pain_map_data'] ?? []);
$neuro_reflexes = json_encode($payload['neuro_reflexes'] ?? []);
$neuro_dynamics = json_encode($payload['neuro_dynamics'] ?? []);
$muscle_tone_data = json_encode($payload['muscle_tone_data'] ?? []);
$balance_data = json_encode($payload['balance_data'] ?? []);
$coordination_data = json_encode($payload['coordination_data'] ?? []);
$rom_data_array = $payload['rom_data'] ?? [];
$mmt_data_array = $payload['mmt_data'] ?? [];
if (empty($rom_data_array)) {
    $existing_rom = json_decode((string)($report['rom_data'] ?? '[]'), true);
    $rom_data_array = is_array($existing_rom) ? $existing_rom : [];
}
if (empty($mmt_data_array)) {
    $existing_mmt = json_decode((string)($report['mmt_data'] ?? '[]'), true);
    $mmt_data_array = is_array($existing_mmt) ? $existing_mmt : [];
}
$rom_data = json_encode($rom_data_array);
$mmt_data = json_encode($mmt_data_array);
$patient_education = json_encode($payload['patient_education'] ?? []);

$report_date = (string)($payload['report_date'] ?? '');
$hopi = (string)($payload['hopi'] ?? '');
$pain_location = (string)($payload['pain_location'] ?? '');
$vas_score = (int)($payload['vas_score'] ?? 0);
$pain_type = (string)($payload['pain_type'] ?? '');
$aggravating_factors = (string)($payload['aggravating_factors'] ?? '');
$relieving_factors = (string)($payload['relieving_factors'] ?? '');
$past_medical_history = (string)($payload['past_medical_history'] ?? '');
$past_surgical_history = (string)($payload['past_surgical_history'] ?? '');
$relevant_history = (string)($payload['relevant_history'] ?? '');
$ongoing_medications = (string)($payload['ongoing_medications'] ?? '');
$history_document_path = (string)($payload['history_document_path'] ?? '');
$posture = (string)($payload['posture'] ?? '');
$gait = (string)($payload['gait'] ?? '');
$temperature = (string)($payload['temperature'] ?? '');
$edema = (string)($payload['edema'] ?? '');
$joint_play = (string)($payload['joint_play'] ?? '');
$accessory_joint_movement = (string)($payload['accessory_joint_movement'] ?? '');
$additional_exam_notes = (string)($payload['additional_exam_notes'] ?? '');
$special_tests = (string)($payload['special_tests'] ?? '');
$final_diagnosis = (string)($payload['final_diagnosis'] ?? '');
$treatment_notes = (string)($payload['treatment_notes'] ?? '');
$home_advice = (string)($payload['home_advice'] ?? '');
$referred_by = (string)($payload['referred_by'] ?? '');
$differential_diagnosis = (string)($payload['differential_diagnosis'] ?? '');
$investigation_assessment = (string)($payload['investigation_assessment'] ?? '');
$short_term_goals = (string)($payload['short_term_goals'] ?? '');
$long_term_goals = (string)($payload['long_term_goals'] ?? '');
$treatment_given = (string)($payload['treatment_given'] ?? '');
$sessions_required = isset($payload['sessions_required']) ? (int)$payload['sessions_required'] : 0;

$field_values = [
    'chief_complaints' => [$chief_complaints, 's'],
    'hopi' => [$hopi, 's'],
    'pain_location' => [$pain_location, 's'],
    'vas_score' => [$vas_score, 'i'],
    'pain_type' => [$pain_type, 's'],
    'interactive_pain_map_data' => [$interactive_pain_map_data, 's'],
    'aggravating_factors' => [$aggravating_factors, 's'],
    'relieving_factors' => [$relieving_factors, 's'],
    'past_medical_history' => [$past_medical_history, 's'],
    'past_surgical_history' => [$past_surgical_history, 's'],
    'relevant_history' => [$relevant_history, 's'],
    'ongoing_medications' => [$ongoing_medications, 's'],
    'history_document_path' => [$history_document_path, 's'],
    'local_observation' => [$local_observation, 's'],
    'posture' => [$posture, 's'],
    'gait' => [$gait, 's'],
    'tenderness' => [$tenderness, 's'],
    'temperature' => [$temperature, 's'],
    'edema' => [$edema, 's'],
    'neuro_reflexes' => [$neuro_reflexes, 's'],
    'neuro_dynamics' => [$neuro_dynamics, 's'],
    'muscle_tone_data' => [$muscle_tone_data, 's'],
    'balance_data' => [$balance_data, 's'],
    'coordination_data' => [$coordination_data, 's'],
    'rom_data' => [$rom_data, 's'],
    'mmt_data' => [$mmt_data, 's'],
    'joint_play' => [$joint_play, 's'],
    'accessory_joint_movement' => [$accessory_joint_movement, 's'],
    'additional_exam_notes' => [$additional_exam_notes, 's'],
    'special_tests' => [$special_tests, 's'],
    'final_diagnosis' => [$final_diagnosis, 's'],
    'patient_education' => [$patient_education, 's'],
    'treatment_notes' => [$treatment_notes, 's'],
    'home_advice' => [$home_advice, 's'],
    'referred_by' => [$referred_by, 's'],
    'differential_diagnosis' => [$differential_diagnosis, 's'],
    'investigation_assessment' => [$investigation_assessment, 's'],
    'short_term_goals' => [$short_term_goals, 's'],
    'long_term_goals' => [$long_term_goals, 's'],
    'treatment_given' => [$treatment_given, 's'],
    'sessions_required' => [$sessions_required, 'i'],
    'subjective_notes' => [$subjective, 's'],
    'objective_notes' => [$objective, 's'],
    'assessment' => [$assessment, 's'],
    'plan_treatment_done' => [$plan, 's'],
    'report_json' => [$report_json, 's'],
];
if ($report_date !== '') {
    $field_values = ['report_date' => [$report_date, 's']] + $field_values;
}

$set_parts = [];
$types = '';
$values = [];
foreach ($field_values as $col => $meta) {
    if (empty($report_cols[$col])) {
        continue;
    }
    $set_parts[] = '`' . str_replace('`', '``', $col) . '` = ?';
    $types .= $meta[1];
    $values[] = $meta[0];
}
if (!empty($report_cols['specialist_free_edit_used'])) {
    $set_parts[] = '`specialist_free_edit_used` = 1';
}
if (empty($set_parts)) {
    $conn->close();
    header('Location: physio_report_view.php?report_id=' . $report_id . '&edit_error=no_columns');
    exit;
}
$types .= 'i';
$values[] = $report_id;

$up = $conn->prepare("UPDATE physio_session_reports SET " . implode(', ', $set_parts) . " WHERE id = ?");
if (!$up) {
    error_log('save_physio_report_edit prepare failed: ' . $conn->error);
    $conn->close();
    header('Location: physio_report_view.php?report_id=' . $report_id . '&edit_error=save_prepare');
    exit;
}
$bind_args = [$types];
foreach ($values as $idx => $value) {
    $bind_args[] = &$values[$idx];
}
call_user_func_array([$up, 'bind_param'], $bind_args);
if (!$up->execute()) {
    error_log('save_physio_report_edit execute failed: ' . $up->error);
    $up->close();
    $conn->close();
    header('Location: physio_report_view.php?report_id=' . $report_id . '&edit_error=save_execute');
    exit;
}
$up->close();

if ($has_edit_grant) {
    report_edit_consume_grant($conn, $user_id, 'physio_session_report', $report_id);
}
$conn->close();

header('Location: physio_report_view.php?report_id=' . $report_id);
exit;


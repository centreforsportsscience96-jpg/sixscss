<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

header('Content-Type: application/json; charset=utf-8');

// Always return JSON (even on PHP fatals)
ob_start();
ini_set('display_errors', '0');
error_reporting(E_ALL);
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        while (ob_get_level() > 0) ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Request failed (server error).', 'error' => $err['message']]);
        return;
    }
    if (ob_get_level() > 0) ob_end_flush();
});

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$jsonBody = file_get_contents('php://input');
$in = json_decode($jsonBody, true);
if (!is_array($in)) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
    exit;
}

$case_id = (int)($in['case_id'] ?? 0);
$athlete_id = (int)($in['athlete_id'] ?? 0);
$requested_department_id = (int)($in['department_id'] ?? 0);
$appointment_id = (int)($in['appointment_id'] ?? 0);
$staff_id = (int)($_SESSION['staff_id'] ?? 0);

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');

if ($staff_id === 0) {
    $user_id = (int)($_SESSION['user_id'] ?? 0);
    if ($user_id > 0) {
        $st = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $user_id);
            $st->execute();
            $res = $st->get_result()->fetch_assoc();
            $staff_id = (int)($res['staff_id'] ?? 0);
            $st->close();
        }
    }
}

if ($case_id <= 0) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Missing Case ID']);
    exit;
}

dept_session_ensure_report_department_column($conn, 'physio_session_reports');
$physio_mapped = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('physio', (string)($mapped_department['name'] ?? ''))) {
        $physio_mapped = true;
        break;
    }
}
if (!$physio_mapped) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Only Physiotherapy specialists can access this report.']);
    exit;
}

// Validate active session ownership similarly to save.
if ($appointment_id <= 0) {
    $appointment_id = dept_session_find_appointment_id($conn, $athlete_id, $staff_id, '', '', $requested_department_id);
}
// Session-based: do not require current registrations allotment.
$ok_session = false;
$session_department_id = 0;
$session_department_name = '';
if ($appointment_id > 0) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'physio');
}
if (!$ok_session) {
    $ath_tmp = null;
    $cand = $conn->prepare("SELECT appointment_date, appointment_time FROM registrations WHERE id = ? LIMIT 1");
    if ($cand) {
        $cand->bind_param('i', $athlete_id);
        $cand->execute();
        $ath_tmp = $cand->get_result()->fetch_assoc() ?: null;
        $cand->close();
    }
    $d = trim((string)($ath_tmp['appointment_date'] ?? ''));
    $t = trim((string)($ath_tmp['appointment_time'] ?? ''));
    if ($d !== '' && $t !== '') {
        [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_allocation_kind($conn, $athlete_id, $staff_id, $d, $t, 'physio');
    }
}
if (!$ok_session) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'This active session is not assigned under Physiotherapy.']);
    exit;
}

// Fetch latest saved report for this athlete across all cases/specialists (any status) that has at least some content.
if ($athlete_id > 0) {
    $stmt = $conn->prepare("
        SELECT pr.*
        FROM physio_session_reports pr
        INNER JOIN physio_cases pc ON pc.id = pr.case_id
        WHERE pc.athlete_id = ?
        ORDER BY COALESCE(pr.report_date, pr.created_at) DESC
        LIMIT 1
    ");
    $stmt->bind_param("i", $athlete_id);
} else {
    $stmt = $conn->prepare("
        SELECT pr.*
        FROM physio_session_reports pr
        INNER JOIN physio_cases pc ON pc.id = pr.case_id
        WHERE pc.athlete_id = (SELECT athlete_id FROM physio_cases WHERE id = ? LIMIT 1)
        ORDER BY COALESCE(pr.report_date, pr.created_at) DESC
        LIMIT 1
    ");
    $stmt->bind_param("i", $case_id);
}
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$conn->close();

if (!$row) {
    echo json_encode(['success' => false, 'message' => 'No previous notes found for this case yet.']);
    exit;
}

// Prefer report_json if available (new saves).
$payload = [];
$rj_raw = (string)($row['report_json'] ?? '');
if (trim($rj_raw) !== '') {
    $decoded = json_decode($rj_raw, true);
    if (is_array($decoded)) $payload = $decoded;
}

// Backward compatibility: reconstruct payload from columns if report_json was empty.
if (!is_array($payload) || empty($payload)) {
    $decodeArr = function ($s) {
        $d = json_decode((string)$s, true);
        return is_array($d) ? $d : [];
    };
    $payload = [
        'report_date' => (string)($row['report_date'] ?? ''),
        'chief_complaints' => $decodeArr($row['chief_complaints'] ?? '[]'),
        'hopi' => (string)($row['hopi'] ?? ''),
        'past_medical_history' => (string)($row['past_medical_history'] ?? ''),
        'past_surgical_history' => (string)($row['past_surgical_history'] ?? ''),
        'relevant_history' => (string)($row['relevant_history'] ?? ''),
        'ongoing_medications' => (string)($row['ongoing_medications'] ?? ''),
        'history_document_path' => (string)($row['history_document_path'] ?? ''),
        'referred_by' => (string)($row['referred_by'] ?? ''),
        'pain_location' => (string)($row['pain_location'] ?? ''),
        'vas_score' => isset($row['vas_score']) ? (int)$row['vas_score'] : 0,
        'pain_type' => (string)($row['pain_type'] ?? ''),
        'aggravating_factors' => (string)($row['aggravating_factors'] ?? ''),
        'relieving_factors' => (string)($row['relieving_factors'] ?? ''),
        'interactive_pain_map_data' => $decodeArr($row['interactive_pain_map_data'] ?? '{}'),
        'local_observation' => $decodeArr($row['local_observation'] ?? '[]'),
        'posture' => (string)($row['posture'] ?? ''),
        'gait' => (string)($row['gait'] ?? ''),
        'tenderness' => $decodeArr($row['tenderness'] ?? '[]'),
        'temperature' => (string)($row['temperature'] ?? ''),
        'edema' => (string)($row['edema'] ?? ''),
        'neuro_reflexes' => $decodeArr($row['neuro_reflexes'] ?? '{}'),
        'neuro_dynamics' => $decodeArr($row['neuro_dynamics'] ?? '{}'),
        'muscle_tone_data' => $decodeArr($row['muscle_tone_data'] ?? '[]'),
        'balance_data' => $decodeArr($row['balance_data'] ?? '{}'),
        'coordination_data' => $decodeArr($row['coordination_data'] ?? '{}'),
        'rom_data' => $decodeArr($row['rom_data'] ?? '[]'),
        'mmt_data' => $decodeArr($row['mmt_data'] ?? '[]'),
        'joint_play' => (string)($row['joint_play'] ?? ''),
        'accessory_joint_movement' => (string)($row['accessory_joint_movement'] ?? ''),
        'additional_exam_notes' => (string)($row['additional_exam_notes'] ?? ''),
        'special_tests' => (string)($row['special_tests'] ?? ''),
        'final_diagnosis' => (string)($row['final_diagnosis'] ?? ''),
        'differential_diagnosis' => (string)($row['differential_diagnosis'] ?? ''),
        'investigation_assessment' => (string)($row['investigation_assessment'] ?? ''),
        'patient_education' => $decodeArr($row['patient_education'] ?? '[]'),
        'treatment_notes' => (string)($row['treatment_notes'] ?? ''),
        'home_advice' => (string)($row['home_advice'] ?? ''),
        'short_term_goals' => (string)($row['short_term_goals'] ?? ''),
        'long_term_goals' => (string)($row['long_term_goals'] ?? ''),
        'treatment_given' => (string)($row['treatment_given'] ?? ''),
        'sessions_required' => isset($row['sessions_required']) ? (int)$row['sessions_required'] : null,
    ];
}

echo json_encode([
    'success' => true,
    'message' => 'Previous notes loaded.',
    'report_id' => (int)($row['id'] ?? 0),
    'payload' => $payload
]);
?>


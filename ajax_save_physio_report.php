<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

header('Content-Type: application/json');

// Always return JSON (even on PHP fatals)
ob_start();
ini_set('display_errors', '0');
error_reporting(E_ALL);
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) header('Content-Type: application/json');
        while (ob_get_level() > 0) ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Save failed (server error).', 'error' => $err['message']]);
        return;
    }
    if (ob_get_level() > 0) ob_end_flush();
});

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');

$jsonBody = file_get_contents('php://input');
$payload = json_decode($jsonBody, true);

if (!$payload) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
    exit;
}

$case_id = (int)($payload['case_id'] ?? 0);
$athlete_id = (int)($payload['athlete_id'] ?? 0);
$appointment_id = (int)($payload['appointment_id'] ?? 0);
$requested_department_id = (int)($payload['department_id'] ?? 0);
$staff_id = (int)($_SESSION['staff_id'] ?? 0); // Assuming staff_id is in session, if not fallback
if ($staff_id === 0) {
    // Fallback: lookup staff_id if not in session
    $user_id = (int)$_SESSION['user_id'];
    $st = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    $st->bind_param("i", $user_id);
    $st->execute();
    $res = $st->get_result()->fetch_assoc();
    $staff_id = (int)($res['staff_id'] ?? 0);
    $st->close();
}

if ($case_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing Case ID']);
    exit;
}

// Fetch current case to check phase
$cs = $conn->prepare("SELECT physio_phase_step, current_phase, snc_referral_at FROM physio_cases WHERE id = ?");
$cs->bind_param("i", $case_id);
$cs->execute();
$case = $cs->get_result()->fetch_assoc();
$cs->close();

if (!$case) {
    echo json_encode(['success' => false, 'message' => 'Case not found']);
    exit;
}

dept_session_ensure_report_department_column($conn, 'physio_session_reports');
$physio_mapped = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('physio', (string) ($mapped_department['name'] ?? ''))) {
        $physio_mapped = true;
        break;
    }
}
if (!$physio_mapped) {
    echo json_encode(['success' => false, 'message' => 'Only Physiotherapy specialists can submit this report.']);
    exit;
}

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
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_allocation_history_kind($conn, $athlete_id, $staff_id, 'physio', $requested_department_id);
}
if (!$ok_session) {
    [$ok_history, $history_department_id, $history_department_name] = dept_session_authorize_history_kind($conn, $athlete_id, $staff_id, 'physio', $requested_department_id);
    if ($ok_history) {
        $ok_session = true;
        $session_department_id = (int)$history_department_id;
        $session_department_name = (string)$history_department_name;
    }
}
if (!$ok_session) {
    echo json_encode(['success' => false, 'message' => 'This active session is not assigned under Physiotherapy.']);
    exit;
}

$workflow = trim((string)($payload['workflow_action'] ?? 'draft'));
$status = ($workflow === 'draft') ? 'Draft' : 'Finalized';
$report_date = !empty($payload['report_date']) ? $payload['report_date'] : date('Y-m-d');

$phase_step_now = (int)($case['physio_phase_step'] ?? 1);

// Workflow Validation (from legacy logic)
$skip_insert = false;
$status_err = '';
if ($phase_step_now >= 5 && $status === 'Finalized') {
    $status_err = 'This treatment pathway is complete.';
    $skip_insert = true;
} elseif ($status === 'Finalized') {
    if ($workflow === 'initial_save' && $phase_step_now !== 1) {
        $status_err = 'Initial Assessment save is only available in Phase 1.';
        $skip_insert = true;
    } elseif ($workflow === 'move_to_final' && ($phase_step_now < 2 || $phase_step_now > 3)) {
        $status_err = 'Move to Final Phase is only available in Follow-up/Progress Notes.';
        $skip_insert = true;
    } elseif ($workflow === 'send_to_snc' && ($phase_step_now < 1 || $phase_step_now > 4)) {
        $status_err = 'Send to Strength & Conditioning is not valid for the current phase.';
        $skip_insert = true;
    } elseif ($workflow === 'complete_treatment' && $phase_step_now !== 4) {
        $status_err = 'Save & Complete Treatment is only available in Complete Treatment phase.';
        $skip_insert = true;
    } elseif ($workflow === 'complete_phase' && ($phase_step_now < 1 || $phase_step_now > 3)) {
        $status_err = 'Complete Phase is only available in Phases 1–3.';
        $skip_insert = true;
    }
}

if ($skip_insert) {
    echo json_encode(['success' => false, 'message' => $status_err]);
    exit;
}

// Prepare clinical data (Step 2 logic: json_encode arrays)
$chief_complaints = json_encode($payload['chief_complaints'] ?? []);
$local_observation = json_encode($payload['local_observation'] ?? []);
$tenderness = json_encode($payload['tenderness'] ?? []);
$rom_data = json_encode($payload['rom_data'] ?? []);
$mmt_data = json_encode($payload['mmt_data'] ?? []);
$patient_education = json_encode($payload['patient_education'] ?? []);

// New schema JSON blocks
$interactive_pain_map_data = json_encode($payload['interactive_pain_map_data'] ?? []);
$neuro_reflexes = json_encode($payload['neuro_reflexes'] ?? []);
$neuro_dynamics = json_encode($payload['neuro_dynamics'] ?? []);
$muscle_tone_data = json_encode($payload['muscle_tone_data'] ?? []);
$balance_data = json_encode($payload['balance_data'] ?? []);
$coordination_data = json_encode($payload['coordination_data'] ?? []);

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
$report_json = (string)($payload['report_json'] ?? '');

// Insert detailed report
$query = "INSERT INTO physio_session_reports (
    case_id, appointment_id, report_date, 
    chief_complaints, hopi, 
    pain_location, vas_score, pain_type, interactive_pain_map_data, aggravating_factors, relieving_factors,
    past_medical_history, past_surgical_history, relevant_history,
    ongoing_medications, history_document_path,
    local_observation, posture, gait,
    tenderness, temperature, edema, neuro_reflexes, neuro_dynamics, muscle_tone_data, balance_data, coordination_data,
    rom_data, mmt_data, joint_play, accessory_joint_movement, additional_exam_notes,
    special_tests, final_diagnosis,
    patient_education, treatment_notes, home_advice,
    report_status, report_phase_step, department_id,
    referred_by, differential_diagnosis, investigation_assessment,
    short_term_goals, long_term_goals, treatment_given, sessions_required, report_json
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($query);
$expected_params = 48;
$actual_params = substr_count($query, '?');
if ($actual_params !== $expected_params) {
    echo json_encode(['success' => false, 'message' => 'Server config error: placeholder mismatch (' . $actual_params . ' vs ' . $expected_params . ')']);
    exit;
}
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Failed to prepare report save: ' . $conn->error]);
    exit;
}
$stmt->bind_param(
    // 48 params: 6 ints + 42 strings
    "iissssi" . "sssssssssssssssssssssssssssssss" . "ii" . "ssssss" . "is",
    $case_id, $appointment_id, $report_date,
    $chief_complaints, $hopi,
    $pain_location, $vas_score, $pain_type, $interactive_pain_map_data, $aggravating_factors, $relieving_factors,
    $past_medical_history, $past_surgical_history, $relevant_history,
    $ongoing_medications, $history_document_path,
    $local_observation, $posture, $gait,
    $tenderness, $temperature, $edema, $neuro_reflexes, $neuro_dynamics, $muscle_tone_data, $balance_data, $coordination_data,
    $rom_data, $mmt_data, $joint_play, $accessory_joint_movement, $additional_exam_notes,
    $special_tests, $final_diagnosis,
    $patient_education, $treatment_notes, $home_advice,
    $status, $phase_step_now, $session_department_id,
    $referred_by, $differential_diagnosis, $investigation_assessment,
    $short_term_goals, $long_term_goals, $treatment_given, $sessions_required, $report_json
);

$ok_save = $stmt->execute();
$stmt->close();

if (!$ok_save) {
    echo json_encode(['success' => false, 'message' => 'Failed to save clinical report: ' . $conn->error]);
    exit;
}

// Handle Workflow Transitions (Update physio_cases)
$msg = 'Report saved successfully.';
if ($status === 'Finalized') {
    if ($workflow === 'initial_save' && $phase_step_now === 1) {
        $next_step = 2;
        $next_phase = 'Progress';
        $up = $conn->prepare("UPDATE physio_cases SET current_phase = ?, physio_phase_step = ? WHERE id = ?");
        $up->bind_param("sii", $next_phase, $next_step, $case_id);
        $up->execute();
        $up->close();
        $msg = 'Report saved. Moved to Follow-up/Progress Notes.';
    } elseif ($workflow === 'move_to_final' && ($phase_step_now === 2 || $phase_step_now === 3)) {
        $next_step = 4;
        $next_phase = 'Reassessment';
        $up = $conn->prepare("UPDATE physio_cases SET current_phase = ?, physio_phase_step = ? WHERE id = ?");
        $up->bind_param("sii", $next_phase, $next_step, $case_id);
        $up->execute();
        $up->close();
        $msg = 'Report saved. Moved to Complete Treatment phase.';
    } elseif ($workflow === 'send_to_snc' && $phase_step_now >= 1 && $phase_step_now <= 4) {
        require_once __DIR__ . '/includes/physio_snc_referral_helper.php';
        $already_referred = !empty($case['snc_referral_at']);
        if (!$already_referred) {
            physio_refer_athlete_to_snc_hod($conn, $athlete_id, $staff_id);
            // Fetch athlete name for notification
            $an = $conn->prepare("SELECT full_name FROM registrations WHERE id = ?");
            $an->bind_param("i", $athlete_id);
            $an->execute();
            $ath_row = $an->get_result()->fetch_assoc();
            $ath_name = $ath_row['full_name'] ?? 'Athlete';
            $an->close();
            physio_notify_snc_hods($conn, $athlete_id, $ath_name);
        }
        $sncUp = $conn->prepare("UPDATE physio_cases SET snc_referral_at = COALESCE(snc_referral_at, NOW()) WHERE id = ?");
        if ($sncUp) {
            $sncUp->bind_param("i", $case_id);
            $sncUp->execute();
            $sncUp->close();
        }
        $msg = 'Athlete referred to Strength & Conditioning.';
    } elseif ($workflow === 'complete_phase' && $phase_step_now >= 1 && $phase_step_now <= 3) {
        $next_step = $phase_step_now + 1;
        $next_phase = ($next_step === 2) ? 'Progress' : (($next_step === 3) ? 'Reassessment' : 'Reassessment');
        $up = $conn->prepare("UPDATE physio_cases SET current_phase = ?, physio_phase_step = ? WHERE id = ?");
        $up->bind_param("sii", $next_phase, $next_step, $case_id);
        $up->execute();
        $up->close();
        $msg = "Phase " . $phase_step_now . " completed. Moved to Phase " . $next_step . ".";
    } elseif ($workflow === 'complete_treatment' && $phase_step_now === 4) {
        $up = $conn->prepare("UPDATE physio_cases SET current_phase = 'Discharged', physio_phase_step = 5, closed_at = COALESCE(closed_at, NOW()) WHERE id = ?");
        $up->bind_param("i", $case_id);
        $up->execute();
        $up->close();
        $msg = 'Report saved and treatment completed.';
    }
}

// Clear the active session slot from registrations so the athlete can book their next session directly
$upd_reg = $conn->prepare("UPDATE registrations SET appointment_date = NULL, appointment_time = NULL WHERE id = ? AND allotted_staff_id = ?");
if ($upd_reg) {
    $upd_reg->bind_param("ii", $athlete_id, $staff_id);
    $upd_reg->execute();
    $upd_reg->close();
}

// Also update session_allocations status to completed
$tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($tbl_sa && $tbl_sa->num_rows > 0) {
    dept_session_ensure_session_allocations_department_column($conn);
    $dept_filter_sql = $session_department_id > 0 ? " AND department_id = ? " : "";
    $upd_sa = $conn->prepare("UPDATE session_allocations SET status = 'completed', updated_at = NOW() WHERE registration_id = ? AND staff_id = ? $dept_filter_sql AND status != 'cancelled' ORDER BY scheduled_date DESC, scheduled_time DESC LIMIT 1");
    if ($upd_sa) {
        if ($session_department_id > 0) {
            $upd_sa->bind_param("iii", $athlete_id, $staff_id, $session_department_id);
        } else {
            $upd_sa->bind_param("ii", $athlete_id, $staff_id);
        }
        $upd_sa->execute();
        $upd_sa->close();
    }
}

echo json_encode(['success' => true, 'message' => $msg]);
$conn->close();

<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json');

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

// Ensure we always return JSON (even on fatal errors)
ob_start();
ini_set('display_errors', '0');
error_reporting(E_ALL);
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        // If something already echoed, discard it and return JSON.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo json_encode(['success' => false, 'message' => 'Preview failed (server error).', 'error' => $err['message']]);
    } else {
        // Flush any buffered output (normally there should be none besides JSON)
        if (ob_get_level() > 0) {
            ob_end_flush();
        }
    }
});

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!$payload) {
    echo json_encode(['success' => false, 'message' => 'Missing data']);
    exit;
}

$reg_id = (int)($payload['registration_id'] ?? 0);
if ($reg_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing registration_id']);
    exit;
}

$athlete_query = $conn->prepare("SELECT * FROM registrations WHERE id = ?");
if (!$athlete_query) {
    echo json_encode(['success' => false, 'message' => 'Failed to prepare athlete query', 'error' => $conn->error]);
    exit;
}
$athlete_query->bind_param("i", $reg_id);
if (!$athlete_query->execute()) {
    echo json_encode(['success' => false, 'message' => 'Failed to load athlete', 'error' => $athlete_query->error]);
    $athlete_query->close();
    exit;
}
$athlete = $athlete_query->get_result()->fetch_assoc();
$athlete_query->close();

if (!$athlete) {
    echo json_encode(['success' => false, 'message' => 'Athlete not found']);
    exit;
}

// Mock a report row from the payload
$row = [
    'chief_complaints' => json_encode($payload['chief_complaints'] ?? []),
    'hopi' => $payload['hopi'] ?? '',
    'referred_by' => $payload['referred_by'] ?? '',
    'report_date' => $payload['report_date'] ?? date('Y-m-d'),
    'vas_score' => $payload['vas_score'] ?? 0,
    'past_medical_history' => $payload['past_medical_history'] ?? '',
    'past_surgical_history' => $payload['past_surgical_history'] ?? '',
    'relevant_history' => $payload['relevant_history'] ?? '',
    'local_observation' => json_encode($payload['local_observation'] ?? []),
    'posture' => $payload['posture'] ?? '',
    'gait' => $payload['gait'] ?? '',
    'tenderness' => json_encode($payload['tenderness'] ?? []),
    'temperature' => $payload['temperature'] ?? '',
    'edema' => $payload['edema'] ?? '',
    'rom_data' => json_encode($payload['rom_data'] ?? []),
    'mmt_data' => json_encode($payload['mmt_data'] ?? []),
    'joint_play' => $payload['joint_play'] ?? '',
    'accessory_joint_movement' => $payload['accessory_joint_movement'] ?? '',
    'additional_exam_notes' => $payload['additional_exam_notes'] ?? '',
    'special_tests' => $payload['special_tests'] ?? '',
    'differential_diagnosis' => $payload['differential_diagnosis'] ?? '',
    'investigation_assessment' => $payload['investigation_assessment'] ?? '',
    'final_diagnosis' => $payload['final_diagnosis'] ?? '',
    'short_term_goals' => $payload['short_term_goals'] ?? '',
    'long_term_goals' => $payload['long_term_goals'] ?? '',
    'treatment_given' => $payload['treatment_given'] ?? '',
    'plan' => $payload['plan'] ?? '',
    'home_advice' => $payload['home_advice'] ?? '',
];

function renderJointJsonTable(array $data) {
    if (!is_array($data) || empty($data)) return '';
    $html = '';
    foreach ($data as $j) {
        $html .= '<div style="margin-top: 5px; margin-bottom: 10px; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden;">';
        $html .= '<div style="background: #f8fafc; padding: 4px 8px; font-weight: bold; font-size: 0.75rem; border-bottom: 1px solid #e2e8f0;">' . htmlspecialchars($j['jointName'] ?? '') . '</div>';
        $html .= '<table style="width: 100%; border-collapse: collapse; font-size: 0.7rem;">';
        $html .= '<tr style="background: #f1f5f9; text-align: left;"><th style="padding: 4px; border-bottom: 1px solid #e2e8f0;">Movement</th><th style="padding: 4px; border-bottom: 1px solid #e2e8f0;">Left</th><th style="padding: 4px; border-bottom: 1px solid #e2e8f0;">Right</th></tr>';
        foreach ($j['rows'] ?? [] as $r) {
            $html .= '<tr>';
            $html .= '<td style="padding: 4px; border-bottom: 1px solid #f1f5f9;">' . htmlspecialchars($r['movement'] ?? '') . '</td>';
            $html .= '<td style="padding: 4px; border-bottom: 1px solid #f1f5f9; text-align: center;">' . htmlspecialchars($r['left'] ?? '') . '</td>';
            $html .= '<td style="padding: 4px; border-bottom: 1px solid #f1f5f9; text-align: center;">' . htmlspecialchars($r['right'] ?? '') . '</td>';
            $html .= '</tr>';
        }
        $html .= '</table></div>';
    }
    return $html;
}

function renderPhysioSessionDetailed(array $row, array $athlete) {
    $age = 'N/A';
    if (!empty($athlete['dob'])) {
        try {
            $birthDate = new DateTime($athlete['dob']);
            $today = new DateTime();
            $age = $today->diff($birthDate)->y;
        } catch (Exception $e) { $age = 'N/A'; }
    }

    $cc_json = json_decode((string)($row['chief_complaints'] ?? '[]'), true);
    $complaints = is_array($cc_json) ? $cc_json : [];
    $hopi = trim((string)($row['hopi'] ?? ''));
    
    $blocks = [];
    
    // 1. SUBJECTIVE ASSESSMENT TABLE
    $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
    $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Subjective Assessment</th></tr></thead>';
    $h .= '<tbody>';
    if (!empty($complaints)) {
        $h .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Chief Complaint</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . htmlspecialchars(implode(', ', $complaints)) . '</td></tr>';
    }
    if (!empty($hopi)) {
        $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">History (HOPI)</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . nl2br(htmlspecialchars($hopi)) . '</td></tr>';
    }
    
    $pain_bits = [];
    $pain_location = trim((string)($row['pain_location'] ?? ''));
    $pain_type = trim((string)($row['pain_type'] ?? ''));
    $agg = trim((string)($row['aggravating_factors'] ?? ''));
    $rel = trim((string)($row['relieving_factors'] ?? ''));
    $vas = (int)($row['vas_score'] ?? 0);

    if ($pain_location !== '') $pain_bits[] = '<strong>Location:</strong> ' . htmlspecialchars($pain_location);
    // Treat VAS 0 as "not entered" (prevents empty Pain Assessment from showing).
    if ($vas > 0) $pain_bits[] = '<strong>VAS Score:</strong> ' . $vas . '/10';
    if ($pain_type !== '') $pain_bits[] = '<strong>Type:</strong> ' . htmlspecialchars($pain_type);
    if ($agg !== '') $pain_bits[] = '<strong>Aggravating:</strong> ' . htmlspecialchars($agg);
    if ($rel !== '') $pain_bits[] = '<strong>Relieving:</strong> ' . htmlspecialchars($rel);
    
    if (!empty($pain_bits)) {
        $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Pain Assessment</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . implode('<br>', $pain_bits) . '</td></tr>';
    }
    $h .= '</tbody></table></div>';
    $blocks[] = $h;

    // 2. MEDICAL HISTORY TABLE
    $med_bits = [];
    if (!empty($row['past_medical_history'])) $med_bits[] = '<strong>Medical:</strong> ' . htmlspecialchars($row['past_medical_history']);
    if (!empty($row['past_surgical_history'])) $med_bits[] = '<strong>Surgical:</strong> ' . htmlspecialchars($row['past_surgical_history']);
    if (!empty($row['relevant_history'])) $med_bits[] = '<strong>Relevant:</strong> ' . htmlspecialchars($row['relevant_history']);
    
    if (!empty($med_bits)) {
        $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
        $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Medical History</th></tr></thead>';
        $h .= '<tbody><tr><td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $med_bits) . '</td></tr></tbody></table></div>';
        $blocks[] = $h;
    }

    // 3. OBJECTIVE ASSESSMENT TABLE
    $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
    $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Objective Assessment</th></tr></thead>';
    $h .= '<tbody>';
    $obs_palp = [];
    $lo = json_decode((string)($row['local_observation'] ?? '[]'), true);
    if (!empty($lo)) $obs_palp[] = '<strong>Observation:</strong> ' . htmlspecialchars(implode(', ', $lo));
    if (!empty($row['posture'])) $obs_palp[] = '<strong>Posture:</strong> ' . htmlspecialchars($row['posture']);
    if (!empty($row['gait'])) $obs_palp[] = '<strong>Gait:</strong> ' . htmlspecialchars($row['gait']);
    $tend = json_decode((string)($row['tenderness'] ?? '[]'), true);
    if (!empty($tend)) $obs_palp[] = '<strong>Tenderness:</strong> ' . htmlspecialchars(implode(', ', $tend));
    if (!empty($row['temperature'])) $obs_palp[] = '<strong>Temperature:</strong> ' . htmlspecialchars($row['temperature']);
    if (!empty($row['edema'])) $obs_palp[] = '<strong>Edema:</strong> ' . htmlspecialchars($row['edema']);
    if (!empty($obs_palp)) {
        $h .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Observation & Palpation</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $obs_palp) . '</td></tr>';
    }
    $rom = json_decode((string)($row['rom_data'] ?? '[]'), true);
    if (!empty($rom)) {
        $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Range of Motion (ROM)</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . renderJointJsonTable($rom) . '</td></tr>';
    }
    $mmt = json_decode((string)($row['mmt_data'] ?? '[]'), true);
    if (!empty($mmt)) {
        $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">MMT Testing</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . renderJointJsonTable($mmt) . '</td></tr>';
    }
    $exam_notes = [];
    if (!empty($row['joint_play'])) $exam_notes[] = '<strong>Joint Play:</strong> ' . htmlspecialchars($row['joint_play']);
    if (!empty($row['accessory_joint_movement'])) $exam_notes[] = '<strong>Accessory:</strong> ' . htmlspecialchars($row['accessory_joint_movement']);
    if (!empty($row['additional_exam_notes'])) $exam_notes[] = '<strong>Notes:</strong> ' . htmlspecialchars($row['additional_exam_notes']);
    if (!empty($exam_notes)) {
        $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Exam Notes</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $exam_notes) . '</td></tr>';
    }
    $h .= '</tbody></table></div>';
    $blocks[] = $h;

    // 4. DIAGNOSIS & INVESTIGATION
    $diag_bits = [];
    if (!empty($row['special_tests'])) $diag_bits[] = '<strong>Special Tests:</strong> ' . htmlspecialchars($row['special_tests']);
    if (!empty($row['differential_diagnosis'])) $diag_bits[] = '<strong>Diff. Diagnosis:</strong> ' . htmlspecialchars($row['differential_diagnosis']);
    if (!empty($row['investigation_assessment'])) $diag_bits[] = '<strong>Investigation:</strong> ' . htmlspecialchars($row['investigation_assessment']);
    if (!empty($row['final_diagnosis'])) $diag_bits[] = '<strong>Final Diagnosis:</strong> ' . htmlspecialchars($row['final_diagnosis']);
    if (!empty($diag_bits)) {
        $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
        $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Diagnosis & Investigation</th></tr></thead>';
        $h .= '<tbody><tr><td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . implode('<br>', $diag_bits) . '</td></tr></tbody></table></div>';
        $blocks[] = $h;
    }

    // 5. MANAGEMENT PLAN
    $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
    $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Management Plan</th></tr></thead>';
    $h .= '<tbody>';
    if (!empty($row['short_term_goals'])) {
        $h .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Short Term Goals</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['short_term_goals'])) . '</td></tr>';
    }
    if (!empty($row['treatment_given'])) {
        $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Treatment Given</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['treatment_given'])) . '</td></tr>';
    }
    if (!empty($row['treatment_notes']) || !empty($row['plan'])) {
        $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Exercise / Plan</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['treatment_notes'] ?? $row['plan'] ?? '')) . '</td></tr>';
    }
    if (!empty($row['long_term_goals'])) {
        $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Long Term Goals</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['long_term_goals'])) . '</td></tr>';
    }
    if (!empty($row['home_advice'])) {
        $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Home Advice</td>';
        $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['home_advice'])) . '</td></tr>';
    }
    $h .= '</tbody></table></div>';
    $blocks[] = $h;

    return implode("\n", $blocks);
}

$html = renderPhysioSessionDetailed($row, $athlete);
echo json_encode(['success' => true, 'html' => $html]);
$conn->close();

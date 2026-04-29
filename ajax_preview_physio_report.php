<?php
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/auth_check.php';

header('Content-Type: application/json');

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
$athlete_query = $conn->prepare("SELECT * FROM user_profiles WHERE id = ?");
$athlete_query->bind_param("i", $reg_id);
$athlete_query->execute();
$athlete = $athlete_query->get_result()->fetch_assoc();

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

// We need the rendering functions. Since they are in specialist_clinical_workspace.php, 
// we should probably extract them or include a file that has them.
// For now, I'll copy the logic or include a shared file if I had one.
// Let's assume I'll extract them to includes/physio_report_render.inc.php later.
// For this task, I'll just redefine them here to be quick and accurate.

function renderJointJsonTable($data) {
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

function renderPhysioSessionDetailed($row, $athlete) {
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
    
    $html = '<div style="font-family: \'Inter\', sans-serif; color: #1e293b;">';
    
    $html .= '<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
    $html .= '<thead><tr><th colspan="4" style="background: #0f172a; color: #ffffff; padding: 10px; text-align: left; font-size: 0.9rem; text-transform: uppercase;">1. ATHLETE DETAILS</th></tr></thead>';
    $html .= '<tbody>';
    $html .= '<tr>';
    $html .= '<td style="width: 20%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Athlete Name</td>';
    $html .= '<td style="width: 30%; padding: 8px; border: 1px solid #cbd5e1;">' . htmlspecialchars($athlete['full_name'] ?? 'N/A') . '</td>';
    $html .= '<td style="width: 20%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Reg ID</td>';
    $html .= '<td style="width: 30%; padding: 8px; border: 1px solid #cbd5e1;">' . (int)($athlete['id'] ?? 0) . '</td>';
    $html .= '</tr>';
    $html .= '<tr>';
    $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Age / Sex</td>';
    $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . $age . ' / ' . htmlspecialchars($athlete['gender'] ?? 'N/A') . '</td>';
    $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Report Date</td>';
    $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . htmlspecialchars((string)($row['report_date'] ?? date('Y-m-d'))) . '</td>';
    $html .= '</tr>';
    if (!empty($row['referred_by'])) {
        $html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Referred By</td>';
        $html .= '<td colspan="3" style="padding: 8px; border: 1px solid #cbd5e1;">' . htmlspecialchars($row['referred_by']) . '</td></tr>';
    }
    $html .= '</tbody></table>';

    $html .= '<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
    $html .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">2. SUBJECTIVE ASSESSMENT</th></tr></thead>';
    $html .= '<tbody>';
    if (!empty($complaints)) {
        $html .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Chief Complaint</td>';
        $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . htmlspecialchars(implode(', ', $complaints)) . '</td></tr>';
    }
    if (!empty($hopi)) {
        $html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">History (HOPI)</td>';
        $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . nl2br(htmlspecialchars($hopi)) . '</td></tr>';
    }
    if (!empty($row['vas_score'])) {
        $html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Pain (VAS)</td>';
        $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . (int)$row['vas_score'] . ' / 10</td></tr>';
    }
    $html .= '</tbody></table>';

    $med_bits = [];
    if (!empty($row['past_medical_history'])) $med_bits[] = '<strong>Medical:</strong> ' . htmlspecialchars($row['past_medical_history']);
    if (!empty($row['past_surgical_history'])) $med_bits[] = '<strong>Surgical:</strong> ' . htmlspecialchars($row['past_surgical_history']);
    if (!empty($row['relevant_history'])) $med_bits[] = '<strong>Relevant:</strong> ' . htmlspecialchars($row['relevant_history']);
    
    if (!empty($med_bits)) {
        $html .= '<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
        $html .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">3. MEDICAL HISTORY</th></tr></thead>';
        $html .= '<tbody><tr><td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $med_bits) . '</td></tr></tbody></table>';
    }

    $html .= '<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
    $html .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">4. OBJECTIVE ASSESSMENT</th></tr></thead>';
    $html .= '<tbody>';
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
        $html .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Observation & Palpation</td>';
        $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $obs_palp) . '</td></tr>';
    }
    $rom = json_decode((string)($row['rom_data'] ?? '[]'), true);
    if (!empty($rom)) {
        $html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Range of Motion (ROM)</td>';
        $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . renderJointJsonTable($rom) . '</td></tr>';
    }
    $mmt = json_decode((string)($row['mmt_data'] ?? '[]'), true);
    if (!empty($mmt)) {
        $html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">MMT Testing</td>';
        $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . renderJointJsonTable($mmt) . '</td></tr>';
    }
    $exam_notes = [];
    if (!empty($row['joint_play'])) $exam_notes[] = '<strong>Joint Play:</strong> ' . htmlspecialchars($row['joint_play']);
    if (!empty($row['accessory_joint_movement'])) $exam_notes[] = '<strong>Accessory:</strong> ' . htmlspecialchars($row['accessory_joint_movement']);
    if (!empty($row['additional_exam_notes'])) $exam_notes[] = '<strong>Notes:</strong> ' . htmlspecialchars($row['additional_exam_notes']);
    if (!empty($exam_notes)) {
        $html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Exam Notes</td>';
        $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $exam_notes) . '</td></tr>';
    }
    $html .= '</tbody></table>';

    $diag_bits = [];
    if (!empty($row['special_tests'])) $diag_bits[] = '<strong>Special Tests:</strong> ' . htmlspecialchars($row['special_tests']);
    if (!empty($row['differential_diagnosis'])) $diag_bits[] = '<strong>Diff. Diagnosis:</strong> ' . htmlspecialchars($row['differential_diagnosis']);
    if (!empty($row['investigation_assessment'])) $diag_bits[] = '<strong>Investigation:</strong> ' . htmlspecialchars($row['investigation_assessment']);
    if (!empty($row['final_diagnosis'])) $diag_bits[] = '<strong>Final Diagnosis:</strong> ' . htmlspecialchars($row['final_diagnosis']);
    if (!empty($diag_bits)) {
        $html .= '<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
        $html .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">5. DIAGNOSIS & INVESTIGATION</th></tr></thead>';
        $html .= '<tbody><tr><td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . implode('<br>', $diag_bits) . '</td></tr></tbody></table>';
    }

    $mgmt_bits = [];
    if (!empty($row['short_term_goals'])) $mgmt_bits[] = '<strong>Short Term:</strong> ' . htmlspecialchars($row['short_term_goals']);
    if (!empty($row['long_term_goals'])) $mgmt_bits[] = '<strong>Long Term:</strong> ' . htmlspecialchars($row['long_term_goals']);
    if (!empty($row['treatment_given'])) $mgmt_bits[] = '<strong>Treatment Given:</strong> ' . htmlspecialchars($row['treatment_given']);
    if (!empty($row['plan'])) $mgmt_bits[] = '<strong>Plan/Next Steps:</strong> ' . htmlspecialchars($row['plan']);
    if (!empty($mgmt_bits)) {
        $html .= '<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
        $html .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">6. MANAGEMENT PLAN</th></tr></thead>';
        $html .= '<tbody><tr><td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . implode('<br>', $mgmt_bits) . '</td></tr></tbody></table>';
    }
    if (!empty($row['home_advice'])) {
        $html .= '<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
        $html .= '<tbody><tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Home Advice</td>';
        $html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['home_advice'])) . '</td></tr></tbody></table>';
    }
    $html .= '</div>';
    return $html;
}

$html = renderPhysioSessionDetailed($row, $athlete);
echo json_encode(['success' => true, 'html' => $html]);

<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
require_once __DIR__ . '/includes/report_branding.php';

$report_branding = report_branding_load();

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
report_edit_physio_ensure_specialist_free_edit_column($conn);
dept_session_ensure_report_department_column($conn, 'physio_session_reports');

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
        SELECT pr.*, pc.athlete_id, pc.specialist_id, pc.primary_complaint, pc.current_phase, r.full_name AS athlete_name, r.dob, r.sport_type AS athlete_sport_type
        FROM physio_session_reports pr
        INNER JOIN physio_cases pc ON pc.id = pr.case_id
        INNER JOIN registrations r ON r.id = pc.athlete_id
        WHERE pr.id = ? AND pc.athlete_id = ? AND pc.specialist_id IS NOT NULL AND pc.specialist_id > 0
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
    if ($dept_name !== '' && !dept_session_kind_matches_name('physio', $dept_name)) {
        $conn->close();
        header('Location: athlete_dashboard.php?page=reports');
        exit;
    }

    $back_url = 'athlete_dashboard.php?page=reports';
    if ($source === '') {
        $source = 'athlete_reports';
    }

    $case_id = (int) $report['case_id'];
    $history = [];
    $hq = $conn->prepare('SELECT id, created_at, report_date, report_status FROM physio_session_reports WHERE case_id = ? ORDER BY COALESCE(report_date, created_at) DESC');
    $hq->bind_param('i', $case_id);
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
        SELECT
            s.staff_id,
            COALESCE(NULLIF(TRIM(up.full_name), ''), NULLIF(TRIM(s.full_name), ''), NULLIF(TRIM(u.username), ''), 'Specialist') AS full_name,
            COALESCE(d.name, s.department, '') AS dept_name
        FROM staff s
        INNER JOIN users u ON u.id = s.user_id
        LEFT JOIN user_profiles up ON up.user_id = u.id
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
    $physio_mapped = false;
    foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
        if (dept_session_kind_matches_name('physio', (string) ($mapped_department['name'] ?? ''))) {
            $physio_mapped = true;
            break;
        }
    }
    if (!$physio_mapped && !dept_session_kind_matches_name('physio', $dept)) {
        $conn->close();
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }

    $rq = $conn->prepare("
        SELECT pr.*, pc.athlete_id, pc.specialist_id, pc.primary_complaint, pc.current_phase, 
               r.full_name AS athlete_name, r.dob, r.sport_type AS athlete_sport_type,
               r.gender, r.phone, r.email,
               s_reg.full_name AS specialist_name
        FROM physio_session_reports pr
        INNER JOIN physio_cases pc ON pc.id = pr.case_id
        INNER JOIN registrations r ON r.id = pc.athlete_id
        LEFT JOIN staff s ON s.staff_id = pc.specialist_id
        LEFT JOIN registrations s_reg ON s_reg.id = s.user_id
        WHERE pr.id = ?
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

    $report_dept_id = (int) ($report['department_id'] ?? 0);
    if ($report_dept_id <= 0 && (int) ($report['appointment_id'] ?? 0) > 0) {
        [$report_dept_id] = dept_session_appointment_department($conn, (int) ($report['appointment_id'] ?? 0));
    }
    $is_report_owner = ((int) $report['specialist_id'] === $staff_id);
    $is_hod_report_view = dept_session_user_is_hod_of_department($conn, $user_id, $report_dept_id);
    // Allow viewing for report owner, HOD, or any physiotherapy-mapped specialist viewing athlete history
    if (!$is_report_owner && !$is_hod_report_view && !$physio_mapped) {
        $conn->close();
        header('Location: specialist_dashboard.php#specialist');
        exit;
    }

    // Session-based validation: never use the athlete's current allotment to decide report access.
    // Prefer immutable report.department_id; otherwise derive from the report's appointment_id.
    $dept_id = (int) ($report['department_id'] ?? 0);
    $dept_name = $dept_id > 0 ? dept_session_department_name_by_id($conn, $dept_id) : '';
    if ($dept_name === '' && (int)($report['appointment_id'] ?? 0) > 0) {
        [, $dept_id2, $dept_name2] = dept_session_authorize_appointment_kind($conn, (int)($report['appointment_id'] ?? 0), (int)($report['specialist_id'] ?? 0), 'physio');
        if ($dept_name2 !== '') {
            $dept_name = $dept_name2;
        }
    }
    if ($dept_name !== '' && !dept_session_kind_matches_name('physio', $dept_name)) {
        $conn->close();
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }

    $ctx_type = 'physio_session_report';
    $has_edit_grant = report_edit_has_active_grant($conn, $user_id, $ctx_type, $report_id);
    $specialist_free_edit_used = (int) ($report['specialist_free_edit_used'] ?? 0);
    // First save after opening the report view: owner may edit once without IT; after that, grant required.
    $can_edit_report = $is_report_owner && ($has_edit_grant || $specialist_free_edit_used === 0);
    $pending_edit_request = report_edit_has_pending_request($conn, $user_id, $ctx_type, $report_id);
    $show_request_edit_access = $is_report_owner && !$can_edit_report && !$pending_edit_request;

    $history = [];
    $hq = $conn->prepare('
        SELECT pr.id, pr.created_at, pr.report_date, pr.report_status 
        FROM physio_session_reports pr 
        INNER JOIN physio_cases pc ON pc.id = pr.case_id 
        WHERE pc.athlete_id = ? 
        ORDER BY COALESCE(pr.report_date, pr.created_at) DESC
    ');
    $ath_id_for_hist = (int) $report['athlete_id'];
    $hq->bind_param('i', $ath_id_for_hist);
    $hq->execute();
    $hs = $hq->get_result();
    while ($hs && ($h = $hs->fetch_assoc())) {
        $history[] = $h;
    }
    $hq->close();
    $conn->close();
}

$aid = (int) ($report['athlete_id'] ?? 0);
$registration_id = $aid;
$athlete = [
    'full_name' => (string) ($report['athlete_name'] ?? ''),
    'dob' => (string) ($report['dob'] ?? ''),
    'sport_type' => (string) ($report['athlete_sport_type'] ?? ''),
    'gender' => (string) ($report['gender'] ?? ''),
    'phone' => (string) ($report['phone'] ?? ''),
    'email' => (string) ($report['email'] ?? '')
];
$case = [
    'id' => (int) ($report['case_id'] ?? 0),
    'primary_complaint' => (string) ($report['primary_complaint'] ?? '')
];
$spec_name = (string) ($spec_name ?? 'Specialist');
$appointment_id = (int) ($report['appointment_id'] ?? 0);
$report_json_payload = json_decode((string) ($report['report_json'] ?? ''), true);
if (!is_array($report_json_payload)) {
    $report_json_payload = [];
}
$decode_report_array = function ($value, string $fallback_key) use ($report_json_payload): array {
    $decoded = json_decode((string) ($value ?? '[]'), true);
    if (is_array($decoded) && !empty($decoded)) {
        return $decoded;
    }
    $fallback = $report_json_payload[$fallback_key] ?? [];
    return is_array($fallback) ? $fallback : [];
};

/** Decode JSON object/array from DB column with optional fallback from full report_json snapshot. */
$decode_report_json = function ($value, string $fallback_key, array $default = []) use ($report_json_payload): array {
    $raw = trim((string) ($value ?? ''));
    if ($raw !== '' && $raw !== 'null') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    $fb = $report_json_payload[$fallback_key] ?? null;
    return is_array($fb) ? $fb : $default;
};

$interactive_pain_map_data = $decode_report_json($report['interactive_pain_map_data'] ?? '', 'interactive_pain_map_data', []);
$neuro_reflexes_payload = $decode_report_json($report['neuro_reflexes'] ?? '', 'neuro_reflexes', []);
$neuro_dynamics_payload = $decode_report_json($report['neuro_dynamics'] ?? '', 'neuro_dynamics', []);
$muscle_tone_data_payload = $decode_report_json($report['muscle_tone_data'] ?? '', 'muscle_tone_data', []);
$balance_data_payload = $decode_report_json($report['balance_data'] ?? '', 'balance_data', []);
$coordination_data_payload = $decode_report_json($report['coordination_data'] ?? '', 'coordination_data', []);

$report_payload = [
    'report_date' => $report['report_date'] ?? ($report_json_payload['report_date'] ?? ''),
    'chief_complaints' => $decode_report_array($report['chief_complaints'] ?? '[]', 'chief_complaints'),
    'hopi' => $report['hopi'] ?? '',
    'pain_location' => $report['pain_location'] ?? '',
    'interactive_pain_map_data' => $interactive_pain_map_data,
    'vas_score' => (int) ($report['vas_score'] ?? 0),
    'pain_type' => $report['pain_type'] ?? '',
    'aggravating_factors' => $report['aggravating_factors'] ?? '',
    'relieving_factors' => $report['relieving_factors'] ?? '',
    'ongoing_medications' => $report['ongoing_medications'] ?? ($report_json_payload['ongoing_medications'] ?? ''),
    'history_document_path' => $report['history_document_path'] ?? ($report_json_payload['history_document_path'] ?? ''),
    'neuro_reflexes' => $neuro_reflexes_payload,
    'neuro_dynamics' => $neuro_dynamics_payload,
    'muscle_tone_data' => $muscle_tone_data_payload,
    'balance_data' => $balance_data_payload,
    'coordination_data' => $coordination_data_payload,
    'past_medical_history' => $report['past_medical_history'] ?? '',
    'past_surgical_history' => $report['past_surgical_history'] ?? '',
    'relevant_history' => $report['relevant_history'] ?? '',
    'referred_by' => (string) ($report['referred_by'] ?? ($report_json_payload['referred_by'] ?? '')),
    'differential_diagnosis' => $report['differential_diagnosis'] ?? '',
    'investigation_assessment' => $report['investigation_assessment'] ?? '',
    'short_term_goals' => $report['short_term_goals'] ?? '',
    'long_term_goals' => $report['long_term_goals'] ?? '',
    'treatment_given' => $report['treatment_given'] ?? '',
    'local_observation' => $decode_report_array($report['local_observation'] ?? '[]', 'local_observation'),
    'posture' => $report['posture'] ?? ($report_json_payload['posture'] ?? ''),
    'gait' => $report['gait'] ?? ($report_json_payload['gait'] ?? ''),
    'tenderness' => $decode_report_array($report['tenderness'] ?? '[]', 'tenderness'),
    'temperature' => $report['temperature'] ?? ($report_json_payload['temperature'] ?? ''),
    'edema' => $report['edema'] ?? ($report_json_payload['edema'] ?? ''),
    'rom_data' => $decode_report_array($report['rom_data'] ?? '[]', 'rom_data'),
    'mmt_data' => $decode_report_array($report['mmt_data'] ?? '[]', 'mmt_data'),
    'joint_play' => $report['joint_play'] ?? ($report_json_payload['joint_play'] ?? ''),
    'accessory_joint_movement' => $report['accessory_joint_movement'] ?? ($report_json_payload['accessory_joint_movement'] ?? ''),
    'additional_exam_notes' => $report['additional_exam_notes'] ?? ($report_json_payload['additional_exam_notes'] ?? ''),
    'special_tests' => $report['special_tests'] ?? '',
    'final_diagnosis' => $report['final_diagnosis'] ?? '',
    'patient_education' => $decode_report_array($report['patient_education'] ?? '[]', 'patient_education'),
    'treatment_notes' => $report['treatment_notes'] ?? '',
    'home_advice' => $report['home_advice'] ?? '',
    'other_details' => $report['other_details'] ?? ($report_json_payload['other_details'] ?? ''),
    'sessions_required' => isset($report['sessions_required']) ? (int) $report['sessions_required'] : (int) ($report_json_payload['sessions_required'] ?? 0),
    'id' => $report_id,
];

$physio_history_attachment_view_url = '';
$physio_history_document_display_name = '';
$histRel = trim((string) ($report_payload['history_document_path'] ?? ''));
if ($histRel !== '') {
    $physio_history_document_display_name = basename(str_replace('\\', '/', $histRel));
    $uploadsRoot = realpath(__DIR__ . '/uploads/physio_history');
    $clean = ltrim(str_replace(['..', '\\'], '', $histRel), '/');
    if ($uploadsRoot !== false && $clean !== '') {
        $full = realpath(__DIR__ . '/' . $clean);
        if ($full !== false && is_file($full) && strncmp($full, $uploadsRoot, strlen($uploadsRoot)) === 0) {
            $physio_history_attachment_view_url = 'physio_history_document_view.php?report_id=' . (int) $report_id;
        }
    }
}

function physio_view_render_joint_table(array $data): string
{
    if (empty($data))
        return '';
    $html = '';
    foreach ($data as $joint) {
        $joint_name = htmlspecialchars((string) ($joint['jointName'] ?? $joint['joint_name'] ?? $joint['joint'] ?? $joint['name'] ?? ''), ENT_QUOTES, 'UTF-8');
        if ($joint_name === '')
            continue;

        $rows = [];
        $hasLeft = false;
        $hasRight = false;
        foreach (($joint['rows'] ?? []) as $row) {
            $movement = trim((string) ($row['movement'] ?? ''));
            $left = trim((string) ($row['left'] ?? $row['value'] ?? ''));
            $right = trim((string) ($row['right'] ?? ''));
            if ($movement === '' && $left === '' && $right === '')
                continue;
            if ($left !== '') {
                $hasLeft = true;
            }
            if ($right !== '') {
                $hasRight = true;
            }
            $rows[] = [
                'movement' => htmlspecialchars($movement, ENT_QUOTES, 'UTF-8'),
                'left' => htmlspecialchars($left, ENT_QUOTES, 'UTF-8'),
                'right' => htmlspecialchars($right, ENT_QUOTES, 'UTF-8')
            ];
        }
        if (empty($rows))
            continue;

        $html .= '<div class="joint-box"><div class="joint-title">' . $joint_name . '</div>';
        $html .= '<table class="mini-table"><thead><tr><th>Movement</th>';
        if ($hasLeft) {
            $html .= '<th>' . ($hasRight ? 'Left' : 'Left / Value') . '</th>';
        }
        if ($hasRight) {
            $html .= '<th>Right</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $html .= '<tr><td>' . $row['movement'] . '</td>';
            if ($hasLeft) {
                $html .= '<td>' . $row['left'] . '</td>';
            }
            if ($hasRight) {
                $html .= '<td>' . $row['right'] . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</tbody></table></div>';
    }
    return $html;
}

function physio_view_print_row(string $label, $value): string
{
    if (is_array($value)) {
        $value = implode(', ', array_filter(array_map('strval', $value)));
    }
    $value = trim((string) $value);
    if ($value === '')
        return '';
    return '<tr><th>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</th><td>' . nl2br(htmlspecialchars($value, ENT_QUOTES, 'UTF-8')) . '</td></tr>';
}

function physio_view_print_section(string $title, string $rows): string
{
    if (trim($rows) === '')
        return '';
    return '<section class="print-section"><h3>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3><table class="print-table"><tbody>' . $rows . '</tbody></table></section>';
}

/** Human-readable label for pain map region IDs (e.g. ant-knee-left → Ant Knee Left). */
function physio_view_pain_region_label(string $regionId): string
{
    $regionId = trim($regionId);
    if ($regionId === '') {
        return '';
    }
    return ucwords(str_replace(['-', '_'], ' ', $regionId));
}

$interactive_pain_map_print = '';
if (is_array($interactive_pain_map_data) && !empty($interactive_pain_map_data)) {
    $parts = [];
    foreach ($interactive_pain_map_data as $rid => $sev) {
        $parts[] = physio_view_pain_region_label((string) $rid) . ' (' . (int) $sev . '/10)';
    }
    $interactive_pain_map_print = implode('; ', $parts);
}

$has_pain_data = ($interactive_pain_map_print !== '')
    || (trim((string) ($report_payload['pain_location'] ?? '')) !== '')
    || ((int) ($report_payload['vas_score'] ?? 0) > 0)
    || (trim((string) ($report_payload['pain_type'] ?? '')) !== '')
    || (trim((string) ($report_payload['aggravating_factors'] ?? '')) !== '')
    || (trim((string) ($report_payload['relieving_factors'] ?? '')) !== '');

$print_report_date_raw = trim((string) ($report['report_date'] ?? $report_payload['report_date'] ?? $report['created_at'] ?? ''));
$print_report_date_fmt = $print_report_date_raw !== '' ? date('d M Y', strtotime($print_report_date_raw)) : '';
$print_branding_footer = trim((string) ($report_branding['footer'] ?? ''));
$print_branding_watermark = trim((string) ($report_branding['watermark'] ?? ''));

$print_subjective = physio_view_print_row('Referred By', $report_payload['referred_by'] ?? '')
    . physio_view_print_row('Chief Complaints', $report_payload['chief_complaints'] ?? [])
    . physio_view_print_row('History / HOPI', $report_payload['hopi'] ?? '')
    . physio_view_print_row('Ongoing Medications', $report_payload['ongoing_medications'] ?? '')
    . physio_view_print_row('Uploaded / attached document', $physio_history_document_display_name !== '' ? $physio_history_document_display_name : ($report_payload['history_document_path'] ?? ''))
    . (function () use ($report_payload, $interactive_pain_map_print) {
        $pain_location = trim((string) ($report_payload['pain_location'] ?? ''));
        $pain_type = trim((string) ($report_payload['pain_type'] ?? ''));
        $agg = trim((string) ($report_payload['aggravating_factors'] ?? ''));
        $rel = trim((string) ($report_payload['relieving_factors'] ?? ''));
        $vas = (int) ($report_payload['vas_score'] ?? 0);

        $hasPain = ($interactive_pain_map_print !== '')
            || ($pain_location !== '')
            || ($pain_type !== '')
            || ($agg !== '')
            || ($rel !== '')
            || ($vas > 0);

        if (!$hasPain) {
            return '';
        }

        return physio_view_print_row('Interactive pain map', $interactive_pain_map_print)
            . physio_view_print_row('Pain Location', $pain_location)
            . physio_view_print_row('VAS Score', $vas > 0 ? ($vas . ' / 10') : '')
            . physio_view_print_row('Pain Type', $pain_type)
            . physio_view_print_row('Aggravating Factors', $agg)
            . physio_view_print_row('Relieving Factors', $rel);
    })();
$print_history = physio_view_print_row('Past Medical History', $report_payload['past_medical_history'] ?? '')
    . physio_view_print_row('Past Surgical History', $report_payload['past_surgical_history'] ?? '')
    . physio_view_print_row('Relevant History', $report_payload['relevant_history'] ?? '');
$patient_age = '';
if (!empty($athlete['dob'])) {
    $dob_obj = date_create($athlete['dob']);
    if ($dob_obj !== false) {
        $age_diff = $dob_obj->diff(new DateTimeImmutable('now'));
        $patient_age = $age_diff->y > 0 ? ($age_diff->y . ' years') : '';
    }
}

$print_demographics = physio_view_print_row('Patient Name', $athlete['full_name'] ?? '')
    . physio_view_print_row('Date of Birth', $athlete['dob'] ?? '')
    . physio_view_print_row('Age', $patient_age)
    . physio_view_print_row('Sport / Activity', $athlete['sport_type'] ?? '');

$print_objective = physio_view_print_row('Local Observation', $report_payload['local_observation'] ?? [])
    . physio_view_print_row('Posture', $report_payload['posture'] ?? '')
    . physio_view_print_row('Gait', $report_payload['gait'] ?? '')
    . physio_view_print_row('Tenderness', $report_payload['tenderness'] ?? [])
    . physio_view_print_row('Temperature', $report_payload['temperature'] ?? '')
    . physio_view_print_row('Edema', $report_payload['edema'] ?? '')
    . physio_view_print_row('Joint Play Movement', $report_payload['joint_play'] ?? '')
    . physio_view_print_row('Accessory Joint Movement', $report_payload['accessory_joint_movement'] ?? '')
    . physio_view_print_row('Additional Examination Notes', $report_payload['additional_exam_notes'] ?? '');
$print_diagnosis = physio_view_print_row('Special Tests', $report_payload['special_tests'] ?? '')
    . physio_view_print_row('Differential Diagnosis', $report_payload['differential_diagnosis'] ?? '')
    . physio_view_print_row('Assessment of Investigation', $report_payload['investigation_assessment'] ?? '')
    . physio_view_print_row('Final Diagnosis', $report_payload['final_diagnosis'] ?? '');
$print_management = physio_view_print_row('Patient Education', $report_payload['patient_education'] ?? [])
    . physio_view_print_row('Short Term Goals', $report_payload['short_term_goals'] ?? '')
    . physio_view_print_row('Long Term Goals', $report_payload['long_term_goals'] ?? '')
    . physio_view_print_row('Treatment Given', $report_payload['treatment_given'] ?? '')
    . physio_view_print_row('Treatment Plan / Exercise Notes', $report_payload['treatment_notes'] ?? '')
    . physio_view_print_row('Home Advice', $report_payload['home_advice'] ?? '');
if (!$athlete_mode) {
    $back_url = 'specialist_clinical_workspace.php?registration_id=' . (int) $aid . '&source=' . urlencode($source);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Physiotherapy Report View</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .card-base {
            border-radius: 0.75rem;
            border: 1px solid #e2e8f0;
            background-color: #fff;
            padding: 1.5rem;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }

        .input-base {
            margin-top: 0.25rem;
            display: block;
            width: 100%;
            border-radius: 0.375rem;
            border: 1px solid #cbd5e1;
            padding: 0.5rem 0.75rem;
            font-size: 0.875rem;
            color: #1e293b;
            outline: none;
            transition: all 0.2s;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }

        .input-base:focus {
            border-color: #0ea5e9;
            box-shadow: 0 0 0 1px #0ea5e9;
        }

        .input-base:disabled {
            background-color: #f8fafc;
            color: #64748b;
        }

        .select-base {
            background-color: #fff;
            cursor: pointer;
        }

        .textarea-base {
            resize: vertical;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border-radius: 0.375rem;
            background-color: #0284c7;
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #fff;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            transition: background-color 0.2s;
            border: none;
            cursor: pointer;
        }

        .btn-primary:hover {
            background-color: #0369a1;
        }

        .btn-primary:focus {
            outline: none;
            box-shadow: 0 0 0 2px #0ea5e9, 0 0 0 4px #fff;
        }

        .btn-primary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .btn-secondary {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border-radius: 0.375rem;
            border: 1px solid #cbd5e1;
            background-color: #fff;
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: #334155;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            transition: background-color 0.2s;
            cursor: pointer;
        }

        .btn-secondary:hover {
            background-color: #f8fafc;
        }

        .btn-secondary:focus {
            outline: none;
            box-shadow: 0 0 0 2px #0ea5e9, 0 0 0 4px #fff;
        }

        .btn-danger {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            border-radius: 0.375rem;
            background-color: #fff1f2;
            padding: 0.25rem 0.5rem;
            font-size: 10px;
            font-weight: 700;
            color: #e11d48;
            border: 1px solid #ffe4e6;
            transition: background-color 0.2s;
            cursor: pointer;
        }

        .btn-danger:hover {
            background-color: #ffe4e6;
        }

        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.875rem;
            color: #334155;
            cursor: pointer;
        }

        .checkbox-input {
            border-radius: 0.25rem;
            border: 1px solid #cbd5e1;
            color: #0ea5e9;
            height: 1rem;
            width: 1rem;
            cursor: pointer;
        }

        .checkbox-input:focus {
            box-shadow: 0 0 0 2px #bae6fd;
        }

        .section-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            font-size: 0.75rem;
            font-weight: 500;
            color: #64748b;
            margin-bottom: 0.25rem;
        }

        .library-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.75rem;
            border-radius: 0.5rem;
            border: 1px solid #f1f5f9;
            transition: all 0.2s;
            cursor: pointer;
        }

        .library-item:hover {
            background-color: #f0f9ff;
            border-color: #bae6fd;
        }

        @keyframes fade-in {
            from {
                opacity: 0;
                transform: translateY(5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .animate-fade-in {
            animation: fade-in 0.3s ease-out forwards;
        }
    </style>
</head>

<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen">
    <div class="max-w-7xl mx-auto p-4 md:p-6">
        <!-- Print options modal -->
        <div id="physio-print-options"
            class="fixed inset-0 z-[200] hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm no-print"
            role="dialog" aria-modal="true">
            <div class="bg-white w-full max-w-md rounded-2xl border border-slate-200 shadow-2xl p-6">
                <h3 class="text-xl font-black text-slate-900 mb-2">Print options</h3>
                <p class="text-sm text-slate-600 mb-6">Select the visual components to include in the printed report.
                </p>

                <div class="space-y-4 mb-8">
                    <label
                        class="flex items-center gap-3 p-3 rounded-xl border border-slate-100 bg-slate-50 hover:bg-slate-100 cursor-pointer transition-colors">
                        <input type="checkbox" id="chkPrintPainTrend"
                            class="w-5 h-5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" checked>
                        <div class="flex-1">
                            <span class="block text-sm font-bold text-slate-800">Pain Trend Graph</span>
                            <span class="block text-xs text-slate-500">Visual representation of VAS scores over
                                time.</span>
                        </div>
                    </label>

                    <label
                        class="flex items-center gap-3 p-3 rounded-xl border border-slate-100 bg-slate-50 hover:bg-slate-100 cursor-pointer transition-colors">
                        <input type="checkbox" id="chkPrintPainMap"
                            class="w-5 h-5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" checked>
                        <div class="flex-1">
                            <span class="block text-sm font-bold text-slate-800">Interactive Pain Map</span>
                            <span class="block text-xs text-slate-500">Visual body diagrams with marked pain
                                regions.</span>
                        </div>
                    </label>

                    <label
                        class="flex items-center gap-3 p-3 rounded-xl border border-slate-100 bg-slate-50 hover:bg-slate-100 cursor-pointer transition-colors">
                        <input type="checkbox" id="chkPrintStrengthProgress"
                            class="w-5 h-5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" checked>
                        <div class="flex-1">
                            <span class="block text-sm font-bold text-slate-800">Strength Progress (MMT)</span>
                            <span class="block text-xs text-slate-500">Track muscle strength grades over time.</span>
                        </div>
                    </label>

                    <label
                        class="flex items-center gap-3 p-3 rounded-xl border border-slate-100 bg-slate-50 hover:bg-slate-100 cursor-pointer transition-colors">
                        <input type="checkbox" id="chkPrintMobilityComparison"
                            class="w-5 h-5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" checked>
                        <div class="flex-1">
                            <span class="block text-sm font-bold text-slate-800">Mobility Comparison (ROM)</span>
                            <span class="block text-xs text-slate-500">Compare range of motion across sessions.</span>
                        </div>
                    </label>
                </div>

                <div class="flex flex-col gap-2">
                    <button type="button" id="btnPrintConfirm"
                        class="w-full px-6 py-3 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-bold shadow-lg shadow-sky-200 transition-all">Print
                        Report</button>
                    <button type="button" id="btnPrintCancel"
                        class="w-full px-6 py-3 rounded-xl text-slate-500 hover:bg-slate-50 text-sm font-bold transition-all">Cancel</button>
                </div>
            </div>
        </div>
        <div class="flex items-center justify-between gap-3 mb-4 no-print">
            <div>
                <h1 class="text-2xl font-black">Physiotherapy Report View</h1>
                <p class="text-sm text-slate-500">Report #<?php echo (int) $report_id; ?> ·
                    <?php echo htmlspecialchars((string) $report['athlete_name']); ?></p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="btnPrintPhysioReport" aria-label="Print current physiotherapy report"
                    class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-bold">Print
                    Report</button>
                <?php if ($show_request_edit_access): ?>
                    <button type="button" id="btnRequestEditAccess"
                        class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-sm font-bold">Request
                        Edit Access</button>
                <?php elseif ($can_edit_report): ?>
                    <span
                        class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-700 border border-emerald-300">Edit
                        mode — save when done</span>
                <?php elseif ($pending_edit_request): ?>
                    <span
                        class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-amber-100 text-amber-700 border border-amber-300">Edit
                        request pending IT review</span>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>"
                    class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50">Back</a>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <section class="lg:col-span-4 bg-white border border-slate-200 rounded-2xl overflow-hidden no-print">
                <div class="p-4 border-b border-slate-100">
                    <h2 class="font-black text-lg">History Timeline</h2>
                    <p class="text-xs text-slate-500 mt-1">All reports for this physiotherapy case.</p>
                </div>
                <div class="max-h-[70vh] overflow-y-auto p-4 space-y-3">
                    <?php $history_idx = 0;
                    foreach ($history as $h):
                        $history_idx++; ?>
                        <article class="rounded-xl border border-slate-200 p-3 bg-slate-50">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                                    <?php if ((string) ($h['report_status'] ?? '') === 'Finalized'): ?>
                                        <?php echo 'Finalized Report - ' . (int) $history_idx; ?>
                                    <?php else: ?>
                                        <?php echo htmlspecialchars((string) $h['report_status']); ?>
                                    <?php endif; ?>
                                </p>
                                <?php
                                $h_dt_raw = (string) ($h['report_date'] ?? $h['created_at'] ?? '');
                                $h_dt_fmt = $h_dt_raw !== '' ? date('d M Y', strtotime($h_dt_raw)) : '';
                                ?>
                                <p class="text-xs text-slate-500"><?php echo htmlspecialchars($h_dt_fmt); ?></p>
                            </div>
                            <div class="mt-2">
                                <a href="physio_report_view.php?report_id=<?php echo (int) $h['id']; ?>&source=<?php echo urlencode($source); ?>"
                                    class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#005af5] hover:bg-blue-700 text-white text-xs font-semibold">View
                                    Report</a>
                                <?php if ((int) $h['id'] === $report_id): ?><span
                                        class="ml-2 text-[10px] font-bold text-emerald-700 uppercase">Current</span><?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section
                class="lg:col-span-8 bg-white border border-slate-200 rounded-2xl overflow-hidden print-full-width">
                <div class="p-4 border-b border-slate-100">
                    <h2 class="font-black text-lg">
                        <?php echo $can_edit_report ? 'Edit Finalized Report' : 'Finalized Report'; ?></h2>
                    <p class="text-xs text-slate-500 mt-1">Report date:
                        <?php echo htmlspecialchars((string) ($report['report_date'] ?? $report_payload['report_date'] ?? $report['created_at'] ?? '')); ?>
                        · Status: <?php echo htmlspecialchars((string) $report['report_status']); ?></p>
                </div>
                <div class="p-2 md:p-4">
                    <form id="physio-clinical-form" method="post" action="save_physio_report_edit.php"
                        data-edit-report="1">
                        <input type="hidden" name="report_id" value="<?php echo (int) $report_id; ?>">
                        <input type="hidden" name="subjective_notes" id="soap-hidden-subjective"
                            value="<?php echo htmlspecialchars((string) ($report['subjective_notes'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="objective_notes" id="soap-hidden-objective"
                            value="<?php echo htmlspecialchars((string) ($report['objective_notes'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="assessment" id="soap-hidden-assessment"
                            value="<?php echo htmlspecialchars((string) ($report['assessment'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="plan_treatment_done" id="soap-hidden-plan"
                            value="<?php echo htmlspecialchars((string) ($report['plan_treatment_done'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="report_json" id="physio-report-json-field"
                            value="<?php echo htmlspecialchars((string) ($report['report_json'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        <?php include __DIR__ . '/includes/physio_report_form.inc.php'; ?>
                        <?php if ($can_edit_report): ?>
                            <div class="px-2 pb-4"><button type="submit" class="btn-primary"><i class="fas fa-save"></i>
                                    Save Report</button></div>
                        <?php endif; ?>
                    </form>
                </div>
            </section>
        </div>
    </div>

    <?php
    if (!function_exists('renderPhysioSessionDetailed')) {
        function renderPhysioSessionDetailed(array $row, array $athlete, $is_full_report = false)
        {
            $age = 'N/A';
            if (!empty($athlete['dob'])) {
                try {
                    $birthDate = new DateTime($athlete['dob']);
                    $today = new DateTime();
                    $age = $today->diff($birthDate)->y;
                } catch (Exception $e) {
                    $age = 'N/A';
                }
            }

            $getArray = function ($val) {
                if (is_array($val))
                    return $val;
                $d = json_decode((string) ($val ?? '[]'), true);
                return is_array($d) ? $d : [];
            };

            $complaints = $getArray($row['chief_complaints'] ?? []);
            $hopi = trim((string) ($row['hopi'] ?? ''));

            $blocks = [];

            // 1. SUBJECTIVE ASSESSMENT TABLE
            $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
            $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Subjective Assessment</th></tr></thead>';
            $h .= '<tbody>';
            if (!empty($row['referred_by'])) {
                $h .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Referred By</td>';
                $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . htmlspecialchars($row['referred_by']) . '</td></tr>';
            }
            if (!empty($complaints)) {
                $h .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Chief Complaint</td>';
                $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . htmlspecialchars(implode(', ', $complaints)) . '</td></tr>';
            }
            if (!empty($hopi)) {
                $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">History (HOPI)</td>';
                $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . nl2br(htmlspecialchars($hopi)) . '</td></tr>';
            }
            $ongoing = trim((string) ($row['ongoing_medications'] ?? ''));
            if ($ongoing !== '') {
                $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Ongoing Medications</td>';
                $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . nl2br(htmlspecialchars($ongoing)) . '</td></tr>';
            }
            $histDoc = trim((string) ($row['history_document_path'] ?? ''));
            if ($histDoc !== '') {
                $ridRow = (int) ($row['id'] ?? 0);
                $normPath = strtolower(str_replace('\\', '/', $histDoc));
                $base = basename(str_replace('\\', '/', $histDoc));
                $viewHref = '';
                if ($ridRow > 0 && str_contains($normPath, 'uploads/physio_history/')) {
                    $viewHref = 'physio_history_document_view.php?report_id=' . $ridRow;
                } elseif (preg_match('#^https?://#i', $histDoc)) {
                    $viewHref = $histDoc;
                }
                $cell = htmlspecialchars($base, ENT_QUOTES, 'UTF-8');
                if ($viewHref !== '') {
                    $cell = '<a href="' . htmlspecialchars($viewHref, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener" style="color:#0369a1;font-weight:600;">' . htmlspecialchars($base, ENT_QUOTES, 'UTF-8') . '</a>';
                }
                $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Uploaded document</td>';
                $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . $cell;

                // If it's an image stored in our uploads, embed it for print.
                $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
                if ($viewHref !== '' && in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
                    $h .= '<div style="margin-top:10px; border:1px solid #e2e8f0; background:#fff; padding:8px; border-radius:6px;">';
                    $h .= '<img src="' . htmlspecialchars($viewHref, ENT_QUOTES, 'UTF-8') . '" alt="Attachment" style="max-width:100%; max-height:420px; object-fit:contain; display:block; margin:0 auto;" />';
                    $h .= '</div>';
                } elseif ($viewHref !== '' && $ext === 'pdf') {
                    $h .= '<div style="margin-top:6px;font-size:0.75rem;color:#64748b;">PDF attached (opens via link above). Most browsers cannot embed the PDF inside the printed page.</div>';
                }
                if ($viewHref === '' && !preg_match('#^https?://#i', $histDoc) && !str_contains($normPath, 'uploads/physio_history/')) {
                    $h .= '<div style="margin-top:6px;font-size:0.75rem;color:#64748b;">Legacy reference (filename only). Re-upload the file in edit mode to preview it here.</div>';
                }
                $h .= '</td></tr>';
            }

            $ipmRow = $row['interactive_pain_map_data'] ?? [];
            if (is_string($ipmRow)) {
                $tmp = json_decode($ipmRow, true);
                $ipmRow = is_array($tmp) ? $tmp : [];
            }
            if (!is_array($ipmRow)) {
                $ipmRow = [];
            }
            if (!empty($ipmRow)) {
                $mapBits = [];
                foreach ($ipmRow as $rid => $sev) {
                    $mapBits[] = '<strong>' . htmlspecialchars(physio_view_pain_region_label((string) $rid), ENT_QUOTES, 'UTF-8') . ':</strong> ' . (int) $sev . '/10';
                }
                $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Interactive pain map</td>';
                $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . implode('<br>', $mapBits) . '</td></tr>';
            }

            $pain_bits = [];
            $pain_location = trim((string) ($row['pain_location'] ?? ''));
            $pain_type = trim((string) ($row['pain_type'] ?? ''));
            $agg = trim((string) ($row['aggravating_factors'] ?? ''));
            $rel = trim((string) ($row['relieving_factors'] ?? ''));
            $vas = (int) ($row['vas_score'] ?? 0);

            if ($pain_location !== '')
                $pain_bits[] = '<strong>Location:</strong> ' . htmlspecialchars($pain_location);
            // Treat VAS 0 as "not entered" (prevents empty Pain Assessment from showing).
            if ($vas > 0)
                $pain_bits[] = '<strong>VAS Score:</strong> ' . $vas . '/10';
            if ($pain_type !== '')
                $pain_bits[] = '<strong>Type:</strong> ' . htmlspecialchars($pain_type);
            if ($agg !== '')
                $pain_bits[] = '<strong>Aggravating:</strong> ' . htmlspecialchars($agg);
            if ($rel !== '')
                $pain_bits[] = '<strong>Relieving:</strong> ' . htmlspecialchars($rel);

            if (!empty($pain_bits)) {
                $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Pain Assessment</td>';
                $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . implode('<br>', $pain_bits) . '</td></tr>';
            }
            $h .= '</tbody></table></div>';
            $blocks[] = $h;

            // 2. MEDICAL HISTORY TABLE
            $med_bits = [];
            if (!empty($row['past_medical_history']))
                $med_bits[] = '<strong>Medical:</strong> ' . htmlspecialchars($row['past_medical_history']);
            if (!empty($row['past_surgical_history']))
                $med_bits[] = '<strong>Surgical:</strong> ' . htmlspecialchars($row['past_surgical_history']);
            if (!empty($row['relevant_history']))
                $med_bits[] = '<strong>Relevant:</strong> ' . htmlspecialchars($row['relevant_history']);

            if (!empty($med_bits)) {
                $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
                $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Medical History</th></tr></thead>';
                $h .= '<tbody><tr><td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $med_bits) . '</td></tr></tbody></table></div>';
                $blocks[] = $h;
            }

            // 3. OBJECTIVE ASSESSMENT TABLE (only render if it has data)
            $objective_rows_html = '';
            $obs_palp = [];
            $lo = $getArray($row['local_observation'] ?? []);
            if (!empty($lo))
                $obs_palp[] = '<strong>Observation:</strong> ' . htmlspecialchars(implode(', ', $lo));
            if (!empty($row['posture']))
                $obs_palp[] = '<strong>Posture:</strong> ' . htmlspecialchars($row['posture']);
            if (!empty($row['gait']))
                $obs_palp[] = '<strong>Gait:</strong> ' . htmlspecialchars($row['gait']);
            $tend = $getArray($row['tenderness'] ?? []);
            if (!empty($tend))
                $obs_palp[] = '<strong>Tenderness:</strong> ' . htmlspecialchars(implode(', ', $tend));
            if (!empty($row['temperature']))
                $obs_palp[] = '<strong>Temperature:</strong> ' . htmlspecialchars($row['temperature']);
            if (!empty($row['edema']))
                $obs_palp[] = '<strong>Edema:</strong> ' . htmlspecialchars($row['edema']);
            if (!empty($obs_palp)) {
                $objective_rows_html .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Observation & Palpation</td>';
                $objective_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $obs_palp) . '</td></tr>';
            }
            $rom = $getArray($row['rom_data'] ?? []);
            if (!empty($rom)) {
                $objective_rows_html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Range of Motion (ROM)</td>';
                $objective_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . renderJointJsonTable($rom) . '</td></tr>';
            }
            $mmt = $getArray($row['mmt_data'] ?? []);
            if (!empty($mmt)) {
                $objective_rows_html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">MMT Testing</td>';
                $objective_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . renderJointJsonTable($mmt) . '</td></tr>';
            }
            $exam_notes = [];
            if (!empty($row['joint_play']))
                $exam_notes[] = '<strong>Joint Play:</strong> ' . htmlspecialchars($row['joint_play']);
            if (!empty($row['accessory_joint_movement']))
                $exam_notes[] = '<strong>Accessory:</strong> ' . htmlspecialchars($row['accessory_joint_movement']);
            if (!empty($row['additional_exam_notes']))
                $exam_notes[] = '<strong>Notes:</strong> ' . htmlspecialchars($row['additional_exam_notes']);
            if (!empty($exam_notes)) {
                $objective_rows_html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Exam Notes</td>';
                $objective_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $exam_notes) . '</td></tr>';
            }
            if (!empty($row['other_details'])) {
                $objective_rows_html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Other Assessment Details</td>';
                $objective_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . nl2br(htmlspecialchars($row['other_details'])) . '</td></tr>';
            }
            if (trim($objective_rows_html) !== '') {
                $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
                $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Objective Assessment</th></tr></thead>';
                $h .= '<tbody>' . $objective_rows_html . '</tbody></table></div>';
                $blocks[] = $h;
            }

            // 3B. NEURO ASSESSMENT (Reflexes, Dynamics, Balance, Coordination, Muscle tone)
            $nr = $row['neuro_reflexes'] ?? [];
            if (is_string($nr)) {
                $tmp = json_decode($nr, true);
                $nr = is_array($tmp) ? $tmp : [];
            }
            if (!is_array($nr))
                $nr = [];
            $nd = $row['neuro_dynamics'] ?? [];
            if (is_string($nd)) {
                $tmp = json_decode($nd, true);
                $nd = is_array($tmp) ? $tmp : [];
            }
            if (!is_array($nd))
                $nd = [];
            $bal = $row['balance_data'] ?? [];
            if (is_string($bal)) {
                $tmp = json_decode($bal, true);
                $bal = is_array($tmp) ? $tmp : [];
            }
            if (!is_array($bal))
                $bal = [];
            $coord = $row['coordination_data'] ?? [];
            if (is_string($coord)) {
                $tmp = json_decode($coord, true);
                $coord = is_array($tmp) ? $tmp : [];
            }
            if (!is_array($coord))
                $coord = [];
            $tone = $row['muscle_tone_data'] ?? [];
            if (is_string($tone)) {
                $tmp = json_decode($tone, true);
                $tone = is_array($tmp) ? $tmp : [];
            }
            if (!is_array($tone))
                $tone = [];

            // Only render Neuro Assessment if it contains meaningful saved values.
            $neuroRowsHtml = '';

            $refKeys = ['BTR', 'TTR', 'KTR', 'ATR'];
            $refRows = [];
            foreach ($refKeys as $k) {
                if (empty($nr[$k]) || !is_array($nr[$k]))
                    continue;
                $rVal = trim((string) ($nr[$k]['R'] ?? ''));
                $lVal = trim((string) ($nr[$k]['L'] ?? ''));
                $cVal = trim((string) ($nr[$k]['comments'] ?? ''));
                if ($rVal === '' && $lVal === '' && $cVal === '') {
                    continue;
                }
                $refRows[] = '<tr><td style="padding: 6px; border: 1px solid #cbd5e1; background:#f8fafc; font-weight:bold;">' . htmlspecialchars($k, ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td style="padding: 6px; border: 1px solid #cbd5e1;"><strong>R:</strong> ' . htmlspecialchars($rVal, ENT_QUOTES, 'UTF-8')
                    . ' &nbsp; <strong>L:</strong> ' . htmlspecialchars($lVal, ENT_QUOTES, 'UTF-8')
                    . ($cVal !== '' ? ('<div style="margin-top:4px;"><strong>Comments:</strong> ' . nl2br(htmlspecialchars($cVal, ENT_QUOTES, 'UTF-8')) . '</div>') : '')
                    . '</td></tr>';
            }
            $bab = $nr['Babinsky'] ?? ($nr['babinsky'] ?? null);
            if (is_array($bab)) {
                $brVal = trim((string) ($bab['R'] ?? ''));
                $blVal = trim((string) ($bab['L'] ?? ''));
                $bcVal = trim((string) ($bab['comments'] ?? ''));
            } else {
                $brVal = $blVal = $bcVal = '';
            }
            if (is_array($bab) && ($brVal !== '' || $blVal !== '' || $bcVal !== '')) {
                $refRows[] = '<tr><td style="padding: 6px; border: 1px solid #cbd5e1; background:#f8fafc; font-weight:bold;">Babinsky</td>'
                    . '<td style="padding: 6px; border: 1px solid #cbd5e1;"><strong>R:</strong> ' . htmlspecialchars($brVal, ENT_QUOTES, 'UTF-8')
                    . ' &nbsp; <strong>L:</strong> ' . htmlspecialchars($blVal, ENT_QUOTES, 'UTF-8')
                    . ($bcVal !== '' ? ('<div style="margin-top:4px;"><strong>Comments:</strong> ' . nl2br(htmlspecialchars($bcVal, ENT_QUOTES, 'UTF-8')) . '</div>') : '')
                    . '</td></tr>';
            }
            if (!empty($refRows)) {
                $neuroRowsHtml .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background:#f8fafc; font-weight:bold;">Reflexes</td>'
                    . '<td style="padding: 0; border: 1px solid #cbd5e1;"><table style="width:100%; border-collapse:collapse; font-size:0.78rem;">'
                    . implode('', $refRows)
                    . '</table></td></tr>';
            }

            $dynKeys = ['SLR', 'SLUMP', 'PKB', 'ULNT1', 'ULNT2', 'ULNT3'];
            $dynBits = [];
            foreach ($dynKeys as $k) {
                $rowk = $nd[$k] ?? ($nd[strtolower($k)] ?? null);
                if (!is_array($rowk))
                    continue;
                $r = trim((string) ($rowk['R'] ?? ''));
                $l = trim((string) ($rowk['L'] ?? ''));
                $c = (string) ($rowk['sensitive_component'] ?? ($rowk['comments'] ?? ''));
                $c = trim((string) $c);
                if ($r === '' && $l === '' && $c === '')
                    continue;
                $bit = '<strong>' . htmlspecialchars($k, ENT_QUOTES, 'UTF-8') . ':</strong> R ' . htmlspecialchars($r, ENT_QUOTES, 'UTF-8')
                    . ', L ' . htmlspecialchars($l, ENT_QUOTES, 'UTF-8');
                if ($c !== '')
                    $bit .= ' (' . htmlspecialchars($c, ENT_QUOTES, 'UTF-8') . ')';
                $dynBits[] = $bit;
            }
            if (!empty($dynBits)) {
                $neuroRowsHtml .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background:#f8fafc; font-weight:bold;">Neuro Dynamics</td>'
                    . '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height:1.6;">' . implode('<br>', $dynBits) . '</td></tr>';
            }

            $s = trim((string) ($bal['sitting'] ?? ''));
            $st = trim((string) ($bal['standing'] ?? ''));
            if ($s !== '' || $st !== '') {
                $neuroRowsHtml .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background:#f8fafc; font-weight:bold;">Balance</td>'
                    . '<td style="padding: 8px; border: 1px solid #cbd5e1;"><strong>Sitting:</strong> ' . htmlspecialchars($s, ENT_QUOTES, 'UTF-8')
                    . ' &nbsp; <strong>Standing:</strong> ' . htmlspecialchars($st, ENT_QUOTES, 'UTF-8') . '</td></tr>';
            }

            if (!empty($coord)) {
                $bits = [];
                if (!empty($coord['upper_limbs']) && is_array($coord['upper_limbs'])) {
                    $ur = trim((string) ($coord['upper_limbs']['R'] ?? ''));
                    $ul = trim((string) ($coord['upper_limbs']['L'] ?? ''));
                    if ($ur !== '' || $ul !== '') {
                        $bits[] = '<strong>Upper limbs:</strong> R ' . htmlspecialchars($ur, ENT_QUOTES, 'UTF-8')
                            . ', L ' . htmlspecialchars($ul, ENT_QUOTES, 'UTF-8');
                    }
                }
                if (!empty($coord['lower_limbs']) && is_array($coord['lower_limbs'])) {
                    $lr = trim((string) ($coord['lower_limbs']['R'] ?? ''));
                    $ll = trim((string) ($coord['lower_limbs']['L'] ?? ''));
                    if ($lr !== '' || $ll !== '') {
                        $bits[] = '<strong>Lower limbs:</strong> R ' . htmlspecialchars($lr, ENT_QUOTES, 'UTF-8')
                            . ', L ' . htmlspecialchars($ll, ENT_QUOTES, 'UTF-8');
                    }
                }
                $cc = trim((string) ($coord['comments'] ?? ''));
                if ($cc !== '')
                    $bits[] = '<strong>Comments:</strong> ' . nl2br(htmlspecialchars($cc, ENT_QUOTES, 'UTF-8'));
                if (!empty($bits)) {
                    $neuroRowsHtml .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background:#f8fafc; font-weight:bold;">Coordination</td>'
                        . '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height:1.6;">' . implode('<br>', $bits) . '</td></tr>';
                }
            }

            if (!empty($tone)) {
                $lines = [];
                foreach ($tone as $t) {
                    if (!is_array($t))
                        continue;
                    $mus = trim((string) ($t['muscle'] ?? ($t['name'] ?? '')));
                    $r = trim((string) ($t['R'] ?? ($t['right'] ?? '')));
                    $l = trim((string) ($t['L'] ?? ($t['left'] ?? '')));
                    if ($r === '' && $l === '')
                        continue;
                    if ($mus === '')
                        $mus = 'Muscle';
                    $lines[] = '<strong>' . htmlspecialchars($mus, ENT_QUOTES, 'UTF-8') . ':</strong> R ' . htmlspecialchars($r, ENT_QUOTES, 'UTF-8') . ', L ' . htmlspecialchars($l, ENT_QUOTES, 'UTF-8');
                }
                if (!empty($lines)) {
                    $neuroRowsHtml .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background:#f8fafc; font-weight:bold;">Muscle Tone</td>'
                        . '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height:1.6;">' . implode('<br>', $lines) . '</td></tr>';
                }
            }

            if (trim($neuroRowsHtml) !== '') {
                $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
                $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Neuro Assessment</th></tr></thead>';
                $h .= '<tbody>' . $neuroRowsHtml . '</tbody></table></div>';
                $blocks[] = $h;
            }

            // 4. DIAGNOSIS & INVESTIGATION
            $diag_bits = [];
            if (!empty($row['special_tests']))
                $diag_bits[] = '<strong>Special Tests:</strong> ' . htmlspecialchars($row['special_tests']);
            if (!empty($row['differential_diagnosis']))
                $diag_bits[] = '<strong>Diff. Diagnosis:</strong> ' . htmlspecialchars($row['differential_diagnosis']);
            if (!empty($row['investigation_assessment']))
                $diag_bits[] = '<strong>Investigation:</strong> ' . htmlspecialchars($row['investigation_assessment']);
            if (!empty($row['final_diagnosis']))
                $diag_bits[] = '<strong>Final Diagnosis:</strong> ' . htmlspecialchars($row['final_diagnosis']);
            if (!empty($diag_bits)) {
                $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
                $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Diagnosis & Investigation</th></tr></thead>';
                $h .= '<tbody><tr><td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . implode('<br>', $diag_bits) . '</td></tr></tbody></table></div>';
                $blocks[] = $h;
            }

            // 5. MANAGEMENT PLAN (only render if it has data)
            $management_rows_html = '';
            $pat_ed = $getArray($row['patient_education'] ?? []);
            if (!empty($pat_ed)) {
                $management_rows_html .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Patient Education</td>';
                $management_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', array_map('htmlspecialchars', $pat_ed)) . '</td></tr>';
            }
            if (!empty($row['short_term_goals'])) {
                $management_rows_html .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Short Term Goals</td>';
                $management_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['short_term_goals'])) . '</td></tr>';
            }
            if (!empty($row['treatment_given'])) {
                $management_rows_html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Treatment Given</td>';
                $management_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['treatment_given'])) . '</td></tr>';
            }
            if (!empty($row['treatment_notes']) || !empty($row['plan'])) {
                $management_rows_html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Exercise / Plan</td>';
                $management_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['treatment_notes'] ?? $row['plan'] ?? '')) . '</td></tr>';
            }
            if (!empty($row['long_term_goals'])) {
                $management_rows_html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Long Term Goals</td>';
                $management_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['long_term_goals'])) . '</td></tr>';
            }
            if (!empty($row['home_advice'])) {
                $management_rows_html .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Home Advice</td>';
                $management_rows_html .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . nl2br(htmlspecialchars($row['home_advice'])) . '</td></tr>';
            }
            if (trim($management_rows_html) !== '') {
                $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
                $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Management Plan</th></tr></thead>';
                $h .= '<tbody>' . $management_rows_html . '</tbody></table></div>';
                $blocks[] = $h;
            }

            return implode("\n", $blocks);
        }

        function renderJointJsonTable(array $data)
        {
            if (!is_array($data) || empty($data))
                return '';
            $html = '';
            foreach ($data as $j) {
                $hasLeft = false;
                $hasRight = false;
                $validRows = [];
                foreach ($j['rows'] ?? [] as $r) {
                    $movement = trim((string) ($r['movement'] ?? ''));
                    $left = trim((string) ($r['left'] ?? $r['value'] ?? ''));
                    $right = trim((string) ($r['right'] ?? ''));
                    if ($movement === '' && $left === '' && $right === '')
                        continue;
                    if ($left !== '')
                        $hasLeft = true;
                    if ($right !== '')
                        $hasRight = true;
                    $validRows[] = ['movement' => $movement, 'left' => $left, 'right' => $right];
                }
                if (empty($validRows))
                    continue;

                $html .= '<div style="margin-top: 5px; margin-bottom: 10px; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden;">';
                $html .= '<div style="background: #f8fafc; padding: 4px 8px; font-weight: bold; font-size: 0.75rem; border-bottom: 1px solid #e2e8f0;">' . htmlspecialchars($j['jointName'] ?? '') . '</div>';
                $html .= '<table style="width: 100%; border-collapse: collapse; font-size: 0.7rem;">';
                $html .= '<tr style="background: #f1f5f9; text-align: left;"><th style="padding: 4px; border-bottom: 1px solid #e2e8f0;">Movement</th>';
                if ($hasLeft)
                    $html .= '<th style="padding: 4px; border-bottom: 1px solid #e2e8f0; text-align: center;">' . ($hasRight ? 'Left' : 'Left / Value') . '</th>';
                if ($hasRight)
                    $html .= '<th style="padding: 4px; border-bottom: 1px solid #e2e8f0; text-align: center;">Right</th>';
                $html .= '</tr>';

                foreach ($validRows as $r) {
                    $html .= '<tr>';
                    $html .= '<td style="padding: 4px; border-bottom: 1px solid #f1f5f9;">' . htmlspecialchars($r['movement']) . '</td>';
                    if ($hasLeft)
                        $html .= '<td style="padding: 4px; border-bottom: 1px solid #f1f5f9; text-align: center;">' . htmlspecialchars($r['left']) . '</td>';
                    if ($hasRight)
                        $html .= '<td style="padding: 4px; border-bottom: 1px solid #f1f5f9; text-align: center;">' . htmlspecialchars($r['right']) . '</td>';
                    $html .= '</tr>';
                }
                $html .= '</table></div>';
            }
            return $html;
        }
    }
    ?>

    <div id="physio-print-template" aria-hidden="true" style="color: #0f172a; font-family: Arial, sans-serif;">
        <div class="print-page" style="background: #fff; max-width: 210mm; margin: 0 auto; padding: 16mm;">
            <?php if ($print_branding_watermark !== ''): ?>
                <div class="print-watermark" aria-hidden="true">
                    <?php echo nl2br(htmlspecialchars($print_branding_watermark, ENT_QUOTES, 'UTF-8')); ?>
                </div>
            <?php endif; ?>
            <div
                style="display: flex; align-items: center; justify-content: center; gap: 20px; border-bottom: 2px solid #cbd5e1; padding-bottom: 15px; margin-bottom: 20px;">
                <?php if (!empty($report_branding['logo_url'])): ?>
                    <img src="<?php echo htmlspecialchars($report_branding['logo_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="Logo"
                        style="max-height: 60px;">
                <?php endif; ?>
                <div style="text-align: center;">
                    <h2
                        style="margin: 0; font-size: 14px; text-transform: uppercase; letter-spacing: 1px; color: #0f172a;">
                        Centre for Sports Science</h2>
                    <p style="margin: 5px 0 0; font-size: 10px; color: #475569;">(In Association with Department of
                        Youth Empowerment and Sports-Govt of Karnataka)</p>
                </div>
            </div>

            <div class="physio-flow-block">
                <table
                    style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.85rem; border: 1px solid #cbd5e1;">
                    <thead>
                        <tr>
                            <th colspan="2"
                                style="background: #0f172a; color: #ffffff; padding: 12px; text-align: center; font-size: 1.1rem; text-transform: uppercase; letter-spacing: 1px;">
                                Physiotherapy Consultation Report</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td
                                style="width: 30%; padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">
                                Name</td>
                            <td style="padding: 10px; border: 1px solid #cbd5e1; font-weight: 700; font-size: 1rem;">
                                <?php echo htmlspecialchars((string) ($athlete['full_name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?>
                            </td>
                        </tr>
                        <tr>
                            <td
                                style="padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">
                                Demographics</td>
                            <td style="padding: 10px; border: 1px solid #cbd5e1;">
                                <?php
                                $age_str = 'N/A';
                                if (!empty($athlete['dob'])) {
                                    try {
                                        $birthDate = new DateTime($athlete['dob']);
                                        $today = new DateTime();
                                        $age_str = $today->diff($birthDate)->y . ' years';
                                    } catch (Exception $e) {
                                    }
                                }
                                $gender = !empty($athlete['gender']) ? htmlspecialchars((string) $athlete['gender'], ENT_QUOTES, 'UTF-8') : 'N/A';
                                $dob = !empty($athlete['dob']) ? htmlspecialchars((string) $athlete['dob'], ENT_QUOTES, 'UTF-8') : 'N/A';
                                echo "<strong>Gender:</strong> $gender &nbsp;|&nbsp; <strong>DOB:</strong> $dob &nbsp;|&nbsp; <strong>Age:</strong> $age_str";
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <td
                                style="padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">
                                Contact</td>
                            <td style="padding: 10px; border: 1px solid #cbd5e1;">
                                <?php
                                $phone = !empty($athlete['phone']) ? htmlspecialchars((string) $athlete['phone'], ENT_QUOTES, 'UTF-8') : 'N/A';
                                $email = !empty($athlete['email']) ? htmlspecialchars((string) $athlete['email'], ENT_QUOTES, 'UTF-8') : 'N/A';
                                echo "<strong>Phone:</strong> $phone &nbsp;|&nbsp; <strong>Email:</strong> $email";
                                ?>
                            </td>
                        </tr>
                        <?php if (trim((string) ($case['primary_complaint'] ?? '')) !== ''): ?>
                            <tr>
                                <td
                                    style="padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">
                                    Primary Complaint</td>
                                <td style="padding: 10px; border: 1px solid #cbd5e1;">
                                    <?php echo htmlspecialchars((string) ($case['primary_complaint'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                        <tr>
                            <td
                                style="padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">
                                Case Information</td>
                            <td style="padding: 10px; border: 1px solid #cbd5e1;">Case ID: <?php echo (int) $case_id; ?>
                                | Registration ID: <?php echo (int) $registration_id; ?></td>
                        </tr>
                        <?php if ($print_report_date_fmt !== ''): ?>
                            <tr>
                                <td
                                    style="padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">
                                    Report Date</td>
                                <td style="padding: 10px; border: 1px solid #cbd5e1;">
                                    <?php echo htmlspecialchars($print_report_date_fmt, ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php echo renderPhysioSessionDetailed($report_payload, $athlete); ?>

            <?php if ($has_pain_data): ?>
                <!-- Pain map visual (cloned from the interactive UI before printing) -->
                <div id="print-pain-map-section" class="print-section" style="margin-top: 18px;">
                    <h3
                        style="margin:0 0 10px; font-size:12px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:#0f172a;">
                        Interactive Pain Mapping System</h3>
                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 12px; align-items:start;">
                        <div style="border:1px solid #cbd5e1; border-radius:10px; padding:10px;">
                            <div
                                style="font-size:10px; font-weight:800; text-transform:uppercase; color:#64748b; margin-bottom:8px;">
                                Anterior (Front)</div>
                            <div id="print-anterior-map"></div>
                        </div>
                        <div style="border:1px solid #cbd5e1; border-radius:10px; padding:10px;">
                            <div
                                style="font-size:10px; font-weight:800; text-transform:uppercase; color:#64748b; margin-bottom:8px;">
                                Posterior (Back)</div>
                            <div id="print-posterior-map"></div>
                        </div>
                    </div>
                    <div style="margin-top:8px; font-size:10px; color:#64748b;">If the map is empty, ensure pain regions
                        were marked and saved.</div>
                </div>
            <?php endif; ?>

            <!-- Pain trend graph (optional on print) -->
            <div id="print-pain-trend-section" class="print-section" style="margin-top: 18px; display:none;">
                <h3
                    style="margin:0 0 10px; font-size:12px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:#0f172a;">
                    Pain Trend (VAS)</h3>
                <div style="border:1px solid #cbd5e1; border-radius:10px; padding:12px; background:#fff;">
                    <canvas id="print-pain-trend-canvas" width="900" height="320"
                        style="width:100%; height:auto; display:block;"></canvas>
                </div>
                <div style="margin-top:8px; font-size:10px; color:#64748b;">Graph is taken from the saved VAS scores
                    (same data as Recovery Analytics).</div>
            </div>

            <!-- Strength Progress MMT (optional on print) -->
            <div id="print-mmt-section" class="print-section" style="margin-top: 18px; display:none;">
                <h3
                    style="margin:0 0 10px; font-size:12px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:#0f172a;">
                    Strength Progress (MMT)</h3>
                <div style="border:1px solid #cbd5e1; border-radius:10px; padding:12px; background:#fff;">
                    <div id="print-mmt-title"
                        style="font-size:11px; font-weight:bold; color:#334155; margin-bottom:10px; text-transform:uppercase; letter-spacing:0.025em; border-left:3px solid #38bdf8; padding-left:8px;">
                    </div>
                    <canvas id="print-mmt-canvas" width="900" height="320"
                        style="width:100%; height:auto; display:block;"></canvas>
                </div>
                <div style="margin-top:8px; font-size:10px; color:#64748b;">Muscle strength grades (0-5) across clinical
                    sessions.</div>
            </div>

            <!-- Mobility Comparison ROM (optional on print) -->
            <div id="print-rom-section" class="print-section" style="margin-top: 18px; display:none;">
                <h3
                    style="margin:0 0 10px; font-size:12px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:#0f172a;">
                    Mobility Comparison (ROM)</h3>
                <div style="border:1px solid #cbd5e1; border-radius:10px; padding:12px; background:#fff;">
                    <div id="print-rom-title"
                        style="font-size:11px; font-weight:bold; color:#334155; margin-bottom:10px; text-transform:uppercase; letter-spacing:0.025em; border-left:3px solid #0ea5e9; padding-left:8px;">
                    </div>
                    <canvas id="print-rom-canvas" width="900" height="320"
                        style="width:100%; height:auto; display:block;"></canvas>
                </div>
                <div style="margin-top:8px; font-size:10px; color:#64748b;">Range of motion values (degrees) compared
                    across sessions.</div>
            </div>

            <div
                style="margin-top: 40px; border-top: 1px solid #cbd5e1; padding-top: 20px; display: flex; justify-content: flex-end; page-break-inside: avoid;">
                <div style="text-align: center; width: 250px;">
                    <div
                        style="border-bottom: 1px solid #0f172a; padding-bottom: 5px; font-weight: bold; color: #0f172a;">
                        <?php echo htmlspecialchars($spec_name ?? '', ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <div
                        style="font-size: 10px; font-weight: bold; color: #475569; margin-top: 5px; text-transform: uppercase; letter-spacing: 0.05em;">
                        Physiotherapist & Dept Seal</div>
                    <div style="font-size: 9px; color: #94a3b8; margin-top: 2px;">Department of Physiotherapy</div>
                </div>
            </div>

            <div style="margin-top: 30px; font-size: 9px; color: #94a3b8; text-align: center;">
                Report date <?php echo htmlspecialchars($print_report_date_fmt, ENT_QUOTES, 'UTF-8'); ?> · Sports
                Science Engine — Clinical Physiotherapy
            </div>

            <?php if ($print_branding_footer !== ''): ?>
                <div class="print-brand-footer">
                    <?php echo nl2br(htmlspecialchars($print_branding_footer, ENT_QUOTES, 'UTF-8')); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <style>
        /* Hide specific UI elements in the report viewer */
        .remove-dynamic-row,
        #physio-phase-4-form {
            display: none !important;
        }

        <?php if (!$can_edit_report): ?>
            .section-visibility-wrapper {
                display: none !important;
            }

            #physio-clinical-form .no-print,
            #btn-add-complaint,
            #btn-add-observation,
            #btn-add-tenderness,
            #rom-select,
            #mmt-select,
            #add-rom-btn,
            #add-mmt-btn {
                display: none !important;
            }

        <?php endif; ?>
        #physio-print-template {
            display: none;
        }

        #physio-print-template {
            color: #0f172a;
            font-family: Arial, sans-serif;
        }

        #physio-print-template .print-page {
            background: #fff;
            max-width: 210mm;
            margin: 0 auto;
            padding: 16mm;
            position: relative;
            overflow: hidden;
        }

        .print-watermark {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%) rotate(-18deg);
            width: 90%;
            text-align: center;
            font-size: 46px;
            font-weight: 800;
            line-height: 1.1;
            color: rgba(15, 23, 42, 0.08);
            z-index: 0;
            pointer-events: none;
            user-select: none;
            white-space: pre-wrap;
        }

        #physio-print-template .physio-flow-block,
        #physio-print-template .print-section {
            position: relative;
            z-index: 2;
        }

        .print-brand-footer {
            margin-top: 14px;
            padding-top: 10px;
            border-top: 1px solid #e2e8f0;
            font-size: 10px;
            color: #64748b;
            text-align: center;
            position: relative;
            z-index: 2;
            white-space: pre-wrap;
        }

        .print-header {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 14px;
        }

        .print-header-branding {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .print-logo {
            max-height: 54px;
            max-width: 160px;
            object-fit: contain;
            display: block;
        }

        .print-header h1 {
            margin: 2px 0 4px;
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
        }

        .print-header p,
        .print-meta {
            margin: 0;
            font-size: 11px;
            color: #475569;
            line-height: 1.5;
        }

        .print-kicker {
            color: #0369a1 !important;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        .print-section {
            break-inside: avoid;
            margin: 0 0 12px;
        }

        .print-section h3 {
            margin: 0;
            padding: 8px 10px;
            background: #e2e8f0;
            color: #0f172a;
            font-size: 12px;
            font-weight: 900;
            text-transform: uppercase;
            border: 1px solid #cbd5e1;
        }

        .print-table,
        .mini-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }

        .print-table th,
        .print-table td,
        .mini-table th,
        .mini-table td {
            border: 1px solid #cbd5e1;
            padding: 7px 8px;
            vertical-align: top;
            line-height: 1.45;
        }

        .print-table th {
            width: 28%;
            background: #f8fafc;
            text-align: left;
        }

        .mini-table th {
            background: #f8fafc;
            text-align: left;
        }

        .joint-box {
            border: 1px solid #cbd5e1;
            margin-top: 8px;
            break-inside: avoid;
        }

        .joint-title {
            background: #f8fafc;
            padding: 7px 8px;
            font-size: 11px;
            font-weight: 800;
            border-bottom: 1px solid #cbd5e1;
        }

        .print-signature {
            margin-top: 28px;
            display: flex;
            justify-content: flex-end;
        }

        .print-signature div {
            min-width: 220px;
            text-align: center;
        }

        .print-signature span {
            display: block;
            border-top: 1px solid #0f172a;
            margin-bottom: 8px;
        }

        .print-signature small {
            display: block;
            color: #64748b;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .08em;
            margin-top: 2px;
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 10mm;
            }

            body {
                background: #fff !important;
            }

            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            body>*:not(#physio-print-template) {
                display: none !important;
            }

            #physio-print-template {
                display: block !important;
            }

            #physio-print-template .print-page {
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
            }
        }

        /* Print pain map styling */
        #print-anterior-map svg,
        #print-posterior-map svg {
            width: 100%;
            max-width: 260px;
            height: auto;
            display: block;
            margin: 0 auto;
        }

        #print-anterior-map svg path.body-region,
        #print-posterior-map svg path.body-region {
            fill: #e5e7eb;
            stroke: #94a3b8;
            stroke-width: 2.5;
        }

        #print-anterior-map svg path.severity-1,
        #print-posterior-map svg path.severity-1 {
            fill: #d9f99d;
        }

        #print-anterior-map svg path.severity-2,
        #print-posterior-map svg path.severity-2 {
            fill: #bef264;
        }

        #print-anterior-map svg path.severity-3,
        #print-posterior-map svg path.severity-3 {
            fill: #fef08a;
        }

        #print-anterior-map svg path.severity-4,
        #print-posterior-map svg path.severity-4 {
            fill: #facc15;
        }

        #print-anterior-map svg path.severity-5,
        #print-posterior-map svg path.severity-5 {
            fill: #fb923c;
        }

        #print-anterior-map svg path.severity-6,
        #print-posterior-map svg path.severity-6 {
            fill: #f97316;
        }

        #print-anterior-map svg path.severity-7,
        #print-posterior-map svg path.severity-7 {
            fill: #ea580c;
        }

        #print-anterior-map svg path.severity-8,
        #print-posterior-map svg path.severity-8 {
            fill: #ef4444;
        }

        #print-anterior-map svg path.severity-9,
        #print-posterior-map svg path.severity-9 {
            fill: #dc2626;
        }

        #print-anterior-map svg path.severity-10,
        #print-posterior-map svg path.severity-10 {
            fill: #991b1b;
        }
    </style>

    <?php include __DIR__ . '/includes/physio_report_workspace_scripts.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        const physioSavedPayload = <?php echo json_encode($report_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS); ?>;
        const physioCanEdit = <?php echo $can_edit_report ? 'true' : 'false'; ?>;
        const physioCaseId = <?php echo (int) ($case_id ?? 0); ?>;

        const btnPrintPhysioReport = document.getElementById('btnPrintPhysioReport');
        const printModal = document.getElementById('physio-print-options');
        const btnPrintConfirm = document.getElementById('btnPrintConfirm');
        const btnCancelPrint = document.getElementById('btnPrintCancel');
        const trendSection = document.getElementById('print-pain-trend-section');
        const trendCanvas = document.getElementById('print-pain-trend-canvas');
        let painTrendChart = null;
        let mmtChart = null;
        let romChart = null;

        function openPrintModal() {
            if (!printModal) return;
            printModal.classList.remove('hidden');
            printModal.classList.add('flex');
        }
        function closePrintModal() {
            if (!printModal) return;
            printModal.classList.add('hidden');
            printModal.classList.remove('flex');
        }

        async function buildPainTrendChart(rows) {
            if (!trendSection || !trendCanvas || !window.Chart) return;
            trendSection.style.display = '';
            try {
                const labels = rows.map(r => String(r.date || ''));
                const values = rows.map(r => (r.vas_score === null || r.vas_score === undefined) ? null : Number(r.vas_score));

                if (painTrendChart) {
                    try { painTrendChart.destroy(); } catch (e) { }
                    painTrendChart = null;
                }
                const ctx = trendCanvas.getContext('2d');
                painTrendChart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels,
                        datasets: [{
                            label: 'VAS (0–10)',
                            data: values,
                            borderColor: '#0284c7',
                            backgroundColor: 'rgba(2,132,199,0.12)',
                            borderWidth: 2,
                            pointRadius: 3,
                            pointHoverRadius: 4,
                            tension: 0.25,
                            fill: true,
                            spanGaps: true,
                        }]
                    },
                    options: {
                        responsive: false,
                        maintainAspectRatio: true,
                        animation: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            y: {
                                min: 0,
                                max: 10,
                                ticks: { stepSize: 1, color: '#334155', font: { size: 10 } },
                                grid: { color: '#e2e8f0' }
                            },
                            x: {
                                ticks: { color: '#334155', font: { size: 10 }, maxRotation: 45, minRotation: 0 },
                                grid: { display: false }
                            }
                        }
                    }
                });

                await new Promise(r => setTimeout(r, 300));
            } catch (e) {
                trendSection.style.display = '';
            }
        }

        async function buildMMTProgressChart(rows) {
            const section = document.getElementById('print-mmt-section');
            const canvas = document.getElementById('print-mmt-canvas');
            const titleEl = document.getElementById('print-mmt-title');
            if (!section || !canvas || !rows.length) return;

            let joint = '';
            let movement = '';
            if (physioSavedPayload.mmt_data && physioSavedPayload.mmt_data[0]) {
                joint = physioSavedPayload.mmt_data[0].jointName || '';
                if (physioSavedPayload.mmt_data[0].rows && physioSavedPayload.mmt_data[0].rows[0]) {
                    movement = physioSavedPayload.mmt_data[0].rows[0].movement || '';
                }
            }
            if (!joint) {
                for (let d of rows) {
                    if (d.mmt && d.mmt[0]) {
                        joint = d.mmt[0].jointName || '';
                        if (d.mmt[0].rows && d.mmt[0].rows[0]) {
                            movement = d.mmt[0].rows[0].movement || '';
                        }
                        break;
                    }
                }
            }
            if (!joint) { section.style.display = 'none'; return; }

            section.style.display = '';
            titleEl.textContent = `Target: ${joint} — ${movement}`;

            const labels = rows.map(r => r.date);
            const leftValues = rows.map(d => {
                const j = (d.mmt || []).find(x => x.jointName === joint);
                const r = (j?.rows || []).find(x => x.movement === movement);
                return (r && r.left !== '') ? parseFloat(r.left) : null;
            });
            const rightValues = rows.map(d => {
                const j = (d.mmt || []).find(x => x.jointName === joint);
                const r = (j?.rows || []).find(x => x.movement === movement);
                return (r && r.right !== '') ? parseFloat(r.right) : null;
            });

            if (mmtChart) { try { mmtChart.destroy(); } catch (e) { } }
            const ctx = canvas.getContext('2d');
            mmtChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels,
                    datasets: [
                        { label: 'Left', data: leftValues, borderColor: '#38bdf8', stepped: true, fill: false, tension: 0, spanGaps: true, pointRadius: 4 },
                        { label: 'Right', data: rightValues, borderColor: '#fb7185', stepped: true, fill: false, tension: 0, spanGaps: true, pointRadius: 4 }
                    ]
                },
                options: {
                    responsive: false,
                    maintainAspectRatio: true,
                    animation: false,
                    scales: {
                        y: { min: 0, max: 5, ticks: { stepSize: 1, color: '#334155', font: { size: 10 } } },
                        x: { ticks: { color: '#334155', font: { size: 10 } } }
                    },
                    plugins: { legend: { display: true, position: 'bottom', labels: { boxWidth: 12, font: { size: 10 } } } }
                }
            });
            await new Promise(r => setTimeout(r, 300));
        }

        async function buildROMComparisonChart(rows) {
            const section = document.getElementById('print-rom-section');
            const canvas = document.getElementById('print-rom-canvas');
            const titleEl = document.getElementById('print-rom-title');
            if (!section || !canvas || !rows.length) return;

            let joint = '';
            let movement = '';
            if (physioSavedPayload.rom_data && physioSavedPayload.rom_data[0]) {
                joint = physioSavedPayload.rom_data[0].jointName || '';
                if (physioSavedPayload.rom_data[0].rows && physioSavedPayload.rom_data[0].rows[0]) {
                    movement = physioSavedPayload.rom_data[0].rows[0].movement || '';
                }
            }
            if (!joint) {
                for (let d of rows) {
                    if (d.rom && d.rom[0]) {
                        joint = d.rom[0].jointName || '';
                        if (d.rom[0].rows && d.rom[0].rows[0]) {
                            movement = d.rom[0].rows[0].movement || '';
                        }
                        break;
                    }
                }
            }
            if (!joint) { section.style.display = 'none'; return; }

            section.style.display = '';
            titleEl.textContent = `Target: ${joint} — ${movement}`;

            const labels = rows.map(r => r.date);
            const leftValues = rows.map(d => {
                const j = (d.rom || []).find(x => x.jointName === joint);
                const r = (j?.rows || []).find(x => x.movement === movement);
                return (r && r.left !== '') ? parseFloat(r.left) : null;
            });
            const rightValues = rows.map(d => {
                const j = (d.rom || []).find(x => x.jointName === joint);
                const r = (j?.rows || []).find(x => x.movement === movement);
                return (r && r.right !== '') ? parseFloat(r.right) : null;
            });

            if (romChart) { try { romChart.destroy(); } catch (e) { } }
            const ctx = canvas.getContext('2d');
            romChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Left',
                            data: leftValues,
                            borderColor: '#0ea5e9',
                            backgroundColor: 'rgba(14, 165, 233, 0.1)',
                            fill: true,
                            pointRadius: 3,
                            pointBackgroundColor: '#0ea5e9',
                            tension: 0.3
                        },
                        {
                            label: 'Right',
                            data: rightValues,
                            borderColor: '#e11d48',
                            backgroundColor: 'rgba(225, 29, 72, 0.1)',
                            fill: true,
                            pointRadius: 3,
                            pointBackgroundColor: '#e11d48',
                            tension: 0.3
                        }
                    ]
                },
                options: {
                    responsive: false,
                    maintainAspectRatio: true,
                    animation: false,
                    scales: {
                        y: { beginAtZero: true, ticks: { color: '#334155', font: { size: 10 } } },
                        x: { ticks: { color: '#334155', font: { size: 10 } } }
                    },
                    plugins: { legend: { display: true, position: 'bottom', labels: { boxWidth: 12, font: { size: 10 } } } }
                }
            });
            await new Promise(r => setTimeout(r, 300));
        }

        async function doPrint() {
            const includeTrend = document.getElementById('chkPrintPainTrend')?.checked ?? false;
            const includeMap = document.getElementById('chkPrintPainMap')?.checked ?? false;
            const includeMMT = document.getElementById('chkPrintStrengthProgress')?.checked ?? false;
            const includeROM = document.getElementById('chkPrintMobilityComparison')?.checked ?? false;

            closePrintModal();

            let analyticsData = [];
            if (includeTrend || includeMMT || includeROM) {
                try {
                    const resp = await fetch('ajax_get_physio_analytics.php?case_id=' + encodeURIComponent(String(physioCaseId)), { credentials: 'same-origin' });
                    const data = await resp.json();
                    analyticsData = (data && data.success && Array.isArray(data.data)) ? data.data : [];
                } catch (e) {
                    console.error('Failed to fetch analytics', e);
                }
            }

            // Handle Pain Trend
            if (includeTrend && trendSection) {
                await buildPainTrendChart(analyticsData);
            } else if (trendSection) {
                trendSection.style.display = 'none';
                if (painTrendChart) { try { painTrendChart.destroy(); } catch (e) { } painTrendChart = null; }
            }

            // Handle MMT
            const mmtSection = document.getElementById('print-mmt-section');
            if (includeMMT && mmtSection) {
                await buildMMTProgressChart(analyticsData);
            } else if (mmtSection) {
                mmtSection.style.display = 'none';
                if (mmtChart) { try { mmtChart.destroy(); } catch (e) { } mmtChart = null; }
            }

            // Handle ROM
            const romSection = document.getElementById('print-rom-section');
            if (includeROM && romSection) {
                await buildROMComparisonChart(analyticsData);
            } else if (romSection) {
                romSection.style.display = 'none';
                if (romChart) { try { romChart.destroy(); } catch (e) { } romChart = null; }
            }

            // Handle Pain Map
            const mapSection = document.getElementById('print-pain-map-section');
            if (mapSection) {
                mapSection.style.display = includeMap ? '' : 'none';
            }

            fillPrintPainMaps();
            window.print();
        }

        if (btnPrintPhysioReport) btnPrintPhysioReport.addEventListener('click', openPrintModal);
        if (btnCancelPrint) btnCancelPrint.addEventListener('click', closePrintModal);
        if (printModal) printModal.addEventListener('click', (e) => { if (e.target === printModal) closePrintModal(); });
        if (btnPrintConfirm) btnPrintConfirm.addEventListener('click', doPrint);

        function fillPrintPainMaps() {
            const srcAnt = document.getElementById('anterior-map');
            const srcPost = document.getElementById('posterior-map');
            const dstAnt = document.getElementById('print-anterior-map');
            const dstPost = document.getElementById('print-posterior-map');
            if (dstAnt) dstAnt.innerHTML = srcAnt ? srcAnt.innerHTML : '';
            if (dstPost) dstPost.innerHTML = srcPost ? srcPost.innerHTML : '';
        }

        window.addEventListener('beforeprint', fillPrintPainMaps);
        window.addEventListener('afterprint', function () {
            if (trendSection) trendSection.style.display = 'none';
            if (painTrendChart) { try { painTrendChart.destroy(); } catch (e) { } painTrendChart = null; }
            const mmtSection = document.getElementById('print-mmt-section');
            if (mmtSection) mmtSection.style.display = 'none';
            if (mmtChart) { try { mmtChart.destroy(); } catch (e) { } mmtChart = null; }
            const romSection = document.getElementById('print-rom-section');
            if (romSection) romSection.style.display = 'none';
            if (romChart) { try { romChart.destroy(); } catch (e) { } romChart = null; }
        });

        function applyPhysioPayload(payload) {
            if (!payload) return;

            const escapeAttr = window.escapeAttr || ((s) => String(s).replace(/"/g, '&quot;'));

            function querySetVal(parent, selector, val) {
                if (!parent) return;
                const el = parent.querySelector(selector);
                if (el) el.value = val || '';
            }

            function addRows(containerId, list, placeholder) {
                if (!Array.isArray(list)) return;
                const cont = document.getElementById(containerId);
                if (!cont) return;
                cont.innerHTML = '';
                list.forEach(val => {
                    const row = document.createElement('div');
                    row.className = 'flex items-start gap-2';
                    const hideBtn = !physioCanEdit ? 'style="display:none"' : '';
                    row.innerHTML = `
                <input type="text" class="input-base mt-0 flex-1" placeholder="${escapeAttr(placeholder)}" value="${escapeAttr(val)}">
                <button type="button" class="btn-secondary px-3 py-2 text-red-500 remove-dynamic-row" ${hideBtn}><i class="fas fa-trash"></i></button>
            `;
                    cont.appendChild(row);
                    row.querySelector('.remove-dynamic-row').onclick = () => row.remove();
                });
            }

            function applyJointTable(containerId, data, type) {
                if (!Array.isArray(data) || !data.length) return;
                const cont = document.getElementById(containerId);
                if (!cont) return;
                const empty = cont.parentElement.querySelector('.italic');
                if (empty) empty.style.display = 'none';

                data.forEach(jointObj => {
                    const jointName = jointObj.jointName || jointObj.joint_name || jointObj.joint || jointObj.name || '';
                    if (!jointName || !window.buildJointTable) return;
                    const tableHtml = window.buildJointTable(jointName, type);
                    const wrapper = document.createElement('div');
                    wrapper.innerHTML = tableHtml;
                    cont.appendChild(wrapper.firstElementChild);

                    const lastTable = cont.lastElementChild;
                    (jointObj.rows || []).forEach(rowData => {
                        const movementNorm = String(rowData.movement || '').trim();
                        const trs = lastTable.querySelectorAll('tbody tr');
                        for (const tr of trs) {
                            const movementCell = tr.querySelector('td:first-child');
                            const cellText = movementCell ? movementCell.innerText.replace(/\s+/g, ' ').trim() : '';
                            if (!movementCell || cellText !== movementNorm) {
                                continue;
                            }
                            const cells = tr.querySelectorAll('td');
                            const leftVal = rowData.left !== undefined && rowData.left !== null ? String(rowData.left) : (rowData.value !== undefined ? String(rowData.value) : '');
                            const rightVal = rowData.right !== undefined && rowData.right !== null ? String(rowData.right) : '';
                            if (cells.length >= 4) {
                                const selL = cells[1].querySelector('select');
                                const selR = cells[3].querySelector('select');
                                const inpL = cells[1].querySelector('input');
                                const inpR = cells[3].querySelector('input');
                                if (selL) {
                                    selL.value = leftVal;
                                    if (typeof window.updateMMTDesc === 'function') window.updateMMTDesc(selL);
                                } else if (inpL) inpL.value = leftVal;
                                if (selR) {
                                    selR.value = rightVal;
                                    if (typeof window.updateMMTDesc === 'function') window.updateMMTDesc(selR);
                                } else if (inpR) inpR.value = rightVal;
                            } else if (cells.length >= 2) {
                                const v = rowData.value !== undefined && rowData.value !== null && String(rowData.value) !== ''
                                    ? String(rowData.value)
                                    : leftVal;
                                const sel = cells[1].querySelector('select');
                                const inp = cells[1].querySelector('input');
                                if (sel) {
                                    sel.value = v;
                                    if (typeof window.updateMMTDesc === 'function') window.updateMMTDesc(sel);
                                } else if (inp) inp.value = v;
                            }
                            break;
                        }
                    });
                });
            }

            try {
                function setNeuroRadioChecked(name, value) {
                    if (value === undefined || value === null || value === '') return;
                    document.querySelectorAll('input[name="' + name.replace(/"/g, '') + '"]').forEach(function (inp) {
                        inp.checked = String(inp.value) === String(value);
                    });
                }

                // 1. Report date & Referred by (header grid — IDs are on #physio-report-root, not inside #section-identification)
                const reportDateInp = document.getElementById('report-date-input');
                if (reportDateInp && payload.report_date) {
                    reportDateInp.value = String(payload.report_date).trim();
                }
                const refBy = document.getElementById('physio-referred-by');
                if (refBy) refBy.value = (payload.referred_by !== undefined && payload.referred_by !== null) ? String(payload.referred_by) : '';

                // 2. Subjective (history) — use explicit field IDs (section-medical does not exist)
                addRows('chief-complaints-container', payload.chief_complaints, 'Enter chief complaint');
                const hopiEl = document.getElementById('physio-hopi');
                if (hopiEl) hopiEl.value = payload.hopi || '';
                const pmh = document.getElementById('physio-past-medical-history');
                if (pmh) pmh.value = payload.past_medical_history || '';
                const psh = document.getElementById('physio-past-surgical-history');
                if (psh) psh.value = payload.past_surgical_history || '';
                const rh = document.getElementById('physio-relevant-history');
                if (rh) rh.value = payload.relevant_history || '';
                const om = document.getElementById('physio-ongoing-medications');
                if (om) om.value = payload.ongoing_medications || '';
                const hdoc = document.getElementById('physio-history-document-path');
                if (hdoc) hdoc.value = payload.history_document_path || '';
                const fileMsg = document.getElementById('file-upload-msg');
                var histPath = (payload.history_document_path || '').trim();
                var formEl = document.getElementById('physio-clinical-form');
                var ridInp = formEl ? formEl.querySelector('input[name="report_id"]') : null;
                var rid = ridInp && ridInp.value ? parseInt(ridInp.value, 10) : 0;
                if (typeof window.__physioRevokeHistoryBlob === 'function') window.__physioRevokeHistoryBlob();
                if (histPath && /uploads\/physio_history\//i.test(histPath.replace(/\\/g, '/')) && rid > 0 && typeof window.__physioRenderHistoryAttachmentPreview === 'function') {
                    var fn = histPath.replace(/^.*[\\/]/, '');
                    window.__physioRenderHistoryAttachmentPreview('physio_history_document_view.php?report_id=' + rid, fn, null);
                    if (fileMsg) {
                        fileMsg.textContent = 'Saved attachment: ' + fn;
                        fileMsg.className = 'text-xs mt-1 text-slate-600 font-medium';
                        fileMsg.classList.remove('hidden');
                    }
                } else if (histPath) {
                    if (typeof window.__physioRenderHistoryAttachmentPreview === 'function') {
                        window.__physioRenderHistoryAttachmentPreview('', '', null);
                    }
                    if (fileMsg) {
                        fileMsg.textContent = 'Saved reference: ' + histPath + (/\/|\\/.test(histPath) ? '' : ' (re-upload file to enable preview)');
                        fileMsg.className = 'text-xs mt-1 text-slate-600 font-medium';
                        fileMsg.classList.remove('hidden');
                    }
                } else {
                    if (typeof window.__physioRenderHistoryAttachmentPreview === 'function') {
                        window.__physioRenderHistoryAttachmentPreview('', '', null);
                    }
                    if (fileMsg) {
                        fileMsg.textContent = '';
                        fileMsg.classList.add('hidden');
                    }
                }

                // 3. Pain assessment (VAS, type, text + interactive map)
                const sectionPain = document.getElementById('section-pain');
                const painLocHidden = document.getElementById('physio-pain-location');
                if (painLocHidden) painLocHidden.value = payload.pain_location || '';
                const vasSlider = document.getElementById('vas-slider');
                if (vasSlider) {
                    vasSlider.value = payload.vas_score !== undefined && payload.vas_score !== null ? String(payload.vas_score) : '0';
                    vasSlider.dispatchEvent(new Event('input'));
                }
                const painType = document.getElementById('physio-pain-type');
                if (painType) painType.value = payload.pain_type || '';
                const agg = document.getElementById('physio-aggravating-factors');
                if (agg) agg.value = payload.aggravating_factors || '';
                const rel = document.getElementById('physio-relieving-factors');
                if (rel) rel.value = payload.relieving_factors || '';
                if (typeof window.__physioSetPainMapData === 'function' && payload.interactive_pain_map_data && typeof payload.interactive_pain_map_data === 'object') {
                    window.__physioSetPainMapData(payload.interactive_pain_map_data);
                }

                // 4. Neuro assessment
                const nr = payload.neuro_reflexes;
                if (nr && typeof nr === 'object') {
                    [['BTR', 'neuro_btr_r', 'neuro_btr_l', 'neuro_btr_c'], ['TTR', 'neuro_ttr_r', 'neuro_ttr_l', 'neuro_ttr_c'], ['KTR', 'neuro_ktr_r', 'neuro_ktr_l', 'neuro_ktr_c'], ['ATR', 'neuro_atr_r', 'neuro_atr_l', 'neuro_atr_c']].forEach(function (row) {
                        const key = row[0];
                        const block = nr[key];
                        if (!block || typeof block !== 'object') return;
                        setNeuroRadioChecked(row[1], block.R);
                        setNeuroRadioChecked(row[2], block.L);
                        const cEl = document.getElementById(row[3]);
                        if (cEl && block.comments !== undefined) cEl.value = block.comments || '';
                    });
                    const bab = nr.Babinsky || nr.babinsky;
                    if (bab && typeof bab === 'object') {
                        const br = document.getElementById('neuro_babinsky_r'); if (br) br.value = bab.R || '';
                        const bl = document.getElementById('neuro_babinsky_l'); if (bl) bl.value = bab.L || '';
                        const bc = document.getElementById('neuro_babinsky_c'); if (bc) bc.value = bab.comments || '';
                    }
                }
                const nd = payload.neuro_dynamics;
                if (nd && typeof nd === 'object') {
                    ['slr', 'slump', 'pkb', 'ulnt1', 'ulnt2', 'ulnt3'].forEach(function (t) {
                        const row = nd[t.toUpperCase()] || nd[t];
                        if (!row || typeof row !== 'object') return;
                        const rEl = document.getElementById('neurodyn_' + t + '_r');
                        const lEl = document.getElementById('neurodyn_' + t + '_l');
                        const cEl = document.getElementById('neurodyn_' + t + '_c');
                        if (rEl) rEl.value = row.R || '';
                        if (lEl) lEl.value = row.L || '';
                        if (cEl) cEl.value = row.sensitive_component || row.comments || '';
                    });
                }
                if (payload.balance_data && typeof payload.balance_data === 'object') {
                    setNeuroRadioChecked('bal_sit', payload.balance_data.sitting);
                    setNeuroRadioChecked('bal_stand', payload.balance_data.standing);
                }
                const cd = payload.coordination_data;
                if (cd && typeof cd === 'object') {
                    if (cd.upper_limbs) {
                        setNeuroRadioChecked('coord_ul_l', cd.upper_limbs.L);
                        setNeuroRadioChecked('coord_ul_r', cd.upper_limbs.R);
                    }
                    if (cd.lower_limbs) {
                        setNeuroRadioChecked('coord_ll_l', cd.lower_limbs.L);
                        setNeuroRadioChecked('coord_ll_r', cd.lower_limbs.R);
                    }
                    const cc = document.getElementById('coordination_comments');
                    if (cc) cc.value = cd.comments || '';
                }
                if (typeof window.__physioApplyMuscleToneData === 'function' && Array.isArray(payload.muscle_tone_data) && payload.muscle_tone_data.length) {
                    window.__physioApplyMuscleToneData(payload.muscle_tone_data);
                }

                // 5. Observation (Posture/Gait use fixed IDs — do not match via placeholder*: "posture observation" contains "observation")
                addRows('local-observations-container', payload.local_observation, 'Describe local observation');
                const postureInp = document.getElementById('physio-posture');
                const gaitInp = document.getElementById('physio-gait');
                if (postureInp) postureInp.value = payload.posture || '';
                if (gaitInp) {
                    const raw = String(payload.gait || '').trim();
                    gaitInp.value = raw;
                    // Backward compat: old saved strings may include parentheses.
                    if (!gaitInp.value && raw) {
                        gaitInp.value = raw.replace(/\s*\(.*?\)\s*/g, '').trim();
                    }
                }

                // 6. Palpation
                addRows('tenderness-container', payload.tenderness, 'Grade/Description');
                const sectionPalp = document.getElementById('section-palpation');
                if (sectionPalp) {
                    const inps = sectionPalp.querySelectorAll('input:not([placeholder*="Description"])');
                    if (inps.length >= 1) inps[0].value = payload.temperature || '';
                    if (inps.length >= 2) inps[1].value = payload.edema || '';
                }

                // 7. Examination
                applyJointTable('rom-container', payload.rom_data, 'rom');
                applyJointTable('mmt-container', payload.mmt_data, 'mmt');
                const sectionExam = document.getElementById('section-examination');
                if (sectionExam) {
                    const bottomInps = sectionExam.querySelectorAll('.pt-6 input');
                    if (bottomInps.length >= 1) bottomInps[0].value = payload.joint_play || '';
                    if (bottomInps.length >= 2) bottomInps[1].value = payload.accessory_joint_movement || '';
                    querySetVal(sectionExam, 'textarea', payload.additional_exam_notes);
                }

                // 8. Diagnosis
                const st = document.getElementById('textarea-special-tests');
                if (st) st.value = payload.special_tests || '';
                const dd = document.getElementById('physio-differential-diagnosis');
                if (dd) dd.value = payload.differential_diagnosis || '';
                const inv = document.getElementById('physio-investigation-assessment');
                if (inv) inv.value = payload.investigation_assessment || '';
                const fd = document.getElementById('physio-final-diagnosis');
                if (fd) fd.value = payload.final_diagnosis || '';

                // 9. Management
                const sectionMgmt = document.getElementById('section-management');
                if (sectionMgmt) {
                    const cbs = sectionMgmt.querySelectorAll('input[type="checkbox"]');
                    (payload.patient_education || []).forEach(text => {
                        for (const cb of cbs) {
                            if (cb.parentElement.innerText.trim().includes(text)) {
                                cb.checked = true;
                                if (text.startsWith('Others:')) {
                                    const otherInp = sectionMgmt.querySelector('#physio-other-detail');
                                    if (otherInp) otherInp.value = text.replace('Others:', '').trim();
                                }
                                break;
                            }
                        }
                    });
                    querySetVal(sectionMgmt, '#physio-short-term-goals', payload.short_term_goals);
                    querySetVal(sectionMgmt, '#physio-long-term-goals', payload.long_term_goals);
                    querySetVal(sectionMgmt, '#physio-treatment-given', payload.treatment_given);
                    querySetVal(sectionMgmt, '#textarea-exercises', payload.treatment_notes);
                    querySetVal(sectionMgmt, '#physio-home-advice', payload.home_advice);
                }
                const srEl = document.getElementById('physio-sessions-required');
                if (srEl && payload.sessions_required !== undefined && payload.sessions_required !== null && String(payload.sessions_required) !== '' && parseInt(payload.sessions_required, 10) > 0) {
                    srEl.value = String(parseInt(payload.sessions_required, 10));
                }
                const otherDet = document.getElementById('physio-other-details');
                const otherToggle = document.getElementById('physio-other-toggle');
                if (otherDet && payload.other_details) {
                    otherDet.value = payload.other_details;
                    if (otherToggle) {
                        otherToggle.checked = true;
                        const wrap = document.getElementById('physio-other-wrap');
                        if (wrap) wrap.classList.remove('hidden');
                    }
                }
            } catch (err) {
                console.error("Payload applied with errors:", err);
            }

            // Final visibility sync
            const sectionIds = [
                'section-subjective', 'section-pain', 'section-neuro', 'section-observation',
                'section-palpation', 'section-examination', 'section-diagnosis', 'section-management'
            ];
            if (!physioCanEdit) {
                sectionIds.forEach(id => {
                    const sec = document.getElementById(id);
                    if (!sec) return;
                    if (!shouldKeepVisible(sec)) {
                        sec.classList.add('hidden');
                    } else {
                        sec.classList.remove('hidden');
                        const toggle = document.querySelector(`.physio-section-toggle[data-target="${id}"]`);
                        if (toggle) toggle.checked = true;
                    }
                });
                hideEmptyFieldsInViewMode(sectionIds);
            } else {
                sectionIds.forEach(id => {
                    const sec = document.getElementById(id);
                    if (!sec) return;
                    const toggle = document.querySelector(`.physio-section-toggle[data-target="${id}"]`);
                    if (toggle) {
                        const hasData = shouldKeepVisible(sec);
                        toggle.checked = hasData;
                        sec.classList.toggle('hidden', !hasData);
                    }
                });
            }
        }

        function hideEmptyFieldsInViewMode(sectionIds) {
            // In view-only mode, hide individual empty fields across the whole report (not only inside sections),
            // and remove empty dynamic rows (chief complaints, observations, tenderness).
            const root = document.getElementById('physio-report-root');
            if (!root) return;

            function removeEmptyRows(containerId) {
                const cont = document.getElementById(containerId);
                if (!cont) return;
                const rows = Array.from(cont.querySelectorAll('.flex.items-start.gap-2'));
                rows.forEach(function (row) {
                    const inp = row.querySelector('input, textarea, select');
                    if (!inp) return;
                    const v = (inp.value || '').trim();
                    if (v === '') row.remove();
                });
            }
            removeEmptyRows('chief-complaints-container');
            removeEmptyRows('local-observations-container');
            removeEmptyRows('tenderness-container');

            function findFieldWrapper(el) {
                // Find a wrapper that looks like a single field (label + one control).
                let node = el;
                for (let i = 0; i < 5 && node; i++) {
                    const wrap = node.closest('div');
                    if (!wrap) return null;
                    if (wrap.id && /^section-/.test(wrap.id)) return null;
                    if (wrap.classList.contains('hidden')) return wrap;
                    const controls = wrap.querySelectorAll('input, select, textarea');
                    if (controls.length === 1 && wrap.querySelector('label')) return wrap;
                    node = wrap.parentElement;
                }
                return null;
            }

            // Hide empty single-field wrappers anywhere in the report root
            const controls = root.querySelectorAll('input, select, textarea');
            controls.forEach(function (el) {
                if (!el) return;
                if (el.closest('#library-modal')) return;
                if (el.classList.contains('physio-section-toggle')) return;
                if (el.type === 'hidden') return;
                const type = (el.type || '').toLowerCase();
                if (type === 'range') return;
                if (type === 'radio' || type === 'checkbox') return;

                const val = (el.value || '').trim();
                if (val !== '') return;

                const wrap = findFieldWrapper(el);
                if (!wrap) return;
                wrap.classList.add('hidden');
            });

            // Re-hide empty sections after pruning fields/rows.
            sectionIds.forEach(function (sid) {
                const sec = document.getElementById(sid);
                if (!sec) return;
                if (!shouldKeepVisible(sec)) sec.classList.add('hidden');
            });
        }

        function shouldKeepVisible(sectionEl) {
            if (!sectionEl) return false;
            const sid = sectionEl.id || '';
            if (sid === 'section-pain') {
                const rl = sectionEl.querySelector('#recorded-list');
                if (rl && rl.textContent && rl.textContent.indexOf('No regions marked') === -1) {
                    return true;
                }
                const pl = document.getElementById('physio-pain-location');
                if (pl && pl.value && pl.value.trim() !== '') return true;
            }
            if (sectionEl.querySelector('input[type="radio"]:checked')) {
                return true;
            }
            const fields = sectionEl.querySelectorAll('input, select, textarea');
            for (const el of fields) {
                if (el.closest('#library-modal')) continue;
                const type = (el.type || '').toLowerCase();
                if (type === 'checkbox' && el.checked) {
                    // Check if it's a section toggle or a content checkbox
                    if (!el.classList.contains('physio-section-toggle')) return true;
                }
                if (type === 'range') {
                    // Ignore pain-map slider: it defaults to 0 even when no region is selected.
                    if (el.id === 'map-severity-slider') continue;
                    // VAS slider: treat 0 as "not entered" so empty pain sections can hide.
                    if (el.id === 'vas-slider') {
                        if ((parseInt(el.value, 10) || 0) > 0) return true;
                    } else {
                        if (parseInt(el.value, 10) !== 5) return true;
                    }
                } else if (['text', 'date', 'number'].includes(type) || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA') {
                    if (el.value && el.value.trim() !== '') return true;
                }
            }
            const tables = sectionEl.querySelectorAll('table tbody tr');
            if (tables.length > 0) {
                for (const tr of tables) {
                    const inps = tr.querySelectorAll('input, select, textarea');
                    for (const inp of inps) {
                        const t = (inp.type || '').toLowerCase();
                        if (t === 'radio' || t === 'checkbox') {
                            if (inp.checked) return true;
                            continue;
                        }
                        if (t === 'hidden') continue;
                        if (inp.value && String(inp.value).trim() !== '') return true;
                    }
                }
            }
            return false;
        }

        // Ensure scripts are loaded before calling
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => applyPhysioPayload(physioSavedPayload));
        } else {
            applyPhysioPayload(physioSavedPayload);
        }

        if (!physioCanEdit) {
            const root = document.getElementById('physio-report-root');
            if (root) {
                root.querySelectorAll('input, select, textarea, button').forEach((el) => {
                    if (el.id === 'btnRequestEditAccess' || el.classList.contains('back-btn')) return;
                    if (el.closest('#library-modal')) return;
                    if (el.type === 'button') {
                        if (!el.classList.contains('no-hide')) el.classList.add('hidden');
                        return;
                    }
                    el.setAttribute('disabled', 'disabled');
                });
            }
        }
    </script>

    <?php if ($show_request_edit_access): ?>
        <div id="modalRequestEdit"
            class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
            <div class="bg-white border border-slate-200 rounded-2xl max-w-lg w-full p-6 shadow-xl">
                <h3 class="text-lg font-black text-slate-900 mb-1">Request edit access</h3>
                <p class="text-xs text-slate-500 mb-4">IT will review your request and notify you on approval/decline.</p>
                <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Subject</label>
                <input type="text" id="reqSubject" maxlength="255"
                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm mb-3" placeholder="Short title">
                <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Description</label>
                <textarea id="reqDescription" rows="4"
                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm mb-4"
                    placeholder="Why you need to edit this report"></textarea>
                <p id="reqErr" class="text-sm text-red-600 mb-2 hidden"></p>
                <div class="flex justify-end gap-2">
                    <button type="button" id="reqCancel"
                        class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-semibold hover:bg-slate-50">Cancel</button>
                    <button type="button" id="reqSubmit"
                        class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-sm font-bold text-white">Request</button>
                </div>
            </div>
        </div>
        <script>
            (function () {
                const modal = document.getElementById('modalRequestEdit');
                const btn = document.getElementById('btnRequestEditAccess');
                const cancel = document.getElementById('reqCancel');
                const submit = document.getElementById('reqSubmit');
                const err = document.getElementById('reqErr');
                const openM = () => { modal.classList.remove('hidden'); err.classList.add('hidden'); };
                const closeM = () => modal.classList.add('hidden');
                if (btn) btn.addEventListener('click', openM);
                if (cancel) cancel.addEventListener('click', closeM);
                if (modal) modal.addEventListener('click', (e) => { if (e.target === modal) closeM(); });
                if (submit) submit.addEventListener('click', () => {
                    err.classList.add('hidden');
                    const fd = new FormData();
                    fd.append('context_type', 'physio_session_report');
                    fd.append('context_id', String(<?php echo (int) $report_id; ?>));
                    fd.append('subject', (document.getElementById('reqSubject').value || '').trim());
                    fd.append('description', (document.getElementById('reqDescription').value || '').trim());
                    fetch('api_report_edit_request.php', { method: 'POST', body: fd })
                        .then((r) => r.json())
                        .then((d) => {
                            if (d.ok) { window.location.reload(); return; }
                            err.textContent = d.message || 'Request failed.';
                            err.classList.remove('hidden');
                        })
                        .catch(() => {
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
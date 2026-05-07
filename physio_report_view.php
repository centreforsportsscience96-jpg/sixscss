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
        [, $dept_name] = dept_session_resolve_department($conn, (int) ($report['athlete_id'] ?? 0), (int) ($report['specialist_id'] ?? 0), (int) ($report['appointment_id'] ?? 0));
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
    $hq = $conn->prepare('SELECT id, created_at, report_status FROM physio_session_reports WHERE case_id = ? ORDER BY created_at DESC');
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
    if ($report_dept_id <= 0) {
        [$report_dept_id] = dept_session_resolve_department($conn, (int) ($report['athlete_id'] ?? 0), (int) ($report['specialist_id'] ?? 0), (int) ($report['appointment_id'] ?? 0));
    }
    $is_report_owner = ((int) $report['specialist_id'] === $staff_id);
    $is_hod_report_view = dept_session_user_is_hod_of_department($conn, $user_id, $report_dept_id);
    if (!$is_report_owner && !$is_hod_report_view) {
        $conn->close();
        header('Location: specialist_dashboard.php#specialist');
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
        [, $dept_name] = dept_session_resolve_department($conn, (int) ($report['athlete_id'] ?? 0), $staff_id, (int) ($report['appointment_id'] ?? 0));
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
    $hq = $conn->prepare('SELECT id, created_at, report_status FROM physio_session_reports WHERE case_id = ? ORDER BY created_at DESC');
    $case_id = (int) $report['case_id'];
    $hq->bind_param('i', $case_id);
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
    'full_name' => (string)($report['athlete_name'] ?? ''),
    'dob' => (string)($report['dob'] ?? ''),
    'sport_type' => (string)($report['athlete_sport_type'] ?? ''),
    'gender' => (string)($report['gender'] ?? ''),
    'phone' => (string)($report['phone'] ?? ''),
    'email' => (string)($report['email'] ?? '')
];
$case = [
    'id' => (int)($report['case_id'] ?? 0),
    'primary_complaint' => (string)($report['primary_complaint'] ?? '')
];
$spec_name = (string)($spec_name ?? 'Specialist');
$appointment_id = (int)($report['appointment_id'] ?? 0);
$report_json_payload = json_decode((string)($report['report_json'] ?? ''), true);
if (!is_array($report_json_payload)) {
    $report_json_payload = [];
}
$decode_report_array = function ($value, string $fallback_key) use ($report_json_payload): array {
    $decoded = json_decode((string)($value ?? '[]'), true);
    if (is_array($decoded) && !empty($decoded)) {
        return $decoded;
    }
    $fallback = $report_json_payload[$fallback_key] ?? [];
    return is_array($fallback) ? $fallback : [];
};

$report_payload = [
    'report_date' => $report['report_date'] ?? '',
    'chief_complaints' => $decode_report_array($report['chief_complaints'] ?? '[]', 'chief_complaints'),
    'hopi' => $report['hopi'] ?? '',
    'pain_location' => $report['pain_location'] ?? '',
    'vas_score' => (int)($report['vas_score'] ?? 0),
    'pain_type' => $report['pain_type'] ?? '',
    'aggravating_factors' => $report['aggravating_factors'] ?? '',
    'relieving_factors' => $report['relieving_factors'] ?? '',
    'past_medical_history' => $report['past_medical_history'] ?? '',
    'past_surgical_history' => $report['past_surgical_history'] ?? '',
    'relevant_history' => $report['relevant_history'] ?? '',
    'referred_by' => $report['referred_by'] ?? '',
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
    'other_details' => $report['other_details'] ?? ($report_json_payload['other_details'] ?? '')
];

function physio_view_render_joint_table(array $data): string
{
    if (empty($data)) return '';
    $html = '';
    foreach ($data as $joint) {
        $joint_name = htmlspecialchars((string)($joint['jointName'] ?? $joint['joint_name'] ?? $joint['joint'] ?? $joint['name'] ?? ''), ENT_QUOTES, 'UTF-8');
        if ($joint_name === '') continue;

        $rows = [];
        $hasLeft = false;
        $hasRight = false;
        foreach (($joint['rows'] ?? []) as $row) {
            $movement = trim((string)($row['movement'] ?? ''));
            $left = trim((string)($row['left'] ?? $row['value'] ?? ''));
            $right = trim((string)($row['right'] ?? ''));
            if ($movement === '' && $left === '' && $right === '') continue;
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
        if (empty($rows)) continue;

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
    $value = trim((string)$value);
    if ($value === '') return '';
    return '<tr><th>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</th><td>' . nl2br(htmlspecialchars($value, ENT_QUOTES, 'UTF-8')) . '</td></tr>';
}

function physio_view_print_section(string $title, string $rows): string
{
    if (trim($rows) === '') return '';
    return '<section class="print-section"><h3>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3><table class="print-table"><tbody>' . $rows . '</tbody></table></section>';
}

$print_subjective = physio_view_print_row('Referred By', $report_payload['referred_by'] ?? '')
    . physio_view_print_row('Chief Complaints', $report_payload['chief_complaints'] ?? [])
    . physio_view_print_row('History / HOPI', $report_payload['hopi'] ?? '')
    . physio_view_print_row('Pain Location', $report_payload['pain_location'] ?? '')
    . physio_view_print_row('VAS Score', isset($report_payload['vas_score']) ? ((int)$report_payload['vas_score'] . ' / 10') : '')
    . physio_view_print_row('Pain Type', $report_payload['pain_type'] ?? '')
    . physio_view_print_row('Aggravating Factors', $report_payload['aggravating_factors'] ?? '')
    . physio_view_print_row('Relieving Factors', $report_payload['relieving_factors'] ?? '');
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
        .card-base { border-radius: 0.75rem; border: 1px solid #e2e8f0; background-color: #fff; padding: 1.5rem; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
        .input-base { margin-top: 0.25rem; display: block; width: 100%; border-radius: 0.375rem; border: 1px solid #cbd5e1; padding: 0.5rem 0.75rem; font-size: 0.875rem; color: #1e293b; outline: none; transition: all 0.2s; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
        .input-base:focus { border-color: #0ea5e9; box-shadow: 0 0 0 1px #0ea5e9; }
        .input-base:disabled { background-color: #f8fafc; color: #64748b; }
        .select-base { background-color: #fff; cursor: pointer; }
        .textarea-base { resize: vertical; }
        .btn-primary { display: inline-flex; align-items: center; gap: 0.5rem; border-radius: 0.375rem; background-color: #0284c7; padding: 0.5rem 1rem; font-size: 0.875rem; font-weight: 600; color: #fff; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); transition: background-color 0.2s; border: none; cursor: pointer; }
        .btn-primary:hover { background-color: #0369a1; }
        .btn-primary:focus { outline: none; box-shadow: 0 0 0 2px #0ea5e9, 0 0 0 4px #fff; }
        .btn-primary:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-secondary { display: inline-flex; align-items: center; gap: 0.5rem; border-radius: 0.375rem; border: 1px solid #cbd5e1; background-color: #fff; padding: 0.5rem 1rem; font-size: 0.875rem; font-weight: 500; color: #334155; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); transition: background-color 0.2s; cursor: pointer; }
        .btn-secondary:hover { background-color: #f8fafc; }
        .btn-secondary:focus { outline: none; box-shadow: 0 0 0 2px #0ea5e9, 0 0 0 4px #fff; }
        .btn-danger { display: inline-flex; align-items: center; gap: 0.25rem; border-radius: 0.375rem; background-color: #fff1f2; padding: 0.25rem 0.5rem; font-size: 10px; font-weight: 700; color: #e11d48; border: 1px solid #ffe4e6; transition: background-color 0.2s; cursor: pointer; }
        .btn-danger:hover { background-color: #ffe4e6; }
        .checkbox-label { display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; color: #334155; cursor: pointer; }
        .checkbox-input { border-radius: 0.25rem; border: 1px solid #cbd5e1; color: #0ea5e9; height: 1rem; width: 1rem; cursor: pointer; }
        .checkbox-input:focus { box-shadow: 0 0 0 2px #bae6fd; }
        .section-title { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem; }
        .form-label { display: block; font-size: 0.75rem; font-weight: 500; color: #64748b; margin-bottom: 0.25rem; }
        .library-item { display: flex; align-items: center; justify-content: space-between; padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #f1f5f9; transition: all 0.2s; cursor: pointer; }
        .library-item:hover { background-color: #f0f9ff; border-color: #bae6fd; }

        @keyframes fade-in { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in { animation: fade-in 0.3s ease-out forwards; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen">
<div class="max-w-7xl mx-auto p-4 md:p-6">
    <div class="flex items-center justify-between gap-3 mb-4 no-print">
        <div>
            <h1 class="text-2xl font-black">Physiotherapy Report View</h1>
            <p class="text-sm text-slate-500">Report #<?php echo (int)$report_id; ?> · <?php echo htmlspecialchars((string)$report['athlete_name']); ?></p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" id="btnPrintPhysioReport" onclick="window.print()" aria-label="Print current physiotherapy report" class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-bold">Print Report</button>
            <?php if ($show_request_edit_access): ?>
                <button type="button" id="btnRequestEditAccess" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-sm font-bold">Request Edit Access</button>
            <?php elseif ($can_edit_report): ?>
                <span class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-700 border border-emerald-300">Edit mode — save when done</span>
            <?php elseif ($pending_edit_request): ?>
                <span class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-amber-100 text-amber-700 border border-amber-300">Edit request pending IT review</span>
            <?php endif; ?>
            <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50">Back</a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <section class="lg:col-span-4 bg-white border border-slate-200 rounded-2xl overflow-hidden no-print">
            <div class="p-4 border-b border-slate-100">
                <h2 class="font-black text-lg">History Timeline</h2>
                <p class="text-xs text-slate-500 mt-1">All reports for this physiotherapy case.</p>
            </div>
            <div class="max-h-[70vh] overflow-y-auto p-4 space-y-3">
                <?php $history_idx = 0; foreach ($history as $h): $history_idx++; ?>
                    <article class="rounded-xl border border-slate-200 p-3 bg-slate-50">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                                <?php if ((string)($h['report_status'] ?? '') === 'Finalized'): ?>
                                    <?php echo 'Finalized Report - ' . (int)$history_idx; ?>
                                <?php else: ?>
                                    <?php echo htmlspecialchars((string)$h['report_status']); ?>
                                <?php endif; ?>
                            </p>
                            <p class="text-xs text-slate-500"><?php echo htmlspecialchars((string)$h['created_at']); ?></p>
                        </div>
                        <div class="mt-2">
                            <a href="physio_report_view.php?report_id=<?php echo (int)$h['id']; ?>&source=<?php echo urlencode($source); ?>" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#005af5] hover:bg-blue-700 text-white text-xs font-semibold">View Report</a>
                            <?php if ((int)$h['id'] === $report_id): ?><span class="ml-2 text-[10px] font-bold text-emerald-700 uppercase">Current</span><?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="lg:col-span-8 bg-white border border-slate-200 rounded-2xl overflow-hidden print-full-width">
            <div class="p-4 border-b border-slate-100">
                <h2 class="font-black text-lg"><?php echo $can_edit_report ? 'Edit Finalized Report' : 'Finalized Report'; ?></h2>
                <p class="text-xs text-slate-500 mt-1">Created: <?php echo htmlspecialchars((string)$report['created_at']); ?> · Status: <?php echo htmlspecialchars((string)$report['report_status']); ?></p>
            </div>
            <div class="p-2 md:p-4">
                <form id="physio-clinical-form" method="post" action="save_physio_report_edit.php" data-edit-report="1">
                    <input type="hidden" name="report_id" value="<?php echo (int)$report_id; ?>">
                    <input type="hidden" name="subjective_notes" id="soap-hidden-subjective" value="<?php echo htmlspecialchars((string)($report['subjective_notes'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="objective_notes" id="soap-hidden-objective" value="<?php echo htmlspecialchars((string)($report['objective_notes'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="assessment" id="soap-hidden-assessment" value="<?php echo htmlspecialchars((string)($report['assessment'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="plan_treatment_done" id="soap-hidden-plan" value="<?php echo htmlspecialchars((string)($report['plan_treatment_done'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="report_json" id="physio-report-json-field" value="<?php echo htmlspecialchars((string)($report['report_json'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    <?php include __DIR__ . '/includes/physio_report_form.inc.php'; ?>
                    <?php if ($can_edit_report): ?>
                        <div class="px-2 pb-4"><button type="submit" class="btn-primary"><i class="fas fa-save"></i> Save Report</button></div>
                    <?php endif; ?>
                </form>
            </div>
        </section>
    </div>
</div>

<?php
if (!function_exists('renderPhysioSessionDetailed')) {
    function renderPhysioSessionDetailed(array $row, array $athlete, $is_full_report = false) {
        $age = 'N/A';
        if (!empty($athlete['dob'])) {
            try {
                $birthDate = new DateTime($athlete['dob']);
                $today = new DateTime();
                $age = $today->diff($birthDate)->y;
            } catch (Exception $e) { $age = 'N/A'; }
        }

        $getArray = function($val) {
            if (is_array($val)) return $val;
            $d = json_decode((string)($val ?? '[]'), true);
            return is_array($d) ? $d : [];
        };

        $complaints = $getArray($row['chief_complaints'] ?? []);
        $hopi = trim((string)($row['hopi'] ?? ''));
        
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
        
        $pain_bits = [];
        if (!empty($row['pain_location'])) $pain_bits[] = '<strong>Location:</strong> ' . htmlspecialchars($row['pain_location']);
        if (isset($row['vas_score'])) $pain_bits[] = '<strong>VAS Score:</strong> ' . (int)$row['vas_score'] . '/10';
        if (!empty($row['pain_type'])) $pain_bits[] = '<strong>Type:</strong> ' . htmlspecialchars($row['pain_type']);
        if (!empty($row['aggravating_factors'])) $pain_bits[] = '<strong>Aggravating:</strong> ' . htmlspecialchars($row['aggravating_factors']);
        if (!empty($row['relieving_factors'])) $pain_bits[] = '<strong>Relieving:</strong> ' . htmlspecialchars($row['relieving_factors']);
        
        if (!empty($pain_bits)) {
            $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Pain Assessment</td>';
            $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . implode(' | ', $pain_bits) . '</td></tr>';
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
        $lo = $getArray($row['local_observation'] ?? []);
        if (!empty($lo)) $obs_palp[] = '<strong>Observation:</strong> ' . htmlspecialchars(implode(', ', $lo));
        if (!empty($row['posture'])) $obs_palp[] = '<strong>Posture:</strong> ' . htmlspecialchars($row['posture']);
        if (!empty($row['gait'])) $obs_palp[] = '<strong>Gait:</strong> ' . htmlspecialchars($row['gait']);
        $tend = $getArray($row['tenderness'] ?? []);
        if (!empty($tend)) $obs_palp[] = '<strong>Tenderness:</strong> ' . htmlspecialchars(implode(', ', $tend));
        if (!empty($row['temperature'])) $obs_palp[] = '<strong>Temperature:</strong> ' . htmlspecialchars($row['temperature']);
        if (!empty($row['edema'])) $obs_palp[] = '<strong>Edema:</strong> ' . htmlspecialchars($row['edema']);
        if (!empty($obs_palp)) {
            $h .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Observation & Palpation</td>';
            $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', $obs_palp) . '</td></tr>';
        }
        $rom = $getArray($row['rom_data'] ?? []);
        if (!empty($rom)) {
            $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Range of Motion (ROM)</td>';
            $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . renderJointJsonTable($rom) . '</td></tr>';
        }
        $mmt = $getArray($row['mmt_data'] ?? []);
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
        if (!empty($row['other_details'])) {
            $h .= '<tr><td style="padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Other Assessment Details</td>';
            $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1; line-height: 1.6;">' . nl2br(htmlspecialchars($row['other_details'])) . '</td></tr>';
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
        $pat_ed = $getArray($row['patient_education'] ?? []);
        if (!empty($pat_ed)) {
            $h .= '<tr><td style="width: 25%; padding: 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold;">Patient Education</td>';
            $h .= '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . implode('<br>', array_map('htmlspecialchars', $pat_ed)) . '</td></tr>';
        }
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

    function renderJointJsonTable(array $data) {
        if (!is_array($data) || empty($data)) return '';
        $html = '';
        foreach ($data as $j) {
            $hasLeft = false;
            $hasRight = false;
            $validRows = [];
            foreach ($j['rows'] ?? [] as $r) {
                $movement = trim((string)($r['movement'] ?? ''));
                $left = trim((string)($r['left'] ?? $r['value'] ?? ''));
                $right = trim((string)($r['right'] ?? ''));
                if ($movement === '' && $left === '' && $right === '') continue;
                if ($left !== '') $hasLeft = true;
                if ($right !== '') $hasRight = true;
                $validRows[] = ['movement' => $movement, 'left' => $left, 'right' => $right];
            }
            if (empty($validRows)) continue;

            $html .= '<div style="margin-top: 5px; margin-bottom: 10px; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden;">';
            $html .= '<div style="background: #f8fafc; padding: 4px 8px; font-weight: bold; font-size: 0.75rem; border-bottom: 1px solid #e2e8f0;">' . htmlspecialchars($j['jointName'] ?? '') . '</div>';
            $html .= '<table style="width: 100%; border-collapse: collapse; font-size: 0.7rem;">';
            $html .= '<tr style="background: #f1f5f9; text-align: left;"><th style="padding: 4px; border-bottom: 1px solid #e2e8f0;">Movement</th>';
            if ($hasLeft) $html .= '<th style="padding: 4px; border-bottom: 1px solid #e2e8f0; text-align: center;">' . ($hasRight ? 'Left' : 'Left / Value') . '</th>';
            if ($hasRight) $html .= '<th style="padding: 4px; border-bottom: 1px solid #e2e8f0; text-align: center;">Right</th>';
            $html .= '</tr>';
            
            foreach ($validRows as $r) {
                $html .= '<tr>';
                $html .= '<td style="padding: 4px; border-bottom: 1px solid #f1f5f9;">' . htmlspecialchars($r['movement']) . '</td>';
                if ($hasLeft) $html .= '<td style="padding: 4px; border-bottom: 1px solid #f1f5f9; text-align: center;">' . htmlspecialchars($r['left']) . '</td>';
                if ($hasRight) $html .= '<td style="padding: 4px; border-bottom: 1px solid #f1f5f9; text-align: center;">' . htmlspecialchars($r['right']) . '</td>';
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
        <div style="display: flex; align-items: center; justify-content: center; gap: 20px; border-bottom: 2px solid #cbd5e1; padding-bottom: 15px; margin-bottom: 20px;">
            <?php if (!empty($report_branding['logo_url'])): ?>
                <img src="<?php echo htmlspecialchars($report_branding['logo_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="Logo" style="max-height: 60px;">
            <?php endif; ?>
            <div style="text-align: center;">
                <h2 style="margin: 0; font-size: 14px; text-transform: uppercase; letter-spacing: 1px; color: #0f172a;">Centre for Sports Science</h2>
                <p style="margin: 5px 0 0; font-size: 10px; color: #475569;">(In Association with Department of Youth Empowerment and Sports-Govt of Karnataka)</p>
            </div>
        </div>

        <div class="physio-flow-block">
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.85rem; border: 1px solid #cbd5e1;">
                <thead>
                    <tr>
                        <th colspan="2" style="background: #0f172a; color: #ffffff; padding: 12px; text-align: center; font-size: 1.1rem; text-transform: uppercase; letter-spacing: 1px;">Physiotherapy Consultation Report</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td style="width: 30%; padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">Name</td>
                        <td style="padding: 10px; border: 1px solid #cbd5e1; font-weight: 700; font-size: 1rem;"><?php echo htmlspecialchars((string) ($athlete['full_name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                    <tr>
                        <td style="padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">Demographics</td>
                        <td style="padding: 10px; border: 1px solid #cbd5e1;">
                            <?php 
                            $age_str = 'N/A';
                            if (!empty($athlete['dob'])) {
                                try {
                                    $birthDate = new DateTime($athlete['dob']);
                                    $today = new DateTime();
                                    $age_str = $today->diff($birthDate)->y . ' years';
                                } catch (Exception $e) {}
                            }
                            $gender = !empty($athlete['gender']) ? htmlspecialchars((string)$athlete['gender'], ENT_QUOTES, 'UTF-8') : 'N/A';
                            $dob = !empty($athlete['dob']) ? htmlspecialchars((string)$athlete['dob'], ENT_QUOTES, 'UTF-8') : 'N/A';
                            echo "<strong>Gender:</strong> $gender &nbsp;|&nbsp; <strong>DOB:</strong> $dob &nbsp;|&nbsp; <strong>Age:</strong> $age_str";
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">Contact</td>
                        <td style="padding: 10px; border: 1px solid #cbd5e1;">
                            <?php 
                            $phone = !empty($athlete['phone']) ? htmlspecialchars((string)$athlete['phone'], ENT_QUOTES, 'UTF-8') : 'N/A';
                            $email = !empty($athlete['email']) ? htmlspecialchars((string)$athlete['email'], ENT_QUOTES, 'UTF-8') : 'N/A';
                            echo "<strong>Phone:</strong> $phone &nbsp;|&nbsp; <strong>Email:</strong> $email";
                            ?>
                        </td>
                    </tr>
                    <?php if (trim((string) ($case['primary_complaint'] ?? '')) !== ''): ?>
                    <tr>
                        <td style="padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">Primary Complaint</td>
                        <td style="padding: 10px; border: 1px solid #cbd5e1;"><?php echo htmlspecialchars((string) ($case['primary_complaint'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <td style="padding: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: bold; color: #475569;">Case Information</td>
                        <td style="padding: 10px; border: 1px solid #cbd5e1;">Case ID: <?php echo (int) $case_id; ?> | Registration ID: <?php echo (int) $registration_id; ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="physio-flow-block" style="margin-top: 15px; margin-bottom: 10px; padding-bottom: 4px; border-bottom: 1px solid #0f172a; display: flex; justify-content: space-between; align-items: flex-end;">
            <h3 style="font-size: 1.25rem; font-weight: 900; color: #0f172a; margin: 0; text-transform: uppercase;">Session</h3>
            <span style="font-size: 0.85rem; font-weight: bold; color: #475569; background: #e2e8f0; padding: 4px 10px; border-radius: 4px;"><?php echo htmlspecialchars(date('Y-m-d', strtotime($report['created_at'])), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>

        <?php echo renderPhysioSessionDetailed($report_payload, $athlete); ?>

        <div style="margin-top: 40px; border-top: 1px solid #cbd5e1; padding-top: 20px; display: flex; justify-content: flex-end; page-break-inside: avoid;">
            <div style="text-align: center; width: 250px;">
                <div style="border-bottom: 1px solid #0f172a; padding-bottom: 5px; font-weight: bold; color: #0f172a;">
                    <?php echo htmlspecialchars($spec_name ?? '', ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <div style="font-size: 10px; font-weight: bold; color: #475569; margin-top: 5px; text-transform: uppercase; letter-spacing: 0.05em;">Physiotherapist & Dept Seal</div>
                <div style="font-size: 9px; color: #94a3b8; margin-top: 2px;">Department of Physiotherapy</div>
            </div>
        </div>
        
        <div style="margin-top: 30px; font-size: 9px; color: #94a3b8; text-align: center;">
            Generated <?php echo htmlspecialchars(date('Y-m-d H:i'), ENT_QUOTES, 'UTF-8'); ?> · Sports Science Engine — Clinical Physiotherapy
        </div>
    </div>
</div>

<style>
    /* Hide specific UI elements in the report viewer */
    .section-visibility-wrapper, 
    .remove-dynamic-row,
    #physio-phase-4-form {
        display: none !important;
    }
    <?php if (!$can_edit_report): ?>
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
    .print-header p, .print-meta {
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
    .print-table, .mini-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 11px;
    }
    .print-table th, .print-table td, .mini-table th, .mini-table td {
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
        @page { size: A4 portrait; margin: 10mm; }
        body {
            background: #fff !important;
        }
        * {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        body > *:not(#physio-print-template) {
            display: none !important;
        }
        #physio-print-template {
            display: block !important;
        }
        #physio-print-template .print-page {
            max-width: none;
            margin: 0;
            padding: 0;
        }
    }
</style>

<?php include __DIR__ . '/includes/physio_report_workspace_scripts.php'; ?>
<script>
const physioSavedPayload = <?php echo json_encode($report_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS); ?>;
const physioCanEdit = <?php echo $can_edit_report ? 'true' : 'false'; ?>;

const btnPrintPhysioReport = document.getElementById('btnPrintPhysioReport');
if (btnPrintPhysioReport) {
    btnPrintPhysioReport.addEventListener('click', function () {
        window.print();
    });
}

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
                const trs = lastTable.querySelectorAll('tbody tr');
                for (const tr of trs) {
                    const movementCell = tr.querySelector('td:first-child');
                    if (movementCell && movementCell.innerText.trim() === rowData.movement) {
                        const inputs = tr.querySelectorAll('input');
                        if (inputs.length >= 2) {
                            inputs[0].value = rowData.left || '';
                            inputs[1].value = rowData.right || '';
                        } else if (inputs.length === 1) {
                            inputs[0].value = rowData.value || rowData.left || '';
                        }
                        break;
                    }
                }
            });
        });
    }

    try {
        // 1. Identification & Referred by
        const sectionInfo = document.getElementById('section-identification');
        if (sectionInfo) {
            const dateInp = sectionInfo.querySelector('input[type="date"]');
            if (dateInp) dateInp.value = payload.report_date || '';
            const refBy = sectionInfo.querySelector('#physio-referred-by');
            if (refBy) refBy.value = payload.referred_by || '';
        }

        // 2. Subjective
        addRows('chief-complaints-container', payload.chief_complaints, 'Enter chief complaint');
        querySetVal(document.getElementById('section-subjective'), 'textarea', payload.hopi);

        // 2. Pain
        const sectionPain = document.getElementById('section-pain');
        if (sectionPain) {
            querySetVal(sectionPain, 'input[placeholder*="location"]', payload.pain_location);
            const slider = sectionPain.querySelector('#vas-slider');
            if (slider) {
                slider.value = payload.vas_score || 0;
                slider.dispatchEvent(new Event('input'));
            }
            querySetVal(sectionPain, 'select', payload.pain_type);
            const tas = sectionPain.querySelectorAll('textarea');
            if (tas.length >= 1) tas[0].value = payload.aggravating_factors || '';
            if (tas.length >= 2) tas[1].value = payload.relieving_factors || '';
        }

        // 3. Medical
        const sectionMedical = document.getElementById('section-medical');
        if (sectionMedical) {
            const tas = sectionMedical.querySelectorAll('textarea');
            if (tas.length >= 1) tas[0].value = payload.past_medical_history || '';
            if (tas.length >= 2) tas[1].value = payload.past_surgical_history || '';
            if (tas.length >= 3) tas[2].value = payload.relevant_history || '';
        }

        // 4. Observation
        addRows('local-observations-container', payload.local_observation, 'Describe local observation');
        const sectionObs = document.getElementById('section-observation');
        if (sectionObs) {
            const inps = sectionObs.querySelectorAll('input:not([placeholder*="observation"])');
            if (inps.length >= 1) inps[0].value = payload.posture || '';
            if (inps.length >= 2) inps[1].value = payload.gait || '';
        }

        // 5. Palpation
        addRows('tenderness-container', payload.tenderness, 'Grade/Description');
        const sectionPalp = document.getElementById('section-palpation');
        if (sectionPalp) {
            const inps = sectionPalp.querySelectorAll('input:not([placeholder*="Description"])');
            if (inps.length >= 1) inps[0].value = payload.temperature || '';
            if (inps.length >= 2) inps[1].value = payload.edema || '';
        }

        // 6. Examination
        applyJointTable('rom-container', payload.rom_data, 'rom');
        applyJointTable('mmt-container', payload.mmt_data, 'mmt');
        const sectionExam = document.getElementById('section-examination');
        if (sectionExam) {
            const bottomInps = sectionExam.querySelectorAll('.pt-6 input');
            if (bottomInps.length >= 1) bottomInps[0].value = payload.joint_play || '';
            if (bottomInps.length >= 2) bottomInps[1].value = payload.accessory_joint_movement || '';
            querySetVal(sectionExam, 'textarea', payload.additional_exam_notes);
        }

        // 7. Diagnosis
        const sectionDiag = document.getElementById('section-diagnosis');
        if (sectionDiag) {
            querySetVal(sectionDiag, 'textarea', payload.special_tests);
            const diaTxt = sectionDiag.querySelectorAll('textarea');
            if (diaTxt.length >= 2) diaTxt[1].value = payload.differential_diagnosis || '';
            if (diaTxt.length >= 3) diaTxt[2].value = payload.investigation_assessment || '';
            querySetVal(sectionDiag, 'input', payload.final_diagnosis);
        }

        // 8. Management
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
    } catch (err) {
        console.error("Payload applied with errors:", err);
    }

    // Final visibility sync
    const sectionIds = [
        'section-subjective', 'section-pain', 'section-medical', 'section-observation',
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

function shouldKeepVisible(sectionEl) {
    if (!sectionEl) return false;
    const fields = sectionEl.querySelectorAll('input, select, textarea');
    for (const el of fields) {
        if (el.closest('#library-modal')) continue;
        const type = (el.type || '').toLowerCase();
        if (type === 'checkbox' && el.checked) {
            // Check if it's a section toggle or a content checkbox
            if (!el.classList.contains('physio-section-toggle')) return true;
        }
        if (type === 'range') {
            if (parseInt(el.value) !== 5) return true;
        } else if (['text', 'date', 'number'].includes(type) || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA') {
            if (el.value && el.value.trim() !== '') return true;
        }
    }
    const tables = sectionEl.querySelectorAll('table tbody tr');
    if (tables.length > 0) {
        for (const tr of tables) {
            const inps = tr.querySelectorAll('input');
            for (const inp of inps) if (inp.value && inp.value.trim() !== '') return true;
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
(function() {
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
        fd.append('context_id', String(<?php echo (int)$report_id; ?>));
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


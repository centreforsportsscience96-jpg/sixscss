<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$registration_id = (int) ($_GET['registration_id'] ?? $_POST['registration_id'] ?? 0);
$appointment_id = (int) ($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 0);
$requested_department_id = (int) ($_GET['department_id'] ?? $_POST['department_id'] ?? 0);
$source = trim((string) ($_GET['source'] ?? $_POST['source'] ?? 'scheduler'));

if ($registration_id <= 0) {
    header("Location: specialist_scheduler.php");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
dept_session_backfill_existing_departments($conn);

function ensure_physio_reporting_tables(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS physio_cases (
        id INT AUTO_INCREMENT PRIMARY KEY,
        athlete_id INT NOT NULL,
        specialist_id INT NOT NULL,
        primary_complaint VARCHAR(255) NOT NULL,
        current_phase ENUM('Initial', 'Progress', 'Reassessment', 'Discharged') NOT NULL DEFAULT 'Initial',
        physio_phase_step INT NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        closed_at TIMESTAMP NULL DEFAULT NULL,
        INDEX idx_physio_case_athlete (athlete_id),
        INDEX idx_physio_case_specialist (specialist_id),
        INDEX idx_physio_case_phase (current_phase)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS physio_session_reports (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        appointment_id INT NULL,
        subjective_notes TEXT NULL,
        objective_notes TEXT NULL,
        assessment TEXT NULL,
        plan_treatment_done TEXT NULL,
        report_status ENUM('Draft', 'Finalized') NOT NULL DEFAULT 'Draft',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_physio_report_case (case_id),
        INDEX idx_physio_report_appointment (appointment_id),
        CONSTRAINT fk_physio_reports_case
            FOREIGN KEY (case_id) REFERENCES physio_cases(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $rj = $conn->query("SHOW COLUMNS FROM physio_session_reports LIKE 'report_json'");
    if (!$rj || $rj->num_rows === 0) {
        $conn->query("ALTER TABLE physio_session_reports ADD COLUMN report_json LONGTEXT NULL DEFAULT NULL");
    }

    $cols_to_add = [
        'referred_by' => 'VARCHAR(255) NULL',
        'differential_diagnosis' => 'TEXT NULL',
        'investigation_assessment' => 'TEXT NULL',
        'short_term_goals' => 'TEXT NULL',
        'long_term_goals' => 'TEXT NULL',
        'treatment_given' => 'TEXT NULL',

        // Detailed physio reporting module (new schema)
        'department_id' => 'INT NULL',
        'report_date' => 'DATE NULL',
        'chief_complaints' => 'JSON NULL',
        'hopi' => 'TEXT NULL',
        'pain_location' => 'VARCHAR(255) NULL',
        'vas_score' => 'INT NULL',
        'pain_type' => 'VARCHAR(100) NULL',
        'interactive_pain_map_data' => 'JSON NULL',
        'aggravating_factors' => 'TEXT NULL',
        'relieving_factors' => 'TEXT NULL',
        'past_medical_history' => 'TEXT NULL',
        'past_surgical_history' => 'TEXT NULL',
        'relevant_history' => 'TEXT NULL',
        'ongoing_medications' => 'TEXT NULL',
        'history_document_path' => 'VARCHAR(255) NULL',
        'local_observation' => 'JSON NULL',
        'posture' => 'VARCHAR(255) NULL',
        'gait' => 'VARCHAR(255) NULL',
        'tenderness' => 'JSON NULL',
        'temperature' => 'VARCHAR(100) NULL',
        'edema' => 'VARCHAR(255) NULL',
        'neuro_reflexes' => 'JSON NULL',
        'neuro_dynamics' => 'JSON NULL',
        'muscle_tone_data' => 'JSON NULL',
        'balance_data' => 'JSON NULL',
        'coordination_data' => 'JSON NULL',
        'rom_data' => 'JSON NULL',
        'mmt_data' => 'JSON NULL',
        'joint_play' => 'VARCHAR(255) NULL',
        'accessory_joint_movement' => 'VARCHAR(255) NULL',
        'additional_exam_notes' => 'TEXT NULL',
        'special_tests' => 'TEXT NULL',
        'final_diagnosis' => 'VARCHAR(255) NULL',
        'patient_education' => 'JSON NULL',
        'treatment_notes' => 'TEXT NULL',
        'home_advice' => 'TEXT NULL',
        'sessions_required' => 'INT NULL',
        'specialist_free_edit_used' => 'TINYINT(1) NOT NULL DEFAULT 0'
    ];
    foreach ($cols_to_add as $col => $type) {
        $check = $conn->query("SHOW COLUMNS FROM physio_session_reports LIKE '$col'");
        if (!$check || $check->num_rows === 0) {
            $conn->query("ALTER TABLE physio_session_reports ADD COLUMN $col $type");
        }
    }

    // Add phase step column for the new 5-step physio flow (Phase 1..Phase 5).
    $psCol = $conn->query("SHOW COLUMNS FROM physio_cases LIKE 'physio_phase_step'");
    if (!$psCol || $psCol->num_rows === 0) {
        $conn->query("ALTER TABLE physio_cases ADD COLUMN physio_phase_step INT NOT NULL DEFAULT 1");
    }
    $sncAt = $conn->query("SHOW COLUMNS FROM physio_cases LIKE 'snc_referral_at'");
    if (!$sncAt || $sncAt->num_rows === 0) {
        $conn->query("ALTER TABLE physio_cases ADD COLUMN snc_referral_at DATETIME NULL DEFAULT NULL");
    }
    $rpsCol = $conn->query("SHOW COLUMNS FROM physio_session_reports LIKE 'report_phase_step'");
    if (!$rpsCol || $rpsCol->num_rows === 0) {
        $conn->query("ALTER TABLE physio_session_reports ADD COLUMN report_phase_step INT NULL DEFAULT NULL AFTER report_status");
    }

    // Backfill: map existing 4-state legacy values into the 5-step flow.
    // Important: do NOT overwrite rows that are already using the new flow.
    // Only backfill rows that are still at the default/uninitialized step.
    $conn->query("UPDATE physio_cases SET physio_phase_step = 2 WHERE current_phase = 'Progress' AND (physio_phase_step IS NULL OR physio_phase_step = 1)");
    $conn->query("UPDATE physio_cases SET physio_phase_step = 3 WHERE current_phase = 'Reassessment' AND (physio_phase_step IS NULL OR physio_phase_step = 1)");
    $conn->query("UPDATE physio_cases SET physio_phase_step = 5 WHERE current_phase = 'Discharged' AND (physio_phase_step IS NULL OR physio_phase_step = 1)");
}

ensure_physio_reporting_tables($conn);

// Specialist must be in Physiotherapy department.
$staff_id = 0;
$spec_name = 'Specialist';
$physio_mapped = false;
$st = $conn->prepare("
    SELECT s.staff_id, s.full_name, COALESCE(d.name, s.department, '') AS dept_name
    FROM staff s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.id = ? AND u.role = 'Specialist'
    LIMIT 1
");
$st->bind_param("i", $user_id);
$st->execute();
$spec = $st->get_result()->fetch_assoc();
$st->close();

if (!$spec) {
    $conn->close();
    header("Location: specialist_scheduler.php");
    exit;
}
$staff_id = (int) ($spec['staff_id'] ?? 0);
$spec_name = (string) ($spec['full_name'] ?? 'Specialist');

// Prefer name from "My Profile" (user_profiles.full_name) over staff.full_name,
// because staff.full_name may contain a username in some setups.
if ($user_id > 0) {
    $profile_full_name = '';
    $pr = $conn->prepare("SELECT full_name FROM user_profiles WHERE user_id = ? LIMIT 1");
    if ($pr) {
        $pr->bind_param("i", $user_id);
        $pr->execute();
        $row = $pr->get_result()->fetch_assoc();
        $pr->close();
        $profile_full_name = trim((string) ($row['full_name'] ?? ''));
    }
    if ($profile_full_name !== '') {
        $spec_name = $profile_full_name;
    }
}
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('physio', (string) ($mapped_department['name'] ?? ''))) {
        $physio_mapped = true;
        break;
    }
}
if (!$physio_mapped && !dept_session_kind_matches_name('physio', (string) ($spec['dept_name'] ?? ''))) {
    $conn->close();
    http_response_code(403);
    echo "Access denied: Clinical workspace is only available for Physiotherapy specialists.";
    exit;
}

// Athlete/registration context
$ath = $conn->prepare("SELECT * FROM registrations WHERE id = ? LIMIT 1");
$ath->bind_param("i", $registration_id);
$ath->execute();
$athlete = $ath->get_result()->fetch_assoc();
$ath->close();
if (!$athlete) {
    $conn->close();
    header("Location: specialist_scheduler.php");
    exit;
}
$is_visitor = (strtolower(trim((string) ($athlete['category'] ?? ''))) === 'visitor');
$name_label = $is_visitor ? 'Name' : 'Athlete Name';


// Session-based authorization:
// - Do NOT rely on current registrations.allotted_staff_id / allotted_department_id (mutable).
// - If appointment_id is provided, require it belongs to this specialist and is a Physio appointment.
// - If appointment_id is not provided, allow access to the physio case history owned by this specialist.
$session_department_id = 0;
$session_department_name = '';
if ($appointment_id > 0) {
    [$ok_appt, $dept_id, $dept_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'physio');
    if (!$ok_appt) {
        [$ok_appt, $dept_id, $dept_name] = dept_session_authorize_allocation_history_kind($conn, $registration_id, $staff_id, 'physio', $requested_department_id);
    }
    if (!$ok_appt) {
        [$ok_appt, $dept_id, $dept_name] = dept_session_authorize_history_kind($conn, $registration_id, $staff_id, 'physio', $requested_department_id);
        if (!$ok_appt) {
            $conn->close();
            http_response_code(403);
            echo "Access denied: this session is not assigned under Physiotherapy.";
            exit;
        }
    }
    $session_department_id = (int)$dept_id;
    $session_department_name = (string)$dept_name;
} else {
    [$ok_alloc, $session_department_id, $session_department_name] = dept_session_authorize_allocation_history_kind($conn, $registration_id, $staff_id, 'physio', $requested_department_id);
    // If allocation validation fails, we still allow case-history access (physio is case-based).
    // This prevents future department re-allotment from blocking historical access.
    if (empty($ok_alloc)) {
        [$ok_alloc, $session_department_id, $session_department_name] = dept_session_authorize_history_kind($conn, $registration_id, $staff_id, 'physio', $requested_department_id);
    }
}

// Find case context:
// 1) prefer active case for this athlete, 2) fallback to latest case for this athlete (to preserve history visibility),
// 3) create new only when no case exists for this athlete at all.
$case = null;
$cs = $conn->prepare("SELECT * FROM physio_cases WHERE athlete_id = ? AND closed_at IS NULL ORDER BY created_at DESC LIMIT 1");
$cs->bind_param("i", $registration_id);
$cs->execute();
$case = $cs->get_result()->fetch_assoc();
$cs->close();

if (!$case) {
    $ls = $conn->prepare("SELECT * FROM physio_cases WHERE athlete_id = ? ORDER BY created_at DESC LIMIT 1");
    $ls->bind_param("i", $registration_id);
    $ls->execute();
    $case = $ls->get_result()->fetch_assoc();
    $ls->close();
}

if ($case) {
    // If the active case belongs to a different specialist, update specialist_id to current specialist
    // so the active case reflects the current treating specialist.
    if ((int)($case['specialist_id'] ?? 0) !== $staff_id && empty($case['closed_at'])) {
        $up_c = $conn->prepare("UPDATE physio_cases SET specialist_id = ? WHERE id = ?");
        if ($up_c) {
            $up_c->bind_param("ii", $staff_id, $case['id']);
            $up_c->execute();
            $up_c->close();
            $case['specialist_id'] = $staff_id;
        }
    }
} else {
    $complaint = trim((string) ($athlete['visit_purpose'] ?? 'General Physiotherapy Case'));
    if ($complaint === '')
        $complaint = 'General Physiotherapy Case';
    $ic = $conn->prepare("INSERT INTO physio_cases (athlete_id, specialist_id, primary_complaint, current_phase, physio_phase_step) VALUES (?, ?, ?, 'Initial', 1)");
    $ic->bind_param("iis", $registration_id, $staff_id, $complaint);
    $ic->execute();
    $new_case_id = (int) $conn->insert_id;
    $ic->close();
    $case = ['id' => $new_case_id, 'athlete_id' => $registration_id, 'specialist_id' => $staff_id, 'primary_complaint' => $complaint, 'current_phase' => 'Initial', 'physio_phase_step' => 1, 'created_at' => date('Y-m-d H:i:s'), 'closed_at' => null];
}

$case_id = (int) $case['id'];
$status_msg = '';
$status_err = '';

// History timeline: show all previous reports for this athlete across all cases and specialists
$history = [];
$hr = $conn->prepare("
    SELECT pr.id, pr.created_at, pr.report_date, pr.report_status, pr.report_json, pr.chief_complaints, pr.final_diagnosis, pr.vas_score, pr.report_phase_step,
           s.full_name AS specialist_name
    FROM physio_session_reports pr
    INNER JOIN physio_cases pc ON pc.id = pr.case_id
    LEFT JOIN staff s ON s.staff_id = pc.specialist_id
    WHERE pc.athlete_id = ?
    ORDER BY COALESCE(pr.report_date, pr.created_at) DESC
");
$hr->bind_param("i", $registration_id);
$hr->execute();
$res = $hr->get_result();
while ($row = $res->fetch_assoc())
    $history[] = $row;
$hr->close();

// Chief complaints: show only for first physiotherapy report of this case.
$physio_show_chief_complaints = count($history) === 0;
$physio_chief_complaint_prefill = '';
if ($physio_show_chief_complaints) {
    $cn_tbl = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
    if ($cn_tbl && $cn_tbl->num_rows > 0) {
        $has_form_col = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'");
        $cols = ($has_form_col && $has_form_col->num_rows > 0) ? 'note_text, form_data' : 'note_text';
        $cn = $conn->prepare("SELECT $cols FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, created_at DESC LIMIT 1");
        if ($cn) {
            $cn->bind_param('i', $registration_id);
            $cn->execute();
            $cn_row = $cn->get_result()->fetch_assoc();
            $cn->close();
            if ($cn_row) {
                $note_text = trim((string) ($cn_row['note_text'] ?? ''));
                if ($note_text !== '') {
                    $physio_chief_complaint_prefill = $note_text;
                }
                if ($physio_chief_complaint_prefill === '' && !empty($cn_row['form_data']) && is_string($cn_row['form_data'])) {
                    $fd = json_decode((string) $cn_row['form_data'], true);
                    if (is_array($fd)) {
                        foreach (['chief_complaints', 'current_concerns', 'presenting_complaints', 'main_issue', 'concern_notes'] as $k) {
                            $v = trim((string) ($fd[$k] ?? ''));
                            if ($v !== '') {
                                $physio_chief_complaint_prefill = $v;
                                break;
                            }
                        }
                    }
                }
            }
        }
    }
}

// Baseline report for phase 3 display: earliest finalized report for this athlete across all cases
$baseline_report = null;
$br = $conn->prepare("
    SELECT pr.* 
    FROM physio_session_reports pr 
    INNER JOIN physio_cases pc ON pc.id = pr.case_id 
    WHERE pc.athlete_id = ? AND pr.report_status = 'Finalized' 
    ORDER BY COALESCE(pr.report_date, pr.created_at) ASC 
    LIMIT 1
");
$br->bind_param("i", $registration_id);
$br->execute();
$baseline_report = $br->get_result()->fetch_assoc();
$br->close();

require_once __DIR__ . '/includes/report_branding.php';
$report_branding = report_branding_load();

$conn->close();
$physio_phase_step = (int) ($case['physio_phase_step'] ?? 1);
if ($physio_phase_step < 1)
    $physio_phase_step = 1;
if ($physio_phase_step > 5)
    $physio_phase_step = 5;
$physio_phase_labels = [
    1 => 'Initial Assessment',
    2 => 'Follow - up/ Progress Notes',
    3 => 'Follow - up/ Progress Notes',
    4 => 'Complete Treatment',
    5 => 'Treatment completed',
];
$physio_phase_label = $physio_phase_labels[$physio_phase_step] ?? $physio_phase_labels[1];
$physio_phase_group = $physio_phase_step <= 1 ? 1 : ($physio_phase_step <= 3 ? 2 : 3);

if (in_array($source, ['reports', 'specialist_reports', 'report'], true) || strpos($_SERVER['HTTP_REFERER'] ?? '', 'specialist_reports.php') !== false) {
    $back_url = 'specialist_reports.php';
} elseif ($source === 'dashboard') {
    $back_url = 'specialist_dashboard.php#specialist';
} else {
    $back_url = 'specialist_scheduler.php';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Clinical Physiotherapy Workspace</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script
        src="https://cdn.jsdelivr.net/npm/chartjs-plugin-annotation@3.0.1/dist/chartjs-plugin-annotation.min.js"></script>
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
            min-height: 42px;
        }

        .textarea-base {
            margin-top: 0.25rem;
            display: block;
            width: 100%;
            border-radius: 0.375rem;
            border: 1px solid #cbd5e1;
            padding: 0.6rem 0.75rem;
            font-size: 0.875rem;
            color: #1e293b;
            outline: none;
            transition: all 0.2s;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            resize: vertical;
            min-height: 120px;
        }

        .textarea-base:focus {
            border-color: #0ea5e9;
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

        /* Interactive Pain Map Custom SVG Styles */
        .body-region {
            fill: #e5e7eb;
            stroke: #94a3b8;
            stroke-width: 2.5;
            cursor: pointer;
            transition: fill 0.3s ease, stroke 0.3s ease;
        }

        .body-region:hover {
            stroke: #334155;
            stroke-width: 3;
        }

        .body-region.selected-for-edit {
            stroke: #0ea5e9;
            stroke-width: 4;
            filter: drop-shadow(0px 0px 4px rgba(14, 165, 233, 0.5));
        }

        .severity-1 {
            fill: #d9f99d;
        }

        .severity-2 {
            fill: #bef264;
        }

        .severity-3 {
            fill: #fef08a;
        }

        .severity-4 {
            fill: #facc15;
        }

        .severity-5 {
            fill: #fb923c;
        }

        .severity-6 {
            fill: #f97316;
        }

        .severity-7 {
            fill: #ea580c;
        }

        .severity-8 {
            fill: #ef4444;
        }

        .severity-9 {
            fill: #dc2626;
        }

        .severity-10 {
            fill: #991b1b;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 4px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
    </style>
</head>

<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen">
    <div class="w-full px-4 md:px-6 py-4 md:py-6">
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 mb-4">
            <div>
                <h1 class="text-xl md:text-2xl font-black text-[#0a192f]">Clinical Physiotherapy Workspace</h1>
                <p class="text-[0.65rem] md:text-sm text-slate-500">Physio Flow: Initial Assessment → Follow-up/Progress
                    Notes → Complete Treatment</p>
            </div>
            <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>"
                class="w-full sm:w-auto text-center px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50 shadow-sm transition-all"><?php echo $source === 'dashboard' ? 'Back to Workspace' : 'Back to Schedule'; ?></a>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-3 mb-4 shadow-sm no-print">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-widest mr-2">Jump to phase</span>
                <?php
                $phaseButtons = [
                    ['group' => 1, 'step' => 1, 'label' => 'Initial Assessment'],
                    ['group' => 2, 'step' => 2, 'label' => 'Follow - up/ Progress Notes'],
                    ['group' => 3, 'step' => 4, 'label' => 'Complete Treatment'],
                ];
                foreach ($phaseButtons as $pb):
                    $isActive = ((int) $pb['group']) === (int) $physio_phase_group;
                    $phaseLocked = $physio_phase_step >= 5;
                    $btnCls = $isActive
                        ? 'bg-sky-600 text-white border-sky-600'
                        : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50';
                    if ($phaseLocked && !$isActive) {
                        $btnCls = 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed';
                    }
                    ?>
                    <button type="button"
                        class="physio-phase-jump px-3 py-2 rounded-xl border text-sm font-semibold <?php echo $btnCls; ?>"
                        data-phase="<?php echo (int) $pb['step']; ?>" <?php echo ($phaseLocked && !$isActive) ? 'disabled="disabled" aria-disabled="true"' : ''; ?>>
                        <?php echo htmlspecialchars((string) $pb['label'], ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                <?php endforeach; ?>
                <span class="text-xs text-slate-500 ml-auto">This only changes the current working phase view.</span>
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-4 mb-4 shadow-sm">
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-xs md:text-sm">
                <div class="space-y-0.5"><span
                        class="text-slate-500 font-medium"><?php echo $is_visitor ? 'Name' : 'Athlete'; ?></span>
                    <p class="font-bold text-[#0a192f] truncate">
                        <?php echo htmlspecialchars($athlete['full_name'] ?? ''); ?></p>
                </div>
                <div class="space-y-0.5"><span class="text-slate-500 font-medium">Complaint</span>
                    <p class="font-bold text-[#0a192f] truncate">
                        <?php echo htmlspecialchars($case['primary_complaint'] ?? ''); ?></p>
                </div>
                <div class="space-y-0.5 hidden md:block"><span class="text-slate-500 font-medium">Specialist</span>
                    <p class="font-bold text-[#0a192f]"><?php echo htmlspecialchars($spec_name); ?></p>
                </div>
                <div class="space-y-0.5 col-span-1"><span class="text-slate-500 font-medium">Current Phase</span>
                    <p class="font-bold text-blue-700">
                        <?php echo str_replace('Phase ', 'P', htmlspecialchars($physio_phase_label)); ?></p>
                </div>
            </div>
        </div>

        <?php if ($status_msg !== ''): ?>
            <div class="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">
                <?php echo htmlspecialchars($status_msg); ?></div>
        <?php endif; ?>
        <?php if ($status_err !== ''): ?>
            <div class="mb-4 p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-semibold">
                <?php echo htmlspecialchars($status_err); ?></div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <!-- Left Panel: Case history -->
            <section id="physio-left-panel"
                class="lg:col-span-5 bg-white border border-slate-200 rounded-2xl overflow-hidden transition-all duration-300">
                <div class="p-4 border-b border-slate-100">
                    <h2 class="font-black text-lg">History Timeline</h2>
                    <p class="text-xs text-slate-500 mt-1">Previous reports for this case.</p>
                </div>
                <div class="max-h-[65vh] overflow-y-auto p-4 space-y-3">
                    <?php if (empty($history)): ?>
                        <div class="text-sm text-slate-500 bg-slate-50 border border-slate-200 rounded-xl p-4">No previous
                            session reports yet.</div>
                    <?php else: ?>
                        <?php $history_idx = 0;
                        foreach ($history as $h):
                            $history_idx++;
                            $h_json = json_decode((string) ($h['report_json'] ?? ''), true);
                            $timeline = (is_array($h_json) && !empty($h_json['physio_timeline']) && is_array($h_json['physio_timeline'])) ? $h_json['physio_timeline'] : [];
                            $report_phase_step = isset($h['report_phase_step']) ? (int) $h['report_phase_step'] : 0;
                            $phase_timeline_title = '';
                            if ($report_phase_step >= 1 && $report_phase_step <= 5) {
                                $lbl = $physio_phase_labels[$report_phase_step] ?? '';
                                if ($lbl !== '') {
                                    if (preg_match('/^Phase\s+\d+\s*[–—]\s*(.+)$/iu', $lbl, $m)) {
                                        $phase_timeline_title = trim($m[1]);
                                    } else {
                                        $phase_timeline_title = $lbl;
                                    }
                                }
                            }
                            ?>
                            <article class="rounded-xl border border-slate-200 p-3 bg-slate-50">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                                        <?php if ($report_phase_step >= 1 && $report_phase_step <= 5): ?>
                                            <span class="block text-[#0a192f] font-bold normal-case tracking-normal">Phase -
                                                <?php echo (int) $report_phase_step; ?></span>
                                            <?php if ($phase_timeline_title !== ''): ?>
                                                <span
                                                    class="block text-slate-600 font-semibold normal-case tracking-normal text-[11px] mt-0.5 leading-snug"><?php echo htmlspecialchars($phase_timeline_title); ?></span>
                                            <?php endif; ?>
                                            <?php if ($timeline !== []): ?>
                                                <?php foreach ($timeline as $tl): ?>
                                                    <span
                                                        class="block text-emerald-700 font-bold normal-case tracking-normal mb-0.5 text-[11px]"><?php echo htmlspecialchars((string) $tl); ?></span>
                                                <?php endforeach; ?>
                                            <?php elseif ((string) ($h['report_status'] ?? '') === 'Draft'): ?>
                                                <span
                                                    class="block text-amber-700 font-bold normal-case tracking-normal text-[11px]">Draft</span>
                                            <?php endif; ?>
                                        <?php elseif ($timeline !== []): ?>
                                            <?php foreach ($timeline as $tl): ?>
                                                <span
                                                    class="block text-emerald-700 font-bold normal-case tracking-normal mb-0.5"><?php echo htmlspecialchars((string) $tl); ?></span>
                                            <?php endforeach; ?>
                                        <?php elseif ((string) ($h['report_status'] ?? '') === 'Finalized'): ?>
                                            <span class="block text-[#0a192f] font-bold normal-case tracking-normal">Report</span>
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
                                    <a href="physio_report_view.php?report_id=<?php echo (int) ($h['id'] ?? 0); ?>&source=<?php echo urlencode($source); ?>"
                                        class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#005af5] hover:bg-blue-700 text-white text-xs font-semibold">View
                                        Report</a>
                                </div>
                                <?php if (!empty(trim((string) ($h['report_json'] ?? '')))): ?>
                                    <p class="text-[10px] font-bold text-sky-700 mt-1">Structured physiotherapy report saved</p>
                                <?php endif; ?>
                                <?php
                                $complaints = json_decode((string) ($h['chief_complaints'] ?? '[]'), true);
                                if (!is_array($complaints))
                                    $complaints = [];
                                ?>
                                <p class="text-xs text-slate-600 mt-2"><strong>Complaints:</strong>
                                    <?php echo htmlspecialchars(implode(', ', $complaints)); ?></p>
                                <p class="text-xs text-slate-600 mt-1"><strong>Diagnosis:</strong>
                                    <?php echo htmlspecialchars((string) ($h['final_diagnosis'] ?? 'Pending')); ?></p>
                                <p class="text-xs text-slate-600 mt-1"><strong>VAS Score:</strong>
                                    <?php echo (int) ($h['vas_score'] ?? 0); ?>/10</p>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Right Panel: current phase form -->
            <section id="physio-right-panel"
                class="lg:col-span-7 bg-white border border-slate-200 rounded-2xl overflow-hidden transition-all duration-300">
                <div class="p-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-4 overflow-x-auto no-scrollbar">
                        <button type="button"
                            class="physio-tab-btn active text-sm font-bold px-4 py-2 rounded-xl bg-sky-50 text-sky-700 border border-sky-200 whitespace-nowrap"
                            data-tab="form">Clinical Entry</button>
                        <button type="button"
                            class="physio-tab-btn text-sm font-bold px-4 py-2 rounded-xl text-slate-500 hover:bg-slate-50 border border-transparent whitespace-nowrap"
                            data-tab="analytics">Recovery Analytics</button>
                    </div>
                </div>
                <div class="p-2 md:p-4">
                    <!-- Recovery Analytics Tab Content -->
                    <div id="physio-analytics-view" class="hidden space-y-6 animate-in fade-in slide-in-from-bottom-2">
                        <div
                            class="bg-white border border-slate-200 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                            <div class="flex flex-wrap items-end gap-3">
                                <div>
                                    <label
                                        class="text-[10px] font-black text-slate-500 uppercase tracking-widest">From</label>
                                    <input type="date" id="analytics-date-from"
                                        class="mt-1 text-xs font-bold bg-white border border-slate-200 rounded-lg px-2 py-1 outline-none text-slate-700">
                                </div>
                                <div>
                                    <label
                                        class="text-[10px] font-black text-slate-500 uppercase tracking-widest">To</label>
                                    <input type="date" id="analytics-date-to"
                                        class="mt-1 text-xs font-bold bg-white border border-slate-200 rounded-lg px-2 py-1 outline-none text-slate-700">
                                </div>
                                <button type="button" id="analytics-apply-date"
                                    class="h-[30px] px-3 rounded-lg bg-sky-600 hover:bg-sky-500 text-white text-xs font-black uppercase tracking-widest">Apply</button>
                                <button type="button" id="analytics-reset-date"
                                    class="h-[30px] px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-black uppercase tracking-widest">Reset</button>
                            </div>
                            <p class="text-[11px] text-slate-500">Applies to Pain Trend, Strength Progress, and Mobility
                                Comparison.</p>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Pain Trend -->
                            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 sm:p-6">
                                <h3
                                    class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4 sm:mb-6 border-b border-slate-200 pb-3">
                                    Pain Trend (VAS)</h3>
                                <div class="h-[220px] sm:h-[280px]">
                                    <canvas id="chart-pain-trend"></canvas>
                                </div>
                            </div>
                            <!-- Strength Progress -->
                            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 sm:p-6">
                                <div
                                    class="flex flex-wrap items-center justify-between gap-3 mb-4 sm:mb-6 border-b border-slate-200 pb-3">
                                    <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest">Strength
                                        Progress (MMT)</h3>
                                    <div class="flex items-center gap-3">
                                        <label
                                            class="inline-flex items-center gap-1 text-[10px] font-black text-slate-500 uppercase tracking-widest">
                                            <input type="checkbox" id="analytics-mmt-show-left" class="h-3.5 w-3.5"
                                                checked>
                                            Left
                                        </label>
                                        <label
                                            class="inline-flex items-center gap-1 text-[10px] font-black text-slate-500 uppercase tracking-widest">
                                            <input type="checkbox" id="analytics-mmt-show-right" class="h-3.5 w-3.5"
                                                checked>
                                            Right
                                        </label>
                                    </div>
                                </div>
                                <div class="h-[220px] sm:h-[280px]">
                                    <canvas id="chart-strength-progress"></canvas>
                                </div>
                            </div>
                        </div>
                        <!-- Mobility Comparison -->
                        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 sm:p-6">
                            <div
                                class="flex flex-wrap items-center justify-between gap-4 mb-4 sm:mb-6 border-b border-slate-200 pb-3">
                                <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest">Mobility
                                    Comparison (ROM)</h3>
                                <div class="flex flex-wrap items-center gap-2">
                                    <label
                                        class="inline-flex items-center gap-1 text-[10px] font-black text-slate-500 uppercase tracking-widest mr-2">
                                        <input type="checkbox" id="analytics-rom-show-left" class="h-3.5 w-3.5" checked>
                                        Left
                                    </label>
                                    <label
                                        class="inline-flex items-center gap-1 text-[10px] font-black text-slate-500 uppercase tracking-widest mr-3">
                                        <input type="checkbox" id="analytics-rom-show-right" class="h-3.5 w-3.5"
                                            checked>
                                        Right
                                    </label>
                                    <label class="text-[10px] font-bold text-slate-500 uppercase">Joint:</label>
                                    <select id="analytics-rom-joint"
                                        class="text-xs font-bold bg-white border border-slate-200 rounded-lg px-2 py-1 outline-none text-sky-700">
                                        <option value="">Select Joint</option>
                                    </select>
                                    <label class="text-[10px] font-bold text-slate-500 uppercase ml-2">Movement:</label>
                                    <select id="analytics-rom-movement"
                                        class="text-xs font-bold bg-white border border-slate-200 rounded-lg px-2 py-1 outline-none text-sky-700">
                                        <option value="">Select Movement</option>
                                    </select>
                                </div>
                            </div>
                            <div class="h-[250px] sm:h-[350px] md:h-[400px]">
                                <canvas id="chart-mobility-comparison"></canvas>
                            </div>
                        </div>
                    </div>

                    <div id="physio-form-view">
                        <?php if ($physio_phase_step <= 4): ?>
                            <?php
                            $phase_badge_class = 'p-3 rounded-xl text-sm font-semibold ';
                            if ($physio_phase_step === 1) {
                                $phase_badge_class .= 'bg-blue-50 border border-blue-200 text-blue-700';
                            } elseif ($physio_phase_step === 2) {
                                $phase_badge_class .= 'bg-indigo-50 border border-indigo-200 text-indigo-700';
                            } elseif ($physio_phase_step === 3) {
                                $phase_badge_class .= 'bg-amber-50 border border-amber-200 text-amber-700';
                            } else {
                                $phase_badge_class .= 'bg-emerald-50 border border-emerald-200 text-emerald-700';
                            }
                            ?>
                            <?php if ($physio_phase_step <= 4): ?>
                                <form id="physio-clinical-form" method="post" class="space-y-4">
                                    <input type="hidden" name="save_session_report" value="1">
                                    <input type="hidden" name="registration_id" value="<?php echo (int) $registration_id; ?>">
                                    <input type="hidden" name="appointment_id" value="<?php echo (int) $appointment_id; ?>">
                                    <input type="hidden" name="department_id"
                                        value="<?php echo (int) $session_department_id; ?>">
                                    <input type="hidden" name="source"
                                        value="<?php echo htmlspecialchars($source, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="subjective_notes" id="soap-hidden-subjective" value="">
                                    <input type="hidden" name="objective_notes" id="soap-hidden-objective" value="">
                                    <input type="hidden" name="assessment" id="soap-hidden-assessment" value="">
                                    <input type="hidden" name="plan_treatment_done" id="soap-hidden-plan" value="">
                                    <input type="hidden" name="report_json" id="physio-report-json-field" value="">

                                    <div class="<?php echo htmlspecialchars($phase_badge_class, ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($physio_phase_label, ENT_QUOTES, 'UTF-8'); ?>
                                    </div>

                                    <?php include __DIR__ . '/includes/physio_report_form.inc.php'; ?>

                                    <div class="flex flex-wrap gap-2 no-print px-2 pb-4">
                                        <?php if ($physio_phase_step === 1): ?>
                                            <button type="button" id="btn-physio-preview-current"
                                                class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold">Preview
                                                Report</button>
                                            <button type="submit" name="workflow_action" value="initial_save"
                                                class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-semibold">Save
                                                Report</button>
                                        <?php elseif ($physio_phase_step === 2 || $physio_phase_step === 3): ?>
                                            <button type="button" id="btn-physio-preview-current"
                                                class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold">Preview
                                                Report</button>
                                            <button type="button" id="btn-copy-from-prev-notes"
                                                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold">Copy
                                                from Previous Notes</button>
                                            <button type="submit" name="workflow_action" value="draft"
                                                class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Save
                                                Session Report</button>
                                            <button type="button" id="btn-move-to-final-phase"
                                                class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold">Move
                                                to Final Phase</button>
                                        <?php else: ?>
                                            <button type="submit" name="workflow_action" value="complete_treatment"
                                                class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold">Save
                                                Report &amp; Complete Treatment</button>
                                        <?php endif; ?>
                                    </div>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="no-print px-2 pb-6 space-y-4">
                                <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800">
                                    <p class="font-bold">The Treatment for this Person is completed</p>
                                    <p class="text-sm text-emerald-700 mt-1">You can start a new re-assessment cycle to
                                        continue treatment from the initial assessment phase.</p>
                                </div>
                                <button type="button" id="btn-physio-start-reassessment"
                                    class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-semibold">Start
                                    Re-assessment</button>
                            </div>

                            <!-- Full report preview modal -->
                            <div id="physio-report-modal"
                                class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm no-print"
                                aria-modal="true" role="dialog">
                                <div
                                    class="bg-white rounded-2xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col border border-slate-200">
                                    <div
                                        class="flex items-center justify-between gap-3 p-4 border-b border-slate-100 shrink-0 no-print">
                                        <h3 class="font-black text-lg text-[#0a192f]">Clinical physiotherapy — full report
                                        </h3>
                                        <button type="button" id="physio-close-report-modal"
                                            class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#0a192f] text-sm font-semibold">Close</button>
                                    </div>
                                    <div class="flex-1 overflow-y-auto p-4 md:p-6 bg-slate-200/60">
                                        <?php
                                        $rb = $report_branding;
                                        $rb_header_txt = trim((string) ($rb['header'] ?? ''));
                                        $rb_footer_txt = trim((string) ($rb['footer'] ?? ''));
                                        $rb_wm_txt = trim((string) ($rb['watermark'] ?? ''));
                                        $rb_header_slot_class = 'physio-pdf-header-slot';
                                        if (!empty($rb['logo_url'])) {
                                            $rb_header_slot_class .= ' physio-pdf-header-slot--with-logo';
                                        }
                                        ?>
                                        <p class="no-print text-xs text-slate-600 mb-3 text-center font-medium">Preview:
                                            each box is an A4 page as in PDF (header, logo, watermark, footer repeat per
                                            page).</p>
                                        <div id="physio-pdf-branding-store" class="hidden" aria-hidden="true">
                                            <div data-pdf-part="header"
                                                class="<?php echo $rb_header_txt !== '' ? '' : 'hidden'; ?>">
                                                <div
                                                    class="<?php echo htmlspecialchars($rb_header_slot_class, ENT_QUOTES, 'UTF-8'); ?>">
                                                    <div
                                                        class="physio-pdf-header-text text-center text-sm font-semibold text-slate-800 whitespace-pre-wrap leading-snug">
                                                        <?php echo nl2br(htmlspecialchars($rb_header_txt, ENT_QUOTES, 'UTF-8')); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <div data-pdf-part="logo"
                                                class="<?php echo !empty($rb['logo_url']) ? '' : 'hidden'; ?>">
                                                <div class="physio-pdf-logo-slot">
                                                    <img src="<?php echo htmlspecialchars($rb['logo_url'], ENT_QUOTES, 'UTF-8'); ?>"
                                                        alt="" class="max-h-14 max-w-[160px] object-contain">
                                                </div>
                                            </div>
                                            <div data-pdf-part="watermark"
                                                class="<?php echo $rb_wm_txt !== '' ? '' : 'hidden'; ?>">
                                                <div class="physio-pdf-watermark-slot" aria-hidden="true">
                                                    <span
                                                        class="physio-pdf-watermark-text"><?php echo nl2br(htmlspecialchars($rb_wm_txt, ENT_QUOTES, 'UTF-8')); ?></span>
                                                </div>
                                            </div>
                                            <div data-pdf-part="footer"
                                                class="<?php echo $rb_footer_txt !== '' ? '' : 'hidden'; ?>">
                                                <div class="physio-pdf-footer-slot">
                                                    <div
                                                        class="physio-pdf-footer-text text-center text-xs text-slate-700 whitespace-pre-wrap leading-snug">
                                                        <?php echo nl2br(htmlspecialchars($rb_footer_txt, ENT_QUOTES, 'UTF-8')); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div id="physio-report-flow-source"
                                            class="physio-report-flow-source fixed left-[-99999px] top-0 -z-10 opacity-0 pointer-events-none text-slate-800 text-sm leading-relaxed"
                                            style="width:186mm;box-sizing:border-box;" aria-hidden="true">
                                            <div class="physio-flow-block">
                                                <table
                                                    style="width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 0.85rem; border: 1px solid #cbd5e1;">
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
                                                                <?php echo $name_label; ?></td>
                                                            <td
                                                                style="padding: 10px; border: 1px solid #cbd5e1; font-weight: 700; font-size: 1rem;">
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
                                                            <td style="padding: 10px; border: 1px solid #cbd5e1;">Case ID:
                                                                <?php echo (int) $case_id; ?> | Registration ID:
                                                                <?php echo (int) $registration_id; ?></td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                            <?php if (empty($history_report_pdf)): ?>
                                                <div class="physio-flow-block">
                                                    <p class="text-slate-500"
                                                        style="text-align: center; padding: 20px; border: 1px dashed #cbd5e1; border-radius: 8px;">
                                                        No finalized session reports found for this case.</p>
                                                </div>
                                            <?php else: ?>
                                                <?php
                                                $rep_i = 0;
                                                foreach ($history_report_pdf as $hr):
                                                    $rep_i++;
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

                                                            // 3. OBJECTIVE ASSESSMENT TABLE
                                                            $h = '<div class="physio-flow-block"><table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 0.8rem; border: 1px solid #cbd5e1;">';
                                                            $h .= '<thead><tr><th colspan="2" style="background: #f1f5f9; color: #334155; padding: 10px; text-align: left; font-size: 0.85rem; text-transform: uppercase; border-bottom: 1px solid #cbd5e1;">Objective Assessment</th></tr></thead>';
                                                            $h .= '<tbody>';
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
                                                            if (!empty($row['joint_play']))
                                                                $exam_notes[] = '<strong>Joint Play:</strong> ' . htmlspecialchars($row['joint_play']);
                                                            if (!empty($row['accessory_joint_movement']))
                                                                $exam_notes[] = '<strong>Accessory:</strong> ' . htmlspecialchars($row['accessory_joint_movement']);
                                                            if (!empty($row['additional_exam_notes']))
                                                                $exam_notes[] = '<strong>Notes:</strong> ' . htmlspecialchars($row['additional_exam_notes']);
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
                                                    <div class="physio-flow-block session-header"
                                                        style="margin-top: 15px; margin-bottom: 10px; padding-bottom: 4px; border-bottom: 1px solid #0f172a;">
                                                        <div
                                                            style="display: flex; align-items: center; justify-content: space-between;">
                                                            <h3
                                                                style="font-size: 1.25rem; font-weight: 900; color: #0f172a; margin: 0; text-transform: uppercase;">
                                                                Session <?php echo (int) $rep_i; ?></h3>
                                                            <span
                                                                style="font-size: 0.85rem; font-weight: 700; color: #475569; background: #f1f5f9; padding: 4px 10px; border-radius: 6px; border: 1px solid #e2e8f0;"><?php echo htmlspecialchars((string) ($hr['report_date'] ?? $hr['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                                                        </div>
                                                    </div>
                                                    <?php echo renderPhysioSessionDetailed($hr, $athlete, true); ?>
                                                <?php endforeach; ?>
                                                <?php
                                                if (!empty($history_report_pdf) && (int) $rep_i === 0):
                                                    ?>
                                                    <div class="physio-flow-block">
                                                        <p class="text-slate-500 text-sm">Finalized sessions exist but no SOAP
                                                            fields were saved. Nothing to show under sessions.</p>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <?php if (trim($spec_name) !== ''): ?>
                                                <div class="physio-flow-block pt-8">
                                                    <div class="mt-6 pt-6">
                                                        <div style="display: flex; justify-content: flex-end;">
                                                            <div style="text-align: center; min-width: 250px;">
                                                                <p
                                                                    style="font-weight: 700; font-size: 0.9rem; color: #0f172a; margin-bottom: 5px;">
                                                                    <?php echo htmlspecialchars($spec_name, ENT_QUOTES, 'UTF-8'); ?>
                                                                </p>
                                                                <div style="height: 1px; background: #94a3b8; margin: 5px 0;">
                                                                </div>
                                                                <p
                                                                    style="font-size: 0.7rem; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 1px;">
                                                                    Physiotherapist & Dept Seal</p>
                                                                <p style="font-size: 0.6rem; color: #94a3b8; margin-top: 4px;">
                                                                    Department of Physiotherapy</p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                            <div class="physio-flow-block pt-3">
                                                <p class="text-xs text-slate-400 mt-4 border-t border-slate-100">Generated
                                                    <?php echo htmlspecialchars(date('Y-m-d H:i'), ENT_QUOTES, 'UTF-8'); ?>
                                                    · Sports Science Engine — Clinical Physiotherapy</p>
                                            </div>
                                        </div>
                                        <div id="physio-full-report-preview"
                                            class="physio-report-pages-mount flex flex-col items-center gap-6 pb-8 min-h-[200px]">
                                        </div>
                                    </div>
                                    <div
                                        class="flex flex-wrap gap-2 justify-end p-4 border-t border-slate-100 shrink-0 bg-slate-50 rounded-b-2xl no-print">
                                        <button type="button" id="physio-print-report"
                                            class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-slate-700 text-sm font-semibold hover:bg-slate-100">Print</button>
                                        <button type="button" id="physio-download-pdf-report"
                                            class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-semibold">Download
                                            PDF</button>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div> <!-- End #physio-form-view -->
                </div>
            </section>
        </div>
    </div>
    <script>
        (function () {
            // Phase jump buttons (allow direct navigation across phases)
            const phaseBtns = document.querySelectorAll('.physio-phase-jump');
            if (phaseBtns.length) {
                phaseBtns.forEach(btn => {
                    btn.addEventListener('click', async () => {
                        if (btn.disabled || btn.getAttribute('aria-disabled') === 'true') return;
                        const step = parseInt(btn.getAttribute('data-phase') || '0', 10);
                        if (!step) return;
                        phaseBtns.forEach(b => b.disabled = true);
                        try {
                            const resp = await fetch('ajax_set_physio_phase.php', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ case_id: <?php echo (int) $case_id; ?>, phase_step: step })
                            });
                            const data = await resp.json();
                            if (data && data.success) {
                                window.location.reload();
                            } else {
                                alert('Phase update failed: ' + (data && data.message ? data.message : 'Unknown error'));
                                phaseBtns.forEach(b => b.disabled = false);
                            }
                        } catch (e) {
                            alert('Phase update failed: ' + (e && e.message ? e.message : e));
                            phaseBtns.forEach(b => b.disabled = false);
                        }
                    });
                });
            }

            // Start re-assessment (re-open completed treatment to Initial Assessment)
            const startReBtn = document.getElementById('btn-physio-start-reassessment');
            if (startReBtn) {
                startReBtn.addEventListener('click', async () => {
                    startReBtn.disabled = true;
                    try {
                        const resp = await fetch('ajax_set_physio_phase.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ case_id: <?php echo (int) $case_id; ?>, phase_step: 1 })
                        });
                        const data = await resp.json();
                        if (data && data.success) {
                            window.location.reload();
                        } else {
                            alert('Re-assessment failed: ' + (data && data.message ? data.message : 'Unknown error'));
                            startReBtn.disabled = false;
                        }
                    } catch (e) {
                        alert('Re-assessment failed: ' + (e && e.message ? e.message : e));
                        startReBtn.disabled = false;
                    }
                });
            }

            // Tab switching logic
            const tabBtns = document.querySelectorAll('.physio-tab-btn');
            const formView = document.getElementById('physio-form-view');
            const analyticsView = document.getElementById('physio-analytics-view');
            let chartsInitialized = false;

            tabBtns.forEach(btn => {
                btn.addEventListener('click', () => {
                    const tab = btn.getAttribute('data-tab');

                    // Update buttons
                    tabBtns.forEach(b => {
                        b.classList.remove('active', 'bg-sky-50', 'text-sky-700', 'border-sky-200');
                        b.classList.add('text-slate-500', 'border-transparent');
                    });
                    btn.classList.add('active', 'bg-sky-50', 'text-sky-700', 'border-sky-200');
                    btn.classList.remove('text-slate-500', 'border-transparent');

                    const leftPanel = document.getElementById('physio-left-panel');
                    const rightPanel = document.getElementById('physio-right-panel');

                    // Toggle views
                    if (tab === 'analytics') {
                        formView.classList.add('hidden');
                        analyticsView.classList.remove('hidden');

                        // Hide left panel and expand right panel to full width
                        if (leftPanel) leftPanel.classList.add('hidden');
                        if (rightPanel) {
                            rightPanel.classList.remove('lg:col-span-7');
                            rightPanel.classList.add('lg:col-span-12');
                        }

                        if (!chartsInitialized) {
                            initAnalytics();
                            chartsInitialized = true;
                        }
                    } else {
                        formView.classList.remove('hidden');
                        analyticsView.classList.add('hidden');

                        // Restore sidebar and original grid
                        if (leftPanel) leftPanel.classList.remove('hidden');
                        if (rightPanel) {
                            rightPanel.classList.remove('lg:col-span-12');
                            rightPanel.classList.add('lg:col-span-7');
                        }
                    }
                });
            });

            // Analytics Logic
            let allData = [];
            let filteredData = [];
            let painChart, strengthChart, mobilityChart;
            let analyticsFrom = '';
            let analyticsTo = '';

            async function initAnalytics() {
                const caseId = <?php echo (int) $case_id; ?>;
                const athleteId = <?php echo (int) $registration_id; ?>;
                try {
                    const resp = await fetch(`ajax_get_physio_analytics.php?case_id=${caseId}&athlete_id=${athleteId}`);
                    const result = await resp.json();
                    if (result.success) {
                        allData = result.data;
                        initAnalyticsDateControls();
                        applyAnalyticsFilterAndRender({ resetRomSelectors: true });
                    }
                } catch (e) {
                    console.error('Failed to load analytics', e);
                }
            }

            function initAnalyticsDateControls() {
                const fromEl = document.getElementById('analytics-date-from');
                const toEl = document.getElementById('analytics-date-to');
                const applyBtn = document.getElementById('analytics-apply-date');
                const resetBtn = document.getElementById('analytics-reset-date');
                if (!fromEl || !toEl || !applyBtn || !resetBtn) return;

                // Default range: full dataset
                const valid = allData.filter(d => d && d.date_iso);
                if (valid.length > 0) {
                    analyticsFrom = analyticsFrom || valid[0].date_iso;
                    analyticsTo = analyticsTo || valid[valid.length - 1].date_iso;
                    fromEl.value = analyticsFrom;
                    toEl.value = analyticsTo;
                }

                applyBtn.addEventListener('click', () => {
                    analyticsFrom = fromEl.value || '';
                    analyticsTo = toEl.value || '';
                    applyAnalyticsFilterAndRender({ resetRomSelectors: false });
                });
                resetBtn.addEventListener('click', () => {
                    const v = allData.filter(d => d && d.date_iso);
                    analyticsFrom = v.length ? v[0].date_iso : '';
                    analyticsTo = v.length ? v[v.length - 1].date_iso : '';
                    fromEl.value = analyticsFrom;
                    toEl.value = analyticsTo;
                    applyAnalyticsFilterAndRender({ resetRomSelectors: true });
                });
            }

            function filterAnalyticsByDate(data) {
                const from = analyticsFrom ? Date.parse(analyticsFrom + 'T00:00:00') : null;
                const to = analyticsTo ? Date.parse(analyticsTo + 'T23:59:59') : null;
                return (data || []).filter(d => {
                    const ts = (d && d.date_ts) ? Number(d.date_ts) * 1000 : (d && d.date_iso ? Date.parse(d.date_iso + 'T00:00:00') : NaN);
                    if (!Number.isFinite(ts)) return false;
                    if (from !== null && ts < from) return false;
                    if (to !== null && ts > to) return false;
                    return true;
                });
            }

            function applyAnalyticsFilterAndRender({ resetRomSelectors }) {
                filteredData = filterAnalyticsByDate(allData);
                renderPainTrend();
                renderStrengthProgress();
                populateRomDropdowns({ reset: !!resetRomSelectors });
                renderMobilityComparison();
            }

            function renderPainTrend() {
                const ctx = document.getElementById('chart-pain-trend').getContext('2d');
                const labels = filteredData.map(d => d.date);
                const values = filteredData.map(d => d.vas_score);

                if (painChart) painChart.destroy();
                painChart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'VAS Score',
                            data: values,
                            borderColor: '#0ea5e9',
                            backgroundColor: 'rgba(14, 165, 233, 0.1)',
                            fill: true,
                            tension: 0.3,
                            pointBackgroundColor: '#0ea5e9',
                            pointRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: { min: 0, max: 10, ticks: { stepSize: 1 } }
                        },
                        plugins: {
                            autocolors: false,
                            annotation: {
                                annotations: {
                                    line1: {
                                        type: 'box',
                                        yMin: 0,
                                        yMax: 2,
                                        backgroundColor: 'rgba(34, 197, 94, 0.1)',
                                        borderWidth: 0,
                                        label: { content: 'Recovery Zone', display: true }
                                    }
                                }
                            }
                        }
                    }
                });
            }

            function renderStrengthProgress() {
                const ctx = document.getElementById('chart-strength-progress').getContext('2d');
                const labels = filteredData.map(d => d.date);

                const showLeft = document.getElementById('analytics-mmt-show-left')?.checked !== false;
                const showRight = document.getElementById('analytics-mmt-show-right')?.checked !== false;

                // Extract latest MMT grade from first joint/movement found if not specific
                const leftValues = filteredData.map(d => {
                    if (d.mmt && d.mmt[0] && d.mmt[0].rows && d.mmt[0].rows[0]) {
                        const l = parseFloat(d.mmt[0].rows[0].left) || 0;
                        return l;
                    }
                    return 0;
                });
                const rightValues = filteredData.map(d => {
                    if (d.mmt && d.mmt[0] && d.mmt[0].rows && d.mmt[0].rows[0]) {
                        const r = parseFloat(d.mmt[0].rows[0].right) || 0;
                        return r;
                    }
                    return 0;
                });

                if (strengthChart) strengthChart.destroy();
                strengthChart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [
                            {
                                label: 'Left',
                                data: leftValues,
                                borderColor: '#38bdf8',
                                backgroundColor: 'rgba(56, 189, 248, 0.1)',
                                stepped: true,
                                pointRadius: 4,
                                pointBackgroundColor: '#38bdf8',
                                hidden: !showLeft
                            },
                            {
                                label: 'Right',
                                data: rightValues,
                                borderColor: '#fb7185',
                                backgroundColor: 'rgba(251, 113, 133, 0.1)',
                                stepped: true,
                                pointRadius: 4,
                                pointBackgroundColor: '#fb7185',
                                hidden: !showRight
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: { min: 0, max: 5, ticks: { stepSize: 1 } }
                        }
                    }
                });

                const leftToggle = document.getElementById('analytics-mmt-show-left');
                const rightToggle = document.getElementById('analytics-mmt-show-right');
                if (leftToggle && !leftToggle.__bound) {
                    leftToggle.__bound = true;
                    leftToggle.addEventListener('change', () => applyAnalyticsFilterAndRender({ resetRomSelectors: false }));
                }
                if (rightToggle && !rightToggle.__bound) {
                    rightToggle.__bound = true;
                    rightToggle.addEventListener('change', () => applyAnalyticsFilterAndRender({ resetRomSelectors: false }));
                }
            }

            function populateRomDropdowns({ reset }) {
                const jointSel = document.getElementById('analytics-rom-joint');
                const moveSel = document.getElementById('analytics-rom-movement');
                if (!jointSel || !moveSel) return;

                const prevJoint = jointSel.value;
                const prevMove = moveSel.value;
                jointSel.innerHTML = '<option value="">Select Joint</option>';
                const joints = new Set();
                filteredData.forEach(d => {
                    (d.rom || []).forEach(j => joints.add(j.jointName));
                });

                joints.forEach(j => {
                    const opt = document.createElement('option');
                    opt.value = opt.textContent = j;
                    jointSel.appendChild(opt);
                });

                if (!jointSel.__bound) {
                    jointSel.__bound = true;
                    jointSel.addEventListener('change', () => {
                        populateMovementDropdown(jointSel.value);
                        renderMobilityComparison();
                    });
                }

                if (!moveSel.__bound) {
                    moveSel.__bound = true;
                    moveSel.addEventListener('change', renderMobilityComparison);
                }

                if (joints.size > 0) {
                    if (!reset && prevJoint && joints.has(prevJoint)) jointSel.value = prevJoint;
                    else jointSel.value = Array.from(joints)[0];
                    populateMovementDropdown(jointSel.value);
                    const movements = new Set();
                    filteredData.forEach(d => {
                        const jData = (d.rom || []).find(j => j.jointName === jointSel.value);
                        if (jData) (jData.rows || []).forEach(r => movements.add(r.movement));
                    });
                    if (!reset && prevMove && movements.has(prevMove)) moveSel.value = prevMove;
                }
            }

            function populateMovementDropdown(joint) {
                const moveSel = document.getElementById('analytics-rom-movement');
                moveSel.innerHTML = '<option value="">Select Movement</option>';
                if (!joint) return;

                const movements = new Set();
                filteredData.forEach(d => {
                    const jData = (d.rom || []).find(j => j.jointName === joint);
                    if (jData) {
                        (jData.rows || []).forEach(r => movements.add(r.movement));
                    }
                });

                movements.forEach(m => {
                    const opt = document.createElement('option');
                    opt.value = opt.textContent = m;
                    moveSel.appendChild(opt);
                });

                if (movements.size > 0) moveSel.value = Array.from(movements)[0];
            }

            function renderMobilityComparison() {
                const joint = document.getElementById('analytics-rom-joint').value;
                const movement = document.getElementById('analytics-rom-movement').value;
                const ctx = document.getElementById('chart-mobility-comparison').getContext('2d');

                if (!joint || !movement) return;

                const showLeft = document.getElementById('analytics-rom-show-left')?.checked !== false;
                const showRight = document.getElementById('analytics-rom-show-right')?.checked !== false;

                const labels = filteredData.map(d => d.date);
                const leftData = filteredData.map(d => {
                    const jData = (d.rom || []).find(j => j.jointName === joint);
                    const rData = (jData?.rows || []).find(r => r.movement === movement);
                    return parseFloat(rData?.left) || 0;
                });
                const rightData = filteredData.map(d => {
                    const jData = (d.rom || []).find(j => j.jointName === joint);
                    const rData = (jData?.rows || []).find(r => r.movement === movement);
                    return parseFloat(rData?.right) || 0;
                });

                if (mobilityChart) mobilityChart.destroy();

                mobilityChart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [
                            {
                                label: 'Left',
                                data: leftData,
                                borderColor: '#0ea5e9',
                                backgroundColor: 'rgba(14, 165, 233, 0.1)',
                                fill: true,
                                pointRadius: 4,
                                pointBackgroundColor: '#0ea5e9',
                                tension: 0.3,
                                hidden: !showLeft
                            },
                            {
                                label: 'Right',
                                data: rightData,
                                borderColor: '#e11d48',
                                backgroundColor: 'rgba(225, 29, 72, 0.1)',
                                fill: true,
                                pointRadius: 4,
                                pointBackgroundColor: '#e11d48',
                                tension: 0.3,
                                hidden: !showRight
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: { y: { beginAtZero: true } }
                    }
                });

                const lT = document.getElementById('analytics-rom-show-left');
                const rT = document.getElementById('analytics-rom-show-right');
                if (lT && !lT.__bound) {
                    lT.__bound = true;
                    lT.addEventListener('change', () => renderMobilityComparison());
                }
                if (rT && !rT.__bound) {
                    rT.__bound = true;
                    rT.addEventListener('change', () => renderMobilityComparison());
                }
            }
        })();
    </script>
    <?php if ($physio_phase_step >= 1 && $physio_phase_step <= 4): ?>
        <?php include __DIR__ . '/includes/physio_report_workspace_scripts.php'; ?>
    <?php elseif ($physio_phase_step >= 5): ?>
        <style>
            .physio-pdf-page {
                width: 210mm;
                min-height: 297mm;
                max-width: 100%;
                box-sizing: border-box;
                background: #fff;
                position: relative;
                box-shadow: 0 12px 40px rgba(15, 23, 42, 0.12);
                border: 1px solid #cbd5e1;
            }

            .physio-pdf-page-inner {
                min-height: 297mm;
                box-sizing: border-box;
                padding: 10mm 12mm 12mm;
                display: flex;
                flex-direction: column;
                position: relative;
            }

            .physio-pdf-page-header-wrap {
                position: relative;
                flex-shrink: 0;
                width: calc(100% + 24mm);
                max-width: none;
                margin-left: -12mm;
                margin-right: -12mm;
                margin-bottom: 2mm;
                box-sizing: border-box;
            }

            .physio-pdf-header-slot {
                width: 100%;
                box-sizing: border-box;
                padding: 10px 12mm 12px 12mm;
                background: #f1f5f9;
                border-bottom: 1px solid #cbd5e1;
            }

            .physio-pdf-header-slot--with-logo {
                padding: 10px calc(12mm + 175px) 12px calc(12mm + 175px);
            }

            .physio-pdf-footer-slot {
                width: calc(100% + 24mm);
                max-width: none;
                margin-left: -12mm;
                margin-right: -12mm;
                box-sizing: border-box;
                padding: 10px 12mm;
                background: #f8fafc;
                border-top: 1px solid #cbd5e1;
            }

            .physio-pdf-page-logo-abs {
                position: absolute;
                top: 6px;
                left: 12mm;
                z-index: 5;
            }

            .physio-pdf-page-body {
                flex: 1 1 auto;
                min-height: 120px;
                position: relative;
                z-index: 2;
                overflow: visible;
            }

            .physio-pdf-page-watermark-abs {
                position: absolute;
                left: 50%;
                top: 50%;
                transform: translate(-50%, -50%);
                width: 82%;
                max-width: 420px;
                z-index: 1;
                pointer-events: none;
                text-align: center;
            }

            .physio-pdf-watermark-text {
                font-size: 2.25rem;
                font-weight: 800;
                line-height: 1.05;
                color: #94a3b8;
                opacity: 0.14;
            }

            .physio-pdf-page-num {
                text-align: center;
                color: #64748b;
                font-size: 10px;
                margin-bottom: 4px;
                font-weight: 600;
            }

            .physio-pdf-page-footer-wrap {
                flex-shrink: 0;
                margin-top: auto;
                padding-top: 6px;
                position: relative;
                z-index: 2;
            }

            @media (max-width: 900px) {
                .physio-pdf-page {
                    width: 100%;
                    min-height: 0;
                }

                .physio-pdf-page-inner {
                    min-height: 0;
                }

                .physio-pdf-page-header-wrap,
                .physio-pdf-header-slot,
                .physio-pdf-footer-slot {
                    width: 100%;
                    margin-left: 0;
                    margin-right: 0;
                    padding-left: 12px;
                    padding-right: 12px;
                }

                .physio-pdf-header-slot--with-logo {
                    padding-left: calc(12px + 150px);
                    padding-right: calc(12px + 150px);
                }

                .physio-pdf-page-logo-abs {
                    left: 12px;
                }
            }
        </style>
        <style media="print">
            @page {
                size: A4;
                margin: 10mm;
            }

            body * {
                visibility: hidden !important;
            }

            #physio-report-modal,
            #physio-report-modal * {
                visibility: visible !important;
            }

            #physio-report-modal {
                position: absolute !important;
                left: 0 !important;
                top: 0 !important;
                width: 100% !important;
                max-height: none !important;
                overflow: visible !important;
                background: white !important;
            }

            #physio-report-modal .no-print {
                display: none !important;
                visibility: hidden !important;
            }

            #physio-report-flow-source,
            #physio-pdf-branding-store {
                display: none !important;
            }

            .physio-report-pages-mount {
                gap: 0 !important;
                padding: 0 !important;
                background: transparent !important;
            }

            .physio-pdf-page {
                width: 100% !important;
                min-height: auto !important;
                max-height: none !important;
                box-shadow: none !important;
                border: none !important;
                page-break-after: always !important;
                break-after: page !important;
            }

            .physio-pdf-page:last-child {
                page-break-after: auto !important;
                break-after: auto !important;
            }

            .physio-pdf-page-inner {
                min-height: auto !important;
                padding: 0 !important;
            }

            .physio-pdf-page-header-wrap {
                width: 100% !important;
                margin-left: 0 !important;
                margin-right: 0 !important;
                margin-bottom: 4mm !important;
            }

            .physio-pdf-header-slot {
                padding: 5mm 10mm 6mm 10mm !important;
            }

            .physio-pdf-header-slot--with-logo {
                padding: 5mm calc(10mm + 45mm) 6mm calc(10mm + 45mm) !important;
            }

            .physio-pdf-footer-slot {
                width: 100% !important;
                margin-left: 0 !important;
                margin-right: 0 !important;
                padding: 5mm 10mm !important;
            }

            .physio-pdf-page-logo-abs {
                left: 10mm !important;
                top: 3mm !important;
            }

            .physio-pdf-watermark-text {
                font-size: 48pt !important;
                opacity: 0.12 !important;
            }
        </style>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
        <script>
            (function () {
                var modal = document.getElementById('physio-report-modal');
                var openBtn = document.getElementById('physio-open-report-modal');
                var closeBtn = document.getElementById('physio-close-report-modal');
                var mount = document.getElementById('physio-full-report-preview');
                var flow = document.getElementById('physio-report-flow-source');
                var brand = document.getElementById('physio-pdf-branding-store');
                var pdfBaseName = <?php echo json_encode(preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) ($athlete['full_name'] ?? 'report')), JSON_HEX_TAG | JSON_HEX_APOS); ?>;

                function cloneBrandPart(name) {
                    if (!brand) return null;
                    var el = brand.querySelector('[data-pdf-part="' + name + '"]');
                    if (!el || el.classList.contains('hidden')) return null;
                    return el.cloneNode(true);
                }

                function createPhysioPdfPage(pageIndex) {
                    var page = document.createElement('div');
                    page.className = 'physio-pdf-page';
                    var inner = document.createElement('div');
                    inner.className = 'physio-pdf-page-inner';

                    var headerWrap = document.createElement('div');
                    headerWrap.className = 'physio-pdf-page-header-wrap';
                    var hClone = cloneBrandPart('header');
                    if (hClone) headerWrap.appendChild(hClone);
                    var logoPart = cloneBrandPart('logo');
                    if (logoPart) {
                        var logoAbs = document.createElement('div');
                        logoAbs.className = 'physio-pdf-page-logo-abs';
                        logoAbs.appendChild(logoPart);
                        headerWrap.appendChild(logoAbs);
                    }
                    inner.appendChild(headerWrap);

                    var wmPart = cloneBrandPart('watermark');
                    if (wmPart) {
                        var wmAbs = document.createElement('div');
                        wmAbs.className = 'physio-pdf-page-watermark-abs';
                        wmAbs.appendChild(wmPart);
                        inner.appendChild(wmAbs);
                    }

                    var bodyEl = document.createElement('div');
                    bodyEl.className = 'physio-pdf-page-body';
                    inner.appendChild(bodyEl);

                    var footerWrap = document.createElement('div');
                    footerWrap.className = 'physio-pdf-page-footer-wrap';
                    var pageNum = document.createElement('div');
                    pageNum.className = 'physio-pdf-page-num';
                    pageNum.textContent = 'Page ' + pageIndex + ' of —';
                    footerWrap.appendChild(pageNum);
                    var fClone = cloneBrandPart('footer');
                    if (fClone) footerWrap.appendChild(fClone);
                    inner.appendChild(footerWrap);

                    page.appendChild(inner);
                    return page;
                }

                function measureMaxBodyHeight() {
                    var fallback = 820;
                    var probe = createPhysioPdfPage(1);
                    probe.style.cssText = 'position:absolute;left:-99999px;top:0;width:210mm;visibility:hidden;pointer-events:none;';
                    document.body.appendChild(probe);
                    var inner = probe.querySelector('.physio-pdf-page-inner');
                    var bodyEl = probe.querySelector('.physio-pdf-page-body');
                    var hi = probe.querySelector('.physio-pdf-page-header-wrap');
                    var ft = probe.querySelector('.physio-pdf-page-footer-wrap');
                    var innerH = inner ? inner.offsetHeight : 0;
                    var headerH = hi ? hi.offsetHeight : 0;
                    var footerH = ft ? ft.offsetHeight : 0;
                    document.body.removeChild(probe);
                    var maxH = innerH - headerH - footerH - 12;
                    if (!maxH || maxH < 100) return fallback;
                    return maxH;
                }

                var paginateQueued = false;
                function physioBuildPaginatedPreview() {
                    if (!mount || !flow) return;
                    mount.innerHTML = '';
                    var blocks = flow.querySelectorAll('.physio-flow-block');
                    if (!blocks.length) return;

                    var heights = [];
                    var bi = 0;
                    for (bi = 0; bi < blocks.length; bi++) {
                        heights.push(blocks[bi].offsetHeight);
                    }

                    var maxH = measureMaxBodyHeight();
                    var i = 0;
                    var pages = [];
                    var guard = 0;
                    while (i < blocks.length && guard < 400) {
                        guard++;
                        var page = createPhysioPdfPage(pages.length + 1);
                        var bodySlot = page.querySelector('.physio-pdf-page-body');
                        mount.appendChild(page);
                        pages.push(page);

                        var used = 0;
                        while (i < blocks.length) {
                            var h = heights[i];
                            if (used > 0 && used + h > maxH) break;
                            bodySlot.appendChild(blocks[i].cloneNode(true));
                            used += h;
                            i++;
                            if (h > maxH) break;
                        }
                    }

                    var total = pages.length;
                    pages.forEach(function (p, idx) {
                        var ne = p.querySelector('.physio-pdf-page-num');
                        if (ne) ne.textContent = 'Page ' + (idx + 1) + ' of ' + total;
                    });
                }

                function schedulePagination() {
                    if (paginateQueued) return;
                    paginateQueued = true;
                    requestAnimationFrame(function () {
                        paginateQueued = false;
                        physioBuildPaginatedPreview();
                    });
                }

                function openModal() {
                    if (modal) modal.classList.remove('hidden');
                    schedulePagination();
                    requestAnimationFrame(function () {
                        schedulePagination();
                    });
                }

                function closeModal() {
                    if (modal) modal.classList.add('hidden');
                }

                if (openBtn) openBtn.addEventListener('click', openModal);
                if (closeBtn) closeBtn.addEventListener('click', closeModal);
                if (modal) {
                    modal.addEventListener('click', function (e) {
                        if (e.target === modal) closeModal();
                    });
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', schedulePagination);
                } else {
                    schedulePagination();
                }
                window.addEventListener('resize', function () {
                    if (modal && !modal.classList.contains('hidden')) schedulePagination();
                });

                var printBtn = document.getElementById('physio-print-report');
                if (printBtn) {
                    printBtn.addEventListener('click', function () {
                        openModal();
                        setTimeout(function () { window.print(); }, 400);
                    });
                }

                var dlBtn = document.getElementById('physio-download-pdf-report');
                if (dlBtn && mount) {
                    dlBtn.addEventListener('click', function () {
                        if (typeof html2canvas !== 'function') {
                            alert('PDF library failed to load. Check your connection and try again.');
                            return;
                        }
                        var jspdfNs = window.jspdf;
                        var JsPDF = jspdfNs && jspdfNs.jsPDF ? jspdfNs.jsPDF : null;
                        if (!JsPDF) {
                            alert('PDF library failed to load.');
                            return;
                        }
                        var pageEls = mount.querySelectorAll('.physio-pdf-page');
                        if (!pageEls.length) {
                            alert('Open the report preview first, then try again.');
                            return;
                        }
                        dlBtn.disabled = true;
                        var prevText = dlBtn.textContent;
                        dlBtn.textContent = 'Building PDF…';

                        var pdf = new JsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
                        var pageW = pdf.internal.pageSize.getWidth();
                        var pageH = pdf.internal.pageSize.getHeight();
                        var margin = 0;

                        function capturePage(pi) {
                            if (pi >= pageEls.length) {
                                var base = pdfBaseName || 'report';
                                pdf.save('clinical_physio_full_report_' + base + '.pdf');
                                dlBtn.disabled = false;
                                dlBtn.textContent = prevText;
                                return;
                            }
                            if (pi > 0) pdf.addPage();
                            html2canvas(pageEls[pi], {
                                scale: 2,
                                useCORS: true,
                                allowTaint: true,
                                backgroundColor: '#ffffff',
                                logging: false
                            }).then(function (canvas) {
                                var imgData = canvas.toDataURL('image/png', 1.0);
                                var imgW = pageW - margin * 2;
                                var imgH = (canvas.height * imgW) / canvas.width;
                                var y = margin;
                                if (imgH > pageH - margin * 2) {
                                    imgH = pageH - margin * 2;
                                    imgW = (canvas.width * imgH) / canvas.height;
                                }
                                pdf.addImage(imgData, 'PNG', margin, y, imgW, imgH);
                                capturePage(pi + 1);
                            }).catch(function (err) {
                                console.error(err);
                                alert('Could not build PDF. Try Print and save as PDF instead.');
                                dlBtn.disabled = false;
                                dlBtn.textContent = prevText;
                            });
                        }
                        capturePage(0);
                    });
                }
            })();
        </script>
    <?php endif; ?>
</body>

</html>
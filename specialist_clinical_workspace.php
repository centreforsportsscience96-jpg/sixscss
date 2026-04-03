<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? $_POST['registration_id'] ?? 0);
$appointment_id = (int)($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 0);
$source = trim((string)($_GET['source'] ?? $_POST['source'] ?? 'scheduler'));

if ($registration_id <= 0) {
    header("Location: specialist_scheduler.php");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');

function ensure_physio_reporting_tables(mysqli $conn): void {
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
$spec_department = '';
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
$staff_id = (int)($spec['staff_id'] ?? 0);
$spec_name = (string)($spec['full_name'] ?? 'Specialist');
$spec_department = strtolower(trim((string)($spec['dept_name'] ?? '')));
if (strpos($spec_department, 'physio') === false) {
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

// Find case context:
// 1) prefer active case, 2) fallback to latest closed case (to preserve history visibility),
// 3) create new only when no case exists at all.
$case = null;
$cs = $conn->prepare("SELECT * FROM physio_cases WHERE athlete_id = ? AND specialist_id = ? AND closed_at IS NULL ORDER BY created_at DESC LIMIT 1");
$cs->bind_param("ii", $registration_id, $staff_id);
$cs->execute();
$case = $cs->get_result()->fetch_assoc();
$cs->close();

if (!$case) {
    $ls = $conn->prepare("SELECT * FROM physio_cases WHERE athlete_id = ? AND specialist_id = ? ORDER BY created_at DESC LIMIT 1");
    $ls->bind_param("ii", $registration_id, $staff_id);
    $ls->execute();
    $case = $ls->get_result()->fetch_assoc();
    $ls->close();
}

if (!$case) {
    $complaint = trim((string)($athlete['visit_purpose'] ?? 'General Physiotherapy Case'));
    if ($complaint === '') $complaint = 'General Physiotherapy Case';
    $ic = $conn->prepare("INSERT INTO physio_cases (athlete_id, specialist_id, primary_complaint, current_phase, physio_phase_step) VALUES (?, ?, ?, 'Initial', 1)");
    $ic->bind_param("iis", $registration_id, $staff_id, $complaint);
    $ic->execute();
    $new_case_id = (int)$conn->insert_id;
    $ic->close();
    $case = ['id' => $new_case_id, 'athlete_id' => $registration_id, 'specialist_id' => $staff_id, 'primary_complaint' => $complaint, 'current_phase' => 'Initial', 'physio_phase_step' => 1, 'created_at' => date('Y-m-d H:i:s'), 'closed_at' => null];
}

$case_id = (int)$case['id'];
$status_msg = '';
$status_err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['save_session_report'])) {
    $workflow = trim((string) ($_POST['workflow_action'] ?? ''));
    if ($workflow === '') {
        $workflow = 'draft';
    }

    $subjective = trim((string) ($_POST['subjective_notes'] ?? ''));
    $objective = trim((string) ($_POST['objective_notes'] ?? ''));
    $assessment = trim((string) ($_POST['assessment'] ?? ''));
    $plan = trim((string) ($_POST['plan_treatment_done'] ?? ''));
    $report_json = trim((string) ($_POST['report_json'] ?? ''));

    $status = ($workflow === 'draft') ? 'Draft' : 'Finalized';

    $phase_step_now = (int) ($case['physio_phase_step'] ?? 1);
    if ($phase_step_now < 1) {
        $phase_step_now = 1;
    }
    if ($phase_step_now > 5) {
        $phase_step_now = 5;
    }

    $skip_insert = false;
    if ($phase_step_now >= 5 && $status === 'Finalized') {
        $status_err = 'This treatment pathway is complete. Use Generate Report to download the full report.';
        $skip_insert = true;
    } elseif ($status === 'Finalized') {
        if ($workflow === 'send_to_snc' && $phase_step_now !== 4) {
            $status_err = 'Send to Strength and Conditioning is only available in Phase 4.';
            $skip_insert = true;
        } elseif ($workflow === 'complete_treatment' && ($phase_step_now < 1 || $phase_step_now > 4)) {
            $status_err = 'Complete Treatment is not valid for the current phase.';
            $skip_insert = true;
        } elseif ($workflow === 'complete_phase' && ($phase_step_now < 1 || $phase_step_now > 3)) {
            $status_err = 'Complete Phase is only available in Phases 1–3.';
            $skip_insert = true;
        } elseif (!in_array($workflow, ['send_to_snc', 'complete_treatment', 'complete_phase'], true)) {
            $status_err = ($phase_step_now === 4)
                ? 'Use Send to Strength and Conditioning or Complete Treatment.'
                : 'Use Save Draft, Complete Phase, or Complete Treatment.';
            $skip_insert = true;
        }
    }

    if (!$skip_insert && $status_err === '') {
        if ($status === 'Finalized') {
            $rj = json_decode($report_json !== '' ? $report_json : '{}', true);
            if (!is_array($rj)) {
                $rj = [];
            }

            if ($workflow === 'send_to_snc' && $phase_step_now === 4) {
                $rj['physio_timeline'] = ['Sent to Strength and Conditioning'];
                $rj['snc_handoff'] = true;
            } elseif ($workflow === 'complete_treatment') {
                $rj['physio_timeline'] = ['Treatment Completed'];
                $rj['treatment_completed'] = true;
            } elseif ($workflow === 'complete_phase' && $phase_step_now >= 1 && $phase_step_now <= 3) {
                $rj['physio_timeline'] = ['Phase ' . $phase_step_now . ' completed'];
            }
            $report_json = json_encode($rj, JSON_UNESCAPED_UNICODE);
        }

        $ins = $conn->prepare('INSERT INTO physio_session_reports (case_id, appointment_id, subjective_notes, objective_notes, assessment, plan_treatment_done, report_json, report_status, report_phase_step) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $phase_for_row = $phase_step_now;
        $ins->bind_param('iissssssi', $case_id, $appointment_id, $subjective, $objective, $assessment, $plan, $report_json, $status, $phase_for_row);
        $ok_save = $ins->execute();
        $ins->close();

        if ($ok_save) {
            if ($status === 'Draft') {
                $status_msg = 'Draft saved.';
            } else {
                if ($workflow === 'send_to_snc' && $phase_step_now === 4) {
                    require_once __DIR__ . '/includes/physio_snc_referral_helper.php';
                    $already_referred = !empty($case['snc_referral_at']);
                    if (!$already_referred) {
                        physio_refer_athlete_to_snc_hod($conn, $registration_id, $staff_id);
                        physio_notify_snc_hods($conn, $registration_id, trim((string) ($athlete['full_name'] ?? 'Athlete')));
                    }
                    $up = $conn->prepare('UPDATE physio_cases SET snc_referral_at = COALESCE(snc_referral_at, NOW()) WHERE id = ?');
                    $up->bind_param('i', $case_id);
                    $up->execute();
                    $up->close();
                    $status_msg = $already_referred
                        ? 'Report saved. Referral was already on file; this session was updated.'
                        : 'Athlete referred to Strength & Conditioning HOD. You can still complete treatment when ready.';
                } elseif ($workflow === 'complete_phase' && $phase_step_now >= 1 && $phase_step_now <= 3) {
                    $next_step = $phase_step_now + 1;
                    $next_current_phase = $next_step === 1 ? 'Initial'
                        : ($next_step === 2 ? 'Progress'
                            : ($next_step === 3 ? 'Reassessment' : ($next_step === 4 ? 'Reassessment' : 'Discharged')));
                    $up = $conn->prepare('UPDATE physio_cases SET current_phase = ?, physio_phase_step = ? WHERE id = ?');
                    $up->bind_param('sii', $next_current_phase, $next_step, $case_id);
                    $up->execute();
                    $up->close();
                    $status_msg = 'Session report saved. Moved to the next physiotherapy phase.';
                } elseif ($workflow === 'complete_treatment') {
                    $up = $conn->prepare("UPDATE physio_cases SET current_phase = 'Discharged', physio_phase_step = 5, closed_at = COALESCE(closed_at, NOW()) WHERE id = ?");
                    $up->bind_param('i', $case_id);
                    $up->execute();
                    $up->close();
                    $status_msg = 'Treatment completed. Use Generate Report to preview and download the full PDF.';
                }
            }
        } else {
            $status_err = 'Could not save session report.';
        }
    }

    $rs = $conn->prepare('SELECT * FROM physio_cases WHERE id = ? LIMIT 1');
    $rs->bind_param('i', $case_id);
    $rs->execute();
    $case = $rs->get_result()->fetch_assoc();
    $rs->close();
}

// History timeline
$history = [];
$hr = $conn->prepare("SELECT * FROM physio_session_reports WHERE case_id = ? ORDER BY created_at DESC");
$hr->bind_param("i", $case_id);
$hr->execute();
$res = $hr->get_result();
while ($row = $res->fetch_assoc()) $history[] = $row;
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
                $note_text = trim((string)($cn_row['note_text'] ?? ''));
                if ($note_text !== '') {
                    $physio_chief_complaint_prefill = $note_text;
                }
                if ($physio_chief_complaint_prefill === '' && !empty($cn_row['form_data']) && is_string($cn_row['form_data'])) {
                    $fd = json_decode((string)$cn_row['form_data'], true);
                    if (is_array($fd)) {
                        foreach (['chief_complaints', 'current_concerns', 'presenting_complaints', 'main_issue', 'concern_notes'] as $k) {
                            $v = trim((string)($fd[$k] ?? ''));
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

// Baseline report for phase 3 display: earliest finalized report from this case
$baseline_report = null;
$br = $conn->prepare("SELECT * FROM physio_session_reports WHERE case_id = ? AND report_status = 'Finalized' ORDER BY created_at ASC LIMIT 1");
$br->bind_param("i", $case_id);
$br->execute();
$baseline_report = $br->get_result()->fetch_assoc();
$br->close();

require_once __DIR__ . '/includes/report_branding.php';
$report_branding = report_branding_load();

$conn->close();
$physio_phase_step = (int)($case['physio_phase_step'] ?? 1);
if ($physio_phase_step < 1) $physio_phase_step = 1;
if ($physio_phase_step > 5) $physio_phase_step = 5;
$physio_phase_labels = [
    1 => 'Phase 1 – Reduce Pain',
    2 => 'Phase 2 – Correction of Posture',
    3 => 'Phase 3 – Muscular Strengthening',
    4 => 'Phase 4 – Send to Strength and Conditioning',
    5 => 'Treatment completed — Handoff to Strength & Conditioning',
];
$physio_phase_label = $physio_phase_labels[$physio_phase_step] ?? $physio_phase_labels[1];

$back_url = ($source === 'dashboard') ? 'specialist_dashboard.php#specialist' : 'specialist_scheduler.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Clinical Physiotherapy Workspace</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style type="text/tailwindcss">
        @layer components {
            .card-base { @apply rounded-xl border border-slate-200 bg-white p-6 shadow-sm; }
            .input-base { @apply mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500 shadow-sm placeholder:text-slate-400 disabled:bg-slate-50 disabled:text-slate-500; }
            .select-base { @apply input-base bg-white; }
            .textarea-base { @apply input-base; }
            .btn-primary { @apply inline-flex items-center gap-2 rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-2 disabled:opacity-50 transition-colors; }
            .btn-secondary { @apply inline-flex items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-2 disabled:opacity-50 transition-colors; }
            .btn-danger { @apply inline-flex items-center gap-1 rounded-md bg-rose-50 px-2 py-1 text-[10px] font-bold text-rose-600 border border-rose-100 hover:bg-rose-100 transition-colors; }
            .checkbox-label { @apply flex items-center gap-2 text-sm text-slate-700 cursor-pointer; }
            .checkbox-input { @apply rounded border-slate-300 text-sky-600 focus:ring-sky-200 h-4 w-4; }
            .section-title { @apply flex items-center justify-between mb-4; }
            .form-label { @apply block text-xs font-medium text-slate-500 mb-1; }
            .library-item { @apply flex items-center justify-between p-3 rounded-lg border border-slate-100 hover:bg-sky-50 hover:border-sky-200 transition-all cursor-pointer group; }
        }
        @keyframes fade-in { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in { animation: fade-in 0.3s ease-out forwards; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen">
    <div class="max-w-7xl mx-auto p-4 md:p-6">
        <div class="flex items-center justify-between gap-3 mb-4">
            <div>
                <h1 class="text-2xl font-black">Clinical Physiotherapy Workspace</h1>
                <p class="text-sm text-slate-500">5-Step Physio Flow: Phase 1 -> Phase 2 -> Phase 3 -> Phase 4 -> Phase 5</p>
            </div>
            <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50"><?php echo $source === 'dashboard' ? 'Back to Workspace' : 'Back to Schedule'; ?></a>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-4 mb-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3 text-sm">
                <div><span class="text-slate-500">Athlete</span><p class="font-bold"><?php echo htmlspecialchars($athlete['full_name'] ?? ''); ?></p></div>
                <div><span class="text-slate-500">Primary Complaint</span><p class="font-bold"><?php echo htmlspecialchars($case['primary_complaint'] ?? ''); ?></p></div>
                <div><span class="text-slate-500">Physio Specialist</span><p class="font-bold"><?php echo htmlspecialchars($spec_name); ?></p></div>
                <div><span class="text-slate-500">Current Phase</span><p class="font-bold text-blue-700"><?php echo htmlspecialchars($physio_phase_label); ?></p></div>
            </div>
        </div>

        <?php if ($status_msg !== ''): ?>
            <div class="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold"><?php echo htmlspecialchars($status_msg); ?></div>
        <?php endif; ?>
        <?php if ($status_err !== ''): ?>
            <div class="mb-4 p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-semibold"><?php echo htmlspecialchars($status_err); ?></div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <!-- Left Panel: Case history -->
            <section class="lg:col-span-5 bg-white border border-slate-200 rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-slate-100">
                    <h2 class="font-black text-lg">History Timeline</h2>
                    <p class="text-xs text-slate-500 mt-1">Previous SOAP reports for this case.</p>
                </div>
                <div class="max-h-[65vh] overflow-y-auto p-4 space-y-3">
                        <?php if (empty($history)): ?>
                        <div class="text-sm text-slate-500 bg-slate-50 border border-slate-200 rounded-xl p-4">No previous session reports yet.</div>
                    <?php else: ?>
                        <?php $history_idx = 0; foreach ($history as $h): $history_idx++;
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
                                            <span class="block text-[#0a192f] font-bold normal-case tracking-normal">Phase - <?php echo (int) $report_phase_step; ?></span>
                                            <?php if ($phase_timeline_title !== ''): ?>
                                            <span class="block text-slate-600 font-semibold normal-case tracking-normal text-[11px] mt-0.5 leading-snug"><?php echo htmlspecialchars($phase_timeline_title); ?></span>
                                            <?php endif; ?>
                                            <?php if ($timeline !== []): ?>
                                                <?php foreach ($timeline as $tl): ?>
                                                    <span class="block text-emerald-700 font-bold normal-case tracking-normal mb-0.5 text-[11px]"><?php echo htmlspecialchars((string) $tl); ?></span>
                                                <?php endforeach; ?>
                                            <?php elseif ((string) ($h['report_status'] ?? '') === 'Draft'): ?>
                                                <span class="block text-amber-700 font-bold normal-case tracking-normal text-[11px]">Draft</span>
                                            <?php endif; ?>
                                        <?php elseif ($timeline !== []): ?>
                                            <?php foreach ($timeline as $tl): ?>
                                                <span class="block text-emerald-700 font-bold normal-case tracking-normal mb-0.5"><?php echo htmlspecialchars((string) $tl); ?></span>
                                            <?php endforeach; ?>
                                        <?php elseif ((string)($h['report_status'] ?? '') === 'Finalized'): ?>
                                            <span class="block text-[#0a192f] font-bold normal-case tracking-normal">Report</span>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars((string)$h['report_status']); ?>
                                        <?php endif; ?>
                                    </p>
                                    <p class="text-xs text-slate-500"><?php echo htmlspecialchars((string)$h['created_at']); ?></p>
                                </div>
                                <div class="mt-2">
                                    <a href="physio_report_view.php?report_id=<?php echo (int)($h['id'] ?? 0); ?>&source=<?php echo urlencode($source); ?>" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#005af5] hover:bg-blue-700 text-white text-xs font-semibold">View Report</a>
                                </div>
                                <?php if (!empty(trim((string)($h['report_json'] ?? '')))): ?>
                                    <p class="text-[10px] font-bold text-sky-700 mt-1">Structured physiotherapy report saved</p>
                                <?php endif; ?>
                                <p class="text-xs text-slate-600 mt-2"><strong>S:</strong> <?php echo nl2br(htmlspecialchars((string)$h['subjective_notes'])); ?></p>
                                <p class="text-xs text-slate-600 mt-1"><strong>O:</strong> <?php echo nl2br(htmlspecialchars((string)$h['objective_notes'])); ?></p>
                                <p class="text-xs text-slate-600 mt-1"><strong>A:</strong> <?php echo nl2br(htmlspecialchars((string)$h['assessment'])); ?></p>
                                <p class="text-xs text-slate-600 mt-1"><strong>P:</strong> <?php echo nl2br(htmlspecialchars((string)$h['plan_treatment_done'])); ?></p>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Right Panel: current phase form -->
            <section class="lg:col-span-7 bg-white border border-slate-200 rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-slate-100">
                    <h2 class="font-black text-lg">Current Session Reporting</h2>
                    <?php if ($physio_phase_step >= 1 && $physio_phase_step <= 3): ?>
                    <p class="text-xs text-slate-500 mt-1">Dynamic form based on case phase. Use <strong>Complete Phase</strong> to move to the next step, or <strong>Complete Treatment</strong> to finish the pathway.</p>
                    <?php elseif ($physio_phase_step === 4): ?>
                    <p class="text-xs text-slate-500 mt-1">Send this athlete to Strength &amp; Conditioning, or mark treatment complete.</p>
                    <?php endif; ?>
                </div>
                <div class="p-2 md:p-4">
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
                    <?php if ($physio_phase_step <= 3): ?>
                    <form id="physio-clinical-form" method="post" class="space-y-4">
                        <input type="hidden" name="save_session_report" value="1">
                        <input type="hidden" name="registration_id" value="<?php echo (int) $registration_id; ?>">
                        <input type="hidden" name="appointment_id" value="<?php echo (int) $appointment_id; ?>">
                        <input type="hidden" name="source" value="<?php echo htmlspecialchars($source, ENT_QUOTES, 'UTF-8'); ?>">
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
                            <button type="submit" name="workflow_action" value="draft" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Save Draft</button>
                            <button type="submit" name="workflow_action" value="complete_phase" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-sm font-semibold">Complete Phase - <?php echo (int) $physio_phase_step; ?></button>
                            <button type="submit" name="workflow_action" value="complete_treatment" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold">Complete Treatment</button>
                        </div>
                    </form>
                    <?php else: ?>
                    <!-- Phase 4: actions only (no report form, no draft) -->
                    <form method="post" class="space-y-4">
                        <input type="hidden" name="save_session_report" value="1">
                        <input type="hidden" name="registration_id" value="<?php echo (int) $registration_id; ?>">
                        <input type="hidden" name="appointment_id" value="<?php echo (int) $appointment_id; ?>">
                        <input type="hidden" name="source" value="<?php echo htmlspecialchars($source, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="subjective_notes" value="">
                        <input type="hidden" name="objective_notes" value="">
                        <input type="hidden" name="assessment" value="">
                        <input type="hidden" name="plan_treatment_done" value="">
                        <input type="hidden" name="report_json" value="">

                        <div class="<?php echo htmlspecialchars($phase_badge_class, ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($physio_phase_label, ENT_QUOTES, 'UTF-8'); ?>
                        </div>

                        <div class="flex flex-wrap gap-3 no-print px-2 pb-4">
                            <button type="submit" name="workflow_action" value="send_to_snc" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold">Send to Strength and Conditioning</button>
                            <button type="submit" name="workflow_action" value="complete_treatment" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold">Complete Treatment</button>
                        </div>
                    </form>
                    <?php endif; ?>
                    <?php else: ?>
                    <?php
                    $history_chrono = array_reverse($history);
                    ?>
                    <div class="no-print px-2 pb-6 space-y-4">
                        <p class="text-sm text-slate-600">Treatment is completed for this case. Generate a full report with all session notes for this athlete.</p>
                        <button type="button" id="physio-open-report-modal" class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-semibold">Generate Report</button>
                    </div>

                    <!-- Full report preview modal -->
                    <div id="physio-report-modal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm no-print" aria-modal="true" role="dialog">
                        <div class="bg-white rounded-2xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col border border-slate-200">
                            <div class="flex items-center justify-between gap-3 p-4 border-b border-slate-100 shrink-0 no-print">
                                <h3 class="font-black text-lg text-[#0a192f]">Clinical physiotherapy — full report</h3>
                                <button type="button" id="physio-close-report-modal" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#0a192f] text-sm font-semibold">Close</button>
                            </div>
                            <div class="flex-1 overflow-y-auto p-4 md:p-6">
                                <?php
                                $rb = $report_branding;
                                $rb_header_txt = trim((string) ($rb['header'] ?? ''));
                                $rb_footer_txt = trim((string) ($rb['footer'] ?? ''));
                                $rb_wm_txt = trim((string) ($rb['watermark'] ?? ''));
                                $rb_shell = 'physio-report-print-shell relative bg-white text-slate-800 text-sm leading-relaxed';
                                if ($rb_header_txt !== '') {
                                    $rb_shell .= ' physio-rb-has-header';
                                }
                                if ($rb_footer_txt !== '') {
                                    $rb_shell .= ' physio-rb-has-footer';
                                }
                                if (!empty($rb['logo_url'])) {
                                    $rb_shell .= ' physio-rb-has-logo';
                                }
                                if ($rb_wm_txt !== '') {
                                    $rb_shell .= ' physio-rb-has-watermark';
                                }
                                ?>
                                <div id="physio-full-report-preview" class="<?php echo htmlspecialchars($rb_shell, ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php if ($rb_header_txt !== ''): ?>
                                    <div class="physio-rb-header mb-3 print:mb-0 rounded-lg border border-slate-100 bg-slate-50/80 px-3 py-2 print:border-0 print:bg-white">
                                        <div class="physio-rb-header-text text-center text-sm font-semibold text-slate-800 whitespace-pre-wrap"><?php echo nl2br(htmlspecialchars($rb_header_txt, ENT_QUOTES, 'UTF-8')); ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($rb_wm_txt !== ''): ?>
                                    <div class="physio-rb-watermark" aria-hidden="true">
                                        <span class="physio-rb-watermark-text"><?php echo nl2br(htmlspecialchars($rb_wm_txt, ENT_QUOTES, 'UTF-8')); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <div class="physio-rb-body relative z-[1]">
                                        <div class="flex flex-wrap gap-4 justify-between items-start border-b border-slate-200 pb-4 mb-4">
                                            <div class="flex-1 min-w-0">
                                                <h4 class="text-[0.65rem] font-black text-slate-400 uppercase tracking-[0.2em] mb-2">Athlete &amp; case</h4>
                                                <p class="text-lg font-bold text-[#0a192f]"><?php echo htmlspecialchars((string) ($athlete['full_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                                                <p class="text-slate-600 mt-1"><span class="font-semibold">Primary complaint:</span> <?php echo htmlspecialchars((string) ($case['primary_complaint'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                                                <p class="text-slate-600"><span class="font-semibold">Clinical specialist:</span> <?php echo htmlspecialchars($spec_name, ENT_QUOTES, 'UTF-8'); ?></p>
                                                <p class="text-slate-600 text-xs mt-1">Case ID <?php echo (int) $case_id; ?> · Registration ID <?php echo (int) $registration_id; ?></p>
                                            </div>
                                            <?php if (!empty($rb['logo_url'])): ?>
                                            <div class="physio-rb-logo shrink-0">
                                                <img src="<?php echo htmlspecialchars($rb['logo_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="" class="max-h-20 max-w-[200px] object-contain">
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (empty($history_chrono)): ?>
                                            <p class="text-slate-500">No session reports on file.</p>
                                        <?php else: ?>
                                            <?php $rep_i = 0; foreach ($history_chrono as $hr): $rep_i++; ?>
                                                <div class="mb-8 pb-6 border-b border-slate-100 last:border-0 last:pb-0">
                                                    <div class="flex flex-wrap items-baseline justify-between gap-2 mb-2">
                                                        <p class="font-bold text-[#0a192f]">Session <?php echo (int) $rep_i; ?></p>
                                                        <p class="text-xs text-slate-500"><?php echo htmlspecialchars((string) ($hr['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars((string) ($hr['report_status'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                                                    </div>
                                                    <div class="space-y-2 text-sm">
                                                        <p><span class="font-semibold text-slate-500">S — Subjective:</span><br><?php echo nl2br(htmlspecialchars((string) ($hr['subjective_notes'] ?? ''), ENT_QUOTES, 'UTF-8')); ?></p>
                                                        <p><span class="font-semibold text-slate-500">O — Objective:</span><br><?php echo nl2br(htmlspecialchars((string) ($hr['objective_notes'] ?? ''), ENT_QUOTES, 'UTF-8')); ?></p>
                                                        <p><span class="font-semibold text-slate-500">A — Assessment:</span><br><?php echo nl2br(htmlspecialchars((string) ($hr['assessment'] ?? ''), ENT_QUOTES, 'UTF-8')); ?></p>
                                                        <p><span class="font-semibold text-slate-500">P — Plan:</span><br><?php echo nl2br(htmlspecialchars((string) ($hr['plan_treatment_done'] ?? ''), ENT_QUOTES, 'UTF-8')); ?></p>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        <p class="text-xs text-slate-400 mt-6 pt-4 border-t border-slate-100">Generated <?php echo htmlspecialchars(date('Y-m-d H:i'), ENT_QUOTES, 'UTF-8'); ?> · Sports Science Engine — Clinical Physiotherapy</p>
                                    </div>
                                    <?php if ($rb_footer_txt !== ''): ?>
                                    <div class="physio-rb-footer mt-6 pt-4 border-t border-slate-100 rounded-lg bg-slate-50/80 px-3 py-2 print:border-0 print:mt-0 print:pt-0 print:bg-white">
                                        <div class="physio-rb-footer-text text-center text-xs text-slate-700 whitespace-pre-wrap"><?php echo nl2br(htmlspecialchars($rb_footer_txt, ENT_QUOTES, 'UTF-8')); ?></div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2 justify-end p-4 border-t border-slate-100 shrink-0 bg-slate-50 rounded-b-2xl no-print">
                                <button type="button" id="physio-print-report" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-slate-700 text-sm font-semibold hover:bg-slate-100">Print</button>
                                <button type="button" id="physio-download-pdf-report" class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-semibold">Download PDF</button>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
    <?php if ($physio_phase_step >= 1 && $physio_phase_step <= 3): ?>
    <?php include __DIR__ . '/includes/physio_report_workspace_scripts.php'; ?>
    <?php elseif ($physio_phase_step >= 5): ?>
    <style>
        .physio-report-print-shell { min-height: 120px; }
        .physio-rb-watermark {
            position: absolute;
            left: 50%;
            top: 45%;
            transform: translate(-50%, -50%);
            width: 85%;
            max-width: 480px;
            z-index: 0;
            pointer-events: none;
            text-align: center;
        }
        .physio-rb-watermark-text {
            display: block;
            font-size: clamp(2rem, 6vw, 3.5rem);
            font-weight: 800;
            line-height: 1.1;
            color: #64748b;
            opacity: 0.14;
            letter-spacing: 0.02em;
        }
    </style>
    <style media="print">
        @page { margin: 12mm; }
        body * { visibility: hidden !important; }
        #physio-report-modal, #physio-report-modal * { visibility: visible !important; }
        #physio-report-modal { position: absolute !important; left: 0 !important; top: 0 !important; width: 100% !important; max-height: none !important; overflow: visible !important; background: white !important; }
        #physio-report-modal .no-print { display: none !important; visibility: hidden !important; }
        .physio-rb-header {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            right: 0 !important;
            text-align: center !important;
            z-index: 60 !important;
            margin: 0 !important;
            padding: 0 8mm !important;
            background: #fff !important;
        }
        .physio-rb-header-text { font-size: 11pt !important; line-height: 1.35 !important; max-height: 22mm !important; overflow: hidden !important; }
        .physio-rb-footer {
            position: fixed !important;
            bottom: 0 !important;
            left: 0 !important;
            right: 0 !important;
            text-align: center !important;
            z-index: 60 !important;
            margin: 0 !important;
            padding: 0 8mm !important;
            background: #fff !important;
            border: none !important;
        }
        .physio-rb-footer-text { font-size: 9pt !important; line-height: 1.35 !important; max-height: 18mm !important; overflow: hidden !important; }
        .physio-rb-logo {
            position: fixed !important;
            top: 6mm !important;
            right: 10mm !important;
            z-index: 70 !important;
            width: 38mm !important;
            max-width: 38mm !important;
        }
        .physio-rb-logo img { max-height: 18mm !important; width: auto !important; max-width: 100% !important; object-fit: contain !important; }
        .physio-rb-has-header .physio-rb-logo { top: 26mm !important; }
        .physio-rb-watermark { position: fixed !important; left: 50% !important; top: 52% !important; transform: translate(-50%, -50%) !important; width: 80% !important; max-width: 520px !important; z-index: 10 !important; text-align: center !important; }
        .physio-rb-watermark-text { font-size: 56pt !important; font-weight: 800 !important; line-height: 1.05 !important; color: #94a3b8 !important; opacity: 0.15 !important; }
        .physio-rb-body {
            position: relative !important;
            z-index: 20 !important;
            padding-top: 8mm !important;
        }
        .physio-rb-has-header .physio-rb-body { padding-top: 26mm !important; }
        .physio-rb-has-footer .physio-rb-body { padding-bottom: 22mm !important; }
        .physio-rb-has-header.physio-rb-has-footer .physio-rb-body { padding-top: 26mm !important; }
        .physio-rb-has-logo .physio-rb-body { padding-right: 44mm !important; }
    </style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>
    (function () {
        var modal = document.getElementById('physio-report-modal');
        var openBtn = document.getElementById('physio-open-report-modal');
        var closeBtn = document.getElementById('physio-close-report-modal');
        var preview = document.getElementById('physio-full-report-preview');
        function openModal() {
            if (modal) modal.classList.remove('hidden');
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
        var printBtn = document.getElementById('physio-print-report');
        if (printBtn) {
            printBtn.addEventListener('click', function () {
                openModal();
                setTimeout(function () { window.print(); }, 250);
            });
        }
        var dlBtn = document.getElementById('physio-download-pdf-report');
        if (dlBtn && preview) {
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
                dlBtn.disabled = true;
                var prevText = dlBtn.textContent;
                dlBtn.textContent = 'Building PDF…';
                html2canvas(preview, { scale: 2, useCORS: true, allowTaint: true, backgroundColor: '#ffffff', scrollY: -window.scrollY }).then(function (canvas) {
                    var imgData = canvas.toDataURL('image/png', 1.0);
                    var pdf = new JsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
                    var pageW = pdf.internal.pageSize.getWidth();
                    var pageH = pdf.internal.pageSize.getHeight();
                    var margin = 8;
                    var imgW = pageW - margin * 2;
                    var imgH = (canvas.height * imgW) / canvas.width;
                    var pageInnerH = pageH - margin * 2;
                    var heightLeft = imgH;
                    var y = margin;
                    pdf.addImage(imgData, 'PNG', margin, y, imgW, imgH);
                    heightLeft -= pageInnerH;
                    while (heightLeft > 0) {
                        y = heightLeft - imgH + margin;
                        pdf.addPage();
                        pdf.addImage(imgData, 'PNG', margin, y, imgW, imgH);
                        heightLeft -= pageInnerH;
                    }
                    var base = <?php echo json_encode(preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string)($athlete['full_name'] ?? 'report')), JSON_HEX_TAG | JSON_HEX_APOS); ?>;
                    if (!base) base = 'report';
                    pdf.save('clinical_physio_full_report_' + base + '.pdf');
                }).catch(function (err) {
                    console.error(err);
                    alert('Could not build PDF. Try Print and save as PDF from the dialog instead.');
                }).finally(function () {
                    dlBtn.disabled = false;
                    dlBtn.textContent = prevText;
                });
            });
        }
    })();
    </script>
    <?php endif; ?>
</body>
</html>

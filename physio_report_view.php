<?php
declare(strict_types=1);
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
        SELECT pr.*, pc.athlete_id, pc.specialist_id, pc.primary_complaint, pc.current_phase, r.full_name AS athlete_name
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
               r.full_name AS athlete_name, r.dob,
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
    $can_edit_report = $is_report_owner && report_edit_has_active_grant($conn, $user_id, $ctx_type, $report_id);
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
    'dob' => (string)($report['dob'] ?? '')
];
$case = [
    'id' => (int)($report['case_id'] ?? 0)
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
    'posture' => $report['posture'] ?? '',
    'gait' => $report['gait'] ?? '',
    'tenderness' => $decode_report_array($report['tenderness'] ?? '[]', 'tenderness'),
    'temperature' => $report['temperature'] ?? '',
    'edema' => $report['edema'] ?? '',
    'rom_data' => $decode_report_array($report['rom_data'] ?? '[]', 'rom_data'),
    'mmt_data' => $decode_report_array($report['mmt_data'] ?? '[]', 'mmt_data'),
    'joint_play' => $report['joint_play'] ?? '',
    'accessory_joint_movement' => $report['accessory_joint_movement'] ?? '',
    'additional_exam_notes' => $report['additional_exam_notes'] ?? '',
    'special_tests' => $report['special_tests'] ?? '',
    'final_diagnosis' => $report['final_diagnosis'] ?? '',
    'patient_education' => $decode_report_array($report['patient_education'] ?? '[]', 'patient_education'),
    'treatment_notes' => $report['treatment_notes'] ?? '',
    'home_advice' => $report['home_advice'] ?? ''
];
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
        .input-base { margin-top: 0.25rem; display: block; width: 100%; border-radius: 0.375rem; border: 1px solid #cbd5e1; padding: 0.5rem 0.75rem; font-size: 0.875rem; color: #1e293b; outline: none; transition: all 0.2s; }
        .input-base:focus { border-color: #0ea5e9; box-shadow: 0 0 0 1px #0ea5e9; }
        .select-base { background-color: #fff; cursor: pointer; }
        .textarea-base { resize: vertical; }
        .btn-primary { display: inline-flex; align-items: center; gap: 0.5rem; border-radius: 0.375rem; background-color: #0284c7; padding: 0.5rem 1rem; font-size: 0.875rem; font-weight: 600; color: #fff; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); transition: background-color 0.2s; border: none; cursor: pointer; }
        .btn-primary:hover { background-color: #0369a1; }
        .btn-secondary { display: inline-flex; align-items: center; gap: 0.5rem; border-radius: 0.375rem; border: 1px solid #cbd5e1; background-color: #fff; padding: 0.5rem 1rem; font-size: 0.875rem; font-weight: 500; color: #334155; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); transition: background-color 0.2s; cursor: pointer; }
        .btn-secondary:hover { background-color: #f8fafc; }
        .btn-danger { display: inline-flex; align-items: center; gap: 0.25rem; border-radius: 0.375rem; background-color: #fff1f2; padding: 0.25rem 0.5rem; font-size: 10px; font-weight: 700; color: #e11d48; border: 1px solid #ffe4e6; transition: background-color 0.2s; cursor: pointer; }
        .btn-danger:hover { background-color: #ffe4e6; }
        .checkbox-label { display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; color: #334155; cursor: pointer; }
        .checkbox-input { border-radius: 0.25rem; border: 1px solid #cbd5e1; color: #0ea5e9; height: 1rem; width: 1rem; cursor: pointer; }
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
    <div class="flex items-center justify-between gap-3 mb-4">
        <div>
            <h1 class="text-2xl font-black">Physiotherapy Report View</h1>
            <p class="text-sm text-slate-500">Report #<?php echo (int)$report_id; ?> · <?php echo htmlspecialchars((string)$report['athlete_name']); ?></p>
        </div>
        <div class="flex items-center gap-2">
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
        <section class="lg:col-span-4 bg-white border border-slate-200 rounded-2xl overflow-hidden">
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

        <section class="lg:col-span-8 bg-white border border-slate-200 rounded-2xl overflow-hidden">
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
</style>

<?php include __DIR__ . '/includes/physio_report_workspace_scripts.php'; ?>
<script>
const physioSavedPayload = <?php echo json_encode($report_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS); ?>;
const physioCanEdit = <?php echo $can_edit_report ? 'true' : 'false'; ?>;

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
            const tas = sectionMgmt.querySelectorAll('textarea');
            if (tas.length >= 1) tas[0].value = payload.short_term_goals || '';
            if (tas.length >= 2) tas[1].value = payload.treatment_given || '';
            if (tas.length >= 3) tas[2].value = payload.treatment_notes || '';
            if (tas.length >= 4) tas[3].value = payload.long_term_goals || '';
            if (tas.length >= 5) tas[4].value = payload.home_advice || '';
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


<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';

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
    $stmtReg = $conn->prepare("SELECT r.id FROM registrations r INNER JOIN users u ON LOWER(TRIM(COALESCE(r.email, ''))) = LOWER(TRIM(COALESCE(u.username, ''))) WHERE u.id = ? AND u.role IN ('Athlete', 'Visitor') AND LOWER(TRIM(COALESCE(r.category, ''))) IN ('athlete', 'special_athlete', 'visitor') ORDER BY r.reg_date DESC LIMIT 1");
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
    if (strpos($dept, 'physio') === false) {
        $conn->close();
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }

    $rq = $conn->prepare("
        SELECT pr.*, pc.athlete_id, pc.specialist_id, pc.primary_complaint, pc.current_phase, r.full_name AS athlete_name
        FROM physio_session_reports pr
        INNER JOIN physio_cases pc ON pc.id = pr.case_id
        INNER JOIN registrations r ON r.id = pc.athlete_id
        WHERE pr.id = ?
        LIMIT 1
    ");
    $rq->bind_param('i', $report_id);
    $rq->execute();
    $report = $rq->get_result()->fetch_assoc();
    $rq->close();
    if (!$report || (int) $report['specialist_id'] !== $staff_id) {
        $conn->close();
        header('Location: specialist_dashboard.php#specialist');
        exit;
    }

    $ctx_type = 'physio_session_report';
    $can_edit_report = report_edit_has_active_grant($conn, $user_id, $ctx_type, $report_id);
    $pending_edit_request = report_edit_has_pending_request($conn, $user_id, $ctx_type, $report_id);
    $show_request_edit_access = !$can_edit_report && !$pending_edit_request;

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

$report_json = trim((string)($report['report_json'] ?? ''));
$report_payload = [];
if ($report_json !== '') {
    $d = json_decode($report_json, true);
    if (is_array($d)) {
        $report_payload = $d;
    }
}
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
    <style type="text/tailwindcss">
        @layer components {
            .card-base { @apply rounded-xl border border-slate-200 bg-white p-6 shadow-sm; }
            .input-base { @apply mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500 shadow-sm placeholder:text-slate-400 disabled:bg-slate-50 disabled:text-slate-500; }
            .select-base { @apply input-base bg-white; }
            .textarea-base { @apply input-base; }
            .btn-primary { @apply inline-flex items-center gap-2 rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-700; }
            .btn-secondary { @apply inline-flex items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50; }
            .btn-danger { @apply inline-flex items-center gap-1 rounded-md bg-rose-50 px-2 py-1 text-[10px] font-bold text-rose-600 border border-rose-100 hover:bg-rose-100; }
            .checkbox-label { @apply flex items-center gap-2 text-sm text-slate-700 cursor-pointer; }
            .checkbox-input { @apply rounded border-slate-300 text-sky-600 h-4 w-4; }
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
                <form id="physio-clinical-form" method="post" action="save_physio_report_edit.php">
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

<?php include __DIR__ . '/includes/physio_report_workspace_scripts.php'; ?>
<script>
const physioSavedPayload = <?php echo json_encode($report_payload, JSON_UNESCAPED_UNICODE); ?>;
const physioCanEdit = <?php echo $can_edit_report ? 'true' : 'false'; ?>;

function applyPhysioPayload(payload) {
    if (!payload || typeof payload !== 'object') return;
    const root = document.getElementById('physio-report-root');
    if (!root) return;
    const fields = root.querySelectorAll('input, select, textarea');
    fields.forEach((el, idx) => {
        if (el.closest('#library-modal')) return;
        const key = 'f_' + idx;
        if (!(key in payload)) return;
        if (el.type === 'checkbox') el.checked = String(payload[key]) === '1';
        else el.value = String(payload[key] ?? '');
    });
}
applyPhysioPayload(physioSavedPayload);

if (!physioCanEdit) {
    const root = document.getElementById('physio-report-root');
    if (root) {
        root.querySelectorAll('input, select, textarea, button').forEach((el) => {
            if (el.id === 'btnRequestEditAccess') return;
            if (el.closest('#library-modal')) return;
            if (el.type === 'button') {
                el.classList.add('hidden');
                return;
            }
            el.setAttribute('disabled', 'disabled');
        });
    }

    // Show only sections that have saved values.
    const shouldKeepVisible = (sectionEl) => {
        if (!sectionEl) return false;
        const fields = sectionEl.querySelectorAll('input, select, textarea');
        for (const el of fields) {
            if (el.closest('#library-modal')) continue;
            const type = (el.type || '').toLowerCase();
            if (type === 'checkbox' && el.checked) return true;
            if (type === 'range') {
                // Ignore untouched default slider value (e.g., VAS default 5).
                const def = (el.defaultValue !== undefined && el.defaultValue !== null) ? String(el.defaultValue) : '';
                if (String(el.value) !== def) return true;
            } else if (type === 'text' || type === 'date' || type === 'number' || type === 'email' || type === 'tel') {
                if (String(el.value || '').trim() !== '') return true;
            } else if (el.tagName === 'SELECT') {
                if (String(el.value || '').trim() !== '') return true;
            } else if (el.tagName === 'TEXTAREA') {
                if (String(el.value || '').trim() !== '') return true;
            }
        }
        return false;
    };

    const sectionIds = [
        'section-subjective', 'section-pain', 'section-medical', 'section-observation',
        'section-palpation', 'section-examination', 'section-diagnosis', 'section-management',
        'section-signature'
    ];
    sectionIds.forEach((id) => {
        const sec = document.getElementById(id);
        if (!shouldKeepVisible(sec)) {
            sec.classList.add('hidden');
        }
    });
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
</body>
</html>


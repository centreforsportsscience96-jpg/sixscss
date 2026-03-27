<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
require_once __DIR__ . '/includes/report_edit_access.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$case_id = (int)($_GET['case_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? 0); // optional: load latest case for athlete

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);

$spec = biomech_resolve_specialist($conn, $user_id);
if (!$spec) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}
$staff_id = (int)$spec['staff_id'];
$dept = strtolower(trim((string)$spec['dept_name']));
if (strpos($dept, 'biomech') === false) {
    $conn->close();
    http_response_code(403);
    echo "Access denied.";
    exit;
}

$case = null;
if ($case_id > 0) {
    $q = $conn->prepare("SELECT bc.*, r.full_name AS athlete_name FROM biomech_cases bc INNER JOIN registrations r ON r.id = bc.athlete_id WHERE bc.id = ? AND bc.specialist_id = ? LIMIT 1");
    $q->bind_param("ii", $case_id, $staff_id);
    $q->execute();
    $case = $q->get_result()->fetch_assoc();
    $q->close();
} elseif ($registration_id > 0) {
    $q = $conn->prepare("SELECT bc.*, r.full_name AS athlete_name FROM biomech_cases bc INNER JOIN registrations r ON r.id = bc.athlete_id WHERE bc.athlete_id = ? AND bc.specialist_id = ? ORDER BY bc.created_at DESC LIMIT 1");
    $q->bind_param("ii", $registration_id, $staff_id);
    $q->execute();
    $case = $q->get_result()->fetch_assoc();
    $q->close();
    if ($case) {
        $case_id = (int)$case['id'];
    }
}

if (!$case) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$case_id = (int)$case['id'];
$report = null;
$rp = $conn->prepare("SELECT athlete_report_json, coach_report_json, tech_staff_report_json, created_at FROM biomech_reports WHERE case_id = ? ORDER BY created_at DESC LIMIT 1");
$rp->bind_param("i", $case_id);
$rp->execute();
$report = $rp->get_result()->fetch_assoc();
$rp->close();

$athlete_j = $report ? json_decode((string)($report['athlete_report_json'] ?? '{}'), true) : [];
$coach_j = $report ? json_decode((string)($report['coach_report_json'] ?? '{}'), true) : [];
$tech_j = $report ? json_decode((string)($report['tech_staff_report_json'] ?? '{}'), true) : [];
if (!is_array($athlete_j)) {
    $athlete_j = [];
}
if (!is_array($coach_j)) {
    $coach_j = [];
}
if (!is_array($tech_j)) {
    $tech_j = [];
}

$report_ctx_biomech = 'biomech_case';
report_edit_ensure_tables($conn);
$can_edit_report = ($report !== null) && report_edit_has_active_grant($conn, $user_id, $report_ctx_biomech, $case_id);
$pending_edit_request = ($report !== null) && report_edit_has_pending_request($conn, $user_id, $report_ctx_biomech, $case_id);
$show_request_edit_access = ($report !== null) && !$can_edit_report && !$pending_edit_request;

$conn->close();

/**
 * Build a browser URL for a path relative to this app (handles subfolder installs).
 */
$biomech_public_href = static function (string $path): string {
    $path = trim($path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, '/');
    $dir = dirname($_SERVER['SCRIPT_NAME'] ?? '/biomech_report_view.php');
    $dir = str_replace('\\', '/', (string)$dir);
    $dir = rtrim($dir, '/');
    if ($dir === '' || $dir === '.') {
        return '/' . $path;
    }
    return $dir . '/' . $path;
};

$back_url = 'biomech_testing.php?registration_id=' . (int)$case['athlete_id'];

/**
 * Split visualization field into lines (URLs or paths, one per line or comma-separated).
 *
 * @return list<string>
 */
$biomech_split_visuals = static function (string $raw): array {
    $parts = preg_split('/[\r\n,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($parts)) {
        return [];
    }
    $out = [];
    foreach ($parts as $p) {
        $t = trim((string)$p);
        if ($t !== '') {
            $out[] = $t;
        }
    }
    return $out;
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Biomech Report — Case #<?php echo $case_id; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#0b1220] via-[#0f172a] to-[#111827] text-slate-100 min-h-screen">
<div class="max-w-5xl mx-auto p-4 md:p-6">
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-black">Biomechanics Report</h1>
            <p class="text-xs text-slate-400 mt-1">Case #<?php echo (int)$case_id; ?> · <?php echo htmlspecialchars((string)$case['athlete_name']); ?> · <?php echo htmlspecialchars((string)$case['status']); ?></p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($show_request_edit_access): ?>
            <button type="button" id="btnRequestEditAccess" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-sm font-bold text-white">Request Edit Access</button>
            <?php elseif ($can_edit_report && $report): ?>
            <span class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-emerald-900/50 text-emerald-200 border border-emerald-700/50">Edit mode — save when done</span>
            <?php elseif ($pending_edit_request && $report): ?>
            <span class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-amber-900/40 text-amber-200 border border-amber-700/50">Edit request pending IT review</span>
            <?php endif; ?>
            <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 rounded-xl border border-slate-600 bg-slate-800/60 text-sm font-semibold hover:bg-slate-700">Back</a>
        </div>
    </div>

    <?php if (!$report): ?>
        <div class="rounded-2xl border border-amber-600/50 bg-amber-900/20 p-4 text-amber-200 text-sm">No finalized report found for this case yet.</div>
    <?php else: ?>
        <?php
        $athlete_summary = trim((string)($athlete_j['summary'] ?? ''));
        $athlete_visuals = trim((string)($athlete_j['visualization_links'] ?? ''));
        $coach_technique = trim((string)($coach_j['technique_interpretation'] ?? ''));
        $coach_notes = trim((string)($coach_j['coach_notes'] ?? ''));
        $tech_detail = trim((string)($tech_j['detailed_interpretation'] ?? ''));
        $tech_plan = trim((string)($tech_j['actionable_training_plan'] ?? ''));
        $visual_tokens = $biomech_split_visuals($athlete_visuals);
        ?>
        <div class="flex flex-wrap gap-2 mb-4 text-xs">
            <span class="px-3 py-1 rounded-lg bg-slate-800 border border-slate-600">Finalized: <?php echo htmlspecialchars((string)$report['created_at']); ?></span>
        </div>
        <?php if ($can_edit_report): ?>
        <form method="post" action="save_biomech_report_edit.php" class="space-y-4">
            <input type="hidden" name="case_id" value="<?php echo (int)$case_id; ?>">
            <div class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4">
                <div class="flex gap-2 mb-3 text-xs">
                    <button type="button" class="tab-e px-3 py-1 rounded-lg bg-blue-600" data-e="athlete">Athlete &amp; Parent</button>
                    <button type="button" class="tab-e px-3 py-1 rounded-lg border border-slate-600" data-e="coach">Coach</button>
                    <button type="button" class="tab-e px-3 py-1 rounded-lg border border-slate-600" data-e="tech">Technical Staff</button>
                </div>
                <div id="e_athlete" class="e-panel space-y-2">
                    <textarea name="athlete_summary" rows="5" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm" placeholder="Athlete-friendly summary"><?php echo htmlspecialchars($athlete_summary); ?></textarea>
                    <textarea name="athlete_visuals" rows="3" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm" placeholder="Data visualization/chart links"><?php echo htmlspecialchars($athlete_visuals); ?></textarea>
                </div>
                <div id="e_coach" class="e-panel hidden space-y-2">
                    <textarea name="coach_technique" rows="5" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm" placeholder="Technique-Specific Interpretation"><?php echo htmlspecialchars($coach_technique); ?></textarea>
                    <textarea name="coach_notes" rows="3" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm" placeholder="Coach-facing notes"><?php echo htmlspecialchars($coach_notes); ?></textarea>
                </div>
                <div id="e_tech" class="e-panel hidden space-y-2">
                    <textarea name="tech_detailed" rows="5" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm" placeholder="Detailed Interpretation"><?php echo htmlspecialchars($tech_detail); ?></textarea>
                    <textarea name="tech_plan" rows="4" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm" placeholder="Actionable Training Plan"><?php echo htmlspecialchars($tech_plan); ?></textarea>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-sm font-bold">Save report</button>
            </div>
        </form>
        <script>
        document.querySelectorAll('.tab-e').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var t = btn.getAttribute('data-e');
                document.querySelectorAll('.e-panel').forEach(function(p) { p.classList.add('hidden'); });
                var el = document.getElementById('e_' + t);
                if (el) el.classList.remove('hidden');
                document.querySelectorAll('.tab-e').forEach(function(b) {
                    b.className = 'tab-e px-3 py-1 rounded-lg border border-slate-600';
                });
                btn.className = 'tab-e px-3 py-1 rounded-lg bg-blue-600';
            });
        });
        </script>
        <?php else: ?>
        <div class="space-y-4">
            <section class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4">
                <h2 class="font-black text-blue-300 mb-3">Athlete &amp; Parent</h2>
                <div class="space-y-3 text-sm">
                    <div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide mb-1">Summary</p>
                        <p class="text-slate-200 whitespace-pre-wrap"><?php echo $athlete_summary !== '' ? nl2br(htmlspecialchars($athlete_summary)) : '<span class="text-slate-500">—</span>'; ?></p>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide mb-1">Data visualization / chart links</p>
                        <?php if (empty($visual_tokens)): ?>
                            <p class="text-slate-500">—</p>
                        <?php else: ?>
                            <ul class="space-y-2 list-none pl-0">
                                <?php foreach ($visual_tokens as $tok):
                                    $href = $biomech_public_href($tok);
                                    $is_img = (bool)preg_match('#\.(png|jpe?g|gif|webp|svg)(\?.*)?$#i', $tok);
                                ?>
                                    <li class="border border-slate-700 rounded-lg p-2 bg-slate-800/50">
                                        <a href="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="text-violet-300 hover:underline break-all text-sm"><?php echo htmlspecialchars($tok); ?></a>
                                        <?php if ($is_img): ?>
                                            <div class="mt-2"><img src="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="max-h-64 max-w-full rounded border border-slate-600 object-contain" loading="lazy"></div>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
            <section class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4">
                <h2 class="font-black text-emerald-300 mb-3">Coach</h2>
                <div class="space-y-3 text-sm">
                    <div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide mb-1">Technique-specific interpretation</p>
                        <p class="text-slate-200 whitespace-pre-wrap"><?php echo $coach_technique !== '' ? nl2br(htmlspecialchars($coach_technique)) : '<span class="text-slate-500">—</span>'; ?></p>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide mb-1">Coach-facing notes</p>
                        <p class="text-slate-200 whitespace-pre-wrap"><?php echo $coach_notes !== '' ? nl2br(htmlspecialchars($coach_notes)) : '<span class="text-slate-500">—</span>'; ?></p>
                    </div>
                </div>
            </section>
            <section class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4">
                <h2 class="font-black text-violet-300 mb-3">Technical Staff</h2>
                <div class="space-y-3 text-sm">
                    <div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide mb-1">Detailed interpretation</p>
                        <p class="text-slate-200 whitespace-pre-wrap"><?php echo $tech_detail !== '' ? nl2br(htmlspecialchars($tech_detail)) : '<span class="text-slate-500">—</span>'; ?></p>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide mb-1">Actionable training plan</p>
                        <p class="text-slate-200 whitespace-pre-wrap"><?php echo $tech_plan !== '' ? nl2br(htmlspecialchars($tech_plan)) : '<span class="text-slate-500">—</span>'; ?></p>
                    </div>
                </div>
            </section>
        </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (!empty($show_request_edit_access)): ?>
    <div id="modalRequestEdit" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div class="bg-slate-900 border border-slate-600 rounded-2xl max-w-lg w-full p-6 shadow-xl">
            <h3 class="text-lg font-black text-white mb-1">Request edit access</h3>
            <p class="text-xs text-slate-400 mb-4">IT will review your request. You will be notified when access is granted or declined.</p>
            <label class="block text-xs font-bold text-slate-400 uppercase mb-1">Subject</label>
            <input type="text" id="reqSubject" maxlength="255" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm mb-3" placeholder="Short title">
            <label class="block text-xs font-bold text-slate-400 uppercase mb-1">Description</label>
            <textarea id="reqDescription" rows="4" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm mb-4" placeholder="Why you need to edit this report"></textarea>
            <p id="reqErr" class="text-sm text-red-400 mb-2 hidden"></p>
            <div class="flex justify-end gap-2">
                <button type="button" id="reqCancel" class="px-4 py-2 rounded-xl border border-slate-600 text-sm font-semibold hover:bg-slate-800">Cancel</button>
                <button type="button" id="reqSubmit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-sm font-bold">Request</button>
            </div>
        </div>
    </div>
    <script>
    (function() {
        var modal = document.getElementById('modalRequestEdit');
        var btn = document.getElementById('btnRequestEditAccess');
        var cancel = document.getElementById('reqCancel');
        var submit = document.getElementById('reqSubmit');
        var err = document.getElementById('reqErr');
        function openM() { modal.classList.remove('hidden'); err.classList.add('hidden'); }
        function closeM() { modal.classList.add('hidden'); }
        if (btn) btn.addEventListener('click', openM);
        if (cancel) cancel.addEventListener('click', closeM);
        modal.addEventListener('click', function(e) { if (e.target === modal) closeM(); });
        if (submit) submit.addEventListener('click', function() {
            err.classList.add('hidden');
            var fd = new FormData();
            fd.append('context_type', 'biomech_case');
            fd.append('context_id', '<?php echo (int)$case_id; ?>');
            fd.append('subject', document.getElementById('reqSubject').value.trim());
            fd.append('description', document.getElementById('reqDescription').value.trim());
            fetch('api_report_edit_request.php', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) { window.location.reload(); return; }
                    err.textContent = d.message || 'Request failed.';
                    err.classList.remove('hidden');
                })
                .catch(function() {
                    err.textContent = 'Network error.';
                    err.classList.remove('hidden');
                });
        });
    })();
    </script>
    <?php endif; ?>
</div>
</body>
</html>

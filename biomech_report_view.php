<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
require_once __DIR__ . '/includes/report_edit_access.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$case_id = (int)($_GET['case_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? 0); // optional: load latest case for athlete
$source = trim((string)($_GET['source'] ?? 'dashboard'));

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
    $q = $conn->prepare("SELECT bc.*, r.full_name AS athlete_name FROM biomech_cases bc INNER JOIN registrations r ON r.id = bc.athlete_id WHERE bc.id = ? LIMIT 1");
    $q->bind_param("i", $case_id);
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

$is_case_owner = ((int)($case['specialist_id'] ?? 0) === $staff_id);
$is_hod_case_view = false;
foreach (dept_session_get_staff_mapped_departments($conn, (int)($case['specialist_id'] ?? 0)) as $case_department) {
    if (dept_session_kind_matches_name('biomech', (string)($case_department['name'] ?? ''))
        && dept_session_user_is_hod_of_department($conn, $user_id, (int)($case_department['id'] ?? 0))) {
        $is_hod_case_view = true;
        break;
    }
}
if (!$is_case_owner && !$is_hod_case_view) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$case_id = (int)$case['id'];
$report = null;
$rp = $conn->prepare("SELECT id, athlete_report_json, coach_report_json, tech_staff_report_json, athlete_summary, athlete_visualization_links, coach_technique_interpretation, coach_notes_text, tech_detailed_interpretation, tech_actionable_training_plan, created_at FROM biomech_reports WHERE case_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
$rp->bind_param("i", $case_id);
$rp->execute();
$report = $rp->get_result()->fetch_assoc();
$rp->close();

$athlete_j = $report ? json_decode((string)($report['athlete_report_json'] ?? '{}'), true) : [];
$coach_j = $report ? json_decode((string)($report['coach_report_json'] ?? '{}'), true) : [];
$tech_j = $report ? json_decode((string)($report['tech_staff_report_json'] ?? '{}'), true) : [];
if (!is_array($athlete_j)) $athlete_j = [];
if (!is_array($coach_j)) $coach_j = [];
if (!is_array($tech_j)) $tech_j = [];
if ($report) {
    $athlete_j['summary'] = (string)($report['athlete_summary'] ?? ($athlete_j['summary'] ?? ''));
    $athlete_j['visualization_links'] = (string)($report['athlete_visualization_links'] ?? ($athlete_j['visualization_links'] ?? ''));
    $coach_j['technique_interpretation'] = (string)($report['coach_technique_interpretation'] ?? ($coach_j['technique_interpretation'] ?? ''));
    $coach_j['coach_notes'] = (string)($report['coach_notes_text'] ?? ($coach_j['coach_notes'] ?? ''));
    $tech_j['detailed_interpretation'] = (string)($report['tech_detailed_interpretation'] ?? ($tech_j['detailed_interpretation'] ?? ''));
    $tech_j['actionable_training_plan'] = (string)($report['tech_actionable_training_plan'] ?? ($tech_j['actionable_training_plan'] ?? ''));
}

$report_values = [];
$rv = $conn->prepare("
    SELECT rv.category, rv.parameter_group, rv.parameter_name, rv.trial_number, rv.value, rv.final_value, rv.unit, rv.aggregation_method, rv.source_type, rv.file_reference, rv.notes
    FROM biomech_report_values rv
    INNER JOIN (
        SELECT test_catalog_id, COALESCE(trial_number, 0) AS trial_key, MAX(id) AS max_id
        FROM biomech_report_values
        WHERE case_id = ?
        GROUP BY test_catalog_id, COALESCE(trial_number, 0)
    ) latest ON latest.max_id = rv.id
    WHERE rv.case_id = ?
    ORDER BY rv.category, rv.parameter_group, rv.parameter_name, rv.trial_number
");
if ($rv) {
    $rv->bind_param("ii", $case_id, $case_id);
    $rv->execute();
    $res = $rv->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $report_values[] = $row;
    }
    $rv->close();
}

$report_ctx_biomech = 'biomech_case';
report_edit_ensure_tables($conn);
report_edit_ensure_specialist_free_edit_column($conn, 'biomech_cases');
$biomech_free_used = (int) ($case['specialist_free_edit_used'] ?? 0);
$has_edit_grant_biomech = report_edit_has_active_grant($conn, $user_id, $report_ctx_biomech, $case_id);
$can_edit_report = $is_case_owner && ($report !== null) && ($has_edit_grant_biomech || $biomech_free_used === 0);
$pending_edit_request = ($report !== null) && report_edit_has_pending_request($conn, $user_id, $report_ctx_biomech, $case_id);
$show_request_edit_access = $is_case_owner && ($report !== null) && !$can_edit_report && !$pending_edit_request;

$conn->close();

$biomech_public_href = static function (string $path): string {
    $path = trim($path);
    if ($path === '') return '';
    if (preg_match('#^https?://#i', $path)) return $path;
    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, '/');
    $dir = dirname($_SERVER['SCRIPT_NAME'] ?? '/biomech_report_view.php');
    $dir = str_replace('\\', '/', (string)$dir);
    $dir = rtrim($dir, '/');
    if ($dir === '' || $dir === '.') return '/' . $path;
    return $dir . '/' . $path;
};

$back_url = 'biomech_testing.php?registration_id=' . (int)$case['athlete_id'] . ($source !== '' ? '&source=' . urlencode($source) : '');

$biomech_split_visuals = static function (string $raw): array {
    $parts = preg_split('/[\r\n,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($parts) ? array_map('trim', $parts) : [];
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Clinical Report — Case #<?php echo $case_id; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Outfit', sans-serif; }
        .glass-panel {
          background: rgba(255, 255, 255, 0.9);
          backdrop-filter: blur(20px);
          border: 1px solid rgba(255, 255, 255, 0.5);
        }
        .report-section {
          transition: transform 0.3s ease;
        }
        .report-section:hover {
          transform: translateY(-4px);
        }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 via-blue-50/20 to-slate-100 text-slate-800 min-h-screen">
<div class="max-w-5xl mx-auto p-4 md:p-10">
    <header class="flex flex-wrap justify-between items-center gap-6 mb-10">
        <div>
            <h1 class="text-4xl font-black text-[#0a192f] tracking-tight">Clinical Report</h1>
            <p class="text-slate-500 font-medium mt-1 flex items-center gap-2">
                <span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 text-[10px] font-black uppercase">Case #<?php echo (int)$case_id; ?></span>
                <?php echo htmlspecialchars((string)$case['athlete_name']); ?>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <?php if ($show_request_edit_access): ?>
              <button type="button" id="btnRequestEditAccess" class="px-5 py-2.5 rounded-2xl bg-amber-600 hover:bg-amber-500 text-sm font-bold text-white shadow-lg shadow-amber-500/20 transition transform hover:-translate-y-0.5">Request Edit Access</button>
            <?php elseif ($can_edit_report && $report): ?>
              <span class="px-4 py-2 rounded-2xl bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-bold flex items-center gap-2">
                 <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span> Edit Access Active
              </span>
            <?php elseif ($pending_edit_request && $report): ?>
              <span class="px-4 py-2 rounded-2xl bg-amber-50 text-amber-700 border border-amber-100 text-xs font-bold">Edit Request Pending IT review</span>
            <?php endif; ?>
            <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="px-6 py-2.5 rounded-2xl bg-white border border-slate-200 text-slate-600 font-bold shadow-sm hover:shadow-md transition">Back</a>
        </div>
    </header>

    <?php if (!$report): ?>
        <div class="rounded-3xl border border-amber-200 bg-amber-50 p-8 text-center text-amber-800">
           <div class="text-5xl mb-4">⌛</div>
           <p class="font-bold">No finalized report found for this case yet.</p>
        </div>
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
        
        <div class="mb-8 flex items-center gap-3">
            <span class="px-4 py-1.5 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-slate-500">
               Finalized: <?php echo date('M j, Y — g:i A', strtotime((string)$report['created_at'])); ?>
            </span>
            <span class="px-4 py-1.5 rounded-full bg-[#005af5] text-white text-xs font-black shadow-sm shadow-blue-500/20">
               Official Diagnostic
            </span>
        </div>

        <?php if ($can_edit_report): ?>
        <!-- Editable Form Mode -->
        <form method="post" action="save_biomech_report_edit.php" class="space-y-8 animate-in fade-in duration-500">
            <input type="hidden" name="case_id" value="<?php echo (int)$case_id; ?>">
            <div class="glass-panel rounded-3xl overflow-hidden shadow-lg shadow-blue-900/5">
                <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-blue-50/50 to-transparent flex gap-3">
                    <button type="button" class="tab-e px-6 py-2.5 rounded-2xl text-sm font-black active bg-[#005af5] text-white shadow-lg shadow-blue-500/30 transition" data-e="athlete">Athlete & Parent</button>
                    <button type="button" class="tab-e px-6 py-2.5 rounded-2xl text-sm font-black text-slate-500 hover:text-slate-700 transition" data-e="coach">Coach</button>
                    <button type="button" class="tab-e px-6 py-2.5 rounded-2xl text-sm font-black text-slate-500 hover:text-slate-700 transition" data-e="tech">Technical Staff</button>
                </div>
                <div class="p-8">
                    <div id="e_athlete" class="e-panel space-y-6">
                        <div class="space-y-2">
                           <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Athlete Summary</label>
                           <textarea name="athlete_summary" rows="6" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"><?php echo htmlspecialchars($athlete_summary); ?></textarea>
                        </div>
                        <div class="space-y-2">
                           <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Visualizer Links (One per line)</label>
                           <textarea name="athlete_visuals" rows="3" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"><?php echo htmlspecialchars($athlete_visuals); ?></textarea>
                        </div>
                    </div>
                    <div id="e_coach" class="e-panel hidden space-y-6 animate-in fade-in duration-300">
                        <div class="space-y-2">
                           <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Technique Interpretation</label>
                           <textarea name="coach_technique" rows="6" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"><?php echo htmlspecialchars($coach_technique); ?></textarea>
                        </div>
                        <div class="space-y-2">
                           <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Direct Coach Notes</label>
                           <textarea name="coach_notes" rows="3" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"><?php echo htmlspecialchars($coach_notes); ?></textarea>
                        </div>
                    </div>
                    <div id="e_tech" class="e-panel hidden space-y-6 animate-in fade-in duration-300">
                        <div class="space-y-2">
                           <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Detailed Technical Interpretation</label>
                           <textarea name="tech_detailed" rows="6" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"><?php echo htmlspecialchars($tech_detail); ?></textarea>
                        </div>
                        <div class="space-y-2">
                           <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Actionable Interdisciplinary Plan</label>
                           <textarea name="tech_plan" rows="5" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"><?php echo htmlspecialchars($tech_plan); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="px-10 py-4 rounded-3xl bg-emerald-600 text-white font-black text-sm shadow-xl shadow-emerald-500/20 hover:bg-emerald-700 transition transform hover:-translate-y-1">Save Updated Report Findings</button>
            </div>
        </form>
        <script>
        document.querySelectorAll('.tab-e').forEach(btn => {
            btn.addEventListener('click', () => {
                var t = btn.getAttribute('data-e');
                document.querySelectorAll('.e-panel').forEach(p => p.classList.add('hidden'));
                document.getElementById('e_' + t).classList.remove('hidden');
                document.querySelectorAll('.tab-e').forEach(b => {
                    b.classList.remove('bg-[#005af5]', 'text-white', 'shadow-lg', 'shadow-blue-500/30');
                    b.classList.add('text-slate-500');
                });
                btn.classList.add('bg-[#005af5]', 'text-white', 'shadow-lg', 'shadow-blue-500/30');
                btn.classList.remove('text-slate-500');
            });
        });
        </script>
        <?php else: ?>
        <!-- Read Only View Mode -->
        <div class="space-y-10 pb-20 animate-in fade-in slide-in-from-bottom-6 duration-700">
            <?php if (!empty($report_values)): ?>
            <section class="report-section glass-panel rounded-[2rem] p-8 relative overflow-hidden group">
                <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
                    <div>
                        <p class="text-[10px] font-black text-blue-500 uppercase tracking-[0.2em]">Report Parameters</p>
                        <h2 class="text-2xl font-black text-[#0a192f] mt-1">Saved Test Values</h2>
                    </div>
                    <span class="px-4 py-1.5 rounded-full bg-blue-50 text-blue-700 border border-blue-100 text-xs font-black">
                        <?php echo count($report_values); ?> values
                    </span>
                </div>
                <div class="overflow-x-auto rounded-2xl border border-slate-100 bg-white">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 border-b border-slate-100">
                            <tr>
                                <th class="text-left p-3 text-[10px] font-black uppercase tracking-widest text-slate-400">Section</th>
                                <th class="text-left p-3 text-[10px] font-black uppercase tracking-widest text-slate-400">Parameter</th>
                                <th class="text-left p-3 text-[10px] font-black uppercase tracking-widest text-slate-400">Final Value</th>
                                <th class="text-left p-3 text-[10px] font-black uppercase tracking-widest text-slate-400">Trials</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report_values as $rv):
                                $trials = [];
                                $trial_number = (int)($rv['trial_number'] ?? 0);
                                $trial_value = trim((string)($rv['value'] ?? ''));
                                if ($trial_number > 0 && $trial_value !== '') {
                                    $trials[] = 'T' . $trial_number . ': ' . $trial_value;
                                }
                            ?>
                            <tr class="border-b border-slate-100 last:border-b-0">
                                <td class="p-3 align-top">
                                    <p class="font-black text-blue-600"><?php echo htmlspecialchars((string)($rv['category'] ?? '')); ?></p>
                                    <?php if ((string)($rv['parameter_group'] ?? '') !== ''): ?>
                                        <p class="text-xs text-slate-400 mt-0.5"><?php echo htmlspecialchars((string)$rv['parameter_group']); ?></p>
                                    <?php endif; ?>
                                </td>
                                <td class="p-3 align-top font-bold text-slate-700"><?php echo htmlspecialchars((string)($rv['parameter_name'] ?? '')); ?></td>
                                <td class="p-3 align-top font-black text-slate-900">
                                    <?php echo htmlspecialchars((string)($rv['final_value'] ?? '')); ?>
                                    <span class="text-xs text-slate-400"><?php echo htmlspecialchars((string)($rv['unit'] ?? '')); ?></span>
                                </td>
                                <td class="p-3 align-top text-xs text-slate-500"><?php echo htmlspecialchars(implode(', ', $trials)); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <?php endif; ?>

            <!-- Athlete Section -->
            <section class="report-section glass-panel rounded-[2rem] p-10 relative overflow-hidden group">
                <h2 class="text-3xl font-black text-[#0a192f] mb-8 flex items-center gap-4">
                    <span class="w-12 h-12 rounded-2xl bg-blue-600 flex items-center justify-center text-white text-xl">👤</span>
                    Athlete & Parent Insight
                </h2>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-10">
                    <div class="space-y-4">
                        <p class="text-[10px] font-black text-blue-500 uppercase tracking-[0.2em]">Diagnostic Summary</p>
                        <p class="text-slate-700 leading-relaxed text-lg font-medium">
                           <?php echo $athlete_summary !== '' ? nl2br(htmlspecialchars($athlete_summary)) : '<span class="text-slate-300 italic">No summary recorded.</span>'; ?>
                        </p>
                    </div>
                    <div class="space-y-4">
                        <p class="text-[10px] font-black text-blue-500 uppercase tracking-[0.2em]">Visual Reference Suite</p>
                        <?php if (empty($visual_tokens)): ?>
                            <p class="text-slate-300 italic">No visual links attached.</p>
                        <?php else: ?>
                            <div class="space-y-4">
                                <?php foreach ($visual_tokens as $tok):
                                    $href = $biomech_public_href($tok);
                                    $is_img = (bool)preg_match('#\.(png|jpe?g|gif|webp|svg)(\?.*)?$#i', $tok);
                                ?>
                                    <div class="group/item border border-slate-100 rounded-2xl p-4 bg-white hover:border-blue-200 transition">
                                        <div class="flex justify-between items-center mb-2">
                                           <a href="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="text-xs font-bold text-blue-600 hover:text-blue-800 transition truncate pr-4">🔗 <?php echo htmlspecialchars(basename($tok)); ?></a>
                                           <span class="text-[8px] font-black bg-slate-50 px-2 py-1 rounded-full uppercase text-slate-400">View Source</span>
                                        </div>
                                        <?php if ($is_img): ?>
                                            <img src="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full rounded-xl border border-slate-50 object-cover hover:scale-[1.02] transition duration-500" loading="lazy">
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- Abstract BG Decor -->
                <div class="absolute -right-20 -top-20 w-64 h-64 bg-blue-100/30 rounded-full blur-3xl opacity-0 group-hover:opacity-100 transition duration-1000"></div>
            </section>

            <!-- Coach Section -->
            <section class="report-section glass-panel rounded-[2rem] p-10 relative overflow-hidden group">
                <h2 class="text-3xl font-black text-[#0a192f] mb-8 flex items-center gap-4">
                    <span class="w-12 h-12 rounded-2xl bg-emerald-600 flex items-center justify-center text-white text-xl">📋</span>
                    Coaching Directives
                </h2>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-10">
                    <div class="space-y-4">
                        <p class="text-[10px] font-black text-emerald-600 uppercase tracking-[0.2em]">Technique Intepretation</p>
                        <p class="text-slate-700 leading-relaxed font-medium">
                           <?php echo $coach_technique !== '' ? nl2br(htmlspecialchars($coach_technique)) : '<span class="text-slate-300 italic">—</span>'; ?>
                        </p>
                    </div>
                    <div class="space-y-4">
                        <p class="text-[10px] font-black text-emerald-600 uppercase tracking-[0.2em]">Clinical Directives for Training</p>
                        <p class="text-slate-700 leading-relaxed font-medium bg-emerald-50/50 p-6 rounded-3xl border border-emerald-100/50">
                           <?php echo $coach_notes !== '' ? nl2br(htmlspecialchars($coach_notes)) : '<span class="text-slate-300 italic">—</span>'; ?>
                        </p>
                    </div>
                </div>
            </section>

            <!-- Technical Staff Section -->
            <section class="report-section glass-panel rounded-[2rem] p-10 relative overflow-hidden group">
                <h2 class="text-3xl font-black text-[#0a192f] mb-8 flex items-center gap-4">
                    <span class="w-12 h-12 rounded-2xl bg-violet-600 flex items-center justify-center text-white text-xl">🔬</span>
                    Technical Scientific Analysis
                </h2>
                <div class="space-y-10">
                    <div class="space-y-4">
                        <p class="text-[10px] font-black text-violet-600 uppercase tracking-[0.2em]">High-Resolution Data Analysis</p>
                        <p class="text-slate-700 leading-relaxed font-medium text-sm">
                           <?php echo $tech_detail !== '' ? nl2br(htmlspecialchars($tech_detail)) : '<span class="text-slate-300 italic">—</span>'; ?>
                        </p>
                    </div>
                    <div class="p-8 bg-[#0a192f] text-white rounded-[2rem] shadow-2xl shadow-indigo-900/40">
                        <p class="text-[10px] font-black text-violet-400 uppercase tracking-[0.2em] mb-4">Interdisciplinary Training Plan</p>
                        <p class="leading-relaxed font-medium italic">
                           <?php echo $tech_plan !== '' ? nl2br(htmlspecialchars($tech_plan)) : '<span class="text-indigo-300/50 italic">—</span>'; ?>
                        </p>
                    </div>
                </div>
            </section>
        </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Request Modal -->
    <?php if (!empty($show_request_edit_access)): ?>
    <div id="modalRequestEdit" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-md">
        <div class="bg-white rounded-[2.5rem] max-w-lg w-full p-10 shadow-3xl animate-in zoom-in-95 duration-200">
            <h3 class="text-3xl font-black text-[#0a192f] mb-2">Request Edit</h3>
            <p class="text-sm text-slate-500 mb-8 font-medium">Please provide a short justification. IT Department will review your grant request shortly.</p>
            
            <div class="space-y-6">
                <div>
                   <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2 ml-1">Request Subject</label>
                   <input type="text" id="reqSubject" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:ring-4 focus:ring-blue-500/10 transition outline-none" placeholder="Reason for modification">
                </div>
                <div>
                   <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2 ml-1">Detailed Justification</label>
                   <textarea id="reqDescription" rows="4" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm transition outline-none" placeholder="Explain what needs to be changed and why..."></textarea>
                </div>
            </div>

            <p id="reqErr" class="text-sm text-red-500 mt-4 font-bold hidden"></p>
            
            <div class="flex gap-4 mt-10">
                <button type="button" id="reqCancel" class="flex-1 py-4 rounded-2xl border-2 border-slate-100 text-slate-400 font-bold hover:bg-slate-50 transition">Cancel</button>
                <button type="button" id="reqSubmit" class="flex-1 py-4 rounded-2xl bg-[#005af5] text-white font-black shadow-lg shadow-blue-500/20 hover:bg-blue-700 transition transform hover:-translate-y-1">Send Request</button>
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
        function openM() { modal.classList.remove('hidden'); }
        function closeM() { modal.classList.add('hidden'); }
        if (btn) btn.addEventListener('click', openM);
        if (cancel) cancel.addEventListener('click', closeM);
        submit.addEventListener('click', function() {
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
                    err.textContent = d.message; err.classList.remove('hidden');
                }).catch(function() { err.textContent = 'Network error.'; err.classList.remove('hidden'); });
        });
    })();
    </script>
    <?php endif; ?>
</div>
</body>
</html>

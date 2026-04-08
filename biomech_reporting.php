<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) { header("Location: login.html"); exit; }
$user_id = (int)($_SESSION['user_id'] ?? 0);
$case_id = (int)($_GET['case_id'] ?? $_POST['case_id'] ?? 0);
if ($case_id <= 0) { header("Location: specialist_dashboard.php#specialist"); exit; }
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) { die("Database connection failed."); }
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn); biomech_refresh_followup_flags($conn);
$spec = biomech_resolve_specialist($conn, $user_id);
if (!$spec) { $conn->close(); header("Location: specialist_dashboard.php#specialist"); exit; }
$staff_id = (int)$spec['staff_id'];
$dept = strtolower(trim((string)$spec['dept_name']));
if (strpos($dept, 'biomech') === false) { $conn->close(); http_response_code(403); echo "Access denied."; exit; }
$q = $conn->prepare("SELECT bc.*, r.full_name FROM biomech_cases bc INNER JOIN registrations r ON r.id = bc.athlete_id WHERE bc.id=? AND bc.specialist_id=? LIMIT 1");
$q->bind_param("ii", $case_id, $staff_id); $q->execute(); $case = $q->get_result()->fetch_assoc(); $q->close();
if (!$case) { $conn->close(); header("Location: specialist_dashboard.php#specialist"); exit; }
$raw = [];
$rr = $conn->prepare("SELECT tc.category, tc.test_name, sd.trial_1_value, sd.trial_2_value, sd.trial_3_value, sd.file_path, sd.notes FROM biomech_session_data sd INNER JOIN biomech_test_catalog tc ON tc.id=sd.test_catalog_id WHERE sd.case_id=? ORDER BY tc.category, tc.test_name");
$rr->bind_param("i", $case_id); $rr->execute(); $re = $rr->get_result(); while ($re && ($r=$re->fetch_assoc())) $raw[] = $r; $rr->close();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $athlete_payload = [
        'summary' => trim((string)($_POST['athlete_summary'] ?? '')),
        'visualization_links' => trim((string)($_POST['athlete_visuals'] ?? '')),
    ];
    $coach_payload = [
        'technique_interpretation' => trim((string)($_POST['coach_technique'] ?? '')),
        'coach_notes' => trim((string)($_POST['coach_notes'] ?? '')),
    ];
    $tech_payload = [
        'detailed_interpretation' => trim((string)($_POST['tech_detailed'] ?? '')),
        'actionable_training_plan' => trim((string)($_POST['tech_plan'] ?? '')),
    ];
    $aj = json_encode($athlete_payload); $cj = json_encode($coach_payload); $tj = json_encode($tech_payload);
    $ins = $conn->prepare("INSERT INTO biomech_reports (case_id, athlete_report_json, coach_report_json, tech_staff_report_json, created_at) VALUES (?, ?, ?, ?, NOW())");
    $ins->bind_param("isss", $case_id, $aj, $cj, $tj); $ok = $ins->execute(); $ins->close();
    if ($ok) {
        $u = $conn->prepare("UPDATE biomech_cases SET status='Completed' WHERE id=?");
        $u->bind_param("i", $case_id); $u->execute(); $u->close();
        
        $upd_reg = $conn->prepare("UPDATE registrations SET appointment_date = NULL, appointment_time = NULL WHERE id = ? AND allotted_staff_id = ?");
        $ath_id = (int)($case['athlete_id'] ?? 0);
        $upd_reg->bind_param("ii", $ath_id, $staff_id); $upd_reg->execute(); $upd_reg->close();
        
        biomech_refresh_followup_flags($conn);
        $conn->close();
        header("Location: specialist_dashboard.php#specialist");
        exit;
    }
    $msg = 'Could not finalize report.';
}
$conn->close();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Biomech Reporting</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-gradient-to-br from-[#0b1220] via-[#0f172a] to-[#111827] text-slate-100 min-h-screen"><div class="max-w-6xl mx-auto p-4 md:p-6">
<div class="flex justify-between items-center mb-4"><h1 class="text-2xl font-black">Biomechanics Multi-Version Reporting</h1><a href="biomech_analysis.php?case_id=<?php echo (int)$case_id; ?>" class="px-4 py-2 rounded-xl border border-slate-600 bg-slate-800/60">Back</a></div>
<?php if ($msg !== ''): ?><div class="mb-3 text-sm bg-red-900/30 border border-red-600 rounded-xl px-3 py-2"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
<div class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4 mb-4"><h2 class="font-black mb-2">Raw Data Snapshot</h2><div class="max-h-52 overflow-y-auto space-y-2"><?php foreach ($raw as $r): ?><div class="text-xs text-slate-300 border border-slate-700 rounded-lg p-2"><?php echo htmlspecialchars(($r['category']??'').' - '.($r['test_name']??'')); ?> | <?php echo htmlspecialchars((string)($r['trial_1_value'] ?? '')); ?>, <?php echo htmlspecialchars((string)($r['trial_2_value'] ?? '')); ?>, <?php echo htmlspecialchars((string)($r['trial_3_value'] ?? '')); ?></div><?php endforeach; ?></div></div>
<form method="post" class="space-y-4"><input type="hidden" name="case_id" value="<?php echo (int)$case_id; ?>">
<div class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4">
<div class="flex gap-2 mb-3 text-xs">
  <button type="button" class="tab-btn px-3 py-1 rounded-lg bg-blue-600" data-tab="athlete">Athlete & Parent</button>
  <button type="button" class="tab-btn px-3 py-1 rounded-lg border border-slate-600" data-tab="coach">Coach</button>
  <button type="button" class="tab-btn px-3 py-1 rounded-lg border border-slate-600" data-tab="tech">Technical Staff</button>
</div>
<div id="tab_athlete" class="tab-panel"><textarea name="athlete_summary" rows="5" placeholder="Athlete-friendly summary" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm mb-2"></textarea><textarea name="athlete_visuals" rows="3" placeholder="Data visualization/chart links" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"></textarea></div>
<div id="tab_coach" class="tab-panel hidden"><textarea name="coach_technique" rows="5" placeholder="Technique-Specific Interpretation" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm mb-2"></textarea><textarea name="coach_notes" rows="3" placeholder="Coach-facing notes" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"></textarea></div>
<div id="tab_tech" class="tab-panel hidden"><textarea name="tech_detailed" rows="5" placeholder="Detailed Interpretation" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm mb-2"></textarea><textarea name="tech_plan" rows="4" placeholder="Actionable Training Plan" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"></textarea></div>
</div>
<div class="flex justify-end"><button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-sm font-bold">Approve & Finalize Reports</button></div>
</form>
</div>
<script>
document.querySelectorAll('.tab-btn').forEach(btn=>btn.addEventListener('click',()=>{const t=btn.dataset.tab;document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));document.getElementById('tab_'+t).classList.remove('hidden');document.querySelectorAll('.tab-btn').forEach(b=>b.className='tab-btn px-3 py-1 rounded-lg border border-slate-600');btn.className='tab-btn px-3 py-1 rounded-lg bg-blue-600';}));
</script>
</body></html>


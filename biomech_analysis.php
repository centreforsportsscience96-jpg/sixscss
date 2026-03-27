<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') { header("Location: login.html"); exit; }
$user_id = (int)($_SESSION['user_id'] ?? 0);
$case_id = (int)($_GET['case_id'] ?? $_POST['case_id'] ?? 0);
if ($case_id <= 0) { header("Location: specialist_dashboard.php#specialist"); exit; }
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) { die("Database connection failed."); }
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);
$spec = biomech_resolve_specialist($conn, $user_id);
if (!$spec) { $conn->close(); header("Location: specialist_dashboard.php#specialist"); exit; }
$staff_id = (int)$spec['staff_id'];
$dept = strtolower(trim((string)$spec['dept_name']));
if (strpos($dept, 'biomech') === false) { $conn->close(); http_response_code(403); echo "Access denied."; exit; }
$c = $conn->prepare("SELECT bc.*, r.full_name FROM biomech_cases bc INNER JOIN registrations r ON r.id = bc.athlete_id WHERE bc.id=? AND bc.specialist_id=? LIMIT 1");
$c->bind_param("ii", $case_id, $staff_id); $c->execute(); $case = $c->get_result()->fetch_assoc(); $c->close();
if (!$case) { $conn->close(); header("Location: specialist_dashboard.php#specialist"); exit; }
$analysis_json = []; $interpret_json = []; $msg = '';
$g = $conn->prepare("SELECT analysis_json, interpretation_json FROM biomech_case_analysis WHERE case_id=? LIMIT 1");
$g->bind_param("i", $case_id); $g->execute(); $ar = $g->get_result()->fetch_assoc(); $g->close();
if ($ar) { $analysis_json = json_decode((string)$ar['analysis_json'], true) ?: []; $interpret_json = json_decode((string)$ar['interpretation_json'], true) ?: []; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $analysis_json = [
        'normalized_data' => trim((string)($_POST['normalized_data'] ?? '')),
        'central_tendencies' => trim((string)($_POST['central_tendencies'] ?? '')),
        'z_scores' => trim((string)($_POST['z_scores'] ?? '')),
        'correlation_analysis' => trim((string)($_POST['correlation_analysis'] ?? '')),
    ];
    $interpret_json = [
        'benchmark_comparisons' => trim((string)($_POST['benchmark_comparisons'] ?? '')),
        'individual_team_metrics' => trim((string)($_POST['individual_team_metrics'] ?? '')),
        'final_recommendations' => trim((string)($_POST['final_recommendations'] ?? '')),
    ];
    $aj = json_encode($analysis_json); $ij = json_encode($interpret_json);
    $up = $conn->prepare("INSERT INTO biomech_case_analysis (case_id, analysis_json, interpretation_json) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE analysis_json=VALUES(analysis_json), interpretation_json=VALUES(interpretation_json)");
    $up->bind_param("iss", $case_id, $aj, $ij); $up->execute(); $up->close();
    if (isset($_POST['proceed_reporting'])) {
        $u = $conn->prepare("UPDATE biomech_cases SET status='Reporting' WHERE id=?");
        $u->bind_param("i", $case_id); $u->execute(); $u->close();
        $conn->close(); header("Location: biomech_reporting.php?case_id=" . $case_id); exit;
    }
    $msg = 'Analysis saved.';
}
$conn->close();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Biomech Analysis</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-gradient-to-br from-[#0b1220] via-[#0f172a] to-[#111827] text-slate-100 min-h-screen"><div class="max-w-5xl mx-auto p-4 md:p-6">
<div class="flex justify-between items-center mb-4"><h1 class="text-2xl font-black">Biomechanics Analysis & Interpretation</h1><a href="biomech_testing.php?registration_id=<?php echo (int)$case['athlete_id']; ?>" class="px-4 py-2 rounded-xl border border-slate-600 bg-slate-800/60">Back to Testing</a></div>
<?php if ($msg !== ''): ?><div class="mb-3 text-sm bg-emerald-900/30 border border-emerald-600 rounded-xl px-3 py-2"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
<form method="post" class="space-y-4"><input type="hidden" name="case_id" value="<?php echo (int)$case_id; ?>">
<section class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4"><h2 class="font-black mb-3">Analysis Section</h2><div class="grid grid-cols-1 md:grid-cols-2 gap-3">
<textarea name="normalized_data" rows="4" placeholder="Normalized Data" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"><?php echo htmlspecialchars((string)($analysis_json['normalized_data'] ?? '')); ?></textarea>
<textarea name="central_tendencies" rows="4" placeholder="Central Tendencies" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"><?php echo htmlspecialchars((string)($analysis_json['central_tendencies'] ?? '')); ?></textarea>
<textarea name="z_scores" rows="4" placeholder="Z-Scores" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"><?php echo htmlspecialchars((string)($analysis_json['z_scores'] ?? '')); ?></textarea>
<textarea name="correlation_analysis" rows="4" placeholder="Correlation / Bivariate Analysis" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"><?php echo htmlspecialchars((string)($analysis_json['correlation_analysis'] ?? '')); ?></textarea></div></section>
<section class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4"><h2 class="font-black mb-3">Interpretation Section</h2><div class="space-y-3">
<textarea name="benchmark_comparisons" rows="3" placeholder="Benchmark Comparisons" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"><?php echo htmlspecialchars((string)($interpret_json['benchmark_comparisons'] ?? '')); ?></textarea>
<textarea name="individual_team_metrics" rows="3" placeholder="Individual / Team Metrics" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"><?php echo htmlspecialchars((string)($interpret_json['individual_team_metrics'] ?? '')); ?></textarea>
<textarea name="final_recommendations" rows="4" placeholder="Final Recommendations" class="w-full rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"><?php echo htmlspecialchars((string)($interpret_json['final_recommendations'] ?? '')); ?></textarea>
</div></section>
<div class="flex justify-end gap-2"><button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 font-bold text-sm">Save Analysis</button><button type="submit" name="proceed_reporting" value="1" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 font-bold text-sm">Proceed to Report Generation</button></div>
</form></div></body></html>


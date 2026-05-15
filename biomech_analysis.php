<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$case_id = (int)($_GET['case_id'] ?? $_POST['case_id'] ?? 0);
if ($case_id <= 0) {
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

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

$c = $conn->prepare("SELECT bc.*, r.full_name FROM biomech_cases bc INNER JOIN registrations r ON r.id = bc.athlete_id WHERE bc.id=? AND bc.specialist_id=? LIMIT 1");
$c->bind_param("ii", $case_id, $staff_id);
$c->execute();
$case = $c->get_result()->fetch_assoc();
$c->close();

if (!$case) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$analysis_json = []; $interpret_json = []; $msg = '';
$fpi6_bridge = null;

function biomech_fpi6_category($value): string
{
    if ($value >= 0 && $value <= 5) {
        return 'Neutral';
    }
    if ($value >= 6 && $value <= 9) {
        return 'Slightly Pronated';
    }
    if ($value >= 10 && $value <= 12) {
        return 'Increased Pronation';
    }
    if ($value >= -4 && $value <= -1) {
        return 'Slight Supination';
    }
    if ($value >= -12 && $value <= -5) {
        return 'Increased Supination';
    }
    return 'Outside FPI-6 range';
}

$fpi = $conn->prepare("
    SELECT bsd.final_value
    FROM biomech_session_data bsd
    INNER JOIN biomech_test_catalog btc ON btc.id = bsd.test_catalog_id
    WHERE bsd.case_id = ? AND btc.test_name = 'Foot Posture Index (FPI-6)'
    ORDER BY bsd.id DESC LIMIT 1
");
if ($fpi) {
    $fpi->bind_param("i", $case_id);
    $fpi->execute();
    $fpi_row = $fpi->get_result()->fetch_assoc();
    $fpi->close();
    if ($fpi_row && is_numeric($fpi_row['final_value'])) {
        $fpi_score = (float)$fpi_row['final_value'];
        $fpi6_bridge = [
            'score' => rtrim(rtrim(number_format($fpi_score, 3, '.', ''), '0'), '.'),
            'category' => biomech_fpi6_category($fpi_score),
        ];
    }
}
$g = $conn->prepare("
    SELECT analysis_type, field_key, field_value, analysis_json, interpretation_json
    FROM biomech_case_analysis
    WHERE case_id=?
    ORDER BY id ASC
");
$g->bind_param("i", $case_id);
$g->execute();
$gr = $g->get_result();
$g->close();

while ($gr && ($ar = $gr->fetch_assoc())) {
    if (!empty($ar['field_key'])) {
        if ((string)$ar['analysis_type'] === 'interpretation') {
            $interpret_json[(string)$ar['field_key']] = (string)($ar['field_value'] ?? '');
        } else {
            $analysis_json[(string)$ar['field_key']] = (string)($ar['field_value'] ?? '');
        }
    } elseif (!empty($ar['analysis_json']) || !empty($ar['interpretation_json'])) {
        $analysis_json = array_merge($analysis_json, json_decode((string)$ar['analysis_json'], true) ?: []);
        $interpret_json = array_merge($interpret_json, json_decode((string)$ar['interpretation_json'], true) ?: []);
    }
}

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
    $up = $conn->prepare("INSERT INTO biomech_case_analysis (case_id, analysis_type, field_key, field_label, field_value, created_by, recorded_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())");
    if ($up) {
        foreach ($analysis_json as $key => $value) {
            $type = 'analysis';
            $label = ucwords(str_replace('_', ' ', (string)$key));
            $value = (string)$value;
            $up->bind_param("issssi", $case_id, $type, $key, $label, $value, $user_id);
            $up->execute();
        }
        foreach ($interpret_json as $key => $value) {
            $type = 'interpretation';
            $label = ucwords(str_replace('_', ' ', (string)$key));
            $value = (string)$value;
            $up->bind_param("issssi", $case_id, $type, $key, $label, $value, $user_id);
            $up->execute();
        }
        $up->close();
    }
    
    if (isset($_POST['proceed_reporting'])) {
        $u = $conn->prepare("UPDATE biomech_cases SET status='Reporting' WHERE id=?");
        $u->bind_param("i", $case_id);
        $u->execute();
        $u->close();
        $conn->close();
        header("Location: biomech_reporting.php?case_id=" . $case_id);
        exit;
    }
    $msg = 'Analysis saved successfully.';
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Biomechanics - Analysis Phase</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Outfit', sans-serif; }
    .glass-panel {
      background: rgba(255, 255, 255, 0.9);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      border: 1px solid rgba(255, 255, 255, 0.5);
    }
    textarea:focus {
      background-color: white !important;
      border-color: #005af5 !important;
      box-shadow: 0 0 0 4px rgba(0, 90, 245, 0.1) !important;
    }
  </style>
</head>
<body class="bg-gradient-to-br from-slate-50 via-blue-50/20 to-slate-100 text-slate-800 min-h-screen">
<div class="max-w-6xl mx-auto p-4 md:p-8">
  <header class="flex justify-between items-center mb-8">
    <div>
      <h1 class="text-3xl font-black text-[#0a192f] tracking-tight">Case Analysis</h1>
      <p class="text-slate-500 font-medium mt-1 flex items-center gap-2">
        <span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 text-[10px] font-black uppercase">Analysis Phase</span>
        Patient: <?php echo htmlspecialchars($case['full_name']); ?>
      </p>
    </div>
    <a href="biomech_testing.php?registration_id=<?php echo (int)$case['athlete_id']; ?>" class="flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-md transition text-slate-600 font-semibold group">
      <span class="group-hover:-translate-x-1 transition-transform">←</span> Back to Testing
    </a>
  </header>

  <?php if ($msg !== ''): ?>
    <div class="mb-6 p-4 glass-panel border-emerald-200 rounded-2xl text-emerald-800 flex items-center gap-3 animate-in fade-in slide-in-from-top-4 duration-300">
      <span class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600">✓</span>
      <span class="font-bold"><?php echo htmlspecialchars($msg); ?></span>
    </div>
  <?php endif; ?>

  <form method="post" class="space-y-8">
    <input type="hidden" name="case_id" value="<?php echo (int)$case_id; ?>">

    <?php if ($fpi6_bridge): ?>
      <section class="glass-panel rounded-3xl overflow-hidden shadow-sm">
        <div class="p-6 flex flex-wrap items-center justify-between gap-4">
          <div>
            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">FPI-6 Clinical Classification</p>
            <h2 class="text-xl font-black text-[#0a192f] mt-1">
              <?php echo htmlspecialchars($fpi6_bridge['category']); ?>
            </h2>
          </div>
          <div class="px-5 py-3 rounded-2xl bg-white border border-slate-200 text-right">
            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">Total Score</p>
            <p class="text-2xl font-black text-[#005af5]"><?php echo htmlspecialchars($fpi6_bridge['score']); ?></p>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <!-- Analysis Section -->
    <section class="glass-panel rounded-3xl overflow-hidden shadow-sm">
      <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-blue-50/50 to-transparent">
        <h2 class="text-xl font-bold text-[#0a192f] flex items-center gap-2">
          🔍 Analysis Section
        </h2>
        <p class="text-sm text-slate-500 mt-1">Normative comparisons and data trends</p>
      </div>
      <div class="p-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
          <div class="space-y-2">
            <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Normalized Data</label>
            <textarea name="normalized_data" rows="5" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none" placeholder="Provide normalized data points..."><?php echo htmlspecialchars((string)($analysis_json['normalized_data'] ?? '')); ?></textarea>
          </div>
          <div class="space-y-2">
            <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Central Tendencies</label>
            <textarea name="central_tendencies" rows="5" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none" placeholder="Mean, median, and variations..."><?php echo htmlspecialchars((string)($analysis_json['central_tendencies'] ?? '')); ?></textarea>
          </div>
          <div class="space-y-2">
            <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Z-Scores</label>
            <textarea name="z_scores" rows="5" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none" placeholder="Standard deviations from benchmark..."><?php echo htmlspecialchars((string)($analysis_json['z_scores'] ?? '')); ?></textarea>
          </div>
          <div class="space-y-2">
            <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Correlation Analysis</label>
            <textarea name="correlation_analysis" rows="5" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none" placeholder="Inter-variable relationships..."><?php echo htmlspecialchars((string)($analysis_json['correlation_analysis'] ?? '')); ?></textarea>
          </div>
        </div>
      </div>
    </section>

    <!-- Interpretation Section -->
    <section class="glass-panel rounded-3xl overflow-hidden shadow-sm">
      <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-violet-50/50 to-transparent">
        <h2 class="text-xl font-bold text-[#0a192f] flex items-center gap-2">
          💡 Interpretation Section
        </h2>
        <p class="text-sm text-slate-500 mt-1">Clinical findings and athlete-specific insights</p>
      </div>
      <div class="p-6 space-y-6">
        <div class="space-y-2">
          <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Benchmark Comparisons</label>
          <textarea name="benchmark_comparisons" rows="3" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none" placeholder="How does the athlete compare to elite standards?"><?php echo htmlspecialchars((string)($interpret_json['benchmark_comparisons'] ?? '')); ?></textarea>
        </div>
        <div class="space-y-2">
          <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Individual / Team Metrics</label>
          <textarea name="individual_team_metrics" rows="3" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none" placeholder="Specific metrics relevant to the sport or team profile..."><?php echo htmlspecialchars((string)($interpret_json['individual_team_metrics'] ?? '')); ?></textarea>
        </div>
        <div class="space-y-2">
          <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Final Recommendations</label>
          <textarea name="final_recommendations" rows="5" class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none font-medium" placeholder="Clinical advice and intervention strategies..."><?php echo htmlspecialchars((string)($interpret_json['final_recommendations'] ?? '')); ?></textarea>
        </div>
      </div>
    </section>

    <div class="flex justify-end gap-4 pb-12">
      <button type="submit" class="px-8 py-3 rounded-2xl bg-white border-2 border-blue-600 text-blue-600 font-black text-sm hover:bg-blue-50 transition">
        Save Analysis
      </button>
      <button type="submit" name="proceed_reporting" value="1" class="px-8 py-3 rounded-2xl bg-[#005af5] text-white font-black text-sm shadow-lg shadow-blue-500/30 hover:bg-blue-700 transition transform hover:-translate-y-0.5">
        Generate Clinical Report →
      </button>
    </div>
  </form>
</div>
</body>
</html>

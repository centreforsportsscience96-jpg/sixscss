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
biomech_refresh_followup_flags($conn);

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

$q = $conn->prepare("SELECT bc.*, r.full_name FROM biomech_cases bc INNER JOIN registrations r ON r.id = bc.athlete_id WHERE bc.id=? AND bc.specialist_id=? LIMIT 1");
$q->bind_param("ii", $case_id, $staff_id);
$q->execute();
$case = $q->get_result()->fetch_assoc();
$q->close();

if (!$case) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$raw = [];
$rr = $conn->prepare("
    SELECT rv.category, rv.parameter_name AS test_name, rv.trial_number, rv.value, rv.final_value, rv.unit, rv.file_reference AS file_path, rv.notes
    FROM biomech_report_values rv
    INNER JOIN (
        SELECT test_catalog_id, COALESCE(trial_number, 0) AS trial_key, MAX(id) AS max_id
        FROM biomech_report_values
        WHERE case_id = ?
        GROUP BY test_catalog_id, COALESCE(trial_number, 0)
    ) latest ON latest.max_id = rv.id
    WHERE rv.case_id=?
    ORDER BY rv.category, rv.parameter_group, rv.parameter_name, rv.trial_number
");
$rr->bind_param("ii", $case_id, $case_id);
$rr->execute();
$re = $rr->get_result();
while ($re && ($r = $re->fetch_assoc())) {
    $raw[] = $r;
}
$rr->close();
if (empty($raw)) {
    $rr = $conn->prepare("
        SELECT tc.category, tc.test_name, sd.trial_number, sd.value, sd.final_value, sd.unit, COALESCE(sd.source_file_reference, sd.file_path) AS file_path, sd.notes
        FROM biomech_session_data sd
        INNER JOIN biomech_test_catalog tc ON tc.id=sd.test_catalog_id
        INNER JOIN (
            SELECT test_catalog_id, COALESCE(trial_number, 0) AS trial_key, MAX(id) AS max_id
            FROM biomech_session_data
            WHERE case_id = ?
            GROUP BY test_catalog_id, COALESCE(trial_number, 0)
        ) latest ON latest.max_id = sd.id
        WHERE sd.case_id=?
        ORDER BY tc.category, tc.test_name, sd.trial_number
    ");
    $rr->bind_param("ii", $case_id, $case_id);
    $rr->execute();
    $re = $rr->get_result();
    while ($re && ($r = $re->fetch_assoc())) {
        $raw[] = $r;
    }
    $rr->close();
}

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
    $athlete_summary_db = $athlete_payload['summary'];
    $athlete_visuals_db = $athlete_payload['visualization_links'];
    $coach_technique_db = $coach_payload['technique_interpretation'];
    $coach_notes_db = $coach_payload['coach_notes'];
    $tech_detail_db = $tech_payload['detailed_interpretation'];
    $tech_plan_db = $tech_payload['actionable_training_plan'];
    $ins = $conn->prepare("INSERT INTO biomech_reports (case_id, athlete_summary, athlete_visualization_links, coach_technique_interpretation, coach_notes_text, tech_detailed_interpretation, tech_actionable_training_plan, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
    $ins->bind_param("issssss", $case_id, $athlete_summary_db, $athlete_visuals_db, $coach_technique_db, $coach_notes_db, $tech_detail_db, $tech_plan_db);
    $ok = $ins->execute();
    $report_id = $ok ? (int)$conn->insert_id : 0;
    $ins->close();
    
    if ($ok) {
        biomech_attach_report_values_to_report($conn, $case_id, $report_id);

        $u = $conn->prepare("UPDATE biomech_cases SET status='Completed' WHERE id=?");
        $u->bind_param("i", $case_id);
        $u->execute();
        $u->close();
        
        $upd_reg = $conn->prepare("UPDATE registrations SET appointment_date = NULL, appointment_time = NULL WHERE id = ? AND allotted_staff_id = ?");
        $ath_id = (int)($case['athlete_id'] ?? 0);
        $upd_reg->bind_param("ii", $ath_id, $staff_id);
        $upd_reg->execute();
        $upd_reg->close();

        // Also update session_allocations status to completed
        $tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
        if ($tbl_sa && $tbl_sa->num_rows > 0) {
            $upd_sa = $conn->prepare("UPDATE session_allocations SET status = 'completed', updated_at = NOW() WHERE registration_id = ? AND staff_id = ? AND status != 'cancelled' ORDER BY scheduled_date DESC, scheduled_time DESC LIMIT 1");
            if ($upd_sa) {
                $upd_sa->bind_param("ii", $ath_id, $staff_id);
                $upd_sa->execute();
                $upd_sa->close();
            }
        }
        
        biomech_refresh_followup_flags($conn);
        $conn->close();
        header("Location: specialist_dashboard.php#specialist");
        exit;
    }
    $msg = 'Could not finalize report.';
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Biomechanics - Final Reporting</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Outfit', sans-serif; }
    .glass-panel {
      background: rgba(255, 255, 255, 0.9);
      backdrop-filter: blur(20px);
      border: 1px solid rgba(255, 255, 255, 0.5);
    }
    .tab-btn.active {
      background-color: #005af5;
      color: white;
      border-color: #005af5;
      box-shadow: 0 4px 12px rgba(0, 90, 245, 0.2);
    }
    textarea:focus {
      background-color: white !important;
      border-color: #005af5 !important;
      box-shadow: 0 0 0 4px rgba(0, 90, 245, 0.1) !important;
    }
  </style>
</head>
<body class="bg-gradient-to-br from-slate-50 via-indigo-50/20 to-slate-100 text-slate-800 min-h-screen">
<div class="max-w-6xl mx-auto p-4 md:p-8">
  <header class="flex justify-between items-center mb-8">
    <div>
      <h1 class="text-3xl font-black text-[#0a192f] tracking-tight text-transparent bg-clip-text bg-gradient-to-r from-[#0a192f] to-blue-600">Report Generation</h1>
      <p class="text-slate-500 font-medium mt-1 flex items-center gap-2">
        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-black uppercase">Final Reporting Phase</span>
        Patient: <?php echo htmlspecialchars($case['full_name']); ?>
      </p>
    </div>
    <a href="biomech_analysis.php?case_id=<?php echo (int)$case_id; ?>" class="flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-md transition text-slate-600 font-semibold group">
      <span class="group-hover:-translate-x-1 transition-transform">←</span> Back to Analysis
    </a>
  </header>

  <?php if ($msg !== ''): ?>
    <div class="mb-6 p-4 glass-panel border-red-200 rounded-2xl text-red-800 flex items-center gap-3">
      <span class="w-8 h-8 rounded-full bg-red-100 flex items-center justify-center text-red-600">!</span>
      <span class="font-bold"><?php echo htmlspecialchars($msg); ?></span>
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
    <!-- Left: Data Snapshot -->
    <aside class="lg:col-span-4 space-y-6">
      <section class="glass-panel rounded-3xl overflow-hidden shadow-sm">
        <div class="p-5 border-b border-slate-100 bg-slate-50/50">
          <h2 class="font-black text-lg text-[#0a192f]">Raw Data Snapshot</h2>
          <p class="text-xs text-slate-500 mt-0.5">Reference trial values while reporting</p>
        </div>
        <div class="p-4 max-h-[60vh] overflow-y-auto space-y-3">
          <?php foreach ($raw as $r): ?>
            <div class="p-3 bg-white border border-slate-100 rounded-2xl shadow-sm hover:border-blue-200 transition">
              <div class="flex justify-between items-start mb-1">
                <p class="text-[10px] font-black uppercase text-blue-500"><?php echo htmlspecialchars($r['category']??'Uncategorized'); ?></p>
                <div class="flex gap-1">
                   <span class="w-1.5 h-1.5 rounded-full bg-slate-200"></span>
                </div>
              </div>
              <p class="text-xs font-bold text-[#0a192f] mb-2"><?php echo htmlspecialchars($r['test_name']??'Test Name'); ?></p>
              <?php
                $trial_no = (int)($r['trial_number'] ?? 0);
                $trial_value = (string)($r['value'] ?? '');
                $display_t1 = $trial_no === 1 ? $trial_value : (string)($r['trial_1_value'] ?? '—');
                $display_t2 = $trial_no === 2 ? $trial_value : (string)($r['trial_2_value'] ?? '—');
                $display_t3 = $trial_no === 3 ? $trial_value : (string)($r['trial_3_value'] ?? '—');
              ?>
              <div class="grid grid-cols-3 gap-1 mb-2">
                <div class="bg-slate-50 rounded-lg p-1.5 text-center">
                  <span class="block text-[8px] text-slate-400 uppercase font-bold">T1</span>
                  <span class="text-[10px] font-black transition-all"><?php echo htmlspecialchars($display_t1); ?></span>
                </div>
                <div class="bg-slate-50 rounded-lg p-1.5 text-center">
                  <span class="block text-[8px] text-slate-400 uppercase font-bold">T2</span>
                  <span class="text-[10px] font-black transition-all"><?php echo htmlspecialchars($display_t2); ?></span>
                </div>
                <div class="bg-slate-50 rounded-lg p-1.5 text-center">
                  <span class="block text-[8px] text-slate-400 uppercase font-bold">T3</span>
                  <span class="text-[10px] font-black transition-all"><?php echo htmlspecialchars($display_t3); ?></span>
                </div>
              </div>
              <?php if ((string)($r['final_value'] ?? '') !== ''): ?>
                <p class="mb-2 text-[10px] font-black text-slate-600">
                  Final: <?php echo htmlspecialchars((string)$r['final_value']); ?> <?php echo htmlspecialchars((string)($r['unit'] ?? '')); ?>
                </p>
              <?php endif; ?>
              <?php if (!empty($r['notes'])): ?>
                <p class="text-[9px] text-slate-400 italic bg-blue-50/30 p-2 rounded-lg leading-relaxed">"<?php echo htmlspecialchars($r['notes']); ?>"</p>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    </aside>

    <!-- Right: Reporting Form -->
    <main class="lg:col-span-8">
      <form method="post" class="space-y-6">
        <input type="hidden" name="case_id" value="<?php echo (int)$case_id; ?>">
        
        <section class="glass-panel rounded-3xl overflow-hidden shadow-lg shadow-indigo-900/5">
          <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-blue-50/50 to-transparent">
            <h2 class="text-xl font-bold text-[#0a192f]">Clinical Narrative</h2>
            <p class="text-sm text-slate-500 mt-1">Multi-perspective reporting for different stakeholders</p>
          </div>
          
          <div class="p-6">
            <div class="flex flex-wrap gap-3 mb-8 p-1 bg-slate-100 rounded-2xl w-fit">
              <button type="button" class="tab-btn px-6 py-2.5 rounded-xl text-sm font-bold active transition shadow-sm" data-tab="athlete">Athlete & Parent</button>
              <button type="button" class="tab-btn px-6 py-2.5 rounded-xl text-sm font-bold text-slate-500 hover:text-slate-700 transition" data-tab="coach">Head Coach</button>
              <button type="button" class="tab-btn px-6 py-2.5 rounded-xl text-sm font-bold text-slate-500 hover:text-slate-700 transition" data-tab="tech">Technical Staff</button>
            </div>

            <!-- Athlete Tab Content -->
            <div id="tab_athlete" class="tab-panel space-y-6 animate-in fade-in duration-300">
               <div class="space-y-2">
                 <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Athlete-Friendly Summary</label>
                 <textarea name="athlete_summary" rows="6" placeholder="Explain the results in simple terms for the athlete and parents..." class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"></textarea>
               </div>
               <div class="space-y-2">
                 <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Data Visualization / External Links</label>
                 <textarea name="athlete_visuals" rows="3" placeholder="Paste links to charts, videos or interactive visualizations..." class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"></textarea>
               </div>
            </div>

            <!-- Coach Tab Content -->
            <div id="tab_coach" class="tab-panel hidden space-y-6 animate-in fade-in duration-300">
               <div class="space-y-2">
                 <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Technique-Specific Interpretation</label>
                 <textarea name="coach_technique" rows="6" placeholder="How these findings affect sport-specific technique and performance..." class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"></textarea>
               </div>
               <div class="space-y-2">
                 <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Strategic Coach Notes</label>
                 <textarea name="coach_notes" rows="3" placeholder="Direct recommendations for the coach's training regimen..." class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"></textarea>
               </div>
            </div>

            <!-- Tech Tab Content -->
            <div id="tab_tech" class="tab-panel hidden space-y-6 animate-in fade-in duration-300">
               <div class="space-y-2">
                 <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Detailed Scientific Interpretation</label>
                 <textarea name="tech_detailed" rows="6" placeholder="Highly technical data analysis for medical and scientific staff..." class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"></textarea>
               </div>
               <div class="space-y-2">
                 <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Actionable Interdisciplinary Plan</label>
                 <textarea name="tech_plan" rows="4" placeholder="Specific training modifications and loading parameters..." class="w-full rounded-2xl border-slate-200 bg-slate-50/50 p-4 text-sm transition outline-none"></textarea>
               </div>
            </div>
          </div>
        </section>

        <div class="flex justify-end pt-6">
           <button type="submit" class="px-10 py-4 rounded-3xl bg-emerald-600 text-white font-black text-sm shadow-xl shadow-emerald-500/30 hover:bg-emerald-700 transition transform hover:-translate-y-1 active:translate-y-0 flex items-center gap-3">
             <span>✓</span> Approve & Finalize Clinical Report
           </button>
        </div>
      </form>
    </main>
  </div>
</div>

<script>
document.querySelectorAll('.tab-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const t = btn.dataset.tab;
    // Hide all panels
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.add('hidden'));
    // Show active panel
    document.getElementById('tab_' + t).classList.remove('hidden');
    // Remove active style from all buttons
    document.querySelectorAll('.tab-btn').forEach(b => {
      b.classList.remove('active', 'bg-[#005af5]', 'text-white', 'shadow-sm');
      b.classList.add('text-slate-500');
    });
    // Add active style to clicked button
    btn.classList.add('active', 'bg-[#005af5]', 'text-white', 'shadow-sm');
    btn.classList.remove('text-slate-500');
  });
});
</script>
</body>
</html>

<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? $_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);
biomech_seed_catalog($conn);
biomech_refresh_followup_flags($conn);

$spec = biomech_resolve_specialist($conn, $user_id);
if (!$spec) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}
$staff_id = (int)$spec['staff_id'];
$spec_name = (string)$spec['full_name'];
$dept = strtolower(trim((string)$spec['dept_name']));
if (strpos($dept, 'biomech') === false) {
    $conn->close();
    http_response_code(403);
    echo "Access denied: This module is only for Biomechanics specialists.";
    exit;
}

$ath = null;
$sa = $conn->prepare("SELECT id, full_name, sport_type, visit_purpose FROM registrations WHERE id = ? AND allotted_staff_id = ? AND COALESCE(appointment_status,'') IN ('Allotted','Extended') LIMIT 1");
$sa->bind_param("ii", $registration_id, $staff_id);
$sa->execute();
$ath = $sa->get_result()->fetch_assoc();
$sa->close();
if (!$ath) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$case = null;
$cs = $conn->prepare("SELECT * FROM biomech_cases WHERE athlete_id = ? AND specialist_id = ? AND status != 'Completed' ORDER BY created_at DESC LIMIT 1");
$cs->bind_param("ii", $registration_id, $staff_id);
$cs->execute();
$case = $cs->get_result()->fetch_assoc();
$cs->close();
if (!$case) {
    $tracking = 3;
    $ins = $conn->prepare("INSERT INTO biomech_cases (athlete_id, specialist_id, tracking_interval_months, status) VALUES (?, ?, ?, 'Testing')");
    $ins->bind_param("iii", $registration_id, $staff_id, $tracking);
    $ins->execute();
    $case_id = (int)$conn->insert_id;
    $ins->close();
    $case = ['id' => $case_id, 'status' => 'Testing', 'tracking_interval_months' => $tracking];
}
$case_id = (int)$case['id'];
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_testing_data'])) {
    $selected = isset($_POST['selected_tests']) && is_array($_POST['selected_tests']) ? array_map('intval', $_POST['selected_tests']) : [];
    foreach ($selected as $tid) {
        if ($tid <= 0) {
            continue;
        }
        $t1 = trim((string)($_POST['trial_1'][$tid] ?? ''));
        $t2 = trim((string)($_POST['trial_2'][$tid] ?? ''));
        $t3 = trim((string)($_POST['trial_3'][$tid] ?? ''));
        $fp = trim((string)($_POST['file_path'][$tid] ?? ''));
        $nt = trim((string)($_POST['notes'][$tid] ?? ''));
        $up = $conn->prepare("INSERT INTO biomech_session_data (case_id, test_catalog_id, trial_1_value, trial_2_value, trial_3_value, file_path, notes) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE trial_1_value=VALUES(trial_1_value), trial_2_value=VALUES(trial_2_value), trial_3_value=VALUES(trial_3_value), file_path=VALUES(file_path), notes=VALUES(notes)");
        $up->bind_param("iisssss", $case_id, $tid, $t1, $t2, $t3, $fp, $nt);
        $up->execute();
        $up->close();
    }
    $msg = 'Testing data saved.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['move_to_analysis'])) {
    $u = $conn->prepare("UPDATE biomech_cases SET status='Analysis' WHERE id=?");
    $u->bind_param("i", $case_id);
    $u->execute();
    $u->close();
    $conn->close();
    header("Location: biomech_analysis.php?case_id=" . $case_id);
    exit;
}

$catalog = [];
$cr = $conn->query("SELECT id, category, test_name, data_type FROM biomech_test_catalog ORDER BY category, test_name");
while ($cr && ($r = $cr->fetch_assoc())) {
    $catalog[] = $r;
}
$saved = [];
$sv = $conn->prepare("SELECT * FROM biomech_session_data WHERE case_id = ?");
$sv->bind_param("i", $case_id);
$sv->execute();
$rs = $sv->get_result();
while ($rs && ($r = $rs->fetch_assoc())) {
    $saved[(int)$r['test_catalog_id']] = $r;
}
$sv->close();

$history_cases = [];
$hq = $conn->prepare(
    "SELECT bc.id, bc.status, bc.created_at, bc.updated_at, "
    . "(SELECT COUNT(*) FROM biomech_reports br WHERE br.case_id = bc.id) AS report_count "
    . "FROM biomech_cases bc WHERE bc.athlete_id = ? AND bc.specialist_id = ? "
    . "ORDER BY bc.created_at DESC LIMIT 50"
);
$hq->bind_param("ii", $registration_id, $staff_id);
$hq->execute();
$hr = $hq->get_result();
while ($hr && ($row = $hr->fetch_assoc())) {
    $history_cases[] = $row;
}
$hq->close();

$conn->close();

// Root-correct URL for report viewer (avoids ambiguous relative resolution vs uploads)
$biomech_script_dir = dirname($_SERVER['SCRIPT_NAME'] ?? '/biomech_testing.php');
$biomech_script_dir = str_replace('\\', '/', (string)$biomech_script_dir);
$biomech_script_dir = rtrim($biomech_script_dir, '/');
$biomech_view_prefix = ($biomech_script_dir === '' || $biomech_script_dir === '.') ? '' : $biomech_script_dir;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Biomech Testing</title><script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#0b1220] via-[#0f172a] to-[#111827] text-slate-100 min-h-screen">
<div class="max-w-7xl mx-auto p-4 md:p-6">
  <div class="flex justify-between items-center mb-4"><h1 class="text-2xl font-black">Biomechanics Testing & Data Collection</h1><a href="specialist_dashboard.php#specialist" class="px-4 py-2 rounded-xl border border-slate-600 bg-slate-800/60">Back</a></div>
  <?php if ($msg !== ''): ?><div class="mb-3 text-sm bg-emerald-900/30 border border-emerald-600 rounded-xl px-3 py-2"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
    <section class="lg:col-span-3 rounded-2xl border border-slate-700 bg-slate-900/70 overflow-hidden flex flex-col max-h-[calc(100vh-8rem)]">
      <div class="p-4 border-b border-slate-700 shrink-0">
        <h2 class="font-black text-lg">Reports History</h2>
        <p class="text-xs text-slate-400 mt-1">Past biomechanics cases for this athlete.</p>
      </div>
      <div class="p-4 overflow-y-auto flex-1 space-y-3">
        <?php if (empty($history_cases)): ?>
          <div class="text-sm text-slate-400 bg-slate-800/50 border border-slate-600 rounded-xl p-3">No prior cases yet.</div>
        <?php else: ?>
          <?php foreach ($history_cases as $hc):
              $hid = (int)$hc['id'];
              $st = (string)$hc['status'];
              $is_current = ($hid === $case_id);
              $rc = (int)($hc['report_count'] ?? 0);
              $dt = htmlspecialchars((string)$hc['created_at']);
              if ($st === 'Completed') {
                  $status_class = 'bg-emerald-900/50 text-emerald-200 border-emerald-700/50';
              } elseif ($st === 'Testing') {
                  $status_class = 'bg-amber-900/40 text-amber-200 border-amber-700/50';
              } else {
                  $status_class = 'bg-slate-800 text-slate-200 border-slate-600';
              }
          ?>
            <article class="rounded-xl border border-slate-600 bg-slate-800/60 p-3 text-sm">
              <div class="flex items-start justify-between gap-2">
                <span class="text-xs font-bold text-slate-300">Case #<?php echo $hid; ?></span>
                <?php if ($is_current): ?>
                  <span class="text-[10px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-md bg-blue-600/80 text-white">Current</span>
                <?php else: ?>
                  <span class="text-[10px] uppercase tracking-wide px-2 py-0.5 rounded-md border <?php echo $status_class; ?>"><?php echo htmlspecialchars($st); ?></span>
                <?php endif; ?>
              </div>
              <p class="text-xs text-slate-500 mt-1"><?php echo $dt; ?></p>
              <div class="mt-2 flex flex-wrap gap-2">
                <?php if ($st === 'Completed' && $rc > 0):
                    $view_report_href = $biomech_view_prefix . '/biomech_report_view.php?case_id=' . $hid;
                ?>
                  <a href="<?php echo htmlspecialchars($view_report_href, ENT_QUOTES, 'UTF-8'); ?>" class="relative z-10 text-xs font-semibold px-2 py-1 rounded-lg bg-violet-600 hover:bg-violet-500 text-white">View report</a>
                <?php elseif ($st === 'Completed'): ?>
                  <span class="text-xs text-slate-500">No finalized report</span>
                <?php elseif (in_array($st, ['Analysis', 'Interpretation'], true) && !$is_current): ?>
                  <a href="biomech_analysis.php?case_id=<?php echo $hid; ?>" class="text-xs font-semibold px-2 py-1 rounded-lg border border-slate-500 hover:bg-slate-700">Open analysis</a>
                <?php elseif ($st === 'Reporting' && !$is_current): ?>
                  <a href="biomech_reporting.php?case_id=<?php echo $hid; ?>" class="text-xs font-semibold px-2 py-1 rounded-lg border border-slate-500 hover:bg-slate-700">Open reporting</a>
                <?php elseif ($st === 'Testing' && !$is_current): ?>
                  <span class="text-xs text-slate-500">Superseded — use current session</span>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>
    <section class="lg:col-span-3 rounded-2xl border border-slate-700 bg-slate-900/70 p-4">
      <h2 class="font-black mb-2">Test Selector</h2>
      <select id="categorySelect" class="w-full mb-3 rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm"><option value="">Select category</option></select>
      <div id="testsWrap" class="space-y-2 max-h-[65vh] overflow-y-auto"></div>
    </section>
    <section class="lg:col-span-6 rounded-2xl border border-slate-700 bg-slate-900/70 p-4">
      <h2 class="font-black mb-2">Data Entry Matrix</h2>
      <form id="testingForm" method="post" class="space-y-3">
        <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
        <div id="matrixRows" class="space-y-3"></div>
        <div class="flex flex-wrap gap-2 justify-end pt-2 border-t border-slate-700">
          <a href="biomech_export_raw_data.php?case_id=<?php echo (int)$case_id; ?>" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-sm font-bold">Export Raw Data to Excel</a>
          <button type="submit" name="save_testing_data" value="1" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-sm font-bold">Save Testing Data</button>
          <button type="submit" name="move_to_analysis" value="1" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-sm font-bold">Move to Analysis Phase</button>
        </div>
      </form>
    </section>
  </div>
</div>
<script>
const catalog = <?php echo json_encode($catalog, JSON_UNESCAPED_UNICODE); ?>;
const saved = <?php echo json_encode($saved, JSON_UNESCAPED_UNICODE); ?>;
const caseId = <?php echo (int)$case_id; ?>;
function escAttr(v) {
  if (v == null) return '';
  return String(v).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');
}
function escHtml(v) {
  if (v == null) return '';
  return String(v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
const catSel = document.getElementById('categorySelect');
const testsWrap = document.getElementById('testsWrap');
const matrixRows = document.getElementById('matrixRows');
const byCat = {};
catalog.forEach(t=>{ if(!byCat[t.category]) byCat[t.category]=[]; byCat[t.category].push(t); });
Object.keys(byCat).forEach(c=>{ const o=document.createElement('option'); o.value=c; o.textContent=c; catSel.appendChild(o); });
function buildSelector(cat){
  testsWrap.innerHTML='';
  (byCat[cat]||[]).forEach(t=>{
    const id='testchk_'+t.id;
    const d=document.createElement('label');
    d.className='flex items-center gap-2 text-sm bg-slate-800/70 rounded-lg px-2 py-2 border border-slate-700 cursor-pointer';
    d.innerHTML=`<input type="checkbox" id="${id}" data-test='${JSON.stringify(t)}' class="rounded border-slate-500"> <span>${escHtml(t.test_name)}</span><span class="ml-auto text-xs text-slate-400">${escHtml(t.data_type)}</span>`;
    testsWrap.appendChild(d);
    d.querySelector('input').addEventListener('change', e=>toggleRow(t, e.target.checked));
  });
}
function rowHtml(t){
  const s = saved[t.id] || {};
  const fp = s.file_path || '';
  const fpLabel = fp || 'No file';
  return `<div id="row_${t.id}" class="rounded-xl border border-slate-700 bg-slate-800/60 p-3">
    <input type="hidden" name="selected_tests[]" value="${t.id}">
    <div class="flex items-center justify-between"><p class="font-bold text-sm">${escHtml(t.test_name)}</p><span class="text-xs text-slate-400">${escHtml(t.category)} | ${escHtml(t.data_type)}</span></div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-2 mt-2">
      <input name="trial_1[${t.id}]" value="${escAttr(s.trial_1_value||'')}" placeholder="Trial 1" class="rounded-lg border border-slate-600 bg-slate-900 px-2 py-2 text-sm">
      <input name="trial_2[${t.id}]" value="${escAttr(s.trial_2_value||'')}" placeholder="Trial 2" class="rounded-lg border border-slate-600 bg-slate-900 px-2 py-2 text-sm">
      <input name="trial_3[${t.id}]" value="${escAttr(s.trial_3_value||'')}" placeholder="Trial 3" class="rounded-lg border border-slate-600 bg-slate-900 px-2 py-2 text-sm">
    </div>
    <div class="mt-2 flex items-center gap-2">
      <input type="hidden" name="file_path[${t.id}]" id="fp_${t.id}" value="${escAttr(fp)}">
      <input type="file" id="file_${t.id}" class="hidden" accept=".pdf,.xls,.xlsx,.png,.jpg,.jpeg,.webp">
      <button type="button" class="px-3 py-1.5 rounded-lg border border-slate-600 text-xs" onclick="document.getElementById('file_${t.id}').click()">Upload File</button>
      <span id="file_label_${t.id}" class="text-xs text-slate-400 break-all">${escHtml(fpLabel)}</span>
    </div>
    <textarea name="notes[${t.id}]" rows="2" placeholder="Notes" class="mt-2 w-full rounded-lg border border-slate-600 bg-slate-900 px-2 py-2 text-sm">${escHtml(s.notes||'')}</textarea>
  </div>`;
}
function toggleRow(t, on){ const id='row_'+t.id; const ex=document.getElementById(id); if(on && !ex){ matrixRows.insertAdjacentHTML('beforeend', rowHtml(t)); bindUpload(t.id);} if(!on && ex){ ex.remove(); } }
function bindUpload(testId){
  const input = document.getElementById('file_'+testId); if(!input) return;
  input.addEventListener('change', ()=>{
    if(!input.files || !input.files[0]) return;
    const fd = new FormData(); fd.append('case_id', String(caseId)); fd.append('test_catalog_id', String(testId)); fd.append('upload_file', input.files[0]);
    fetch('biomech_upload.php',{method:'POST', body:fd}).then(r=>r.json()).then(d=>{
      if(!d.ok){ alert(d.message||'Upload failed'); return; }
      document.getElementById('fp_'+testId).value = d.file_path || '';
      document.getElementById('file_label_'+testId).textContent = d.file_path || 'Uploaded';
    }).catch(()=>alert('Upload failed'));
  }, {once:true});
}
catSel.addEventListener('change', ()=>buildSelector(catSel.value));
</script>
</body></html>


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
$sa = $conn->prepare("SELECT id, full_name, email, sport_type, visit_purpose FROM registrations WHERE id = ? AND allotted_staff_id = ? AND COALESCE(appointment_status,'') IN ('Allotted','Extended') LIMIT 1");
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
$err = '';
$generated_running_assessment_url = '';

if (!function_exists('biomech_build_running_assessment_url')) {
    function biomech_build_running_assessment_url(string $token): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $pathPrefix = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/biomech_testing.php'))), '/.');
        $relativePath = ($pathPrefix !== '' ? $pathPrefix : '') . '/ruuning_assessment.php';
        $query = '?token=' . urlencode($token);

        if ($host !== '') {
            return $scheme . '://' . $host . $relativePath . $query;
        }

        return $relativePath . $query;
    }
}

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

  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_running_assessment'])) {
    $to_email = trim((string)($_POST['running_assessment_email'] ?? ($ath['email'] ?? '')));
    if ($to_email === '' || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
      $err = 'Please enter a valid email address to send the running assessment form.';
    } else {
      try {
        if (function_exists('random_bytes')) {
            $token = bin2hex(random_bytes(24));
        } else {
            $token = bin2hex(hash('sha256', uniqid((string)$registration_id, true) . microtime(true), true));
        }
      } catch (\Throwable $e) {
        $token = bin2hex(hash('sha256', uniqid((string)$registration_id, true) . microtime(true), true));
      }
      $assessmentUrl = biomech_build_running_assessment_url($token);
      $generated_running_assessment_url = $assessmentUrl;
      $insReq = $conn->prepare("INSERT INTO biomech_runner_assessments (case_id, registration_id, specialist_id, recipient_email, token) VALUES (?, ?, ?, ?, ?)");
      if ($insReq) {
        try {
          $insReq->bind_param('iiiss', $case_id, $registration_id, $staff_id, $to_email, $token);
          $savedReq = $insReq->execute();
          if (!$savedReq) {
            $err = 'Database error: ' . $insReq->error;
          }
          $insReq->close();
        } catch (\Throwable $e) {
          $savedReq = false;
          $err = 'System error: ' . $e->getMessage();
        }

        if ($savedReq) {
          $athleteName = (string)($ath['full_name'] ?? 'Athlete');
          $safeName = htmlspecialchars($athleteName, ENT_QUOTES, 'UTF-8');
          $safeSpec = htmlspecialchars($spec_name, ENT_QUOTES, 'UTF-8');
          $safeLink = htmlspecialchars($assessmentUrl, ENT_QUOTES, 'UTF-8');
          $subject = 'Running Assessment Form - ILitMySport';
          $body = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#1f2937;line-height:1.5">'
            . '<p>Hello ' . $safeName . ',</p>'
            . '<p>Your biomechanics specialist has requested you to complete your running assessment form.</p>'
            . '<p><a href="' . $safeLink . '" style="display:inline-block;background:#005af5;color:#fff;text-decoration:none;padding:10px 16px;border-radius:8px;font-weight:700">Open Running Assessment Form</a></p>'
            . '<p>If the button does not work, use this link:<br><a href="' . $safeLink . '">' . $safeLink . '</a></p>'
            . '<p>Specialist: ' . $safeSpec . '</p>'
            . '<p style="font-size:12px;color:#64748b">This is an automated message from ILitMySport.</p>'
            . '</div>';

          $mailSent = false;
          $mailHelperPath = __DIR__ . '/includes/send_ilitmysport_mail.php';
          try {
            if (function_exists('send_ilitmysport_mail')) {
              $mailSent = send_ilitmysport_mail($to_email, $subject, $body, 'reports', []);
            } elseif (is_file($mailHelperPath)) {
              require_once $mailHelperPath;
              if (function_exists('send_ilitmysport_mail')) {
                $mailSent = send_ilitmysport_mail($to_email, $subject, $body, 'reports', []);
              }
            }
          } catch (\Throwable $e) {
            $mailSent = false;
          }

          if ($mailSent) {
            $msg = 'Running assessment form link sent to ' . $to_email . '.';
          } else {
            $msg = 'Running assessment form link created for ' . $to_email . '.';
            if ($err === '') {
              $err = 'Email could not be confirmed from the app, but the personal form link is ready below and can be opened or copied.';
            }
          }
        } else {
          if ($err === '') {
            $err = 'Could not save running assessment request.';
          }
        }
      } else {
        $err = 'Could not prepare running assessment request.';
      }
    }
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

$latest_running_assessment = null;
$latest_running_assessment_url = '';
$ra = $conn->prepare("SELECT id, recipient_email, token, status, sent_at, submitted_at FROM biomech_runner_assessments WHERE case_id = ? AND specialist_id = ? ORDER BY id DESC LIMIT 1");
if ($ra) {
  $ra->bind_param('ii', $case_id, $staff_id);
  $ra->execute();
  $latest_running_assessment = $ra->get_result()->fetch_assoc() ?: null;
  $ra->close();
}
if (!empty($latest_running_assessment['token'])) {
  $latest_running_assessment_url = biomech_build_running_assessment_url((string)$latest_running_assessment['token']);
}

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
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Biomechanics Clinical Workspace</title>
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
    .glass-badge {
      background: rgba(255, 255, 255, 0.2);
      backdrop-filter: blur(10px);
      border: 1px solid rgba(255, 255, 255, 0.3);
    }
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-track { background: #f1f5f9; }
    ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
  </style>
</head>
<body class="bg-gradient-to-br from-slate-50 via-blue-50/30 to-slate-100 text-slate-800 min-h-screen">
<div class="max-w-7xl mx-auto p-4 md:p-8">
  <!-- Header Section -->
  <header class="flex justify-between items-center mb-8">
    <div>
      <h1 class="text-3xl font-black text-[#0a192f] tracking-tight">Biomechanics Workspace</h1>
      <p class="text-slate-500 font-medium mt-1 flex items-center gap-2">
        <span class="w-2 h-2 rounded-full bg-blue-500 animate-pulse"></span>
        Testing & Data Collection — Session #<?php echo $case_id; ?>
      </p>
    </div>
    <a href="specialist_dashboard.php#specialist" class="flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-md transition text-slate-600 font-semibold group">
      <span class="group-hover:-translate-x-1 transition-transform">←</span> Back to Dashboard
    </a>
  </header>

  <?php if ($msg !== ''): ?>
    <div class="mb-6 p-4 glass-panel border-emerald-200 rounded-2xl text-emerald-800 flex items-center gap-3 animate-in fade-in slide-in-from-top-4 duration-300">
      <span class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600">✓</span>
      <span class="font-bold"><?php echo htmlspecialchars($msg); ?></span>
    </div>
  <?php endif; ?>

  <?php if ($err !== ''): ?>
    <div class="mb-6 p-4 glass-panel border-rose-200 rounded-2xl text-rose-700 flex items-center gap-3">
      <span class="w-8 h-8 rounded-full bg-rose-100 flex items-center justify-center text-rose-600">!</span>
      <span class="font-bold"><?php echo htmlspecialchars($err); ?></span>
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Reports History Column -->
    <aside class="lg:col-span-3 space-y-6">
      <section class="glass-panel rounded-2xl flex flex-col h-[75vh]">
        <div class="p-5 border-b border-slate-100">
          <h2 class="font-black text-xl text-[#0a192f]">Case History</h2>
          <p class="text-sm text-slate-500 mt-1">Previous assessments for <?php echo htmlspecialchars($ath['full_name'] ?? 'Athlete'); ?></p>
        </div>
        <div class="p-4 overflow-y-auto flex-1 space-y-4">
          <?php if (empty($history_cases)): ?>
            <div class="p-6 text-center">
              <div class="text-4xl mb-3">📁</div>
              <p class="text-sm text-slate-400">No prior cases found.</p>
            </div>
          <?php else: ?>
            <?php foreach ($history_cases as $hc):
                $hid = (int)$hc['id'];
                $st = (string)$hc['status'];
                $is_current = ($hid === $case_id);
                $rc = (int)($hc['report_count'] ?? 0);
                $dt = date('M j, Y', strtotime((string)$hc['created_at']));
                
                $status_color = 'bg-slate-100 text-slate-600';
                if ($st === 'Completed') $status_color = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                elseif ($st === 'Testing') $status_color = 'bg-blue-50 text-blue-700 border-blue-100';
            ?>
              <div class="p-4 rounded-2xl border <?php echo $is_current ? 'border-blue-500 bg-blue-50/30' : 'border-slate-100 bg-white'; ?> transition duration-200">
                <div class="flex items-center justify-between mb-2">
                  <span class="text-[10px] font-black uppercase text-slate-400">#<?php echo $hid; ?></span>
                  <?php if ($is_current): ?>
                    <span class="px-2 py-0.5 rounded-full bg-blue-600 text-[10px] font-bold text-white uppercase tracking-wider">Active</span>
                  <?php else: ?>
                    <span class="px-2 py-0.5 rounded-full <?php echo $status_color; ?> border text-[10px] font-bold uppercase tracking-wider"><?php echo $st; ?></span>
                  <?php endif; ?>
                </div>
                <p class="text-xs font-bold text-[#0a192f] mb-1"><?php echo $dt; ?></p>
                
                <div class="mt-3">
                  <?php if ($st === 'Completed' && $rc > 0):
                      $view_report_href = $biomech_view_prefix . '/biomech_report_view.php?case_id=' . $hid;
                  ?>
                    <a href="<?php echo htmlspecialchars($view_report_href, ENT_QUOTES, 'UTF-8'); ?>" class="w-full inline-block text-center py-2 rounded-xl bg-[#005af5] text-white text-xs font-bold shadow-sm shadow-blue-200 hover:bg-blue-700 transition">View Report</a>
                  <?php elseif ($st === 'Analysis' || $st === 'Interpretation'): ?>
                    <a href="biomech_analysis.php?case_id=<?php echo $hid; ?>" class="w-full inline-block text-center py-2 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition">Open Analysis</a>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    </aside>

    <!-- Main Content Area -->
    <main class="lg:col-span-9 space-y-6">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <section class="glass-panel rounded-3xl overflow-hidden md:col-span-2">
          <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-indigo-50/60 to-transparent flex items-center justify-between gap-4">
            <div>
              <h2 class="text-xl font-bold text-[#0a192f]">Running Assessment Form</h2>
              <p class="text-sm text-slate-500 mt-1">Send to athlete email and track submission status.</p>
            </div>
            <?php if (!empty($latest_running_assessment) && (string)$latest_running_assessment['status'] === 'Submitted'): ?>
              <a href="ruuning_assessment.php?request_id=<?php echo (int)$latest_running_assessment['id']; ?>" class="px-5 py-2.5 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold shadow-sm">View Form</a>
            <?php endif; ?>
          </div>
          <div class="p-6 grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
            <?php if (!empty($latest_running_assessment) && (string)$latest_running_assessment['status'] === 'Submitted'): ?>
              <div class="md:col-span-2 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 flex items-center justify-between gap-3">
                <div>
                  <p class="text-sm font-bold text-emerald-800">Assessment submitted by athlete</p>
                  <p class="text-xs text-emerald-700 mt-1">Use View Form to review submitted responses.</p>
                </div>
                <a href="ruuning_assessment.php?request_id=<?php echo (int)$latest_running_assessment['id']; ?>" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black">View Form</a>
              </div>
            <?php else: ?>
              <form method="post" class="md:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
                <div class="sm:col-span-2">
                  <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Send assessment to email</label>
                  <input type="email" name="running_assessment_email" value="<?php echo htmlspecialchars((string)($ath['email'] ?? ($latest_running_assessment['recipient_email'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded-2xl border-slate-200 bg-white px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition outline-none" placeholder="athlete@email.com" required>
                </div>
                <button type="submit" name="send_running_assessment" value="1" class="px-5 py-3 rounded-2xl bg-[#005af5] hover:bg-blue-700 text-white text-sm font-black shadow-sm">Send Form</button>
              </form>
            <?php endif; ?>
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600">
              <p><span class="font-bold text-slate-700">Status:</span> <?php echo htmlspecialchars((string)($latest_running_assessment['status'] ?? 'Not sent')); ?></p>
              <p class="mt-1"><span class="font-bold text-slate-700">Sent:</span> <?php echo !empty($latest_running_assessment['sent_at']) ? htmlspecialchars((string)$latest_running_assessment['sent_at']) : '—'; ?></p>
              <p class="mt-1"><span class="font-bold text-slate-700">Submitted:</span> <?php echo !empty($latest_running_assessment['submitted_at']) ? htmlspecialchars((string)$latest_running_assessment['submitted_at']) : '—'; ?></p>
            </div>
            <?php if ($latest_running_assessment_url !== ''): ?>
              <div class="md:col-span-3 rounded-2xl border border-blue-200 bg-blue-50/80 p-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                  <div>
                    <p class="text-sm font-bold text-blue-900">Personal running assessment link</p>
                    <p class="text-xs text-blue-700 mt-1">This link opens the athlete form directly and can be shared if email delivery fails.</p>
                  </div>
                  <div class="flex gap-2">
                    <a href="<?php echo htmlspecialchars($latest_running_assessment_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-black text-center">Open Link</a>
                    <button type="button" class="px-4 py-2 rounded-xl border border-blue-200 bg-white text-blue-700 text-xs font-black" data-copy-running-link="<?php echo htmlspecialchars($latest_running_assessment_url, ENT_QUOTES, 'UTF-8'); ?>">Copy Link</button>
                  </div>
                </div>
                <p class="mt-3 break-all rounded-xl bg-white/80 px-3 py-2 text-[11px] text-slate-700"><?php echo htmlspecialchars($latest_running_assessment_url, ENT_QUOTES, 'UTF-8'); ?></p>
              </div>
            <?php endif; ?>
          </div>
        </section>

        <!-- Test Selection Panel -->
        <section class="glass-panel rounded-3xl overflow-hidden">
          <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-blue-50/50 to-transparent">
            <h2 class="text-xl font-bold text-[#0a192f] flex items-center gap-2">
              🧪 Test Selector
            </h2>
            <p class="text-sm text-slate-500 mt-1">Choose standardized tests from the catalog</p>
          </div>
          <div class="p-6 space-y-4">
            <div class="relative">
              <select id="categorySelect" class="w-full rounded-2xl border-slate-200 bg-white/50 px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition outline-none appearance-none">
                <option value="">— Select Category —</option>
              </select>
              <div class="absolute right-4 top-1/2 -translate-y-1/2 pointer-events-none text-slate-400">▼</div>
            </div>
            <div id="testsWrap" class="space-y-2 max-h-[50vh] overflow-y-auto pr-2">
              <div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl">
                <p class="text-sm text-slate-400">Select a category above to load tests</p>
              </div>
            </div>
          </div>
        </section>

        <!-- Data Entry Stats/Quick Info -->
        <section class="glass-panel rounded-3xl p-6 bg-[#005af5] text-white overflow-hidden relative group">
          <div class="relative z-10 h-full flex flex-col justify-between">
            <div>
              <h2 class="text-2xl font-black mb-1">Session Data</h2>
              <p class="text-blue-100 text-sm opacity-80">Capture high-fidelity trial results</p>
            </div>
            <div class="mt-8 flex items-end justify-between">
              <div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-200 mb-1">Active Trials</p>
                <div class="flex items-baseline gap-2">
                  <span id="activeTestsCounter" class="text-5xl font-black italic">0</span>
                  <span class="text-blue-200 font-medium italic">Tests</span>
                </div>
              </div>
              <div class="w-16 h-16 rounded-full bg-white/20 flex items-center justify-center text-3xl">📊</div>
            </div>
          </div>
          <!-- Decorative element -->
          <div class="absolute -right-10 -bottom-10 w-48 h-48 bg-white/10 rounded-full blur-3xl group-hover:scale-110 transition duration-700"></div>
        </section>
      </div>

      <!-- Data Entry Matrix Panel -->
      <section class="glass-panel rounded-3xl overflow-hidden shadow-lg shadow-blue-900/5">
        <div class="p-6 border-b border-slate-100 flex justify-between items-center">
          <h2 class="text-xl font-bold text-[#0a192f]">Data Entry Matrix</h2>
          <div class="flex gap-2">
             <span class="px-3 py-1 bg-emerald-50 text-emerald-700 text-[10px] font-bold rounded-full border border-emerald-100">Auto-save Ready</span>
          </div>
        </div>
        <form id="testingForm" method="post" class="p-6">
          <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
          <div id="matrixRows" class="space-y-6">
            <div class="p-12 text-center bg-slate-50 rounded-3xl border-2 border-dashed border-slate-200">
               <div class="text-5xl mb-4 opacity-30">⚡</div>
               <p class="text-slate-500 font-medium">Select tests from the sidebar to populate the matrix</p>
            </div>
          </div>
          <div class="mt-10 flex flex-wrap gap-4 justify-between items-center pt-8 border-t border-slate-100">
            <a href="biomech_export_raw_data.php?case_id=<?php echo (int)$case_id; ?>" class="flex items-center gap-2 px-6 py-3 rounded-2xl bg-white border border-slate-200 text-slate-700 text-sm font-bold shadow-sm hover:shadow-md transition">
              📥 Export to Excel
            </a>
            <div class="flex gap-4">
              <button type="submit" name="save_testing_data" value="1" class="px-8 py-3 rounded-2xl bg-white border-2 border-blue-600 text-blue-600 text-sm font-black hover:bg-blue-50 transition">
                Save Progress
              </button>
              <button type="submit" name="move_to_analysis" value="1" class="px-8 py-3 rounded-2xl bg-[#005af5] text-white text-sm font-black shadow-lg shadow-blue-500/30 hover:bg-blue-700 transition transform hover:-translate-y-0.5 active:translate-y-0">
                Finish Testing →
              </button>
            </div>
          </div>
        </form>
      </section>
    </main>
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
const activeTestsCounter = document.getElementById('activeTestsCounter');

const byCat = {};
catalog.forEach(t=>{ if(!byCat[t.category]) byCat[t.category]=[]; byCat[t.category].push(t); });
Object.keys(byCat).forEach(c=>{ const o=document.createElement('option'); o.value=c; o.textContent=c; catSel.appendChild(o); });

function buildSelector(cat){
  testsWrap.innerHTML='';
  if(!cat) {
    testsWrap.innerHTML = '<div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl"><p class="text-sm text-slate-400">Select a category above</p></div>';
    return;
  }
  (byCat[cat]||[]).forEach(t=>{
    const id='testchk_'+t.id;
    const isSaved = saved[t.id] ? true : false;
    const d=document.createElement('label');
    d.className='flex items-center gap-3 text-sm bg-white rounded-2xl px-4 py-3 border border-slate-100 cursor-pointer hover:border-blue-300 hover:shadow-sm transition';
    d.innerHTML=`<input type="checkbox" id="${id}" ${isSaved?'checked':''} data-test='${JSON.stringify(t)}' class="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20 transition"> 
                 <div class="flex-1"><p class="font-bold text-[#0a192f]">${escHtml(t.test_name)}</p><p class="text-[10px] text-slate-400 font-medium uppercase tracking-wider">${escHtml(t.data_type)}</p></div>`;
    testsWrap.appendChild(d);
    d.querySelector('input').addEventListener('change', e=>toggleRow(t, e.target.checked));
    if(isSaved) toggleRow(t, true);
  });
}

function rowHtml(t){
  const s = saved[t.id] || {};
  const fp = s.file_path || '';
  const fpLabel = fp.split('/').pop() || 'Click to select file';
  return `<div id="row_${t.id}" class="group rounded-3xl border border-slate-100 bg-white p-6 hover:border-blue-100 hover:shadow-xl hover:shadow-blue-900/5 transition duration-300">
    <input type="hidden" name="selected_tests[]" value="${t.id}">
    <div class="flex items-center justify-between mb-4 pb-4 border-b border-slate-50">
       <div>
         <h3 class="font-black text-lg text-[#0a192f]">${escHtml(t.test_name)}</h3>
         <p class="text-[10px] text-blue-500 font-black uppercase tracking-widest">${escHtml(t.category)}</p>
       </div>
       <div class="w-10 h-10 rounded-full bg-blue-50 flex items-center justify-center text-blue-600 group-hover:rotate-12 transition">📐</div>
    </div>
    
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial 1</label>
        <input name="trial_1[${t.id}]" value="${escAttr(s.trial_1_value||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial 2</label>
        <input name="trial_2[${t.id}]" value="${escAttr(s.trial_2_value||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial 3</label>
        <input name="trial_3[${t.id}]" value="${escAttr(s.trial_3_value||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
    </div>
    
    <div class="mt-6 flex flex-wrap lg:flex-nowrap items-start gap-4">
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Supplementary File</label>
        <div class="flex items-center gap-2 p-1 bg-slate-50 border border-slate-200 rounded-2xl">
          <input type="hidden" name="file_path[${t.id}]" id="fp_${t.id}" value="${escAttr(fp)}">
          <input type="file" id="file_${t.id}" class="hidden" accept=".pdf,.xls,.xlsx,.png,.jpg,.jpeg,.webp">
          <button type="button" class="whitespace-nowrap px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold shadow-sm hover:shadow-md transition" onclick="document.getElementById('file_${t.id}').click()">Upload Files</button>
          <span id="file_label_${t.id}" class="text-[10px] text-slate-500 truncate px-2">${escHtml(fpLabel)}</span>
        </div>
      </div>
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Clinical Observations</label>
        <textarea name="notes[${t.id}]" rows="1" placeholder="Add specific notes for this test..." class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-medium focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none resize-none">${escHtml(s.notes||'')}</textarea>
      </div>
    </div>
  </div>`;
}

let activeRowsCount = 0;
function updateCounter(){
    activeTestsCounter.textContent = activeRowsCount;
}

function toggleRow(t, on){ 
    const id='row_'+t.id; 
    const ex=document.getElementById(id); 
    if(on && !ex){ 
        if(activeRowsCount === 0) matrixRows.innerHTML = '';
        matrixRows.insertAdjacentHTML('beforeend', rowHtml(t)); 
        bindUpload(t.id);
        activeRowsCount++;
    } if(!on && ex){ 
        ex.remove(); 
        activeRowsCount--;
        if(activeRowsCount === 0) {
            matrixRows.innerHTML = '<div class="p-12 text-center bg-slate-50 rounded-3xl border-2 border-dashed border-slate-200"><div class="text-5xl mb-4 opacity-30">⚡</div><p class="text-slate-500 font-medium">Select tests from the sidebar to populate the matrix</p></div>';
        }
    } 
    updateCounter();
}

function bindUpload(testId){
  const input = document.getElementById('file_'+testId); if(!input) return;
  input.addEventListener('change', ()=>{
    if(!input.files || !input.files[0]) return;
    const btn = input.nextElementSibling;
    const originalText = btn.textContent;
    btn.textContent = 'Uploading...';
    btn.disabled = true;

    const fd = new FormData(); fd.append('case_id', String(caseId)); fd.append('test_catalog_id', String(testId)); fd.append('upload_file', input.files[0]);
    fetch('biomech_upload.php',{method:'POST', body:fd}).then(r=>r.json()).then(d=>{
      btn.textContent = originalText;
      btn.disabled = false;
      if(!d.ok){ alert(d.message||'Upload failed'); return; }
      document.getElementById('fp_'+testId).value = d.file_path || '';
      document.getElementById('file_label_'+testId).textContent = d.file_path.split('/').pop() || 'Uploaded';
    }).catch(()=>{
        btn.textContent = originalText;
        btn.disabled = false;
        alert('Upload failed');
    });
  }, {once:true});
}

catSel.addEventListener('change', ()=>buildSelector(catSel.value));

document.querySelectorAll('[data-copy-running-link]').forEach((button) => {
  button.addEventListener('click', async () => {
    const link = button.getAttribute('data-copy-running-link') || '';
    if (!link) return;

    try {
      await navigator.clipboard.writeText(link);
      const originalText = button.textContent;
      button.textContent = 'Copied';
      setTimeout(() => {
        button.textContent = originalText;
      }, 1500);
    } catch (error) {
      window.prompt('Copy this running assessment link:', link);
    }
  });
});
</script>
</body></html>

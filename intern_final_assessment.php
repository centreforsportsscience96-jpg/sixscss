<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/internship_holidays_helper.php';
require_once __DIR__ . '/includes/internship_assessment_config.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
    header("Location: login.html");
    exit;
}

$reg_id = (int)($_SESSION['registration_id'] ?? 0);
if ($reg_id <= 0) {
    header("Location: intern_dashboard.php");
    exit;
}

$questions = [];

$duration_seconds = 15 * 60;
$now_ts = time();
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

/**
 * MySQL DATETIME (no timezone info) is usually stored in server/DB timezone.
 * In this project it appears to be UTC while PHP `strtotime()` interprets as local,
 * which makes the timer start counting down from an extra timezone offset.
 * We parse as UTC explicitly to keep countdown accurate.
 */
function css_parse_mysql_datetime_utc_timestamp($dt_str) {
    $s = trim((string)($dt_str ?? ''));
    if ($s === '') return null;
    // Normalize to "Y-m-d H:i:s" (strip fractions/timezone suffix if any).
    $s = substr($s, 0, 19);
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $s, new DateTimeZone('UTC'));
    if (!$dt) return null;
    return (int)$dt->getTimestamp();
}

$conn->query("CREATE TABLE IF NOT EXISTS intern_final_assessment (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL UNIQUE,
    started_at DATETIME NULL,
    submitted_at DATETIME NULL,
    answers_json LONGTEXT NULL,
    score INT NOT NULL DEFAULT 0,
    total_questions INT NOT NULL DEFAULT 20,
    auto_submitted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_registration (registration_id)
)");

$cfg = internship_assessment_get($conn, 'final_assessment');
$cfg_q = $cfg['questions'] ?? [];
$n = 1;
foreach ($cfg_q as $q) {
    if (!is_array($q)) continue;
    $questions[$n] = [
        'section' => (string)($q['section'] ?? 'General'),
        'marks' => max(1, (int)($q['marks'] ?? 1)),
        'q' => (string)($q['question'] ?? ''),
        'options' => [
            'A' => (string)($q['A'] ?? ''),
            'B' => (string)($q['B'] ?? ''),
            'C' => (string)($q['C'] ?? ''),
            'D' => (string)($q['D'] ?? ''),
        ],
        'ans' => strtoupper((string)($q['answer'] ?? 'A')),
    ];
    $n++;
}
if (empty($questions)) {
    $fallback = internship_assessment_default_final()['questions'];
    foreach ($fallback as $q) {
        $questions[$n] = [
            'section' => (string)($q['section'] ?? 'General'),
            'marks' => max(1, (int)($q['marks'] ?? 1)),
            'q' => (string)($q['question'] ?? ''),
            'options' => ['A' => (string)($q['A'] ?? ''), 'B' => (string)($q['B'] ?? ''), 'C' => (string)($q['C'] ?? ''), 'D' => (string)($q['D'] ?? '')],
            'ans' => strtoupper((string)($q['answer'] ?? 'A')),
        ];
        $n++;
    }
}

$elig = $conn->prepare("SELECT reg_date, full_name FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' LIMIT 1");
$intern = null;
if ($elig) {
    $elig->bind_param("i", $reg_id);
    $elig->execute();
    $res = $elig->get_result();
    $intern = $res ? $res->fetch_assoc() : null;
    $elig->close();
}
if (!$intern) {
    $conn->close();
    header("Location: intern_internship_program.php");
    exit;
}

$cert_start = get_intern_certificate_period_start_date($intern['reg_date'] ?? date('Y-m-d'));
$prog = get_intern_progress_excluding_sundays_only($cert_start);
if ((int)$prog['days_elapsed'] < (int)$prog['total_days']) {
    $conn->close();
    header("Location: intern_internship_program.php");
    exit;
}

function fa_score_answers($answers, $questions) {
    $score = 0;
    foreach ($questions as $num => $q) {
        $a = strtoupper(trim((string)($answers['q' . $num] ?? '')));
        if ($a === ($q['ans'] ?? '')) $score++;
    }
    return $score;
}

$attempt = null;
$sel = $conn->prepare("SELECT * FROM intern_final_assessment WHERE registration_id = ? LIMIT 1");
if ($sel) {
    $sel->bind_param("i", $reg_id);
    $sel->execute();
    $r = $sel->get_result();
    $attempt = $r ? $r->fetch_assoc() : null;
    $sel->close();
}

// Auto-submit on page load if timer expired and not submitted.
if ($attempt && !empty($attempt['started_at']) && empty($attempt['submitted_at'])) {
    $started_ts = css_parse_mysql_datetime_utc_timestamp($attempt['started_at']);
    if ($started_ts === null) $started_ts = strtotime((string)$attempt['started_at']);
    if ($started_ts !== false && ($now_ts - $started_ts) >= $duration_seconds) {
        $saved = json_decode((string)($attempt['answers_json'] ?? '{}'), true);
        if (!is_array($saved)) $saved = [];
        $score = fa_score_answers($saved, $questions);
        $total_q = count($questions);
        $upd = $conn->prepare("UPDATE intern_final_assessment SET submitted_at = NOW(), score = ?, total_questions = ?, auto_submitted = 1 WHERE registration_id = ? AND submitted_at IS NULL");
        if ($upd) {
            $upd->bind_param("iii", $score, $total_q, $reg_id);
            $upd->execute();
            $upd->close();
        }
        $attempt['submitted_at'] = date('Y-m-d H:i:s');
        $attempt['score'] = $score;
        $attempt['total_questions'] = 20;
        $attempt['auto_submitted'] = 1;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    if ($action === 'start') {
        if (!$attempt) {
            $ins = $conn->prepare("INSERT INTO intern_final_assessment (registration_id, started_at, total_questions) VALUES (?, NOW(), 20)");
            if ($ins) {
                $ins->bind_param("i", $reg_id);
                $ins->execute();
                $ins->close();
            }
        } elseif (empty($attempt['started_at']) && empty($attempt['submitted_at'])) {
            $upd = $conn->prepare("UPDATE intern_final_assessment SET started_at = NOW() WHERE registration_id = ?");
            if ($upd) {
                $upd->bind_param("i", $reg_id);
                $upd->execute();
                $upd->close();
            }
        }
        header("Location: intern_final_assessment.php");
        exit;
    }
    if ($action === 'submit') {
        $answers = [];
        for ($i = 1; $i <= 20; $i++) {
            $v = strtoupper(trim((string)($_POST['q' . $i] ?? '')));
            $answers['q' . $i] = in_array($v, ['A', 'B', 'C', 'D'], true) ? $v : '';
        }
        if (!$attempt) {
            $ins = $conn->prepare("INSERT INTO intern_final_assessment (registration_id, started_at, answers_json, total_questions) VALUES (?, NOW(), ?, ?)");
            if ($ins) {
                $json = json_encode($answers);
                $total_q = count($questions);
                $ins->bind_param("isi", $reg_id, $json, $total_q);
                $ins->execute();
                $ins->close();
            }
            $started_ts = $now_ts;
        } else {
            $started_ts = css_parse_mysql_datetime_utc_timestamp($attempt['started_at'] ?? null);
            if ($started_ts === null) {
                $started_ts = !empty($attempt['started_at']) ? strtotime((string)$attempt['started_at']) : $now_ts;
            }
            $upd = $conn->prepare("UPDATE intern_final_assessment SET answers_json = ? WHERE registration_id = ?");
            if ($upd) {
                $json = json_encode($answers);
                $upd->bind_param("si", $json, $reg_id);
                $upd->execute();
                $upd->close();
            }
        }
        $expired = ($now_ts - (int)$started_ts) >= $duration_seconds;
        $score = fa_score_answers($answers, $questions);
        $sub = $conn->prepare("UPDATE intern_final_assessment SET submitted_at = NOW(), score = ?, total_questions = ?, auto_submitted = ? WHERE registration_id = ? AND submitted_at IS NULL");
        if ($sub) {
            $auto = $expired ? 1 : 0;
            $total_q = count($questions);
            $sub->bind_param("iiii", $score, $total_q, $auto, $reg_id);
            $sub->execute();
            $sub->close();
        }
        header("Location: intern_final_assessment.php");
        exit;
    }
}

// Reload fresh attempt state.
$sel2 = $conn->prepare("SELECT * FROM intern_final_assessment WHERE registration_id = ? LIMIT 1");
if ($sel2) {
    $sel2->bind_param("i", $reg_id);
    $sel2->execute();
    $r2 = $sel2->get_result();
    $attempt = $r2 ? $r2->fetch_assoc() : null;
    $sel2->close();
}
$conn->close();

$submitted = ($attempt && !empty($attempt['submitted_at']));
$started = ($attempt && !empty($attempt['started_at']) && !$submitted);
$started_ts = null;
if ($started) {
    $started_ts = css_parse_mysql_datetime_utc_timestamp($attempt['started_at']);
    if ($started_ts === null) $started_ts = strtotime((string)$attempt['started_at']);
}
$remaining = $started && $started_ts ? max(0, $duration_seconds - ($now_ts - $started_ts)) : 0;
$saved_answers = $attempt ? json_decode((string)($attempt['answers_json'] ?? '{}'), true) : [];
if (!is_array($saved_answers)) $saved_answers = [];
$question_total = count($questions);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Final Assessment | Intern</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
<?php $intern_nav_active = 'program'; require_once __DIR__ . '/includes/intern_sidebar.php'; ?>
<main class="flex-1 overflow-y-auto p-4 md:p-8">
    <div class="max-w-4xl mx-auto bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <div class="flex items-center justify-between gap-3 mb-4">
            <div class="flex items-center gap-2">
                <button id="mobile-menu-btn" type="button" class="md:hidden mr-2 text-slate-500 hover:text-[#005af5] focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <h1 class="text-xl font-bold">Final Assessment</h1>
            </div>
            <a href="intern_internship_program.php" class="text-sm px-3 py-2 bg-slate-100 rounded-lg">Back</a>
        </div>
        <p class="text-sm text-slate-500 mb-4"><?php echo htmlspecialchars($intern['full_name'] ?? ''); ?> · <?php echo (int)$question_total; ?> MCQs · 15 minutes</p>

        <?php if ($submitted): ?>
            <div class="p-4 mb-4 rounded-lg <?php echo !empty($attempt['auto_submitted']) ? 'bg-amber-50 border border-amber-200' : 'bg-green-50 border border-green-200'; ?>">
                <p class="font-semibold">Submitted. Score: <?php echo (int)($attempt['score'] ?? 0); ?> / <?php echo (int)($attempt['total_questions'] ?? 20); ?></p>
                <?php if (!empty($attempt['auto_submitted'])): ?><p class="text-sm text-amber-700 mt-1">Auto-submitted after 15 minutes.</p><?php endif; ?>
            </div>
        <?php elseif ($started): ?>
            <div class="p-3 mb-4 rounded-lg bg-blue-50 border border-blue-200">
                <p class="text-sm font-medium">Time remaining: <span id="timerText">--:--</span></p>
            </div>
        <?php endif; ?>

        <?php if (!$submitted && !$started): ?>
            <form id="startForm" method="post" class="hidden"><input type="hidden" name="action" value="start"></form>
            <div id="startModal" class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
                <div class="bg-white rounded-xl max-w-lg w-full p-6 border border-slate-200">
                    <h2 class="text-lg font-bold mb-2">Before you start</h2>
                    <p class="text-sm text-slate-600">You should complete this assessment within 15 minutes. If not, it will be automatically submitted.</p>
                    <div class="mt-5 flex justify-end gap-2">
                        <a href="intern_internship_program.php" class="px-4 py-2 rounded-lg bg-slate-100">Cancel</a>
                        <button type="button" id="btnStartOk" class="px-4 py-2 rounded-lg bg-blue-600 text-white">OK</button>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <form id="assessmentForm" method="post">
            <input type="hidden" name="action" value="submit">
            <?php
            $curr_section = '';
            $q_count = count($questions);
            foreach ($questions as $n => $q):
                if ($curr_section !== $q['section']):
                    $curr_section = $q['section'];
            ?>
                <h2 class="mt-6 mb-3 font-semibold text-blue-700"><?php echo htmlspecialchars($curr_section); ?></h2>
            <?php endif; ?>
            <div class="mb-5">
                <p class="font-medium"><?php echo (int)$n; ?>. <?php echo htmlspecialchars($q['q']); ?></p>
                <div class="mt-2 space-y-2">
                    <?php foreach ($q['options'] as $k => $label):
                        $checked = (($saved_answers['q' . $n] ?? '') === $k);
                        $correct = ($q['ans'] === $k);
                    ?>
                    <label class="block text-sm">
                        <input type="radio" name="q<?php echo (int)$n; ?>" value="<?php echo $k; ?>" <?php echo $checked ? 'checked' : ''; ?> <?php echo $submitted ? 'disabled' : ''; ?>>
                        <span><?php echo htmlspecialchars($k . '. ' . $label); ?></span>
                        <?php if ($submitted && $checked): ?>
                            <span class="<?php echo $correct ? 'text-green-600' : 'text-red-600'; ?>">(your answer)</span>
                        <?php endif; ?>
                        <?php if ($submitted && $correct): ?><span class="text-green-700"> (correct)</span><?php endif; ?>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if ($started && !$submitted): ?>
            <button type="submit" class="px-5 py-2 rounded-lg bg-blue-600 text-white">Submit Assessment</button>
            <?php endif; ?>
        </form>
    </div>
</main>

<script>
(function(){
    var btnStartOk = document.getElementById('btnStartOk');
    var startForm = document.getElementById('startForm');
    if (btnStartOk && startForm) {
        btnStartOk.addEventListener('click', function(){ startForm.submit(); });
    }

    var remaining = <?php echo (int)$remaining; ?>;
    var timerText = document.getElementById('timerText');
    var form = document.getElementById('assessmentForm');
    function fmt(sec){
        var m = Math.floor(sec/60), s = sec%60;
        return String(m).padStart(2,'0') + ':' + String(s).padStart(2,'0');
    }
    if (timerText && remaining > 0) {
        timerText.textContent = fmt(remaining);
        var t = setInterval(function(){
            remaining--;
            if (remaining <= 0) {
                clearInterval(t);
                timerText.textContent = '00:00';
                if (form) form.submit();
                return;
            }
            timerText.textContent = fmt(remaining);
        }, 1000);
    }
})();
</script>
</body>
</html>

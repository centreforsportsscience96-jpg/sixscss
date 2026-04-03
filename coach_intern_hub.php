<?php
/**
 * College / internship coordinator: single page with profile, pre-evaluation, weekly & final assessments, feedback.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_weekly_evaluation_detail_helpers.php';
require_once __DIR__ . '/includes/internship_assessment_config.php';
require_once __DIR__ . '/includes/intern_feedback_db.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Coach') {
    header('Location: login.html');
    exit;
}

if (($_SESSION['coach_login_type'] ?? '') !== 'coordinator') {
    header('Location: coach_dashboard.php');
    exit;
}

$coach_email = $_SESSION['coach_email'] ?? '';
$coordinator_college = trim((string) ($_SESSION['coordinator_college'] ?? ''));
$role_display_label = 'College / Company';
$reg_id = isset($_GET['registration_id']) ? (int) $_GET['registration_id'] : 0;

if ($reg_id <= 0 || $coach_email === '') {
    header('Location: coach_dashboard.php');
    exit;
}

$servername = 'localhost';
$username = 'ilitmysport_admin';
$password = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Location: coach_dashboard.php');
    exit;
}
$conn->set_charset('utf8mb4');

if ($coordinator_college === '') {
    $st = $conn->prepare(
        "SELECT college, COUNT(*) AS cnt FROM registrations WHERE LOWER(TRIM(COALESCE(coord_email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' AND TRIM(COALESCE(college,'')) <> '' GROUP BY college ORDER BY cnt DESC, college ASC LIMIT 1"
    );
    if ($st) {
        $st->bind_param('s', $coach_email);
        $st->execute();
        $r1 = $st->get_result();
        if ($r1 && ($row1 = $r1->fetch_assoc())) {
            $coordinator_college = trim((string) ($row1['college'] ?? ''));
            $_SESSION['coordinator_college'] = $coordinator_college;
        }
        $st->close();
    }
}

$intern = null;
$stmt = $conn->prepare("SELECT id, full_name, batch_code, coord_email, college FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category, ''))) = 'intern' LIMIT 1");
if (!$stmt) {
    $conn->close();
    header('Location: coach_dashboard.php');
    exit;
}
$stmt->bind_param('i', $reg_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res && $res->num_rows > 0) {
    $intern = $res->fetch_assoc();
}
$stmt->close();

if (!$intern || strtolower(trim($intern['coord_email'] ?? '')) !== strtolower(trim($coach_email))) {
    $conn->close();
    header('Location: coach_dashboard.php');
    exit;
}
if ($coordinator_college !== '') {
    $intern_col = trim((string) ($intern['college'] ?? ''));
    if (strcasecmp($intern_col, $coordinator_college) !== 0) {
        $conn->close();
        header('Location: coach_dashboard.php');
        exit;
    }
}

$pe_data = include __DIR__ . '/intern_pre_evaluation_data.php';
$correct = $pe_data['correct'];
$sections = $pe_data['sections'];
$subjective = $pe_data['subjective'];

$submission = null;
$st = $conn->prepare('SELECT * FROM intern_pre_evaluation WHERE registration_id = ? LIMIT 1');
if ($st) {
    $st->bind_param('i', $reg_id);
    $st->execute();
    $rs = $st->get_result();
    if ($rs && $rs->num_rows > 0) {
        $submission = $rs->fetch_assoc();
    }
    $st->close();
}

$tables = intern_weekly_evaluation_type_tables();
$titles = intern_weekly_evaluation_type_titles();
$weekly_cards = [];
for ($w = 1; $w <= 4; $w++) {
    $week_cond = ' (week_number = ? OR week_number = ?) ';
    $wn = (string) $w;
    $week_label = 'Week ' . $w;
    foreach ($tables as $type => $tbl) {
        $exists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tbl) . "'");
        if (!$exists || $exists->num_rows === 0) {
            continue;
        }
        $q = $conn->prepare("SELECT * FROM `" . str_replace('`', '``', $tbl) . "` WHERE registration_id = ? AND {$week_cond} ORDER BY created_at DESC LIMIT 1");
        if (!$q) {
            continue;
        }
        $q->bind_param('iss', $reg_id, $wn, $week_label);
        $q->execute();
        $wr = $q->get_result();
        if ($wr && ($row = $wr->fetch_assoc())) {
            $weekly_cards[] = [
                'heading' => ($titles[$type] ?? $type) . ' · Week ' . $w,
                'row' => $row,
            ];
        }
        $q->close();
    }
}

$final_row = null;
$final_sections_out = [];
$fa_tbl = $conn->query("SHOW TABLES LIKE 'intern_final_assessment'");
if ($fa_tbl && $fa_tbl->num_rows > 0) {
    $fa = $conn->prepare('SELECT * FROM intern_final_assessment WHERE registration_id = ? AND submitted_at IS NOT NULL LIMIT 1');
    if ($fa) {
        $fa->bind_param('i', $reg_id);
        $fa->execute();
        $fr = $fa->get_result();
        if ($fr && ($final_row = $fr->fetch_assoc())) {
            $cfg = internship_assessment_get($conn, 'final_assessment');
            $cfg_q = $cfg['questions'] ?? [];
            $questions = [];
            $n = 1;
            foreach ($cfg_q as $q) {
                if (!is_array($q)) {
                    continue;
                }
                $questions[$n] = [
                    'section' => (string) ($q['section'] ?? 'General'),
                    'q' => (string) ($q['question'] ?? ''),
                    'options' => [
                        'A' => (string) ($q['A'] ?? ''),
                        'B' => (string) ($q['B'] ?? ''),
                        'C' => (string) ($q['C'] ?? ''),
                        'D' => (string) ($q['D'] ?? ''),
                    ],
                    'ans' => strtoupper((string) ($q['answer'] ?? 'A')),
                ];
                $n++;
            }
            if ($questions === []) {
                $fallback = internship_assessment_default_final()['questions'];
                foreach ($fallback as $q) {
                    if (!is_array($q)) {
                        continue;
                    }
                    $questions[$n] = [
                        'section' => (string) ($q['section'] ?? 'General'),
                        'q' => (string) ($q['question'] ?? ''),
                        'options' => ['A' => (string) ($q['A'] ?? ''), 'B' => (string) ($q['B'] ?? ''), 'C' => (string) ($q['C'] ?? ''), 'D' => (string) ($q['D'] ?? '')],
                        'ans' => strtoupper((string) ($q['answer'] ?? 'A')),
                    ];
                    $n++;
                }
            }
            $answers = json_decode((string) ($final_row['answers_json'] ?? '{}'), true);
            if (!is_array($answers)) {
                $answers = [];
            }
            $bySection = [];
            foreach ($questions as $num => $q) {
                $chosen = strtoupper(trim((string) ($answers['q' . $num] ?? '')));
                $right = $q['ans'] ?? '';
                $optLabel = ($chosen !== '' && isset($q['options'][$chosen])) ? (string) $q['options'][$chosen] : '';
                $sec = $q['section'] ?: 'General';
                if (!isset($bySection[$sec])) {
                    $bySection[$sec] = [];
                }
                $bySection[$sec][] = [
                    'num' => (int) $num,
                    'question' => $q['q'],
                    'chosen' => $chosen,
                    'chosen_label' => $optLabel,
                    'correct' => $right,
                    'is_correct' => ($chosen !== '' && $chosen === $right),
                ];
            }
            foreach ($bySection as $title => $items) {
                $final_sections_out[] = ['title' => $title, 'items' => $items];
            }
        }
        $fa->close();
    }
}

$feedback_row = null;
$feedback_qlist = [];
$feedback_ans = [];
intern_feedback_ensure_tables($conn);
$fbs = $conn->prepare(
    'SELECT s.id, s.answers_json, s.submitted_at, f.title AS form_title, f.description AS form_description, f.questions_json '
    . 'FROM intern_feedback_submissions s '
    . 'INNER JOIN intern_feedback_forms f ON f.id = s.form_id '
    . 'WHERE s.registration_id = ? '
    . 'ORDER BY s.submitted_at DESC, s.id DESC LIMIT 1'
);
if ($fbs) {
    $fbs->bind_param('i', $reg_id);
    $fbs->execute();
    $fbr = $fbs->get_result();
    if ($fbr && ($feedback_row = $fbr->fetch_assoc())) {
        $feedback_qlist = json_decode((string) ($feedback_row['questions_json'] ?? '[]'), true);
        if (!is_array($feedback_qlist)) {
            $feedback_qlist = [];
        }
        $feedback_ans = json_decode((string) ($feedback_row['answers_json'] ?? '{}'), true);
        if (!is_array($feedback_ans)) {
            $feedback_ans = [];
        }
    }
    $fbs->close();
}

$conn->close();

$intern_name = htmlspecialchars((string) ($intern['full_name'] ?? 'Intern'), ENT_QUOTES, 'UTF-8');
$profile_iframe_src = 'view_profile.php?id=' . (int) $reg_id;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title><?php echo $intern_name; ?> — Intern record</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        html { scroll-behavior: smooth; }
        .coach-hub-section { scroll-margin-top: 5.5rem; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen">

    <header class="sticky top-0 z-50 border-b border-white/50 bg-white/90 backdrop-blur-xl shadow-sm">
        <div class="max-w-5xl mx-auto px-4 py-3 flex flex-wrap items-center gap-3">
            <a href="coach_dashboard.php" class="text-sm font-semibold text-[#005af5] hover:underline">← Dashboard</a>
            <span class="text-slate-300">|</span>
            <h1 class="text-lg font-bold text-[#0a192f]"><?php echo $intern_name; ?></h1>
            <?php if (!empty($intern['batch_code'])): ?>
                <span class="text-xs font-mono text-[#005af5] bg-blue-50 px-2 py-0.5 rounded"><?php echo htmlspecialchars((string) $intern['batch_code']); ?></span>
            <?php endif; ?>
        </div>
        <nav class="max-w-5xl mx-auto px-4 pb-3 flex flex-wrap gap-2 text-xs font-semibold">
            <a href="#hub-profile" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-[#005af5] hover:text-white transition">1. Profile</a>
            <a href="#hub-pre" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-[#005af5] hover:text-white transition">2. Pre-evaluation</a>
            <a href="#hub-weekly" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-[#005af5] hover:text-white transition">3. Weekly assessments</a>
            <a href="#hub-final" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-[#005af5] hover:text-white transition">4. Final assessment</a>
            <a href="#hub-feedback" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-[#005af5] hover:text-white transition">5. Feedback</a>
            <a href="coach_intern_attendance_view.php?registration_id=<?php echo (int) $reg_id; ?>" class="px-3 py-1.5 rounded-lg border border-[#005af5]/30 text-[#005af5] hover:bg-[#005af5] hover:text-white transition ml-auto">Attendance →</a>
        </nav>
    </header>

    <main class="max-w-5xl mx-auto px-4 py-8 space-y-12 pb-20">

        <section id="hub-profile" class="coach-hub-section">
            <h2 class="text-sm font-black uppercase tracking-widest text-slate-400 mb-3">1. Profile</h2>
            <div class="bg-white/90 border border-white/50 rounded-2xl shadow-sm overflow-hidden">
                <iframe title="Student profile" src="<?php echo htmlspecialchars($profile_iframe_src, ENT_QUOTES, 'UTF-8'); ?>" class="w-full min-h-[720px] border-0 block bg-slate-100"></iframe>
            </div>
        </section>

        <section id="hub-pre" class="coach-hub-section">
            <h2 class="text-sm font-black uppercase tracking-widest text-slate-400 mb-3">2. Pre-evaluation</h2>
            <?php if (!$submission): ?>
                <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-2xl p-6 text-sm">
                    No pre-evaluation has been submitted for this student yet.
                </div>
            <?php else: ?>
                <div class="mb-6 p-6 bg-slate-800 border border-slate-700 rounded-2xl shadow-xl text-white">
                    <p class="text-xs font-black text-slate-400 uppercase tracking-[0.2em] mb-2">Evaluation marks</p>
                    <div class="flex items-center gap-3">
                        <span class="text-4xl font-black text-emerald-400"><?php echo (int) $submission['total_marks']; ?></span>
                        <span class="text-xl font-bold text-slate-500">/ 20</span>
                    </div>
                    <p class="text-slate-400 text-xs mt-2">Submitted <?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($submission['submitted_at']))); ?></p>
                </div>
                <div class="space-y-6">
                    <?php foreach ($sections as $sec): ?>
                    <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                        <h3 class="text-lg font-bold border-b border-slate-100 pb-2 mb-4 text-[#0a192f]"><?php echo htmlspecialchars($sec['title']); ?></h3>
                        <dl class="space-y-3">
                            <?php foreach ($sec['questions'] as $num => $q):
                                $ans = $submission['q' . $num] ?? '';
                                $right = isset($correct[(string) $num]) && $ans === $correct[(string) $num];
                                $optLabel = $ans && isset($q['options'][$ans]) ? $q['options'][$ans] : $ans;
                                ?>
                            <div class="py-3 border-b border-slate-100 min-w-0">
                                <dt class="text-slate-500 text-sm mb-1 break-words"><?php echo (int) $num; ?>. <?php echo htmlspecialchars($q['text']); ?></dt>
                                <dd class="<?php echo $right ? 'text-green-700' : 'text-red-600'; ?> text-sm break-words">
                                    <?php echo htmlspecialchars($ans ? $ans . '. ' . $optLabel : '—'); ?>
                                    <?php if ($right) {
                                        echo ' ✓';
                                    } else {
                                        echo ' (Correct: ' . htmlspecialchars((string) ($correct[(string) $num] ?? '')) . ')';
                                    } ?>
                                </dd>
                            </div>
                            <?php endforeach; ?>
                        </dl>
                    </div>
                    <?php endforeach; ?>
                    <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                        <h3 class="text-lg font-bold border-b border-slate-100 pb-2 mb-4">SECTION 6: Subjective</h3>
                        <div class="space-y-4">
                            <div>
                                <p class="text-slate-500 text-sm mb-1">21. <?php echo htmlspecialchars($subjective[21]); ?></p>
                                <p class="text-[#0a192f] bg-slate-50 p-3 rounded-lg text-sm"><?php echo nl2br(htmlspecialchars($submission['q21_text'] ?? '—')); ?></p>
                            </div>
                            <div>
                                <p class="text-slate-500 text-sm mb-1">22. <?php echo htmlspecialchars($subjective[22]); ?></p>
                                <p class="text-[#0a192f] bg-slate-50 p-3 rounded-lg text-sm"><?php echo nl2br(htmlspecialchars($submission['q22_text'] ?? '—')); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <section id="hub-weekly" class="coach-hub-section">
            <h2 class="text-sm font-black uppercase tracking-widest text-slate-400 mb-3">3. Weekly assessments</h2>
            <?php if (empty($weekly_cards)): ?>
                <div class="bg-slate-50 border border-slate-200 text-slate-600 rounded-2xl p-6 text-sm">No weekly assessment records are available yet.</div>
            <?php else: ?>
                <div class="space-y-8">
                    <?php foreach ($weekly_cards as $wc):
                        $row = $wc['row'];
                        ?>
                    <div>
                        <h3 class="text-base font-bold text-[#0a192f] mb-2"><?php echo htmlspecialchars($wc['heading']); ?></h3>
                        <p class="text-slate-500 text-xs mb-3">Week <?php echo htmlspecialchars((string) ($row['week_number'] ?? '—')); ?>
                            <?php if (!empty($row['mentor_name'])): ?> · Mentor: <?php echo htmlspecialchars((string) $row['mentor_name']); endif; ?>
                            <?php if (!empty($row['eval_date'])): ?> · <?php echo htmlspecialchars((string) $row['eval_date']); endif; ?>
                        </p>
                        <?php include __DIR__ . '/includes/intern_weekly_evaluation_detail_card.php'; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section id="hub-final" class="coach-hub-section">
            <h2 class="text-sm font-black uppercase tracking-widest text-slate-400 mb-3">4. Final assessment</h2>
            <?php if (!$final_row): ?>
                <div class="bg-slate-50 border border-slate-200 text-slate-600 rounded-2xl p-6 text-sm">No submitted final assessment yet.</div>
            <?php else: ?>
                <?php
                $fs = (int) ($final_row['score'] ?? 0);
                $ft = (int) ($final_row['total_questions'] ?? 20);
                $fsub = strtotime((string) ($final_row['submitted_at'] ?? ''));
                $fsubd = $fsub ? date('M j, Y g:i A', $fsub) : '';
                ?>
                <div class="mb-6 p-6 bg-slate-800 border border-slate-700 rounded-2xl text-white">
                    <p class="text-xs font-black text-slate-400 uppercase tracking-[0.2em] mb-2">Score</p>
                    <p class="text-4xl font-black text-emerald-400"><?php echo $fs; ?> <span class="text-xl text-slate-500">/ <?php echo $ft; ?></span></p>
                    <?php if ($fsubd !== ''): ?><p class="text-slate-400 text-xs mt-2">Submitted <?php echo htmlspecialchars($fsubd); ?></p><?php endif; ?>
                </div>
                <?php foreach ($final_sections_out as $sec): ?>
                <div class="bg-white/90 border border-white/50 rounded-2xl p-6 mb-6">
                    <h3 class="text-sm font-bold text-[#005af5] uppercase tracking-wider mb-4"><?php echo htmlspecialchars($sec['title']); ?></h3>
                    <div class="space-y-4">
                        <?php foreach ($sec['items'] as $it): ?>
                        <div class="border border-slate-100 rounded-xl p-4 bg-slate-50/80">
                            <p class="text-xs font-bold text-slate-400 mb-1">Q<?php echo (int) $it['num']; ?></p>
                            <p class="text-sm text-[#0a192f] mb-2"><?php echo htmlspecialchars($it['question']); ?></p>
                            <p class="text-sm <?php echo !empty($it['is_correct']) ? 'text-green-700' : 'text-slate-700'; ?>">
                                <span class="font-semibold"><?php echo htmlspecialchars($it['chosen']); ?></span>
                                <?php if ($it['chosen_label'] !== ''): ?> — <?php echo htmlspecialchars($it['chosen_label']); endif; ?>
                                <?php if (!empty($it['is_correct'])): ?> <span class="text-green-600">✓</span><?php endif; ?>
                            </p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section id="hub-feedback" class="coach-hub-section">
            <h2 class="text-sm font-black uppercase tracking-widest text-slate-400 mb-3">5. Program feedback</h2>
            <?php if (!$feedback_row): ?>
                <div class="bg-slate-50 border border-slate-200 text-slate-600 rounded-2xl p-6 text-sm">No feedback form submission found for this student yet.</div>
            <?php else: ?>
                <?php
                $sub_ts = strtotime((string) ($feedback_row['submitted_at'] ?? ''));
                $sub_disp = $sub_ts ? date('M j, Y g:i A', $sub_ts) : '';
                ?>
                <div class="rounded-2xl overflow-hidden shadow-sm border border-violet-200 bg-white">
                    <div class="bg-[#673ab7] text-white px-6 py-4">
                        <h3 class="text-lg font-bold"><?php echo htmlspecialchars((string) ($feedback_row['form_title'] ?: 'Program feedback')); ?></h3>
                        <?php if (!empty($feedback_row['form_description'])): ?>
                            <p class="text-sm text-violet-100 mt-1"><?php echo nl2br(htmlspecialchars((string) $feedback_row['form_description'])); ?></p>
                        <?php endif; ?>
                        <p class="text-xs text-violet-200 font-semibold mt-2"><?php echo htmlspecialchars($sub_disp); ?></p>
                    </div>
                    <div class="p-6 space-y-5">
                        <?php foreach ($feedback_qlist as $q): ?>
                            <?php if (!is_array($q) || empty($q['id'])) {
                                continue;
                            } ?>
                            <?php
                            $qid = (string) $q['id'];
                            $label = trim((string) ($q['title'] ?? 'Question')) ?: 'Question';
                            $val = $feedback_ans[$qid] ?? null;
                            $display = '';
                            if (is_array($val)) {
                                $display = implode(', ', array_map('strval', $val));
                            } elseif ($val !== null && $val !== '') {
                                $display = (string) $val;
                            } else {
                                $display = '—';
                            }
                            ?>
                            <div class="border border-slate-200 rounded-xl p-4 bg-slate-50/60">
                                <p class="text-sm font-bold text-[#0a192f]"><?php echo htmlspecialchars($label); ?></p>
                                <p class="mt-2 text-sm text-slate-700 whitespace-pre-wrap"><?php echo htmlspecialchars($display); ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>

    </main>
</body>
</html>

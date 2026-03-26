<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
    header("Location: login.html");
    exit;
}

$today = date('Y-m-d');
if (($_SESSION['intern_attendance_visited_date'] ?? '') !== $today) {
    header("Location: intern_attendance.php");
    exit;
}

$reg_id = (int)($_SESSION['registration_id'] ?? 0);
if ($reg_id <= 0) {
    header("Location: intern_dashboard.php");
    exit;
}

$pre_eval_submitted = false;
$weekly_scores = []; // [weekNum][type] => ['id' => int, 'final_score' => string|float]
$final_assessment = ['eligible' => false, 'submitted' => false, 'score' => null, 'total' => 20];
$intern_feedback_published_form = null;
$intern_feedback_submitted = false;
$intern_feedback_questions = [];
$feedback_flash = isset($_GET['feedback']) ? (string)$_GET['feedback'] : '';
/** Expand feedback accordion when returning from submit or validation errors */
$feedback_section_open = (
    $feedback_flash === 'ok' ||
    in_array($feedback_flash, ['required', 'invalid', 'error', 'already', 'closed', 'denied'], true)
);
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn->connect_error) {
    $conn->set_charset('utf8mb4');
    require_once __DIR__ . '/includes/internship_holidays_helper.php';
    $r = $conn->prepare("SELECT reg_date FROM registrations WHERE id = ? LIMIT 1");
    if ($r) {
        $r->bind_param("i", $reg_id);
        $r->execute();
        $rr = $r->get_result();
        if ($rr && ($row = $rr->fetch_assoc())) {
            $cert_start = get_intern_certificate_period_start_date($row['reg_date'] ?? date('Y-m-d'));
            $prog = get_intern_progress_excluding_sundays_only($cert_start);
            $final_assessment['eligible'] = ((int)$prog['days_elapsed'] >= (int)$prog['total_days']);
        }
        $r->close();
    }
    $pre_eval_exists = $conn->query("SHOW TABLES LIKE 'intern_pre_evaluation'");
    if ($pre_eval_exists && $pre_eval_exists->num_rows > 0) {
        $chk = $conn->prepare("SELECT 1 FROM intern_pre_evaluation WHERE registration_id = ?");
        if ($chk) {
            $chk->bind_param("i", $reg_id);
            $chk->execute();
            $pre_eval_submitted = ($chk->get_result()->num_rows > 0);
            $chk->close();
        }
    }
    $tables = [
        'sports_science' => 'specialist_sports_science_weekly_eval',
        'sports_physio'   => 'specialist_sports_physio_weekly_eval',
        'clinical_physio' => 'specialist_clinical_physio_weekly_eval',
        'snc'             => 'specialist_snc_weekly_eval',
    ];
    for ($w = 1; $w <= 4; $w++) {
        $weekly_scores[$w] = [];
        $week_cond = " (week_number = ? OR week_number = ?) ";
        foreach ($tables as $type => $tbl) {
            $exists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tbl) . "'");
            if (!$exists || $exists->num_rows === 0) {
                continue;
            }
            $stmt = $conn->prepare("SELECT id, final_score FROM `{$tbl}` WHERE registration_id = ? AND " . $week_cond . " ORDER BY created_at DESC LIMIT 1");
            if (!$stmt) {
                continue;
            }
            $wn = (string)$w;
            $week_label = "Week {$w}";
            $stmt->bind_param("iss", $reg_id, $wn, $week_label);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $row = $res->fetch_assoc()) {
                $weekly_scores[$w][$type] = ['id' => (int)$row['id'], 'final_score' => $row['final_score'] !== null ? $row['final_score'] : '—'];
            }
            $stmt->close();
        }
    }
    $fa_tbl = $conn->query("SHOW TABLES LIKE 'intern_final_assessment'");
    if ($fa_tbl && $fa_tbl->num_rows > 0) {
        $fa = $conn->prepare("SELECT submitted_at, score, total_questions FROM intern_final_assessment WHERE registration_id = ? LIMIT 1");
        if ($fa) {
            $fa->bind_param("i", $reg_id);
            $fa->execute();
            $fr = $fa->get_result();
            if ($fr && ($frow = $fr->fetch_assoc())) {
                $final_assessment['submitted'] = !empty($frow['submitted_at']);
                $final_assessment['score'] = $frow['score'] !== null ? (int)$frow['score'] : null;
                $final_assessment['total'] = $frow['total_questions'] !== null ? (int)$frow['total_questions'] : 20;
            }
            $fa->close();
        }
    }
    require_once __DIR__ . '/includes/intern_feedback_db.php';
    intern_feedback_ensure_tables($conn);
    $pf = $conn->query("SELECT id, title, description, questions_json FROM intern_feedback_forms WHERE is_published = 1 ORDER BY id DESC LIMIT 1");
    if ($pf && $pf->num_rows > 0) {
        $intern_feedback_published_form = $pf->fetch_assoc();
        $intern_feedback_questions = json_decode($intern_feedback_published_form['questions_json'] ?? '[]', true);
        if (!is_array($intern_feedback_questions)) {
            $intern_feedback_questions = [];
        }
        $chkfb = $conn->prepare("SELECT id FROM intern_feedback_submissions WHERE form_id = ? AND registration_id = ? LIMIT 1");
        if ($chkfb) {
            $fb_fid = (int)$intern_feedback_published_form['id'];
            $chkfb->bind_param('ii', $fb_fid, $reg_id);
            $chkfb->execute();
            $intern_feedback_submitted = $chkfb->get_result()->num_rows > 0;
            $chkfb->close();
        }
    }
    $conn->close();
}

$schedule = [
    'Week 1 - Foundations' => [
        'Day 1' => 'Orientation to Staff, Physio, Sports Science, Rules and regulations',
        'Day 2' => 'Intro to Sports PT, Sports Psychology, SnC',
        'Day 3' => 'Intro to Sports Biomechanics, Physiotherapy Assessment',
        'Day 4' => 'Physiotherapy Assessments with technology - Balance, flexibility, kinetisense',
        'Day 5' => 'Psychology evaluation + physiotherapy cont',
        'Day 6' => 'On field Assessment + Mentor Evaluation + Case demo/Presentation',
    ],
    'Week 2 - Assessments' => [
        'Day 1' => 'Motion Capture, On field Assessmnet',
        'Day 2' => 'FMS, Isometric Dynamometry, Fundamental SnC Movements',
        'Day 3' => 'Special Tests, Anthropometry, Rep Max tetsing',
        'Day 4' => 'Special tests 2, Isokinetic Dynamometry, on field injury management',
        'Day 5' => 'Manual therapy, exercise programming',
        'Day 6' => 'Playing a throwing sport, Discussion on the sport, mentor evaluation',
    ],
    'Week 3 - Management' => [
        'Day 1' => 'Adjunct Management strategies, Management framework, Strength training',
        'Day 2' => 'Adjunct Management strategies, Load monitoring',
        'Day 3' => 'Testing and Reporting, Improving Mobility, Improving speed and agility',
        'Day 4' => 'Improving power, Return to Sport, Psychology devices',
        'Day 5' => 'Research, Bioenergetics, Manual Therapy',
        'Day 6' => 'Playing a track sport, Discussion on the sport, mentor evaluation',
    ],
    'Week 4 - Integration' => [
        'Day 1' => 'Coach and parent perspective of athlete, soft skills',
        'Day 2' => 'Data Science, Psychology in physio',
        'Day 3' => 'Case studies - Biomechanics, psychology, physio, SnC',
        'Day 4' => 'Sports Nutrition, Sports Medicine',
        'Day 5' => 'Testing fitness',
        'Day 6' => 'Mentor evaluation, post internship evaluation, certificate distribution, feedback collection',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Internship Program | Intern</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    
    @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
        details#intern-program-feedback-section summary .hint-open { display: none; }
        details#intern-program-feedback-section[open] summary .hint-open { display: inline; }
        details#intern-program-feedback-section[open] summary .hint-closed { display: none; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php 
    $intern_nav_active = 'program';
    require_once __DIR__ . '/includes/intern_sidebar.php'; 
    ?>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-transparent z-10 relative p-4 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
                <div class="flex items-center gap-2">
                    <span class="text-[#005af5] text-2xl">⚡</span>
                    <span class="font-bold">Sports Science Engine</span>
                </div>
                <div class="relative">
                    <button type="button" id="notificationBell" class="p-2 rounded-lg text-slate-500 hover:text-[#005af5] hover:bg-white transition relative" aria-label="Notifications">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        <span id="notificationBadge" class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 flex items-center justify-center text-[10px] font-bold text-white bg-red-500 rounded-full hidden">0</span>
                    </button>
                    <div id="notificationPanel" class="hidden absolute right-0 top-full mt-2 w-[360px] max-h-[420px] bg-white/80 backdrop-blur-2xl border border-white rounded-xl shadow-xl z-50 flex flex-col overflow-hidden">
                        <div class="p-3 border-b border-white/50 flex justify-between items-center">
                            <span class="font-semibold text-[#0a192f]">Notifications</span>
                            <button type="button" id="notificationPanelClose" class="p-1 text-slate-500 hover:text-white">✕</button>
                        </div>
                        <div id="notificationList" class="flex-1 overflow-y-auto p-2 space-y-2 min-h-[120px]">
                            <p id="notificationLoading" class="text-slate-500 text-sm py-4 text-center">Loading…</p>
                            <p id="notificationEmpty" class="text-slate-500 text-sm py-4 text-center hidden">No notifications</p>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="max-w-4xl mx-auto">
            <div class="mb-6">
                <h1 class="text-2xl font-bold text-[#0a192f]">Internship Program</h1>
                <p class="text-slate-500 text-sm mt-1">4-week schedule: Foundations, Assessments, Management, Integration</p>
            </div>

            <!-- Pre-evaluation (part of Internship Program) -->
            <div class="mb-8 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl overflow-hidden shadow-sm">
                <h2 class="text-lg font-bold text-[#005af5] bg-blue-50/50 border-b border-white/50 px-6 py-4">Pre-Evaluation</h2>
                <div class="p-6">
                    <p class="text-[#0a192f] text-sm mb-4">Complete your pre-internship evaluation before or during the program. You can submit only once.</p>
                    <?php if ($pre_eval_submitted): ?>
                        <p class="text-green-600 font-medium mb-2">✓ Submitted</p>
                        <a href="intern_pre_evaluation.php" class="inline-block text-[#005af5] hover:text-blue-600 text-sm font-medium">View / Review pre-evaluation →</a>
                    <?php else: ?>
                        <a href="intern_pre_evaluation.php" class="inline-block px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white font-medium rounded-lg transition">Go to Pre-Evaluation</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="space-y-8">
                <?php $week_num = 1; foreach ($schedule as $weekTitle => $days): ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl overflow-hidden shadow-sm">
                    <h2 class="text-lg font-bold text-[#005af5] bg-blue-50/50 border-b border-white/50 px-6 py-4"><?php echo htmlspecialchars($weekTitle); ?></h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 uppercase tracking-wider text-xs">
                                    <th class="p-3 font-medium w-24">Day</th>
                                    <th class="p-3 font-medium">Activity</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50">
                                <?php foreach ($days as $day => $activity): ?>
                                <tr class="hover:bg-blue-50/30">
                                    <td class="p-3 font-medium text-[#0a192f] whitespace-nowrap"><?php echo htmlspecialchars($day); ?></td>
                                    <td class="p-3 text-[#0a192f]"><?php echo htmlspecialchars($activity); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <!-- Weekly Evaluation score: show only when at least one assessment is completed for this week -->
                    <?php
                    $eval_type_labels = [
                        'sports_science'   => 'Weekly Assessment – Sports Science',
                        'sports_physio'    => 'Weekly Assessment – Sports Physiotherapy',
                        'clinical_physio' => 'Weekly Assessment – Clinical Physiotherapy',
                        'snc'             => 'Weekly Assessment – Strength and Conditioning',
                    ];
                    $w_scores = $weekly_scores[$week_num] ?? [];
                    $completed_for_week = [];
                    foreach ($w_scores as $type => $rec) {
                        if (!empty($rec['id']) && isset($rec['final_score'])) {
                            $completed_for_week[$type] = ['id' => (int)$rec['id'], 'final_score' => $rec['final_score'], 'label' => $eval_type_labels[$type] ?? $type];
                        }
                    }
                    if (!empty($completed_for_week)):
                    ?>
                    <div class="border-t border-white/50 bg-blue-50/30 px-6 py-4">
                        <h3 class="text-sm font-bold text-[#0a192f] uppercase tracking-wider mb-3">Weekly Evaluation score</h3>
                        <div class="grid gap-2 text-sm">
                            <?php foreach ($completed_for_week as $type => $item): ?>
                            <div class="flex items-center justify-between py-1.5 border-b border-white/50 last:border-0">
                                <span class="text-slate-500 font-medium"><?php echo htmlspecialchars($item['label']); ?></span>
                                <a href="intern_weekly_evaluation_view.php?type=<?php echo htmlspecialchars($type); ?>&id=<?php echo (int)$item['id']; ?>" class="text-[#005af5] hover:text-blue-700 font-bold"><?php echo htmlspecialchars($item['final_score']); ?> →</a>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php $week_num++; endforeach; ?>
            </div>

            <div class="mt-8 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl overflow-hidden shadow-sm">
                <h2 class="text-lg font-bold text-[#005af5] bg-blue-50/50 border-b border-white/50 px-6 py-4">Final Assessment</h2>
                <div class="p-6">
                    <p class="text-[#0a192f] text-sm mb-4">This assessment unlocks only on/after your 24th working day (Sundays excluded) and must be completed within 15 minutes.</p>
                    <?php if (!$final_assessment['eligible']): ?>
                        <p class="text-amber-600 font-medium">Locked until your 24th working day.</p>
                    <?php elseif ($final_assessment['submitted']): ?>
                        <p class="text-green-600 font-medium mb-2">✓ Submitted — Score: <?php echo (int)$final_assessment['score']; ?> / <?php echo (int)$final_assessment['total']; ?></p>
                        <a href="intern_final_assessment.php" class="inline-block text-[#005af5] hover:text-blue-600 text-sm font-medium">View final assessment result →</a>
                    <?php else: ?>
                        <a href="intern_final_assessment.php" class="inline-block px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white font-medium rounded-lg transition">Start Final Assessment</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($intern_feedback_published_form)): ?>
            <div id="feedback" class="mt-8 scroll-mt-6">
                <details id="intern-program-feedback-section" class="rounded-2xl overflow-hidden shadow-sm border border-violet-200 bg-[#f3edf7]" <?php echo $feedback_section_open ? 'open' : ''; ?>>
                    <summary class="bg-[#673ab7] text-white px-6 py-4 cursor-pointer list-none flex flex-wrap items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
                        <div class="min-w-0">
                            <h2 class="text-lg font-bold"><?php echo htmlspecialchars($intern_feedback_published_form['title'] ?: 'Program feedback'); ?></h2>
                            <?php if (!empty($intern_feedback_published_form['description'])): ?>
                                <p class="text-sm text-violet-100 mt-1"><?php echo nl2br(htmlspecialchars((string)$intern_feedback_published_form['description'])); ?></p>
                            <?php endif; ?>
                        </div>
                        <span class="hint-closed shrink-0 text-sm font-semibold text-violet-100">Tap to open</span>
                        <span class="hint-open shrink-0 text-sm font-semibold text-violet-100">Tap to collapse</span>
                    </summary>
                    <div class="bg-white p-6 border-t border-violet-100">
                        <?php if ($feedback_flash === 'ok'): ?>
                            <p class="text-green-600 font-medium mb-4">Thank you — your feedback was submitted.</p>
                        <?php elseif ($feedback_flash === 'already' || $intern_feedback_submitted): ?>
                            <p class="text-green-600 font-medium mb-4">✓ Feedback submitted — thank you.</p>
                        <?php elseif (in_array($feedback_flash, ['required', 'invalid'], true)): ?>
                            <p class="text-amber-600 font-medium mb-4">Please complete all required questions and try again.</p>
                        <?php elseif ($feedback_flash !== ''): ?>
                            <p class="text-amber-600 font-medium mb-4">Something went wrong. Please try again.</p>
                        <?php endif; ?>

                        <?php if (!$intern_feedback_submitted && $feedback_flash !== 'ok'): ?>
                            <form method="post" action="intern_feedback_submit.php" accept-charset="UTF-8" class="space-y-6">
                                <input type="hidden" name="form_id" value="<?php echo (int)$intern_feedback_published_form['id']; ?>">
                                <?php foreach ($intern_feedback_questions as $fq): ?>
                                    <?php if (!is_array($fq) || empty($fq['id'])) { continue; } ?>
                                    <?php
                                    $qidRaw = (string)$fq['id'];
                                    if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $qidRaw)) {
                                        continue;
                                    }
                                    $qlabel = trim((string)($fq['title'] ?? 'Question'));
                                    $qtype = (string)($fq['type'] ?? 'short');
                                    $qreq = !empty($fq['required']);
                                    ?>
                                    <div class="border border-slate-200 rounded-xl p-4 bg-slate-50/50">
                                        <label class="block text-sm font-bold text-[#0a192f] mb-2">
                                            <?php echo htmlspecialchars($qlabel !== '' ? $qlabel : 'Question'); ?>
                                            <?php if ($qreq): ?><span class="text-red-500">*</span><?php endif; ?>
                                        </label>
                                        <?php if ($qtype === 'paragraph'): ?>
                                            <textarea name="answers[<?php echo htmlspecialchars($qidRaw, ENT_QUOTES, 'UTF-8'); ?>]" rows="4" <?php echo $qreq ? 'required' : ''; ?> class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></textarea>
                                        <?php elseif ($qtype === 'multiple_choice'): ?>
                                            <?php $opts = isset($fq['options']) && is_array($fq['options']) ? $fq['options'] : []; ?>
                                            <div class="space-y-2">
                                                <?php foreach ($opts as $oi => $opt): ?>
                                                    <?php $opt = trim((string)$opt); if ($opt === '') { continue; } ?>
                                                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                                                        <input type="radio" name="answers[<?php echo htmlspecialchars($qidRaw, ENT_QUOTES, 'UTF-8'); ?>]" value="<?php echo htmlspecialchars($opt); ?>" <?php echo $qreq ? 'required' : ''; ?> class="text-[#673ab7]">
                                                        <span><?php echo htmlspecialchars($opt); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php elseif ($qtype === 'checkboxes'): ?>
                                            <?php $opts = isset($fq['options']) && is_array($fq['options']) ? $fq['options'] : []; ?>
                                            <div class="space-y-2">
                                                <?php foreach ($opts as $opt): ?>
                                                    <?php $opt = trim((string)$opt); if ($opt === '') { continue; } ?>
                                                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                                                        <input type="checkbox" name="answers[<?php echo htmlspecialchars($qidRaw, ENT_QUOTES, 'UTF-8'); ?>][]" value="<?php echo htmlspecialchars($opt); ?>" class="rounded text-[#673ab7]">
                                                        <span><?php echo htmlspecialchars($opt); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if ($qreq): ?><p class="text-xs text-slate-400 mt-1">Select at least one option.</p><?php endif; ?>
                                        <?php elseif ($qtype === 'linear_scale'): ?>
                                            <div class="flex flex-wrap gap-3 items-center">
                                                <?php for ($s = 1; $s <= 5; $s++): ?>
                                                    <label class="inline-flex flex-col items-center gap-1 text-xs font-bold text-slate-600 cursor-pointer">
                                                        <input type="radio" name="answers[<?php echo htmlspecialchars($qidRaw, ENT_QUOTES, 'UTF-8'); ?>]" value="<?php echo $s; ?>" <?php echo $qreq ? 'required' : ''; ?> class="text-[#673ab7]">
                                                        <?php echo $s; ?>
                                                    </label>
                                                <?php endfor; ?>
                                            </div>
                                            <p class="text-xs text-slate-400 mt-1">1 = lowest, 5 = highest</p>
                                        <?php else: ?>
                                            <input type="text" name="answers[<?php echo htmlspecialchars($qidRaw, ENT_QUOTES, 'UTF-8'); ?>]" <?php echo $qreq ? 'required' : ''; ?> class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                                <button type="submit" class="px-6 py-3 bg-[#673ab7] hover:bg-[#5e35b1] text-white rounded-lg font-bold text-sm shadow">Submit feedback</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </details>
            </div>
            <?php endif; ?>
            </div>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>
<script>
(function () {
    var d = document.getElementById('intern-program-feedback-section');
    if (!d) return;
    if (location.hash === '#feedback') {
        d.open = true;
        requestAnimationFrame(function () {
            d.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }
})();

// Notifications: poll every 30s, show badge, panel with list, mark read on click
(function() {
    var bell = document.getElementById('notificationBell');
    var badge = document.getElementById('notificationBadge');
    var panel = document.getElementById('notificationPanel');
    var listEl = document.getElementById('notificationList');
    var loadingEl = document.getElementById('notificationLoading');
    var emptyEl = document.getElementById('notificationEmpty');
    var closeBtn = document.getElementById('notificationPanelClose');
    if (!bell || !badge || !panel || !listEl) return;

    var cachedMessages = [];
    function fetchNotifications() {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'api_get_notifications.php');
        xhr.onload = function() {
            if (xhr.status !== 200) return;
            try {
                var data = JSON.parse(xhr.responseText);
                if (!data.ok) return;
                cachedMessages = data.messages || [];
                var unread = data.unread_count || 0;
                if (unread > 0) {
                    badge.textContent = unread > 99 ? '99+' : unread;
                    badge.classList.remove('hidden');
                    badge.classList.add('animate-pulse');
                } else {
                    badge.classList.add('hidden');
                    badge.classList.remove('animate-pulse');
                }
                renderList();
            } catch (e) {}
        };
        xhr.send();
    }
    function renderList() {
        loadingEl.classList.add('hidden');
        if (cachedMessages.length === 0) {
            emptyEl.classList.remove('hidden');
            listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });
            return;
        }
        emptyEl.classList.add('hidden');
        var existing = listEl.querySelectorAll('.notif-item');
        existing.forEach(function(n) { n.remove(); });
        cachedMessages.forEach(function(msg) {
            var isUnread = !msg.read_at;
            var div = document.createElement('div');
            div.className = 'notif-item p-3 rounded-lg border ' + (isUnread ? 'bg-blue-100 border-blue-500/40' : 'bg-white/80 border-slate-300');
            div.setAttribute('data-id', msg.id);
            var bodyShort = (msg.body || '').replace(/</g, '&lt;').substring(0, 120) + (msg.body && msg.body.length > 120 ? '…' : '');
            var bodyFull = (msg.body || '').replace(/</g, '&lt;').replace(/\n/g, '<br>');
            div.innerHTML = '<p class="font-medium text-[#0a192f] text-sm">' + (msg.subject || 'No subject').replace(/</g, '&lt;') + '</p>' +
                '<p class="notif-body-short text-slate-500 text-xs mt-1">' + bodyShort + '</p>' +
                '<p class="notif-body-full text-slate-500 text-xs mt-1 hidden whitespace-pre-wrap">' + bodyFull + '</p>' +
                '<p class="text-slate-500 text-xs mt-1">' + (msg.sender_name || '').replace(/</g, '&lt;') + ' · ' + (msg.created_at || '').replace(/</g, '&lt;') + '</p>';
            div.style.cursor = 'pointer';
            div.addEventListener('click', function() {
                markRead(msg.id);
                div.classList.remove('bg-blue-100', 'border-blue-500/40');
                div.classList.add('bg-white/80', 'border-slate-300');
                var shortP = div.querySelector('.notif-body-short');
                var fullP = div.querySelector('.notif-body-full');
                if (shortP && fullP) { shortP.classList.add('hidden'); fullP.classList.remove('hidden'); }
                msg.read_at = new Date().toISOString().slice(0, 19).replace('T', ' ');
                var b = document.getElementById('notificationBadge');
                var c = parseInt(b.textContent, 10) || 0;
                if (c > 1) b.textContent = c - 1; else { b.classList.add('hidden'); b.classList.remove('animate-pulse'); }
            });
            listEl.appendChild(div);
        });
    }
    function markRead(messageId) {
        var form = new FormData();
        form.append('message_id', messageId);
        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'api_mark_message_read.php');
        xhr.send(form);
    }
    bell.addEventListener('click', function(e) {
        e.stopPropagation();
        loadingEl.classList.remove('hidden');
        emptyEl.classList.add('hidden');
        listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });
        fetchNotifications();
        panel.classList.toggle('hidden');
    });
    closeBtn.addEventListener('click', function() { panel.classList.add('hidden'); });
    document.addEventListener('click', function(e) {
        if (panel && !panel.classList.contains('hidden') && !panel.contains(e.target) && !bell.contains(e.target)) panel.classList.add('hidden');
    });
    setInterval(fetchNotifications, 30000);
    fetchNotifications();
})();
</script>
</body>
</html>


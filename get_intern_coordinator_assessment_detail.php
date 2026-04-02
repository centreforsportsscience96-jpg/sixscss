<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/internship_assessment_config.php';

header('Content-Type: application/json; charset=utf-8');

function icad_send($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['is_logged_in'])) {
    icad_send(['ok' => false, 'message' => 'Unauthorized']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $cx = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
    if (!$cx->connect_error) {
        $p = $cx->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) {
            $has_coordinator_permission = true;
        }
        $cx->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission && !rbac_is_super_user_admin_view()) {
    icad_send(['ok' => false, 'message' => 'Unauthorized']);
}

$reg_id = (int)($_GET['registration_id'] ?? 0);
$type = strtolower(trim((string)($_GET['type'] ?? '')));
if ($reg_id <= 0 || !in_array($type, ['pre', 'final'], true)) {
    icad_send(['ok' => false, 'message' => 'Invalid request']);
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    icad_send(['ok' => false, 'message' => 'Database error']);
}
$conn->set_charset('utf8mb4');

$st = $conn->prepare('SELECT id, full_name FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,\'\'))) = \'intern\' LIMIT 1');
if (!$st) {
    $conn->close();
    icad_send(['ok' => false, 'message' => 'Database error']);
}
$st->bind_param('i', $reg_id);
$st->execute();
$res = $st->get_result();
$intern = $res ? $res->fetch_assoc() : null;
$st->close();
if (!$intern) {
    $conn->close();
    icad_send(['ok' => false, 'message' => 'Intern not found']);
}

if ($type === 'pre') {
    $st = $conn->prepare('SELECT * FROM intern_pre_evaluation WHERE registration_id = ? LIMIT 1');
    if (!$st) {
        $conn->close();
        icad_send(['ok' => false, 'message' => 'Database error']);
    }
    $st->bind_param('i', $reg_id);
    $st->execute();
    $r = $st->get_result();
    $sub = $r ? $r->fetch_assoc() : null;
    $st->close();
    if (!$sub) {
        $conn->close();
        icad_send(['ok' => false, 'message' => 'No pre-evaluation submission found']);
    }

    $cfg = internship_assessment_get($conn, 'pre_evaluation');
    $correct = $cfg['correct'] ?? [];
    $sections = $cfg['sections'] ?? [];
    $subjective = $cfg['subjective'] ?? [];
    if (!is_array($subjective)) {
        $subjective = [];
    }

    $outSections = [];
    foreach ($sections as $sec) {
        if (!is_array($sec)) {
            continue;
        }
        $title = trim((string)($sec['title'] ?? 'Section'));
        $items = [];
        foreach (($sec['questions'] ?? []) as $num => $q) {
            if (!is_array($q)) {
                continue;
            }
            $n = (int) $num;
            if ($n < 1 || $n > 20) {
                continue;
            }
            $ans = strtoupper(trim((string)($sub['q' . $n] ?? '')));
            $ckey = (string) $n;
            $right = isset($correct[$ckey]) ? strtoupper(trim((string) $correct[$ckey])) : '';
            $opts = $q['options'] ?? [];
            $optLabel = ($ans !== '' && is_array($opts) && isset($opts[$ans])) ? (string) $opts[$ans] : '';
            $items[] = [
                'num' => $n,
                'question' => trim((string)($q['text'] ?? '')),
                'chosen' => $ans,
                'chosen_label' => $optLabel,
                'correct' => $right,
                'is_correct' => ($ans !== '' && $right !== '' && $ans === $right),
            ];
        }
        if ($items !== []) {
            $outSections[] = ['title' => $title, 'items' => $items];
        }
    }

    $s21 = (string)($subjective[21] ?? $subjective['21'] ?? 'Question 21');
    $s22 = (string)($subjective[22] ?? $subjective['22'] ?? 'Question 22');
    $subjItems = [
        ['num' => 21, 'prompt' => $s21, 'text' => trim((string)($sub['q21_text'] ?? ''))],
        ['num' => 22, 'prompt' => $s22, 'text' => trim((string)($sub['q22_text'] ?? ''))],
    ];

    $total = (int)($sub['total_marks'] ?? 0);
    $subAt = $sub['submitted_at'] ?? '';

    $conn->close();
    icad_send([
        'ok' => true,
        'assessment_title' => 'Pre-evaluation',
        'intern_name' => (string)($intern['full_name'] ?? ''),
        'submitted_at' => (string) $subAt,
        'score_label' => $total . ' / 20',
        'sections' => $outSections,
        'subjective' => $subjItems,
    ]);
}

// final
$tbl = $conn->query("SHOW TABLES LIKE 'intern_final_assessment'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->close();
    icad_send(['ok' => false, 'message' => 'Final assessment not available']);
}

$st = $conn->prepare('SELECT * FROM intern_final_assessment WHERE registration_id = ? AND submitted_at IS NOT NULL LIMIT 1');
if (!$st) {
    $conn->close();
    icad_send(['ok' => false, 'message' => 'Database error']);
}
$st->bind_param('i', $reg_id);
$st->execute();
$r = $st->get_result();
$row = $r ? $r->fetch_assoc() : null;
$st->close();
if (!$row) {
    $conn->close();
    icad_send(['ok' => false, 'message' => 'No submitted final assessment found']);
}

$cfg = internship_assessment_get($conn, 'final_assessment');
$cfg_q = $cfg['questions'] ?? [];
$questions = [];
$n = 1;
foreach ($cfg_q as $q) {
    if (!is_array($q)) {
        continue;
    }
    $questions[$n] = [
        'section' => (string)($q['section'] ?? 'General'),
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
if ($questions === []) {
    $fallback = internship_assessment_default_final()['questions'];
    foreach ($fallback as $q) {
        if (!is_array($q)) {
            continue;
        }
        $questions[$n] = [
            'section' => (string)($q['section'] ?? 'General'),
            'q' => (string)($q['question'] ?? ''),
            'options' => ['A' => (string)($q['A'] ?? ''), 'B' => (string)($q['B'] ?? ''), 'C' => (string)($q['C'] ?? ''), 'D' => (string)($q['D'] ?? '')],
            'ans' => strtoupper((string)($q['answer'] ?? 'A')),
        ];
        $n++;
    }
}

$answers = json_decode((string)($row['answers_json'] ?? '{}'), true);
if (!is_array($answers)) {
    $answers = [];
}

$bySection = [];
foreach ($questions as $num => $q) {
    $chosen = strtoupper(trim((string)($answers['q' . $num] ?? '')));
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

$sectionsOut = [];
foreach ($bySection as $title => $items) {
    $sectionsOut[] = ['title' => $title, 'items' => $items];
}

$score = $row['score'] !== null ? (int) $row['score'] : 0;
$totalQ = $row['total_questions'] !== null ? (int) $row['total_questions'] : count($questions);

$conn->close();
icad_send([
    'ok' => true,
    'assessment_title' => 'Final assessment',
    'intern_name' => (string)($intern['full_name'] ?? ''),
    'submitted_at' => (string)($row['submitted_at'] ?? ''),
    'score_label' => $score . ' / ' . $totalQ,
    'sections' => $sectionsOut,
    'subjective' => [],
]);

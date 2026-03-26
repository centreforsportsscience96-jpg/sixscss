<?php
/**
 * POST handler: validates intern feedback against the published form schema,
 * JSON-encodes answers, INSERT into intern_feedback_submissions.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_feedback_db.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
    session_write_close();
    header('Location: login.html');
    exit;
}

$reg_id = (int)($_SESSION['registration_id'] ?? 0);
if ($reg_id <= 0) {
    session_write_close();
    header('Location: intern_dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    session_write_close();
    header('Location: intern_internship_program.php#feedback');
    exit;
}

$form_id = (int)($_POST['form_id'] ?? 0);
if ($form_id <= 0) {
    session_write_close();
    header('Location: intern_internship_program.php?feedback=invalid#feedback');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    session_write_close();
    header('Location: intern_internship_program.php?feedback=error#feedback');
    exit;
}
$conn->set_charset('utf8mb4');

intern_feedback_ensure_tables($conn);

$st = $conn->prepare("SELECT id, questions_json FROM intern_feedback_forms WHERE id = ? AND is_published = 1 LIMIT 1");
$st->bind_param('i', $form_id);
$st->execute();
$res = $st->get_result();
$form = $res ? $res->fetch_assoc() : null;
$st->close();

if (!$form) {
    $conn->close();
    session_write_close();
    header('Location: intern_internship_program.php?feedback=closed#feedback');
    exit;
}

$elig = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' LIMIT 1");
$elig->bind_param('i', $reg_id);
$elig->execute();
if (!$elig->get_result()->fetch_assoc()) {
    $elig->close();
    $conn->close();
    session_write_close();
    header('Location: intern_internship_program.php?feedback=denied#feedback');
    exit;
}
$elig->close();

$questions = json_decode((string)($form['questions_json'] ?? '[]'), true);
if (!is_array($questions)) {
    $questions = [];
}

$dup = $conn->prepare("SELECT id FROM intern_feedback_submissions WHERE form_id = ? AND registration_id = ? LIMIT 1");
$dup->bind_param('ii', $form_id, $reg_id);
$dup->execute();
if ($dup->get_result()->fetch_assoc()) {
    $dup->close();
    $conn->close();
    session_write_close();
    header('Location: intern_internship_program.php?feedback=already#feedback');
    exit;
}
$dup->close();

$answers = [];
$raw = $_POST['answers'] ?? null;
if (!is_array($raw)) {
    $raw = [];
}

foreach ($questions as $q) {
    if (!is_array($q)) {
        continue;
    }
    $qid = (string)($q['id'] ?? '');
    if ($qid === '') {
        continue;
    }
    $type = (string)($q['type'] ?? 'short');
    $required = !empty($q['required']);

    if ($type === 'checkboxes') {
        $sel = isset($raw[$qid]) && is_array($raw[$qid]) ? $raw[$qid] : [];
        $clean = [];
        foreach ($sel as $v) {
            $clean[] = trim((string)$v);
        }
        if ($required && count($clean) === 0) {
            $conn->close();
            session_write_close();
            header('Location: intern_internship_program.php?feedback=required#feedback');
            exit;
        }
        $answers[$qid] = $clean;
    } elseif ($type === 'linear_scale') {
        $val = isset($raw[$qid]) ? trim((string)$raw[$qid]) : '';
        if ($required && $val === '') {
            $conn->close();
            session_write_close();
            header('Location: intern_internship_program.php?feedback=required#feedback');
            exit;
        }
        if ($val !== '' && !preg_match('/^[1-5]$/', $val)) {
            $conn->close();
            session_write_close();
            header('Location: intern_internship_program.php?feedback=invalid#feedback');
            exit;
        }
        $answers[$qid] = $val;
    } else {
        $val = isset($raw[$qid]) ? $raw[$qid] : '';
        if (is_array($val)) {
            $val = '';
        }
        $val = trim((string)$val);
        if ($required && $val === '') {
            $conn->close();
            session_write_close();
            header('Location: intern_internship_program.php?feedback=required#feedback');
            exit;
        }
        if ($type === 'multiple_choice') {
            $opts = $q['options'] ?? [];
            if (!is_array($opts)) {
                $opts = [];
            }
            if ($val !== '' && !in_array($val, $opts, true)) {
                $conn->close();
                session_write_close();
                header('Location: intern_internship_program.php?feedback=invalid#feedback');
                exit;
            }
        }
        $answers[$qid] = $val;
    }
}

$json = json_encode($answers, JSON_UNESCAPED_UNICODE);
if ($json === false) {
    $conn->close();
    session_write_close();
    header('Location: intern_internship_program.php?feedback=error#feedback');
    exit;
}

$ins = $conn->prepare("INSERT INTO intern_feedback_submissions (form_id, registration_id, answers_json) VALUES (?, ?, ?)");
$ins->bind_param('iis', $form_id, $reg_id, $json);
$ok = $ins->execute();
$dupErr = $ok ? false : ($conn->errno === 1062);
if (!$ok && !$dupErr) {
    $ins->close();
    $conn->close();
    session_write_close();
    header('Location: intern_internship_program.php?feedback=error#feedback');
    exit;
}
if (!$ok && $dupErr) {
    $ins->close();
    $conn->close();
    session_write_close();
    header('Location: intern_internship_program.php?feedback=already#feedback');
    exit;
}
$ins->close();
$conn->close();

session_write_close();
header('Location: intern_internship_program.php?feedback=ok#feedback');
exit;

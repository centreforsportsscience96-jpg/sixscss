<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
require_once __DIR__ . '/includes/report_edit_access.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$case_id = (int)($_POST['case_id'] ?? 0);
if ($case_id <= 0) {
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);
report_edit_ensure_tables($conn);
report_edit_ensure_specialist_free_edit_column($conn, 'biomech_cases');

$spec = biomech_resolve_specialist($conn, $user_id);
if (!$spec) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}
$staff_id = (int)$spec['staff_id'];
$dept = strtolower(trim((string)$spec['dept_name']));
if (strpos($dept, 'biomech') === false) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$c = $conn->prepare('SELECT id, athlete_id, specialist_free_edit_used FROM biomech_cases WHERE id = ? AND specialist_id = ? LIMIT 1');
$c->bind_param('ii', $case_id, $staff_id);
$c->execute();
$case = $c->get_result()->fetch_assoc();
$c->close();
if (!$case) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$biomech_has_grant = report_edit_has_active_grant($conn, $user_id, 'biomech_case', $case_id);
$biomech_free_used = (int) ($case['specialist_free_edit_used'] ?? 0);
if (!$biomech_has_grant && $biomech_free_used !== 0) {
    $conn->close();
    header('Location: biomech_report_view.php?case_id=' . $case_id);
    exit;
}

$athlete_summary = trim((string)($_POST['athlete_summary'] ?? ''));
$athlete_visuals = trim((string)($_POST['athlete_visuals'] ?? ''));
$coach_technique = trim((string)($_POST['coach_technique'] ?? ''));
$coach_notes = trim((string)($_POST['coach_notes'] ?? ''));
$tech_detail = trim((string)($_POST['tech_detailed'] ?? ''));
$tech_plan = trim((string)($_POST['tech_plan'] ?? ''));

$rid = 0;
$gr = $conn->prepare('SELECT id FROM biomech_reports WHERE case_id = ? ORDER BY created_at DESC LIMIT 1');
$gr->bind_param('i', $case_id);
$gr->execute();
$row = $gr->get_result()->fetch_assoc();
$gr->close();
if ($row) {
    $rid = (int)$row['id'];
}

if ($rid > 0) {
    $up = $conn->prepare('INSERT INTO biomech_reports (case_id, athlete_summary, athlete_visualization_links, coach_technique_interpretation, coach_notes_text, tech_detailed_interpretation, tech_actionable_training_plan, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
    $up->bind_param('issssss', $case_id, $athlete_summary, $athlete_visuals, $coach_technique, $coach_notes, $tech_detail, $tech_plan);
    $up->execute();
    $new_report_id = (int)$conn->insert_id;
    $up->close();
    biomech_attach_report_values_to_report($conn, $case_id, $new_report_id);
}

$conn->query('UPDATE biomech_cases SET specialist_free_edit_used = 1 WHERE id = ' . (int) $case_id);
if ($biomech_has_grant) {
    report_edit_consume_grant($conn, $user_id, 'biomech_case', $case_id);
}
$conn->close();

header('Location: biomech_report_view.php?case_id=' . $case_id);
exit;

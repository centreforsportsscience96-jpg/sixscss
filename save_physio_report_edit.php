<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$report_id = (int)($_POST['report_id'] ?? 0);
$report_json = trim((string)($_POST['report_json'] ?? ''));
$subjective = trim((string)($_POST['subjective_notes'] ?? ''));
$objective = trim((string)($_POST['objective_notes'] ?? ''));
$assessment = trim((string)($_POST['assessment'] ?? ''));
$plan = trim((string)($_POST['plan_treatment_done'] ?? ''));

if ($report_id <= 0) {
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
report_edit_ensure_tables($conn);
dept_session_ensure_report_department_column($conn, 'physio_session_reports');

$st = $conn->prepare("
    SELECT s.staff_id, COALESCE(d.name, s.department, '') AS dept_name
    FROM staff s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.id = ? AND u.role = 'Specialist'
    LIMIT 1
");
$st->bind_param('i', $user_id);
$st->execute();
$spec = $st->get_result()->fetch_assoc();
$st->close();
if (!$spec) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}
$staff_id = (int)($spec['staff_id'] ?? 0);
$physio_mapped = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('physio', (string) ($mapped_department['name'] ?? ''))) {
        $physio_mapped = true;
        break;
    }
}
if (!$physio_mapped && !dept_session_kind_matches_name('physio', (string) ($spec['dept_name'] ?? ''))) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$rq = $conn->prepare("
    SELECT pr.id, pr.case_id, pr.report_status, pr.appointment_id, pr.department_id, pc.athlete_id, pc.specialist_id
    FROM physio_session_reports pr
    INNER JOIN physio_cases pc ON pc.id = pr.case_id
    WHERE pr.id = ?
    LIMIT 1
");
$rq->bind_param('i', $report_id);
$rq->execute();
$report = $rq->get_result()->fetch_assoc();
$rq->close();
if (!$report || (int)$report['specialist_id'] !== $staff_id) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$report_department_id = (int) ($report['department_id'] ?? 0);
$report_department_name = '';
if ($report_department_id > 0) {
    $dpt = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
    if ($dpt) {
        $dpt->bind_param('i', $report_department_id);
        $dpt->execute();
        $drow = $dpt->get_result()->fetch_assoc();
        $dpt->close();
        $report_department_name = trim((string) ($drow['name'] ?? ''));
    }
}
if ($report_department_name === '') {
    [, $report_department_name] = dept_session_resolve_department($conn, (int) ($report['athlete_id'] ?? 0), $staff_id, (int) ($report['appointment_id'] ?? 0));
}
if ($report_department_name !== '' && !dept_session_kind_matches_name('physio', $report_department_name)) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

if (!report_edit_has_active_grant($conn, $user_id, 'physio_session_report', $report_id)) {
    $conn->close();
    header('Location: physio_report_view.php?report_id=' . $report_id);
    exit;
}

$up = $conn->prepare("UPDATE physio_session_reports SET subjective_notes = ?, objective_notes = ?, assessment = ?, plan_treatment_done = ?, report_json = ? WHERE id = ?");
$up->bind_param('sssssi', $subjective, $objective, $assessment, $plan, $report_json, $report_id);
$up->execute();
$up->close();

report_edit_consume_grant($conn, $user_id, 'physio_session_report', $report_id);
$conn->close();

header('Location: physio_report_view.php?report_id=' . $report_id);
exit;


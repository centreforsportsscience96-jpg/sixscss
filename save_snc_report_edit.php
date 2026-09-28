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
$report_payload_raw = trim((string)($_POST['report_payload'] ?? ''));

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
report_edit_ensure_specialist_free_edit_column($conn, 'snc_session_reports');
dept_session_ensure_report_department_column($conn, 'snc_session_reports');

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
$dept = strtolower(trim((string)($spec['dept_name'] ?? '')));
$is_snc_profile = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('snc', (string) ($mapped_department['name'] ?? ''))) {
        $is_snc_profile = true;
        break;
    }
}
$is_snc_profile = $is_snc_profile || dept_session_kind_matches_name('snc', $dept);

$rq = $conn->prepare('SELECT id, specialist_id, athlete_id, appointment_id, department_id, specialist_free_edit_used FROM snc_session_reports WHERE id = ? LIMIT 1');
$rq->bind_param('i', $report_id);
$rq->execute();
$row = $rq->get_result()->fetch_assoc();
$rq->close();
if (!$row || (int)$row['specialist_id'] !== $staff_id) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$report_department_id = (int) ($row['department_id'] ?? 0);
$report_department_name = '';
if ($report_department_id > 0) {
    $report_department_name = dept_session_department_name_by_id($conn, $report_department_id);
}
if ($report_department_name === '' && (int)($row['appointment_id'] ?? 0) > 0) {
    [, $report_department_name] = dept_session_appointment_department($conn, (int)($row['appointment_id'] ?? 0));
}
if ($report_department_name !== '' && !dept_session_kind_matches_name('snc', $report_department_name)) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$snc_has_grant = report_edit_has_active_grant($conn, $user_id, 'snc_session_report', $report_id);
$snc_free_used = (int) ($row['specialist_free_edit_used'] ?? 0);
if (!$snc_has_grant && $snc_free_used !== 0) {
    $conn->close();
    header('Location: snc_report_view.php?report_id=' . $report_id);
    exit;
}

$col_rp = $conn->query("SHOW COLUMNS FROM snc_session_reports LIKE 'report_payload'");
if (!$col_rp || $col_rp->num_rows === 0) {
    $conn->query('ALTER TABLE snc_session_reports ADD COLUMN report_payload LONGTEXT NULL DEFAULT NULL AFTER coach_notes');
}

$data = [];
if ($report_payload_raw !== '') {
    $data = json_decode($report_payload_raw, true);
    if (!is_array($data)) {
        $conn->close();
        header('Location: snc_report_view.php?report_id=' . $report_id);
        exit;
    }
}

$training_type = trim((string)($data['training_type'] ?? ''));
$duration_mins = (int)($data['duration_mins'] ?? 0);
$session_rpe = (int)($data['session_rpe'] ?? 0);
$session_load = (int)($data['session_load'] ?? 0);
$intensity = trim((string)($data['intensity'] ?? ''));
$coach_notes = trim((string)($data['coach_notes'] ?? ''));
$sleep_quality = (int)($data['sleep_quality'] ?? 0);
$fatigue_level = (int)($data['fatigue_level'] ?? 0);
$muscle_soreness = (int)($data['muscle_soreness'] ?? 0);

$allowed_types = ['Strength', 'Power', 'Agility', 'Speed', 'Endurance', 'Recovery'];
if (!in_array($training_type, $allowed_types, true) || $duration_mins < 1 || $duration_mins > 360
    || $session_rpe < 1 || $session_rpe > 10) {
    $conn->close();
    header('Location: snc_report_view.php?report_id=' . $report_id);
    exit;
}
$computed_load = $duration_mins * $session_rpe;
if ($session_load !== $computed_load) {
    $session_load = $computed_load;
}
foreach (['sleep_quality' => $sleep_quality, 'fatigue_level' => $fatigue_level, 'muscle_soreness' => $muscle_soreness] as $k => $v) {
    if ($v < 1 || $v > 10) {
        $conn->close();
        header('Location: snc_report_view.php?report_id=' . $report_id);
        exit;
    }
}
if (mb_strlen($intensity) > 80) {
    $intensity = mb_substr($intensity, 0, 80);
}

$perf = [];
$ex_names = $data['exercise_name'] ?? null;
if (is_array($ex_names)) {
    $sets = is_array($data['exercise_sets'] ?? null) ? $data['exercise_sets'] : [];
    $reps = is_array($data['exercise_reps'] ?? null) ? $data['exercise_reps'] : [];
    $loads = is_array($data['exercise_load'] ?? null) ? $data['exercise_load'] : [];
    $rests = is_array($data['exercise_rest'] ?? null) ? $data['exercise_rest'] : [];
    $times = is_array($data['exercise_time'] ?? null) ? $data['exercise_time'] : [];
    $distances = is_array($data['exercise_distance'] ?? null) ? $data['exercise_distance'] : [];
    $exercises = [];
    $exercise_log_rows = [];
    foreach ($ex_names as $i => $nm) {
        $nm = trim((string)$nm);
        if ($nm === '') {
            continue;
        }
        $repsValue = max(0, min(30, (int)($reps[$i] ?? 0)));
        $time = trim((string)($times[$i] ?? ''));
        $distance = trim((string)($distances[$i] ?? ''));
        $exercise_log_rows[] = [
            'exercise_name' => $nm,
            'sets' => (int)($sets[$i] ?? 0),
            'reps' => $repsValue,
            'load' => trim((string)($loads[$i] ?? '')),
            'rest' => (int)($rests[$i] ?? 0),
            'time' => $time,
            'distance' => $distance,
        ];
        $exercises[] = [
            'name' => $nm,
            'sets' => (int)($sets[$i] ?? 0),
            'reps' => $repsValue,
            'load' => trim((string)($loads[$i] ?? '')),
            'rest' => (int)($rests[$i] ?? 0),
            'time' => $time,
            'distance' => $distance,
        ];
    }
    if ($exercises !== []) {
        $perf['exercises'] = $exercises;
    }
}
$performance_metrics = json_encode($perf, JSON_UNESCAPED_UNICODE);
$exercise_log = json_encode($exercise_log_rows ?? [], JSON_UNESCAPED_UNICODE);
if ($performance_metrics === false) {
    $performance_metrics = '{}';
}
if ($exercise_log === false) {
    $exercise_log = '[]';
}

$report_payload_db = $report_payload_raw !== '' ? $report_payload_raw : null;

$up = $conn->prepare('
    UPDATE snc_session_reports SET
        training_type = ?, duration_mins = ?, intensity = ?, session_rpe = ?, session_load = ?,
        performance_metrics = ?, exercise_log = ?, sleep_quality = ?, fatigue_level = ?, muscle_soreness = ?,
        coach_notes = ?, report_payload = ?, specialist_free_edit_used = 1
    WHERE id = ?
');
$up->bind_param(
    'sisiissiiissi',
    $training_type,
    $duration_mins,
    $intensity,
    $session_rpe,
    $session_load,
    $performance_metrics,
    $exercise_log,
    $sleep_quality,
    $fatigue_level,
    $muscle_soreness,
    $coach_notes,
    $report_payload_db,
    $report_id
);
if (!$up->execute()) {
    $up->close();
    $conn->close();
    header('Location: snc_report_view.php?report_id=' . $report_id);
    exit;
}
$up->close();

if ($snc_has_grant) {
    report_edit_consume_grant($conn, $user_id, 'snc_session_report', $report_id);
}
$conn->close();

header('Location: snc_report_view.php?report_id=' . $report_id);
exit;

<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

header('Content-Type: application/json; charset=utf-8');

function snc_import_json(array $payload): void
{
    echo json_encode($payload);
    exit;
}

function snc_import_first_non_empty(array $row, array $keys, $default = '')
{
    foreach ($keys as $key) {
        if (!array_key_exists($key, $row)) {
            continue;
        }
        $value = $row[$key];
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === '' || $value === null) {
            continue;
        }
        return $value;
    }
    return $default;
}

function snc_import_to_float($value): float
{
    if (is_string($value)) {
        $value = trim(str_replace(',', '', $value));
    }
    return is_numeric($value) ? (float) $value : 0.0;
}

function snc_import_to_int($value): int
{
    return (int) round(snc_import_to_float($value));
}

function snc_import_is_row_empty(array $row): bool
{
    foreach ($row as $value) {
        if (is_array($value)) {
            if (!snc_import_is_row_empty($value)) {
                return false;
            }
            continue;
        }
        if (is_string($value) && trim($value) !== '') {
            return false;
        }
        if (!is_string($value) && $value !== null && $value !== '') {
            return false;
        }
    }
    return true;
}

function snc_import_split_list($value): array
{
    if (is_array($value)) {
        return array_values(array_map(static function ($v) {
            return trim((string) $v);
        }, $value));
    }
    $text = trim((string) $value);
    if ($text === '') {
        return [];
    }
    return array_values(array_filter(array_map('trim', preg_split('/\\r\\n|\\r|\\n|\\||;|,/', $text) ?: []), static function ($item) {
        return $item !== '';
    }));
}

function snc_import_assoc_pick(array $source, array $keys, string $default = ''): string
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $source)) {
            return trim((string) $source[$key]);
        }
    }

    $normalized = [];
    foreach ($source as $source_key => $source_value) {
        $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', (string) $source_key));
        $normalized[$nk] = $source_value;
    }

    foreach ($keys as $key) {
        $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', $key));
        if (array_key_exists($nk, $normalized)) {
            return trim((string) $normalized[$nk]);
        }
    }

    return $default;
}

function snc_import_row_pick_first_non_empty(array $row, array $keys, $default = '')
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $row)) {
            $value = $row[$key];
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($value !== '' && $value !== null) {
                return $value;
            }
        }
    }

    $normalized = [];
    foreach ($row as $source_key => $source_value) {
        $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', (string) $source_key));
        if ($nk !== '') {
            $normalized[$nk] = $source_value;
        }
    }

    foreach ($keys as $key) {
        $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', $key));
        if (!array_key_exists($nk, $normalized)) {
            continue;
        }
        $value = $normalized[$nk];
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value !== '' && $value !== null) {
            return $value;
        }
    }

    return $default;
}

function snc_import_decode_json_variants(string $raw)
{
    $candidates = [];
    $base = trim($raw);
    if ($base === '') {
        return null;
    }

    $candidates[] = $base;
    $candidates[] = ltrim($base, "'\xEF\xBB\xBF");
    $candidates[] = stripslashes($base);
    $candidates[] = str_replace('""', '"', $base);

    if (strlen($base) >= 2 && $base[0] === '"' && substr($base, -1) === '"') {
        $unquoted = substr($base, 1, -1);
        $unquoted = str_replace(['\\"', '""'], ['"', '"'], $unquoted);
        $candidates[] = $unquoted;
        $candidates[] = stripslashes($unquoted);
    }

    foreach ($candidates as $candidate) {
        $decoded = json_decode((string) $candidate, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            continue;
        }
        if (is_string($decoded)) {
            $decoded2 = json_decode($decoded, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded2;
            }
        }
        return $decoded;
    }

    return null;
}

function snc_import_extract_exercises(array $row): array
{
    $raw = snc_import_row_pick_first_non_empty($row, ['exercise_log', 'exercise log', 'exercises', 'Exercises', 'exerciseData', 'ExerciseData'], []);

    if (is_string($raw)) {
        $decoded = snc_import_decode_json_variants($raw);
        if ($decoded !== null) {
            $raw = $decoded;
        }
    }

    if (is_array($raw) && isset($raw['exercises']) && is_array($raw['exercises'])) {
        $raw = $raw['exercises'];
    }

    $exercise_rows = [];
    if (is_array($raw)) {
        if (array_keys($raw) !== range(0, count($raw) - 1)) {
            $raw = [$raw];
        }
        foreach ($raw as $item) {
            if (is_string($item)) {
                $decoded_item = snc_import_decode_json_variants($item);
                if (is_array($decoded_item)) {
                    $item = $decoded_item;
                }
            }
            if (!is_array($item)) {
                continue;
            }
            $name = snc_import_assoc_pick($item, ['exercise_name', 'exerciseName', 'name', 'exercise', 'exercise_name1']);
            if ($name === '') {
                continue;
            }
            $exercise_rows[] = [
                'exercise_name' => $name,
                'sets' => snc_import_assoc_pick($item, ['sets', 'set', 'set_count']),
                'reps' => snc_import_assoc_pick($item, ['reps', 'rep', 'repetitions']),
                'load' => snc_import_assoc_pick($item, ['load', 'load_kg', 'loadKg', 'weight', 'weight_kg']),
                'rest' => snc_import_assoc_pick($item, ['rest', 'rest_sec', 'restSec', 'rest_seconds']),
                'time' => snc_import_assoc_pick($item, ['time', 'time_seconds', 'time_sec', 'duration']),
                'distance' => snc_import_assoc_pick($item, ['distance', 'distance_m', 'distance_meters'])
            ];
        }
    }

    if (!empty($exercise_rows)) {
        return $exercise_rows;
    }

    $name_list = snc_import_split_list(snc_import_first_non_empty($row, ['exercise_name', 'exercise_names', 'Exercise Name', 'ExerciseName'], ''));
    $sets_list = snc_import_split_list(snc_import_first_non_empty($row, ['exercise_sets', 'sets', 'Exercise Sets', 'ExerciseSets'], ''));
    $reps_list = snc_import_split_list(snc_import_first_non_empty($row, ['exercise_reps', 'reps', 'Exercise Reps', 'ExerciseReps'], ''));
    $load_list = snc_import_split_list(snc_import_first_non_empty($row, ['exercise_load', 'load', 'Exercise Load', 'ExerciseLoad', 'load_kg'], ''));
    $rest_list = snc_import_split_list(snc_import_first_non_empty($row, ['exercise_rest', 'rest', 'Exercise Rest', 'ExerciseRest'], ''));
    $time_list = snc_import_split_list(snc_import_first_non_empty($row, ['exercise_time', 'Exercise Time', 'ExerciseTime'], ''));
    $distance_list = snc_import_split_list(snc_import_first_non_empty($row, ['exercise_distance', 'Exercise Distance', 'ExerciseDistance'], ''));

    $max = max(count($name_list), count($sets_list), count($reps_list), count($load_list), count($rest_list), count($time_list), count($distance_list));
    if ($max > 0) {
        for ($i = 0; $i < $max; $i++) {
            $name = trim((string) ($name_list[$i] ?? ''));
            if ($name === '') {
                continue;
            }
            $exercise_rows[] = [
                'exercise_name' => $name,
                'sets' => trim((string) ($sets_list[$i] ?? '')),
                'reps' => trim((string) ($reps_list[$i] ?? '')),
                'load' => trim((string) ($load_list[$i] ?? '')),
                'rest' => trim((string) ($rest_list[$i] ?? '')),
                'time' => trim((string) ($time_list[$i] ?? '')),
                'distance' => trim((string) ($distance_list[$i] ?? ''))
            ];
        }
    }

    if (!empty($exercise_rows)) {
        return $exercise_rows;
    }

    $indexed = [];
    foreach ($row as $key => $value) {
        $key_norm = strtolower((string) $key);
        $key_norm = preg_replace('/[^a-z0-9]+/', '_', $key_norm);
        if (!is_string($key_norm)) {
            continue;
        }

        if (!preg_match('/^(?:exercise|ex)_?(\\d+)_?(name|sets|reps|load|rest|time|distance)$/', $key_norm, $m)) {
            continue;
        }

        $idx = (int) $m[1];
        $field = $m[2];
        if (!isset($indexed[$idx])) {
            $indexed[$idx] = [];
        }
        $indexed[$idx][$field] = trim((string) $value);
    }

    if (!empty($indexed)) {
        ksort($indexed);
        foreach ($indexed as $entry) {
            $name = trim((string) ($entry['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $exercise_rows[] = [
                'exercise_name' => $name,
                'sets' => trim((string) ($entry['sets'] ?? '')),
                'reps' => trim((string) ($entry['reps'] ?? '')),
                'load' => trim((string) ($entry['load'] ?? '')),
                'rest' => trim((string) ($entry['rest'] ?? '')),
                'time' => trim((string) ($entry['time'] ?? '')),
                'distance' => trim((string) ($entry['distance'] ?? ''))
            ];
        }
    }

    return $exercise_rows;
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    snc_import_json(['ok' => false, 'message' => 'Unauthorized']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    snc_import_json(['ok' => false, 'message' => 'Invalid method']);
}

$body = file_get_contents('php://input');
$payload = json_decode($body, true);
if (!is_array($payload)) {
    snc_import_json(['ok' => false, 'message' => 'Invalid JSON payload.']);
}

$rows = $payload['rows'] ?? [];
$registration_id = (int) ($payload['registration_id'] ?? 0);
$appointment_id = (int) ($payload['appointment_id'] ?? 0);
$user_id = (int) ($_SESSION['user_id'] ?? 0);

if ($registration_id <= 0) {
    snc_import_json(['ok' => false, 'message' => 'Missing athlete registration.']);
}
if (!is_array($rows) || count($rows) === 0) {
    snc_import_json(['ok' => false, 'message' => 'No rows found in import file.']);
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    snc_import_json(['ok' => false, 'message' => 'Database error.']);
}
$conn->set_charset('utf8mb4');
dept_session_ensure_report_department_column($conn, 'snc_session_reports');

$st = $conn->prepare("\n    SELECT s.staff_id, COALESCE(d.name, s.department, '') AS dept_name\n    FROM staff s\n    INNER JOIN users u ON u.id = s.user_id\n    LEFT JOIN departments d ON d.id = u.department_id\n    WHERE u.id = ? AND u.role = 'Specialist'\n    LIMIT 1\n");
$st->bind_param('i', $user_id);
$st->execute();
$specialist = $st->get_result()->fetch_assoc();
$st->close();
if (!$specialist) {
    $conn->close();
    snc_import_json(['ok' => false, 'message' => 'Specialist profile not found.']);
}

$staff_id = (int) ($specialist['staff_id'] ?? 0);
$dept_name = strtolower(trim((string) ($specialist['dept_name'] ?? '')));
$is_snc = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('snc', (string) ($mapped_department['name'] ?? ''))) {
        $is_snc = true;
        break;
    }
}
$is_snc = $is_snc || dept_session_kind_matches_name('snc', $dept_name);
if (!$is_snc) {
    $conn->close();
    snc_import_json(['ok' => false, 'message' => 'Only Strength & Conditioning specialists can import this report.']);
}

// Session-based authorization (import should not depend on current registrations allotment).
$ok_session = false;
$session_department_id = 0;
$session_department_name = '';
if ($appointment_id > 0) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'snc');
}
if (!$ok_session) {
    $ath_tmp = null;
    $cand = $conn->prepare("SELECT appointment_date, appointment_time FROM registrations WHERE id = ? LIMIT 1");
    if ($cand) {
        $cand->bind_param('i', $registration_id);
        $cand->execute();
        $ath_tmp = $cand->get_result()->fetch_assoc() ?: null;
        $cand->close();
    }
    $d = trim((string)($ath_tmp['appointment_date'] ?? ''));
    $t = trim((string)($ath_tmp['appointment_time'] ?? ''));
    if ($d !== '' && $t !== '') {
        [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_allocation_kind($conn, $registration_id, $staff_id, $d, $t, 'snc');
    }
}
if (!$ok_session || ($session_department_id > 0 && !dept_session_kind_matches_name('snc', $session_department_name))) {
    $conn->close();
    snc_import_json(['ok' => false, 'message' => 'This active session is not assigned under Strength & Conditioning.']);
}

$apt_id_nullable = $appointment_id > 0 ? $appointment_id : null;

$ins = $conn->prepare("\n    INSERT INTO snc_session_reports\n    (appointment_id, athlete_id, specialist_id, report_date, total_duration_hours, session_load, sleep_duration,\n     sleep_quality, stress_level, muscle_soreness, acute_workload, chronic_workload, acwr_ratio, deep_squat, pushup,\n     fms_score, match_dates, skill_training_data, sc_training_data, exercise_log, upper_body_screening, lower_body_screening,\n     stability_screening, report_payload, department_id, training_type, duration_mins, session_rpe, intensity, fatigue_level,\n     coach_notes, performance_metrics, created_at)\n    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())\n");

if (!$ins) {
    $conn->close();
    snc_import_json(['ok' => false, 'message' => 'Import preparation failed: ' . $conn->error]);
}

$inserted = 0;
$skipped = 0;

foreach ($rows as $row) {
    if (!is_array($row)) {
        $skipped++;
        continue;
    }
    if (snc_import_is_row_empty($row)) {
        continue;
    }

    $report_date_raw = snc_import_first_non_empty($row, ['assessmentDate', 'reportDate', 'ReportDate', 'date', 'Date'], date('Y-m-d'));
    $report_date_ts = strtotime((string) $report_date_raw);
    $report_date = $report_date_ts ? date('Y-m-d', $report_date_ts) : date('Y-m-d');

    $duration_mins = snc_import_to_int(snc_import_first_non_empty($row, ['duration_mins', 'DurationMins', 'Duration', 'duration', 'scDurationMins'], 0));
    if ($duration_mins <= 0) {
        $hours_guess = snc_import_to_float(snc_import_first_non_empty($row, ['scDuration', 'sc_duration', 'DurationHours', 'duration_hours', 'sc_duration_hours'], 0));
        if ($hours_guess > 0) {
            $duration_mins = (int) round($hours_guess * 60);
        }
    }
    if ($duration_mins <= 0) {
        $duration_mins = 1;
    }
    if ($duration_mins > 360) {
        $duration_mins = 360;
    }
    $total_duration_hours = $duration_mins / 60;

    $session_rpe = snc_import_to_int(snc_import_first_non_empty($row, ['session_rpe', 'SessionRPE', 'RPE', 'rpe', 'scPRPEPerceived', 'sc_prpe'], 0));
    if ($session_rpe < 0) {
        $session_rpe = 0;
    }
    if ($session_rpe > 10) {
        $session_rpe = 10;
    }

    $session_load = snc_import_to_float(snc_import_first_non_empty($row, ['session_load', 'SessionLoad', 'Workload', 'dailyWorkload'], 0));
    if ($session_load <= 0 && $session_rpe > 0 && $duration_mins > 0) {
        $session_load = (float) ($duration_mins * $session_rpe);
    }

    $sleep_duration = snc_import_to_float(snc_import_first_non_empty($row, ['sleep_duration', 'sleepDuration'], 0));
    $sleep_quality = snc_import_to_int(snc_import_first_non_empty($row, ['sleep_quality', 'sleepQuality'], 0));
    $stress_level = snc_import_to_int(snc_import_first_non_empty($row, ['stress_level', 'stressLevel', 'fatigue_level', 'fatigueLevel'], 0));
    $muscle_soreness = snc_import_to_int(snc_import_first_non_empty($row, ['muscle_soreness', 'muscleSoreness', 'soreness'], 0));

    $acute_workload = snc_import_to_float(snc_import_first_non_empty($row, ['acute_workload', 'acuteLoad', 'acwr_acute'], 0));
    $chronic_workload = snc_import_to_float(snc_import_first_non_empty($row, ['chronic_workload', 'chronicLoad', 'acwr_chronic'], 0));
    $acwr_ratio = snc_import_to_float(snc_import_first_non_empty($row, ['acwr_ratio', 'acwr', 'ACWR', 'acwrRatio'], 0));

    $training_type = trim((string) snc_import_first_non_empty($row, ['training_type', 'TrainingType', 'sc_training_type', 'scType', 'Type'], 'S&C Session'));
    if ($training_type === '') {
        $training_type = 'S&C Session';
    }
    $intensity = trim((string) snc_import_first_non_empty($row, ['intensity', 'Intensity'], ''));
    $coach_notes = trim((string) snc_import_first_non_empty($row, ['coach_notes', 'coachNotes', 'notes', 'Notes'], ''));

    $exercises_raw = snc_import_extract_exercises($row);

    $exercise_log = json_encode($exercises_raw, JSON_UNESCAPED_UNICODE);
    $performance_metrics = json_encode(['exercises' => $exercises_raw], JSON_UNESCAPED_UNICODE);

    $deep_squat = '';
    $pushup = '';
    $fms_score = '';
    $match_dates_list = snc_import_split_list(snc_import_first_non_empty($row, ['match_dates', 'matchDates', 'MatchDates'], ''));
    $match_dates = !empty($match_dates_list) ? json_encode($match_dates_list, JSON_UNESCAPED_UNICODE) : null;

    $skill_training_data_arr = [
        'type' => (string) snc_import_first_non_empty($row, ['skill_training_type', 'skillType'], ''),
        'duration' => (string) snc_import_first_non_empty($row, ['skill_duration_hours', 'skillDuration'], ''),
        'rpe_planned' => (string) snc_import_first_non_empty($row, ['skill_rpe_planned', 'skillRpePlanned'], ''),
        'rpe_perceived' => (string) snc_import_first_non_empty($row, ['skill_prpe', 'skillPRPEPerceived'], '')
    ];
    $skill_training_data = null;
    if (implode('', $skill_training_data_arr) !== '') {
        $skill_training_data = json_encode($skill_training_data_arr, JSON_UNESCAPED_UNICODE);
    }

    $sc_training_data_arr = [
        'type' => (string) snc_import_first_non_empty($row, ['sc_training_type', 'scType', 'Type'], ''),
        'duration' => (string) snc_import_first_non_empty($row, ['sc_duration_hours', 'scDuration', 'duration_hours'], ''),
        'rpe_planned' => (string) snc_import_first_non_empty($row, ['sc_rpe_planned', 'scRPEPlanned'], ''),
        'rpe_perceived' => (string) snc_import_first_non_empty($row, ['sc_prpe', 'scPRPEPerceived', 'session_rpe'], '')
    ];
    $sc_training_data = null;
    if (implode('', $sc_training_data_arr) !== '') {
        $sc_training_data = json_encode($sc_training_data_arr, JSON_UNESCAPED_UNICODE);
    }
    $upper_body_screening = null;
    $lower_body_screening = null;
    $stability_screening = null;

    $report_payload = $row;
    $report_payload['import_source'] = 'excel';
    $report_payload_db = json_encode($report_payload, JSON_UNESCAPED_UNICODE);
    $fatigue_level = $stress_level;

    $ins->bind_param(
        'iiisdddiiidddsssssssssssisiisiss',
        $apt_id_nullable,
        $registration_id,
        $staff_id,
        $report_date,
        $total_duration_hours,
        $session_load,
        $sleep_duration,
        $sleep_quality,
        $stress_level,
        $muscle_soreness,
        $acute_workload,
        $chronic_workload,
        $acwr_ratio,
        $deep_squat,
        $pushup,
        $fms_score,
        $match_dates,
        $skill_training_data,
        $sc_training_data,
        $exercise_log,
        $upper_body_screening,
        $lower_body_screening,
        $stability_screening,
        $report_payload_db,
        $session_department_id,
        $training_type,
        $duration_mins,
        $session_rpe,
        $intensity,
        $fatigue_level,
        $coach_notes,
        $performance_metrics
    );

    if ($ins->execute()) {
        $inserted++;
    } else {
        $skipped++;
    }
}

$ins->close();
$conn->close();

if ($inserted <= 0) {
    snc_import_json(['ok' => false, 'message' => 'No rows were imported.', 'inserted' => 0, 'skipped' => $skipped]);
}

snc_import_json([
    'ok' => true,
    'message' => 'Imported ' . $inserted . ' report(s).',
    'inserted' => $inserted,
    'skipped' => $skipped,
    'total' => count($rows)
]);

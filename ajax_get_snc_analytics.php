<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json');

function snc_parse_timeline_date($value): ?string
{
    if ($value === null) {
        return null;
    }

    if (is_numeric($value)) {
        $serial = (float) $value;
        if ($serial > 20000 && $serial < 80000) {
            $unix = (int) round(($serial - 25569) * 86400);
            if ($unix > 0) {
                return gmdate('Y-m-d', $unix);
            }
        }
    }

    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }

    if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})$/', $raw, $m)) {
        $day = (int) $m[1];
        $month = (int) $m[2];
        $year = (int) $m[3];
        if ($year < 100) {
            $year += 2000;
        }
        if (checkdate($month, $day, $year)) {
            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }
    }

    $ts = strtotime($raw);
    if ($ts === false) {
        return null;
    }
    return date('Y-m-d', $ts);
}

function snc_extract_payload_assessment_date($report_payload): ?string
{
    if (!is_string($report_payload) || trim($report_payload) === '') {
        return null;
    }

    $payload = json_decode($report_payload, true);
    if (!is_array($payload)) {
        return null;
    }

    foreach (['assessmentDate', 'assessment_date', 'reportDate', 'ReportDate', 'date', 'Date'] as $key) {
        if (!array_key_exists($key, $payload)) {
            continue;
        }
        $parsed = snc_parse_timeline_date($payload[$key]);
        if ($parsed !== null) {
            return $parsed;
        }
    }

    return null;
}

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$athlete_id = (int)($_GET['athlete_id'] ?? 0);
if ($athlete_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid Athlete ID']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'DB Connection failed']);
    exit;
}

// Fetch ALL historical S&C sessions for this athlete, across every specialist who has ever seen
// them — not just the current viewer's own reports. Matches the same "full history" scoping used
// by the Reports history sidebar on this page: any specialist authorized to view this athlete sees
// the complete workload/progress picture, since a different specialist's earlier sessions are just
// as relevant to ACWR/strength-progression trends as the current viewer's own.
$query = "
    SELECT id, report_date, created_at, session_load, session_rpe, performance_metrics, exercise_log, report_payload,
           COALESCE(training_type, 'S&C Session') AS training_type,
           COALESCE(duration_mins, ROUND(total_duration_hours * 60)) AS duration_mins,
           sleep_quality, stress_level, muscle_soreness, coach_notes
    FROM snc_session_reports
    WHERE athlete_id = ?
    ORDER BY COALESCE(report_date, DATE(created_at)) ASC, created_at ASC, id ASC
";

$stmt = $conn->prepare($query);
$stmt->bind_param('i', $athlete_id);
$stmt->execute();
$result = $stmt->get_result();

$raw_data = [];
while ($row = $result->fetch_assoc()) {
    $session_date = snc_extract_payload_assessment_date((string)($row['report_payload'] ?? ''));
    if ($session_date === null) {
        $session_date = snc_parse_timeline_date($row['report_date'] ?? null);
    }
    if ($session_date === null) {
        $session_date = snc_parse_timeline_date($row['created_at'] ?? null);
    }
    if ($session_date === null) {
        $session_date = date('Y-m-d');
    }

    $duration_mins = (int)($row['duration_mins'] ?? 0);
    if ($duration_mins < 0) {
        $duration_mins = 0;
    }

    $session_load = (float)($row['session_load'] ?? 0);
    $session_rpe = (float)($row['session_rpe'] ?? 0);
    if ($session_rpe <= 0 && $duration_mins > 0 && $session_load > 0) {
        $session_rpe = round($session_load / $duration_mins, 1);
    }

    $performance = json_decode((string)($row['performance_metrics'] ?? '[]'), true);
    if (!is_array($performance)) {
        $performance = [];
    }
    if (empty($performance['exercises'])) {
        $decoded_log = json_decode((string)($row['exercise_log'] ?? '[]'), true);
        if (is_array($decoded_log)) {
            $performance['exercises'] = array_map(static function ($exercise) {
                if (!is_array($exercise)) {
                    return ['exercise_name' => 'Exercise'];
                }
                return [
                    'exercise_name' => (string)($exercise['exercise_name'] ?? $exercise['name'] ?? 'Exercise'),
                    'sets' => (string)($exercise['sets'] ?? ''),
                    'reps' => (string)($exercise['reps'] ?? ''),
                    'load' => (string)($exercise['load'] ?? $exercise['load_kg'] ?? ''),
                    'rest' => (string)($exercise['rest'] ?? $exercise['rest_sec'] ?? '')
                ];
            }, $decoded_log);
        }
    }

    $raw_data[] = [
        'date' => $session_date,
        'timestamp' => strtotime($session_date),
        'load' => $session_load,
        'rpe' => $session_rpe,
        'duration_mins' => $duration_mins,
        'sleep_quality' => (int)($row['sleep_quality'] ?? 0),
        'stress_level' => (int)($row['stress_level'] ?? 0),
        'muscle_soreness' => (int)($row['muscle_soreness'] ?? 0),
        'coach_notes' => (string)($row['coach_notes'] ?? ''),
        'training_type' => (string)($row['training_type'] ?? 'S&C Session'),
        'performance' => $performance
    ];
}

usort($raw_data, static function ($a, $b) {
    $at = (int) ($a['timestamp'] ?? 0);
    $bt = (int) ($b['timestamp'] ?? 0);
    if ($at === $bt) {
        return strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? ''));
    }
    return $at <=> $bt;
});
$stmt->close();
$conn->close();

// Calculate ACWR (Moving Averages) - Server Side
$history = [];
foreach ($raw_data as $i => $current) {
    $current_ts = $current['timestamp'];
    
    // Acute (Last 7 days)
    $acute_sum = 0;
    // Chronic (Last 28 days)
    $chronic_sum = 0;

    foreach ($raw_data as $prev) {
        $diff_days = ($current_ts - $prev['timestamp']) / 86400;
        if ($diff_days >= 0 && $diff_days < 7) {
            $acute_sum += $prev['load'];
        }
        if ($diff_days >= 0 && $diff_days < 28) {
            $chronic_sum += $prev['load'];
        }
    }

    $acute_avg = $acute_sum / 7;
    $chronic_avg = $chronic_sum / 28;
    $acwr = ($chronic_avg > 0) ? round($acute_avg / $chronic_avg, 2) : 0;

    $history[] = [
        'date' => $current['date'],
        'session_load' => round((float)$current['load'], 1),
        'duration_mins' => (int)$current['duration_mins'],
        'sleep_quality' => (int)$current['sleep_quality'],
        'stress_level' => (int)$current['stress_level'],
        'muscle_soreness' => (int)$current['muscle_soreness'],
        'coach_notes' => (string)$current['coach_notes'],
        'acute_load' => round($acute_avg, 1),
        'chronic_load' => round($chronic_avg, 1),
        'acwr' => $acwr,
        'session_rpe' => $current['rpe'],
        'training_type' => $current['training_type'],
        'performance' => $current['performance']
    ];
}

echo json_encode([
    'ok' => true,
    'history' => $history
]);

<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$athlete_id = (int)($_GET['athlete_id'] ?? 0);
$specialist_id = (int)($_GET['specialist_id'] ?? 0);
if ($athlete_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid Athlete ID']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'DB Connection failed']);
    exit;
}

// Fetch all historical S&C sessions for this athlete
$query = "
    SELECT created_at, session_load, session_rpe, performance_metrics, training_type,
           total_duration_hours AS duration_mins, sleep_quality, stress_level, muscle_soreness, coach_notes
    FROM snc_session_reports
    WHERE athlete_id = ?
";

if ($specialist_id > 0) {
    $query .= " AND specialist_id = ?";
}

$query .= " ORDER BY created_at ASC";

$stmt = $conn->prepare($query);
if ($specialist_id > 0) {
    $stmt->bind_param('ii', $athlete_id, $specialist_id);
} else {
    $stmt->bind_param('i', $athlete_id);
}
$stmt->execute();
$result = $stmt->get_result();

$raw_data = [];
while ($row = $result->fetch_assoc()) {
    $raw_data[] = [
        'date' => date('Y-m-d', strtotime($row['created_at'])),
        'timestamp' => strtotime($row['created_at']),
        'load' => (float)$row['session_load'],
        'rpe' => (float)$row['session_rpe'],
        'duration_mins' => (int)($row['duration_mins'] ?? 0),
        'sleep_quality' => (int)($row['sleep_quality'] ?? 0),
        'stress_level' => (int)($row['stress_level'] ?? 0),
        'muscle_soreness' => (int)($row['muscle_soreness'] ?? 0),
        'coach_notes' => (string)($row['coach_notes'] ?? ''),
        'training_type' => $row['training_type'],
        'performance' => json_decode($row['performance_metrics'] ?? '[]', true)
    ];
}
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

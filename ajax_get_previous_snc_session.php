<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$athlete_id = (int) ($_GET['athlete_id'] ?? 0);

if ($athlete_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Valid athlete ID is required.']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error.']);
    exit;
}
$conn->set_charset('utf8mb4');

$user_id = (int) $_SESSION['user_id'];
$st = $conn->prepare("
    SELECT s.staff_id, s.full_name
    FROM staff s INNER JOIN users u ON u.id = s.user_id
    WHERE u.id = ? AND u.role = 'Specialist' LIMIT 1
");
$st->bind_param("i", $user_id);
$st->execute();
$specialist = $st->get_result()->fetch_assoc();
$st->close();

if (!$specialist) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Specialist profile not found.']);
    exit;
}

$staff_id = (int) $specialist['staff_id'];

// Get the latest session
$hq = $conn->prepare("
    SELECT * FROM snc_session_reports 
    WHERE athlete_id = ? AND specialist_id = ?
    ORDER BY created_at DESC LIMIT 1
");
$hq->bind_param("ii", $athlete_id, $staff_id);
$hq->execute();
$report = $hq->get_result()->fetch_assoc();
$hq->close();

$conn->close();

if (!$report) {
    echo json_encode(['ok' => false, 'message' => 'No previous session found.', 'data' => null]);
    exit;
}

// Map database fields to the user expected data model for import
$exercisesRaw = json_decode((string) $report['exercise_log'], true);
$exercises = is_array($exercisesRaw) ? $exercisesRaw : [];

// If there is any stored complex payload, merge/use it
$payloadData = [];
if (!empty($report['report_payload'])) {
    $decodedPayload = json_decode((string) $report['report_payload'], true);
    if (is_array($decodedPayload)) {
        $payloadData = $decodedPayload;
    }
}

// Prepare mapped data output
$outputData = [
    'Report Number' => $report['id'],
    'assessmentDate' => $report['report_date'],
    'competitionLevel' => $payloadData['competitionLevel'] ?? '',
    'dailyWorkload' => $report['session_load'],
    'dominantSide' => $payloadData['dominantSide'] ?? '',
    'exercises' => $exercises,
    'patientName' => '', // Normally derived from UI registration context
    'scDuration' => $report['duration_mins'] ?? ($report['total_duration_hours'] * 60),
    'scPRPEPerceived' => $report['session_rpe'] ?? $payloadData['scPRPEPerceived'] ?? '',
    'scRPEPlanned' => $payloadData['scRPEPlanned'] ?? '',
    'scType' => $report['training_type'] ?? '',
    'seasonPhase' => $payloadData['seasonPhase'] ?? '',
    'sports' => $payloadData['sports'] ?? '',
    'therapistName' => $specialist['full_name'],
    'trainingAge' => $payloadData['trainingAge'] ?? '',
    'updatedAt' => $report['created_at'],
    'updatedBy' => $specialist['full_name'],
    'uploadedPdfUrl' => $payloadData['uploadedPdfUrl'] ?? '',

    // Additional mapping for easy JS population directly aligned with form field names
    '_nativeMap' => [
        'snc-duration-mins' => $report['duration_mins'] ?? ($report['total_duration_hours'] * 60),
        'snc-session-rpe' => $report['session_rpe'] ?? '',
        'snc-session-load' => $report['session_load'] ?? '',
        'wellness-sleep-duration' => $report['sleep_duration'] ?? '',
        'wellness-sleep-quality' => $report['sleep_quality'] ?? '',
        'wellness-stress-level' => $report['stress_level'] ?? '',
        'wellness-soreness' => $report['muscle_soreness'] ?? '',
        'sc_training_type' => $report['training_type'] ?? ''
    ]
];

// Append exercise mapping so applySncAssessmentPayload can consume it easily
$outputData['_nativeMap']['exercise_name'] = [];
$outputData['_nativeMap']['exercise_sets'] = [];
$outputData['_nativeMap']['exercise_reps'] = [];
$outputData['_nativeMap']['exercise_load'] = [];
$outputData['_nativeMap']['exercise_rest'] = [];
$outputData['_nativeMap']['exercise_time'] = [];
$outputData['_nativeMap']['exercise_distance'] = [];

foreach ($exercises as $ex) {
    if (is_array($ex)) {
        $outputData['_nativeMap']['exercise_name'][] = $ex['exercise_name'] ?? $ex['name'] ?? '';
        $outputData['_nativeMap']['exercise_sets'][] = $ex['sets'] ?? '';
        $outputData['_nativeMap']['exercise_reps'][] = $ex['reps'] ?? '';
        $outputData['_nativeMap']['exercise_load'][] = $ex['load_kg'] ?? $ex['load'] ?? '';
        $outputData['_nativeMap']['exercise_rest'][] = $ex['rest_sec'] ?? $ex['rest'] ?? '';
        $outputData['_nativeMap']['exercise_time'][] = $ex['time'] ?? $ex['time_seconds'] ?? $ex['time_sec'] ?? '';
        $outputData['_nativeMap']['exercise_distance'][] = $ex['distance'] ?? $ex['distance_m'] ?? $ex['distance_meters'] ?? '';
    }
}

echo json_encode([
    'ok' => true,
    'message' => 'Fetched previous data successfully',
    'data' => $outputData
]);
exit;

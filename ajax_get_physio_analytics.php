<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$case_id = (int)($_GET['case_id'] ?? 0);
$athlete_id = (int)($_GET['athlete_id'] ?? 0);

if ($case_id <= 0 && $athlete_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid case or athlete ID']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

if ($athlete_id <= 0 && $case_id > 0) {
    $cq = $conn->prepare("SELECT athlete_id FROM physio_cases WHERE id = ? LIMIT 1");
    if ($cq) {
        $cq->bind_param("i", $case_id);
        $cq->execute();
        $cr = $cq->get_result()->fetch_assoc();
        $cq->close();
        $athlete_id = (int)($cr['athlete_id'] ?? 0);
    }
}

// Fetch session reports for this athlete across all cases and specialists
if ($athlete_id > 0) {
    $stmt = $conn->prepare("
        SELECT pr.id, pr.created_at, pr.report_date, 
               pr.vas_score, pr.rom_data, pr.mmt_data 
        FROM physio_session_reports pr
        INNER JOIN physio_cases pc ON pc.id = pr.case_id
        WHERE pc.athlete_id = ? 
        ORDER BY COALESCE(pr.report_date, pr.created_at) ASC
    ");
    $stmt->bind_param("i", $athlete_id);
} else {
    $stmt = $conn->prepare("
        SELECT id, created_at, report_date, 
               vas_score, rom_data, mmt_data 
        FROM physio_session_reports 
        WHERE case_id = ? 
        ORDER BY COALESCE(report_date, created_at) ASC
    ");
    $stmt->bind_param("i", $case_id);
}
$stmt->execute();
$result = $stmt->get_result();

$analytics = [];
while ($row = $result->fetch_assoc()) {
    $date_val = !empty($row['report_date']) ? $row['report_date'] : $row['created_at'];
    $ts = strtotime((string)$date_val);
    $analytics[] = [
        'id' => (int)$row['id'],
        'date' => date('d M Y', strtotime((string)$date_val)),
        'date_iso' => $ts ? date('Y-m-d', $ts) : null,
        'date_ts' => $ts ?: null,
        'vas_score' => isset($row['vas_score']) ? (int)$row['vas_score'] : null,
        'rom' => json_decode((string)($row['rom_data'] ?? '[]'), true),
        'mmt' => json_decode((string)($row['mmt_data'] ?? '[]'), true)
    ];
}

$stmt->close();
$conn->close();

echo json_encode([
    'success' => true,
    'data' => $analytics
]);

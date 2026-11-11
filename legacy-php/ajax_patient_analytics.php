<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!rbac_session_has_it_console_access()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once __DIR__ . '/includes/patient_analytics.php';

try {
    $conn = billing_db_connect();
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');
ensure_billing_schema($conn);

$action = $_GET['action'] ?? '';

if ($action === 'get_patients') {
    $filter = (string) ($_GET['filter'] ?? '');
    $range = pa_resolve_range($filter, $_GET['date_from'] ?? null, $_GET['date_to'] ?? null);
    if ($range === null) {
        echo json_encode(['ok' => false, 'message' => 'Select a valid date filter']);
        $conn->close();
        exit;
    }

    $patients = pa_fetch_patients($conn, $range['from'], $range['to']);
    $summary = pa_compute_summary($patients);

    echo json_encode(['ok' => true, 'range' => $range, 'patients' => $patients, 'summary' => $summary]);
    $conn->close();
    exit;
}

if ($action === 'get_payment_history') {
    $registrationId = (int) ($_GET['registration_id'] ?? 0);
    if ($registrationId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid patient']);
        $conn->close();
        exit;
    }
    $data = pa_fetch_payment_history($conn, $registrationId);
    echo json_encode(['ok' => true, 'history' => $data['history'], 'package' => $data['package']]);
    $conn->close();
    exit;
}

echo json_encode(['ok' => false, 'message' => 'Unsupported action']);
$conn->close();

<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');

$jsonBody = file_get_contents('php://input');
$payload = json_decode($jsonBody, true);
if (!$payload || !is_array($payload)) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
    exit;
}

$case_id = (int)($payload['case_id'] ?? 0);
$step = (int)($payload['phase_step'] ?? 0);
if ($case_id <= 0 || $step < 1 || $step > 5) {
    echo json_encode(['success' => false, 'message' => 'Invalid case or phase step']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$staff_id = 0;
$st = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
if ($st) {
    $st->bind_param('i', $user_id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $staff_id = (int)($row['staff_id'] ?? 0);
    $st->close();
}
if ($staff_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Unable to resolve specialist']);
    exit;
}

dept_session_ensure_report_department_column($conn, 'physio_session_reports');
$physio_mapped = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('physio', (string)($mapped_department['name'] ?? ''))) {
        $physio_mapped = true;
        break;
    }
}
if (!$physio_mapped) {
    echo json_encode(['success' => false, 'message' => 'Only Physiotherapy specialists can update phases.']);
    exit;
}

$cs = $conn->prepare("SELECT id, physio_phase_step FROM physio_cases WHERE id = ? AND specialist_id = ? LIMIT 1");
$cs->bind_param('ii', $case_id, $staff_id);
$cs->execute();
$case = $cs->get_result()->fetch_assoc();
$cs->close();
if (!$case) {
    echo json_encode(['success' => false, 'message' => 'Case not found']);
    exit;
}

$current_step = (int) ($case['physio_phase_step'] ?? 0);
// Lock phase switching after completion: only Start Re-assessment (step 1) is allowed.
if ($current_step >= 5 && $step !== 1) {
    echo json_encode(['success' => false, 'message' => 'Treatment is completed. Start Re-assessment to reopen the pathway.']);
    exit;
}

$phaseName = 'Initial';
if ($step === 2) $phaseName = 'Progress';
elseif ($step === 3) $phaseName = 'Reassessment';
elseif ($step === 4) $phaseName = 'Reassessment';
elseif ($step === 5) $phaseName = 'Discharged';

$extraSql = '';
if ($step === 1) {
    // Start re-assessment: reopen the pathway.
    $extraSql = ", closed_at = NULL, snc_referral_at = NULL";
}
$up = $conn->prepare("UPDATE physio_cases SET current_phase = ?, physio_phase_step = ? $extraSql WHERE id = ? AND specialist_id = ?");
$up->bind_param('siii', $phaseName, $step, $case_id, $staff_id);
$ok = $up->execute();
$up->close();

if (!$ok) {
    echo json_encode(['success' => false, 'message' => 'Failed to update phase']);
    exit;
}

echo json_encode(['success' => true, 'message' => 'Phase updated']);
$conn->close();


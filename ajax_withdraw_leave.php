<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$application_id = (int)($_POST['application_id'] ?? 0);

if ($application_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing application ID']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

// 1. Fetch the application to check ownership and status
$q = $conn->prepare("SELECT leave_type, no_of_days, user_id, status FROM consultant_leave_applications WHERE id = ? LIMIT 1");
if (!$q) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Prepare failed']);
    exit;
}
$q->bind_param('i', $application_id);
$q->execute();
$app = $q->get_result()->fetch_assoc();
$q->close();

if (!$app) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Leave application not found']);
    exit;
}

if ((int)$app['user_id'] !== $user_id) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'You do not have permission to withdraw this application']);
    exit;
}

if (strtolower(trim((string)$app['status'])) !== 'pending') {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Only pending leaves can be withdrawn']);
    exit;
}

// 2. Restore quota
$ltype = $app['leave_type'];
$ndays = (float)$app['no_of_days'];
$col = null;
if ($ltype === 'EL') {
    $col = 'el_balance';
} elseif ($ltype === 'SL') {
    $col = 'sl_balance';
} elseif ($ltype === 'RH') {
    $col = 'rh_balance';
} elseif ($ltype === 'CMPL') {
    $col = 'cmpl_balance';
}

if ($col !== null) {
    $conn->query("UPDATE consultant_leave_quotas SET $col = $col + $ndays WHERE user_id = $user_id");
}

// 3. Update status to 'withdrawn'
$st = $conn->prepare("UPDATE consultant_leave_applications SET status = 'withdrawn' WHERE id = ?");
if (!$st) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Prepare update failed']);
    exit;
}
$st->bind_param('i', $application_id);
$ok = $st->execute();
$st->close();
$conn->close();

if (!$ok) {
    echo json_encode(['ok' => false, 'message' => 'Failed to withdraw leave application']);
    exit;
}

echo json_encode(['ok' => true, 'message' => 'Leave application withdrawn successfully.']);

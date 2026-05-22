<?php
declare(strict_types=1);
/**
 * Create a new unpaid registration row for the same person (return visit / another payment).
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$effective = rbac_session_effective_role();
$billing_allowed_roles = ['Admin', 'Frontdesk', 'Super Admin', 'Admin/Frontdesk', 'IT Support'];
if (!in_array($effective, $billing_allowed_roles, true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid registration id']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed']);
    exit;
}

$st = $conn->prepare('SELECT * FROM registrations WHERE id = ? LIMIT 1');
if (!$st) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Query failed']);
    exit;
}
$st->bind_param('i', $registration_id);
$st->execute();
$orig = $st->get_result()->fetch_assoc();
$st->close();

if (!$orig) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found']);
    exit;
}

$skip_cols = [
    'id', 'amount_paid', 'payment_mode', 'gst_amount', 'bank', 'remarks',
    'reg_date', 'project_id', 'appointment_status', 'appointment_date', 'appointment_time',
    'allotted_staff_id', 'allotted_department_id', 'counsellor_staff_id',
    'counselling_completed', 'counselling_scheduled_date', 'counselling_scheduled_time',
    'counselling_status', 'certificate_issued',
];
$allowed = [];
$cols_res = $conn->query('SHOW COLUMNS FROM registrations');
if ($cols_res) {
    while ($col = $cols_res->fetch_assoc()) {
        $name = (string)($col['Field'] ?? '');
        if ($name === '' || in_array($name, $skip_cols, true)) {
            continue;
        }
        if ((string)($col['Extra'] ?? '') === 'auto_increment') {
            continue;
        }
        $allowed[] = $name;
    }
}

if (empty($allowed)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not prepare follow-up registration']);
    exit;
}

$insert_cols = array_merge($allowed, ['reg_date']);
$placeholders = array_fill(0, count($allowed), '?');
$placeholders[] = 'NOW()';

$values = [];
$types = '';
foreach ($allowed as $col) {
    $values[] = $orig[$col] ?? null;
    $types .= 's';
}

$sql = 'INSERT INTO registrations (`' . implode('`,`', $insert_cols) . '`) VALUES (' . implode(',', $placeholders) . ')';
$ins = $conn->prepare($sql);
if (!$ins) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not create follow-up visit: ' . $conn->error]);
    exit;
}

$ins->bind_param($types, ...$values);
if (!$ins->execute()) {
    $ins->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to create follow-up visit']);
    exit;
}

$new_id = (int)$conn->insert_id;
$ins->close();
$conn->close();

echo json_encode([
    'ok' => true,
    'new_registration_id' => $new_id,
    'full_name' => (string)($orig['full_name'] ?? ''),
    'category' => (string)($orig['category'] ?? ''),
    'message' => 'New visit created. Complete payment for this session.',
]);

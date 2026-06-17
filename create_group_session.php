<?php
/**
 * Create a group session (not yet assigned to a specialist).
 * Frontdesk can select multiple athletes, a group name, and a date.
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = rbac_session_effective_role();
$allowed = in_array($role, ['Admin', 'Frontdesk', 'Super Admin'], true) || rbac_user_is_specialist_equivalent($role);
if (!$allowed) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid user']);
    exit;
}

$group_name = trim((string)($_POST['group_name'] ?? ''));
$scheduled_date = trim((string)($_POST['scheduled_date'] ?? ''));
$athlete_ids = $_POST['athlete_ids'] ?? [];
if (!is_array($athlete_ids)) $athlete_ids = [];

if ($group_name === '' || $scheduled_date === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing group name or date']);
    exit;
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $scheduled_date)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid date']);
    exit;
}

$athlete_ids = array_values(array_filter(array_map('intval', $athlete_ids), function($v) {
    return $v > 0;
}));
if (count($athlete_ids) === 0) {
    echo json_encode(['ok' => false, 'message' => 'Select at least one athlete']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

// Tables for group sessions
$conn->query("CREATE TABLE IF NOT EXISTS group_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_name VARCHAR(160) NOT NULL,
    scheduled_date DATE NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    assigned_staff_id INT NULL DEFAULT NULL,
    assigned_at TIMESTAMP NULL DEFAULT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'created'
)");

$conn->query("CREATE TABLE IF NOT EXISTS group_session_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_session_id INT NOT NULL,
    registration_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_group_session (group_session_id),
    INDEX idx_registration (registration_id)
)");

// Keep only athlete/special_athlete categories (no interns).
$placeholders = implode(',', array_fill(0, count($athlete_ids), '?'));
$types = str_repeat('i', count($athlete_ids));
$stmt = $conn->prepare("
    SELECT id
    FROM registrations
    WHERE id IN ($placeholders)
      AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete','special_athlete')
");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Prepare failed']);
    exit;
}
$stmt->bind_param($types, ...$athlete_ids);
$stmt->execute();
$res = $stmt->get_result();
$valid = [];
while ($row = $res->fetch_assoc()) {
    $valid[] = (int)$row['id'];
}
$stmt->close();

if (count($valid) === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'No valid athletes selected']);
    exit;
}

$stmtIns = $conn->prepare("INSERT INTO group_sessions (group_name, scheduled_date, created_by, status) VALUES (?, ?, ?, 'created')");
if (!$stmtIns) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Insert prepare failed']);
    exit;
}
$stmtIns->bind_param('ssi', $group_name, $scheduled_date, $user_id);
$ok = $stmtIns->execute();
$group_session_id = (int)$conn->insert_id;
$stmtIns->close();

if (!$ok || $group_session_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not create group']);
    exit;
}

// Insert members
$conn->begin_transaction();
try {
    $memStmt = $conn->prepare("INSERT INTO group_session_members (group_session_id, registration_id) VALUES (?, ?)");
    if (!$memStmt) {
        throw new Exception('Prepare members failed');
    }
    foreach ($valid as $rid) {
        $memStmt->bind_param('ii', $group_session_id, $rid);
        if (!$memStmt->execute()) {
            throw new Exception('Insert member failed');
        }
    }
    $memStmt->close();
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not create members']);
    exit;
}

$conn->close();
echo json_encode([
    'ok' => true,
    'message' => 'Group session created.',
    'group_session_id' => $group_session_id,
]);


<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_has_centre_head_dashboard()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '[]', true);
if (!is_array($data)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid JSON']);
    exit;
}

$transfer_id = (int) ($data['transfer_id'] ?? 0);
$action = strtolower(trim((string) ($data['action'] ?? '')));
if ($transfer_id <= 0 || !in_array($action, ['approve', 'reject'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request']);
    exit;
}

$reviewer_id = (int) ($_SESSION['user_id'] ?? 0);
$status = $action === 'approve' ? 'Approved' : 'Rejected';

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS transfer_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id INT NOT NULL,
    from_specialist_id INT NOT NULL,
    to_specialist_id INT NOT NULL,
    reason TEXT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    approved_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_tr_patient (patient_id),
    KEY idx_tr_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$sel = $conn->prepare("SELECT patient_id, from_specialist_id, to_specialist_id, status FROM transfer_requests WHERE id = ? LIMIT 1");
if (!$sel) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Prepare failed']);
    exit;
}
$sel->bind_param('i', $transfer_id);
$sel->execute();
$row = $sel->get_result()->fetch_assoc();
$sel->close();

if (!$row || ($row['status'] ?? '') !== 'Pending') {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Transfer not found or already processed']);
    exit;
}

$patient_id = (int) ($row['patient_id'] ?? 0);
$from_sid = (int) ($row['from_specialist_id'] ?? 0);
$to_sid = (int) ($row['to_specialist_id'] ?? 0);

$upd = $conn->prepare("UPDATE transfer_requests SET status = ?, approved_by = ? WHERE id = ? AND status = 'Pending'");
if (!$upd) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
$upd->bind_param('sii', $status, $reviewer_id, $transfer_id);
$upd->execute();
$affected = $upd->affected_rows;
$upd->close();

if ($affected <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not update transfer']);
    exit;
}

if ($status === 'Approved' && $patient_id > 0 && $from_sid > 0 && $to_sid > 0) {
    $tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($tbl && $tbl->num_rows > 0) {
        $conn->query(
            "UPDATE appointments SET staff_id = " . (int) $to_sid . ", updated_at = NOW()
             WHERE registration_id = " . (int) $patient_id . "
             AND staff_id = " . (int) $from_sid . "
             AND LOWER(TRIM(status)) IN ('scheduled','pending','confirmed')"
        );
    }
    $tbl2 = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($tbl2 && $tbl2->num_rows > 0) {
        $conn->query(
            "UPDATE session_allocations SET staff_id = " . (int) $to_sid . "
             WHERE registration_id = " . (int) $patient_id . "
             AND staff_id = " . (int) $from_sid . "
             AND LOWER(TRIM(COALESCE(status,''))) NOT IN ('cancelled')"
        );
    }
    $ar = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_staff_id'");
    if ($ar && $ar->num_rows > 0) {
        $conn->query(
            "UPDATE registrations SET allotted_staff_id = " . (int) $to_sid . " WHERE id = " . (int) $patient_id . " AND allotted_staff_id = " . (int) $from_sid
        );
    }
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Transfer request updated.']);

<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !in_array(rbac_session_effective_role(), ['Super Admin', 'Director'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '[]', true);
if (!is_array($data)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid JSON']);
    exit;
}

$leave_id = (int) ($data['leave_id'] ?? 0);
$action = strtolower(trim((string) ($data['action'] ?? '')));
if ($leave_id <= 0 || !in_array($action, ['approve', 'reject'], true)) {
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

$conn->query("CREATE TABLE IF NOT EXISTS leave_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    reason TEXT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_leave_user (user_id),
    KEY idx_leave_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$st = $conn->prepare("UPDATE leave_requests SET status = ?, reviewed_by = ? WHERE id = ? AND status = 'Pending'");
if (!$st) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Prepare failed']);
    exit;
}
$st->bind_param('sii', $status, $reviewer_id, $leave_id);
$st->execute();
$affected = $st->affected_rows;
$st->close();

if ($affected <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Leave request not found or already processed']);
    exit;
}

$to_email = '';
$uname = '';
$q = $conn->prepare("SELECT u.username, u.full_name FROM leave_requests l INNER JOIN users u ON u.id = l.user_id WHERE l.id = ? LIMIT 1");
if ($q) {
    $q->bind_param('i', $leave_id);
    $q->execute();
    $r = $q->get_result()->fetch_assoc();
    $q->close();
    if ($r) {
        $to_email = trim((string) ($r['username'] ?? ''));
        $uname = trim((string) ($r['full_name'] ?? ''));
    }
}

if ($to_email !== '' && filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
    require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
    $subj = 'Leave request ' . $status . ' — CSS';
    $body = '<p>Hi ' . htmlspecialchars($uname !== '' ? $uname : 'there') . ',</p><p>Your leave request has been <strong>' . htmlspecialchars($status) . '</strong> by Super Admin/Director.</p><p>— Sports Science Engine</p>';
    @send_ilitmysport_mail($to_email, $subj, $body, 'info', []);
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Leave request updated.']);

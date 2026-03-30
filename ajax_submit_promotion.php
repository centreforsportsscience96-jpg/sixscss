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

$title = trim((string) ($data['title'] ?? ''));
$description = trim((string) ($data['description'] ?? ''));
$target = trim((string) ($data['target_audience'] ?? ''));
if ($title === '') {
    echo json_encode(['ok' => false, 'message' => 'Title is required']);
    exit;
}

$uid = (int) ($_SESSION['user_id'] ?? 0);

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS promotions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_by INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    target_audience VARCHAR(200) NULL,
    status ENUM('Draft', 'Pending Management Approval', 'Approved', 'Rejected') NOT NULL DEFAULT 'Draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_promo_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$st = 'Pending Management Approval';
$ins = $conn->prepare("INSERT INTO promotions (created_by, title, description, target_audience, status) VALUES (?, ?, ?, ?, ?)");
if (!$ins) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not save']);
    exit;
}
$ins->bind_param('issss', $uid, $title, $description, $target, $st);
$ok = $ins->execute();
$ins->close();
$conn->close();

echo json_encode(['ok' => $ok, 'message' => $ok ? 'Promotion submitted for management approval.' : 'Save failed']);

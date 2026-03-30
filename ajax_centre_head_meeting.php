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
$meeting_at = trim((string) ($data['meeting_at'] ?? ''));
$location = trim((string) ($data['location'] ?? ''));
$departments_csv = trim((string) ($data['departments_csv'] ?? ''));
$notes = trim((string) ($data['notes'] ?? ''));

if ($title === '' || $meeting_at === '') {
    echo json_encode(['ok' => false, 'message' => 'Title and date/time required']);
    exit;
}

$dt = date('Y-m-d H:i:s', strtotime($meeting_at));
if (!$dt || $dt === '1970-01-01 00:00:00') {
    echo json_encode(['ok' => false, 'message' => 'Invalid date/time']);
    exit;
}

$uid = (int) ($_SESSION['user_id'] ?? 0);

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS cross_department_meetings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_by INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    meeting_at DATETIME NOT NULL,
    location VARCHAR(200) NULL,
    notes TEXT NULL,
    departments_csv VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cdm_time (meeting_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$ins = $conn->prepare("INSERT INTO cross_department_meetings (created_by, title, meeting_at, location, notes, departments_csv) VALUES (?, ?, ?, ?, ?, ?)");
if (!$ins) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not save']);
    exit;
}
$ins->bind_param('isssss', $uid, $title, $dt, $location, $notes, $departments_csv);
$ok = $ins->execute();
$ins->close();
$conn->close();

echo json_encode(['ok' => $ok, 'message' => $ok ? 'Meeting scheduled.' : 'Save failed']);

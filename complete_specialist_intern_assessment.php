<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$registration_id = isset($_POST['registration_id']) ? (int)$_POST['registration_id'] : 0;
$assessment_type = isset($_POST['assessment_type']) ? trim($_POST['assessment_type']) : '';

$allowed = ['weekly_1', 'weekly_2', 'weekly_3', 'weekly_4', 'final'];
if ($registration_id <= 0 || !in_array($assessment_type, $allowed)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request.']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error.']);
    exit;
}

$conn->query("
CREATE TABLE IF NOT EXISTS specialist_intern_assessments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    assessment_type VARCHAR(32) NOT NULL,
    basis TEXT NOT NULL,
    created_by_user_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    INDEX (registration_id),
    INDEX (assessment_type)
)
");
$col = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'specialist_intern_assessments' AND COLUMN_NAME = 'completed_at'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE specialist_intern_assessments ADD COLUMN completed_at DATETIME NULL");
}

$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

$chk = $conn->prepare("SELECT id FROM specialist_intern_assessments WHERE registration_id = ? AND assessment_type = ? ORDER BY created_at DESC LIMIT 1");
$chk->bind_param("is", $registration_id, $assessment_type);
$chk->execute();
$res = $chk->get_result();
$chk->close();

if ($res && $res->num_rows > 0) {
    $row = $res->fetch_assoc();
    $id = (int)$row['id'];
    $up = $conn->prepare("UPDATE specialist_intern_assessments SET completed_at = NOW() WHERE id = ?");
    $up->bind_param("i", $id);
    $done = $up->execute();
    $up->close();
} else {
    $ins = $conn->prepare("INSERT INTO specialist_intern_assessments (registration_id, assessment_type, basis, created_by_user_id, completed_at) VALUES (?, ?, '', ?, NOW())");
    $ins->bind_param("isi", $registration_id, $assessment_type, $user_id);
    $done = $ins->execute();
    $ins->close();
}

$conn->close();

if ($done) {
    echo json_encode(['ok' => true, 'message' => 'Assessment marked complete.']);
} else {
    echo json_encode(['ok' => false, 'message' => 'Failed to complete.']);
}

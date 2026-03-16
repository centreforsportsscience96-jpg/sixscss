<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$registration_id = isset($_POST['registration_id']) ? (int)$_POST['registration_id'] : 0;
$assessment_type = isset($_POST['assessment_type']) ? trim($_POST['assessment_type']) : '';
$basis = isset($_POST['basis']) ? trim($_POST['basis']) : '';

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

$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$stmt = $conn->prepare("INSERT INTO specialist_intern_assessments (registration_id, assessment_type, basis, created_by_user_id) VALUES (?, ?, ?, ?)");
$stmt->bind_param("issi", $registration_id, $assessment_type, $basis, $user_id);

if ($stmt->execute()) {
    echo json_encode(['ok' => true, 'message' => 'Assessment saved.']);
} else {
    echo json_encode(['ok' => false, 'message' => 'Failed to save.']);
}
$stmt->close();
$conn->close();

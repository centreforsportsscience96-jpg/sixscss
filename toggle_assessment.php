<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$batch_code = trim($_POST['batch_code'] ?? '');
if ($batch_code === '') {
    sendJson(['ok' => false, 'message' => 'Missing batch_code']);
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}

// Ensure table exists
$conn->query("CREATE TABLE IF NOT EXISTS batch_assessments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    batch_code VARCHAR(50) NOT NULL,
    status ENUM('pending', 'active', 'completed') NOT NULL DEFAULT 'pending',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_batch (batch_code)
)");

$stmt = $conn->prepare("SELECT status FROM batch_assessments WHERE batch_code = ?");
$stmt->bind_param("s", $batch_code);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();

$current = $row ? $row['status'] : 'pending';
$new_status = ($current === 'active') ? 'completed' : 'active';

$upsert = $conn->prepare("INSERT INTO batch_assessments (batch_code, status) VALUES (?, ?) ON DUPLICATE KEY UPDATE status = ?, updated_at = NOW()");
$upsert->bind_param("sss", $batch_code, $new_status, $new_status);
if (!$upsert->execute()) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Update failed']);
}
$upsert->close();
$conn->close();

sendJson(['ok' => true, 'status' => $new_status]);

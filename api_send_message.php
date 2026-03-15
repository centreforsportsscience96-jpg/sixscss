<?php
/**
 * Processes the compose form: inserts a row into system_messages.
 * Only staff (non-Interns) can send.
 */
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || empty($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

$role = trim($_SESSION['role'] ?? '');
if ($role === 'Interns') {
    echo json_encode(['ok' => false, 'error' => 'Interns cannot send messages']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid user']);
    exit;
}

$to = trim($_POST['to'] ?? '');
$subject = trim($_POST['subject'] ?? '');
$body = trim($_POST['body'] ?? '');

if ($subject === '') {
    echo json_encode(['ok' => false, 'error' => 'Subject is required']);
    exit;
}

// Map "To" dropdown value to recipient_type and recipient_id
// Expected values: "All Staff", "Interns", "dept_5", "role_Specialist", "user_12"
$recipient_type = 'role';
$recipient_id = '';

if ($to === 'All Staff') {
    $recipient_type = 'all';
    $recipient_id = 'All Staff';
} elseif ($to === 'Interns') {
    $recipient_type = 'role';
    $recipient_id = 'Interns';
} elseif (preg_match('/^dept_(\d+)$/', $to, $m)) {
    $recipient_type = 'department';
    $recipient_id = $m[1];
} elseif (preg_match('/^role_(.+)$/', $to, $m)) {
    $recipient_type = 'role';
    $recipient_id = trim($m[1]);
} elseif (preg_match('/^user_(\d+)$/', $to, $m)) {
    $recipient_type = 'user';
    $recipient_id = $m[1];
} else {
    echo json_encode(['ok' => false, 'error' => 'Invalid recipient']);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS system_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_user_id INT NOT NULL,
    recipient_type ENUM('all', 'role', 'department', 'user') NOT NULL,
    recipient_id VARCHAR(80) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_recipient (recipient_type, recipient_id),
    KEY idx_created (created_at)
)");

$stmt = $conn->prepare("INSERT INTO system_messages (sender_user_id, recipient_type, recipient_id, subject, body) VALUES (?, ?, ?, ?, ?)");
if (!$stmt) {
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    $conn->close();
    exit;
}
$stmt->bind_param("issss", $user_id, $recipient_type, $recipient_id, $subject, $body);
if (!$stmt->execute()) {
    echo json_encode(['ok' => false, 'error' => 'Failed to save message']);
    $stmt->close();
    $conn->close();
    exit;
}
$stmt->close();
$conn->close();

echo json_encode(['ok' => true, 'message' => 'Message sent']);

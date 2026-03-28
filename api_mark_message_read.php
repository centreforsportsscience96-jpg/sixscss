<?php
/**
 * Marks a message as read for the current user (inserts into message_reads).
 */
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || empty($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid user']);
    exit;
}

$message_id = isset($_POST['message_id']) ? (int) $_POST['message_id'] : (isset($_GET['message_id']) ? (int) $_GET['message_id'] : 0);
if ($message_id === 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid message id']);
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

// Negative IDs = workspace scheduling notifications (specialist dashboard bell)
if ($message_id < 0) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notifications_ensure_tables($conn);
    $wid = -$message_id;
    $chk = $conn->prepare('SELECT id FROM workspace_notifications WHERE id = ? AND recipient_user_id = ? LIMIT 1');
    if (!$chk) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Database error']);
        exit;
    }
    $chk->bind_param('ii', $wid, $user_id);
    $chk->execute();
    $okrow = null;
    $chk->bind_result($okrow);
    if (!$chk->fetch()) {
        $chk->close();
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Notification not found']);
        exit;
    }
    $chk->close();
    $ins = $conn->prepare('INSERT INTO workspace_notification_reads (notification_id, user_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE read_at = CURRENT_TIMESTAMP');
    if (!$ins) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Database error']);
        exit;
    }
    $ins->bind_param('ii', $wid, $user_id);
    $ins->execute();
    $ins->close();
    $conn->close();
    echo json_encode(['ok' => true]);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS message_reads (
    message_id INT NOT NULL,
    user_id INT NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (message_id, user_id),
    KEY idx_user (user_id)
)");

$stmt = $conn->prepare("INSERT INTO message_reads (message_id, user_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE read_at = CURRENT_TIMESTAMP");
if (!$stmt) {
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    $conn->close();
    exit;
}
$stmt->bind_param("ii", $message_id, $user_id);
$stmt->execute();
$stmt->close();
$conn->close();

echo json_encode(['ok' => true]);

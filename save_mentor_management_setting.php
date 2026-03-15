<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

$role = trim((string)($_SESSION['role'] ?? ''));
$allowed = (stripos($role, 'Super Admin') !== false) || (stripos($role, 'IT Support') !== false);
if (!isset($_SESSION['is_logged_in']) || !$_SESSION['is_logged_in'] || !$allowed) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$enabled = isset($_POST['enabled']) ? (int)$_POST['enabled'] : 1;
$enabled = $enabled ? 1 : 0;

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS app_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) NOT NULL, setting_value TEXT, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uk_setting_key (setting_key))");
$stmt = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('mentor_management_enabled', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$val = (string)$enabled;
$stmt->bind_param("s", $val);
$stmt->execute();
$stmt->close();
$conn->close();

echo json_encode(['ok' => true, 'enabled' => $enabled, 'message' => $enabled ? 'Mentor Management activated: specialists see only assigned interns.' : 'Mentor Management deactivated: all specialists see all interns.']);

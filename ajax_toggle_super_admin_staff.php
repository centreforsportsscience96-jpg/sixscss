<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}
$conn->query("SET time_zone = '+05:30'");

require_once __DIR__ . '/includes/attendance_deadline_helpers.php';

$action = $_POST['action'] ?? ($_GET['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'toggle_super_admin_staff' || isset($_POST['enabled']))) {
    $enabled = isset($_POST['enabled']) ? ((int)$_POST['enabled'] === 1 || $_POST['enabled'] === 'true' || $_POST['enabled'] === '1') : !attendance_is_super_admin_enabled($conn);
    $ok = attendance_set_super_admin_enabled($conn, $enabled);
    $conn->close();
    echo json_encode(['ok' => $ok, 'enabled' => $enabled]);
    exit;
}

$enabled = attendance_is_super_admin_enabled($conn);
$conn->close();
echo json_encode(['ok' => true, 'enabled' => $enabled]);
exit;

<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in'])) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $conn_check = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_check->connect_error) {
        $p = $conn_check->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) $has_coordinator_permission = true;
        $conn_check->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Invalid registration']);
}

$w1 = isset($_POST['week_1_mentor_id']) && $_POST['week_1_mentor_id'] !== '' ? (int)$_POST['week_1_mentor_id'] : 0;
$w2 = isset($_POST['week_2_mentor_id']) && $_POST['week_2_mentor_id'] !== '' ? (int)$_POST['week_2_mentor_id'] : 0;
$w3 = isset($_POST['week_3_mentor_id']) && $_POST['week_3_mentor_id'] !== '' ? (int)$_POST['week_3_mentor_id'] : 0;
$w4 = isset($_POST['week_4_mentor_id']) && $_POST['week_4_mentor_id'] !== '' ? (int)$_POST['week_4_mentor_id'] : 0;

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}

$conn->query("CREATE TABLE IF NOT EXISTS intern_mentor_assignments (
    registration_id INT NOT NULL PRIMARY KEY,
    week_1_mentor_id INT NULL,
    week_2_mentor_id INT NULL,
    week_3_mentor_id INT NULL,
    week_4_mentor_id INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_week1 (week_1_mentor_id),
    KEY idx_week2 (week_2_mentor_id),
    KEY idx_week3 (week_3_mentor_id),
    KEY idx_week4 (week_4_mentor_id)
)");

$stmt = $conn->prepare("INSERT INTO intern_mentor_assignments (registration_id, week_1_mentor_id, week_2_mentor_id, week_3_mentor_id, week_4_mentor_id) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE week_1_mentor_id = VALUES(week_1_mentor_id), week_2_mentor_id = VALUES(week_2_mentor_id), week_3_mentor_id = VALUES(week_3_mentor_id), week_4_mentor_id = VALUES(week_4_mentor_id), updated_at = NOW()");
$stmt->bind_param("iiiii", $registration_id, $w1, $w2, $w3, $w4);
if (!$stmt->execute()) {
    $stmt->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Failed to save']);
}
$stmt->close();
$conn->close();
sendJson(['ok' => true, 'message' => 'Schedule saved.']);

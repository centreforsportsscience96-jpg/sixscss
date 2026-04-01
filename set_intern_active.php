<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

$sessionRole = trim((string)($_SESSION['role'] ?? ''));
$effectiveRole = rbac_session_effective_role();
$allowed = !empty($_SESSION['is_logged_in'])
    && (
        in_array($effectiveRole, ['Super Admin', 'Director', 'Admin'], true)
        || rbac_user_is_specialist_equivalent($sessionRole)
    );
if (!$allowed) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = isset($_POST['registration_id']) ? (int)$_POST['registration_id'] : 0;
$active = isset($_POST['active']) ? (int)$_POST['active'] : 1;
if ($active !== 0 && $active !== 1) $active = 1;
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid intern']);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$col = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1");
}

$stmt = $conn->prepare("UPDATE users SET active = ? WHERE role = 'Interns' AND registration_id = ?");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Statement error']);
    exit;
}
$stmt->bind_param("ii", $active, $registration_id);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();
$conn->close();

if ($affected >= 0) {
    echo json_encode(['ok' => true]);
} else {
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
}

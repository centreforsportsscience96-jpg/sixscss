<?php
/**
 * Change password for logged-in Athlete or Visitor.
 * Expects POST: current_password, new_password, confirm_password
 */
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !$_SESSION['is_logged_in']) {
    echo json_encode(['ok' => false, 'message' => 'Not logged in']);
    exit;
}

$role = trim($_SESSION['role'] ?? '');
if (!in_array($role, ['Athlete', 'Visitor'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Access denied']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid session']);
    exit;
}

$current = $_POST['current_password'] ?? '';
$new = $_POST['new_password'] ?? '';
$confirm = $_POST['confirm_password'] ?? '';

if ($new === '' || strlen($new) < 6) {
    echo json_encode(['ok' => false, 'message' => 'New password must be at least 6 characters']);
    exit;
}

if ($new !== $confirm) {
    echo json_encode(['ok' => false, 'message' => 'New password and confirmation do not match']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

// Fetch current password hash (avoid get_result for broader compatibility)
$stmt = $conn->prepare("SELECT password_hash FROM users WHERE id = ? AND role IN ('Athlete', 'Visitor') LIMIT 1");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($current_hash);
$has_row = $stmt->fetch();
$stmt->close();

if (!$has_row || !password_verify($current, (string)$current_hash)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Current password is incorrect']);
    exit;
}

// Ensure password_display column exists so IT page can show latest password
$cr = $conn->query("SHOW COLUMNS FROM users LIKE 'password_display'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN password_display VARCHAR(255) NULL DEFAULT NULL");
}

$new_hash = password_hash($new, PASSWORD_DEFAULT);
$upd = $conn->prepare("UPDATE users SET password_hash = ?, password_display = ? WHERE id = ? AND role IN ('Athlete', 'Visitor')");
if (!$upd) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$upd->bind_param("ssi", $new_hash, $new, $user_id);
$ok = $upd->execute();
$upd->close();

$conn->close();

if ($ok) {
    echo json_encode(['ok' => true, 'message' => 'Password changed successfully. Please use your new password on next login.']);
} else {
    echo json_encode(['ok' => false, 'message' => 'Failed to update password']);
}

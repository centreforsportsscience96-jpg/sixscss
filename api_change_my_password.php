<?php
/**
 * Change the password for the currently logged-in user.
 * Expects POST: current_password, new_password, confirm_password
 */
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=utf-8');

function change_my_password_json($data) {
    echo json_encode($data);
    exit;
}

if (empty($_SESSION['is_logged_in'])) {
    change_my_password_json(['ok' => false, 'message' => 'Not logged in']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    change_my_password_json(['ok' => false, 'message' => 'Invalid method']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    change_my_password_json(['ok' => false, 'message' => 'Invalid session']);
}

$current = (string)($_POST['current_password'] ?? '');
$new = (string)($_POST['new_password'] ?? '');
$confirm = (string)($_POST['confirm_password'] ?? '');

if ($current === '') {
    change_my_password_json(['ok' => false, 'message' => 'Current password is required']);
}

if ($new === '' || strlen($new) < 6) {
    change_my_password_json(['ok' => false, 'message' => 'New password must be at least 6 characters']);
}

if ($new !== $confirm) {
    change_my_password_json(['ok' => false, 'message' => 'New password and confirmation do not match']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    change_my_password_json(['ok' => false, 'message' => 'Database error']);
}

$stmt = $conn->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
if (!$stmt) {
    $conn->close();
    change_my_password_json(['ok' => false, 'message' => 'Database error']);
}

$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($current_hash);
$has_user = $stmt->fetch();
$stmt->close();

if (!$has_user || !password_verify($current, (string)$current_hash)) {
    $conn->close();
    change_my_password_json(['ok' => false, 'message' => 'Current password is incorrect']);
}

$new_hash = password_hash($new, PASSWORD_DEFAULT);
$upd = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
if (!$upd) {
    $conn->close();
    change_my_password_json(['ok' => false, 'message' => 'Database error']);
}

$upd->bind_param("si", $new_hash, $user_id);
$ok = $upd->execute();
$upd->close();
$conn->close();

if (!$ok) {
    change_my_password_json(['ok' => false, 'message' => 'Failed to update password']);
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_regenerate_id(true);
    $_SESSION['_sess_last_regen'] = time();
}

change_my_password_json(['ok' => true, 'message' => 'Password changed successfully. Please use your new password on next login.']);

<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !in_array($role, ['IT Support', 'Super Admin'], true)) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

$actor_id = (int)($_SESSION['user_id'] ?? 0);
if ($actor_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Session error']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$target_user_id = (int)($_POST['user_id'] ?? 0);
$attendance_date = trim($_POST['attendance_date'] ?? '');
if ($target_user_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $attendance_date)) {
    sendJson(['ok' => false, 'message' => 'Invalid parameters']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}
$conn->query("SET time_zone = '+05:30'");

require_once __DIR__ . '/includes/attendance_lunch_helpers.php';
attendance_lunch_ensure_staff_columns($conn);
attendance_lunch_ensure_specialist_columns($conn);

$u = $conn->prepare("SELECT id, role FROM users WHERE id = ? LIMIT 1");
$u->bind_param("i", $target_user_id);
$u->execute();
$ur = $u->get_result();
if (!$ur || $ur->num_rows === 0) {
    $u->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'User not found']);
}
$target = $ur->fetch_assoc();
$u->close();
$target_role = trim($target['role'] ?? '');

$allowed = ['Specialist', 'Department Head', 'Admin', 'Frontdesk', 'IT Support'];
if (!in_array($target_role, $allowed, true)) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Override is only available for Specialist, Frontdesk, Admin, or IT Support attendance.']);
}

if (in_array($target_role, ['Specialist', 'Department Head'], true)) {
    $upd = $conn->prepare("UPDATE specialist_attendance SET lunch_ooo_miss_blocked = 0, lunch_ooo_deadline = NULL, updated_at = NOW() WHERE user_id = ? AND attendance_date = ?");
    $upd->bind_param("is", $target_user_id, $attendance_date);
    $upd->execute();
    $upd->close();
    $upd2 = $conn->prepare("UPDATE staff_attendance SET lunch_ooo_miss_blocked = 0, lunch_ooo_deadline = NULL, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = 'Specialist'");
    $upd2->bind_param("is", $target_user_id, $attendance_date);
    $upd2->execute();
    $upd2->close();
} else {
    $upd = $conn->prepare("UPDATE staff_attendance SET lunch_ooo_miss_blocked = 0, lunch_ooo_deadline = NULL, updated_at = NOW() WHERE user_id = ? AND attendance_date = ? AND role = ?");
    $upd->bind_param("iss", $target_user_id, $attendance_date, $target_role);
    $upd->execute();
    $upd->close();
}

$conn->close();
sendJson(['ok' => true, 'message' => 'Lunch lock cleared. The staff member can Mark In Office again.']);

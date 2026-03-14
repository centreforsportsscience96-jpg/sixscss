<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: manage_staff.php');
    exit;
}

$staff_id = (int) ($_POST['staff_id'] ?? 0);
$user_id = isset($_POST['user_id']) ? (trim($_POST['user_id']) === '' ? null : (int) $_POST['user_id']) : null;
if ($staff_id <= 0) {
    header('Location: manage_staff.php?err=invalid');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Location: manage_staff.php?err=db');
    exit;
}

$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE staff ADD COLUMN user_id INT NULL DEFAULT NULL");
}

if ($user_id !== null) {
    $r = $conn->query("SELECT id FROM users WHERE id = $user_id AND role IN ('Specialist', 'Department Head')");
    if (!$r || $r->num_rows === 0) {
        $conn->close();
        header('Location: manage_staff.php?err=user');
        exit;
    }
}

$stmt = $conn->prepare("UPDATE staff SET user_id = ? WHERE staff_id = ?");
if ($stmt) {
    $stmt->bind_param("ii", $user_id, $staff_id);
    $stmt->execute();
    $stmt->close();
}
$conn->close();

header('Location: manage_staff.php?linked=1');
exit;

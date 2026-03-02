<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$photo_verified = (int) ($_POST['photo_verified'] ?? 0);
$noc_verified = (int) ($_POST['noc_verified'] ?? 0);
$amount_paid = trim($_POST['amount_paid'] ?? '');

if ($id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid ID']);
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

// Check if columns exist
$check = $conn->query("SHOW COLUMNS FROM registrations LIKE 'photo_verified'");
if (!$check || $check->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Columns not found. Run migration.']);
    exit;
}

$stmt = $conn->prepare("UPDATE registrations SET photo_verified = ?, noc_verified = ?, amount_paid = ? WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
$stmt->bind_param("iisi", $photo_verified, $noc_verified, $amount_paid, $id);
$stmt->execute();
$stmt->close();
$conn->close();

echo json_encode(['ok' => true]);
exit;

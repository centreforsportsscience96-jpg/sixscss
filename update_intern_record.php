<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$photo_verified = (int) ($_POST['photo_verified'] ?? 0);
$noc_verified = (int) ($_POST['noc_verified'] ?? 0);
$pre_paid = (int) ($_POST['pre_paid'] ?? 0);
$amount_paid = trim($_POST['amount_paid'] ?? '');
$payment_bank = trim($_POST['payment_bank'] ?? '');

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

// Ensure pre_paid column exists
$check = $conn->query("SHOW COLUMNS FROM registrations LIKE 'pre_paid'");
if (!$check || $check->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN pre_paid TINYINT(1) DEFAULT 0");
}

$check = $conn->query("SHOW COLUMNS FROM registrations LIKE 'photo_verified'");
if (!$check || $check->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Columns not found. Run migration.']);
    exit;
}

// Ensure payment_bank column exists
$checkBank = $conn->query("SHOW COLUMNS FROM registrations LIKE 'payment_bank'");
if (!$checkBank || $checkBank->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN payment_bank VARCHAR(100) NULL DEFAULT NULL");
}

$stmt = $conn->prepare("UPDATE registrations SET photo_verified = ?, noc_verified = ?, pre_paid = ?, amount_paid = ?, payment_bank = ? WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
$stmt->bind_param("iiissi", $photo_verified, $noc_verified, $pre_paid, $amount_paid, $payment_bank, $id);
$stmt->execute();
$stmt->close();
$conn->close();

echo json_encode(['ok' => true]);
exit;

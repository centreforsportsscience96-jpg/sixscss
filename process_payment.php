<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int) ($_POST['registration_id'] ?? 0);
$amount_paid = trim($_POST['amount_paid'] ?? '');
$payment_mode = trim($_POST['payment_mode'] ?? '');
$utr_no = trim($_POST['utr_no'] ?? '');

if ($registration_id <= 0 || $amount_paid === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing registration or amount']);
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

// Ensure columns exist
foreach (['amount_paid', 'payment_mode', 'utr_no'] as $col) {
    $r = $conn->query("SHOW COLUMNS FROM registrations LIKE '$col'");
    if (!$r || $r->num_rows === 0) {
        if ($col === 'amount_paid') $conn->query("ALTER TABLE registrations ADD COLUMN amount_paid VARCHAR(50) NULL DEFAULT NULL");
        if ($col === 'payment_mode') $conn->query("ALTER TABLE registrations ADD COLUMN payment_mode VARCHAR(50) NULL DEFAULT NULL");
        if ($col === 'utr_no') $conn->query("ALTER TABLE registrations ADD COLUMN utr_no VARCHAR(100) NULL DEFAULT NULL");
    }
}

$stmt = $conn->prepare("UPDATE registrations SET amount_paid = ?, payment_mode = ?, utr_no = ? WHERE id = ?");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
$stmt->bind_param("sssi", $amount_paid, $payment_mode, $utr_no, $registration_id);
$done = $stmt->execute() && $stmt->affected_rows >= 0;
$stmt->close();
$conn->close();

if (!$done) {
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}
echo json_encode(['ok' => true, 'message' => 'Payment recorded successfully.']);

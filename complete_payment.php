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

$registration_id = (int)($_POST['registration_id'] ?? 0);
$amount = trim($_POST['amount'] ?? '');
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid registration']);
    exit;
}
if ($amount === '') {
    echo json_encode(['ok' => false, 'message' => 'Please enter amount']);
    exit;
}
// Allow numbers and one decimal point (dummy payment)
if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount)) {
    echo json_encode(['ok' => false, 'message' => 'Enter a valid amount (e.g. 500 or 500.00)']);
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

$col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'amount_paid'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN amount_paid VARCHAR(20) NULL DEFAULT NULL");
}
$col_pm = $conn->query("SHOW COLUMNS FROM registrations LIKE 'payment_mode'");
if (!$col_pm || $col_pm->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN payment_mode VARCHAR(50) NULL DEFAULT NULL");
}

$stmt = $conn->prepare("UPDATE registrations SET amount_paid = ?, payment_mode = 'Dummy (testing)' WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) != 'intern'");
$stmt->bind_param("si", $amount, $registration_id);
$done = $stmt->execute() && $conn->affected_rows > 0;
$stmt->close();
$conn->close();

if (!$done) {
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}
echo json_encode(['ok' => true, 'message' => 'Payment completed. You can now send the athlete to a department if needed.']);

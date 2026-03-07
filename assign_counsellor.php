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
$staff_id = (int)($_POST['staff_id'] ?? 0);
if ($registration_id <= 0 || $staff_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing registration or counsellor']);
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

$cc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'");
if (!$cc || $cc->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counsellor_staff_id INT NULL DEFAULT NULL");
}

$chk = $conn->query("SELECT staff_id FROM staff WHERE staff_id = $staff_id AND role IN ('Specialist', 'Department Head')");
if (!$chk || $chk->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid counsellor']);
    exit;
}

$stmt = $conn->prepare("UPDATE registrations SET counsellor_staff_id = ?, counselling_completed = 0 WHERE id = ?");
$stmt->bind_param("ii", $staff_id, $registration_id);
if (!$stmt->execute() || $conn->affected_rows === 0) {
    $stmt->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}
$stmt->close();
$conn->close();
echo json_encode(['ok' => true, 'message' => 'Athlete assigned. They will appear in that specialist\'s Counsellor tab (they may need to refresh that page).']);

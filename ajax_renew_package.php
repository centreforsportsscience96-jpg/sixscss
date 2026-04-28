<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid registration ID']);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

// 1. Get original registration details
$st = $conn->prepare("SELECT * FROM registrations WHERE id = ?");
$st->bind_param("i", $registration_id);
$st->execute();
$orig = $st->get_result()->fetch_assoc();
$st->close();

if (!$orig) {
    echo json_encode(['success' => false, 'message' => 'Original registration not found']);
    $conn->close();
    exit;
}

// 2. Insert new registration record for renewal
// Copy essential fields but leave amount_paid/payment_mode empty so it shows as "Pending Bill"
$cols = "full_name, email, phone, category, gender, dob, weight, height, sport_type, visit_purpose, referred_by, reg_date, package_selected";
$vals = "?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?";

$stIns = $conn->prepare("INSERT INTO registrations ($cols) VALUES ($vals)");
if (!$stIns) {
    echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
    $conn->close();
    exit;
}

$stIns->bind_param("ssssssssssss", 
    $orig['full_name'], 
    $orig['email'], 
    $orig['phone'], 
    $orig['category'], 
    $orig['gender'], 
    $orig['dob'], 
    $orig['weight'], 
    $orig['height'], 
    $orig['sport_type'], 
    $orig['visit_purpose'], 
    $orig['referred_by'],
    $orig['package_selected']
);

if ($stIns->execute()) {
    $new_id = $conn->insert_id;
    echo json_encode(['success' => true, 'new_id' => $new_id]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to create renewal record: ' . $conn->error]);
}

$stIns->close();
$conn->close();

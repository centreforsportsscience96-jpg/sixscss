<?php
require_once 'includes/session_init.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || (!rbac_user_is_admin_equivalent() && !rbac_session_has_it_console_access())) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$inputData = json_decode(file_get_contents('php://input'), true);
$registration_id = isset($inputData['registration_id']) ? (int)$inputData['registration_id'] : 0;
$is_vip = isset($inputData['is_vip']) ? (bool)$inputData['is_vip'] : false;

if (!$registration_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid registration ID.']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit;
}

// Find existing counselling note or create a new one
$stmt = $conn->prepare("SELECT id, form_data FROM counselling_notes WHERE registration_id = ? ORDER BY id DESC LIMIT 1");
$stmt->bind_param("i", $registration_id);
$stmt->execute();
$res = $stmt->get_result();
$existing_note = $res->fetch_assoc();
$stmt->close();

if ($existing_note) {
    $fd = json_decode($existing_note['form_data'] ?? '{}', true) ?: [];
    $fd['vip'] = $is_vip ? '1' : '0';
    $new_form_data = json_encode($fd);
    
    $stmt = $conn->prepare("UPDATE counselling_notes SET form_data = ? WHERE id = ?");
    $stmt->bind_param("si", $new_form_data, $existing_note['id']);
} else {
    $fd = ['vip' => ($is_vip ? '1' : '0')];
    $new_form_data = json_encode($fd);
    $note_date = date('Y-m-d');
    
    $stmt = $conn->prepare("INSERT INTO counselling_notes (registration_id, note_date, form_data) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $registration_id, $note_date, $new_form_data);
}

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'VIP status updated successfully.']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update VIP status.']);
}
$stmt->close();
$conn->close();

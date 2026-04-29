<?php
require_once 'includes/session_init.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || (!rbac_user_is_admin_equivalent() && !rbac_session_has_it_console_access())) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$registration_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
if (!$registration_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid registration ID.']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit;
}

$stmt = $conn->prepare("SELECT * FROM registrations WHERE id = ?");
$stmt->bind_param("i", $registration_id);
$stmt->execute();
$res = $stmt->get_result();
$registration = $res->fetch_assoc();
$stmt->close();

if (!$registration) {
    echo json_encode(['success' => false, 'message' => 'Registration not found.']);
    $conn->close();
    exit;
}

// Get VIP status from counselling_notes
$is_vip = false;
$vip_referred_by = '';
$stmt = $conn->prepare("SELECT form_data FROM counselling_notes WHERE registration_id = ? ORDER BY id DESC LIMIT 1");
$stmt->bind_param("i", $registration_id);
$stmt->execute();
$res = $stmt->get_result();
if ($row = $res->fetch_assoc()) {
    $fd = json_decode($row['form_data'], true);
    if ($fd && isset($fd['vip']) && (string)$fd['vip'] === '1') {
        $is_vip = true;
        $vip_referred_by = $fd['vip_referred_by'] ?? '';
    }
}
$stmt->close();

$registration['is_vip'] = $is_vip;
$registration['vip_referred_by'] = $vip_referred_by;

// Get current package
$current_package_id = null;
$stmt = $conn->prepare("SELECT package_id FROM user_packages WHERE registration_id = ?");
$stmt->bind_param("i", $registration_id);
$stmt->execute();
$res = $stmt->get_result();
if ($row = $res->fetch_assoc()) {
    $current_package_id = $row['package_id'];
}
$stmt->close();

$registration['current_package_id'] = $current_package_id;

echo json_encode(['success' => true, 'registration' => $registration]);

$conn->close();

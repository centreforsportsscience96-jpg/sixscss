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
$custom_package_name = '';
$custom_total_sessions = 0;
$custom_total_months = 1;
$package_start_date = '';
$package_end_date = '';
$package_amount = '0.00';

// Check and run DB migration in case the user has not run it yet (e.g. first load)
try {
    $cols_to_add = [
        'custom_package_name' => "ALTER TABLE user_packages ADD COLUMN custom_package_name VARCHAR(255) NULL AFTER total_sessions",
        'custom_total_months' => "ALTER TABLE user_packages ADD COLUMN custom_total_months INT NOT NULL DEFAULT 1 AFTER custom_package_name",
        'package_start_date' => "ALTER TABLE user_packages ADD COLUMN package_start_date DATE NULL AFTER custom_total_months",
        'package_end_date' => "ALTER TABLE user_packages ADD COLUMN package_end_date DATE NULL AFTER package_start_date",
        'package_amount' => "ALTER TABLE user_packages ADD COLUMN package_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER package_end_date"
    ];
    foreach ($cols_to_add as $col => $sql) {
        $chk = $conn->query("SHOW COLUMNS FROM user_packages LIKE '" . $col . "'");
        if (!$chk || $chk->num_rows === 0) {
            $conn->query($sql);
        }
    }
} catch (Throwable $e) {}

$stmt = $conn->prepare("SELECT package_id, total_sessions, custom_package_name, custom_total_months, package_start_date, package_end_date, package_amount FROM user_packages WHERE registration_id = ?");
$stmt->bind_param("i", $registration_id);
$stmt->execute();
$res = $stmt->get_result();
if ($row = $res->fetch_assoc()) {
    $current_package_id = $row['package_id'];
    $custom_package_name = $row['custom_package_name'] ?? '';
    $custom_total_sessions = $row['total_sessions'] ?? 0;
    $custom_total_months = $row['custom_total_months'] ?? 1;
    $package_start_date = $row['package_start_date'] ?? '';
    $package_end_date = $row['package_end_date'] ?? '';
    $package_amount = $row['package_amount'] ?? '0.00';
}
$stmt->close();

$registration['current_package_id'] = $current_package_id;
$registration['custom_package_name'] = $custom_package_name;
$registration['custom_total_sessions'] = $custom_total_sessions;
$registration['custom_total_months'] = $custom_total_months;
$registration['package_start_date'] = $package_start_date;
$registration['package_end_date'] = $package_end_date;
$registration['package_amount'] = $package_amount;

echo json_encode(['success' => true, 'registration' => $registration]);

$conn->close();

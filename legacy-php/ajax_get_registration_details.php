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

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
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


require_once __DIR__ . '/billing_calculator.php';
ensure_user_packages_installment_columns($conn);

$assigned_packages = [];
$stmt = $conn->prepare("
    SELECT 
        up.id, 
        up.package_id, 
        up.total_sessions, 
        up.completed_sessions,
        up.remaining_sessions,
        up.custom_package_name, 
        up.custom_total_months, 
        up.package_start_date, 
        up.package_end_date, 
        up.package_amount,
        up.staff_id,
        up.is_installment,
        up.total_installments,
        up.completed_installments,
        p.name AS package_name,
        p.display_name AS package_display_name,
        s.full_name AS specialist_name
    FROM user_packages up
    INNER JOIN packages p ON p.id = up.package_id
    LEFT JOIN staff s ON s.staff_id = up.staff_id
    WHERE up.registration_id = ?
    ORDER BY up.id DESC
");
if ($stmt) {
    $stmt->bind_param("i", $registration_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $row['is_installment'] = (int)($row['is_installment'] ?? 0);
        $row['total_installments'] = max(1, (int)($row['total_installments'] ?? 1));
        $row['completed_installments'] = max(0, (int)($row['completed_installments'] ?? 0));

        // Backwards compatibility for historic records:
        if ($row['is_installment'] === 0) {
            $chkInv = $conn->query("SELECT number_of_installments FROM invoices WHERE athlete_id = " . (int)$registration_id . " AND installment_plan = 1 ORDER BY id DESC LIMIT 1");
            if ($chkInv && ($invRow = $chkInv->fetch_assoc())) {
                $row['is_installment'] = 1;
                $row['total_installments'] = max(1, (int)($invRow['number_of_installments'] ?? 1));
                $cntPh = $conn->query("SELECT COUNT(*) AS cnt FROM payment_history WHERE registration_id = " . (int)$registration_id . " AND (payment_mode LIKE '%Installment%' OR description LIKE '%Installment%')");
                $phRow = $cntPh ? $cntPh->fetch_assoc() : null;
                $row['completed_installments'] = $phRow ? (int)$phRow['cnt'] : 0;
            }
        }
        $assigned_packages[] = $row;
    }
    $stmt->close();
}

$current_package_id = null;
$custom_package_name = '';
$custom_total_sessions = 0;
$custom_total_months = 1;
$package_start_date = '';
$package_end_date = '';
$package_amount = '0.00';

if (!empty($assigned_packages)) {
    $latest = $assigned_packages[0];
    $current_package_id = $latest['package_id'];
    $custom_package_name = $latest['custom_package_name'] ?? '';
    $custom_total_sessions = $latest['total_sessions'] ?? 0;
    $custom_total_months = $latest['custom_total_months'] ?? 1;
    $package_start_date = $latest['package_start_date'] ?? '';
    $package_end_date = $latest['package_end_date'] ?? '';
    $package_amount = $latest['package_amount'] ?? '0.00';
}

$registration['current_package_id'] = $current_package_id;
$registration['custom_package_name'] = $custom_package_name;
$registration['custom_total_sessions'] = $custom_total_sessions;
$registration['custom_total_months'] = $custom_total_months;
$registration['package_start_date'] = $package_start_date;
$registration['package_end_date'] = $package_end_date;
$registration['package_amount'] = $package_amount;
$registration['assigned_packages'] = $assigned_packages;

echo json_encode(['success' => true, 'registration' => $registration]);

$conn->close();

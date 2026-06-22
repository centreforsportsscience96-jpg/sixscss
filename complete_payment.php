<?php
require_once __DIR__ . '/includes/session_init.php';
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

if ($done) {
    $stmt_hist = $conn->prepare("INSERT INTO payment_history (registration_id, amount_paid, payment_mode, utr_no, payment_date) VALUES (?, ?, 'Dummy (testing)', '', NOW())");
    if ($stmt_hist) {
        $stmt_hist->bind_param("is", $registration_id, $amount);
        $stmt_hist->execute();
        $stmt_hist->close();
    }
}

if (!$done) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}

// Create package wallet from counselling form_data->selected_package (Session Credit model)
$conn->query("CREATE TABLE IF NOT EXISTS patient_packages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    package_name VARCHAR(100) NOT NULL DEFAULT '',
    physio_total INT NOT NULL DEFAULT 0,
    physio_used INT NOT NULL DEFAULT 0,
    snc_total INT NOT NULL DEFAULT 0,
    snc_used INT NOT NULL DEFAULT 0,
    psych_total INT NOT NULL DEFAULT 0,
    psych_used INT NOT NULL DEFAULT 0,
    validity_end_date DATE NOT NULL,
    status ENUM('Active', 'Completed', 'Expired') NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_registration (registration_id),
    INDEX idx_status (status),
    INDEX idx_validity (validity_end_date)
)");
$has_form = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'")->num_rows > 0;
$selected_package = '';
$fdata = [];
if ($has_form) {
    $stmt_cn = $conn->prepare("SELECT form_data FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, id DESC LIMIT 1");
    if ($stmt_cn) {
        $stmt_cn->bind_param("i", $registration_id);
        $stmt_cn->execute();
        $res_cn = $stmt_cn->get_result();
        if ($res_cn && ($row = $res_cn->fetch_assoc()) && !empty($row['form_data'])) {
            $decoded = is_string($row['form_data']) ? json_decode($row['form_data'], true) : $row['form_data'];
            if (is_array($decoded)) {
                $fdata = $decoded;
            }
            $selected_package = trim((string) ($fdata['selected_package'] ?? ''));
        }
        $stmt_cn->close();
    }
}
$today = date('Y-m-d');
$package_name = $selected_package ?: 'Pay-per-session';
$physio_total = 0;
$physio_used = 0;
$snc_total = 0;
$snc_used = 0;
$psych_total = 0;
$psych_used = 0;
$validity_end_date = $today;
switch ($selected_package) {
    case 'Rehab_1Week':
        $physio_total = 7;
        $validity_end_date = date('Y-m-d', strtotime($today . ' +7 days'));
        break;
    case 'Rehab_15Day':
        $physio_total = 15;
        $validity_end_date = date('Y-m-d', strtotime($today . ' +15 days'));
        break;
    case 'Rehab_1Month':
        $physio_total = 30;
        $validity_end_date = date('Y-m-d', strtotime($today . ' +30 days'));
        break;
    case 'SNC_1Month':
        $snc_total = 16;
        $validity_end_date = date('Y-m-d', strtotime($today . ' +30 days'));
        break;
    case 'Integrated_Performance':
        $snc_total = 16;
        $physio_total = 4;
        $psych_total = 8;
        $validity_end_date = date('Y-m-d', strtotime($today . ' +30 days'));
        break;
    case 'Custom_Package':
        $label = trim((string) ($fdata['custom_package_name'] ?? ''));
        $package_name = $label !== '' ? $label : 'Custom package';
        $physio_total = max(0, min(500, (int) ($fdata['custom_physio_total'] ?? 0)));
        $snc_total = max(0, min(500, (int) ($fdata['custom_snc_total'] ?? 0)));
        $psych_total = max(0, min(500, (int) ($fdata['custom_psych_total'] ?? 0)));
        $vd = max(1, min(365, (int) ($fdata['custom_package_validity_days'] ?? 30)));
        $validity_end_date = date('Y-m-d', strtotime($today . ' +' . $vd . ' days'));
        break;
    default:
        break;
}
if ($physio_total > 0 || $snc_total > 0 || $psych_total > 0) {
    $ins = $conn->prepare("INSERT INTO patient_packages (registration_id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')");
    if ($ins) {
        $ins->bind_param("isiiiiiss", $registration_id, $package_name, $physio_total, $physio_used, $snc_total, $snc_used, $psych_total, $psych_used, $validity_end_date);
        $ins->execute();
        $ins->close();
    }
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Payment completed. You can now send the athlete to a department if needed.']);

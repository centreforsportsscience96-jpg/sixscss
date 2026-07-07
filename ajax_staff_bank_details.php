<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Kolkata');

// Verify session and authentication
if (!isset($_SESSION['is_logged_in']) || !rbac_session_has_it_console_access()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized access']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+05:30'");

// Ensure the staff_bank_details table exists
$conn->query("CREATE TABLE IF NOT EXISTS staff_bank_details (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    bank_name VARCHAR(255) DEFAULT NULL,
    account_number VARCHAR(100) DEFAULT NULL,
    ifsc_code VARCHAR(50) DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_user_id (user_id)
)");

// Parse parameters
$action = $_REQUEST['action'] ?? '';
$user_id = (int)($_REQUEST['user_id'] ?? 0);

if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid User ID']);
    $conn->close();
    exit;
}

if ($action === 'get') {
    // Retrieve bank details
    $stmt = $conn->prepare("SELECT bank_name, account_number, ifsc_code FROM staff_bank_details WHERE user_id = ?");
    if ($stmt) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $data = $res->fetch_assoc();
        $stmt->close();
        
        if ($data) {
            echo json_encode([
                'ok' => true,
                'data' => [
                    'bank_name' => $data['bank_name'] ?? '',
                    'account_number' => $data['account_number'] ?? '',
                    'ifsc_code' => $data['ifsc_code'] ?? ''
                ]
            ]);
        } else {
            echo json_encode([
                'ok' => true,
                'data' => [
                    'bank_name' => '',
                    'account_number' => '',
                    'ifsc_code' => ''
                ]
            ]);
        }
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to prepare select query']);
    }
    
} elseif ($action === 'save') {
    // Validate inputs
    $bank_name = trim((string)($_POST['bank_name'] ?? ''));
    $account_number = trim((string)($_POST['account_number'] ?? ''));
    $ifsc_code = strtoupper(trim((string)($_POST['ifsc_code'] ?? '')));
    
    if ($bank_name === '' || $account_number === '' || $ifsc_code === '') {
        echo json_encode(['ok' => false, 'message' => 'All bank details fields are required']);
        $conn->close();
        exit;
    }
    
    // Save or update
    $stmt = $conn->prepare("INSERT INTO staff_bank_details (user_id, bank_name, account_number, ifsc_code) 
                            VALUES (?, ?, ?, ?) 
                            ON DUPLICATE KEY UPDATE 
                                bank_name = VALUES(bank_name), 
                                account_number = VALUES(account_number), 
                                ifsc_code = VALUES(ifsc_code)");
    if ($stmt) {
        $stmt->bind_param('isss', $user_id, $bank_name, $account_number, $ifsc_code);
        $success = $stmt->execute();
        $stmt->close();
        
        if ($success) {
            echo json_encode(['ok' => true, 'message' => 'Bank details successfully saved']);
        } else {
            echo json_encode(['ok' => false, 'message' => 'Failed to save bank details to database']);
        }
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to prepare insert query']);
    }
} else {
    echo json_encode(['ok' => false, 'message' => 'Unsupported action']);
}

$conn->close();
?>

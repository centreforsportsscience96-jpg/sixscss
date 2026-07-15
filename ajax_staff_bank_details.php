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

// Restrict access to authorized payroll managers only
$currentUser = strtolower(trim((string)($_SESSION['login_username'] ?? '')));
if (!in_array($currentUser, ['bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized access for this account']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+05:30'");

// Migration: Check if table has old uk_user_id unique key (which restricts records to 1 per user)
$checkOldKey = $conn->query("SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA='ilitmysport_sportdb' AND TABLE_NAME='staff_bank_details' AND INDEX_NAME='uk_user_id'");
if ($checkOldKey && $checkOldKey->num_rows > 0) {
    // Drop old table to recreate with monthly columns cleanly
    $conn->query("DROP TABLE IF EXISTS staff_bank_details");
}

// Ensure the staff_bank_details table exists with the salary details of each month
$conn->query("CREATE TABLE IF NOT EXISTS staff_bank_details (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    bank_name VARCHAR(255) DEFAULT NULL,
    account_number VARCHAR(100) DEFAULT NULL,
    ifsc_code VARCHAR(50) DEFAULT NULL,
    monthly_salary DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    salary_month VARCHAR(7) NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_user_month (user_id, salary_month)
)");

// Parse parameters
$action = $_REQUEST['action'] ?? '';
$user_id = (int)($_REQUEST['user_id'] ?? 0);
$salary_month = trim((string)($_REQUEST['salary_month'] ?? ''));

if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid User ID']);
    $conn->close();
    exit;
}

if ($action === 'get') {
    if (empty($salary_month) || !preg_match('/^\d{4}-\d{2}$/', $salary_month)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid or missing month parameter']);
        $conn->close();
        exit;
    }

    // Try to retrieve bank details for this specific month
    $stmt = $conn->prepare("SELECT bank_name, account_number, ifsc_code, monthly_salary FROM staff_bank_details WHERE user_id = ? AND salary_month = ?");
    if ($stmt) {
        $stmt->bind_param('is', $user_id, $salary_month);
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
                    'ifsc_code' => $data['ifsc_code'] ?? '',
                    'monthly_salary' => (float)$data['monthly_salary']
                ]
            ]);
        } else {
            // No record for this month. Fallback: fetch bank details from the user's most recent record (static info)
            $fallback_bank = ['bank_name' => '', 'account_number' => '', 'ifsc_code' => ''];
            $fb_stmt = $conn->prepare("SELECT bank_name, account_number, ifsc_code FROM staff_bank_details WHERE user_id = ? ORDER BY salary_month DESC LIMIT 1");
            if ($fb_stmt) {
                $fb_stmt->bind_param('i', $user_id);
                $fb_stmt->execute();
                $fb_res = $fb_stmt->get_result();
                if ($fb_row = $fb_res->fetch_assoc()) {
                    $fallback_bank = $fb_row;
                }
                $fb_stmt->close();
            }

            // Fetch the monthly salary for this month from staff_monthly_salary (if available)
            $fallback_sal = 0.00;
            $sal_stmt = $conn->prepare("SELECT monthly_salary FROM staff_monthly_salary WHERE user_id = ? AND salary_month = ?");
            if ($sal_stmt) {
                $sal_stmt->bind_param('is', $user_id, $salary_month);
                $sal_stmt->execute();
                $sal_res = $sal_stmt->get_result();
                if ($sal_row = $sal_res->fetch_assoc()) {
                    $fallback_sal = (float)$sal_row['monthly_salary'];
                }
                $sal_stmt->close();
            }

            echo json_encode([
                'ok' => true,
                'data' => [
                    'bank_name' => $fallback_bank['bank_name'] ?? '',
                    'account_number' => $fallback_bank['account_number'] ?? '',
                    'ifsc_code' => $fallback_bank['ifsc_code'] ?? '',
                    'monthly_salary' => $fallback_sal
                ]
            ]);
        }
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to prepare select query']);
    }
    
} elseif ($action === 'save') {
    if (empty($salary_month) || !preg_match('/^\d{4}-\d{2}$/', $salary_month)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid or missing month parameter']);
        $conn->close();
        exit;
    }

    $bank_name = trim((string)($_POST['bank_name'] ?? ''));
    $account_number = trim((string)($_POST['account_number'] ?? ''));
    $ifsc_code = strtoupper(trim((string)($_POST['ifsc_code'] ?? '')));
    $monthly_salary = (float)($_POST['monthly_salary'] ?? 0.00);
    
    if ($bank_name === '' || $account_number === '' || $ifsc_code === '') {
        echo json_encode(['ok' => false, 'message' => 'All bank details fields are required']);
        $conn->close();
        exit;
    }
    
    // Save to staff_bank_details (scoped by month)
    $stmt = $conn->prepare("INSERT INTO staff_bank_details (user_id, salary_month, bank_name, account_number, ifsc_code, monthly_salary) 
                            VALUES (?, ?, ?, ?, ?, ?) 
                            ON DUPLICATE KEY UPDATE 
                                bank_name = VALUES(bank_name), 
                                account_number = VALUES(account_number), 
                                ifsc_code = VALUES(ifsc_code),
                                monthly_salary = VALUES(monthly_salary)");
    if ($stmt) {
        $stmt->bind_param('issssd', $user_id, $salary_month, $bank_name, $account_number, $ifsc_code, $monthly_salary);
        $success = $stmt->execute();
        $stmt->close();
        
        if ($success) {
            // Sync with staff_monthly_salary to keep it consistent
            $sync_stmt = $conn->prepare("INSERT INTO staff_monthly_salary (user_id, salary_month, monthly_salary) 
                                         VALUES (?, ?, ?) 
                                         ON DUPLICATE KEY UPDATE 
                                             monthly_salary = VALUES(monthly_salary)");
            if ($sync_stmt) {
                $sync_stmt->bind_param('isd', $user_id, $salary_month, $monthly_salary);
                $sync_stmt->execute();
                $sync_stmt->close();
            }
            echo json_encode(['ok' => true, 'message' => 'Bank and salary details successfully saved']);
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

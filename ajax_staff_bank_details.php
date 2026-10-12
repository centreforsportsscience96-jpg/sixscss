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

require_once __DIR__ . '/includes/payroll_calc.php';
// Ensures staff_employee_info (with bank_name/account_number/ifsc_code) and staff_monthly_salary exist,
// and backfills bank details from the legacy per-month staff_bank_details table if present.
payroll_ensure_tables($conn);
$conn->query("CREATE TABLE IF NOT EXISTS staff_monthly_salary (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    monthly_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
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

    // Bank Name / Account Number / IFSC Code are sticky per staff member (not per month).
    $bank_name = '';
    $account_number = '';
    $ifsc_code = '';
    $stmt = $conn->prepare("SELECT bank_name, account_number, ifsc_code FROM staff_employee_info WHERE user_id = ?");
    if ($stmt) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            $bank_name = $row['bank_name'] ?? '';
            $account_number = $row['account_number'] ?? '';
            $ifsc_code = $row['ifsc_code'] ?? '';
        }
    }

    // Monthly Salary stays scoped to the selected month.
    $monthly_salary = 0.00;
    $sal_stmt = $conn->prepare("SELECT monthly_salary FROM staff_monthly_salary WHERE user_id = ? AND salary_month = ?");
    if ($sal_stmt) {
        $sal_stmt->bind_param('is', $user_id, $salary_month);
        $sal_stmt->execute();
        $sal_row = $sal_stmt->get_result()->fetch_assoc();
        $sal_stmt->close();
        if ($sal_row) {
            $monthly_salary = (float) $sal_row['monthly_salary'];
        }
    }

    echo json_encode([
        'ok' => true,
        'data' => [
            'bank_name' => $bank_name,
            'account_number' => $account_number,
            'ifsc_code' => $ifsc_code,
            'monthly_salary' => $monthly_salary
        ]
    ]);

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

    // Bank Name / Account Number / IFSC Code: sticky per staff member, reflected across every month.
    $stmt = $conn->prepare("INSERT INTO staff_employee_info (user_id, bank_name, account_number, ifsc_code)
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
            // Monthly Salary stays scoped to the selected month.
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

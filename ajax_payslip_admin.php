<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || !rbac_session_has_it_console_access()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized access']);
    exit;
}

$currentUser = strtolower(trim((string) ($_SESSION['login_username'] ?? '')));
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
payroll_ensure_tables($conn);

$action = $_REQUEST['action'] ?? '';
$user_id = (int) ($_REQUEST['user_id'] ?? 0);

if ($action === 'get_publish_status') {
    $month = trim((string) ($_REQUEST['salary_month'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid month']);
        $conn->close();
        exit;
    }
    echo json_encode(['ok' => true, 'published' => payroll_is_month_published($conn, $month)]);
    $conn->close();
    exit;
} elseif ($action === 'publish_month' || $action === 'unpublish_month') {
    $month = trim((string) ($_POST['salary_month'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid month']);
        $conn->close();
        exit;
    }
    $ok = payroll_set_publish_status($conn, $month, $action === 'publish_month', (int) ($_SESSION['user_id'] ?? 0));
    echo json_encode(['ok' => $ok]);
    $conn->close();
    exit;
}

if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid User ID']);
    $conn->close();
    exit;
}

if ($action === 'get_employee_info') {
    $stmt = $conn->prepare("SELECT employee_number, function_dept, designation, location, aadhaar_no, pan_no, tax_regime, date_of_joining, tds_amount FROM staff_employee_info WHERE user_id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    echo json_encode(['ok' => true, 'data' => $row ?: [
        'employee_number' => '', 'function_dept' => '', 'designation' => '', 'location' => '',
        'aadhaar_no' => '', 'pan_no' => '', 'tax_regime' => 'Regular Tax Regime',
        'date_of_joining' => '', 'tds_amount' => 0
    ]]);

} elseif ($action === 'save_employee_info') {
    $employee_number = trim((string) ($_POST['employee_number'] ?? ''));
    $function_dept = trim((string) ($_POST['function_dept'] ?? ''));
    $designation = trim((string) ($_POST['designation'] ?? ''));
    $location = trim((string) ($_POST['location'] ?? ''));
    $tax_regime = trim((string) ($_POST['tax_regime'] ?? 'Regular Tax Regime'));

    // Aadhaar No, PAN No & Date of Joining are sourced from the staff member's My Profile page,
    // not edited here, so those columns are intentionally left untouched.
    $stmt = $conn->prepare("INSERT INTO staff_employee_info (user_id, employee_number, function_dept, designation, location, tax_regime)
        VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE employee_number=VALUES(employee_number), function_dept=VALUES(function_dept), designation=VALUES(designation), location=VALUES(location),
        tax_regime=VALUES(tax_regime)");
    $stmt->bind_param('isssss', $user_id, $employee_number, $function_dept, $designation, $location, $tax_regime);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['ok' => $ok]);

} elseif ($action === 'save_tds') {
    $tds = (float) ($_POST['tds_amount'] ?? 0);
    if ($tds < 0) $tds = 0;
    $stmt = $conn->prepare("INSERT INTO staff_employee_info (user_id, tds_amount) VALUES (?, ?) ON DUPLICATE KEY UPDATE tds_amount = VALUES(tds_amount)");
    $stmt->bind_param('id', $user_id, $tds);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['ok' => $ok]);

} elseif ($action === 'get_attendance_adjustment') {
    $month = trim((string) ($_REQUEST['salary_month'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid month']);
        $conn->close();
        exit;
    }
    $stmt = $conn->prepare("SELECT present_days, absent_days, paid_leave_days, note FROM staff_attendance_adjustment WHERE user_id = ? AND salary_month = ?");
    $stmt->bind_param('is', $user_id, $month);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    echo json_encode(['ok' => true, 'data' => $row ?: null]);

} elseif ($action === 'save_attendance_adjustment') {
    $month = trim((string) ($_POST['salary_month'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid month']);
        $conn->close();
        exit;
    }
    $present = ($_POST['present_days'] ?? '') !== '' ? (float) $_POST['present_days'] : null;
    $absent = ($_POST['absent_days'] ?? '') !== '' ? (float) $_POST['absent_days'] : null;
    $paidLeave = ($_POST['paid_leave_days'] ?? '') !== '' ? (float) $_POST['paid_leave_days'] : null;
    $note = trim((string) ($_POST['note'] ?? ''));

    $stmt = $conn->prepare("INSERT INTO staff_attendance_adjustment (user_id, salary_month, present_days, absent_days, paid_leave_days, note)
        VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE present_days=VALUES(present_days), absent_days=VALUES(absent_days), paid_leave_days=VALUES(paid_leave_days), note=VALUES(note)");
    $stmt->bind_param('isddds', $user_id, $month, $present, $absent, $paidLeave, $note);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['ok' => $ok]);

} elseif ($action === 'save_pt') {
    $deduct_pt = (int) ($_POST['deduct_pt'] ?? 0);
    $ptMonth = trim((string) ($_POST['salary_month'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $ptMonth)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid month']);
        $conn->close();
        exit;
    }
    $stmt = $conn->prepare("INSERT INTO staff_salary_settings (user_id, salary_month, deduct_pt) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE deduct_pt=?");
    $stmt->bind_param('isii', $user_id, $ptMonth, $deduct_pt, $deduct_pt);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['ok' => $ok]);

} elseif ($action === 'clear_attendance_adjustment') {
    $month = trim((string) ($_POST['salary_month'] ?? ''));
    $stmt = $conn->prepare("DELETE FROM staff_attendance_adjustment WHERE user_id = ? AND salary_month = ?");
    $stmt->bind_param('is', $user_id, $month);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['ok' => $ok]);

} else {
    echo json_encode(['ok' => false, 'message' => 'Unsupported action']);
}

$conn->close();

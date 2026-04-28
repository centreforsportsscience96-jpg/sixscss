<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Invalid method']);
    exit;
}

$import_type = $_POST['import_type'] ?? '';
if ($import_type !== 'department') {
    echo json_encode(['ok' => false, 'error' => 'Invalid import type']);
    exit;
}

$dept_id = (int) ($_POST['dept_id'] ?? 0);
if ($dept_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid department']);
    exit;
}

if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['ok' => false, 'error' => 'No file uploaded or upload error']);
    exit;
}

$file_tmp = $_FILES['import_file']['tmp_name'];
$file_name = $_FILES['import_file']['name'];

// Verify it's an Excel file
$ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
if ($ext !== 'xlsx') {
    echo json_encode(['ok' => false, 'error' => 'Only .xlsx files are supported']);
    exit;
}

require_once __DIR__ . '/includes/SimpleXLSX.php';

$xlsx = Shuchkin\SimpleXLSX::parse($file_tmp);
if (!$xlsx) {
    echo json_encode(['ok' => false, 'error' => 'Failed to parse Excel file: ' . Shuchkin\SimpleXLSX::parseError()]);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}

$success_count = 0;
$error_count = 0;

$conn->begin_transaction();

try {
    $sheetNames = $xlsx->sheetNames();

    foreach ($sheetNames as $sheetIndex => $sheetName) {
        $sheetNameLower = strtolower($sheetName);
        $rows = $xlsx->rows($sheetIndex);

        if (count($rows) <= 1) {
            continue; // Skip empty sheets or sheets with only headers
        }

        $header = array_shift($rows); // Remove header row

        // Match sheet name to determine import logic
        if (strpos($sheetNameLower, 'athlete') !== false || strpos($sheetNameLower, 'registration') !== false) {
            // Skeleton for Athletes Import
            // Expecting: [0 => 'Name', 1 => 'Phone', 2 => 'Email']
            $stmt_check = $conn->prepare("SELECT id FROM users WHERE email = ? OR phone = ?");
            $stmt_insert_user = $conn->prepare("INSERT INTO users (full_name, phone, email, role, active, created_at) VALUES (?, ?, ?, 'Athlete', 1, NOW())");

            foreach ($rows as $row) {
                $name = trim((string) ($row[0] ?? ''));
                $phone = trim((string) ($row[1] ?? ''));
                $email = trim((string) ($row[2] ?? ''));

                if (!$name || (!$phone && !$email)) {
                    $error_count++;
                    continue;
                }

                $stmt_check->bind_param("ss", $email, $phone);
                $stmt_check->execute();
                if ($stmt_check->get_result()->num_rows > 0) {
                    $error_count++;
                    continue;
                }

                $stmt_insert_user->bind_param("sss", $name, $phone, $email);
                if ($stmt_insert_user->execute()) {
                    $success_count++;
                } else {
                    $error_count++;
                }
            }

        } elseif (strpos($sheetNameLower, 'pack') !== false || strpos($sheetNameLower, 'session') !== false) {
            // Skeleton for Session Packs Import
            foreach ($rows as $row) {
                $email = trim((string) ($row[0] ?? ''));
                $pack_name = trim((string) ($row[1] ?? ''));
                $sessions = (int) ($row[2] ?? 0);

                if (!$email || !$pack_name || $sessions <= 0) {
                    $error_count++;
                    continue;
                }

                $success_count++;
            }

        } elseif (strpos($sheetNameLower, 'report') !== false) {
            // Skeleton for Reports Import
            foreach ($rows as $row) {
                $success_count++;
            }
        }
    }

    $conn->commit();
    echo json_encode([
        'ok' => true,
        'message' => "Department Import completed: {$success_count} rows processed successfully, {$error_count} rows failed or skipped."
    ]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['ok' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}

$conn->close();

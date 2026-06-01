<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || !rbac_session_has_it_console_access()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '[]', true);
if (!is_array($payload)) {
    $payload = $_POST;
}
$rows = $payload['rows'] ?? [];
if (!is_array($rows) || empty($rows)) {
    echo json_encode(['ok' => false, 'message' => 'No changes to save']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');
require_once __DIR__ . '/includes/leave_policy_settings.php';
leave_policy_ensure_quota_table($conn);

$allowedRoles = ['Admin', 'Frontdesk', 'Specialist', 'Department Head', 'Centre Head', 'IT Support', 'Super Admin'];
$updated = 0;
$errors = [];

foreach ($rows as $row) {
    if (!is_array($row)) {
        continue;
    }
    $uid = (int)($row['user_id'] ?? 0);
    if ($uid <= 0) {
        continue;
    }

    $roleIn = "'" . implode(
        "','",
        array_map(static function (string $r) use ($conn): string {
            return $conn->real_escape_string($r);
        }, $allowedRoles)
    ) . "'";
    $found = null;
    $chkRes = $conn->query("SELECT role FROM users WHERE id = $uid AND role IN ($roleIn) LIMIT 1");
    if ($chkRes) {
        $found = $chkRes->fetch_assoc();
    }
    if (!$found) {
        $errors[] = "User #$uid is not eligible.";
        continue;
    }
    $roleVal = (string)($found['role'] ?? '');
    $policy = leave_policy_get_settings($conn);

    $clear = !empty($row['clear']) || trim((string)($row['probation_start'] ?? '')) === '';
    if ($clear) {
        if (!leave_policy_clear_user_probation_start($conn, $uid)) {
            $errors[] = "Could not clear cycle for user #$uid.";
            continue;
        }
    } else {
        $parsed = leave_policy_parse_date_input((string)($row['probation_start'] ?? ''));
        if ($parsed === null) {
            $errors[] = "Invalid date for user #$uid.";
            continue;
        }
        if (!leave_policy_set_user_probation_start($conn, $uid, $parsed)) {
            $errors[] = "Could not set cycle for user #$uid.";
            continue;
        }
    }

    leave_policy_sync_earned_leave_balance($conn, $uid, $roleVal, $policy);
    $updated++;
}

$conn->close();

if ($updated === 0 && !empty($errors)) {
    echo json_encode(['ok' => false, 'message' => implode(' ', $errors)]);
    exit;
}

$msg = $updated > 0
    ? "Updated personal cycle for $updated staff member(s). EL balances recalculated."
    : 'Nothing updated.';
if (!empty($errors)) {
    $msg .= ' ' . implode(' ', $errors);
}

echo json_encode(['ok' => $updated > 0, 'message' => $msg, 'updated' => $updated]);

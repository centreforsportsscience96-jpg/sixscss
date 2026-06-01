<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_session_has_it_console_access()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '[]', true);
if (!is_array($payload)) {
    $payload = $_POST;
}
$rows = $payload['balances'] ?? [];
if (!is_array($rows) || empty($rows)) {
    echo json_encode(['ok' => false, 'message' => 'No balances to save']);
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

$updated = 0;
foreach ($rows as $row) {
    if (!is_array($row)) {
        continue;
    }
    $uid = (int)($row['user_id'] ?? 0);
    $bal = (float)($row['cmpl_balance'] ?? 0);
    if ($uid <= 0) {
        continue;
    }
    if ($bal < 0) {
        $bal = 0.0;
    }
    if ($bal > 99) {
        $bal = 99.0;
    }

    $chk = $conn->prepare("SELECT id FROM users WHERE id = ? AND role IN ('Specialist', 'Centre Head', 'Department Head', 'IT Support') LIMIT 1");
    if (!$chk) {
        continue;
    }
    $chk->bind_param('i', $uid);
    $chk->execute();
    $found = $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$found) {
        continue;
    }

    $conn->query("INSERT IGNORE INTO consultant_leave_quotas (user_id, cmpl_balance) VALUES ($uid, 0)");
    $st = $conn->prepare('UPDATE consultant_leave_quotas SET cmpl_balance = ? WHERE user_id = ?');
    if ($st) {
        $st->bind_param('di', $bal, $uid);
        if ($st->execute()) {
            $updated++;
        }
        $st->close();
    }
}
$conn->close();

echo json_encode([
    'ok' => true,
    'message' => $updated > 0 ? "Updated complimentary leave for $updated staff member(s)." : 'Nothing updated.',
    'updated' => $updated,
]);

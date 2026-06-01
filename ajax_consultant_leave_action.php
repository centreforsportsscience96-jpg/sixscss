<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !in_array(rbac_session_effective_role(), ['Super Admin', 'Director'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$data = [];
if (!empty($_POST)) {
    $data = $_POST;
} else {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw ?: '[]', true);
    if (is_array($json)) {
        $data = $json;
    } elseif (is_string($raw) && trim($raw) !== '') {
        parse_str($raw, $parsed);
        if (is_array($parsed) && !empty($parsed)) {
            $data = $parsed;
        }
    }
}
if (!is_array($data) || empty($data)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request payload']);
    exit;
}

$id = (int) ($data['application_id'] ?? 0);
$action = strtolower(trim((string) ($data['action'] ?? '')));
if ($id <= 0 || !in_array($action, ['approve', 'reject'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request']);
    exit;
}

$reviewer_id = (int) ($_SESSION['user_id'] ?? 0);
$status = $action === 'approve' ? 'approved' : 'rejected';

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);

$st = $conn->prepare(
    'UPDATE consultant_leave_applications SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = ?'
);
if (!$st) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Prepare failed']);
    exit;
}
$pending = 'pending';

// If rejecting, we need to restore the quota
if ($status === 'rejected') {
    $q_info = $conn->prepare("SELECT leave_type, no_of_days, user_id FROM consultant_leave_applications WHERE id = ? AND status = ?");
    if ($q_info) {
        $q_info->bind_param('is', $id, $pending);
        $q_info->execute();
        $res_info = $q_info->get_result();
        if ($res_info && ($row_info = $res_info->fetch_assoc())) {
            $ltype = $row_info['leave_type'];
            $ndays = (float)$row_info['no_of_days'];
            $uid = (int)$row_info['user_id'];
            $col = null;
            if ($ltype === 'EL') {
                $col = 'el_balance';
            } elseif ($ltype === 'SL') {
                $col = 'sl_balance';
            } elseif ($ltype === 'RH') {
                $col = 'rh_balance';
            } elseif ($ltype === 'CMPL') {
                $col = 'cmpl_balance';
            }
            if ($col !== null) {
                $conn->query("UPDATE consultant_leave_quotas SET $col = $col + $ndays WHERE user_id = $uid");
            }
        }
        $q_info->close();
    }
}

$st->bind_param('siis', $status, $reviewer_id, $id, $pending);
$st->execute();
$affected = $st->affected_rows;
$st->close();

if ($affected <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Application not found or already processed']);
    exit;
}

$to_email = '';
$uname = '';
$q = $conn->prepare(
    'SELECT u.username, u.full_name FROM consultant_leave_applications c INNER JOIN users u ON u.id = c.user_id WHERE c.id = ? LIMIT 1'
);
if ($q) {
    $q->bind_param('i', $id);
    $q->execute();
    $r = $q->get_result()->fetch_assoc();
    $q->close();
    if ($r) {
        $to_email = trim((string) ($r['username'] ?? ''));
        $uname = trim((string) ($r['full_name'] ?? ''));
    }
}

if ($to_email !== '' && filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
    require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
    $subj = 'Leave application ' . $status . ' — CSS';
    $body = '<p>Hi ' . htmlspecialchars($uname !== '' ? $uname : 'there') . ',</p><p>Your leave application has been <strong>' . htmlspecialchars($status) . '</strong> by Super Admin/Director.</p><p>— Sports Science Engine</p>';
    @send_ilitmysport_mail($to_email, $subj, $body, 'info', []);
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Leave application updated.']);

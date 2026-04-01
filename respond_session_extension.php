<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !in_array(($_SESSION['role'] ?? ''), ['Athlete', 'Visitor'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$extension_id = (int)($_POST['extension_id'] ?? 0);
$decision = trim((string)($_POST['decision'] ?? '')); // approved | rejected
$reason = trim((string)($_POST['reason'] ?? '')); // not_extended | other
$note = trim((string)($_POST['note'] ?? ''));
if ($extension_id <= 0 || !in_array($decision, ['approved', 'rejected'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid payload']);
    exit;
}
if ($decision === 'rejected' && !in_array($reason, ['not_extended', 'other'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Select a rejection reason']);
    exit;
}
if ($decision === 'rejected' && $reason === 'other' && $note === '') {
    echo json_encode(['ok' => false, 'message' => 'Please enter a reason']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$has_users_registration_id = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
$reg_id = 0;
if ($has_users_registration_id && $has_users_registration_id->num_rows > 0) {
    $u = $conn->query("SELECT registration_id FROM users WHERE id = " . (int)$user_id . " LIMIT 1");
    if ($u && ($ur = $u->fetch_assoc())) {
        $reg_id = (int)($ur['registration_id'] ?? 0);
    }
}
if ($reg_id <= 0) {
    $login = $conn->query("SELECT username FROM users WHERE id = " . (int)$user_id . " LIMIT 1");
    $email = ($login && ($lr = $login->fetch_assoc())) ? strtolower(trim((string)($lr['username'] ?? ''))) : '';
    if ($email !== '') {
        $r = $conn->query("SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(email,''))) = '" . $conn->real_escape_string($email) . "' ORDER BY reg_date DESC, id DESC LIMIT 1");
        if ($r && ($rr = $r->fetch_assoc())) {
            $reg_id = (int)($rr['id'] ?? 0);
        }
    }
}
if ($reg_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration is not linked to this account']);
    exit;
}

$ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
if (!$ext_tbl || $ext_tbl->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'No extension request found']);
    exit;
}

$chk = $conn->prepare("SELECT id, registration_id FROM session_extensions WHERE id = ? AND registration_id = ? AND COALESCE(extension_status,'pending') = 'pending' LIMIT 1");
$chk->bind_param('ii', $extension_id, $reg_id);
$chk->execute();
$row = $chk->get_result()->fetch_assoc();
$chk->close();
if (!$row) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Request already handled or not found']);
    exit;
}
$reg_for_ext = (int)($row['registration_id'] ?? 0);

$status = $decision === 'approved' ? 'approved' : 'rejected';
$active_block = $decision === 'approved' ? 1 : 0;
$resp_reason = $decision === 'approved' ? null : $reason;
$resp_note = $decision === 'approved' ? null : ($note !== '' ? $note : null);

$upd = $conn->prepare("UPDATE session_extensions SET extension_status = ?, athlete_response_reason = ?, athlete_response_note = ?, athlete_responded_at = NOW(), active_block = ? WHERE id = ? AND registration_id = ?");
$upd->bind_param('sssiii', $status, $resp_reason, $resp_note, $active_block, $extension_id, $reg_id);
$ok = $upd->execute();
$upd->close();

if ($ok && $reg_for_ext > 0) {
    if ($decision === 'approved') {
        $sync = $conn->prepare("UPDATE registrations SET appointment_status = 'Extended' WHERE id = ?");
        if ($sync) {
            $sync->bind_param('i', $reg_for_ext);
            $sync->execute();
            $sync->close();
        }
    } else {
        // Rejected means remove temporary extension state and unblock the extra time.
        $sync = $conn->prepare("UPDATE registrations SET appointment_status = 'Allotted' WHERE id = ? AND COALESCE(appointment_status,'') = 'Extended'");
        if ($sync) {
            $sync->bind_param('i', $reg_for_ext);
            $sync->execute();
            $sync->close();
        }
    }
}
$conn->close();

if (!$ok) {
    echo json_encode(['ok' => false, 'message' => 'Could not save response']);
    exit;
}
echo json_encode(['ok' => true, 'message' => 'Response submitted']);


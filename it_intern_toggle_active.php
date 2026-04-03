<?php
/**
 * IT Support: activate/deactivate intern login (users.active). Blocked at login when active = 0.
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!rbac_session_can_toggle_intern_login()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
$want_active = isset($_POST['active']) ? (int)$_POST['active'] : -1;
if ($registration_id <= 0 || ($want_active !== 0 && $want_active !== 1)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$chk = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' AND COALESCE(certificate_issued, 0) = 1 LIMIT 1");
if (!$chk) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$chk->bind_param('i', $registration_id);
$chk->execute();
$res = $chk->get_result();
$ok_reg = $res && $res->num_rows > 0;
$chk->close();
if (!$ok_reg) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Past intern not found or certificate not issued.']);
    exit;
}

$ca = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
if (!$ca || $ca->num_rows === 0) {
    $conn->query('ALTER TABLE users ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1');
}

$has_reg = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
$has_reg = $has_reg && $has_reg->num_rows > 0;

$user = null;
if ($has_reg) {
    $st = $conn->prepare("SELECT id FROM users WHERE role = 'Interns' AND registration_id = ? LIMIT 1");
    if ($st) {
        $st->bind_param('i', $registration_id);
        $st->execute();
        $r = $st->get_result();
        $user = $r && $r->num_rows > 0 ? $r->fetch_assoc() : null;
        $st->close();
    }
} else {
    $uname = 'INT' . str_pad((string)$registration_id, 5, '0', STR_PAD_LEFT);
    $st = $conn->prepare("SELECT id FROM users WHERE role = 'Interns' AND username = ? LIMIT 1");
    if ($st) {
        $st->bind_param('s', $uname);
        $st->execute();
        $r = $st->get_result();
        $user = $r && $r->num_rows > 0 ? $r->fetch_assoc() : null;
        $st->close();
    }
}

if (!$user) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'No login account for this intern.']);
    exit;
}

$uid = (int)$user['id'];
$upd = $conn->prepare('UPDATE users SET active = ? WHERE id = ? AND role = ?');
if (!$upd) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$role = 'Interns';
$upd->bind_param('iis', $want_active, $uid, $role);
if (!$upd->execute()) {
    $upd->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not update account status']);
    exit;
}
$upd->close();
$conn->close();

echo json_encode([
    'ok' => true,
    'active' => $want_active,
    'message' => $want_active ? 'Account activated. The intern can log in again.' : 'Account deactivated. The intern cannot log in until reactivated.',
]);

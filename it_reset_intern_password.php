<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

$allowed = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? $_GET['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid registration ID']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

// Column for IT to see last-set intern password (plain, for display only)
$col = $conn->query("SHOW COLUMNS FROM users LIKE 'intern_password_display'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN intern_password_display VARCHAR(64) NULL DEFAULT NULL");
}

$has_reg = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
$has_reg = $has_reg && $has_reg->num_rows > 0;

// Check if user exists for this intern
$user = null;
if ($has_reg) {
    $st = $conn->prepare("SELECT id, username FROM users WHERE role = 'Interns' AND registration_id = ? LIMIT 1");
    if ($st) {
        $st->bind_param("i", $registration_id);
        $st->execute();
        $res = $st->get_result();
        $user = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
        $st->close();
    }
}

$plain_password = bin2hex(random_bytes(4)); // 8-char hex
$password_hash = password_hash($plain_password, PASSWORD_DEFAULT);

if ($user) {
    // Update existing user password and store plain for IT display
    $col_disp = $conn->query("SHOW COLUMNS FROM users LIKE 'intern_password_display'");
    $set_display = ($col_disp && $col_disp->num_rows > 0) ? ", intern_password_display = ?" : "";
    $stmt = $conn->prepare("UPDATE users SET password_hash = ?" . $set_display . " WHERE id = ?");
    if (!$stmt) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Database error']);
        exit;
    }
    $uid = (int)$user['id'];
    if ($set_display !== "") {
        $stmt->bind_param("ssi", $password_hash, $plain_password, $uid);
    } else {
        $stmt->bind_param("si", $password_hash, $uid);
    }
    if (!$stmt->execute()) {
        $stmt->close();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Could not update password']);
        exit;
    }
    $stmt->close();
    $conn->close();
    echo json_encode(['ok' => true, 'username' => $user['username'], 'password' => $plain_password, 'message' => 'Password reset. Share with the intern.']);
    exit;
}

// No user: create one (same as submit_data.php logic); store plain password for IT display
$unique_id = 'INT' . str_pad((string)$registration_id, 5, '0', STR_PAD_LEFT);
$col_disp = $conn->query("SHOW COLUMNS FROM users LIKE 'intern_password_display'");
$ins_col = ($col_disp && $col_disp->num_rows > 0) ? ", intern_password_display" : "";
$ins_val = ($col_disp && $col_disp->num_rows > 0) ? ", ?" : "";
$ins = $conn->prepare("INSERT INTO users (username, password_hash, role, registration_id" . $ins_col . ") VALUES (?, ?, 'Interns', ?" . $ins_val . ")");
if (!$ins) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not create login']);
    exit;
}
if ($ins_col !== "") {
    $ins->bind_param("ssis", $unique_id, $password_hash, $registration_id, $plain_password);
} else {
    $ins->bind_param("ssi", $unique_id, $password_hash, $registration_id);
}
if (!$ins->execute()) {
    $ins->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Username may already exist or database error']);
    exit;
}
$ins->close();
$conn->close();
echo json_encode(['ok' => true, 'username' => $unique_id, 'password' => $plain_password, 'message' => 'Login created. Share with the intern.']);

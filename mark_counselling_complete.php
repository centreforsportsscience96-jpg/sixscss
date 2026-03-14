<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Invalid registration']);
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$staff_id = null;
if ($user_id > 0) {
    $cr = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
    if ($cr && $cr->num_rows > 0) {
        $stmt = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role = 'Specialist'");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        $row = $r ? $r->fetch_assoc() : null;
        if ($row !== null && isset($row['staff_id']) && $row['staff_id'] !== null) {
            $staff_id = (int)$row['staff_id'];
        }
        $stmt->close();
    }
    if ($staff_id === null) {
        $col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
        if ($col && $col->num_rows > 0) {
            $r2 = $conn->query("SELECT staff_id FROM staff WHERE user_id = " . $user_id . " LIMIT 1");
            if ($r2 && $r2->num_rows > 0) {
                $staff_id = (int)$r2->fetch_row()[0];
            }
        }
    }
}
if ($staff_id === null) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Staff not linked']);
}

$cc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_completed'");
if (!$cc || $cc->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_completed TINYINT(1) NOT NULL DEFAULT 0");
}

$chk = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND counsellor_staff_id = ?");
$chk->bind_param("ii", $registration_id, $staff_id);
$chk->execute();
if ($chk->get_result()->num_rows === 0) {
    $chk->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Not assigned to you for counselling']);
}
$chk->close();

// Only set counselling_completed. Front desk sends to department HOD after payment (via "Send to Department").
$upd = $conn->prepare("UPDATE registrations SET counselling_completed = 1 WHERE id = ? AND counsellor_staff_id = ?");
$upd->bind_param("ii", $registration_id, $staff_id);
if (!$upd->execute() || $conn->affected_rows === 0) {
    $upd->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Update failed']);
}
$upd->close();
$conn->close();
sendJson(['ok' => true, 'message' => 'Counselling marked complete. Athlete will appear at the front desk (Proceed to pay). Front desk will send them to the department HOD after payment.']);

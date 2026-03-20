<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int) ($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid registration_id']);
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Session error']);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

// Resolve current user's staff_id (users.staff_id or staff.user_id)
$staff_id = null;
$cr = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
if ($cr && $cr->num_rows > 0) {
    $stmt = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role = 'Specialist'");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && ($row = $r->fetch_assoc()) && !empty($row['staff_id'])) {
            $staff_id = (int) $row['staff_id'];
        }
        $stmt->close();
    }
}
if ($staff_id === null) {
    $stmt = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && $row = $r->fetch_assoc()) {
            $staff_id = (int) $row['staff_id'];
        }
        $stmt->close();
    }
}

if ($staff_id === null) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Your account is not linked to a staff record.']);
    exit;
}

// Ensure counselling_status column exists
$cr2 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_status'");
if (!$cr2 || $cr2->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_status VARCHAR(32) NULL DEFAULT NULL");
}

// Only the assigned counsellor can mark as completed
$check = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND counsellor_staff_id = ?");
$check->bind_param("ii", $registration_id, $staff_id);
$check->execute();
$res = $check->get_result();
if (!$res || $res->num_rows === 0) {
    $check->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'You are not the assigned counsellor for this registration.']);
    exit;
}
$check->close();

$stmt = $conn->prepare("UPDATE registrations SET counselling_status = 'completed' WHERE id = ? AND counsellor_staff_id = ?");
$stmt->bind_param("ii", $registration_id, $staff_id);
$done = $stmt->execute() && $stmt->affected_rows > 0;
$stmt->close();
$conn->close();

if (!$done) {
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
echo json_encode(['ok' => true, 'message' => 'Session marked as Completed. Front Desk will see the status and can process payment.']);

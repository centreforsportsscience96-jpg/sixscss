<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Athlete') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
$department_id = (int)($_POST['department_id'] ?? 0);
$requested_date = trim($_POST['requested_date'] ?? '');
$slot_start = trim($_POST['slot_start'] ?? '');
$slot_end = trim($_POST['slot_end'] ?? '');

if ($registration_id <= 0 || $department_id <= 0 || $requested_date === '' || $slot_start === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing required fields']);
    exit;
}

$ts = strtotime($requested_date);
if (!$ts || date('Y-m-d', $ts) !== $requested_date) {
    echo json_encode(['ok' => false, 'message' => 'Invalid date']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

// Ensure appointment_requests table exists
$conn->query("CREATE TABLE IF NOT EXISTS appointment_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    department_id INT NOT NULL,
    requested_date DATE NOT NULL,
    slot_start_time TIME NOT NULL,
    slot_end_time TIME NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    assigned_staff_id INT NULL DEFAULT NULL,
    assigned_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dept_status (department_id, status),
    INDEX idx_reg (registration_id)
)");

// Verify this registration belongs to the logged-in athlete and is referred to this department
$stmt = $conn->prepare("SELECT r.id, r.email, r.referred_to_department_id FROM registrations r INNER JOIN users u ON LOWER(TRIM(r.email)) = LOWER(TRIM(u.username)) AND u.role = 'Athlete' AND u.id = ? WHERE r.id = ? AND LOWER(TRIM(COALESCE(r.category,''))) IN ('athlete', 'special_athlete') LIMIT 1");
$stmt->bind_param("ii", $user_id, $registration_id);
$stmt->execute();
$res = $stmt->get_result();
$stmt->close();
if (!$res || $res->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found or you can only book for your referred department']);
    exit;
}
$reg = $res->fetch_assoc();
$referred_dept_id = (int)($reg['referred_to_department_id'] ?? 0);
if ($referred_dept_id !== $department_id) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'You can only book appointments for the department you were referred to']);
    exit;
}

// Normalize time to HH:MM:00
if (preg_match('/^(\d{1,2}):(\d{2})/', $slot_start, $m)) {
    $slot_start_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
} else {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid slot time']);
    exit;
}
if (preg_match('/^(\d{1,2}):(\d{2})/', $slot_end, $m)) {
    $slot_end_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
} else {
    $slot_end_time = $slot_start_time;
}

// Check no duplicate pending request same date+slot for this registration
$dup = $conn->prepare("SELECT id FROM appointment_requests WHERE registration_id = ? AND requested_date = ? AND slot_start_time = ? AND status = 'pending'");
$dup->bind_param("iss", $registration_id, $requested_date, $slot_start_time);
$dup->execute();
if ($dup->get_result()->num_rows > 0) {
    $dup->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'You already have a pending request for this date and time']);
    exit;
}
$dup->close();

$ins = $conn->prepare("INSERT INTO appointment_requests (registration_id, department_id, requested_date, slot_start_time, slot_end_time, status) VALUES (?, ?, ?, ?, ?, 'pending')");
$ins->bind_param("iisss", $registration_id, $department_id, $requested_date, $slot_start_time, $slot_end_time);
$done = $ins->execute();
$new_request_id = $done ? (int) $conn->insert_id : 0;
$ins->close();
if ($done && $new_request_id > 0) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notify_appointment_request($conn, $new_request_id, $department_id, $registration_id, $requested_date, $slot_start_time, $slot_end_time);
}
$conn->close();

if (!$done) {
    echo json_encode(['ok' => false, 'message' => 'Failed to submit request']);
    exit;
}
echo json_encode(['ok' => true, 'message' => 'Appointment request submitted. The department HOD will assign a specialist and you will see the appointment once confirmed.']);
?>

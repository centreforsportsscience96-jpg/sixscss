<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int) ($_POST['registration_id'] ?? 0);
$staff_id = (int) ($_POST['staff_id'] ?? 0);
$appointment_date = trim($_POST['appointment_date'] ?? '');
$appointment_time = trim($_POST['appointment_time'] ?? '');
if ($registration_id <= 0 || $staff_id <= 0 || $appointment_date === '' || $appointment_time === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing registration_id, staff_id, appointment_date, or appointment_time']);
    exit;
}

$ts = strtotime($appointment_date);
if (!$ts || date('Y-m-d', $ts) !== $appointment_date) {
    echo json_encode(['ok' => false, 'message' => 'Invalid appointment_date']);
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

// Ensure registrations has appointment columns (session allotment only — used after counselling is done)
foreach (['appointment_status', 'allotted_staff_id', 'appointment_date', 'appointment_time'] as $c) {
    $r = $conn->query("SHOW COLUMNS FROM registrations LIKE '$c'");
    if (!$r || $r->num_rows === 0) {
        if ($c === 'appointment_status') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_status VARCHAR(50) NULL DEFAULT NULL");
        if ($c === 'allotted_staff_id') $conn->query("ALTER TABLE registrations ADD COLUMN allotted_staff_id INT NULL DEFAULT NULL");
        if ($c === 'appointment_date') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_date DATE NULL DEFAULT NULL");
        if ($c === 'appointment_time') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_time TIME NULL DEFAULT NULL");
    }
}

// Normalize time to HH:MM or HH:MM:SS for TIME column
if (preg_match('/^(\d{1,2}):(\d{2})/', $appointment_time, $m)) {
    $appointment_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
}

// Only allow assigning to Specialists/Counsellors who have marked attendance as "In Office" today
$today = date('Y-m-d');
$attendance_table = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
if ($attendance_table && $attendance_table->num_rows > 0) {
    $check = $conn->prepare("
        SELECT 1 FROM staff st
        INNER JOIN users u ON u.id = st.user_id AND u.role = 'Specialist'
        INNER JOIN specialist_attendance a ON a.user_id = u.id AND a.attendance_date = ? AND a.start_type = 'in_office' AND a.end_ts IS NULL
        WHERE st.staff_id = ?
    ");
    if ($check) {
        $check->bind_param("si", $today, $staff_id);
        $check->execute();
        $check_res = $check->get_result();
        if (!$check_res || $check_res->num_rows === 0) {
            $check->close();
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'This Specialist/Counsellor is not marked In Office today. Assignments are only allowed for staff who have marked their attendance as In Office.']);
            exit;
        }
        $check->close();
    }
}

$stmt = $conn->prepare("UPDATE registrations SET allotted_staff_id = ?, appointment_status = 'Allotted', appointment_date = ?, appointment_time = ? WHERE id = ?");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
$stmt->bind_param("issi", $staff_id, $appointment_date, $appointment_time, $registration_id);
$done = $stmt->execute() && $stmt->affected_rows > 0;
$stmt->close();

// Record this session allocation in session_allocations (run session_allocations_table.sql once if table missing)
if ($done) {
    $conn->query("CREATE TABLE IF NOT EXISTS session_allocations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        staff_id INT NOT NULL,
        session_type VARCHAR(20) NOT NULL DEFAULT 'counselling',
        scheduled_date DATE NOT NULL,
        scheduled_time TIME NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'scheduled',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_registration (registration_id),
        INDEX idx_staff (staff_id),
        INDEX idx_scheduled (scheduled_date, scheduled_time)
    )");
    $ins = $conn->prepare("INSERT INTO session_allocations (registration_id, staff_id, session_type, scheduled_date, scheduled_time, status) VALUES (?, ?, 'regular', ?, ?, 'scheduled')");
    if ($ins) {
        $ins->bind_param("iiss", $registration_id, $staff_id, $appointment_date, $appointment_time);
        $ins->execute();
        $ins->close();
    }
}
$conn->close();

if (!$done) {
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}
echo json_encode(['ok' => true, 'message' => 'Appointment booked successfully']);

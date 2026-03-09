<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
<<<<<<< Updated upstream
<<<<<<< Updated upstream
=======

>>>>>>> Stashed changes
=======

>>>>>>> Stashed changes
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

<<<<<<< Updated upstream
<<<<<<< Updated upstream
$registration_id = (int)($_POST['registration_id'] ?? 0);
$staff_id = (int)($_POST['staff_id'] ?? 0);
if ($registration_id <= 0 || $staff_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing registration or counsellor']);
=======
=======
>>>>>>> Stashed changes
$registration_id = (int) ($_POST['registration_id'] ?? 0);
$counsellor_staff_id = (int) ($_POST['counsellor_staff_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing or invalid registration_id']);
<<<<<<< Updated upstream
>>>>>>> Stashed changes
=======
>>>>>>> Stashed changes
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

<<<<<<< Updated upstream
<<<<<<< Updated upstream
$cc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'");
if (!$cc || $cc->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counsellor_staff_id INT NULL DEFAULT NULL");
}

$chk = $conn->query("SELECT staff_id FROM staff WHERE staff_id = $staff_id AND role IN ('Specialist', 'Department Head')");
if (!$chk || $chk->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid counsellor']);
    exit;
}

$stmt = $conn->prepare("UPDATE registrations SET counsellor_staff_id = ?, counselling_completed = 0 WHERE id = ?");
$stmt->bind_param("ii", $staff_id, $registration_id);
if (!$stmt->execute() || $conn->affected_rows === 0) {
    $stmt->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}
$stmt->close();
$conn->close();
echo json_encode(['ok' => true, 'message' => 'Athlete assigned. They will appear in that specialist\'s Counsellor tab (they may need to refresh that page).']);
=======
=======
>>>>>>> Stashed changes
// Ensure registrations has counsellor_staff_id and counselling_status columns
$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counsellor_staff_id INT NULL DEFAULT NULL");
}
$cr2 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_status'");
if (!$cr2 || $cr2->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_status VARCHAR(32) NULL DEFAULT NULL");
}

// If clearing assignment (counsellor_staff_id = 0 or not sent), allow it
if ($counsellor_staff_id <= 0) {
    $stmt = $conn->prepare("UPDATE registrations SET counsellor_staff_id = NULL, counselling_status = NULL WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $registration_id);
        $done = $stmt->execute() && $stmt->affected_rows >= 0;
        $stmt->close();
        $conn->close();
        echo json_encode(['ok' => true, 'message' => 'Counsellor assignment cleared.']);
        exit;
    }
}

// Only allow assigning to staff who are In Office today
$today = date('Y-m-d');
$attendance_table = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
if (!$attendance_table || $attendance_table->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Attendance system not available. Cannot assign counsellor.']);
    exit;
}

$check = $conn->prepare("
    SELECT 1 FROM staff st
    INNER JOIN users u ON u.id = st.user_id AND u.role = 'Specialist'
    INNER JOIN specialist_attendance a ON a.user_id = u.id AND a.attendance_date = ? AND a.start_type = 'in_office' AND a.end_ts IS NULL
    WHERE st.staff_id = ?
");
if (!$check) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Validation error']);
    exit;
}
$check->bind_param("si", $today, $counsellor_staff_id);
$check->execute();
$check_res = $check->get_result();
if (!$check_res || $check_res->num_rows === 0) {
    $check->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'This Counsellor is not marked In Office today. You can only assign Counsellors who have marked their attendance as In Office.']);
    exit;
}
$check->close();

// Counselling scheduled date/time (default today 1 PM if not provided)
$counselling_date = trim($_POST['counselling_date'] ?? '');
$counselling_time = trim($_POST['counselling_time'] ?? '');
if ($counselling_date === '') $counselling_date = date('Y-m-d');
if ($counselling_time === '') $counselling_time = '13:00';
$ts = strtotime($counselling_date);
if ($ts) $counselling_date = date('Y-m-d', $ts);
if (preg_match('/^(\d{1,2}):(\d{2})/', $counselling_time, $m)) $counselling_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);

foreach (['counselling_scheduled_date', 'counselling_scheduled_time'] as $col) {
    $cx = $conn->query("SHOW COLUMNS FROM registrations LIKE '" . $conn->real_escape_string($col) . "'");
    if (!$cx || $cx->num_rows === 0) {
        if ($col === 'counselling_scheduled_date') $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_date DATE NULL DEFAULT NULL");
        if ($col === 'counselling_scheduled_time') $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_time TIME NULL DEFAULT NULL");
    }
}

$stmt = $conn->prepare("UPDATE registrations SET counsellor_staff_id = ?, counselling_status = 'assigned_to_counsellor', counselling_scheduled_date = ?, counselling_scheduled_time = ? WHERE id = ?");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
$stmt->bind_param("issi", $counsellor_staff_id, $counselling_date, $counselling_time, $registration_id);
$done = $stmt->execute() && $stmt->affected_rows > 0;
$stmt->close();
$conn->close();

if (!$done) {
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}
echo json_encode(['ok' => true, 'message' => 'Counsellor assigned successfully.']);
<<<<<<< Updated upstream
>>>>>>> Stashed changes
=======
>>>>>>> Stashed changes

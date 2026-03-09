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

$registration_id = (int)($_POST['registration_id'] ?? 0);
$staff_id = (int)($_POST['staff_id'] ?? $_POST['counsellor_staff_id'] ?? 0);
if ($registration_id <= 0 || $staff_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing registration or counsellor']);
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

$cc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'");
if (!$cc || $cc->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counsellor_staff_id INT NULL DEFAULT NULL");
}

$chk = $conn->query("SELECT staff_id FROM staff WHERE staff_id = " . $staff_id . " AND role IN ('Specialist', 'Department Head')");
if (!$chk || $chk->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid counsellor']);
    exit;
}

// Use front desk's current time when provided (so scheduler shows assignment time); otherwise server time
$assignment_date = trim($_POST['assignment_date'] ?? '');
$assignment_time = trim($_POST['assignment_time'] ?? '');
if ($assignment_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $assignment_date)
    && $assignment_time !== '' && preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $assignment_time)) {
    $counselling_date = $assignment_date;
    if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $assignment_time, $m)) {
        $counselling_time = sprintf('%02d:%02d:%02d', (int)$m[1], (int)$m[2], isset($m[3]) ? (int)$m[3] : 0);
    } else {
        $counselling_time = date('H:i:s');
    }
} else {
    $counselling_date = date('Y-m-d');
    $counselling_time = date('H:i:s');
}
foreach (['counselling_scheduled_date', 'counselling_scheduled_time'] as $col) {
    $cx = $conn->query("SHOW COLUMNS FROM registrations LIKE '" . $conn->real_escape_string($col) . "'");
    if (!$cx || $cx->num_rows === 0) {
        if ($col === 'counselling_scheduled_date') $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_date DATE NULL DEFAULT NULL");
        if ($col === 'counselling_scheduled_time') $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_time TIME NULL DEFAULT NULL");
    }
}

$stmt = $conn->prepare("UPDATE registrations SET counsellor_staff_id = ?, counselling_completed = 0, counselling_scheduled_date = ?, counselling_scheduled_time = ? WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) != 'intern'");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
$stmt->bind_param("issi", $staff_id, $counselling_date, $counselling_time, $registration_id);
$stmt->execute();
$affected = $conn->affected_rows;
$stmt->close();
$conn->close();

if ($affected === 0) {
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}
echo json_encode(['ok' => true, 'message' => 'Athlete assigned. They will appear in that specialist\'s Counsellor tab (they may need to refresh that page).']);

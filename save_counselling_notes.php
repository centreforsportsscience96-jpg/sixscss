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
$note_date = trim($_POST['note_date'] ?? '');
$note_text = trim($_POST['note_text'] ?? '');
$refer_to_department = trim($_POST['refer_to_department'] ?? '');

if ($registration_id <= 0 || !$note_date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $note_date)) {
    sendJson(['ok' => false, 'message' => 'Invalid registration or date']);
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}

// Ensure counselling_notes table exists
$conn->query("CREATE TABLE IF NOT EXISTS counselling_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    staff_id INT NULL,
    note_date DATE NOT NULL,
    note_text TEXT NULL,
    refer_to_department VARCHAR(100) NULL,
    form_data JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_registration (registration_id),
    KEY idx_note_date (note_date)
)");
// Add refer_to_department column if table already existed without it
$col = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'refer_to_department'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE counselling_notes ADD COLUMN refer_to_department VARCHAR(100) NULL AFTER note_text");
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
if ($staff_id === null && $user_id > 0) {
    $stmt = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && $row = $r->fetch_assoc()) {
            $staff_id = (int)$row['staff_id'];
        }
        $stmt->close();
    }
}
if ($staff_id === null && $user_id > 0) {
    $stmt = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && $row = $r->fetch_assoc()) {
            $staff_id = (int)$row['staff_id'];
        }
        $stmt->close();
    }
}

$stmt = $conn->prepare("INSERT INTO counselling_notes (registration_id, staff_id, note_date, note_text, refer_to_department) VALUES (?, ?, ?, ?, ?)");
if (!$stmt) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Statement error']);
}
$stmt->bind_param("iisss", $registration_id, $staff_id, $note_date, $note_text, $refer_to_department);
if (!$stmt->execute()) {
    $stmt->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Save failed']);
}
$stmt->close();
$conn->close();
sendJson(['ok' => true]);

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

$registration_id = (int)($_REQUEST['registration_id'] ?? 0);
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

$tbl = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->close();
    sendJson(['ok' => true, 'note_date' => '', 'note_text' => '', 'refer_to_department' => '', 'notes' => []]);
}
$col_ref = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'refer_to_department'");
if (!$col_ref || $col_ref->num_rows === 0) {
    $conn->query("ALTER TABLE counselling_notes ADD COLUMN refer_to_department VARCHAR(100) NULL AFTER note_text");
}

// Latest note for this registration (prefer current staff's notes, then any)
if ($staff_id !== null) {
    $stmt = $conn->prepare("SELECT note_date, note_text, refer_to_department FROM counselling_notes WHERE registration_id = ? AND staff_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
    $stmt->bind_param("ii", $registration_id, $staff_id);
} else {
    $stmt = $conn->prepare("SELECT note_date, note_text, refer_to_department FROM counselling_notes WHERE registration_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
    $stmt->bind_param("i", $registration_id);
}
$stmt->execute();
$res = $stmt->get_result();
$latest = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
$stmt->close();

// All notes for this registration (for display in modal)
$stmt2 = $conn->prepare("SELECT id, note_date, note_text, refer_to_department, created_at FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, created_at DESC LIMIT 20");
$stmt2->bind_param("i", $registration_id);
$stmt2->execute();
$res2 = $stmt2->get_result();
$notes = [];
while ($row = $res2->fetch_assoc()) {
    $notes[] = ['id' => (int)$row['id'], 'note_date' => $row['note_date'], 'note_text' => $row['note_text'], 'refer_to_department' => $row['refer_to_department'] ?? '', 'created_at' => $row['created_at']];
}
$stmt2->close();
$conn->close();

$note_date = $latest ? $latest['note_date'] : '';
$note_text = $latest ? ($latest['note_text'] ?? '') : '';
$refer_to_department = $latest ? ($latest['refer_to_department'] ?? '') : '';
sendJson(['ok' => true, 'note_date' => $note_date, 'note_text' => $note_text, 'refer_to_department' => $refer_to_department, 'notes' => $notes]);

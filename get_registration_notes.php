<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || !$_SESSION['is_logged_in']) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}
// Allow any logged-in user to view counselling notes (Front Desk, Admin, IT, Specialist, etc.) so notes are always visible when the dashboard is accessible.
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

// Optional: include registration summary for context in the modal
$registration = null;
$reg_row = $conn->query("SELECT full_name, category, sport_type, visit_purpose, referred_to_department FROM registrations WHERE id = " . (int)$registration_id . " LIMIT 1");
if ($reg_row && $reg_row->num_rows > 0) {
    $registration = $reg_row->fetch_assoc();
}

$notes = [];
$tbl = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
if ($tbl && $tbl->num_rows > 0) {
    $col_ref = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'refer_to_department'");
    if (!$col_ref || $col_ref->num_rows === 0) {
        $conn->query("ALTER TABLE counselling_notes ADD COLUMN refer_to_department VARCHAR(100) NULL AFTER note_text");
    }
    $has_form = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'")->num_rows > 0;
    $cols = "cn.id, cn.note_date, cn.note_text, cn.refer_to_department, cn.created_at";
    if ($has_form) $cols .= ", cn.form_data";
    $stmt = $conn->prepare("
        SELECT $cols, s.full_name AS specialist_name
        FROM counselling_notes cn
        LEFT JOIN staff s ON s.staff_id = cn.staff_id
        WHERE cn.registration_id = ?
        ORDER BY cn.note_date DESC, cn.created_at DESC
    ");
    $stmt->bind_param("i", $registration_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $note = [
            'note_date' => $row['note_date'],
            'note_text' => $row['note_text'] ?? '',
            'refer_to_department' => $row['refer_to_department'] ?? '',
            'specialist_name' => $row['specialist_name'] ?? '—',
            'created_at' => $row['created_at'],
        ];
        if ($has_form && !empty($row['form_data'])) {
            $note['form_data'] = is_string($row['form_data']) ? json_decode($row['form_data'], true) : $row['form_data'];
        }
        $notes[] = $note;
    }
    $stmt->close();
}
$conn->close();

sendJson(['ok' => true, 'notes' => $notes, 'registration' => $registration]);

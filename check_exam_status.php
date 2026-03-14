<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
    sendJson(['status' => 'pending', 'message' => 'Unauthorized']);
}

$reg_id = (int)($_SESSION['registration_id'] ?? 0);
if ($reg_id <= 0) {
    sendJson(['status' => 'pending', 'message' => 'No registration']);
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    sendJson(['status' => 'pending', 'message' => 'Database error']);
}

$stmt = $conn->prepare("SELECT batch_number FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
$stmt->bind_param("i", $reg_id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$row || $row['batch_number'] === null || $row['batch_number'] === '') {
    $conn->close();
    sendJson(['status' => 'pending', 'message' => 'Batch not set']);
}

$batch_code = (string)(int)$row['batch_number'];

$stmt2 = $conn->prepare("SELECT status FROM batch_assessments WHERE batch_code = ?");
$stmt2->bind_param("s", $batch_code);
$stmt2->execute();
$res2 = $stmt2->get_result();
$row2 = $res2 ? $res2->fetch_assoc() : null;
$stmt2->close();
$conn->close();

$status = $row2 ? $row2['status'] : 'pending';
sendJson(['status' => $status]);

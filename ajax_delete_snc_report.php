<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !in_array($_SESSION['role'], ['Specialist', 'Director', 'Super Admin'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$report_id = (int) ($input['report_id'] ?? 0);

if ($report_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid report ID.']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed.']);
    exit;
}
$conn->set_charset('utf8mb4');

$user_id = (int) $_SESSION['user_id'];
$is_admin = in_array($_SESSION['role'], ['Director', 'Super Admin']);

$where_clause = "id = ?";
$params = [$report_id];
$types = "i";

// If the user isn't an admin, ensure they own the report via staff mapping
if (!$is_admin) {
    $st = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    $st->bind_param("i", $user_id);
    $st->execute();
    $staff = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$staff) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Specialist profile not found.']);
        exit;
    }

    $where_clause .= " AND specialist_id = ?";
    $params[] = (int) $staff['staff_id'];
    $types .= "i";
}

$dq = $conn->prepare("DELETE FROM snc_session_reports WHERE $where_clause");
$dq->bind_param($types, ...$params);
$dq->execute();
$affected_rows = $dq->affected_rows;
$dq->close();
$conn->close();

if ($affected_rows > 0) {
    echo json_encode(['ok' => true, 'message' => 'Report deleted successfully.']);
} else {
    echo json_encode(['ok' => false, 'message' => 'Report not found or you lack permissions to delete it.']);
}
exit;

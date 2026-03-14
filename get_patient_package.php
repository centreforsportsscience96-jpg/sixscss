<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized', 'package' => null]);
    exit;
}

$registration_id = (int)($_GET['registration_id'] ?? $_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => true, 'package' => null]);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error', 'package' => null]);
    exit;
}

$today = date('Y-m-d');
$tbl = $conn->query("SHOW TABLES LIKE 'patient_packages'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => true, 'package' => null]);
    exit;
}

$stmt = $conn->prepare("
    SELECT id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date, status
    FROM patient_packages
    WHERE registration_id = ? AND status = 'Active' AND validity_end_date >= ?
    ORDER BY id DESC LIMIT 1
");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => true, 'package' => null]);
    exit;
}
$stmt->bind_param("is", $registration_id, $today);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();
$conn->close();

if (!$row) {
    echo json_encode(['ok' => true, 'package' => null]);
    exit;
}

$package = [
    'id' => (int)$row['id'],
    'package_name' => $row['package_name'],
    'physio_total' => (int)$row['physio_total'],
    'physio_used' => (int)$row['physio_used'],
    'physio_remaining' => max(0, (int)$row['physio_total'] - (int)$row['physio_used']),
    'snc_total' => (int)$row['snc_total'],
    'snc_used' => (int)$row['snc_used'],
    'snc_remaining' => max(0, (int)$row['snc_total'] - (int)$row['snc_used']),
    'psych_total' => (int)$row['psych_total'],
    'psych_used' => (int)$row['psych_used'],
    'psych_remaining' => max(0, (int)$row['psych_total'] - (int)$row['psych_used']),
    'validity_end_date' => $row['validity_end_date'],
    'status' => $row['status'],
];
echo json_encode(['ok' => true, 'package' => $package]);

<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

$selected_college = isset($_GET['college']) ? trim($_GET['college']) : '';
$selected_batch = isset($_GET['batch']) ? (int) $_GET['batch'] : null;
if ($selected_batch <= 0)
    $selected_batch = null;

$sql = "SELECT full_name FROM registrations WHERE category = 'intern'";
$params = [];
$types = '';
if ($selected_college !== '') {
    $sql .= " AND LOWER(TRIM(college)) = LOWER(TRIM(?))";
    $params[] = $selected_college;
    $types .= 's';
}
if ($selected_batch !== null) {
    $sql .= " AND batch_number = ?";
    $params[] = $selected_batch;
    $types .= 'i';
}
$sql .= " ORDER BY batch_number ASC, reg_date DESC";
$stmt = null;
if (!empty($params)) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

$filename = 'intern_names_' . date('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
$out = fopen('php://output', 'w');
fprintf($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
fputcsv($out, ['S.No', 'Name']);

$sn = 0;
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $sn++;
        fputcsv($out, [$sn, $row['full_name'] ?? '']);
    }
}

fclose($out);
if ($stmt)
    $stmt->close();
$conn->close();
exit;

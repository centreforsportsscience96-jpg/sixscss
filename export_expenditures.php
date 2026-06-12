<?php
/**
 * CSV export for Other Bills / Expenditures / Purchases.
 * Filters by month and year if m and y parameters are provided, otherwise exports all.
 */
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('Database Connection Failed.');
}
$conn->set_charset('utf8mb4');

$view_month = isset($_GET['m']) && is_numeric($_GET['m']) ? (int)$_GET['m'] : null;
$view_year = isset($_GET['y']) && is_numeric($_GET['y']) ? (int)$_GET['y'] : null;

$sql = "SELECT e.id, e.bill_name, e.total_amount, e.created_at, ei.product_name, ei.amount 
        FROM expenditures e
        LEFT JOIN expenditure_items ei ON ei.expenditure_id = e.id";

$params = [];
$types = '';

if ($view_month !== null && $view_year !== null && $view_month > 0 && $view_year > 0) {
    $sql .= " WHERE MONTH(e.created_at) = ? AND YEAR(e.created_at) = ?";
    $params[] = $view_month;
    $params[] = $view_year;
    $types .= 'ii';
}

$sql .= " ORDER BY e.created_at DESC, e.id DESC, ei.id ASC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
} else {
    $conn->close();
    header('HTTP/1.1 500 Internal Server Error');
    exit('Database query failed.');
}

$filename = 'expenditures_';
if ($view_month !== null && $view_year !== null && $view_month > 0 && $view_year > 0) {
    $filename .= $view_year . '_' . str_pad($view_month, 2, '0', STR_PAD_LEFT) . '_';
} else {
    $filename .= 'all_';
}
$filename .= date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
// Write UTF-8 BOM to prevent Excel encoding issues
fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

fputcsv($out, [
    'Bill ID',
    'Bill Name / Description',
    'Product / Item Name',
    'Item Amount (INR)',
    'Bill Total Amount (INR)',
    'Date Added'
]);

if ($res) {
    while ($row = $res->fetch_assoc()) {
        fputcsv($out, [
            (int)$row['id'],
            (string)($row['bill_name'] ?? ''),
            (string)($row['product_name'] ?? '—'),
            $row['amount'] !== null ? (float)$row['amount'] : '—',
            (float)($row['total_amount'] ?? 0.0),
            !empty($row['created_at']) ? date('Y-m-d H:i:s', strtotime($row['created_at'])) : '—'
        ]);
    }
}

fclose($out);
$stmt->close();
$conn->close();
exit;

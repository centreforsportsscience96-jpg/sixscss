<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$bill_name = trim($_POST['bill_name'] ?? '');
$billing_month = (int)($_POST['m'] ?? date('m'));
$billing_year = (int)($_POST['y'] ?? date('Y'));
$product_names = $_POST['product_name'] ?? [];
$product_amounts = $_POST['product_amount'] ?? [];

if ($bill_name === '') {
    echo json_encode(['ok' => false, 'message' => 'Bill name is required.']);
    exit;
}

if (empty($product_names) || !is_array($product_names)) {
    echo json_encode(['ok' => false, 'message' => 'At least one product item is required.']);
    exit;
}

$items = [];
$total_amount = 0.0;
for ($i = 0; $i < count($product_names); $i++) {
    $p_name = trim($product_names[$i] ?? '');
    $p_amt = (float)($product_amounts[$i] ?? 0.0);
    if ($p_name !== '') {
        $items[] = [
            'name' => $p_name,
            'amount' => $p_amt
        ];
        $total_amount += $p_amt;
    }
}

if (empty($items)) {
    echo json_encode(['ok' => false, 'message' => 'At least one valid product item is required.']);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed.']);
    exit;
}

// Auto-create tables if not exists
$conn->query("
    CREATE TABLE IF NOT EXISTS expenditures (
        id INT AUTO_INCREMENT PRIMARY KEY,
        bill_name VARCHAR(255) NOT NULL,
        total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        billing_month INT NOT NULL,
        billing_year INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");
$conn->query("
    CREATE TABLE IF NOT EXISTS expenditure_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        expenditure_id INT NOT NULL,
        product_name VARCHAR(255) NOT NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        FOREIGN KEY (expenditure_id) REFERENCES expenditures(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("INSERT INTO expenditures (bill_name, total_amount, billing_month, billing_year) VALUES (?, ?, ?, ?)");
    if (!$stmt) {
        throw new Exception($conn->error);
    }
    $stmt->bind_param("sdii", $bill_name, $total_amount, $billing_month, $billing_year);
    $stmt->execute();
    $expenditure_id = $stmt->insert_id;
    $stmt->close();

    $stmt_item = $conn->prepare("INSERT INTO expenditure_items (expenditure_id, product_name, amount) VALUES (?, ?, ?)");
    if (!$stmt_item) {
        throw new Exception($conn->error);
    }
    foreach ($items as $item) {
        $stmt_item->bind_param("isd", $expenditure_id, $item['name'], $item['amount']);
        $stmt_item->execute();
    }
    $stmt_item->close();

    $conn->commit();
    echo json_encode(['ok' => true, 'message' => 'Expenditure saved successfully.']);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['ok' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

$conn->close();

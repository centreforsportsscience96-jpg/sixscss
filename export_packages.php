<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

require_once __DIR__ . '/includes/simple_xlsx_writer.php';

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');

$rows = [];
$rows[] = ['Display Name', 'Name (Slug)', 'Price', 'Duration', 'Category', 'Status'];

$res = $conn->query("SELECT name, display_name, price, duration_info, category, is_active FROM packages ORDER BY sort_order, display_name");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $rows[] = [
            (string) $r['display_name'],
            (string) $r['name'],
            (float) $r['price'],
            (string) ($r['duration_info'] ?? ''),
            (string) ($r['category'] ?? ''),
            ((int) $r['is_active']) === 1 ? 'Active' : 'Inactive',
        ];
    }
}
$conn->close();

xlsx_download(['Packages' => $rows], 'packages_pricing_' . date('Y-m-d') . '.xlsx');

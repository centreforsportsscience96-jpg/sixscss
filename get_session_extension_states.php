<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = trim((string)($_GET['registration_ids'] ?? ''));
if ($raw === '') {
    echo json_encode(['ok' => true, 'states' => []]);
    exit;
}
$parts = array_filter(array_map('trim', explode(',', $raw)));
$ids = [];
foreach ($parts as $p) {
    $v = (int)$p;
    if ($v > 0) $ids[] = $v;
}
$ids = array_values(array_unique($ids));
if (empty($ids)) {
    echo json_encode(['ok' => true, 'states' => []]);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$states = [];
foreach ($ids as $id) {
    $states[(string)$id] = false;
}
$ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
if ($ext_tbl && $ext_tbl->num_rows > 0) {
    $in = implode(',', $ids);
    $q = $conn->query("
        SELECT registration_id, COUNT(*) AS c
        FROM session_extensions
        WHERE registration_id IN (" . $in . ")
          AND COALESCE(extension_status,'pending') IN ('pending','approved')
          AND active_block = 1
        GROUP BY registration_id
    ");
    if ($q) {
        while ($r = $q->fetch_assoc()) {
            $rid = (string)((int)($r['registration_id'] ?? 0));
            if ($rid !== '0') $states[$rid] = ((int)($r['c'] ?? 0) > 0);
        }
    }
}
$conn->close();

echo json_encode(['ok' => true, 'states' => $states]);


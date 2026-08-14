<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

// Used by the Frontdesk "Group Session Booking" tab to search/select multiple
// patients to book into one group session (mirrors api_it_bookable_clients.php).
if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_admin_equivalent()) {
    echo json_encode(['ok' => false, 'clients' => [], 'message' => 'Unauthorized']);
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) {
    echo json_encode(['ok' => true, 'clients' => []]);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'clients' => [], 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$like = '%' . $q . '%';
$id_match = ctype_digit($q) ? (int)$q : 0;

if ($id_match > 0) {
    $sql = "
        SELECT id, full_name, COALESCE(category, '') AS category, COALESCE(sport_type, '') AS sport_type
        FROM registrations
        WHERE LOWER(TRIM(COALESCE(category,''))) != 'intern'
          AND (full_name LIKE ? OR id = ?)
        ORDER BY full_name ASC
        LIMIT 40
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('si', $like, $id_match);
} else {
    $sql = "
        SELECT id, full_name, COALESCE(category, '') AS category, COALESCE(sport_type, '') AS sport_type
        FROM registrations
        WHERE LOWER(TRIM(COALESCE(category,''))) != 'intern'
          AND full_name LIKE ?
        ORDER BY full_name ASC
        LIMIT 40
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $like);
}

$clients = [];
if ($stmt) {
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $clients[] = [
            'id' => (int)$row['id'],
            'full_name' => (string)$row['full_name'],
            'category' => (string)$row['category'],
            'sport_type' => (string)$row['sport_type'],
        ];
    }
    $stmt->close();
}
$conn->close();

echo json_encode(['ok' => true, 'clients' => $clients]);

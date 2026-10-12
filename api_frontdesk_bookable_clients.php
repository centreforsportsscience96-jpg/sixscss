<?php
declare(strict_types=1);
ob_start();
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

// Used by the Frontdesk "Group Session Booking" tab to search/select multiple
// patients to book into one group session (mirrors api_it_bookable_clients.php).
if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_admin_equivalent()) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'clients' => [], 'message' => 'Unauthorized']);
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => true, 'clients' => []]);
    exit;
}

$conn = @new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'clients' => [], 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

// Detect columns on users table safely to prevent MySQL unknown column errors
$user_cols = [];
$uc_res = $conn->query("SHOW COLUMNS FROM users");
if ($uc_res) {
    while ($c = $uc_res->fetch_assoc()) {
        $field = strtolower((string)($c['Field'] ?? ''));
        if ($field !== '') {
            $user_cols[$field] = true;
        }
    }
}

$join_cond = "LOWER(TRIM(u.username)) = LOWER(TRIM(r.email))";
if (isset($user_cols['registration_id'])) {
    $join_cond = "(u.registration_id = r.id OR (r.email IS NOT NULL AND r.email != '' AND LOWER(TRIM(u.username)) = LOWER(TRIM(r.email))))";
}

$susp_conds = [];
if (isset($user_cols['suspended'])) {
    $susp_conds[] = "COALESCE(u.suspended, 0) = 0";
}
if (isset($user_cols['active'])) {
    $susp_conds[] = "(u.active IS NULL OR u.active = 1)";
}
if (isset($user_cols['status'])) {
    $susp_conds[] = "LOWER(TRIM(COALESCE(u.status, ''))) NOT IN ('suspended', 'inactive', 'deactivated')";
}

$susp_clause = "";
if (!empty($susp_conds)) {
    $susp_clause = " AND " . implode(" AND ", $susp_conds);
}

$like = '%' . $q . '%';
$id_match = ctype_digit($q) ? (int)$q : 0;

if ($id_match > 0) {
    $sql = "
        SELECT r.id, r.full_name, COALESCE(r.category, '') AS category, COALESCE(r.sport_type, '') AS sport_type
        FROM registrations r
        LEFT JOIN users u ON $join_cond
        WHERE LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
          AND (r.full_name LIKE ? OR r.id = ?)
          $susp_clause
        GROUP BY r.id, r.full_name, r.category, r.sport_type
        ORDER BY r.full_name ASC
        LIMIT 40
    ";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('si', $like, $id_match);
    }
} else {
    $sql = "
        SELECT r.id, r.full_name, COALESCE(r.category, '') AS category, COALESCE(r.sport_type, '') AS sport_type
        FROM registrations r
        LEFT JOIN users u ON $join_cond
        WHERE LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
          AND r.full_name LIKE ?
          $susp_clause
        GROUP BY r.id, r.full_name, r.category, r.sport_type
        ORDER BY r.full_name ASC
        LIMIT 40
    ";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $like);
    }
}

$clients = [];
if (!empty($stmt)) {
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

if (ob_get_length()) ob_end_clean();
echo json_encode(['ok' => true, 'clients' => $clients]);

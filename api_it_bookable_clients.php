<?php
declare(strict_types=1);
ob_start();
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

$role = strtolower(trim((string)($_SESSION['role'] ?? '')));
$effective = function_exists('rbac_session_effective_role') ? strtolower(trim(rbac_session_effective_role())) : $role;
$allowed = ['it support', 'it', 'admin', 'super admin', 'director', 'centre head', 'department head', 'specialist', 'counsellor', 'staff'];
if (!isset($_SESSION['is_logged_in']) || (!in_array($role, $allowed, true) && !in_array($effective, $allowed, true) && !rbac_session_has_it_console_access())) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'clients' => [], 'message' => 'Unauthorized']);
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));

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

$clients = [];

if ($q === '') {
    $sql = "
        SELECT r.id, r.full_name, COALESCE(r.category, '') AS category, COALESCE(r.sport_type, '') AS sport_type
        FROM registrations r
        LEFT JOIN users u ON $join_cond
        WHERE LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
        $susp_clause
        GROUP BY r.id, r.full_name, r.category, r.sport_type
        ORDER BY r.id DESC
        LIMIT 100
    ";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $clients[] = [
                'id' => (int)$row['id'],
                'full_name' => (string)$row['full_name'],
                'category' => (string)$row['category'],
                'sport_type' => (string)$row['sport_type'],
            ];
        }
    }
} else {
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
            LIMIT 100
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
            LIMIT 100
        ";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('s', $like);
        }
    }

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
}

$conn->close();
if (ob_get_length()) ob_end_clean();
echo json_encode(['ok' => true, 'clients' => $clients]);

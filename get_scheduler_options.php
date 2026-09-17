<?php
ob_start();
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$conn = @new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false]);
    exit;
}

// Detect columns on users table safely
$user_cols = [];
$uc_res = $conn->query("SHOW COLUMNS FROM users");
if ($uc_res) {
    while ($c = $uc_res->fetch_assoc()) {
        $field = strtolower((string)($c['Field'] ?? ''));
        if ($field !== '') $user_cols[$field] = true;
    }
}

$join_cond = "LOWER(TRIM(u.username)) = LOWER(TRIM(r.email))";
if (isset($user_cols['registration_id'])) {
    $join_cond = "(u.registration_id = r.id OR (r.email IS NOT NULL AND r.email != '' AND LOWER(TRIM(u.username)) = LOWER(TRIM(r.email))))";
}

$susp_conds = [];
if (isset($user_cols['suspended'])) $susp_conds[] = "COALESCE(u.suspended, 0) = 0";
if (isset($user_cols['active'])) $susp_conds[] = "(u.active IS NULL OR u.active = 1)";
if (isset($user_cols['status'])) $susp_conds[] = "LOWER(TRIM(COALESCE(u.status, ''))) NOT IN ('suspended', 'inactive', 'deactivated')";

$susp_where = !empty($susp_conds) ? ("WHERE " . implode(" AND ", $susp_conds)) : "";
$susp_and = !empty($susp_conds) ? (" AND " . implode(" AND ", $susp_conds)) : "";

$department_id = isset($_GET['department_id']) ? (int)$_GET['department_id'] : null;

$departments = [];
$dr = $conn->query("SELECT id, name FROM departments ORDER BY name");
if ($dr && $dr->num_rows > 0) {
    while ($r = $dr->fetch_assoc()) $departments[] = ['id' => (int)$r['id'], 'name' => $r['name']];
}

$specialists = [];
$sql = "SELECT s.staff_id, s.full_name, s.department
        FROM staff s
        LEFT JOIN users u ON u.id = s.user_id
        $susp_where";
if ($department_id > 0) {
    $dept_row = $conn->query("SELECT name FROM departments WHERE id = " . $department_id . " LIMIT 1");
    $dept_name = ($dept_row && $dept_row->num_rows > 0) ? $dept_row->fetch_assoc()['name'] : '';
    $sql .= ($susp_where !== '' ? " AND " : " WHERE ") . "(
        s.department = '" . $conn->real_escape_string($dept_name) . "' 
        OR s.user_id IN (SELECT user_id FROM user_department_mapping WHERE department_id = " . (int)$department_id . ")
        OR s.user_id IN (SELECT id FROM users WHERE department_id = " . (int)$department_id . ")
    )";
}
$sql .= " ORDER BY s.full_name";
$sr = $conn->query($sql);
if ($sr && $sr->num_rows > 0) {
    while ($r = $sr->fetch_assoc()) {
        $specialists[] = ['staff_id' => (int)$r['staff_id'], 'full_name' => $r['full_name'], 'department' => $r['department'] ?? ''];
    }
}
$staff_by_dept = $conn->query("SELECT id, name FROM departments ORDER BY name");
$dept_staff = [];
if ($staff_by_dept && $staff_by_dept->num_rows > 0) {
    while ($d = $staff_by_dept->fetch_assoc()) {
        $dn = $d['name'];
        $did = (int)$d['id'];
        $st = $conn->query("
            SELECT s.staff_id, s.full_name 
            FROM staff s 
            LEFT JOIN users u ON u.id = s.user_id
            $susp_where
            " . ($susp_where !== '' ? "AND" : "WHERE") . " (
                s.department = '" . $conn->real_escape_string($dn) . "' 
                OR s.user_id IN (SELECT user_id FROM user_department_mapping WHERE department_id = $did)
                OR s.user_id IN (SELECT id FROM users WHERE department_id = $did)
            )
            ORDER BY s.full_name
        ");
        $list = [];
        if ($st && $st->num_rows > 0) {
            while ($s = $st->fetch_assoc()) $list[] = ['staff_id' => (int)$s['staff_id'], 'full_name' => $s['full_name']];
        }
        $dept_staff[(int)$d['id']] = $list;
    }
}

$service_types = [];
$sv = $conn->query("SHOW TABLES LIKE 'service_types'");
if ($sv && $sv->num_rows > 0) {
    $svr = $conn->query("SELECT id, name, display_label, duration_mins FROM service_types ORDER BY display_label");
    if ($svr && $svr->num_rows > 0) {
        while ($r = $svr->fetch_assoc()) {
            $service_types[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'display_label' => $r['display_label'], 'duration_mins' => (int)($r['duration_mins'] ?? 30)];
        }
    }
}
if (empty($service_types)) {
    $service_types = [
        ['id' => 0, 'name' => 'physiotherapy', 'display_label' => 'Physiotherapy', 'duration_mins' => 30],
        ['id' => 0, 'name' => 'biomechanics_assessment', 'display_label' => 'Biomechanics Assessment', 'duration_mins' => 60],
        ['id' => 0, 'name' => 'snc_session', 'display_label' => 'S&C Session', 'duration_mins' => 60],
        ['id' => 0, 'name' => 'psychology_session', 'display_label' => 'Psychology Session', 'duration_mins' => 45],
        ['id' => 0, 'name' => 'counselling', 'display_label' => 'Counselling', 'duration_mins' => 30],
    ];
}

$resources = [];
$rv = $conn->query("SHOW TABLES LIKE 'resources'");
if ($rv && $rv->num_rows > 0) {
    $rr = $conn->query("SELECT id, name, display_label FROM resources ORDER BY display_label");
    if ($rr && $rr->num_rows > 0) {
        while ($r = $rr->fetch_assoc()) $resources[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'display_label' => $r['display_label']];
    }
}

$athletes = [];
$ar = $conn->query("
    SELECT r.id, r.full_name, r.email, r.phone
    FROM registrations r
    LEFT JOIN users u ON $join_cond
    WHERE LOWER(TRIM(COALESCE(r.category,''))) IN ('athlete', 'special_athlete', 'visitor')
      $susp_and
    GROUP BY r.id, r.full_name, r.email, r.phone
    ORDER BY r.full_name
    LIMIT 500
");
if ($ar && $ar->num_rows > 0) {
    while ($r = $ar->fetch_assoc()) {
        $athletes[] = ['id' => (int)$r['id'], 'full_name' => $r['full_name'], 'email' => $r['email'] ?? '', 'phone' => $r['phone'] ?? ''];
    }
}

$conn->close();
if (ob_get_length()) ob_end_clean();
echo json_encode([
    'ok' => true,
    'departments' => $departments,
    'specialists' => $specialists,
    'dept_staff' => $dept_staff,
    'service_types' => $service_types,
    'resources' => $resources,
    'athletes' => $athletes,
]);
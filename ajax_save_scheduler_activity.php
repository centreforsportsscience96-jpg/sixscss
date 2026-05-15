<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$active_role = (string)($_SESSION['role'] ?? '');
$allowed_roles = ['Super Admin', 'Director', 'Admin', 'Frontdesk', 'IT Support', 'Specialist', 'Department Head', 'Centre Head'];
$is_centre_head_mgmt = function_exists('rbac_has_centre_head_dashboard') && rbac_has_centre_head_dashboard();
if (!in_array($active_role, $allowed_roles, true) && !$is_centre_head_mgmt) {
    echo json_encode(['ok' => false, 'message' => 'Role not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode((string)$raw, true);
if (!is_array($data)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid payload']);
    exit;
}

$title = trim((string)($data['title'] ?? ''));
$start_at = trim((string)($data['start_at'] ?? ''));
$end_at = trim((string)($data['end_at'] ?? ''));
$notes = trim((string)($data['notes'] ?? ''));
$requested_department_id = (int)($data['department_id'] ?? 0);
if ($title === '' || $start_at === '' || $end_at === '') {
    echo json_encode(['ok' => false, 'message' => 'Title, start and end are required']);
    exit;
}
$sTs = strtotime($start_at);
$eTs = strtotime($end_at);
if ($sTs === false || $eTs === false || $eTs <= $sTs) {
    echo json_encode(['ok' => false, 'message' => 'Invalid date range']);
    exit;
}
$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid user']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'DB connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');

$conn->query("CREATE TABLE IF NOT EXISTS scheduler_activities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    staff_id INT NULL,
    department_id INT NULL,
    title VARCHAR(200) NOT NULL,
    notes TEXT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sa_user (user_id),
    KEY idx_sa_staff (staff_id),
    KEY idx_sa_dept (department_id),
    KEY idx_sa_start (start_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$staff_id = 0;
$department_id = 0;
$uStmt = $conn->prepare("SELECT COALESCE(st.staff_id, 0) AS staff_id, COALESCE(u.department_id, 0) AS department_id
                         FROM users u
                         LEFT JOIN staff st ON st.user_id = u.id
                         WHERE u.id = ? LIMIT 1");
if ($uStmt) {
    $uStmt->bind_param('i', $user_id);
    $uStmt->execute();
    $row = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();
    if ($row) {
        $staff_id = (int)($row['staff_id'] ?? 0);
        $department_id = (int)($row['department_id'] ?? 0);
    }
}

if ($requested_department_id > 0) {
    $role_norm = strtolower(trim($active_role));
    $can_use_requested_department = in_array($role_norm, ['super admin', 'director', 'admin', 'it support'], true)
        || dept_session_user_is_hod_of_department($conn, $user_id, $requested_department_id);

    if (!$can_use_requested_department && $requested_department_id !== $department_id) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'You cannot create activity for this department']);
        exit;
    }

    $department_id = $requested_department_id;
}

$start_sql = date('Y-m-d H:i:s', $sTs);
$end_sql = date('Y-m-d H:i:s', $eTs);
$ins = $conn->prepare("INSERT INTO scheduler_activities (user_id, staff_id, department_id, title, notes, start_at, end_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?)");
if (!$ins) {
    echo json_encode(['ok' => false, 'message' => 'Could not save activity']);
    $conn->close();
    exit;
}
$ins->bind_param('iiissss', $user_id, $staff_id, $department_id, $title, $notes, $start_sql, $end_sql);
$ok = $ins->execute();
$ins->close();

if (!$ok) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not save activity']);
    exit;
}
$activity_id = (int)$conn->insert_id;
$conn->close();
echo json_encode(['ok' => true, 'message' => 'Activity saved.', 'activity_id' => $activity_id]);


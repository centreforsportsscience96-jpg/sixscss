<?php
declare(strict_types=1);
ob_start();
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in'])) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = strtolower(trim((string)($_SESSION['role'] ?? '')));
$effective = function_exists('rbac_session_effective_role') ? strtolower(trim(rbac_session_effective_role())) : $role;
$allowed = ['it support', 'it', 'admin', 'super admin', 'director', 'centre head', 'department head', 'specialist', 'counsellor', 'staff'];
if (!in_array($role, $allowed, true) && !in_array($effective, $allowed, true)) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'message' => 'Access denied']);
    exit;
}

$department_id = (int)($_GET['department_id'] ?? $_POST['department_id'] ?? 0);
$appointment_id = (int)($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 0);

$conn = @new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');

// Detect columns on users table safely
$user_cols = [];
$uc_res = $conn->query("SHOW COLUMNS FROM users");
if ($uc_res) {
    while ($c = $uc_res->fetch_assoc()) {
        $field = strtolower((string)($c['Field'] ?? ''));
        if ($field !== '') $user_cols[$field] = true;
    }
}
$susp_conds = [];
if (isset($user_cols['suspended'])) $susp_conds[] = "COALESCE(u.suspended, 0) = 0";
if (isset($user_cols['active'])) $susp_conds[] = "(u.active IS NULL OR u.active = 1)";
if (isset($user_cols['status'])) $susp_conds[] = "LOWER(TRIM(COALESCE(u.status, ''))) NOT IN ('suspended', 'inactive', 'deactivated')";
$susp_clause = !empty($susp_conds) ? (" AND " . implode(" AND ", $susp_conds)) : "";
$susp_where = !empty($susp_conds) ? (" WHERE " . implode(" AND ", $susp_conds)) : "";

$dept_name = '';

// If department_id is missing/0, resolve from appointment_id
if ($department_id <= 0 && $appointment_id > 0) {
    $apt_q = $conn->prepare("
        SELECT a.department_id AS appt_dept_id, a.staff_id, a.registration_id,
               s.department AS staff_dept_name, u.department_id AS user_dept_id,
               d.name AS dept_name
        FROM appointments a
        LEFT JOIN staff s ON s.staff_id = a.staff_id
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = a.department_id
        WHERE a.id = ? LIMIT 1
    ");
    if ($apt_q) {
        $apt_q->bind_param("i", $appointment_id);
        $apt_q->execute();
        $apt_row = $apt_q->get_result()->fetch_assoc();
        $apt_q->close();
        if ($apt_row) {
            $department_id = (int)($apt_row['appt_dept_id'] ?? 0);
            if ($department_id <= 0) {
                $department_id = (int)($apt_row['user_dept_id'] ?? 0);
            }
            if (!empty($apt_row['dept_name'])) {
                $dept_name = trim((string)$apt_row['dept_name']);
            } elseif (!empty($apt_row['staff_dept_name'])) {
                $dept_name = trim((string)$apt_row['staff_dept_name']);
            }

            if ($department_id <= 0 && !empty($apt_row['registration_id'])) {
                $reg_id = (int)$apt_row['registration_id'];
                $rq = $conn->query("SELECT COALESCE(allotted_department_id, referred_to_department_id, 0) AS reg_dept_id FROM registrations WHERE id = $reg_id LIMIT 1");
                if ($rq && $rr = $rq->fetch_assoc()) {
                    $department_id = (int)($rr['reg_dept_id'] ?? 0);
                }
            }
        }
    }
}

// If department_id is 0 but we have dept_name, resolve department_id from name
if ($department_id <= 0 && $dept_name !== '') {
    $dn_stmt = $conn->prepare("SELECT id FROM departments WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1");
    if ($dn_stmt) {
        $dn_stmt->bind_param("s", $dept_name);
        $dn_stmt->execute();
        $dn_res = $dn_stmt->get_result()->fetch_assoc();
        $dn_stmt->close();
        if ($dn_res) {
            $department_id = (int)$dn_res['id'];
        }
    }
}

// Fetch department name if we have department_id but empty dept_name
if ($department_id > 0 && $dept_name === '') {
    $d_stmt = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
    if ($d_stmt) {
        $d_stmt->bind_param("i", $department_id);
        $d_stmt->execute();
        $d_res = $d_stmt->get_result()->fetch_assoc();
        $d_stmt->close();
        if ($d_res) {
            $dept_name = trim((string)($d_res['name'] ?? ''));
        }
    }
}

$specialists = [];

// Query staff matching the department (using LEFT JOIN so all staff records match)
if ($department_id > 0 || $dept_name !== '') {
    $sql = "
        SELECT DISTINCT
            s.staff_id,
            COALESCE(
                NULLIF(TRIM(CASE WHEN INSTR(COALESCE(up.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(up.full_name, '') END), ''),
                NULLIF(TRIM(CASE WHEN INSTR(COALESCE(s.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(s.full_name, '') END), ''),
                NULLIF(TRIM(CASE WHEN INSTR(COALESCE(u.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(u.full_name, '') END), ''),
                NULLIF(TRIM(u.username), ''),
                CONCAT('Staff #', s.staff_id)
            ) AS full_name,
            COALESCE(s.department, d.name, '') AS staff_dept_name,
            COALESCE(s.role, u.role, 'Specialist') AS role_name
        FROM staff s
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN user_department_mapping udm ON udm.user_id = u.id
        WHERE (
            (? > 0 AND (u.department_id = ? OR udm.department_id = ? OR d.id = ?))
            OR (? != '' AND (LOWER(TRIM(s.department)) = LOWER(TRIM(?)) OR LOWER(TRIM(d.name)) = LOWER(TRIM(?))))
        )
        $susp_clause
        ORDER BY full_name ASC
    ";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("iiiisss", $department_id, $department_id, $department_id, $department_id, $dept_name, $dept_name, $dept_name);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $sid = (int)($row['staff_id'] ?? 0);
            if ($sid > 0) {
                $specialists[] = [
                    'staff_id' => $sid,
                    'full_name' => (string)($row['full_name'] ?? 'Staff #' . $sid),
                    'role' => ucfirst((string)($row['role_name'] ?? 'Specialist'))
                ];
            }
        }
        $stmt->close();
    }
}

// Fallback: If no specialists found for specific department ID, load all active staff records
if (empty($specialists)) {
    $sql = "
        SELECT DISTINCT
            s.staff_id,
            COALESCE(
                NULLIF(TRIM(CASE WHEN INSTR(COALESCE(up.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(up.full_name, '') END), ''),
                NULLIF(TRIM(CASE WHEN INSTR(COALESCE(s.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(s.full_name, '') END), ''),
                NULLIF(TRIM(CASE WHEN INSTR(COALESCE(u.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(u.full_name, '') END), ''),
                NULLIF(TRIM(u.username), ''),
                CONCAT('Staff #', s.staff_id)
            ) AS full_name,
            COALESCE(s.department, d.name, '') AS staff_dept_name,
            COALESCE(s.role, u.role, 'Specialist') AS role_name
        FROM staff s
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN departments d ON d.id = u.department_id
        $susp_where
        ORDER BY full_name ASC
    ";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $sid = (int)($row['staff_id'] ?? 0);
            if ($sid > 0) {
                $fn = (string)($row['full_name'] ?? 'Staff #' . $sid);
                $dn = (string)($row['staff_dept_name'] ?? '');
                if ($dn !== '') {
                    $fn .= ' (' . $dn . ')';
                }
                $specialists[] = [
                    'staff_id' => $sid,
                    'full_name' => $fn,
                    'role' => ucfirst((string)($row['role_name'] ?? 'Specialist'))
                ];
            }
        }
    }
}

$conn->close();
if (ob_get_length()) ob_end_clean();
echo json_encode([
    'ok' => true,
    'department_id' => $department_id,
    'department_name' => $dept_name,
    'specialists' => $specialists
]);

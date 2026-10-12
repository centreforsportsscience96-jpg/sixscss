<?php
ob_start();
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'counsellors' => []]);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = @new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'counsellors' => []]);
    exit;
}

$tbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->close();
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => true, 'counsellors' => []]);
    exit;
}
// Ensure staff has user_id column (we may create staff rows)
$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE staff ADD COLUMN user_id INT NULL DEFAULT NULL");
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
$susp_conds = [];
if (isset($user_cols['suspended'])) $susp_conds[] = "COALESCE(u.suspended, 0) = 0";
if (isset($user_cols['active'])) $susp_conds[] = "(u.active IS NULL OR u.active = 1)";
if (isset($user_cols['status'])) $susp_conds[] = "LOWER(TRIM(COALESCE(u.status, ''))) NOT IN ('suspended', 'inactive', 'deactivated')";
$susp_clause = !empty($susp_conds) ? (" AND " . implode(" AND ", $susp_conds)) : "";

$today = date('Y-m-d');
$slot_date = trim($_GET['counselling_date'] ?? $_POST['counselling_date'] ?? '');
$slot_time = trim($_GET['counselling_time'] ?? $_POST['counselling_time'] ?? '');
if ($slot_date === '') $slot_date = $today;
if ($slot_time !== '' && preg_match('/^(\d{1,2}):(\d{2})/', $slot_time, $m)) {
    $slot_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
} else {
    $slot_time = '';
}

// Start from attendance: get all users who are In Office today (Specialist or Department Head), then resolve staff_id
$sql = "SELECT u.id AS user_id, u.username, u.full_name AS user_full_name
        FROM specialist_attendance a
        INNER JOIN users u ON u.id = a.user_id AND (u.role = 'Specialist' OR u.role = 'Department Head')
        WHERE a.attendance_date = ?
          AND LOWER(TRIM(a.start_type)) = 'in_office'
          AND a.end_ts IS NULL
          $susp_clause
        ORDER BY u.username ASC";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'counsellors' => []]);
    exit;
}
$stmt->bind_param("s", $today);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();

// If slot date/time provided, exclude staff who are already booked at that slot (allotted session or counselling)
$booked_staff_ids = [];
if ($slot_date !== '' && $slot_time !== '') {
    $esc_date = $conn->real_escape_string($slot_date);
    $esc_time = $conn->real_escape_string($slot_time);
    $bok1 = $conn->query("SELECT allotted_staff_id AS sid FROM registrations WHERE allotted_staff_id IS NOT NULL AND appointment_date = '$esc_date' AND COALESCE(appointment_status,'') IN ('Allotted','Extended') AND (appointment_time = '$esc_time' OR TIME(appointment_time) = TIME('$esc_time'))");
    if ($bok1 && $bok1->num_rows > 0) {
        while ($b = $bok1->fetch_assoc()) {
            if (!empty($b['sid'])) $booked_staff_ids[(int)$b['sid']] = true;
        }
    }
    $cs_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_date'");
    $has_cs = $cs_col && $cs_col->num_rows > 0;
    if ($has_cs) {
        $bok2 = $conn->query("SELECT counsellor_staff_id AS sid FROM registrations WHERE counsellor_staff_id IS NOT NULL AND counselling_scheduled_date = '$esc_date' AND (counselling_scheduled_time = '$esc_time' OR TIME(counselling_scheduled_time) = TIME('$esc_time'))");
        if ($bok2 && $bok2->num_rows > 0) {
            while ($b = $bok2->fetch_assoc()) {
                if (!empty($b['sid'])) $booked_staff_ids[(int)$b['sid']] = true;
            }
        }
    }
}

$counsellors = [];
while ($row = $result->fetch_assoc()) {
    $user_id = (int)$row['user_id'];
    $raw_name = trim($row['user_full_name'] ?? '');
    if ($raw_name !== '') {
        $display_name = $raw_name;
    } else {
        $un = $row['username'] ?? '';
        $at = strpos($un, '@');
        $display_name = ($at !== false) ? ucfirst(strtolower(substr($un, 0, $at))) : $un;
    }
    if ($display_name === '') $display_name = 'Staff (user #' . $user_id . ')';

    // Get or create staff row for this user (so we have a staff_id for assign_counsellor).
    // Resolve department from staff.department or, if empty, from users.department_id -> departments.name
    $staff_id = null;
    $department = '';
    $staff_row = $conn->query("
        SELECT s.staff_id, s.full_name, s.department AS staff_dept,
               d.name AS dept_name
        FROM staff s
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE s.user_id = $user_id
        LIMIT 1
    ");
    if ($staff_row && $staff_row->num_rows > 0) {
        $s = $staff_row->fetch_assoc();
        $staff_id = (int)$s['staff_id'];
        $staff_dept = trim($s['staff_dept'] ?? '');
        $department = $staff_dept !== '' ? $staff_dept : trim($s['dept_name'] ?? '');
        if (trim($s['full_name'] ?? '') !== '' && strpos($s['full_name'], '@') === false) $display_name = $s['full_name'];
    } else {
        $role = 'Specialist';
        $ins = $conn->prepare("INSERT INTO staff (full_name, role, department, user_id) VALUES (?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param("sssi", $display_name, $role, $department, $user_id);
            if ($ins->execute()) {
                $staff_id = $conn->insert_id;
            }
            $ins->close();
        }
    }
    if ($staff_id === null) continue;
    if (isset($booked_staff_ids[$staff_id])) continue;
    $counsellors[] = [
        'staff_id' => $staff_id,
        'full_name' => $display_name,
        'department' => $department,
    ];
}

$conn->close();
if (ob_get_length()) ob_end_clean();
echo json_encode(['ok' => true, 'counsellors' => $counsellors]);

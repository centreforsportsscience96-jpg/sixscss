<?php
ob_start();
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}

function dept_norm(string $v): string
{
    $v = strtolower(trim($v));
    $v = str_replace('&', ' and ', $v);
    $v = preg_replace('/\s+/', ' ', $v);
    return trim((string) $v);
}

function dept_key(string $v): string
{
    $n = dept_norm($v);
    if ($n === 's and c' || $n === 'strength and conditioning') {
        return 'strength and conditioning';
    }
    if (strpos($n, 'physio') !== false) {
        return 'physiotherapy';
    }
    if (strpos($n, 'psych') !== false) {
        return 'psychology';
    }
    if (strpos($n, 'biomech') !== false) {
        return 'biomechanics';
    }
    return $n;
}

$department = trim($_GET['department'] ?? $_POST['department'] ?? '');
$department_id = (int)($_GET['department_id'] ?? $_POST['department_id'] ?? 0);
if ($department === '' && $department_id <= 0) {
    echo json_encode(['ok' => true, 'specialists' => []]);
    exit;
}

$slot_date = trim($_GET['date'] ?? $_GET['appointment_date'] ?? $_POST['date'] ?? '');
$slot_time = trim($_GET['time'] ?? $_GET['appointment_time'] ?? $_POST['time'] ?? '');
if ($slot_time !== '' && preg_match('/^(\d{1,2}):(\d{2})/', $slot_time, $m)) {
    $slot_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
    $slot_hm = sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
}
else {
    $slot_time = '';
    $slot_hm = '';
}

$target_key = dept_key($department);

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}

require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);

if ($department_id > 0 && $target_key === '') {
    $deptStmt = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
    if ($deptStmt) {
        $deptStmt->bind_param('i', $department_id);
        $deptStmt->execute();
        $dRes = $deptStmt->get_result();
        if ($dRes && ($dRow = $dRes->fetch_assoc())) {
            $department = trim((string)($dRow['name'] ?? ''));
            $target_key = dept_key($department);
        }
        $deptStmt->close();
    }
}

// Global booking map for the requested slot
$booked_staff_ids = [];
if ($slot_date !== '' && $slot_hm !== '') {
    $esc_date = $conn->real_escape_string($slot_date);
    $esc_hm = $conn->real_escape_string($slot_hm);

    // 1. Check registrations (Allotted)
    $has_reg_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'")->num_rows > 0;
    $has_reg_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'")->num_rows > 0;
    if ($has_reg_date && $has_reg_time) {
        $r = $conn->query("SELECT allotted_staff_id FROM registrations WHERE appointment_date = '$esc_date' AND LEFT(appointment_time, 5) = '$esc_hm' AND COALESCE(appointment_status,'') IN ('Allotted','Extended')");
        if ($r) while($row=$r->fetch_assoc()) $booked_staff_ids[(int)$row['allotted_staff_id']] = true;
    }

    // 2. Check appointments
    $apt_tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($apt_tbl && $apt_tbl->num_rows > 0) {
        $slot_ts = strtotime("$slot_date $slot_time");
        $r = $conn->query("SELECT staff_id FROM appointments WHERE status != 'Cancelled' AND '$slot_date $slot_time' >= start_time AND '$slot_date $slot_time' < end_time");
        if ($r) while($row=$r->fetch_assoc()) $booked_staff_ids[(int)$row['staff_id']] = true;
    }

    // 3. Check session_allocations
    $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa_tbl && $sa_tbl->num_rows > 0) {
        $r = $conn->query("SELECT staff_id FROM session_allocations WHERE scheduled_date = '$esc_date' AND LEFT(scheduled_time, 5) = '$esc_hm' AND status != 'Cancelled'");
        if ($r) while($row=$r->fetch_assoc()) $booked_staff_ids[(int)$row['staff_id']] = true;
    }

    // 4. Check scheduler_activities
    $act_tbl = $conn->query("SHOW TABLES LIKE 'scheduler_activities'");
    if ($act_tbl && $act_tbl->num_rows > 0) {
        $r = $conn->query("SELECT staff_id, department_id FROM scheduler_activities WHERE '$slot_date $slot_time' >= start_at AND '$slot_date $slot_time' < end_at");
        if ($r) while($row=$r->fetch_assoc()) {
            if ($row['staff_id']) $booked_staff_ids[(int)$row['staff_id']] = true;
            // Also block by department? Usually we only want specific staff for walk-ins.
        }
    }
}

$leave_block_map = [];
if ($slot_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot_date)) {
    foreach (consultant_leave_blocked_staff_ids_on_date($conn, $slot_date) as $sid) {
        $leave_block_map[(int) $sid] = true;
    }
}

$allow_override = (
    (string)($_GET['override_same_day_deadline'] ?? $_POST['override_same_day_deadline'] ?? '') === '1'
    || (string)($_GET['override_booking_lead_time'] ?? $_POST['override_booking_lead_time'] ?? '') === '1'
    || (string)($_GET['include_all'] ?? $_POST['include_all'] ?? '') === '1'
);
$attendance_join = "INNER JOIN specialist_attendance a ON a.user_id = u.id AND a.attendance_date = CURDATE() AND a.start_type = 'in_office' AND a.end_ts IS NULL";
if ($allow_override) {
    $attendance_join = "LEFT JOIN specialist_attendance a ON a.user_id = u.id AND a.attendance_date = CURDATE() AND a.start_type = 'in_office' AND a.end_ts IS NULL";
}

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
$spec_where = !empty($susp_conds) ? ("WHERE " . implode(" AND ", $susp_conds)) : "";

$sql = "SELECT
            s.staff_id,
            COALESCE(
                NULLIF(TRIM(CASE WHEN INSTR(COALESCE(up.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(up.full_name, '') END), ''),
                NULLIF(TRIM(CASE WHEN INSTR(COALESCE(u.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(u.full_name, '') END), ''),
                NULLIF(TRIM(CASE WHEN INSTR(COALESCE(s.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(s.full_name, '') END), ''),
                CONCAT('Staff #', s.staff_id)
            ) AS full_name,
            COALESCE(NULLIF(TRIM(s.department), ''), COALESCE(d.name, ''), 'General') AS department_name,
            COALESCE(u.department_id, 0) AS department_id,
            LOWER(TRIM(COALESCE(u.role, s.role, ''))) AS role_name,
            udm.department_id as mapped_department_id,
            COALESCE(md.name, '') AS mapped_department_name
        FROM staff s
        INNER JOIN users u ON u.id = s.user_id
        $attendance_join
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN user_department_mapping udm ON udm.user_id = u.id" . ($department_id > 0 ? " AND udm.department_id = " . (int)$department_id : "") . "
        LEFT JOIN departments md ON md.id = udm.department_id
        $spec_where
        ORDER BY full_name";
$res = $conn->query($sql);
if (!$res) {
    $conn->close();
    if (ob_get_length()) ob_end_clean();
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}

$specialists = [];
while ($row = $res->fetch_assoc()) {
    $sid = (int)($row['staff_id'] ?? 0);
    if ($sid <= 0) continue;
    
    // Deduplicate because of mapping join
    if (isset($specialists[$sid])) continue;

    // Exclude if already booked in scheduler
    if (isset($booked_staff_ids[$sid])) continue;
    // Exclude if on leave
    if (isset($leave_block_map[$sid])) continue;

    $role_name = strtolower(trim((string)($row['role_name'] ?? '')));
    if (!in_array($role_name, ['specialist', 'centre head', 'department head'], true)) {
        continue;
    }

    $row_dept_id = (int)($row['department_id'] ?? 0);
    $row_mapped_dept_id = (int)($row['mapped_department_id'] ?? 0);
    $row_dept_name = (string)($row['department_name'] ?? '');
    $row_mapped_dept_name = (string)($row['mapped_department_name'] ?? '');
    $row_dept_key = dept_key($row_dept_name);
    $row_mapped_dept_key = dept_key($row_mapped_dept_name);

    if ($department_id > 0) {
        $same_id = ($row_dept_id > 0 && $row_dept_id === $department_id) || ($row_mapped_dept_id > 0 && $row_mapped_dept_id === $department_id);
        $same_name = ($target_key !== '' && (($row_dept_key !== '' && $row_dept_key === $target_key) || ($row_mapped_dept_key !== '' && $row_mapped_dept_key === $target_key)));
        if (!$same_id && !$same_name) continue;
    } elseif ($target_key !== '' && $department !== 'Specialists') {
        if ($row_dept_key !== $target_key && $row_mapped_dept_key !== $target_key) continue;
    }

    $specialists[$sid] = [
        'staff_id' => $sid,
        'full_name' => (string)($row['full_name'] ?? ('Staff #' . $sid)),
        'department' => $row_dept_name !== '' ? $row_dept_name : 'General',
        'available' => true,
        'availability_message' => 'Available',
    ];
}

$specialists = array_values($specialists);

$conn->close();
if (ob_get_length()) ob_end_clean();
echo json_encode(['ok' => true, 'specialists' => $specialists]);
?>

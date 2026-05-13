<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$request_id = (int)($_POST['request_id'] ?? 0);
$staff_id = (int)($_POST['staff_id'] ?? 0);
if ($request_id <= 0 || $staff_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing request_id or staff_id']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$has_dept = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'")->num_rows > 0;
$stmt = $conn->prepare("SELECT is_hod, department_id, role FROM users WHERE id = ? AND role IN ('Specialist', 'Centre Head', 'Department Head')");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();
$stmt->close();
// Specialist can only approve for themselves if the request was routed to them.
$req_check = $conn->query("SELECT assigned_staff_id FROM appointment_requests WHERE id = " . $request_id . " LIMIT 1");
$req_assigned_staff_id = 0;
if ($req_check && $req_check->num_rows > 0) {
    $req_assigned_staff_id = (int)($req_check->fetch_assoc()['assigned_staff_id'] ?? 0);
}

// Fetch staff id for current user to check self-approval rights
$st = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
$st->bind_param("i", $user_id);
$st->execute();
$st_res = $st->get_result()->fetch_assoc();
$st->close();
$my_staff_id = $st_res ? (int)$st_res['staff_id'] : 0;

$hod_dept_id = (int)($_POST['hod_dept_id'] ?? 0);
if ($hod_dept_id <= 0) {
    $hod_dept_id = (int)($_SESSION['active_hod_dept_id'] ?? 0);
}
if ($hod_dept_id <= 0) {
    $hod_dept_id = $has_dept ? (int)($u['department_id'] ?? 0) : 0;
}

$is_authorized = false;
if ($u) {
    if (!empty($u['is_hod']) && $u['is_hod'] == 1) {
        $is_authorized = true;
    } else if ($u['role'] === 'Department Head' || $u['role'] === 'Centre Head') {
        $is_authorized = true;
    }
}
if (!$is_authorized && $hod_dept_id > 0) {
    $map_table = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($map_table && $map_table->num_rows > 0) {
        $map_stmt = $conn->prepare("SELECT 1 FROM user_department_mapping WHERE user_id = ? AND department_id = ? AND is_hod = 1 LIMIT 1");
        if ($map_stmt) {
            $map_stmt->bind_param("ii", $user_id, $hod_dept_id);
            $map_stmt->execute();
            $is_authorized = (bool)$map_stmt->get_result()->fetch_assoc();
            $map_stmt->close();
        }
    }
}
if (!$is_authorized && $my_staff_id > 0 && $req_assigned_staff_id === $my_staff_id && $staff_id === $my_staff_id) {
    $is_authorized = true; // Specialist approving request explicitly routed to them
}

if (!$is_authorized) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Only HOD can assign Booked Appointments, or specialists can approve their own routed requests.']);
    exit;
}

$req = $conn->query("SELECT id, registration_id, department_id, requested_date, slot_start_time, slot_end_time, status FROM appointment_requests WHERE id = " . $request_id . " LIMIT 1");
if (!$req || $req->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Request not found']);
    exit;
}
$row = $req->fetch_assoc();
$request_department_id = (int)($row['department_id'] ?? 0);
if (!in_array(strtolower(trim((string) ($row['status'] ?? ''))), ['pending', 'auto_assigned'], true)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Request already assigned or cancelled']);
    exit;
}
if ($request_department_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Request department is missing']);
    exit;
}
if ($request_department_id !== $hod_dept_id && !($my_staff_id > 0 && $req_assigned_staff_id === $my_staff_id)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'This request is not for your department']);
    exit;
}

$staff_row = $conn->query("
    SELECT s.staff_id, s.user_id, u.department_id 
    FROM staff s 
    LEFT JOIN users u ON u.id = s.user_id AND u.role IN ('Specialist', 'Centre Head', 'Department Head', 'Counsellor')
    WHERE s.staff_id = " . $staff_id . " 
    LIMIT 1
");
if (!$staff_row || $staff_row->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid specialist']);
    exit;
}
$s = $staff_row->fetch_assoc();
$target_user_id = (int)($s['user_id'] ?? 0);
$is_in_dept = false;
if ((int)($s['department_id'] ?? 0) === $request_department_id) {
    $is_in_dept = true;
} else if ($target_user_id > 0) {
    $map_chk = $conn->query("SELECT 1 FROM user_department_mapping WHERE user_id = $target_user_id AND department_id = $request_department_id LIMIT 1");
    if ($map_chk && $map_chk->num_rows > 0) {
        $is_in_dept = true;
    }
}

if (!$is_in_dept && !($my_staff_id > 0 && $req_assigned_staff_id === $my_staff_id)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Specialist must be from your department']);
    exit;
}

$registration_id = (int)$row['registration_id'];
$appointment_date = $row['requested_date'];
$appointment_time = $row['slot_start_time'];
if (preg_match('/^(\d{1,2}):(\d{2})/', (string)$appointment_time, $m)) {
    $appointment_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
}

$session_ts = strtotime((string)$appointment_date . ' ' . (string)$appointment_time);
if (!$session_ts) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid appointment date/time']);
    exit;
}
// HOD may assign late / same-day slots (no 20-minute lead-time block here; server still enforces dept + staff match).

$conn->begin_transaction();
try {
    $upd1 = $conn->prepare("UPDATE appointment_requests SET assigned_staff_id = ?, status = 'assigned', assigned_at = NOW() WHERE id = ?");
    $upd1->bind_param("ii", $staff_id, $request_id);
    $upd1->execute();
    $upd1->close();

    foreach (['appointment_status', 'allotted_staff_id', 'allotted_department_id', 'appointment_date', 'appointment_time'] as $c) {
        $r = $conn->query("SHOW COLUMNS FROM registrations LIKE '$c'");
        if (!$r || $r->num_rows === 0) {
            if ($c === 'appointment_status') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_status VARCHAR(50) NULL DEFAULT NULL");
            if ($c === 'allotted_staff_id') $conn->query("ALTER TABLE registrations ADD COLUMN allotted_staff_id INT NULL DEFAULT NULL");
            if ($c === 'allotted_department_id') $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");
            if ($c === 'appointment_date') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_date DATE NULL DEFAULT NULL");
            if ($c === 'appointment_time') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_time TIME NULL DEFAULT NULL");
        }
    }
    $upd2 = $conn->prepare("UPDATE registrations SET allotted_staff_id = ?, allotted_department_id = ?, appointment_status = 'Allotted', appointment_date = ?, appointment_time = ?, referred_to_department_id = NULL WHERE id = ?");
    $upd2->bind_param("iissi", $staff_id, $request_department_id, $appointment_date, $appointment_time, $registration_id);
    $upd2->execute();
    $upd2->close();

    $conn->query("CREATE TABLE IF NOT EXISTS session_allocations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        staff_id INT NOT NULL,
        session_type VARCHAR(20) NOT NULL DEFAULT 'counselling',
        scheduled_date DATE NOT NULL,
        scheduled_time TIME NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'scheduled',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_registration (registration_id),
        INDEX idx_staff (staff_id),
        INDEX idx_scheduled (scheduled_date, scheduled_time)
    )");
    require_once __DIR__ . '/includes/department_session_helpers.php';
    dept_session_ensure_session_allocations_department_column($conn);
    $ins = $conn->prepare("INSERT INTO session_allocations (registration_id, staff_id, department_id, session_type, scheduled_date, scheduled_time, status) VALUES (?, ?, ?, 'regular', ?, ?, 'scheduled')");
    if ($ins) {
        $norm_date = date('Y-m-d', strtotime($appointment_date));
        $norm_time = $appointment_time;
        if (preg_match('/^(\d{1,2}):(\d{2})/', $norm_time, $m)) {
            $norm_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
        }
        $ins->bind_param("iiiss", $registration_id, $staff_id, $request_department_id, $norm_date, $norm_time);
        $ins->execute();
        $ins->close();
    }
    dept_session_ensure_appointment_record($conn, $registration_id, $staff_id, $request_department_id, (string)$appointment_date, (string)$appointment_time, (string)($row['slot_end_time'] ?? ''), '');

    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
require_once __DIR__ . '/includes/workspace_notifications.php';
workspace_clear_appointment_request_notifications($conn, $request_id);
workspace_clear_dept_allocation_notifications($conn, $registration_id);
workspace_notify_allotted_to_specialist($conn, $registration_id, $staff_id, $appointment_date, $appointment_time);
$conn->close();
echo json_encode(['ok' => true, 'message' => 'Specialist assigned. Athlete has been allotted to the selected specialist.']);
?>

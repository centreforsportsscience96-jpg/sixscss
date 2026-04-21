<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
require_once __DIR__ . '/includes/appointment_mail_helper.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
$staff_id = (int)($_POST['staff_id'] ?? 0);
$appointment_date = trim($_POST['appointment_date'] ?? '');
$appointment_time = trim($_POST['appointment_time'] ?? '');
if ($registration_id <= 0 || $staff_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing registration_id or staff_id']);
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

$hod_dept_id = (int)($_POST['hod_dept_id'] ?? 0);
if ($hod_dept_id <= 0) {
    $hod_dept_id = (int)($_SESSION['active_hod_dept_id'] ?? 0);
}
if ($hod_dept_id <= 0) {
    $hod_dept_id = $has_dept ? (int)($u['department_id'] ?? 0) : 0;
}

$is_hod_authorized = false;
if ($u) {
    $role = (string)($u['role'] ?? '');
    if (!empty($u['is_hod']) && (string)$u['is_hod'] !== '0') {
        $is_hod_authorized = true;
    } elseif ($role === 'Department Head' || $role === 'Centre Head') {
        $is_hod_authorized = true;
    }
}
if (!$is_hod_authorized && $hod_dept_id > 0) {
    $map_table = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($map_table && $map_table->num_rows > 0) {
        $map_stmt = $conn->prepare("SELECT 1 FROM user_department_mapping WHERE user_id = ? AND department_id = ? AND is_hod = 1 LIMIT 1");
        if ($map_stmt) {
            $map_stmt->bind_param("ii", $user_id, $hod_dept_id);
            $map_stmt->execute();
            $is_hod_authorized = (bool)$map_stmt->get_result()->fetch_assoc();
            $map_stmt->close();
        }
    }
}
if (!$is_hod_authorized) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Only HOD can assign patients to specialists']);
    exit;
}

$reg = $conn->query("SELECT id, allotted_department_id, referred_to_department_id FROM registrations WHERE id = $registration_id AND LOWER(TRIM(COALESCE(category,''))) != 'intern' LIMIT 1");
if (!$reg || $reg->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found']);
    exit;
}
$row = $reg->fetch_assoc();
$reg_alloc_dept = (int)($row['allotted_department_id'] ?? 0);
$reg_referred_dept = (int)($row['referred_to_department_id'] ?? 0);
$belongs_to_hod = ($reg_alloc_dept === $hod_dept_id || $reg_referred_dept === $hod_dept_id);
if (!$belongs_to_hod) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Patient is not allocated or referred to your department']);
    exit;
}

$staff_row = $conn->query("
    SELECT s.staff_id, s.user_id, u.department_id 
    FROM staff s 
    LEFT JOIN users u ON u.id = s.user_id AND u.role IN ('Specialist','Centre Head','Department Head') 
    WHERE s.staff_id = $staff_id 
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
if ((int)($s['department_id'] ?? 0) === $hod_dept_id) {
    $is_in_dept = true;
} else if ($target_user_id > 0) {
    $map_chk = $conn->query("SELECT 1 FROM user_department_mapping WHERE user_id = $target_user_id AND department_id = $hod_dept_id LIMIT 1");
    if ($map_chk && $map_chk->num_rows > 0) {
        $is_in_dept = true;
    }
}

if (!$is_in_dept) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Specialist must be mapped to your department']);
    exit;
}

$has_slot_payload = ($appointment_date !== '' && $appointment_time !== '');

// If HOD did not pick a slot, check for an existing appointment_request
// (e.g. the athlete already booked a slot) and inherit its date/time.
if (!$has_slot_payload) {
    $ar_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($ar_tbl && $ar_tbl->num_rows > 0) {
        $ar_lookup = $conn->prepare("
            SELECT requested_date, slot_start_time
            FROM appointment_requests
            WHERE registration_id = ?
              AND LOWER(TRIM(COALESCE(status,''))) IN ('pending', 'auto_assigned')
            ORDER BY requested_date DESC, slot_start_time DESC
            LIMIT 1
        ");
        if ($ar_lookup) {
            $ar_lookup->bind_param("i", $registration_id);
            $ar_lookup->execute();
            $ar_row = $ar_lookup->get_result()->fetch_assoc();
            $ar_lookup->close();
            if ($ar_row && !empty($ar_row['requested_date']) && !empty($ar_row['slot_start_time'])) {
                $appointment_date = trim((string)$ar_row['requested_date']);
                $appointment_time = trim((string)$ar_row['slot_start_time']);
                if (preg_match('/^(\d{1,2}):(\d{2})/', $appointment_time, $m)) {
                    $appointment_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
                }
                $has_slot_payload = true;
            }
        }
    }
}

if ($has_slot_payload) {
    $ts = strtotime($appointment_date);
    if ($ts) $appointment_date = date('Y-m-d', $ts);
    if (preg_match('/^(\d{1,2}):(\d{2})/', $appointment_time, $m)) {
        $appointment_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
    }
}

// Same-day assignment deadline (align with Central Scheduler): on or before (session start − BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START). HOD may POST override_same_day_deadline=1.
$session_ts = $has_slot_payload ? strtotime($appointment_date . ' ' . $appointment_time) : false;
if ($has_slot_payload) {
    if (!$session_ts) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Invalid appointment date/time']);
        exit;
    }
    $override_deadline = !empty($_POST['override_same_day_deadline']) && (string) $_POST['override_same_day_deadline'] === '1';
    $slot_date = date('Y-m-d', $session_ts);
    $today = date('Y-m-d');
    if ($slot_date === $today && !$override_deadline) {
        $deadline_ts = $session_ts - (BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START * 60);
        if (time() > $deadline_ts) {
            $conn->close();
            echo json_encode([
                'ok' => false,
                'message' => 'Same-day assignment deadline has passed (e.g. 9:00 AM session must be assigned on or before 8:19 AM). Last time was ' . date('g:i A', $deadline_ts) . '. Use “Unlock same-day cutoff” if appropriate.',
                'rule' => 'SAME_DAY_BOOKING_DEADLINE',
            ]);
            exit;
        }
    }

    require_once __DIR__ . '/includes/centre_head_meeting_helper.php';
    $meetingBlock = centre_head_meeting_assignment_blocked_message($conn, $staff_id, $appointment_date, $appointment_time);
    if ($meetingBlock !== null) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => $meetingBlock]);
        exit;
    }
}

// Hard guard: prevent double-booking specialist on the same slot.
$conflictStmt = $has_slot_payload ? $conn->prepare(
    "SELECT id
     FROM registrations
     WHERE id <> ?
       AND allotted_staff_id = ?
       AND appointment_date = ?
       AND (appointment_time = ? OR TIME(appointment_time) = TIME(?))
     LIMIT 1"
): null;
if ($conflictStmt) {
    $conflictStmt->bind_param("iisss", $registration_id, $staff_id, $appointment_date, $appointment_time, $appointment_time);
    $conflictStmt->execute();
    $conflictRow = $conflictStmt->get_result()->fetch_assoc();
    $conflictStmt->close();
    if ($conflictRow) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Selected specialist is no longer available in this slot. Please refresh available specialists.']);
        exit;
    }
}

$upd = $has_slot_payload
    ? $conn->prepare("UPDATE registrations SET allotted_staff_id = ?, allotted_department_id = ?, appointment_status = 'Allotted', appointment_date = ?, appointment_time = ?, referred_to_department_id = NULL WHERE id = ?")
    : $conn->prepare("UPDATE registrations SET allotted_staff_id = ?, allotted_department_id = ?, appointment_status = 'Allotted', referred_to_department_id = NULL WHERE id = ?");
if ($has_slot_payload) {
    $upd->bind_param("iissi", $staff_id, $hod_dept_id, $appointment_date, $appointment_time, $registration_id);
} else {
    $upd->bind_param("iii", $staff_id, $hod_dept_id, $registration_id);
}
$done = $upd->execute() && $upd->affected_rows > 0;
$upd->close();

if ($done) {
    // Record in session_allocations so the event appears permanently in Central Scheduler (fetched from Session allocation table)
    $conn->query("CREATE TABLE IF NOT EXISTS session_allocations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        staff_id INT NOT NULL,
        department_id INT NULL,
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
    dept_session_ensure_session_allocations_department_column($conn);
    if ($has_slot_payload) {
        $ins = $conn->prepare("INSERT INTO session_allocations (registration_id, staff_id, department_id, session_type, scheduled_date, scheduled_time, status) VALUES (?, ?, ?, 'regular', ?, ?, 'scheduled')");
        if ($ins) {
            $ins->bind_param("iiiss", $registration_id, $staff_id, $hod_dept_id, $appointment_date, $appointment_time);
            if (!$ins->execute()) {
                error_log('assign_patient_to_specialist: session_allocations INSERT failed: ' . $conn->error);
            }
            $ins->close();
        }
    }

    // Mark any pending/auto_assigned appointment_requests for this registration as assigned
    $ar_upd = $conn->prepare("UPDATE appointment_requests SET assigned_staff_id = ?, status = 'assigned', assigned_at = NOW() WHERE registration_id = ? AND LOWER(TRIM(COALESCE(status,''))) IN ('pending', 'auto_assigned')");
    if ($ar_upd) {
        $ar_upd->bind_param("ii", $staff_id, $registration_id);
        $ar_upd->execute();
        $ar_upd->close();
    }
}

if ($done) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_clear_dept_allocation_notifications($conn, $registration_id);
    workspace_notify_allotted_to_specialist($conn, $registration_id, $staff_id, $appointment_date, $appointment_time);
    send_appointment_booked_mail($conn, $registration_id, $staff_id, $appointment_date, $appointment_time);
}
$conn->close();

if (!$done) {
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
echo json_encode(['ok' => true, 'message' => $has_slot_payload ? 'Patient assigned to specialist. The session will appear in the Central Scheduler calendar.' : 'Patient assigned to specialist successfully.']);

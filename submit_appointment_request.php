<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/booking_department_helpers.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
require_once __DIR__ . '/includes/patient_package_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if (!rbac_session_is_athlete_or_visitor()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
$department_id = (int)($_POST['department_id'] ?? 0);
$requested_date = trim($_POST['requested_date'] ?? '');
$slot_start = trim($_POST['slot_start'] ?? '');
$slot_end = trim($_POST['slot_end'] ?? '');

if ($registration_id <= 0 || $department_id <= 0 || $requested_date === '' || $slot_start === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing required fields']);
    exit;
}

$ts = strtotime($requested_date);
if (!$ts || date('Y-m-d', $ts) !== $requested_date) {
    echo json_encode(['ok' => false, 'message' => 'Invalid date']);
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

// Fetch department name for duration lookup and notifications
$dept_name = '';
$dq = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
if ($dq) {
    $dq->bind_param('i', $department_id);
    $dq->execute();
    $dr = $dq->get_result()->fetch_assoc();
    $dq->close();
    if ($dr) {
        $dept_name = (string)$dr['name'];
    }
}

// Ensure appointment_requests table exists
$conn->query("CREATE TABLE IF NOT EXISTS appointment_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    department_id INT NOT NULL,
    requested_date DATE NOT NULL,
    slot_start_time TIME NOT NULL,
    slot_end_time TIME NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    assigned_staff_id INT NULL DEFAULT NULL,
    assigned_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dept_status (department_id, status),
    INDEX idx_reg (registration_id)
)");

// Verify registration + department: referral, front-desk allocation, or allotted specialist's department (allocation cleared on assign)
$stmt = $conn->prepare("SELECT r.id, r.email, r.referred_to_department_id, r.referred_to_department, r.allotted_department_id, r.allotted_staff_id FROM registrations r INNER JOIN users u ON LOWER(TRIM(r.email)) = LOWER(TRIM(u.username)) AND u.role IN ('Athlete', 'Visitor') AND u.id = ? WHERE r.id = ? AND LOWER(TRIM(COALESCE(r.category,''))) IN ('athlete', 'special_athlete', 'visitor') LIMIT 1");
$stmt->bind_param("ii", $user_id, $registration_id);
$stmt->execute();
$res = $stmt->get_result();
$stmt->close();
if (!$res || $res->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found or not linked to your account']);
    exit;
}
$reg = $res->fetch_assoc();

// Booking guard for Athlete users: block new requests when package sessions are fully completed.
if (($_SESSION['role'] ?? '') === 'Athlete') {
    $tblPp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if ($tblPp && $tblPp->num_rows > 0) {
        require_once __DIR__ . '/includes/patient_package_helpers.php';
        $global = patient_package_get_global_credits($conn, $registration_id);
        if ($global['total'] > 0 && $global['used'] >= $global['total']) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'All sessions in your package are completed (' . $global['used'] . '/' . $global['total'] . '). New appointment booking is disabled.']);
            exit;
        }
    }
}

$referred_dept_id = (int)($reg['referred_to_department_id'] ?? 0);
$allotted_dept_id = (int)($reg['allotted_department_id'] ?? 0);
$specialist_dept_id = 0;
$specialist_mapped_dept_ids = [];
$asid = (int)($reg['allotted_staff_id'] ?? 0);
if ($asid > 0) {
    $udm_tbl = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($udm_tbl && $udm_tbl->num_rows > 0) {
        $udm = $conn->prepare("SELECT udm.department_id, COALESCE(d.name, '') AS department_name, udm.is_primary FROM user_department_mapping udm LEFT JOIN departments d ON d.id = udm.department_id WHERE udm.user_id = (SELECT user_id FROM staff WHERE staff_id = ? LIMIT 1) ORDER BY udm.is_primary DESC, udm.department_id ASC");
        if ($udm) {
            $udm->bind_param('i', $asid);
            $udm->execute();
            $udm_res = $udm->get_result();
            while ($udm_res && ($udm_row = $udm_res->fetch_assoc())) {
                $dept_id = (int)($udm_row['department_id'] ?? 0);
                if ($dept_id > 0 && !in_array($dept_id, $specialist_mapped_dept_ids, true)) {
                    $specialist_mapped_dept_ids[] = $dept_id;
                    if (!empty($udm_row['is_primary']) || $specialist_dept_id <= 0) {
                        $specialist_dept_id = $dept_id;
                    }
                }
            }
            $udm->close();
        }
    }

    if (empty($specialist_mapped_dept_ids)) {
        $sq = $conn->prepare("SELECT u.department_id, TRIM(COALESCE(s.department,'')) AS staff_dept_label FROM staff s INNER JOIN users u ON u.id = s.user_id AND u.role IN ('Specialist','Centre Head') WHERE s.staff_id = ? LIMIT 1");
        if ($sq) {
            $sq->bind_param('i', $asid);
            $sq->execute();
            $sr = $sq->get_result()->fetch_assoc();
            $sq->close();
            if ($sr) {
                $specialist_dept_id = (int)($sr['department_id'] ?? 0);
                if ($specialist_dept_id > 0) {
                    $specialist_mapped_dept_ids[] = $specialist_dept_id;
                }
                if ($specialist_dept_id <= 0) {
                    $lbl = trim((string)($sr['staff_dept_label'] ?? ''));
                    if ($lbl !== '') {
                        $d2 = $conn->prepare('SELECT id FROM departments WHERE TRIM(name) = ? LIMIT 1');
                        if ($d2) {
                            $d2->bind_param('s', $lbl);
                            $d2->execute();
                            $r2 = $d2->get_result()->fetch_assoc();
                            $d2->close();
                            if ($r2) {
                                $specialist_dept_id = (int)($r2['id'] ?? 0);
                                if ($specialist_dept_id > 0 && !in_array($specialist_dept_id, $specialist_mapped_dept_ids, true)) {
                                    $specialist_mapped_dept_ids[] = $specialist_dept_id;
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

$referred_text_dept_id = 0;
$refDeptLabel = trim((string) ($reg['referred_to_department'] ?? ''));
if ($refDeptLabel !== '') {
    $referred_text_dept_id = booking_resolve_department_id_from_referred_text($conn, $refDeptLabel);
}

$allowed_by_prior_request = false;
$tr = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
if ($tr && $tr->num_rows > 0) {
    $pq = $conn->prepare('SELECT 1 FROM appointment_requests WHERE registration_id = ? AND department_id = ? LIMIT 1');
    if ($pq) {
        $pq->bind_param('ii', $registration_id, $department_id);
        $pq->execute();
        $allowed_by_prior_request = $pq->get_result()->num_rows > 0;
        $pq->close();
    }
}

$allowed_by_appointment = false;
$ta = $conn->query("SHOW TABLES LIKE 'appointments'");
if ($ta && $ta->num_rows > 0) {
    $aq = $conn->prepare("SELECT 1 FROM appointments WHERE registration_id = ? AND department_id = ? AND (status IS NULL OR status != 'Cancelled') LIMIT 1");
    if ($aq) {
        $aq->bind_param('ii', $registration_id, $department_id);
        $aq->execute();
        $allowed_by_appointment = $aq->get_result()->num_rows > 0;
        $aq->close();
    }
}

$dept_allowed = (
    $department_id === $referred_dept_id
    || $department_id === $allotted_dept_id
    || ($specialist_dept_id > 0 && $department_id === $specialist_dept_id)
    || in_array($department_id, $specialist_mapped_dept_ids, true)
    || ($referred_text_dept_id > 0 && $department_id === $referred_text_dept_id)
    || $allowed_by_prior_request
    || $allowed_by_appointment
);

// Package-based multi-department allowance:
// If athlete has remaining physio/snc/psych sessions in patient_packages, allow booking
// requests for departments matching those program types.
if (!$dept_allowed && (($_SESSION['role'] ?? '') === 'Athlete')) {
    $deptName = strtolower(trim($dept_name));

    $remPhysio = 0;
    $remSnc = 0;
    $remPsych = 0;

    $tblPp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if ($tblPp && $tblPp->num_rows > 0) {
        $remPhysio = patient_package_get_available_credits($conn, $registration_id, 'physio')['remaining'];
        $remSnc = patient_package_get_available_credits($conn, $registration_id, 'snc')['remaining'];
        $remPsych = patient_package_get_available_credits($conn, $registration_id, 'psych')['remaining'];
    }

    $program = '';
    if (strpos($deptName, 'physio') !== false || strpos($deptName, 'physiotherapy') !== false) {
        $program = 'physio';
    } elseif (
        strpos($deptName, 'strength') !== false
        || strpos($deptName, 'conditioning') !== false
        || strpos($deptName, 's and c') !== false
        || strpos($deptName, 's&c') !== false
    ) {
        $program = 'snc';
    } elseif (strpos($deptName, 'psych') !== false) {
        $program = 'psych';
    }

    $package_dept_allowed = false;
    if ($program === 'physio' && $remPhysio > 0) $package_dept_allowed = true;
    if ($program === 'snc' && $remSnc > 0) $package_dept_allowed = true;
    if ($program === 'psych' && $remPsych > 0) $package_dept_allowed = true;

    if ($package_dept_allowed) {
        $dept_allowed = true;
    }
}

if (!$dept_allowed) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'You can only book for your referred department, allocated department, your assigned specialist\'s department, or a department you already have requests or appointments with.']);
    exit;
}

// Normalize time to HH:MM:00
if (preg_match('/^(\d{1,2}):(\d{2})/', $slot_start, $m)) {
    $slot_start_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
} else {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid slot time']);
    exit;
}
if (preg_match('/^(\d{1,2}):(\d{2})/', $slot_end, $m)) {
    $slot_end_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
} else {
    // Calculate end time based on department duration if not provided
    require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
    $duration_mins = 30; // Default
    $derived_dur = scheduling_default_duration_for_service($conn, $dept_name);
    if ($derived_dur !== null && $derived_dur > 0) {
        $duration_mins = $derived_dur;
    }
    $slot_start_ts = strtotime($requested_date . ' ' . $slot_start_time);
    if ($slot_start_ts) {
        $slot_end_time = date('H:i:s', $slot_start_ts + ($duration_mins * 60));
    } else {
        $slot_end_time = $slot_start_time;
    }
}

// Check no duplicate pending request same date+slot for this registration
$dup = $conn->prepare("SELECT id FROM appointment_requests WHERE registration_id = ? AND requested_date = ? AND slot_start_time = ? AND status = 'pending'");
$dup->bind_param("iss", $registration_id, $requested_date, $slot_start_time);
$dup->execute();
if ($dup->get_result()->num_rows > 0) {
    $dup->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'You already have a pending request for this date and time']);
    exit;
}
$dup->close();

$assigned_specialist_id = null;
$srq = $conn->prepare("SELECT allotted_staff_id FROM registrations WHERE id = ? LIMIT 1");
if ($srq) {
    $srq->bind_param("i", $registration_id);
    $srq->execute();
    $srrow = $srq->get_result()->fetch_assoc();
    $srq->close();
    if ($srrow && !empty($srrow['allotted_staff_id'])) {
        $assigned_specialist_id = (int)$srrow['allotted_staff_id'];
    }
}

if ($assigned_specialist_id > 0) {
    if (!dept_session_staff_is_mapped_to_department($conn, $assigned_specialist_id, $department_id)) {
        $assigned_specialist_id = null;
    }
}

if ($assigned_specialist_id > 0) {
    $ins_auto = $conn->prepare("INSERT INTO appointment_requests (registration_id, department_id, requested_date, slot_start_time, slot_end_time, status, assigned_staff_id, assigned_at) VALUES (?, ?, ?, ?, ?, 'auto_assigned', ?, NOW())");
    $ins_auto->bind_param("iisssi", $registration_id, $department_id, $requested_date, $slot_start_time, $slot_end_time, $assigned_specialist_id);
    $done = $ins_auto->execute();
    $new_request_id = $done ? (int) $conn->insert_id : 0;
    $ins_auto->close();
    
    if ($done) {
        $cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
        if (!$cr || $cr->num_rows === 0) {
            $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");
        }
        $upd_reg = $conn->prepare("UPDATE registrations SET allotted_staff_id = ?, allotted_department_id = ?, appointment_status = 'Allotted', appointment_date = ?, appointment_time = ? WHERE id = ?");
        if ($upd_reg) {
            $upd_reg->bind_param("iissi", $assigned_specialist_id, $department_id, $requested_date, $slot_start_time, $registration_id);
            $upd_reg->execute();
            $upd_reg->close();
        }
        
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
        $ins_sa = $conn->prepare("INSERT INTO session_allocations (registration_id, staff_id, department_id, session_type, scheduled_date, scheduled_time, status) VALUES (?, ?, ?, 'regular', ?, ?, 'scheduled')");
        if ($ins_sa) {
            $ins_sa->bind_param("iiiss", $registration_id, $assigned_specialist_id, $department_id, $requested_date, $slot_start_time);
            $ins_sa->execute();
            $ins_sa->close();
        }
        dept_session_ensure_appointment_record($conn, $registration_id, $assigned_specialist_id, $department_id, $requested_date, $slot_start_time, $slot_end_time, $dept_name);
        
        require_once __DIR__ . '/includes/workspace_notifications.php';
        workspace_clear_dept_allocation_notifications($conn, $registration_id);
        workspace_notify_allotted_to_specialist($conn, $registration_id, $assigned_specialist_id, $requested_date, $slot_start_time);
    }
} else {
    $ins = $conn->prepare("INSERT INTO appointment_requests (registration_id, department_id, requested_date, slot_start_time, slot_end_time, status, assigned_staff_id) VALUES (?, ?, ?, ?, ?, 'pending', ?)");
    $ins->bind_param("iisssi", $registration_id, $department_id, $requested_date, $slot_start_time, $slot_end_time, $assigned_specialist_id);
    $done = $ins->execute();
    $new_request_id = $done ? (int) $conn->insert_id : 0;
    $ins->close();
}

if (!$done || $new_request_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to submit request']);
    exit;
}

if ($new_request_id > 0) {
    if (empty($assigned_specialist_id) || $assigned_specialist_id <= 0) {
        require_once __DIR__ . '/includes/workspace_notifications.php';
        workspace_notify_appointment_request($conn, $new_request_id, $department_id, $registration_id, $requested_date, $slot_start_time, $slot_end_time);
    }
}

require_once __DIR__ . '/includes/report_edit_access.php';
$athlete_name = '';
$an = $conn->prepare('SELECT full_name FROM registrations WHERE id = ? LIMIT 1');
if ($an) {
    $an->bind_param('i', $registration_id);
    $an->execute();
    $arow = $an->get_result()->fetch_assoc();
    $an->close();
    if ($arow) {
        $athlete_name = trim((string) ($arow['full_name'] ?? ''));
    }
}
$dname = '';
$dn = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
if ($dn) {
    $dn->bind_param('i', $department_id);
    $dn->execute();
    $drow = $dn->get_result()->fetch_assoc();
    $dn->close();
    if ($drow) {
        $dname = trim((string) ($drow['name'] ?? ''));
    }
}
$slot_disp = substr($slot_start_time, 0, 5);
$who = $athlete_name !== '' ? $athlete_name : ('registration #' . $registration_id);
$body = $who . ' requested an appointment on ' . $requested_date . ' at ' . $slot_disp;
if ($dname !== '') {
    $body .= ' for department: ' . $dname . '.';
} else {
    $body .= '.';
}
$body .= ' Request ID ' . $new_request_id . '. Use Booked Appointments in the hub sidebar to track until the HOD assigns a specialist.';
$recips = $conn->query("SELECT id FROM users WHERE TRIM(role) IN ('Frontdesk', 'Admin', 'Admin/Frontdesk', 'Super Admin')");
if ($recips) {
    while ($ru = $recips->fetch_assoc()) {
        $rid = (int) ($ru['id'] ?? 0);
        if ($rid > 0) {
            report_edit_notify_user($conn, $rid, 'New athlete appointment request', $body, $user_id);
        }
    }
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Appointment request submitted. The department HOD will assign a specialist and you will see the appointment once confirmed.']);
?>

<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/booking_department_helpers.php';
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
        $has_pp_created_col = $conn->query("SHOW COLUMNS FROM patient_packages LIKE 'created_at'")->num_rows > 0;
        $pkg = $conn->prepare(
            $has_pp_created_col
                ? 'SELECT physio_total, snc_total, psych_total, physio_used, snc_used, psych_used, created_at FROM patient_packages WHERE registration_id = ? ORDER BY id DESC LIMIT 1'
                : 'SELECT physio_total, snc_total, psych_total, physio_used, snc_used, psych_used FROM patient_packages WHERE registration_id = ? ORDER BY id DESC LIMIT 1'
        );
        if ($pkg) {
            $pkg->bind_param('i', $registration_id);
            $pkg->execute();
            $rp = $pkg->get_result();
            if ($rp && ($w = $rp->fetch_assoc())) {
                $pkg_total = (int) ($w['physio_total'] ?? 0) + (int) ($w['snc_total'] ?? 0) + (int) ($w['psych_total'] ?? 0);
                if ($pkg_total > 0) {
                    $pkg_used = (int) ($w['physio_used'] ?? 0) + (int) ($w['snc_used'] ?? 0) + (int) ($w['psych_used'] ?? 0);
                    $pkg_started_at_mysql = !empty($w['created_at'] ?? '') ? (string) $w['created_at'] : null;
                    $tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
                    if ($tbl_sa && $tbl_sa->num_rows > 0) {
                        $from_prog = patient_package_count_session_allocations($conn, $registration_id, $pkg_started_at_mysql);
                        $pkg_used = max($pkg_used, max(0, (int) $from_prog));
                    } else {
                        $from_appt = patient_package_count_completed_appointments($conn, $registration_id, $pkg_started_at_mysql);
                        $pkg_used = max($pkg_used, max(0, (int) $from_appt));
                    }
                    if ($pkg_used >= $pkg_total) {
                        $conn->close();
                        echo json_encode(['ok' => false, 'message' => 'All sessions in your package are completed. New appointment booking is disabled.']);
                        exit;
                    }
                }
            }
            $pkg->close();
        }
    }
}

$referred_dept_id = (int)($reg['referred_to_department_id'] ?? 0);
$allotted_dept_id = (int)($reg['allotted_department_id'] ?? 0);
$specialist_dept_id = 0;
$asid = (int)($reg['allotted_staff_id'] ?? 0);
if ($asid > 0) {
    $sq = $conn->prepare("SELECT u.department_id, TRIM(COALESCE(s.department,'')) AS staff_dept_label FROM staff s INNER JOIN users u ON u.id = s.user_id AND u.role IN ('Specialist','Centre Head') WHERE s.staff_id = ? LIMIT 1");
    if ($sq) {
        $sq->bind_param('i', $asid);
        $sq->execute();
        $sr = $sq->get_result()->fetch_assoc();
        $sq->close();
        if ($sr) {
            $specialist_dept_id = (int)($sr['department_id'] ?? 0);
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
    || $department_id === $specialist_dept_id
    || ($referred_text_dept_id > 0 && $department_id === $referred_text_dept_id)
    || $allowed_by_prior_request
    || $allowed_by_appointment
);

// Package-based multi-department allowance:
// If athlete has remaining physio/snc/psych sessions in patient_packages, allow booking
// requests for departments matching those program types.
if (!$dept_allowed && (($_SESSION['role'] ?? '') === 'Athlete')) {
    $deptName = '';
    $dq = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
    if ($dq) {
        $dq->bind_param('i', $department_id);
        $dq->execute();
        $dr = $dq->get_result()->fetch_assoc();
        $dq->close();
        if ($dr && isset($dr['name'])) {
            $deptName = strtolower(trim((string) $dr['name']));
        }
    }

    $pkgPhysioTotal = 0;
    $pkgSncTotal = 0;
    $pkgPsychTotal = 0;
    $pkgPhysioUsed = 0;
    $pkgSncUsed = 0;
    $pkgPsychUsed = 0;

    $tblPp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if ($tblPp && $tblPp->num_rows > 0) {
        $has_pp_created_col_booking = $conn->query("SHOW COLUMNS FROM patient_packages LIKE 'created_at'")->num_rows > 0;
        $pkgStmt = $conn->prepare(
            $has_pp_created_col_booking
                ? 'SELECT physio_total, snc_total, psych_total, physio_used, snc_used, psych_used, created_at FROM patient_packages WHERE registration_id = ? ORDER BY id DESC LIMIT 1'
                : 'SELECT physio_total, snc_total, psych_total, physio_used, snc_used, psych_used FROM patient_packages WHERE registration_id = ? ORDER BY id DESC LIMIT 1'
        );
        if ($pkgStmt) {
            $pkgStmt->bind_param('i', $registration_id);
            $pkgStmt->execute();
            $rp = $pkgStmt->get_result()->fetch_assoc();
            $pkgStmt->close();
            if ($rp) {
                $pkgPhysioTotal = (int) ($rp['physio_total'] ?? 0);
                $pkgSncTotal = (int) ($rp['snc_total'] ?? 0);
                $pkgPsychTotal = (int) ($rp['psych_total'] ?? 0);
                $pkgPhysioUsed = (int) ($rp['physio_used'] ?? 0);
                $pkgSncUsed = (int) ($rp['snc_used'] ?? 0);
                $pkgPsychUsed = (int) ($rp['psych_used'] ?? 0);
            }
        }
    }

    $remPhysio = max(0, $pkgPhysioTotal - $pkgPhysioUsed);
    $remSnc = max(0, $pkgSncTotal - $pkgSncUsed);
    $remPsych = max(0, $pkgPsychTotal - $pkgPsychUsed);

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
    $slot_end_time = $slot_start_time;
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

$ins = $conn->prepare("INSERT INTO appointment_requests (registration_id, department_id, requested_date, slot_start_time, slot_end_time, status) VALUES (?, ?, ?, ?, ?, 'pending')");
$ins->bind_param("iisss", $registration_id, $department_id, $requested_date, $slot_start_time, $slot_end_time);
$done = $ins->execute();
$new_request_id = $done ? (int) $conn->insert_id : 0;
$ins->close();

if (!$done || $new_request_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to submit request']);
    exit;
}

if ($new_request_id > 0) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notify_appointment_request($conn, $new_request_id, $department_id, $registration_id, $requested_date, $slot_start_time, $slot_end_time);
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
$body .= ' Request ID ' . $new_request_id . '. Use Appointment Requests in the hub sidebar to track until the HOD assigns a specialist.';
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

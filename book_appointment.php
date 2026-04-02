<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_hod_override.php';
require_once __DIR__ . '/includes/appointment_mail_helper.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int) ($_POST['registration_id'] ?? 0);
$staff_id = (int) ($_POST['staff_id'] ?? 0);
$appointment_date = trim($_POST['appointment_date'] ?? '');
$appointment_time = trim($_POST['appointment_time'] ?? '');
$is_express_booking = (string)($_POST['express_booking'] ?? '') === '1';
$session_role = strtolower(trim((string)($_SESSION['role'] ?? '')));
$can_express_bypass_package = $is_express_booking && in_array($session_role, ['frontdesk', 'admin', 'super admin', 'director'], true);
if ($registration_id <= 0 || $staff_id <= 0 || $appointment_date === '' || $appointment_time === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing registration_id, staff_id, appointment_date, or appointment_time']);
    exit;
}

$ts = strtotime($appointment_date);
if (!$ts || date('Y-m-d', $ts) !== $appointment_date) {
    echo json_encode(['ok' => false, 'message' => 'Invalid appointment_date']);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

// Ensure registrations has appointment columns (session allotment only — used after counselling is done)
foreach (['appointment_status', 'allotted_staff_id', 'appointment_date', 'appointment_time'] as $c) {
    $r = $conn->query("SHOW COLUMNS FROM registrations LIKE '$c'");
    if (!$r || $r->num_rows === 0) {
        if ($c === 'appointment_status') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_status VARCHAR(50) NULL DEFAULT NULL");
        if ($c === 'allotted_staff_id') $conn->query("ALTER TABLE registrations ADD COLUMN allotted_staff_id INT NULL DEFAULT NULL");
        if ($c === 'appointment_date') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_date DATE NULL DEFAULT NULL");
        if ($c === 'appointment_time') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_time TIME NULL DEFAULT NULL");
    }
}

// Normalize time to HH:MM or HH:MM:SS for TIME column
if (preg_match('/^(\d{1,2}):(\d{2})/', $appointment_time, $m)) {
    $appointment_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
}

// Front-desk booking rule: booking must happen at least 20 minutes before session start.
// Department HOD may POST override_booking_lead_time=1 to bypass (same account must have users.is_hod).
$scheduled_ts = strtotime($appointment_date . ' ' . $appointment_time);
if (!$scheduled_ts) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid appointment date/time']);
    exit;
}
$booking_user_id = (int)($_SESSION['user_id'] ?? 0);
$override_lead = !empty($_POST['override_booking_lead_time']) && (string) $_POST['override_booking_lead_time'] === '1';
$hod_ok = scheduling_user_is_department_hod($conn, $booking_user_id);
if (($scheduled_ts - time()) < (20 * 60)) {
    if (!($override_lead && $hod_ok)) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Booking is closed for this slot. Please book at least 20 minutes before session start. HOD: use “override” with your HOD login if appropriate.']);
        exit;
    }
}

require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);
if (consultant_leave_is_staff_blocked_on_date($conn, $staff_id, $appointment_date)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'This specialist is on approved leave for the selected date and cannot be allocated.']);
    exit;
}

// Only allow assigning to Specialists/Counsellors who have marked attendance as "In Office" today
$today = date('Y-m-d');
$attendance_table = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
if ($attendance_table && $attendance_table->num_rows > 0) {
    $check = $conn->prepare("
        SELECT 1 FROM staff st
        INNER JOIN users u ON u.id = st.user_id AND u.role = 'Specialist'
        INNER JOIN specialist_attendance a ON a.user_id = u.id AND a.attendance_date = ? AND a.start_type = 'in_office' AND a.end_ts IS NULL
        WHERE st.staff_id = ?
    ");
    if ($check) {
        $check->bind_param("si", $today, $staff_id);
        $check->execute();
        $check_res = $check->get_result();
        if (!$check_res || $check_res->num_rows === 0) {
            $check->close();
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'This Specialist/Counsellor is not marked In Office today. Assignments are only allowed for staff who have marked their attendance as In Office.']);
            exit;
        }
        $check->close();
    }
}

// Athlete/Visitor booking: must book only for their already-assigned specialist.
// Also prevent overwriting an existing scheduled slot.
$session_role_norm = strtolower(trim((string) ($_SESSION['role'] ?? '')));
if (in_array($session_role_norm, ['athlete', 'visitor'], true)) {
    $regCheck = $conn->prepare("SELECT allotted_staff_id, appointment_date, appointment_time FROM registrations WHERE id = ? LIMIT 1");
    if ($regCheck) {
        $regCheck->bind_param("i", $registration_id);
        $regCheck->execute();
        $regRow = $regCheck->get_result()->fetch_assoc();
        $regCheck->close();

        if (!$regRow) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Registration not found']);
            exit;
        }

        $assignedStaff = (int)($regRow['allotted_staff_id'] ?? 0);
        $existingDate = trim((string)($regRow['appointment_date'] ?? ''));
        $existingTime = trim((string)($regRow['appointment_time'] ?? ''));

        if ($assignedStaff <= 0 || $assignedStaff !== $staff_id) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'You can only book for your assigned specialist']);
            exit;
        }

        if ($existingDate !== '' && $existingTime !== '') {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'This appointment slot is already scheduled. To change it, cancel first.']);
            exit;
        }
    }
}

// Slot lock: no double-booking for the same specialist date + time.
$conflictStmt = $conn->prepare("
    SELECT id
    FROM registrations
    WHERE id <> ?
      AND allotted_staff_id = ?
      AND appointment_date = ?
      AND COALESCE(appointment_status,'') IN ('Allotted','Extended')
      AND (appointment_time = ? OR TIME(appointment_time) = TIME(?))
    LIMIT 1
");
if ($conflictStmt) {
    $conflictStmt->bind_param("iisss", $registration_id, $staff_id, $appointment_date, $appointment_time, $appointment_time);
    $conflictStmt->execute();
    $conflictRow = $conflictStmt->get_result()->fetch_assoc();
    $conflictStmt->close();

    if ($conflictRow) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Selected time slot is already booked for this specialist.']);
        exit;
    }
}

// Resolve staff department for wallet credit type (Physiotherapy -> physio, S&C -> snc, Psychology -> psych)
$staff_dept = '';
$st = $conn->prepare("SELECT department FROM staff WHERE staff_id = ? LIMIT 1");
if ($st) {
    $st->bind_param("i", $staff_id);
    $st->execute();
    $st_res = $st->get_result();
    if ($st_res && $row = $st_res->fetch_assoc()) {
        $staff_dept = trim((string)($row['department'] ?? ''));
    }
    $st->close();
}
$dept_lower = strtolower($staff_dept);
$credit_type = null;
if (strpos($dept_lower, 'physio') !== false) {
    $credit_type = 'physio';
} elseif (strpos($dept_lower, 'strength') !== false || strpos($dept_lower, 'conditioning') !== false || strpos($dept_lower, 's and c') !== false || $staff_dept === 'S and C') {
    $credit_type = 'snc';
} elseif (strpos($dept_lower, 'psych') !== false) {
    $credit_type = 'psych';
}

// Session Credit (Wallet): require active package with available credits for this department
$tbl_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
if (!$can_express_bypass_package && $tbl_pp && $tbl_pp->num_rows > 0 && $credit_type !== null) {
    $pkg = $conn->prepare("
        SELECT id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used
        FROM patient_packages
        WHERE registration_id = ? AND status = 'Active' AND validity_end_date >= ?
        ORDER BY id DESC LIMIT 1
    ");
    if ($pkg) {
        $pkg->bind_param("is", $registration_id, $today);
        $pkg->execute();
        $pkg_res = $pkg->get_result();
        $pkg_row = $pkg_res ? $pkg_res->fetch_assoc() : null;
        $pkg->close();
        $has_credit = false;
        if ($pkg_row) {
            if ($credit_type === 'physio') $has_credit = ((int)$pkg_row['physio_used']) < ((int)$pkg_row['physio_total']);
            elseif ($credit_type === 'snc') $has_credit = ((int)$pkg_row['snc_used']) < ((int)$pkg_row['snc_total']);
            elseif ($credit_type === 'psych') $has_credit = ((int)$pkg_row['psych_used']) < ((int)$pkg_row['psych_total']);
        }
        if (!$has_credit) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'No sessions remaining for this department. Please renew package.']);
            exit;
        }
    }
}

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("UPDATE registrations SET allotted_staff_id = ?, appointment_status = 'Allotted', appointment_date = ?, appointment_time = ? WHERE id = ?");
    if (!$stmt) {
        $conn->rollback();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Update failed']);
        exit;
    }
    $stmt->bind_param("issi", $staff_id, $appointment_date, $appointment_time, $registration_id);
    $done = $stmt->execute() && $stmt->affected_rows > 0;
    $stmt->close();
    if (!$done) {
        $conn->rollback();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
        exit;
    }

    // Deduct session credit and optionally mark package Completed
    if (!$can_express_bypass_package && $tbl_pp && $tbl_pp->num_rows > 0 && $credit_type !== null) {
        $pkg2 = $conn->prepare("
            SELECT id, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used
            FROM patient_packages
            WHERE registration_id = ? AND status = 'Active' AND validity_end_date >= ?
            ORDER BY id DESC LIMIT 1
        ");
        if ($pkg2) {
            $pkg2->bind_param("is", $registration_id, $today);
            $pkg2->execute();
            $pkg2_res = $pkg2->get_result();
            $pkg2_row = $pkg2_res ? $pkg2_res->fetch_assoc() : null;
            $pkg2->close();
            if ($pkg2_row) {
                $pkg_id = (int)$pkg2_row['id'];
                $physio_used = (int)$pkg2_row['physio_used'];
                $snc_used = (int)$pkg2_row['snc_used'];
                $psych_used = (int)$pkg2_row['psych_used'];
                $physio_total = (int)$pkg2_row['physio_total'];
                $snc_total = (int)$pkg2_row['snc_total'];
                $psych_total = (int)$pkg2_row['psych_total'];
                if ($credit_type === 'physio') $physio_used++;
                elseif ($credit_type === 'snc') $snc_used++;
                elseif ($credit_type === 'psych') $psych_used++;
                $upd = $conn->prepare("UPDATE patient_packages SET physio_used = ?, snc_used = ?, psych_used = ?, status = CASE WHEN ? >= physio_total AND ? >= snc_total AND ? >= psych_total THEN 'Completed' ELSE status END WHERE id = ?");
                if ($upd) {
                    $upd->bind_param("iiiiiii", $physio_used, $snc_used, $psych_used, $physio_used, $snc_used, $psych_used, $pkg_id);
                    $upd->execute();
                    $upd->close();
                }
            }
        }
    }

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
    $ins = $conn->prepare("INSERT INTO session_allocations (registration_id, staff_id, session_type, scheduled_date, scheduled_time, status) VALUES (?, ?, 'regular', ?, ?, 'scheduled')");
    if ($ins) {
        $ins->bind_param("iiss", $registration_id, $staff_id, $appointment_date, $appointment_time);
        $ins->execute();
        $ins->close();
    }

    $conn->commit();
    require_once __DIR__ . '/includes/reschedule_queue_helpers.php';
    reschedule_queue_resolve_for_registration($conn, $registration_id);
} catch (Exception $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Booking failed. Please try again.']);
    exit;
}
require_once __DIR__ . '/includes/workspace_notifications.php';
workspace_clear_dept_allocation_notifications($conn, $registration_id);
workspace_notify_allotted_to_specialist($conn, $registration_id, $staff_id, $appointment_date, $appointment_time);
send_appointment_booked_mail($conn, $registration_id, $staff_id, $appointment_date, $appointment_time);
$conn->close();
echo json_encode(['ok' => true, 'message' => 'Appointment booked successfully']);

<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
$staff_id = (int)($_POST['staff_id'] ?? 0);
$department_id = (int)($_POST['department_id'] ?? 0);
$service_type = trim($_POST['service_type'] ?? '');
$resource_id = isset($_POST['resource_id']) ? (int)$_POST['resource_id'] : null;
$start_time = trim($_POST['start_time'] ?? '');
$duration_mins = isset($_POST['duration_mins']) ? (int)$_POST['duration_mins'] : 30;

require_once __DIR__ . '/includes/scheduling_buffer_rules.php';

if ($registration_id <= 0 || $staff_id <= 0 || $department_id <= 0 || $start_time === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing required fields']);
    exit;
}

$start_dt = date('Y-m-d H:i:s', strtotime($start_time));
if (!$start_dt) {
    echo json_encode(['ok' => false, 'message' => 'Invalid start time']);
    exit;
}
// Same-day booking: 9:00 AM slot → book on or before 8:19 AM (41 min before start) or blocked.
// Front desk / Admin may POST override_same_day_deadline=1 to bypass.
$start_ts = strtotime($start_dt);
$now_ts = time();
$slot_date = date('Y-m-d', $start_ts);
$today = date('Y-m-d', $now_ts);
$active_role = $_SESSION['role'] ?? '';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);
if (consultant_leave_is_staff_blocked_on_date($conn, $staff_id, $slot_date)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'This specialist is on approved leave for the selected date and cannot be allocated.', 'rule' => 'LEAVE_BLOCK']);
    exit;
}
require_once __DIR__ . '/includes/scheduling_hod_override.php';
require_once __DIR__ . '/includes/rbac.php';
$user_id = (int)($_SESSION['user_id'] ?? 0);
date_default_timezone_set('Asia/Kolkata');
$active_role_norm = strtolower(trim((string)($_SESSION['role'] ?? '')));
$privileged_roles = ['super admin', 'admin', 'frontdesk', 'front desk', 'super user', 'director', 'it support', 'centre head', 'department head', 'specialist'];
$can_override_same_day_deadline = in_array($active_role_norm, $privileged_roles, true)
    || scheduling_user_is_department_hod($conn, $user_id)
    || rbac_has_centre_head_dashboard();
$override_same_day_deadline = !empty($_POST['override_same_day_deadline']) && (string) $_POST['override_same_day_deadline'] === '1';
if ($override_same_day_deadline && !$can_override_same_day_deadline) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid deadline override.', 'rule' => 'OVERRIDE_DENIED']);
    exit;
}
if ($slot_date === $today && !$override_same_day_deadline) {
    $deadline_ts = $start_ts - (BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START * 60);
    if ($now_ts > $deadline_ts) {
        $conn->close();
        echo json_encode([
            'ok' => false,
            'message' => 'Same-day booking for this slot has closed. You must book on or before ' . date('g:i A', $deadline_ts) . ' for a session starting at ' . date('g:i A', $start_ts) . '.',
            'rule' => 'SAME_DAY_BOOKING_DEADLINE',
        ]);
        exit;
    }
}
$def_dur = scheduling_default_duration_for_service($conn, $service_type);
if ($def_dur !== null) {
    $duration_mins = $def_dur;
}
if ($duration_mins <= 0) {
    $duration_mins = 30;
}
$end_dt = date('Y-m-d H:i:s', strtotime($start_dt . ' +' . $duration_mins . ' minutes'));
$end_ts = strtotime($end_dt);

function appointment_requests_table_exists(mysqli $conn): bool {
    $tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    return $tbl && $tbl->num_rows > 0;
}

/**
 * @return array<int, array{s_ts:int,e_ts:int,src:string}>
 */
function appointment_request_intervals_for_staff(mysqli $conn, int $staff_id): array {
    $out = [];
    $stmt = $conn->prepare("SELECT requested_date, slot_start_time, slot_end_time FROM appointment_requests WHERE assigned_staff_id = ? AND COALESCE(status,'') NOT IN ('cancelled','rejected')");
    if ($stmt) {
        $stmt->bind_param('i', $staff_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && $row = $res->fetch_assoc()) {
            $date = trim((string)($row['requested_date'] ?? ''));
            $start_time = trim((string)($row['slot_start_time'] ?? ''));
            $end_time = trim((string)($row['slot_end_time'] ?? ''));
            if ($date === '' || $start_time === '' || $end_time === '') {
                continue;
            }
            $start = $date . ' ' . $start_time;
            $end = $date . ' ' . $end_time;
            $s_ts = strtotime($start);
            $e_ts = strtotime($end);
            if ($s_ts && $e_ts) {
                $out[] = ['s_ts' => $s_ts, 'e_ts' => $e_ts, 'src' => 'appointment_request'];
            }
        }
        $stmt->close();
    }
    return scheduling_normalize_intervals($out);
}

/**
 * @return array<int, array{s_ts:int,e_ts:int,src:string}>
 */
function appointment_request_intervals_for_registration(mysqli $conn, int $registration_id): array {
    $out = [];
    $stmt = $conn->prepare("SELECT requested_date, slot_start_time, slot_end_time FROM appointment_requests WHERE registration_id = ? AND COALESCE(status,'') NOT IN ('cancelled','rejected')");
    if ($stmt) {
        $stmt->bind_param('i', $registration_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && $row = $res->fetch_assoc()) {
            $date = trim((string)($row['requested_date'] ?? ''));
            $start_time = trim((string)($row['slot_start_time'] ?? ''));
            $end_time = trim((string)($row['slot_end_time'] ?? ''));
            if ($date === '' || $start_time === '' || $end_time === '') {
                continue;
            }
            $start = $date . ' ' . $start_time;
            $end = $date . ' ' . $end_time;
            $s_ts = strtotime($start);
            $e_ts = strtotime($end);
            if ($s_ts && $e_ts) {
                $out[] = ['s_ts' => $s_ts, 'e_ts' => $e_ts, 'src' => 'appointment_request'];
            }
        }
        $stmt->close();
    }
    return scheduling_normalize_intervals($out);
}

function has_staff_conflict(mysqli $conn, int $staff_id, string $start_dt, string $end_dt) {
    $busy_windows = [];

    if (appointment_requests_table_exists($conn)) {
        $req_intervals = appointment_request_intervals_for_staff($conn, $staff_id);
        $start_ts = strtotime($start_dt);
        $end_ts = strtotime($end_dt);
        foreach ($req_intervals as $iv) {
            if (!($iv['e_ts'] <= $start_ts || $iv['s_ts'] >= $end_ts)) {
                $busy_windows[] = [
                    'start_time' => date('Y-m-d H:i:s', $iv['s_ts']),
                    'end_time' => date('Y-m-d H:i:s', $iv['e_ts']),
                    'source_label' => 'Appointment Request'
                ];
            }
        }
        return $busy_windows;
    }

    $stmt_app = $conn->prepare("SELECT start_time, end_time, 'Appointment' AS source_label FROM appointments WHERE staff_id = ? AND status != 'Cancelled' AND start_time < ? AND end_time > ?");
    if ($stmt_app) {
        $stmt_app->bind_param("iss", $staff_id, $end_dt, $start_dt);
        $stmt_app->execute();
        $res_app = $stmt_app->get_result();
        while ($res_app && $row = $res_app->fetch_assoc()) $busy_windows[] = $row;
        $stmt_app->close();
    }

    $tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($tbl_sa && $tbl_sa->num_rows > 0) {
        $stmt_sa = $conn->prepare("SELECT session_type, scheduled_date, scheduled_time FROM session_allocations WHERE staff_id = ? AND LOWER(COALESCE(status,'')) != 'cancelled'");
        if ($stmt_sa) {
            $stmt_sa->bind_param("i", $staff_id);
            $stmt_sa->execute();
            $res_sa = $stmt_sa->get_result();
            while ($res_sa && $row = $res_sa->fetch_assoc()) {
                $date = trim((string)($row['scheduled_date'] ?? ''));
                $time = trim((string)($row['scheduled_time'] ?? ''));
                if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
                if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $time)) $time = '09:00:00';
                if (strlen($time) === 5) $time .= ':00';
                $sa_start = $date . ' ' . $time;
                $session_type = strtolower(trim((string)($row['session_type'] ?? 'regular')));
                $mins = $session_type === 'counselling' ? 30 : 45;
                $sa_end = date('Y-m-d H:i:s', strtotime($sa_start . ' +' . $mins . ' minutes'));
                if (strtotime($sa_start) < strtotime($end_dt) && strtotime($sa_end) > strtotime($start_dt)) {
                    $busy_windows[] = ['start_time' => $sa_start, 'end_time' => $sa_end, 'source_label' => ucfirst($session_type)];
                }
            }
            $stmt_sa->close();
        }
    }

    return $busy_windows;
}

$conn->query("CREATE TABLE IF NOT EXISTS appointments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    staff_id INT NOT NULL,
    department_id INT NOT NULL,
    service_type VARCHAR(100) NULL,
    resource_id INT NULL,
    start_time DATETIME NOT NULL,
    end_time DATETIME NOT NULL,
    status ENUM('Scheduled', 'Completed', 'Cancelled', 'No-Show') NOT NULL DEFAULT 'Scheduled',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_staff (staff_id),
    KEY idx_department (department_id),
    KEY idx_resource (resource_id),
    KEY idx_start (start_time)
)");

if ($resource_id > 0) {
    $conflict = $conn->prepare("SELECT id FROM appointments WHERE resource_id = ? AND status = 'Scheduled' AND start_time < ? AND end_time > ?");
    $conflict->bind_param("iss", $resource_id, $end_dt, $start_dt);
    $conflict->execute();
    if ($conflict->get_result()->num_rows > 0) {
        $conflict->close();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'This equipment/room is already booked for the selected time. Choose another slot or resource.']);
        exit;
    }
    $conflict->close();
}

$staff_conflicts = has_staff_conflict($conn, $staff_id, $start_dt, $end_dt);
if (!empty($staff_conflicts)) {
    $conn->close();
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Selected specialist is already busy in this time slot. Please choose another specialist or time.', 'rule' => 'overlap']);
    exit;
}

$dept_row = $conn->query("SELECT name FROM departments WHERE id = " . (int) $department_id . " LIMIT 1");
$dept_name_for_buffer = ($dept_row && $dept_row->num_rows > 0) ? (string) $dept_row->fetch_assoc()['name'] : '';
$buf_mins_appt = scheduling_booking_buffer_minutes_for_department_name($dept_name_for_buffer);
$buf_sec = $buf_mins_appt * 60;
$use_request_timeline = appointment_requests_table_exists($conn);
$staff_iv = $use_request_timeline ? appointment_request_intervals_for_staff($conn, $staff_id) : scheduling_get_staff_timeline($conn, $staff_id, 0);
$st_check = scheduling_validate_booking_buffers($staff_iv, $start_ts, $end_ts, $buf_sec, 'this specialist\'s calendar');
if (!$st_check['approved']) {
    $conn->close();
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => $st_check['reason'], 'rule' => $st_check['rule']]);
    exit;
}

$ath_iv = $use_request_timeline ? appointment_request_intervals_for_registration($conn, $registration_id) : scheduling_get_athlete_timeline($conn, $registration_id, 0);
$at_check = scheduling_validate_booking_buffers($ath_iv, $start_ts, $end_ts, $buf_sec, 'this athlete\'s calendar');
if (!$at_check['approved']) {
    $conn->close();
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => $at_check['reason'], 'rule' => $at_check['rule']]);
    exit;
}

$dept_lower = strtolower($dept_name_for_buffer);
$credit_type = null;
if (strpos($dept_lower, 'physio') !== false) $credit_type = 'physio';
elseif (strpos($dept_lower, 'strength') !== false || strpos($dept_lower, 'conditioning') !== false || $dept_lower === 's and c' || $dept_lower === 's&c') $credit_type = 'snc';
elseif (strpos($dept_lower, 'psych') !== false) $credit_type = 'psych';

// Optional package wallet: front desk can book without a package. Deduct only if an active package has credits left.
$prow = null;
$tbl_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
if ($tbl_pp && $tbl_pp->num_rows > 0 && $credit_type) {
    $today = date('Y-m-d');
    $pkg = $conn->prepare("SELECT id, physio_used, physio_total, snc_used, snc_total, psych_used, psych_total FROM patient_packages WHERE registration_id = ? AND status = 'Active' AND validity_end_date >= ? ORDER BY id DESC LIMIT 1");
    if ($pkg) {
        $pkg->bind_param("is", $registration_id, $today);
        $pkg->execute();
        $row = $pkg->get_result()->fetch_assoc();
        $pkg->close();
        if ($row) {
            $has_credit = false;
            if ($credit_type === 'physio') {
                $has_credit = (int)$row['physio_used'] < (int)$row['physio_total'];
            } elseif ($credit_type === 'snc') {
                $has_credit = (int)$row['snc_used'] < (int)$row['snc_total'];
            } elseif ($credit_type === 'psych') {
                $has_credit = (int)$row['psych_used'] < (int)$row['psych_total'];
            }
            if ($has_credit) {
                $prow = $row;
            }
        }
    }
}

$res_id = $resource_id > 0 ? $resource_id : 0;
$ins = $conn->prepare("INSERT INTO appointments (registration_id, staff_id, department_id, service_type, resource_id, start_time, end_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Scheduled')");
// 7 placeholders: registration_id, staff_id, department_id, service_type, resource_id, start_time, end_time
$ins->bind_param('iiisiss', $registration_id, $staff_id, $department_id, $service_type, $res_id, $start_dt, $end_dt);
if (!$ins->execute()) {
    $dbErr = $conn->error;
    $ins->close();
    $conn->close();
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Failed to create appointment' . ($dbErr ? ': ' . $dbErr : '')]);
    exit;
}
$appointment_id = $conn->insert_id;
$ins->close();

if ($tbl_pp && $tbl_pp->num_rows > 0 && $credit_type && $prow) {
    $pkg_id = (int)$prow['id'];
    $physio_used = (int)$prow['physio_used'];
    $snc_used = (int)$prow['snc_used'];
    $psych_used = (int)$prow['psych_used'];
    $physio_total = (int)$prow['physio_total'];
    $snc_total = (int)$prow['snc_total'];
    $psych_total = (int)$prow['psych_total'];
    if ($credit_type === 'physio') $physio_used++;
    elseif ($credit_type === 'snc') $snc_used++;
    elseif ($credit_type === 'psych') $psych_used++;
    $upd = $conn->prepare("UPDATE patient_packages SET physio_used = ?, snc_used = ?, psych_used = ?, status = CASE WHEN ? >= physio_total AND ? >= snc_total AND ? >= psych_total THEN 'Completed' ELSE status END WHERE id = ?");
    $upd->bind_param("iiiiiii", $physio_used, $snc_used, $psych_used, $physio_used, $snc_used, $psych_used, $pkg_id);
    $upd->execute();
    $upd->close();
}

// --- SYNCHRONIZATION WITH LEGACY MODULES ---
$ath_date = date('Y-m-d', $start_ts);
$ath_time = date('H:i:s', $start_ts);
$ath_end_time = date('H:i:s', $end_ts);

// 1. Update registrations status (for Specialist Dashboard "Today's Queue" and Athlete Dashboard summary)
$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");
}
$upd_reg = $conn->prepare("UPDATE registrations SET allotted_staff_id = ?, allotted_department_id = ?, appointment_status = 'Allotted', appointment_date = ?, appointment_time = ? WHERE id = ?");
if ($upd_reg) {
    $upd_reg->bind_param("iissi", $staff_id, $department_id, $ath_date, $ath_time, $registration_id);
    $upd_reg->execute();
    $upd_reg->close();
}

// 2. Ensure appointment_requests exists and insert direct booking (for HOD "Booked Appointments" tab visibility)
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
$ins_req = $conn->prepare("INSERT INTO appointment_requests (registration_id, department_id, requested_date, slot_start_time, slot_end_time, status, assigned_staff_id, assigned_at) VALUES (?, ?, ?, ?, ?, 'booked', ?, NOW())");
if ($ins_req) {
    $ins_req->bind_param("iisssi", $registration_id, $department_id, $ath_date, $ath_time, $ath_end_time, $staff_id);
    $ins_req->execute();
    $ins_req->close();
}

// 3. Insert into session_allocations (standard session tracking)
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
    $ins_sa->bind_param("iiiss", $registration_id, $staff_id, $department_id, $ath_date, $ath_time);
    $ins_sa->execute();
    $ins_sa->close();
}

// 4. Trigger workspace notifications
require_once __DIR__ . '/includes/workspace_notifications.php';
workspace_notify_allotted_to_specialist($conn, $registration_id, $staff_id, $ath_date, $ath_time);
require_once __DIR__ . '/includes/appointment_mail_helper.php';
if (function_exists('send_appointment_booked_mail')) {
    send_appointment_booked_mail($conn, $registration_id, $staff_id, $ath_date, $ath_time);
}

$conn->close();
echo json_encode(['ok' => true, 'status' => 'Approved', 'message' => 'Appointment created', 'appointment_id' => $appointment_id, 'rule' => '']);

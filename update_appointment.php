<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

require_once __DIR__ . '/includes/scheduling_buffer_rules.php';

$appointment_id = (int)($_POST['id'] ?? $_POST['appointment_id'] ?? 0);
$start = trim($_POST['start'] ?? '');
$end = trim($_POST['end'] ?? '');
if ($appointment_id <= 0 || $start === '' || $end === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing id, start, or end']);
    exit;
}

$session_role = $_SESSION['role'] ?? '';
$effective_role = rbac_session_effective_role();
$user_id = (int)($_SESSION['user_id'] ?? 0);
$can_edit = in_array($effective_role, ['Super Admin', 'Admin', 'Frontdesk', 'IT Support'], true);
if (!$can_edit && (rbac_user_is_specialist_equivalent($session_role) || $session_role === 'Department Head')) {
    $conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    $hod = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
    $stmt = $conn->prepare("SELECT u.staff_id, u.department_id, u.is_hod FROM users u WHERE u.id = ? LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($u && $hod && !empty($u['is_hod'])) {
        $can_edit = true;
    }
    $conn->close();
}
if (!$can_edit) {
    echo json_encode(['ok' => false, 'message' => 'Only Admins and HODs can reschedule events']);
    exit;
}

$start_dt = date('Y-m-d H:i:s', strtotime($start));
$end_dt = date('Y-m-d H:i:s', strtotime($end));
if (!$start_dt || !$end_dt) {
    echo json_encode(['ok' => false, 'message' => 'Invalid start or end time']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$has_appt_dept_col = $conn->query("SHOW COLUMNS FROM appointments LIKE 'department_id'")->num_rows > 0;
$appt_sel_sql = $has_appt_dept_col
    ? "SELECT id, staff_id, resource_id, registration_id, department_id FROM appointments WHERE id = ? AND status = 'Scheduled' LIMIT 1"
    : "SELECT id, staff_id, resource_id, registration_id FROM appointments WHERE id = ? AND status = 'Scheduled' LIMIT 1";
$cur = $conn->prepare($appt_sel_sql);
$cur->bind_param("i", $appointment_id);
$cur->execute();
$row = $cur->get_result()->fetch_assoc();
$cur->close();
if (!$row) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Appointment not found']);
    exit;
}

$resource_id = (int)($row['resource_id'] ?? 0);
$staff_id = (int)($row['staff_id'] ?? 0);
$registration_id = (int)($row['registration_id'] ?? 0);
$start_ts = strtotime($start_dt);
$end_ts = strtotime($end_dt);
$dept_name_buf = '';
$dept_id_appt = (int)($row['department_id'] ?? 0);
if ($dept_id_appt > 0) {
    $drb = $conn->query("SELECT name FROM departments WHERE id = " . $dept_id_appt . " LIMIT 1");
    if ($drb && $drb->num_rows > 0) {
        $dept_name_buf = (string) $drb->fetch_assoc()['name'];
    }
}
if ($dept_name_buf === '' && $staff_id > 0) {
    $sdr = $conn->query("SELECT department FROM staff WHERE staff_id = " . $staff_id . " LIMIT 1");
    if ($sdr && $sdr->num_rows > 0) {
        $dept_name_buf = (string) ($sdr->fetch_assoc()['department'] ?? '');
    }
}
$buf_mins_upd = scheduling_booking_buffer_minutes_for_department_name($dept_name_buf);
$buf_sec = $buf_mins_upd * 60;
if ($resource_id > 0) {
    $conflict = $conn->prepare("SELECT id FROM appointments WHERE resource_id = ? AND status = 'Scheduled' AND id != ? AND start_time < ? AND end_time > ?");
    $conflict->bind_param("iiss", $resource_id, $appointment_id, $end_dt, $start_dt);
    $conflict->execute();
    if ($conflict->get_result()->num_rows > 0) {
        $conflict->close();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Resource already booked for this time']);
        exit;
    }
    $conflict->close();
}

if ($staff_id > 0) {
    $conflict_staff = $conn->prepare("SELECT id FROM appointments WHERE staff_id = ? AND status != 'Cancelled' AND id != ? AND start_time < ? AND end_time > ?");
    if ($conflict_staff) {
        $conflict_staff->bind_param("iiss", $staff_id, $appointment_id, $end_dt, $start_dt);
        $conflict_staff->execute();
        if ($conflict_staff->get_result()->num_rows > 0) {
            $conflict_staff->close();
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Specialist is already busy in this slot']);
            exit;
        }
        $conflict_staff->close();
    }

    $tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($tbl_sa && $tbl_sa->num_rows > 0) {
        $sa = $conn->prepare("SELECT session_type, scheduled_date, scheduled_time FROM session_allocations WHERE staff_id = ? AND LOWER(COALESCE(status,'')) != 'cancelled'");
        if ($sa) {
            $sa->bind_param("i", $staff_id);
            $sa->execute();
            $sa_res = $sa->get_result();
            while ($sa_res && $r = $sa_res->fetch_assoc()) {
                $date = trim((string)($r['scheduled_date'] ?? ''));
                $time = trim((string)($r['scheduled_time'] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
                if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $time)) $time = '09:00:00';
                if (strlen($time) === 5) $time .= ':00';
                $sa_start = $date . ' ' . $time;
                $type = strtolower(trim((string)($r['session_type'] ?? 'regular')));
                $mins = $type === 'counselling' ? 30 : 45;
                $sa_end = date('Y-m-d H:i:s', strtotime($sa_start . ' +' . $mins . ' minutes'));
                if (strtotime($sa_start) < strtotime($end_dt) && strtotime($sa_end) > strtotime($start_dt)) {
                    $sa->close();
                    $conn->close();
                    echo json_encode(['ok' => false, 'message' => 'Specialist is busy (allotted/counselling) in this slot']);
                    exit;
                }
            }
            $sa->close();
        }
    }

    $staff_iv = scheduling_get_staff_timeline($conn, $staff_id, $appointment_id);
    $st_check = scheduling_validate_booking_buffers($staff_iv, $start_ts, $end_ts, $buf_sec, 'this specialist\'s calendar');
    if (!$st_check['approved']) {
        $conn->close();
        echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => $st_check['reason'], 'rule' => $st_check['rule']]);
        exit;
    }
}

if ($registration_id > 0) {
    $ath_iv = scheduling_get_athlete_timeline($conn, $registration_id, $appointment_id);
    $at_check = scheduling_validate_booking_buffers($ath_iv, $start_ts, $end_ts, $buf_sec, 'this athlete\'s calendar');
    if (!$at_check['approved']) {
        $conn->close();
        echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => $at_check['reason'], 'rule' => $at_check['rule']]);
        exit;
    }
}

$upd = $conn->prepare("UPDATE appointments SET start_time = ?, end_time = ?, updated_at = NOW() WHERE id = ?");
$upd->bind_param("ssi", $start_dt, $end_dt, $appointment_id);
$done = $upd->execute();
$upd->close();

if ($done) {
    $slot_date = date('Y-m-d', $start_ts);
    $slot_time = date('H:i:s', $start_ts);
    
    // 1. Sync with registrations
    if ($registration_id > 0) {
        $up_reg = $conn->prepare("UPDATE registrations SET appointment_date = ?, appointment_time = ? WHERE id = ?");
        if ($up_reg) {
            $up_reg->bind_param("ssi", $slot_date, $slot_time, $registration_id);
            $up_reg->execute();
            $up_reg->close();
        }
    }

    // 2. Sync with session_allocations
    $tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($tbl_sa && $tbl_sa->num_rows > 0) {
        $up_sa = $conn->prepare("UPDATE session_allocations SET scheduled_date = ?, scheduled_time = ?, updated_at = NOW() WHERE registration_id = ? AND staff_id = ? AND status != 'cancelled' ORDER BY created_at DESC LIMIT 1");
        if ($up_sa) {
            $up_sa->bind_param("ssii", $slot_date, $slot_time, $registration_id, $staff_id);
            $up_sa->execute();
            $up_sa->close();
        }
    }

    // 3. Sync with appointment_requests
    $tbl_ar = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($tbl_ar && $tbl_ar->num_rows > 0) {
        $slot_end_time = date('H:i:s', $end_ts);
        $up_ar = $conn->prepare("UPDATE appointment_requests SET requested_date = ?, slot_start_time = ?, slot_end_time = ? WHERE registration_id = ? AND assigned_staff_id = ? AND LOWER(TRIM(status)) != 'cancelled' ORDER BY id DESC LIMIT 1");
        if ($up_ar) {
            $up_ar->bind_param("sssii", $slot_date, $slot_time, $slot_end_time, $registration_id, $staff_id);
            $up_ar->execute();
            $up_ar->close();
        }
    }
}

$conn->close();

echo json_encode($done ? ['ok' => true, 'status' => 'Approved', 'message' => 'Rescheduled'] : ['ok' => false, 'status' => 'Rejected', 'message' => 'Update failed']);
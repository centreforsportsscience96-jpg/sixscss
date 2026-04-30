<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$start_raw = trim($_GET['start_time'] ?? '');
$duration_mins = isset($_GET['duration_mins']) ? (int)$_GET['duration_mins'] : 30;
$department_id = isset($_GET['department_id']) ? (int)$_GET['department_id'] : 0;
$registration_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
$service_type = trim($_GET['service_type'] ?? '');
if ($duration_mins <= 0) {
    $duration_mins = 30;
}
// Duration logic moved below after db connection

$start_ts = strtotime($start_raw);
if (!$start_ts) {
    echo json_encode(['ok' => false, 'message' => 'Invalid start_time']);
    exit;
}
$slot_start = date('Y-m-d H:i:s', $start_ts);
$slot_end = date('Y-m-d H:i:s', strtotime($slot_start . ' +' . $duration_mins . ' minutes'));
$slot_s = strtotime($slot_start);
$slot_e = strtotime($slot_end);

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$def_dur = scheduling_default_duration_for_service($conn, $service_type);
if ($def_dur !== null) {
    $duration_mins = $def_dur;
}

require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);
$slot_date_only = date('Y-m-d', $slot_s);
$leave_blocked_ids = array_fill_keys(consultant_leave_blocked_staff_ids_on_date($conn, $slot_date_only), true);

$ongoing = [];
$busy_map = [];
$dept_name_for_buf = '';
if ($department_id > 0) {
    $dnq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
    if ($dnq) {
        $dnq->bind_param('i', $department_id);
        $dnq->execute();
        $dnr = $dnq->get_result()->fetch_assoc();
        $dnq->close();
        if ($dnr) {
            $dept_name_for_buf = (string) ($dnr['name'] ?? '');
        }
    }
}
$buf_mins_snap = scheduling_booking_buffer_minutes_for_department_name($dept_name_for_buf !== '' ? $dept_name_for_buf : $service_type);
$buf_sec = $buf_mins_snap * 60;

$stmt_app = $conn->prepare('
    SELECT a.staff_id, a.start_time, a.end_time, COALESCE(a.service_type, \'Session\') AS service_type,
           r.full_name AS athlete_name, s.full_name AS specialist_name
    FROM appointments a
    LEFT JOIN registrations r ON r.id = a.registration_id
    LEFT JOIN staff s ON s.staff_id = a.staff_id
    WHERE a.status != \'Cancelled\' AND a.start_time < ? AND a.end_time > ?
');
if ($stmt_app) {
    $stmt_app->bind_param('ss', $slot_end, $slot_start);
    $stmt_app->execute();
    $res_app = $stmt_app->get_result();
    while ($res_app && $row = $res_app->fetch_assoc()) {
        $sid = (int)$row['staff_id'];
        $ongoing[] = [
            'type' => 'appointment',
            'athlete_name' => $row['athlete_name'] ?: 'Athlete',
            'specialist_name' => $row['specialist_name'] ?: 'Specialist',
            'service_type' => $row['service_type'] ?: 'Session',
            'start' => $row['start_time'],
            'end' => $row['end_time'],
        ];
        $busy_map[$sid] = 'Busy (Appointment)';
    }
    $stmt_app->close();
}

$tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($tbl_sa && $tbl_sa->num_rows > 0) {
    $stmt_sa = $conn->prepare('
        SELECT sa.staff_id, sa.session_type, sa.scheduled_date, sa.scheduled_time, sa.status,
               r.full_name AS athlete_name, s.full_name AS specialist_name
        FROM session_allocations sa
        LEFT JOIN registrations r ON r.id = sa.registration_id
        LEFT JOIN staff s ON s.staff_id = sa.staff_id
        WHERE LOWER(COALESCE(sa.status,\'\')) != \'cancelled\'
    ');
    if ($stmt_sa) {
        $stmt_sa->execute();
        $res_sa = $stmt_sa->get_result();
        while ($res_sa && $row = $res_sa->fetch_assoc()) {
            $date = trim((string)($row['scheduled_date'] ?? ''));
            $time = trim((string)($row['scheduled_time'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }
            if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $time)) {
                $time = '09:00:00';
            }
            if (strlen($time) === 5) {
                $time .= ':00';
            }
            $sa_start = $date . ' ' . $time;
            $session_type = strtolower(trim((string)($row['session_type'] ?? 'regular')));
            $mins = $session_type === 'counselling' ? 30 : 45;
            $sa_end = date('Y-m-d H:i:s', strtotime($sa_start . ' +' . $mins . ' minutes'));
            if (strtotime($sa_start) < strtotime($slot_end) && strtotime($sa_end) > strtotime($slot_start)) {
                $sid = (int)$row['staff_id'];
                $ongoing[] = [
                    'type' => $session_type === 'counselling' ? 'counselling' : 'allotted',
                    'athlete_name' => $row['athlete_name'] ?: 'Athlete',
                    'specialist_name' => $row['specialist_name'] ?: 'Specialist',
                    'service_type' => $session_type === 'counselling' ? 'Counselling' : 'Allotted Session',
                    'start' => $sa_start,
                    'end' => $sa_end,
                ];
                $busy_map[$sid] = $session_type === 'counselling' ? 'Busy (Counselling)' : 'Busy (Allotted)';
            }
        }
        $stmt_sa->close();
    }
}

$departments = [];
$dr = $conn->query('SELECT id, name FROM departments ORDER BY name');
if ($dr) {
    while ($d = $dr->fetch_assoc()) {
        $departments[(int)$d['id']] = $d['name'];
    }
}

$specialist_rows = [];
$map_ids = [];
if ($department_id > 0) {
    // Get all staff mapped to this department (either primary or secondary)
    $mq = $conn->query("SELECT user_id FROM user_department_mapping WHERE department_id = $department_id");
    if ($mq) {
        while ($mr = $mq->fetch_assoc()) $map_ids[] = (int)$mr['user_id'];
    }
}

$st = $conn->query("SELECT s.staff_id, s.full_name, u.department_id, u.id AS user_id FROM staff s LEFT JOIN users u ON u.id = s.user_id WHERE s.role IN ('Specialist','Department Head') ORDER BY s.full_name");
if ($st) {
    while ($row = $st->fetch_assoc()) {
        $u_dept_id = (int)($row['department_id'] ?? 0);
        $u_id = (int)($row['user_id'] ?? 0);
        
        if ($department_id > 0) {
            // Include if primary matches OR if user_id is in mapping table for this dept
            if ($u_dept_id !== $department_id && !in_array($u_id, $map_ids, true)) {
                continue;
            }
        }
        $specialist_rows[] = $row;
    }
}

$staff_ids = [];
foreach ($specialist_rows as $r) {
    $staff_ids[] = (int)$r['staff_id'];
}
$timelines = scheduling_get_staff_timelines_batch($conn, $staff_ids, 0);

$specialists = [];
foreach ($specialist_rows as $row) {
    $sid = (int)$row['staff_id'];
    $iv = $timelines[$sid] ?? [];
    $overlap_busy = isset($busy_map[$sid]);
    $on_leave = isset($leave_blocked_ids[$sid]);
    $buf = scheduling_validate_booking_buffers($iv, $slot_s, $slot_e, $buf_sec, 'specialist calendar');
    $buffer_ok = $buf['approved'];
    $is_busy = $overlap_busy || !$buffer_ok || $on_leave;
    $reason = '';
    if ($on_leave) {
        $reason = 'On approved leave (cannot allocate)';
    } elseif ($overlap_busy) {
        $reason = $busy_map[$sid];
    } elseif (!$buffer_ok) {
        $reason = 'Busy — ' . $buf['reason'];
    }
    $disp_dept_id = ($department_id > 0) ? $department_id : (int)($row['department_id'] ?? 0);
    $specialists[] = [
        'staff_id' => $sid,
        'full_name' => $row['full_name'] ?: ('Staff #' . $sid),
        'department_id' => $disp_dept_id,
        'department_name' => $departments[$disp_dept_id] ?? '',
        'is_busy' => $is_busy,
        'busy_reason' => $reason,
        'buffer_rule' => $buffer_ok ? '' : ($buf['rule'] ?? ''),
    ];
}

$available = [];
foreach ($specialists as $s) {
    if (!$s['is_busy']) {
        $available[] = $s;
    }
}

$athlete_status = null;
$athlete_message = '';
if ($registration_id > 0) {
    $ath_iv = scheduling_get_athlete_timeline($conn, $registration_id, 0);
    $ac = scheduling_validate_booking_buffers($ath_iv, $slot_s, $slot_e, $buf_sec, 'athlete calendar');
    $athlete_status = $ac['approved'] ? 'Approved' : 'Rejected';
    $athlete_message = $ac['approved'] ? ('Athlete has no conflicting sessions and meets the ' . $buf_mins_snap . '-minute buffer rule.') : $ac['reason'];
}

$conn->close();

echo json_encode([
    'ok' => true,
    'status' => 'Approved',
    'slot_start' => $slot_start,
    'slot_end' => $slot_end,
    'duration_mins' => $duration_mins,
    'booking_buffer_minutes' => $buf_mins_snap,
    'cancellation_buffer_minutes' => CANCELLATION_BUFFER_MINUTES,
    'ongoing_events' => $ongoing,
    'specialists' => $specialists,
    'available_specialists' => $available,
    'athlete_slot_status' => $athlete_status,
    'athlete_slot_message' => $athlete_message,
]);

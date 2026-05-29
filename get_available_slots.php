<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'slots' => []]);
    exit;
}

$staff_id = (int) ($_GET['staff_id'] ?? $_POST['staff_id'] ?? 0);
$date = trim($_GET['date'] ?? $_POST['date'] ?? '');
$department = trim((string) ($_GET['department'] ?? $_POST['department'] ?? ''));
if ($staff_id <= 0 || $date === '') {
    echo json_encode(['ok' => true, 'slots' => []]);
    exit;
}

// Validate date
$ts = strtotime($date);
if (!$ts || date('Y-m-d', $ts) !== $date) {
    echo json_encode(['ok' => false, 'slots' => []]);
    exit;
}
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'slots' => []]);
    exit;
}

$session_role_slots = function_exists('rbac_session_effective_role')
    ? rbac_session_effective_role()
    : (string)($_SESSION['role'] ?? '');
$privileged_slot_roles = ['Super Admin', 'Admin', 'Frontdesk', 'IT Support', 'Director', 'Department Head'];
$is_privileged_slot_role = in_array($session_role_slots, $privileged_slot_roles, true)
    || (function_exists('rbac_user_is_admin_equivalent') && rbac_user_is_admin_equivalent($session_role_slots));
if (function_exists('rbac_user_is_specialist_equivalent') && rbac_user_is_specialist_equivalent($session_role_slots) && !$is_privileged_slot_role) {
    $own_staff_id = 0;
    $uid_slots = (int)($_SESSION['user_id'] ?? 0);
    if ($uid_slots > 0) {
        $sg = $conn->prepare('SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1');
        if ($sg) {
            $sg->bind_param('i', $uid_slots);
            $sg->execute();
            $sgr = $sg->get_result()->fetch_assoc();
            $sg->close();
            if ($sgr) {
                $own_staff_id = (int)($sgr['staff_id'] ?? 0);
            }
        }
    }
    if ($own_staff_id > 0 && $staff_id !== $own_staff_id) {
        $conn->close();
        echo json_encode(['ok' => false, 'slots' => [], 'message' => 'You can only view your own availability.']);
        exit;
    }
}

require_once __DIR__ . '/includes/scheduling_calendar_availability.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
if (scheduling_calendar_date_blocks_booking($conn, $date) !== null) {
    $conn->close();
    echo json_encode(['ok' => true, 'slots' => []]);
    exit;
}

require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);
if (consultant_leave_is_staff_blocked_on_date($conn, $staff_id, $date)) {
    $conn->close();
    echo json_encode(['ok' => true, 'slots' => []]);
    exit;
}

$booked_times = [];
$esc_date = $conn->real_escape_string($date);

$session_mins = 30;
if ($department !== '') {
    $derived_duration = scheduling_default_duration_for_service($conn, $department);
    if ($derived_duration !== null && $derived_duration > 0) {
        $session_mins = (int) $derived_duration;
    }
}

// 1. Check registrations table (Legacy Allotted)
$has_reg_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'")->num_rows > 0;
$has_reg_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'")->num_rows > 0;
if ($has_reg_date && $has_reg_time) {
    $r = $conn->query("SELECT appointment_time FROM registrations WHERE allotted_staff_id = $staff_id AND appointment_date = '$esc_date' AND COALESCE(appointment_status,'') IN ('Allotted','Extended') AND appointment_time IS NOT NULL");
    if ($r)
        while ($row = $r->fetch_assoc()) {
            $bt = (string) $row['appointment_time'];
            if ($bt !== '') {
                $start_ts = strtotime($date . ' ' . $bt);
                $end_ts = $start_ts + ($session_mins * 60);
                for ($t = $start_ts; $t < $end_ts; $t += 60) {
                    if (date('Y-m-d', $t) === $date) {
                        $booked_times[] = date('H:i', $t);
                    }
                }
            }
        }
}

// 2. Check appointments table (Direct Scheduler Bookings)
$apt_tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
if ($apt_tbl && $apt_tbl->num_rows > 0) {
    $r = $conn->query("SELECT start_time, end_time FROM appointments WHERE staff_id = $staff_id AND status != 'Cancelled' AND (DATE(start_time) = '$esc_date' OR DATE(end_time) = '$esc_date')");
    if ($r)
        while ($row = $r->fetch_assoc()) {
            $sTs = strtotime($row['start_time']);
            $eTs = strtotime($row['end_time']);
            // Mark every minute in the range as booked to block any overlapping slot
            for ($t = $sTs; $t < $eTs; $t += 60) {
                if (date('Y-m-d', $t) === $date)
                    $booked_times[] = date('H:i', $t);
            }
        }
}

// 2b. Check appointment_requests table (Direct/HOD booking windows)
$req_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
if ($req_tbl && $req_tbl->num_rows > 0) {
    $r = $conn->query("SELECT slot_start_time, slot_end_time FROM appointment_requests WHERE assigned_staff_id = $staff_id AND requested_date = '$esc_date' AND COALESCE(status,'') NOT IN ('cancelled','rejected')");
    if ($r)
        while ($row = $r->fetch_assoc()) {
            $start_ts = strtotime($date . ' ' . (string) $row['slot_start_time']);
            $end_ts = strtotime($date . ' ' . (string) $row['slot_end_time']);
            if ($start_ts && $end_ts && $end_ts > $start_ts) {
                for ($t = $start_ts; $t < $end_ts; $t += 60) {
                    if (date('Y-m-d', $t) === $date)
                        $booked_times[] = date('H:i', $t);
                }
            }
        }
}

// 3. Check session_allocations table (HOD Allotted Sessions)
$sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($sa_tbl && $sa_tbl->num_rows > 0) {
    $r = $conn->query("SELECT scheduled_time, session_type FROM session_allocations WHERE staff_id = $staff_id AND scheduled_date = '$esc_date' AND status != 'Cancelled'");
    if ($r)
        while ($row = $r->fetch_assoc()) {
            $st = (string) $row['scheduled_time'];
            if ($st !== '') {
                $h = substr($st, 0, 2);
                $m = substr($st, 3, 2);
                $start_ts = strtotime($date . ' ' . $h . ':' . $m . ':00');
                $stype = strtolower(trim((string)($row['session_type'] ?? 'regular')));
                $mins = $stype === 'counselling' ? 30 : 45;
                $end_ts = $start_ts + ($mins * 60);
                for ($t = $start_ts; $t < $end_ts; $t += 60) {
                    if (date('Y-m-d', $t) === $date)
                        $booked_times[] = date('H:i', $t);
                }
            }
        }
}

// 4. Check scheduler_activities (Meetings, Tasks)
// IMPORTANT: Use user_department_mapping to get ALL departments specialist is assigned to, not just primary
$act_tbl = $conn->query("SHOW TABLES LIKE 'scheduler_activities'");
if ($act_tbl && $act_tbl->num_rows > 0) {
    $dept_ids_for_activities = [];
    $udm_tbl = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($udm_tbl && $udm_tbl->num_rows > 0) {
        $udm_q = $conn->prepare("SELECT department_id FROM user_department_mapping WHERE user_id = (SELECT user_id FROM staff WHERE staff_id = ? LIMIT 1)");
        if ($udm_q) {
            $udm_q->bind_param('i', $staff_id);
            $udm_q->execute();
            $udm_res = $udm_q->get_result();
            while ($udm_row = $udm_res->fetch_assoc()) {
                $dept_ids_for_activities[] = (int)$udm_row['department_id'];
            }
            $udm_q->close();
        }
    }
    
    if (empty($dept_ids_for_activities)) {
        // Fallback: try primary department from users table
        $user_q = $conn->prepare("SELECT u.department_id FROM users u INNER JOIN staff s ON s.user_id = u.id WHERE s.staff_id = ? LIMIT 1");
        if ($user_q) {
            $user_q->bind_param('i', $staff_id);
            $user_q->execute();
            $user_r = $user_q->get_result()->fetch_assoc();
            $user_q->close();
            if ($user_r && (int)$user_r['department_id'] > 0) {
                $dept_ids_for_activities[] = (int)$user_r['department_id'];
            }
        }
    }
    
    if (!empty($dept_ids_for_activities)) {
        $dept_ids_str = implode(',', $dept_ids_for_activities);
        $r = $conn->query("SELECT start_at, end_at FROM scheduler_activities WHERE (staff_id = $staff_id OR (department_id IS NOT NULL AND department_id IN ($dept_ids_str))) AND (DATE(start_at) = '$esc_date' OR DATE(end_at) = '$esc_date')");
    } else {
        $r = $conn->query("SELECT start_at, end_at FROM scheduler_activities WHERE staff_id = $staff_id AND (DATE(start_at) = '$esc_date' OR DATE(end_at) = '$esc_date')");
    }
    
    if ($r)
        while ($row = $r->fetch_assoc()) {
            $sTs = strtotime($row['start_at']);
            $eTs = strtotime($row['end_at']);
            for ($t = $sTs; $t < $eTs; $t += 60) {
                if (date('Y-m-d', $t) === $date)
                    $booked_times[] = date('H:i', $t);
            }
        }
}

// 5. Block slots if a pending/approved extension occupies an extra window
$ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
if ($ext_tbl && $ext_tbl->num_rows > 0) {
    $ext_q = $conn->query("SELECT extended_start, extended_end FROM session_extensions WHERE staff_id = $staff_id AND active_block = 1 AND COALESCE(extension_status,'pending') IN ('pending','approved') AND DATE(extended_start) = '$esc_date'");
    if ($ext_q)
        while ($er = $ext_q->fetch_assoc()) {
            $sTs = strtotime((string) $er['extended_start']);
            $eTs = strtotime((string) $er['extended_end']);
            if ($sTs && $eTs && $eTs > $sTs) {
                for ($t = $sTs; $t < $eTs; $t += 60) {
                    if (date('Y-m-d', $t) === $date)
                        $booked_times[] = date('H:i', $t);
                }
            }
        }
}

$booked_times = array_unique($booked_times);

$allow_override = (
    (string) ($_GET['override_same_day_deadline'] ?? $_POST['override_same_day_deadline'] ?? '') === '1'
    || (string) ($_GET['override_booking_lead_time'] ?? $_POST['override_booking_lead_time'] ?? '') === '1'
);

// When date is today, only show slots that start after current time (with 15 min buffer)
$today = date('Y-m-d');
$is_today = ($date === $today);
$now_hm = $is_today ? date('H:i', strtotime('+15 minutes')) : null;

if ($is_today) {
    // Strict In-Office check for same-day bookings
    if (!$allow_override) {
        $attStmt = $conn->prepare("SELECT a.id FROM specialist_attendance a INNER JOIN staff s ON s.user_id = a.user_id WHERE s.staff_id = ? AND a.attendance_date = ? AND a.start_type = 'in_office' AND a.end_ts IS NULL LIMIT 1");
        if ($attStmt) {
            $attStmt->bind_param("is", $staff_id, $today);
            $attStmt->execute();
            $attRes = $attStmt->get_result();
            if (!$attRes || $attRes->num_rows === 0) {
                $attStmt->close();
                $conn->close();
                echo json_encode(['ok' => true, 'slots' => [], 'in_office_required' => true]);
                exit;
            }
            $attStmt->close();
        }
    }
}

// Default slot logic: department duration + break, 9:00 AM to 7:05 PM
$slots = [];
$break_mins = 5;
if ($department !== '') {
    $b_stmt = $conn->prepare("SELECT break_duration FROM departments WHERE name = ? LIMIT 1");
    if ($b_stmt) {
        $b_stmt->bind_param("s", $department);
        $b_stmt->execute();
        $b_res = $b_stmt->get_result();
        if ($b_res && $br = $b_res->fetch_assoc()) {
            $break_mins = (int)$br['break_duration'];
        }
        $b_stmt->close();
    }
}
$interval_mins = $session_mins + $break_mins;
$start_mins = 9 * 60 + 0;   // 9:00 AM
$end_limit_mins = 19 * 60 + 5; // 7:05 PM
for ($mins = $start_mins; $mins + $session_mins <= $end_limit_mins; $mins += $interval_mins) {
    $h = (int) floor($mins / 60);
    $m = $mins % 60;
    $timeStr = sprintf('%02d:%02d', $h, $m);

    $is_past = ($is_today && $now_hm !== null && $timeStr <= $now_hm);
    if ($is_past && !$allow_override)
        continue;

    // Availability check
    if (in_array($timeStr, $booked_times))
        continue;

    $end_mins = $mins + $session_mins;
    $eh = (int) floor($end_mins / 60);
    $em = $end_mins % 60;
    $end_time_str = sprintf('%02d:%02d', $eh, $em);
    $label = date('g:i A', strtotime($date . ' ' . $timeStr)) . ' - ' . date('g:i A', strtotime($date . ' ' . $end_time_str));

    $slots[] = [
        'time' => $timeStr,
        'label' => $label,
        'is_past' => $is_past
    ];
}
$conn->close();
echo json_encode(['ok' => true, 'slots' => $slots, 'booked_times' => $booked_times]);

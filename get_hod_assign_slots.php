<?php
/**
 * HOD assign slots: gap between offered starts is 10 min (default) or 5 min for Physiotherapy — scheduling rule X−1−10 / X−1−5.
 * Same-day visibility uses BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START (41) unless override_same_day=1.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$date = trim($_GET['date'] ?? '');
$staff_id = (int)($_GET['staff_id'] ?? 0);
$department_id = (int)($_GET['department_id'] ?? 0);

if ($date === '' || $staff_id <= 0 || $department_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing date, staff_id, or department_id']);
    exit;
}

$ts = strtotime($date);
if (!$ts || date('Y-m-d', $ts) !== $date) {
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

// HOD only
$has_hod = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
$stmt = $conn->prepare("SELECT is_hod, department_id FROM users WHERE id = ? AND role = 'Specialist'");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$u || !$has_hod || empty($u['is_hod']) || (int)($u['department_id'] ?? 0) !== $department_id) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Unauthorized or wrong department']);
    exit;
}

// Specialist must be in office on the selected date (for that date we check attendance)
$att_table = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
if (!$att_table || $att_table->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Attendance not configured']);
    exit;
}
$staff_user = $conn->query("SELECT user_id FROM staff WHERE staff_id = " . $staff_id . " LIMIT 1");
if (!$staff_user || $staff_user->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid specialist']);
    exit;
}
$staff_user_id = (int)$staff_user->fetch_assoc()['user_id'];
$att_check = $conn->prepare("SELECT id, start_type FROM specialist_attendance WHERE user_id = ? AND attendance_date = ? AND end_ts IS NULL");
$att_check->bind_param("is", $staff_user_id, $date);
$att_check->execute();
$att_res = $att_check->get_result();
$att_check->close();
if (!$att_res || $att_res->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => true, 'slots' => [], 'message' => 'Specialist has not marked attendance for this date or is not In Office.']);
    exit;
}
$att_row = $att_res->fetch_assoc();
if (($att_row['start_type'] ?? '') !== 'in_office') {
    $conn->close();
    echo json_encode(['ok' => true, 'slots' => [], 'message' => 'Specialist is Out of Office on this date.']);
    exit;
}

// Same-day deadline (align with Central Scheduler): book/assign on or before (start − BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START). HOD can pass override_same_day=1 to list all slots.
$today = date('Y-m-d');
$is_today = ($date === $today);
$override_same_day = isset($_GET['override_same_day']) && (string)$_GET['override_same_day'] === '1';

$client_now = trim($_GET['now'] ?? '');
if ($client_now !== '' && preg_match('/^(\d{1,2}):(\d{2})$/', $client_now, $nm)) {
    $client_now = sprintf('%02d:%02d', (int)$nm[1], (int)$nm[2]);
}
$now_hm = $is_today ? ($client_now !== '' ? $client_now : date('H:i')) : null;
$now_total = null;
if ($is_today && $now_hm !== null && preg_match('/^(\d{2}):(\d{2})$/', $now_hm, $nm2)) {
    $now_total = ((int)$nm2[1] * 60) + (int)$nm2[2];
}

// Department: duration + labels (match central_scheduler inferServiceFromDepartmentName)
$dept = $conn->query("SELECT name FROM departments WHERE id = " . (int)$department_id . " LIMIT 1");
$dept_name = ($dept && $dept->num_rows > 0) ? (string)$dept->fetch_assoc()['name'] : '';
$dn = strtolower($dept_name);
$slot_duration_min = 30;
if ((strpos($dn, 'strength') !== false && strpos($dn, 'conditioning') !== false) || strpos($dn, 's&c') !== false || $dn === 's and c') {
    $slot_duration_min = 60;
} elseif (strpos($dn, 'psych') !== false) {
    $slot_duration_min = 45;
} elseif (strpos($dn, 'biomech') !== false) {
    $slot_duration_min = 60;
}

$gap_min = scheduling_booking_buffer_minutes_for_department_name($dept_name);
$start_day_min = 9 * 60;
$end_day_min = 21 * 60;

$slots = [];
$cur = $start_day_min;
while (true) {
    $slot_end_min = $cur + $slot_duration_min;
    if ($slot_end_min > $end_day_min) {
        break;
    }
    $slot_start = sprintf('%02d:%02d', (int) floor($cur / 60), $cur % 60);
    $slot_end = sprintf('%02d:%02d', (int) floor($slot_end_min / 60), $slot_end_min % 60);

    if ($is_today && !$override_same_day && $now_total !== null) {
        $deadline_min = $cur - (int) BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START;
        if ($now_total > $deadline_min) {
            $cur = $slot_end_min + $gap_min;
            continue;
        }
    }

    $slots[] = [
        'start' => $slot_start,
        'end' => $slot_end,
        'label' => $slot_start . ' – ' . $slot_end,
    ];
    $cur = $slot_end_min + $gap_min;
}

// Booked slots for this specialist on this date (registrations.appointment_date, appointment_time)
$booked = $conn->query("
    SELECT appointment_time FROM registrations
    WHERE allotted_staff_id = " . (int)$staff_id . "
    AND appointment_date = '" . $conn->real_escape_string($date) . "'
    AND appointment_time IS NOT NULL
");
$taken = [];
if ($booked && $booked->num_rows > 0) {
    while ($r = $booked->fetch_assoc()) {
        $tt = $r['appointment_time'];
        if (is_string($tt) && strlen($tt) >= 5) {
            $taken[] = strlen($tt) >= 8 ? $tt : (substr($tt, 0, 5) . ':00');
        } else {
            $taken[] = $tt;
        }
    }
}
$slots = array_values(array_filter($slots, function ($s) use ($taken) {
    $t = strlen($s['start']) === 5 ? $s['start'] . ':00' : $s['start'];
    return !in_array($t, $taken, true);
}));

$conn->close();
echo json_encode(['ok' => true, 'slots' => $slots, 'department' => $dept_name, 'booking_buffer_minutes' => $gap_min]);

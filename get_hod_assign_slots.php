<?php
require_once __DIR__ . '/includes/session_init.php';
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

// When date is today, enforce X-20-1 rule:
// only show slots that start at least 20 minutes from now.
$today = date('Y-m-d');
$is_today = ($date === $today);
$client_now = trim($_GET['now'] ?? '');
if ($client_now !== '' && preg_match('/^(\d{1,2}):(\d{2})$/', $client_now, $nm)) {
    $client_now = sprintf('%02d:%02d', (int)$nm[1], (int)$nm[2]);
}
$now_hm = $is_today ? ($client_now !== '' ? $client_now : date('H:i')) : null;
$cutoff_minutes = null;
if ($is_today && $now_hm !== null && preg_match('/^(\d{2}):(\d{2})$/', $now_hm, $nm2)) {
    $now_total = ((int)$nm2[1] * 60) + (int)$nm2[2];
    $cutoff_minutes = $now_total + 20;
}

// Department slot rules: Strength & Conditioning = 1hr + 5min; others = 30min + 5min. 9:00–19:00
$dept = $conn->query("SELECT name FROM departments WHERE id = " . $department_id . " LIMIT 1");
$dept_name = ($dept && $dept->num_rows > 0) ? $dept->fetch_assoc()['name'] : '';
$is_snc = $dept_name && stripos($dept_name, 'Strength') !== false && stripos($dept_name, 'Conditioning') !== false;
$slot_duration_min = $is_snc ? 60 : 30;
$break_min = 5;
$start = 9 * 60;
$end = 19 * 60;
$slots = [];
$t = $start;
while ($t + $slot_duration_min <= $end) {
    $h1 = floor($t / 60);
    $m1 = $t % 60;
    $slot_start = sprintf('%02d:%02d', $h1, $m1);
    if ($is_today && $cutoff_minutes !== null && $t < $cutoff_minutes) {
        $t += $slot_duration_min + $break_min;
        continue;
    }
    $t += $slot_duration_min;
    $h2 = floor($t / 60);
    $m2 = $t % 60;
    $slot_end = sprintf('%02d:%02d', $h2, $m2);
    $slots[] = ['start' => $slot_start, 'end' => $slot_end, 'label' => $slot_start . ' – ' . $slot_end];
    $t += $break_min;
}

// Booked slots for this specialist on this date (registrations.appointment_date, appointment_time)
$booked = $conn->query("
    SELECT appointment_time FROM registrations
    WHERE allotted_staff_id = " . $staff_id . "
    AND appointment_date = '" . $conn->real_escape_string($date) . "'
    AND appointment_time IS NOT NULL
");
$taken = [];
if ($booked && $booked->num_rows > 0) {
    while ($r = $booked->fetch_assoc()) {
        $tt = $r['appointment_time'];
        if (is_string($tt) && strlen($tt) >= 5) $taken[] = strlen($tt) >= 8 ? $tt : (substr($tt, 0, 5) . ':00');
        else $taken[] = $tt;
    }
}
$slots = array_values(array_filter($slots, function ($s) use ($taken) {
    $t = strlen($s['start']) === 5 ? $s['start'] . ':00' : $s['start'];
    return !in_array($t, $taken);
}));

$conn->close();
echo json_encode(['ok' => true, 'slots' => $slots, 'department' => $dept_name]);
?>

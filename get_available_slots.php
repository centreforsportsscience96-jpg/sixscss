<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'slots' => []]);
    exit;
}

$staff_id = (int) ($_GET['staff_id'] ?? $_POST['staff_id'] ?? 0);
$date = trim($_GET['date'] ?? $_POST['date'] ?? '');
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
if (date('w', $ts) === '0') {
    echo json_encode(['ok' => true, 'slots' => []]);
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

// IT holiday blocks all specialist booking slots.
$h = $conn->prepare("SELECT 1 FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
if ($h) {
    $h->bind_param("s", $date);
    $h->execute();
    $hr = $h->get_result();
    if ($hr && $hr->num_rows > 0) {
        $h->close();
        $conn->close();
        echo json_encode(['ok' => true, 'slots' => []]);
        exit;
    }
    $h->close();
}
require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);
if (consultant_leave_is_staff_blocked_on_date($conn, $staff_id, $date)) {
    $conn->close();
    echo json_encode(['ok' => true, 'slots' => []]);
    exit;
}

// Ensure schedule_blocks exists (table may exist with schedule_date, schedule_hour, staff_id, status)
$tbl = $conn->query("SHOW TABLES LIKE 'schedule_blocks'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->query("CREATE TABLE IF NOT EXISTS schedule_blocks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        staff_id INT NOT NULL,
        schedule_date DATE NOT NULL,
        schedule_hour TIME NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'Available',
        KEY idx_staff_date (staff_id, schedule_date)
    )");
}

// Check if registrations has appointment columns (for excluding already booked)
$has_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'")->num_rows > 0;
$has_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'")->num_rows > 0;
$booked_times = [];
if ($has_date && $has_time) {
    $esc_date = $conn->real_escape_string($date);
    $r = $conn->query("SELECT appointment_time FROM registrations WHERE allotted_staff_id = $staff_id AND appointment_date = '$esc_date' AND COALESCE(appointment_status,'') IN ('Allotted','Extended') AND appointment_time IS NOT NULL");
    if ($r) while ($row = $r->fetch_assoc()) {
        $bt = $row['appointment_time'];
        $booked_times[] = is_string($bt) ? substr($bt, 0, 5) : $bt;
    }
}

// Block slots if a pending/approved extension occupies an extra window for this specialist.
$ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
if ($ext_tbl && $ext_tbl->num_rows > 0) {
    $ext_cols = $conn->query("SHOW COLUMNS FROM session_extensions LIKE 'extension_status'");
    if ($ext_cols && $ext_cols->num_rows > 0) {
        $esc_date = $conn->real_escape_string($date);
        $ext_q = $conn->query("
            SELECT extended_start, extended_end
            FROM session_extensions
            WHERE staff_id = " . (int)$staff_id . "
              AND active_block = 1
              AND COALESCE(extension_status,'pending') IN ('pending','approved')
              AND DATE(extended_start) = '" . $esc_date . "'
        ");
        $ext_ranges = [];
        if ($ext_q) {
            while ($er = $ext_q->fetch_assoc()) {
                $s = strtotime((string)($er['extended_start'] ?? ''));
                $e = strtotime((string)($er['extended_end'] ?? ''));
                if ($s && $e && $e > $s) {
                    $ext_ranges[] = [$s, $e];
                }
            }
        }
        if (!empty($ext_ranges)) {
            $booked_times = array_values(array_unique($booked_times));
            foreach ($ext_ranges as $rg) {
                [$sTs, $eTs] = $rg;
                $cur = $sTs;
                while ($cur < $eTs) {
                    $booked_times[] = date('H:i', $cur);
                    $cur += 60; // mark by minute granularity at slot starts in this app
                }
            }
        }
    }
}

// When date is today, only show slots that start after current time
$today = date('Y-m-d');
$is_today = ($date === $today);
$now_hm = $is_today ? date('H:i') : null;

// Apply same slot logic for every specialist: 30-min session + 5-min break, 9:00 AM to 7:05 PM
$slots = [];
$session_mins = 30;
$break_mins = 5;
$interval_mins = $session_mins + $break_mins; // 35
$start_mins = 9 * 60 + 0;   // 9:00 AM
$end_limit_mins = 19 * 60 + 5; // 7:05 PM (last session must end by this time)
for ($mins = $start_mins; $mins + $session_mins <= $end_limit_mins; $mins += $interval_mins) {
    $h = (int) floor($mins / 60);
    $m = $mins % 60;
    $timeStr = sprintf('%02d:%02d', $h, $m);
    if ($is_today && $now_hm !== null && $timeStr <= $now_hm) continue;
    $end_mins = $mins + $session_mins;
    $eh = (int) floor($end_mins / 60);
    $em = $end_mins % 60;
    $end_time_str = sprintf('%02d:%02d', $eh, $em);
    $label = date('g:i A', strtotime($date . ' ' . $timeStr)) . ' - ' . date('g:i A', strtotime($date . ' ' . $end_time_str));
    if (in_array($timeStr, $booked_times)) continue;
    $slots[] = ['time' => $timeStr, 'label' => $label];
}
$conn->close();

echo json_encode(['ok' => true, 'slots' => $slots]);

<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'counsellors' => []]);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'counsellors' => []]);
    exit;
}

// Ensure specialist_attendance and staff.user_id exist
$tbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => true, 'counsellors' => []]);
    exit;
}
$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) {
    $conn->close();
    echo json_encode(['ok' => true, 'counsellors' => []]);
    exit;
}

$today = date('Y-m-d');
$slot_date = trim($_GET['counselling_date'] ?? $_POST['counselling_date'] ?? '');
$slot_time = trim($_GET['counselling_time'] ?? $_POST['counselling_time'] ?? '');
if ($slot_date === '') $slot_date = $today;
if ($slot_time !== '' && preg_match('/^(\d{1,2}):(\d{2})/', $slot_time, $m)) {
    $slot_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
} else {
    $slot_time = '';
}

// Get all staff who are linked to a Specialist user and are In Office today
$sql = "SELECT st.staff_id, st.full_name AS staff_full_name, u.full_name AS user_full_name, u.username, st.department
        FROM staff st
        INNER JOIN users u ON u.id = st.user_id AND u.role = 'Specialist'
        INNER JOIN specialist_attendance a ON a.user_id = u.id AND a.attendance_date = ? AND a.start_type = 'in_office' AND a.end_ts IS NULL
        ORDER BY st.department ASC, st.full_name ASC";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'counsellors' => []]);
    exit;
}
$stmt->bind_param("s", $today);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();

// If slot date/time provided, exclude staff who are already booked at that slot (allotted session or counselling)
$booked_staff_ids = [];
if ($slot_date !== '' && $slot_time !== '') {
    $esc_date = $conn->real_escape_string($slot_date);
    $esc_time = $conn->real_escape_string($slot_time);
    $bok1 = $conn->query("SELECT allotted_staff_id AS sid FROM registrations WHERE allotted_staff_id IS NOT NULL AND appointment_date = '$esc_date' AND (appointment_time = '$esc_time' OR TIME(appointment_time) = TIME('$esc_time'))");
    if ($bok1 && $bok1->num_rows > 0) {
        while ($b = $bok1->fetch_assoc()) {
            if (!empty($b['sid'])) $booked_staff_ids[(int)$b['sid']] = true;
        }
    }
    $cs_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_date'");
    $has_cs = $cs_col && $cs_col->num_rows > 0;
    if ($has_cs) {
        $bok2 = $conn->query("SELECT counsellor_staff_id AS sid FROM registrations WHERE counsellor_staff_id IS NOT NULL AND counselling_scheduled_date = '$esc_date' AND (counselling_scheduled_time = '$esc_time' OR TIME(counselling_scheduled_time) = TIME('$esc_time'))");
        if ($bok2 && $bok2->num_rows > 0) {
            while ($b = $bok2->fetch_assoc()) {
                if (!empty($b['sid'])) $booked_staff_ids[(int)$b['sid']] = true;
            }
        }
    }
}

$counsellors = [];
while ($row = $result->fetch_assoc()) {
    $staff_id = (int)$row['staff_id'];
    if (isset($booked_staff_ids[$staff_id])) continue;
    $raw_name = trim($row['user_full_name'] ?? '');
    if ($raw_name !== '') {
        $display_name = $raw_name;
    } else {
        $sn = trim($row['staff_full_name'] ?? '');
        $display_name = ($sn !== '' && strpos($sn, '@') === false) ? $sn : null;
    }
    if ($display_name === null || $display_name === '') {
        $un = $row['username'] ?? '';
        $at = strpos($un, '@');
        $display_name = ($at !== false) ? ucfirst(strtolower(substr($un, 0, $at))) : $un;
    }
    if ($display_name === '') $display_name = 'Staff #' . $row['staff_id'];
    $counsellors[] = [
        'staff_id' => (int) $row['staff_id'],
        'full_name' => $display_name,
        'department' => $row['department'] ?? '',
    ];
}

$conn->close();
echo json_encode(['ok' => true, 'counsellors' => $counsellors]);

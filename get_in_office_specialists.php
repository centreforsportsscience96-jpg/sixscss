<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}

$department = trim($_GET['department'] ?? $_POST['department'] ?? '');
if ($department === '') {
    echo json_encode(['ok' => true, 'specialists' => []]);
    exit;
}

// Map UI dropdown to department name (for matching departments.name or staff.department)
$dept_map = [
    'S and C' => 'Strength & Conditioning',
];
$target_department = $dept_map[$department] ?? $department;
$is_specialists_general = ($department === 'Specialists');

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}
require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);
$leave_block_map = [];
if ($slot_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot_date)) {
    foreach (consultant_leave_blocked_staff_ids_on_date($conn, $slot_date) as $lb) {
        $leave_block_map[(int) $lb] = true;
    }
}

// Ensure tables/columns exist
$conn->query("CREATE TABLE IF NOT EXISTS departments (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
$cr = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
if (!$cr || $cr->num_rows === 0) $conn->query("ALTER TABLE users ADD COLUMN department_id INT NULL");
$cr2 = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
if (!$cr2 || $cr2->num_rows === 0) $conn->query("ALTER TABLE users ADD COLUMN is_hod TINYINT(1) NOT NULL DEFAULT 0");
$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) $conn->query("ALTER TABLE staff ADD COLUMN user_id INT NULL DEFAULT NULL");
$cr3 = $conn->query("SHOW COLUMNS FROM users LIKE 'full_name'");
if (!$cr3 || $cr3->num_rows === 0) $conn->query("ALTER TABLE users ADD COLUMN full_name VARCHAR(120) NULL DEFAULT NULL");

$today = date('Y-m-d');
$slot_date = trim($_GET['date'] ?? $_GET['appointment_date'] ?? $_POST['date'] ?? '');
$slot_time = trim($_GET['time'] ?? $_GET['appointment_time'] ?? $_POST['time'] ?? '');
if ($slot_time !== '' && preg_match('/^(\d{1,2}):(\d{2})/', $slot_time, $m)) {
    $slot_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
} else {
    $slot_time = '';
}

// Use selected date for "in office" when it's today or in the past; for future dates use today (no future attendance yet)
$attendance_date = $today;
if ($slot_date !== '' && $slot_date <= $today) {
    $attendance_date = $slot_date;
}

// 1) Get all Specialist / Department Head users who are in office on attendance_date (from specialist_attendance)
$sql = "SELECT u.id AS user_id, u.username, u.full_name, u.department_id, u.is_hod,
               COALESCE(d.name, 'General') AS department_name
        FROM specialist_attendance a
        INNER JOIN users u ON u.id = a.user_id AND (u.role = 'Specialist' OR u.role = 'Department Head')
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE a.attendance_date = ? AND a.start_type = 'in_office' AND a.end_ts IS NULL
        ORDER BY u.is_hod DESC, u.username";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}
$stmt->bind_param("s", $attendance_date);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();

// If slot date/time provided, get staff_id list that are booked at that slot (exclude from list)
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

$specialists = [];
while ($row = $result->fetch_assoc()) {
    $dept_name = trim($row['department_name'] ?? '') ?: 'General';
    // Filter by selected department: "Specialists" = show all in-office; else match department name (HOD only their dept)
    if (!$is_specialists_general && $dept_name !== $target_department) continue;

    $user_id = (int) $row['user_id'];
    $role = !empty($row['is_hod']) ? 'Department Head' : 'Specialist';
    // Prefer name from profile (users.full_name); else friendly name from email (e.g. gayatri@css.com -> Gayatri)
    $raw_name = trim($row['full_name'] ?? '');
    if ($raw_name !== '') {
        $display_name = $raw_name;
    } else {
        $un = $row['username'];
        $at = strpos($un, '@');
        $display_name = ($at !== false) ? ucfirst(strtolower(substr($un, 0, $at))) : $un;
    }

    // 2) Get or create staff row so booking can use staff_id
    $staff_row = $conn->query("SELECT staff_id, full_name, department FROM staff WHERE user_id = $user_id LIMIT 1");
    if ($staff_row && $staff_row->num_rows > 0) {
        $s = $staff_row->fetch_assoc();
        $sid = (int)$s['staff_id'];
        if (isset($booked_staff_ids[$sid])) continue;
        $show_name = trim($s['full_name'] ?? '') !== '' && strpos($s['full_name'], '@') === false ? $s['full_name'] : $display_name;
        if (!isset($leave_block_map[$sid])) {
            $specialists[] = [
                'staff_id' => $sid,
                'full_name' => $show_name,
                'department' => $s['department'],
            ];
        }
        continue;
    }
    // Auto-create staff row for this specialist user (use display name, not email)
    $ins = $conn->prepare("INSERT INTO staff (full_name, role, department, user_id) VALUES (?, ?, ?, ?)");
    if ($ins) {
        $ins->bind_param("sssi", $display_name, $role, $dept_name, $user_id);
        if ($ins->execute()) {
            $staff_id = $conn->insert_id;
            if (isset($booked_staff_ids[$staff_id])) { $ins->close(); continue; }
            $sid = (int) $staff_id;
            if (!isset($leave_block_map[$sid])) {
                $specialists[] = [
                    'staff_id' => $sid,
                    'full_name' => $display_name,
                    'department' => $dept_name,
                ];
            }
        }
        $ins->close();
    }
}

$conn->close();
echo json_encode(['ok' => true, 'specialists' => $specialists]);

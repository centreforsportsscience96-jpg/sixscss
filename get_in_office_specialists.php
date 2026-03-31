<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}

function dept_norm(string $v): string
{
    $v = strtolower(trim($v));
    $v = str_replace('&', ' and ', $v);
    $v = preg_replace('/\s+/', ' ', $v);
    return trim((string) $v);
}

function dept_key(string $v): string
{
    $n = dept_norm($v);
    if ($n === 's and c' || $n === 'strength and conditioning') {
        return 'strength and conditioning';
    }
    if (strpos($n, 'physio') !== false) {
        return 'physiotherapy';
    }
    if (strpos($n, 'psych') !== false) {
        return 'psychology';
    }
    if (strpos($n, 'biomech') !== false) {
        return 'biomechanics';
    }
    return $n;
}

$department = trim($_GET['department'] ?? $_POST['department'] ?? '');
$department_id = (int)($_GET['department_id'] ?? $_POST['department_id'] ?? 0);
if ($department === '' && $department_id <= 0) {
    echo json_encode(['ok' => true, 'specialists' => []]);
    exit;
}

$slot_date = trim($_GET['date'] ?? $_GET['appointment_date'] ?? $_POST['date'] ?? '');
$slot_time = trim($_GET['time'] ?? $_GET['appointment_time'] ?? $_POST['time'] ?? '');
$include_all = (string)($_GET['include_all'] ?? $_POST['include_all'] ?? '') === '1';
if ($slot_time !== '' && preg_match('/^(\d{1,2}):(\d{2})/', $slot_time, $m)) {
    $slot_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
}
else {
    $slot_time = '';
}

$target_key = dept_key($department);

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}

require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);

if ($department_id > 0 && $target_key === '') {
    $deptStmt = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
    if ($deptStmt) {
        $deptStmt->bind_param('i', $department_id);
        $deptStmt->execute();
        $dRes = $deptStmt->get_result();
        if ($dRes && ($dRow = $dRes->fetch_assoc())) {
            $department = trim((string)($dRow['name'] ?? ''));
            $target_key = dept_key($department);
        }
        $deptStmt->close();
    }
}

// Sunday / IT-holiday: no specialist available for booking.
$_day_closed_reason = '';
if ($slot_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot_date)) {
    $dow = (int) date('w', strtotime($slot_date));
    if ($dow === 0) {
        $_day_closed_reason = 'Sunday';
    }
    if ($_day_closed_reason === '') {
        $conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
            holiday_date DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_holiday_date (holiday_date)
        )");
        $hStmt = $conn->prepare("SELECT 1 FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
        if ($hStmt) {
            $hStmt->bind_param('s', $slot_date);
            $hStmt->execute();
            $hRes = $hStmt->get_result();
            $isHoliday = ($hRes && $hRes->num_rows > 0);
            $hStmt->close();
            if ($isHoliday) {
                $_day_closed_reason = 'IT declared holiday';
            }
        }
    }
    if ($_day_closed_reason !== '' && !$include_all) {
            $conn->close();
            echo json_encode(['ok' => true, 'specialists' => []]);
            exit;
    }
}

$leave_block_map = [];
if ($slot_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot_date)) {
    foreach (consultant_leave_blocked_staff_ids_on_date($conn, $slot_date) as $sid) {
        $leave_block_map[(int) $sid] = true;
    }
}

$booked_staff_ids = [];
if ($slot_date !== '' && $slot_time !== '') {
    $esc_date = $conn->real_escape_string($slot_date);
    $esc_time = $conn->real_escape_string($slot_time);
    $q1 = $conn->query("SELECT allotted_staff_id AS sid
        FROM registrations
        WHERE allotted_staff_id IS NOT NULL
          AND appointment_date = '$esc_date'
          AND (appointment_time = '$esc_time' OR TIME(appointment_time) = TIME('$esc_time'))
          AND COALESCE(appointment_status,'') = 'Allotted'");
    if ($q1) {
        while ($r = $q1->fetch_assoc()) {
            $sid = (int)($r['sid'] ?? 0);
            if ($sid > 0) $booked_staff_ids[$sid] = true;
        }
    }
    $q2 = $conn->query("SELECT staff_id AS sid FROM session_allocations WHERE scheduled_date = '$esc_date' AND (scheduled_time = '$esc_time' OR TIME(scheduled_time) = TIME('$esc_time'))");
    if ($q2) {
        while ($r = $q2->fetch_assoc()) {
            $sid = (int)($r['sid'] ?? 0);
            if ($sid > 0) $booked_staff_ids[$sid] = true;
        }
    }
}

$sql = "SELECT
            s.staff_id,
            COALESCE(NULLIF(TRIM(s.full_name), ''), NULLIF(TRIM(u.full_name), ''), u.username, CONCAT('Staff #', s.staff_id)) AS full_name,
            COALESCE(NULLIF(TRIM(s.department), ''), COALESCE(d.name, ''), 'General') AS department_name,
            COALESCE(u.department_id, 0) AS department_id,
            LOWER(TRIM(COALESCE(u.role, s.role, ''))) AS role_name
        FROM staff s
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE 1=1
        ORDER BY full_name";
$res = $conn->query($sql);
if (!$res) {
    $conn->close();
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}

$specialists = [];
while ($row = $res->fetch_assoc()) {
    $sid = (int)($row['staff_id'] ?? 0);
    if ($sid <= 0) continue;
    $role_name = strtolower(trim((string)($row['role_name'] ?? '')));
    if (!in_array($role_name, ['specialist', 'centre head', 'department head'], true)) {
        continue;
    }

    $row_dept_id = (int)($row['department_id'] ?? 0);
    $row_dept_name = (string)($row['department_name'] ?? '');
    $row_dept_key = dept_key($row_dept_name);
    if ($department_id > 0) {
        $same_id = ($row_dept_id > 0 && $row_dept_id === $department_id);
        $same_name = ($target_key !== '' && $row_dept_key !== '' && $row_dept_key === $target_key);
        if (!$same_id && !$same_name) continue;
    } elseif ($target_key !== '' && $department !== 'Specialists') {
        if ($row_dept_key !== $target_key) continue;
    }

    $available = true;
    $reason = '';
    if ($_day_closed_reason !== '') {
        $available = false;
        $reason = $_day_closed_reason;
    } elseif (isset($leave_block_map[$sid])) {
        $available = false;
        $reason = 'On leave';
    } elseif (isset($booked_staff_ids[$sid])) {
        $available = false;
        $reason = 'Already booked in this slot';
    }
    if (!$include_all && !$available) continue;

    $specialists[] = [
        'staff_id' => $sid,
        'full_name' => (string)($row['full_name'] ?? ('Staff #' . $sid)),
        'department' => $row_dept_name !== '' ? $row_dept_name : 'General',
        'available' => $available,
        'availability_message' => $available ? 'Available' : $reason,
    ];
}

$conn->close();
echo json_encode(['ok' => true, 'specialists' => $specialists]);

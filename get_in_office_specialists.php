<?php
session_start();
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

// Map UI label to staff.department value(s)
$dept_map = [
    'S and C' => 'Strength & Conditioning',
];
$staff_department = $dept_map[$department] ?? $department;
// "Specialists" can match department General or Specialists
$specialists_dept_match = ($department === 'Specialists');

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}

// Ensure staff has user_id column (for linking to specialist_attendance)
$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE staff ADD COLUMN user_id INT NULL DEFAULT NULL");
}

// In-office = specialist_attendance today, start_type in_office, end_ts IS NULL
// Get staff in this department who are in office today
$today = date('Y-m-d');
if ($specialists_dept_match) {
    $sql = "SELECT s.staff_id, s.full_name, s.department
            FROM staff s
            INNER JOIN specialist_attendance a ON a.user_id = s.user_id
              AND a.attendance_date = ?
              AND a.start_type = 'in_office'
              AND a.end_ts IS NULL
            WHERE TRIM(COALESCE(s.department,'')) IN ('Specialists', 'General')
            ORDER BY s.full_name";
    $stmt = $conn->prepare($sql);
    if ($stmt) $stmt->bind_param("s", $today);
} else {
    $sql = "SELECT s.staff_id, s.full_name, s.department
            FROM staff s
            INNER JOIN specialist_attendance a ON a.user_id = s.user_id
              AND a.attendance_date = ?
              AND a.start_type = 'in_office'
              AND a.end_ts IS NULL
            WHERE TRIM(COALESCE(s.department,'')) = ?
            ORDER BY s.full_name";
    $stmt = $conn->prepare($sql);
    if ($stmt) $stmt->bind_param("ss", $today, $staff_department);
}
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'specialists' => []]);
    exit;
}
$stmt->execute();
$result = $stmt->get_result();
$specialists = [];
while ($row = $result->fetch_assoc()) {
    $specialists[] = [
        'staff_id' => (int) $row['staff_id'],
        'full_name' => $row['full_name'],
        'department' => $row['department'],
    ];
}
$stmt->close();
$conn->close();

echo json_encode(['ok' => true, 'specialists' => $specialists]);

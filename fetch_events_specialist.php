<?php
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    echo json_encode([]);
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode([]);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode([]);
    exit;
}

// Ensure staff table has user_id column so we can link staff to login user
$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE staff ADD COLUMN user_id INT NULL DEFAULT NULL AFTER staff_id");
}

$events = [];

// Fetch schedule blocks only for the logged-in specialist (staff linked to this user_id)
$sql = "SELECT sb.schedule_date, sb.schedule_hour, sb.status, s.full_name, s.role 
        FROM schedule_blocks sb 
        JOIN staff s ON sb.staff_id = s.staff_id 
        WHERE s.user_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    echo json_encode([]);
    exit;
}
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $start_datetime = $row['schedule_date'] . 'T' . $row['schedule_hour'];
        $end_datetime = date('Y-m-d\TH:i:s', strtotime($start_datetime . ' +1 hour'));

        $color = '#16a34a'; // Green for Available
        if ($row['status'] == 'Blocked') {
            $color = '#2563eb'; // Blue for blocked specialist time
        }

        $events[] = [
            'title' => $row['full_name'] . ' (' . $row['status'] . ')',
            'start' => $start_datetime,
            'end' => $end_datetime,
            'backgroundColor' => $color,
            'borderColor' => $color
        ];
    }
}

echo json_encode($events);
$conn->close();

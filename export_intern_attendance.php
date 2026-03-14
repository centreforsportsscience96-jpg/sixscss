<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header('Location: login.html');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Location: specialist_interns.php?error=1');
    exit;
}

$check = $conn->query("SHOW TABLES LIKE 'intern_attendance'");
if (!$check || $check->num_rows === 0) {
    $conn->close();
    header('Location: specialist_interns.php?error=2');
    exit;
}

$type = isset($_GET['type']) ? trim($_GET['type']) : 'today';
if (!in_array($type, ['today', 'overall'], true)) {
    $type = 'today';
}

if ($type === 'today') {
    $date = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($_GET['date'])) ? trim($_GET['date']) : date('Y-m-d');
    $sql = "SELECT a.attendance_date AS Date, r.full_name AS InternName, r.batch_code AS BatchCode, r.college AS College, COALESCE(a.status,'present') AS Status, a.marked_at AS MarkedAt
            FROM intern_attendance a
            JOIN registrations r ON r.id = a.registration_id AND LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
            WHERE a.attendance_date = ?
            ORDER BY r.full_name";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();

    $filename = 'intern_attendance_' . $date . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Intern Name', 'Batch Code', 'College', 'Status', 'Marked At']);
    if ($res && $res->num_rows > 0) {
        while ($row = $res->fetch_assoc()) {
            fputcsv($out, [
                $row['Date'],
                $row['InternName'],
                $row['BatchCode'] ?? '',
                $row['College'] ?? '',
                $row['Status'],
                $row['MarkedAt']
            ]);
        }
    }
    fclose($out);
    $conn->close();
    exit;
}

// type === 'overall': pivot format — Name, then one column per date (dd/mm/yyyy), value = Present/Absent
$dates_result = $conn->query("SELECT DISTINCT attendance_date FROM intern_attendance ORDER BY attendance_date ASC");
$dates = [];
if ($dates_result && $dates_result->num_rows > 0) {
    while ($r = $dates_result->fetch_assoc()) {
        $dates[] = $r['attendance_date'];
    }
}

$interns_result = $conn->query("SELECT id, full_name FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' ORDER BY batch_number ASC, full_name");
$interns = [];
if ($interns_result && $interns_result->num_rows > 0) {
    while ($r = $interns_result->fetch_assoc()) {
        $interns[] = ['id' => (int)$r['id'], 'full_name' => $r['full_name']];
    }
}

$attendance_map = [];
if (count($dates) > 0 && count($interns) > 0) {
    $ids = array_map(function ($i) { return $i['id']; }, $interns);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT registration_id, attendance_date, COALESCE(status,'present') AS status FROM intern_attendance WHERE registration_id IN ($placeholders) ORDER BY registration_id, attendance_date";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rid = (int)$row['registration_id'];
        $d = $row['attendance_date'];
        if (!isset($attendance_map[$rid])) $attendance_map[$rid] = [];
        $attendance_map[$rid][$d] = $row['status'];
    }
    $stmt->close();
}

$conn->close();

$filename = 'intern_attendance_overall_' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
$out = fopen('php://output', 'w');

$header = ['Name'];
foreach ($dates as $d) {
    $header[] = date('d/m/Y', strtotime($d));
}
fputcsv($out, $header);

foreach ($interns as $intern) {
    $row = [$intern['full_name']];
    $rid = $intern['id'];
    foreach ($dates as $d) {
        $row[] = isset($attendance_map[$rid][$d]) ? $attendance_map[$rid][$d] : '';
    }
    fputcsv($out, $row);
}

fclose($out);
exit;

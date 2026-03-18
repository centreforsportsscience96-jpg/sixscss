<?php
/**
 * CSV export of Admin/Staff attendance for a date (opens in Excel).
 */
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !in_array($role, ['IT Support', 'Super Admin'], true)) {
    header('HTTP/1.1 403 Forbidden');
    exit('Forbidden');
}

$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('Database error');
}
$conn->query("SET time_zone = '+05:30'");
$tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
$has_table = ($tbl && $tbl->num_rows > 0);

$list = [];
if ($has_table) {
$sql = "SELECT u.id AS user_id, u.role, COALESCE(u.full_name, u.username) AS staff_name,
        sa.attendance_date, sa.start_ts, sa.end_ts, sa.status
        FROM users u
        LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = ?
        WHERE u.role IN ('Admin', 'Frontdesk', 'Specialist', 'Department Head')
        ORDER BY FIELD(u.role, 'Admin', 'Frontdesk', 'Department Head', 'Specialist'), staff_name";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("s", $date_filter);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        if ($row['status'] === null) {
            $row['status'] = 'Absent';
        }
        $list[] = $row;
    }
    $stmt->close();
}
}
$conn->close();

$filename = 'staff_attendance_' . $date_filter . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
// UTF-8 BOM for Excel
fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

fputcsv($out, ['Staff Name', 'Role', 'Date', 'Start Time', 'End Time', 'Status']);

foreach ($list as $r) {
    $date_disp = date('M j, Y', strtotime($date_filter));
    $start = '';
    if (!empty($r['start_ts'])) {
        $start = date('g:i A', strtotime($r['start_ts']));
    }
    $end = '';
    $end_ts = isset($r['end_ts']) ? trim((string)$r['end_ts']) : '';
    if ($end_ts !== '' && strtotime($end_ts) !== false) {
        $end = date('g:i A', strtotime($end_ts));
    }
    fputcsv($out, [
        $r['staff_name'] ?? '',
        $r['role'] ?? '',
        $date_disp,
        $start,
        $end,
        $r['status'] ?? '',
    ]);
}
fclose($out);
exit;

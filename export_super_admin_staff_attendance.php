<?php
/**
 * CSV export — Super Admin Staff Attendance (same scope as super_admin_staff_attendance.php).
 */
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Super Admin') {
    header('HTTP/1.1 403 Forbidden');
    exit('Forbidden');
}

$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('Database error');
}
$conn->query("SET time_zone = '+05:30'");

$tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
$has_table = ($tbl && $tbl->num_rows > 0);

$list = [];
if ($has_table) {
    $sql = "SELECT t.user_id,
            COALESCE(CASE WHEN sa.role IN ('Admin','Specialist','IT Support') THEN sa.role ELSE NULL END, t.role) AS role,
            t.staff_name,
            sa.start_ts, sa.end_ts, sa.status
            FROM (
                SELECT u2.id AS user_id,
                       COALESCE(u2.full_name, u2.username) AS staff_name,
                       LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) AS role_clean,
                       CASE
                           WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE 'super%' THEN NULL
                           WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%admin%' THEN 'Admin'
                           WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%it%' THEN 'IT Support'
                           WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%specialist%' THEN 'Specialist'
                           WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%frontdesk%' THEN 'Specialist'
                           WHEN (LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%department%' AND LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%head%') THEN 'Specialist'
                           ELSE NULL
                       END AS role
                FROM users u2
            ) t
            LEFT JOIN staff_attendance sa
                ON sa.user_id = t.user_id AND sa.attendance_date = ?
            WHERE COALESCE(CASE WHEN sa.role IN ('Admin','Specialist','IT Support') THEN sa.role ELSE NULL END, t.role) IN ('Admin','Specialist','IT Support')
            ORDER BY FIELD(COALESCE(CASE WHEN sa.role IN ('Admin','Specialist','IT Support') THEN sa.role ELSE NULL END, t.role), 'Admin','Specialist','IT Support'), t.staff_name";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $date_filter);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            // Role already mapped to canonical categories in SQL.
            if ($row['status'] === null) {
                $row['status'] = 'Absent';
            }
            $list[] = $row;
        }
        $stmt->close();
    }
}

require_once __DIR__ . '/includes/super_admin_staff_out_in_helper.php';
$out_in_map = super_admin_fetch_out_in_map($conn, $list, $date_filter);
$conn->close(); // map includes start_of_day for Start Time column

$filename = 'staff_attendance_super_admin_' . $date_filter . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

fputcsv($out, ['Staff Name', 'Role', 'Date', 'Start Time', 'Out Office', 'In Office', 'End Time', 'Status']);

$date_disp = date('M j, Y', strtotime($date_filter));
foreach ($list as $r) {
    $uid = (int)($r['user_id'] ?? 0);
    $oi = $out_in_map[$uid] ?? ['out_office' => '', 'in_office' => '', 'start_of_day' => ''];
    $role_disp = ($r['role'] ?? '') === 'IT Support' ? 'IT Control' : ($r['role'] ?? '');
    $start = super_admin_display_start_time($r, $oi);
    $end = '';
    $end_ts = isset($r['end_ts']) ? trim((string)$r['end_ts']) : '';
    if ($end_ts !== '' && strtotime($end_ts) !== false) {
        $end = date('g:i A', strtotime($end_ts));
    }
    fputcsv($out, [
        $r['staff_name'] ?? '',
        $role_disp,
        $date_disp,
        $start,
        $oi['out_office'],
        $oi['in_office'],
        $end,
        $r['status'] ?? '',
    ]);
}
fclose($out);
exit;

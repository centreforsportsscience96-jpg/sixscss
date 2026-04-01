<?php
/**
 * CSV export — Super Admin Staff Attendance (same scope as super_admin_staff_attendance.php).
 */
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || !in_array(rbac_session_effective_role(), ['Super Admin', 'Director'], true)) {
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
    // Match role-handling pattern used in `it_staff_attendance.php`,
    // then normalize roles to what the super-admin helper expects.
    $sql = "SELECT u.id AS user_id, u.role, COALESCE(u.full_name, u.username) AS staff_name,
            sa.attendance_date, sa.start_ts, sa.end_ts, sa.status
            FROM users u
            LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = ?
            WHERE TRIM(u.role) IN ('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'IT Support', 'Super Admin', 'IT')
            ORDER BY FIELD(TRIM(u.role), 'Admin', 'IT Support', 'Specialist', 'Frontdesk', 'Department Head', 'Super Admin', 'IT'), staff_name";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $date_filter);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $role = (string)($row['role'] ?? '');
            if ($role === 'Super Admin') {
                continue;
            }
            if ($role === 'Frontdesk' || $role === 'Department Head') {
                $role = 'Specialist';
            } elseif ($role === 'IT') {
                $role = 'IT Support';
            }
            if (!in_array($role, ['Admin', 'Specialist', 'IT Support'], true)) {
                continue;
            }
            $row['role'] = $role;
            if ($row['status'] === null) $row['status'] = 'Absent';
            $list[] = $row;
        }
        $stmt->close();
    }
}

// Sort the list by Role (Admin -> Specialist -> IT Support)
usort($list, function($a, $b) {
    $order = ['Admin' => 1, 'Specialist' => 2, 'IT Support' => 3];
    $weightA = $order[$a['role']] ?? 4;
    $weightB = $order[$b['role']] ?? 4;
    if ($weightA === $weightB) {
        return strcmp($a['staff_name'], $b['staff_name']);
    }
    return $weightA <=> $weightB;
});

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

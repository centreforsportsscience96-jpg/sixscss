<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
$conn->query("SET time_zone = '+05:30'");

$sql = "SELECT u.id AS user_id, u.full_name, sa.start_ts AS sa_start, spa.start_ts AS spa_start,
    COALESCE((SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1), u.role) AS role
    FROM users u
    LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = '2026-07-06'
    LEFT JOIN specialist_attendance spa ON spa.user_id = u.id AND spa.attendance_date = '2026-07-06'
    WHERE u.id IN (119, 120, 121, 118, 1, 6)
";
$r = $conn->query($sql);
while($row = $r->fetch_assoc()) {
    print_r($row);
}

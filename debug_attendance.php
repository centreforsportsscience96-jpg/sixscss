<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
$conn->query("SET time_zone = '+05:30'");

echo "SPECIALIST ATTENDANCE LOG (latest 5):\n";
$r = $conn->query("SELECT * FROM specialist_attendance_log ORDER BY id DESC LIMIT 5");
while($row = $r->fetch_assoc()) {
    print_r($row);
}

echo "\nSTAFF ATTENDANCE LOG (latest 5):\n";
$r = $conn->query("SELECT * FROM staff_attendance_log ORDER BY id DESC LIMIT 5");
while($row = $r->fetch_assoc()) {
    print_r($row);
}

<?php
require_once __DIR__ . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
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

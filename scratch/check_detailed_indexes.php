<?php
require_once dirname(__DIR__) . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
$res = $conn->query("SHOW INDEX FROM staff_attendance");
while($row = $res->fetch_assoc()) {
    print_r($row);
}
$res2 = $conn->query("SHOW INDEX FROM consultant_leave_applications");
while($row = $res2->fetch_assoc()) {
    print_r($row);
}
?>

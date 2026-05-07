<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
$res = $conn->query("SHOW INDEX FROM staff_attendance");
while($row = $res->fetch_assoc()) {
    print_r($row);
}
$res2 = $conn->query("SHOW INDEX FROM consultant_leave_applications");
while($row = $res2->fetch_assoc()) {
    print_r($row);
}
?>

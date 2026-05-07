<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
$res = $conn->query("SHOW TRIGGERS");
while($row = $res->fetch_assoc()) {
    print_r($row);
}
?>

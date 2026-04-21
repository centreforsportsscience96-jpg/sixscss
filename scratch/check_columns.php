<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) die("Connection failed");

$res = $conn->query("SHOW COLUMNS FROM biomech_runner_assessments");
while ($row = $res->fetch_assoc()) {
    print_r($row);
}
$conn->close();
?>

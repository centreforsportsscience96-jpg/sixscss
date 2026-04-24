<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) die("Conn failed");

echo "USERS:\n";
$res = $conn->query("SELECT id, username, role, department_id FROM users WHERE active = 1 LIMIT 20");
while($row = $res->fetch_assoc()) {
    print_r($row);
}

echo "\nMAPPINGS:\n";
$res = $conn->query("SELECT * FROM user_department_mapping LIMIT 20");
while($row = $res->fetch_assoc()) {
    print_r($row);
}

echo "\nDEPARTMENTS:\n";
$res = $conn->query("SELECT * FROM departments");
while($row = $res->fetch_assoc()) {
    print_r($row);
}
?>

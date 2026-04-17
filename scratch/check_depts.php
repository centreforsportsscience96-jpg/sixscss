<?php
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

$res = $conn->query("DESCRIBE departments");
echo "Table Structure:\n";
while($row = $res->fetch_assoc()) {
    print_r($row);
}

$res = $conn->query("SELECT * FROM departments");
echo "\nDepartments:\n";
while($row = $res->fetch_assoc()) {
    print_r($row);
}

$conn->close();
?>

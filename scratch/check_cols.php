<?php
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }
$result = $conn->query("SHOW COLUMNS FROM registrations");
while($row = $result->fetch_assoc()) {
    print_r($row);
}
$conn->close();
?>

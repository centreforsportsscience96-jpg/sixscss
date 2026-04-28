<?php
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

$res = $conn->query("SELECT u.id, u.username, u.role, p.email, p.full_name FROM users u LEFT JOIN user_profiles p ON u.id = p.user_id WHERE u.role = 'Director'");
while ($row = $res->fetch_assoc()) {
    print_r($row);
}
$conn->close();
?>

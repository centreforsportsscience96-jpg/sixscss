<?php
require_once __DIR__ . '/config/db.php';
$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

$res = $conn->query("SELECT u.id, u.username, u.role, p.email, p.full_name FROM users u LEFT JOIN user_profiles p ON u.id = p.user_id WHERE u.role = 'Director'");
while ($row = $res->fetch_assoc()) {
    print_r($row);
}
$conn->close();
?>

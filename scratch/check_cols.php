<?php
require_once dirname(__DIR__) . '/config/db.php';
$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }
$result = $conn->query("SHOW COLUMNS FROM registrations");
while($row = $result->fetch_assoc()) {
    print_r($row);
}
$conn->close();
?>

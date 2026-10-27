<?php
require_once dirname(__DIR__) . '/config/db.php';
$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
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

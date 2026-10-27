<?php
require_once dirname(__DIR__) . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) die("Connection failed");

$res = $conn->query("SHOW COLUMNS FROM biomech_runner_assessments");
while ($row = $res->fetch_assoc()) {
    print_r($row);
}
$conn->close();
?>

<?php
require_once dirname(__DIR__) . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
$res = $conn->query("SHOW TRIGGERS");
while($row = $res->fetch_assoc()) {
    print_r($row);
}
?>

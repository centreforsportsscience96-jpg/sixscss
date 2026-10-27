<?php
require_once dirname(__DIR__) . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$tables = ['registrations', 'appointments', 'session_allocations', 'patient_packages'];
foreach ($tables as $t) {
    $res = $conn->query("SHOW CREATE TABLE `$t`");
    if ($res) {
        $row = $res->fetch_row();
        echo $row[1] . ";\n\n";
    } else {
        echo "Table `$t` does not exist.\n\n";
    }
}

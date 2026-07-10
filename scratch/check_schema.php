<?php
$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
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

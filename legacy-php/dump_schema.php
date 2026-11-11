<?php
require_once __DIR__ . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$tables = [];
$res = $conn->query("SHOW TABLES");
while ($row = $res->fetch_row()) {
    $tables[] = $row[0];
}

$schema = "";
foreach ($tables as $t) {
    if (in_array($t, ['users', 'registrations', 'patient_packages', 'snc_session_reports', 'physio_session_reports', 'biomech_session_reports'])) {
        $res = $conn->query("SHOW CREATE TABLE `$t`");
        $row = $res->fetch_row();
        $schema .= $row[1] . ";\n\n";
    }
}

file_put_contents('schema_dump.txt', $schema);
echo "Done";

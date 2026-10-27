<?php
require_once dirname(__DIR__) . '/config/db.php';
$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
$conn = new mysqli($servername, $username, $password, $dbname);

function desc($conn, $tbl) {
    echo "--- $tbl ---\n";
    $res = $conn->query("DESCRIBE $tbl");
    if ($res) {
        while($row = $res->fetch_assoc()) {
            echo $row['Field'] . " (" . $row['Type'] . ")\n";
        }
    } else {
        echo "Table $tbl not found.\n";
    }
}

desc($conn, 'users');
desc($conn, 'staff');
$conn->close();

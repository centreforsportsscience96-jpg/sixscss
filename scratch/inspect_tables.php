<?php
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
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

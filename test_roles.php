<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$result = $conn->query("SELECT DISTINCT role FROM users");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo "'" . $row['role'] . "'\n";
    }
} else {
    echo "Query failed: " . $conn->error;
}
$conn->close();
?>

<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error)
    die("Database connection failed.");

$res = $conn->query("SELECT DISTINCT category FROM registrations");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo "Category: " . $row['category'] . "\n";
    }
} else {
    echo "Query failed: " . $conn->error . "\n";
}
?>
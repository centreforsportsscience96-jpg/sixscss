<?php
require_once dirname(__DIR__) . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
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
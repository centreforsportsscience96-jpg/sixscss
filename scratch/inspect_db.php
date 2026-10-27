<?php
require_once dirname(__DIR__) . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) die($conn->connect_error);

echo "Departments:\n";
$res = $conn->query("SELECT id, name FROM departments");
while ($row = $res->fetch_assoc()) {
    echo $row['id'] . ": " . $row['name'] . "\n";
}

echo "\nRoles:\n";
$res = $conn->query("SELECT DISTINCT role FROM users");
while ($row = $res->fetch_assoc()) {
    echo $row['role'] . "\n";
}

$conn->close();
?>

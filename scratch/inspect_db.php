<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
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

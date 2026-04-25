<?php
require_once __DIR__ . '/../includes/session_init.php';
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);

echo "--- system_messages table ---\n";
$res = $conn->query("SELECT * FROM system_messages LIMIT 20");
while($row = $res->fetch_assoc()) {
    print_r($row);
}

echo "\n--- users table (some staff) ---\n";
$res = $conn->query("SELECT id, username, role, department_id FROM users WHERE role IN ('Super Admin', 'Admin', 'Director', 'Specialist') LIMIT 10");
while($row = $res->fetch_assoc()) {
    print_r($row);
}

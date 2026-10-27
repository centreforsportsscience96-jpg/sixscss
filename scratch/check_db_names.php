<?php
require_once dirname(__DIR__) . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    die("Connect error: " . $conn->connect_error);
}

echo "=== USER_PROFILES ===\n";
$res = $conn->query("SELECT user_id, full_name, email FROM user_profiles");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        print_r($row);
    }
}

echo "\n=== USERS ===\n";
$res = $conn->query("SELECT id, username, full_name, email, role FROM users LIMIT 20");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        print_r($row);
    }
}

echo "\n=== STAFF ===\n";
$res = $conn->query("SELECT staff_id, user_id, name, email FROM staff LIMIT 20");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        print_r($row);
    }
}

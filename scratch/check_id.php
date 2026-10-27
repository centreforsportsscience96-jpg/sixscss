<?php
require_once dirname(__DIR__) . '/config/db.php';
$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

$profile_id = 287;
$stmt = $conn->prepare("SELECT id FROM registrations WHERE id = ?");
$stmt->bind_param("i", $profile_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo "ID $profile_id EXISTS in registrations table.\n";
} else {
    echo "ID $profile_id DOES NOT EXIST in registrations table.\n";
    
    // Check if it exists in another table maybe?
    // Let's see what tables are there.
    $res = $conn->query("SHOW TABLES");
    echo "Tables in database:\n";
    while($row = $res->fetch_row()) {
        echo "- " . $row[0] . "\n";
    }
}
$conn->close();
?>

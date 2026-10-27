<?php
require_once dirname(__DIR__) . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$res = $conn->query("SHOW TABLES LIKE 'biomech_runner_assessments'");
if ($res->num_rows === 0) {
    echo "Table biomech_runner_assessments does not exist.\n";
} else {
    echo "Table biomech_runner_assessments exists.\n";
    $res = $conn->query("DESCRIBE biomech_runner_assessments");
    while ($row = $res->fetch_assoc()) {
        print_r($row);
    }
}
$conn->close();
?>

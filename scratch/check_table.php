<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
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

<?php
$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
$res = $conn->query("DESCRIBE registrations");
while ($row = $res->fetch_assoc()) {
    if ($row['Field'] === 'appointment_status') {
        print_r($row);
    }
}

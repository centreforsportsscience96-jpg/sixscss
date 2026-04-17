<?php
/**
 * Public API: returns list of registered coaches for register.html.
 * No auth required so the athlete registration form can populate coach details.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['coaches' => []]);
    exit;
}

$has_table = false;
$chk = $conn->query("SHOW TABLES LIKE 'coach_registrations'");
if ($chk && $chk->num_rows > 0) {
    $has_table = true;
}

$coaches = [];
if ($has_table) {
    $sql = "
        SELECT
            id,
            TRIM(CONCAT(COALESCE(first_name,''), ' ', COALESCE(middle_name,''), ' ', COALESCE(last_name,''))) AS coach_name,
            COALESCE(phone_number,'') AS phone_number,
            COALESCE(email,'') AS email
        FROM coach_registrations
        ORDER BY coach_name ASC, id DESC
    ";
    $res = $conn->query($sql);
    if ($res && $res->num_rows > 0) {
        while ($row = $res->fetch_assoc()) {
            $name = trim((string)($row['coach_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $coaches[] = [
                'id' => (string)($row['id'] ?? ''),
                'name' => $name,
                'phone_number' => (string)($row['phone_number'] ?? ''),
                'email' => (string)($row['email'] ?? ''),
            ];
        }
    }
}

$conn->close();

echo json_encode(['coaches' => $coaches]);

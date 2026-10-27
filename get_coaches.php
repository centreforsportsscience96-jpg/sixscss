<?php
require_once __DIR__ . '/config/db.php';
/**
 * Public API: returns list of registered coaches for register.html.
 * No auth required so the athlete registration form can populate coach details.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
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
    $cols = [];
    $col_res = $conn->query("SHOW COLUMNS FROM coach_registrations");
    if ($col_res) {
        while ($c = $col_res->fetch_assoc()) {
            $field = (string)($c['Field'] ?? '');
            if ($field !== '') {
                $cols[strtolower($field)] = $field;
            }
        }
    }

    $name_expr = "''";
    if (isset($cols['full_name'])) {
        $name_expr = "COALESCE(full_name,'')";
    } elseif (isset($cols['coach_name'])) {
        $name_expr = "COALESCE(coach_name,'')";
    } else {
        $first = isset($cols['first_name']) ? "COALESCE(first_name,'')" : "''";
        $middle = isset($cols['middle_name']) ? "COALESCE(middle_name,'')" : "''";
        $last = isset($cols['last_name']) ? "COALESCE(last_name,'')" : "''";
        $name_expr = "CONCAT($first, ' ', $middle, ' ', $last)";
    }

    $phone_expr = isset($cols['phone_number'])
        ? "COALESCE(phone_number,'')"
        : (isset($cols['phone']) ? "COALESCE(phone,'')" : "''");
    $email_expr = isset($cols['email']) ? "COALESCE(email,'')" : "''";
    $created_expr = isset($cols['created_at']) ? "created_at" : "id";

    $sql = "
        SELECT
            id,
            TRIM($name_expr) AS coach_name,
            $phone_expr AS phone_number,
            $email_expr AS email
        FROM coach_registrations
        ORDER BY $created_expr DESC, coach_name ASC
    ";
    $res = $conn->query($sql);
    if ($res && $res->num_rows > 0) {
        $seen = [];
        while ($row = $res->fetch_assoc()) {
            $name = trim((string)($row['coach_name'] ?? ''));
            $email = strtolower(trim((string)($row['email'] ?? '')));
            $phone = preg_replace('/\D+/', '', (string)($row['phone_number'] ?? ''));
            $uniq = $email !== '' ? ('e:' . $email) : ($phone !== '' ? ('p:' . $phone) : ('n:' . strtolower($name)));
            if ($name === '' || isset($seen[$uniq])) {
                continue;
            }
            $seen[$uniq] = true;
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

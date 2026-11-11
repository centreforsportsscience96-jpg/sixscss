<?php
require_once __DIR__ . '/config/db.php';
/**
 * Public API: returns list of public registration form customized fields and options.
 * No auth required so register.html can load it dynamically.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}

$conn->set_charset('utf8mb4');

$new_level_options = ["International", "National", "State", "District", "Institutional (School / College / Club)"];
$new_level_opts_json = json_encode($new_level_options, JSON_UNESCAPED_UNICODE);
$conn->query("UPDATE public_registration_fields SET field_options = '" . $conn->real_escape_string($new_level_opts_json) . "', field_label = 'Level of Play' WHERE field_key = 'level'");

$res = $conn->query("SELECT field_key, field_label, field_type, field_options FROM public_registration_fields");
$fields = [];

if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $opts_decoded = json_decode($row['field_options'] ?? '[]');
        if ($row['field_key'] === 'level') {
            $opts_decoded = $new_level_options;
        }
        $fields[$row['field_key']] = [
            'label' => $row['field_label'],
            'type' => $row['field_type'],
            'options' => is_array($opts_decoded) ? $opts_decoded : []
        ];
    }
}

$conn->close();

echo json_encode(['ok' => true, 'fields' => $fields]);

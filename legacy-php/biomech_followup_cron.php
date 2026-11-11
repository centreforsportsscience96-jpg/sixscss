<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/biomech_module.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    http_response_code(500);
    echo "DB error";
    exit;
}
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);
biomech_refresh_followup_flags($conn);
$conn->close();
echo "Biomech follow-up flags refreshed";


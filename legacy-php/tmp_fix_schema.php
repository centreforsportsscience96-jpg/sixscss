<?php
require_once __DIR__ . '/config/db.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

echo "Checking physio_cases...\n";
$res = $conn->query("SHOW COLUMNS FROM physio_cases LIKE 'physio_phase_step'");
if ($res->num_rows === 0) {
    echo "Adding physio_phase_step to physio_cases...\n";
    $conn->query("ALTER TABLE physio_cases ADD COLUMN physio_phase_step INT NOT NULL DEFAULT 1 AFTER current_phase");
}

echo "Checking physio_session_reports...\n";
$res = $conn->query("SHOW COLUMNS FROM physio_session_reports LIKE 'report_phase_step'");
if ($res->num_rows === 0) {
    echo "Adding report_phase_step to physio_session_reports...\n";
    $conn->query("ALTER TABLE physio_session_reports ADD COLUMN report_phase_step INT NULL AFTER report_status");
}

// Also check for snc_referral_at in physio_cases
$res = $conn->query("SHOW COLUMNS FROM physio_cases LIKE 'snc_referral_at'");
if ($res->num_rows === 0) {
    echo "Adding snc_referral_at to physio_cases...\n";
    $conn->query("ALTER TABLE physio_cases ADD COLUMN snc_referral_at TIMESTAMP NULL DEFAULT NULL AFTER current_phase");
}

echo "Done.\n";
$conn->close();
?>

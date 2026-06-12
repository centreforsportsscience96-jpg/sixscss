<?php
/**
 * Public AJAX endpoint to get active office locations for the In Office dropdown.
 * Accessible to all authenticated users (used by attendance pages).
 */
require_once __DIR__ . '/includes/session_init.php';

if (empty($_SESSION['is_logged_in'])) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Not authenticated.']);
    exit;
}

header('Content-Type: application/json');

$servername = "localhost";
$username   = "ilitmysport_admin";
$password   = "CSSsixs@123";
$dbname     = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed.']);
    exit;
}

require_once __DIR__ . '/includes/office_locations.php';

$locations = office_locations_get_active($conn);
$conn->close();

echo json_encode(['ok' => true, 'locations' => $locations]);

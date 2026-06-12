<?php
/**
 * AJAX endpoint for managing office locations (IN OFFICE dropdown values).
 *
 * Actions (via POST 'action'):
 *   list   – return all locations (including inactive)
 *   add    – add a new location
 *   update – update an existing location's name
 *   delete – remove a location
 *   toggle – toggle active/inactive status
 *   reorder – update sort_order for all locations
 */
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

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
$conn->query("SET time_zone = '+05:30'");

require_once __DIR__ . '/includes/office_locations.php';
office_locations_ensure_table($conn);

$action = trim($_POST['action'] ?? $_GET['action'] ?? '');

if ($action === 'list') {
    $locations = office_locations_get_all($conn);
    echo json_encode(['ok' => true, 'locations' => $locations]);
    exit;
}

if ($action === 'add') {
    $name = trim($_POST['location_name'] ?? '');
    if ($name === '' || mb_strlen($name) > 255) {
        echo json_encode(['ok' => false, 'error' => 'Location name is required (max 255 chars).']);
        exit;
    }
    // Check duplicate
    $chk = $conn->prepare("SELECT id FROM office_locations WHERE location_name = ? LIMIT 1");
    $chk->bind_param('s', $name);
    $chk->execute();
    $chk_res = $chk->get_result();
    if ($chk_res && $chk_res->num_rows > 0) {
        echo json_encode(['ok' => false, 'error' => 'A location with this name already exists.']);
        $chk->close();
        exit;
    }
    $chk->close();

    // Get max sort_order
    $max_res = $conn->query("SELECT COALESCE(MAX(sort_order), -1) + 1 AS next_order FROM office_locations");
    $next_order = $max_res ? (int)$max_res->fetch_assoc()['next_order'] : 0;

    $ins = $conn->prepare("INSERT INTO office_locations (location_name, sort_order, is_active) VALUES (?, ?, 1)");
    $ins->bind_param('si', $name, $next_order);
    if ($ins->execute()) {
        echo json_encode(['ok' => true, 'id' => (int)$ins->insert_id, 'message' => 'Location added.']);
    } else {
        echo json_encode(['ok' => false, 'error' => 'Could not add location.']);
    }
    $ins->close();
    exit;
}

if ($action === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['location_name'] ?? '');
    if ($id <= 0 || $name === '' || mb_strlen($name) > 255) {
        echo json_encode(['ok' => false, 'error' => 'Invalid location ID or name.']);
        exit;
    }
    // Check duplicate (exclude self)
    $chk = $conn->prepare("SELECT id FROM office_locations WHERE location_name = ? AND id != ? LIMIT 1");
    $chk->bind_param('si', $name, $id);
    $chk->execute();
    $chk_res = $chk->get_result();
    if ($chk_res && $chk_res->num_rows > 0) {
        echo json_encode(['ok' => false, 'error' => 'Another location with this name already exists.']);
        $chk->close();
        exit;
    }
    $chk->close();

    $upd = $conn->prepare("UPDATE office_locations SET location_name = ?, updated_at = NOW() WHERE id = ?");
    $upd->bind_param('si', $name, $id);
    if ($upd->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Location updated.']);
    } else {
        echo json_encode(['ok' => false, 'error' => 'Could not update location.']);
    }
    $upd->close();
    exit;
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid location ID.']);
        exit;
    }
    $del = $conn->prepare("DELETE FROM office_locations WHERE id = ?");
    $del->bind_param('i', $id);
    if ($del->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Location deleted.']);
    } else {
        echo json_encode(['ok' => false, 'error' => 'Could not delete location.']);
    }
    $del->close();
    exit;
}

if ($action === 'toggle') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid location ID.']);
        exit;
    }
    $conn->query("UPDATE office_locations SET is_active = NOT is_active, updated_at = NOW() WHERE id = " . $id);
    echo json_encode(['ok' => true, 'message' => 'Location status toggled.']);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
$conn->close();

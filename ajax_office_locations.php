<?php
/**
 * AJAX endpoint for managing office locations and Geo-Fencing coordinates.
 *
 * Actions (via POST 'action'):
 *   list             – return all locations (including inactive)
 *   add              – add a new location (with optional lat/lng)
 *   update           – update an existing location's name and coordinates
 *   save_coordinates – update latitude and longitude for a selected location
 *   delete           – remove a location
 *   toggle           – toggle active/inactive status
 */
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_session_has_it_console_access()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized or session expired. Please refresh and log in.']);
    exit;
}

try {
    $servername = "localhost";
    $username   = "ilitmysport_admin";
    $password   = "CSSsixs@123";
    $dbname     = "ilitmysport_sportdb";
    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        throw new Exception($conn->connect_error);
    }
    $conn->query("SET time_zone = '+05:30'");
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database connection failed: ' . $e->getMessage()]);
    exit;
}

require_once __DIR__ . '/includes/office_locations.php';
try {
    office_locations_ensure_table($conn);
} catch (\Throwable $e) {
    // Non-fatal, handled inside office_locations_ensure_table
}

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

    $lat = isset($_POST['latitude']) && is_numeric($_POST['latitude']) ? (float)$_POST['latitude'] : null;
    $lng = isset($_POST['longitude']) && is_numeric($_POST['longitude']) ? (float)$_POST['longitude'] : null;
    $radius = isset($_POST['geofence_radius']) && is_numeric($_POST['geofence_radius']) ? max(10, (int)$_POST['geofence_radius']) : 100;

    if ($lat !== null && ($lat < -90 || $lat > 90)) {
        echo json_encode(['ok' => false, 'error' => 'Latitude must be between -90 and 90.']);
        exit;
    }
    if ($lng !== null && ($lng < -180 || $lng > 180)) {
        echo json_encode(['ok' => false, 'error' => 'Longitude must be between -180 and 180.']);
        exit;
    }

    // Get max sort_order
    $max_res = $conn->query("SELECT COALESCE(MAX(sort_order), -1) + 1 AS next_order FROM office_locations");
    $next_order = $max_res ? (int)$max_res->fetch_assoc()['next_order'] : 0;

    $ins = $conn->prepare("INSERT INTO office_locations (location_name, latitude, longitude, geofence_radius, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)");
    $ins->bind_param('sddii', $name, $lat, $lng, $radius, $next_order);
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

    $lat = isset($_POST['latitude']) && $_POST['latitude'] !== '' && is_numeric($_POST['latitude']) ? (float)$_POST['latitude'] : null;
    $lng = isset($_POST['longitude']) && $_POST['longitude'] !== '' && is_numeric($_POST['longitude']) ? (float)$_POST['longitude'] : null;
    $radius = isset($_POST['geofence_radius']) && is_numeric($_POST['geofence_radius']) ? max(10, (int)$_POST['geofence_radius']) : 100;

    if ($lat !== null && ($lat < -90 || $lat > 90)) {
        echo json_encode(['ok' => false, 'error' => 'Latitude must be between -90 and 90.']);
        exit;
    }
    if ($lng !== null && ($lng < -180 || $lng > 180)) {
        echo json_encode(['ok' => false, 'error' => 'Longitude must be between -180 and 180.']);
        exit;
    }

    $upd = $conn->prepare("UPDATE office_locations SET location_name = ?, latitude = ?, longitude = ?, geofence_radius = ?, updated_at = NOW() WHERE id = ?");
    $upd->bind_param('sddii', $name, $lat, $lng, $radius, $id);
    if ($upd->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Location updated.']);
    } else {
        echo json_encode(['ok' => false, 'error' => 'Could not update location.']);
    }
    $upd->close();
    exit;
}

if ($action === 'save_coordinates') {
    try {
        $id = (int)($_POST['id'] ?? $_POST['location_id'] ?? 0);
        $loc_name = trim($_POST['location_name'] ?? '');

        if ($id <= 0 && $loc_name !== '') {
            $chk = $conn->prepare("SELECT id FROM office_locations WHERE location_name = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param("s", $loc_name);
                $chk->execute();
                $r = $chk->get_result()->fetch_assoc();
                $chk->close();
                if ($r) $id = (int)$r['id'];
            }
        }

        if ($id <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Please select a valid location.']);
            exit;
        }

        $raw_lat = trim((string)($_POST['latitude'] ?? ''));
        $raw_lng = trim((string)($_POST['longitude'] ?? ''));
        $radius = isset($_POST['geofence_radius']) && is_numeric($_POST['geofence_radius']) ? max(10, (int)$_POST['geofence_radius']) : 100;

        $lat = ($raw_lat !== '' && is_numeric($raw_lat)) ? (float)$raw_lat : null;
        $lng = ($raw_lng !== '' && is_numeric($raw_lng)) ? (float)$raw_lng : null;

        if ($lat !== null && ($lat < -90 || $lat > 90)) {
            echo json_encode(['ok' => false, 'error' => 'Latitude must be between -90 and 90 degrees.']);
            exit;
        }
        if ($lng !== null && ($lng < -180 || $lng > 180)) {
            echo json_encode(['ok' => false, 'error' => 'Longitude must be between -180 and 180 degrees.']);
            exit;
        }

        $ok = office_locations_save_coordinates($conn, $id, $lat, $lng, $radius);
        if ($ok) {
            echo json_encode([
                'ok' => true,
                'message' => 'Geo-fence coordinates saved successfully (' . $radius . 'm radius).',
                'id' => $id,
                'latitude' => $lat,
                'longitude' => $lng,
                'geofence_radius' => $radius
            ]);
        } else {
            echo json_encode(['ok' => false, 'error' => 'Failed to save coordinates in database. Check that the office location exists.']);
        }
    } catch (\Throwable $e) {
        echo json_encode(['ok' => false, 'error' => 'Error saving coordinates: ' . $e->getMessage()]);
    }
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

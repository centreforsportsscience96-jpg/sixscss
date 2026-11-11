<?php
/**
 * Office Locations helper – manages the "In Office" dropdown values and Geo-Fencing.
 *
 * Table: office_locations
 *   id              INT AUTO_INCREMENT PRIMARY KEY
 *   location_name   VARCHAR(255) NOT NULL
 *   latitude        DECIMAL(10, 8) NULL DEFAULT NULL
 *   longitude       DECIMAL(11, 8) NULL DEFAULT NULL
 *   geofence_radius INT NOT NULL DEFAULT 100
 *   sort_order      INT NOT NULL DEFAULT 0
 *   is_active       TINYINT(1) NOT NULL DEFAULT 1
 *   created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
 *   updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
 */

/**
 * Ensure the office_locations table exists with geo-coordinates and seed defaults if empty.
 */
function office_locations_ensure_table(mysqli $conn): void {
    try {
        $conn->query("CREATE TABLE IF NOT EXISTS office_locations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            location_name VARCHAR(255) NOT NULL,
            latitude DECIMAL(10, 8) NULL DEFAULT NULL,
            longitude DECIMAL(11, 8) NULL DEFAULT NULL,
            geofence_radius INT NOT NULL DEFAULT 100,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_location_name (location_name)
        )");

        // Ensure latitude, longitude, and geofence_radius exist for existing installations
        $chk_lat = $conn->query("SHOW COLUMNS FROM office_locations LIKE 'latitude'");
        if (!$chk_lat || $chk_lat->num_rows === 0) {
            @$conn->query("ALTER TABLE office_locations ADD COLUMN latitude DECIMAL(10, 8) NULL DEFAULT NULL AFTER location_name");
        }
        $chk_lng = $conn->query("SHOW COLUMNS FROM office_locations LIKE 'longitude'");
        if (!$chk_lng || $chk_lng->num_rows === 0) {
            @$conn->query("ALTER TABLE office_locations ADD COLUMN longitude DECIMAL(11, 8) NULL DEFAULT NULL AFTER latitude");
        }
        $chk_rad = $conn->query("SHOW COLUMNS FROM office_locations LIKE 'geofence_radius'");
        if (!$chk_rad || $chk_rad->num_rows === 0) {
            @$conn->query("ALTER TABLE office_locations ADD COLUMN geofence_radius INT NOT NULL DEFAULT 100 AFTER longitude");
        }

        // Seed default if the table is empty
        $count = $conn->query("SELECT COUNT(*) AS cnt FROM office_locations");
        if ($count && ($row = $count->fetch_assoc()) && (int)$row['cnt'] === 0) {
            $conn->query("INSERT INTO office_locations (location_name, latitude, longitude, geofence_radius, sort_order, is_active) 
                          VALUES ('CSS Kanteerva', 12.97160000, 77.59460000, 100, 0, 1)");
        }
    } catch (\Throwable $e) {
        error_log("office_locations_ensure_table warning: " . $e->getMessage());
    }
}

/**
 * Get all active office locations sorted by sort_order, then by name.
 *
 * @return array<int, array{id: int, location_name: string, latitude: ?float, longitude: ?float, geofence_radius: int}>
 */
function office_locations_get_active(mysqli $conn): array {
    office_locations_ensure_table($conn);
    $locations = [];
    $res = $conn->query("SELECT id, location_name, latitude, longitude, geofence_radius FROM office_locations WHERE is_active = 1 ORDER BY sort_order ASC, location_name ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $locations[] = [
                'id' => (int)$row['id'],
                'location_name' => (string)$row['location_name'],
                'latitude' => $row['latitude'] !== null ? (float)$row['latitude'] : null,
                'longitude' => $row['longitude'] !== null ? (float)$row['longitude'] : null,
                'geofence_radius' => isset($row['geofence_radius']) ? (int)$row['geofence_radius'] : 100,
            ];
        }
    }
    return $locations;
}

/**
 * Get ALL office locations (including inactive), sorted by sort_order.
 *
 * @return array<int, array{id: int, location_name: string, sort_order: int, is_active: int, latitude: ?float, longitude: ?float, geofence_radius: int}>
 */
function office_locations_get_all(mysqli $conn): array {
    office_locations_ensure_table($conn);
    $locations = [];
    $res = $conn->query("SELECT id, location_name, sort_order, is_active, latitude, longitude, geofence_radius FROM office_locations ORDER BY sort_order ASC, location_name ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $locations[] = [
                'id' => (int)$row['id'],
                'location_name' => (string)$row['location_name'],
                'sort_order' => (int)$row['sort_order'],
                'is_active' => (int)$row['is_active'],
                'latitude' => $row['latitude'] !== null ? (float)$row['latitude'] : null,
                'longitude' => $row['longitude'] !== null ? (float)$row['longitude'] : null,
                'geofence_radius' => isset($row['geofence_radius']) ? (int)$row['geofence_radius'] : 100,
            ];
        }
    }
    return $locations;
}

/**
 * Find an office location by name.
 */
function office_locations_find_by_name(mysqli $conn, string $name): ?array {
    office_locations_ensure_table($conn);
    $trimmed = trim($name);
    if ($trimmed === '') return null;
    $st = $conn->prepare("SELECT id, location_name, latitude, longitude, geofence_radius, is_active FROM office_locations WHERE location_name = ? LIMIT 1");
    if (!$st) return null;
    $st->bind_param("s", $trimmed);
    $st->execute();
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $st->close();
    if ($row) {
        return [
            'id' => (int)$row['id'],
            'location_name' => (string)$row['location_name'],
            'latitude' => $row['latitude'] !== null ? (float)$row['latitude'] : null,
            'longitude' => $row['longitude'] !== null ? (float)$row['longitude'] : null,
            'geofence_radius' => isset($row['geofence_radius']) ? (int)$row['geofence_radius'] : 100,
            'is_active' => (int)$row['is_active'],
        ];
    }
    return null;
}

/**
 * Save / update coordinates and geofence radius for a location.
 */
function office_locations_save_coordinates(mysqli $conn, int $id, ?float $lat, ?float $lng, int $radius = 100): bool {
    try {
        office_locations_ensure_table($conn);
        if ($id <= 0) return false;
        if ($lat === null || $lng === null) {
            $st = $conn->prepare("UPDATE office_locations SET latitude = NULL, longitude = NULL, geofence_radius = ?, updated_at = NOW() WHERE id = ?");
            if (!$st) return false;
            $st->bind_param("ii", $radius, $id);
            $ok = $st->execute();
            $st->close();
            return (bool)$ok;
        } else {
            $st = $conn->prepare("UPDATE office_locations SET latitude = ?, longitude = ?, geofence_radius = ?, updated_at = NOW() WHERE id = ?");
            if (!$st) return false;
            $st->bind_param("ddii", $lat, $lng, $radius, $id);
            $ok = $st->execute();
            $st->close();
            return (bool)$ok;
        }
    } catch (\Throwable $e) {
        error_log("office_locations_save_coordinates error: " . $e->getMessage());
        return false;
    }
}

/**
 * Render <option> tags for the In Office location dropdown.
 * Includes data-lat, data-lng, and data-radius attributes.
 * Always appends an "Other" option at the end.
 */
function office_locations_render_options(mysqli $conn, string $selected = ''): string {
    $locations = office_locations_get_active($conn);
    $html = '<option value="">— Select location —</option>';
    foreach ($locations as $loc) {
        $name = htmlspecialchars($loc['location_name'], ENT_QUOTES, 'UTF-8');
        $sel = ($selected === $loc['location_name']) ? ' selected' : '';
        $latAttr = $loc['latitude'] !== null ? ' data-lat="' . htmlspecialchars((string)$loc['latitude'], ENT_QUOTES, 'UTF-8') . '"' : '';
        $lngAttr = $loc['longitude'] !== null ? ' data-lng="' . htmlspecialchars((string)$loc['longitude'], ENT_QUOTES, 'UTF-8') . '"' : '';
        $radAttr = ' data-radius="' . (int)($loc['geofence_radius'] ?: 100) . '"';
        $html .= '<option value="' . $name . '"' . $sel . $latAttr . $lngAttr . $radAttr . '>' . $name . '</option>';
    }
    $other_sel = ($selected === 'Other' || $selected === 'Others') ? ' selected' : '';
    $html .= '<option value="Other"' . $other_sel . '>Other</option>';
    return $html;
}

<?php
/**
 * Office Locations helper – manages the "In Office" dropdown values.
 *
 * Table: office_locations
 *   id              INT AUTO_INCREMENT PRIMARY KEY
 *   location_name   VARCHAR(255) NOT NULL
 *   sort_order      INT NOT NULL DEFAULT 0
 *   is_active       TINYINT(1) NOT NULL DEFAULT 1
 *   created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
 *   updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
 */

/**
 * Ensure the office_locations table exists and seed defaults if empty.
 */
function office_locations_ensure_table(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS office_locations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        location_name VARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_location_name (location_name)
    )");

    // Seed default if the table is empty
    $count = $conn->query("SELECT COUNT(*) AS cnt FROM office_locations");
    if ($count && ($row = $count->fetch_assoc()) && (int)$row['cnt'] === 0) {
        $conn->query("INSERT INTO office_locations (location_name, sort_order, is_active) VALUES ('CSS Kanteerva', 0, 1)");
    }
}

/**
 * Get all active office locations sorted by sort_order, then by name.
 *
 * @return array<int, array{id: int, location_name: string}>
 */
function office_locations_get_active(mysqli $conn): array {
    office_locations_ensure_table($conn);
    $locations = [];
    $res = $conn->query("SELECT id, location_name FROM office_locations WHERE is_active = 1 ORDER BY sort_order ASC, location_name ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $locations[] = $row;
        }
    }
    return $locations;
}

/**
 * Get ALL office locations (including inactive), sorted by sort_order.
 *
 * @return array<int, array{id: int, location_name: string, sort_order: int, is_active: int}>
 */
function office_locations_get_all(mysqli $conn): array {
    office_locations_ensure_table($conn);
    $locations = [];
    $res = $conn->query("SELECT id, location_name, sort_order, is_active FROM office_locations ORDER BY sort_order ASC, location_name ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $locations[] = $row;
        }
    }
    return $locations;
}

/**
 * Render <option> tags for the In Office location dropdown.
 * Always appends an "Other" option at the end.
 */
function office_locations_render_options(mysqli $conn, string $selected = ''): string {
    $locations = office_locations_get_active($conn);
    $html = '<option value="">— Select location —</option>';
    foreach ($locations as $loc) {
        $name = htmlspecialchars($loc['location_name'], ENT_QUOTES, 'UTF-8');
        $sel = ($selected === $loc['location_name']) ? ' selected' : '';
        $html .= '<option value="' . $name . '"' . $sel . '>' . $name . '</option>';
    }
    $other_sel = ($selected === 'Other') ? ' selected' : '';
    $html .= '<option value="Other"' . $other_sel . '>Other</option>';
    return $html;
}

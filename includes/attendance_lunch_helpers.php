<?php
/**
 * Lunch mid-shift OOO: 60-minute window, server-enforced lock, IT override.
 * Used by staff_attendance (Admin, Frontdesk, IT Support) and specialist_attendance (Specialist).
 */

function attendance_lunch_ensure_staff_columns(mysqli $conn): void
{
    foreach (['lunch_ooo_deadline', 'lunch_ooo_miss_blocked'] as $col) {
        $cr = $conn->query("SHOW COLUMNS FROM staff_attendance LIKE '" . $conn->real_escape_string($col) . "'");
        if (!$cr || $cr->num_rows === 0) {
            if ($col === 'lunch_ooo_deadline') {
                $conn->query("ALTER TABLE staff_attendance ADD COLUMN lunch_ooo_deadline DATETIME NULL AFTER reason");
            } else {
                $conn->query("ALTER TABLE staff_attendance ADD COLUMN lunch_ooo_miss_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER lunch_ooo_deadline");
            }
        }
    }
}

function attendance_lunch_ensure_specialist_columns(mysqli $conn): void
{
    foreach (['lunch_ooo_deadline', 'lunch_ooo_miss_blocked'] as $col) {
        $cr = $conn->query("SHOW COLUMNS FROM specialist_attendance LIKE '" . $conn->real_escape_string($col) . "'");
        if (!$cr || $cr->num_rows === 0) {
            if ($col === 'lunch_ooo_deadline') {
                $conn->query("ALTER TABLE specialist_attendance ADD COLUMN lunch_ooo_deadline DATETIME NULL AFTER reason");
            } else {
                $conn->query("ALTER TABLE specialist_attendance ADD COLUMN lunch_ooo_miss_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER lunch_ooo_deadline");
            }
        }
    }
}

function attendance_geo_ensure_staff_columns(mysqli $conn): void
{
    foreach (
        [
            'staff_attendance' => ['location_name', 'lat', 'lng', 'accuracy', 'is_verified'],
            'staff_attendance_log' => ['location_name', 'lat', 'lng', 'accuracy', 'is_verified'],
        ] as $table => $columns
    ) {
        $tableCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            continue;
        }
        foreach ($columns as $col) {
            $cr = $conn->query("SHOW COLUMNS FROM {$table} LIKE '" . $conn->real_escape_string($col) . "'");
            if ($cr && $cr->num_rows > 0) {
                continue;
            }
            if ($col === 'location_name') {
                $conn->query("ALTER TABLE {$table} ADD COLUMN location_name VARCHAR(255) NULL AFTER reason");
            } elseif ($col === 'lat') {
                $conn->query("ALTER TABLE {$table} ADD COLUMN lat DECIMAL(10, 8) NULL AFTER reason");
            } elseif ($col === 'lng') {
                $conn->query("ALTER TABLE {$table} ADD COLUMN lng DECIMAL(11, 8) NULL AFTER lat");
            } elseif ($col === 'accuracy') {
                $conn->query("ALTER TABLE {$table} ADD COLUMN accuracy DECIMAL(8, 2) NULL AFTER lng");
            } else {
                $conn->query("ALTER TABLE {$table} ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER accuracy");
            }
        }
    }
}

function attendance_geo_ensure_specialist_columns(mysqli $conn): void
{
    foreach (
        [
            'specialist_attendance' => ['location_name', 'lat', 'lng', 'accuracy', 'is_verified'],
            'specialist_attendance_log' => ['location_name', 'lat', 'lng', 'accuracy', 'is_verified'],
        ] as $table => $columns
    ) {
        $tableCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            continue;
        }
        foreach ($columns as $col) {
            $cr = $conn->query("SHOW COLUMNS FROM {$table} LIKE '" . $conn->real_escape_string($col) . "'");
            if ($cr && $cr->num_rows > 0) {
                continue;
            }
            if ($col === 'location_name') {
                $conn->query("ALTER TABLE {$table} ADD COLUMN location_name VARCHAR(255) NULL AFTER reason");
            } elseif ($col === 'lat') {
                $conn->query("ALTER TABLE {$table} ADD COLUMN lat DECIMAL(10, 8) NULL AFTER reason");
            } elseif ($col === 'lng') {
                $conn->query("ALTER TABLE {$table} ADD COLUMN lng DECIMAL(11, 8) NULL AFTER lat");
            } elseif ($col === 'accuracy') {
                $conn->query("ALTER TABLE {$table} ADD COLUMN accuracy DECIMAL(8, 2) NULL AFTER lng");
            } else {
                $conn->query("ALTER TABLE {$table} ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER accuracy");
            }
        }
    }
}

function attendance_geo_distance_meters(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthRadius = 6371000.0;
    $phi1 = deg2rad($lat1);
    $phi2 = deg2rad($lat2);
    $deltaPhi = deg2rad($lat2 - $lat1);
    $deltaLambda = deg2rad($lng2 - $lng1);

    $a = sin($deltaPhi / 2) * sin($deltaPhi / 2)
        + cos($phi1) * cos($phi2) * sin($deltaLambda / 2) * sin($deltaLambda / 2);
    $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

    return $earthRadius * $c;
}

function attendance_geo_eval(?string $lat, ?string $lng, ?string $accuracy, float $centreLat, float $centreLng, float $thresholdMeters = 100.0): array
{
    $latVal = is_numeric($lat) ? (float)$lat : null;
    $lngVal = is_numeric($lng) ? (float)$lng : null;
    $accVal = is_numeric($accuracy) ? (float)$accuracy : null;

    $distance = null;
    $verified = 0;

    if ($latVal !== null && $lngVal !== null && abs($centreLat) > 0.000001 && abs($centreLng) > 0.000001) {
        $distance = attendance_geo_distance_meters($centreLat, $centreLng, $latVal, $lngVal);
        $verified = ($distance < $thresholdMeters) ? 1 : 0;
    }

    return [
        'lat' => $latVal,
        'lng' => $lngVal,
        'accuracy' => $accVal,
        'distance_m' => $distance,
        'is_verified' => $verified,
    ];
}

function attendance_geo_truncate_label(string $label): string
{
    $label = trim(preg_replace('/\s+/', ' ', $label) ?? '');
    if ($label === '') {
        return '';
    }
    if (function_exists('mb_substr')) {
        return mb_substr($label, 0, 255, 'UTF-8');
    }
    return substr($label, 0, 255);
}

function attendance_geo_resolve_location_name(?float $lat, ?float $lng): string
{
    if ($lat === null || $lng === null) {
        return '';
    }

    $url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=' . rawurlencode((string)$lat) . '&lon=' . rawurlencode((string)$lng) . '&zoom=18&addressdetails=1';
    $json = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'User-Agent: SportsScienceEngine/1.0 (+https://ilitmysport.com)',
            ],
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body !== false && $code >= 200 && $code < 300) {
            $json = json_decode($body, true);
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: application/json\r\nUser-Agent: SportsScienceEngine/1.0 (+https://ilitmysport.com)\r\n",
                'timeout' => 5,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if ($body !== false) {
            $json = json_decode($body, true);
        }
    }

    $parts = [];
    if (is_array($json)) {
        $displayName = attendance_geo_truncate_label((string)($json['display_name'] ?? ''));
        if ($displayName !== '') {
            return $displayName;
        }

        $addr = $json['address'] ?? [];
        if (is_array($addr)) {
            foreach (['building', 'house_name', 'office', 'amenity', 'shop', 'tourism', 'attraction', 'leisure', 'road', 'neighbourhood', 'suburb', 'city_district', 'city', 'town', 'village', 'state', 'postcode', 'country'] as $field) {
                $value = trim((string)($addr[$field] ?? ''));
                if ($value !== '' && !in_array($value, $parts, true)) {
                    $parts[] = $value;
                }
                if (count($parts) >= 8) {
                    break;
                }
            }
            if (!empty($parts)) {
                return attendance_geo_truncate_label(implode(', ', $parts));
            }
        }
    }

    return sprintf('%.5f, %.5f', $lat, $lng);
}

function attendance_staff_log_ensure_table(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS staff_attendance_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        role VARCHAR(50) NOT NULL,
        attendance_date DATE NOT NULL,
        logged_at DATETIME NOT NULL,
        action VARCHAR(32) NOT NULL,
        location VARCHAR(255) NULL,
        reason TEXT NULL,
        location_name VARCHAR(255) NULL,
        lat DECIMAL(10, 8) NULL,
        lng DECIMAL(11, 8) NULL,
        accuracy DECIMAL(8, 2) NULL,
        is_verified TINYINT(1) NOT NULL DEFAULT 0,
        KEY idx_user_role_date (user_id, role, attendance_date),
        KEY idx_logged (attendance_date, logged_at)
    )");
    attendance_geo_ensure_staff_columns($conn);
}

function attendance_staff_log_insert(
    mysqli $conn,
    int $user_id,
    string $role,
    string $attendance_date,
    string $logged_at,
    string $action,
    ?string $location,
    ?string $reason,
    ?string $location_name,
    ?float $lat,
    ?float $lng,
    ?float $accuracy,
    int $is_verified
): void {
    attendance_staff_log_ensure_table($conn);
    $loc = $location ?? '';
    $rea = $reason ?? '';
    $lname = $location_name ?? '';
    $ins = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason, location_name, lat, lng, accuracy, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($ins) {
        $ins->bind_param("isssssssdddi", $user_id, $role, $attendance_date, $logged_at, $action, $loc, $rea, $lname, $lat, $lng, $accuracy, $is_verified);
        $ins->execute();
        $ins->close();
        return;
    }
    // Fallback: the full-column insert can fail to prepare if a geo column hasn't been added yet on
    // this connection (e.g. a race with the ALTER above). Never let that silently drop the log entry
    // entirely — retry with only the base columns that have existed since the table was first created.
    $ins2 = $conn->prepare("INSERT INTO staff_attendance_log (user_id, role, attendance_date, logged_at, action, location, reason) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if ($ins2) {
        $ins2->bind_param("issssss", $user_id, $role, $attendance_date, $logged_at, $action, $loc, $rea);
        $ins2->execute();
        $ins2->close();
    }
}

function attendance_lunch_refresh_staff_lock(mysqli $conn, int $user_id, string $attendance_date, string $role): void
{
    if ($role === 'IT Support') {
        return;
    }
    attendance_lunch_ensure_staff_columns($conn);
    $st = $conn->prepare("UPDATE staff_attendance SET lunch_ooo_miss_blocked = 1, updated_at = NOW()
        WHERE user_id = ? AND attendance_date = ? AND role = ?
        AND start_type = 'out_of_office' AND (end_ts IS NULL OR end_ts = '0000-00-00 00:00:00')
        AND lunch_ooo_deadline IS NOT NULL AND lunch_ooo_deadline < NOW()
        AND lunch_ooo_miss_blocked = 0");
    if ($st) {
        $st->bind_param("iss", $user_id, $attendance_date, $role);
        $st->execute();
        $st->close();
    }
}

function attendance_lunch_refresh_specialist_lock(mysqli $conn, int $user_id, string $attendance_date): void
{
    attendance_lunch_ensure_specialist_columns($conn);
    $st = $conn->prepare("UPDATE specialist_attendance SET lunch_ooo_miss_blocked = 1, updated_at = NOW()
        WHERE user_id = ? AND attendance_date = ?
        AND start_type = 'out_of_office' AND (end_ts IS NULL OR end_ts = '0000-00-00 00:00:00')
        AND lunch_ooo_deadline IS NOT NULL AND lunch_ooo_deadline < NOW()
        AND lunch_ooo_miss_blocked = 0");
    if ($st) {
        $st->bind_param("is", $user_id, $attendance_date);
        $st->execute();
        $st->close();
    }
}

/**
 * After specialist_attendance change, mirror lunch + presence fields into staff_attendance (role Specialist).
 */
function attendance_lunch_sync_staff_from_specialist(
    mysqli $conn,
    int $user_id,
    string $attendance_date,
    string $start_type,
    string $start_ts,
    ?string $location,
    ?string $reason,
    ?string $location_name,
    ?float $lat,
    ?float $lng,
    ?float $accuracy,
    int $is_verified,
    ?string $lunch_deadline,
    int $lunch_blocked
): void {
    attendance_lunch_ensure_staff_columns($conn);
    attendance_geo_ensure_staff_columns($conn);
    $loc = $location ?? '';
    $rea = $reason ?? '';
    $lname = $location_name ?? '';
    $deadline = $lunch_deadline;
    $upd = $conn->prepare("UPDATE staff_attendance SET start_type = ?, start_ts = ?, location = ?, reason = ?, location_name = ?, lat = ?, lng = ?, accuracy = ?, is_verified = ?,
        lunch_ooo_deadline = ?, lunch_ooo_miss_blocked = ?, updated_at = NOW()
        WHERE user_id = ? AND attendance_date = ? AND role = 'Specialist'");
    if (!$upd) {
        return;
    }
    $upd->bind_param(
        "sssssdddisiis",
        $start_type,
        $start_ts,
        $loc,
        $rea,
        $lname,
        $lat,
        $lng,
        $accuracy,
        $is_verified,
        $deadline,
        $lunch_blocked,
        $user_id,
        $attendance_date
    );
    $upd->execute();
    $upd->close();
}

/**
 * True if a lunch out-of-office was already logged today for this staff user/role.
 */
function attendance_staff_lunch_already_logged_today(mysqli $conn, int $user_id, string $attendance_date, string $role): bool
{
    $t = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
    if (!$t || $t->num_rows === 0) {
        return false;
    }
    $st = $conn->prepare("SELECT 1 FROM staff_attendance_log WHERE user_id = ? AND role = ? AND attendance_date = ? AND action = 'switch_out_of_office' AND LOWER(TRIM(COALESCE(reason,''))) = 'lunch' LIMIT 1");
    if (!$st) {
        return false;
    }
    $st->bind_param("iss", $user_id, $role, $attendance_date);
    $st->execute();
    $st->store_result();
    $ok = $st->num_rows > 0;
    $st->close();
    return $ok;
}

/**
 * True if a lunch out-of-office was already logged today for this specialist.
 */
function attendance_specialist_lunch_already_logged_today(mysqli $conn, int $user_id, string $attendance_date): bool
{
    $t = $conn->query("SHOW TABLES LIKE 'specialist_attendance_log'");
    if (!$t || $t->num_rows === 0) {
        return false;
    }
    $st = $conn->prepare("SELECT 1 FROM specialist_attendance_log WHERE user_id = ? AND attendance_date = ? AND action = 'switch_out_of_office' AND LOWER(TRIM(COALESCE(reason,''))) = 'lunch' LIMIT 1");
    if (!$st) {
        return false;
    }
    $st->bind_param("is", $user_id, $attendance_date);
    $st->execute();
    $st->store_result();
    $ok = $st->num_rows > 0;
    $st->close();
    return $ok;
}

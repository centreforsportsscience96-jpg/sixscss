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

function attendance_lunch_refresh_staff_lock(mysqli $conn, int $user_id, string $attendance_date, string $role): void
{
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
    ?string $lunch_deadline,
    int $lunch_blocked
): void {
    attendance_lunch_ensure_staff_columns($conn);
    $loc = $location ?? '';
    $rea = $reason ?? '';
    $deadline = $lunch_deadline;
    $upd = $conn->prepare("UPDATE staff_attendance SET start_type = ?, start_ts = ?, location = ?, reason = ?,
        lunch_ooo_deadline = ?, lunch_ooo_miss_blocked = ?, updated_at = NOW()
        WHERE user_id = ? AND attendance_date = ? AND role = 'Specialist'");
    if (!$upd) {
        return;
    }
    $upd->bind_param(
        "sssssiis",
        $start_type,
        $start_ts,
        $loc,
        $rea,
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

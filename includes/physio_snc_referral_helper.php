<?php
/**
 * Hand athlete from Physio to Strength & Conditioning HOD queue after Phase 4 completion.
 */
declare(strict_types=1);

function physio_resolve_strength_conditioning_department_id(mysqli $conn): int
{
    $r = $conn->query("SELECT id FROM departments WHERE LOWER(TRIM(name)) LIKE '%strength%' AND LOWER(TRIM(name)) LIKE '%condition%' LIMIT 1");
    if ($r && ($row = $r->fetch_assoc())) {
        return (int) ($row['id'] ?? 0);
    }
    $r2 = $conn->query("SELECT id FROM departments WHERE LOWER(TRIM(name)) LIKE '%s & c%' OR LOWER(TRIM(name)) LIKE '%s and c%' LIMIT 1");
    if ($r2 && ($row2 = $r2->fetch_assoc())) {
        return (int) ($row2['id'] ?? 0);
    }

    return 0;
}

/**
 * Clears physio booking slot and points registration at S&C for HOD assignment.
 */
function physio_refer_athlete_to_snc_hod(mysqli $conn, int $registration_id, int $physio_staff_id): void
{
    $dept_id = physio_resolve_strength_conditioning_department_id($conn);
    $ref_label = 'Strength and Conditioning';

    $has_ref_id = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department_id'")->num_rows > 0;
    if ($has_ref_id && $dept_id > 0) {
        $upd = $conn->prepare('UPDATE registrations SET referred_to_department_id = ?, referred_to_department = ?, allotted_staff_id = NULL, appointment_date = NULL, appointment_time = NULL, appointment_status = NULL WHERE id = ?');
        if ($upd) {
            $upd->bind_param('isi', $dept_id, $ref_label, $registration_id);
            $upd->execute();
            $upd->close();
        }
    } else {
        $upd = $conn->prepare('UPDATE registrations SET referred_to_department = ?, allotted_staff_id = NULL, appointment_date = NULL, appointment_time = NULL, appointment_status = NULL WHERE id = ?');
        if ($upd) {
            $upd->bind_param('si', $ref_label, $registration_id);
            $upd->execute();
            $upd->close();
        }
    }

    $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa_tbl && $sa_tbl->num_rows > 0 && $physio_staff_id > 0) {
        $conn->query(
            'UPDATE session_allocations SET status = \'cancelled\', updated_at = NOW() WHERE registration_id = '
            . (int) $registration_id . ' AND staff_id = ' . (int) $physio_staff_id
            . " AND LOWER(TRIM(COALESCE(session_type,''))) = 'regular' AND LOWER(TRIM(COALESCE(status,''))) NOT IN ('cancelled')"
        );
    }
}

function physio_notify_snc_hods(mysqli $conn, int $registration_id, string $athlete_name): void
{
    $dept_id = physio_resolve_strength_conditioning_department_id($conn);
    if ($dept_id <= 0) {
        return;
    }
    require_once __DIR__ . '/workspace_notifications.php';
    workspace_notifications_ensure_tables($conn);
    $hods = workspace_notifications_hod_user_ids($conn, $dept_id);
    $title = 'Physio handoff — assign to S&C specialist';
    $body = $athlete_name . ' was sent from Physiotherapy to Strength & Conditioning. Assign a specialist in your department.';
    foreach ($hods as $uid) {
        workspace_notifications_insert($conn, 'physio_snc_handoff', (int) $uid, $title, $body, $registration_id, null);
    }
}

<?php
/**
 * After front desk / billing marks payment complete: route the registration to the
 * counselling-referred department queue (allotted_department_id) and notify HOD.
 *
 * Used by api_billing_process.php and process_payment.php (billing.php?pay= flow).
 */
declare(strict_types=1);

require_once __DIR__ . '/booking_department_helpers.php';

/**
 * Pick first non-empty referral string from counselling note row + form_data.
 */
function registration_referral_text_from_counselling_row(?array $row): string
{
    if ($row === null) {
        return '';
    }
    $candidates = [];
    $candidates[] = trim((string) ($row['refer_to_department'] ?? ''));
    $fd = json_decode((string) ($row['form_data'] ?? ''), true);
    if (is_array($fd)) {
        foreach (['refer_to_department', 'referred_to_department', 'department_referred', 'referred_to', 'department'] as $k) {
            $candidates[] = trim((string) ($fd[$k] ?? ''));
        }
    }
    foreach ($candidates as $c) {
        if ($c !== '') {
            return $c;
        }
    }

    return '';
}

/**
 * @param mysqli $conn open connection
 * @param int $registration_id registrations.id
 */
function registration_auto_allocate_to_referred_department_after_payment(mysqli $conn, int $registration_id): void
{
    if ($registration_id <= 0) {
        return;
    }

    $stCat = $conn->prepare("SELECT LOWER(TRIM(COALESCE(category,''))) AS cat FROM registrations WHERE id = ? LIMIT 1");
    if (!$stCat) {
        return;
    }
    $stCat->bind_param('i', $registration_id);
    $stCat->execute();
    $rc = $stCat->get_result();
    $catRow = $rc ? $rc->fetch_assoc() : null;
    $stCat->close();
    $cat = strtolower(trim((string) ($catRow['cat'] ?? '')));
    if ($cat === 'intern' || $cat === '') {
        return;
    }

    $cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
    if (!$cr || $cr->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");
    }
    $cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department_id'");
    if (!$cr || $cr->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN referred_to_department_id INT NULL DEFAULT NULL");
    }

    $department_id = 0;
    $raw_label = '';

    $stReg = $conn->prepare('SELECT referred_to_department_id, COALESCE(referred_to_department, \'\') AS referred_to_department FROM registrations WHERE id = ? LIMIT 1');
    if ($stReg) {
        $stReg->bind_param('i', $registration_id);
        $stReg->execute();
        $rr = $stReg->get_result();
        $regRef = $rr ? $rr->fetch_assoc() : null;
        $stReg->close();
        if ($regRef) {
            $ridRef = (int) ($regRef['referred_to_department_id'] ?? 0);
            if ($ridRef > 0) {
                $department_id = $ridRef;
            } else {
                $raw_label = trim((string) ($regRef['referred_to_department'] ?? ''));
            }
        }
    }

    if ($department_id <= 0 && $raw_label !== '') {
        $department_id = booking_resolve_department_id_from_referred_text($conn, $raw_label);
    }

    if ($department_id <= 0) {
        $tbl = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
        if ($tbl && $tbl->num_rows > 0) {
            $st = $conn->prepare('SELECT refer_to_department, form_data FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, id DESC LIMIT 1');
            if ($st) {
                $st->bind_param('i', $registration_id);
                $st->execute();
                $rs = $st->get_result();
                $row = $rs ? $rs->fetch_assoc() : null;
                $st->close();
                $text = registration_referral_text_from_counselling_row($row);
                if ($text !== '') {
                    $department_id = booking_resolve_department_id_from_referred_text($conn, $text);
                    if ($raw_label === '') {
                        $raw_label = $text;
                    }
                }
            }
        }
    }

    if ($department_id <= 0) {
        return;
    }

    $canonical = '';
    $ds = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
    if ($ds) {
        $ds->bind_param('i', $department_id);
        $ds->execute();
        $dr = $ds->get_result();
        if ($dr && ($drow = $dr->fetch_assoc())) {
            $canonical = trim((string) ($drow['name'] ?? ''));
        }
        $ds->close();
    }
    if ($canonical === '') {
        return;
    }

    $up = $conn->prepare("UPDATE registrations SET
        allotted_department_id = ?,
        allotted_staff_id = NULL,
        appointment_status = 'Allocated to Dept',
        appointment_date = NULL,
        appointment_time = NULL,
        referred_to_department_id = ?,
        referred_to_department = ?
        WHERE id = ?
        AND LOWER(TRIM(COALESCE(category,''))) != 'intern'");
    if (!$up) {
        return;
    }
    $up->bind_param('iisi', $department_id, $department_id, $canonical, $registration_id);
    $up->execute();
    $changed = $up->affected_rows > 0;
    $up->close();

    if ($changed) {
        require_once __DIR__ . '/workspace_notifications.php';
        workspace_notify_dept_allocation($conn, $registration_id, $department_id);
    }
}

<?php
/**
 * Shared logic: map counselling "referred to" text to departments.id (matches save_counselling.php patterns).
 * Used by athlete dashboard booking UI and submit_appointment_request.php so allowed departments stay in sync.
 */
declare(strict_types=1);

function booking_normalize_referred_department_label(string $refText): string
{
    $dn = trim($refText);
    if ($dn === '') {
        return '';
    }
    if (stripos($dn, 'Strength') !== false || stripos($dn, 'S&C') !== false || stripos($dn, 'S and C') !== false) {
        return 'Strength & Conditioning';
    }
    if (stripos($dn, 'Biomechanics') !== false) {
        return 'Biomechanics';
    }
    if (stripos($dn, 'Physiotherapy') !== false || stripos($dn, 'Physio') !== false) {
        return 'Physiotherapy';
    }
    if (stripos($dn, 'Psychology') !== false) {
        return 'Psychology';
    }
    if (stripos($dn, 'Nutrition') !== false) {
        return 'Nutrition';
    }
    if (stripos($dn, 'Massage') !== false) {
        return 'Massage';
    }
    return $dn;
}

function booking_resolve_department_id_from_referred_text(mysqli $conn, string $refText): int
{
    $dn = booking_normalize_referred_department_label($refText);
    if ($dn === '') {
        return 0;
    }
    $st = $conn->prepare('SELECT id FROM departments WHERE (is_bookable = 1 OR is_bookable IS NULL) AND (name = ? OR TRIM(name) = ?) LIMIT 1');
    if ($st) {
        $st->bind_param('ss', $dn, $dn);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if ($row) {
            return (int) ($row['id'] ?? 0);
        }
    }
    $st2 = $conn->prepare('SELECT id FROM departments WHERE (is_bookable = 1 OR is_bookable IS NULL) AND LOWER(TRIM(name)) = LOWER(?) LIMIT 1');
    if ($st2) {
        $st2->bind_param('s', $dn);
        $st2->execute();
        $row2 = $st2->get_result()->fetch_assoc();
        $st2->close();
        if ($row2) {
            return (int) ($row2['id'] ?? 0);
        }
    }
    return 0;
}

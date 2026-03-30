<?php
/**
 * Known package session totals (must stay aligned with complete_payment.php).
 *
 * @return array{physio:int,snc:int,psych:int}
 */
declare(strict_types=1);

function patient_package_catalog_session_totals(string $packageLabel): array
{
    $k = strtolower(trim($packageLabel));
    if ($k === '') {
        return ['physio' => 0, 'snc' => 0, 'psych' => 0];
    }
    $k = str_replace([' ', '-'], '_', $k);
    $k = preg_replace('/_+/', '_', $k);

    switch ($k) {
        case 'rehab_1week':
            return ['physio' => 7, 'snc' => 0, 'psych' => 0];
        case 'rehab_15day':
            return ['physio' => 15, 'snc' => 0, 'psych' => 0];
        case 'rehab_1month':
            return ['physio' => 30, 'snc' => 0, 'psych' => 0];
        case 'snc_1month':
            return ['physio' => 0, 'snc' => 16, 'psych' => 0];
        case 'integrated_performance':
            return ['physio' => 4, 'snc' => 16, 'psych' => 8];
        default:
            return ['physio' => 0, 'snc' => 0, 'psych' => 0];
    }
}

/**
 * Session totals from counselling form when selected_package is Custom_Package.
 *
 * @return array{physio:int,snc:int,psych:int}|null
 */
function patient_package_custom_totals_from_form_data(?array $formData): ?array
{
    if ($formData === null || empty($formData['selected_package'])) {
        return null;
    }
    if (trim((string) $formData['selected_package']) !== 'Custom_Package') {
        return null;
    }
    $p = max(0, min(500, (int) ($formData['custom_physio_total'] ?? 0)));
    $s = max(0, min(500, (int) ($formData['custom_snc_total'] ?? 0)));
    $y = max(0, min(500, (int) ($formData['custom_psych_total'] ?? 0)));
    if ($p + $s + $y <= 0) {
        return null;
    }

    return ['physio' => $p, 'snc' => $s, 'psych' => $y];
}

/**
 * Count calendar appointments that count toward package progress: status Completed,
 * not counselling (by service_type), and on/after package start when provided.
 *
 * @param string|null $packageStartedAtMysql DATETIME string from patient_packages.created_at, or null to count all time (still excludes counselling)
 */
function patient_package_count_completed_appointments(mysqli $conn, int $registrationId, ?string $packageStartedAtMysql): int
{
    $tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
    if (!$tbl || $tbl->num_rows === 0) {
        return 0;
    }

    $excludeCounselling = "(a.service_type IS NULL OR (LOWER(TRIM(a.service_type)) NOT LIKE '%counsel%'))";

    $hasStart = $packageStartedAtMysql !== null && trim($packageStartedAtMysql) !== '';
    if ($hasStart) {
        $st = $conn->prepare(
            "SELECT COUNT(*) AS c FROM appointments a
            WHERE a.registration_id = ?
            AND LOWER(TRIM(COALESCE(a.status,''))) = 'completed'
            AND a.start_time >= ?
            AND " . $excludeCounselling
        );
        if (!$st) {
            return 0;
        }
        $st->bind_param('is', $registrationId, $packageStartedAtMysql);
    } else {
        $st = $conn->prepare(
            "SELECT COUNT(*) AS c FROM appointments a
            WHERE a.registration_id = ?
            AND LOWER(TRIM(COALESCE(a.status,''))) = 'completed'
            AND " . $excludeCounselling
        );
        if (!$st) {
            return 0;
        }
        $st->bind_param('i', $registrationId);
    }

    if (!$st->execute()) {
        $st->close();

        return 0;
    }
    $res = $st->get_result();
    $st->close();
    if (!$res || !($row = $res->fetch_assoc())) {
        return 0;
    }

    return (int) ($row['c'] ?? 0);
}

/**
 * Package session progress from session_allocations: exclude counselling (session_type),
 * exclude cancelled, count only sessions that are completed or already occurred (past slot).
 * Optional package start: only rows on/after that calendar date (scheduled_date).
 */
function patient_package_count_session_allocations(mysqli $conn, int $registrationId, ?string $packageStartedAtMysql): int
{
    $tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if (!$tbl || $tbl->num_rows === 0) {
        return 0;
    }

    $hasStart = $packageStartedAtMysql !== null && trim($packageStartedAtMysql) !== '';

    $doneClause = "(
        LOWER(TRIM(COALESCE(sa.status,''))) IN ('completed','complete','done')
        OR TIMESTAMP(sa.scheduled_date, COALESCE(TIME(sa.scheduled_time), '23:59:59')) < NOW()
    )";

    if ($hasStart) {
        $st = $conn->prepare(
            "SELECT COUNT(*) AS c FROM session_allocations sa
            WHERE sa.registration_id = ?
            AND LOWER(COALESCE(sa.status,'')) != 'cancelled'
            AND LOWER(TRIM(COALESCE(sa.session_type,''))) != 'counselling'
            AND " . $doneClause . "
            AND sa.scheduled_date >= DATE(?)"
        );
        if (!$st) {
            return 0;
        }
        $st->bind_param('is', $registrationId, $packageStartedAtMysql);
    } else {
        $st = $conn->prepare(
            "SELECT COUNT(*) AS c FROM session_allocations sa
            WHERE sa.registration_id = ?
            AND LOWER(COALESCE(sa.status,'')) != 'cancelled'
            AND LOWER(TRIM(COALESCE(sa.session_type,''))) != 'counselling'
            AND " . $doneClause
        );
        if (!$st) {
            return 0;
        }
        $st->bind_param('i', $registrationId);
    }

    if (!$st->execute()) {
        $st->close();

        return 0;
    }
    $res = $st->get_result();
    $st->close();
    if (!$res || !($row = $res->fetch_assoc())) {
        return 0;
    }

    return (int) ($row['c'] ?? 0);
}

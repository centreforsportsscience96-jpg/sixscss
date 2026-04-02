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
        case 'physio_consultation':
        case 'follow_up_physio':
            return ['physio' => 1, 'snc' => 0, 'psych' => 0];
        case 'rehab_1week':
            return ['physio' => 7, 'snc' => 0, 'psych' => 0];
        case 'rehab_15day':
            return ['physio' => 14, 'snc' => 0, 'psych' => 0];
        case 'rehab_1month':
            return ['physio' => 16, 'snc' => 0, 'psych' => 0];
        case 'snc_1day':
            return ['physio' => 0, 'snc' => 1, 'psych' => 0];
        case 'snc_1month':
            return ['physio' => 0, 'snc' => 16, 'psych' => 0];
        case 'snc_3month':
            return ['physio' => 0, 'snc' => 48, 'psych' => 0];
        case 'snc_6month':
            return ['physio' => 0, 'snc' => 96, 'psych' => 0];
        case 'integrated_performance':
            return ['physio' => 4, 'snc' => 16, 'psych' => 8];
        case 'biomechanics_assessment':
        case 'psychology_testing':
        case 'massage_1000_per_session':
            // These are typically single sessions/tests
            $p = ($k === 'biomechanics_assessment') ? 0 : 0;
            $s = 0;
            $y = ($k === 'psychology_testing') ? 1 : 0;
            return ['physio' => $p, 'snc' => $s, 'psych' => $y];
        default:
            return ['physio' => 0, 'snc' => 0, 'psych' => 0];
    }
}

/**
 * Formats a session totals array into a human-readable breakdown string.
 * e.g. "16 S&C, 4 Physio, 8 Psychology"
 */
function patient_package_format_breakdown_string(array $totals): string
{
    $parts = [];
    if (($totals['physio'] ?? 0) > 0) {
        $parts[] = $totals['physio'] . ' Physio';
    }
    if (($totals['snc'] ?? 0) > 0) {
        $parts[] = $totals['snc'] . ' S&C';
    }
    if (($totals['psych'] ?? 0) > 0) {
        $parts[] = $totals['psych'] . ' Psychology';
    }

    return $parts ? implode(', ', $parts) : '0 sessions';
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

/**
 * Counts all non-cancelled, non-counselling session allocations for a registration.
 * Unlike patient_package_count_session_allocations which only counts COMPLETED/PAST,
 * this counts FUTURE ones too for booking guard.
 */
function patient_package_count_total_active_allocations(mysqli $conn, int $registrationId, ?string $packageStartedAtMysql): int
{
    $tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if (!$tbl || $tbl->num_rows === 0) return 0;
    
    $sql = "SELECT COUNT(*) AS c FROM session_allocations 
            WHERE registration_id = ? 
            AND LOWER(COALESCE(status,'')) != 'cancelled'
            AND LOWER(TRIM(COALESCE(session_type,''))) != 'counselling'";
    
    $hasStart = $packageStartedAtMysql !== null && trim($packageStartedAtMysql) !== '';
    if ($hasStart) {
        $sql .= " AND (scheduled_date >= DATE(?) OR status = 'Completed')";
        $st = $conn->prepare($sql);
        $st->bind_param("is", $registrationId, $packageStartedAtMysql);
    } else {
        $st = $conn->prepare($sql);
        $st->bind_param("i", $registrationId);
    }
    
    if (!$st->execute()) { $st->close(); return 0; }
    $res = $st->get_result();
    $r = $res ? $res->fetch_assoc() : null;
    $st->close();
    return (int)($r['c'] ?? 0);
}

/**
 * Gets global totals and used sessions summed across all departments.
 * Includes catalog fallback if DB row totals are missing.
 * 
 * @return array{total:int,used:int}
 */
function patient_package_get_global_credits(mysqli $conn, int $registrationId): array
{
    $today = date('Y-m-d');
    $q = $conn->prepare("
        SELECT package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, created_at
        FROM patient_packages
        WHERE registration_id = ? AND status = 'Active' AND validity_end_date >= ?
        ORDER BY id DESC LIMIT 1
    ");
    if (!$q) return ['total' => 0, 'used' => 0];
    
    $q->bind_param("is", $registrationId, $today);
    $q->execute();
    $res = $q->get_result();
    $pkg = $res ? $res->fetch_assoc() : null;
    $q->close();
    
    if (!$pkg) return ['total' => 0, 'used' => 0];
    
    $p_total = (int)($pkg['physio_total'] ?? 0);
    $s_total = (int)($pkg['snc_total'] ?? 0);
    $y_total = (int)($pkg['psych_total'] ?? 0);
    
    $p_used = (int)($pkg['physio_used'] ?? 0);
    $s_used = (int)($pkg['snc_used'] ?? 0);
    $y_used = (int)($pkg['psych_used'] ?? 0);
    
    // Catalog Fallback
    if ($p_total + $s_total + $y_total <= 1) {
        $cat = patient_package_catalog_session_totals((string)($pkg['package_name'] ?? ''));
        if (($cat['physio'] + $cat['snc'] + $cat['psych']) > 0) {
            $p_total = $cat['physio'];
            $s_total = $cat['snc'];
            $y_total = $cat['psych'];
        }
    }
    
    $total = $p_total + $s_total + $y_total;
    $used = $p_used + $s_used + $y_used;
    
    // Dynamic adjustment (max of column vs total allocations)
    $started_at = !empty($pkg['created_at']) ? (string)$pkg['created_at'] : null;
    $dynamic_used = patient_package_count_total_active_allocations($conn, $registrationId, $started_at);
    $used = max($used, $dynamic_used);
    
    return ['total' => $total, 'used' => min($used, $total)];
}

/**
 * Unified way to get total and used sessions for a specific athlete package department.
 * Handles catalog fallback (if DB row has 0/0/0) and ensures consistency between dashboard and booking.
 * 
 * @return array{total:int,used:int,remaining:int}
 */
function patient_package_get_available_credits(mysqli $conn, int $registrationId, string $deptType): array
{
    $deptType = strtolower(trim($deptType)); // 'physio', 'snc', or 'psych'
    $today = date('Y-m-d');
    
    // 1. Get latest active package
    $q = $conn->prepare("
        SELECT id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, created_at, validity_end_date
        FROM patient_packages
        WHERE registration_id = ? AND status = 'Active' AND validity_end_date >= ?
        ORDER BY id DESC LIMIT 1
    ");
    if (!$q) return ['total' => 0, 'used' => 0, 'remaining' => 0];
    
    $q->bind_param("is", $registrationId, $today);
    $q->execute();
    $res = $q->get_result();
    $pkg = $res ? $res->fetch_assoc() : null;
    $q->close();
    
    if (!$pkg) return ['total' => 0, 'used' => 0, 'remaining' => 0];
    
    $p_total = (int)($pkg['physio_total'] ?? 0);
    $s_total = (int)($pkg['snc_total'] ?? 0);
    $y_total = (int)($pkg['psych_total'] ?? 0);
    
    $p_used = (int)($pkg['physio_used'] ?? 0);
    $s_used = (int)($pkg['snc_used'] ?? 0);
    $y_used = (int)($pkg['psych_used'] ?? 0);
    
    // 2. Catalog Fallback if totals are missing (legacy or manual entry)
    if ($p_total + $s_total + $y_total <= 1) {
        $cat = patient_package_catalog_session_totals((string)($pkg['package_name'] ?? ''));
        if (($cat['physio'] + $cat['snc'] + $cat['psych']) > 0) {
            $p_total = $cat['physio'];
            $s_total = $cat['snc'];
            $y_total = $cat['psych'];
        }
    }
    
    // 3. Global Dynamic Limit
    $started_at = !empty($pkg['created_at']) ? (string)$pkg['created_at'] : null;
    $dynamic_used_total = patient_package_count_total_active_allocations($conn, $registrationId, $started_at);
    
    $res = ['total' => 0, 'used' => 0, 'remaining' => 0];
    if ($deptType === 'physio') {
        $res['total'] = $p_total;
        $res['used'] = $p_used;
    } elseif ($deptType === 'snc') {
        $res['total'] = $s_total;
        $res['used'] = $s_used;
    } elseif ($deptType === 'psych') {
        $res['total'] = $y_total;
        $res['used'] = $y_used;
    }
    
    // If the global column sum is outdated vs dynamic count, we must at least respect the total limit.
    $column_sum = $p_used + $s_used + $y_used;
    if ($dynamic_used_total > $column_sum) {
        // Distribute the "extra" to this department if we have some leeway?
        // Actually, just making sure overall used doesn't exceed total.
        // For simplicity, if dynamic > column_sum, we add the difference to the focal department's used count.
        $res['used'] += ($dynamic_used_total - $column_sum);
    }
    
    $res['remaining'] = max(0, $res['total'] - $res['used']);
    return $res;
}

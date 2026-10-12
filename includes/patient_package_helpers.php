<?php
/**
 * Known package session totals (must stay aligned with the package wallet creation logic
 * in ajax_assign_user_package.php, the IT/Admin console's package-assignment flow).
 *
 * @return array{physio:int,snc:int,psych:int}
 */
declare(strict_types=1);

function patient_package_extract_sessions(?string $str): int
{
    $str = strtolower(trim((string) $str));
    if ($str === '') {
        return 0;
    }
    if (strpos($str, 'single') !== false || strpos($str, 'per session') !== false) {
        return 1;
    }
    // For complex strings like "16 S&C + 4 Physio + 8-12 Psychology sessions"
    if (strpos($str, '+') !== false) {
        preg_match_all('/(\d+)/', $str, $matches);
        if (!empty($matches[0])) {
            $sum = 0;
            foreach ($matches[0] as $num) {
                $val = (int) $num;
                // Ignore large numbers that likely aren't session counts (e.g. years, phone numbers)
                if ($val > 0 && $val < 200) {
                    $sum += $val;
                }
            }

            return max(0, min(200, $sum));
        }
    }
    $res = 1;
    if (preg_match('/(\d+)\s*sessions?/', $str, $m)) {
        $res = (int) $m[1];
    } elseif (preg_match('/(\d+)/', $str, $m)) {
        $res = (int) $m[1];
    }

    // Safety cap to prevent UI loops if large numbers (like phone numbers or years) are processed
    return max(0, min(200, $res));
}

function patient_package_catalog_session_totals(string $packageLabel, ?mysqli $conn = null): array
{
    $k = strtolower(trim($packageLabel));
    if ($k === '') {
        return ['physio' => 0, 'snc' => 0, 'psych' => 0];
    }

    // Try to fetch from database if connection is provided
    if ($conn) {
        $stmt = $conn->prepare("SELECT duration_info FROM packages WHERE LOWER(TRIM(name)) = ? OR LOWER(TRIM(display_name)) = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("ss", $k, $k);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                if ($res && ($row = $res->fetch_assoc())) {
                    $dur = (string)($row['duration_info'] ?? '');
                    $total = patient_package_extract_sessions($dur);
                    
                    // HEURISTIC: Assign sessions based on name keywords if not specific in string
                    $p = 0; $s = 0; $y = 0;
                    if (stripos($k, 'physio') !== false || stripos($dur, 'physio') !== false) $p = $total;
                    elseif (stripos($k, 'snc') !== false || stripos($k, 'strength') !== false || stripos($dur, 'snc') !== false || stripos($dur, 'strength') !== false) $s = $total;
                    elseif (stripos($k, 'psych') !== false || stripos($dur, 'psych') !== false) $y = $total;
                    else $s = $total; // Default to S&C if unknown

                    $stmt->close();
                    return ['physio' => $p, 'snc' => $s, 'psych' => $y];
                }
            }
            $stmt->close();
        }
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
 * Proportions/scales catalog totals to match a target total session count.
 * E.g. if catalog says 1 S&C, and target total is 24, all 24 are assigned to S&C.
 * If catalog is multi-department (e.g. 4 Physio, 16 S&C, 8 Psych), it scales them.
 */
function patient_package_scale_catalog_to_total(array $catalog_totals, int $target_total): array
{
    if ($target_total <= 0) {
        return $catalog_totals;
    }

    $p = max(0, (int)($catalog_totals['physio'] ?? 0));
    $s = max(0, (int)($catalog_totals['snc'] ?? 0));
    $y = max(0, (int)($catalog_totals['psych'] ?? 0));

    $sum = $p + $s + $y;
    if ($sum <= 0) {
        // Fallback: assign all sessions to S&C by default
        return ['physio' => 0, 'snc' => $target_total, 'psych' => 0];
    }

    $non_zero_count = 0;
    if ($p > 0) $non_zero_count++;
    if ($s > 0) $non_zero_count++;
    if ($y > 0) $non_zero_count++;

    if ($non_zero_count === 1) {
        if ($p > 0) return ['physio' => $target_total, 'snc' => 0, 'psych' => 0];
        if ($s > 0) return ['physio' => 0, 'snc' => $target_total, 'psych' => 0];
        if ($y > 0) return ['physio' => 0, 'snc' => 0, 'psych' => $target_total];
    }

    // Proportional scaling for multi-department package
    $p_scaled = (int)round(($p / $sum) * $target_total);
    $s_scaled = (int)round(($s / $sum) * $target_total);
    $y_scaled = max(0, $target_total - $p_scaled - $s_scaled);

    return [
        'physio' => $p_scaled,
        'snc' => $s_scaled,
        'psych' => $y_scaled
    ];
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
 * Count calendar appointments that are booked (not cancelled),
 * not counselling (by service_type), and on/after package start when provided.
 */
function patient_package_count_booked_appointments(mysqli $conn, int $registrationId, ?string $packageStartedAtMysql, ?string $packageEndedAtMysql = null): int
{
    $tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
    if (!$tbl || $tbl->num_rows === 0) {
        return 0;
    }

    $excludeCounselling = "(a.service_type IS NULL OR (LOWER(TRIM(a.service_type)) NOT LIKE '%counsel%'))";
    $statusFilter = "LOWER(TRIM(COALESCE(a.status,''))) NOT IN ('cancelled', 'no-show') AND (LOWER(TRIM(COALESCE(a.status,''))) = 'completed' OR a.start_time <= NOW())";

    $hasStart = $packageStartedAtMysql !== null && trim($packageStartedAtMysql) !== '';
    $hasEnd = $packageEndedAtMysql !== null && trim($packageEndedAtMysql) !== '';

    $sql = "SELECT COUNT(*) AS c FROM appointments a WHERE a.registration_id = ? AND " . $statusFilter . " AND " . $excludeCounselling;
    $params = [$registrationId];
    $types = "i";

    if ($hasStart) {
        $sql .= " AND a.start_time >= ?";
        $params[] = $packageStartedAtMysql;
        $types .= "s";
    }
    if ($hasEnd) {
        $sql .= " AND a.start_time <= ?";
        $params[] = $packageEndedAtMysql;
        $types .= "s";
    }

    $st = $conn->prepare($sql);
    if (!$st) {
        return 0;
    }
    $st->bind_param($types, ...$params);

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
 * Counts all non-cancelled, non-counselling session allocations for a registration
 * belonging to a specific department type ('physio', 'snc', or 'psych').
 */
function patient_package_count_dept_active_allocations(mysqli $conn, int $registrationId, string $deptType, ?string $packageStartedAtMysql): int
{
    $tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if (!$tbl || $tbl->num_rows === 0) return 0;
    
    $deptType = strtolower(trim($deptType));
    
    $sql = "SELECT sa.id, d.name AS dept_name, s.department AS staff_dept
            FROM session_allocations sa
            LEFT JOIN departments d ON d.id = sa.department_id
            LEFT JOIN staff s ON s.staff_id = sa.staff_id
            WHERE sa.registration_id = ? 
            AND LOWER(COALESCE(sa.status,'')) != 'cancelled'
            AND LOWER(TRIM(COALESCE(sa.session_type,''))) != 'counselling'";
    
    $hasStart = $packageStartedAtMysql !== null && trim($packageStartedAtMysql) !== '';
    if ($hasStart) {
        $sql .= " AND (sa.scheduled_date >= DATE(?) OR sa.status = 'Completed')";
        $st = $conn->prepare($sql);
        $st->bind_param("is", $registrationId, $packageStartedAtMysql);
    } else {
        $st = $conn->prepare($sql);
        $st->bind_param("i", $registrationId);
    }
    
    if (!$st->execute()) { $st->close(); return 0; }
    $res = $st->get_result();
    $count = 0;
    while ($row = $res->fetch_assoc()) {
        $name = strtolower(trim($row['dept_name'] ?? $row['staff_dept'] ?? ''));
        if ($deptType === 'physio' && strpos($name, 'physio') !== false) {
            $count++;
        } elseif ($deptType === 'snc' && (strpos($name, 'strength') !== false || strpos($name, 'conditioning') !== false || strpos($name, 's and c') !== false || strpos($name, 's&c') !== false)) {
            $count++;
        } elseif ($deptType === 'psych' && strpos($name, 'psych') !== false) {
            $count++;
        }
    }
    $st->close();
    return $count;
}

/**
 * Sum *_used columns across all patient_packages rows for a registration (any status).
 *
 * @return array{physio:int,snc:int,psych:int}
 */
function patient_package_sum_used_columns_all_rows(mysqli $conn, int $registrationId): array
{
    $out = ['physio' => 0, 'snc' => 0, 'psych' => 0];
    $tbl = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if (!$tbl || $tbl->num_rows === 0) {
        return $out;
    }
    $r = $conn->query('SELECT COALESCE(SUM(physio_used),0) AS pu, COALESCE(SUM(snc_used),0) AS su, COALESCE(SUM(psych_used),0) AS yu FROM patient_packages WHERE registration_id = ' . (int) $registrationId);
    if ($r && ($row = $r->fetch_assoc())) {
        $out['physio'] = (int) ($row['pu'] ?? 0);
        $out['snc'] = (int) ($row['su'] ?? 0);
        $out['psych'] = (int) ($row['yu'] ?? 0);
    }

    return $out;
}

/**
 * Planned session totals from registrations + counselling (same sources as Athlete Dashboard Reports KPI cards).
 *
 * @return array{physio:int,snc:int,psych:int}
 */
function patient_package_planned_totals_from_counselling_notes(mysqli $conn, int $registrationId): array
{
    $out = ['physio' => 0, 'snc' => 0, 'psych' => 0];
    $tbl = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
    if (!$tbl || $tbl->num_rows === 0) {
        return $out;
    }
    $ccForm = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'");
    if (!$ccForm || $ccForm->num_rows === 0) {
        return $out;
    }
    $ccCr = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'created_at'");
    $hasCreated = $ccCr && $ccCr->num_rows > 0;
    $order = ($hasCreated ? 'ORDER BY created_at DESC, id DESC' : 'ORDER BY id DESC');
    $q = $conn->prepare("SELECT form_data FROM counselling_notes WHERE registration_id = ? {$order} LIMIT 1");
    if (!$q) {
        return $out;
    }
    $q->bind_param('i', $registrationId);
    $q->execute();
    $res = $q->get_result()->fetch_assoc();
    $q->close();
    if (!$res || empty($res['form_data'])) {
        return $out;
    }
    $fd = is_string($res['form_data']) ? json_decode($res['form_data'], true) : $res['form_data'];
    if (!is_array($fd)) {
        return $out;
    }
    $title = trim((string) ($fd['selected_package'] ?? ''));
    $getFormInt = static function (array $src, array $keys): ?int {
        foreach ($keys as $k) {
            if (!array_key_exists($k, $src)) {
                continue;
            }
            $v = $src[$k];
            if ($v === null || $v === '') {
                continue;
            }

            return max(0, (int) $v);
        }

        return null;
    };
    $directPhysio = $getFormInt($fd, ['custom_physio_total', 'physio_total', 'physiotherapy_total']);
    $directSnc = $getFormInt($fd, ['custom_snc_total', 'snc_total', 'strength_total']);
    $directPsych = $getFormInt($fd, ['custom_psych_total', 'psych_total', 'psychology_total']);

    $totalsKpi = null;
    if ($directPhysio !== null || $directSnc !== null || $directPsych !== null) {
        $totalsKpi = [
            'physio' => (int) ($directPhysio ?? 0),
            'snc' => (int) ($directSnc ?? 0),
            'psych' => (int) ($directPsych ?? 0),
        ];
    }
    if ($totalsKpi === null) {
        $totalsKpi = patient_package_custom_totals_from_form_data($fd);
    }
    if ($totalsKpi === null && $title !== '') {
        $totalsKpi = patient_package_catalog_session_totals($title);
    }
    if (is_array($totalsKpi)) {
        $out['physio'] = (int) ($totalsKpi['physio'] ?? 0);
        $out['snc'] = (int) ($totalsKpi['snc'] ?? 0);
        $out['psych'] = (int) ($totalsKpi['psych'] ?? 0);
    }

    return $out;
}

/**
 * Planned totals from athlete registration snapshot + counselling fallback (aligned with athlete_dashboard Reports KPI).
 *
 * @return array{physio:int,snc:int,psych:int}
 */
function patient_package_planned_totals_from_registration(mysqli $conn, int $registrationId): array
{
    $out = ['physio' => 0, 'snc' => 0, 'psych' => 0];
    $stmt = $conn->prepare('SELECT package_selected, package_physio_sessions, package_snc_sessions, package_psych_sessions FROM registrations WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return patient_package_planned_totals_from_counselling_notes($conn, $registrationId);
    }
    $stmt->bind_param('i', $registrationId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return patient_package_planned_totals_from_counselling_notes($conn, $registrationId);
    }
    $stored_pkg_name = trim((string) ($row['package_selected'] ?? ''));
    $stored_physio = max(0, (int) ($row['package_physio_sessions'] ?? 0));
    $stored_snc = max(0, (int) ($row['package_snc_sessions'] ?? 0));
    $stored_psych = max(0, (int) ($row['package_psych_sessions'] ?? 0));
    if ($stored_pkg_name !== '' && $stored_pkg_name !== 'Custom_Package') {
        $recomputed = patient_package_catalog_session_totals($stored_pkg_name);
        if (($recomputed['physio'] + $recomputed['snc'] + $recomputed['psych']) > 0) {
            $stored_physio = (int) $recomputed['physio'];
            $stored_snc = (int) $recomputed['snc'];
            $stored_psych = (int) $recomputed['psych'];
        }
    }
    if ($stored_physio > 0 || $stored_snc > 0 || $stored_psych > 0 || $stored_pkg_name !== '') {
        $out['physio'] = max($out['physio'], $stored_physio);
        $out['snc'] = max($out['snc'], $stored_snc);
        $out['psych'] = max($out['psych'], $stored_psych);
    }
    if ($out['physio'] + $out['snc'] + $out['psych'] <= 0) {
        $chk_up = $conn->query("SHOW TABLES LIKE 'user_packages'");
        if ($chk_up && $chk_up->num_rows > 0) {
            $stUp = $conn->prepare("
                SELECT p.name, p.duration_info, up.total_sessions
                FROM user_packages up
                JOIN packages p ON p.id = up.package_id
                WHERE up.registration_id = ?
                LIMIT 1
            ");
            if ($stUp) {
                $stUp->bind_param('i', $registrationId);
                $stUp->execute();
                $rup = $stUp->get_result();
                if ($rup && ($wup = $rup->fetch_assoc())) {
                    $up_name = (string)($wup['name'] ?? '');
                    $total = (int)($wup['total_sessions'] ?? 0);
                    if ($total <= 0) {
                        $total = patient_package_extract_sessions((string)($wup['duration_info'] ?? ''));
                    }
                    $pArr = patient_package_catalog_session_totals($up_name, $conn);
                    $pArrScaled = patient_package_scale_catalog_to_total($pArr, $total);
                    $out['physio'] = $pArrScaled['physio'];
                    $out['snc'] = $pArrScaled['snc'];
                    $out['psych'] = $pArrScaled['psych'];
                }
                $stUp->close();
            }
        }
    }

    if ($out['physio'] + $out['snc'] + $out['psych'] > 0) {
        return $out;
    }

    return patient_package_planned_totals_from_counselling_notes($conn, $registrationId);
}

function patient_package_earliest_wallet_created(mysqli $conn, int $registrationId): ?string
{
    $tbl = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if (!$tbl || $tbl->num_rows === 0) {
        return null;
    }
    $ccPp = $conn->query("SHOW COLUMNS FROM patient_packages LIKE 'created_at'");
    if (!$ccPp || $ccPp->num_rows === 0) {
        return null;
    }
    $r = $conn->query('SELECT MIN(created_at) AS t FROM patient_packages WHERE registration_id = ' . (int) $registrationId);
    if ($r && ($row = $r->fetch_assoc()) && !empty($row['t'])) {
        return (string) $row['t'];
    }

    return null;
}

function patient_package_counselling_started_at_fallback(mysqli $conn, int $registrationId): ?string
{
    $tbl = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
    if (!$tbl || $tbl->num_rows === 0) {
        return null;
    }
    $ccCn = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'created_at'");
    $hasC = $ccCn && $ccCn->num_rows > 0;
    $col = $hasC ? 'created_at' : 'note_date';
    $r = $conn->query('SELECT MIN(' . $col . ') AS t FROM counselling_notes WHERE registration_id = ' . (int) $registrationId);
    if ($r && ($row = $r->fetch_assoc()) && !empty($row['t'])) {
        return (string) $row['t'];
    }

    return null;
}

/**
 * Merge active wallet rows with planned totals from registration/counselling (Reports page) and usage across all wallet rows.
 *
 * @return array{p_total:int,s_total:int,y_total:int,p_used:int,s_used:int,y_used:int,earliest_created:?string}|null
 */
function patient_package_aggregate_for_booking(mysqli $conn, int $registrationId): ?array
{
    $planned = patient_package_planned_totals_from_registration($conn, $registrationId);
    $agg = patient_package_aggregate_active_buckets($conn, $registrationId);
    $sumAll = patient_package_sum_used_columns_all_rows($conn, $registrationId);

    $p_total = max($agg['p_total'] ?? 0, $planned['physio']);
    $s_total = max($agg['s_total'] ?? 0, $planned['snc']);
    $y_total = max($agg['y_total'] ?? 0, $planned['psych']);

    $p_used = max($agg['p_used'] ?? 0, $sumAll['physio']);
    $s_used = max($agg['s_used'] ?? 0, $sumAll['snc']);
    $y_used = max($agg['y_used'] ?? 0, $sumAll['psych']);

    if ($p_total + $s_total + $y_total <= 0) {
        return null;
    }

    $earliest = $agg['earliest_created'] ?? patient_package_earliest_wallet_created($conn, $registrationId);
    if ($earliest === null) {
        $earliest = patient_package_counselling_started_at_fallback($conn, $registrationId);
    }

    return [
        'p_total' => $p_total,
        's_total' => $s_total,
        'y_total' => $y_total,
        'p_used' => $p_used,
        's_used' => $s_used,
        'y_used' => $y_used,
        'earliest_created' => $earliest,
    ];
}

/**
 * Effective per-department totals for one patient_packages row (catalog fallback when DB totals are empty).
 *
 * @return array{0:int,1:int,2:int} [physio_total, snc_total, psych_total]
 */
function patient_package_row_effective_totals(array $row): array
{
    $p_total = (int) ($row['physio_total'] ?? 0);
    $s_total = (int) ($row['snc_total'] ?? 0);
    $y_total = (int) ($row['psych_total'] ?? 0);
    if ($p_total + $s_total + $y_total <= 1) {
        $cat = patient_package_catalog_session_totals((string) ($row['package_name'] ?? ''));
        if (($cat['physio'] + $cat['snc'] + $cat['psych']) > 0) {
            $p_total = $cat['physio'];
            $s_total = $cat['snc'];
            $y_total = $cat['psych'];
        }
    }

    return [$p_total, $s_total, $y_total];
}

/**
 * Active package rows: status active (case-insensitive), validity not ended (NULL end date allowed).
 *
 * @return list<array<string,mixed>>
 */
function patient_package_fetch_active_rows(mysqli $conn, int $registrationId): array
{
    $today = date('Y-m-d');
    $q = $conn->prepare("
        SELECT id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, created_at, validity_end_date, status
        FROM patient_packages
        WHERE registration_id = ?
        AND LOWER(TRIM(COALESCE(status, ''))) = 'active'
        AND (validity_end_date IS NULL OR validity_end_date >= ?)
        ORDER BY id ASC
    ");
    if (!$q) {
        return [];
    }
    $q->bind_param('is', $registrationId, $today);
    $q->execute();
    $res = $q->get_result();
    $rows = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    $q->close();

    return $rows;
}

/**
 * Sum session buckets across all active packages (fixes “latest row only” hiding credits on older rows).
 *
 * @return array{p_total:int,s_total:int,y_total:int,p_used:int,s_used:int,y_used:int,earliest_created:?string}|null
 */
function patient_package_aggregate_active_buckets(mysqli $conn, int $registrationId): ?array
{
    $p_total = $s_total = $y_total = 0;
    $p_used = $s_used = $y_used = 0;
    $earliest_created = null;

    $rows = patient_package_fetch_active_rows($conn, $registrationId);
    foreach ($rows as $row) {
        [$pt, $st, $yt] = patient_package_row_effective_totals($row);
        $p_total += $pt;
        $s_total += $st;
        $y_total += $yt;
        $p_used += (int) ($row['physio_used'] ?? 0);
        $s_used += (int) ($row['snc_used'] ?? 0);
        $y_used += (int) ($row['psych_used'] ?? 0);
        $c = $row['created_at'] ?? null;
        if (!empty($c) && ($earliest_created === null || (string) $c < $earliest_created)) {
            $earliest_created = (string) $c;
        }
    }

    // MERGE with user_packages if available
    $stUp = $conn->prepare("
        SELECT p.name, up.completed_sessions, up.remaining_sessions, up.total_sessions, p.duration_info, up.updated_at
        FROM user_packages up
        JOIN packages p ON p.id = up.package_id
        WHERE up.registration_id = ?
        ORDER BY up.updated_at DESC LIMIT 1
    ");
    if ($stUp) {
        $stUp->bind_param('i', $registrationId);
        if ($stUp->execute()) {
            $rup = $stUp->get_result();
            if ($rup && ($wup = $rup->fetch_assoc())) {
                $up_name = (string)($wup['name'] ?? '');
                $up_total = (int)($wup['total_sessions'] ?? 0);
                if ($up_total <= 0) {
                    $up_total = patient_package_extract_sessions((string)($wup['duration_info'] ?? ''));
                }
                $up_used = (int)($wup['completed_sessions'] ?? 0);
                
                // If it's a newer assignment or we have no patient_packages rows
                $up_time = $wup['updated_at'] ?? '0000-00-00 00:00:00';
                if ($rows === [] || ($earliest_created !== null && $up_time > $earliest_created)) {
                    // Update totals based on the active assignment if they are greater than what we found
                    $pArr = patient_package_catalog_session_totals($up_name, $conn);
                    $pArrScaled = patient_package_scale_catalog_to_total($pArr, $up_total);
                    
                    $p_total = max($p_total, $pArrScaled['physio']);
                    $s_total = max($s_total, $pArrScaled['snc']);
                    $y_total = max($y_total, $pArrScaled['psych']);
                    
                    // We can't easily know WHICH bucket the COMPLETED sessions belong to from user_packages
                    // So we only update the 'used' if the total 'used' across all buckets is less than up_used
                    $current_used_sum = $p_used + $s_used + $y_used;
                    if ($up_used > $current_used_sum) {
                        $diff = $up_used - $current_used_sum;
                        // Favor adding to the bucket with most capacity
                        if ($s_total > $s_used) $s_used += $diff;
                        elseif ($p_total > $p_used) $p_used += $diff;
                        elseif ($y_total > $y_used) $y_used += $diff;
                    }
                }
            }
        }
        $stUp->close();
    }

    return [
        'p_total' => $p_total,
        's_total' => $s_total,
        'y_total' => $y_total,
        'p_used' => $p_used,
        's_used' => $s_used,
        'y_used' => $y_used,
        'earliest_created' => $earliest_created,
    ];
}

/**
 * When no active patient_packages row has spare capacity, insert a new Active row covering remaining entitlement (from Reports-aligned planned totals).
 */
function patient_package_increment_dept_used_fallback_insert(mysqli $conn, int $registrationId, string $creditType): bool
{
    $planned = patient_package_planned_totals_from_registration($conn, $registrationId);
    $sumAll = patient_package_sum_used_columns_all_rows($conn, $registrationId);
    $today = date('Y-m-d');
    $end = date('Y-m-d', strtotime($today . ' +365 days'));

    $pkgName = 'Athlete package';
    $sr = $conn->prepare('SELECT package_selected FROM registrations WHERE id = ? LIMIT 1');
    if ($sr) {
        $sr->bind_param('i', $registrationId);
        $sr->execute();
        $pr = $sr->get_result()->fetch_assoc();
        $sr->close();
        if ($pr && trim((string) ($pr['package_selected'] ?? '')) !== '') {
            $pkgName = substr(trim((string) $pr['package_selected']), 0, 100);
        }
    }

    $remPhysio = max(0, $planned['physio'] - $sumAll['physio']);
    $remSnc = max(0, $planned['snc'] - $sumAll['snc']);
    $remPsych = max(0, $planned['psych'] - $sumAll['psych']);

    if ($creditType === 'physio') {
        if ($remPhysio <= 0) {
            return false;
        }
        $ins = $conn->prepare('INSERT INTO patient_packages (registration_id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date, status) VALUES (?, ?, ?, 1, 0, 0, 0, 0, ?, \'Active\')');
        if (!$ins) {
            return false;
        }
        $ins->bind_param('isis', $registrationId, $pkgName, $remPhysio, $end);

        return $ins->execute();
    }
    if ($creditType === 'snc') {
        if ($remSnc <= 0) {
            return false;
        }
        $ins = $conn->prepare('INSERT INTO patient_packages (registration_id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date, status) VALUES (?, ?, 0, 0, ?, 1, 0, 0, ?, \'Active\')');
        if (!$ins) {
            return false;
        }
        $ins->bind_param('isis', $registrationId, $pkgName, $remSnc, $end);

        return $ins->execute();
    }
    if ($creditType === 'psych') {
        if ($remPsych <= 0) {
            return false;
        }
        $ins = $conn->prepare('INSERT INTO patient_packages (registration_id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date, status) VALUES (?, ?, 0, 0, 0, 0, ?, 1, ?, \'Active\')');
        if (!$ins) {
            return false;
        }
        $ins->bind_param('isis', $registrationId, $pkgName, $remPsych, $end);

        return $ins->execute();
    }

    return false;
}

/**
 * Increment used on the first active wallet row with capacity (FIFO); if none, insert a row for remaining entitlement from registration/counselling totals.
 */
function patient_package_increment_dept_used(mysqli $conn, int $registrationId, string $creditType): bool
{
    $creditType = strtolower(trim($creditType));
    if (!in_array($creditType, ['physio', 'snc', 'psych'], true)) {
        return false;
    }

    // Try to increment the counter in the new user_packages table first
    $chk_up = $conn->query("SHOW TABLES LIKE 'user_packages'");
    if ($chk_up && $chk_up->num_rows > 0) {
        $stUp = $conn->prepare("UPDATE user_packages SET completed_sessions = completed_sessions + 1, remaining_sessions = remaining_sessions - 1, updated_at = CURRENT_TIMESTAMP WHERE registration_id = ? AND remaining_sessions > 0");
        if ($stUp) {
            $stUp->bind_param('i', $registrationId);
            $stUp->execute();
            // If we updated user_packages, we don't return true immediately, 
            // we ALSO try to update patient_packages for granular bucket reporting.
            $stUp->close();
        }
    }

    $rows = patient_package_fetch_active_rows($conn, $registrationId);
    foreach ($rows as $row) {
        [$pt, $st, $yt] = patient_package_row_effective_totals($row);
        $pu = (int) ($row['physio_used'] ?? 0);
        $su = (int) ($row['snc_used'] ?? 0);
        $yu = (int) ($row['psych_used'] ?? 0);
        $can = false;
        if ($creditType === 'physio' && $pu < $pt) {
            $can = true;
            $pu++;
        } elseif ($creditType === 'snc' && $su < $st) {
            $can = true;
            $su++;
        } elseif ($creditType === 'psych' && $yu < $yt) {
            $can = true;
            $yu++;
        }
        if (!$can) {
            continue;
        }
        $pkg_id = (int) ($row['id'] ?? 0);
        if ($pkg_id <= 0) {
            return false;
        }
        $upd = $conn->prepare('UPDATE patient_packages SET physio_used = ?, snc_used = ?, psych_used = ?, status = CASE WHEN ? >= physio_total AND ? >= snc_total AND ? >= psych_total THEN \'Completed\' ELSE status END WHERE id = ?');
        if (!$upd) {
            return false;
        }
        $upd->bind_param('iiiiiii', $pu, $su, $yu, $pu, $su, $yu, $pkg_id);
        $ok = $upd->execute();
        $upd->close();

        return $ok;
    }

    return patient_package_increment_dept_used_fallback_insert($conn, $registrationId, $creditType);
}

/**
 * Gets global totals and used sessions summed across all departments.
 * Includes catalog fallback if DB row totals are missing.
 * 
 * @return array{total:int,used:int}
 */
function patient_package_get_global_credits(mysqli $conn, int $registrationId): array
{
    $agg = patient_package_aggregate_for_booking($conn, $registrationId);
    if ($agg === null) {
        return ['total' => 0, 'used' => 0];
    }

    $p_total = $agg['p_total'];
    $s_total = $agg['s_total'];
    $y_total = $agg['y_total'];
    $p_used = $agg['p_used'];
    $s_used = $agg['s_used'];
    $y_used = $agg['y_used'];

    $total = $p_total + $s_total + $y_total;
    $used = $p_used + $s_used + $y_used;

    $started_at = $agg['earliest_created'];
    $dynamic_used = patient_package_count_total_active_allocations($conn, $registrationId, $started_at);
    $used = max($used, $dynamic_used);

    return ['total' => $total, 'used' => min($used, $total)];
}

/**
 * Unified way to get total and used sessions for a specific athlete package department.
 * Handles catalog fallback (if DB row has 0/0/0) and ensures consistency between dashboard and booking.
 * Sums across all active, non-expired package rows (not only the newest id) so physio credits on an
 * older wallet are not ignored when a newer row is S&C-only or another program.
 * 
 * @return array{total:int,used:int,remaining:int}
 */
function patient_package_get_available_credits(mysqli $conn, int $registrationId, string $deptType): array
{
    $deptType = strtolower(trim($deptType)); // 'physio', 'snc', or 'psych'
    $agg = patient_package_aggregate_for_booking($conn, $registrationId);
    if ($agg === null) {
        return ['total' => 0, 'used' => 0, 'remaining' => 0];
    }

    $p_total = $agg['p_total'];
    $s_total = $agg['s_total'];
    $y_total = $agg['y_total'];
    $p_used = $agg['p_used'];
    $s_used = $agg['s_used'];
    $y_used = $agg['y_used'];

    $started_at = $agg['earliest_created'];
    $dynamic_used_dept = patient_package_count_dept_active_allocations($conn, $registrationId, $deptType, $started_at);

    $res = ['total' => 0, 'used' => 0, 'remaining' => 0];
    if ($deptType === 'physio') {
        $res['total'] = $p_total;
        $res['used'] = max($p_used, $dynamic_used_dept);
    } elseif ($deptType === 'snc') {
        $res['total'] = $s_total;
        $res['used'] = max($s_used, $dynamic_used_dept);
    } elseif ($deptType === 'psych') {
        $res['total'] = $y_total;
        $res['used'] = max($y_used, $dynamic_used_dept);
    } else {
        return ['total' => 0, 'used' => 0, 'remaining' => 0];
    }

    $res['remaining'] = max(0, $res['total'] - $res['used']);

    return $res;
}

/**
 * Parses the counselling_notes_summary string into structured components.
 * Expected format: [BREAKDOWN: 16 Physio, 4 S&C] - [REMARKS: Some text here]
 * 
 * @param string|null $summary
 * @return array{breakdown: list<string>, remarks: string}
 */
function patient_package_parse_summary_note(?string $summary): array
{
    $summary = trim((string)$summary);
    $out = ['breakdown' => [], 'remarks' => ''];
    if ($summary === '') {
        return $out;
    }

    // Pattern for [TYPE: content]
    preg_match_all('/\[(BREAKDOWN|REMARKS):\s*([^\]]+)\]/i', $summary, $matches, PREG_SET_ORDER);
    
    foreach ($matches as $m) {
        $type = strtoupper($m[1]);
        $content = trim($m[2]);
        if ($type === 'BREAKDOWN') {
            $parts = preg_split('/\s*,\s*/', $content);
            if ($parts) {
                foreach ($parts as $p) {
                    $p = trim($p);
                    if ($p !== '') {
                        $out['breakdown'][] = $p;
                    }
                }
            }
        } elseif ($type === 'REMARKS') {
            $out['remarks'] = $content;
        }
    }
    
    // Simple fallback if regex fails to find structured tags
    if (empty($out['breakdown']) && empty($out['remarks'])) {
        if (stripos($summary, 'REMARKS:') !== false) {
             $parts = preg_split('/REMARKS:\s*/i', $summary);
             if (isset($parts[1])) $out['remarks'] = trim($parts[1]);
        } else {
             $out['remarks'] = $summary; // Just return the whole thing as remarks
        }
    }

    return $out;
}

/**
 * Recalculates and updates completed and remaining sessions for all user packages
 * based on non-cancelled, non-counselling appointments booked on/after their package start date.
 */
function patient_package_sync_all_user_packages(mysqli $conn): void
{
    $tbl_appt_chk = $conn->query("SHOW TABLES LIKE 'appointments'");
    if (!$tbl_appt_chk || $tbl_appt_chk->num_rows === 0) {
        return;
    }
    
    $conn->query("
        UPDATE user_packages up
        JOIN (
            SELECT up_sub.id, COUNT(a.id) AS booked_count
            FROM user_packages up_sub
            LEFT JOIN appointments a ON a.registration_id = up_sub.registration_id
                AND LOWER(TRIM(COALESCE(a.status,''))) NOT IN ('cancelled', 'no-show')
                AND (LOWER(TRIM(COALESCE(a.status,''))) = 'completed' OR a.start_time <= NOW())
                AND (a.service_type IS NULL OR LOWER(TRIM(a.service_type)) NOT LIKE '%counsel%')
                AND (up_sub.package_start_date IS NULL OR a.start_time >= CONCAT(up_sub.package_start_date, ' 00:00:00'))
                AND (up_sub.package_end_date IS NULL OR a.start_time <= CONCAT(up_sub.package_end_date, ' 23:59:59'))
            GROUP BY up_sub.id
        ) AS counts ON up.id = counts.id
        SET up.completed_sessions = IF(counts.booked_count > up.total_sessions AND up.total_sessions > 0, up.total_sessions, counts.booked_count),
            up.remaining_sessions = GREATEST(0, up.total_sessions - IF(counts.booked_count > up.total_sessions AND up.total_sessions > 0, up.total_sessions, counts.booked_count))
    ");
}

/**
 * Recalculates and updates completed and remaining sessions for a specific user package
 * based on non-cancelled, non-counselling appointments booked on/after their package start date.
 */
function patient_package_sync_user_package(mysqli $conn, int $registrationId): void
{
    $tbl_appt_chk = $conn->query("SHOW TABLES LIKE 'appointments'");
    if (!$tbl_appt_chk || $tbl_appt_chk->num_rows === 0) {
        return;
    }
    
    $conn->query("
        UPDATE user_packages up
        JOIN (
            SELECT up_sub.id, COUNT(a.id) AS booked_count
            FROM user_packages up_sub
            LEFT JOIN appointments a ON a.registration_id = up_sub.registration_id
                AND LOWER(TRIM(COALESCE(a.status,''))) NOT IN ('cancelled', 'no-show')
                AND (LOWER(TRIM(COALESCE(a.status,''))) = 'completed' OR a.start_time <= NOW())
                AND (a.service_type IS NULL OR LOWER(TRIM(a.service_type)) NOT LIKE '%counsel%')
                AND (up_sub.package_start_date IS NULL OR a.start_time >= CONCAT(up_sub.package_start_date, ' 00:00:00'))
                AND (up_sub.package_end_date IS NULL OR a.start_time <= CONCAT(up_sub.package_end_date, ' 23:59:59'))
            WHERE up_sub.registration_id = " . (int)$registrationId . "
            GROUP BY up_sub.id
        ) AS counts ON up.id = counts.id
        SET up.completed_sessions = IF(counts.booked_count > up.total_sessions AND up.total_sessions > 0, up.total_sessions, counts.booked_count),
            up.remaining_sessions = GREATEST(0, up.total_sessions - IF(counts.booked_count > up.total_sessions AND up.total_sessions > 0, up.total_sessions, counts.booked_count))
        WHERE up.registration_id = " . (int)$registrationId . "
    ");
}


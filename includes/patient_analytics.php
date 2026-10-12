<?php
/**
 * Shared query logic for the IT "Analytics" tab (patient registrations + payments).
 * Used by both ajax_patient_analytics.php (UI) and export_patient_analytics.php (.xlsx export)
 * so the two can never drift out of sync.
 */
require_once __DIR__ . '/../billing_calculator.php';

function pa_table_exists(mysqli $conn, string $table): bool
{
    $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return (bool) ($res && $res->num_rows > 0);
}

function pa_valid_date(?string $d): ?string
{
    return ($d !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) ? $d : null;
}

/**
 * Resolves the active filter into a concrete [from, to] date range.
 * Returns null when no valid filter is selected — callers must show no data in that case.
 */
function pa_resolve_range(string $filter, ?string $customFrom, ?string $customTo): ?array
{
    $today = date('Y-m-d');
    if ($filter === 'last7') {
        return ['from' => date('Y-m-d', strtotime($today . ' -6 days')), 'to' => $today];
    }
    if ($filter === 'last30') {
        return ['from' => date('Y-m-d', strtotime($today . ' -29 days')), 'to' => $today];
    }
    if ($filter === 'custom') {
        $from = pa_valid_date($customFrom);
        $to = pa_valid_date($customTo);
        if ($from === null || $to === null || $from > $to) {
            return null;
        }
        return ['from' => $from, 'to' => $to];
    }
    return null;
}

function pa_map_client_type(mysqli $conn, int $registrationId): string
{
    try {
        $cat = strtoupper((string) detect_billing_category($conn, $registrationId));
    } catch (Exception $e) {
        return 'Paid';
    }
    if ($cat === 'DYES') {
        return 'DYES';
    }
    if ($cat === 'VIP') {
        return 'VIP';
    }
    return 'Paid';
}

/**
 * Main "Patient Registration Analytics" list for [from, to] (inclusive), by registrations.reg_date.
 * One row per registration; excludes bulk data-migration imports (project_id set), matching the
 * convention already used for registration listings elsewhere (e.g. admin_payroll.php).
 */
function pa_fetch_patients(mysqli $conn, string $from, string $to): array
{
    $hasUserPackages = pa_table_exists($conn, 'user_packages');
    $hasPackages = pa_table_exists($conn, 'packages');
    $hasPaymentHistory = pa_table_exists($conn, 'payment_history');
    $hasInvoices = pa_table_exists($conn, 'invoices');
    $hasInvoiceLines = pa_table_exists($conn, 'invoice_lines');

    $regRes = $conn->query("SELECT id, full_name, reg_date
        FROM registrations
        WHERE DATE(reg_date) BETWEEN '$from' AND '$to' AND (project_id IS NULL OR project_id = 0)
        ORDER BY reg_date ASC, id ASC");

    $rows = [];
    $regIds = [];
    if ($regRes) {
        while ($r = $regRes->fetch_assoc()) {
            $rid = (int) $r['id'];
            $regIds[] = $rid;
            $rows[$rid] = [
                'registration_id' => $rid,
                'reg_date' => $r['reg_date'],
                'name' => $r['full_name'],
                'service_name' => '—',
                'client_type' => 'Paid',
                'package_name' => null,
                'package_amount' => 0.0,
                'payment_total' => 0.0,
                'payment_date' => null,
                'payment_status' => 'Unpaid',
            ];
        }
    }

    if (empty($regIds)) {
        return [];
    }
    $idList = implode(',', array_map('intval', $regIds));

    // Package: latest user_packages row per patient (this is the package system that actually
    // tracks a collected $ amount, unlike the older per-department session-credit table).
    if ($hasUserPackages) {
        $pkgSql = "SELECT up.registration_id, up.package_amount, up.custom_package_name" .
            ($hasPackages ? ", p.display_name" : "") . "
            FROM user_packages up" .
            ($hasPackages ? " LEFT JOIN packages p ON p.id = up.package_id" : "") . "
            WHERE up.registration_id IN ($idList)
            ORDER BY up.assigned_at DESC, up.id DESC";
        $pkgRes = $conn->query($pkgSql);
        if ($pkgRes) {
            while ($r = $pkgRes->fetch_assoc()) {
                $rid = (int) $r['registration_id'];
                if (!isset($rows[$rid]) || $rows[$rid]['package_name'] !== null) {
                    continue; // already have this patient's latest package (rows are DESC)
                }
                $name = trim((string) ($r['custom_package_name'] ?? ''));
                if ($name === '' && $hasPackages) {
                    $name = trim((string) ($r['display_name'] ?? ''));
                }
                $rows[$rid]['package_name'] = $name !== '' ? $name : 'Package';
                $rows[$rid]['package_amount'] = (float) $r['package_amount'];
            }
        }
    }

    // Payments: aggregate total collected + most recent payment date per patient.
    if ($hasPaymentHistory) {
        $payRes = $conn->query("SELECT registration_id, SUM(amount_paid) AS total, MAX(payment_date) AS last_date
            FROM payment_history WHERE registration_id IN ($idList) GROUP BY registration_id");
        if ($payRes) {
            while ($r = $payRes->fetch_assoc()) {
                $rid = (int) $r['registration_id'];
                if (!isset($rows[$rid])) {
                    continue;
                }
                $total = (float) $r['total'];
                $rows[$rid]['payment_total'] = $total;
                $rows[$rid]['payment_date'] = $r['last_date'];
                $rows[$rid]['payment_status'] = $total > 0 ? 'Paid' : 'Unpaid';
            }
        }
    }

    // Service: the treatment/description line item(s) entered when completing this patient's
    // most recent bill (invoice_lines.description), not a proxy field from the registration form.
    if ($hasPaymentHistory && $hasInvoices && $hasInvoiceLines) {
        $svcRes = $conn->query("SELECT ph.registration_id, ph.id AS payment_id, il.description
            FROM payment_history ph
            INNER JOIN invoices inv ON inv.invoice_id = ph.invoice_id
            INNER JOIN invoice_lines il ON il.invoice_pk = inv.id
            WHERE ph.registration_id IN ($idList)
            ORDER BY ph.payment_date DESC, ph.id DESC, il.id ASC");
        $latestPaymentId = [];
        if ($svcRes) {
            while ($r = $svcRes->fetch_assoc()) {
                $rid = (int) $r['registration_id'];
                if (!isset($rows[$rid])) {
                    continue;
                }
                $paymentId = (int) $r['payment_id'];
                if (!isset($latestPaymentId[$rid])) {
                    // First row seen for this patient = its most recent payment (query is ordered DESC).
                    $latestPaymentId[$rid] = $paymentId;
                    $rows[$rid]['service_name'] = $r['description'];
                } elseif ($latestPaymentId[$rid] === $paymentId) {
                    // Additional line item(s) on that same invoice.
                    $rows[$rid]['service_name'] .= ', ' . $r['description'];
                }
            }
        }
    }

    foreach ($rows as $rid => &$row) {
        $row['client_type'] = pa_map_client_type($conn, $rid);
    }
    unset($row);

    return array_values($rows);
}

/**
 * Aggregate summary stats computed from the already-fetched patient list (so the UI and the
 * export always agree, since both derive the summary from the exact same rows).
 */
function pa_compute_summary(array $patients): array
{
    $totalPatients = count($patients);
    $dyes = 0;
    $paidCount = 0;
    $vip = 0;
    $totalRevenue = 0.0;
    $revenueByService = [];
    $revenueFromPackages = 0.0;
    $packageEnrollments = 0;

    foreach ($patients as $p) {
        if ($p['client_type'] === 'DYES') {
            $dyes++;
        } elseif ($p['client_type'] === 'VIP') {
            $vip++;
        } else {
            $paidCount++;
        }
        $totalRevenue += $p['payment_total'];
        $svc = $p['service_name'] !== '' ? $p['service_name'] : '—';
        $revenueByService[$svc] = ($revenueByService[$svc] ?? 0.0) + $p['payment_total'];
        if ($p['package_name'] !== null) {
            $packageEnrollments++;
            $revenueFromPackages += $p['package_amount'];
        }
    }

    arsort($revenueByService);

    return [
        'total_patients' => $totalPatients,
        'dyes_count' => $dyes,
        'paid_count' => $paidCount,
        'vip_count' => $vip,
        'total_revenue' => $totalRevenue,
        'revenue_by_service' => $revenueByService,
        'revenue_from_packages' => $revenueFromPackages,
        'package_enrollments' => $packageEnrollments,
        'average_payment_per_patient' => $totalPatients > 0 ? ($totalRevenue / $totalPatients) : 0.0,
    ];
}

/**
 * Itemized payment history for a single patient (used by the modal / side panel).
 */
function pa_fetch_payment_history(mysqli $conn, int $registrationId): array
{
    $hasPaymentHistory = pa_table_exists($conn, 'payment_history');
    $hasInvoices = pa_table_exists($conn, 'invoices');
    $hasInvoiceLines = pa_table_exists($conn, 'invoice_lines');

    $history = [];
    if ($hasPaymentHistory) {
        $sql = "SELECT ph.id, ph.amount_paid, ph.payment_mode, ph.payment_date, ph.utr_no, ph.invoice_id" .
            ($hasInvoices ? ", inv.status AS invoice_status, inv.id AS invoice_pk" : "") . "
            FROM payment_history ph" .
            ($hasInvoices ? " LEFT JOIN invoices inv ON inv.invoice_id = ph.invoice_id" : "") . "
            WHERE ph.registration_id = " . (int) $registrationId . "
            ORDER BY ph.payment_date DESC, ph.id DESC";
        $res = $conn->query($sql);
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $services = [];
                if ($hasInvoiceLines && !empty($r['invoice_pk'])) {
                    $lineRes = $conn->query("SELECT description FROM invoice_lines WHERE invoice_pk = " . (int) $r['invoice_pk']);
                    if ($lineRes) {
                        while ($l = $lineRes->fetch_assoc()) {
                            $services[] = $l['description'];
                        }
                    }
                }
                $history[] = [
                    'payment_date' => $r['payment_date'],
                    'amount' => (float) $r['amount_paid'],
                    'mode' => $r['payment_mode'],
                    'utr_no' => $r['utr_no'],
                    'status' => (float) $r['amount_paid'] > 0 ? (($r['invoice_status'] ?? '') !== '' ? $r['invoice_status'] : 'Paid') : 'Pending',
                    'service' => $services ? implode(', ', $services) : null,
                    'invoice_id' => $r['invoice_id'],
                ];
            }
        }
    }

    $package = null;
    if (pa_table_exists($conn, 'user_packages')) {
        $hasPackages = pa_table_exists($conn, 'packages');
        $sql = "SELECT up.package_amount, up.custom_package_name, up.total_sessions, up.completed_sessions, up.remaining_sessions, up.package_start_date, up.package_end_date" .
            ($hasPackages ? ", p.display_name" : "") . "
            FROM user_packages up" .
            ($hasPackages ? " LEFT JOIN packages p ON p.id = up.package_id" : "") . "
            WHERE up.registration_id = " . (int) $registrationId . "
            ORDER BY up.assigned_at DESC, up.id DESC LIMIT 1";
        $res = $conn->query($sql);
        if ($res && ($r = $res->fetch_assoc())) {
            $name = trim((string) ($r['custom_package_name'] ?? ''));
            if ($name === '' && $hasPackages) {
                $name = trim((string) ($r['display_name'] ?? ''));
            }
            $package = [
                'package_name' => $name !== '' ? $name : 'Package',
                'package_amount' => (float) $r['package_amount'],
                'total_sessions' => (int) $r['total_sessions'],
                'completed_sessions' => (int) $r['completed_sessions'],
                'remaining_sessions' => (int) $r['remaining_sessions'],
                'start_date' => $r['package_start_date'],
                'end_date' => $r['package_end_date'],
            ];
        }
    }

    return ['history' => $history, 'package' => $package];
}

<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!rbac_session_has_it_console_access()) {
    http_response_code(403);
    die('Unauthorized access');
}

require_once __DIR__ . '/includes/patient_analytics.php';
require_once __DIR__ . '/includes/simple_xlsx_writer.php';

try {
    $conn = billing_db_connect();
} catch (Exception $e) {
    die('Database connection failed');
}
$conn->set_charset('utf8mb4');
ensure_billing_schema($conn);

$filter = (string) ($_GET['filter'] ?? '');
$range = pa_resolve_range($filter, $_GET['date_from'] ?? null, $_GET['date_to'] ?? null);
if ($range === null) {
    $conn->close();
    die('Select a valid date filter before exporting.');
}

// Same fetch + summary functions the UI uses, so the export always matches what's on screen.
$patients = pa_fetch_patients($conn, $range['from'], $range['to']);
$summary = pa_compute_summary($patients);
$conn->close();

function pxa_fmt_date(?string $d): string
{
    if (!$d) {
        return '';
    }
    $t = strtotime($d);
    return $t ? date('d-M-Y', $t) : $d;
}

$dataRows = [];
$dataRows[] = ['Registration Date', 'Patient Name', 'Client Category', 'Service Name', 'Package Name', 'Package Amount Collected', 'Payment Amount Collected', 'Payment Date', 'Payment Status'];
foreach ($patients as $p) {
    $dataRows[] = [
        pxa_fmt_date($p['reg_date']),
        $p['name'],
        $p['client_type'],
        $p['service_name'],
        $p['package_name'] ?? '',
        $p['package_name'] !== null ? round($p['package_amount'], 2) : '',
        round($p['payment_total'], 2),
        pxa_fmt_date($p['payment_date']),
        $p['payment_status'],
    ];
}

$summaryRows = [];
$summaryRows[] = ['Patient Registration & Payment Analytics — Summary'];
$summaryRows[] = ['Date Range', pxa_fmt_date($range['from']) . ' to ' . pxa_fmt_date($range['to'])];
$summaryRows[] = [];
$summaryRows[] = ['Total Patients Registered', $summary['total_patients']];
$summaryRows[] = ['DYES Patients', $summary['dyes_count']];
$summaryRows[] = ['Paid Patients', $summary['paid_count']];
$summaryRows[] = ['VIP Patients', $summary['vip_count']];
$summaryRows[] = [];
$summaryRows[] = ['Total Revenue Collected', round($summary['total_revenue'], 2)];
$summaryRows[] = ['Revenue From Packages', round($summary['revenue_from_packages'], 2)];
$summaryRows[] = ['Package Enrollments', $summary['package_enrollments']];
$summaryRows[] = ['Average Payment Per Patient', round($summary['average_payment_per_patient'], 2)];
$summaryRows[] = [];
$summaryRows[] = ['Revenue By Service', ''];
foreach ($summary['revenue_by_service'] as $service => $amount) {
    $summaryRows[] = [$service, round($amount, 2)];
}

xlsx_download([
    'Patients' => $dataRows,
    'Summary' => $summaryRows,
], 'patient_analytics_' . $range['from'] . '_to_' . $range['to'] . '.xlsx');

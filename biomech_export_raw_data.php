<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html"); exit;
}
$case_id = (int)($_GET['case_id'] ?? 0);
if ($case_id <= 0) { header("Location: specialist_dashboard.php#specialist"); exit; }

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) { die("Database error"); }
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);
$st = $conn->prepare("
    SELECT av.assessment_id, av.category, av.test_name, av.parameter, av.trial_number, av.value, av.unit, av.final_value, av.aggregation_method, av.source_type, av.file_reference, av.updated_at
    FROM biomech_assessment_values av
    WHERE av.assessment_id = ?
    ORDER BY av.category, av.test_name, av.trial_number
");
$st->bind_param("i", $case_id);
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

if (empty($rows)) {
    $st = $conn->prepare("
    SELECT sd.case_id AS assessment_id, tc.category, tc.test_name, tc.test_name AS parameter, NULL AS trial_number, sd.trial_1_value AS value, COALESCE(sd.unit, tc.unit) AS unit, sd.final_value, sd.aggregation_method, sd.source_type, COALESCE(sd.source_file_reference, sd.file_path) AS file_reference, sd.updated_at
    FROM biomech_session_data sd
    INNER JOIN biomech_test_catalog tc ON tc.id = sd.test_catalog_id
    WHERE sd.case_id = ?
    ORDER BY tc.category, tc.test_name
    ");
    $st->bind_param("i", $case_id);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
}
$conn->close();

$autoload = __DIR__ . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}
if (class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
    $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $ws = $ss->getActiveSheet();
    $hdr = ['assessment_id', 'category', 'test_name', 'parameter', 'trial_number', 'value', 'unit', 'final_value', 'aggregation_method', 'source_type', 'file_reference', 'updated_at'];
    $ws->fromArray($hdr, null, 'A1');
    $r = 2;
    foreach ($rows as $row) {
        $ws->fromArray([
            $row['assessment_id'] ?? '',
            $row['category'] ?? '',
            $row['test_name'] ?? '',
            $row['parameter'] ?? '',
            $row['trial_number'] ?? '',
            $row['value'] ?? '',
            $row['unit'] ?? '',
            $row['final_value'] ?? '',
            $row['aggregation_method'] ?? '',
            $row['source_type'] ?? '',
            $row['file_reference'] ?? '',
            $row['updated_at'] ?? '',
        ], null, 'A' . $r);
        $r++;
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="biomech_raw_data_case_' . $case_id . '.xlsx"');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($ss);
    $writer->save('php://output');
    exit;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="biomech_raw_data_case_' . $case_id . '.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['assessment_id', 'category', 'test_name', 'parameter', 'trial_number', 'value', 'unit', 'final_value', 'aggregation_method', 'source_type', 'file_reference', 'updated_at']);
foreach ($rows as $row) {
    fputcsv($out, [
        $row['assessment_id'] ?? '',
        $row['category'] ?? '',
        $row['test_name'] ?? '',
        $row['parameter'] ?? '',
        $row['trial_number'] ?? '',
        $row['value'] ?? '',
        $row['unit'] ?? '',
        $row['final_value'] ?? '',
        $row['aggregation_method'] ?? '',
        $row['source_type'] ?? '',
        $row['file_reference'] ?? '',
        $row['updated_at'] ?? '',
    ]);
}
fclose($out);

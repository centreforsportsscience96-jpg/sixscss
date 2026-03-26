<?php
require_once __DIR__ . '/includes/session_init.php';
if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html"); exit;
}
$case_id = (int)($_GET['case_id'] ?? 0);
if ($case_id <= 0) { header("Location: specialist_dashboard.php#specialist"); exit; }

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) { die("Database error"); }
$conn->set_charset('utf8mb4');
$st = $conn->prepare("
    SELECT tc.category, tc.test_name, tc.data_type, sd.trial_1_value, sd.trial_2_value, sd.trial_3_value, sd.file_path, sd.notes, sd.updated_at
    FROM biomech_session_data sd
    INNER JOIN biomech_test_catalog tc ON tc.id = sd.test_catalog_id
    WHERE sd.case_id = ?
    ORDER BY tc.category, tc.test_name
");
$st->bind_param("i", $case_id);
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();
$conn->close();

$autoload = __DIR__ . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}
if (class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
    $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $ws = $ss->getActiveSheet();
    $hdr = ['Category', 'Test Name', 'Data Type', 'Trial 1', 'Trial 2', 'Trial 3', 'File Path', 'Notes', 'Updated At'];
    $ws->fromArray($hdr, null, 'A1');
    $r = 2;
    foreach ($rows as $row) {
        $ws->fromArray([
            $row['category'] ?? '',
            $row['test_name'] ?? '',
            $row['data_type'] ?? '',
            $row['trial_1_value'] ?? '',
            $row['trial_2_value'] ?? '',
            $row['trial_3_value'] ?? '',
            $row['file_path'] ?? '',
            $row['notes'] ?? '',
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
fputcsv($out, ['Category', 'Test Name', 'Data Type', 'Trial 1', 'Trial 2', 'Trial 3', 'File Path', 'Notes', 'Updated At']);
foreach ($rows as $row) {
    fputcsv($out, [
        $row['category'] ?? '',
        $row['test_name'] ?? '',
        $row['data_type'] ?? '',
        $row['trial_1_value'] ?? '',
        $row['trial_2_value'] ?? '',
        $row['trial_3_value'] ?? '',
        $row['file_path'] ?? '',
        $row['notes'] ?? '',
        $row['updated_at'] ?? '',
    ]);
}
fclose($out);


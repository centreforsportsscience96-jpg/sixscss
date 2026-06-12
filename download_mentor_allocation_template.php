<?php
/**
 * Download a sample mentor allocation template for the selected active intern cohort.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_batch_month_helper.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $conn_check = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
    if (!$conn_check->connect_error) {
        $p = $conn_check->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) {
            $has_coordinator_permission = true;
        }
        $conn_check->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission && !rbac_is_super_user_admin_view()) {
    header('HTTP/1.1 403 Forbidden');
    exit('Forbidden');
}

function mentor_template_xml_escape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function mentor_template_col_name(int $index): string
{
    $name = '';
    while ($index >= 0) {
        $name = chr(($index % 26) + 65) . $name;
        $index = intdiv($index, 26) - 1;
    }
    return $name;
}

function mentor_template_sheet_xml(array $rows): string
{
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<cols><col min="1" max="1" width="34" customWidth="1"/><col min="2" max="5" width="24" customWidth="1"/></cols>'
        . '<sheetData>';
    foreach ($rows as $ridx => $row) {
        $row_no = $ridx + 1;
        $sheet .= '<row r="' . $row_no . '">';
        foreach ($row as $cidx => $cell) {
            $ref = mentor_template_col_name($cidx) . $row_no;
            $sheet .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . mentor_template_xml_escape($cell) . '</t></is></c>';
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData></worksheet>';
    return $sheet;
}

function mentor_template_send_csv(array $rows, string $filename): void
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/\.xlsx$/', '.csv', $filename) . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

$batch = resolveInternCohortBatch(isset($_GET['batch']) ? (string)$_GET['batch'] : null, getActiveBatchMonth());
$rows = [[
    'Intern Name',
    '8th-13th June',
    '15th-20th June',
    '22nd-27th June',
    '29th-30th June',
]];

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if (!$conn->connect_error) {
    $conn->set_charset('utf8mb4');
    $cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
    if (!$cr_cert || $cr_cert->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
    }
    $stmt = $conn->prepare("SELECT full_name FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND DATE_FORMAT(reg_date, '%Y-%m') = ? AND COALESCE(certificate_issued, 0) = 0 ORDER BY batch_number ASC, full_name");
    if ($stmt) {
        $stmt->bind_param('s', $batch);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = [(string)($r['full_name'] ?? ''), '', '', '', ''];
        }
        $stmt->close();
    }
    $conn->close();
}

if (count($rows) === 1) {
    $rows[] = ['Example Intern Name', 'Mentor Name', 'Mentor Name', '', 'Mentor Name'];
}

$batch_safe = preg_replace('/[^0-9-]/', '', $batch);
if ($batch_safe === '') {
    $batch_safe = 'cohort';
}
$filename = 'mentor_allocation_template_' . $batch_safe . '.xlsx';

if (!class_exists('ZipArchive')) {
    mentor_template_send_csv($rows, $filename);
}

$tmp = tempnam(sys_get_temp_dir(), 'mentor_template_');
if ($tmp === false) {
    mentor_template_send_csv($rows, $filename);
}

$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    @unlink($tmp);
    mentor_template_send_csv($rows, $filename);
}

$zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
$zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
$zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Mentor Allocation" sheetId="1" r:id="rId1"/></sheets></workbook>');
$zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
$zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="1"><fill><patternFill patternType="none"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs></styleSheet>');
$zip->addFromString('xl/worksheets/sheet1.xml', mentor_template_sheet_xml($rows));
$zip->close();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
exit;

<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
header('Content-Type: application/json; charset=utf-8');

function biomech_upload_extract_xlsx_values(string $path): array
{
    if (!class_exists('ZipArchive')) {
        return [];
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return [];
    }
    $shared = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $sx = @simplexml_load_string($sharedXml);
        if ($sx) {
            foreach ($sx->si as $si) {
                $shared[] = trim((string)$si->t);
            }
        }
    }
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false) {
        return [];
    }
    $sx = @simplexml_load_string($sheetXml);
    if (!$sx) {
        return [];
    }
    $values = [];
    foreach ($sx->sheetData->row as $row) {
        foreach ($row->c as $cell) {
            $type = (string)$cell['t'];
            $raw = trim((string)$cell->v);
            if ($raw === '') {
                continue;
            }
            $value = ($type === 's' && isset($shared[(int)$raw])) ? $shared[(int)$raw] : $raw;
            if (is_numeric($value)) {
                $values[] = $value;
            }
        }
    }
    return array_slice($values, 0, 5);
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']); exit;
}
$case_id = (int)($_POST['case_id'] ?? 0);
$test_catalog_id = (int)($_POST['test_catalog_id'] ?? 0);
if ($case_id <= 0 || $test_catalog_id <= 0 || empty($_FILES['upload_file']['name'])) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request']); exit;
}
$f = $_FILES['upload_file'];
if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    echo json_encode(['ok' => false, 'message' => 'Upload failed']); exit;
}
$ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
$allowed = ['pdf', 'xls', 'xlsx', 'png', 'jpg', 'jpeg', 'webp'];
if (!in_array($ext, $allowed, true)) {
    echo json_encode(['ok' => false, 'message' => 'Unsupported file type']); exit;
}
$dir = __DIR__ . '/uploads/biomech/' . date('Y') . '/' . date('m');
if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
    echo json_encode(['ok' => false, 'message' => 'Could not create upload directory']); exit;
}
$name = 'case_' . $case_id . '_test_' . $test_catalog_id . '_' . time() . '.' . $ext;
$target = $dir . '/' . $name;
if (!move_uploaded_file($f['tmp_name'], $target)) {
    echo json_encode(['ok' => false, 'message' => 'Could not save file']); exit;
}
$rel = 'uploads/biomech/' . date('Y') . '/' . date('m') . '/' . $name;
$extracted_values = [];
$extraction_message = 'File linked; extraction is available for XLSX numeric sheets.';
if ($ext === 'xlsx') {
    $numbers = biomech_upload_extract_xlsx_values($target);
    foreach ($numbers as $idx => $value) {
        $extracted_values['trial_' . ($idx + 1)] = $value;
    }
    $extraction_message = empty($extracted_values) ? 'XLSX uploaded; no numeric values detected.' : 'XLSX values extracted.';
} elseif ($ext === 'pdf') {
    $extraction_message = 'PDF uploaded. Add extracted values manually or use an XLSX export for auto-fill.';
} elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
    $extraction_message = 'Image uploaded. OCR is not configured on this server, so values were not auto-filled.';
} elseif ($ext === 'xls') {
    $extraction_message = 'XLS uploaded. Convert to XLSX for automatic numeric extraction.';
}

echo json_encode([
    'ok' => true,
    'file_path' => $rel,
    'source_type' => 'external',
    'extracted_values' => $extracted_values,
    'extraction_message' => $extraction_message,
]);

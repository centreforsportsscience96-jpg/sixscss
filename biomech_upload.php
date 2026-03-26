<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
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
echo json_encode(['ok' => true, 'file_path' => $rel]);


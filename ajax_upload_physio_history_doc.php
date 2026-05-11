<?php
/**
 * Upload a physiotherapy history attachment (multipart).
 * Returns JSON { success, path } where path is stored in physio_session_reports.history_document_path.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method']);
    exit;
}

if (!isset($_FILES['file']) || !is_array($_FILES['file']) || (int) ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'No file uploaded.']);
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$staff_id = (int) ($_SESSION['staff_id'] ?? 0);
if ($staff_id === 0 && $user_id > 0) {
    $st = $conn->prepare('SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $user_id);
        $st->execute();
        $r = $st->get_result()->fetch_assoc();
        $st->close();
        $staff_id = (int) ($r['staff_id'] ?? 0);
    }
}

if ($staff_id <= 0) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Staff profile not found.']);
    exit;
}

$physio_mapped = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('physio', (string) ($mapped_department['name'] ?? ''))) {
        $physio_mapped = true;
        break;
    }
}
if (!$physio_mapped) {
    $st = $conn->prepare('SELECT COALESCE(d.name, s.department, \'\') AS dept_name FROM staff s INNER JOIN users u ON u.id = s.user_id LEFT JOIN departments d ON d.id = u.department_id WHERE s.staff_id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $staff_id);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        $dn = strtolower(trim((string) ($row['dept_name'] ?? '')));
        $physio_mapped = dept_session_kind_matches_name('physio', $dn);
    }
}
if (!$physio_mapped) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Only Physiotherapy specialists can upload attachments.']);
    exit;
}

$tmp = (string) ($_FILES['file']['tmp_name'] ?? '');
$orig = (string) ($_FILES['file']['name'] ?? '');
$size = (int) ($_FILES['file']['size'] ?? 0);
if ($tmp === '' || !is_uploaded_file($tmp)) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Invalid upload.']);
    exit;
}

$maxBytes = 1024 * 1024;
if ($size <= 0 || $size > $maxBytes) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'File must be between 1 byte and 1 MB.']);
    exit;
}

$ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
$allowed = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt'];
if ($ext === '' || !in_array($ext, $allowed, true)) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Allowed types: PDF, PNG, JPG, JPEG, GIF, WEBP, TXT.']);
    exit;
}

$mimeOk = false;
if (function_exists('finfo_open')) {
    $fi = finfo_open(FILEINFO_MIME_TYPE);
    if ($fi) {
        $mime = (string) finfo_file($fi, $tmp);
        finfo_close($fi);
        $mimeOk = str_starts_with($mime, 'image/')
            || $mime === 'application/pdf'
            || $mime === 'text/plain';
    }
}
if (!$mimeOk) {
    $mimeOk = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt'], true);
}
if (!$mimeOk) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'File type not accepted.']);
    exit;
}

$baseDir = __DIR__ . '/uploads/physio_history';
if (!is_dir($baseDir)) {
    if (!@mkdir($baseDir, 0755, true)) {
        $conn->close();
        echo json_encode(['success' => false, 'message' => 'Could not create upload directory.']);
        exit;
    }
}
$ht = $baseDir . '/.htaccess';
if (!is_file($ht)) {
    @file_put_contents($ht, "Require all denied\n");
}

$safeBase = preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($orig, PATHINFO_FILENAME));
if (strlen($safeBase) > 40) {
    $safeBase = substr($safeBase, 0, 40);
}
$newName = bin2hex(random_bytes(8)) . '_' . $safeBase . '.' . $ext;
$destFs = $baseDir . '/' . $newName;
if (!@move_uploaded_file($tmp, $destFs)) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Could not store file.']);
    exit;
}

$relPath = 'uploads/physio_history/' . $newName;
$conn->close();

echo json_encode([
    'success' => true,
    'path' => $relPath,
    'filename_display' => $orig,
], JSON_UNESCAPED_SLASHES);

<?php
require_once __DIR__ . '/includes/session_init.php';

$allowed_role = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed_role) {
    http_response_code(403);
    echo 'Unauthorized';
    exit;
}

$projectId = (int)($_GET['projectId'] ?? 0);
if ($projectId <= 0) {
    http_response_code(400);
    echo 'Missing projectId';
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    http_response_code(500);
    echo 'Database error';
    exit;
}
$conn->set_charset('utf8mb4');

$pstmt = $conn->prepare("SELECT ProjectName, COALESCE(slug, '') AS slug FROM Projects WHERE ProjectID = ? LIMIT 1");
$pstmt->bind_param("i", $projectId);
$pstmt->execute();
$project = $pstmt->get_result()->fetch_assoc();
$pstmt->close();
if (!$project) {
    $conn->close();
    http_response_code(404);
    echo 'Project not found';
    exit;
}

$safeSlug = preg_replace('/[^a-z0-9\-]+/i', '_', (string)($project['slug'] ?: ('project_' . $projectId)));
$filename = 'project_testees_' . $safeSlug . '_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
fputcsv($out, ['registration_id', 'unique_testee_id', 'full_name', 'phone', 'email', 'reg_date', 'demographics_json']);

$stmt = $conn->prepare("
    SELECT id, unique_testee_id, full_name, phone, email, reg_date, project_demographics_json
    FROM registrations
    WHERE project_id = ?
    ORDER BY reg_date DESC, id DESC
");
$stmt->bind_param("i", $projectId);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    fputcsv($out, [
        (int)($r['id'] ?? 0),
        (string)($r['unique_testee_id'] ?? ''),
        (string)($r['full_name'] ?? ''),
        (string)($r['phone'] ?? ''),
        (string)($r['email'] ?? ''),
        (string)($r['reg_date'] ?? ''),
        (string)($r['project_demographics_json'] ?? ''),
    ]);
}
$stmt->close();
$conn->close();
fclose($out);
exit;

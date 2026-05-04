<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
require_once __DIR__ . '/includes/biomech_ai_pdf.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

header('Content-Type: application/json; charset=utf-8');

function biomech_ai_json_response(bool $ok, array $payload = []): void
{
    echo json_encode(array_merge(['ok' => $ok], $payload), JSON_UNESCAPED_UNICODE);
    exit;
}

function biomech_ai_request_payload(): array
{
    $raw = file_get_contents('php://input');
    $json = json_decode((string)$raw, true);
    if (is_array($json)) {
        return $json;
    }
    return $_POST;
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    biomech_ai_json_response(false, ['message' => 'Unauthorized']);
}

$payload = biomech_ai_request_payload();
$action = trim((string)($payload['action'] ?? 'extract'));
$case_id = (int)($payload['case_id'] ?? 0);
$upload_id = (int)($payload['upload_id'] ?? 0);
$user_id = (int)($_SESSION['user_id'] ?? 0);

if ($case_id <= 0 || $upload_id <= 0) {
    biomech_ai_json_response(false, ['message' => 'Invalid extraction request.']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    biomech_ai_json_response(false, ['message' => 'Database connection failed.']);
}
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);

$spec = biomech_resolve_specialist($conn, $user_id);
if (!$spec) {
    $conn->close();
    biomech_ai_json_response(false, ['message' => 'Unauthorized']);
}
$staff_id = (int)$spec['staff_id'];
$is_biomech = dept_session_kind_matches_name('biomech', (string)($spec['dept_name'] ?? ''));
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('biomech', (string)($mapped_department['name'] ?? ''))) {
        $is_biomech = true;
        break;
    }
}
if (!$is_biomech) {
    $conn->close();
    biomech_ai_json_response(false, ['message' => 'Access denied.']);
}

$case_stmt = $conn->prepare("SELECT id, specialist_id FROM biomech_cases WHERE id = ? AND specialist_id = ? LIMIT 1");
if (!$case_stmt) {
    $conn->close();
    biomech_ai_json_response(false, ['message' => 'Could not validate case access.']);
}
$case_stmt->bind_param("ii", $case_id, $staff_id);
$case_stmt->execute();
$case_row = $case_stmt->get_result()->fetch_assoc();
$case_stmt->close();
if (!$case_row) {
    $conn->close();
    biomech_ai_json_response(false, ['message' => 'Case not found or not accessible.']);
}

$upload_stmt = $conn->prepare("SELECT id, assessment_id, test_name, file_path, file_reference, original_file_name FROM biomech_external_uploads WHERE id = ? AND assessment_id = ? LIMIT 1");
if (!$upload_stmt) {
    $conn->close();
    biomech_ai_json_response(false, ['message' => 'Could not load uploaded PDF.']);
}
$upload_stmt->bind_param("ii", $upload_id, $case_id);
$upload_stmt->execute();
$upload = $upload_stmt->get_result()->fetch_assoc();
$upload_stmt->close();
if (!$upload) {
    $conn->close();
    biomech_ai_json_response(false, ['message' => 'Uploaded file not found.']);
}

$file_path = (string)($upload['file_reference'] ?? $upload['file_path'] ?? '');
$file_name = (string)($upload['original_file_name'] ?? basename($file_path));
if (strtolower(pathinfo($file_path, PATHINFO_EXTENSION)) !== 'pdf') {
    $conn->close();
    biomech_ai_json_response(false, ['message' => 'Only PDF uploads can be analyzed here.']);
}

try {
    if ($action === 'apply') {
        $metrics = $payload['metrics'] ?? [];
        if (!is_array($metrics)) {
            throw new RuntimeException('No metrics were selected for apply.');
        }
        $applied = biomech_ai_apply_metrics($conn, $case_id, $metrics, $file_path);
        $audit_id = (int)($payload['audit_id'] ?? 0);
        if ($audit_id > 0) {
            biomech_ai_update_audit($conn, $audit_id, 'applied', ['applied_count' => $applied, 'metrics' => $metrics]);
        }
        $conn->close();
        biomech_ai_json_response(true, ['message' => $applied . ' metric(s) applied.', 'applied_count' => $applied]);
    }

    $result = biomech_ai_extract_pdf_metrics($conn, $case_id, $upload_id, $file_path, $file_name, $user_id);
    $conn->close();
    biomech_ai_json_response(true, [
        'message' => 'PDF analyzed. Review the extracted values before applying.',
        'result' => $result,
    ]);
} catch (Throwable $e) {
    $conn->close();
    biomech_ai_json_response(false, ['message' => $e->getMessage()]);
}

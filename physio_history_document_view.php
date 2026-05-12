<?php
/**
 * Stream an uploaded physiotherapy history document after the same access checks as physio_report_view.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in'])) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unauthorized';
    exit;
}

$report_id = (int) ($_GET['report_id'] ?? 0);
if ($report_id <= 0) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad request';
    exit;
}

$role = trim((string) ($_SESSION['role'] ?? ''));
$user_id = (int) ($_SESSION['user_id'] ?? 0);
$athlete_mode = in_array($role, ['Athlete', 'Visitor'], true);

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    http_response_code(500);
    echo 'Database error';
    exit;
}
$conn->set_charset('utf8mb4');

$report = null;

if ($athlete_mode) {
    if ($user_id <= 0) {
        $conn->close();
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
    $stmtReg = $conn->prepare("SELECT r.id FROM registrations r INNER JOIN users u ON LOWER(TRIM(COALESCE(r.email, ''))) = LOWER(TRIM(COALESCE(u.username, ''))) WHERE u.id = ? AND u.role IN ('Athlete', 'Visitor') AND LOWER(TRIM(COALESCE(r.category, ''))) IN ('athlete', 'special_athlete', 'visitor') AND (r.project_id IS NULL OR r.project_id = 0) ORDER BY r.reg_date DESC LIMIT 1");
    if (!$stmtReg) {
        $conn->close();
        http_response_code(500);
        exit;
    }
    $stmtReg->bind_param('i', $user_id);
    $stmtReg->execute();
    $regRow = $stmtReg->get_result()->fetch_assoc();
    $stmtReg->close();
    $reg_id = (int) ($regRow['id'] ?? 0);
    if ($reg_id <= 0) {
        $conn->close();
        http_response_code(403);
        exit;
    }
    $rq = $conn->prepare('
        SELECT pr.history_document_path, pr.department_id, pr.appointment_id, pc.athlete_id, pc.specialist_id
        FROM physio_session_reports pr
        INNER JOIN physio_cases pc ON pc.id = pr.case_id
        WHERE pr.id = ? AND pc.athlete_id = ? AND pc.specialist_id IS NOT NULL AND pc.specialist_id > 0
        LIMIT 1
    ');
    $rq->bind_param('ii', $report_id, $reg_id);
    $rq->execute();
    $report = $rq->get_result()->fetch_assoc();
    $rq->close();
    if ($report) {
        $dept_name = '';
        $dept_id = (int) ($report['department_id'] ?? 0);
        if ($dept_id > 0) {
            $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
            if ($dq) {
                $dq->bind_param('i', $dept_id);
                $dq->execute();
                $dr = $dq->get_result()->fetch_assoc();
                $dq->close();
                $dept_name = trim((string) ($dr['name'] ?? ''));
            }
        }
        if ($dept_name === '') {
            [, $dept_name] = dept_session_resolve_department($conn, (int) ($report['athlete_id'] ?? 0), (int) ($report['specialist_id'] ?? 0), (int) ($report['appointment_id'] ?? 0));
        }
        if ($dept_name !== '' && !dept_session_kind_matches_name('physio', $dept_name)) {
            $report = null;
        }
    }
} else {
    if (!rbac_user_is_specialist_equivalent($role)) {
        $conn->close();
        http_response_code(403);
        exit;
    }
    $st = $conn->prepare('
        SELECT s.staff_id
        FROM staff s
        INNER JOIN users u ON u.id = s.user_id
        WHERE u.id = ?
        LIMIT 1
    ');
    $st->bind_param('i', $user_id);
    $st->execute();
    $spec = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$spec) {
        $conn->close();
        http_response_code(403);
        exit;
    }
    $staff_id = (int) ($spec['staff_id'] ?? 0);
    $rq = $conn->prepare('
        SELECT pr.history_document_path, pr.department_id, pr.appointment_id, pc.athlete_id, pc.specialist_id
        FROM physio_session_reports pr
        INNER JOIN physio_cases pc ON pc.id = pr.case_id
        WHERE pr.id = ?
        LIMIT 1
    ');
    $rq->bind_param('i', $report_id);
    $rq->execute();
    $report = $rq->get_result()->fetch_assoc();
    $rq->close();
    if ($report) {
        $report_dept_id = (int) ($report['department_id'] ?? 0);
        if ($report_dept_id <= 0) {
            [$report_dept_id] = dept_session_resolve_department($conn, (int) ($report['athlete_id'] ?? 0), (int) ($report['specialist_id'] ?? 0), (int) ($report['appointment_id'] ?? 0));
        }
        $is_report_owner = ((int) $report['specialist_id'] === $staff_id);
        $is_hod_report_view = dept_session_user_is_hod_of_department($conn, $user_id, $report_dept_id);
        if (!$is_report_owner && !$is_hod_report_view) {
            $report = null;
        }
    }
    if ($report) {
        $dept_name = '';
        $dept_id = (int) ($report['department_id'] ?? 0);
        if ($dept_id > 0) {
            $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
            if ($dq) {
                $dq->bind_param('i', $dept_id);
                $dq->execute();
                $dr = $dq->get_result()->fetch_assoc();
                $dq->close();
                $dept_name = trim((string) ($dr['name'] ?? ''));
            }
        }
        if ($dept_name === '') {
            [, $dept_name] = dept_session_resolve_department($conn, (int) ($report['athlete_id'] ?? 0), $staff_id, (int) ($report['appointment_id'] ?? 0));
        }
        if ($dept_name !== '' && !dept_session_kind_matches_name('physio', $dept_name)) {
            $report = null;
        }
    }
}

$conn->close();

if (!$report) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    exit;
}

$rel = trim((string) ($report['history_document_path'] ?? ''));
if ($rel === '') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No attachment';
    exit;
}

$rel = str_replace(['..', '\\'], '', $rel);
$rel = ltrim($rel, '/');
$uploadsRoot = realpath(__DIR__ . '/uploads/physio_history');
if ($uploadsRoot === false) {
    http_response_code(404);
    exit;
}

$full = realpath(__DIR__ . '/' . $rel);
if ($full === false || !is_file($full) || strncmp($full, $uploadsRoot, strlen($uploadsRoot)) !== 0) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'File not available';
    exit;
}

$ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
$mime = 'application/octet-stream';
if ($ext === 'pdf') {
    $mime = 'application/pdf';
} elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
    switch ($ext) {
        case 'png':
            $mime = 'image/png';
            break;
        case 'jpg':
        case 'jpeg':
            $mime = 'image/jpeg';
            break;
        case 'gif':
            $mime = 'image/gif';
            break;
        case 'webp':
            $mime = 'image/webp';
            break;
        default:
            $mime = 'application/octet-stream';
            break;
    }
} elseif ($ext === 'txt') {
    $mime = 'text/plain; charset=utf-8';
}

$inline = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt'], true);
$disp = $inline ? 'inline' : 'attachment';
$fname = basename($full);

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($full));
header('Content-Disposition: ' . $disp . '; filename="' . str_replace('"', '', $fname) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');

readfile($full);
exit;

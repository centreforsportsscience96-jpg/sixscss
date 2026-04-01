<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/centre_head_meeting_helper.php';
require_once __DIR__ . '/includes/workspace_notifications.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
$effective = rbac_session_effective_role();
$sessionRole = (string)($_SESSION['role'] ?? '');
$isHodSpecialist = $sessionRole === 'Specialist' && !empty($_SESSION['is_hod']);
$allowed = in_array($effective, ['Director', 'Super Admin', 'Department Head'], true) || $isHodSpecialist;
if (!$allowed) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '[]', true);
if (!is_array($data)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid JSON']);
    exit;
}

$title = trim((string)($data['title'] ?? ''));
$meeting_at = trim((string)($data['meeting_at'] ?? ''));
$meeting_end = trim((string)($data['meeting_end'] ?? ''));
$location = trim((string)($data['location'] ?? ''));
$notes = trim((string)($data['notes'] ?? ''));
$scope = strtolower(trim((string)($data['scope'] ?? 'department')));
$scope = $scope === 'user' ? 'user' : 'department';
$department_id = isset($data['department_id']) ? (int)$data['department_id'] : 0;
$target_user_id = isset($data['target_user_id']) ? (int)$data['target_user_id'] : 0;

if ($title === '' || $meeting_at === '') {
    echo json_encode(['ok' => false, 'message' => 'Title and start date/time required']);
    exit;
}
if ($scope === 'department' && $department_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Choose a department']);
    exit;
}
if ($scope === 'user' && $target_user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Choose a team member']);
    exit;
}

$dt = date('Y-m-d H:i:s', strtotime($meeting_at));
if (!$dt || $dt === '1970-01-01 00:00:00') {
    echo json_encode(['ok' => false, 'message' => 'Invalid start date/time']);
    exit;
}

$endSql = date('Y-m-d H:i:s', strtotime($dt . ' +1 hour'));
if ($meeting_end !== '') {
    $dtEnd = date('Y-m-d H:i:s', strtotime($meeting_end));
    if ($dtEnd && $dtEnd !== '1970-01-01 00:00:00' && strtotime($dtEnd) > strtotime($dt)) {
        $endSql = $dtEnd;
    }
}

$uid = (int)($_SESSION['user_id'] ?? 0);
$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');
centre_head_meeting_ensure_schema($conn);

$deptCsv = null;
if ($scope === 'department' && $department_id > 0) {
    $dn = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
    if ($dn) {
        $dn->bind_param('i', $department_id);
        $dn->execute();
        $dr = $dn->get_result();
        if ($dr && ($row = $dr->fetch_assoc())) {
            $deptCsv = (string)($row['name'] ?? '');
        }
        $dn->close();
    }
}

$loc = $location !== '' ? $location : '';
$nt = $notes !== '' ? $notes : '';

if ($scope === 'department') {
    $ins = $conn->prepare(
        'INSERT INTO cross_department_meetings (created_by, title, meeting_at, meeting_end, location, notes, departments_csv, scope, department_id, target_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)'
    );
    if (!$ins) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Could not save']);
        exit;
    }
    $scopeStr = 'department';
    $csv = $deptCsv !== null && $deptCsv !== '' ? $deptCsv : '';
    $ins->bind_param('isssssssi', $uid, $title, $dt, $endSql, $loc, $nt, $csv, $scopeStr, $department_id);
} else {
    $ins = $conn->prepare(
        'INSERT INTO cross_department_meetings (created_by, title, meeting_at, meeting_end, location, notes, departments_csv, scope, department_id, target_user_id) VALUES (?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)'
    );
    if (!$ins) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Could not save']);
        exit;
    }
    $scopeStr = 'user';
    $ins->bind_param('issssssi', $uid, $title, $dt, $endSql, $loc, $nt, $scopeStr, $target_user_id);
}

$ok = $ins->execute();
$meetingId = (int)$conn->insert_id;
$ins->close();
if (!$ok || $meetingId <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Save failed']);
    exit;
}

$deptName = $deptCsv ?? '';
$when = $dt . ' – ' . $endSql;
$body = $when;
if ($deptName !== '') {
    $body .= "\nDepartment: " . $deptName;
}
if ($scope === 'user' && $target_user_id > 0) {
    $un = $conn->prepare("SELECT COALESCE(NULLIF(TRIM(full_name), ''), username) AS nm FROM users WHERE id = ? LIMIT 1");
    $nm = '';
    if ($un) {
        $un->bind_param('i', $target_user_id);
        $un->execute();
        $ur = $un->get_result();
        if ($ur && ($rw = $ur->fetch_assoc())) {
            $nm = (string)($rw['nm'] ?? '');
        }
        $un->close();
    }
    $body = $when . ($nm !== '' ? "\nWith: " . $nm : '');
}
if ($location !== '') {
    $body .= "\nLocation: " . $location;
}
if ($notes !== '') {
    $body .= "\n" . $notes;
}

workspace_notify_centre_head_meeting(
    $conn,
    $meetingId,
    $title,
    $body,
    $scope,
    $scope === 'department' ? $department_id : null,
    $scope === 'user' ? $target_user_id : null
);

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Meeting scheduled.', 'meeting_id' => $meetingId]);


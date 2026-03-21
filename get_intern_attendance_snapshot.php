<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$date = trim((string)($_GET['date'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$interns = [];
$q = $conn->query("SELECT id, full_name FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' ORDER BY full_name ASC");
while ($q && $row = $q->fetch_assoc()) {
    $interns[(int)$row['id']] = [
        'registration_id' => (int)$row['id'],
        'full_name' => (string)($row['full_name'] ?? ''),
        'status' => 'absent',
    ];
}

$tbl = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'");
if ($tbl && $tbl->num_rows > 0 && !empty($interns)) {
    $stmt = $conn->prepare("SELECT registration_id, start_type FROM intern_self_attendance WHERE attendance_date = ?");
    if ($stmt) {
        $stmt->bind_param('s', $date);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && $row = $res->fetch_assoc()) {
            $rid = (int)($row['registration_id'] ?? 0);
            if (!isset($interns[$rid])) {
                continue;
            }
            $st = strtolower(trim((string)($row['start_type'] ?? '')));
            $interns[$rid]['status'] = ($st === 'leave') ? 'leave' : 'present';
        }
        $stmt->close();
    }
}

$rows = array_values($interns);

// Sundays are non-working days: show "holiday" instead of "absent" for anyone not marked present/leave.
$dt = strtotime($date . ' 12:00:00');
$isSunday = ($dt !== false && (int) date('w', $dt) === 0);
if ($isSunday) {
    foreach ($rows as &$r) {
        if (strtolower((string) ($r['status'] ?? '')) === 'absent') {
            $r['status'] = 'holiday';
        }
    }
    unset($r);
}

$summary = ['total' => 0, 'present' => 0, 'leave' => 0, 'absent' => 0, 'holiday' => 0];
foreach ($rows as $r) {
    $summary['total']++;
    $st = strtolower((string) ($r['status'] ?? 'absent'));
    if ($st === 'present') {
        $summary['present']++;
    } elseif ($st === 'leave') {
        $summary['leave']++;
    } elseif ($st === 'holiday') {
        $summary['holiday']++;
    } else {
        $summary['absent']++;
    }
}

$conn->close();
echo json_encode([
    'ok' => true,
    'date' => $date,
    'summary' => $summary,
    'rows' => $rows,
]);


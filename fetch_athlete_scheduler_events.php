<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !in_array(($_SESSION['role'] ?? ''), ['Athlete', 'Visitor'], true)) {
    echo json_encode([]);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode([]);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode([]);
    exit;
}

$registration_id = 0;
$login_email = '';
$u = $conn->prepare("SELECT username FROM users WHERE id = ? AND role IN ('Athlete','Visitor') LIMIT 1");
if ($u) {
    $u->bind_param('i', $user_id);
    $u->execute();
    $row = $u->get_result()->fetch_assoc();
    $u->close();
    $login_email = strtolower(trim((string)($row['username'] ?? '')));
}

if ($login_email !== '') {
    $r = $conn->prepare("SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete','special_athlete','visitor') ORDER BY reg_date DESC LIMIT 1");
    if ($r) {
        $r->bind_param('s', $login_email);
        $r->execute();
        $rr = $r->get_result()->fetch_assoc();
        $r->close();
        $registration_id = (int)($rr['id'] ?? 0);
    }
}

if ($registration_id <= 0) {
    $conn->close();
    echo json_encode([]);
    exit;
}

$events = [];

$tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
if ($tbl && $tbl->num_rows > 0) {
    $stmt = $conn->prepare("SELECT a.id, a.staff_id, a.department_id, a.service_type, a.start_time, a.end_time, a.status, s.full_name AS specialist_name, d.name AS department_name
                            FROM appointments a
                            LEFT JOIN staff s ON s.staff_id = a.staff_id
                            LEFT JOIN departments d ON d.id = a.department_id
                            WHERE a.registration_id = ? AND a.status != 'Cancelled'
                            ORDER BY a.start_time ASC");
    if ($stmt) {
        $stmt->bind_param('i', $registration_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $start = str_replace(' ', 'T', (string)$row['start_time']);
            $end = str_replace(' ', 'T', (string)$row['end_time']);
            $status = (string)($row['status'] ?? 'Scheduled');
            $color = '#2563eb';
            if ($status === 'Completed') $color = '#4b5563';
            if ($status === 'No-Show') $color = '#dc2626';
            $events[] = [
                'id' => 'app-' . (int)$row['id'],
                'title' => 'Appointment - ' . ((string)($row['service_type'] ?? '') !== '' ? (string)$row['service_type'] : 'Session'),
                'start' => $start,
                'end' => $end,
                'backgroundColor' => $color,
                'borderColor' => $color,
                'extendedProps' => [
                    'type' => 'appointment',
                    'status' => $status,
                    'specialistName' => (string)($row['specialist_name'] ?? ''),
                    'departmentName' => (string)($row['department_name'] ?? ''),
                ],
            ];
        }
        $stmt->close();
    }
}

$tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($tbl_sa && $tbl_sa->num_rows > 0) {
    $sa = $conn->prepare("SELECT sa.id, sa.session_type, sa.scheduled_date, sa.scheduled_time, sa.status, s.full_name AS specialist_name
                          FROM session_allocations sa
                          LEFT JOIN staff s ON s.staff_id = sa.staff_id
                          WHERE sa.registration_id = ?
                          ORDER BY sa.scheduled_date ASC, sa.scheduled_time ASC");
    if ($sa) {
        $sa->bind_param('i', $registration_id);
        $sa->execute();
        $res = $sa->get_result();
        while ($row = $res->fetch_assoc()) {
            $date = trim((string)($row['scheduled_date'] ?? ''));
            if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', substr($date, 0, 10))) {
                continue;
            }
            $date = substr($date, 0, 10);
            $timeRaw = trim((string)($row['scheduled_time'] ?? ''));
            if (preg_match('/^\d{1,2}:\d{2}$/', $timeRaw)) $timeRaw .= ':00';
            if (!preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $timeRaw)) $timeRaw = '09:00:00';
            if (strlen($timeRaw) === 7) $timeRaw = '0' . $timeRaw;
            $start = $date . 'T' . $timeRaw;
            $isCounselling = strtolower((string)($row['session_type'] ?? '')) === 'counselling';
            $durationMins = $isCounselling ? 30 : 45;
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +' . $durationMins . ' minutes'));
            $status = strtolower(trim((string)($row['status'] ?? '')));
            $color = $isCounselling ? '#f59e0b' : '#059669';
            if ($status === 'completed') $color = '#4b5563';
            $events[] = [
                'id' => ($isCounselling ? 'counselling-' : 'allotted-') . $registration_id . '-' . (int)$row['id'],
                'title' => $isCounselling ? 'Counselling session' : 'Allotted specialist session',
                'start' => $start,
                'end' => $end,
                'backgroundColor' => $color,
                'borderColor' => $color,
                'extendedProps' => [
                    'type' => $isCounselling ? 'counselling' : 'allotted',
                    'status' => (string)($row['status'] ?? ''),
                    'specialistName' => (string)($row['specialist_name'] ?? ''),
                    'counsellorName' => $isCounselling ? (string)($row['specialist_name'] ?? '') : '',
                ],
            ];
        }
        $sa->close();
    }
}

$conn->close();
echo json_encode($events);


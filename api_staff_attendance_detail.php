<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

$role = (string)($_SESSION['role'] ?? '');
$allowed = in_array($role, ['Super Admin', 'Director', 'Frontdesk', 'IT Support', 'Centre Head', 'Admin'], true)
    || (function_exists('rbac_has_centre_head_dashboard') && rbac_has_centre_head_dashboard());
if (!isset($_SESSION['is_logged_in']) || !$allowed) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$date = (string)($_GET['date'] ?? date('Y-m-d'));
if ($user_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+05:30'");

$staff = null;
$u = $conn->prepare("SELECT id, role, COALESCE(NULLIF(TRIM(full_name), ''), username) AS staff_name FROM users WHERE id = ? LIMIT 1");
if ($u) {
    $u->bind_param('i', $user_id);
    $u->execute();
    $staff = $u->get_result()->fetch_assoc();
    $u->close();
}
if (!$staff) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Staff not found']);
    exit;
}

$timeline = [];
$presence_minutes = 0;
$has_log = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
if ($has_log && $has_log->num_rows > 0) {
    $lg = $conn->prepare("SELECT logged_at, action, COALESCE(location,'') AS location, COALESCE(reason,'') AS reason FROM staff_attendance_log WHERE user_id = ? AND attendance_date = ? ORDER BY logged_at ASC");
    if ($lg) {
        $lg->bind_param('is', $user_id, $date);
        $lg->execute();
        $res = $lg->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $action = (string)($row['action'] ?? '');
            $kind = '';
            if (in_array($action, ['start_in_office', 'start_out_of_office', 'switch_in_office'], true)) {
                $kind = 'IN';
            } elseif (in_array($action, ['switch_out_of_office', 'end_of_day'], true)) {
                $kind = 'OUT';
            }
            $location = trim((string)($row['location'] ?? ''));
            $device = '';
            if ($location !== '') {
                $device = stripos($location, 'kanteerva') !== false ? 'Front Desk Terminal' : 'Mobile / Field';
            }
            $timeline[] = [
                'kind' => $kind,
                'timestamp' => (string)($row['logged_at'] ?? ''),
                'action' => $action,
                'location' => $location,
                'reason' => (string)($row['reason'] ?? ''),
                'device_tag' => $device,
            ];
        }
        $lg->close();
    }
}

if (empty($timeline)) {
    $sa = $conn->prepare("SELECT start_ts, end_ts, COALESCE(location,'') AS location, COALESCE(reason,'') AS reason FROM staff_attendance WHERE user_id = ? AND attendance_date = ? LIMIT 1");
    if ($sa) {
        $sa->bind_param('is', $user_id, $date);
        $sa->execute();
        $row = $sa->get_result()->fetch_assoc();
        $sa->close();
        if ($row) {
            $location = trim((string)($row['location'] ?? ''));
            $device = $location !== '' ? (stripos($location, 'kanteerva') !== false ? 'Front Desk Terminal' : 'Mobile / Field') : '';
            if (!empty($row['start_ts'])) {
                $timeline[] = [
                    'kind' => 'IN',
                    'timestamp' => (string)$row['start_ts'],
                    'action' => 'start_in_office',
                    'location' => $location,
                    'reason' => (string)($row['reason'] ?? ''),
                    'device_tag' => $device,
                ];
            }
            if (!empty($row['end_ts'])) {
                $timeline[] = [
                    'kind' => 'OUT',
                    'timestamp' => (string)$row['end_ts'],
                    'action' => 'end_of_day',
                    'location' => '',
                    'reason' => '',
                    'device_tag' => '',
                ];
            }
        }
    }
}

$open_in = null;
foreach ($timeline as $entry) {
    $ts = strtotime((string)($entry['timestamp'] ?? ''));
    if ($ts === false) {
        continue;
    }
    if (($entry['kind'] ?? '') === 'IN') {
        $open_in = $ts;
    } elseif (($entry['kind'] ?? '') === 'OUT' && $open_in !== null) {
        if ($ts > $open_in) {
            $presence_minutes += (int)floor(($ts - $open_in) / 60);
        }
        $open_in = null;
    }
}
if ($open_in !== null && $date === date('Y-m-d')) {
    $now = time();
    if ($now > $open_in) {
        $presence_minutes += (int)floor(($now - $open_in) / 60);
    }
}

$month_start = date('Y-m-01', strtotime($date));
$month_end = date('Y-m-t', strtotime($date));
$month_summary = ['present' => 0, 'absent' => 0, 'on_leave' => 0];
$m = $conn->prepare("SELECT status, COUNT(*) AS c FROM staff_attendance WHERE user_id = ? AND attendance_date BETWEEN ? AND ? GROUP BY status");
if ($m) {
    $m->bind_param('iss', $user_id, $month_start, $month_end);
    $m->execute();
    $res = $m->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $st = strtolower(trim((string)($row['status'] ?? '')));
        $c = (int)($row['c'] ?? 0);
        if ($st === 'present') $month_summary['present'] += $c;
        elseif ($st === 'absent') $month_summary['absent'] += $c;
        elseif ($st === 'on leave') $month_summary['on_leave'] += $c;
    }
    $m->close();
}

$leave_status = 'Unexcused Absence / No-Show';
$day_status = '';
$ds = $conn->prepare("SELECT status FROM staff_attendance WHERE user_id = ? AND attendance_date = ? LIMIT 1");
if ($ds) {
    $ds->bind_param('is', $user_id, $date);
    $ds->execute();
    $dr = $ds->get_result()->fetch_assoc();
    $ds->close();
    $day_status = strtolower(trim((string)($dr['status'] ?? '')));
}
$has_present_timeline = false;
foreach ($timeline as $entry) {
    if (($entry['kind'] ?? '') === 'IN') {
        $has_present_timeline = true;
        break;
    }
}
$is_present_day = $day_status === 'present' || $has_present_timeline;
$is_on_leave_day = $day_status === 'on leave';

$lv_tbl = $conn->query("SHOW TABLES LIKE 'consultant_leave_applications'");
$approved_leave_type = '';
if ($lv_tbl && $lv_tbl->num_rows > 0) {
    $lv = $conn->prepare("SELECT leave_type FROM consultant_leave_applications WHERE user_id = ? AND status = 'approved' AND start_date <= ? AND end_date >= ? ORDER BY id DESC LIMIT 1");
    if ($lv) {
        $lv->bind_param('iss', $user_id, $date, $date);
        $lv->execute();
        $lr = $lv->get_result()->fetch_assoc();
        $lv->close();
        if ($lr) {
            $approved_leave_type = (string)($lr['leave_type'] ?? '');
        }
    }
}

if ($is_present_day) {
    $leave_status = 'Not Applicable';
} elseif ($is_on_leave_day || $approved_leave_type !== '') {
    $leave_status = 'Approved Leave' . ($approved_leave_type !== '' ? ' (' . $approved_leave_type . ')' : '');
} else {
    $leave_status = 'Unexcused Absence / No-Show';
}
$is_holiday = false;
$h = $conn->prepare("SELECT 1 FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
if ($h) {
    $h->bind_param('s', $date);
    $h->execute();
    $is_holiday = (bool)$h->get_result()->fetch_assoc();
    $h->close();
}
if ($is_holiday) {
    $leave_status = 'Holiday';
} elseif (date('w', strtotime($date)) === '0') {
    $leave_status = 'Sunday';
}

$sessions = [];
$role_name = (string)($staff['role'] ?? '');
if (in_array($role_name, ['Specialist', 'Department Head'], true)) {
    $staff_id = 0;
    $sid = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    if ($sid) {
        $sid->bind_param('i', $user_id);
        $sid->execute();
        $sr = $sid->get_result()->fetch_assoc();
        $sid->close();
        $staff_id = (int)($sr['staff_id'] ?? 0);
    }
    if ($staff_id > 0) {
        $seenSessions = [];
        $ap = $conn->prepare("SELECT COALESCE(r.full_name, 'Athlete') AS athlete_name, a.start_time, a.end_time, COALESCE(a.status,'Scheduled') AS status
                              FROM appointments a
                              LEFT JOIN registrations r ON r.id = a.registration_id
                              WHERE a.staff_id = ? AND DATE(a.start_time) = ? AND LOWER(TRIM(COALESCE(a.status,''))) != 'cancelled'
                              ORDER BY a.start_time ASC");
        if ($ap) {
            $ap->bind_param('is', $staff_id, $date);
            $ap->execute();
            $res = $ap->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $key = 'app|' . (string)($row['athlete_name'] ?? '') . '|' . (string)($row['start_time'] ?? '') . '|' . (string)($row['end_time'] ?? '');
                $seenSessions[$key] = true;
                $sessions[] = [
                    'athlete' => (string)($row['athlete_name'] ?? 'Athlete'),
                    'start' => (string)($row['start_time'] ?? ''),
                    'end' => (string)($row['end_time'] ?? ''),
                    'status' => (string)($row['status'] ?? 'Scheduled'),
                ];
            }
            $ap->close();
        }

        // Also include regular assigned sessions from session_allocations.
        $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
        if ($sa_tbl && $sa_tbl->num_rows > 0) {
            $sa = $conn->prepare("SELECT COALESCE(r.full_name, 'Athlete') AS athlete_name, sa.scheduled_date, sa.scheduled_time, COALESCE(sa.status,'Scheduled') AS status
                                  FROM session_allocations sa
                                  LEFT JOIN registrations r ON r.id = sa.registration_id
                                  WHERE sa.staff_id = ? AND sa.scheduled_date = ? AND LOWER(TRIM(COALESCE(sa.session_type,''))) = 'regular'
                                  ORDER BY sa.scheduled_time ASC");
            if ($sa) {
                $sa->bind_param('is', $staff_id, $date);
                $sa->execute();
                $res = $sa->get_result();
                while ($res && ($row = $res->fetch_assoc())) {
                    $time = trim((string)($row['scheduled_time'] ?? '09:00:00'));
                    if (preg_match('/^\d{1,2}:\d{2}$/', $time)) $time .= ':00';
                    if (!preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $time)) $time = '09:00:00';
                    if (strlen($time) === 7) $time = '0' . $time;
                    $start = $date . ' ' . $time;
                    $end = date('Y-m-d H:i:s', strtotime($start . ' +45 minutes'));
                    $ath = (string)($row['athlete_name'] ?? 'Athlete');
                    $key = 'sa|' . $ath . '|' . $start . '|' . $end;
                    if (isset($seenSessions[$key])) continue;
                    $seenSessions[$key] = true;
                    $sessions[] = [
                        'athlete' => $ath,
                        'start' => $start,
                        'end' => $end,
                        'status' => (string)($row['status'] ?? 'Scheduled'),
                    ];
                }
                $sa->close();
            }
        }

        // Legacy fallback: allotted sessions from registrations table.
        $c1 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_staff_id'");
        $c2 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'");
        $c3 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'");
        $reg_cols_ok = ($c1 && $c1->num_rows > 0) && ($c2 && $c2->num_rows > 0) && ($c3 && $c3->num_rows > 0);
        if ($reg_cols_ok) {
            $rg = $conn->prepare("SELECT COALESCE(full_name, 'Athlete') AS athlete_name, appointment_date, appointment_time, COALESCE(appointment_status,'Scheduled') AS status
                                  FROM registrations
                                  WHERE allotted_staff_id = ? AND appointment_date = ?
                                  ORDER BY appointment_time ASC");
            if ($rg) {
                $rg->bind_param('is', $staff_id, $date);
                $rg->execute();
                $res = $rg->get_result();
                while ($res && ($row = $res->fetch_assoc())) {
                    $time = trim((string)($row['appointment_time'] ?? '09:00:00'));
                    if (preg_match('/^\d{1,2}:\d{2}$/', $time)) $time .= ':00';
                    if (!preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $time)) $time = '09:00:00';
                    if (strlen($time) === 7) $time = '0' . $time;
                    $start = $date . ' ' . $time;
                    $end = date('Y-m-d H:i:s', strtotime($start . ' +45 minutes'));
                    $ath = (string)($row['athlete_name'] ?? 'Athlete');
                    $key = 'rg|' . $ath . '|' . $start . '|' . $end;
                    if (isset($seenSessions[$key])) continue;
                    $seenSessions[$key] = true;
                    $sessions[] = [
                        'athlete' => $ath,
                        'start' => $start,
                        'end' => $end,
                        'status' => (string)($row['status'] ?? 'Scheduled'),
                    ];
                }
                $rg->close();
            }
        }

        usort($sessions, function($a, $b) {
            return strcmp((string)($a['start'] ?? ''), (string)($b['start'] ?? ''));
        });
    }
}

$hours = intdiv($presence_minutes, 60);
$mins = $presence_minutes % 60;
$conn->close();

echo json_encode([
    'ok' => true,
    'staff' => [
        'user_id' => (int)$staff['id'],
        'name' => (string)($staff['staff_name'] ?? ''),
        'role' => (string)($staff['role'] ?? ''),
    ],
    'date' => $date,
    'timeline' => $timeline,
    'presence_minutes' => $presence_minutes,
    'presence_label' => $hours . 'h ' . $mins . 'm',
    'month_summary' => $month_summary,
    'leave_status' => $leave_status,
    'sessions' => $sessions,
]);


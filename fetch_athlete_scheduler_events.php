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
$requested_registration_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode([]);
    exit;
}

$registration_id = 0;
$login_email = '';
$has_users_registration_id = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
$user_cols = 'username';
if ($has_users_registration_id && $has_users_registration_id->num_rows > 0) {
    $user_cols .= ', registration_id';
}
$u = $conn->prepare("SELECT $user_cols FROM users WHERE id = ? AND role IN ('Athlete','Visitor') LIMIT 1");
if ($u) {
    $u->bind_param('i', $user_id);
    $u->execute();
    $row = $u->get_result()->fetch_assoc();
    $u->close();
    $login_email = strtolower(trim((string)($row['username'] ?? '')));
    if (isset($row['registration_id']) && (int)$row['registration_id'] > 0) {
        $registration_id = (int)$row['registration_id'];
    }
}

// Prefer explicit user->registration link when available.
if ($registration_id > 0) {
    $rById = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete','special_athlete','visitor') LIMIT 1");
    if ($rById) {
        $rById->bind_param('i', $registration_id);
        $rById->execute();
        $rr = $rById->get_result()->fetch_assoc();
        $rById->close();
        if (!$rr) {
            $registration_id = 0;
        }
    }
}

// Fallback to email-based matching (legacy accounts).
if ($registration_id <= 0 && $login_email !== '') {
    $r = $conn->prepare("SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete','special_athlete','visitor') ORDER BY (
        (CASE WHEN phone IS NOT NULL AND TRIM(phone) != '' THEN 1 ELSE 0 END) +
        (CASE WHEN dob IS NOT NULL AND TRIM(COALESCE(dob,'')) != '' THEN 1 ELSE 0 END) +
        (CASE WHEN gender IS NOT NULL AND TRIM(COALESCE(gender,'')) != '' THEN 1 ELSE 0 END) +
        (CASE WHEN address IS NOT NULL AND TRIM(COALESCE(address,'')) != '' THEN 1 ELSE 0 END) +
        (CASE WHEN sport_type IS NOT NULL AND TRIM(COALESCE(sport_type,'')) != '' THEN 1 ELSE 0 END) +
        (CASE WHEN visit_purpose IS NOT NULL AND TRIM(COALESCE(visit_purpose,'')) != '' THEN 1 ELSE 0 END)
    ) DESC, reg_date DESC, id DESC LIMIT 1");
    if ($r) {
        $r->bind_param('s', $login_email);
        $r->execute();
        $rr = $r->get_result()->fetch_assoc();
        $r->close();
        $registration_id = (int)($rr['id'] ?? 0);
    }
}

// If dashboard passed an explicit registration_id, prefer it when it belongs to this account.
if ($requested_registration_id > 0) {
    $forced = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete','special_athlete','visitor') LIMIT 1");
    if ($forced) {
        $forced->bind_param('i', $requested_registration_id);
        $forced->execute();
        $fr = $forced->get_result()->fetch_assoc();
        $forced->close();
        if ($fr) {
            if ($registration_id <= 0 || $requested_registration_id === $registration_id) {
                $registration_id = $requested_registration_id;
            } elseif ($login_email !== '') {
                // Safety: only allow override when the requested registration has same email as logged-in user.
                $owner = $conn->prepare("SELECT 1 FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(email,''))) = ? LIMIT 1");
                if ($owner) {
                    $owner->bind_param('is', $requested_registration_id, $login_email);
                    $owner->execute();
                    $ok = $owner->get_result()->fetch_assoc();
                    $owner->close();
                    if ($ok) {
                        $registration_id = $requested_registration_id;
                    }
                }
            }
        }
    }
}

if ($registration_id <= 0) {
    $conn->close();
    echo json_encode([]);
    exit;
}

$events = [];
$seenKeys = [];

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
            $seenKeys['appointment|' . $start . '|' . $end] = true;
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
            $seenKeys[($isCounselling ? 'counselling' : 'allotted') . '|' . $start . '|' . $end] = true;
        }
        $sa->close();
    }
}

// Fallback for older data flow: some athlete schedules are stored directly on registrations.
$hasAllotted = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_staff_id'");
$hasApptDate = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'");
$hasApptTime = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'");
if ($hasAllotted && $hasAllotted->num_rows > 0 && $hasApptDate && $hasApptDate->num_rows > 0 && $hasApptTime && $hasApptTime->num_rows > 0) {
    $legacy = $conn->prepare("SELECT r.id, r.appointment_date, r.appointment_time, r.full_name, s.full_name AS specialist_name
                              FROM registrations r
                              LEFT JOIN staff s ON s.staff_id = r.allotted_staff_id
                              WHERE r.id = ? AND r.allotted_staff_id IS NOT NULL AND r.appointment_date IS NOT NULL AND r.appointment_time IS NOT NULL");
    if ($legacy) {
        $legacy->bind_param('i', $registration_id);
        $legacy->execute();
        $res = $legacy->get_result();
        while ($row = $res->fetch_assoc()) {
            $date = trim((string)($row['appointment_date'] ?? ''));
            if (strpos($date, ' ') !== false) $date = explode(' ', $date)[0];
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
            $time = trim((string)($row['appointment_time'] ?? ''));
            if (preg_match('/^\d{1,2}:\d{2}$/', $time)) $time .= ':00';
            if (!preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $time)) $time = '09:00:00';
            if (strlen($time) === 7) $time = '0' . $time;
            $start = $date . 'T' . $time;
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +45 minutes'));
            $key = 'allotted|' . $start . '|' . $end;
            if (isset($seenKeys[$key])) continue;
            $seenKeys[$key] = true;
            $events[] = [
                'id' => 'allotted-reg-' . (int)$row['id'],
                'title' => 'Allotted specialist session',
                'start' => $start,
                'end' => $end,
                'backgroundColor' => '#059669',
                'borderColor' => '#047857',
                'extendedProps' => [
                    'type' => 'allotted',
                    'status' => 'Scheduled',
                    'specialistName' => (string)($row['specialist_name'] ?? ''),
                ],
            ];
        }
        $legacy->close();
    }
}

$hasCounsellor = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'");
$hasCsDate = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_date'");
$hasCsTime = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_time'");
if ($hasCounsellor && $hasCounsellor->num_rows > 0 && $hasCsDate && $hasCsDate->num_rows > 0 && $hasCsTime && $hasCsTime->num_rows > 0) {
    $legacyCouns = $conn->prepare("SELECT r.id, r.counselling_scheduled_date, r.counselling_scheduled_time, r.counselling_completed, s.full_name AS counsellor_name
                                   FROM registrations r
                                   LEFT JOIN staff s ON s.staff_id = r.counsellor_staff_id
                                   WHERE r.id = ? AND r.counsellor_staff_id IS NOT NULL AND r.counselling_scheduled_date IS NOT NULL AND r.counselling_scheduled_time IS NOT NULL");
    if ($legacyCouns) {
        $legacyCouns->bind_param('i', $registration_id);
        $legacyCouns->execute();
        $res = $legacyCouns->get_result();
        while ($row = $res->fetch_assoc()) {
            $date = trim((string)($row['counselling_scheduled_date'] ?? ''));
            if (strpos($date, ' ') !== false) $date = explode(' ', $date)[0];
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
            $time = trim((string)($row['counselling_scheduled_time'] ?? ''));
            if (preg_match('/^\d{1,2}:\d{2}$/', $time)) $time .= ':00';
            if (!preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $time)) $time = '09:00:00';
            if (strlen($time) === 7) $time = '0' . $time;
            $start = $date . 'T' . $time;
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +30 minutes'));
            $key = 'counselling|' . $start . '|' . $end;
            if (isset($seenKeys[$key])) continue;
            $seenKeys[$key] = true;
            $completed = !empty($row['counselling_completed']);
            $events[] = [
                'id' => 'counselling-reg-' . (int)$row['id'],
                'title' => $completed ? 'Counselling session ✓' : 'Counselling session',
                'start' => $start,
                'end' => $end,
                'backgroundColor' => $completed ? '#4b5563' : '#f59e0b',
                'borderColor' => $completed ? '#374151' : '#d97706',
                'extendedProps' => [
                    'type' => 'counselling',
                    'status' => $completed ? 'Completed' : 'Scheduled',
                    'counsellorName' => (string)($row['counsellor_name'] ?? ''),
                ],
            ];
        }
        $legacyCouns->close();
    }
}

// Queue/legacy appointment slot directly on registrations row (used in athlete appointments page).
$hasLegacyDate = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'");
$hasLegacyTime = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'");
$hasLegacyStatus = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_status'");
$hasLegacyStaff = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_staff_id'");
if ($hasLegacyDate && $hasLegacyDate->num_rows > 0 && $hasLegacyTime && $hasLegacyTime->num_rows > 0) {
    $legacyRow = $conn->prepare("SELECT appointment_date, appointment_time, " .
        (($hasLegacyStatus && $hasLegacyStatus->num_rows > 0) ? "appointment_status, " : "'Scheduled' AS appointment_status, ") .
        (($hasLegacyStaff && $hasLegacyStaff->num_rows > 0) ? "allotted_staff_id " : "0 AS allotted_staff_id ") .
        "FROM registrations WHERE id = ? LIMIT 1");
    if ($legacyRow) {
        $legacyRow->bind_param('i', $registration_id);
        $legacyRow->execute();
        $rr = $legacyRow->get_result()->fetch_assoc();
        $legacyRow->close();
        if ($rr) {
            $date = trim((string)($rr['appointment_date'] ?? ''));
            if (strpos($date, ' ') !== false) $date = explode(' ', $date)[0];
            $time = trim((string)($rr['appointment_time'] ?? ''));
            if (preg_match('/^\d{1,2}:\d{2}$/', $time)) $time .= ':00';
            if (strlen($time) === 7) $time = '0' . $time;
            $statusRaw = trim((string)($rr['appointment_status'] ?? 'Scheduled'));
            $statusNorm = strtolower($statusRaw);
            if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
                if (in_array($statusNorm, ['allotted', 'pending', 'allocated to dept', 'scheduled'], true)) {
                    $start = $date . 'T' . $time;
                    $end = date('Y-m-d\TH:i:s', strtotime($start . ' +45 minutes'));
                    $key = 'queue|' . $start . '|' . $end;
                    if (!isset($seenKeys[$key])) {
                        $seenKeys[$key] = true;
                        $sid = (int)($rr['allotted_staff_id'] ?? 0);
                        $specialistName = '';
                        if ($sid > 0) {
                            $sp = $conn->prepare("SELECT full_name FROM staff WHERE staff_id = ? LIMIT 1");
                            if ($sp) {
                                $sp->bind_param('i', $sid);
                                $sp->execute();
                                $sr = $sp->get_result()->fetch_assoc();
                                $sp->close();
                                $specialistName = trim((string)($sr['full_name'] ?? ''));
                            }
                        }
                        $events[] = [
                            'id' => 'queue-reg-' . $registration_id,
                            'title' => $specialistName !== '' ? 'Appointment (Queue) - ' . $specialistName : 'Appointment (Queue)',
                            'start' => $start,
                            'end' => $end,
                            'backgroundColor' => '#f59e0b',
                            'borderColor' => '#d97706',
                            'extendedProps' => [
                                'type' => 'appointment_queue',
                                'status' => $statusRaw !== '' ? $statusRaw : 'Scheduled',
                                'specialistName' => $specialistName,
                            ],
                        ];
                    }
                }
            }
        }
    }
}

$conn->close();
echo json_encode($events);

<?php
/**
 * Cancel HOD-assigned session (registrations + session_allocations).
 * — Assigned specialist: only their own allotment.
 * — Super Admin / Admin / Frontdesk / IT Support / HOD: any allotment (same time + buffer rules).
 * Wall-clock: on or before (session start − CANCELLATION_CUTOFF_MINS_BEFORE_START).
 * Also enforces X−1−20 via scheduling_validate_allocation_cancellation.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
require_once __DIR__ . '/includes/appointment_cancellation_sync.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing registration_id']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid session']);
    exit;
}

$roleNorm = strtolower(trim((string)($_SESSION['role'] ?? '')));
if (!in_array($roleNorm, ['super admin', 'admin', 'frontdesk', 'it support', 'specialist', 'department head', 'athlete', 'visitor'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$can_cancel_any = in_array($roleNorm, ['super admin', 'admin', 'frontdesk', 'it support'], true);
if (!$can_cancel_any && in_array($roleNorm, ['specialist', 'department head'], true)) {
    $hod = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
    if ($hod) {
        $stmt_h = $conn->prepare('SELECT u.is_hod FROM users u WHERE u.id = ? LIMIT 1');
        if ($stmt_h) {
            $stmt_h->bind_param('i', $user_id);
            $stmt_h->execute();
            $uh = $stmt_h->get_result()->fetch_assoc();
            $stmt_h->close();
            if ($uh && !empty($uh['is_hod'])) {
                $can_cancel_any = true;
            }
        }
    }
}

// Athlete/Visitor can cancel their own booked slots (reason + deadline enforced).
$is_athlete_canceller = in_array($roleNorm, ['athlete', 'visitor'], true);
$cancel_reason = trim((string)($_POST['reason'] ?? $_POST['cancellation_reason'] ?? ''));
$require_reason = !empty($_POST['require_reason']) && (string)$_POST['require_reason'] === '1';

// Viewer staff_id (for specialist / dept head cancelling only their own)
$viewer_staff_id = null;
$has_hod = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
$has_dept = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'")->num_rows > 0;
$user_cols = "id";
if ($has_hod) {
    $user_cols .= ", is_hod";
}
if ($has_dept) {
    $user_cols .= ", department_id";
}
$has_staff_col = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'")->num_rows > 0;
if ($has_staff_col) {
    $user_cols .= ", staff_id";
}
$stmt_u = $conn->prepare("SELECT " . $user_cols . " FROM users WHERE id = ? LIMIT 1");
if ($stmt_u) {
    $stmt_u->bind_param("i", $user_id);
    $stmt_u->execute();
    $ru = $stmt_u->get_result();
    if ($ru && $ru->num_rows > 0) {
        $urow = $ru->fetch_assoc();
        if ($has_staff_col && !empty($urow['staff_id'])) {
            $viewer_staff_id = (int)$urow['staff_id'];
        }
    }
    $stmt_u->close();
}
if ($viewer_staff_id === null) {
    $stmt_s = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    if ($stmt_s) {
        $stmt_s->bind_param("i", $user_id);
        $stmt_s->execute();
        $rs = $stmt_s->get_result();
        if ($rs && $rs->num_rows > 0) {
            $viewer_staff_id = (int)$rs->fetch_assoc()['staff_id'];
        }
        $stmt_s->close();
    }
}

$stmt = $conn->prepare("SELECT id, allotted_staff_id, appointment_date, appointment_time, appointment_status, category FROM registrations WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $registration_id);
$stmt->execute();
$reg = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$reg) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found']);
    exit;
}

if (strtolower(trim((string)($reg['category'] ?? ''))) === 'intern') {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Not applicable']);
    exit;
}

$param_staff_id = (int)($_POST['staff_id'] ?? 0);
$param_date = trim((string)($_POST['scheduled_date'] ?? $_POST['slot_date'] ?? $_POST['date'] ?? ''));
$param_time = trim((string)($_POST['scheduled_time'] ?? $_POST['slot_time'] ?? $_POST['time'] ?? ''));
$param_request_id = (int)($_POST['request_id'] ?? 0);
$param_appointment_id = (int)($_POST['appointment_id'] ?? 0);

$target_staff_id = $param_staff_id;
$target_date = $param_date;
$target_time = $param_time;

if ($param_request_id > 0) {
    $ar_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($ar_tbl && $ar_tbl->num_rows > 0) {
        $st_ar = $conn->prepare("SELECT assigned_staff_id, requested_date, slot_start_time FROM appointment_requests WHERE id = ? LIMIT 1");
        if ($st_ar) {
            $st_ar->bind_param("i", $param_request_id);
            $st_ar->execute();
            $ar_r = $st_ar->get_result()->fetch_assoc();
            $st_ar->close();
            if ($ar_r) {
                if ($target_staff_id <= 0) $target_staff_id = (int)($ar_r['assigned_staff_id'] ?? 0);
                if ($target_date === '') $target_date = trim((string)($ar_r['requested_date'] ?? ''));
                if ($target_time === '') $target_time = trim((string)($ar_r['slot_start_time'] ?? ''));
            }
        }
    }
}

if ($param_appointment_id > 0) {
    $apt_tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($apt_tbl && $apt_tbl->num_rows > 0) {
        $st_apt = $conn->prepare("SELECT staff_id, DATE(start_time) AS d, TIME(start_time) AS t FROM appointments WHERE id = ? LIMIT 1");
        if ($st_apt) {
            $st_apt->bind_param("i", $param_appointment_id);
            $st_apt->execute();
            $apt_r = $st_apt->get_result()->fetch_assoc();
            $st_apt->close();
            if ($apt_r) {
                if ($target_staff_id <= 0) $target_staff_id = (int)($apt_r['staff_id'] ?? 0);
                if ($target_date === '') $target_date = trim((string)($apt_r['d'] ?? ''));
                if ($target_time === '') $target_time = trim((string)($apt_r['t'] ?? ''));
            }
        }
    }
}

if ($target_staff_id <= 0) {
    $target_staff_id = (int)($reg['allotted_staff_id'] ?? 0);
}
if ($target_date === '') {
    $target_date = trim((string)($reg['appointment_date'] ?? ''));
}
if ($target_time === '') {
    $target_time = trim((string)($reg['appointment_time'] ?? ''));
}

if ($target_staff_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'No specialist assignment to cancel']);
    exit;
}

if ($is_athlete_canceller) {
    // Ownership guard: athletes/visitors may cancel only their own registration.
    $allowed = false;
    $has_users_registration_id = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'")->num_rows > 0;
    if ($has_users_registration_id) {
        $stOwn = $conn->prepare("SELECT registration_id FROM users WHERE id = ? AND role IN ('Athlete','Visitor') LIMIT 1");
        if ($stOwn) {
            $stOwn->bind_param("i", $user_id);
            $stOwn->execute();
            $ownRow = $stOwn->get_result()->fetch_assoc();
            $stOwn->close();
            $ownRegId = $ownRow && isset($ownRow['registration_id']) ? (int)$ownRow['registration_id'] : 0;
            $allowed = ($ownRegId === (int)$registration_id);
        }
    }
    if (!$allowed) {
        $stOwn2 = $conn->prepare("
            SELECT 1
            FROM users u
            INNER JOIN registrations r
                ON LOWER(TRIM(r.email)) = LOWER(TRIM(u.username))
            WHERE u.id = ?
              AND u.role IN ('Athlete','Visitor')
              AND r.id = ?
            LIMIT 1
        ");
        if ($stOwn2) {
            $stOwn2->bind_param("ii", $user_id, $registration_id);
            $stOwn2->execute();
            $allowed = ($stOwn2->get_result()->fetch_assoc() !== null);
            $stOwn2->close();
        }
    }

    if (!$allowed) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Unauthorized: you can only cancel your own booked session']);
        exit;
    }
}

if (!$can_cancel_any && !$is_athlete_canceller) {
    if ($viewer_staff_id === null || $viewer_staff_id !== $target_staff_id) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'You can only cancel sessions assigned to you']);
        exit;
    }
}

if ($target_date !== '' && $target_time !== '') {
    if (strlen($target_time) === 5) {
        $target_time .= ':00';
    }
    $start_sql = $target_date . ' ' . $target_time;
    $start_ts = strtotime($start_sql);
    if ($start_ts) {
        $now_ts = time();
        $deadline_ts = $start_ts - (CANCELLATION_CUTOFF_MINS_BEFORE_START * 60);
        if ($now_ts > $deadline_ts && !$can_cancel_any) {
            $conn->close();
            echo json_encode([
                'ok' => false,
                'message' => 'Cancellation deadline has passed. You must cancel on or before ' . date('g:i A', $deadline_ts) . ' for a session starting at ' . date('g:i A', $start_ts) . ' (' . CANCELLATION_CUTOFF_MINS_BEFORE_START . ' minutes before start).',
                'rule' => 'CANCELLATION_TIME_WINDOW',
            ]);
            exit;
        }

        $buf = scheduling_validate_allocation_cancellation($conn, $target_staff_id, $registration_id, $start_sql);
        if (!$buf['approved']) {
            $conn->close();
            echo json_encode([
                'ok' => false,
                'message' => $buf['reason'],
                'rule' => $buf['rule'],
            ]);
            exit;
        }
    }
}

if ($require_reason && $cancel_reason === '') {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Cancellation reason is required', 'rule' => 'REASON_REQUIRED']);
    exit;
}

// Persist cancellation reason for the cancellation UX.
$cr_col = $conn->query("SHOW COLUMNS FROM session_allocations LIKE 'cancellation_reason'");
if (!$cr_col || $cr_col->num_rows === 0) {
    $conn->query("ALTER TABLE session_allocations ADD COLUMN cancellation_reason TEXT NULL");
}
$cancel_reason_db = ($cancel_reason !== '') ? $cancel_reason : null;

$conn->begin_transaction();
try {
    appointment_cancellation_sync_from_session_allocation(
        $conn,
        $registration_id,
        $target_staff_id,
        $target_date,
        $target_time,
        $param_request_id,
        $param_appointment_id,
        $cancel_reason_db ?: ''
    );
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()]);
    exit;
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Session allocation cancelled']);

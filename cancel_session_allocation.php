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

$allotted = (int)($reg['allotted_staff_id'] ?? 0);
if ($allotted <= 0) {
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
    if ($viewer_staff_id === null || $viewer_staff_id !== $allotted) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'You can only cancel sessions assigned to you']);
        exit;
    }
}

$ad = trim((string)($reg['appointment_date'] ?? ''));
$at = trim((string)($reg['appointment_time'] ?? ''));
if ($ad === '' || $at === '') {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'No scheduled session to cancel']);
    exit;
}

if (strlen($at) === 5) {
    $at .= ':00';
}
$start_sql = $ad . ' ' . $at;
$start_ts = strtotime($start_sql);
if (!$start_ts) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid session date/time']);
    exit;
}

$now_ts = time();
$deadline_ts = $start_ts - (CANCELLATION_CUTOFF_MINS_BEFORE_START * 60);
if ($now_ts > $deadline_ts) {
    $conn->close();
    echo json_encode([
        'ok' => false,
        'message' => 'Cancellation deadline has passed. You must cancel on or before ' . date('g:i A', $deadline_ts) . ' for a session starting at ' . date('g:i A', $start_ts) . ' (' . CANCELLATION_CUTOFF_MINS_BEFORE_START . ' minutes before start).',
        'rule' => 'CANCELLATION_TIME_WINDOW',
    ]);
    exit;
}

$buf = scheduling_validate_allocation_cancellation($conn, $allotted, $registration_id, $start_sql);
if (!$buf['approved']) {
    $conn->close();
    echo json_encode([
        'ok' => false,
        'message' => $buf['reason'],
        'rule' => $buf['rule'],
    ]);
    exit;
}

if ($require_reason && $cancel_reason === '') {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Cancellation reason is required', 'rule' => 'REASON_REQUIRED']);
    exit;
}

// Persist cancellation reason for the new cancellation UX.
$cr_col = $conn->query("SHOW COLUMNS FROM session_allocations LIKE 'cancellation_reason'");
if (!$cr_col || $cr_col->num_rows === 0) {
    $conn->query("ALTER TABLE session_allocations ADD COLUMN cancellation_reason TEXT NULL");
}
$cancel_reason_db = ($cancel_reason !== '') ? $cancel_reason : null;

$conn->begin_transaction();
try {
    if ($can_cancel_any) {
        $upd = $conn->prepare("UPDATE registrations SET allotted_staff_id = NULL, appointment_date = NULL, appointment_time = NULL, appointment_status = NULL WHERE id = ? AND allotted_staff_id IS NOT NULL");
        $upd->bind_param("i", $registration_id);
    } else {
        $upd = $conn->prepare("UPDATE registrations SET allotted_staff_id = NULL, appointment_date = NULL, appointment_time = NULL, appointment_status = NULL WHERE id = ? AND allotted_staff_id = ?");
        $upd->bind_param("ii", $registration_id, $viewer_staff_id);
    }
    $upd->execute();
    $ok = $upd->affected_rows > 0;
    $upd->close();

    if (!$ok) {
        $conn->rollback();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Could not update registration']);
        exit;
    }

    $tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($tbl_sa && $tbl_sa->num_rows > 0) {
        $u2 = $conn->prepare("UPDATE session_allocations SET status = 'cancelled', cancellation_reason = ?, updated_at = NOW() WHERE registration_id = ? AND session_type = 'regular' AND staff_id = ?");
        if ($u2) {
            $u2->bind_param("sii", $cancel_reason_db, $registration_id, $allotted);
            $u2->execute();
            $u2->close();
        }
    }

    // Refund session credit to patient_packages
    $tbl_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if ($tbl_pp && $tbl_pp->num_rows > 0) {
        // Resolve staff's department type
        $st_dept = $conn->prepare("SELECT department FROM staff WHERE staff_id = ? LIMIT 1");
        $st_dept->bind_param("i", $allotted);
        $st_dept->execute();
        $sd_res = $st_dept->get_result()->fetch_assoc();
        $st_dept->close();

        $sd_label = strtolower(trim((string)($sd_res['department'] ?? '')));
        $cType = null;
        if (strpos($sd_label, 'physio') !== false) $cType = 'physio';
        elseif (strpos($sd_label, 'strength') !== false || strpos($sd_label, 'conditioning') !== false || strpos($sd_label, 's and c') !== false) $cType = 'snc';
        elseif (strpos($sd_label, 'psych') !== false) $cType = 'psych';

        if ($cType !== null) {
            $today = date('Y-m-d');
            $updPP = $conn->prepare("UPDATE patient_packages SET {$cType}_used = GREATEST(0, (int){$cType}_used - 1), status = 'Active' WHERE registration_id = ? AND status IN ('Active','Completed') AND validity_end_date >= ? ORDER BY id DESC LIMIT 1");
            if ($updPP) {
                $updPP->bind_param("is", $registration_id, $today);
                $updPP->execute();
                $updPP->close();
            }
        }
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Server error']);
    exit;
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Session allocation cancelled']);

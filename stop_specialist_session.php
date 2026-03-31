<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/reschedule_queue_helpers.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid registration']);
    exit;
}

function stop_session_duration_min(string $department_name): int {
    $dept = strtolower(trim($department_name));
    if ((strpos($dept, 'strength') !== false && strpos($dept, 'conditioning') !== false) || strpos($dept, 's&c') !== false || $dept === 's and c') {
        return 60;
    }
    if (strpos($dept, 'psych') !== false) {
        return 45;
    }
    if (strpos($dept, 'biomech') !== false) {
        return 60;
    }
    return 30;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');
if (function_exists('mysqli_report')) {
    mysqli_report(defined('MYSQLI_REPORT_OFF') ? MYSQLI_REPORT_OFF : 0);
}

$staff_id = null;
$cr_staff_col = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
if ($cr_staff_col && $cr_staff_col->num_rows > 0) {
    $st = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role IN ('Specialist','Centre Head') LIMIT 1");
    if ($st) {
        $st->bind_param('i', $user_id);
        $st->execute();
        $sr = $st->get_result();
        if ($sr && ($u = $sr->fetch_assoc()) && isset($u['staff_id']) && $u['staff_id'] !== null && $u['staff_id'] !== '') {
            $staff_id = (int)$u['staff_id'];
        }
        $st->close();
    }
}
if ($staff_id === null || $staff_id <= 0) {
    $st = $conn->prepare('SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $user_id);
        $st->execute();
        $sr = $st->get_result();
        if ($sr && ($u = $sr->fetch_assoc())) {
            $staff_id = (int)$u['staff_id'];
        }
        $st->close();
    }
}
if ($staff_id === null || $staff_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Your account is not linked to a staff profile.']);
    exit;
}

$q = $conn->prepare("
    SELECT r.id, r.allotted_staff_id, r.appointment_date, r.appointment_time, r.appointment_status, r.category,
           COALESCE(s.department, '') AS department_name
    FROM registrations r
    LEFT JOIN staff s ON s.staff_id = r.allotted_staff_id
    WHERE r.id = ? AND r.allotted_staff_id = ?
    LIMIT 1
");
$q->bind_param('ii', $registration_id, $staff_id);
$q->execute();
$res = $q->get_result();
$row = $res ? $res->fetch_assoc() : null;
$q->close();
if (!$row) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Athlete not found or not assigned to you.']);
    exit;
}

$cat = strtolower(trim((string)($row['category'] ?? '')));
if ($cat === 'intern') {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Not applicable for interns.']);
    exit;
}
$apt = trim((string)($row['appointment_status'] ?? ''));
if (strcasecmp($apt, 'Allotted') !== 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Only allotted sessions can be stopped.']);
    exit;
}

$d = trim((string)($row['appointment_date'] ?? ''));
$t = trim((string)($row['appointment_time'] ?? ''));
if ($d === '' || $t === '') {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Session time is missing.']);
    exit;
}
if (preg_match('/^(\d{1,2}):(\d{2})/', $t, $m)) {
    $t = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
}
$start_ts = strtotime($d . ' ' . $t);
if (!$start_ts) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid session time.']);
    exit;
}
$stop_window_end = $start_ts + (15 * 60);
$now_ts = time();
if ($now_ts < $start_ts || $now_ts > $stop_window_end) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Stop Session is available only during the first 15 minutes from session start.']);
    exit;
}

$conn->begin_transaction();
try {
    // Free the booked slot immediately across schedulers while preserving original timing in reschedule_queue.
    $upd_status = $conn->prepare("UPDATE registrations SET appointment_status = 'Stopped', appointment_date = NULL, appointment_time = NULL, allotted_staff_id = NULL WHERE id = ? AND allotted_staff_id = ?");
    $upd_status->bind_param('ii', $registration_id, $staff_id);
    $upd_status->execute();
    $upd_status->close();

    reschedule_queue_ensure_table($conn);
    $upd_prev = $conn->prepare("UPDATE reschedule_queue SET status = 'resolved', resolved_at = NOW() WHERE registration_id = ? AND status = 'pending'");
    if ($upd_prev) {
        $upd_prev->bind_param('i', $registration_id);
        $upd_prev->execute();
        $upd_prev->close();
    }

    $orig_date = $d !== '0000-00-00' ? $d : null;
    $orig_time = $t !== '' ? $t : null;
    $reason = 'session_stopped';
    $ins = $conn->prepare("
        INSERT INTO reschedule_queue (registration_id, original_appointment_date, original_appointment_time, reason, status, flagged_by_staff_id)
        VALUES (?, ?, ?, ?, 'pending', ?)
    ");
    if (!$ins) {
        throw new Exception('Could not save reschedule queue item.');
    }
    $ins->bind_param('isssi', $registration_id, $orig_date, $orig_time, $reason, $staff_id);
    $ins->execute();
    $ins->close();

    // Unblock any pending/approved extension window attached to this session.
    // This is best-effort only; it must never roll back stopping a session.
    $ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
    if ($ext_tbl && $ext_tbl->num_rows > 0) {
        $has_active_block = false;
        $has_extension_status = false;
        $ext_col = $conn->query("SHOW COLUMNS FROM session_extensions LIKE 'active_block'");
        if ($ext_col && $ext_col->num_rows > 0) {
            $has_active_block = true;
        }
        $ext_col2 = $conn->query("SHOW COLUMNS FROM session_extensions LIKE 'extension_status'");
        if ($ext_col2 && $ext_col2->num_rows > 0) {
            $has_extension_status = true;
        }
        if ($has_active_block) {
            $ext_sql = "UPDATE session_extensions SET active_block = 0 WHERE registration_id = ?";
            if ($has_extension_status) {
                $ext_sql .= " AND COALESCE(extension_status,'pending') IN ('pending','approved')";
            }
            $ext_upd = $conn->prepare($ext_sql);
            if ($ext_upd) {
                $ext_upd->bind_param('i', $registration_id);
                $ext_upd->execute();
                $ext_upd->close();
            } else {
                error_log('stop_specialist_session: failed to prepare extension unblock query');
            }
        }
    }

    $conn->commit();
    $conn->close();
    echo json_encode(['ok' => true, 'message' => 'Session stopped. Sent to Front Desk Reschedule queue.']);
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    error_log('stop_specialist_session: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    echo json_encode(['ok' => false, 'message' => 'Could not stop session: ' . $e->getMessage()]);
}


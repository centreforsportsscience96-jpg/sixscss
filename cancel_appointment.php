<?php
/**
 * Cancel appointment with rule (X − 1 − 20): previous block on specialist must end ≤ start − 20 minutes.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Invalid method']);
    exit;
}

$appointment_id = (int)($_POST['id'] ?? $_POST['appointment_id'] ?? 0);
if ($appointment_id <= 0) {
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Missing appointment id']);
    exit;
}

$role = $_SESSION['role'] ?? '';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$can_edit = in_array($role, ['Super Admin', 'Admin', 'Frontdesk', 'IT Support'], true);
if (!$can_edit && (rbac_user_is_specialist_equivalent($role) || $role === 'Department Head')) {
    $conn0 = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
    if (!$conn0->connect_error) {
        $hod = $conn0->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
        $stmt = $conn0->prepare('SELECT u.is_hod FROM users u WHERE u.id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $u = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($u && $hod && !empty($u['is_hod'])) {
                $can_edit = true;
            }
        }
        $conn0->close();
    }
}
if (!$can_edit) {
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Only Admins and HODs can cancel appointments']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Database error']);
    exit;
}

$cur = $conn->prepare("SELECT id, staff_id, start_time, status FROM appointments WHERE id = ? LIMIT 1");
$cur->bind_param('i', $appointment_id);
$cur->execute();
$row = $cur->get_result()->fetch_assoc();
$cur->close();
if (!$row) {
    $conn->close();
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Appointment not found']);
    exit;
}

if (strtolower((string)$row['status']) === 'cancelled') {
    $conn->close();
    echo json_encode(['ok' => true, 'status' => 'Approved', 'message' => 'Already cancelled']);
    exit;
}

if (strtolower((string)$row['status']) !== 'scheduled') {
    $conn->close();
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Only scheduled appointments can be cancelled through this action.']);
    exit;
}

$staff_id = (int)($row['staff_id'] ?? 0);
$start_sql = $row['start_time'];

// Time window: cancel on or before (session start − CANCELLATION_CUTOFF_MINS_BEFORE_START), e.g. 9:00 → 8:09 (works with X−1−20 policy).
$start_ts = strtotime($start_sql);
$now_ts = time();
if ($start_ts) {
    $deadline_ts = $start_ts - (CANCELLATION_CUTOFF_MINS_BEFORE_START * 60);
    if ($now_ts > $deadline_ts) {
        $conn->close();
        echo json_encode([
            'ok' => false,
            'status' => 'Rejected',
            'message' => 'Cancellation deadline has passed. You must cancel on or before ' . date('g:i A', $deadline_ts) . ' for a session starting at ' . date('g:i A', $start_ts) . ' (X−1−20 time cutoff: ' . CANCELLATION_CUTOFF_MINS_BEFORE_START . ' minutes before start).',
            'rule' => 'CANCELLATION_TIME_WINDOW',
        ]);
        exit;
    }
}

$cancel_check = scheduling_validate_cancellation($conn, $appointment_id, $staff_id, $start_sql);
if (!$cancel_check['approved']) {
    $conn->close();
    echo json_encode([
        'ok' => false,
        'status' => 'Rejected',
        'message' => $cancel_check['reason'],
        'rule' => $cancel_check['rule'],
    ]);
    exit;
}

$upd = $conn->prepare("UPDATE appointments SET status = 'Cancelled', updated_at = NOW() WHERE id = ?");
$upd->bind_param('i', $appointment_id);
$done = $upd->execute();
$upd->close();

if ($done) {
    // Refund session credit to patient_packages
    $tbl_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if ($tbl_pp && $tbl_pp->num_rows > 0) {
        // Resolve staff's department type
        $st_dept = $conn->prepare("SELECT department FROM staff WHERE staff_id = ? LIMIT 1");
        $st_dept->bind_param("i", $staff_id);
        $st_dept->execute();
        $sd_res = $st_dept->get_result()->fetch_assoc();
        $st_dept->close();

        $sd_label = strtolower(trim((string)($sd_res['department'] ?? '')));
        $cType = null;
        if (strpos($sd_label, 'physio') !== false) $cType = 'physio';
        elseif (strpos($sd_label, 'strength') !== false || strpos($sd_label, 'conditioning') !== false || strpos($sd_label, 's and c') !== false) $cType = 'snc';
        elseif (strpos($sd_label, 'psych') !== false) $cType = 'psych';

        if ($cType !== null) {
            $reg_id = 0;
            $r_check = $conn->prepare("SELECT registration_id FROM appointments WHERE id = ? LIMIT 1");
            $r_check->bind_param("i", $appointment_id);
            $r_check->execute();
            $rc_res = $r_check->get_result()->fetch_assoc();
            $r_check->close();
            $reg_id = (int)($rc_res['registration_id'] ?? 0);

            if ($reg_id > 0) {
                $today_date = date('Y-m-d');
                $updPP = $conn->prepare("UPDATE patient_packages SET {$cType}_used = GREATEST(0, (int){$cType}_used - 1), status = 'Active' WHERE registration_id = ? AND status IN ('Active','Completed') AND validity_end_date >= ? ORDER BY id DESC LIMIT 1");
                if ($updPP) {
                    $updPP->bind_param("is", $reg_id, $today_date);
                    $updPP->execute();
                    $updPP->close();
                }

                // 1. Sync with registrations
                $up_reg = $conn->prepare("UPDATE registrations SET appointment_status = 'Cancelled', appointment_date = NULL, appointment_time = NULL WHERE id = ?");
                if ($up_reg) {
                    $up_reg->bind_param("i", $reg_id);
                    $up_reg->execute();
                    $up_reg->close();
                }

                // 2. Sync with session_allocations
                $tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
                if ($tbl_sa && $tbl_sa->num_rows > 0) {
                    $up_sa = $conn->prepare("UPDATE session_allocations SET status = 'cancelled', updated_at = NOW() WHERE registration_id = ? AND staff_id = ? AND status != 'cancelled' ORDER BY created_at DESC LIMIT 1");
                    if ($up_sa) {
                        $up_sa->bind_param("ii", $reg_id, $staff_id);
                        $up_sa->execute();
                        $up_sa->close();
                    }
                }
            }
        }
    }
}

$conn->close();

echo json_encode($done
    ? ['ok' => true, 'status' => 'Approved', 'message' => 'Appointment cancelled', 'rule' => '']
    : ['ok' => false, 'status' => 'Rejected', 'message' => 'Update failed']);

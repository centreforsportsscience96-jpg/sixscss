<?php
/**
 * Cancel appointment with rule (X − 1 − 20): previous block on specialist must end ≤ start − 20 minutes.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
require_once __DIR__ . '/includes/appointment_cancellation_sync.php';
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

$cur = $conn->prepare("SELECT id, registration_id, staff_id, department_id, start_time, end_time, status FROM appointments WHERE id = ? LIMIT 1");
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
    // Repair related rows if a prior cancel only updated appointments (legacy behaviour).
    appointment_cancellation_sync_related_records($conn, $row);
    $conn->close();
    echo json_encode(['ok' => true, 'status' => 'Approved', 'message' => 'Already cancelled (related records synced)']);
    exit;
}

if (strtolower((string)$row['status']) !== 'scheduled') {
    $conn->close();
    echo json_encode(['ok' => false, 'status' => 'Rejected', 'message' => 'Only scheduled appointments can be cancelled through this action.']);
    exit;
}

$staff_id = (int)($row['staff_id'] ?? 0);
$start_sql = $row['start_time'];

$it_ops_cancel = in_array($role, ['IT Support', 'Super Admin'], true);

// Time window: cancel on or before (session start − CANCELLATION_CUTOFF_MINS_BEFORE_START), e.g. 9:00 → 8:09 (works with X−1−20 policy).
$start_ts = strtotime($start_sql);
$now_ts = time();
if ($start_ts && !$it_ops_cancel) {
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

$cancel_check = ['approved' => true, 'reason' => '', 'rule' => ''];
if (!$it_ops_cancel) {
    $cancel_check = scheduling_validate_cancellation($conn, $appointment_id, $staff_id, $start_sql);
}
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

$conn->begin_transaction();
try {
    $upd = $conn->prepare("UPDATE appointments SET status = 'Cancelled', updated_at = NOW() WHERE id = ?");
    $upd->bind_param('i', $appointment_id);
    $done = $upd->execute();
    $upd->close();

    if ($done) {
        appointment_cancellation_sync_related_records($conn, $row);
    }

    if ($done) {
        $conn->commit();
    } else {
        $conn->rollback();
    }
} catch (Throwable $e) {
    $conn->rollback();
    $done = false;
}

$conn->close();

echo json_encode($done
    ? ['ok' => true, 'status' => 'Approved', 'message' => 'Appointment cancelled', 'rule' => '']
    : ['ok' => false, 'status' => 'Rejected', 'message' => 'Update failed']);

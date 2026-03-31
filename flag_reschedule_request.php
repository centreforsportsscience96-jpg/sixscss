<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/reschedule_queue_helpers.php';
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
$reason = trim((string)($_POST['reason'] ?? ''));
if ($registration_id <= 0 || !in_array($reason, ['late_arrival', 'session_stopped'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid registration or reason.']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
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
    SELECT id, allotted_staff_id, appointment_date, appointment_time, appointment_status, category
    FROM registrations
    WHERE id = ? AND allotted_staff_id = ?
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
    echo json_encode(['ok' => false, 'message' => 'Only allotted sessions can be flagged for reschedule.']);
    exit;
}

$orig_date = null;
$orig_time = null;
$d = trim((string)($row['appointment_date'] ?? ''));
$t = trim((string)($row['appointment_time'] ?? ''));
if ($d !== '' && $d !== '0000-00-00') {
    $orig_date = $d;
}
if ($t !== '') {
    if (preg_match('/^(\d{1,2}):(\d{2})/', $t, $m)) {
        $orig_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
    }
}

reschedule_queue_ensure_table($conn);
$conn->begin_transaction();
try {
    if ($reason === 'late_arrival') {
        // Late appointments move to reschedule and free the original slot.
        $upd_reg = $conn->prepare("UPDATE registrations SET appointment_status = 'Late', appointment_date = NULL, appointment_time = NULL, allotted_staff_id = NULL WHERE id = ? AND allotted_staff_id = ?");
        if ($upd_reg) {
            $upd_reg->bind_param('ii', $registration_id, $staff_id);
            $upd_reg->execute();
            $upd_reg->close();
        }
    } elseif ($reason === 'session_stopped') {
        $upd_reg = $conn->prepare("UPDATE registrations SET appointment_status = 'Stopped', appointment_date = NULL, appointment_time = NULL, allotted_staff_id = NULL WHERE id = ? AND allotted_staff_id = ?");
        if ($upd_reg) {
            $upd_reg->bind_param('ii', $registration_id, $staff_id);
            $upd_reg->execute();
            $upd_reg->close();
        }
    }

    $upd = $conn->prepare("UPDATE reschedule_queue SET status = 'resolved', resolved_at = NOW() WHERE registration_id = ? AND status = 'pending'");
    if ($upd) {
        $upd->bind_param('i', $registration_id);
        $upd->execute();
        $upd->close();
    }

    $ins = $conn->prepare("
        INSERT INTO reschedule_queue (registration_id, original_appointment_date, original_appointment_time, reason, status, flagged_by_staff_id)
        VALUES (?, ?, ?, ?, 'pending', ?)
    ");
    if (!$ins) {
        throw new Exception('Could not save request.');
    }

    $ins->bind_param('isssi', $registration_id, $orig_date, $orig_time, $reason, $staff_id);
    $ok = $ins->execute();
    $ins->close();
    if (!$ok) {
        throw new Exception('Could not save request.');
    }
    $conn->commit();
    $conn->close();
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Could not save request.']);
    exit;
}

echo json_encode(['ok' => true, 'message' => 'Added to Front Desk reschedule queue.']);

<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/reschedule_queue_helpers.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

$role = (string)($_SESSION['role'] ?? '');
if (!isset($_SESSION['is_logged_in']) || !in_array($role, ['IT Support', 'Super Admin'], true)) {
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

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

reschedule_queue_ensure_table($conn);

$conn->begin_transaction();
try {
    $q = $conn->prepare("
        SELECT rq.id, rq.original_appointment_date, rq.original_appointment_time, rq.flagged_by_staff_id,
               r.appointment_status
        FROM reschedule_queue rq
        INNER JOIN registrations r ON r.id = rq.registration_id
        WHERE rq.registration_id = ?
          AND rq.status = 'pending'
          AND rq.reason = 'session_stopped'
        ORDER BY rq.created_at DESC
        LIMIT 1
        FOR UPDATE
    ");
    if (!$q) {
        throw new Exception('Could not read queue item.');
    }
    $q->bind_param('i', $registration_id);
    $q->execute();
    $row = $q->get_result()->fetch_assoc();
    $q->close();

    if (!$row) {
        throw new Exception('No pending stopped-session queue item found.');
    }

    $rq_id = (int)($row['id'] ?? 0);
    $orig_date = trim((string)($row['original_appointment_date'] ?? ''));
    $orig_time = trim((string)($row['original_appointment_time'] ?? ''));
    $staff_id = (int)($row['flagged_by_staff_id'] ?? 0);
    $current_status = trim((string)($row['appointment_status'] ?? ''));

    if (strcasecmp($current_status, 'Stopped') !== 0) {
        throw new Exception('Session is no longer in stopped state.');
    }
    if ($staff_id <= 0 || $orig_date === '' || $orig_date === '0000-00-00' || $orig_time === '' || $orig_time === '00:00:00') {
        throw new Exception('Missing original slot details; cannot restore automatically.');
    }

    $conflict = $conn->prepare("
        SELECT id
        FROM registrations
        WHERE id <> ?
          AND allotted_staff_id = ?
          AND appointment_date = ?
          AND (appointment_time = ? OR TIME(appointment_time) = TIME(?))
          AND COALESCE(appointment_status, '') = 'Allotted'
        LIMIT 1
    ");
    if (!$conflict) {
        throw new Exception('Could not validate slot conflict.');
    }
    $conflict->bind_param('iisss', $registration_id, $staff_id, $orig_date, $orig_time, $orig_time);
    $conflict->execute();
    $conflict_row = $conflict->get_result()->fetch_assoc();
    $conflict->close();
    if ($conflict_row) {
        throw new Exception('Original slot is now occupied. Please reschedule manually.');
    }

    $upd = $conn->prepare("
        UPDATE registrations
        SET appointment_status = 'Allotted',
            appointment_date = ?,
            appointment_time = ?,
            allotted_staff_id = ?
        WHERE id = ?
          AND COALESCE(appointment_status, '') = 'Stopped'
    ");
    if (!$upd) {
        throw new Exception('Could not restore session.');
    }
    $upd->bind_param('ssii', $orig_date, $orig_time, $staff_id, $registration_id);
    $upd->execute();
    $affected = (int)$upd->affected_rows;
    $upd->close();
    if ($affected <= 0) {
        throw new Exception('Session was not restored.');
    }

    $resolve = $conn->prepare("UPDATE reschedule_queue SET status = 'resolved', resolved_at = NOW() WHERE id = ? AND status = 'pending'");
    if (!$resolve) {
        throw new Exception('Could not clear queue item.');
    }
    $resolve->bind_param('i', $rq_id);
    $resolve->execute();
    $resolve->close();

    $conn->commit();
    $conn->close();

    echo json_encode([
        'ok' => true,
        'message' => 'Stopped session revoked and original slot restored.',
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    error_log('revoke_stopped_session: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}


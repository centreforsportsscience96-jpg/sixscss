<?php
/**
 * In-app workspace notifications for Specialist / HOD dashboard (department queue, allotments, appointment requests).
 */

declare(strict_types=1);

function workspace_notifications_ensure_tables(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS workspace_notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        type VARCHAR(40) NOT NULL,
        registration_id INT NULL,
        appointment_request_id INT NULL,
        recipient_user_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        body TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_recipient_created (recipient_user_id, created_at),
        KEY idx_type_reg (type, registration_id),
        KEY idx_type_req (type, appointment_request_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS workspace_notification_reads (
        notification_id INT NOT NULL,
        user_id INT NOT NULL,
        read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (notification_id, user_id),
        KEY idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $chkM = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'workspace_notifications' AND COLUMN_NAME = 'meeting_id'");
    if (!$chkM || $chkM->num_rows === 0) {
        $conn->query('ALTER TABLE workspace_notifications ADD COLUMN meeting_id INT NULL DEFAULT NULL AFTER appointment_request_id');
    }
}

function workspace_notifications_has_hod_column(mysqli $conn): bool
{
    $c = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");

    return $c && $c->num_rows > 0;
}

/** @return int[] */
function workspace_notifications_hod_user_ids(mysqli $conn, int $department_id): array
{
    if ($department_id <= 0 || !workspace_notifications_has_hod_column($conn)) {
        return [];
    }
    $ids = [];
    $sql = "SELECT u.id FROM users u WHERE u.department_id = ? AND LOWER(TRIM(COALESCE(u.role,''))) IN ('specialist', 'department head') AND (u.is_hod = 1 OR u.is_hod = '1')";
    $st = $conn->prepare($sql);
    if (!$st) {
        return [];
    }
    $st->bind_param('i', $department_id);
    if ($st->execute()) {
        $uid = null;
        $st->bind_result($uid);
        while ($st->fetch()) {
            $ids[] = (int) $uid;
        }
    }
    $st->close();

    return array_values(array_unique(array_filter($ids)));
}

/** @return int[] All specialists + department heads in the department (for appointment-request alerts). */
function workspace_notifications_department_specialist_user_ids(mysqli $conn, int $department_id): array
{
    if ($department_id <= 0) {
        return [];
    }
    $ids = [];
    $st = $conn->prepare("SELECT u.id FROM users u WHERE u.department_id = ? AND LOWER(TRIM(COALESCE(u.role,''))) IN ('specialist', 'department head')");
    if (!$st) {
        return [];
    }
    $st->bind_param('i', $department_id);
    if ($st->execute()) {
        $uid = null;
        $st->bind_result($uid);
        while ($st->fetch()) {
            $ids[] = (int) $uid;
        }
    }
    $st->close();

    return array_values(array_unique(array_filter($ids)));
}

function workspace_notifications_registration_name(mysqli $conn, int $registration_id): string
{
    if ($registration_id <= 0) {
        return 'Patient';
    }
    $st = $conn->prepare('SELECT full_name FROM registrations WHERE id = ? LIMIT 1');
    if (!$st) {
        return 'Patient';
    }
    $st->bind_param('i', $registration_id);
    $name = 'Patient';
    if ($st->execute()) {
        $fn = null;
        $st->bind_result($fn);
        if ($st->fetch() && $fn !== null && trim((string) $fn) !== '') {
            $name = trim((string) $fn);
        }
    }
    $st->close();

    return $name;
}

function workspace_notifications_staff_user_id(mysqli $conn, int $staff_id): int
{
    if ($staff_id <= 0) {
        return 0;
    }
    $st = $conn->prepare('SELECT user_id FROM staff WHERE staff_id = ? LIMIT 1');
    if (!$st) {
        return 0;
    }
    $st->bind_param('i', $staff_id);
    $uid = 0;
    if ($st->execute()) {
        $u = null;
        $st->bind_result($u);
        if ($st->fetch() && $u !== null) {
            $uid = (int) $u;
        }
    }
    $st->close();

    return $uid > 0 ? $uid : 0;
}

function workspace_notifications_exists(mysqli $conn, string $type, int $recipient_user_id, ?int $registration_id, ?int $appointment_request_id): bool
{
    workspace_notifications_ensure_tables($conn);
    if ($appointment_request_id !== null && $appointment_request_id > 0) {
        $st = $conn->prepare('SELECT id FROM workspace_notifications WHERE type = ? AND recipient_user_id = ? AND appointment_request_id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('sii', $type, $recipient_user_id, $appointment_request_id);
            $st->execute();
            $found = null;
            $st->bind_result($found);
            $exists = $st->fetch();
            $st->close();
            if ($exists) {
                return true;
            }
        }
    }
    if ($registration_id !== null && $registration_id > 0) {
        $st = $conn->prepare('SELECT id FROM workspace_notifications WHERE type = ? AND recipient_user_id = ? AND registration_id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('sii', $type, $recipient_user_id, $registration_id);
            $st->execute();
            $found = null;
            $st->bind_result($found);
            $exists = $st->fetch();
            $st->close();
            if ($exists) {
                return true;
            }
        }
    }

    return false;
}

function workspace_notifications_insert(mysqli $conn, string $type, int $recipient_user_id, string $title, string $body, ?int $registration_id, ?int $appointment_request_id): void
{
    workspace_notifications_ensure_tables($conn);
    if (workspace_notifications_exists($conn, $type, $recipient_user_id, $registration_id, $appointment_request_id)) {
        return;
    }
    $reg = $registration_id !== null && $registration_id > 0 ? $registration_id : null;
    $req = $appointment_request_id !== null && $appointment_request_id > 0 ? $appointment_request_id : null;

    if ($req !== null && $req > 0) {
        $st = $conn->prepare('INSERT INTO workspace_notifications (type, registration_id, appointment_request_id, recipient_user_id, title, body) VALUES (?, NULL, ?, ?, ?, ?)');
        if (!$st) {
            return;
        }
        $st->bind_param('siiss', $type, $req, $recipient_user_id, $title, $body);
    } else {
        $st = $conn->prepare('INSERT INTO workspace_notifications (type, registration_id, appointment_request_id, recipient_user_id, title, body) VALUES (?, ?, NULL, ?, ?, ?)');
        if (!$st) {
            return;
        }
        if ($reg === null || $reg <= 0) {
            $st->close();

            return;
        }
        $st->bind_param('siiss', $type, $reg, $recipient_user_id, $title, $body);
    }
    $st->execute();
    $st->close();
}

/** Notify all HODs in the department when a patient is sent to the department queue. */
function workspace_notify_dept_allocation(mysqli $conn, int $registration_id, int $department_id): void
{
    if ($registration_id <= 0 || $department_id <= 0) {
        return;
    }
    $patient = workspace_notifications_registration_name($conn, $registration_id);
    $deptName = '';
    $d = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
    if ($d) {
        $d->bind_param('i', $department_id);
        if ($d->execute()) {
            $nm = null;
            $d->bind_result($nm);
            if ($d->fetch() && $nm !== null) {
                $deptName = (string) $nm;
            }
        }
        $d->close();
    }
    $title = 'Patient allocated to department';
    $body = $patient . ' was sent to your department queue' . ($deptName !== '' ? ' (' . $deptName . ').' : '.') . ' Open Clinical Workspace → People Allocated to the Department.';
    foreach (workspace_notifications_hod_user_ids($conn, $department_id) as $uid) {
        workspace_notifications_insert($conn, 'dept_allocation', $uid, $title, $body, $registration_id, null);
    }
}

/** Notify the specialist when a patient is allotted to them. */
function workspace_notify_allotted_to_specialist(mysqli $conn, int $registration_id, int $staff_id, ?string $appointment_date = null, ?string $appointment_time = null): void
{
    if ($registration_id <= 0 || $staff_id <= 0) {
        return;
    }
    $recipient = workspace_notifications_staff_user_id($conn, $staff_id);
    if ($recipient <= 0) {
        return;
    }
    $patient = workspace_notifications_registration_name($conn, $registration_id);

    $title = 'Patient allocated to you';
    $body = '';
    $date_fmt = null;
    $time_fmt = null;
    if (!empty($appointment_date) && !empty($appointment_time)) {
        $tsd = strtotime($appointment_date);
        if ($tsd) $date_fmt = date('d M Y', $tsd);
        $tst = strtotime('2000-01-01 ' . $appointment_time);
        if ($tst) $time_fmt = date('g:i A', $tst);
    }

    if ($date_fmt !== null && $time_fmt !== null) {
        $body = $patient . ' has booked an appointment with you on ' . $date_fmt . ' at ' . $time_fmt . '. Open Clinical Workspace → People Allocated to You.';
    } else {
        $body = $patient . ' is now allotted to you. Open Clinical Workspace → People Allocated to You.';
    }
    workspace_notifications_insert($conn, 'allotted_to_you', $recipient, $title, $body, $registration_id, null);
}

/** Notify all specialists (and HODs) in the department about a new pending appointment request. */
function workspace_notify_appointment_request(mysqli $conn, int $appointment_request_id, int $department_id, int $registration_id, string $requested_date, string $slot_start, string $slot_end): void
{
    if ($appointment_request_id <= 0 || $department_id <= 0) {
        return;
    }
    $patient = workspace_notifications_registration_name($conn, $registration_id);
    $ss = strlen($slot_start) > 5 ? substr($slot_start, 0, 5) : $slot_start;
    $se = strlen($slot_end) > 5 ? substr($slot_end, 0, 5) : $slot_end;
    $title = 'New appointment request';
    $body = $patient . ' requested ' . $requested_date . ' · ' . $ss . '–' . $se . '. Open Clinical Workspace → Appointment Requests.';
    foreach (workspace_notifications_department_specialist_user_ids($conn, $department_id) as $uid) {
        workspace_notifications_insert($conn, 'appointment_request', $uid, $title, $body, null, $appointment_request_id);
    }
}

function workspace_clear_dept_allocation_notifications(mysqli $conn, int $registration_id): void
{
    if ($registration_id <= 0) {
        return;
    }
    workspace_notifications_ensure_tables($conn);
    $ids = [];
    $res = $conn->query("SELECT id FROM workspace_notifications WHERE registration_id = " . (int) $registration_id . " AND type = 'dept_allocation'");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
    }
    foreach ($ids as $nid) {
        $dr = $conn->prepare('DELETE FROM workspace_notification_reads WHERE notification_id = ?');
        if ($dr) {
            $dr->bind_param('i', $nid);
            $dr->execute();
            $dr->close();
        }
    }
    $st = $conn->prepare("DELETE FROM workspace_notifications WHERE registration_id = ? AND type = 'dept_allocation'");
    if ($st) {
        $st->bind_param('i', $registration_id);
        $st->execute();
        $st->close();
    }
}

/**
 * Backfill workspace_notifications from current DB state (fixes missed hooks, old data, or failed inserts).
 */
function workspace_notifications_sync_pending(mysqli $conn, int $department_id): void
{
    if ($department_id <= 0) {
        return;
    }
    workspace_notifications_ensure_tables($conn);
    $did = (int) $department_id;
    $q = $conn->query(
        "SELECT id, registration_id, department_id, requested_date, slot_start_time, slot_end_time "
        . "FROM appointment_requests WHERE LOWER(TRIM(COALESCE(status,''))) = 'pending' AND department_id = {$did}"
    );
    if ($q) {
        while ($row = $q->fetch_assoc()) {
            workspace_notify_appointment_request(
                $conn,
                (int) $row['id'],
                (int) $row['department_id'],
                (int) $row['registration_id'],
                (string) $row['requested_date'],
                (string) $row['slot_start_time'],
                (string) $row['slot_end_time']
            );
        }
    }
    $q2 = $conn->query(
        "SELECT id, allotted_department_id FROM registrations "
        . "WHERE allotted_department_id = {$did} AND (allotted_staff_id IS NULL OR allotted_staff_id = 0) "
        . "AND LOWER(TRIM(COALESCE(category,''))) != 'intern'"
    );
    if ($q2) {
        while ($row = $q2->fetch_assoc()) {
            workspace_notify_dept_allocation($conn, (int) $row['id'], (int) $row['allotted_department_id']);
        }
    }
}

/** @return int[] user ids with Super Admin, Frontdesk, or Centre Head role */
function workspace_notifications_mgmt_user_ids(mysqli $conn): array
{
    $ids = [];
    $q = $conn->query("SELECT id FROM users WHERE LOWER(TRIM(COALESCE(role,''))) IN ('super admin','frontdesk','centre head')");
    if ($q) {
        while ($row = $q->fetch_assoc()) {
            $ids[] = (int) ($row['id'] ?? 0);
        }
    }

    return array_values(array_unique(array_filter($ids)));
}

function workspace_notifications_insert_meeting(mysqli $conn, int $meeting_id, int $recipient_user_id, string $title, string $body): void
{
    if ($meeting_id <= 0 || $recipient_user_id <= 0) {
        return;
    }
    workspace_notifications_ensure_tables($conn);
    $st = $conn->prepare('SELECT id FROM workspace_notifications WHERE type = ? AND recipient_user_id = ? AND meeting_id = ? LIMIT 1');
    if (!$st) {
        return;
    }
    $type = 'centre_head_meeting';
    $st->bind_param('sii', $type, $recipient_user_id, $meeting_id);
    $st->execute();
    $dup = $st->get_result();
    if ($dup && $dup->num_rows > 0) {
        $st->close();

        return;
    }
    $st->close();
    $ins = $conn->prepare('INSERT INTO workspace_notifications (type, registration_id, appointment_request_id, meeting_id, recipient_user_id, title, body) VALUES (?, NULL, NULL, ?, ?, ?, ?)');
    if (!$ins) {
        return;
    }
    $ins->bind_param('siiss', $type, $meeting_id, $recipient_user_id, $title, $body);
    $ins->execute();
    $ins->close();
}

/**
 * Notify department users and/or single user, plus Super Admin / Frontdesk / Centre Head.
 *
 * @param 'department'|'user' $scope
 */
function workspace_notify_centre_head_meeting(
    mysqli $conn,
    int $meeting_id,
    string $title,
    string $body,
    string $scope,
    ?int $department_id,
    ?int $target_user_id
): void {
    if ($meeting_id <= 0) {
        return;
    }
    $recipients = [];
    $scope = strtolower(trim($scope)) === 'user' ? 'user' : 'department';
    if ($scope === 'user' && $target_user_id !== null && $target_user_id > 0) {
        $recipients[] = $target_user_id;
    } elseif ($scope === 'department' && $department_id !== null && $department_id > 0) {
        foreach (workspace_notifications_department_specialist_user_ids($conn, $department_id) as $uid) {
            $recipients[] = $uid;
        }
    }
    foreach (workspace_notifications_mgmt_user_ids($conn) as $uid) {
        $recipients[] = $uid;
    }
    $recipients = array_values(array_unique(array_filter($recipients)));
    $notifTitle = 'Centre Head meeting: ' . $title;
    foreach ($recipients as $uid) {
        workspace_notifications_insert_meeting($conn, $meeting_id, $uid, $notifTitle, $body);
    }
}

function workspace_clear_appointment_request_notifications(mysqli $conn, int $appointment_request_id): void
{
    if ($appointment_request_id <= 0) {
        return;
    }
    workspace_notifications_ensure_tables($conn);
    $ids = [];
    $res = $conn->query("SELECT id FROM workspace_notifications WHERE appointment_request_id = " . (int) $appointment_request_id . " AND type = 'appointment_request'");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
    }
    foreach ($ids as $nid) {
        $dr = $conn->prepare('DELETE FROM workspace_notification_reads WHERE notification_id = ?');
        if ($dr) {
            $dr->bind_param('i', $nid);
            $dr->execute();
            $dr->close();
        }
    }
    $st = $conn->prepare("DELETE FROM workspace_notifications WHERE appointment_request_id = ? AND type = 'appointment_request'");
    if ($st) {
        $st->bind_param('i', $appointment_request_id);
        $st->execute();
        $st->close();
    }
}

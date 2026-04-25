<?php
/**
 * Marks all applicable inbox notifications as read for the current user (system messages + workspace rows).
 * Call when the user opens the notification panel so the badge clears until new items arrive.
 */
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['is_logged_in']) || empty($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid user']);
    exit;
}

$servername = 'localhost';
$username = 'ilitmysport_admin';
$password = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    exit;
}

$role = trim($_SESSION['role'] ?? '');
$department_id = 0;

if ($user_id > 0) {
    $uc = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
    if ($uc && $uc->num_rows > 0) {
        $st = $conn->prepare('SELECT role, department_id FROM users WHERE id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $db_role = isset($row['role']) ? trim((string) $row['role']) : '';
                if ($db_role !== '' && $db_role !== 'Interns') {
                    $role = $db_role;
                }
                if (isset($row['department_id']) && $row['department_id'] !== null && $row['department_id'] !== '') {
                    $department_id = (int) $row['department_id'];
                }
            }
            $st->close();
        }
    }
}
if ($department_id === 0 && $user_id > 0 && $role !== 'Interns') {
    $dc = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
    if ($dc && $dc->num_rows > 0) {
        $st = $conn->prepare('SELECT department_id FROM users WHERE id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && ($row = $r->fetch_assoc()) && isset($row['department_id']) && $row['department_id'] !== null) {
                $department_id = (int) $row['department_id'];
            }
            $st->close();
        }
    }
}
if ($user_id > 0) {
    $ur = $conn->query('SELECT role, department_id FROM users WHERE id = ' . (int) $user_id . ' LIMIT 1');
    if ($ur && ($urow = $ur->fetch_assoc())) {
        $dr = isset($urow['role']) ? trim((string) $urow['role']) : '';
        if ($dr !== '' && $dr !== 'Interns') {
            $role = $dr;
        }
        if (isset($urow['department_id']) && $urow['department_id'] !== null && $urow['department_id'] !== '') {
            $department_id = (int) $urow['department_id'];
        }
    }
}

$conn->query("CREATE TABLE IF NOT EXISTS message_reads (
    message_id INT NOT NULL,
    user_id INT NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (message_id, user_id),
    KEY idx_user (user_id)
)");

// Normalize roles for filtering
$role_for_match = $role === 'Admin/Frontdesk' ? 'Admin' : $role;
$role_for_match_normalized = strtolower(trim($role_for_match));

$roles_to_restrict = ['Admin', 'Super Admin', 'Director'];
$is_restricted_role = in_array($role, $roles_to_restrict, true) || in_array($role_for_match, $roles_to_restrict, true);

$sql = 'SELECT m.id, m.recipient_type, m.recipient_id, mr.read_at '
    . 'FROM system_messages m '
    . 'LEFT JOIN message_reads mr ON mr.message_id = m.id AND mr.user_id = ' . (int) $user_id;

if ($is_restricted_role) {
    $sql .= " WHERE (m.sender_user_id = " . (int)$user_id . " 
              OR (m.recipient_type = 'user' AND m.recipient_id = '" . (int)$user_id . "')
              OR (m.recipient_type = 'role' AND LOWER(m.recipient_id) = '" . $conn->real_escape_string($role_for_match_normalized) . "')
              OR (m.recipient_type = 'role' AND LOWER(m.recipient_id) = 'all staff')
              OR (m.recipient_type = 'all' AND LOWER(m.recipient_id) = 'all staff')
              OR (m.recipient_type = 'department' AND m.recipient_id = '" . (int)$department_id . "' AND " . (int)$department_id . " > 0))";
}

$messages_result = $conn->query($sql);
$marked_system = 0;

if ($messages_result) {
    $ins = $conn->prepare('INSERT INTO message_reads (message_id, user_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE read_at = CURRENT_TIMESTAMP');
    while ($row = $messages_result->fetch_assoc()) {
        $read_at = isset($row['read_at']) && $row['read_at'] !== null ? trim((string) $row['read_at']) : null;
        if ($read_at) {
            continue;
        }
        $rid = trim($row['recipient_id'] ?? '');
        $rid_lower = strtolower($rid);
        $rtype = strtolower(trim($row['recipient_type'] ?? ''));
        $applies = false;
        if ($rtype === 'user' && (int) $rid === $user_id) {
            $applies = true;
        } elseif ($rtype === 'role' && $rid_lower === $role_for_match_normalized) {
            $applies = true;
        } elseif ($rtype === 'role' && $rid === 'Interns' && $role === 'Interns') {
            $applies = true;
        } elseif ($rtype === 'role' && $rid_lower === 'all staff' && $role !== 'Interns') {
            $applies = true;
        } elseif ($rtype === 'department' && (int) $rid === $department_id && $department_id > 0) {
            $applies = true;
        } elseif ($rtype === 'all' && $rid_lower === 'interns' && $role === 'Interns') {
            $applies = true;
        } elseif ($rtype === 'all' && $rid_lower === 'all staff' && $role !== 'Interns') {
            $applies = true;
        }
        if (!$applies) {
            continue;
        }
        $mid = (int) ($row['id'] ?? 0);
        if ($mid <= 0 || !$ins) {
            continue;
        }
        $ins->bind_param('ii', $mid, $user_id);
        $ins->execute();
        $marked_system++;
    }
    if ($ins) {
        $ins->close();
    }
}

$marked_workspace = 0;
$role_lc = strtolower(trim($role));
$is_workspace_role = in_array($role_lc, ['specialist', 'department head', 'centre head', 'super admin', 'frontdesk'], true);
if ($is_workspace_role && $user_id > 0) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notifications_ensure_tables($conn);
    if ($department_id > 0) {
        workspace_notifications_sync_pending($conn, $department_id);
    }
    $uid = (int) $user_id;
    $insw = $conn->prepare('INSERT INTO workspace_notification_reads (notification_id, user_id) SELECT w.id, ? FROM workspace_notifications w WHERE w.recipient_user_id = ? ON DUPLICATE KEY UPDATE read_at = CURRENT_TIMESTAMP');
    if ($insw) {
        $insw->bind_param('ii', $uid, $uid);
        $insw->execute();
        $marked_workspace = (int) $insw->affected_rows;
        $insw->close();
    }
}

$conn->close();

echo json_encode(['ok' => true, 'marked_system' => $marked_system, 'marked_workspace' => $marked_workspace]);

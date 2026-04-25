<?php
/**
 * Fetches messages for the logged-in user (by user_id, role, department) and marks which are read.
 * Used by: Intern notification bell + Staff Inbox.
 */
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['is_logged_in']) || empty($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = trim($_SESSION['role'] ?? '');
$department_id = 0;

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    exit;
}

// Resolve role and department_id from users table for staff (ensures inbox matches DB role, e.g. IT Support)
if ($user_id > 0) {
    $uc = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
    if ($uc && $uc->num_rows > 0) {
        $st = $conn->prepare("SELECT role, department_id FROM users WHERE id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $db_role = isset($row['role']) ? trim($row['role']) : '';
                if ($db_role !== '' && $db_role !== 'Interns') {
                    $role = $db_role;
                }
                if (isset($row['department_id']) && $row['department_id'] !== null && $row['department_id'] !== '') {
                    $department_id = (int)$row['department_id'];
                }
            }
            $st->close();
        }
    }
}
// Fallback: resolve department_id only if not already set
if ($department_id === 0 && $user_id > 0 && $role !== 'Interns') {
    $dc = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
    if ($dc && $dc->num_rows > 0) {
        $st = $conn->prepare("SELECT department_id FROM users WHERE id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && ($row = $r->fetch_assoc()) && isset($row['department_id']) && $row['department_id'] !== null) {
                $department_id = (int)$row['department_id'];
            }
            $st->close();
        }
    }
}
// If mysqli mysqlnd is missing, get_result() fails above — load role/department with a plain query.
if ($user_id > 0) {
    $ur = $conn->query("SELECT role, department_id FROM users WHERE id = " . (int)$user_id . " LIMIT 1");
    if ($ur && ($urow = $ur->fetch_assoc())) {
        $dr = isset($urow['role']) ? trim((string)$urow['role']) : '';
        if ($dr !== '' && $dr !== 'Interns') {
            $role = $dr;
        }
        if (isset($urow['department_id']) && $urow['department_id'] !== null && $urow['department_id'] !== '') {
            $department_id = (int)$urow['department_id'];
        }
    }
}

// Ensure tables exist
$conn->query("CREATE TABLE IF NOT EXISTS system_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_user_id INT NOT NULL,
    recipient_type ENUM('all', 'role', 'department', 'user') NOT NULL,
    recipient_id VARCHAR(80) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_recipient (recipient_type, recipient_id),
    KEY idx_created (created_at)
)");
$conn->query("CREATE TABLE IF NOT EXISTS message_reads (
    message_id INT NOT NULL,
    user_id INT NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (message_id, user_id),
    KEY idx_user (user_id)
)");

// Sent tab: return messages where current user is the sender
$type = isset($_GET['type']) ? trim($_GET['type']) : '';
if ($type === 'sent' && $user_id > 0 && $role !== 'Interns') {
    $sent_result = $conn->query("
        SELECT m.id, m.recipient_type, m.recipient_id, m.subject, m.body, m.created_at
        FROM system_messages m
        WHERE m.sender_user_id = " . (int)$user_id . "
        ORDER BY m.created_at DESC
    ");
    $sent_list = [];
    if ($sent_result) {
        while ($row = $sent_result->fetch_assoc()) {
            $rid = trim($row['recipient_id'] ?? '');
            $rtype = $row['recipient_type'] ?? '';
            $to_label = $rid;
            if ($rtype === 'department' && $rid !== '') {
                $d = $conn->query("SELECT name FROM departments WHERE id = " . (int)$rid . " LIMIT 1");
                $to_label = ($d && $d->num_rows > 0) ? $d->fetch_assoc()['name'] : ('Department ' . $rid);
            } elseif ($rtype === 'role') {
                $to_label = $rid;
            } elseif ($rtype === 'all') {
                $to_label = $rid ?: 'Everyone';
            } elseif ($rtype === 'user') {
                $to_label = 'User ' . $rid;
            }
            $sent_list[] = [
                'id' => (int)$row['id'],
                'subject' => $row['subject'],
                'body' => $row['body'],
                'created_at' => $row['created_at'],
                'sender_name' => 'To: ' . $to_label,
                'read_at' => null,
            ];
        }
    }
    $conn->close();
    echo json_encode(['ok' => true, 'unread_count' => 0, 'messages' => $sent_list]);
    exit;
}

// Fetch all messages; we filter in PHP so we can handle recipient_type/recipient_id logic cleanly
// Normalize roles for filtering
$role_for_match = $role === 'Admin/Frontdesk' ? 'Admin' : $role;
$role_for_match_normalized = strtolower(trim($role_for_match));

$roles_to_restrict = ['Admin', 'Super Admin', 'Director'];
$is_restricted_role = in_array($role, $roles_to_restrict, true) || in_array($role_for_match, $roles_to_restrict, true);

$sql = "
    SELECT m.id, m.sender_user_id, m.recipient_type, m.recipient_id, m.subject, m.body, m.created_at,
           COALESCE(u.full_name, u.username, 'System') AS sender_name,
           mr.read_at
    FROM system_messages m
    LEFT JOIN users u ON u.id = m.sender_user_id
    LEFT JOIN message_reads mr ON mr.message_id = m.id AND mr.user_id = " . (int)$user_id . "
";

if ($is_restricted_role) {
    // For these roles, restrict at SQL level to only messages they sent OR messages addressed to them/their role/department
    $sql .= " WHERE (m.sender_user_id = " . (int)$user_id . " 
              OR (m.recipient_type = 'user' AND m.recipient_id = '" . (int)$user_id . "')
              OR (m.recipient_type = 'role' AND LOWER(m.recipient_id) = '" . $conn->real_escape_string($role_for_match_normalized) . "')
              OR (m.recipient_type = 'role' AND LOWER(m.recipient_id) = 'all staff')
              OR (m.recipient_type = 'all' AND LOWER(m.recipient_id) = 'all staff')
              OR (m.recipient_type = 'department' AND m.recipient_id = '" . (int)$department_id . "' AND " . (int)$department_id . " > 0))";
}

$sql .= " ORDER BY m.created_at DESC";
$messages_result = $conn->query($sql);
if (!$messages_result) {
    echo json_encode(['ok' => true, 'unread_count' => 0, 'messages' => []]);
    $conn->close();
    exit;
}

$list = [];
$unread_count = 0;
$role_for_match = $role === 'Admin/Frontdesk' ? 'Admin' : $role;
$role_for_match_normalized = strtolower(trim($role_for_match));
$rid_lower = '';

while ($row = $messages_result->fetch_assoc()) {
    $rid = trim($row['recipient_id'] ?? '');
    $rid_lower = strtolower($rid);
    $rtype = strtolower(trim($row['recipient_type'] ?? ''));
    $applies = false;

    // Only show messages that were explicitly sent to this user, their role, or their department
    if ($rtype === 'user' && (int)$rid === $user_id) {
        $applies = true;
    } elseif ($rtype === 'role' && $rid_lower === $role_for_match_normalized) {
        // Role match: show messages sent to this user's role (e.g. IT Support, Specialist, Admin)
        $applies = true;
    } elseif ($rtype === 'role' && $rid === 'Interns' && $role === 'Interns') {
        $applies = true;
    } elseif ($rtype === 'role' && $rid_lower === 'all staff' && $role !== 'Interns') {
        $applies = true;
    } elseif ($rtype === 'department' && (int)$rid === $department_id && $department_id > 0) {
        $applies = true;
    } elseif ($rtype === 'all' && $rid_lower === 'interns' && $role === 'Interns') {
        $applies = true;
    } elseif ($rtype === 'all' && $rid_lower === 'all staff' && $role !== 'Interns') {
        $applies = true;
    }
    if (!$applies) continue;

    $read_at = isset($row['read_at']) && $row['read_at'] !== null ? trim($row['read_at']) : null;
    if (!$read_at) $unread_count++;
    $list[] = [
        'id' => (int)$row['id'],
        'source' => 'system',
        'subject' => $row['subject'],
        'body' => $row['body'],
        'created_at' => $row['created_at'],
        'sender_name' => $row['sender_name'] ?? 'System',
        'read_at' => $read_at,
    ];
}

// Specialist / HOD / management: scheduling + Centre Head meeting notifications
// Athletes / Visitors: session extension and other workspace notifications
$role_lc = strtolower(trim($role));
$is_workspace_role = in_array($role_lc, ['specialist', 'department head', 'centre head', 'super admin', 'frontdesk'], true);
$is_athlete_role = in_array($role_lc, ['athlete', 'visitor'], true);
if (($is_workspace_role || $is_athlete_role) && $user_id > 0) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notifications_ensure_tables($conn);
    if ($is_workspace_role && $department_id > 0) {
        workspace_notifications_sync_pending($conn, $department_id);
    }
    $uid = (int) $user_id;
    $wsql = "
        SELECT w.id, w.title, w.body, w.created_at, mr.read_at AS read_at
        FROM workspace_notifications w
        LEFT JOIN workspace_notification_reads mr ON mr.notification_id = w.id AND mr.user_id = {$uid}
        WHERE w.recipient_user_id = {$uid}
        ORDER BY w.created_at DESC
        LIMIT 100
    ";
    $wres = $conn->query($wsql);
    if ($wres) {
        while ($wrow = $wres->fetch_assoc()) {
            $rat = $wrow['read_at'] ?? null;
            $read_ws = $rat !== null && $rat !== '' ? trim((string) $rat) : null;
            if (!$read_ws) {
                $unread_count++;
            }
            $list[] = [
                'id' => -(int) $wrow['id'],
                'source' => 'workspace',
                'subject' => $wrow['title'],
                'body' => $wrow['body'],
                'created_at' => $wrow['created_at'],
                'sender_name' => $is_athlete_role ? 'Your Specialist' : 'Scheduling',
                'read_at' => $read_ws,
            ];
        }
    }
}

usort($list, static function ($a, $b) {
    $ta = strtotime($a['created_at'] ?? '');
    $tb = strtotime($b['created_at'] ?? '');

    return $tb <=> $ta;
});

$conn->close();
echo json_encode(['ok' => true, 'unread_count' => $unread_count, 'messages' => $list]);

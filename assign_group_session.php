<?php
/**
 * Assign a group session to a specialist:
 * - updates registrations for each member (allotted_staff_id + appointment_date/time)
 * - inserts session_allocations rows (session_type='regular') so Central Scheduler / IT Scheduler shows them
 * - updates group_sessions assigned_staff_id
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = rbac_session_effective_role();
if (!in_array($role, ['Admin', 'Frontdesk', 'Super Admin'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid user']);
    exit;
}

$group_session_id = (int)($_POST['group_session_id'] ?? 0);
$staff_id = (int)($_POST['staff_id'] ?? 0);
$overwrite_existing = (string)($_POST['overwrite_existing'] ?? '') === '1';
if ($group_session_id <= 0 || $staff_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Missing group_session_id or staff_id']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

// Ensure group tables exist
$conn->query("CREATE TABLE IF NOT EXISTS group_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_name VARCHAR(160) NOT NULL,
    scheduled_date DATE NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    assigned_staff_id INT NULL DEFAULT NULL,
    assigned_at TIMESTAMP NULL DEFAULT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'created'
)");
$conn->query("CREATE TABLE IF NOT EXISTS group_session_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_session_id INT NOT NULL,
    registration_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_group_session (group_session_id),
    INDEX idx_registration (registration_id)
)");

// Ensure session_allocations table exists + group metadata columns (optional).
$conn->query("CREATE TABLE IF NOT EXISTS session_allocations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    staff_id INT NOT NULL,
    session_type VARCHAR(20) NOT NULL DEFAULT 'counselling',
    scheduled_date DATE NOT NULL,
    scheduled_time TIME NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'scheduled',
    group_session_id INT NULL DEFAULT NULL,
    group_name VARCHAR(160) NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_registration (registration_id),
    INDEX idx_staff (staff_id),
    INDEX idx_scheduled (scheduled_date, scheduled_time)
)");

// If session_allocations exists but is missing group columns, add them.
$missingCols = ['group_session_id', 'group_name'];
$colsRes = $conn->query("SHOW COLUMNS FROM session_allocations");
$existingCols = [];
if ($colsRes) {
    while ($c = $colsRes->fetch_assoc()) {
        $existingCols[] = $c['Field'];
    }
}
if (!in_array('group_session_id', $existingCols, true)) {
    $conn->query("ALTER TABLE session_allocations ADD COLUMN group_session_id INT NULL DEFAULT NULL");
}
if (!in_array('group_name', $existingCols, true)) {
    $conn->query("ALTER TABLE session_allocations ADD COLUMN group_name VARCHAR(160) NULL DEFAULT NULL");
}

$gsStmt = $conn->prepare("SELECT id, group_name, scheduled_date, created_by FROM group_sessions WHERE id = ? LIMIT 1");
$gsStmt->bind_param('i', $group_session_id);
$gsStmt->execute();
$gs = $gsStmt->get_result()->fetch_assoc();
$gsStmt->close();
if (!$gs) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Group session not found']);
    exit;
}

$group_name = (string)($gs['group_name'] ?? '');
$scheduled_date = (string)($gs['scheduled_date'] ?? '');
// Security: only the creator frontdesk/admin can assign this group.
$gs_created_by = (int)($gs['created_by'] ?? 0);
if ($gs_created_by !== $user_id) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'You can only assign groups you created']);
    exit;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $scheduled_date)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid group scheduled_date']);
    exit;
}

// Requirement only includes date; we use a fixed time slot for group session events.
$scheduled_time = '10:00:00';

$memStmt = $conn->prepare("SELECT registration_id FROM group_session_members WHERE group_session_id = ?");
$memStmt->bind_param('i', $group_session_id);
$memStmt->execute();
$memRes = $memStmt->get_result();
$members = [];
while ($row = $memRes->fetch_assoc()) {
    $members[] = (int)($row['registration_id'] ?? 0);
}
$memStmt->close();

$members = array_values(array_filter($members, fn($v) => $v > 0));
if (count($members) === 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'No athletes in this group']);
    exit;
}

// If any member already has an active upcoming slot, return options instead of silently overwriting.
// This makes "book again" possible while protecting existing schedules by default.
if (!$overwrite_existing) {
    $placeholders = implode(',', array_fill(0, count($members), '?'));
    $types = str_repeat('i', count($members));

    $now_ts = time();
    $conflicts = [];
    $sql = "
        SELECT id, full_name, appointment_date, appointment_time, COALESCE(appointment_status,'') AS appointment_status
        FROM registrations
        WHERE id IN ($placeholders)
          AND COALESCE(appointment_status,'') IN ('Allotted','Extended')
          AND appointment_date IS NOT NULL
          AND appointment_time IS NOT NULL
    ";
    $cst = $conn->prepare($sql);
    if ($cst) {
        $cst->bind_param($types, ...$members);
        $cst->execute();
        $cres = $cst->get_result();
        while ($r = $cres->fetch_assoc()) {
            $d = trim((string)($r['appointment_date'] ?? ''));
            $t = trim((string)($r['appointment_time'] ?? ''));
            $slot_ts = strtotime($d . ' ' . $t);
            // Consider conflict if it's not stale (4h buffer after start).
            $is_stale = ($slot_ts && $slot_ts < ($now_ts - 14400));
            if (!$is_stale) {
                $conflicts[] = [
                    'registration_id' => (int)($r['id'] ?? 0),
                    'full_name' => (string)($r['full_name'] ?? ''),
                    'appointment_date' => $d,
                    'appointment_time' => substr($t, 0, 5),
                    'appointment_status' => (string)($r['appointment_status'] ?? ''),
                ];
            }
        }
        $cst->close();
    }

    if (!empty($conflicts)) {
        $conn->close();
        echo json_encode([
            'ok' => false,
            'code' => 'MEMBER_ALREADY_SCHEDULED',
            'message' => 'Some athletes already have an active appointment slot. Choose an option to book again.',
            'conflicts' => $conflicts,
            'options' => [
                'overwrite_existing' => 'Overwrite existing slot and book this group session (not recommended unless intended).',
                'cancel' => 'Cancel and pick different athletes/date.',
            ],
        ]);
        exit;
    }
}

// Validate specialist
$specStmt = $conn->prepare("SELECT staff_id FROM staff WHERE staff_id = ? LIMIT 1");
$specStmt->bind_param('i', $staff_id);
$specStmt->execute();
$spec = $specStmt->get_result()->fetch_assoc();
$specStmt->close();
if (!$spec) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid specialist']);
    exit;
}

$conn->begin_transaction();
try {
    $upd = $conn->prepare("
        UPDATE registrations
        SET allotted_staff_id = ?,
            appointment_status = 'Allotted',
            appointment_date = ?,
            appointment_time = ?,
            allotted_department_id = NULL,
            referred_to_department_id = NULL
        WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) != 'intern'
    ");

    $ins = $conn->prepare("
        INSERT INTO session_allocations
            (registration_id, staff_id, session_type, scheduled_date, scheduled_time, status, group_session_id, group_name)
        VALUES
            (?, ?, 'regular', ?, ?, 'scheduled', ?, ?)
    ");

    foreach ($members as $rid) {
        $upd->bind_param('issi', $staff_id, $scheduled_date, $scheduled_time, $rid);
        $upd->execute();

        $ins->bind_param('iissis', $rid, $staff_id, $scheduled_date, $scheduled_time, $group_session_id, $group_name);
        $ins->execute();
    }
    $upd->close();
    $ins->close();

    $upGs = $conn->prepare("UPDATE group_sessions SET assigned_staff_id = ?, assigned_at = NOW(), status = 'assigned' WHERE id = ?");
    $upGs->bind_param('ii', $staff_id, $group_session_id);
    $upGs->execute();
    $upGs->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to assign group', 'error' => $e->getMessage()]);
    exit;
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Group session assigned successfully.']);


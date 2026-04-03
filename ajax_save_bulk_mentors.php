<?php
/**
 * Bulk save intern mentor week assignments (Internship Coordinator).
 * JSON body: { "assignments": [ { "intern_id": int, "week_1_mentor_id": int, ... }, ... ] }
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

function bulk_mentor_json($ok, $message = '', $extra = []) {
    echo json_encode(array_merge(['ok' => $ok, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['is_logged_in'])) {
    bulk_mentor_json(false, 'Unauthorized');
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $conn_check = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
    if (!$conn_check->connect_error) {
        $p = $conn_check->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) {
            $has_coordinator_permission = true;
        }
        $conn_check->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission && !rbac_is_super_user_admin_view()) {
    bulk_mentor_json(false, 'Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    bulk_mentor_json(false, 'Invalid method');
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data) || !isset($data['assignments']) || !is_array($data['assignments'])) {
    bulk_mentor_json(false, 'Invalid JSON: expected { "assignments": [ ... ] }');
}

$assignments = $data['assignments'];
if (count($assignments) === 0) {
    bulk_mentor_json(false, 'No rows selected.');
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    bulk_mentor_json(false, 'Database error');
}
$conn->set_charset('utf8mb4');

$conn->query("CREATE TABLE IF NOT EXISTS intern_mentor_assignments (
    registration_id INT NOT NULL PRIMARY KEY,
    week_1_mentor_id INT NULL,
    week_2_mentor_id INT NULL,
    week_3_mentor_id INT NULL,
    week_4_mentor_id INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_week1 (week_1_mentor_id),
    KEY idx_week2 (week_2_mentor_id),
    KEY idx_week3 (week_3_mentor_id),
    KEY idx_week4 (week_4_mentor_id)
)");

$allowed_mentors = [];
$sr = $conn->query("
    SELECT u.id
    FROM users u
    INNER JOIN user_permissions up ON up.user_id = u.id
    INNER JOIN permissions p ON p.id = up.permission_id AND p.name = 'mentor'
    WHERE u.role = 'Specialist'
");
if ($sr) {
    while ($row = $sr->fetch_assoc()) {
        $allowed_mentors[(int) $row['id']] = true;
    }
}

$stmt = $conn->prepare('INSERT INTO intern_mentor_assignments (registration_id, week_1_mentor_id, week_2_mentor_id, week_3_mentor_id, week_4_mentor_id) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE week_1_mentor_id = VALUES(week_1_mentor_id), week_2_mentor_id = VALUES(week_2_mentor_id), week_3_mentor_id = VALUES(week_3_mentor_id), week_4_mentor_id = VALUES(week_4_mentor_id), updated_at = NOW()');
if (!$stmt) {
    $conn->close();
    bulk_mentor_json(false, 'Database prepare failed');
}

$conn->begin_transaction();
$saved = 0;
try {
    foreach ($assignments as $item) {
        if (!is_array($item)) {
            continue;
        }
        $registration_id = (int) ($item['intern_id'] ?? $item['registration_id'] ?? 0);
        if ($registration_id <= 0) {
            continue;
        }

        $w1 = isset($item['week_1_mentor_id']) && $item['week_1_mentor_id'] !== '' ? (int) $item['week_1_mentor_id'] : 0;
        $w2 = isset($item['week_2_mentor_id']) && $item['week_2_mentor_id'] !== '' ? (int) $item['week_2_mentor_id'] : 0;
        $w3 = isset($item['week_3_mentor_id']) && $item['week_3_mentor_id'] !== '' ? (int) $item['week_3_mentor_id'] : 0;
        $w4 = isset($item['week_4_mentor_id']) && $item['week_4_mentor_id'] !== '' ? (int) $item['week_4_mentor_id'] : 0;

        foreach ([$w1, $w2, $w3, $w4] as $mid) {
            if ($mid > 0 && empty($allowed_mentors[$mid])) {
                $conn->rollback();
                $stmt->close();
                $conn->close();
                bulk_mentor_json(false, 'Invalid mentor id: ' . $mid);
            }
        }

        $stmt->bind_param('iiiii', $registration_id, $w1, $w2, $w3, $w4);
        if (!$stmt->execute()) {
            throw new RuntimeException($stmt->error ?: 'execute failed');
        }
        $saved++;
    }
    if ($saved === 0) {
        $conn->rollback();
        $stmt->close();
        $conn->close();
        bulk_mentor_json(false, 'No valid rows to save.');
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    $stmt->close();
    $conn->close();
    error_log('ajax_save_bulk_mentors: ' . $e->getMessage());
    bulk_mentor_json(false, 'Save failed. No changes were applied.');
}

$stmt->close();
$conn->close();
bulk_mentor_json(true, 'Saved ' . $saved . ' schedule(s).', ['saved' => $saved]);

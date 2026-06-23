<?php
require_once __DIR__ . '/includes/session_init.php';

// Authorization check: Only IT Support or Super Admin
if (!rbac_session_has_it_console_access()) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Unauthorised access.']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Database connection failed.']);
    exit;
}

// Get input data
$input = file_get_contents('php://input');
$data = json_decode($input, true);

$user_id = isset($data['user_id']) ? (int)$data['user_id'] : 0;
$mappings = isset($data['mappings']) ? $data['mappings'] : [];

if ($user_id <= 0) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Invalid User ID.']);
    exit;
}

$conn->begin_transaction();

try {
    // 1. Delete existing mappings for this user
    $del = $conn->prepare("DELETE FROM user_department_mapping WHERE user_id = ?");
    if (!$del) throw new Exception("Prepare failed (delete): " . $conn->error);
    $del->bind_param("i", $user_id);
    if (!$del->execute()) throw new Exception("Execute failed (delete): " . $del->error);
    $del->close();

    // 2. Insert new mappings
    if (!empty($mappings)) {
        $ins = $conn->prepare("INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod) VALUES (?, ?, ?, ?)");
        if (!$ins) throw new Exception("Prepare failed (insert): " . $conn->error);
        
        foreach ($mappings as $m) {
            $dept_id = (int)$m['dept_id'];
            $is_primary = (int)$m['is_primary'];
            $is_hod = (int)$m['is_hod'];
            
            if ($dept_id > 0) {
                $ins->bind_param("iiii", $user_id, $dept_id, $is_primary, $is_hod);
                if (!$ins->execute()) throw new Exception("Execute failed (insert): " . $ins->error);
            }
        }
        $ins->close();
    }

    // 3. (Optional) Sync users.department_id and is_hod with the mappings for backward compatibility
    $primary_id = 0;
    $is_any_hod = 0;
    foreach ($mappings as $m) {
        if (!empty($m['is_primary'])) {
            $primary_id = (int)$m['dept_id'];
        }
        if (!empty($m['is_hod'])) {
            $is_any_hod = 1;
        }
    }
    
    // Update users table for redundancy/fallback
    $upd_user = $conn->prepare("UPDATE users SET department_id = ?, is_hod = ? WHERE id = ?");
    if ($upd_user) {
        $upd_user->bind_param("iii", $primary_id, $is_any_hod, $user_id);
        $upd_user->execute();
        $upd_user->close();
    }

    $conn->commit();
    echo json_encode(['ok' => true]);

} catch (Exception $e) {
    $conn->rollback();
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}

$conn->close();

<?php
/**
 * Who can read intern feedback responses: Super Admin, IT Support,
 * users with internship_coordinator permission, Specialists with mentor permission.
 */
function intern_feedback_user_can_view_responses(mysqli $conn): bool
{
    if (empty($_SESSION['is_logged_in'])) {
        return false;
    }
    $role = $_SESSION['role'] ?? '';
    if ($role === 'Super Admin' || $role === 'IT Support') {
        return true;
    }
    if (function_exists('rbac_is_super_user_admin_view') && rbac_is_super_user_admin_view()) {
        return true;
    }
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) {
        return false;
    }
    $r = $conn->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . (int)$uid);
    $names = [];
    if ($r && $r->num_rows > 0) {
        while ($row = $r->fetch_assoc()) {
            $names[$row['name']] = true;
        }
    }
    if (!empty($names['internship_coordinator'])) {
        return true;
    }
    if (function_exists('rbac_user_is_specialist_equivalent') && rbac_user_is_specialist_equivalent($role) && !empty($names['mentor'])) {
        return true;
    }
    return false;
}

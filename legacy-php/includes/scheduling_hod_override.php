<?php
/**
 * Department HOD (users.is_hod on Specialist / Department Head) may bypass
 * same-day booking deadlines and front-desk lead-time rules when combined with POST override flags.
 */

if (!function_exists('scheduling_user_is_department_hod')) {
    /**
     * @param mysqli $conn Open DB connection
     */
    function scheduling_user_is_department_hod(mysqli $conn, int $user_id): bool
    {
        if ($user_id <= 0) {
            return false;
        }
        $cr = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
        if (!$cr || $cr->num_rows === 0) {
            return false;
        }
        $stmt = $conn->prepare("SELECT is_hod FROM users WHERE id = ? AND role IN ('Specialist', 'Department Head') LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return !empty($row['is_hod']);
    }
}

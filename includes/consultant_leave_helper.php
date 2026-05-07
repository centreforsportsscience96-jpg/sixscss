<?php
/**
 * Approved consultant leave ↔ staff_id blocking for scheduling.
 */
declare(strict_types=1);

function consultant_leave_ensure_schema(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS consultant_leave_applications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        role VARCHAR(50) NOT NULL,
        leave_type ENUM('EL','SL','UPL') NOT NULL,
        leave_sub_type ENUM('SL','CL') NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        reason TEXT NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_user (user_id),
        KEY idx_dates (start_date, end_date),
        KEY idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $chk = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consultant_leave_applications' AND COLUMN_NAME = 'reviewed_by'");
    if (!$chk || $chk->num_rows === 0) {
        $conn->query("ALTER TABLE consultant_leave_applications ADD COLUMN reviewed_by INT NULL DEFAULT NULL, ADD COLUMN reviewed_at DATETIME NULL DEFAULT NULL");
    }
    $sub = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consultant_leave_applications' AND COLUMN_NAME = 'leave_sub_type'");
    if (!$sub || $sub->num_rows === 0) {
        $conn->query("ALTER TABLE consultant_leave_applications ADD COLUMN leave_sub_type ENUM('SL','CL') NULL AFTER leave_type");
    }
}

/**
 * @return int[] staff_id values that must not receive new allocations on $ymd (approved leave).
 */
function consultant_leave_blocked_staff_ids_on_date(mysqli $conn, string $ymd): array
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
        return [];
    }
    consultant_leave_ensure_schema($conn);
    $ids = [];
    $sql = "SELECT DISTINCT s.staff_id
            FROM consultant_leave_applications c
            INNER JOIN staff s ON s.user_id = c.user_id
            WHERE c.status = 'approved'
              AND ? BETWEEN c.start_date AND c.end_date
              AND s.staff_id IS NOT NULL AND s.staff_id > 0";
    $st = $conn->prepare($sql);
    if (!$st) {
        return [];
    }
    $st->bind_param('s', $ymd);
    $st->execute();
    $res = $st->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $ids[(int) $row['staff_id']] = true;
    }
    $st->close();

    return array_map('intval', array_keys($ids));
}

function consultant_leave_is_staff_blocked_on_date(mysqli $conn, int $staff_id, string $ymd): bool
{
    if ($staff_id <= 0) {
        return false;
    }
    $blocked = consultant_leave_blocked_staff_ids_on_date($conn, $ymd);

    return in_array($staff_id, $blocked, true);
}

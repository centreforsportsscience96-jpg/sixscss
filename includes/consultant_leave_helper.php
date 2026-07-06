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
        leave_type ENUM('EL','SL','RH','UPL','CMPL') NOT NULL,
        leave_sub_type ENUM('SL','CL') NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        no_of_days DECIMAL(5,2) NULL,
        reason TEXT NULL,
        status ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_user (user_id),
        KEY idx_dates (start_date, end_date),
        KEY idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $daysCol = $conn->query("SHOW COLUMNS FROM consultant_leave_applications LIKE 'no_of_days'");
    if (!$daysCol || $daysCol->num_rows === 0) {
        $conn->query("ALTER TABLE consultant_leave_applications ADD COLUMN no_of_days DECIMAL(5,2) NULL AFTER end_date");
    } else {
        $daysRow = $daysCol->fetch_assoc();
        $typeDef = strtolower((string)($daysRow['Type'] ?? ''));
        if ($typeDef !== '' && strpos($typeDef, 'decimal') === false) {
            $conn->query("ALTER TABLE consultant_leave_applications MODIFY no_of_days DECIMAL(5,2) NULL");
        }
    }
    $chk = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consultant_leave_applications' AND COLUMN_NAME = 'reviewed_by'");
    if (!$chk || $chk->num_rows === 0) {
        $conn->query("ALTER TABLE consultant_leave_applications ADD COLUMN reviewed_by INT NULL DEFAULT NULL, ADD COLUMN reviewed_at DATETIME NULL DEFAULT NULL");
    }
    $sub = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consultant_leave_applications' AND COLUMN_NAME = 'leave_sub_type'");
    if (!$sub || $sub->num_rows === 0) {
        $conn->query("ALTER TABLE consultant_leave_applications ADD COLUMN leave_sub_type ENUM('SL','CL') NULL AFTER leave_type");
    }
}

/** IT Support leave queue is visible only to this account (Director still approves all leave). */
function consultant_leave_it_coordinator_username(): string
{
    return 'bennz@css.com';
}

function consultant_leave_identity_matches_coordinator(string $username, string $fullName, ?string $sessionLogin = null): bool
{
    $target = strtolower(trim(consultant_leave_it_coordinator_username()));
    if ($target === '') {
        return false;
    }
    $candidates = array_unique(array_filter([
        strtolower(trim($username)),
        strtolower(trim($fullName)),
        strtolower(trim((string)($sessionLogin ?? ''))),
    ], static function ($v) {
        return $v !== '';
    }));

    return in_array($target, $candidates, true);
}

function consultant_leave_user_is_it_coordinator(mysqli $conn, int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    $sessionLogin = (string)($_SESSION['login_username'] ?? $_SESSION['username'] ?? '');

    $st = $conn->prepare(
        'SELECT LOWER(TRIM(COALESCE(username, ""))) AS uname,
                LOWER(TRIM(COALESCE(full_name, ""))) AS fname
         FROM users WHERE id = ? LIMIT 1'
    );
    if (!$st) {
        return consultant_leave_identity_matches_coordinator('', '', $sessionLogin);
    }
    $st->bind_param('i', $userId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    if ($row) {
        return consultant_leave_identity_matches_coordinator(
            (string)($row['uname'] ?? ''),
            (string)($row['fname'] ?? ''),
            $sessionLogin
        );
    }

    return consultant_leave_identity_matches_coordinator('', '', $sessionLogin);
}

/** Normalize submitted requested-at values to SQL datetime. */
function consultant_leave_parse_requested_at(string $raw): ?string
{
    $raw = trim(str_replace('T', ' ', $raw));
    if ($raw === '') {
        return null;
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw)) {
        $raw .= ':00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $raw)) {
        $ts = strtotime($raw);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
    }

    if (preg_match('/^(\d{2})-(\d{2})-(\d{4}) (\d{2}):(\d{2})(?::(\d{2}))?$/', $raw, $m)) {
        $iso = sprintf(
            '%04d-%02d-%02d %02d:%02d:%02d',
            (int)$m[3],
            (int)$m[2],
            (int)$m[1],
            (int)$m[4],
            (int)$m[5],
            isset($m[6]) && $m[6] !== '' ? (int)$m[6] : 0
        );
        $ts = strtotime($iso);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
    }

    $ts = strtotime($raw);
    return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
}

/** Whether a leave application belongs to the IT Support inbox. */
function consultant_leave_application_is_it_support_scope(array $row): bool
{
    $userRole = strtolower(trim((string)($row['user_role'] ?? '')));
    $appRole = strtolower(trim((string)($row['app_role'] ?? '')));

    return $userRole === 'it support' || $appRole === 'it support';
}

/** Pending IT Support leave applications for the IT coordinator inbox. */
function consultant_leave_pending_it_support_count(mysqli $conn): int
{
    consultant_leave_ensure_schema($conn);
    $res = $conn->query(
        "SELECT COUNT(*) AS c
         FROM consultant_leave_applications c
         INNER JOIN users u ON u.id = c.user_id
         WHERE LOWER(TRIM(c.status)) = 'pending'
           AND (LOWER(TRIM(u.role)) = 'it support' OR LOWER(TRIM(c.role)) = 'it support')"
    );
    if (!$res || !($row = $res->fetch_assoc())) {
        return 0;
    }

    return (int)($row['c'] ?? 0);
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

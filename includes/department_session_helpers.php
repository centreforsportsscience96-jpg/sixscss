<?php
declare(strict_types=1);

function dept_session_normalize_name(string $value): string
{
    $value = strtolower(trim($value));
    $value = str_replace('&', ' and ', $value);
    $value = preg_replace('/\s+/', ' ', $value);
    return trim((string) $value);
}

function dept_session_kind_matches_name(string $kind, string $departmentName): bool
{
    $kind = strtolower(trim($kind));
    $name = dept_session_normalize_name($departmentName);
    if ($name === '') {
        return false;
    }
    if ($kind === 'physio') {
        return strpos($name, 'physio') !== false;
    }
    if ($kind === 'snc') {
        return strpos($name, 'strength') !== false
            || strpos($name, 'conditioning') !== false
            || strpos($name, 'snc') !== false
            || $name === 's and c';
    }
    if ($kind === 'psych') {
        return strpos($name, 'psych') !== false;
    }
    if ($kind === 'biomech') {
        return strpos($name, 'biomech') !== false;
    }
    if ($kind === 'nutrition') {
        return strpos($name, 'nutrition') !== false || strpos($name, 'nutri') !== false;
    }
    return false;
}

/**
 * Fetch associative rows without requiring mysqlnd (mysqli_stmt::get_result()).
 * Returns null when no row exists.
 */
function dept_session_stmt_fetch_assoc(mysqli_stmt $stmt): ?array
{
    if (method_exists($stmt, 'get_result')) {
        $res = @$stmt->get_result();
        if ($res instanceof mysqli_result) {
            return $res->fetch_assoc() ?: null;
        }
    }

    $meta = $stmt->result_metadata();
    if (!$meta) {
        return null;
    }
    $row = [];
    $bind = [];
    while ($field = $meta->fetch_field()) {
        $row[$field->name] = null;
        $bind[] = &$row[$field->name];
    }
    $meta->free();
    if (!empty($bind)) {
        @call_user_func_array([$stmt, 'bind_result'], $bind);
    }
    @$stmt->store_result();
    if (!$stmt->fetch()) {
        return null;
    }
    $out = [];
    foreach ($row as $k => $v) {
        $out[$k] = $v;
    }
    return $out;
}

/**
 * Fetch all rows as associative arrays without mysqlnd.
 */
function dept_session_stmt_fetch_all(mysqli_stmt $stmt): array
{
    if (method_exists($stmt, 'get_result')) {
        $res = @$stmt->get_result();
        if ($res instanceof mysqli_result) {
            return $res->fetch_all(MYSQLI_ASSOC) ?: [];
        }
    }

    $meta = $stmt->result_metadata();
    if (!$meta) {
        return [];
    }
    $row = [];
    $bind = [];
    while ($field = $meta->fetch_field()) {
        $row[$field->name] = null;
        $bind[] = &$row[$field->name];
    }
    $meta->free();
    if (!empty($bind)) {
        @call_user_func_array([$stmt, 'bind_result'], $bind);
    }
    @$stmt->store_result();
    $rows = [];
    while ($stmt->fetch()) {
        $out = [];
        foreach ($row as $k => $v) {
            $out[$k] = $v;
        }
        $rows[] = $out;
    }
    return $rows;
}

function dept_session_get_user_mapped_departments(mysqli $conn, int $userId): array
{
    if ($userId <= 0) {
        return [];
    }

    $departments = [];
    $mapTable = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($mapTable && $mapTable->num_rows > 0) {
        $st = $conn->prepare("
            SELECT udm.department_id, COALESCE(d.name, '') AS department_name, udm.is_primary
            FROM user_department_mapping udm
            LEFT JOIN departments d ON d.id = udm.department_id
            WHERE udm.user_id = ?
            ORDER BY udm.is_primary DESC, udm.department_id ASC
        ");
        if ($st) {
            $st->bind_param('i', $userId);
            $st->execute();
            foreach (dept_session_stmt_fetch_all($st) as $row) {
                $deptId = (int) ($row['department_id'] ?? 0);
                if ($deptId <= 0) {
                    continue;
                }
                $departments[$deptId] = [
                    'id' => $deptId,
                    'name' => trim((string) ($row['department_name'] ?? '')),
                    'is_primary' => !empty($row['is_primary']),
                ];
            }
            $st->close();
        }
    }

    if (!empty($departments)) {
        return array_values($departments);
    }

    $st = $conn->prepare("
        SELECT COALESCE(u.department_id, 0) AS department_id, COALESCE(d.name, '') AS department_name
        FROM users u
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE u.id = ?
        LIMIT 1
    ");
    if (!$st) {
        return [];
    }
    $st->bind_param('i', $userId);
    $st->execute();
    $row = dept_session_stmt_fetch_assoc($st);
    $st->close();
    $deptId = (int) ($row['department_id'] ?? 0);
    if ($deptId <= 0) {
        return [];
    }
    return [[
        'id' => $deptId,
        'name' => trim((string) ($row['department_name'] ?? '')),
        'is_primary' => true,
    ]];
}

function dept_session_get_staff_mapped_departments(mysqli $conn, int $staffId): array
{
    if ($staffId <= 0) {
        return [];
    }
    $st = $conn->prepare("SELECT user_id FROM staff WHERE staff_id = ? LIMIT 1");
    if (!$st) {
        return [];
    }
    $st->bind_param('i', $staffId);
    $st->execute();
    $row = dept_session_stmt_fetch_assoc($st);
    $st->close();
    $userId = (int) ($row['user_id'] ?? 0);
    if ($userId <= 0) {
        return [];
    }
    return dept_session_get_user_mapped_departments($conn, $userId);
}

function dept_session_staff_is_mapped_to_department(mysqli $conn, int $staffId, int $departmentId): bool
{
    if ($staffId <= 0 || $departmentId <= 0) {
        return false;
    }
    foreach (dept_session_get_staff_mapped_departments($conn, $staffId) as $department) {
        if ((int) ($department['id'] ?? 0) === $departmentId) {
            return true;
        }
    }
    return false;
}

function dept_session_department_kind(string $departmentName): string
{
    foreach (['physio', 'snc', 'biomech', 'psych', 'nutrition'] as $kind) {
        if (dept_session_kind_matches_name($kind, $departmentName)) {
            return $kind;
        }
    }
    return '';
}

function dept_session_staff_department_by_kind(mysqli $conn, int $staffId, string $kind): array
{
    $kind = strtolower(trim($kind));
    if ($staffId <= 0 || $kind === '') {
        return [0, ''];
    }

    foreach (dept_session_get_staff_mapped_departments($conn, $staffId) as $department) {
        $deptId = (int) ($department['id'] ?? 0);
        $deptName = trim((string) ($department['name'] ?? ''));
        if ($deptName === '' && $deptId > 0) {
            $deptName = dept_session_department_name_by_id($conn, $deptId);
        }
        if ($deptName !== '' && dept_session_kind_matches_name($kind, $deptName)) {
            return [$deptId, $deptName];
        }
    }

    $st = $conn->prepare('SELECT COALESCE(department, "") AS department FROM staff WHERE staff_id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $staffId);
        $st->execute();
        $row = dept_session_stmt_fetch_assoc($st);
        $st->close();
        $staffDeptName = trim((string) ($row['department'] ?? ''));
        if ($staffDeptName !== '' && dept_session_kind_matches_name($kind, $staffDeptName)) {
            [$deptId, $deptName] = dept_session_department_by_kind($conn, $kind);
            return [$deptId, $deptName !== '' ? $deptName : $staffDeptName];
        }
    }

    return [0, ''];
}

function dept_session_staff_report_department_for_session(mysqli $conn, int $staffId, string $sessionDepartmentName = '', int $sessionDepartmentId = 0, array $allowedKinds = []): array
{
    $allowed = [];
    foreach ($allowedKinds as $kind) {
        $kind = strtolower(trim((string) $kind));
        if ($kind !== '') {
            $allowed[$kind] = true;
        }
    }

    if ($sessionDepartmentName === '' && $sessionDepartmentId > 0) {
        $sessionDepartmentName = dept_session_department_name_by_id($conn, $sessionDepartmentId);
    }
    $sessionKind = dept_session_department_kind($sessionDepartmentName);
    if ($sessionKind !== '' && (empty($allowed) || isset($allowed[$sessionKind]))) {
        [$mappedDeptId, $mappedDeptName] = dept_session_staff_department_by_kind($conn, $staffId, $sessionKind);
        if ($mappedDeptId > 0 || $mappedDeptName !== '' || ($sessionDepartmentId > 0 && dept_session_staff_is_mapped_to_department($conn, $staffId, $sessionDepartmentId))) {
            return [
                $sessionDepartmentId > 0 ? $sessionDepartmentId : $mappedDeptId,
                $sessionDepartmentName !== '' ? $sessionDepartmentName : $mappedDeptName,
                $sessionKind,
            ];
        }
    }

    foreach (dept_session_get_staff_mapped_departments($conn, $staffId) as $department) {
        $deptId = (int) ($department['id'] ?? 0);
        $deptName = trim((string) ($department['name'] ?? ''));
        if ($deptName === '' && $deptId > 0) {
            $deptName = dept_session_department_name_by_id($conn, $deptId);
        }
        $kind = dept_session_department_kind($deptName);
        if ($kind !== '' && (empty($allowed) || isset($allowed[$kind]))) {
            return [$deptId, $deptName, $kind];
        }
    }

    foreach (['physio', 'snc', 'biomech', 'psych', 'nutrition'] as $kind) {
        if (!empty($allowed) && !isset($allowed[$kind])) {
            continue;
        }
        [$deptId, $deptName] = dept_session_staff_department_by_kind($conn, $staffId, $kind);
        if ($deptId > 0 || $deptName !== '') {
            return [$deptId, $deptName, $kind];
        }
    }

    return [0, '', ''];
}

function dept_session_user_is_hod_of_department(mysqli $conn, int $userId, int $departmentId): bool
{
    if ($userId <= 0 || $departmentId <= 0) {
        return false;
    }

    $st = $conn->prepare("SELECT is_hod, role, department_id FROM users WHERE id = ? LIMIT 1");
    if ($st) {
        $st->bind_param('i', $userId);
        $st->execute();
        $row = dept_session_stmt_fetch_assoc($st);
        $st->close();
        if ($row) {
            $isHod = !empty($row['is_hod']) && (string) $row['is_hod'] !== '0';
            $role = (string) ($row['role'] ?? '');
            $userDeptId = (int) ($row['department_id'] ?? 0);
            if (($isHod || $role === 'Department Head' || $role === 'Centre Head') && $userDeptId === $departmentId) {
                return true;
            }
        }
    }

    $mapTable = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($mapTable && $mapTable->num_rows > 0) {
        $st = $conn->prepare("SELECT 1 FROM user_department_mapping WHERE user_id = ? AND department_id = ? AND is_hod = 1 LIMIT 1");
        if ($st) {
            $st->bind_param('ii', $userId, $departmentId);
            $st->execute();
            $row = dept_session_stmt_fetch_assoc($st);
            $st->close();
            return (bool) $row;
        }
    }

    return false;
}

function dept_session_ensure_session_allocations_department_column(mysqli $conn): void
{
    $table = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if (!$table || $table->num_rows === 0) {
        return;
    }
    $col = $conn->query("SHOW COLUMNS FROM session_allocations LIKE 'department_id'");
    if (!$col || $col->num_rows === 0) {
        @$conn->query("ALTER TABLE session_allocations ADD COLUMN department_id INT NULL AFTER staff_id");
    }
}

function dept_session_ensure_report_department_column(mysqli $conn, string $tableName): void
{
    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $tableName);
    if ($safeTable === '') {
        return;
    }
    $table = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($safeTable) . "'");
    if (!$table || $table->num_rows === 0) {
        return;
    }
    $col = $conn->query("SHOW COLUMNS FROM `$safeTable` LIKE 'department_id'");
    if (!$col || $col->num_rows === 0) {
        @$conn->query("ALTER TABLE `$safeTable` ADD COLUMN department_id INT NULL AFTER appointment_id");
    }
}

function dept_session_department_name_by_id(mysqli $conn, int $departmentId): string
{
    if ($departmentId <= 0) {
        return '';
    }
    $st = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
    if (!$st) {
        return '';
    }
    $st->bind_param('i', $departmentId);
    $st->execute();
    $row = dept_session_stmt_fetch_assoc($st);
    $st->close();
    return trim((string)($row['name'] ?? ''));
}

/**
 * Session-based authorization: validate ownership against a specific appointment record.
 *
 * Returns [ok, department_id, department_name].
 */
function dept_session_authorize_appointment_kind(mysqli $conn, int $appointmentId, int $staffId, string $kind): array
{
    $appointmentId = (int)$appointmentId;
    $staffId = (int)$staffId;
    if ($appointmentId <= 0 || $staffId <= 0) {
        return [false, 0, ''];
    }

    $apTable = $conn->query("SHOW TABLES LIKE 'appointments'");
    if (!$apTable || $apTable->num_rows === 0) {
        return [false, 0, ''];
    }

    $st = $conn->prepare('SELECT staff_id, COALESCE(department_id, 0) AS department_id FROM appointments WHERE id = ? LIMIT 1');
    if (!$st) {
        return [false, 0, ''];
    }
    $st->bind_param('i', $appointmentId);
    $st->execute();
    $row = dept_session_stmt_fetch_assoc($st);
    $st->close();
    if (!$row) {
        return [false, 0, ''];
    }

    $rowStaff = (int)($row['staff_id'] ?? 0);
    if ($rowStaff !== $staffId) {
        return [false, 0, ''];
    }
    $deptId = (int)($row['department_id'] ?? 0);
    $deptName = $deptId > 0 ? dept_session_department_name_by_id($conn, $deptId) : '';
    if ($deptName !== '' && !dept_session_kind_matches_name($kind, $deptName)) {
        [$mappedDeptId, $mappedDeptName] = dept_session_staff_department_by_kind($conn, $staffId, $kind);
        if ($mappedDeptId > 0 || $mappedDeptName !== '') {
            return [true, $mappedDeptId, $mappedDeptName];
        }
        return [false, $deptId, $deptName];
    }
    if ($deptName === '' && $deptId <= 0) {
        [$mappedDeptId, $mappedDeptName] = dept_session_staff_department_by_kind($conn, $staffId, $kind);
        if ($mappedDeptId > 0 || $mappedDeptName !== '') {
            return [true, $mappedDeptId, $mappedDeptName];
        }
    }
    return [true, $deptId, $deptName];
}

/**
 * Fetch department for an appointment id (no ownership check).
 * Returns [department_id, department_name].
 */
function dept_session_appointment_department(mysqli $conn, int $appointmentId): array
{
    $appointmentId = (int)$appointmentId;
    if ($appointmentId <= 0) {
        return [0, ''];
    }
    $apTable = $conn->query("SHOW TABLES LIKE 'appointments'");
    if (!$apTable || $apTable->num_rows === 0) {
        return [0, ''];
    }
    $st = $conn->prepare('SELECT COALESCE(department_id, 0) AS department_id FROM appointments WHERE id = ? LIMIT 1');
    if (!$st) {
        return [0, ''];
    }
    $st->bind_param('i', $appointmentId);
    $st->execute();
    $row = dept_session_stmt_fetch_assoc($st);
    $st->close();
    $deptId = (int)($row['department_id'] ?? 0);
    return [$deptId, $deptId > 0 ? dept_session_department_name_by_id($conn, $deptId) : ''];
}

function dept_session_ensure_appointments_table(mysqli $conn): void
{
    @$conn->query("CREATE TABLE IF NOT EXISTS appointments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        staff_id INT NOT NULL,
        department_id INT NOT NULL,
        service_type VARCHAR(100) NULL,
        resource_id INT NULL,
        start_time DATETIME NOT NULL,
        end_time DATETIME NOT NULL,
        status ENUM('Scheduled', 'Completed', 'Cancelled', 'No-Show') NOT NULL DEFAULT 'Scheduled',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_staff (staff_id),
        KEY idx_department (department_id),
        KEY idx_resource (resource_id),
        KEY idx_start (start_time)
    )");
}

function dept_session_default_duration_minutes(string $departmentName): int
{
    if (dept_session_kind_matches_name('snc', $departmentName) || dept_session_kind_matches_name('biomech', $departmentName)) {
        return 60;
    }
    if (dept_session_kind_matches_name('psych', $departmentName)) {
        return 45;
    }
    if (dept_session_kind_matches_name('nutrition', $departmentName)) {
        return 45;
    }
    return 30;
}

function dept_session_ensure_appointment_record(mysqli $conn, int $registrationId, int $staffId, int $departmentId, string $date, string $time, string $endTime = '', string $serviceType = ''): int
{
    $registrationId = (int)$registrationId;
    $staffId = (int)$staffId;
    $departmentId = (int)$departmentId;
    $date = trim($date);
    $time = trim($time);
    if ($registrationId <= 0 || $staffId <= 0 || $departmentId <= 0 || $date === '' || $time === '') {
        return 0;
    }

    $startTs = strtotime($date . ' ' . $time);
    if (!$startTs) {
        return 0;
    }
    $startAt = date('Y-m-d H:i:s', $startTs);
    $endTs = $endTime !== '' ? strtotime($date . ' ' . $endTime) : false;
    if (!$endTs || $endTs <= $startTs) {
        $deptName = dept_session_department_name_by_id($conn, $departmentId);
        $endTs = $startTs + (dept_session_default_duration_minutes($deptName) * 60);
    }
    $endAt = date('Y-m-d H:i:s', (int)$endTs);

    dept_session_ensure_appointments_table($conn);
    $existing = $conn->prepare("
        SELECT id
        FROM appointments
        WHERE registration_id = ?
          AND staff_id = ?
          AND department_id = ?
          AND start_time = ?
          AND COALESCE(status, '') != 'Cancelled'
        ORDER BY id DESC
        LIMIT 1
    ");
    if ($existing) {
        $existing->bind_param('iiis', $registrationId, $staffId, $departmentId, $startAt);
        $existing->execute();
        $row = dept_session_stmt_fetch_assoc($existing);
        $existing->close();
        $id = (int)($row['id'] ?? 0);
        if ($id > 0) {
            return $id;
        }
    }

    $ins = $conn->prepare("INSERT INTO appointments (registration_id, staff_id, department_id, service_type, resource_id, start_time, end_time, status) VALUES (?, ?, ?, ?, 0, ?, ?, 'Scheduled')");
    if (!$ins) {
        return 0;
    }
    $ins->bind_param('iiisss', $registrationId, $staffId, $departmentId, $serviceType, $startAt, $endAt);
    $ok = $ins->execute();
    $id = $ok ? (int)$conn->insert_id : 0;
    $ins->close();
    return $id;
}

/**
 * Session-based authorization: validate ownership against a specific session_allocations row (by registration+staff+date+time).
 * Returns [ok, department_id, department_name].
 */
function dept_session_authorize_allocation_kind(mysqli $conn, int $registrationId, int $staffId, string $scheduledDate, string $scheduledTime, string $kind): array
{
    $registrationId = (int)$registrationId;
    $staffId = (int)$staffId;
    $scheduledDate = trim($scheduledDate);
    $scheduledTime = trim($scheduledTime);
    if ($registrationId <= 0 || $staffId <= 0 || $scheduledDate === '' || $scheduledTime === '') {
        return [false, 0, ''];
    }

    $saTable = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if (!$saTable || $saTable->num_rows === 0) {
        return [false, 0, ''];
    }

    dept_session_ensure_session_allocations_department_column($conn);

    // Normalize time to TIME format for comparison
    if (preg_match('/^(\d{1,2}):(\d{2})/', $scheduledTime, $m)) {
        $scheduledTime = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
    }

    $st = $conn->prepare("
        SELECT COALESCE(department_id, 0) AS department_id
        FROM session_allocations
        WHERE registration_id = ?
          AND staff_id = ?
          AND scheduled_date = ?
          AND TIME(scheduled_time) = TIME(?)
          AND LOWER(COALESCE(status,'')) != 'cancelled'
        ORDER BY updated_at DESC, id DESC
        LIMIT 1
    ");
    if (!$st) {
        return [false, 0, ''];
    }
    $st->bind_param('iiss', $registrationId, $staffId, $scheduledDate, $scheduledTime);
    $st->execute();
    $row = dept_session_stmt_fetch_assoc($st);
    $st->close();
    if (!$row) {
        return [false, 0, ''];
    }

    $deptId = (int)($row['department_id'] ?? 0);
    $deptName = $deptId > 0 ? dept_session_department_name_by_id($conn, $deptId) : '';
    if ($deptName !== '' && !dept_session_kind_matches_name($kind, $deptName)) {
        [$mappedDeptId, $mappedDeptName] = dept_session_staff_department_by_kind($conn, $staffId, $kind);
        if ($mappedDeptId > 0 || $mappedDeptName !== '') {
            return [true, $mappedDeptId, $mappedDeptName];
        }
        return [false, $deptId, $deptName];
    }
    if ($deptName === '' && $deptId <= 0) {
        [$mappedDeptId, $mappedDeptName] = dept_session_staff_department_by_kind($conn, $staffId, $kind);
        if ($mappedDeptId > 0 || $mappedDeptName !== '') {
            return [true, $mappedDeptId, $mappedDeptName];
        }
    }
    return [true, $deptId, $deptName];
}

/**
 * Session-based authorization: validate ownership against session_allocations history
 * for this registration+staff and department kind (without using mutable registrations fields).
 *
 * Returns [ok, department_id, department_name].
 */
function dept_session_authorize_allocation_history_kind(mysqli $conn, int $registrationId, int $staffId, string $kind, int $preferredDepartmentId = 0): array
{
    $registrationId = (int)$registrationId;
    $staffId = (int)$staffId;
    $kind = strtolower(trim($kind));
    if ($registrationId <= 0 || $staffId <= 0 || $kind === '') {
        return [false, 0, ''];
    }

    $saTable = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if (!$saTable || $saTable->num_rows === 0) {
        return [false, 0, ''];
    }
    dept_session_ensure_session_allocations_department_column($conn);

    $mappedDeptId = 0;
    $mappedDeptName = '';
    if ($preferredDepartmentId > 0) {
        $preferredName = dept_session_department_name_by_id($conn, $preferredDepartmentId);
        if ($preferredName !== '' && dept_session_kind_matches_name($kind, $preferredName)) {
            $mappedDeptId = $preferredDepartmentId;
            $mappedDeptName = $preferredName;
        }
    }
    if ($mappedDeptId <= 0 && $mappedDeptName === '') {
        [$mappedDeptId, $mappedDeptName] = dept_session_staff_department_by_kind($conn, $staffId, $kind);
    }
    if ($mappedDeptId <= 0 && $mappedDeptName === '') {
        [$mappedDeptId, $mappedDeptName] = dept_session_department_by_kind($conn, $kind);
    }

    $st = $conn->prepare("
        SELECT COALESCE(sa.department_id, 0) AS department_id, COALESCE(d.name, '') AS department_name
        FROM session_allocations sa
        LEFT JOIN departments d ON d.id = sa.department_id
        WHERE sa.registration_id = ?
          AND sa.staff_id = ?
          AND COALESCE(sa.session_type, 'regular') = 'regular'
          AND LOWER(COALESCE(sa.status,'')) != 'cancelled'
        ORDER BY sa.scheduled_date DESC, sa.scheduled_time DESC, sa.updated_at DESC, sa.id DESC
    ");
    if (!$st) {
        return [false, 0, ''];
    }
    $st->bind_param('ii', $registrationId, $staffId);
    $st->execute();
    foreach (dept_session_stmt_fetch_all($st) as $row) {
        $deptId = (int)($row['department_id'] ?? 0);
        $deptName = trim((string)($row['department_name'] ?? ''));
        if ($deptName === '' && $deptId > 0) {
            $deptName = dept_session_department_name_by_id($conn, $deptId);
        }
        if ($deptName !== '') {
            if (dept_session_kind_matches_name($kind, $deptName)) {
                $st->close();
                return [true, $deptId, $deptName];
            }
            continue;
        }
        if ($deptId > 0 && $mappedDeptId > 0 && $deptId === $mappedDeptId) {
            $st->close();
            return [true, $deptId, $mappedDeptName];
        }
        if ($deptId <= 0 && ($mappedDeptId > 0 || $mappedDeptName !== '')) {
            $st->close();
            return [true, (int)$mappedDeptId, (string)$mappedDeptName];
        }
    }
    $st->close();

    return [false, 0, ''];
}

/**
 * Validate that this specialist has ever had this athlete/person booked for the requested department kind.
 *
 * This intentionally looks at appointment history tables instead of the mutable registrations.allotted_* fields.
 * Returns [ok, department_id, department_name, source].
 */
function dept_session_authorize_history_kind(mysqli $conn, int $registrationId, int $staffId, string $kind, int $preferredDepartmentId = 0): array
{
    $registrationId = (int)$registrationId;
    $staffId = (int)$staffId;
    $kind = strtolower(trim($kind));
    if ($registrationId <= 0 || $staffId <= 0 || $kind === '') {
        return [false, 0, '', ''];
    }

    $mappedDeptId = 0;
    $mappedDeptName = '';
    if ($preferredDepartmentId > 0) {
        $preferredName = dept_session_department_name_by_id($conn, $preferredDepartmentId);
        if ($preferredName !== '' && dept_session_kind_matches_name($kind, $preferredName)) {
            $mappedDeptId = $preferredDepartmentId;
            $mappedDeptName = $preferredName;
        }
    }
    if ($mappedDeptId <= 0 && $mappedDeptName === '') {
        [$mappedDeptId, $mappedDeptName] = dept_session_staff_department_by_kind($conn, $staffId, $kind);
    }
    if ($mappedDeptId <= 0 && $mappedDeptName === '') {
        [$mappedDeptId, $mappedDeptName] = dept_session_department_by_kind($conn, $kind);
    }

    $matchesKind = static function (int $deptId, string $deptName) use ($conn, $kind, $mappedDeptId, $mappedDeptName): bool {
        $deptName = trim($deptName);
        if ($deptName === '' && $deptId > 0) {
            $deptName = dept_session_department_name_by_id($conn, $deptId);
        }
        if ($deptName !== '') {
            return dept_session_kind_matches_name($kind, $deptName);
        }
        if ($deptId > 0 && $mappedDeptId > 0) {
            return $deptId === $mappedDeptId;
        }
        return $mappedDeptId > 0 || $mappedDeptName !== '';
    };

    $sourceChecks = [
        'appointments' => "
            SELECT COALESCE(a.department_id, 0) AS department_id, COALESCE(d.name, '') AS department_name
            FROM appointments a
            LEFT JOIN departments d ON d.id = a.department_id
            WHERE a.registration_id = ? AND a.staff_id = ? AND COALESCE(a.status, '') != 'Cancelled'
            ORDER BY a.start_time DESC, a.id DESC
        ",
        'session_allocations' => "
            SELECT COALESCE(sa.department_id, 0) AS department_id, COALESCE(d.name, '') AS department_name
            FROM session_allocations sa
            LEFT JOIN departments d ON d.id = sa.department_id
            WHERE sa.registration_id = ? AND sa.staff_id = ?
              AND LOWER(COALESCE(sa.status, '')) != 'cancelled'
            ORDER BY sa.scheduled_date DESC, sa.scheduled_time DESC, sa.id DESC
        ",
        'appointment_requests' => "
            SELECT COALESCE(ar.department_id, 0) AS department_id, COALESCE(d.name, '') AS department_name
            FROM appointment_requests ar
            LEFT JOIN departments d ON d.id = ar.department_id
            WHERE ar.registration_id = ? AND ar.assigned_staff_id = ?
              AND LOWER(COALESCE(ar.status, '')) NOT IN ('cancelled', 'rejected')
            ORDER BY ar.requested_date DESC, ar.slot_start_time DESC, ar.id DESC
        ",
    ];

    foreach ($sourceChecks as $tableName => $sql) {
        $table = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tableName) . "'");
        if (!$table || $table->num_rows === 0) {
            continue;
        }
        if ($tableName === 'session_allocations') {
            dept_session_ensure_session_allocations_department_column($conn);
        }
        $st = $conn->prepare($sql);
        if (!$st) {
            continue;
        }
        $st->bind_param('ii', $registrationId, $staffId);
        $st->execute();
        foreach (dept_session_stmt_fetch_all($st) as $row) {
            $deptId = (int)($row['department_id'] ?? 0);
            $deptName = trim((string)($row['department_name'] ?? ''));
            if ($matchesKind($deptId, $deptName)) {
                $st->close();
                if ($deptId <= 0) {
                    $deptId = (int)$mappedDeptId;
                }
                if ($deptName === '') {
                    $deptName = $mappedDeptName !== '' ? $mappedDeptName : ($deptId > 0 ? dept_session_department_name_by_id($conn, $deptId) : '');
                }
                return [true, $deptId, $deptName, $tableName];
            }
        }
        $st->close();
    }

    return [false, 0, '', ''];
}

/**
 * Resolve a report context for a staff+athlete pair using immutable history sources only.
 *
 * Returns [appointment_id, department_id, department_name, department_kind, source].
 * Source is one of: appointments_at_time, session_allocations_at_time, appointments_latest, history_kind.
 */
function dept_session_resolve_report_context_from_history(
    mysqli $conn,
    int $registrationId,
    int $staffId,
    array $allowedKinds = [],
    string $scheduledDate = '',
    string $scheduledTime = ''
): array {
    $registrationId = (int)$registrationId;
    $staffId = (int)$staffId;
    $scheduledDate = trim($scheduledDate);
    $scheduledTime = trim($scheduledTime);
    if ($registrationId <= 0 || $staffId <= 0) {
        return [0, 0, '', '', ''];
    }

    $allowed = [];
    foreach ($allowedKinds as $kind) {
        $kind = strtolower(trim((string)$kind));
        if ($kind !== '') {
            $allowed[$kind] = true;
        }
    }
    $kind_allowed = static function (string $kind) use ($allowed): bool {
        if ($kind === '') {
            return false;
        }
        return empty($allowed) || isset($allowed[$kind]);
    };

    $normalize_time = static function (string $value): string {
        $value = trim($value);
        if (preg_match('/^(\d{1,2}):(\d{2})/', $value, $m)) {
            return sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
        }
        return $value;
    };

    // 1) Try exact appointment on scheduled datetime.
    if ($scheduledDate !== '' && $scheduledTime !== '') {
        $time = $normalize_time($scheduledTime);
        $startTs = strtotime($scheduledDate . ' ' . $time);
        if ($startTs) {
            $startAt = date('Y-m-d H:i:s', $startTs);
            $st = $conn->prepare("
                SELECT id, COALESCE(department_id, 0) AS department_id
                FROM appointments
                WHERE registration_id = ?
                  AND staff_id = ?
                  AND status != 'Cancelled'
                  AND start_time = ?
                ORDER BY id DESC
                LIMIT 1
            ");
            if ($st) {
                $st->bind_param('iis', $registrationId, $staffId, $startAt);
                $st->execute();
                $row = dept_session_stmt_fetch_assoc($st);
                $st->close();
                if ($row) {
                    $appointmentId = (int)($row['id'] ?? 0);
                    $deptId = (int)($row['department_id'] ?? 0);
                    $deptName = $deptId > 0 ? dept_session_department_name_by_id($conn, $deptId) : '';
                    $deptKind = dept_session_department_kind($deptName);
                    if ($kind_allowed($deptKind)) {
                        return [$appointmentId, $deptId, $deptName, $deptKind, 'appointments_at_time'];
                    }
                }
            }
        }
    }

    // 2) Try exact session_allocation on scheduled datetime.
    if ($scheduledDate !== '' && $scheduledTime !== '') {
        $time = $normalize_time($scheduledTime);
        dept_session_ensure_session_allocations_department_column($conn);
        $st = $conn->prepare("
            SELECT COALESCE(department_id, 0) AS department_id
            FROM session_allocations
            WHERE registration_id = ?
              AND staff_id = ?
              AND COALESCE(session_type, 'regular') = 'regular'
              AND LOWER(COALESCE(status,'')) != 'cancelled'
              AND scheduled_date = ?
              AND TIME(scheduled_time) = TIME(?)
            ORDER BY updated_at DESC, id DESC
            LIMIT 1
        ");
        if ($st) {
            $st->bind_param('iiss', $registrationId, $staffId, $scheduledDate, $time);
            $st->execute();
            $row = dept_session_stmt_fetch_assoc($st);
            $st->close();
            if ($row) {
                $deptId = (int)($row['department_id'] ?? 0);
                $deptName = $deptId > 0 ? dept_session_department_name_by_id($conn, $deptId) : '';
                $deptKind = dept_session_department_kind($deptName);
                if ($kind_allowed($deptKind)) {
                    $apptId = $deptId > 0
                        ? dept_session_find_appointment_id($conn, $registrationId, $staffId, $scheduledDate, $scheduledTime, $deptId)
                        : dept_session_find_appointment_id($conn, $registrationId, $staffId, $scheduledDate, $scheduledTime, 0);
                    return [(int)$apptId, $deptId, $deptName, $deptKind, 'session_allocations_at_time'];
                }
            }
        }
    }

    // 3) Latest appointment for this athlete+staff.
    $st = $conn->prepare("
        SELECT id, COALESCE(department_id, 0) AS department_id
        FROM appointments
        WHERE registration_id = ?
          AND staff_id = ?
          AND status != 'Cancelled'
        ORDER BY start_time DESC, id DESC
        LIMIT 1
    ");
    if ($st) {
        $st->bind_param('ii', $registrationId, $staffId);
        $st->execute();
        $row = dept_session_stmt_fetch_assoc($st);
        $st->close();
        if ($row) {
            $appointmentId = (int)($row['id'] ?? 0);
            $deptId = (int)($row['department_id'] ?? 0);
            $deptName = $deptId > 0 ? dept_session_department_name_by_id($conn, $deptId) : '';
            $deptKind = dept_session_department_kind($deptName);
            if ($kind_allowed($deptKind)) {
                return [$appointmentId, $deptId, $deptName, $deptKind, 'appointments_latest'];
            }
        }
    }

    // 4) Kind-by-kind history fallback.
    $kinds = empty($allowed)
        ? ['physio', 'snc', 'biomech', 'psych', 'nutrition']
        : array_keys($allowed);
    foreach ($kinds as $kind) {
        [$ok, $deptId, $deptName] = dept_session_authorize_history_kind($conn, $registrationId, $staffId, $kind, 0);
        if ($ok) {
            $apptId = 0;
            if ((int)$deptId > 0) {
                $apptId = dept_session_find_appointment_id($conn, $registrationId, $staffId, '', '', (int)$deptId);
            }
            if ($apptId <= 0) {
                $apptId = dept_session_find_appointment_id($conn, $registrationId, $staffId, '', '', 0);
            }
            return [(int)$apptId, (int)$deptId, (string)$deptName, (string)$kind, 'history_kind'];
        }
    }

    return [0, 0, '', '', ''];
}

/**
 * One-time style backfill utility: create missing appointments from historical
 * session_allocations / appointment_requests rows.
 *
 * Returns ['created' => int, 'from_allocations' => int, 'from_requests' => int].
 */
function dept_session_backfill_missing_appointments_from_history(mysqli $conn, int $limitPerSource = 5000): array
{
    $created = 0;
    $fromAlloc = 0;
    $fromReq = 0;
    $limitPerSource = max(1, (int)$limitPerSource);

    dept_session_ensure_appointments_table($conn);
    dept_session_ensure_session_allocations_department_column($conn);

    $saTable = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($saTable && $saTable->num_rows > 0) {
        $sql = "
            SELECT sa.registration_id,
                   sa.staff_id,
                   COALESCE(sa.department_id, 0) AS department_id,
                   sa.scheduled_date,
                   sa.scheduled_time
            FROM session_allocations sa
            WHERE COALESCE(sa.session_type, 'regular') = 'regular'
              AND LOWER(COALESCE(sa.status,'')) != 'cancelled'
              AND sa.registration_id > 0
              AND sa.staff_id > 0
            ORDER BY sa.scheduled_date DESC, sa.scheduled_time DESC, sa.id DESC
            LIMIT " . (int)$limitPerSource;
        $res = $conn->query($sql);
        while ($res && ($row = $res->fetch_assoc())) {
            $regId = (int)($row['registration_id'] ?? 0);
            $staffId = (int)($row['staff_id'] ?? 0);
            $deptId = (int)($row['department_id'] ?? 0);
            $date = trim((string)($row['scheduled_date'] ?? ''));
            $time = trim((string)($row['scheduled_time'] ?? ''));
            if ($regId <= 0 || $staffId <= 0 || $date === '' || $time === '') {
                continue;
            }
            if ($deptId <= 0) {
                $deptId = dept_session_department_from_staff_mapping_or_profile($conn, $staffId);
            }
            if ($deptId <= 0) {
                continue;
            }
            $existing = dept_session_find_appointment_id($conn, $regId, $staffId, $date, $time, $deptId);
            if ($existing > 0) {
                continue;
            }
            $newId = dept_session_ensure_appointment_record($conn, $regId, $staffId, $deptId, $date, $time, '', '');
            if ($newId > 0) {
                $created++;
                $fromAlloc++;
            }
        }
    }

    $arTable = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($arTable && $arTable->num_rows > 0) {
        $sql = "
            SELECT ar.registration_id,
                   ar.assigned_staff_id AS staff_id,
                   COALESCE(ar.department_id, 0) AS department_id,
                   ar.requested_date,
                   ar.slot_start_time,
                   ar.slot_end_time
            FROM appointment_requests ar
            WHERE ar.registration_id > 0
              AND COALESCE(ar.assigned_staff_id, 0) > 0
              AND LOWER(COALESCE(ar.status,'')) NOT IN ('cancelled', 'rejected')
            ORDER BY ar.requested_date DESC, ar.slot_start_time DESC, ar.id DESC
            LIMIT " . (int)$limitPerSource;
        $res = $conn->query($sql);
        while ($res && ($row = $res->fetch_assoc())) {
            $regId = (int)($row['registration_id'] ?? 0);
            $staffId = (int)($row['staff_id'] ?? 0);
            $deptId = (int)($row['department_id'] ?? 0);
            $date = trim((string)($row['requested_date'] ?? ''));
            $time = trim((string)($row['slot_start_time'] ?? ''));
            $end = trim((string)($row['slot_end_time'] ?? ''));
            if ($regId <= 0 || $staffId <= 0 || $date === '' || $time === '') {
                continue;
            }
            if ($deptId <= 0) {
                $deptId = dept_session_department_from_staff_mapping_or_profile($conn, $staffId);
            }
            if ($deptId <= 0) {
                continue;
            }
            $existing = dept_session_find_appointment_id($conn, $regId, $staffId, $date, $time, $deptId);
            if ($existing > 0) {
                continue;
            }
            $newId = dept_session_ensure_appointment_record($conn, $regId, $staffId, $deptId, $date, $time, $end, '');
            if ($newId > 0) {
                $created++;
                $fromReq++;
            }
        }
    }

    return [
        'created' => $created,
        'from_allocations' => $fromAlloc,
        'from_requests' => $fromReq,
    ];
}

function dept_session_department_from_staff_mapping_or_profile(mysqli $conn, int $staffId): int
{
    $staffId = (int)$staffId;
    if ($staffId <= 0) {
        return 0;
    }
    foreach (dept_session_get_staff_mapped_departments($conn, $staffId) as $department) {
        $deptId = (int)($department['id'] ?? 0);
        if ($deptId > 0) {
            return $deptId;
        }
    }
    $st = $conn->prepare("SELECT department FROM staff WHERE staff_id = ? LIMIT 1");
    if (!$st) {
        return 0;
    }
    $st->bind_param('i', $staffId);
    $st->execute();
    $row = dept_session_stmt_fetch_assoc($st);
    $st->close();
    $label = trim((string)($row['department'] ?? ''));
    if ($label === '') {
        return 0;
    }
    $st2 = $conn->prepare("SELECT id FROM departments WHERE TRIM(name) = ? LIMIT 1");
    if (!$st2) {
        return 0;
    }
    $st2->bind_param('s', $label);
    $st2->execute();
    $row2 = dept_session_stmt_fetch_assoc($st2);
    $st2->close();
    return (int)($row2['id'] ?? 0);
}

function dept_session_backfill_existing_departments(mysqli $conn): void
{
    static $ran = false;
    if ($ran) {
        return;
    }
    $ran = true;

    dept_session_ensure_session_allocations_department_column($conn);

    $saTable = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    $apTable = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($saTable && $saTable->num_rows > 0 && $apTable && $apTable->num_rows > 0) {
        @$conn->query("
            UPDATE session_allocations sa
            INNER JOIN appointments a
                ON a.registration_id = sa.registration_id
               AND a.staff_id = sa.staff_id
               AND DATE(a.start_time) = sa.scheduled_date
               AND TIME(a.start_time) = TIME(sa.scheduled_time)
               AND a.status != 'Cancelled'
            SET sa.department_id = a.department_id
            WHERE (sa.department_id IS NULL OR sa.department_id = 0)
              AND a.department_id IS NOT NULL
              AND a.department_id > 0
        ");
    }

    if ($saTable && $saTable->num_rows > 0) {
        @$conn->query("
            UPDATE session_allocations sa
            INNER JOIN registrations r ON r.id = sa.registration_id
            SET sa.department_id = r.allotted_department_id
            WHERE (sa.department_id IS NULL OR sa.department_id = 0)
              AND COALESCE(sa.session_type, 'regular') = 'regular'
              AND r.allotted_department_id IS NOT NULL
              AND r.allotted_department_id > 0
        ");
    }

    // NEW: Backfill registrations.allotted_department_id for existing records
    // If a patient is allotted to a specialist but lacks a department ID, try to derive it from history.
    $regTable = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
    if ($regTable && $regTable->num_rows > 0) {
        // First: derive from the most recent session_allocations row for THIS registration+staff pair.
        // Joining on staff_id (not just registration_id) and picking the latest row (MAX id) avoids
        // picking an arbitrary/wrong department when the same patient has session_allocations rows
        // for more than one department (e.g. a specialist mapped to both Physiotherapy and Biomechanics).
        if ($saTable && $saTable->num_rows > 0) {
            @$conn->query("
                UPDATE registrations r
                INNER JOIN (
                    SELECT sa1.registration_id, sa1.staff_id, sa1.department_id
                    FROM session_allocations sa1
                    INNER JOIN (
                        SELECT registration_id, staff_id, MAX(id) AS max_id
                        FROM session_allocations
                        WHERE department_id > 0
                        GROUP BY registration_id, staff_id
                    ) latest
                        ON latest.registration_id = sa1.registration_id
                       AND latest.staff_id = sa1.staff_id
                       AND latest.max_id = sa1.id
                ) sa ON sa.registration_id = r.id AND sa.staff_id = r.allotted_staff_id
                SET r.allotted_department_id = sa.department_id
                WHERE (r.allotted_department_id IS NULL OR r.allotted_department_id = 0)
            ");
        }

        // Second: if still missing, fall back to the specialist's department name — but only when
        // that specialist is mapped to exactly one department. A specialist mapped to multiple
        // departments (e.g. Biomechanics + Physiotherapy) has no single correct legacy value, so
        // guessing one would silently misfile the appointment under the wrong department.
        @$conn->query("
            UPDATE registrations r
            INNER JOIN staff s ON r.allotted_staff_id = s.staff_id
            INNER JOIN departments d ON LOWER(TRIM(s.department)) = LOWER(TRIM(d.name))
            SET r.allotted_department_id = d.id
            WHERE (r.allotted_department_id IS NULL OR r.allotted_department_id = 0)
              AND r.allotted_staff_id > 0
              AND (SELECT COUNT(*) FROM user_department_mapping udm2 WHERE udm2.user_id = s.user_id) <= 1
        ");
    }

    $reportTables = [
        'snc_session_reports' => ['athlete_col' => 'athlete_id', 'specialist_col' => 'specialist_id'],
        'psychology_session_reports' => ['athlete_col' => 'athlete_id', 'specialist_col' => 'specialist_id'],
    ];
    foreach ($reportTables as $tableName => $cols) {
        $tbl = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tableName) . "'");
        if (!$tbl || $tbl->num_rows === 0) {
            continue;
        }
        dept_session_ensure_report_department_column($conn, $tableName);
        if ($apTable && $apTable->num_rows > 0) {
            @$conn->query("
                UPDATE `$tableName` rpt
                INNER JOIN appointments a ON a.id = rpt.appointment_id
                SET rpt.department_id = a.department_id
                WHERE (rpt.department_id IS NULL OR rpt.department_id = 0)
                  AND a.department_id IS NOT NULL
                  AND a.department_id > 0
            ");
        }
        if ($saTable && $saTable->num_rows > 0) {
            $athleteCol = $cols['athlete_col'];
            $specialistCol = $cols['specialist_col'];
            @$conn->query("
                UPDATE `$tableName` rpt
                SET rpt.department_id = (
                    SELECT sa.department_id
                    FROM session_allocations sa
                    WHERE sa.registration_id = rpt.`$athleteCol`
                      AND sa.staff_id = rpt.`$specialistCol`
                      AND sa.department_id IS NOT NULL
                      AND sa.department_id > 0
                    ORDER BY sa.scheduled_date DESC, sa.scheduled_time DESC, sa.id DESC
                    LIMIT 1
                )
                WHERE (rpt.department_id IS NULL OR rpt.department_id = 0)
                  AND EXISTS (
                    SELECT 1
                    FROM session_allocations sa2
                    WHERE sa2.registration_id = rpt.`$athleteCol`
                      AND sa2.staff_id = rpt.`$specialistCol`
                      AND sa2.department_id IS NOT NULL
                      AND sa2.department_id > 0
                  )
            ");
        }
    }

    $phyTbl = $conn->query("SHOW TABLES LIKE 'physio_session_reports'");
    if ($phyTbl && $phyTbl->num_rows > 0) {
        dept_session_ensure_report_department_column($conn, 'physio_session_reports');
        if ($apTable && $apTable->num_rows > 0) {
            @$conn->query("
                UPDATE physio_session_reports pr
                INNER JOIN appointments a ON a.id = pr.appointment_id
                SET pr.department_id = a.department_id
                WHERE (pr.department_id IS NULL OR pr.department_id = 0)
                  AND a.department_id IS NOT NULL
                  AND a.department_id > 0
            ");
        }
        if ($saTable && $saTable->num_rows > 0) {
            @$conn->query("
                UPDATE physio_session_reports pr
                INNER JOIN physio_cases pc ON pc.id = pr.case_id
                SET pr.department_id = (
                    SELECT sa.department_id
                    FROM session_allocations sa
                    WHERE sa.registration_id = pc.athlete_id
                      AND sa.staff_id = pc.specialist_id
                      AND sa.department_id IS NOT NULL
                      AND sa.department_id > 0
                    ORDER BY sa.scheduled_date DESC, sa.scheduled_time DESC, sa.id DESC
                    LIMIT 1
                )
                WHERE (pr.department_id IS NULL OR pr.department_id = 0)
                  AND EXISTS (
                    SELECT 1
                    FROM session_allocations sa2
                    WHERE sa2.registration_id = pc.athlete_id
                      AND sa2.staff_id = pc.specialist_id
                      AND sa2.department_id IS NOT NULL
                      AND sa2.department_id > 0
                  )
            ");
        }
    }
}

function dept_session_department_by_kind(mysqli $conn, string $kind): array
{
    $departments = $conn->query("SELECT id, name FROM departments WHERE (is_bookable = 1 OR is_bookable IS NULL) ORDER BY id ASC");
    while ($departments && ($row = $departments->fetch_assoc())) {
        $name = trim((string)($row['name'] ?? ''));
        if (dept_session_kind_matches_name($kind, $name)) {
            return [(int)($row['id'] ?? 0), $name];
        }
    }
    return [0, ''];
}

function dept_session_find_appointment_id(mysqli $conn, int $registrationId, int $staffId, string $date = '', string $time = '', int $departmentId = 0): int
{
    if ($registrationId <= 0 || $staffId <= 0) {
        return 0;
    }
    $table = $conn->query("SHOW TABLES LIKE 'appointments'");
    if (!$table || $table->num_rows === 0) {
        return 0;
    }

    $departmentSql = $departmentId > 0 ? " AND department_id = ? " : "";
    $startAt = '';
    if ($date !== '' && $time !== '') {
        $ts = strtotime($date . ' ' . $time);
        if ($ts) {
            $startAt = date('Y-m-d H:i:s', $ts);
        }
    }

    if ($startAt !== '') {
        $st = $conn->prepare("
            SELECT id
            FROM appointments
            WHERE registration_id = ? AND staff_id = ? $departmentSql
              AND status != 'Cancelled'
              AND start_time = ?
            ORDER BY id DESC
            LIMIT 1
        ");
        if ($st) {
            if ($departmentId > 0) {
                $st->bind_param('iiis', $registrationId, $staffId, $departmentId, $startAt);
            } else {
                $st->bind_param('iis', $registrationId, $staffId, $startAt);
            }
            $st->execute();
            $row = dept_session_stmt_fetch_assoc($st);
            $st->close();
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                return $id;
            }
        }
    }

    $st = $conn->prepare("
        SELECT id
        FROM appointments
        WHERE registration_id = ? AND staff_id = ? $departmentSql
          AND status != 'Cancelled'
        ORDER BY start_time DESC, id DESC
        LIMIT 1
    ");
    if (!$st) {
        return 0;
    }
    if ($departmentId > 0) {
        $st->bind_param('iii', $registrationId, $staffId, $departmentId);
    } else {
        $st->bind_param('ii', $registrationId, $staffId);
    }
    $st->execute();
    $row = dept_session_stmt_fetch_assoc($st);
    $st->close();
    return (int) ($row['id'] ?? 0);
}

function dept_session_report_url_for_department(?mysqli $conn, int $registrationId, string $departmentName, int $appointmentId = 0, int $departmentId = 0, string $source = 'dashboard'): string
{
    $params = ['registration_id' => $registrationId];
    if ($source !== '') {
        $params['source'] = $source;
    }
    if ($appointmentId > 0) {
        $params['appointment_id'] = $appointmentId;
    }

    // Resolve the name from ID if ID is provided, to ensure consistency
    if ($departmentId > 0) {
        $params['department_id'] = $departmentId;
        // Re-resolve name from ID to be absolutely sure we use the correct workspace
        if ($conn !== null) {
            $resolvedName = dept_session_department_name_by_id($conn, $departmentId);
            if ($resolvedName !== '') {
                $departmentName = $resolvedName;
            }
        }
    }

    $deptKind = dept_session_normalize_name($departmentName);
    if (strpos($deptKind, 'physio') !== false) {
        return 'specialist_clinical_workspace.php?' . http_build_query($params);
    }
    if (strpos($deptKind, 'strength') !== false || strpos($deptKind, 'conditioning') !== false || strpos($deptKind, 'snc') !== false || $deptKind === 's and c') {
        return 'snc_session_report.php?' . http_build_query($params);
    }
    if (strpos($deptKind, 'biomech') !== false) {
        unset($params['source']);
        return 'biomech_testing.php?' . http_build_query($params);
    }
    if (strpos($deptKind, 'psych') !== false) {
        return 'psychology_session_report.php?' . http_build_query($params);
    }
    if (strpos($deptKind, 'nutrition') !== false || strpos($deptKind, 'nutri') !== false) {
        return 'nutrition_session_report.php?' . http_build_query($params);
    }

    return 'view_profile.php?id=' . $registrationId;
}

function dept_session_resolve_department(mysqli $conn, int $registrationId = 0, int $staffId = 0, int $appointmentId = 0, string $date = '', int $preferredDepartmentId = 0): array
{
    if ($appointmentId > 0) {
        $st = $conn->prepare("
            SELECT a.department_id, COALESCE(d.name, '') AS department_name
            FROM appointments a
            LEFT JOIN departments d ON d.id = a.department_id
            WHERE a.id = ?
            LIMIT 1
        ");
        if ($st) {
            $st->bind_param('i', $appointmentId);
            $st->execute();
            $row = dept_session_stmt_fetch_assoc($st);
            $st->close();
            $deptId = (int) ($row['department_id'] ?? 0);
            if ($deptId > 0) {
                return [$deptId, trim((string) ($row['department_name'] ?? '')), 'appointment'];
            }
        }
    }


    if ($registrationId > 0) {
        $regAllottedId = 0;
        $regAllottedName = '';
        $regReferredId = 0;
        $regReferredName = '';

        $stReg = $conn->prepare("
            SELECT r.allotted_department_id, COALESCE(d1.name, '') AS allotted_department_name,
                   r.referred_to_department_id, COALESCE(d2.name, '') AS referred_department_name
            FROM registrations r
            LEFT JOIN departments d1 ON d1.id = r.allotted_department_id
            LEFT JOIN departments d2 ON d2.id = r.referred_to_department_id
            WHERE r.id = ?
            LIMIT 1
        ");
        if ($stReg) {
            $stReg->bind_param('i', $registrationId);
            $stReg->execute();
            $regRow = dept_session_stmt_fetch_assoc($stReg);
            $stReg->close();
            $regAllottedId = (int) ($regRow['allotted_department_id'] ?? 0);
            $regAllottedName = trim((string) ($regRow['allotted_department_name'] ?? ''));
            $regReferredId = (int) ($regRow['referred_to_department_id'] ?? 0);
            $regReferredName = trim((string) ($regRow['referred_department_name'] ?? ''));
        }

        // Move the preferred department check lower so it doesn't override specific session/appointment lookups

        dept_session_ensure_session_allocations_department_column($conn);
        $sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
        if ($sa && $sa->num_rows > 0) {
            if ($staffId > 0) {
                $date_filter = ($date !== '') ? " AND sa.scheduled_date = ? " : "";
                $st = $conn->prepare("
                    SELECT sa.department_id, COALESCE(d.name, '') AS department_name
                    FROM session_allocations sa
                    LEFT JOIN departments d ON d.id = sa.department_id
                    WHERE sa.registration_id = ? AND sa.staff_id = ? $date_filter
                    ORDER BY sa.updated_at DESC, sa.id DESC
                    LIMIT 1
                ");
                if ($st) {
                    if ($date !== '') {
                        $st->bind_param('iis', $registrationId, $staffId, $date);
                    } else {
                        $st->bind_param('ii', $registrationId, $staffId);
                    }
                    $st->execute();
                    $row = dept_session_stmt_fetch_assoc($st);
                    $st->close();
                    $deptId = (int) ($row['department_id'] ?? 0);
                    if ($deptId > 0) {
                        return [$deptId, trim((string) ($row['department_name'] ?? '')), 'session_allocation'];
                    }
                }
            }
        }

        if ($staffId > 0) {
            $date_filter = ($date !== '') ? " AND DATE(a.start_time) = ? " : "";
            $stAp = $conn->prepare("SELECT a.department_id, COALESCE(d.name, '') AS department_name
                FROM appointments a
                LEFT JOIN departments d ON d.id = a.department_id
                WHERE a.registration_id = ? AND a.staff_id = ? $date_filter AND a.department_id IS NOT NULL AND a.department_id > 0
                ORDER BY a.start_time DESC, a.id DESC
                LIMIT 1");
            if ($stAp) {
                if ($date !== '') {
                    $stAp->bind_param('iis', $registrationId, $staffId, $date);
                } else {
                    $stAp->bind_param('ii', $registrationId, $staffId);
                }
                $stAp->execute();
                $apRow = dept_session_stmt_fetch_assoc($stAp);
                $stAp->close();
                $apDeptId = (int) ($apRow['department_id'] ?? 0);
                if ($apDeptId > 0) {
                    return [$apDeptId, trim((string) ($apRow['department_name'] ?? '')), 'appointments_staff'];
                }
            }

            $date_filter = ($date !== '') ? " AND ar.requested_date = ? " : "";
            $stReq = $conn->prepare("SELECT ar.department_id, COALESCE(d.name, '') AS department_name
                FROM appointment_requests ar
                LEFT JOIN departments d ON d.id = ar.department_id
                WHERE ar.registration_id = ? AND ar.assigned_staff_id = ? $date_filter AND ar.department_id IS NOT NULL AND ar.department_id > 0
                ORDER BY COALESCE(ar.assigned_at, ar.created_at) DESC, ar.id DESC
                LIMIT 1");
            if ($stReq) {
                if ($date !== '') {
                    $stReq->bind_param('iis', $registrationId, $staffId, $date);
                } else {
                    $stReq->bind_param('ii', $registrationId, $staffId);
                }
                $stReq->execute();
                $reqRow = dept_session_stmt_fetch_assoc($stReq);
                $stReq->close();
                $reqDeptId = (int) ($reqRow['department_id'] ?? 0);
                if ($reqDeptId > 0) {
                    return [$reqDeptId, trim((string) ($reqRow['department_name'] ?? '')), 'appointment_request_staff'];
                }
            }
        }

        if ($staffId > 0 && $regAllottedId > 0) {
            return [$regAllottedId, $regAllottedName, 'registration_allotted_mapped'];
        }
        if ($staffId > 0 && $regReferredId > 0) {
            return [$regReferredId, $regReferredName, 'registration_referred_mapped'];
        }

        if ($sa && $sa->num_rows > 0) {
            $date_filter = ($date !== '') ? " AND sa.scheduled_date = ? " : "";
            $st = $conn->prepare("
                SELECT sa.department_id, COALESCE(d.name, '') AS department_name
                FROM session_allocations sa
                LEFT JOIN departments d ON d.id = sa.department_id
                WHERE sa.registration_id = ? $date_filter
                ORDER BY sa.updated_at DESC, sa.id DESC
                LIMIT 1
            ");
            if ($st) {
                if ($date !== '') {
                    $st->bind_param('is', $registrationId, $date);
                } else {
                    $st->bind_param('i', $registrationId);
                }
                $st->execute();
                $row = dept_session_stmt_fetch_assoc($st);
                $st->close();
                $deptId = (int) ($row['department_id'] ?? 0);
                if ($deptId > 0) {
                    return [$deptId, trim((string) ($row['department_name'] ?? '')), 'session_allocation'];
                }
            }
        }

        if ($regAllottedId > 0) {
            return [$regAllottedId, $regAllottedName, 'registration_allotted'];
        }
        if ($regReferredId > 0) {
            return [$regReferredId, $regReferredName, 'registration_referred'];
        }

        if ($preferredDepartmentId > 0 && ($staffId <= 0 || dept_session_staff_is_mapped_to_department($conn, $staffId, $preferredDepartmentId))) {
            $preferredName = dept_session_department_name_by_id($conn, $preferredDepartmentId);
            if ($preferredName !== '') {
                return [$preferredDepartmentId, $preferredName, 'preferred_department'];
            }
        }
    }

    $mapped = dept_session_get_staff_mapped_departments($conn, $staffId);
    if (!empty($mapped)) {
        $primary = null;
        foreach ($mapped as $m) {
            if (!empty($m['is_primary'])) {
                $primary = $m;
                break;
            }
        }
        $target = $primary ?: $mapped[0];
        return [(int) ($target['id'] ?? 0), trim((string) ($target['name'] ?? '')), 'staff_mapping'];
    }

    return [0, '', 'unknown'];
}

/**
 * Picks a short, human-readable summary line out of a JSON report payload (Psychology/Nutrition-style
 * reports), trying the most clinically informative fields first. Used only for the cross-department
 * history preview below — never for anything that drives access control.
 */
function dept_session_pick_summary_field(array $payload): string
{
    foreach (['key_findings', 'plan_summary', 'summary', 'presenting_concern', 'assessment', 'notes'] as $key) {
        if (!empty($payload[$key]) && is_string($payload[$key])) {
            $val = trim($payload[$key]);
            if ($val !== '') {
                return mb_strimwidth($val, 0, 120, '…');
            }
        }
    }
    return 'View report for details';
}

/**
 * Cross-department report history for a patient: every session report across every clinical
 * department (S&C, Physiotherapy, Psychology, Nutrition, Biomechanics), grouped by department, so a
 * specialist in ONE department can see at a glance what treatment this patient has had in OTHERS —
 * not just their own department's history. This is read-only summary metadata (specialist name, date,
 * a short blurb) meant for awareness, not a substitute for that department's own detailed report.
 *
 * @return array<string, array{label:string, icon:string, reports:list<array<string,mixed>>}>
 *   Keyed by kind ('snc','physio','psych','nutrition','biomech'); only kinds with >=1 report included.
 */
function dept_session_cross_department_report_history(mysqli $conn, int $registrationId): array
{
    $out = [];
    if ($registrationId <= 0) {
        return $out;
    }

    $deptMeta = [
        'snc' => ['label' => 'S&C', 'icon' => '🏋️'],
        'physio' => ['label' => 'Physiotherapy', 'icon' => '🩹'],
        'psych' => ['label' => 'Psychology', 'icon' => '🧠'],
        'nutrition' => ['label' => 'Nutrition', 'icon' => '🥗'],
        'biomech' => ['label' => 'Biomechanics', 'icon' => '📐'],
    ];

    $resolveSpecName = function (int $staffId) use ($conn): string {
        static $cache = [];
        if ($staffId <= 0) {
            return '';
        }
        if (isset($cache[$staffId])) {
            return $cache[$staffId];
        }
        $name = '';
        $st = $conn->prepare('SELECT full_name FROM staff WHERE staff_id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $staffId);
            $st->execute();
            $res = $st->get_result();
            if ($res && ($row = $res->fetch_assoc())) {
                $name = trim((string) ($row['full_name'] ?? ''));
            }
            $st->close();
        }
        $cache[$staffId] = $name;
        return $name;
    };

    // --- S&C ---
    $tbl = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
    if ($tbl && $tbl->num_rows > 0) {
        $st = $conn->prepare('SELECT id, specialist_id, report_date, training_type, created_at FROM snc_session_reports WHERE athlete_id = ? ORDER BY created_at DESC');
        if ($st) {
            $st->bind_param('i', $registrationId);
            $st->execute();
            $res = $st->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $summary = trim((string) ($row['training_type'] ?? ''));
                $out['snc']['reports'][] = [
                    'id' => (int) $row['id'],
                    'date' => !empty($row['report_date']) ? (string) $row['report_date'] : (string) $row['created_at'],
                    'specialist_name' => $resolveSpecName((int) $row['specialist_id']),
                    'summary' => $summary !== '' ? $summary : 'S&C Session',
                ];
            }
            $st->close();
        }
    }

    // --- Psychology ---
    $tbl = $conn->query("SHOW TABLES LIKE 'psychology_session_reports'");
    if ($tbl && $tbl->num_rows > 0) {
        $st = $conn->prepare('SELECT id, specialist_id, report_payload, created_at FROM psychology_session_reports WHERE athlete_id = ? ORDER BY created_at DESC');
        if ($st) {
            $st->bind_param('i', $registrationId);
            $st->execute();
            $res = $st->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $payload = [];
                if (!empty($row['report_payload']) && is_string($row['report_payload'])) {
                    $decoded = json_decode($row['report_payload'], true);
                    if (is_array($decoded)) {
                        $payload = $decoded;
                    }
                }
                $out['psych']['reports'][] = [
                    'id' => (int) $row['id'],
                    'date' => (string) $row['created_at'],
                    'specialist_name' => $resolveSpecName((int) $row['specialist_id']),
                    'summary' => dept_session_pick_summary_field($payload),
                ];
            }
            $st->close();
        }
    }

    // --- Nutrition ---
    $tbl = $conn->query("SHOW TABLES LIKE 'nutrition_session_reports'");
    if ($tbl && $tbl->num_rows > 0) {
        $st = $conn->prepare('SELECT id, specialist_id, report_payload, created_at FROM nutrition_session_reports WHERE athlete_id = ? ORDER BY created_at DESC');
        if ($st) {
            $st->bind_param('i', $registrationId);
            $st->execute();
            $res = $st->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $payload = [];
                if (!empty($row['report_payload']) && is_string($row['report_payload'])) {
                    $decoded = json_decode($row['report_payload'], true);
                    if (is_array($decoded)) {
                        $payload = $decoded;
                    }
                }
                $out['nutrition']['reports'][] = [
                    'id' => (int) $row['id'],
                    'date' => (string) $row['created_at'],
                    'specialist_name' => $resolveSpecName((int) $row['specialist_id']),
                    'summary' => dept_session_pick_summary_field($payload),
                ];
            }
            $st->close();
        }
    }

    // --- Physiotherapy (physio_session_reports is keyed by case_id, not athlete_id directly) ---
    $tbl = $conn->query("SHOW TABLES LIKE 'physio_session_reports'");
    $tblCases = $conn->query("SHOW TABLES LIKE 'physio_cases'");
    if ($tbl && $tbl->num_rows > 0 && $tblCases && $tblCases->num_rows > 0) {
        $st = $conn->prepare('
            SELECT r.id, c.specialist_id, r.chief_complaints, r.final_diagnosis, r.treatment_given, r.created_at
            FROM physio_session_reports r
            INNER JOIN physio_cases c ON c.id = r.case_id
            WHERE c.athlete_id = ?
            ORDER BY r.created_at DESC
        ');
        if ($st) {
            $st->bind_param('i', $registrationId);
            $st->execute();
            $res = $st->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $summary = trim((string) ($row['final_diagnosis'] ?? ''));
                if ($summary === '') {
                    $summary = trim((string) ($row['treatment_given'] ?? ''));
                }
                if ($summary === '') {
                    $summary = trim((string) ($row['chief_complaints'] ?? ''));
                }
                $out['physio']['reports'][] = [
                    'id' => (int) $row['id'],
                    'date' => (string) $row['created_at'],
                    'specialist_name' => $resolveSpecName((int) $row['specialist_id']),
                    'summary' => $summary !== '' ? mb_strimwidth($summary, 0, 120, '…') : 'Physiotherapy Session',
                ];
            }
            $st->close();
        }
    }

    // --- Biomechanics (case-based; each case is one report/tracking cycle) ---
    $tbl = $conn->query("SHOW TABLES LIKE 'biomech_cases'");
    if ($tbl && $tbl->num_rows > 0) {
        $st = $conn->prepare('SELECT id, specialist_id, status, created_at FROM biomech_cases WHERE athlete_id = ? ORDER BY created_at DESC');
        if ($st) {
            $st->bind_param('i', $registrationId);
            $st->execute();
            $res = $st->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $out['biomech']['reports'][] = [
                    'id' => (int) $row['id'],
                    'date' => (string) $row['created_at'],
                    'specialist_name' => $resolveSpecName((int) $row['specialist_id']),
                    'summary' => 'Status: ' . (string) ($row['status'] ?? 'Testing'),
                ];
            }
            $st->close();
        }
    }

    foreach ($out as $kind => &$bucket) {
        $bucket['label'] = $deptMeta[$kind]['label'] ?? ucfirst($kind);
        $bucket['icon'] = $deptMeta[$kind]['icon'] ?? '📄';
    }
    unset($bucket);

    return $out;
}

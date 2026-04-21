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
    return false;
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
            $res = $st->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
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
    $row = $st->get_result()->fetch_assoc();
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
    $row = $st->get_result()->fetch_assoc();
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

function dept_session_user_is_hod_of_department(mysqli $conn, int $userId, int $departmentId): bool
{
    if ($userId <= 0 || $departmentId <= 0) {
        return false;
    }

    $st = $conn->prepare("SELECT is_hod, role, department_id FROM users WHERE id = ? LIMIT 1");
    if ($st) {
        $st->bind_param('i', $userId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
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
            $row = $st->get_result()->fetch_assoc();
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

function dept_session_resolve_department(mysqli $conn, int $registrationId = 0, int $staffId = 0, int $appointmentId = 0, string $date = ''): array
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
            $row = $st->get_result()->fetch_assoc();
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
            $regRow = $stReg->get_result()->fetch_assoc();
            $stReg->close();
            $regAllottedId = (int) ($regRow['allotted_department_id'] ?? 0);
            $regAllottedName = trim((string) ($regRow['allotted_department_name'] ?? ''));
            $regReferredId = (int) ($regRow['referred_to_department_id'] ?? 0);
            $regReferredName = trim((string) ($regRow['referred_department_name'] ?? ''));
        }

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
                    $row = $st->get_result()->fetch_assoc();
                    $st->close();
                    $deptId = (int) ($row['department_id'] ?? 0);
                    if ($deptId > 0) {
                        return [$deptId, trim((string) ($row['department_name'] ?? '')), 'session_allocation'];
                    }
                }
            }
        }

        if ($staffId > 0) {
            $stAp = $conn->prepare("SELECT a.department_id, COALESCE(d.name, '') AS department_name
                FROM appointments a
                LEFT JOIN departments d ON d.id = a.department_id
                WHERE a.registration_id = ? AND a.staff_id = ? AND a.department_id IS NOT NULL AND a.department_id > 0
                ORDER BY a.start_time DESC, a.id DESC
                LIMIT 1");
            if ($stAp) {
                $stAp->bind_param('ii', $registrationId, $staffId);
                $stAp->execute();
                $apRow = $stAp->get_result()->fetch_assoc();
                $stAp->close();
                $apDeptId = (int) ($apRow['department_id'] ?? 0);
                if ($apDeptId > 0 && dept_session_staff_is_mapped_to_department($conn, $staffId, $apDeptId)) {
                    return [$apDeptId, trim((string) ($apRow['department_name'] ?? '')), 'appointments_staff'];
                }
            }

            $stReq = $conn->prepare("SELECT ar.department_id, COALESCE(d.name, '') AS department_name
                FROM appointment_requests ar
                LEFT JOIN departments d ON d.id = ar.department_id
                WHERE ar.registration_id = ? AND ar.assigned_staff_id = ? AND ar.department_id IS NOT NULL AND ar.department_id > 0
                ORDER BY COALESCE(ar.assigned_at, ar.created_at) DESC, ar.id DESC
                LIMIT 1");
            if ($stReq) {
                $stReq->bind_param('ii', $registrationId, $staffId);
                $stReq->execute();
                $reqRow = $stReq->get_result()->fetch_assoc();
                $stReq->close();
                $reqDeptId = (int) ($reqRow['department_id'] ?? 0);
                if ($reqDeptId > 0 && dept_session_staff_is_mapped_to_department($conn, $staffId, $reqDeptId)) {
                    return [$reqDeptId, trim((string) ($reqRow['department_name'] ?? '')), 'appointment_request_staff'];
                }
            }
        }

        if ($staffId > 0 && $regAllottedId > 0 && dept_session_staff_is_mapped_to_department($conn, $staffId, $regAllottedId)) {
            return [$regAllottedId, $regAllottedName, 'registration_allotted_mapped'];
        }
        if ($staffId > 0 && $regReferredId > 0 && dept_session_staff_is_mapped_to_department($conn, $staffId, $regReferredId)) {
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
                $row = $st->get_result()->fetch_assoc();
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

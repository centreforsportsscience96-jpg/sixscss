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
    $st->execute();
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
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
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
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
        $res = $st->get_result();
        $row = $res ? $res->fetch_assoc() : null;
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
    // If a patient is allotted to a specialist but lacks a department ID, try to derive it from the specialist's department.
    $regTable = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
    if ($regTable && $regTable->num_rows > 0) {
        // First: Derive from specialist's department name
        @$conn->query("
            UPDATE registrations r
            INNER JOIN staff s ON r.allotted_staff_id = s.staff_id
            INNER JOIN departments d ON LOWER(TRIM(s.department)) = LOWER(TRIM(d.name))
            SET r.allotted_department_id = d.id
            WHERE (r.allotted_department_id IS NULL OR r.allotted_department_id = 0)
              AND r.allotted_staff_id > 0
        ");
        
        // Second: If still missing, derive from existing session_allocations
        if ($saTable && $saTable->num_rows > 0) {
            @$conn->query("
                UPDATE registrations r
                INNER JOIN (
                    SELECT registration_id, department_id
                    FROM session_allocations
                    WHERE department_id > 0
                    GROUP BY registration_id
                ) sa ON sa.registration_id = r.id
                SET r.allotted_department_id = sa.department_id
                WHERE (r.allotted_department_id IS NULL OR r.allotted_department_id = 0)
            ");
        }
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

function dept_session_department_name_by_id(mysqli $conn, int $departmentId): string
{
    if ($departmentId <= 0) {
        return '';
    }

    $st = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
    if (!$st) {
        return '';
    }
    $st->bind_param('i', $departmentId);
    $st->execute();
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $st->close();
    return trim((string) ($row['name'] ?? ''));
}

function dept_session_department_by_kind(mysqli $conn, string $kind): array
{
    $departments = $conn->query("SELECT id, name FROM departments ORDER BY id ASC");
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
            $res = $st->get_result();
            $row = $res ? $res->fetch_assoc() : null;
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
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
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
            $res = $st->get_result();
            $row = $res ? $res->fetch_assoc() : null;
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
            $res = $stReg->get_result();
            $regRow = $res ? $res->fetch_assoc() : null;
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
                    $res = $st->get_result();
                    $row = $res ? $res->fetch_assoc() : null;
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
                $res = $stAp->get_result();
                $apRow = $res ? $res->fetch_assoc() : null;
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
                $res = $stReq->get_result();
                $reqRow = $res ? $res->fetch_assoc() : null;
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
                $res = $st->get_result();
                $row = $res ? $res->fetch_assoc() : null;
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

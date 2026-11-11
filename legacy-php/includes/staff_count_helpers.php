<?php
declare(strict_types=1);

require_once __DIR__ . '/attendance_deadline_helpers.php';

function dashboard_staff_roles(?mysqli $conn = null): array
{
    $roles = [
        'Admin',
        'Frontdesk',
        'Front Desk',
        'Admin/Frontdesk',
        'Admin / Front Desk',
        'IT Support',
        'Department Head',
        'Specialist',
        'Centre Head',
    ];
    if ($conn !== null && attendance_is_super_admin_enabled($conn)) {
        array_unshift($roles, 'Super Admin');
    }
    return $roles;
}

function dashboard_fetch_total_staff(mysqli $conn): int
{
    $roles = dashboard_staff_roles($conn);
    if (!$roles) {
        return 0;
    }

    $sa_excluded = attendance_is_super_admin_enabled($conn)
        ? "('director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')"
        : "('director', 'superadmin', 'super admin', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')";

    $escaped = array_map([$conn, 'real_escape_string'], $roles);
    $in = "'" . implode("','", $escaped) . "'";
    $sql = "SELECT COUNT(*) AS total FROM users WHERE role IN ($in) AND (active IS NULL OR active != 0) AND username NOT LIKE 'INT%' AND LOWER(TRIM(role)) NOT IN {$sa_excluded} AND (registration_id IS NULL OR registration_id = 0 OR registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))";
    $result = $conn->query($sql);
    if (!$result) {
        return 0;
    }

    $row = $result->fetch_assoc();
    return (int) ($row['total'] ?? 0);
}


<?php
declare(strict_types=1);

function dashboard_staff_roles(): array
{
    return [
        'Super Admin',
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
}

function dashboard_fetch_total_staff(mysqli $conn): int
{
    $roles = dashboard_staff_roles();
    if (!$roles) {
        return 0;
    }

    $escaped = array_map([$conn, 'real_escape_string'], $roles);
    $in = "'" . implode("','", $escaped) . "'";
    $sql = "SELECT COUNT(*) AS total FROM users WHERE role IN ($in) AND username NOT LIKE 'INT%' AND LOWER(TRIM(role)) NOT IN ('intern', 'interns')";
    $result = $conn->query($sql);
    if (!$result) {
        return 0;
    }

    $row = $result->fetch_assoc();
    return (int) ($row['total'] ?? 0);
}

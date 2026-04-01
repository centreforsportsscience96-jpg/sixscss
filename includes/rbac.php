<?php
/**
 * Centre Head inherits Specialist-equivalent access (sessions, SOAP, scheduler).
 * IT assigns Centre Head via user_permissions.name = 'centre_head', or users.role = 'Centre Head'.
 */
declare(strict_types=1);

function rbac_user_is_specialist_equivalent(?string $role = null): bool
{
    $r = $role ?? ($_SESSION['role'] ?? '');

    return $r === 'Specialist' || $r === 'Centre Head';
}

/**
 * Centre Head dashboard: role Centre Head, or IT-granted permission on a Specialist account.
 */
function rbac_has_centre_head_dashboard(): bool
{
    if (($_SESSION['role'] ?? '') === 'Centre Head') {
        return true;
    }

    return !empty($_SESSION['has_centre_head']);
}

function rbac_require_centre_head_dashboard(): void
{
    if (!isset($_SESSION['is_logged_in']) || !rbac_has_centre_head_dashboard()) {
        header('Location: login.html');
        exit;
    }
}

/**
 * Super User may open other dashboards in read-through mode; session stores the emulated role.
 */
function rbac_is_super_user_admin_view(): bool
{
    return (string)($_SESSION['role'] ?? '') === 'Super User'
        && (string)($_SESSION['super_user_view_as'] ?? '') === 'Admin';
}

/**
 * Role used for UI and access checks when Super User is viewing as Admin (otherwise real session role).
 */
function rbac_session_effective_role(): string
{
    if (rbac_is_super_user_admin_view()) {
        return 'Admin';
    }

    return (string)($_SESSION['role'] ?? '');
}

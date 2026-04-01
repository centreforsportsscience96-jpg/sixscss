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

/** Director area: real Director or Super User emulating Director. */
function rbac_require_director_dashboard(): void
{
    if (!isset($_SESSION['is_logged_in'])) {
        header('Location: login.html');
        exit;
    }
    if (rbac_session_effective_role() !== 'Director') {
        $r = trim((string)($_SESSION['role'] ?? ''));
        header('Location: ' . ($r === 'Super User' ? 'super_user_dashboard.php' : 'login.html'));
        exit;
    }
}

/**
 * Emulated dashboard role when logged in as Super User (empty if not emulating).
 */
function rbac_super_user_emulated_role(): string
{
    if ((string)($_SESSION['role'] ?? '') !== 'Super User') {
        return '';
    }

    return trim((string)($_SESSION['super_user_view_as'] ?? ''));
}

/**
 * Super User viewing Admin/Frontdesk tools.
 */
function rbac_is_super_user_admin_view(): bool
{
    return rbac_super_user_emulated_role() === 'Admin';
}

/**
 * Super User viewing Director tools.
 */
function rbac_is_super_user_director_view(): bool
{
    return rbac_super_user_emulated_role() === 'Director';
}

/**
 * Role used for UI and access checks (Super User emulation overrides session role).
 */
function rbac_session_effective_role(): string
{
    $emu = rbac_super_user_emulated_role();
    if ($emu !== '') {
        return $emu;
    }

    return (string)($_SESSION['role'] ?? '');
}

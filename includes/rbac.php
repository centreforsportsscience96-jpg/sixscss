<?php
/**
 * Centre Head inherits Specialist-equivalent access (sessions, SOAP, scheduler).
 * IT assigns Centre Head via user_permissions.name = 'centre_head', or users.role = 'Centre Head'.
 */
declare(strict_types=1);

function rbac_user_is_specialist_equivalent(?string $role = null): bool
{
    // A Centre Head is always a Specialist-equivalent coordinator
    if (rbac_has_centre_head_dashboard()) {
        return true;
    }

    $r = $role ?? rbac_session_effective_role();
    return $r === 'Specialist' || $r === 'Centre Head';
}

/**
 * Roles that use the Admin/Frontdesk shared navigation and tools.
 */
function rbac_user_is_admin_equivalent(?string $role = null): bool
{
    $r = $role ?? rbac_session_effective_role();

    return in_array($r, ['Admin', 'Front Desk', 'Frontdesk', 'Admin/Frontdesk', 'Admin / Front Desk'], true);
}

/**
 * Centre Head dashboard: role Centre Head, or IT-granted permission on a Specialist account.
 */
function rbac_has_centre_head_dashboard(): bool
{
    if (rbac_session_effective_role() === 'Centre Head') {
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
 * Super User viewing Super Admin tools (Users & Access home and related).
 */
function rbac_is_super_user_super_admin_view(): bool
{
    return rbac_super_user_emulated_role() === 'Super Admin';
}

/**
 * Super User viewing IT Support tools.
 */
function rbac_is_super_user_it_support_view(): bool
{
    return rbac_super_user_emulated_role() === 'IT Support';
}

/**
 * Super User viewing Specialist workspace.
 */
function rbac_is_super_user_specialist_view(): bool
{
    return rbac_super_user_emulated_role() === 'Specialist';
}

/**
 * Super User viewing Centre Head workspace.
 */
function rbac_is_super_user_centre_head_view(): bool
{
    return rbac_super_user_emulated_role() === 'Centre Head';
}

function rbac_is_super_user_athlete_view(): bool
{
    return rbac_super_user_emulated_role() === 'Athlete';
}

function rbac_is_super_user_visitor_view(): bool
{
    return rbac_super_user_emulated_role() === 'Visitor';
}

function rbac_is_super_user_intern_view(): bool
{
    return rbac_super_user_emulated_role() === 'Interns';
}

function rbac_is_super_user_accountant_view(): bool
{
    return rbac_super_user_emulated_role() === 'Accountant';
}

function rbac_session_is_athlete_or_visitor(): bool
{
    return isset($_SESSION['is_logged_in'])
        && in_array(rbac_session_effective_role(), ['Athlete', 'Visitor'], true);
}

function rbac_session_is_intern(): bool
{
    return isset($_SESSION['is_logged_in'])
        && rbac_session_effective_role() === 'Interns';
}

/**
 * Logged-in user may use IT console routes (IT Support or Super Admin, including Super User emulation).
 */
function rbac_session_has_it_console_access(): bool
{
    return isset($_SESSION['is_logged_in'])
        && in_array(rbac_session_effective_role(), ['IT Support', 'Super Admin'], true);
}

/**
 * Who may activate/deactivate intern portal logins (users.active) from IT or frontdesk intern lists.
 */
function rbac_session_can_toggle_intern_login(): bool
{
    if (!isset($_SESSION['is_logged_in'])) {
        return false;
    }
    if (rbac_session_has_it_console_access()) {
        return true;
    }

    return in_array(rbac_session_effective_role(), ['Admin', 'Super Admin', 'Director'], true);
}

/**
 * IT console: IT Support or Super Admin (real session or Super User emulation).
 */
function rbac_require_it_console_access(): void
{
    if (!rbac_session_has_it_console_access()) {
        if (!isset($_SESSION['is_logged_in'])) {
            header('Location: login.html');
        } else {
            $r = trim((string)($_SESSION['role'] ?? ''));
            header('Location: ' . ($r === 'Super User' ? 'super_user_dashboard.php' : 'login.html'));
        }
        exit;
    }
}

/**
 * Super Admin dashboard only (not Director): real Super Admin or Super User emulating Super Admin.
 */
function rbac_require_super_admin_dashboard(): void
{
    if (!isset($_SESSION['is_logged_in'])) {
        header('Location: login.html');
        exit;
    }
    if (rbac_session_effective_role() !== 'Super Admin') {
        $r = trim((string)($_SESSION['role'] ?? ''));
        header('Location: ' . ($r === 'Super User' ? 'super_user_dashboard.php' : 'login.html'));
        exit;
    }
}

/**
 * Pages shared by Super Admin and Director (branches, departments, …).
 */
function rbac_require_super_admin_or_director(): void
{
    if (!isset($_SESSION['is_logged_in'])) {
        header('Location: login.html');
        exit;
    }
    $eff = rbac_session_effective_role();
    if (!in_array($eff, ['Super Admin', 'Director'], true)) {
        $r = trim((string)($_SESSION['role'] ?? ''));
        header('Location: ' . ($r === 'Super User' ? 'super_user_dashboard.php' : 'login.html'));
        exit;
    }
}

/** Dashboard link in Super Admin / Director shared chrome. */
function rbac_super_admin_area_dashboard_href(): string
{
    return rbac_session_effective_role() === 'Director' ? 'director_dashboard.php' : 'super_admin_dashboard.php';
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

/**
 * Checks if the current session has AMS permission.
 */
function rbac_has_ams_permission(): bool
{
    return !empty($_SESSION['ams_permission']);
}

function rbac_require_accountant_dashboard(): void
{
    if (!isset($_SESSION['is_logged_in'])) {
        header('Location: login.html');
        exit;
    }
    if (rbac_session_effective_role() !== 'Accountant') {
        $r = trim((string)($_SESSION['role'] ?? ''));
        header('Location: ' . ($r === 'Super User' ? 'super_user_dashboard.php' : 'login.html'));
        exit;
    }
}

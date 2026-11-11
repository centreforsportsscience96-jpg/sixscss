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

/** Director area: real Director. */
function rbac_require_director_dashboard(): void
{
    if (!isset($_SESSION['is_logged_in'])) {
        header('Location: login.html');
        exit;
    }
    if (rbac_session_effective_role() !== 'Director') {
        header('Location: login.html');
        exit;
    }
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
 * Logged-in user may use IT console routes (IT Support or Super Admin).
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
 * IT console: IT Support or Super Admin.
 */
function rbac_require_it_console_access(): void
{
    if (!rbac_session_has_it_console_access()) {
        header('Location: login.html');
        exit;
    }
}

/**
 * Super Admin dashboard only (not Director): real Super Admin.
 */
function rbac_require_super_admin_dashboard(): void
{
    if (!isset($_SESSION['is_logged_in'])) {
        header('Location: login.html');
        exit;
    }
    if (rbac_session_effective_role() !== 'Super Admin') {
        header('Location: login.html');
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
        header('Location: login.html');
        exit;
    }
}

/** Dashboard link in Super Admin / Director shared chrome. */
function rbac_super_admin_area_dashboard_href(): string
{
    return rbac_session_effective_role() === 'Director' ? 'director_dashboard.php' : 'super_admin_dashboard.php';
}

/**
 * Role used for UI and access checks.
 */
function rbac_session_effective_role(): string
{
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
        header('Location: login.html');
        exit;
    }
}

/**
 * Resolves the logged-in user's display name from session or DB (staff, user_profiles, users).
 */
function rbac_session_display_name(): string
{
    $name = trim((string)($_SESSION['full_name'] ?? ''));
    if ($name !== '' && strpos($name, '@') === false) {
        return $name;
    }

    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid > 0) {
        $c = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        if ($c && !$c->connect_error) {
            // Check staff table first
            $stf = @$c->query("SELECT full_name FROM staff WHERE user_id = {$uid} LIMIT 1");
            if ($stf && ($r = $stf->fetch_assoc())) {
                $fn = trim((string)($r['full_name'] ?? ''));
                if ($fn !== '' && strpos($fn, '@') === false) {
                    $name = $fn;
                }
            }
            // Check user_profiles
            if ($name === '') {
                $up = @$c->query("SELECT full_name FROM user_profiles WHERE user_id = {$uid} LIMIT 1");
                if ($up && ($r = $up->fetch_assoc())) {
                    $fn = trim((string)($r['full_name'] ?? ''));
                    if ($fn !== '' && strpos($fn, '@') === false) {
                        $name = $fn;
                    }
                }
            }
            // Check users table
            if ($name === '') {
                $u = @$c->query("SELECT full_name, username FROM users WHERE id = {$uid} LIMIT 1");
                if ($u && ($r = $u->fetch_assoc())) {
                    $fn = trim((string)($r['full_name'] ?? ''));
                    if ($fn !== '' && strpos($fn, '@') === false) {
                        $name = $fn;
                    } elseif (!empty($r['username'])) {
                        $name = trim((string)$r['username']);
                    }
                }
            }
            @$c->close();
            if ($name !== '') {
                $_SESSION['full_name'] = $name;
                return $name;
            }
        }
    }

    $login_u = trim((string)($_SESSION['login_username'] ?? $_SESSION['username'] ?? ''));
    if ($login_u !== '') {
        return $login_u;
    }

    return (string)($_SESSION['role'] ?? 'User');
}

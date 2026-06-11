<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

if (trim((string)($_SESSION['role'] ?? '')) !== 'Super User') {
    header('Location: login.html');
    exit;
}

$target = isset($_GET['target']) ? strtolower(trim((string)$_GET['target'])) : '';

$clear_impersonation = static function (): void {
    if (!empty($_SESSION['super_user_impersonation_active'])) {
        if (isset($_SESSION['super_user_original_user_id'])) {
            $_SESSION['user_id'] = (int)$_SESSION['super_user_original_user_id'];
        }
        if (isset($_SESSION['super_user_original_login_username'])) {
            $_SESSION['login_username'] = (string)$_SESSION['super_user_original_login_username'];
        }
        if (array_key_exists('super_user_original_registration_id', $_SESSION)) {
            $orig = (int)($_SESSION['super_user_original_registration_id'] ?? 0);
            if ($orig > 0) {
                $_SESSION['registration_id'] = $orig;
            } else {
                unset($_SESSION['registration_id']);
            }
        }
    }
    unset($_SESSION['super_user_impersonation_active']);
    unset($_SESSION['super_user_impersonated_user_id']);
    unset($_SESSION['super_user_original_user_id']);
    unset($_SESSION['super_user_original_login_username']);
    unset($_SESSION['super_user_original_registration_id']);
};

if ($target === 'admin') {
    $clear_impersonation();
    $_SESSION['super_user_view_as'] = 'Admin';
    header('Location: admin_dashboard.php');
    exit;
}

if ($target === 'director') {
    $clear_impersonation();
    $_SESSION['super_user_view_as'] = 'Director';
    header('Location: director_dashboard.php');
    exit;
}

if ($target === 'superadmin' || $target === 'super_admin') {
    $clear_impersonation();
    $_SESSION['super_user_view_as'] = 'Super Admin';
    header('Location: super_admin_dashboard.php');
    exit;
}

if ($target === 'it' || $target === 'it_support') {
    $clear_impersonation();
    $_SESSION['super_user_view_as'] = 'IT Support';
    header('Location: it_main_dashboard.php');
    exit;
}

if ($target === 'specialist') {
    $clear_impersonation();
    $_SESSION['super_user_view_as'] = 'Specialist';
    header('Location: specialist_dashboard.php');
    exit;
}

if ($target === 'hod' || $target === 'department_hod') {
    $clear_impersonation();
    $_SESSION['super_user_view_as'] = 'Specialist';
    header('Location: super_user_hod_dashboards.php');
    exit;
}

if ($target === 'centre_head' || $target === 'center_head') {
    $clear_impersonation();
    $_SESSION['super_user_view_as'] = 'Centre Head';
    header('Location: centre_head_dashboard.php');
    exit;
}

if ($target === 'accountant') {
    $clear_impersonation();
    $_SESSION['super_user_view_as'] = 'Accountant';
    header('Location: accountant_dashboard.php');
    exit;
}

if (in_array($target, ['athlete', 'visitor', 'intern', 'interns'], true)) {
    $clear_impersonation();
    header('Location: super_user_quick_impersonate.php?target=' . urlencode($target));
    exit;
}

header('Location: super_user_dashboard.php');
exit;

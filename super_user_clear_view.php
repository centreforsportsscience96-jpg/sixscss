<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

unset($_SESSION['super_user_view_as']);
unset($_SESSION['super_user_hod_department_id']);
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
header('Location: super_user_dashboard.php');
exit;

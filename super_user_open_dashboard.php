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

if ($target === 'admin') {
    $_SESSION['super_user_view_as'] = 'Admin';
    header('Location: admin_dashboard.php');
    exit;
}

if ($target === 'director') {
    $_SESSION['super_user_view_as'] = 'Director';
    header('Location: director_dashboard.php');
    exit;
}

if ($target === 'superadmin' || $target === 'super_admin') {
    $_SESSION['super_user_view_as'] = 'Super Admin';
    header('Location: super_admin_dashboard.php');
    exit;
}

if ($target === 'it' || $target === 'it_support') {
    $_SESSION['super_user_view_as'] = 'IT Support';
    header('Location: it_main_dashboard.php');
    exit;
}

if ($target === 'specialist') {
    $_SESSION['super_user_view_as'] = 'Specialist';
    header('Location: specialist_dashboard.php');
    exit;
}

if ($target === 'hod' || $target === 'department_hod') {
    $_SESSION['super_user_view_as'] = 'Specialist';
    header('Location: super_user_hod_dashboards.php');
    exit;
}

if ($target === 'centre_head' || $target === 'center_head') {
    $_SESSION['super_user_view_as'] = 'Centre Head';
    header('Location: centre_head_dashboard.php');
    exit;
}

header('Location: super_user_dashboard.php');
exit;

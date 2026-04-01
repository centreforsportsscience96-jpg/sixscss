<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

unset($_SESSION['super_user_view_as']);
unset($_SESSION['super_user_hod_department_id']);
header('Location: super_user_dashboard.php');
exit;

<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

// Interns List is now inside the Interns page; redirect there
header("Location: specialist_interns.php#interns-list");
exit;

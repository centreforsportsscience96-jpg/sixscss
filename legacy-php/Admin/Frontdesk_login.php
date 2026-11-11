<?php
/**
 * Forward to main login handler (same directory as login.html).
 * Keeps old URL Admin/Frontdesk_login.php working and avoids 404.
 */
$_SERVER['SCRIPT_NAME'] = '/admin_login.php';
require __DIR__ . '/../admin_login.php';

<?php
require_once __DIR__ . '/includes/session_init.php';
// Route-to-scheduler logic removed. Redirect any old links to the scheduler.
header('Location: scheduler.php');
exit;

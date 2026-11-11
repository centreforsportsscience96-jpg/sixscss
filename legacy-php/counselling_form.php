<?php
require_once __DIR__ . '/includes/session_init.php';
// Counselling form is now embedded on view_profile.php. Redirect so old links work.
$registration_id = (int)($_GET['registration_id'] ?? 0);
if ($registration_id > 0) {
    header("Location: view_profile.php?id=" . $registration_id);
    exit;
}
header("Location: specialist_dashboard.php");
exit;

<?php
/**
 * Legacy URL: redirects to the IT joining-form audit view.
 * Kept so old links (e.g. joining_form_view_print.php?id=…) do not 404.
 */
$id = (int)($_GET['id'] ?? 0);
$q = $id > 0 ? '?id=' . $id : '';
header('Location: it_joining_form_view.php' . $q, true, 302);
exit;

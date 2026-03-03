<?php
session_start();
// Route-to-scheduler logic removed. Redirect any old links to the scheduler.
header('Location: scheduler.php');
exit;

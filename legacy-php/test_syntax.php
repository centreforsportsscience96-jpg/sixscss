<?php
header('Content-Type: text/plain');
exec('php -l specialist_attendance.php', $out1, $ret1);
exec('php -l centre_head_attendance.php', $out2, $ret2);
echo "specialist_attendance.php: " . ($ret1 === 0 ? "OK" : "ERROR") . "\n";
print_r($out1);
echo "\ncentre_head_attendance.php: " . ($ret2 === 0 ? "OK" : "ERROR") . "\n";
print_r($out2);

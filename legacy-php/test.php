<?php
require_once __DIR__ . '/config/db.php';
$c=new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
$r=$c->query('SELECT DISTINCT category FROM registrations');
while($row=$r->fetch_assoc()) echo $row['category']."\n";

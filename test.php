<?php
$c=new mysqli('localhost','ilitmysport_admin','CSSsixs@123','ilitmysport_sportdb');
$r=$c->query('SELECT DISTINCT category FROM registrations');
while($row=$r->fetch_assoc()) echo $row['category']."\n";

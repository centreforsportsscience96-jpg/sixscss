<?php
require_once __DIR__ . '/project_bootstrap.php';
$pdo = project_module_pdo();
$stmt = $pdo->query("SELECT * FROM athlete_testing_results LIMIT 5");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

$stmt = $pdo->query("SELECT COUNT(*) FROM athlete_testing_results");
echo "Total rows: " . $stmt->fetchColumn() . "\n";

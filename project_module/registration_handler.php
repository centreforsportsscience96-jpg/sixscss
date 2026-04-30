<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

$pdo = project_module_pdo();

try {
    $projectId = (int) ($_POST['project_id'] ?? 0);
    $subgroupId = (int) ($_POST['subgroup_id'] ?? 0);
    $athleteName = trim((string) ($_POST['athlete_name'] ?? ''));
    $meta = $_POST['meta'] ?? [];

    // If athlete_name is empty, try to find it in the meta array (e.g. if the user used a custom 'Athlete name' parameter)
    if ($athleteName === '') {
        foreach ($meta as $key => $val) {
            if (str_contains(strtolower($key), 'name')) {
                $athleteName = trim((string) $val);
                break;
            }
        }
    }

    if ($projectId <= 0 || $subgroupId <= 0 || $athleteName === '') {
        project_module_json(['ok' => false, 'message' => 'Athlete Name and Group are required.'], 422);
    }

    // Verify project and subgroup exist and are linked
    $stmt = $pdo->prepare('SELECT 1 FROM project_subgroups WHERE id = :sid AND project_id = :pid');
    $stmt->execute(['sid' => $subgroupId, 'pid' => $projectId]);
    if (!$stmt->fetch()) {
        project_module_json(['ok' => false, 'message' => 'Invalid group selected for this project.'], 422);
    }

    // 1. Fetch Project Name for Prefix
    $stmt = $pdo->prepare("SELECT project_name FROM projects WHERE id = ?");
    $stmt->execute([$projectId]);
    $projectName = (string) ($stmt->fetchColumn() ?: 'PJ');

    // 2. Generate Prefix (e.g. "Wednesday's Creation" -> "WC")
    $words = preg_split('/\s+/', trim($projectName));
    if (count($words) >= 2) {
        $prefix = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
    } else {
        $prefix = strtoupper(substr($projectName, 0, 2));
    }
    if (strlen($prefix) < 2)
        $prefix = str_pad($prefix, 2, 'X');

    // 3. Find Next Sequence Number
    $idCode = '';
    $sequence = 1;
    $foundUnique = false;

    // Try until we find a unique ID (handling potential race conditions)
    while (!$foundUnique) {
        $idCode = $prefix . '-' . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
        $check = $pdo->prepare("SELECT COUNT(*) FROM athlete_status WHERE project_id = ? AND athlete_id_code = ?");
        $check->execute([$projectId, $idCode]);
        if ((int) $check->fetchColumn() === 0) {
            $foundUnique = true;
        } else {
            $sequence++;
        }
    }

    // Save into athlete_status
    $stmt = $pdo->prepare(
        'INSERT INTO athlete_status (project_id, subgroup_id, athlete_name, status_flag, captured_payload, athlete_id_code)
         VALUES (:pid, :sid, :name, :status, :payload, :id_code)'
    );
    $stmt->execute([
        'pid' => $projectId,
        'sid' => $subgroupId,
        'name' => $athleteName,
        'status' => 'Complete', // Assume registered athletes are 'Complete' for this flow
        'payload' => json_encode($meta),
        'id_code' => $idCode
    ]);

    project_module_json(['ok' => true, 'message' => 'Athlete Registered.']);

} catch (Throwable $e) {
    project_module_json(['ok' => false, 'message' => 'Server Error: ' . $e->getMessage()], 500);
}

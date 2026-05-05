<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

$pdo = project_module_pdo();

try {
    $projectId = (int) ($_POST['project_id'] ?? 0);
    $subgroupId = (int) ($_POST['subgroup_id'] ?? 0);
    $athleteName = trim((string) ($_POST['athlete_name'] ?? ''));
    $meta = $_POST['meta'] ?? [];

    // Fallback for athleteName: Check meta for common keys, or use a default
    if ($athleteName === '') {
        $nameKeys = ['email', 'phone_no', 'phone', 'athlete_name', 'name', 'full_name'];
        foreach ($nameKeys as $nk) {
            if (!empty($meta[$nk])) {
                $athleteName = trim((string) $meta[$nk]);
                break;
            }
        }
        if ($athleteName === '') {
            $athleteName = 'Registered Athlete ' . date('Ymd-His');
        }
    }

    if ($projectId <= 0) {
        project_module_json(['ok' => false, 'message' => 'Invalid Project ID.'], 422);
    }

    // If subgroupId is missing, try to find the first level 3 subgroup, or level 1, or level 2
    if ($subgroupId <= 0) {
        $stmt = $pdo->prepare('SELECT id FROM project_subgroups WHERE project_id = :pid ORDER BY subgroup_level DESC, id ASC LIMIT 1');
        $stmt->execute(['pid' => $projectId]);
        $subgroupId = (int) ($stmt->fetchColumn() ?: 0);
    }

    if ($subgroupId <= 0) {
        project_module_json(['ok' => false, 'message' => 'No registration groups found for this project.'], 422);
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

    $locationId = (int) ($_POST['location_id'] ?? 0);
    $sportId = (int) ($_POST['sport_id'] ?? 0);

    // Save into athlete_status
    $stmt = $pdo->prepare(
        'INSERT INTO athlete_status (project_id, subgroup_id, location_id, sport_id, athlete_name, status_flag, captured_payload, athlete_id_code)
         VALUES (:pid, :sid, :lid, :sport_id, :name, :status, :payload, :id_code)'
    );
    $stmt->execute([
        'pid' => $projectId,
        'sid' => $subgroupId,
        'lid' => $locationId > 0 ? $locationId : null,
        'sport_id' => $sportId > 0 ? $sportId : null,
        'name' => $athleteName,
        'status' => 'Complete',
        'payload' => json_encode($meta),
        'id_code' => $idCode
    ]);

    project_module_json(['ok' => true, 'message' => 'Athlete Registered.']);

} catch (Throwable $e) {
    project_module_json(['ok' => false, 'message' => 'Server Error: ' . $e->getMessage()], 500);
}

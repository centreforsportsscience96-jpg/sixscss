<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

$pdo = project_module_pdo();
$action = (string) ($_POST['action'] ?? '');
$currentUserId = project_module_user_id();

try {
    $subgroupId = (int) ($_POST['subgroup_id'] ?? 0);
    if ($subgroupId > 0) {
        $check = $pdo->prepare('SELECT 1 FROM project_subgroups WHERE id = :id');
        $check->execute(['id' => $subgroupId]);
        if (!$check->fetch()) {
            project_module_json(['ok' => false, 'message' => 'The project or feeder group has been deleted.'], 404);
        }
    }

    if ($action === 'save_athlete_data') {
        $athleteId = (int) ($_POST['athlete_id'] ?? 0);
        $subgroupId = (int) ($_POST['subgroup_id'] ?? 0);
        $data = $_POST['data'] ?? [];

        if ($athleteId <= 0 || $subgroupId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Missing required IDs.'], 422);
        }

        // Permission check: Is the user assigned to this subgroup?
        // Or is the user an admin/Lead?
        $isLead = project_module_subgroup_belongs_to_pl($pdo, $subgroupId, $currentUserId);
        $isAdmin = project_module_is_access_admin();

        $isAssigned = false;
        if (!$isLead && !$isAdmin) {
            $stmt = $pdo->prepare('SELECT 1 FROM project_staffing WHERE subgroup_id = :subgroup_id AND user_id = :user_id LIMIT 1');
            $stmt->execute(['subgroup_id' => $subgroupId, 'user_id' => $currentUserId]);
            $isAssigned = (bool) $stmt->fetchColumn();
        } else {
            $isAssigned = true;
        }

        if (!$isAssigned) {
            project_module_json(['ok' => false, 'message' => 'Permission error: You are not assigned to this project group.'], 403);
        }

        // Prepare metadata
        $payload = [
            'data' => $data,
            'metadata' => [
                'enteredBy' => $currentUserId,
                'timestamp' => date('Y-m-d H:i:s'),
                'source' => 'project_module_specialist'
            ]
        ];

        // Update athlete_status
        $stmt = $pdo->prepare(
            "UPDATE athlete_status 
             SET captured_payload = :payload, 
                 status_flag = 'Complete' 
             WHERE id = :id AND subgroup_id = :subgroup_id"
        );
        $stmt->execute([
            'payload' => json_encode($payload),
            'id' => $athleteId,
            'subgroup_id' => $subgroupId
        ]);

        project_module_json(['ok' => true, 'message' => 'Data saved successfully.']);
    }

    project_module_json(['ok' => false, 'message' => 'Invalid action.'], 400);

} catch (Throwable $e) {
    project_module_json(['ok' => false, 'message' => $e->getMessage()], 500);
}

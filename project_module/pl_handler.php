<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

$pdo = project_module_pdo();
project_module_ensure_schema($pdo);
project_module_require_pl($pdo);

$action = (string) ($_POST['action'] ?? '');
$currentUserId = project_module_user_id();

try {
    $projectId = (int) ($_POST['project_id'] ?? 0);
    $subgroupId = (int) ($_POST['subgroup_id'] ?? 0);

    if ($projectId > 0) {
        $check = $pdo->prepare('SELECT 1 FROM projects WHERE id = :id');
        $check->execute(['id' => $projectId]);
        if (!$check->fetch()) {
            project_module_json(['ok' => false, 'message' => 'This project has been deleted or is no longer available.'], 404);
        }
    }

    if ($subgroupId > 0) {
        $check = $pdo->prepare('SELECT 1 FROM project_subgroups WHERE id = :id');
        $check->execute(['id' => $subgroupId]);
        if (!$check->fetch()) {
            project_module_json(['ok' => false, 'message' => 'The selected subgroup / feeder has been deleted.'], 404);
        }
    }

    if ($action === 'add_testing_parameter') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $parameterLabel = trim((string) ($_POST['parameter_label'] ?? ''));
        $parameterType = trim((string) ($_POST['parameter_type'] ?? 'number'));
        $parameterKey = trim((string) ($_POST['parameter_key'] ?? ''));

        if ($parameterKey === '' && $parameterLabel !== '') {
            $parameterKey = project_module_slug($parameterLabel);
        }

        if ($projectId <= 0 || $parameterKey === '' || $parameterLabel === '') {
            project_module_json(['ok' => false, 'message' => 'Project and parameter label are required.'], 422);
        }
        if (!project_module_is_access_admin() && !project_module_project_belongs_to_pl($pdo, $projectId, $currentUserId)) {
            project_module_json(['ok' => false, 'message' => 'You can only edit projects assigned to you as PL.'], 403);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO project_testing_parameters (project_id, parameter_key, parameter_label, parameter_type, created_by_user_id)
             VALUES (:project_id, :parameter_key, :parameter_label, :parameter_type, :created_by_user_id)'
        );
        $stmt->execute([
            'project_id' => $projectId,
            'parameter_key' => $parameterKey,
            'parameter_label' => $parameterLabel,
            'parameter_type' => $parameterType,
            'created_by_user_id' => $currentUserId,
        ]);

        project_module_json(['ok' => true, 'message' => 'Testing parameter added.']);
    }

    if ($action === 'assign_staff') {
        $subgroupId = (int) ($_POST['subgroup_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        $staffingRole = trim((string) ($_POST['staffing_role'] ?? ''));

        if ($subgroupId <= 0 || $userId <= 0 || $staffingRole === '') {
            project_module_json(['ok' => false, 'message' => 'Feeder subgroup, user, and staffing role are required.'], 422);
        }
        if (!project_module_is_access_admin() && !project_module_subgroup_belongs_to_pl($pdo, $subgroupId, $currentUserId)) {
            project_module_json(['ok' => false, 'message' => 'You can only assign staff inside your own feeder groups.'], 403);
        }

        $levelStmt = $pdo->prepare('SELECT subgroup_level FROM project_subgroups WHERE id = :id');
        $levelStmt->execute(['id' => $subgroupId]);
        $level = (int) ($levelStmt->fetchColumn() ?: 0);
        if ($level !== 3) {
            project_module_json(['ok' => false, 'message' => 'Staff allocation is only allowed on 3rd-level feeder groups.'], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO project_staffing (subgroup_id, user_id, staffing_role, assigned_by_user_id)
             VALUES (:subgroup_id, :user_id, :staffing_role, :assigned_by_user_id)
             ON DUPLICATE KEY UPDATE staffing_role = VALUES(staffing_role), assigned_by_user_id = VALUES(assigned_by_user_id), assigned_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            'subgroup_id' => $subgroupId,
            'user_id' => $userId,
            'staffing_role' => $staffingRole,
            'assigned_by_user_id' => $currentUserId,
        ]);

        project_module_json(['ok' => true, 'message' => 'Staff assigned to feeder subgroup.']);
    }

    if ($action === 'sign_off_project') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project is required.'], 422);
        }
        if (!project_module_is_access_admin() && !project_module_project_belongs_to_pl($pdo, $projectId, $currentUserId)) {
            project_module_json(['ok' => false, 'message' => 'You can only sign off your own projects.'], 403);
        }

        $stmt = $pdo->prepare(
            "UPDATE projects
             SET signoff_status = 'Completed',
                 signed_off_by_user_id = :signed_off_by_user_id,
                 signed_off_at = NOW()
             WHERE id = :project_id"
        );
        $stmt->execute([
            'signed_off_by_user_id' => $currentUserId,
            'project_id' => $projectId,
        ]);

        project_module_json(['ok' => true, 'message' => 'Project signed off successfully.']);
    }

    project_module_json(['ok' => false, 'message' => 'Invalid action.'], 400);
} catch (Throwable $e) {
    project_module_json(['ok' => false, 'message' => $e->getMessage()], 500);
}

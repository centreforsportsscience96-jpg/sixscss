<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

$pdo = project_module_pdo();
project_module_ensure_schema($pdo);
project_module_require_pm($pdo);

$action = (string) ($_POST['action'] ?? '');
$currentUserId = project_module_user_id();

try {
    $projectId = (int) ($_POST['project_id'] ?? 0);
    if ($projectId > 0 && $action !== 'create_project') {
        $check = $pdo->prepare('SELECT 1 FROM projects WHERE id = :id');
        $check->execute(['id' => $projectId]);
        if (!$check->fetch()) {
            project_module_json(['ok' => false, 'message' => 'This project has been deleted or is no longer available.'], 404);
        }
    }

    if ($action === 'create_project') {
        $projectName = trim((string) ($_POST['project_name'] ?? ''));
        $projectCode = trim((string) ($_POST['project_code'] ?? ''));
        $specialistBudget = max(0, (int) ($_POST['specialist_budget'] ?? 0));
        $internBudget = max(0, (int) ($_POST['intern_budget'] ?? 0));

        if ($projectName === '' || $projectCode === '') {
            project_module_json(['ok' => false, 'message' => 'Project name and code are required.'], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO projects
             (project_name, project_code, project_lead_user_id, specialist_budget, intern_budget, created_by_user_id)
             VALUES (:project_name, :project_code, :project_lead_user_id, :specialist_budget, :intern_budget, :created_by_user_id)'
        );
        $stmt->bindValue(':project_name', $projectName, PDO::PARAM_STR);
        $stmt->bindValue(':project_code', $projectCode, PDO::PARAM_STR);
        $stmt->bindValue(':project_lead_user_id', null, PDO::PARAM_NULL);
        $stmt->bindValue(':specialist_budget', $specialistBudget, PDO::PARAM_INT);
        $stmt->bindValue(':intern_budget', $internBudget, PDO::PARAM_INT);
        $stmt->bindValue(':created_by_user_id', $currentUserId, PDO::PARAM_INT);
        $stmt->execute();
        $projectId = (int) $pdo->lastInsertId();
        project_module_sync_project_compat_table($pdo, $projectId);

        project_module_json(['ok' => true, 'message' => 'Project created successfully.']);
    }

    if ($action === 'assign_project_lead') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $projectLeadUserId = (int) ($_POST['project_lead_user_id'] ?? 0);
        if ($projectId <= 0 || $projectLeadUserId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project and Project Lead are required.'], 422);
        }

        $stmt = $pdo->prepare('UPDATE projects SET project_lead_user_id = :project_lead_user_id WHERE id = :project_id');
        $stmt->execute([
            'project_lead_user_id' => $projectLeadUserId,
            'project_id' => $projectId,
        ]);
        project_module_sync_project_compat_table($pdo, $projectId);

        project_module_upsert_role($pdo, $projectLeadUserId, 'PL', $currentUserId);
        project_module_json(['ok' => true, 'message' => 'Project Lead assigned successfully.']);
    }

    if ($action === 'save_project_parameter') {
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
        if (!in_array($parameterType, ['text', 'number', 'select'], true)) {
            project_module_json(['ok' => false, 'message' => 'Invalid parameter type selected.'], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO project_testing_parameters (project_id, parameter_key, parameter_label, parameter_type, created_by_user_id)
             VALUES (:project_id, :parameter_key, :parameter_label, :parameter_type, :created_by_user_id)
             ON DUPLICATE KEY UPDATE
                 parameter_label = VALUES(parameter_label),
                 parameter_type = VALUES(parameter_type),
                 created_by_user_id = VALUES(created_by_user_id)'
        );
        $stmt->execute([
            'project_id' => $projectId,
            'parameter_key' => $parameterKey,
            'parameter_label' => $parameterLabel,
            'parameter_type' => $parameterType,
            'created_by_user_id' => $currentUserId,
        ]);

        project_module_json(['ok' => true, 'message' => 'Testing parameter saved.']);
    }

    if ($action === 'save_project_parameters_batch') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $labels = $_POST['parameter_label'] ?? [];
        $types = $_POST['parameter_type'] ?? [];

        if ($projectId <= 0 || empty($labels)) {
            project_module_json(['ok' => false, 'message' => 'Project and at least one parameter are required.'], 422);
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO project_testing_parameters (project_id, parameter_key, parameter_label, parameter_type, created_by_user_id)
                 VALUES (:project_id, :parameter_key, :parameter_label, :parameter_type, :created_by_user_id)
                 ON DUPLICATE KEY UPDATE parameter_label = VALUES(parameter_label), parameter_type = VALUES(parameter_type)'
            );

            foreach ($labels as $i => $label) {
                $label = trim((string) $label);
                if ($label === '')
                    continue;

                $type = trim((string) ($types[$i] ?? 'number'));
                $key = project_module_slug($label);

                $stmt->execute([
                    'project_id' => $projectId,
                    'parameter_key' => $key,
                    'parameter_label' => $label,
                    'parameter_type' => $type,
                    'created_by_user_id' => $currentUserId,
                ]);
            }
            $pdo->commit();
            project_module_json(['ok' => true, 'message' => 'Testing parameters saved successfully.']);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    if ($action === 'delete_project_parameter') {
        $parameterId = (int) ($_POST['parameter_id'] ?? 0);
        if ($parameterId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Parameter is required for deletion.'], 422);
        }

        $stmt = $pdo->prepare('DELETE FROM project_testing_parameters WHERE id = :id');
        $stmt->execute(['id' => $parameterId]);

        project_module_json(['ok' => true, 'message' => 'Parameter removed successfully.']);
    }

    if ($action === 'publish_project_to_lead') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project is required to publish to the lead.'], 422);
        }

        $stmt = $pdo->prepare('SELECT project_lead_user_id FROM projects WHERE id = :project_id LIMIT 1');
        $stmt->execute(['project_id' => $projectId]);
        $leadUserId = (int) ($stmt->fetchColumn() ?: 0);
        if ($leadUserId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Assign a Project Lead before publishing.'], 422);
        }

        project_module_upsert_role($pdo, $leadUserId, 'PL', $currentUserId);
        project_module_json(['ok' => true, 'message' => 'Project published to the assigned lead successfully.']);
    }

    if ($action === 'update_project_budget') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $specialistBudget = max(0, (int) ($_POST['specialist_budget'] ?? 0));
        $internBudget = max(0, (int) ($_POST['intern_budget'] ?? 0));

        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project is required for budget planning.'], 422);
        }

        $stmt = $pdo->prepare(
            'UPDATE projects
             SET specialist_budget = :specialist_budget,
                 intern_budget = :intern_budget
             WHERE id = :project_id'
        );
        $stmt->execute([
            'specialist_budget' => $specialistBudget,
            'intern_budget' => $internBudget,
            'project_id' => $projectId,
        ]);
        project_module_sync_project_compat_table($pdo, $projectId);

        project_module_json(['ok' => true, 'message' => 'Resource budget updated successfully.']);
    }

    if ($action === 'save_subgroups_batch') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $levels = $_POST['subgroup_level'] ?? [];
        $names = $_POST['subgroup_name'] ?? [];
        $parentRefs = $_POST['parent_ref'] ?? [];

        if ($projectId <= 0 || !is_array($levels) || !is_array($names)) {
            project_module_json(['ok' => false, 'message' => 'Project and subgroup rows are required.'], 422);
        }

        $rows = [];
        $count = count($levels);
        for ($i = 0; $i < $count; $i++) {
            $level = (int) ($levels[$i] ?? 0);
            $name = trim((string) ($names[$i] ?? ''));
            $parentRefRaw = trim((string) ($parentRefs[$i] ?? ''));

            if ($name === '' || $level < 1 || $level > 3) {
                continue;
            }

            $rows[] = [
                'original_index' => $i,
                'level' => $level,
                'name' => $name,
                'parent_ref' => $parentRefRaw,
            ];
        }

        if (!$rows) {
            project_module_json(['ok' => false, 'message' => 'Add at least one valid hierarchy row before saving.'], 422);
        }

        $pdo->beginTransaction();
        $insertedRows = [];
        $levelStack = [];
        foreach ($rows as $row) {
            $level = (int) $row['level'];
            $name = (string) $row['name'];
            $parentId = null;

            if ($level > 1) {
                $parentRefRaw = (string) $row['parent_ref'];
                if ($parentRefRaw !== '' && ctype_digit($parentRefRaw)) {
                    $refIndex = (int) $parentRefRaw;
                    if (isset($insertedRows[$refIndex])) {
                        $parentMeta = $insertedRows[$refIndex];
                        if ((int) $parentMeta['level'] !== ($level - 1)) {
                            throw new RuntimeException('Parent hierarchy mismatch detected.');
                        }
                        $parentId = (int) $parentMeta['id'];
                    }
                }

                if ($parentId === null && isset($levelStack[$level - 1])) {
                    $parentId = (int) $levelStack[$level - 1]['id'];
                }

                if ($parentId === null || $parentId <= 0) {
                    $parentLabel = $level === 2 ? 'School' : 'Location';
                    throw new RuntimeException('Please add a parent ' . $parentLabel . ' row before saving level ' . $level . '.');
                }
            }

            $stmt = $pdo->prepare(
                'INSERT INTO project_subgroups (project_id, parent_id, subgroup_level, subgroup_name, is_feeder_level)
                 VALUES (:project_id, :parent_id, :subgroup_level, :subgroup_name, :is_feeder_level)'
            );
            $stmt->bindValue(':project_id', $projectId, PDO::PARAM_INT);
            $stmt->bindValue(':parent_id', $parentId, $parentId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':subgroup_level', $level, PDO::PARAM_INT);
            $stmt->bindValue(':subgroup_name', $name, PDO::PARAM_STR);
            $stmt->bindValue(':is_feeder_level', $level === 3 ? 1 : 0, PDO::PARAM_INT);
            $stmt->execute();

            $newId = (int) $pdo->lastInsertId();
            $insertedRows[(int) $row['original_index']] = [
                'id' => $newId,
                'level' => $level,
            ];
            $levelStack[$level] = [
                'id' => $newId,
                'level' => $level,
            ];

            for ($clearLevel = $level + 1; $clearLevel <= 3; $clearLevel++) {
                unset($levelStack[$clearLevel]);
            }
        }
        $pdo->commit();
        project_module_json(['ok' => true, 'message' => 'Subgroups saved successfully.']);
    }

    project_module_json(['ok' => false, 'message' => 'Invalid action.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    project_module_json(['ok' => false, 'message' => $e->getMessage()], 500);
}

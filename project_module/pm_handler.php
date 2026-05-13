<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

$pdo = project_module_pdo();
project_module_ensure_schema($pdo);
project_module_require_pm($pdo);

$action = (string) ($_REQUEST['action'] ?? '');
$currentUserId = project_module_user_id();

try {
    $projectId = (int) ($_REQUEST['project_id'] ?? 0);
    if ($projectId > 0 && $action !== 'create_project' && $action !== 'get_project_structure' && $action !== 'get_structure_mapping') {
        $check = $pdo->prepare('SELECT 1 FROM projects WHERE id = :id');
        $check->execute(['id' => $projectId]);
        if (!$check->fetch()) {
            project_module_json(['ok' => false, 'message' => 'This project has been deleted or is no longer available.'], 404);
        }
    }

    if ($action === 'get_project_structure') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }
        $stmt = $pdo->prepare(
            'SELECT id, subgroup_name as name, subgroup_level as level, parent_id
             FROM project_subgroups
             WHERE project_id = :pid
             ORDER BY subgroup_level ASC, subgroup_name ASC'
        );
        $stmt->execute(['pid' => $projectId]);
        project_module_json(['ok' => true, 'structure' => $stmt->fetchAll() ?: []]);
    }

    // Structure Builder-only: JSON-driven hierarchy mapping loader.
    // This lets Structure Builder re-hydrate the exact saved row order.
    if ($action === 'get_structure_mapping') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }

        $stmt = $pdo->prepare(
            'SELECT id, project_id, location_id, sport_id, structure_json, created_by, created_at
             FROM project_structure_mappings
             WHERE project_id = :pid AND location_id IS NULL AND sport_id IS NULL
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute(['pid' => $projectId]);
        $mapping = $stmt->fetch();

        if ($mapping && isset($mapping['structure_json'])) {
            $decoded = json_decode((string) $mapping['structure_json'], true);
            $rows = is_array($decoded['rows'] ?? null) ? $decoded['rows'] : [];

            $flat = [];
            $idByRowIndex = [];
            foreach ($rows as $idx => $row) {
                $id = $idx + 1;
                $idByRowIndex[$idx] = $id;
                $flat[] = [
                    'id' => $id,
                    'name' => (string) ($row['name'] ?? ''),
                    'level' => (int) ($row['level'] ?? 1),
                    'parent_id' => null,
                ];
            }
            foreach ($rows as $idx => $row) {
                $parentRef = $row['parent_ref'] ?? null;
                if ($parentRef !== null && $parentRef !== '' && ctype_digit((string) $parentRef)) {
                    $pIdx = (int) $parentRef;
                    if (isset($idByRowIndex[$pIdx])) {
                        $flat[$idx]['parent_id'] = $idByRowIndex[$pIdx];
                    }
                }
            }

            project_module_json([
                'ok' => true,
                'mapping' => $mapping,
                'structure' => $flat,
            ]);
        }

        // Fallback: return existing project_subgroups for older projects.
        $stmt = $pdo->prepare(
            'SELECT id, subgroup_name as name, subgroup_level as level, parent_id
             FROM project_subgroups
             WHERE project_id = :pid
             ORDER BY subgroup_level ASC, subgroup_name ASC'
        );
        $stmt->execute(['pid' => $projectId]);
        project_module_json(['ok' => true, 'mapping' => null, 'structure' => $stmt->fetchAll() ?: []]);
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
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }

        $levels = $_POST['subgroup_level'] ?? [];
        $names = $_POST['subgroup_name'] ?? [];
        $parentRefs = $_POST['parent_ref'] ?? [];

        if (!$names) {
            project_module_json(['ok' => false, 'message' => 'No structure data received.'], 400);
        }

        $pdo->beginTransaction();
        try {
            // Structure type is optional in PM UI; default to the current project setting or 'school'.
            $type = trim((string) ($_POST['structure_type'] ?? ''));
            if (!in_array($type, ['school', 'organization'], true)) {
                $stmt = $pdo->prepare('SELECT structure_type FROM projects WHERE id = :id');
                $stmt->execute(['id' => $projectId]);
                $type = (string) ($stmt->fetchColumn() ?: 'school');
            } else {
                $upd = $pdo->prepare('UPDATE projects SET structure_type = :type WHERE id = :id');
                $upd->execute(['type' => $type, 'id' => $projectId]);
            }

            // Build normalized row set from UI without enforcing parent requirements.
            $rows = [];
            foreach ((array) $names as $idx => $name) {
                $name = trim((string) $name);
                if ($name === '') {
                    continue;
                }
                $level = (int) ($levels[$idx] ?? 1);
                if ($level < 1) $level = 1;
                if ($level > 3) $level = 3;
                $rows[] = [
                    'i' => (int) $idx,
                    'level' => $level,
                    'name' => $name,
                    'parent_ref' => trim((string) ($parentRefs[$idx] ?? '')),
                ];
            }

            $structureJson = json_encode([
                'version' => 1,
                'structure_type' => $type,
                'rows' => array_values(array_map(static function (array $r): array {
                    return [
                        'level' => (int) $r['level'],
                        'name' => (string) $r['name'],
                        'parent_ref' => $r['parent_ref'] === '' ? null : (string) $r['parent_ref'],
                    ];
                }, $rows)),
            ], JSON_UNESCAPED_UNICODE);

            // Upsert behavior for NULL/NULL context: delete then insert.
            $pdo->prepare('DELETE FROM project_structure_mappings WHERE project_id = :pid AND location_id IS NULL AND sport_id IS NULL')
                ->execute(['pid' => $projectId]);
            $insMap = $pdo->prepare(
                'INSERT INTO project_structure_mappings (project_id, location_id, sport_id, structure_json, created_by)
                 VALUES (:pid, NULL, NULL, :json, :uid)'
            );
            $insMap->execute([
                'pid' => $projectId,
                'json' => $structureJson ?: '{}',
                'uid' => $currentUserId,
            ]);

            // Backward compatibility: rebuild project_subgroups (other tabs depend on it).
            $pdo->prepare('DELETE FROM project_subgroups WHERE project_id = :id')->execute(['id' => $projectId]);
            $stmt = $pdo->prepare(
                'INSERT INTO project_subgroups (project_id, parent_id, subgroup_level, subgroup_name, is_feeder_level)
                 VALUES (:pid, :parent, :level, :name, :is_feeder)'
            );

            $insertedIds = [];
            $lastByLevel = [];
            foreach ($rows as $r) {
                $level = (int) $r['level'];
                $name = (string) $r['name'];
                $isFeeder = ($level === 3 ? 1 : 0);

                $parentId = null;
                if ($level > 1) {
                    $parentRef = (string) $r['parent_ref'];
                    if ($parentRef !== '' && ctype_digit($parentRef) && isset($insertedIds[(int) $parentRef])) {
                        $parentId = (int) $insertedIds[(int) $parentRef];
                    } elseif (isset($lastByLevel[$level - 1])) {
                        $parentId = (int) $lastByLevel[$level - 1];
                    }
                }

                $stmt->execute([
                    'pid' => $projectId,
                    'parent' => $parentId,
                    'level' => $level,
                    'name' => $name,
                    'is_feeder' => $isFeeder,
                ]);
                $newId = (int) $pdo->lastInsertId();
                $insertedIds[(int) $r['i']] = $newId;
                $lastByLevel[$level] = $newId;

                for ($clear = $level + 1; $clear <= 3; $clear++) {
                    unset($lastByLevel[$clear]);
                }
            }

            $pdo->commit();
            project_module_sync_project_compat_table($pdo, $projectId);
            project_module_json(['ok' => true, 'message' => 'Structure saved successfully.']);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    project_module_json(['ok' => false, 'message' => 'Invalid action.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    project_module_json(['ok' => false, 'message' => $e->getMessage()], 500);
}

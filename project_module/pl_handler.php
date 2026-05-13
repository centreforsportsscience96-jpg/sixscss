<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

$pdo = project_module_pdo();
project_module_ensure_schema($pdo);
project_module_require_pl($pdo);

$action = (string) ($_REQUEST['action'] ?? '');
$currentUserId = project_module_user_id();

try {
    $projectId = (int) ($_REQUEST['project_id'] ?? 0);
    $subgroupId = (int) ($_REQUEST['subgroup_id'] ?? 0);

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

    if ($action === 'create_project') {
        $projectName = trim((string) ($_POST['project_name'] ?? ''));
        $projectCode = trim((string) ($_POST['project_code'] ?? ''));
        $specialistBudget = 0; // Managed via Resources tab
        $internBudget = 0;     // Managed via Resources tab

        if ($projectName === '' || $projectCode === '') {
            project_module_json(['ok' => false, 'message' => 'Project Name and Code are required.'], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO projects (project_name, project_code, specialist_budget, intern_budget, created_by_user_id, project_lead_user_id)
             VALUES (:name, :code, :specialist, :intern, :created_by, :lead)'
        );
        $stmt->execute([
            'name' => $projectName,
            'code' => $projectCode,
            'specialist' => $specialistBudget,
            'intern' => $internBudget,
            'created_by' => $currentUserId,
            'lead' => $currentUserId, // Automatically assign creator as lead
        ]);

        $newProjectId = (int) $pdo->lastInsertId();
        // Also grant PL role in project_roles table
        project_module_set_role_active($pdo, $currentUserId, 'PL', 1, $currentUserId);
        project_module_sync_project_compat_table($pdo, $newProjectId);

        project_module_json(['ok' => true, 'message' => 'Project created successfully. You are assigned as the Lead.']);
    }

    if ($action === 'save_subgroups_batch') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }

        $levels = $_POST['subgroup_level'] ?? [];
        $names = $_POST['subgroup_name'] ?? [];
        $parentRefs = $_POST['parent_ref'] ?? []; // Future enhancement for deeper nesting

        if (!$names) {
            project_module_json(['ok' => false, 'message' => 'No structure data received.'], 400);
        }

        $pdo->beginTransaction();
        try {
            // Update structure type for the project
            $type = trim((string) ($_POST['structure_type'] ?? 'school'));
            if (in_array($type, ['school', 'organization'], true)) {
                $upd = $pdo->prepare('UPDATE projects SET structure_type = :type WHERE id = :id');
                $upd->execute(['type' => $type, 'id' => $projectId]);
            }

            // Build normalized row set from UI without enforcing parent requirements.
            // Mandatory rule: NEVER block saving due to missing location/sport (or missing parent rows).
            $rows = [];
            foreach ($names as $idx => $name) {
                $name = trim((string) $name);
                if ($name === '') {
                    continue;
                }
                $level = (int) ($levels[$idx] ?? 1);
                if ($level < 1)
                    $level = 1;
                if ($level > 3)
                    $level = 3;
                $rows[] = [
                    'i' => (int) $idx,
                    'level' => $level,
                    'name' => $name,
                    'parent_ref' => trim((string) ($parentRefs[$idx] ?? '')),
                ];
            }

            // JSON source of truth (default context: project-only mapping with NULL location/sport).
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

            // Upsert behavior for NULL/NULL context: delete then insert (UNIQUE with NULLs is unreliable in MySQL).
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

            // Backward compatibility: rebuild project_subgroups (other modules still depend on it).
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
                    // If still null, we accept it (optional hierarchy).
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
            project_module_json(['ok' => true, 'message' => 'Structure saved. Check the overview for the updated hierarchy.']);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    if ($action === 'update_project_budget') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $specialistBudget = (int) ($_POST['specialist_budget'] ?? 0);
        $internBudget = (int) ($_POST['intern_budget'] ?? 0);
        $specialistIds = $_POST['specialist_ids'] ?? [];

        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE projects SET specialist_budget = :s, intern_budget = :i WHERE id = :id');
            $stmt->execute(['s' => $specialistBudget, 'i' => $internBudget, 'id' => $projectId]);

            // Sync project-level specialists
            // Remove existing project-level assignments
            $pdo->prepare('DELETE FROM project_staffing WHERE project_id = :pid AND subgroup_id IS NULL')
                ->execute(['pid' => $projectId]);

            if (is_array($specialistIds)) {
                $ins = $pdo->prepare('INSERT INTO project_staffing (project_id, subgroup_id, user_id, staffing_role, assigned_by_user_id) VALUES (:pid, NULL, :uid, "Specialist", :by)');
                foreach ($specialistIds as $uid) {
                    $uid = (int) $uid;
                    if ($uid > 0) {
                        $ins->execute(['pid' => $projectId, 'uid' => $uid, 'by' => $currentUserId]);
                    }
                }
            }

            $pdo->commit();
            project_module_sync_project_compat_table($pdo, $projectId);
            project_module_json(['ok' => true, 'message' => 'Resources and staff budget updated.']);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    if ($action === 'get_project_resources') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }

        $stmt = $pdo->prepare("SELECT specialist_budget, intern_budget FROM projects WHERE id = :pid");
        $stmt->execute(['pid' => $projectId]);
        $budget = $stmt->fetch();

        $stmt = $pdo->prepare("SELECT user_id FROM project_staffing WHERE project_id = :pid AND subgroup_id IS NULL AND staffing_role = 'Specialist'");
        $stmt->execute(['pid' => $projectId]);
        $specialists = $stmt->fetchAll(PDO::FETCH_COLUMN);

        project_module_json([
            'ok' => true,
            'specialist_budget' => (int) ($budget['specialist_budget'] ?? 0),
            'intern_budget' => (int) ($budget['intern_budget'] ?? 0),
            'specialist_ids' => $specialists ?: []
        ]);
    }

    if ($action === 'add_testing_parameter') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $parameterLabel = trim((string) ($_POST['parameter_label'] ?? ''));
        $parameterType = trim((string) ($_POST['parameter_type'] ?? 'number'));
        $parameterPurpose = trim((string) ($_POST['parameter_purpose'] ?? 'Testing'));
        $isRequired = (int) ($_POST['is_required'] ?? 0);
        $parameterKey = project_module_slug($parameterLabel);

        if ($projectId <= 0 || $parameterLabel === '') {
            project_module_json(['ok' => false, 'message' => 'Project and parameter label are required.'], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO project_testing_parameters (project_id, parameter_key, parameter_label, parameter_type, parameter_purpose, is_required, created_by_user_id)
             VALUES (:project_id, :parameter_key, :parameter_label, :parameter_type, :parameter_purpose, :is_required, :created_by_user_id)
             ON DUPLICATE KEY UPDATE parameter_label = VALUES(parameter_label), parameter_type = VALUES(parameter_type), parameter_purpose = VALUES(parameter_purpose), is_required = VALUES(is_required)'
        );
        $stmt->execute([
            'project_id' => $projectId,
            'parameter_key' => $parameterKey,
            'parameter_label' => $parameterLabel,
            'parameter_type' => $parameterType,
            'parameter_purpose' => $parameterPurpose,
            'is_required' => $isRequired,
            'created_by_user_id' => $currentUserId,
        ]);

        project_module_json(['ok' => true, 'message' => 'Parameter added successfully.']);
    }

    if ($action === 'save_registration_config' || $action === 'save_config') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $paramsJson = $_POST['params_json'] ?? '[]';
        $params = json_decode($paramsJson, true);

        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }

        if (!is_array($params)) {
            project_module_json(['ok' => false, 'message' => 'Invalid parameter configuration.'], 400);
        }

        $pdo->beginTransaction();
        try {
            // Perform a full sync for the project's parameters
            $pdo->prepare("DELETE FROM project_testing_parameters WHERE project_id = :pid")
                ->execute(['pid' => $projectId]);

            $stmt = $pdo->prepare(
                "INSERT INTO project_testing_parameters (project_id, parameter_key, parameter_label, parameter_type, parameter_purpose, test_name, is_required, created_by_user_id)
                 VALUES (:pid, :key, :label, :type, :purpose, :test, :req, :uid)"
            );

            foreach ($params as $p) {
                $label = trim((string) ($p['label'] ?? $p['parameter_label'] ?? ''));
                if ($label === '')
                    continue;

                $purpose = in_array($p['purpose'] ?? '', ['Testing', 'Registration'], true) ? $p['purpose'] : 'Registration';
                $type = trim((string) ($p['type'] ?? $p['parameter_type'] ?? 'text'));
                $testName = $p['test'] ?? $p['test_name'] ?? null;
                $key = $p['key'] ?? $p['parameter_key'] ?? project_module_slug($label);

                $stmt->execute([
                    'pid' => $projectId,
                    'key' => $key,
                    'label' => $label,
                    'type' => $type,
                    'purpose' => $purpose,
                    'test' => $testName,
                    'req' => isset($p['required']) ? (int) $p['required'] : (isset($p['is_required']) ? (int) $p['is_required'] : 0),
                    'uid' => $currentUserId
                ]);
            }
            $pdo->commit();
            project_module_json(['ok' => true, 'message' => 'Project configuration saved successfully.']);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    if ($action === 'get_project_config') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }

        $stmt = $pdo->prepare("SELECT parameter_label as label, is_required as required, parameter_purpose as purpose, test_name as test FROM project_testing_parameters WHERE project_id = :pid");
        $stmt->execute(['pid' => $projectId]);
        $params = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $regList = project_module_get_registration_parameters();
        foreach ($params as &$p) {
            $p['required'] = (bool) $p['required'];
            $p['predefined'] = in_array($p['label'], $regList) || ($p['purpose'] === 'Testing' && !empty($p['test']));
        }

        project_module_json(['ok' => true, 'config' => $params]);
    }

    if ($action === 'update_parameter') {
        $parameterId = (int) ($_POST['parameter_id'] ?? 0);
        $parameterLabel = trim((string) ($_POST['parameter_label'] ?? ''));
        $parameterType = trim((string) ($_POST['parameter_type'] ?? 'number'));
        $parameterPurpose = trim((string) ($_POST['parameter_purpose'] ?? 'Testing'));
        $isRequired = (int) ($_POST['is_required'] ?? 0);

        if ($parameterId <= 0 || $parameterLabel === '') {
            project_module_json(['ok' => false, 'message' => 'Parameter ID and label are required.'], 422);
        }

        $stmt = $pdo->prepare(
            'UPDATE project_testing_parameters 
             SET parameter_label = :label, 
                 parameter_type = :type, 
                 parameter_purpose = :purpose, 
                 is_required = :required 
             WHERE id = :id'
        );
        $stmt->execute([
            'label' => $parameterLabel,
            'type' => $parameterType,
            'purpose' => $parameterPurpose,
            'required' => $isRequired,
            'id' => $parameterId
        ]);

        project_module_json(['ok' => true, 'message' => 'Parameter updated.']);
    }

    if ($action === 'delete_parameter') {
        $parameterId = (int) ($_POST['parameter_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM project_testing_parameters WHERE id = :id');
        $stmt->execute(['id' => $parameterId]);
        project_module_json(['ok' => true, 'message' => 'Parameter removed.']);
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

    if ($action === 'get_project_structure') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0)
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);

        // Fetch Locations (Level 2) and Sports (Level 3)
        $stmt = $pdo->prepare('SELECT id, subgroup_name as name, subgroup_level as level, parent_id FROM project_subgroups WHERE project_id = :pid ORDER BY subgroup_level ASC, subgroup_name ASC');
        $stmt->execute(['pid' => $projectId]);
        $subgroups = $stmt->fetchAll();

        project_module_json(['ok' => true, 'structure' => $subgroups]);
    }

    // Structure Builder-only: JSON-driven hierarchy mapping loader.
    // IMPORTANT: do not change get_project_structure; other tabs depend on it.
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

        // If mapping exists, return its JSON and also a derived flat structure for UI hydration.
        if ($mapping && isset($mapping['structure_json'])) {
            $decoded = json_decode((string) $mapping['structure_json'], true);
            $rows = is_array($decoded['rows'] ?? null) ? $decoded['rows'] : [];

            // Convert saved rows -> a flat list with synthetic ids and parent_id for existing JS renderer.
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

        // No mapping yet: fallback to current project_subgroups so existing projects still load.
        $stmt = $pdo->prepare(
            'SELECT id, subgroup_name as name, subgroup_level as level, parent_id
             FROM project_subgroups
             WHERE project_id = :pid
             ORDER BY subgroup_level ASC, subgroup_name ASC'
        );
        $stmt->execute(['pid' => $projectId]);
        $subgroups = $stmt->fetchAll();
        project_module_json(['ok' => true, 'mapping' => null, 'structure' => $subgroups ?: []]);
    }

    if ($action === 'save_parameter_mapping') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $locationIdRaw = (int) ($_POST['location_id'] ?? 0);
        $sportIdRaw = (int) ($_POST['sport_id'] ?? 0);
        $parameterIds = json_decode((string) ($_POST['parameter_ids'] ?? '[]'), true);
        $regMode = trim((string) ($_POST['registration_mode'] ?? 'global'));

        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project is required.'], 422);
        }

        // Optional context: treat 0 as NULL.
        $locationId = $locationIdRaw > 0 ? $locationIdRaw : null;
        $sportId = $sportIdRaw > 0 ? $sportIdRaw : null;

        // Ensure a single row per context (NULL-safe): delete then insert.
        $where = 'project_id = :pid';
        $params = ['pid' => $projectId];
        if ($locationId === null) {
            $where .= ' AND location_id IS NULL';
        } else {
            $where .= ' AND location_id = :lid';
            $params['lid'] = $locationId;
        }
        if ($sportId === null) {
            $where .= ' AND sport_id IS NULL';
        } else {
            $where .= ' AND sport_id = :sid';
            $params['sid'] = $sportId;
        }
        $pdo->prepare("DELETE FROM project_parameter_mappings WHERE $where")->execute($params);

        $stmt = $pdo->prepare(
            'INSERT INTO project_parameter_mappings (project_id, location_id, sport_id, parameter_ids, registration_mode)
             VALUES (:pid, :lid, :sid, :pids, :mode)'
        );
        $stmt->execute([
            'pid' => $projectId,
            'lid' => $locationId,
            'sid' => $sportId,
            'pids' => json_encode($parameterIds),
            'mode' => $regMode
        ]);

        // Auto-register parameters to the project's global list if they are new or updated
        $currentUserId = project_module_user_id();
        foreach ($parameterIds as $p) {
            $stmt = $pdo->prepare(
                'INSERT INTO project_testing_parameters (project_id, parameter_key, parameter_label, parameter_type, parameter_purpose, is_required, created_by_user_id)
                 VALUES (:pid, :key, :label, :type, :purpose, :req, :uid)
                 ON DUPLICATE KEY UPDATE parameter_label = VALUES(parameter_label), parameter_type = VALUES(parameter_type), parameter_purpose = VALUES(parameter_purpose), is_required = VALUES(is_required)'
            );
            $stmt->execute([
                'pid' => $projectId,
                'key' => $p['key'],
                'label' => $p['label'],
                'type' => $p['type'] ?? 'number',
                'purpose' => $p['purpose'] ?? 'Testing',
                'req' => ($p['required'] ?? false) ? 1 : 0,
                'uid' => $currentUserId
            ]);
        }

        project_module_json(['ok' => true, 'message' => 'Mapping saved successfully.']);
    }

    if ($action === 'get_parameter_mapping') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        $locationIdRaw = (int) ($_GET['location_id'] ?? 0);
        $sportIdRaw = (int) ($_GET['sport_id'] ?? 0);
        $locationId = $locationIdRaw > 0 ? $locationIdRaw : null;
        $sportId = $sportIdRaw > 0 ? $sportIdRaw : null;

        $where = 'project_id = :pid';
        $params = ['pid' => $projectId];
        if ($locationId === null) {
            $where .= ' AND location_id IS NULL';
        } else {
            $where .= ' AND location_id = :lid';
            $params['lid'] = $locationId;
        }
        if ($sportId === null) {
            $where .= ' AND sport_id IS NULL';
        } else {
            $where .= ' AND sport_id = :sid';
            $params['sid'] = $sportId;
        }

        $stmt = $pdo->prepare("SELECT * FROM project_parameter_mappings WHERE $where ORDER BY id DESC LIMIT 1");
        $stmt->execute($params);
        $mapping = $stmt->fetch();

        project_module_json(['ok' => true, 'mapping' => $mapping]);
    }

    // Returns the best matching mapping for a context, with fallbacks:
    // 1) project+location+sport
    // 2) project+location
    // 3) project+sport
    // 4) project-only
    if ($action === 'get_parameter_mapping_effective') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }
        $locationIdRaw = (int) ($_GET['location_id'] ?? 0);
        $sportIdRaw = (int) ($_GET['sport_id'] ?? 0);
        $locationId = $locationIdRaw > 0 ? $locationIdRaw : null;
        $sportId = $sportIdRaw > 0 ? $sportIdRaw : null;

        $candidates = [
            [$locationId, $sportId],
            [$locationId, null],
            [null, $sportId],
            [null, null],
        ];

        $mapping = null;
        foreach ($candidates as [$lid, $sid]) {
            $where = 'project_id = :pid';
            $params = ['pid' => $projectId];
            if ($lid === null) {
                $where .= ' AND location_id IS NULL';
            } else {
                $where .= ' AND location_id = :lid';
                $params['lid'] = $lid;
            }
            if ($sid === null) {
                $where .= ' AND sport_id IS NULL';
            } else {
                $where .= ' AND sport_id = :sid';
                $params['sid'] = $sid;
            }

            $stmt = $pdo->prepare("SELECT * FROM project_parameter_mappings WHERE $where ORDER BY id DESC LIMIT 1");
            $stmt->execute($params);
            $mapping = $stmt->fetch();
            if ($mapping) {
                break;
            }
        }

        project_module_json(['ok' => true, 'mapping' => $mapping]);
    }

    if ($action === 'get_mapped_athletes') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        $locationId = (int) ($_GET['location_id'] ?? 0);
        $sportId = (int) ($_GET['sport_id'] ?? 0);

        // Fetch athletes registered for this specific context
        $stmt = $pdo->prepare('SELECT id, athlete_name, athlete_id_code FROM athlete_status WHERE project_id = :pid AND location_id = :lid AND sport_id = :sid ORDER BY athlete_name ASC');
        $stmt->execute(['pid' => $projectId, 'lid' => $locationId, 'sid' => $sportId]);
        $athletes = $stmt->fetchAll();

        project_module_json(['ok' => true, 'athletes' => $athletes]);
    }

    if ($action === 'save_test_data') {
        $athleteId = (int) ($_POST['athlete_id'] ?? 0);
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $locationId = (int) ($_POST['location_id'] ?? 0);
        $sportId = (int) ($_POST['sport_id'] ?? 0);
        $testData = json_decode((string) ($_POST['test_data'] ?? '{}'), true);

        if ($athleteId <= 0 || $projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Athlete and Project are required.'], 422);
        }

        // Update the existing athlete record with captured payload (testing data)
        $stmt = $pdo->prepare(
            "UPDATE athlete_status 
             SET captured_payload = JSON_MERGE_PATCH(IFNULL(captured_payload, '{}'), :data),
                 status_flag = 'Complete',
                 captured_at = NOW()
             WHERE id = :id AND project_id = :pid"
        );
        $stmt->execute([
            'data' => json_encode($testData),
            'id' => $athleteId,
            'pid' => $projectId
        ]);

        project_module_json(['ok' => true, 'message' => 'Test data saved successfully.']);
    }

    // Data Entry (registered athletes) -------------------------------------------------
    if ($action === 'get_registered_athletes') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }
        $locationIdRaw = (int) ($_GET['location_id'] ?? 0);
        $sportIdRaw = (int) ($_GET['sport_id'] ?? 0);
        $locationId = $locationIdRaw > 0 ? $locationIdRaw : null;
        $sportId = $sportIdRaw > 0 ? $sportIdRaw : null;

        // IMPORTANT: master registration link may not carry location/sport.
        // If a context filter is selected, still include athletes with NULL context.
        $sql = "SELECT id, athlete_name, athlete_id_code, location_id, sport_id, subgroup_id, captured_at
                FROM athlete_status
                WHERE project_id = :pid";
        $params = ['pid' => $projectId];
        if ($locationId !== null) {
            $sql .= " AND (location_id = :lid OR location_id IS NULL)";
            $params['lid'] = $locationId;
        }
        if ($sportId !== null) {
            $sql .= " AND (sport_id = :sid OR sport_id IS NULL)";
            $params['sid'] = $sportId;
        }
        $sql .= " ORDER BY athlete_name ASC, id ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $athletes = $stmt->fetchAll() ?: [];

        project_module_json(['ok' => true, 'athletes' => $athletes]);
    }

    if ($action === 'search_registered_athletes') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($projectId <= 0 || $q === '') {
            project_module_json(['ok' => true, 'athletes' => []]);
        }
        $like = '%' . $q . '%';
        $stmt = $pdo->prepare(
            "SELECT id, athlete_name, athlete_id_code, location_id, sport_id, subgroup_id, captured_at
             FROM athlete_status
             WHERE project_id = :pid
               AND (athlete_id_code LIKE :q OR athlete_name LIKE :q)
             ORDER BY athlete_name ASC
             LIMIT 30"
        );
        $stmt->execute(['pid' => $projectId, 'q' => $like]);
        project_module_json(['ok' => true, 'athletes' => $stmt->fetchAll() ?: []]);
    }

    if ($action === 'get_athlete_registration') {
        $athleteId = (int) ($_GET['athlete_id'] ?? 0);
        if ($athleteId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Athlete ID required.'], 422);
        }
        $stmt = $pdo->prepare("SELECT * FROM athlete_status WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $athleteId]);
        $row = $stmt->fetch();
        if (!$row) {
            project_module_json(['ok' => false, 'message' => 'Athlete not found.'], 404);
        }
        project_module_json(['ok' => true, 'athlete' => $row]);
    }

    if ($action === 'get_athlete_testing_results') {
        $athleteId = (int) ($_GET['athlete_id'] ?? 0);
        if ($athleteId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Athlete ID required.'], 422);
        }
        $stmt = $pdo->prepare(
            "SELECT parameter_key, parameter_label, parameter_value, tested_at, tested_by
             FROM athlete_testing_results
             WHERE athlete_status_id = :aid"
        );
        $stmt->execute(['aid' => $athleteId]);
        $rows = $stmt->fetchAll() ?: [];
        project_module_json(['ok' => true, 'results' => $rows]);
    }

    if ($action === 'save_athlete_testing_results') {
        $athleteId = (int) ($_POST['athlete_id'] ?? 0);
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $locationIdRaw = (int) ($_POST['location_id'] ?? 0);
        $sportIdRaw = (int) ($_POST['sport_id'] ?? 0);
        $locationId = $locationIdRaw > 0 ? $locationIdRaw : null;
        $sportId = $sportIdRaw > 0 ? $sportIdRaw : null;
        $results = json_decode((string) ($_POST['results_json'] ?? '{}'), true);
        $labels = json_decode((string) ($_POST['labels_json'] ?? '{}'), true);
        $expectedCode = trim((string) ($_POST['expected_athlete_id_code'] ?? ''));

        if ($athleteId <= 0 || $projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Athlete and project are required.'], 422);
        }
        if (!is_array($results)) {
            project_module_json(['ok' => false, 'message' => 'Invalid results payload.'], 400);
        }

        // Resolve athlete_status and verify project ownership to prevent cross-athlete leakage
        $stmt = $pdo->prepare("SELECT athlete_id_code, project_id, athlete_name FROM athlete_status WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $athleteId]);
        $aRec = $stmt->fetch();
        if (!$aRec) {
            project_module_json(['ok' => false, 'message' => 'Athlete record not found.'], 404);
        }
        if ((int) $aRec['project_id'] !== $projectId) {
            project_module_json(['ok' => false, 'message' => 'Identity mismatch: Athlete does not belong to this project.'], 403);
        }
        $athleteProjectId = (string) ($aRec['athlete_id_code'] ?? '');

        if ($expectedCode !== '' && strcasecmp($expectedCode, (string) $athleteProjectId) !== 0) {
            project_module_json([
                'ok' => false,
                'message' => 'Safety check failed: athlete id/code does not match the selected record. Refresh Data Entry and select the athlete again.',
            ], 409);
        }

        $testedAt = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $ins = $pdo->prepare(
            "INSERT INTO athlete_testing_results
                (athlete_status_id, athlete_project_id, project_id, location_id, sport_id, parameter_key, parameter_label, parameter_value, tested_by, tested_at)
             VALUES
                (:aid, :apid, :pid, :lid, :sid, :pkey, :plabel, :pval, :by, :tat)
             ON DUPLICATE KEY UPDATE
                location_id = VALUES(location_id),
                sport_id = VALUES(sport_id),
                parameter_label = VALUES(parameter_label),
                parameter_value = VALUES(parameter_value),
                tested_by = VALUES(tested_by),
                tested_at = VALUES(tested_at)"
        );

        foreach ($results as $key => $val) {
            $pkey = trim((string) $key);
            if ($pkey === '')
                continue;
            $plabel = isset($labels[$pkey]) ? trim((string) $labels[$pkey]) : $pkey;
            $ins->execute([
                'aid' => $athleteId,
                'apid' => ($athleteProjectId !== '' ? $athleteProjectId : null),
                'pid' => $projectId,
                'lid' => $locationId,
                'sid' => $sportId,
                'pkey' => $pkey,
                'plabel' => $plabel,
                'pval' => ($val === '' ? null : (string) $val),
                'by' => $currentUserId,
                'tat' => $testedAt,
            ]);
        }

        // 3. Update Registration Details if provided
        $regUpdates = json_decode((string) ($_POST['registration_json'] ?? '{}'), true);
        if (is_array($regUpdates) && !empty($regUpdates)) {
            $stmtP = $pdo->prepare("SELECT captured_payload, athlete_name FROM athlete_status WHERE id = :id");
            $stmtP->execute(['id' => $athleteId]);
            $current = $stmtP->fetch(PDO::FETCH_ASSOC);

            if ($current) {
                $payload = json_decode((string) $current['captured_payload'], true) ?: [];
                $newName = $current['athlete_name'];

                foreach ($regUpdates as $rk => $rv) {
                    $payload[$rk] = $rv;
                    // Sync name if it's in the payload
                    $lowK = strtolower($rk);
                    if ($lowK === 'full_name' || $lowK === 'athlete_name' || $lowK === 'name') {
                        $newName = (string) $rv;
                    }
                }

                $updStmt = $pdo->prepare("UPDATE athlete_status SET captured_payload = :p, athlete_name = :n WHERE id = :id");
                $updStmt->execute([
                    'p' => json_encode($payload),
                    'n' => $newName,
                    'id' => $athleteId
                ]);
            }
        }

        project_module_json(['ok' => true, 'message' => 'Testing results saved.']);
    }

    // View + export testing results (pivoted) -----------------------------------------
    if ($action === 'get_testing_results') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required.'], 422);
        }
        $locationIdRaw = (int) ($_GET['location_id'] ?? 0);
        $sportIdRaw = (int) ($_GET['sport_id'] ?? 0);
        $locationId = $locationIdRaw > 0 ? $locationIdRaw : null;
        $sportId = $sportIdRaw > 0 ? $sportIdRaw : null;

        // 1. Get Effective Mapping for the context
        $candidates = [[$locationId, $sportId], [$locationId, null], [null, $sportId], [null, null]];
        $mappingData = null;
        foreach ($candidates as [$lid, $sid]) {
            $whereM = 'project_id = :pid';
            $paramsM = ['pid' => $projectId];
            if ($lid === null)
                $whereM .= ' AND location_id IS NULL';
            else {
                $whereM .= ' AND location_id = :lid';
                $paramsM['lid'] = $lid;
            }
            if ($sid === null)
                $whereM .= ' AND sport_id IS NULL';
            else {
                $whereM .= ' AND sport_id = :sid';
                $paramsM['sid'] = $sid;
            }

            $stmtM = $pdo->prepare("SELECT parameter_ids FROM project_parameter_mappings WHERE $whereM ORDER BY id DESC LIMIT 1");
            $stmtM->execute($paramsM);
            $raw = $stmtM->fetchColumn();
            if ($raw) {
                $mappingData = json_decode((string) $raw, true);
                break;
            }
        }

        $regCols = [];
        $paramDefs = [];
        if ($mappingData && is_array($mappingData)) {
            foreach ($mappingData as $p) {
                if (($p['purpose'] ?? 'Testing') === 'Registration') {
                    $lowK = strtolower((string) $p['key']);
                    // Hide redundant name/athlete_name columns from the results table as they are in the profile area
                    if ($lowK !== 'name' && $lowK !== 'athlete_name' && $lowK !== 'full_name' && $lowK !== 'athlete_name_reg') {
                        $regCols[] = ['key' => 'reg__' . $p['key'], 'label' => $p['label']];
                    }
                } else {
                    $paramDefs[] = ['parameter_key' => $p['key'], 'parameter_label' => $p['label']];
                }
            }
        } else {
            // Fallback: Find distinct testing parameters within the filter scope
            $where = 'r.project_id = :pid';
            $params = ['pid' => $projectId];
            if ($locationId !== null) {
                $where .= ' AND (r.location_id = :lid OR r.location_id IS NULL)';
                $params['lid'] = $locationId;
            }
            if ($sportId !== null) {
                $where .= ' AND (r.sport_id = :sid OR r.sport_id IS NULL)';
                $params['sid'] = $sportId;
            }
            $stmt = $pdo->prepare("SELECT DISTINCT r.parameter_key, r.parameter_label FROM athlete_testing_results r WHERE $where ORDER BY r.parameter_label ASC");
            $stmt->execute($params);
            $paramDefs = $stmt->fetchAll() ?: [];
        }

        // 2. Fetch results and registration data
        $sql = "SELECT a.id AS athlete_status_id,
                       a.athlete_id_code,
                       a.captured_payload,
                       r.parameter_key,
                       r.parameter_value,
                       r.tested_at
                FROM athlete_testing_results r
                INNER JOIN athlete_status a ON a.id = r.athlete_status_id
                WHERE r.project_id = :pid";
        $sqlParams = ['pid' => $projectId];
        if ($locationId !== null) {
            $sql .= " AND (r.location_id = :lid OR r.location_id IS NULL)";
            $sqlParams['lid'] = $locationId;
        }
        if ($sportId !== null) {
            $sql .= " AND (r.sport_id = :sid OR r.sport_id IS NULL)";
            $sqlParams['sid'] = $sportId;
        }
        $sql .= " ORDER BY r.tested_at DESC, a.athlete_id_code ASC, a.id ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($sqlParams);
        $rows = $stmt->fetchAll() ?: [];

        $byAthlete = [];
        foreach ($rows as $r) {
            $aid = (int) $r['athlete_status_id'];
            if (!isset($byAthlete[$aid])) {
                $payload = json_decode((string) ($r['captured_payload'] ?? '{}'), true);
                $byAthlete[$aid] = [
                    'athlete_status_id' => $aid,
                    'athlete_id_code' => (string) ($r['athlete_id_code'] ?? ''),
                    'tested_at' => '',
                    'values' => [],
                    'registration' => is_array($payload) ? $payload : [],
                ];
            }
            $pkey = (string) ($r['parameter_key'] ?? '');
            if ($pkey !== '') {
                $byAthlete[$aid]['values'][$pkey] = $r['parameter_value'];
            }
            $testedAt = (string) ($r['tested_at'] ?? '');
            if ($testedAt !== '') {
                if ($byAthlete[$aid]['tested_at'] === '' || $testedAt > $byAthlete[$aid]['tested_at']) {
                    $byAthlete[$aid]['tested_at'] = $testedAt;
                }
            }
        }

        project_module_json([
            'ok' => true,
            'columns' => array_merge(
                $regCols,
                [
                    ['key' => 'athlete_id_code', 'label' => 'Athlete ID'],
                    ['key' => 'tested_at', 'label' => 'Tested At']
                ]
            ),
            'params' => array_map(static fn($p) => ['key' => (string) $p['parameter_key'], 'label' => (string) $p['parameter_label']], $paramDefs),
            'rows' => array_values($byAthlete),
        ]);
    }


    if ($action === 'export_testing_results_csv') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0) {
            http_response_code(422);
            echo 'Project ID required.';
            exit;
        }
        $locationIdRaw = (int) ($_GET['location_id'] ?? 0);
        $sportIdRaw = (int) ($_GET['sport_id'] ?? 0);
        $locationId = $locationIdRaw > 0 ? $locationIdRaw : null;
        $sportId = $sportIdRaw > 0 ? $sportIdRaw : null;

        // Export: include registration + testing results (matches Saved Testing Results view).
        $stmt = $pdo->prepare('SELECT id, subgroup_name FROM project_subgroups WHERE project_id = :pid');
        $stmt->execute(['pid' => $projectId]);
        $subgroupNames = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $subgroupNames[(int) $row['id']] = (string) $row['subgroup_name'];
        }

        $where = 'r.project_id = :pid';
        $params = ['pid' => $projectId];
        if ($locationId !== null) {
            $where .= ' AND (r.location_id = :lid OR r.location_id IS NULL)';
            $params['lid'] = $locationId;
        }
        if ($sportId !== null) {
            $where .= ' AND (r.sport_id = :sid OR r.sport_id IS NULL)';
            $params['sid'] = $sportId;
        }
        $stmt = $pdo->prepare("SELECT DISTINCT r.parameter_key, r.parameter_label FROM athlete_testing_results r WHERE $where ORDER BY r.parameter_label ASC");
        $stmt->execute($params);
        $paramDefs = $stmt->fetchAll() ?: [];

        $sql = "SELECT a.id AS athlete_status_id,
                       a.athlete_id_code,
                       a.athlete_name,
                       a.location_id AS reg_location_id,
                       a.sport_id AS reg_sport_id,
                       a.captured_payload,
                       r.location_id AS res_location_id,
                       r.sport_id AS res_sport_id,
                       r.parameter_key,
                       r.parameter_value,
                       r.tested_at
                FROM athlete_testing_results r
                INNER JOIN athlete_status a ON a.id = r.athlete_status_id
                WHERE r.project_id = :pid";
        $sqlParams = ['pid' => $projectId];
        if ($locationId !== null) {
            $sql .= " AND (r.location_id = :lid OR r.location_id IS NULL)";
            $sqlParams['lid'] = $locationId;
        }
        if ($sportId !== null) {
            $sql .= " AND (r.sport_id = :sid OR r.sport_id IS NULL)";
            $sqlParams['sid'] = $sportId;
        }
        $sql .= " ORDER BY a.athlete_name ASC, a.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($sqlParams);
        $rows = $stmt->fetchAll() ?: [];

        // registration keys
        $regKeySet = [];
        $regByAthlete = [];
        foreach ($rows as $r) {
            $aid = (int) $r['athlete_status_id'];
            if (isset($regByAthlete[$aid]))
                continue;
            $payloadRaw = $r['captured_payload'] ?? null;
            $payload = [];
            if (is_string($payloadRaw) && $payloadRaw !== '') {
                $decoded = json_decode($payloadRaw, true);
                if (is_array($decoded))
                    $payload = $decoded;
            } elseif (is_array($payloadRaw)) {
                $payload = $payloadRaw;
            }
            $flat = [];
            foreach ($payload as $k => $v) {
                if (!is_string($k) || $k === '')
                    continue;
                if (is_array($v) || is_object($v))
                    continue;
                $vs = trim((string) $v);
                if ($vs === '')
                    continue;
                $flat[$k] = $vs;
                $regKeySet[$k] = true;
            }
            $regByAthlete[$aid] = $flat;
        }
        $regKeys = array_keys($regKeySet);
        sort($regKeys, SORT_NATURAL | SORT_FLAG_CASE);

        $byAthlete = [];
        foreach ($rows as $r) {
            $aid = (int) $r['athlete_status_id'];
            if (!isset($byAthlete[$aid])) {
                $lid = isset($r['res_location_id']) && (int) $r['res_location_id'] > 0
                    ? (int) $r['res_location_id']
                    : ((int) ($r['reg_location_id'] ?? 0) ?: 0);
                $sid = isset($r['res_sport_id']) && (int) $r['res_sport_id'] > 0
                    ? (int) $r['res_sport_id']
                    : ((int) ($r['reg_sport_id'] ?? 0) ?: 0);
                $byAthlete[$aid] = [
                    'athlete_id_code' => (string) ($r['athlete_id_code'] ?? ''),
                    'athlete_name' => (string) ($r['athlete_name'] ?? ''),
                    'location' => $lid && isset($subgroupNames[$lid]) ? $subgroupNames[$lid] : '',
                    'sport' => $sid && isset($subgroupNames[$sid]) ? $subgroupNames[$sid] : '',
                    'tested_at' => (string) ($r['tested_at'] ?? ''),
                    'registration' => $regByAthlete[$aid] ?? [],
                    'values' => [],
                ];
            }
            $pkey = (string) ($r['parameter_key'] ?? '');
            if ($pkey !== '') {
                $byAthlete[$aid]['values'][$pkey] = $r['parameter_value'];
            }
            $testedAt = (string) ($r['tested_at'] ?? '');
            if ($testedAt !== '') {
                if ($byAthlete[$aid]['tested_at'] === '' || $testedAt > $byAthlete[$aid]['tested_at']) {
                    $byAthlete[$aid]['tested_at'] = $testedAt;
                }
            }
        }

        $filename = 'testing-results-project-' . $projectId . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        $header = ['Athlete ID', 'Name'];
        foreach ($regKeys as $k) {
            $label = str_replace('_', ' ', $k);
            $label = preg_replace('/\s+/', ' ', $label);
            $header[] = ucwords(strtolower($label));
        }
        $header[] = 'Location';
        $header[] = 'Sport';
        $header[] = 'Tested At';
        foreach ($paramDefs as $p) {
            $header[] = (string) $p['parameter_label'];
        }
        fputcsv($out, $header);

        foreach ($byAthlete as $row) {
            $line = [$row['athlete_id_code'], $row['athlete_name']];
            foreach ($regKeys as $k) {
                $line[] = isset($row['registration'][$k]) ? (string) $row['registration'][$k] : '';
            }
            $line[] = $row['location'];
            $line[] = $row['sport'];
            $line[] = $row['tested_at'];
            foreach ($paramDefs as $p) {
                $k = (string) $p['parameter_key'];
                $line[] = isset($row['values'][$k]) ? (string) $row['values'][$k] : '';
            }
            fputcsv($out, $line);
        }
        fclose($out);
        exit;
    }

    project_module_json(['ok' => false, 'message' => 'Invalid action.'], 400);
} catch (Throwable $e) {
    project_module_json(['ok' => false, 'message' => $e->getMessage()], 500);
}

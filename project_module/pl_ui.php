<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

project_module_print_assets();
try {
    $pdo = project_module_pdo();
    project_module_require_pl($pdo);

    $currentUserId = project_module_user_id();
    $projects = project_module_fetch_projects($pdo, $currentUserId);
    $allProjectsForDropdown = project_module_fetch_projects($pdo); // For lead to see all projects they might want to manage? No, only their own.
    $staffUsers = project_module_fetch_users($pdo, ['Specialist', 'Interns']);
    $statusMap = project_module_status_map($pdo);
    $base = rtrim(PROJECT_MODULE_BASE_URL, '/');
    $pj_project_module_root = realpath(__DIR__) ?: __DIR__;
    $pj_project_module_ui_root = $pj_project_module_root . DIRECTORY_SEPARATOR . 'ui';

    // Load the new mode-based parameter UI assets. Each file is no-op unless
    // the matching DOM hooks are present, so loading them here is safe.
    $pj_mode_assets = [
        $pj_project_module_root . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'parameter_renderer.js' => $base . '/js/parameter_renderer.js',
        $pj_project_module_root . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'global_mode.js'        => $base . '/js/global_mode.js',
        $pj_project_module_root . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'modes.js'              => $base . '/js/modes.js',
    ];
    foreach ($pj_mode_assets as $absPath => $publicUrl) {
        $version = is_file($absPath) ? (string) filemtime($absPath) : '1';
        echo '<script defer src="' . project_module_h($publicUrl . '?v=' . $version) . '"></script>' . "\n";
    }

    // Notification Logic: Projects assigned to this lead
    $assignedProjects = array_filter($projects, static function ($p) use ($currentUserId) {
        return (int) ($p['project_lead_user_id'] ?? 0) === $currentUserId;
    });

    $projectCards = [];
    foreach ($projects as $project) {
        $projectId = (int) $project['id'];
        $subgroups = project_module_fetch_subgroups($pdo, $projectId);
        $params = project_module_fetch_project_parameters($pdo, $projectId);

        $feederGroups = array_values(array_filter($subgroups, static function (array $subgroup): bool {
            return (int) ($subgroup['is_feeder_level'] ?? 0) === 1;
        }));

        $greenCount = 0;
        foreach ($feederGroups as $feederGroup) {
            if (($statusMap[(int) $feederGroup['id']] ?? 'Red') === 'Green') {
                $greenCount++;
            }
        }

        // Fetch Context Mappings for this project
        $stmt = $pdo->prepare('SELECT m.*, l.subgroup_name as location_name, s.subgroup_name as sport_name 
                               FROM project_parameter_mappings m
                               LEFT JOIN project_subgroups l ON m.location_id = l.id
                               LEFT JOIN project_subgroups s ON m.sport_id = s.id
                               WHERE m.project_id = :pid');
        $stmt->execute(['pid' => $projectId]);
        $mappings = $stmt->fetchAll();

        $projectCards[] = [
            'project' => $project,
            'subgroups' => $subgroups,
            'parameters' => $params,
            'feeder_count' => count($feederGroups),
            'green_count' => $greenCount,
            'mappings' => $mappings
        ];
    }
    ?>
    <section class="pj-shell" id="pj-pl-module" data-refresh-url="<?php echo project_module_h($base . '/pl_ui.php'); ?>">
        <div class="pj-card pj-card--hero">
            <div class="pj-hero">
                <div class="pj-hero__content">
                    <span class="pj-kicker">Project Lead</span>
                    <h2>Lead Workspace</h2>
                    <p>Full project control: From creation and structure building to parameter setup and athlete
                        registration links.</p>
                </div>
                <div class="pj-hero__meta">
                    <span class="pj-badge">PL Access</span>
                </div>
            </div>

        </div>

        <div class="pj-card">
            <div class="pj-tabbar" data-pj-tabs>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button
                    data-target="pj-pl-overview">Overview</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button data-target="pj-pl-create">Create
                    Project</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button data-target="pj-pl-structure">Structure
                    Builder</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button
                    data-target="pj-pl-resources">Resources</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button data-target="pj-pl-parameters">Parameters
                    & Mapping</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button data-target="pj-pl-data-entry">Data
                    Entry</button>
                <button type="button" class="pj-tabbar__button is-active" data-pj-tab-button
                    data-target="pj-pl-registrations">Registrations
                    <span class="pj-badge pj-badge--subtle" style="font-size: 0.7rem; padding: 0.1rem 0.4rem;">
                        <?php
                        $totalRegs = 0;
                        foreach ($projectCards as $c) {
                            $stmt = $pdo->prepare("SELECT COUNT(*) FROM athlete_status WHERE project_id = ?");
                            $stmt->execute([$c['project']['id']]);
                            $totalRegs += (int) $stmt->fetchColumn();
                        }
                        echo $totalRegs;
                        ?>
                    </span>
                </button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button
                    data-target="pj-pl-execution">Execution</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button data-target="pj-pl-signoff">Sign
                    Off</button>
            </div>

            <!-- OVERVIEW TAB -->
            <div id="pj-pl-overview" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Lead Project Overview</h3>
                        <p>Track progress and readiness for your assigned projects.</p>
                    </div>
                </div>
                <div class="pj-grid pj-grid--1" style="margin-top: 2rem;" data-pj-pl-overview>
                    <?php foreach ($projectCards as $card): ?>
                        <?php
                        $project = $card['project'];
                        $projectId = (int) ($project['id'] ?? 0);
                        $projectName = (string) ($project['project_name'] ?? '');
                        $projectCode = (string) ($project['project_code'] ?? '');
                        $structureType = (string) ($project['structure_type'] ?? 'school');
                        $subgroups = $card['subgroups'] ?? [];
                        $mappings = $card['mappings'] ?? [];

                        $level1 = [];
                        $level2 = [];
                        $level3 = [];
                        foreach ($subgroups as $sg) {
                            $lvl = (int) ($sg['subgroup_level'] ?? 0);
                            if ($lvl === 1) $level1[] = (string) ($sg['subgroup_name'] ?? '');
                            if ($lvl === 2) $level2[] = (string) ($sg['subgroup_name'] ?? '');
                            if ($lvl === 3) $level3[] = (string) ($sg['subgroup_name'] ?? '');
                        }

                        $testingCount = 0;
                        $registrationCount = 0;
                        $hasAnyReg = false;
                        foreach ($mappings as $m) {
                            $pids = json_decode((string) ($m['parameter_ids'] ?? '[]'), true) ?: [];
                            foreach ($pids as $p) {
                                if (is_array($p)) {
                                    $label = trim((string) ($p['label'] ?? ''));
                                    $purpose = (string) ($p['purpose'] ?? '');
                                    if ($label === '') continue;
                                    if ($purpose === 'Registration') {
                                        $registrationCount++;
                                        $hasAnyReg = true;
                                    } else {
                                        $testingCount++;
                                    }
                                } else {
                                    $testingCount++;
                                }
                            }
                        }

                        $base = rtrim(PROJECT_MODULE_BASE_URL, '/');
                        $registrationUrl = $projectCode !== '' ? ($base . '/register_athlete.php?project_code=' . rawurlencode($projectCode)) : '';
                        ?>

                        <div class="pj-card pj-card--nested">
                            <div class="pj-card-head" style="align-items: flex-start;">
                                <div>
                                    <h4 style="margin-bottom: 0.25rem;"><?php echo project_module_h($projectName); ?></h4>
                                    <p style="margin: 0; color: var(--pj-text-muted); font-weight: 700;">
                                        <?php echo project_module_h($projectCode); ?>
                                        <span class="pj-badge pj-badge--subtle" style="margin-left: 0.5rem;">
                                            <?php echo project_module_h($structureType === 'organization' ? 'Organization Mode' : 'School Mode'); ?>
                                        </span>
                                    </p>
                                </div>
                                <div style="margin-left: auto; display: flex; gap: 0.5rem; flex-wrap: wrap; justify-content: flex-end;">
                                    <span class="pj-badge pj-badge--subtle"><?php echo (int) count($mappings); ?> mappings</span>
                                    <span class="pj-badge pj-badge--subtle"><?php echo (int) $testingCount; ?> testing</span>
                                    <span class="pj-badge pj-badge--subtle"><?php echo (int) $registrationCount; ?> registration</span>
                                </div>
                            </div>

                            <div class="pj-grid pj-grid--2" style="gap: 1.25rem; align-items: stretch;">
                                <div class="pj-card pj-card--nested" style="margin: 0;">
                                    <div class="pj-card-head" style="padding-bottom: 0.75rem;">
                                        <h4 style="margin: 0;">Structure</h4>
                                        <span class="pj-badge pj-badge--subtle" style="margin-left: auto;">
                                            <?php echo (int) count($subgroups); ?> rows
                                        </span>
                                    </div>
                                    <div class="pj-tree-list" style="max-height: 260px; overflow: auto;">
                                        <?php if (!$subgroups): ?>
                                            <div class="pj-empty">No structure saved yet.</div>
                                        <?php else: ?>
                                            <?php foreach ($subgroups as $sg): ?>
                                                <div class="pj-tree-node pj-tree-node--level-<?php echo (int) ($sg['subgroup_level'] ?? 1); ?>">
                                                    <span><?php echo project_module_h((string) ($sg['subgroup_name'] ?? '')); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="pj-card pj-card--nested" style="margin: 0;">
                                    <div class="pj-card-head" style="padding-bottom: 0.75rem;">
                                        <h4 style="margin: 0;">Parameters & Registration</h4>
                                    </div>

                                    <div class="pj-note pj-note--inline" style="margin-bottom: 0.75rem;">
                                        <strong>Parameters</strong>
                                        <span style="margin-left: 0.5rem; color: var(--pj-text-muted); font-weight: 700;">
                                            Saved per location/sport mapping. Click to view.
                                        </span>
                                    </div>

                                    <div style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-bottom: 0.75rem;">
                                        <button type="button" class="pj-btn pj-btn--secondary pj-btn--sm"
                                            data-pj-view-parameters
                                            data-project-id="<?php echo $projectId; ?>">
                                            View parameters
                                        </button>
                                        <a class="pj-btn pj-btn--ghost pj-btn--sm"
                                            href="<?php echo project_module_h($base . '/pl_ui.php'); ?>"
                                            style="pointer-events:none; opacity:0; width:0; padding:0; margin:0;"></a>
                                    </div>

                                    <div class="pj-note pj-note--inline" style="margin-bottom: 0.5rem;">
                                        <strong>Registration Link</strong>
                                        <span style="margin-left: 0.5rem; color: var(--pj-text-muted); font-weight: 700;">
                                            <?php echo $hasAnyReg ? 'Ready' : 'No registration parameters selected yet'; ?>
                                        </span>
                                    </div>

                                    <?php if ($registrationUrl !== ''): ?>
                                        <div style="display:flex; gap:0.5rem; flex-wrap: wrap; align-items: center;">
                                            <input type="text" class="pj-input pj-input--sm" readonly
                                                value="<?php echo project_module_h($registrationUrl); ?>"
                                                style="flex:1; min-width: 240px; background: #fff;"
                                                data-pj-reg-url="<?php echo $projectId; ?>">
                                            <button type="button" class="pj-btn pj-btn--secondary pj-btn--sm"
                                                data-pj-copy-reg-url="<?php echo $projectId; ?>">
                                                Copy
                                            </button>
                                            <a class="pj-btn pj-btn--ghost pj-btn--sm" target="_blank"
                                                href="<?php echo project_module_h($registrationUrl); ?>">
                                                Test
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <div class="pj-empty">Project code missing; link unavailable.</div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <script type="application/json" id="pj-pl-mappings-json-<?php echo $projectId; ?>">
                                <?php echo json_encode($mappings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
                            </script>
                        </div>
                    <?php endforeach; ?>

                    <?php if (!$projectCards): ?>
                        <div class="pj-empty">No projects assigned as Lead yet.</div>
                    <?php endif; ?>
                </div>

                <!-- View Parameters Modal -->
                <div id="pj-pl-params-modal" hidden
                    style="position: fixed; inset: 0; background: rgba(15,23,42,0.55); z-index: 9999; padding: 2rem; overflow:auto;">
                    <div class="pj-card pj-card--nested" style="max-width: 980px; margin: 0 auto; background: #fff;">
                        <div class="pj-card-head" style="align-items: flex-start;">
                            <div>
                                <h4 style="margin-bottom: 0.25rem;" id="pj-pl-params-modal-title">Parameters</h4>
                                <p style="margin: 0; color: var(--pj-text-muted); font-weight: 700;" id="pj-pl-params-modal-subtitle">
                                    By location and sport
                                </p>
                            </div>
                            <button type="button" class="pj-btn pj-btn--ghost pj-btn--sm" data-pj-close-params-modal style="margin-left:auto;">
                                Close
                            </button>
                        </div>
                        <div id="pj-pl-params-modal-body" style="padding: 0 1.5rem 1.5rem;"></div>
                    </div>
                </div>
            </div>

            <!-- CREATE PROJECT TAB -->
            <div id="pj-pl-create" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Create New Project</h3>
                        <p>Launch a new project workspace. You will automatically be assigned as the Lead.</p>
                    </div>
                </div>
                <form class="pj-form" data-pj-form
                    data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>" data-refresh="#pj-pl-module">
                    <input type="hidden" name="action" value="create_project">
                    <div class="pj-grid pj-grid--2">
                        <label>
                            <span>Project Name</span>
                            <input type="text" name="project_name" required>
                        </label>
                        <label>
                            <span>Project Code</span>
                            <input type="text" name="project_code" required>
                        </label>
                    </div>
                    <button type="submit" class="pj-btn pj-btn--primary" data-pj-submit-button>
                        <span class="pj-btn__label">Create Project</span>
                        <span class="pj-spinner" aria-hidden="true"></span>
                    </button>
                    <div class="pj-response" data-pj-response></div>
                </form>
            </div>

            <!-- STRUCTURE BUILDER TAB -->
            <div id="pj-pl-structure" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Structure Builder</h3>
                        <p data-pj-structure-description>Build the 3-level hierarchy: School > Location > Class.</p>
                    </div>
                </div>

                <div class="pj-form-group" style="padding: 0 1.5rem 1rem;">
                    <label><span>Structural Hierarchy Type</span></label>
                    <div class="pj-segmented-control" data-pj-structure-type-toggle>
                        <button type="button" class="pj-segment is-active" data-value="school">
                            <span class="pj-segment-label">School Mode</span>
                            <span class="pj-segment-sub">Standard hierarchy</span>
                        </button>
                        <button type="button" class="pj-segment" data-value="organization">
                            <span class="pj-segment-label">Organization Mode</span>
                            <span class="pj-segment-sub">DYES / Hostel structure</span>
                        </button>
                    </div>
                </div>

                <div class="pj-card pj-card--nested" data-pj-row-builder>
                    <form class="pj-form" data-pj-form
                        data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>"
                        data-refresh="#pj-pl-module">
                        <input type="hidden" name="action" value="save_subgroups_batch">
                        <input type="hidden" name="structure_type" value="school" data-pj-structure-type-input>

                        <datalist id="pj-sports-list">
                            <option value="Kabaddi">
                            <option value="Athletics">
                            <option value="Cycling">
                            <option value="Gymnastics">
                            <option value="Field Hockey">
                            <option value="Football (Soccer)">
                        </datalist>

                        <template data-pj-row-template>
                            <div class="pj-subgroup-row" data-pj-row>
                                <input type="hidden" name="parent_ref[]" value="" data-pj-parent-ref>
                                <label>
                                    <span data-pj-label-text>Level</span>
                                    <select name="subgroup_level[]" required data-pj-level>
                                        <option value="1" data-school="1 - School" data-organization="1 - Organization">1 -
                                            School</option>
                                        <option value="2" data-school="2 - Location"
                                            data-organization="2 - Hostel / Center">2 - Location</option>
                                        <option value="3" data-school="3 - Class / Feeder"
                                            data-organization="3 - Sport Discipline">3 - Class / Feeder</option>
                                    </select>
                                </label>
                                <label>
                                    <span data-pj-name-label>Subgroup Name</span>
                                    <input type="text" name="subgroup_name[]" required data-pj-name-input>
                                </label>
                                <div class="pj-subgroup-actions">
                                    <button type="button" class="pj-btn pj-btn--ghost" data-pj-add-child>Add Child</button>
                                    <button type="button" class="pj-btn pj-btn--ghost" data-pj-remove-row>Remove</button>
                                </div>
                            </div>
                        </template>

                        <div class="pj-grid pj-grid--2">
                            <label>
                                <span>Project</span>
                                <select name="project_id" required data-pj-project-selector>
                                    <option value="">Select project</option>
                                    <?php foreach ($projects as $project): ?>
                                        <option value="<?php echo (int) $project['id']; ?>"
                                            data-structure-type="<?php echo project_module_h($project['structure_type'] ?? 'school'); ?>">
                                            <?php echo project_module_h((string) $project['project_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <div style="display: flex; align-items: flex-end; padding-bottom: 0.5rem; gap: 0.5rem;">
                                <button type="button" class="pj-btn pj-btn--secondary" data-pj-add-root
                                    data-school="Add Top-Level School" data-organization="Add Top-Level Organization">Add
                                    Top-Level School</button>
                            </div>
                        </div>
                        <div class="pj-row-builder" data-pj-rows>
                            <div class="pj-subgroup-row pj-subgroup-row--level-1" data-pj-row>
                                <input type="hidden" name="parent_ref[]" value="" data-pj-parent-ref>
                                <label>
                                    <span data-pj-label-text>Level</span>
                                    <select name="subgroup_level[]" required data-pj-level>
                                        <option value="1" data-school="1 - School" data-organization="1 - Organization">1 -
                                            School</option>
                                        <option value="2" data-school="2 - Location"
                                            data-organization="2 - Hostel / Center">2 - Location</option>
                                        <option value="3" data-school="3 - Class / Feeder"
                                            data-organization="3 - Sport Discipline">3 - Class / Feeder</option>
                                    </select>
                                </label>
                                <label>
                                    <span data-pj-name-label>Subgroup Name</span>
                                    <input type="text" name="subgroup_name[]" required data-pj-name-input>
                                </label>
                                <div class="pj-subgroup-actions">
                                    <button type="button" class="pj-btn pj-btn--ghost" data-pj-add-child
                                        data-school="Add Location" data-organization="Add Hostel">Add Location</button>
                                    <button type="button" class="pj-btn pj-btn--ghost" data-pj-remove-row>Remove</button>
                                </div>
                            </div>
                        </div>

                        <!-- Bulk Sports Modal Placeholder (Simple implementation using a hidden list for now) -->
                        <div id="pj-bulk-sports-container"
                            style="display:none; margin-bottom: 1rem; padding: 1rem; background: var(--pj-bg-subtle); border-radius: 0.5rem; border: 1px solid var(--pj-border);">
                            <p style="margin-bottom: 0.5rem; font-weight: bold;">Select Sports to Add to current Hostel:</p>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem;">
                                <?php foreach (['Kabaddi', 'Athletics', 'Cycling', 'Gymnastics', 'Field Hockey', 'Football (Soccer)'] as $sport): ?>
                                    <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.9rem;">
                                        <input type="checkbox" class="pj-bulk-sport-check" value="<?php echo $sport; ?>">
                                        <?php echo $sport; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div style="margin-top: 1rem; display: flex; gap: 0.5rem;">
                                <button type="button" class="pj-btn pj-btn--secondary pj-btn--sm"
                                    id="pj-bulk-sports-add">Add Selected</button>
                                <button type="button" class="pj-btn pj-btn--ghost pj-btn--sm"
                                    id="pj-bulk-sports-cancel">Cancel</button>
                            </div>
                        </div>
                        <button type="submit" class="pj-btn pj-btn--primary" data-pj-submit-button>
                            <span class="pj-btn__label">Save Structure</span>
                            <span class="pj-spinner" aria-hidden="true"></span>
                        </button>
                        <div class="pj-response" data-pj-response></div>
                    </form>
                </div>
            </div>

            <!-- RESOURCES TAB -->
            <div id="pj-pl-resources" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Resource Planning</h3>
                        <p>Set specialist and intern demand.</p>
                    </div>
                </div>
                <form class="pj-form" data-pj-form
                    data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>" data-refresh="#pj-pl-module">
                    <input type="hidden" name="action" value="update_project_budget">
                    <label>
                        <span>Project</span>
                        <select name="project_id" required>
                            <option value="">Select project</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo (int) $project['id']; ?>">
                                    <?php echo project_module_h((string) $project['project_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="pj-grid pj-grid--2">
                        <label>
                            <span>Specialists Needed</span>
                            <input type="number" name="specialist_budget" min="0" required>
                        </label>
                        <label>
                            <span>Interns Needed</span>
                            <input type="number" name="intern_budget" min="0" required>
                        </label>
                    </div>

                    <div id="pj-specialist-selections-container"
                        style="display:none; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--pj-border);">
                        <h4 style="margin-bottom: 0.5rem;">Select Specialists</h4>
                        <p style="font-size: 0.85rem; color: var(--pj-text-muted); margin-bottom: 1rem;">Chosen specialists
                            will gain access to all data entry grids for this project.</p>
                        <div id="pj-specialist-dropdowns" class="pj-grid pj-grid--2"></div>
                    </div>

                    <!-- Source of specialists for JS -->
                    <select id="pj-specialist-source" hidden>
                        <option value="">Select Specialist</option>
                        <?php foreach ($staffUsers as $u): ?>
                            <?php if ($u['role'] === 'Specialist'): ?>
                                <option value="<?php echo (int) $u['id']; ?>">
                                    <?php echo project_module_h($u['username'] . ' [' . $u['id'] . ']'); ?>
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="pj-btn pj-btn--primary" data-pj-submit-button>
                        <span class="pj-btn__label">Save Budget</span>
                        <span class="pj-spinner" aria-hidden="true"></span>
                    </button>
                    <div class="pj-response" data-pj-response></div>
                </form>
            </div>

            <!-- PARAMETERS & LINKS TAB -->
            <div id="pj-pl-parameters" class="pj-tab-panel" data-pj-tab-panel
                data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>" hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Parameters & Registration Links</h3>
                        <p>Configure metrics and demographics in a high-density, dual-column workspace.</p>
                    </div>
                </div>

                <!-- Full Width Project Selector & Context Mapping -->
                <div class="pj-card pj-card--nested" style="margin-bottom: 1.5rem;">
                    <div class="pj-grid pj-grid--3" style="gap: 1.5rem;">
                        <div class="pj-form-group">
                            <label><span>Target Project</span></label>
                            <div class="pj-custom-select-wrap">
                                <select class="pj-select-btn" name="project_id" id="pj-mapping-project-selector" required
                                    data-pj-registration-project>
                                    <option value="">Select project...</option>
                                    <?php foreach ($projects as $project): ?>
                                        <option value="<?php echo (int) $project['id']; ?>"
                                            data-code="<?php echo project_module_h($project['project_code']); ?>">
                                            <?php echo project_module_h((string) $project['project_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="pj-select-icon"><svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="3" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path d="m6 9 6 6 6-6" />
                                    </svg></span>
                            </div>
                        </div>

                        <div class="pj-form-group">
                            <label><span>Location</span></label>
                            <div class="pj-custom-select-wrap">
                                <select class="pj-select-btn" id="pj-mapping-location-selector" disabled>
                                    <option value="">Select project first...</option>
                                </select>
                                <span class="pj-select-icon"><svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="3" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path d="m6 9 6 6 6-6" />
                                    </svg></span>
                            </div>
                        </div>

                        <div class="pj-form-group">
                            <label><span>Sport</span></label>
                            <div class="pj-custom-select-wrap">
                                <select class="pj-select-btn" id="pj-mapping-sport-selector" disabled>
                                    <option value="">Select location first...</option>
                                </select>
                                <span class="pj-select-icon"><svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="3" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path d="m6 9 6 6 6-6" />
                                    </svg></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pj-selection-workspace">
                    <div class="pj-grid pj-grid--2" style="align-items: stretch; gap: 1.5rem;">
                        <!-- Left Column: Testing Parameters (Mode-based) -->
                        <div class="pj-column" data-pj-modes-root data-initial-mode="sport"
                            data-handler-base="<?php echo project_module_h($base . '/handlers'); ?>"
                            data-config-base="<?php echo project_module_h($base . '/config'); ?>">
                            <div class="pj-column-head">
                                <h4>Testing Parameters</h4>
                                <span>Mode → Filter → Pick</span>
                            </div>

                            <!-- Mode Selector -->
                            <div class="pj-segmented-control" role="tablist" aria-label="Parameter mode"
                                data-pj-mode-toggle style="margin-bottom: 1rem;">
                                <button type="button" class="pj-segment is-active" data-pj-mode="sport" role="tab"
                                    aria-selected="true" aria-controls="pj-pl-mode-panel-sport">
                                    <span class="pj-segment-label">Sport Parameters</span>
                                    <span class="pj-segment-sub">Sport → Domain → Test → Parameters</span>
                                </button>
                                <button type="button" class="pj-segment" data-pj-mode="global" role="tab"
                                    aria-selected="false" aria-controls="pj-pl-mode-panel-global">
                                    <span class="pj-segment-label">Global Parameters</span>
                                    <span class="pj-segment-sub">Tier → Category → Sections → Groups → Parameters</span>
                                </button>
                            </div>

                            <!-- Sport Mode Panel -->
                            <div id="pj-pl-mode-panel-sport" class="pj-tab-panel is-active"
                                data-pj-mode-panel="sport" role="tabpanel">
                                <!-- Original Sport Parameters workflow: Sport → Tier -->
                                <div class="pj-card pj-card--nested" style="margin-bottom: 0; background: #fff;">
                                    <div class="pj-grid pj-grid--2" style="gap: 1rem;">
                                        <div class="pj-form-group">
                                            <label><span>Select Sport</span></label>
                                            <div class="pj-custom-select-wrap">
                                                <select class="pj-select-btn" id="pj-sport-selector">
                                                    <option value="">Select a sport...</option>
                                                    <option value="kabaddi">Kabaddi</option>
                                                    <option value="athletics">Athletics</option>
                                                    <option value="cycling">Cycling</option>
                                                    <option value="gymnastics">Gymnastics</option>
                                                    <option value="hockey">Hockey</option>
                                                    <option value="football">Football</option>
                                                </select>
                                                <span class="pj-select-icon">
                                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                                                        stroke="currentColor" stroke-width="3" stroke-linecap="round"
                                                        stroke-linejoin="round">
                                                        <path d="m6 9 6 6 6-6" />
                                                    </svg>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="pj-form-group">
                                            <label><span>Select Tier</span></label>
                                            <div class="pj-custom-select-wrap">
                                                <select class="pj-select-btn" id="pj-tier-selector">
                                                    <option value="1">Tier 1</option>
                                                    <option value="2">Tier 2</option>
                                                    <option value="3">Tier 3</option>
                                                </select>
                                                <span class="pj-select-icon">
                                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                                                        stroke="currentColor" stroke-width="3" stroke-linecap="round"
                                                        stroke-linejoin="round">
                                                        <path d="m6 9 6 6 6-6" />
                                                    </svg>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="pj-accordion-container" id="pj-testing-hierarchical-container">
                                    <div class="pj-empty-state" style="padding: 2rem 0;">
                                        <p>Select a sport to load parameters.</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Global Mode Panel -->
                            <div id="pj-pl-mode-panel-global" class="pj-tab-panel" data-pj-mode-panel="global"
                                role="tabpanel" hidden>
                                <?php require_once $pj_project_module_ui_root . DIRECTORY_SEPARATOR . 'global_mode.php'; ?>
                            </div>
                        </div>

                        <!-- Right Column: Registration Parameters -->
                        <div class="pj-column">
                            <div class="pj-column-head">
                                <h4>Registration Parameters</h4>
                                <span>Demographics</span>
                            </div>
                            <div class="pj-accordion-container" style="max-height: 650px;">
                                <?php foreach (project_module_get_registration_parameters() as $groupName => $fields): ?>
                                    <div class="pj-reg-group">
                                        <div class="pj-test-header" style="margin-top: 1rem;">
                                            <?php echo project_module_h($groupName); ?>
                                        </div>
                                        <div class="pj-parameter-selection-grid pj-chip-list"
                                            style="max-height: none; overflow: visible;">
                                            <?php foreach ($fields as $f): ?>
                                                <label class="pj-chip-select pj-chip-select--sm">
                                                    <input type="checkbox" data-pj-predefined-check data-purpose="Registration"
                                                        data-key="<?php echo project_module_h($f['key']); ?>"
                                                        data-type="<?php echo project_module_h($f['type']); ?>"
                                                        data-required="<?php echo $f['required'] ? '1' : '0'; ?>"
                                                        value="<?php echo project_module_h($f['label']); ?>">
                                                    <div class="pj-chip-inner">
                                                        <span class="pj-chip-icon"></span>
                                                        <span
                                                            class="pj-chip-label"><?php echo project_module_h($f['label']); ?></span>
                                                    </div>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Custom Parameter Addition (Full Width) -->
                    <div class="pj-card pj-card--nested" style="margin-top: 1.5rem;">
                        <div class="pj-form-group">
                            <label>
                                <span>Add Custom Parameter</span>
                                <div style="display: flex; gap: 0.5rem; max-width: 600px;">
                                    <input type="text" id="pj-custom-param-input" placeholder="e.g. Favorite Color"
                                        class="pj-input">
                                    <select id="pj-custom-param-purpose" class="pj-input" style="width: 150px;">
                                        <option value="Testing">Testing</option>
                                        <option value="Registration">Registration</option>
                                    </select>
                                    <button type="button" class="pj-btn pj-btn--secondary"
                                        id="pj-add-custom-param-btn">Add</button>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Bottom Tray: REMOVED as per instructions -->
                <div class="pj-bottom-tray" id="pj-chosen-parameters-tray" hidden>
                    <!-- Content hidden to unify into Active Configuration -->
                </div>

                <div style="margin-top: 2rem;">
                    <h3>Active Configuration</h3>
                    <div id="pj-active-params-table-container">
                        <div class="pj-card pj-card--nested"
                            style="background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden;">
                            <div class="pj-card-head"
                                style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 1rem 1.5rem;">
                                <h4 style="margin: 0; color: #1e293b;">Unified Parameter Management</h4>
                                <div id="pj-registration-link-status" style="margin-left: auto;"></div>
                            </div>

                            <div class="pj-table-wrap">
                                <table class="pj-table">
                                    <thead>
                                        <tr>
                                            <th>Label</th>
                                            <th style="width: 140px;">Type</th>
                                            <th style="width: 140px;">Purpose</th>
                                            <th style="width: 100px; text-align: center;">Mandatory</th>
                                            <th style="width: 80px; text-align: right;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="pj-dynamic-config-body">
                                        <!-- Populated by JS from state.chosenParams -->
                                    </tbody>
                                </table>
                            </div>

                            <div class="pj-card-footer"
                                style="padding: 1.5rem; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; gap: 1.5rem;">
                                <div class="pj-link-engine-workspace" style="flex: 1;">
                                    <div class="pj-registration-mode-selection" style="margin-bottom: 1rem;">
                                        <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                                            <input type="radio" name="registration_mode" value="global" checked>
                                            <span style="font-size: 0.85rem; font-weight: 600;">Global Registration</span>
                                        </label>
                                        <label
                                            style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; margin-top: 0.25rem;">
                                            <input type="radio" name="registration_mode" value="custom">
                                            <span style="font-size: 0.85rem; font-weight: 600;">Custom Mapping Per
                                                Context</span>
                                        </label>
                                    </div>
                                    <div id="pj-generated-link-area" hidden>
                                        <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                            <span
                                                style="font-size: 0.8rem; font-weight: 700; color: var(--pj-primary); text-transform: uppercase; letter-spacing: 0.025em;">Registration
                                                Link</span>
                                            <div style="display: flex; gap: 0.5rem;">
                                                <input type="text" readonly class="pj-input pj-input--sm"
                                                    id="pj-final-registration-url" style="flex: 1; background: #fff;">
                                                <button type="button" class="pj-btn pj-btn--sm pj-btn--secondary"
                                                    id="pj-copy-link-btn">Copy</button>
                                                <a href="#" target="_blank" class="pj-btn pj-btn--sm pj-btn--ghost"
                                                    id="pj-test-link-btn">Test</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                    <button type="button" class="pj-btn pj-btn--primary" id="pj-generate-save-btn" disabled>
                                        Generate & Save Registration Link
                                    </button>
                                    <button type="button" class="pj-btn pj-btn--secondary pj-btn--sm"
                                        id="pj-save-mapping-btn" hidden>
                                        Save Mapping Context
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- DATA ENTRY TAB -->
            <div id="pj-pl-data-entry" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Athlete Testing Data Entry</h3>
                        <p>Capture testing results for registered athletes based on their location and sport.</p>
                    </div>
                </div>

                <!-- Selection Header (Horizontal Panel) -->
                <div class="pj-de-toolbar" role="region" aria-label="Data entry selection">
                    <div class="pj-de-toolbar__grid">
                        <label class="pj-de-field">
                            <span>Project</span>
                            <select class="pj-input" id="pj-entry-project-selector">
                                <option value="">Select project...</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?php echo (int) $project['id']; ?>">
                                        <?php echo project_module_h($project['project_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pj-de-field">
                            <span>Location</span>
                            <select class="pj-input" id="pj-entry-location-selector" disabled>
                                <option value="">Select project first...</option>
                            </select>
                        </label>
                        <label class="pj-de-field">
                            <span>Sport</span>
                            <select class="pj-input" id="pj-entry-sport-selector" disabled>
                                <option value="">Select location first...</option>
                            </select>
                        </label>
                        <label class="pj-de-field">
                            <span>Search Athlete (ID or Name)</span>
                            <input class="pj-input pj-input--search" id="pj-entry-athlete-search" type="text"
                                placeholder="e.g. TI-001 or Imaya">
                            <div id="pj-entry-search-results" class="pj-de-search-results" style="display:none;"></div>
                        </label>
                    </div>
                    <div class="pj-de-toolbar__row">
                        <label class="pj-de-field pj-de-field--wide">
                            <span>Select Athlete</span>
                            <select class="pj-input" id="pj-entry-athlete-selector" disabled>
                                <option value="">Select athlete...</option>
                            </select>
                        </label>
                    </div>
                </div>

                <!-- Data Entry Workspace -->
                <div id="pj-entry-form-container" class="pj-card pj-card--nested pj-de-workspace">
                    <div class="pj-empty-state">
                        <div class="pj-empty-state__art" aria-hidden="true"><span></span><span></span><span></span></div>
                        <h4>Ready for Entry</h4>
                        <p>Select an athlete to load registration details and mapped testing parameters.</p>
                    </div>
                </div>

                <!-- Saved Results Viewer + Export -->
                <div class="pj-de-results">
                    <div class="pj-de-results__head">
                        <div>
                            <h4 style="margin:0;">Saved Testing Results</h4>
                            <p style="margin:0; color:#64748b; font-size:13px; font-weight:700;">View/export all saved testing data for the selected context.</p>
                        </div>
                        <div style="display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end;">
                            <button type="button" class="pj-btn pj-btn--ghost pj-btn--sm" id="pj-de-refresh-results">Refresh</button>
                            <a class="pj-btn pj-btn--secondary pj-btn--sm" id="pj-de-export-project" href="#" target="_blank">Export Project CSV</a>
                            <a class="pj-btn pj-btn--primary pj-btn--sm" id="pj-de-export-context" href="#" target="_blank">Export Current View CSV</a>
                        </div>
                    </div>
                    <div class="pj-table-wrap">
                        <table class="pj-table" id="pj-de-results-table">
                            <thead></thead>
                            <tbody>
                                <tr><td class="pj-empty" style="width:100%;">Select a project to load saved results.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- EXECUTION TAB -->
            <div id="pj-pl-execution" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-grid pj-grid--2">
                    <div class="pj-card pj-card--nested">
                        <div class="pj-card-head">
                            <h3>Feeder Staffing</h3>
                        </div>
                        <form class="pj-form" data-pj-form
                            data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>"
                            data-refresh="#pj-pl-module">
                            <input type="hidden" name="action" value="assign_staff">
                            <div class="pj-grid pj-grid--2">
                                <label>
                                    <span>Feeder Subgroup</span>
                                    <select name="subgroup_id" required>
                                        <option value="">Select feeder subgroup</option>
                                        <?php foreach ($projects as $project): ?>
                                            <?php foreach (project_module_fetch_feeder_subgroups($pdo, (int) $project['id']) as $feeder): ?>
                                                <option value="<?php echo (int) $feeder['id']; ?>">
                                                    <?php echo project_module_h($project['project_name'] . ' / ' . $feeder['subgroup_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label>
                                    <span>User</span>
                                    <select name="user_id" required>
                                        <option value="">Select staff</option>
                                        <?php foreach ($staffUsers as $user): ?>
                                            <option value="<?php echo (int) $user['id']; ?>">
                                                <?php echo project_module_h($user['username'] . ' [' . $user['role'] . ']'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                            <label>
                                <span>Staffing Role</span>
                                <select name="staffing_role" required>
                                    <option value="Specialist">Specialist</option>
                                    <option value="Intern">Intern</option>
                                </select>
                            </label>
                            <button type="submit" class="pj-btn pj-btn--secondary">Assign Staff</button>
                        </form>
                    </div>

                    <div class="pj-card pj-card--nested"
                        style="display: flex; align-items: center; justify-content: center; background: #f8fafc; border: 1px dashed #e2e8f0;">
                        <div style="text-align: center; padding: 2rem;">
                            <div style="font-size: 2rem; margin-bottom: 0.5rem;">⚙️</div>
                            <h4 style="margin: 0; color: #64748b;">Execution Context</h4>
                            <p style="font-size: 0.85rem; color: #94a3b8; margin: 0.5rem 0 0;">Use this tab to assign
                                specialists to feeder groups and manage staffing roles.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- REGISTRATIONS TAB -->
            <div id="pj-pl-registrations" class="pj-tab-panel is-active" data-pj-tab-panel>
                <div class="pj-card-head">
                    <div>
                        <h3>Athlete Registrations</h3>
                        <p>All public submissions for your projects.</p>
                    </div>
                </div>

                <?php
                // Re-fetch projects to be absolutely sure we have the context
                $myProjects = project_module_fetch_projects($pdo, $currentUserId);
                if (!$myProjects): ?>
                    <div class="pj-empty">No projects assigned as Lead.</div>
                <?php else: ?>
                    <?php foreach ($myProjects as $p): ?>
                        <div class="pj-card pj-card--nested" style="margin-bottom: 2rem; border-left: 4px solid #3b82f6;">
                            <div class="pj-card-head">
                                <h4 style="margin:0;"><?php echo project_module_h($p['project_name']); ?> Submissions</h4>
                            </div>
                            <div class="pj-table-wrap" style="margin-top: 1rem;">
                                <table class="pj-table">
                                    <thead>
                                        <?php
                                        try {
                                            // Fetch dynamic registration parameters for this project
                                            $stmt = $pdo->prepare("SELECT parameter_key, parameter_label FROM project_testing_parameters WHERE project_id = ? AND parameter_purpose = 'Registration' ORDER BY id ASC");
                                            $stmt->execute([(int) $p['id']]);
                                            $regParams = $stmt->fetchAll();
                                            ?>
                                            <tr>
                                                <th>ID</th>
                                                <th>Date</th>
                                                <?php foreach ($regParams as $rp): ?>
                                                    <th><?php echo project_module_h($rp['parameter_label']); ?></th>
                                                <?php endforeach; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $registrations = project_module_fetch_registrations($pdo, (int) $p['id']);
                                            if (!$registrations): ?>
                                                <tr>
                                                    <td colspan="<?php echo 2 + count($regParams); ?>" class="pj-empty">No registrations yet
                                                        for
                                                        this project.</td>
                                                </tr>
                                            <?php else:
                                                foreach ($registrations as $reg):
                                                    $payload = json_decode((string) ($reg['captured_payload'] ?? '{}'), true);
                                                    ?>
                                                    <tr>
                                                        <td style="font-weight: 800; color: #1e40af; font-family: monospace;">
                                                            <?php echo project_module_h($reg['athlete_id_code'] ?? 'N/A'); ?>
                                                        </td>
                                                        <td style="white-space: nowrap; font-size: 0.8rem;">
                                                            <?php echo date('d M, H:i', strtotime($reg['captured_at'] ?? 'now')); ?>
                                                        </td>
                                                        <?php foreach ($regParams as $rp):
                                                            $val = $payload[$rp['parameter_key']] ?? $payload[str_replace(' ', '_', strtolower($rp['parameter_label']))] ?? '';
                                                            ?>
                                                            <td style="font-size: 0.85rem;">
                                                                <?php echo project_module_h((string) $val); ?>
                                                            </td>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                <?php endforeach;
                                            endif;
                                        } catch (Throwable $err) {
                                            echo '<tr><td colspan="10" style="color:red; padding: 1rem;">Error: ' . project_module_h($err->getMessage()) . '</td></tr>';
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- SIGN OFF TAB -->
            <div id="pj-pl-signoff" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <h3>Project Sign Off</h3>
                    <p>Finalize the project once data review is complete.</p>
                </div>
                <form class="pj-form" data-pj-form
                    data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>" data-refresh="#pj-pl-module">
                    <input type="hidden" name="action" value="sign_off_project">
                    <label>
                        <span>Project</span>
                        <select name="project_id" required>
                            <option value="">Select project</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo (int) $project['id']; ?>">
                                    <?php echo project_module_h($project['project_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="pj-btn pj-btn--secondary">Sign Off Project</button>
                </form>
            </div>
    </section>
    <?php
} catch (Throwable $e) {
    echo '<section class="pj-shell"><div class="pj-alert pj-alert--danger">' . project_module_h($e->getMessage()) . '</div></section>';
}

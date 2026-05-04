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

        $projectCards[] = [
            'project' => $project,
            'subgroups' => $subgroups,
            'parameters' => $params,
            'feeder_count' => count($feederGroups),
            'green_count' => $greenCount,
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
                    & Links</button>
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
                <div class="pj-grid pj-grid--2">
                    <?php foreach ($projectCards as $card): ?>
                        <article class="pj-project-card">
                            <div class="pj-project-card__head">
                                <div>
                                    <h4><?php echo project_module_h((string) $card['project']['project_name']); ?></h4>
                                    <p><?php echo project_module_h((string) $card['project']['project_code']); ?></p>
                                </div>
                                <span
                                    class="pj-badge pj-badge--subtle"><?php echo project_module_h((string) $card['project']['signoff_status']); ?></span>
                            </div>
                            <div class="pj-project-card__stats">
                                <span><?php echo (int) $card['green_count']; ?>/<?php echo (int) $card['feeder_count']; ?>
                                    feeders green</span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    <?php if (!$projectCards): ?>
                        <div class="pj-empty">No projects found. Use the Create Project tab to start.</div>
                    <?php endif; ?>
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

                <!-- Full Width Project Selector -->
                <div class="pj-card pj-card--nested" style="margin-bottom: 1.5rem;">
                    <div class="pj-form-group">
                        <label><span>Target Project</span></label>
                        <div class="pj-custom-select-wrap">
                            <select class="pj-select-btn" name="project_id" required data-pj-registration-project>
                                <option value="">Select a project to configure...</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?php echo (int) $project['id']; ?>"
                                        data-code="<?php echo project_module_h($project['project_code']); ?>">
                                        <?php echo project_module_h((string) $project['project_name']); ?>
                                        (<?php echo project_module_h($project['project_code']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="pj-select-icon">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m6 9 6 6 6-6" />
                                </svg>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="pj-selection-workspace">
                    <div class="pj-grid pj-grid--2" style="align-items: stretch; gap: 1.5rem;">
                        <!-- Left Column: Testing Parameters -->
                        <div class="pj-column">
                            <div class="pj-column-head">
                                <h4>Testing Parameters</h4>
                                <span>Metrics & Scores</span>
                            </div>

                            <!-- Sport & Tier Selection -->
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

                <!-- Bottom Tray: Chosen Parameters & Link -->
                <div class="pj-bottom-tray" id="pj-chosen-parameters-tray">
                    <div class="pj-tray-header">
                        <h4>Chosen Parameters</h4>
                        <p>Live configuration preview</p>
                    </div>

                    <div class="pj-tray-body">
                        <div class="pj-chosen-container" id="pj-chosen-parameters-container">
                            <div class="pj-empty-state">
                                <p>No parameters selected yet.</p>
                            </div>
                        </div>

                        <div class="pj-tray-actions">
                            <div class="pj-link-engine">
                                <button type="button" class="pj-btn pj-btn--primary" id="pj-generate-save-btn" disabled>
                                    Generate & Save Registration Link
                                </button>

                                <div id="pj-generated-link-area" hidden class="pj-link-result">
                                    <div class="pj-link-input-wrap">
                                        <input type="text" readonly class="pj-input pj-input--sm"
                                            id="pj-final-registration-url">
                                        <button type="button" class="pj-btn pj-btn--sm pj-btn--secondary"
                                            id="pj-copy-link-btn">Copy</button>
                                        <a href="#" target="_blank" class="pj-btn pj-btn--sm pj-btn--ghost"
                                            id="pj-test-link-btn">Test</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="margin-top: 2rem;">
                    <h3>Active Configuration</h3>
                    <div id="pj-active-params-table-container">
                        <?php foreach ($projectCards as $card): ?>
                            <div class="pj-tree-card pj-active-config-card"
                                data-project-id="<?php echo (int) $card['project']['id']; ?>" hidden>
                                <div class="pj-tree-head">
                                    <h4><?php echo project_module_h($card['project']['project_name']); ?> Parameters</h4>
                                    <?php
                                    $hasReg = false;
                                    foreach ($card['parameters'] as $p) {
                                        if (($p['parameter_purpose'] ?? '') === 'Registration') {
                                            $hasReg = true;
                                            break;
                                        }
                                    }
                                    if ($hasReg):
                                        $regUrl = rtrim(PROJECT_MODULE_BASE_URL, '/') . '/register_athlete.php?project_code=' . urlencode($card['project']['project_code']);
                                        ?>
                                        <div class="pj-reg-link-display"
                                            style="margin-left: auto; display: flex; align-items: center; gap: 0.75rem;">
                                            <span style="font-size: 0.8rem; font-weight: bold; color: var(--pj-success);">🔗
                                                Registration Link:</span>
                                            <code
                                                style="background: #f1f5f9; padding: 0.25rem 0.5rem; border-radius: 0.25rem; font-size: 0.85rem; color: #334155; border: 1px solid #e2e8f0; max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                                                title="<?php echo project_module_h($regUrl); ?>"><?php echo project_module_h($regUrl); ?></code>
                                            <button type="button" class="pj-btn pj-btn--sm pj-btn--subtle"
                                                onclick="navigator.clipboard.writeText('<?php echo addslashes($regUrl); ?>').then(() => alert('Link copied!'))">Copy</button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="pj-table-wrap">
                                    <table class="pj-table">
                                        <thead>
                                            <tr>
                                                <th>Label</th>
                                                <th>Type</th>
                                                <th>Purpose</th>
                                                <th>Mandatory</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($card['parameters'] as $p): ?>
                                                <tr>
                                                    <td colspan="5" style="padding: 0;">
                                                        <form data-pj-form
                                                            data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>"
                                                            data-refresh="#pj-pl-module" style="display: contents;">
                                                            <input type="hidden" name="action" value="update_parameter">
                                                            <input type="hidden" name="parameter_id"
                                                                value="<?php echo (int) $p['id']; ?>">
                                                            <div
                                                                style="display: grid; grid-template-columns: 1fr 120px 140px 100px 100px; align-items: center; padding: 0.5rem 1rem; gap: 0.5rem;">
                                                                <input type="text" name="parameter_label"
                                                                    value="<?php echo project_module_h($p['parameter_label']); ?>"
                                                                    class="pj-input pj-input--sm">
                                                                <select name="parameter_type" class="pj-input pj-input--sm">
                                                                    <option value="number" <?php echo $p['parameter_type'] === 'number' ? 'selected' : ''; ?>>Number
                                                                    </option>
                                                                    <option value="text" <?php echo $p['parameter_type'] === 'text' ? 'selected' : ''; ?>>Text</option>
                                                                    <option value="select" <?php echo $p['parameter_type'] === 'select' ? 'selected' : ''; ?>>Select
                                                                    </option>
                                                                </select>
                                                                <select name="parameter_purpose" class="pj-input pj-input--sm">
                                                                    <option value="Testing" <?php echo ($p['parameter_purpose'] ?? '') === 'Testing' ? 'selected' : ''; ?>>Testing</option>
                                                                    <option value="Registration" <?php echo ($p['parameter_purpose'] ?? '') === 'Registration' ? 'selected' : ''; ?>>Registration
                                                                    </option>
                                                                </select>
                                                                <label style="display: flex; justify-content: center;">
                                                                    <input type="checkbox" name="is_required" value="1" <?php echo (int) ($p['is_required'] ?? 0) === 1 ? 'checked' : ''; ?>>
                                                                </label>
                                                                <div style="display: flex; gap: 0.25rem;">
                                                                    <button type="submit" class="pj-btn pj-btn--sm pj-btn--icon"
                                                                        title="Save">💾</button>
                                                                    <button type="button"
                                                                        class="pj-btn pj-btn--sm pj-btn--danger pj-btn--icon"
                                                                        data-pj-delete-param data-id="<?php echo (int) $p['id']; ?>"
                                                                        title="Delete">🗑</button>
                                                                </div>
                                                            </div>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endforeach; ?>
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

                    <div class="pj-card pj-card--nested">
                        <div class="pj-card-head">
                            <h3>Athlete Status Grid</h3>
                        </div>
                        <div class="pj-status-grid">
                            <?php
                            $athletes = [];
                            try {
                                $stmt = $pdo->prepare('SELECT ast.*, s.subgroup_name, p.project_name FROM athlete_status ast INNER JOIN projects p ON p.id = ast.project_id INNER JOIN project_subgroups s ON s.id = ast.subgroup_id WHERE p.project_lead_user_id = :uid ORDER BY ast.id DESC LIMIT 20');
                                $stmt->execute(['uid' => $currentUserId]);
                                $athletes = $stmt->fetchAll();
                            } catch (Throwable $e) {
                            }
                            ?>
                            <?php foreach ($athletes as $athlete): ?>
                                <div
                                    class="pj-athlete-card <?php echo $athlete['status_flag'] === 'Complete' ? 'pj-athlete-card--green' : 'pj-athlete-card--red'; ?>">
                                    <strong><?php echo project_module_h($athlete['athlete_name']); ?></strong>
                                    <span><?php echo project_module_h($athlete['project_name']); ?></span>
                                </div>
                            <?php endforeach; ?>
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
                                                <?php
                                                // Only show default name column if not provided as a parameter
                                                $hasNameInParams = false;
                                                foreach ($regParams as $rp) {
                                                    if (str_contains(strtolower($rp['parameter_label']), 'name')) {
                                                        $hasNameInParams = true;
                                                        break;
                                                    }
                                                }
                                                if (!$hasNameInParams): ?>
                                                    <th>Athlete Name</th>
                                                <?php endif; ?>
                                                <th>Group</th>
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
                                                    <td colspan="<?php echo 4 + count($regParams); ?>" class="pj-empty">No registrations yet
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
                                                        <?php if (!$hasNameInParams): ?>
                                                            <td style="font-weight: 700;">
                                                                <?php echo project_module_h($reg['athlete_name'] ?? 'Unknown'); ?>
                                                            </td>
                                                        <?php endif; ?>
                                                        <td>
                                                            <span class="pj-badge pj-badge--subtle">
                                                                <?php echo project_module_h(($reg['subgroup_name'] ?? '') ?: 'General'); ?>
                                                            </span>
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

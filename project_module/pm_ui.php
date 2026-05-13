<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

project_module_print_assets();
try {
    $pdo = project_module_pdo();
    project_module_require_pm($pdo);

    $currentUserId = project_module_user_id();
    $projects = project_module_fetch_projects($pdo);
    $statusMap = project_module_status_map($pdo);
    $base = rtrim(PROJECT_MODULE_BASE_URL, '/');

    $leadCandidates = array_values(array_filter(
        project_module_fetch_users($pdo),
        static function (array $user): bool {
            $role = trim((string) ($user['role'] ?? ''));
            return $role !== '' && !in_array($role, ['Interns', 'Coach', 'Visitors', 'Director', 'Athlete'], true);
        }
    ));

    $projectCards = [];
    $totalProjects = count($projects);
    $completedProjects = 0;
    $totalFeederGroups = 0;
    $totalGreenFeeders = 0;

    foreach ($projects as $project) {
        $projectId = (int) $project['id'];
        $subgroups = project_module_fetch_subgroups($pdo, $projectId);
        $feederGroups = array_values(array_filter($subgroups, static function (array $subgroup): bool {
            return (int) ($subgroup['is_feeder_level'] ?? 0) === 1;
        }));

        $greenCount = 0;
        foreach ($feederGroups as $feederGroup) {
            if (($statusMap[(int) $feederGroup['id']] ?? 'Red') === 'Green') {
                $greenCount++;
            }
        }

        $feederCount = count($feederGroups);
        $progress = $feederCount > 0 ? (int) round(($greenCount / $feederCount) * 100) : 0;
        if (($project['signoff_status'] ?? '') === 'Completed') {
            $completedProjects++;
            $progress = 100;
        }

        $totalFeederGroups += $feederCount;
        $totalGreenFeeders += $greenCount;

        $projectCards[] = [
            'project' => $project,
            'subgroups' => $subgroups,
            'parameters' => project_module_fetch_project_parameters($pdo, $projectId),
            'feeder_count' => $feederCount,
            'green_count' => $greenCount,
            'progress' => $progress,
        ];
    }
    ?>
    <section class="pj-shell pj-shell--pm" id="pj-pm-module"
        data-refresh-url="<?php echo project_module_h($base . '/pm_ui.php'); ?>">
        <div class="pj-card pj-card--hero">
            <div class="pj-hero">
                <div class="pj-hero__content">
                    <span class="pj-kicker">Project Manager</span>
                    <h2>Project Planning Workspace</h2>
                    <p>Build multi-level project structures, plan specialist requirements, and assign leads from a single
                        Specialist-friendly workspace.</p>
                </div>
                <div class="pj-hero__meta">
                    <span class="pj-badge">PM Access</span>
                    <div class="pj-stat-strip">
                        <div class="pj-stat-chip">
                            <strong><?php echo $totalProjects; ?></strong>
                            <span>Active Projects</span>
                        </div>
                        <div class="pj-stat-chip">
                            <strong><?php echo $totalFeederGroups; ?></strong>
                            <span>Feeder Groups</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pj-pm-summary">
                <div class="pj-summary-card">
                    <span class="pj-summary-card__label">Signed Off</span>
                    <strong><?php echo $completedProjects; ?></strong>
                    <small>projects completed</small>
                </div>
                <div class="pj-summary-card">
                    <span class="pj-summary-card__label">Green Feeders</span>
                    <strong><?php echo $totalGreenFeeders; ?></strong>
                    <small>ready for data review</small>
                </div>
                <div class="pj-summary-card">
                    <span class="pj-summary-card__label">Manager</span>
                    <strong><?php echo project_module_h((string) ($_SESSION['login_username'] ?? 'PM User')); ?></strong>
                    <small>user id <?php echo $currentUserId; ?></small>
                </div>
            </div>
        </div>

        <div class="pj-card">
            <div class="pj-tabbar" data-pj-tabs>
                <button type="button" class="pj-tabbar__button is-active" data-pj-tab-button
                    data-target="pj-pm-overview">Project Overview</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button data-target="pj-pm-structure">Structure
                    Builder</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button data-target="pj-pm-resources">Resource
                    Planning</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button data-target="pj-pm-leads">Lead
                    Assignment</button>
                <button type="button" class="pj-tabbar__button" data-pj-tab-button data-target="pj-pm-parameters">Parameters
                    & Publish</button>
            </div>

            <div id="pj-pm-overview" class="pj-tab-panel is-active" data-pj-tab-panel>
                <div class="pj-card-head">
                    <div>
                        <h3>Active Project Overview</h3>
                        <p>Track progress, feeder readiness, and project ownership.</p>
                    </div>
                </div>

                <div class="pj-card pj-card--nested" data-pj-structure-snapshot
                    data-endpoint="<?php echo project_module_h($base . '/pm_handler.php'); ?>">
                    <div class="pj-card-head">
                        <div>
                            <h4>Saved Structure Snapshot</h4>
                            <p>Select a project to view its saved hierarchy.</p>
                        </div>
                    </div>
                    <div class="pj-grid pj-grid--2" style="align-items: end;">
                        <label>
                            <span>Project</span>
                            <select data-pj-structure-project>
                                <option value="">Select project</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?php echo (int) $project['id']; ?>">
                                        <?php echo project_module_h((string) $project['project_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <div class="pj-tree-list" data-pj-structure-view>
                        <div class="pj-empty">Select a project to view saved structure.</div>
                    </div>
                </div>

                <div class="pj-grid pj-grid--2">
                    <?php foreach ($projectCards as $card): ?>
                        <?php
                        $project = $card['project'];
                        $progress = (int) $card['progress'];
                        ?>
                        <article class="pj-project-card">
                            <div class="pj-project-card__head">
                                <div>
                                    <h4><?php echo project_module_h((string) $project['project_name']); ?></h4>
                                    <p><?php echo project_module_h((string) $project['project_code']); ?></p>
                                </div>
                                <span
                                    class="pj-badge pj-badge--subtle"><?php echo project_module_h((string) $project['signoff_status']); ?></span>
                            </div>
                            <div class="pj-progress">
                                <div class="pj-progress__meta">
                                    <span>Progress</span>
                                    <strong><?php echo $progress; ?>%</strong>
                                </div>
                                <div class="pj-progress__track">
                                    <div class="pj-progress__bar" style="width: <?php echo max(6, $progress); ?>%;"></div>
                                </div>
                            </div>
                            <div class="pj-project-card__stats">
                                <span><?php echo (int) $card['green_count']; ?>/<?php echo (int) $card['feeder_count']; ?>
                                    feeders green</span>
                                <span><?php echo (int) $project['specialist_budget']; ?> Specialists</span>
                                <span><?php echo (int) $project['intern_budget']; ?> Interns</span>
                            </div>
                            <div class="pj-project-card__foot">
                                <span>Lead:
                                    <?php echo project_module_h((string) ($project['project_lead_name'] ?? 'Unassigned')); ?></span>
                                <span>Created by #<?php echo (int) $project['created_by_user_id']; ?></span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    <?php if (!$projectCards): ?>
                        <div class="pj-empty-state">
                            <div class="pj-empty-state__art" aria-hidden="true">
                                <span></span>
                                <span></span>
                                <span></span>
                            </div>
                            <h4>No projects created yet</h4>
                            <p>Use the Create Project form below to open your first PM workspace and start building the
                                structure.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="pj-card pj-card--nested">
                    <div class="pj-card-head">
                        <div>
                            <h3>Create New Project</h3>
                            <p>Create the project shell first, then move to the next tabs to build structure and assign
                                resources.</p>
                        </div>
                    </div>
                    <form class="pj-form" data-pj-form
                        data-endpoint="<?php echo project_module_h($base . '/pm_handler.php'); ?>"
                        data-refresh="#pj-pm-module">
                        <input type="hidden" name="action" value="create_project">
                        <div class="pj-grid pj-grid--4">
                            <label>
                                <span>Project Name</span>
                                <input type="text" name="project_name" required>
                            </label>
                            <label>
                                <span>Project Code</span>
                                <input type="text" name="project_code" required>
                            </label>
                            <label>
                                <span>Specialist Budget</span>
                                <input type="number" name="specialist_budget" min="0" required>
                            </label>
                            <label>
                                <span>Intern Budget</span>
                                <input type="number" name="intern_budget" min="0" required>
                            </label>
                        </div>
                        <div class="pj-note">
                            Lead selection now happens only in the Lead Assignment tab after the project shell is created.
                        </div>
                        <button type="submit" class="pj-btn pj-btn--primary" data-pj-submit-button>
                            <span class="pj-btn__label">Create Project</span>
                            <span class="pj-spinner" aria-hidden="true"></span>
                        </button>
                        <div class="pj-response" data-pj-response></div>
                    </form>
                </div>
            </div>

            <div id="pj-pm-structure" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Structure Builder</h3>
                        <p>Build the 3-level hierarchy: School > Location > Class. Parent links are assigned automatically,
                            so the PM only needs to add rows and type names.</p>
                    </div>
                </div>

                <div class="pj-card pj-card--nested" data-pj-row-builder>
                    <div class="pj-card-head">
                        <div>
                            <h4>Hierarchy Tool</h4>
                            <p>Add a School, then add Locations under it, then add Class / Feeder rows under each Location.
                            </p>
                        </div>
                        <button class="pj-btn pj-btn--ghost" type="button" data-pj-add-root>Add School</button>
                    </div>
                    <form class="pj-form" data-pj-form
                        data-endpoint="<?php echo project_module_h($base . '/pm_handler.php'); ?>"
                        data-refresh="#pj-pm-module">
                        <input type="hidden" name="action" value="save_subgroups_batch">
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
                        <div class="pj-row-builder" data-pj-rows>
                            <div class="pj-subgroup-row pj-subgroup-row--level-1" data-pj-row>
                                <input type="hidden" name="parent_ref[]" value="" data-pj-parent-ref>
                                <label>
                                    <span>Level</span>
                                    <select name="subgroup_level[]" required data-pj-level>
                                        <option value="1">1 - School</option>
                                        <option value="2">2 - Location</option>
                                        <option value="3">3 - Class / Feeder</option>
                                    </select>
                                </label>
                                <label>
                                    <span>Subgroup Name</span>
                                    <input type="text" name="subgroup_name[]" required>
                                </label>
                                <div class="pj-subgroup-meta">
                                    <span class="pj-subgroup-link" data-pj-parent-label>Top-level School</span>
                                </div>
                                <div class="pj-subgroup-actions">
                                    <button type="button" class="pj-btn pj-btn--ghost" data-pj-add-child>Add
                                        Location</button>
                                    <button type="button" class="pj-btn pj-btn--ghost" data-pj-remove-row>Remove</button>
                                </div>
                            </div>
                        </div>
                        <template data-pj-row-template>
                            <div class="pj-subgroup-row pj-subgroup-row--level-1" data-pj-row>
                                <input type="hidden" name="parent_ref[]" value="" data-pj-parent-ref>
                                <label>
                                    <span>Level</span>
                                    <select name="subgroup_level[]" required data-pj-level>
                                        <option value="1">1 - School</option>
                                        <option value="2">2 - Location</option>
                                        <option value="3">3 - Class / Feeder</option>
                                    </select>
                                </label>
                                <label>
                                    <span>Subgroup Name</span>
                                    <input type="text" name="subgroup_name[]" required>
                                </label>
                                <div class="pj-subgroup-meta">
                                    <span class="pj-subgroup-link" data-pj-parent-label>Top-level School</span>
                                </div>
                                <div class="pj-subgroup-actions">
                                    <button type="button" class="pj-btn pj-btn--ghost" data-pj-add-child>Add
                                        Location</button>
                                    <button type="button" class="pj-btn pj-btn--ghost" data-pj-remove-row>Remove</button>
                                </div>
                            </div>
                        </template>
                        <button type="submit" class="pj-btn pj-btn--primary" data-pj-submit-button>
                            <span class="pj-btn__label">Save Structure</span>
                            <span class="pj-spinner" aria-hidden="true"></span>
                        </button>
                        <div class="pj-response" data-pj-response></div>
                    </form>
                </div>

                <?php foreach ($projectCards as $card): ?>
                    <div class="pj-tree-card">
                        <div class="pj-tree-head">
                            <div>
                                <h4><?php echo project_module_h((string) $card['project']['project_name']); ?></h4>
                                <p><?php echo project_module_h((string) $card['project']['project_code']); ?> •
                                    <?php echo count($card['subgroups']); ?> total subgroup rows
                                </p>
                            </div>
                            <span class="pj-badge"><?php echo (int) $card['feeder_count']; ?> Feeders</span>
                        </div>
                        <div class="pj-tree-list">
                            <?php foreach ($card['subgroups'] as $subgroup): ?>
                                <?php
                                $subgroupId = (int) $subgroup['id'];
                                $status = $statusMap[$subgroupId] ?? 'Red';
                                $statusClass = $status === 'Green' ? 'pj-status--green' : 'pj-status--red';
                                ?>
                                <div class="pj-tree-node pj-tree-node--level-<?php echo (int) $subgroup['subgroup_level']; ?>">
                                    <span>
                                        ID <?php echo $subgroupId; ?> •
                                        <?php echo project_module_h((string) $subgroup['subgroup_name']); ?>
                                        <?php if ((int) $subgroup['is_feeder_level'] === 1): ?>
                                            <em class="pj-feeder-tag">Feeder</em>
                                        <?php endif; ?>
                                    </span>
                                    <?php if ((int) $subgroup['is_feeder_level'] === 1): ?>
                                        <span
                                            class="pj-status <?php echo $statusClass; ?>"><?php echo project_module_h($status); ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            <?php if (!$card['subgroups']): ?>
                                <div class="pj-empty">No subgroup structure saved yet for this project.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div id="pj-pm-resources" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Resource Planning</h3>
                        <p>Set the specialist and intern demand for each project or feeder network.</p>
                    </div>
                </div>

                <div class="pj-grid pj-grid--2">
                    <div class="pj-card pj-card--nested">
                        <div class="pj-card-head">
                            <div>
                                <h4>Update Staff Budget</h4>
                                <p>Example: “I need 3 Specialists for KV School.”</p>
                            </div>
                        </div>
                        <form class="pj-form" data-pj-form
                            data-endpoint="<?php echo project_module_h($base . '/pm_handler.php'); ?>"
                            data-refresh="#pj-pm-module">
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
                            <button type="submit" class="pj-btn pj-btn--primary" data-pj-submit-button>
                                <span class="pj-btn__label">Save Budget</span>
                                <span class="pj-spinner" aria-hidden="true"></span>
                            </button>
                            <div class="pj-response" data-pj-response></div>
                        </form>
                    </div>

                    <div class="pj-card pj-card--nested">
                        <div class="pj-card-head">
                            <div>
                                <h4>Resource Snapshot</h4>
                                <p>Quick comparison of demand across all active projects.</p>
                            </div>
                        </div>
                        <div class="pj-resource-list">
                            <?php foreach ($projects as $project): ?>
                                <div class="pj-resource-item">
                                    <div>
                                        <strong><?php echo project_module_h((string) $project['project_name']); ?></strong>
                                        <span><?php echo project_module_h((string) $project['project_code']); ?></span>
                                    </div>
                                    <div class="pj-resource-item__meta">
                                        <span><?php echo (int) $project['specialist_budget']; ?> Specialists</span>
                                        <span><?php echo (int) $project['intern_budget']; ?> Interns</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <?php if (!$projects): ?>
                                <div class="pj-empty">Create a project first to plan staffing.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div id="pj-pm-leads" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Lead Assignment</h3>
                        <p>Assign a Project Lead for execution, testing setup, and feeder staffing. Once assigned, the Lead
                            sees the PL workspace automatically in their own Specialist dashboard.</p>
                    </div>
                </div>

                <div class="pj-grid pj-grid--2">
                    <?php foreach ($projects as $project): ?>
                        <?php $hasLead = !empty($project['project_lead_user_id']); ?>
                        <div class="pj-card pj-card--nested">
                            <div class="pj-card-head">
                                <div>
                                    <h4><?php echo project_module_h((string) $project['project_name']); ?></h4>
                                    <p><?php echo project_module_h((string) $project['project_code']); ?></p>
                                </div>
                                <span
                                    class="pj-badge pj-badge--subtle"><?php echo $hasLead ? 'Lead Assigned' : 'Lead Pending'; ?></span>
                            </div>
                            <div class="pj-note pj-note--inline">
                                Current Lead:
                                <strong><?php echo project_module_h((string) ($project['project_lead_name'] ?? 'No lead assigned yet')); ?></strong>
                            </div>
                            <form class="pj-form" data-pj-form
                                data-endpoint="<?php echo project_module_h($base . '/pm_handler.php'); ?>"
                                data-refresh="#pj-pm-module">
                                <input type="hidden" name="action" value="assign_project_lead">
                                <input type="hidden" name="project_id" value="<?php echo (int) $project['id']; ?>">
                                <label>
                                    <span><?php echo $hasLead ? 'Change Lead' : 'Assign Lead'; ?></span>
                                    <select name="project_lead_user_id" required>
                                        <option value="">Select project lead</option>
                                        <?php foreach ($leadCandidates as $user): ?>
                                            <option value="<?php echo (int) $user['id']; ?>" <?php echo ((int) $user['id'] === (int) ($project['project_lead_user_id'] ?? 0)) ? 'selected' : ''; ?>>
                                                <?php echo project_module_h($user['username'] . ' [' . $user['role'] . ']'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <button type="submit" class="pj-btn pj-btn--secondary" data-pj-submit-button>
                                    <span class="pj-btn__label"><?php echo $hasLead ? 'Change Lead' : 'Assign Lead'; ?></span>
                                    <span class="pj-spinner" aria-hidden="true"></span>
                                </button>
                                <div class="pj-response" data-pj-response></div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$projects): ?>
                        <div class="pj-empty-state">
                            <div class="pj-empty-state__art" aria-hidden="true">
                                <span></span>
                                <span></span>
                                <span></span>
                            </div>
                            <h4>No projects available for lead assignment yet</h4>
                            <p>Create a project first, then assign its Project Lead here.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div id="pj-pm-parameters" class="pj-tab-panel" data-pj-tab-panel hidden>
                <div class="pj-card-head">
                    <div>
                        <h3>Parameters & Publish</h3>
                        <p>Define testing fields from the PM side and publish the project setup to the assigned Project
                            Lead.</p>
                    </div>
                </div>

                <div class="pj-grid pj-grid--2">
                    <div class="pj-card pj-card--nested">
                        <div class="pj-card-head">
                            <div>
                                <h4>Manage Testing Parameters</h4>
                                <p>Add or update fields like Height, Weight, Sprint Time, or Agility.</p>
                            </div>
                        </div>
                        <form class="pj-form" data-pj-form
                            data-endpoint="<?php echo project_module_h($base . '/pm_handler.php'); ?>"
                            data-refresh="#pj-pm-module">
                            <input type="hidden" name="action" value="save_project_parameters_batch">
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

                            <div class="pj-param-builder" data-pj-param-rows>
                                <div class="pj-param-row" data-pj-row>
                                    <div class="pj-grid pj-grid--2">
                                        <label>
                                            <span>Parameter Label</span>
                                            <input type="text" name="parameter_label[]" placeholder="e.g. Height (cm)"
                                                required>
                                        </label>
                                        <label>
                                            <span>Type</span>
                                            <select name="parameter_type[]" required>
                                                <option value="number">Number</option>
                                                <option value="text">Text</option>
                                                <option value="select">Select</option>
                                            </select>
                                        </label>
                                    </div>
                                    <div class="pj-row-actions">
                                        <button type="button" class="pj-btn pj-btn--ghost pj-btn--small"
                                            data-pj-remove-row>Remove</button>
                                    </div>
                                </div>
                            </div>

                            <template data-pj-param-row-template>
                                <div class="pj-param-row" data-pj-row>
                                    <div class="pj-grid pj-grid--2">
                                        <label>
                                            <span>Parameter Label</span>
                                            <input type="text" name="parameter_label[]" placeholder="e.g. Height (cm)"
                                                required>
                                        </label>
                                        <label>
                                            <span>Type</span>
                                            <select name="parameter_type[]" required>
                                                <option value="number">Number</option>
                                                <option value="text">Text</option>
                                                <option value="select">Select</option>
                                            </select>
                                        </label>
                                    </div>
                                    <div class="pj-row-actions">
                                        <button type="button" class="pj-btn pj-btn--ghost pj-btn--small"
                                            data-pj-remove-row>Remove</button>
                                    </div>
                                </div>
                            </template>

                            <div class="pj-form-actions">
                                <button type="button" class="pj-btn pj-btn--ghost" data-pj-add-param>Add Another
                                    Parameter</button>
                                <button type="submit" class="pj-btn pj-btn--primary" data-pj-submit-button>
                                    <span class="pj-btn__label">Save Parameters</span>
                                    <span class="pj-spinner" aria-hidden="true"></span>
                                </button>
                            </div>
                            <div class="pj-response" data-pj-response></div>
                        </form>
                    </div>

                    <div class="pj-card pj-card--nested">
                        <div class="pj-card-head">
                            <div>
                                <h4>Publish to Lead</h4>
                                <p>Once structure, staffing budgets, and parameters are ready, publish the project to the
                                    assigned lead.</p>
                            </div>
                        </div>
                        <form class="pj-form" data-pj-form
                            data-endpoint="<?php echo project_module_h($base . '/pm_handler.php'); ?>"
                            data-refresh="#pj-pm-module">
                            <input type="hidden" name="action" value="publish_project_to_lead">
                            <label>
                                <span>Project</span>
                                <select name="project_id" required>
                                    <option value="">Select project</option>
                                    <?php foreach ($projects as $project): ?>
                                        <?php
                                        $publishLabel = (string) $project['project_name'];
                                        $publishLabel .= !empty($project['project_lead_name'])
                                            ? ' - ' . (string) $project['project_lead_name']
                                            : ' - No Lead';
                                        ?>
                                        <option value="<?php echo (int) $project['id']; ?>">
                                            <?php echo project_module_h($publishLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <button type="submit" class="pj-btn pj-btn--secondary" data-pj-submit-button>
                                <span class="pj-btn__label">Send / Publish</span>
                                <span class="pj-spinner" aria-hidden="true"></span>
                            </button>
                            <div class="pj-response" data-pj-response></div>
                        </form>
                    </div>
                </div>

                <div class="pj-grid pj-grid--2">
                    <?php foreach ($projectCards as $card): ?>
                        <div class="pj-card pj-card--nested">
                            <div class="pj-card-head">
                                <div>
                                    <h4><?php echo project_module_h((string) $card['project']['project_name']); ?></h4>
                                    <p><?php echo count($card['parameters']); ?> configured parameters</p>
                                </div>
                                <span
                                    class="pj-badge pj-badge--subtle"><?php echo project_module_h((string) ($card['project']['project_lead_name'] ?? 'Lead Pending')); ?></span>
                            </div>
                            <div class="pj-resource-list">
                                <?php foreach ($card['parameters'] as $parameter): ?>
                                    <div class="pj-resource-item">
                                        <div>
                                            <strong><?php echo project_module_h((string) $parameter['parameter_label']); ?></strong>
                                            <span><?php echo project_module_h((string) $parameter['parameter_key']); ?></span>
                                        </div>
                                        <div class="pj-resource-item__meta">
                                            <span><?php echo project_module_h((string) $parameter['parameter_type']); ?></span>
                                            <form class="pj-action-form" data-pj-form
                                                data-endpoint="<?php echo project_module_h($base . '/pm_handler.php'); ?>"
                                                data-refresh="#pj-pm-module">
                                                <input type="hidden" name="action" value="delete_project_parameter">
                                                <input type="hidden" name="parameter_id"
                                                    value="<?php echo (int) $parameter['id']; ?>">
                                                <button type="submit" class="pj-btn pj-btn--danger pj-btn--icon"
                                                    data-pj-submit-button>
                                                    <span class="pj-btn__icon" aria-hidden="true">🗑</span>
                                                    <span class="pj-btn__label">Delete</span>
                                                    <span class="pj-spinner" aria-hidden="true"></span>
                                                </button>
                                                <div class="pj-response pj-response--inline" data-pj-response></div>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (!$card['parameters']): ?>
                                    <div class="pj-empty">No parameters configured yet for this project.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$projectCards): ?>
                        <div class="pj-empty-state">
                            <div class="pj-empty-state__art" aria-hidden="true">
                                <span></span>
                                <span></span>
                                <span></span>
                            </div>
                            <h4>No projects ready for parameter setup</h4>
                            <p>Create a project first, then define parameters and publish it to the assigned lead.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
    <?php
} catch (Throwable $e) {
    ?>
    <section class="pj-shell">
        <div class="pj-card pj-card--hero">
            <div class="pj-card-head">
                <div>
                    <h3>Access Denied / Project Deleted</h3>
                    <p>The workspace could not be loaded at this time.</p>
                </div>
                <span class="pj-badge pj-badge--danger">System Error</span>
            </div>
            <div class="pj-alert pj-alert--danger">
                <?php echo project_module_h($e->getMessage()); ?>
            </div>
        </div>
    </section>
    <?php
}

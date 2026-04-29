<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

project_module_print_assets();
try {
    $pdo = project_module_pdo();
    project_module_require_pl($pdo);

    $currentUserId = project_module_user_id();
    $projects = project_module_fetch_projects($pdo, $currentUserId);
    $staffUsers = project_module_fetch_users($pdo, ['Specialist', 'Interns']);
    $base = rtrim(PROJECT_MODULE_BASE_URL, '/');
    ?>
    <section class="pj-shell" id="pj-pl-module" data-refresh-url="<?php echo project_module_h($base . '/pl_ui.php'); ?>">
        <div class="pj-card">
            <div class="pj-card-head">
                <div>
                    <h2>Project Lead Workspace</h2>
                    <p>Manage testing parameters, feeder staffing, athlete status, and sign-off.</p>
                </div>
                <span class="pj-badge">PL</span>
            </div>
        </div>

        <div class="pj-grid pj-grid--2">
            <div class="pj-card">
                <div class="pj-card-head">
                    <div>
                        <h3>Testing Parameter Preview</h3>
                        <p>Verify the fields defined for each project. If empty, please define them below.</p>
                    </div>
                </div>
                <div class="pj-param-preview-list">
                    <?php foreach ($projects as $project): ?>
                        <?php $params = project_module_fetch_project_parameters($pdo, (int) $project['id']); ?>
                        <div class="pj-param-preview-item">
                            <strong><?php echo project_module_h($project['project_name']); ?></strong>
                            <div class="pj-param-tags">
                                <?php foreach ($params as $p): ?>
                                    <span
                                        class="pj-badge pj-badge--subtle"><?php echo project_module_h($p['parameter_label']); ?></span>
                                <?php endforeach; ?>
                                <?php if (!$params): ?>
                                    <span class="pj-text-muted">No parameters defined.</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="pj-card">
                <div class="pj-card-head">
                    <div>
                        <h3>Add Testing Parameters</h3>
                        <p>Add fields like Height, Weight, Speed, Agility, and more.</p>
                    </div>
                </div>
                <form class="pj-form" data-pj-form
                    data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>" data-refresh="#pj-pl-module">
                    <input type="hidden" name="action" value="add_testing_parameter">
                    <div class="pj-grid pj-grid--2">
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
                        <label>
                            <span>Parameter Type</span>
                            <select name="parameter_type" required>
                                <option value="number">Number</option>
                                <option value="text">Text</option>
                                <option value="select">Select</option>
                            </select>
                        </label>
                    </div>
                    <div class="pj-grid pj-grid--2">
                        <label>
                            <span>Parameter Label</span>
                            <input type="text" name="parameter_label" placeholder="Height (cm)" required>
                        </label>
                    </div>
                    <button type="submit" class="pj-btn">Add Parameter</button>
                    <div class="pj-response" data-pj-response></div>
                </form>
            </div>

            <div class="pj-card">
                <div class="pj-card-head">
                    <div>
                        <h3>Feeder Staffing</h3>
                        <p>Select names from your existing users table to fill the feeder staffing budget.</p>
                    </div>
                </div>
                <form class="pj-form" data-pj-form
                    data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>" data-refresh="#pj-pl-module">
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
                    <div class="pj-response" data-pj-response></div>
                </form>
            </div>
        </div>

        <div class="pj-card">
            <div class="pj-card-head">
                <div>
                    <h3>Current Feeder Staffing</h3>
                    <p>Allocated Specialists and Interns for your feeder groups.</p>
                </div>
            </div>
            <?php if (!$projects): ?>
                <div class="pj-empty">No PL-owned projects yet.</div>
            <?php endif; ?>
            <?php foreach ($projects as $project): ?>
                <?php $staffing = project_module_fetch_project_staffing($pdo, (int) $project['id']); ?>
                <div class="pj-tree-card">
                    <div class="pj-tree-head">
                        <div>
                            <h4><?php echo project_module_h($project['project_name']); ?></h4>
                            <p>Budget target: <?php echo (int) $project['specialist_budget']; ?> Specialists /
                                <?php echo (int) $project['intern_budget']; ?> Interns
                            </p>
                        </div>
                    </div>
                    <div class="pj-table-wrap">
                        <table class="pj-table">
                            <thead>
                                <tr>
                                    <th>Feeder</th>
                                    <th>User</th>
                                    <th>Role</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($staffing as $row): ?>
                                    <tr>
                                        <td><?php echo project_module_h($row['subgroup_name']); ?></td>
                                        <td><?php echo project_module_h($row['username']); ?></td>
                                        <td><?php echo project_module_h($row['staffing_role']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$staffing): ?>
                                    <tr>
                                        <td colspan="3" class="pj-empty">No staffing assigned yet.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="pj-card">
            <div class="pj-card-head">
                <div>
                    <h3>Athlete Status Grid</h3>
                    <p>Green = Complete. Red = Absent/Pending.</p>
                </div>
                <div class="pj-card-actions">
                    <a href="?project_view=specialist" class="pj-btn pj-btn--primary">Start Data Entry</a>
                </div>
            </div>
            <div class="pj-status-grid">
                <?php
                $athletes = [];
                try {
                    $stmt = $pdo->prepare(
                        'SELECT ast.athlete_name, ast.status_flag, s.subgroup_name, p.project_name
                     FROM athlete_status ast
                     INNER JOIN projects p ON p.id = ast.project_id
                     INNER JOIN project_subgroups s ON s.id = ast.subgroup_id
                     WHERE p.project_lead_user_id = :project_lead_user_id
                     ORDER BY ast.captured_at DESC, ast.id DESC
                     LIMIT 40'
                    );
                    $stmt->execute(['project_lead_user_id' => $currentUserId]);
                    $athletes = $stmt->fetchAll();
                } catch (Throwable $e) {
                    $athletes = [];
                }
                ?>
                <?php foreach ($athletes as $athlete): ?>
                    <?php $isComplete = ($athlete['status_flag'] ?? '') === 'Complete'; ?>
                    <div class="pj-athlete-card <?php echo $isComplete ? 'pj-athlete-card--green' : 'pj-athlete-card--red'; ?>">
                        <strong><?php echo project_module_h((string) $athlete['athlete_name']); ?></strong>
                        <span><?php echo project_module_h((string) $athlete['project_name']); ?></span>
                        <span><?php echo project_module_h((string) $athlete['subgroup_name']); ?></span>
                        <em><?php echo project_module_h((string) $athlete['status_flag']); ?></em>
                    </div>
                <?php endforeach; ?>
                <?php if (!$athletes): ?>
                    <div class="pj-empty">No athlete status rows found for your projects.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="pj-card">
            <div class="pj-card-head">
                <div>
                    <h3>Sign Off</h3>
                    <p>Marks the project as completed after feeder data review.</p>
                </div>
            </div>
            <form class="pj-form" data-pj-form data-endpoint="<?php echo project_module_h($base . '/pl_handler.php'); ?>"
                data-refresh="#pj-pl-module">
                <input type="hidden" name="action" value="sign_off_project">
                <div class="pj-grid pj-grid--2">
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
                    <div class="pj-note">
                        Sign-off stores your user id and timestamp on the project.
                    </div>
                </div>
                <button type="submit" class="pj-btn pj-btn--secondary">Sign Off Project</button>
                <div class="pj-response" data-pj-response></div>
            </form>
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

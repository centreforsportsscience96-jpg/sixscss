<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

project_module_print_assets();
try {
    $pdo = project_module_pdo();
    project_module_ensure_schema($pdo);

    $sessionRole = project_module_user_role();
    $isProjectAccessAdmin = project_module_is_access_admin();

    if (!$isProjectAccessAdmin) {
        http_response_code(403);
        ?>
        <section class="pj-shell" id="pj-it-module"
            data-refresh-url="<?php echo project_module_h(rtrim(PROJECT_MODULE_BASE_URL, '/') . '/it_ui.php'); ?>">
            <div class="pj-card pj-card--hero">
                <div class="pj-card-head">
                    <div>
                        <h2>Project Module Access</h2>
                        <p>Your current session role is not allowed to manage PM and PL access.</p>
                    </div>
                    <span class="pj-badge pj-badge--danger">Access Blocked</span>
                </div>
                <div class="pj-alert pj-alert--danger">
                    Signed in as
                    <strong><?php echo project_module_h($sessionRole !== '' ? $sessionRole : 'Unknown'); ?></strong>.
                    Use an IT Support or Super Admin account to grant Project Module roles.
                </div>
            </div>
        </section>
        <?php
        return;
    }

    $excludedRoles = ['Interns', 'Intern', 'Coach', 'Visitors', 'Visitor', 'Director', 'Athlete', 'Athletes'];
    $users = array_values(array_filter(
        project_module_fetch_users($pdo),
        static function (array $user) use ($excludedRoles): bool {
            $role = trim((string) ($user['role'] ?? ''));
            return $role !== '' && !in_array($role, $excludedRoles, true);
        }
    ));
    $activeProjectUsers = project_module_fetch_active_project_roles($pdo);
    $accessHistory = project_module_fetch_access_history($pdo);
    $allProjects = project_module_fetch_project_overview($pdo);
    $base = rtrim(PROJECT_MODULE_BASE_URL, '/');

    // Group active users by base role
    $groupedActive = [
        'Specialist' => [],
        'IT Support' => [],
        'Other' => []
    ];
    foreach ($activeProjectUsers as $pu) {
        $role = project_module_normalize_role($pu['role'] ?? '');
        if (strpos($role, 'specialist') !== false) {
            $groupedActive['Specialist'][] = $pu;
        } elseif (in_array($role, ['it support', 'it', 'super admin', 'admin'], true)) {
            $groupedActive['IT Support'][] = $pu;
        } else {
            $groupedActive['Other'][] = $pu;
        }
    }
    ?>
    <section class="pj-shell" id="pj-it-module" data-refresh-url="<?php echo project_module_h($base . '/it_ui.php'); ?>">
        <div class="pj-card pj-card--hero">
            <div class="pj-hero">
                <div class="pj-hero__content">
                    <span class="pj-kicker">IT Control</span>
                    <h2>Project Module Access Control</h2>
                    <p>Grant Project Manager or Project Lead access without leaving the dashboard. Changes save instantly
                        and refresh the access table in place.</p>
                </div>
                <div class="pj-hero__meta">
                    <span class="pj-badge">Live Role Control</span>
                    <div class="pj-stat-strip">
                        <div class="pj-stat-chip">
                            <strong><?php echo count($users); ?></strong>
                            <span>Users Available</span>
                        </div>
                        <div class="pj-stat-chip">
                            <strong><?php echo count($activeProjectUsers); ?></strong>
                            <span>Active Roles</span>
                        </div>
                    </div>
                </div>
            </div>

            <form class="pj-form pj-access-form" data-pj-form
                data-endpoint="<?php echo project_module_h($base . '/it_handler.php'); ?>" data-refresh="#pj-it-module">
                <input type="hidden" name="action" value="toggle_project_role">

                <div class="pj-access-layout">
                    <div class="pj-access-panel">
                        <div class="pj-field-head">
                            <label for="pj-user-search">Search User</label>
                            <span>Find by username, base role, or ID.</span>
                        </div>
                        <input id="pj-user-search" type="search" class="pj-input pj-input--search"
                            placeholder="Type to filter users..." data-pj-user-filter data-pj-target="#pj-user-select">

                        <label class="pj-sr-only" for="pj-user-select">Select User</label>
                        <select id="pj-user-select" name="user_id" class="pj-user-select" size="8" required
                            data-pj-user-select>
                            <?php foreach ($users as $user): ?>
                                <option value="<?php echo (int) $user['id']; ?>"
                                    data-search="<?php echo project_module_h(strtolower($user['username'] . ' ' . $user['role'] . ' ' . $user['id'])); ?>">
                                    #<?php echo (int) $user['id']; ?> - <?php echo project_module_h($user['username']); ?>
                                    [<?php echo project_module_h($user['role']); ?>]
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="pj-access-panel">
                        <div class="pj-field-head">
                            <label>Project Role</label>
                            <span>Choose the workspace this user should open.</span>
                        </div>
                        <div class="pj-pill-group" role="radiogroup" aria-label="Project role">
                            <label class="pj-pill">
                                <input type="radio" name="role_code" value="PM" checked>
                                <span>Project Manager</span>
                                <small>Planning and hierarchy</small>
                            </label>
                            <label class="pj-pill">
                                <input type="radio" name="role_code" value="PL">
                                <span>Project Lead</span>
                                <small>Testing and staffing</small>
                            </label>
                        </div>

                        <div class="pj-field-head">
                            <label>Status</label>
                            <span>Enable access or revoke it.</span>
                        </div>
                        <div class="pj-segmented">
                            <label class="pj-segmented__item">
                                <input type="radio" name="is_active" value="1" checked>
                                <span>Enable Access</span>
                            </label>
                            <label class="pj-segmented__item">
                                <input type="radio" name="is_active" value="0">
                                <span>Revoke Access</span>
                            </label>
                        </div>

                        <div class="pj-access-actions">
                            <button type="submit" class="pj-btn pj-btn--primary" data-pj-submit-button>
                                <span class="pj-btn__label">Save Access</span>
                                <span class="pj-spinner" aria-hidden="true"></span>
                            </button>
                            <div class="pj-note pj-note--inline">
                                Specialists can be given PM access for the manager view, or PL access for the lead view
                                inside `specialist_dashboard.php?page=projects`.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pj-response" data-pj-response></div>
            </form>
        </div>

        <div class="pj-card">
            <div class="pj-card-head">
                <div>
                    <h3>System Project Registry</h3>
                    <p>Global list of projects with their assigned Managers (PM) and Leads (PL).</p>
                </div>
                <span class="pj-badge"><?php echo count($allProjects); ?> Total</span>
            </div>

            <?php if ($allProjects): ?>
                <div class="pj-table-wrap">
                    <table class="pj-table">
                        <thead>
                            <tr>
                                <th>Project</th>
                                <th>Created By (PM)</th>
                                <th>Project Lead (PL)</th>
                                <th>Created At</th>
                                <th class="pj-table__actions">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allProjects as $p): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo project_module_h($p['project_name']); ?></strong>
                                        <br><small><?php echo project_module_h($p['project_code']); ?></small>
                                    </td>
                                    <td>
                                        <div class="pj-user-cell">
                                            <div class="pj-user-avatar pj-user-avatar--small">
                                                <?php echo strtoupper(substr((string) ($p['pm_name'] ?? '?'), 0, 1)); ?>
                                            </div>
                                            <strong><?php echo project_module_h((string) ($p['pm_name'] ?? 'System')); ?></strong>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="pj-user-cell">
                                            <div class="pj-user-avatar pj-user-avatar--small">
                                                <?php echo strtoupper(substr((string) ($p['pl_name'] ?? '?'), 0, 1)); ?>
                                            </div>
                                            <strong><?php echo project_module_h((string) ($p['pl_name'] ?? 'Not Assigned')); ?></strong>
                                        </div>
                                    </td>
                                    <td>
                                        <span
                                            class="pj-date"><?php echo project_module_h(date('d M Y', strtotime((string) $p['created_at']))); ?></span>
                                    </td>
                                    <td class="pj-table__actions">
                                        <form data-pj-form
                                            data-endpoint="<?php echo project_module_h($base . '/it_handler.php'); ?>"
                                            data-refresh="#pj-it-module"
                                            onsubmit="return confirm('WARNING: This will permanently delete the project and all associated athlete data. Proceed?');">
                                            <input type="hidden" name="action" value="delete_project">
                                            <input type="hidden" name="project_id" value="<?php echo (int) $p['id']; ?>">
                                            <button type="submit" class="pj-btn pj-btn--danger pj-btn--icon" data-pj-submit-button>
                                                <span class="pj-btn__icon" aria-hidden="true">🗑</span>
                                                <span class="pj-btn__label">Delete</span>
                                                <span class="pj-spinner" aria-hidden="true"></span>
                                            </button>
                                            <div class="pj-response pj-response--inline" data-pj-response></div>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="pj-empty">No projects have been created in the registry yet.</div>
            <?php endif; ?>
        </div>

        <div class="pj-card" data-pj-tabs>
            <div class="pj-card-head pj-card-head--tabs">
                <div class="pj-tab-nav" role="tablist">
                    <button class="pj-tab-link is-active" data-pj-tab-button data-target="pj-tab-active" role="tab">
                        Active Assignments
                        <span class="pj-count-chip"><?php echo count($activeProjectUsers); ?></span>
                    </button>
                    <button class="pj-tab-link" data-pj-tab-button data-target="pj-tab-history" role="tab">
                        Assignment History
                        <span class="pj-count-chip"><?php echo count($accessHistory); ?></span>
                    </button>
                </div>

                <div class="pj-card-head__actions">
                    <input type="search" class="pj-input pj-input--small pj-table-search" placeholder="Filter table..."
                        data-pj-table-search>

                    <form data-pj-form data-endpoint="<?php echo project_module_h($base . '/it_handler.php'); ?>"
                        data-refresh="#pj-it-module">
                        <input type="hidden" name="action" value="clear_inactive_roles">
                        <button type="submit" class="pj-btn pj-btn--subtle pj-btn--small" data-pj-submit-button
                            title="Purge users with no active projects">
                            <span class="pj-btn__label">Clear All Inactive</span>
                            <span class="pj-spinner" aria-hidden="true"></span>
                        </button>
                    </form>
                </div>
            </div>

            <div id="pj-tab-active" class="pj-tab-panel is-active" role="tabpanel">
                <?php if ($activeProjectUsers): ?>
                    <div class="pj-table-wrap">
                        <table class="pj-table pj-table--access" data-pj-searchable-table>
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Base Role</th>
                                    <th>Module Access</th>
                                    <th>Assigned At</th>
                                    <th class="pj-table__actions">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($groupedActive as $groupName => $groupUsers): ?>
                                    <?php if ($groupUsers): ?>
                                        <tr class="pj-table-group-row">
                                            <td colspan="5"><?php echo project_module_h($groupName); ?></td>
                                        </tr>
                                        <?php foreach ($groupUsers as $projectUser): ?>
                                            <?php
                                            $roleCode = strtoupper((string) $projectUser['role_code']);
                                            $badgeClass = $roleCode === 'PL' ? 'pj-status-badge--violet' : 'pj-status-badge--green';
                                            $badgeText = $roleCode === 'PL' ? 'Active PL' : 'Active PM';
                                            $searchData = strtolower($projectUser['username'] . ' ' . $projectUser['role'] . ' ' . $projectUser['assigned_projects']);
                                            ?>
                                            <tr data-search-content="<?php echo project_module_h($searchData); ?>">
                                                <td>
                                                    <div class="pj-user-cell">
                                                        <div class="pj-user-avatar">
                                                            <?php echo strtoupper(substr((string) $projectUser['username'], 0, 1)); ?>
                                                        </div>
                                                        <div>
                                                            <strong><?php echo project_module_h((string) $projectUser['username']); ?></strong>
                                                            <span>#<?php echo (int) $projectUser['user_id']; ?></span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span
                                                        class="pj-role-chip"><?php echo project_module_h((string) $projectUser['role']); ?></span>
                                                </td>
                                                <td>
                                                    <div class="pj-access-cell">
                                                        <span
                                                            class="pj-status-badge <?php echo $badgeClass; ?>"><?php echo $badgeText; ?></span>
                                                        <?php if (!empty($projectUser['assigned_projects'])): ?>
                                                            <div class="pj-assigned-list">
                                                                <strong>Projects:</strong>
                                                                <?php echo project_module_h((string) $projectUser['assigned_projects']); ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <div class="pj-assigned-list pj-assigned-list--empty">
                                                                <em>No active projects found.</em>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span
                                                        class="pj-date"><?php echo project_module_h(date('d M Y, h:i A', strtotime((string) $projectUser['assigned_at']))); ?></span>
                                                </td>
                                                <td class="pj-table__actions">
                                                    <form class="pj-action-form" data-pj-form
                                                        data-endpoint="<?php echo project_module_h($base . '/it_handler.php'); ?>"
                                                        data-refresh="#pj-it-module">
                                                        <input type="hidden" name="action" value="toggle_project_role">
                                                        <input type="hidden" name="user_id"
                                                            value="<?php echo (int) $projectUser['user_id']; ?>">
                                                        <input type="hidden" name="role_code"
                                                            value="<?php echo project_module_h($roleCode); ?>">
                                                        <input type="hidden" name="is_active" value="0">
                                                        <button type="submit" class="pj-btn pj-btn--danger pj-btn--icon"
                                                            data-pj-submit-button>
                                                            <span class="pj-btn__icon" aria-hidden="true">🗑</span>
                                                            <span class="pj-btn__label">Revoke</span>
                                                            <span class="pj-spinner" aria-hidden="true"></span>
                                                        </button>
                                                        <div class="pj-response pj-response--inline" data-pj-response></div>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="pj-empty-state">
                        <div class="pj-empty-state__art" aria-hidden="true"><span></span><span></span><span></span></div>
                        <h4>No projects assigned yet</h4>
                        <p>Once you grant PM or PL access, the assignment will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div id="pj-tab-history" class="pj-tab-panel" role="tabpanel" hidden>
                <?php if ($accessHistory): ?>
                    <div class="pj-table-wrap">
                        <table class="pj-table pj-table--access" data-pj-searchable-table>
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>History Context</th>
                                    <th>Module Access</th>
                                    <th>Deleted At</th>
                                    <th class="pj-table__actions">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($accessHistory as $log): ?>
                                    <?php
                                    $searchData = strtolower($log['username'] . ' ' . $log['role'] . ' ' . $log['last_known_project_name']);
                                    ?>
                                    <tr data-search-content="<?php echo project_module_h($searchData); ?>">
                                        <td>
                                            <div class="pj-user-cell">
                                                <div class="pj-user-avatar pj-user-avatar--gray">
                                                    <?php echo strtoupper(substr((string) $log['username'], 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <strong><?php echo project_module_h((string) $log['username']); ?></strong>
                                                    <span>#<?php echo (int) $log['user_id']; ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="pj-role-chip"><?php echo project_module_h((string) $log['role']); ?></span>
                                            <div class="pj-history-label">
                                                Former <?php echo $log['role_code']; ?> for <span
                                                    class="pj-strikethrough"><?php echo project_module_h($log['last_known_project_name']); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="pj-status-badge pj-status-badge--gray">Archived/Completed</span>
                                        </td>
                                        <td>
                                            <span
                                                class="pj-date"><?php echo project_module_h(date('d M Y, h:i A', strtotime((string) $log['deleted_at']))); ?></span>
                                        </td>
                                        <td class="pj-table__actions">
                                            <form class="pj-action-form" data-pj-form
                                                data-endpoint="<?php echo project_module_h($base . '/it_handler.php'); ?>"
                                                data-refresh="#pj-it-module">
                                                <input type="hidden" name="action" value="clear_access_log">
                                                <input type="hidden" name="log_id" value="<?php echo (int) $log['id']; ?>">
                                                <button type="submit" class="pj-btn pj-btn--subtle pj-btn--icon"
                                                    data-pj-submit-button title="Clear from log">
                                                    <span class="pj-btn__icon" aria-hidden="true">🧹</span>
                                                    <span class="pj-btn__label">Clear Log</span>
                                                    <span class="pj-spinner" aria-hidden="true"></span>
                                                </button>
                                                <div class="pj-response pj-response--inline" data-pj-response></div>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="pj-empty-state">
                        <div class="pj-empty-state__art" aria-hidden="true"><span></span><span></span><span></span></div>
                        <h4>No historical records</h4>
                        <p>When projects are deleted, their last known assignments will be archived here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
} catch (Throwable $e) {
    echo '<section class="pj-shell"><div class="pj-alert pj-alert--danger">Project Module failed to load: ' . project_module_h($e->getMessage()) . '</div></section>';
}

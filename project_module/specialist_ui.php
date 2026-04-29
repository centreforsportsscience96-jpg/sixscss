<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

try {
    $pdo = project_module_pdo();
    $currentUserId = project_module_user_id();
    $base = rtrim(PROJECT_MODULE_BASE_URL, '/');

    $assignments = project_module_fetch_specialist_assignments($pdo, $currentUserId);
    $selectedSubgroupId = (int) ($_GET['entry_subgroup_id'] ?? 0);

    $selectedAssignment = null;
    $isStaleSelection = false;
    if ($selectedSubgroupId > 0) {
        foreach ($assignments as $a) {
            if ((int) $a['subgroup_id'] === $selectedSubgroupId) {
                $selectedAssignment = $a;
                break;
            }
        }
        if (!$selectedAssignment) {
            $isStaleSelection = true;
        }
    }

    $parameters = [];
    $athletes = [];
    if ($selectedAssignment) {
        $projectId = (int) $selectedAssignment['project_id'];
        $parameters = project_module_fetch_project_parameters($pdo, $projectId);
        $athletes = project_module_fetch_athletes_by_subgroup($pdo, $selectedSubgroupId);
    }
    ?>
    <section class="pj-shell pj-shell--specialist" id="pj-specialist-module"
        data-refresh-url="<?php echo project_module_h($base . '/specialist_ui.php' . ($selectedSubgroupId ? '?entry_subgroup_id=' . $selectedSubgroupId : '')); ?>">
        <div class="pj-card pj-card--hero">
            <div class="pj-hero">
                <div class="pj-hero__content">
                    <span class="pj-kicker">Specialist Workspace</span>
                    <h2>My Active Projects</h2>
                    <p>Enter data for your assigned feeder groups. Updates are synced in real-time to the Lead Dashboard.
                    </p>
                </div>
            </div>
        </div>

        <div class="pj-grid pj-grid--sidebar">
            <aside class="pj-sidebar">
                <div class="pj-card">
                    <div class="pj-card-head">
                        <h4>Assigned Feeders</h4>
                    </div>
                    <nav class="pj-nav-list">
                        <?php foreach ($assignments as $a): ?>
                            <?php $isActive = (int) $a['subgroup_id'] === $selectedSubgroupId; ?>
                            <a href="?project_view=specialist&entry_subgroup_id=<?php echo (int) $a['subgroup_id']; ?>"
                                class="pj-nav-item <?php echo $isActive ? 'is-active' : ''; ?>">
                                <strong><?php echo project_module_h($a['subgroup_name']); ?></strong>
                                <span><?php echo project_module_h($a['project_name']); ?></span>
                            </a>
                        <?php endforeach; ?>
                        <?php if (!$assignments): ?>
                            <div class="pj-empty">No projects assigned to you yet.</div>
                        <?php endif; ?>
                    </nav>
                </div>
            </aside>

            <main class="pj-main">
                <?php if ($isStaleSelection): ?>
                    <div class="pj-empty-state">
                        <div class="pj-empty-state__art">🚫</div>
                        <h4>Access Denied / Project Deleted</h4>
                        <p>The feeder group you selected is no longer available. It may have been deleted by an administrator or
                            your assignment has been revoked.</p>
                    </div>
                <?php elseif ($selectedAssignment): ?>
                    <div class="pj-card">
                        <div class="pj-card-head">
                            <div>
                                <h3>Data Entry Grid: <?php echo project_module_h($selectedAssignment['subgroup_name']); ?></h3>
                                <p><?php echo project_module_h($selectedAssignment['project_name']); ?>
                                    (<?php echo project_module_h($selectedAssignment['project_code']); ?>)</p>
                            </div>
                            <div class="pj-badge">Staff: <?php echo project_module_h($selectedAssignment['staffing_role']); ?>
                            </div>
                        </div>

                        <?php if (!$parameters): ?>
                            <div class="pj-alert pj-alert--warning">
                                <strong>No parameters defined.</strong> Contact your Project Lead to configure the testing fields
                                for this project.
                            </div>
                        <?php else: ?>
                            <div class="pj-table-wrap">
                                <table class="pj-table pj-table--entry">
                                    <thead>
                                        <tr>
                                            <th>Athlete</th>
                                            <?php foreach ($parameters as $p): ?>
                                                <th><?php echo project_module_h($p['parameter_label']); ?></th>
                                            <?php endforeach; ?>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($athletes as $athlete): ?>
                                            <?php
                                            $payload = json_decode((string) ($athlete['captured_payload'] ?? '{}'), true);
                                            $isComplete = ($athlete['status_flag'] ?? '') === 'Complete';
                                            ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo project_module_h((string) $athlete['athlete_name']); ?></strong>
                                                    <br><small><?php echo project_module_h((string) ($athlete['athlete_identifier'] ?? '')); ?></small>
                                                </td>
                                                <form data-pj-form
                                                    data-endpoint="<?php echo project_module_h($base . '/specialist_handler.php'); ?>"
                                                    data-refresh="#pj-specialist-module">
                                                    <input type="hidden" name="action" value="save_athlete_data">
                                                    <input type="hidden" name="athlete_id" value="<?php echo (int) $athlete['id']; ?>">
                                                    <input type="hidden" name="subgroup_id" value="<?php echo $selectedSubgroupId; ?>">

                                                    <?php foreach ($parameters as $p): ?>
                                                        <?php
                                                        $key = $p['parameter_key'];
                                                        $val = $payload['data'][$key] ?? '';
                                                        ?>
                                                        <td>
                                                            <?php if ($p['parameter_type'] === 'select'): ?>
                                                                <select name="data[<?php echo project_module_h($key); ?>]">
                                                                    <option value="">-</option>
                                                                    <option value="Yes" <?php echo $val === 'Yes' ? 'selected' : ''; ?>>Yes
                                                                    </option>
                                                                    <option value="No" <?php echo $val === 'No' ? 'selected' : ''; ?>>No</option>
                                                                </select>
                                                            <?php elseif ($p['parameter_type'] === 'number'): ?>
                                                                <input type="number" step="0.01"
                                                                    name="data[<?php echo project_module_h($key); ?>]"
                                                                    value="<?php echo project_module_h((string) $val); ?>" placeholder="0.00">
                                                            <?php else: ?>
                                                                <input type="text" name="data[<?php echo project_module_h($key); ?>]"
                                                                    value="<?php echo project_module_h((string) $val); ?>" placeholder="...">
                                                            <?php endif; ?>
                                                        </td>
                                                    <?php endforeach; ?>

                                                    <td>
                                                        <span
                                                            class="pj-status <?php echo $isComplete ? 'pj-status--green' : 'pj-status--red'; ?>">
                                                            <?php echo $isComplete ? 'Complete' : 'Pending'; ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <button type="submit" class="pj-btn pj-btn--small pj-btn--primary"
                                                            data-pj-submit-button>
                                                            <span class="pj-btn__label">Save</span>
                                                            <span class="pj-spinner" aria-hidden="true"></span>
                                                        </button>
                                                        <div class="pj-response pj-response--inline" data-pj-response></div>
                                                    </td>
                                                </form>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!$athletes): ?>
                                            <tr>
                                                <td colspan="<?php echo count($parameters) + 3; ?>" class="pj-empty">No athletes found
                                                    for this feeder.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="pj-empty-state">
                        <div class="pj-empty-state__art">📂</div>
                        <h4>Select a feeder to start data entry</h4>
                        <p>Choose one of your assigned groups from the sidebar to view the athlete list and enter testing
                            results.</p>
                    </div>
                <?php endif; ?>
            </main>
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

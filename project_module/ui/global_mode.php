<?php
declare(strict_types=1);

/**
 * Global Mode Panel
 * -----------------
 * Renders the Tier → Category → Sections → Groups → Parameters workspace.
 * Standalone: can be included by mode_selector.php OR rendered directly.
 *
 * Reuses .pj- styling for consistency with the rest of the project module.
 */

$pj_project_module_root = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $pj_project_module_root . DIRECTORY_SEPARATOR . 'project_bootstrap.php';

if (!defined('PJ_MODE_GLOBAL_INCLUDED')) {
    define('PJ_MODE_GLOBAL_INCLUDED', true);
}

$pj_global_handler_base = rtrim(PROJECT_MODULE_BASE_URL, '/') . '/handlers';

require_once $pj_project_module_root . DIRECTORY_SEPARATOR . 'handlers' . DIRECTORY_SEPARATOR . '_modes_lib.php';
$pj_available_tiers = pj_modes_list_tiers();
$pj_taxonomy = (array) (pj_modes_load_category_map()['categories'] ?? []);
?>
<div class="pj-card" data-pj-global-mode
    data-handler="<?php echo project_module_h($pj_global_handler_base . '/parameter_handler.php'); ?>"
    data-tier-handler="<?php echo project_module_h($pj_global_handler_base . '/tier_handler.php'); ?>"
    data-category-handler="<?php echo project_module_h($pj_global_handler_base . '/category_handler.php'); ?>">

    <div class="pj-card-head">
        <div>
            <h3>Global Parameters</h3>
            <p>Flow: <strong>Tier → Category → Sections → Groups → Parameters</strong>. Use this for common
                testing, anthropometry, universal athlete assessments, and registration-linked metrics.</p>
        </div>
        <span class="pj-badge pj-badge--subtle">Mode 1</span>
    </div>

    <div class="pj-card pj-card--nested" style="background: #fff;">
        <div class="pj-grid pj-grid--2" style="gap: 1rem;">
            <div class="pj-form-group">
                <label><span>Select Tier</span></label>
                <div class="pj-custom-select-wrap">
                    <select class="pj-select-btn" data-pj-global-tier>
                        <?php if (!$pj_available_tiers): ?>
                            <option value="">No tier files found in config/global/</option>
                        <?php else: ?>
                            <?php foreach ($pj_available_tiers as $tier): ?>
                                <option value="<?php echo (int) $tier['tier']; ?>">
                                    <?php echo project_module_h((string) $tier['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <span class="pj-select-icon">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m6 9 6 6 6-6" />
                        </svg>
                    </span>
                </div>
            </div>

            <div class="pj-form-group">
                <label><span>Select Category</span></label>
                <div class="pj-custom-select-wrap">
                    <select class="pj-select-btn" data-pj-global-category>
                        <option value="All">All Categories</option>
                        <?php foreach ($pj_taxonomy as $cat): ?>
                            <option value="<?php echo project_module_h((string) ($cat['key'] ?? '')); ?>">
                                <?php echo project_module_h((string) ($cat['label'] ?? '')); ?>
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
    </div>

    <div class="pj-accordion-container" data-pj-global-results style="margin-top: 1.5rem;">
        <div class="pj-empty-state" style="padding: 2rem 0;">
            <p>Loading global tier parameters...</p>
        </div>
    </div>

    <div class="pj-card-footer"
        style="padding: 1rem 1.5rem; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; gap: 1rem;">
        <div data-pj-global-summary style="font-size: 0.85rem; color: #64748b;">No parameters chosen.</div>
        <button type="button" class="pj-btn pj-btn--ghost pj-btn--sm" data-pj-global-clear>Clear Selection</button>
    </div>
</div>

<?php
declare(strict_types=1);

/**
 * Sport Mode Panel
 * ----------------
 * Renders the Sport → Domain → Test → Parameters workspace.
 * Standalone: can be included by mode_selector.php OR rendered directly.
 *
 * Reuses .pj- styling for consistency with the rest of the project module.
 */

$pj_project_module_root = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $pj_project_module_root . DIRECTORY_SEPARATOR . 'project_bootstrap.php';

if (!defined('PJ_MODE_SPORT_INCLUDED')) {
    define('PJ_MODE_SPORT_INCLUDED', true);
}

$pj_sport_handler_base = rtrim(PROJECT_MODULE_BASE_URL, '/') . '/handlers';

// Discover available sports via the new library so we never break if a sport JSON is missing.
require_once $pj_project_module_root . DIRECTORY_SEPARATOR . 'handlers' . DIRECTORY_SEPARATOR . '_modes_lib.php';
$pj_available_sports = pj_modes_list_sports();
$pj_taxonomy = (array) (pj_modes_load_category_map()['categories'] ?? []);
?>
<div class="pj-card" data-pj-sport-mode
    data-handler="<?php echo project_module_h($pj_sport_handler_base . '/parameter_handler.php'); ?>"
    data-category-handler="<?php echo project_module_h($pj_sport_handler_base . '/category_handler.php'); ?>">

    <div class="pj-card-head">
        <div>
            <h3>Sport Parameters</h3>
            <p>Flow: <strong>Sport → Domain → Test → Parameters</strong>. Use this for sport-specific testing,
                execution workflows, and advanced testing.</p>
        </div>
        <span class="pj-badge pj-badge--subtle">Mode 2</span>
    </div>

    <div class="pj-card pj-card--nested" style="background: #fff;">
        <div class="pj-grid pj-grid--3" style="gap: 1rem;">
            <div class="pj-form-group">
                <label><span>Select Sport</span></label>
                <div class="pj-custom-select-wrap">
                    <select class="pj-select-btn" data-pj-sport-select>
                        <option value="">Select a sport...</option>
                        <?php foreach ($pj_available_sports as $sport): ?>
                            <option value="<?php echo project_module_h($sport['slug']); ?>">
                                <?php echo project_module_h($sport['label']); ?>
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

            <div class="pj-form-group">
                <label><span>Select Tier</span></label>
                <div class="pj-custom-select-wrap">
                    <select class="pj-select-btn" data-pj-sport-tier>
                        <option value="1">Tier 1</option>
                        <option value="2">Tier 2</option>
                        <option value="3">Tier 3</option>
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
                    <select class="pj-select-btn" data-pj-sport-category>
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

    <div class="pj-accordion-container" data-pj-sport-results style="margin-top: 1.5rem;">
        <div class="pj-empty-state" style="padding: 2rem 0;">
            <p>Select a sport to load parameters.</p>
        </div>
    </div>

    <div class="pj-card-footer"
        style="padding: 1rem 1.5rem; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; gap: 1rem;">
        <div data-pj-sport-summary style="font-size: 0.85rem; color: #64748b;">No parameters chosen.</div>
        <button type="button" class="pj-btn pj-btn--ghost pj-btn--sm" data-pj-sport-clear>Clear Selection</button>
    </div>
</div>

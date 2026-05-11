<?php
declare(strict_types=1);

/**
 * Mode Selector
 * -------------
 * Renders the Global vs Sport mode toggle for the new Parameter & Mapping system.
 *
 * Usage:
 *   include __DIR__ . '/project_module/ui/mode_selector.php';
 *
 * Or, to render both panels with the toggle wired up automatically:
 *   $pj_render_full_modes_workspace = true;
 *   include __DIR__ . '/project_module/ui/mode_selector.php';
 *
 * Reuses existing .pj- styles so the UI matches the rest of the module.
 */

$pj_project_module_root = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$pj_project_module_ui_root = $pj_project_module_root . DIRECTORY_SEPARATOR . 'ui';
require_once $pj_project_module_root . DIRECTORY_SEPARATOR . 'project_bootstrap.php';

project_module_print_assets();

$pj_modes_base = rtrim(PROJECT_MODULE_BASE_URL, '/');
$pj_render_full_modes_workspace = isset($pj_render_full_modes_workspace) ? (bool) $pj_render_full_modes_workspace : false;
$pj_modes_initial = strtolower((string) ($_GET['parameter_mode'] ?? 'global'));
if (!in_array($pj_modes_initial, ['global', 'sport'], true)) {
    $pj_modes_initial = 'global';
}
?>
<section class="pj-shell" id="pj-modes-shell"
    data-pj-modes-root
    data-handler-base="<?php echo project_module_h($pj_modes_base . '/handlers'); ?>"
    data-config-base="<?php echo project_module_h($pj_modes_base . '/config'); ?>"
    data-initial-mode="<?php echo project_module_h($pj_modes_initial); ?>">

    <div class="pj-card pj-card--hero">
        <div class="pj-hero">
            <div class="pj-hero__content">
                <span class="pj-kicker">Parameters &amp; Mapping</span>
                <h2>Choose a Parameter Source</h2>
                <p>Pick <strong>Global Parameters</strong> for cross-sport baselines, anthropometry, and registration-linked
                    metrics — or <strong>Sport Parameters</strong> for sport-specific testing and execution flows.</p>
            </div>
            <div class="pj-hero__meta">
                <span class="pj-badge">Mode-based</span>
            </div>
        </div>

        <div class="pj-segmented-control" role="tablist" aria-label="Parameter mode" data-pj-mode-toggle>
            <button type="button" class="pj-segment<?php echo $pj_modes_initial === 'global' ? ' is-active' : ''; ?>"
                data-pj-mode="global" role="tab" aria-selected="<?php echo $pj_modes_initial === 'global' ? 'true' : 'false'; ?>"
                aria-controls="pj-mode-panel-global">
                <span class="pj-segment-label">Global Parameters</span>
                <span class="pj-segment-sub">Tier → Category → Sections → Groups → Parameters</span>
            </button>
            <button type="button" class="pj-segment<?php echo $pj_modes_initial === 'sport' ? ' is-active' : ''; ?>"
                data-pj-mode="sport" role="tab" aria-selected="<?php echo $pj_modes_initial === 'sport' ? 'true' : 'false'; ?>"
                aria-controls="pj-mode-panel-sport">
                <span class="pj-segment-label">Sport Parameters</span>
                <span class="pj-segment-sub">Sport → Domain → Test → Parameters</span>
            </button>
        </div>
    </div>

    <?php if ($pj_render_full_modes_workspace): ?>
        <div id="pj-mode-panel-global" class="pj-tab-panel<?php echo $pj_modes_initial === 'global' ? ' is-active' : ''; ?>"
            data-pj-mode-panel="global" <?php echo $pj_modes_initial === 'global' ? '' : 'hidden'; ?>>
            <?php require_once $pj_project_module_ui_root . DIRECTORY_SEPARATOR . 'global_mode.php'; ?>
        </div>

        <div id="pj-mode-panel-sport" class="pj-tab-panel<?php echo $pj_modes_initial === 'sport' ? ' is-active' : ''; ?>"
            data-pj-mode-panel="sport" <?php echo $pj_modes_initial === 'sport' ? '' : 'hidden'; ?>>
            <?php require_once $pj_project_module_ui_root . DIRECTORY_SEPARATOR . 'sport_mode.php'; ?>
        </div>
    <?php endif; ?>
</section>

<?php
$pj_modes_js = [
    $pj_modes_base . '/js/parameter_renderer.js',
    $pj_modes_base . '/js/sport_mode.js',
    $pj_modes_base . '/js/global_mode.js',
    $pj_modes_base . '/js/modes.js',
];
foreach ($pj_modes_js as $jsPath) {
    $resolved = $pj_project_module_root . substr($jsPath, strlen($pj_modes_base));
    $version = is_file($resolved) ? (string) filemtime($resolved) : '1';
    echo '<script defer src="' . project_module_h($jsPath . '?v=' . $version) . '"></script>' . "\n";
}

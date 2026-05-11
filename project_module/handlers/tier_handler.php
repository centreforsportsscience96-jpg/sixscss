<?php
declare(strict_types=1);

/**
 * Tier Handler
 * ------------
 * Lists tiers available for the Global Parameters mode. Designed to be the
 * single source of truth for the tier dropdown in the new mode-based UI.
 *
 * Endpoints (GET):
 *   ?action=list                — returns all tier files in config/global/
 *   ?action=summary             — compact summary (tier number + label only)
 *   ?action=get&tier=1          — returns the full tier doc (tier1.json)
 */

$pj_project_module_handlers_root = realpath(__DIR__) ?: __DIR__;
require_once $pj_project_module_handlers_root . DIRECTORY_SEPARATOR . '_modes_lib.php';

$action = (string) ($_GET['action'] ?? $_REQUEST['action'] ?? '');

try {
    switch ($action) {
        case 'list':
            pj_modes_send(['ok' => true, 'tiers' => pj_modes_list_tiers()]);
            break;

        case 'summary':
            $tiers = array_map(static function (array $t): array {
                return ['tier' => $t['tier'], 'label' => $t['label']];
            }, pj_modes_list_tiers());
            pj_modes_send(['ok' => true, 'tiers' => $tiers]);
            break;

        case 'get':
            $tier = (int) ($_GET['tier'] ?? 0);
            $data = pj_modes_load_tier($tier);
            if ($data === null) {
                pj_modes_send(['ok' => false, 'message' => 'Tier ' . $tier . ' not found.'], 404);
            }
            pj_modes_send(['ok' => true, 'tier' => $data]);
            break;

        default:
            pj_modes_send([
                'ok' => false,
                'message' => 'Unknown action. Supported: list, summary, get.',
            ], 400);
    }
} catch (Throwable $e) {
    pj_modes_send(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()], 500);
}

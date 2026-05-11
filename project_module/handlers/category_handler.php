<?php
declare(strict_types=1);

/**
 * Category Handler
 * ----------------
 * Returns the unified category taxonomy plus context-specific category
 * availability for either Sport Mode or Global Mode.
 *
 * Endpoints (GET):
 *   ?action=taxonomy
 *   ?action=for_sport&sport=athletics
 *   ?action=for_tier&tier=1
 *   ?action=domain_map           — raw sport_domain → category lookup
 */

$pj_project_module_handlers_root = realpath(__DIR__) ?: __DIR__;
require_once $pj_project_module_handlers_root . DIRECTORY_SEPARATOR . '_modes_lib.php';

$action = (string) ($_GET['action'] ?? $_REQUEST['action'] ?? '');

try {
    switch ($action) {
        case 'taxonomy':
            $catMap = pj_modes_load_category_map();
            pj_modes_send([
                'ok' => true,
                'categories' => (array) ($catMap['categories'] ?? []),
            ]);
            break;

        case 'for_sport':
            $sport = (string) ($_GET['sport'] ?? '');
            if ($sport === '') {
                pj_modes_send(['ok' => false, 'message' => 'Missing sport parameter.'], 422);
            }
            pj_modes_send([
                'ok' => true,
                'mode' => 'sport',
                'sport' => $sport,
                'context' => pj_modes_list_categories('sport', $sport),
            ]);
            break;

        case 'for_tier':
            $tier = (int) ($_GET['tier'] ?? 0);
            if ($tier <= 0) {
                pj_modes_send(['ok' => false, 'message' => 'Missing or invalid tier parameter.'], 422);
            }
            pj_modes_send([
                'ok' => true,
                'mode' => 'global',
                'tier' => $tier,
                'context' => pj_modes_list_categories('global', (string) $tier),
            ]);
            break;

        case 'domain_map':
            $catMap = pj_modes_load_category_map();
            pj_modes_send([
                'ok' => true,
                'sport_domain_to_category' => (array) ($catMap['sport_domain_to_category'] ?? []),
                'global_category_to_taxonomy' => (array) ($catMap['global_category_to_taxonomy'] ?? []),
            ]);
            break;

        default:
            pj_modes_send([
                'ok' => false,
                'message' => 'Unknown action. Supported: taxonomy, for_sport, for_tier, domain_map.',
            ], 400);
    }
} catch (Throwable $e) {
    pj_modes_send(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()], 500);
}

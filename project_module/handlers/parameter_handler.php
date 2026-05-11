<?php
declare(strict_types=1);

/**
 * Parameter Handler
 * -----------------
 * Mode-based JSON endpoint for the new Parameter & Mapping system.
 *
 * Modes:
 *   - global : Tier → Category → Sections → Groups → Parameters
 *   - sport  : Sport → Domain → Test → Parameters  (existing JSON shape)
 *
 * Endpoints (all GET unless stated):
 *   ?action=list_modes
 *   ?action=list_sports
 *   ?action=get_sport&sport=athletics
 *   ?action=get_tier&tier=1
 *   ?action=get_parameters&mode=sport&sport=athletics&tier=2&category=Performance
 *   ?action=get_parameters&mode=global&tier=1&category=anthropometry
 *   ?action=get_unit_map
 */

$pj_project_module_handlers_root = realpath(__DIR__) ?: __DIR__;
require_once $pj_project_module_handlers_root . DIRECTORY_SEPARATOR . '_modes_lib.php';

$action = (string) ($_GET['action'] ?? $_REQUEST['action'] ?? '');

try {
    switch ($action) {
        case 'list_modes':
            pj_modes_send([
                'ok' => true,
                'modes' => [
                    [
                        'key' => 'global',
                        'label' => 'Global Parameters',
                        'flow' => 'Tier → Category → Sections → Groups → Parameters',
                        'description' => 'Common testing, anthropometry, universal athlete assessments, registration-linked metrics.',
                    ],
                    [
                        'key' => 'sport',
                        'label' => 'Sport Parameters',
                        'flow' => 'Sport → Domain → Test → Parameters',
                        'description' => 'Sport-specific testing, execution workflows, performance science, advanced testing.',
                    ],
                ],
            ]);
            break;

        case 'list_sports':
            pj_modes_send([
                'ok' => true,
                'sports' => pj_modes_list_sports(),
            ]);
            break;

        case 'get_sport':
            $sport = (string) ($_GET['sport'] ?? '');
            $data = pj_modes_load_sport($sport);
            if ($data === null) {
                pj_modes_send(['ok' => false, 'message' => 'Sport config not found.'], 404);
            }
            pj_modes_send(['ok' => true, 'sport' => $data]);
            break;

        case 'get_tier':
            $tier = (int) ($_GET['tier'] ?? 0);
            $data = pj_modes_load_tier($tier);
            if ($data === null) {
                pj_modes_send(['ok' => false, 'message' => 'Tier config not found.'], 404);
            }
            pj_modes_send(['ok' => true, 'tier' => $data]);
            break;

        case 'get_unit_map':
            pj_modes_send(['ok' => true, 'units' => pj_modes_load_unit_map()]);
            break;

        case 'get_parameters':
            $mode = strtolower((string) ($_GET['mode'] ?? ''));
            $tier = (int) ($_GET['tier'] ?? 0);
            $category = (string) ($_GET['category'] ?? 'All');

            if ($mode === 'sport') {
                $sportSlug = (string) ($_GET['sport'] ?? '');
                $sport = pj_modes_load_sport($sportSlug);
                if ($sport === null) {
                    pj_modes_send(['ok' => false, 'message' => 'Sport config not found.'], 404);
                }
                pj_modes_send([
                    'ok' => true,
                    'mode' => 'sport',
                    'sport' => $sport['sport'] ?? $sportSlug,
                    'tier' => $tier,
                    'category' => $category,
                    'domains' => pj_modes_filter_sport_parameters($sport, $tier, $category),
                ]);
            }

            if ($mode === 'global') {
                $tierData = pj_modes_load_tier($tier > 0 ? $tier : 1);
                if ($tierData === null) {
                    pj_modes_send(['ok' => false, 'message' => 'Tier config not found.'], 404);
                }
                pj_modes_send([
                    'ok' => true,
                    'mode' => 'global',
                    'tier' => $tierData['tier'] ?? $tier,
                    'label' => $tierData['label'] ?? '',
                    'category' => $category,
                    'categories' => pj_modes_filter_global_parameters($tierData, $category),
                ]);
            }

            pj_modes_send(['ok' => false, 'message' => 'Unknown mode. Use mode=sport or mode=global.'], 422);
            break;

        default:
            pj_modes_send([
                'ok' => false,
                'message' => 'Unknown action. Supported: list_modes, list_sports, get_sport, get_tier, get_unit_map, get_parameters.',
            ], 400);
    }
} catch (Throwable $e) {
    pj_modes_send(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()], 500);
}

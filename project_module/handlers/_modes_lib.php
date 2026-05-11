<?php
declare(strict_types=1);

/**
 * Shared library for mode-based parameter handlers.
 * Loaded by parameter_handler.php, tier_handler.php, category_handler.php.
 *
 * Pure helpers — no dispatch, no headers, no exits at include time.
 */

$pj_project_module_root = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $pj_project_module_root . DIRECTORY_SEPARATOR . 'project_bootstrap.php';

if (!function_exists('pj_modes_config_root')) {
    function pj_modes_config_root(): string
    {
        return realpath(__DIR__ . '/../config') ?: (__DIR__ . '/../config');
    }
}

if (!function_exists('pj_modes_read_json')) {
    function pj_modes_read_json(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = (string) file_get_contents($path);
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }
}

if (!function_exists('pj_modes_send')) {
    function pj_modes_send(array $payload, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        echo json_encode($payload);
        exit;
    }
}

if (!function_exists('pj_modes_safe_slug')) {
    function pj_modes_safe_slug(string $value): string
    {
        $value = strtolower(trim($value));
        return (string) preg_replace('/[^a-z0-9_\-]/', '', $value);
    }
}

if (!function_exists('pj_modes_load_sport')) {
    /**
     * Loads a sport JSON file from the canonical config/sports/ folder.
     * config/sports/ is the single source of truth for sport configs.
     */
    function pj_modes_load_sport(string $sport): ?array
    {
        $slug = pj_modes_safe_slug($sport);
        if ($slug === '') {
            return null;
        }
        $root = pj_modes_config_root();
        return pj_modes_read_json($root . '/sports/' . $slug . '.json');
    }
}

if (!function_exists('pj_modes_load_tier')) {
    function pj_modes_load_tier(int $tier): ?array
    {
        if ($tier < 1) {
            return null;
        }
        $root = pj_modes_config_root();
        return pj_modes_read_json($root . '/global/tier' . $tier . '.json');
    }
}

if (!function_exists('pj_modes_load_category_map')) {
    function pj_modes_load_category_map(): array
    {
        $root = pj_modes_config_root();
        $map = pj_modes_read_json($root . '/mappings/category_map.json');
        return is_array($map) ? $map : [];
    }
}

if (!function_exists('pj_modes_load_unit_map')) {
    function pj_modes_load_unit_map(): array
    {
        $root = pj_modes_config_root();
        $map = pj_modes_read_json($root . '/mappings/unit_map.json');
        return is_array($map) ? $map : [];
    }
}

if (!function_exists('pj_modes_list_sports')) {
    function pj_modes_list_sports(): array
    {
        $root = pj_modes_config_root();
        $sportsDir = $root . '/sports';
        $sports = [];

        if (!is_dir($sportsDir)) {
            return $sports;
        }

        foreach ((array) glob($sportsDir . '/*.json') as $path) {
            $slug = strtolower(pathinfo((string) $path, PATHINFO_FILENAME));
            if ($slug === '') {
                continue;
            }
            $data = pj_modes_read_json((string) $path) ?: [];
            $sports[] = [
                'slug' => $slug,
                'label' => (string) ($data['sport'] ?? ucfirst($slug)),
                'source' => 'sports/' . $slug . '.json',
            ];
        }

        usort($sports, static function (array $a, array $b): int {
            return strcasecmp((string) $a['label'], (string) $b['label']);
        });
        return $sports;
    }
}

if (!function_exists('pj_modes_list_tiers')) {
    function pj_modes_list_tiers(): array
    {
        $root = pj_modes_config_root();
        $globalDir = $root . '/global';
        $tiers = [];
        if (!is_dir($globalDir)) {
            return $tiers;
        }
        foreach ((array) glob($globalDir . '/tier*.json') as $path) {
            $base = pathinfo((string) $path, PATHINFO_FILENAME);
            if (!preg_match('/^tier(\d+)$/i', $base, $matches)) {
                continue;
            }
            $tierNumber = (int) $matches[1];
            $data = pj_modes_read_json((string) $path) ?: [];
            $tiers[] = [
                'tier' => $tierNumber,
                'label' => (string) ($data['label'] ?? ('Tier ' . $tierNumber)),
                'description' => (string) ($data['description'] ?? ''),
                'category_count' => count((array) ($data['categories'] ?? [])),
                'source' => 'global/' . $base . '.json',
            ];
        }
        usort($tiers, static function (array $a, array $b): int {
            return $a['tier'] <=> $b['tier'];
        });
        return $tiers;
    }
}

if (!function_exists('pj_modes_list_categories')) {
    /**
     * Returns the unified category taxonomy plus any context-specific categories
     * discovered in a sport JSON or a tier JSON.
     */
    function pj_modes_list_categories(string $mode = '', string $context = ''): array
    {
        $catMap = pj_modes_load_category_map();
        $taxonomy = (array) ($catMap['categories'] ?? []);

        if ($mode === 'sport' && $context !== '') {
            $sport = pj_modes_load_sport($context);
            if ($sport !== null) {
                $domainMap = (array) ($catMap['sport_domain_to_category'] ?? []);
                $found = [];
                foreach ((array) ($sport['domains'] ?? []) as $domain) {
                    $name = (string) ($domain['name'] ?? '');
                    $cat = (string) ($domain['category'] ?? ($domainMap[$name] ?? ''));
                    if ($cat !== '') {
                        $found[$cat] = true;
                    }
                }
                if ($found) {
                    return [
                        'taxonomy' => $taxonomy,
                        'available' => array_values(array_keys($found)),
                    ];
                }
            }
        }

        if ($mode === 'global' && $context !== '') {
            $tier = (int) $context;
            $tierData = pj_modes_load_tier($tier);
            if ($tierData !== null) {
                $found = [];
                foreach ((array) ($tierData['categories'] ?? []) as $cat) {
                    $found[(string) ($cat['name'] ?? '')] = true;
                }
                return [
                    'taxonomy' => $taxonomy,
                    'available' => array_values(array_keys($found)),
                ];
            }
        }

        return [
            'taxonomy' => $taxonomy,
            'available' => array_values(array_map(
                static function (array $c): string {
                    return (string) ($c['key'] ?? '');
                },
                $taxonomy
            )),
        ];
    }
}

if (!function_exists('pj_modes_filter_sport_parameters')) {
    function pj_modes_filter_sport_parameters(array $sport, int $tier, string $category): array
    {
        $catMap = pj_modes_load_category_map();
        $domainMap = (array) ($catMap['sport_domain_to_category'] ?? []);
        $domains = (array) ($sport['domains'] ?? []);
        $output = [];

        foreach ($domains as $domain) {
            $domainName = (string) ($domain['name'] ?? '');
            $domainCategory = (string) ($domain['category'] ?? ($domainMap[$domainName] ?? 'Physical'));

            if ($category !== '' && $category !== 'All' && strcasecmp($domainCategory, $category) !== 0) {
                continue;
            }

            $tests = [];
            foreach ((array) ($domain['tests'] ?? []) as $test) {
                $params = [];
                foreach ((array) ($test['parameters'] ?? []) as $p) {
                    $tiers = (array) ($p['tiers'] ?? []);
                    $matchesTier = false;
                    if ($category !== '' && $category !== 'All') {
                        // Matches the relaxed-tier behavior used by the existing JS loader.
                        $matchesTier = true;
                    } elseif ($tier <= 0) {
                        $matchesTier = true;
                    } elseif ($tier === 1) {
                        $matchesTier = in_array(1, $tiers, true);
                    } elseif ($tier === 2) {
                        $matchesTier = in_array(1, $tiers, true) || in_array(2, $tiers, true);
                    } else {
                        $matchesTier = true;
                    }
                    if (!$matchesTier) {
                        continue;
                    }
                    $params[] = [
                        'name' => (string) ($p['name'] ?? ''),
                        'unit' => (string) ($p['unit'] ?? ''),
                        'tiers' => $tiers,
                        'label' => trim(((string) ($p['name'] ?? '')) . ' (' . ((string) ($p['unit'] ?? '')) . ')'),
                    ];
                }
                if ($params) {
                    $tests[] = [
                        'name' => (string) ($test['name'] ?? ''),
                        'parameters' => $params,
                    ];
                }
            }

            if ($tests) {
                $output[] = [
                    'name' => $domainName,
                    'category' => $domainCategory,
                    'tests' => $tests,
                ];
            }
        }
        return $output;
    }
}

if (!function_exists('pj_modes_filter_global_parameters')) {
    function pj_modes_filter_global_parameters(array $tierData, string $category): array
    {
        $categories = (array) ($tierData['categories'] ?? []);
        if ($category === '' || $category === 'All') {
            return $categories;
        }
        $needle = strtolower($category);
        return array_values(array_filter(
            $categories,
            static function (array $cat) use ($needle): bool {
                $name = strtolower((string) ($cat['name'] ?? ''));
                $key = strtolower((string) ($cat['key'] ?? ''));
                return $name === $needle || $key === $needle;
            }
        ));
    }
}

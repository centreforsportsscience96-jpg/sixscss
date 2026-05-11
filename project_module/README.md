# Project Module

Isolated PHP project workspace for your existing sidebar-based dashboards.

## Files

- `project_schema.sql`
- `project_bootstrap.php`
- `project_router.php`
- `it_ui.php`
- `it_handler.php`
- `pm_ui.php`
- `pm_handler.php`
- `pl_ui.php`
- `pl_handler.php`
- `project_styles.css`
- `project_scripts.js`

## Router Include

```php
include __DIR__ . '/project_module/project_router.php';
```

## Sidebar Link

```php
<a href="project_module/project_router.php" class="...">Project Module</a>
```

## Notes

- 3rd-level subgroup rows are treated as feeder groups.
- All handlers return JSON.
- All module CSS uses the `.pj-` prefix.

---

## Mode-Based Parameters & Mapping (new)

The Parameters & Mapping system now supports two independent loading modes that
sit alongside (and do **not** replace) the existing PL/PM workflow.

### Mode 1 — Global Parameters

`Tier → Category → Sections → Groups → Parameters`

Use for common testing, anthropometry, universal athlete assessments, and
registration-linked metrics. Tier files live in `config/global/`.

### Mode 2 — Sport Parameters

`Sport → Domain → Test → Parameters`

Use for sport-specific testing, execution workflows, performance science, and
advanced testing. Sport JSON files live in `config/sports/` — this is the
single canonical source for sport configs.

### Folder Layout

```
project_module/
├── config/
│   ├── sports/                  Sport JSONs (athletics, kabaddi, football, …)
│   ├── global/                  tier1.json, tier2.json (extend with tier3+)
│   └── mappings/                category_map.json, unit_map.json
├── ui/
│   ├── mode_selector.php        Renders the Global vs Sport toggle
│   ├── sport_mode.php           Sport workspace panel
│   └── global_mode.php          Global workspace panel
├── js/
│   ├── modes.js                 Mode switching controller
│   ├── sport_mode.js            Sport panel controller
│   ├── global_mode.js           Global panel controller
│   └── parameter_renderer.js    Shared rendering primitives
└── handlers/
    ├── _modes_lib.php           Shared helpers (no dispatch)
    ├── parameter_handler.php    list_modes, list_sports, get_sport,
    │                            get_tier, get_unit_map, get_parameters
    ├── tier_handler.php         list, summary, get
    └── category_handler.php     taxonomy, for_sport, for_tier, domain_map
```

### Mounting the Mode Workspace

```php
// Render the toggle on its own:
include __DIR__ . '/project_module/ui/mode_selector.php';

// Or render the toggle plus both panels at once:
$pj_render_full_modes_workspace = true;
include __DIR__ . '/project_module/ui/mode_selector.php';
```

The selector also pre-selects the mode from `?parameter_mode=sport|global`
and persists the choice in `sessionStorage` so refreshes keep the user
on the same panel.

### Adding New Sports

Drop `config/sports/<slug>.json` into the `sports/` folder using the
existing schema (`{ "sport": "...", "domains": [ … ] }`). The sport will
automatically appear in:

- `parameter_handler.php?action=list_sports`
- The Sport Mode dropdown
- The legacy PL "Parameters & Mapping" tab

### Adding New Tiers

Drop `config/global/tier<N>.json` into the `global/` folder, following the
schema in `tier1.json` / `tier2.json`. Tiers are auto-discovered by:

- `tier_handler.php?action=list`
- The Global Mode dropdown

### Sport Config Source

- Sport JSONs are loaded **only** from `config/sports/<slug>.json`. The
  legacy `config/<sport>.json` root path has been removed; the JS sport
  loader (`project_scripts.js`) and PHP helper (`_modes_lib.php`) both
  point at `config/sports/` as the single source of truth.
- The existing PL "Parameters & Mapping" tab Sport panel uses the original
  rendering path in `project_scripts.js` unchanged.
- The new Global mode UI is additive and uses the same `.pj-` styling.
- All existing PHP handlers (`pm_handler.php`, `pl_handler.php`,
  `it_handler.php`) are untouched.

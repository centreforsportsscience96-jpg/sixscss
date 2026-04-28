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

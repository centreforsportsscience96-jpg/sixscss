<?php
declare(strict_types=1);

if (file_exists(__DIR__ . '/../includes/session_init.php')) {
    require_once __DIR__ . '/../includes/session_init.php';
} elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('project_module_current_base_url')) {
    function project_module_current_base_url(): string
    {
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $scriptDir = dirname($scriptName);
        if ($scriptDir === '\\' || $scriptDir === '.')
            $scriptDir = '';
        $scriptDir = str_replace('\\', '/', $scriptDir);

        // If we are already in project_module, return the parent's project_module path
        if (basename(rtrim($scriptDir, '/')) === 'project_module') {
            return rtrim($scriptDir, '/');
        }

        return rtrim($scriptDir, '/') . '/project_module';
    }
}

if (!defined('PROJECT_MODULE_BASE_URL')) {
    define('PROJECT_MODULE_BASE_URL', project_module_current_base_url());
}

if (!defined('PROJECT_MODULE_DB_HOST')) {
    define('PROJECT_MODULE_DB_HOST', getenv('PROJECT_MODULE_DB_HOST') ?: 'localhost');
    define('PROJECT_MODULE_DB_NAME', getenv('PROJECT_MODULE_DB_NAME') ?: 'ilitmysport_sportdb');
    define('PROJECT_MODULE_DB_USER', getenv('PROJECT_MODULE_DB_USER') ?: 'ilitmysport_admin');
    define('PROJECT_MODULE_DB_PASS', getenv('PROJECT_MODULE_DB_PASS') ?: 'CSSsixs@123');
}

function project_module_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        PROJECT_MODULE_DB_HOST,
        PROJECT_MODULE_DB_NAME
    );

    $pdo = new PDO($dsn, PROJECT_MODULE_DB_USER, PROJECT_MODULE_DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    project_module_ensure_schema($pdo);

    return $pdo;
}

function project_module_ensure_schema(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $statements = [
        "CREATE TABLE IF NOT EXISTS projects (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_name VARCHAR(255) NOT NULL,
            project_code VARCHAR(80) NOT NULL,
            project_lead_user_id INT NULL,
            specialist_budget INT NOT NULL DEFAULT 0,
            intern_budget INT NOT NULL DEFAULT 0,
            signoff_status ENUM('Pending', 'Completed') NOT NULL DEFAULT 'Pending',
            signed_off_by_user_id INT NULL,
            signed_off_at DATETIME NULL,
            created_by_user_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_projects_code (project_code),
            KEY idx_projects_lead (project_lead_user_id),
            structure_type ENUM('school', 'organization') NOT NULL DEFAULT 'school'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS project_projects (
            id INT PRIMARY KEY,
            project_name VARCHAR(255) NULL,
            project_code VARCHAR(80) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS project_subgroups (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            parent_id INT NULL,
            subgroup_level TINYINT NOT NULL,
            subgroup_name VARCHAR(255) NOT NULL,
            is_feeder_level TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_subgroups_project (project_id),
            KEY idx_subgroups_parent (parent_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS project_roles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            role_code ENUM('PM', 'PL') NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            assigned_by_user_id INT NULL,
            assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_project_roles_user_role (user_id, role_code),
            KEY idx_project_roles_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS project_staffing (
            id INT AUTO_INCREMENT PRIMARY KEY,
            subgroup_id INT NOT NULL,
            user_id INT NOT NULL,
            staffing_role ENUM('Specialist', 'Intern') NOT NULL,
            assigned_by_user_id INT NOT NULL,
            assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_project_staffing_subgroup_user (subgroup_id, user_id),
            KEY idx_project_staffing_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS project_testing_parameters (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            parameter_key VARCHAR(100) NOT NULL,
            parameter_label VARCHAR(150) NOT NULL,
            parameter_type ENUM('text', 'number', 'select') NOT NULL DEFAULT 'number',
            parameter_purpose ENUM('Testing', 'Registration') NOT NULL DEFAULT 'Testing',
            is_required TINYINT(1) NOT NULL DEFAULT 0,
            created_by_user_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_project_testing_parameter (project_id, parameter_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS project_parameter_mappings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            location_id INT NULL,
            sport_id INT NULL,
            parameter_ids JSON NOT NULL,
            registration_mode ENUM('global', 'custom') NOT NULL DEFAULT 'global',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_ppm_project (project_id),
            KEY idx_ppm_project_location (project_id, location_id),
            KEY idx_ppm_project_sport (project_id, sport_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS athlete_status (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            subgroup_id INT NOT NULL,
            athlete_name VARCHAR(255) NOT NULL,
            athlete_identifier VARCHAR(100) NULL,
            status_flag ENUM('Complete', 'Absent') NOT NULL DEFAULT 'Absent',
            captured_payload JSON NULL,
            athlete_id_code VARCHAR(50) NULL,
            captured_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_athlete_status_project (project_id),
            KEY idx_athlete_status_subgroup (subgroup_id),
            UNIQUE KEY uk_project_athlete_id (project_id, athlete_id_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS athlete_testing_results (
            id INT AUTO_INCREMENT PRIMARY KEY,
            athlete_id INT NOT NULL,
            athlete_status_id INT NULL,
            athlete_project_id VARCHAR(60) NULL,
            athlete_code VARCHAR(60) NULL,
            athlete_name VARCHAR(255) NULL,
            project_id INT NOT NULL,
            structure_id INT NULL,
            location_id INT NULL,
            sport_id INT NULL,
            parameter_key VARCHAR(120) NULL,
            parameter_label VARCHAR(255) NULL,
            parameter_value TEXT NULL,
            testing_values JSON NULL,
            tested_by INT NOT NULL,
            tested_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_atr_athlete (athlete_id),
            UNIQUE KEY uk_atr_athlete_param (athlete_status_id, parameter_key),
            KEY idx_atr_project (project_id),
            KEY idx_atr_context (project_id, location_id, sport_id),
            KEY idx_atr_tested_by (tested_by)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS project_access_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            role_code ENUM('PM', 'PL') NOT NULL,
            last_known_project_name VARCHAR(255) NOT NULL,
            deleted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_access_log_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS project_structure_mappings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            location_id INT NULL,
            sport_id INT NULL,
            structure_json JSON NOT NULL,
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_psm_project (project_id),
            KEY idx_psm_project_location (project_id, location_id),
            KEY idx_psm_project_sport (project_id, sport_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($statements as $sql) {
        $pdo->exec($sql);
    }

    project_module_ensure_project_columns($pdo);
    project_module_ensure_project_subgroup_columns($pdo);
    project_module_ensure_testing_param_columns($pdo);
    project_module_ensure_athlete_status_columns($pdo);
    project_module_ensure_staffing_columns($pdo);
    project_module_ensure_athlete_testing_results_columns($pdo);
    project_module_ensure_parameter_mapping_columns($pdo);
    project_module_ensure_structure_mapping_columns($pdo);
    project_module_sync_project_compat_table($pdo);

    $ensured = true;
}

function project_module_ensure_project_columns(PDO $pdo): void
{
    if (!project_module_column_exists($pdo, 'projects', 'structure_type')) {
        $pdo->exec("ALTER TABLE projects ADD COLUMN structure_type ENUM('school', 'organization') NOT NULL DEFAULT 'school' AFTER project_code");
    }
}

function project_module_ensure_testing_param_columns(PDO $pdo): void
{
    if (!project_module_column_exists($pdo, 'project_testing_parameters', 'parameter_purpose')) {
        $pdo->exec("ALTER TABLE project_testing_parameters ADD COLUMN parameter_purpose ENUM('Testing', 'Registration') NOT NULL DEFAULT 'Testing' AFTER parameter_type");
    }
    if (!project_module_column_exists($pdo, 'project_testing_parameters', 'is_required')) {
        $pdo->exec("ALTER TABLE project_testing_parameters ADD COLUMN is_required TINYINT(1) NOT NULL DEFAULT 0 AFTER parameter_purpose");
    }
}

function project_module_ensure_athlete_status_columns(PDO $pdo): void
{
    if (!project_module_column_exists($pdo, 'athlete_status', 'athlete_id_code')) {
        $pdo->exec("ALTER TABLE athlete_status ADD COLUMN athlete_id_code VARCHAR(50) NULL AFTER captured_payload");
    }

    // Optional context columns (used by registration + mapping flows)
    if (!project_module_column_exists($pdo, 'athlete_status', 'location_id')) {
        $pdo->exec("ALTER TABLE athlete_status ADD COLUMN location_id INT NULL AFTER project_id");
    } else {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM athlete_status LIKE 'location_id'");
        $stmt->execute();
        $col = $stmt->fetch();
        if ($col && ($col['Null'] ?? 'NO') === 'NO') {
            $pdo->exec("ALTER TABLE athlete_status MODIFY location_id INT NULL");
        }
    }

    if (!project_module_column_exists($pdo, 'athlete_status', 'sport_id')) {
        $pdo->exec("ALTER TABLE athlete_status ADD COLUMN sport_id INT NULL AFTER location_id");
    } else {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM athlete_status LIKE 'sport_id'");
        $stmt->execute();
        $col = $stmt->fetch();
        if ($col && ($col['Null'] ?? 'NO') === 'NO') {
            $pdo->exec("ALTER TABLE athlete_status MODIFY sport_id INT NULL");
        }
    }

    // Ensure unique index
    try {
        $pdo->exec("CREATE UNIQUE INDEX uk_project_athlete_id ON athlete_status(project_id, athlete_id_code)");
    } catch (Throwable $e) {
        // Already exists
    }
}

function project_module_ensure_staffing_columns(PDO $pdo): void
{
    if (!project_module_column_exists($pdo, 'project_staffing', 'project_id')) {
        $pdo->exec("ALTER TABLE project_staffing ADD COLUMN project_id INT NULL AFTER id, ADD INDEX idx_project_staffing_project (project_id)");
    }

    $stmt = $pdo->prepare("SHOW COLUMNS FROM project_staffing LIKE 'subgroup_id'");
    $stmt->execute();
    $col = $stmt->fetch();
    if ($col && ($col['Null'] ?? 'NO') === 'NO') {
        $pdo->exec("ALTER TABLE project_staffing MODIFY subgroup_id INT NULL");
    }
}

function project_module_ensure_structure_mapping_columns(PDO $pdo): void
{
    // Handle existing installs where the table exists but columns differ.
    // CREATE TABLE IF NOT EXISTS won't add missing columns.
    try {
        $cols = project_module_table_columns($pdo, 'project_structure_mappings');
        if (!$cols) {
            return;
        }

        if (!isset($cols['project_id'])) {
            // If this happens, schema is unexpected; do not attempt risky migrations.
            return;
        }

        if (!isset($cols['location_id'])) {
            $pdo->exec("ALTER TABLE project_structure_mappings ADD COLUMN location_id INT NULL AFTER project_id");
        } else {
            // Ensure nullable
            $stmt = $pdo->prepare("SHOW COLUMNS FROM project_structure_mappings LIKE 'location_id'");
            $stmt->execute();
            $col = $stmt->fetch();
            if ($col && ($col['Null'] ?? 'NO') === 'NO') {
                $pdo->exec("ALTER TABLE project_structure_mappings MODIFY location_id INT NULL");
            }
        }

        if (!isset($cols['sport_id'])) {
            $pdo->exec("ALTER TABLE project_structure_mappings ADD COLUMN sport_id INT NULL AFTER location_id");
        } else {
            // Ensure nullable
            $stmt = $pdo->prepare("SHOW COLUMNS FROM project_structure_mappings LIKE 'sport_id'");
            $stmt->execute();
            $col = $stmt->fetch();
            if ($col && ($col['Null'] ?? 'NO') === 'NO') {
                $pdo->exec("ALTER TABLE project_structure_mappings MODIFY sport_id INT NULL");
            }
        }

        if (!isset($cols['structure_json'])) {
            $pdo->exec("ALTER TABLE project_structure_mappings ADD COLUMN structure_json JSON NOT NULL AFTER sport_id");
        }

        if (!isset($cols['created_by'])) {
            $pdo->exec("ALTER TABLE project_structure_mappings ADD COLUMN created_by INT NOT NULL AFTER structure_json");
        }

        if (!isset($cols['created_at'])) {
            $pdo->exec("ALTER TABLE project_structure_mappings ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER created_by");
        }
    } catch (Throwable $e) {
        // Best-effort migration; ignore to avoid taking down the module.
    }
}

function project_module_ensure_parameter_mapping_columns(PDO $pdo): void
{
    try {
        $cols = project_module_table_columns($pdo, 'project_parameter_mappings');
        if (!$cols) {
            return;
        }

        if (!isset($cols['location_id'])) {
            $pdo->exec("ALTER TABLE project_parameter_mappings ADD COLUMN location_id INT NULL AFTER project_id");
        } else {
            $stmt = $pdo->prepare("SHOW COLUMNS FROM project_parameter_mappings LIKE 'location_id'");
            $stmt->execute();
            $col = $stmt->fetch();
            if ($col && ($col['Null'] ?? 'NO') === 'NO') {
                $pdo->exec("ALTER TABLE project_parameter_mappings MODIFY location_id INT NULL");
            }
        }

        if (!isset($cols['sport_id'])) {
            $pdo->exec("ALTER TABLE project_parameter_mappings ADD COLUMN sport_id INT NULL AFTER location_id");
        } else {
            $stmt = $pdo->prepare("SHOW COLUMNS FROM project_parameter_mappings LIKE 'sport_id'");
            $stmt->execute();
            $col = $stmt->fetch();
            if ($col && ($col['Null'] ?? 'NO') === 'NO') {
                $pdo->exec("ALTER TABLE project_parameter_mappings MODIFY sport_id INT NULL");
            }
        }

        if (!isset($cols['updated_at'])) {
            $pdo->exec("ALTER TABLE project_parameter_mappings ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");
        }
    } catch (Throwable $e) {
        // Best-effort; do not break module on migration failure.
    }
}

function project_module_ensure_athlete_testing_results_columns(PDO $pdo): void
{
    // Align existing installs with the expected athlete_testing_results schema.
    try {
        $cols = project_module_table_columns($pdo, 'athlete_testing_results');
        if (!$cols) {
            return;
        }

        if (!isset($cols['athlete_id'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN athlete_id INT NULL AFTER id");
        }
        if (!isset($cols['athlete_status_id'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN athlete_status_id INT NULL AFTER athlete_id");
        }
        if (!isset($cols['athlete_project_id'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN athlete_project_id VARCHAR(60) NULL AFTER athlete_status_id");
        }
        if (!isset($cols['athlete_code'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN athlete_code VARCHAR(60) NULL AFTER athlete_project_id");
        }
        if (!isset($cols['athlete_name'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN athlete_name VARCHAR(255) NULL AFTER athlete_code");
        }
        if (!isset($cols['project_id'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN project_id INT NOT NULL AFTER athlete_name");
        }
        if (!isset($cols['structure_id'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN structure_id INT NULL AFTER project_id");
        }
        if (!isset($cols['location_id'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN location_id INT NULL AFTER structure_id");
        }
        if (!isset($cols['sport_id'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN sport_id INT NULL AFTER location_id");
        }
        if (!isset($cols['parameter_key'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN parameter_key VARCHAR(120) NULL AFTER sport_id");
        }
        if (!isset($cols['parameter_label'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN parameter_label VARCHAR(255) NULL AFTER parameter_key");
        }
        if (!isset($cols['parameter_value'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN parameter_value TEXT NULL AFTER parameter_label");
        }
        if (!isset($cols['testing_values'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN testing_values JSON NULL AFTER parameter_value");
        }
        if (!isset($cols['tested_by'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN tested_by INT NOT NULL AFTER testing_values");
        }
        if (!isset($cols['tested_at'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN tested_at DATETIME NOT NULL AFTER tested_by");
        }
        if (!isset($cols['updated_at'])) {
            $pdo->exec("ALTER TABLE athlete_testing_results ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");
        }

        // Align legacy strict columns with JSON-backed storage.
        try {
            $pdo->exec("ALTER TABLE athlete_testing_results MODIFY athlete_id INT NULL");
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->exec("ALTER TABLE athlete_testing_results MODIFY athlete_status_id INT NULL");
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->exec("ALTER TABLE athlete_testing_results MODIFY parameter_key VARCHAR(120) NULL");
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->exec("ALTER TABLE athlete_testing_results MODIFY parameter_label VARCHAR(255) NULL");
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->exec("ALTER TABLE athlete_testing_results MODIFY parameter_value TEXT NULL");
        } catch (Throwable $e) {
            // ignore
        }

        // Ensure unique key for upserts (ignore failures if already exists)
        try {
            $pdo->exec("CREATE UNIQUE INDEX uk_atr_athlete_param ON athlete_testing_results(athlete_status_id, parameter_key)");
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->exec("CREATE UNIQUE INDEX uk_atr_athlete ON athlete_testing_results(athlete_id)");
        } catch (Throwable $e) {
            // ignore
        }
    } catch (Throwable $e) {
        // Best-effort; avoid taking down the module if migration fails.
    }
}

function project_module_column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE :column_name");
    $stmt->execute(['column_name' => $column]);
    return (bool) $stmt->fetch();
}

function project_module_table_columns(PDO $pdo, string $table): array
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $columns = [];
    foreach ($stmt->fetchAll() as $row) {
        $name = (string) ($row['Field'] ?? '');
        if ($name !== '') {
            $columns[$name] = true;
        }
    }
    return $columns;
}

function project_module_ensure_project_subgroup_columns(PDO $pdo): void
{
    if (!project_module_column_exists($pdo, 'project_subgroups', 'subgroup_level')) {
        $pdo->exec("ALTER TABLE project_subgroups ADD COLUMN subgroup_level TINYINT NOT NULL DEFAULT 1 AFTER parent_id");
    }
    if (!project_module_column_exists($pdo, 'project_subgroups', 'subgroup_name')) {
        $pdo->exec("ALTER TABLE project_subgroups ADD COLUMN subgroup_name VARCHAR(255) NOT NULL DEFAULT '' AFTER subgroup_level");
        if (!project_module_column_exists($pdo, 'project_testing_parameters', 'is_required')) {
            $pdo->exec("ALTER TABLE project_testing_parameters ADD COLUMN is_required TINYINT(1) NOT NULL DEFAULT 0 AFTER parameter_purpose");
        }
    }
    if (!project_module_column_exists($pdo, 'project_subgroups', 'is_feeder_level')) {
        $pdo->exec("ALTER TABLE project_subgroups ADD COLUMN is_feeder_level TINYINT(1) NOT NULL DEFAULT 0 AFTER subgroup_name");
    }
    if (!project_module_column_exists($pdo, 'project_subgroups', 'created_at')) {
        $pdo->exec("ALTER TABLE project_subgroups ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
    }

    $fallbackMap = [
        'subgroup_level' => ['level', 'group_level', 'hierarchy_level'],
        'subgroup_name' => ['name', 'group_name', 'title'],
        'is_feeder_level' => ['is_feeder', 'feeder_flag'],
    ];

    foreach ($fallbackMap as $targetColumn => $sourceCandidates) {
        foreach ($sourceCandidates as $sourceColumn) {
            if (!project_module_column_exists($pdo, 'project_subgroups', $sourceColumn)) {
                continue;
            }

            $stmt = $pdo->query(
                "SELECT COUNT(*) FROM project_subgroups
                 WHERE `$targetColumn` IS NULL
                    OR `$targetColumn` = ''
                    OR `$targetColumn` = 0"
            );
            $needsBackfill = (int) $stmt->fetchColumn() > 0;
            if (!$needsBackfill) {
                break;
            }

            $pdo->exec(
                "UPDATE project_subgroups
                 SET `$targetColumn` = `$sourceColumn`
                 WHERE (`$targetColumn` IS NULL OR `$targetColumn` = '' OR `$targetColumn` = 0)
                   AND `$sourceColumn` IS NOT NULL"
            );
            break;
        }
    }

    $pdo->exec(
        "UPDATE project_subgroups
         SET is_feeder_level = CASE WHEN subgroup_level = 3 THEN 1 ELSE is_feeder_level END"
    );
}

function project_module_sync_project_compat_table(PDO $pdo, ?int $projectId = null): void
{
    $compatColumns = project_module_table_columns($pdo, 'project_projects');
    if (!$compatColumns) {
        return;
    }

    $columnMap = [
        'id' => 'id',
        'project_name' => 'project_name',
        'project_code' => 'project_code',
        'structure_type' => 'structure_type',
        'project_lead_user_id' => 'project_lead_user_id',
        'specialist_budget' => 'specialist_budget',
        'intern_budget' => 'intern_budget',
        'signoff_status' => 'signoff_status',
        'signed_off_by_user_id' => 'signed_off_by_user_id',
        'signed_off_at' => 'signed_off_at',
        'created_by_user_id' => 'created_by_user_id',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    $insertColumns = [];
    $selectColumns = [];
    $updateColumns = [];
    foreach ($columnMap as $compatColumn => $projectColumn) {
        if (isset($compatColumns[$compatColumn])) {
            $insertColumns[] = $compatColumn;
            $selectColumns[] = $projectColumn;
            if ($compatColumn !== 'id') {
                $updateColumns[] = $compatColumn . ' = VALUES(' . $compatColumn . ')';
            }
        }
    }

    if (!$insertColumns) {
        return;
    }

    $sql = "INSERT INTO project_projects (" . implode(', ', $insertColumns) . ")
            SELECT " . implode(', ', $selectColumns) . "
            FROM projects";

    if ($projectId !== null && $projectId > 0) {
        $sql .= " WHERE id = :project_id";
        if ($updateColumns) {
            $sql .= " ON DUPLICATE KEY UPDATE " . implode(', ', $updateColumns);
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['project_id' => $projectId]);
        return;
    }

    if ($updateColumns) {
        $sql .= " ON DUPLICATE KEY UPDATE " . implode(', ', $updateColumns);
    }
    $pdo->exec($sql);
}

function project_module_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function project_module_user_role(): string
{
    if (function_exists('rbac_session_effective_role')) {
        return trim((string) rbac_session_effective_role());
    }
    return trim((string) ($_SESSION['role'] ?? ''));
}

function project_module_normalize_role(string $role): string
{
    $normalized = strtolower(trim(preg_replace('/\s+/', ' ', $role)));
    return $normalized;
}

function project_module_is_access_admin(): bool
{
    $normalized = project_module_normalize_role(project_module_user_role());
    return in_array($normalized, ['super admin', 'it support', 'it', 'admin', 'centre head'], true);
}

function project_module_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function project_module_slug(string $text): string
{
    // Basic slug generation: lowercase, replace non-alphanumeric with underscores
    $slug = strtolower(trim($text));
    $slug = (string) preg_replace('/[^a-z0-9]+/', '_', $slug);
    return trim($slug, '_');
}

function project_module_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function project_module_print_assets(): void
{
    static $printed = false;
    if ($printed) {
        return;
    }
    $printed = true;
    $base = rtrim(PROJECT_MODULE_BASE_URL, '/');
    $stylesPath = __DIR__ . '/project_styles.css';
    $scriptsPath = __DIR__ . '/project_scripts.js';
    $stylesVersion = is_file($stylesPath) ? (string) filemtime($stylesPath) : '1';
    $scriptsVersion = is_file($scriptsPath) ? (string) filemtime($scriptsPath) : '1';
    echo '<link rel="stylesheet" href="' . project_module_h($base . '/project_styles.css?v=' . $stylesVersion) . '">';
    echo '<script defer src="' . project_module_h($base . '/project_scripts.js?v=' . $scriptsVersion) . '"></script>';
}

function project_module_require_access_admin(): void
{
    if (!project_module_is_access_admin()) {
        http_response_code(403);
        echo '<div class="pj-shell"><div class="pj-alert pj-alert--danger">IT Support or Super Admin access required.</div></div>';
        exit;
    }
}

function project_module_has_role(PDO $pdo, int $userId, string $roleCode): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM project_roles WHERE user_id = :user_id AND role_code = :role_code AND is_active = 1 LIMIT 1'
    );
    $stmt->execute([
        'user_id' => $userId,
        'role_code' => $roleCode,
    ]);
    return (bool) $stmt->fetchColumn();
}

function project_module_require_pm(PDO $pdo): void
{
    $userId = project_module_user_id();
    $sessionRole = project_module_user_role();
    if ($userId <= 0 || (!project_module_is_access_admin() && !project_module_has_role($pdo, $userId, 'PM'))) {
        http_response_code(403);
        ?>
        <div class="pj-shell">
            <div class="pj-card pj-card--hero">
                <div class="pj-card-head">
                    <div>
                        <h3>Access Denied / Project Deleted</h3>
                        <p>The Project Manager workspace is unavailable for your current account.</p>
                    </div>
                    <span class="pj-badge pj-badge--danger">Restricted</span>
                </div>
                <div class="pj-alert pj-alert--danger">
                    Signed in as
                    <strong><?php echo project_module_h($sessionRole !== '' ? $sessionRole : 'Unknown'); ?></strong>.
                    You must have **Active PM** access granted by an IT Support administrator to view this module.
                </div>
            </div>
        </div>
        <?php
        exit;
    }
}

function project_module_require_pl(PDO $pdo): void
{
    $userId = project_module_user_id();
    $sessionRole = project_module_user_role();
    if ($userId <= 0 || (!project_module_is_access_admin() && !project_module_has_role($pdo, $userId, 'PL'))) {
        http_response_code(403);
        ?>
        <div class="pj-shell">
            <div class="pj-card pj-card--hero">
                <div class="pj-card-head">
                    <div>
                        <h3>Access Denied / Project Deleted</h3>
                        <p>The Project Lead workspace is unavailable for your current account.</p>
                    </div>
                    <span class="pj-badge pj-badge--danger">Restricted</span>
                </div>
                <div class="pj-alert pj-alert--danger">
                    Signed in as
                    <strong><?php echo project_module_h($sessionRole !== '' ? $sessionRole : 'Unknown'); ?></strong>.
                    You must have **Active PL** access granted by an IT Support administrator to view this module.
                </div>
            </div>
        </div>
        <?php
        exit;
    }
}

function project_module_fetch_users(PDO $pdo, array $roles = []): array
{
    $sql = 'SELECT id, username, role FROM users';
    $params = [];
    if ($roles) {
        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $sql .= " WHERE role IN ($placeholders)";
        $params = $roles;
    }
    $sql .= ' ORDER BY username ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function project_module_user_exists(PDO $pdo, int $userId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    return (bool) $stmt->fetchColumn();
}

function project_module_fetch_active_project_roles(PDO $pdo): array
{
    // Only return users who have at least one active project assigned to their specific role
    $sql = "SELECT pr.user_id, pr.role_code, pr.assigned_at, u.username, u.role,
                   (SELECT GROUP_CONCAT(project_name SEPARATOR ', ') 
                    FROM projects 
                    WHERE (pr.role_code = 'PL' AND project_lead_user_id = pr.user_id)
                       OR (pr.role_code = 'PM' AND created_by_user_id = pr.user_id)
                   ) AS assigned_projects
            FROM project_roles pr
            INNER JOIN users u ON u.id = pr.user_id
            WHERE pr.is_active = 1
            HAVING assigned_projects IS NOT NULL
            ORDER BY pr.assigned_at DESC, pr.user_id ASC";
    return $pdo->query($sql)->fetchAll();
}

function project_module_fetch_projects(PDO $pdo, ?int $leadUserId = null): array
{
    $sql = 'SELECT p.*, u.username AS project_lead_name
            FROM projects p
            LEFT JOIN users u ON u.id = p.project_lead_user_id';
    $params = [];
    if ($leadUserId !== null) {
        $sql .= ' WHERE p.project_lead_user_id = :lead_user_id';
        $params['lead_user_id'] = $leadUserId;
    }
    $sql .= ' ORDER BY p.created_at DESC, p.id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function project_module_fetch_project_overview(PDO $pdo): array
{
    $sql = 'SELECT p.*,
                   u_pm.username AS pm_name,
                   u_pl.username AS pl_name
            FROM projects p
            LEFT JOIN users u_pm ON u_pm.id = p.created_by_user_id
            LEFT JOIN users u_pl ON u_pl.id = p.project_lead_user_id
            ORDER BY p.created_at DESC, p.id DESC';
    return $pdo->query($sql)->fetchAll();
}

function project_module_delete_project(PDO $pdo, int $projectId): void
{
    $pdo->beginTransaction();
    try {
        // Log historical context before deletion
        $stmt = $pdo->prepare('SELECT project_name, created_by_user_id, project_lead_user_id FROM projects WHERE id = :id');
        $stmt->execute(['id' => $projectId]);
        $project = $stmt->fetch();

        if ($project) {
            $logStmt = $pdo->prepare('INSERT INTO project_access_log (user_id, role_code, last_known_project_name) VALUES (:user_id, :role_code, :project_name)');

            // Log for PM (Creator)
            if (!empty($project['created_by_user_id'])) {
                $logStmt->execute([
                    'user_id' => $project['created_by_user_id'],
                    'role_code' => 'PM',
                    'project_name' => $project['project_name']
                ]);
            }

            // Log for PL (Lead)
            if (!empty($project['project_lead_user_id'])) {
                $logStmt->execute([
                    'user_id' => $project['project_lead_user_id'],
                    'role_code' => 'PL',
                    'project_name' => $project['project_name']
                ]);
            }
        }

        // Delete dependencies
        $pdo->prepare('DELETE FROM athlete_status WHERE project_id = :id')->execute(['id' => $projectId]);
        $pdo->prepare('DELETE FROM project_staffing WHERE subgroup_id IN (SELECT id FROM project_subgroups WHERE project_id = :id)')->execute(['id' => $projectId]);
        $pdo->prepare('DELETE FROM project_testing_parameters WHERE project_id = :id')->execute(['id' => $projectId]);
        $pdo->prepare('DELETE FROM project_subgroups WHERE project_id = :id')->execute(['id' => $projectId]);
        $pdo->prepare('DELETE FROM project_projects WHERE id = :id')->execute(['id' => $projectId]);

        // Delete project itself
        $pdo->prepare('DELETE FROM projects WHERE id = :id')->execute(['id' => $projectId]);

        // Automatically clean up orphaned roles (mark as is_active=0 instead of deleting to move to history logic)
        // We'll use the clear_inactive_roles logic but update is_active instead if we want to keep them in some state, 
        // but the user said "make them inactive", so setting is_active = 0 is correct.
        // Actually, we'll just call the cleanup utility logic here to keep it DRY.
        project_module_clear_inactive_roles($pdo);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function project_module_fetch_subgroups(PDO $pdo, int $projectId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, project_id, parent_id, subgroup_level, subgroup_name, is_feeder_level
         FROM project_subgroups
         WHERE project_id = :project_id
         ORDER BY subgroup_level ASC, subgroup_name ASC'
    );
    $stmt->execute(['project_id' => $projectId]);
    return $stmt->fetchAll();
}

function project_module_status_map(PDO $pdo): array
{
    $map = [];
    try {
        $stmt = $pdo->query(
            "SELECT subgroup_id,
                    CASE
                        WHEN COUNT(*) > 0 AND SUM(CASE WHEN status_flag = 'Complete' THEN 1 ELSE 0 END) = COUNT(*) THEN 'Green'
                        ELSE 'Red'
                    END AS status_label
             FROM athlete_status
             GROUP BY subgroup_id"
        );
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['subgroup_id']] = (string) $row['status_label'];
        }
    } catch (Throwable $e) {
        return [];
    }
    return $map;
}

function project_module_is_assigned_specialist(PDO $pdo, int $userId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM project_staffing WHERE user_id = :user_id LIMIT 1');
    $stmt->execute(['user_id' => $userId]);
    return (bool) $stmt->fetchColumn();
}

function project_module_fetch_specialist_assignments(PDO $pdo, int $userId): array
{
    // Fetch all 3rd-level feeder groups where the user is assigned either directly to the subgroup 
    // OR assigned to the project itself.
    $stmt = $pdo->prepare(
        "SELECT s.id AS subgroup_id, 
                COALESCE(ps.staffing_role, 'Specialist') AS staffing_role, 
                s.subgroup_name, s.project_id, p.project_name, p.project_code
         FROM project_subgroups s
         INNER JOIN projects p ON p.id = s.project_id
         LEFT JOIN project_staffing ps ON ps.subgroup_id = s.id AND ps.user_id = :user_id
         LEFT JOIN project_staffing pps ON pps.project_id = s.project_id AND pps.subgroup_id IS NULL AND pps.user_id = :user_id
         WHERE s.is_feeder_level = 1
           AND (ps.id IS NOT NULL OR pps.id IS NOT NULL)
         ORDER BY p.project_name ASC, s.subgroup_name ASC"
    );
    $stmt->execute(['user_id' => $userId]);
    return $stmt->fetchAll();
}

function project_module_fetch_athletes_by_subgroup(PDO $pdo, int $subgroupId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, athlete_name, athlete_identifier, status_flag, captured_payload, captured_at
         FROM athlete_status
         WHERE subgroup_id = :subgroup_id
         ORDER BY athlete_name ASC'
    );
    $stmt->execute(['subgroup_id' => $subgroupId]);
    return $stmt->fetchAll();
}

function project_module_project_belongs_to_pl(PDO $pdo, int $projectId, int $userId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM projects WHERE id = :project_id AND project_lead_user_id = :user_id LIMIT 1');
    $stmt->execute([
        'project_id' => $projectId,
        'user_id' => $userId,
    ]);
    return (bool) $stmt->fetchColumn();
}

function project_module_subgroup_belongs_to_pl(PDO $pdo, int $subgroupId, int $userId): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1
         FROM project_subgroups s
         INNER JOIN projects p ON p.id = s.project_id
         WHERE s.id = :subgroup_id AND p.project_lead_user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute([
        'subgroup_id' => $subgroupId,
        'user_id' => $userId,
    ]);
    return (bool) $stmt->fetchColumn();
}

function project_module_upsert_role(PDO $pdo, int $userId, string $roleCode, int $assignedByUserId): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO project_roles (user_id, role_code, is_active, assigned_by_user_id)
         VALUES (:user_id, :role_code, 1, :assigned_by_user_id)
         ON DUPLICATE KEY UPDATE is_active = 1, assigned_by_user_id = VALUES(assigned_by_user_id), assigned_at = CURRENT_TIMESTAMP"
    );
    $stmt->execute([
        'user_id' => $userId,
        'role_code' => $roleCode,
        'assigned_by_user_id' => $assignedByUserId,
    ]);
}

function project_module_set_role_active(PDO $pdo, int $userId, string $roleCode, int $isActive, int $assignedByUserId): void
{
    // If we are revoking access (isActive = 0), log the historical context first
    if ($isActive === 0) {
        $projStmt = $pdo->prepare("
            SELECT GROUP_CONCAT(project_name SEPARATOR ', ') 
            FROM projects 
            WHERE (:role_code = 'PL' AND project_lead_user_id = :user_id)
               OR (:role_code = 'PM' AND created_by_user_id = :user_id)
        ");
        $projStmt->execute(['role_code' => $roleCode, 'user_id' => $userId]);
        $projects = (string) $projStmt->fetchColumn();

        if ($projects !== '') {
            $logStmt = $pdo->prepare('INSERT INTO project_access_log (user_id, role_code, last_known_project_name) VALUES (:user_id, :role_code, :project_name)');
            $logStmt->execute([
                'user_id' => $userId,
                'role_code' => $roleCode,
                'project_name' => $projects
            ]);
        }
    }

    $stmt = $pdo->prepare(
        "INSERT INTO project_roles (user_id, role_code, is_active, assigned_by_user_id)
         VALUES (:user_id, :role_code, :is_active, :assigned_by_user_id)
         ON DUPLICATE KEY UPDATE is_active = VALUES(is_active), assigned_by_user_id = VALUES(assigned_by_user_id), assigned_at = CURRENT_TIMESTAMP"
    );
    $stmt->execute([
        'user_id' => $userId,
        'role_code' => $roleCode,
        'is_active' => $isActive,
        'assigned_by_user_id' => $assignedByUserId,
    ]);
}

function project_module_fetch_access_history(PDO $pdo): array
{
    $sql = "SELECT pal.*, u.username, u.role
            FROM project_access_log pal
            INNER JOIN users u ON u.id = pal.user_id
            ORDER BY pal.deleted_at DESC";
    return $pdo->query($sql)->fetchAll();
}

function project_module_clear_access_log(PDO $pdo, int $logId = 0): void
{
    if ($logId > 0) {
        $stmt = $pdo->prepare('DELETE FROM project_access_log WHERE id = :id');
        $stmt->execute(['id' => $logId]);
    } else {
        $pdo->exec('DELETE FROM project_access_log');
    }
}

function project_module_clear_inactive_roles(PDO $pdo): int
{
    // 1. Identify users who have an active project role but NO projects currently assigned
    $sql = "SELECT pr.user_id, pr.role_code 
            FROM project_roles pr
            WHERE pr.is_active = 1
            AND NOT EXISTS (
                SELECT 1 FROM projects p 
                WHERE (pr.role_code = 'PM' AND p.created_by_user_id = pr.user_id)
                   OR (pr.role_code = 'PL' AND p.project_lead_user_id = pr.user_id)
            )";
    $orphans = $pdo->query($sql)->fetchAll();

    if (!$orphans)
        return 0;

    // 2. Log them to history so they show up in the History tab
    $logStmt = $pdo->prepare('INSERT INTO project_access_log (user_id, role_code, last_known_project_name) VALUES (:user_id, :role_code, "Unknown (System Cleanup)")');
    foreach ($orphans as $o) {
        $logStmt->execute([
            'user_id' => $o['user_id'],
            'role_code' => $o['role_code']
        ]);
    }

    // 3. Delete from project_roles (effectively making them inactive in the registry)
    $sqlDelete = "DELETE pr FROM project_roles pr
            WHERE pr.is_active = 1
            AND NOT EXISTS (
                SELECT 1 FROM projects p 
                WHERE (pr.role_code = 'PM' AND p.created_by_user_id = pr.user_id)
                   OR (pr.role_code = 'PL' AND p.project_lead_user_id = pr.user_id)
            )";
    return (int) $pdo->exec($sqlDelete);
}

function project_module_fetch_feeder_subgroups(PDO $pdo, int $projectId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, subgroup_name
         FROM project_subgroups
         WHERE project_id = :project_id AND subgroup_level = 3
         ORDER BY subgroup_name ASC'
    );
    $stmt->execute(['project_id' => $projectId]);
    return $stmt->fetchAll();
}

function project_module_fetch_project_staffing(PDO $pdo, int $projectId): array
{
    $stmt = $pdo->prepare(
        'SELECT ps.subgroup_id, ps.user_id, ps.staffing_role, u.username, s.subgroup_name
         FROM project_staffing ps
         INNER JOIN users u ON u.id = ps.user_id
         INNER JOIN project_subgroups s ON s.id = ps.subgroup_id
         WHERE s.project_id = :project_id
         ORDER BY s.subgroup_name ASC, u.username ASC'
    );
    $stmt->execute(['project_id' => $projectId]);
    return $stmt->fetchAll();
}

function project_module_fetch_project_parameters(PDO $pdo, int $projectId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, project_id, parameter_key, parameter_label, parameter_type, created_at
         FROM project_testing_parameters
         WHERE project_id = :project_id
         ORDER BY parameter_label ASC, id ASC'
    );
    $stmt->execute(['project_id' => $projectId]);
    return $stmt->fetchAll();
}

function project_module_detect_view(PDO $pdo): string
{
    $requested = trim((string) ($_GET['project_view'] ?? ''));
    $userId = project_module_user_id();

    if ($requested !== '') {
        switch ($requested) {
            case 'it':
                if (project_module_is_access_admin()) {
                    return 'it';
                }
                break;
            case 'pm':
                if (project_module_is_access_admin() || project_module_has_role($pdo, $userId, 'PM')) {
                    return 'pm';
                }
                break;
            case 'pl':
                if (project_module_is_access_admin() || project_module_has_role($pdo, $userId, 'PL')) {
                    return 'pl';
                }
                break;
        }
    }

    if (project_module_has_role($pdo, $userId, 'PL')) {
        return 'pl';
    }
    if (project_module_is_access_admin()) {
        return 'it';
    }
    if (project_module_has_role($pdo, $userId, 'PM')) {
        return 'pm';
    }
    if (project_module_is_assigned_specialist($pdo, $userId)) {
        return 'specialist';
    }
    return 'denied';
}

function project_module_get_testing_parameters(): array
{
    return [
        'Vertical Jump (cm)',
        '10m Sprint (s)',
        '20m Sprint (s)',
        '30m Sprint (s)',
        'Handgrip Strength (kg)',
        'Sit and Reach (cm)',
        '1200m Run (min:sec)',
        'BMI (kg/m2)',
        'Body Fat %',
        'Agility T-Test (s)',
        'Push Ups (count)',
        'Plank Duration (s)',
        'Broad Jump (cm)',
        'Medicine Ball Throw (m)',
        'VO2 Max Estimate',
        'Reaction Time (ms)',
        'Balance Error Scoring System',
        'Illinois Agility Test (s)',
        'Yo-Yo Intermittent Recovery Test'
    ];
}

function project_module_get_registration_parameters(): array
{
    return [
        'PERSONAL INFO' => [
            ['key' => 'full_name', 'label' => 'Full Name', 'type' => 'text', 'required' => true],
            ['key' => 'dob', 'label' => 'Date of Birth', 'type' => 'date', 'required' => true],
            ['key' => 'gender', 'label' => 'Gender', 'type' => 'dropdown', 'required' => true],
            ['key' => 'religion', 'label' => 'Religion', 'type' => 'dropdown', 'required' => false],
            ['key' => 'caste', 'label' => 'Caste', 'type' => 'dropdown', 'required' => false],
        ],
        'PHYSICAL INFO' => [
            ['key' => 'height', 'label' => 'Height', 'type' => 'number', 'required' => false],
            ['key' => 'weight', 'label' => 'Weight', 'type' => 'number', 'required' => false],
        ],
        'ORGANIZATION' => [
            ['key' => 'organization', 'label' => 'Organization (School/DYES/Academy)', 'type' => 'dropdown', 'required' => false],
            ['key' => 'class', 'label' => 'Class', 'type' => 'dropdown', 'required' => false],
        ],
        'CONTACT DETAILS' => [
            ['key' => 'address', 'label' => 'Address', 'type' => 'text', 'required' => false],
            ['key' => 'phone', 'label' => 'Phone No', 'type' => 'number', 'required' => true],
        ],
        'EMERGENCY CONTACT' => [
            ['key' => 'emergency_name', 'label' => 'Emergency Contact Name', 'type' => 'text', 'required' => false],
            ['key' => 'emergency_rel', 'label' => 'Emergency Contact Relationship', 'type' => 'text', 'required' => false],
            ['key' => 'emergency_phone', 'label' => 'Emergency Contact Phone No', 'type' => 'number', 'required' => false],
        ],
        'MEDICAL INFO' => [
            ['key' => 'allergies', 'label' => 'Allergies', 'type' => 'textarea', 'required' => false],
            ['key' => 'medications', 'label' => 'Current Medications', 'type' => 'textarea', 'required' => false],
            ['key' => 'injuries', 'label' => 'Previous Injuries', 'type' => 'textarea', 'required' => false],
            ['key' => 'chronic_conditions', 'label' => 'Chronic Conditions', 'type' => 'textarea', 'required' => false],
            ['key' => 'surgeries', 'label' => 'Surgeries', 'type' => 'textarea', 'required' => false],
            ['key' => 'family_history', 'label' => 'Family Medical History', 'type' => 'textarea', 'required' => false],
        ],
        'LIFESTYLE' => [
            ['key' => 'sleep_patterns', 'label' => 'Sleep Patterns', 'type' => 'textarea', 'required' => false],
            ['key' => 'diet', 'label' => 'Diet', 'type' => 'textarea', 'required' => false],
            ['key' => 'hydration', 'label' => 'Hydration', 'type' => 'textarea', 'required' => false],
        ],
        'SPORT DETAILS' => [
            ['key' => 'primary_sport', 'label' => 'Primary Sport', 'type' => 'select', 'required' => true],
            ['key' => 'secondary_sport', 'label' => 'Secondary Sport', 'type' => 'select', 'required' => false],
            ['key' => 'event', 'label' => 'Event', 'type' => 'select', 'required' => false],
            ['key' => 'position', 'label' => 'Position', 'type' => 'select', 'required' => false],
        ],
        'COACH DETAILS' => [
            ['key' => 'coach_name', 'label' => 'Coach Name', 'type' => 'text', 'required' => false],
            ['key' => 'coach_contact', 'label' => 'Coach Contact', 'type' => 'number', 'required' => false],
        ],
        'TRAINING INFO' => [
            ['key' => 'training_freq', 'label' => 'Training Frequency', 'type' => 'dropdown', 'required' => false],
            ['key' => 'training_duration', 'label' => 'Training Duration', 'type' => 'dropdown', 'required' => false],
            ['key' => 'comp_level', 'label' => 'Competition Level', 'type' => 'dropdown', 'required' => false],
        ],
        'PERFORMANCE & GOALS' => [
            ['key' => 'career_highlights', 'label' => 'Sport Career Highlights', 'type' => 'textarea', 'required' => false],
            ['key' => 'short_goals', 'label' => 'Short Term Goals', 'type' => 'textarea', 'required' => false],
            ['key' => 'long_goals', 'label' => 'Long Term Goals', 'type' => 'textarea', 'required' => false],
        ],
    ];
}

function project_module_fetch_registrations(PDO $pdo, int $projectId): array
{
    $stmt = $pdo->prepare(
        'SELECT a.*, s.subgroup_name 
         FROM athlete_status a
         LEFT JOIN project_subgroups s ON s.id = a.subgroup_id
         WHERE a.project_id = :pid 
         ORDER BY a.captured_at DESC'
    );
    $stmt->execute(['pid' => $projectId]);
    return $stmt->fetchAll();
}

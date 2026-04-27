<?php
require_once __DIR__ . '/includes/session_init.php';

// Security Check - Unified Projects Page access
if (!rbac_session_has_it_console_access() && !rbac_has_centre_head_dashboard() && !rbac_user_is_specialist_equivalent()) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

// DB Connection
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Content-Type: application/json');
    die(json_encode(['ok' => false, 'message' => "Connection failed: " . $conn->connect_error]));
}

// CRITICAL: Enable error reporting for debugging
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
error_reporting(E_ALL);
ini_set('display_errors', 0); // Keep 0 to avoid breaking JSON, but we will catch exceptions

// --- SELF-MIGRATION: Ensure Columns exist ---
try {
    $conn->query("CREATE TABLE IF NOT EXISTS Project_Files (
        FileID INT AUTO_INCREMENT PRIMARY KEY,
        ProjectID INT NOT NULL,
        FileName VARCHAR(255) NOT NULL,
        UploadedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ProjectID) REFERENCES Projects(ProjectID) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS project_members (
        ProjectID INT NOT NULL,
        UserID INT NOT NULL,
        is_lead TINYINT(1) DEFAULT 0,
        PRIMARY KEY (ProjectID, UserID),
        FOREIGN KEY (ProjectID) REFERENCES Projects(ProjectID) ON DELETE CASCADE,
        FOREIGN KEY (UserID) REFERENCES users(id) ON DELETE CASCADE
    )");

    $tablesToUpdate = [
        'Test_Results' => [
            'DateRecorded' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
            'FileID' => 'INT NULL',
            'SysAthleteUID' => 'INT NULL',
            'system_athlete_ref' => 'VARCHAR(36) NULL'
        ],
        'Parameters_Dictionary' => [
            'Category' => "VARCHAR(50) DEFAULT 'Physical'",
            'visibility_level' => "ENUM('Public', 'Specialist', 'Restricted') DEFAULT 'Specialist'"
        ],
        'Project_Files' => [
            'Category' => "VARCHAR(50) DEFAULT 'General'"
        ],
        'Projects' => [
            'coordination_status' => "VARCHAR(50) DEFAULT 'Draft'"
        ]
    ];

    foreach ($tablesToUpdate as $table => $columns) {
        foreach ($columns as $column => $def) {
            $check = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
            if ($check && $check->num_rows == 0) {
                $conn->query("ALTER TABLE `$table` ADD COLUMN `$column` $def");
            }
        }
    }

    // --- DATA CLEANUP: Fix incorrectly defaulted legacy files ---
    // 1. Tag Nutritional files (if name matches and it's currently at default 'Physical' or 'General')
    $conn->query("UPDATE Project_Files SET Category = 'Nutritional' WHERE (Category = 'Physical' OR Category = 'General' OR Category IS NULL) AND (LOWER(FileName) LIKE '%nutri%' OR LOWER(FileName) LIKE '%nutrition%')");
    // 2. Tag Cognitive files
    $conn->query("UPDATE Project_Files SET Category = 'Cognitive' WHERE (Category = 'Physical' OR Category = 'General' OR Category IS NULL) AND (LOWER(FileName) LIKE '%cog%' OR LOWER(FileName) LIKE '%cognition%')");
    // 3. Ensure Physical files have correct category
    $conn->query("UPDATE Project_Files SET Category = 'Physical' WHERE (Category = 'General' OR Category IS NULL) AND (LOWER(FileName) LIKE '%phys%' OR LOWER(FileName) LIKE '%physical%')");
    // 4. Move "False Physicals" (files defaulted to Physical but with no Physical keywords) to General
    $conn->query("UPDATE Project_Files SET Category = 'General' WHERE Category = 'Physical' AND LOWER(FileName) NOT LIKE '%phys%' AND LOWER(FileName) NOT LIKE '%physical%'");

    $conn->query("UPDATE Parameters_Dictionary SET Category = 'Physical' WHERE Category IS NULL");

    // Indexes
    $indexes = [
        'Test_Results' => [
            'idx_sys_athlete_uid' => 'SysAthleteUID',
            'idx_sys_athlete_ref' => 'system_athlete_ref'
        ]
    ];
    foreach ($indexes as $table => $idxMap) {
        foreach ($idxMap as $idxName => $colName) {
            $check = $conn->query("SHOW INDEX FROM `$table` WHERE Key_name = '$idxName'");
            if ($check && $check->num_rows == 0) {
                $conn->query("ALTER TABLE `$table` ADD INDEX `$idxName` (`$colName`)");
            }
        }
    }

    // Public project registration workflow schema
    $projCols = [
        'slug' => "VARCHAR(160) NULL UNIQUE",
        'status' => "VARCHAR(16) NOT NULL DEFAULT 'Draft'",
        'created_by' => "INT NULL",
        'Category' => "VARCHAR(100) DEFAULT 'General'",
        'department_id' => "INT NULL",
        'assigned_hod_id' => "INT NULL",
        'Description' => "TEXT NULL",
        'coordination_status' => "VARCHAR(40) NOT NULL DEFAULT 'Draft'",
        'created_at' => "TIMESTAMP DEFAULT CURRENT_TIMESTAMP",
    ];
    foreach ($projCols as $c => $def) {
        $check = $conn->query("SHOW COLUMNS FROM `Projects` LIKE '$c'");
        if ($check && $check->num_rows == 0) {
            $conn->query("ALTER TABLE `Projects` ADD COLUMN `$c` $def");
        }
    }
    $conn->query("CREATE TABLE IF NOT EXISTS project_form_fields (
        id INT AUTO_INCREMENT PRIMARY KEY,
        project_id INT NOT NULL,
        field_label VARCHAR(255) NOT NULL,
        field_type VARCHAR(40) NOT NULL DEFAULT 'text',
        is_mandatory TINYINT(1) NOT NULL DEFAULT 0,
        is_demographic TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_project (project_id),
        CONSTRAINT fk_pff_project FOREIGN KEY (project_id) REFERENCES Projects(ProjectID) ON DELETE CASCADE
    )");
    $conn->query("CREATE TABLE IF NOT EXISTS project_testee_results (
        id INT AUTO_INCREMENT PRIMARY KEY,
        project_id INT NOT NULL,
        registration_id INT NOT NULL,
        testee_unique_id VARCHAR(60) NULL,
        metrics_json JSON NOT NULL,
        entered_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ptr_project (project_id),
        INDEX idx_ptr_reg (registration_id)
    )");
    $conn->query("CREATE TABLE IF NOT EXISTS Project_Parameters_Mapping (
        mapping_id INT AUTO_INCREMENT PRIMARY KEY,
        ProjectID INT NOT NULL,
        ParameterID INT NULL,
        field_label VARCHAR(255) NOT NULL,
        field_type VARCHAR(40) NOT NULL DEFAULT 'text',
        is_mandatory TINYINT(1) NOT NULL DEFAULT 0,
        field_category TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        source_key VARCHAR(255) NULL,
        source_origin VARCHAR(40) NOT NULL DEFAULT 'legacy',
        created_by INT NULL,
        updated_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_project_field (ProjectID, field_label),
        INDEX idx_project_bucket (ProjectID, field_category, sort_order),
        CONSTRAINT fk_ppm_project FOREIGN KEY (ProjectID) REFERENCES Projects(ProjectID) ON DELETE CASCADE,
        CONSTRAINT fk_ppm_parameter FOREIGN KEY (ParameterID) REFERENCES Parameters_Dictionary(ParameterID) ON DELETE SET NULL
    )");

    $regCols = [
        'project_id' => "INT NULL",
        'unique_testee_id' => "VARCHAR(60) NULL",
        'project_demographics_json' => "JSON NULL",
        'is_public_registration' => "TINYINT(1) DEFAULT 1",
        'is_completed_test' => "TINYINT(1) DEFAULT 0",
    ];
    foreach ($regCols as $c => $def) {
        $check = $conn->query("SHOW COLUMNS FROM `registrations` LIKE '$c'");
        if ($check && $check->num_rows == 0) {
            $conn->query("ALTER TABLE `registrations` ADD COLUMN `$c` $def");
        }
    }
    $idx = $conn->query("SHOW INDEX FROM `registrations` WHERE Key_name = 'idx_project_id'");
    if ($idx && $idx->num_rows == 0) {
        $conn->query("ALTER TABLE `registrations` ADD INDEX idx_project_id (`project_id`)");
    }
    $uidx = $conn->query("SHOW INDEX FROM `registrations` WHERE Key_name = 'uk_unique_testee_id'");
    if ($uidx && $uidx->num_rows == 0) {
        $conn->query("ALTER TABLE `registrations` ADD UNIQUE INDEX uk_unique_testee_id (`unique_testee_id`)");
    }

    $mappingCols = [
        'ParameterID' => "INT NULL",
        'field_label' => "VARCHAR(255) NOT NULL",
        'field_type' => "VARCHAR(40) NOT NULL DEFAULT 'text'",
        'is_mandatory' => "TINYINT(1) NOT NULL DEFAULT 0",
        'field_category' => "TINYINT(1) NOT NULL DEFAULT 1",
        'sort_order' => "INT NOT NULL DEFAULT 0",
        'source_key' => "VARCHAR(255) NULL",
        'source_origin' => "VARCHAR(40) NOT NULL DEFAULT 'legacy'",
        'created_by' => "INT NULL",
        'updated_by' => "INT NULL",
        'created_at' => "TIMESTAMP DEFAULT CURRENT_TIMESTAMP",
        'updated_at' => "TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
    ];
    foreach ($mappingCols as $c => $def) {
        $check = $conn->query("SHOW COLUMNS FROM `Project_Parameters_Mapping` LIKE '$c'");
        if ($check && $check->num_rows == 0) {
            $conn->query("ALTER TABLE `Project_Parameters_Mapping` ADD COLUMN `$c` $def");
        }
    }

    $sessionCheck = $conn->query("SHOW COLUMNS FROM `Test_Results` LIKE 'session_id'");
    if ($sessionCheck && $sessionCheck->num_rows == 0) {
        $conn->query("ALTER TABLE `Test_Results` ADD COLUMN `session_id` VARCHAR(64) NULL");
    }
    $sessionIdx = $conn->query("SHOW INDEX FROM `Test_Results` WHERE Key_name = 'idx_session_id'");
    if ($sessionIdx && $sessionIdx->num_rows == 0) {
        $conn->query("ALTER TABLE `Test_Results` ADD INDEX `idx_session_id` (`session_id`)");
    }
} catch (Exception $e) {
    // If migration fails, we'll log it but try to proceed as the columns might already exist
}

if (!function_exists('slugify_project_name')) {
    function slugify_project_name($name)
    {
        $s = strtolower(trim((string) $name));
        $s = preg_replace('/[^a-z0-9]+/', '-', $s);
        $s = trim($s, '-');
        return $s !== '' ? $s : ('project-' . date('YmdHis'));
    }
}

// UUID Helper
if (!function_exists('generate_uuid_v4')) {
    function generate_uuid_v4()
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff)
        );
    }
}

if (!function_exists('clean_csv_header')) {
    function clean_csv_header($value)
    {
        $value = is_string($value) ? $value : '';
        // Strip UTF-8 BOM when present on first header cell.
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value);
        return trim($value);
    }
}

if (!function_exists('normalize_header_key')) {
    function normalize_header_key($value)
    {
        $value = strtolower(clean_csv_header($value));
        // Loose key: case-insensitive and separator-insensitive.
        return preg_replace('/[^a-z0-9]+/', '', $value);
    }
}

if (!function_exists('get_project_family_name')) {
    function get_project_family_name(mysqli $conn, int $projectId): string
    {
        if ($projectId <= 0) {
            return '';
        }
        $stmt = $conn->prepare("SELECT COALESCE(ProjectName, '') AS ProjectName FROM Projects WHERE ProjectID = ? LIMIT 1");
        $stmt->bind_param("i", $projectId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return trim((string) ($row['ProjectName'] ?? ''));
    }
}

if (!function_exists('normalize_project_family_key')) {
    function normalize_project_family_key(string $value): string
    {
        $value = strtolower(trim($value));
        return preg_replace('/[^a-z0-9]+/', '', $value);
    }
}

if (!function_exists('get_project_family_ids')) {
    function get_project_family_ids(mysqli $conn, int $projectId): array
    {
        $projectName = get_project_family_name($conn, $projectId);
        if ($projectName === '') {
            return [];
        }
        $normalizedTarget = normalize_project_family_key($projectName);
        $ids = [];
        $res = $conn->query("SELECT ProjectID, COALESCE(ProjectName, '') AS ProjectName FROM Projects ORDER BY ProjectID ASC");
        while ($row = $res->fetch_assoc()) {
            $candidateName = trim((string) ($row['ProjectName'] ?? ''));
            if (
                strcasecmp($candidateName, $projectName) === 0
                || normalize_project_family_key($candidateName) === $normalizedTarget
            ) {
                $ids[] = (int) ($row['ProjectID'] ?? 0);
            }
        }
        return array_values(array_filter(array_unique($ids)));
    }
}

if (!function_exists('normalize_category_name')) {
    function normalize_category_name($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/\s+/', ' ', $value);
        return ucwords(strtolower($value));
    }
}

if (!function_exists('get_all_dynamic_categories')) {
    function get_all_dynamic_categories(mysqli $conn): array
    {
        $queries = [
            "SELECT TRIM(Category) AS Category FROM Parameters_Dictionary WHERE Category IS NOT NULL AND TRIM(Category) <> ''",
            "SELECT TRIM(Category) AS Category FROM Project_Files WHERE Category IS NOT NULL AND TRIM(Category) <> ''",
            "SELECT TRIM(Category) AS Category FROM Projects WHERE Category IS NOT NULL AND TRIM(Category) <> ''"
        ];

        $sql = implode(" UNION ", $queries) . " ORDER BY Category ASC";
        $res = $conn->query($sql);
        $categories = [];
        while ($row = $res->fetch_assoc()) {
            $cat = normalize_category_name($row['Category'] ?? '');
            if ($cat !== '' && !in_array($cat, $categories, true)) {
                $categories[] = $cat;
            }
        }

        if (empty($categories)) {
            $categories = ['General', 'Physical', 'Cognitive', 'Nutritional'];
        }

        return $categories;
    }
}

/**
 * Preserve CSV values in a stable form: whole numbers as int (no 1.0 in JSON),
 * non-whole numerics as float rounded slightly to reduce binary float noise.
 */
if (!function_exists('normalize_csv_cell_value')) {
    function normalize_csv_cell_value($val)
    {
        if ($val === null) {
            return '';
        }
        $val = is_string($val) ? trim($val) : $val;
        if ($val === '') {
            return '';
        }
        if (!is_numeric($val)) {
            return is_string($val) ? $val : (string) $val;
        }
        // Preserve leading zeros (e.g. "001") as string — do not coerce to int
        if (is_string($val) && preg_match('/^0\d+$/', $val)) {
            return $val;
        }
        $num = (float) $val;
        if (!is_finite($num)) {
            return $val;
        }
        // Integer-like values (incl. "1.0", "2") → store as int
        if (floor($num) == $num && abs($num) < 1e15) {
            return (int) $num;
        }
        return round($num, 10);
    }
}
if (!function_exists('rbac_is_project_lead')) {
    function rbac_is_project_lead(mysqli $conn, $projectId, $userId): bool
    {
        if (!$projectId || !$userId)
            return false;
        $stmt = $conn->prepare("SELECT is_lead FROM project_members WHERE ProjectID = ? AND UserID = ? LIMIT 1");
        $stmt->bind_param("ii", $projectId, $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();
        return (isset($row['is_lead']) && (int) $row['is_lead'] === 1);
    }
}
if (!function_exists('rbac_is_assigned_project_hod')) {
    function rbac_is_assigned_project_hod(mysqli $conn, int $projectId, int $userId): bool
    {
        if ($projectId <= 0 || $userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare("SELECT assigned_hod_id FROM Projects WHERE ProjectID = ? LIMIT 1");
        $stmt->bind_param("i", $projectId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return ((int) ($row['assigned_hod_id'] ?? 0)) === $userId;
    }
}
if (!function_exists('project_user_can_manage_mapping')) {
    function project_user_can_manage_mapping(mysqli $conn, int $projectId, int $userId, string $status = ''): bool
    {
        if (rbac_session_has_it_console_access() || rbac_has_centre_head_dashboard()) {
            return true;
        }
        $normStatus = strtolower(trim($status));
        if ($normStatus === 'pending hod' || $normStatus === 'awaiting hod setup') {
            return rbac_is_assigned_project_hod($conn, $projectId, $userId);
        }
        if ($normStatus === 'awaiting lead refinement') {
            return rbac_is_project_lead($conn, $projectId, $userId);
        }
        return rbac_is_assigned_project_hod($conn, $projectId, $userId) || rbac_is_project_lead($conn, $projectId, $userId);
    }
}
if (!function_exists('normalize_project_field_type')) {
    function normalize_project_field_type($value): string
    {
        $type = strtolower(trim((string) $value));
        return in_array($type, ['number', 'date', 'email', 'tel', 'textarea', 'select'], true) ? $type : 'text';
    }
}
if (!function_exists('default_field_category_from_label')) {
    function default_field_category_from_label(string $label, string $visibility = ''): int
    {
        if (strcasecmp(trim($visibility), 'Public') === 0) {
            return 0;
        }
        $key = normalize_header_key($label);
        $demoKeys = [
            'fullname', 'name', 'firstname', 'lastname', 'athletename', 'testeename', 'email', 'phone',
            'mobilenumber', 'dob', 'dateofbirth', 'gender', 'age', 'city', 'state', 'address', 'sport',
            'sporttype', 'team', 'height', 'weight', 'dominanthand', 'dominantleg', 'bloodgroup',
            'school', 'college', 'grade', 'playerid', 'athleteid'
        ];
        return in_array($key, $demoKeys, true) ? 0 : 1;
    }
}
if (!function_exists('sync_project_compatibility_tables')) {
    function sync_project_compatibility_tables(mysqli $conn, int $projectId): void
    {
        $rows = [];
        $stmt = $conn->prepare("
            SELECT mapping_id, ParameterID, field_label, field_type, is_mandatory, field_category, sort_order
            FROM Project_Parameters_Mapping
            WHERE ProjectID = ?
            ORDER BY field_category ASC, sort_order ASC, mapping_id ASC
        ");
        $stmt->bind_param("i", $projectId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $stmt->close();

        $conn->query("DELETE FROM project_form_fields WHERE project_id = " . (int) $projectId);
        $conn->query("DELETE FROM Project_Parameters WHERE ProjectID = " . (int) $projectId);

        if (!$rows) {
            return;
        }

        $formStmt = $conn->prepare("INSERT INTO project_form_fields (project_id, field_label, field_type, is_mandatory, is_demographic, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
        $paramStmt = $conn->prepare("INSERT IGNORE INTO Project_Parameters (ProjectID, ParameterID) VALUES (?, ?)");

        foreach ($rows as $idx => $row) {
            $fieldLabel = (string) ($row['field_label'] ?? '');
            $fieldType = normalize_project_field_type($row['field_type'] ?? 'text');
            $isMandatory = (int) ($row['is_mandatory'] ?? 0);
            $isDemographic = ((int) ($row['field_category'] ?? 1) === 0) ? 1 : 0;
            $sortOrder = (int) ($row['sort_order'] ?? $idx);
            if ($fieldLabel === '') {
                continue;
            }
            $formStmt->bind_param("issiii", $projectId, $fieldLabel, $fieldType, $isMandatory, $isDemographic, $sortOrder);
            $formStmt->execute();

            $parameterId = (int) ($row['ParameterID'] ?? 0);
            if ($parameterId > 0) {
                $paramStmt->bind_param("ii", $projectId, $parameterId);
                $paramStmt->execute();
            }
        }
        $formStmt->close();
        $paramStmt->close();
    }
}
if (!function_exists('get_project_mapping_rows')) {
    function get_project_mapping_rows(mysqli $conn, int $projectId): array
    {
        $rows = [];
        $stmt = $conn->prepare("
            SELECT ppm.mapping_id, ppm.ProjectID, ppm.ParameterID, ppm.field_label, ppm.field_type, ppm.is_mandatory,
                   ppm.field_category, ppm.sort_order, ppm.source_key, ppm.source_origin,
                   pd.ParameterName, pd.Category AS dictionary_category, pd.visibility_level
            FROM Project_Parameters_Mapping ppm
            LEFT JOIN Parameters_Dictionary pd ON pd.ParameterID = ppm.ParameterID
            WHERE ppm.ProjectID = ?
            ORDER BY ppm.field_category ASC, ppm.sort_order ASC, ppm.mapping_id ASC
        ");
        $stmt->bind_param("i", $projectId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $row['mapping_id'] = (int) $row['mapping_id'];
            $row['ParameterID'] = (int) ($row['ParameterID'] ?? 0);
            $row['field_category'] = (int) ($row['field_category'] ?? 1);
            $row['is_mandatory'] = (int) ($row['is_mandatory'] ?? 0);
            $row['sort_order'] = (int) ($row['sort_order'] ?? 0);
            $rows[] = $row;
        }
        $stmt->close();
        if ($rows) {
            return $rows;
        }

        $legacyStmt = $conn->prepare("
            SELECT id, field_label, field_type, is_mandatory, is_demographic, sort_order
            FROM project_form_fields
            WHERE project_id = ?
            ORDER BY sort_order ASC, id ASC
        ");
        $legacyStmt->bind_param("i", $projectId);
        $legacyStmt->execute();
        $legacyRes = $legacyStmt->get_result();
        while ($row = $legacyRes->fetch_assoc()) {
            $rows[] = [
                'mapping_id' => (int) ($row['id'] ?? 0),
                'ProjectID' => $projectId,
                'ParameterID' => 0,
                'field_label' => (string) ($row['field_label'] ?? ''),
                'field_type' => normalize_project_field_type($row['field_type'] ?? 'text'),
                'is_mandatory' => (int) ($row['is_mandatory'] ?? 0),
                'field_category' => !empty($row['is_demographic']) ? 0 : 1,
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'source_key' => (string) ($row['field_label'] ?? ''),
                'source_origin' => 'legacy_form_fields',
                'ParameterName' => (string) ($row['field_label'] ?? ''),
                'dictionary_category' => '',
                'visibility_level' => !empty($row['is_demographic']) ? 'Public' : 'Specialist',
            ];
        }
        $legacyStmt->close();
        return $rows;
    }
}
if (!function_exists('get_project_family_mapping_rows')) {
    function get_project_family_mapping_rows(mysqli $conn, int $projectId): array
    {
        $familyIds = get_project_family_ids($conn, $projectId);
        foreach ($familyIds as $familyProjectId) {
            $familyProjectId = (int) $familyProjectId;
            if ($familyProjectId <= 0 || $familyProjectId === $projectId) {
                continue;
            }
            $rows = get_project_mapping_rows($conn, $familyProjectId);
            if ($rows) {
                return array_map(static function ($row) use ($projectId) {
                    $row['ProjectID'] = $projectId;
                    $row['source_origin'] = (string) ($row['source_origin'] ?? 'family_view');
                    return $row;
                }, $rows);
            }
        }
        return [];
    }
}
if (!function_exists('get_related_project_mapping_rows')) {
    function get_related_project_mapping_rows(mysqli $conn, int $projectId): array
    {
        $metaStmt = $conn->prepare("
            SELECT p.ProjectID, COALESCE(p.ProjectName, '') AS ProjectName, COALESCE(p.assigned_hod_id, 0) AS assigned_hod_id,
                   COALESCE(p.created_by, 0) AS created_by, COALESCE(pm.UserID, 0) AS lead_id
            FROM Projects p
            LEFT JOIN project_members pm ON pm.ProjectID = p.ProjectID AND pm.is_lead = 1
            WHERE p.ProjectID = ?
            LIMIT 1
        ");
        $metaStmt->bind_param("i", $projectId);
        $metaStmt->execute();
        $target = $metaStmt->get_result()->fetch_assoc();
        $metaStmt->close();
        if (!$target) {
            return [];
        }

        $targetName = normalize_project_family_key((string) ($target['ProjectName'] ?? ''));
        $targetHod = (int) ($target['assigned_hod_id'] ?? 0);
        $targetLead = (int) ($target['lead_id'] ?? 0);
        $targetCreator = (int) ($target['created_by'] ?? 0);

        $candidateRows = [];
        $candidateSql = "
            SELECT p.ProjectID, COALESCE(p.ProjectName, '') AS ProjectName, COALESCE(p.assigned_hod_id, 0) AS assigned_hod_id,
                   COALESCE(p.created_by, 0) AS created_by, COALESCE(pm.UserID, 0) AS lead_id,
                   COUNT(ppm.mapping_id) AS mapped_count
            FROM Projects p
            LEFT JOIN project_members pm ON pm.ProjectID = p.ProjectID AND pm.is_lead = 1
            INNER JOIN Project_Parameters_Mapping ppm ON ppm.ProjectID = p.ProjectID
            WHERE p.ProjectID <> ?
            GROUP BY p.ProjectID, p.ProjectName, p.assigned_hod_id, p.created_by, pm.UserID
            HAVING COUNT(ppm.mapping_id) > 0
            ORDER BY p.ProjectID DESC
        ";
        $candidateStmt = $conn->prepare($candidateSql);
        $candidateStmt->bind_param("i", $projectId);
        $candidateStmt->execute();
        $candidateRes = $candidateStmt->get_result();
        while ($row = $candidateRes->fetch_assoc()) {
            $score = 0;
            $candidateName = normalize_project_family_key((string) ($row['ProjectName'] ?? ''));
            if ($targetName !== '' && $candidateName === $targetName) {
                $score += 100;
            }
            if ($targetHod > 0 && (int) ($row['assigned_hod_id'] ?? 0) === $targetHod) {
                $score += 25;
            }
            if ($targetLead > 0 && (int) ($row['lead_id'] ?? 0) === $targetLead) {
                $score += 20;
            }
            if ($targetCreator > 0 && (int) ($row['created_by'] ?? 0) === $targetCreator) {
                $score += 10;
            }
            if ($score > 0) {
                $row['_match_score'] = $score;
                $candidateRows[] = $row;
            }
        }
        $candidateStmt->close();

        if (!$candidateRows) {
            return [];
        }

        usort($candidateRows, static function ($a, $b) {
            $scoreCmp = ((int) ($b['_match_score'] ?? 0)) <=> ((int) ($a['_match_score'] ?? 0));
            if ($scoreCmp !== 0) {
                return $scoreCmp;
            }
            $mappedCmp = ((int) ($b['mapped_count'] ?? 0)) <=> ((int) ($a['mapped_count'] ?? 0));
            if ($mappedCmp !== 0) {
                return $mappedCmp;
            }
            return ((int) ($b['ProjectID'] ?? 0)) <=> ((int) ($a['ProjectID'] ?? 0));
        });

        $rows = get_project_mapping_rows($conn, (int) ($candidateRows[0]['ProjectID'] ?? 0));
        if (!$rows) {
            return [];
        }
        return array_map(static function ($row) use ($projectId) {
            $row['ProjectID'] = $projectId;
            $row['source_origin'] = (string) ($row['source_origin'] ?? 'related_view');
            return $row;
        }, $rows);
    }
}
if (!function_exists('discover_legacy_project_parameters')) {
    function discover_legacy_project_parameters(mysqli $conn, int $projectId): array
    {
        $discoveries = [];
        $projectFamilyIds = get_project_family_ids($conn, $projectId);
        if (!$projectFamilyIds) {
            return [];
        }
        $dictLookup = [];
        $dict = $conn->query("SELECT ParameterID, ParameterName, Category, COALESCE(visibility_level, 'Specialist') AS visibility_level FROM Parameters_Dictionary");
        while ($dict && ($row = $dict->fetch_assoc())) {
            $norm = normalize_header_key((string) ($row['ParameterName'] ?? ''));
            if ($norm === '') {
                continue;
            }
            $dictLookup[$norm] = $row;
        }

        $placeholders = implode(',', array_fill(0, count($projectFamilyIds), '?'));
        $types = str_repeat('i', count($projectFamilyIds));
        $stmt = $conn->prepare("SELECT Metrics FROM Test_Results WHERE ProjectID IN ($placeholders)");
        $stmt->bind_param($types, ...$projectFamilyIds);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $metrics = json_decode((string) ($row['Metrics'] ?? '{}'), true);
            if (!is_array($metrics)) {
                continue;
            }
            foreach ($metrics as $rawKey => $rawValue) {
                $norm = normalize_header_key((string) $rawKey);
                if ($norm === '' || in_array($norm, ['systemid', 'sessionid'], true)) {
                    continue;
                }
                if (!isset($discoveries[$norm])) {
                    $dictRow = $dictLookup[$norm] ?? null;
                    $label = $dictRow['ParameterName'] ?? (string) $rawKey;
                    $fieldType = is_numeric($rawValue) ? 'number' : 'text';
                    $discoveries[$norm] = [
                        'source_key' => (string) $rawKey,
                        'field_label' => $label,
                        'field_type' => $fieldType,
                        'ParameterID' => (int) ($dictRow['ParameterID'] ?? 0),
                        'dictionary_category' => (string) ($dictRow['Category'] ?? ''),
                        'visibility_level' => (string) ($dictRow['visibility_level'] ?? 'Specialist'),
                        'field_category' => default_field_category_from_label($label, (string) ($dictRow['visibility_level'] ?? '')),
                        'discovery_count' => 0,
                    ];
                }
                $discoveries[$norm]['discovery_count']++;
            }
        }
        $stmt->close();
        uasort($discoveries, static function ($a, $b) {
            return strcasecmp((string) $a['field_label'], (string) $b['field_label']);
        });
        return array_values($discoveries);
    }
}
if (!function_exists('discover_uploaded_library_parameters')) {
    function discover_uploaded_library_parameters(mysqli $conn): array
    {
        $discoveries = [];
        $dictLookup = [];
        $dict = $conn->query("SELECT ParameterID, ParameterName, Category, COALESCE(visibility_level, 'Specialist') AS visibility_level FROM Parameters_Dictionary");
        while ($dict && ($row = $dict->fetch_assoc())) {
            $norm = normalize_header_key((string) ($row['ParameterName'] ?? ''));
            if ($norm === '') {
                continue;
            }
            $dictLookup[$norm] = $row;
        }

        $res = $conn->query("
            SELECT tr.Metrics
            FROM Test_Results tr
            WHERE EXISTS (
                SELECT 1
                FROM Project_Files pf
                WHERE pf.ProjectID = tr.ProjectID
            )
        ");
        while ($res && ($row = $res->fetch_assoc())) {
            $metrics = json_decode((string) ($row['Metrics'] ?? '{}'), true);
            if (!is_array($metrics)) {
                continue;
            }
            foreach ($metrics as $rawKey => $rawValue) {
                $norm = normalize_header_key((string) $rawKey);
                if ($norm === '' || in_array($norm, ['systemid', 'sessionid'], true)) {
                    continue;
                }
                if (!isset($discoveries[$norm])) {
                    $dictRow = $dictLookup[$norm] ?? null;
                    $label = $dictRow['ParameterName'] ?? (string) $rawKey;
                    $discoveries[$norm] = [
                        'source_key' => (string) $rawKey,
                        'field_label' => $label,
                        'field_type' => is_numeric($rawValue) ? 'number' : 'text',
                        'ParameterID' => (int) ($dictRow['ParameterID'] ?? 0),
                        'dictionary_category' => (string) ($dictRow['Category'] ?? ''),
                        'visibility_level' => (string) ($dictRow['visibility_level'] ?? 'Specialist'),
                        'field_category' => default_field_category_from_label($label, (string) ($dictRow['visibility_level'] ?? '')),
                        'discovery_count' => 0,
                        'source_origin' => 'library',
                    ];
                }
                $discoveries[$norm]['discovery_count']++;
            }
        }
        uasort($discoveries, static function ($a, $b) {
            return strcasecmp((string) $a['field_label'], (string) $b['field_label']);
        });
        return array_values($discoveries);
    }
}
if (!function_exists('seed_project_mapping_from_legacy')) {
    function seed_project_mapping_from_legacy(mysqli $conn, int $projectId, int $userId = 0): array
    {
        $existing = get_project_mapping_rows($conn, $projectId);
        $familyFallbackRows = [];
        if (!$existing) {
            $familyIds = get_project_family_ids($conn, $projectId);
            foreach ($familyIds as $familyProjectId) {
                $familyProjectId = (int) $familyProjectId;
                if ($familyProjectId <= 0 || $familyProjectId === $projectId) {
                    continue;
                }
                $familyRows = get_project_mapping_rows($conn, $familyProjectId);
                if (!$familyRows) {
                    continue;
                }
                if (!$familyFallbackRows) {
                    $familyFallbackRows = array_map(static function ($row) use ($projectId) {
                        $row['ProjectID'] = $projectId;
                        return $row;
                    }, $familyRows);
                }

                $insert = $conn->prepare("
                    INSERT INTO Project_Parameters_Mapping
                    (ProjectID, ParameterID, field_label, field_type, is_mandatory, field_category, sort_order, source_key, source_origin, created_by, updated_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'family_seed', ?, ?)
                ");
                foreach ($familyRows as $idx => $row) {
                    $parameterId = (int) ($row['ParameterID'] ?? 0);
                    $fieldLabel = trim((string) ($row['field_label'] ?? ''));
                    if ($fieldLabel === '') {
                        continue;
                    }
                    $fieldType = normalize_project_field_type($row['field_type'] ?? 'text');
                    $isMandatory = (int) ($row['is_mandatory'] ?? 0);
                    $fieldCategory = (int) ($row['field_category'] ?? 1);
                    $sortOrder = (int) ($row['sort_order'] ?? $idx);
                    $sourceKey = trim((string) ($row['source_key'] ?? $fieldLabel));
                    $insert->bind_param("iissiiisii", $projectId, $parameterId, $fieldLabel, $fieldType, $isMandatory, $fieldCategory, $sortOrder, $sourceKey, $userId, $userId);
                    $insert->execute();
                }
                $insert->close();
                sync_project_compatibility_tables($conn, $projectId);
                $existing = get_project_mapping_rows($conn, $projectId);
                if ($existing) {
                    break;
                }
            }
        }
        if (!$existing) {
            $dictRows = [];
            $dictStmt = $conn->prepare("
                SELECT pp.ParameterID, pd.ParameterName, pd.Category, COALESCE(pd.visibility_level, 'Specialist') AS visibility_level
                FROM Project_Parameters pp
                INNER JOIN Parameters_Dictionary pd ON pd.ParameterID = pp.ParameterID
                WHERE pp.ProjectID = ?
                ORDER BY pp.ParameterID ASC
            ");
            $dictStmt->bind_param("i", $projectId);
            $dictStmt->execute();
            $dictRes = $dictStmt->get_result();
            while ($row = $dictRes->fetch_assoc()) {
                $dictRows[] = $row;
            }
            $dictStmt->close();

            if ($dictRows) {
                $insert = $conn->prepare("
                    INSERT INTO Project_Parameters_Mapping
                    (ProjectID, ParameterID, field_label, field_type, is_mandatory, field_category, sort_order, source_key, source_origin, created_by, updated_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'dictionary_seed', ?, ?)
                ");
                foreach ($dictRows as $idx => $row) {
                    $parameterId = (int) ($row['ParameterID'] ?? 0);
                    $fieldLabel = trim((string) ($row['ParameterName'] ?? ''));
                    if ($fieldLabel === '') {
                        continue;
                    }
                    $fieldType = 'text';
                    $isMandatory = 0;
                    $fieldCategory = default_field_category_from_label($fieldLabel, (string) ($row['visibility_level'] ?? ''));
                    $sourceKey = $fieldLabel;
                    $insert->bind_param("iissiiisii", $projectId, $parameterId, $fieldLabel, $fieldType, $isMandatory, $fieldCategory, $idx, $sourceKey, $userId, $userId);
                    $insert->execute();
                }
                $insert->close();
                sync_project_compatibility_tables($conn, $projectId);
                $existing = get_project_mapping_rows($conn, $projectId);
            }
        }
        $discoveries = discover_legacy_project_parameters($conn, $projectId);
        if (!$discoveries) {
            return $existing ?: $familyFallbackRows;
        }

        $existingLookup = [];
        foreach ($existing as $row) {
            $normLabel = normalize_header_key((string) ($row['field_label'] ?? ''));
            $normSource = normalize_header_key((string) ($row['source_key'] ?? ''));
            if ($normLabel !== '') {
                $existingLookup[$normLabel] = true;
            }
            if ($normSource !== '') {
                $existingLookup[$normSource] = true;
            }
        }

        $insert = $conn->prepare("
            INSERT INTO Project_Parameters_Mapping
            (ProjectID, ParameterID, field_label, field_type, is_mandatory, field_category, sort_order, source_key, source_origin, created_by, updated_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'legacy', ?, ?)
        ");
        $sortOrder = count($existing);
        foreach ($discoveries as $idx => $item) {
            $normSource = normalize_header_key((string) ($item['source_key'] ?? ''));
            $normLabel = normalize_header_key((string) ($item['field_label'] ?? ''));
            if (($normSource !== '' && isset($existingLookup[$normSource])) || ($normLabel !== '' && isset($existingLookup[$normLabel]))) {
                continue;
            }
            $parameterId = (int) ($item['ParameterID'] ?? 0);
            $fieldLabel = (string) ($item['field_label'] ?? '');
            $fieldType = normalize_project_field_type($item['field_type'] ?? 'text');
            $isMandatory = 0;
            $fieldCategory = (int) ($item['field_category'] ?? 1);
            $currentSortOrder = $sortOrder++;
            $sourceKey = (string) ($item['source_key'] ?? $fieldLabel);
            $insert->bind_param("iissiiisii", $projectId, $parameterId, $fieldLabel, $fieldType, $isMandatory, $fieldCategory, $currentSortOrder, $sourceKey, $userId, $userId);
            $insert->execute();
            if ($normSource !== '') {
                $existingLookup[$normSource] = true;
            }
            if ($normLabel !== '') {
                $existingLookup[$normLabel] = true;
            }
        }
        $insert->close();

        sync_project_compatibility_tables($conn, $projectId);
        $finalRows = get_project_mapping_rows($conn, $projectId);
        return $finalRows ?: $familyFallbackRows;
    }
}
// -----------------------------------------------------------------

$action = $_GET['action'] ?? $_POST['action'] ?? '';

$actionHandlers = [];


// API Route extension for Global Parameter Search
if ($_SERVER['REQUEST_METHOD'] === 'GET' && strpos($_SERVER['REQUEST_URI'], '/parameters') !== false && !isset($_GET['action'])) {
    $action = 'search_global_parameters';
}

$actionHandlers['upload_csv'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['project_id'] ?? 0);
    $projectName = trim($_POST['project_name'] ?? '');
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    $isITConsole = rbac_session_has_it_console_access();
    $isCentreHead = rbac_has_centre_head_dashboard();
    $isLead = $projectId > 0 && rbac_is_project_lead($conn, $projectId, $userId);
    $canManageProjectIngestion = $isCentreHead || $isITConsole;

    // Guard: IT Console and Centre Head can create new projects via CSV
    if ($projectId === 0 && !$canManageProjectIngestion) {
        echo json_encode(['ok' => false, 'message' => 'Only IT or Centre Head can create new projects.']);
        exit;
    }

    // Guard: IT Console, Centre Head, or Project Lead can upload/append to existing projects
    if ($projectId > 0 && !$canManageProjectIngestion && !$isLead) {
        echo json_encode(['ok' => false, 'message' => 'Only IT, Centre Head, or Project Lead can upload data to this project.']);
        exit;
    }

    // IT Console and Centre Head can learn new metadata from uploaded CSV headers.
    $allowNewMetadata = $canManageProjectIngestion;

    if (!isset($_FILES['csv_file']) || ($projectId <= 0 && empty($projectName))) {
        echo json_encode(['ok' => false, 'message' => 'Missing file, project name or project ID']);
        exit;
    }

    $fileCustomName = trim($_POST['file_custom_name'] ?? '');
    $selectedCategory = $_POST['parameter_category'] ?? 'Physical';
    $newCategory = trim($_POST['new_parameter_category'] ?? '');
    $categoryUpload = normalize_category_name($newCategory !== '' ? $newCategory : $selectedCategory);
    if ($categoryUpload === '' || $categoryUpload === '__New__') {
        $categoryUpload = 'Physical';
    }
    $file = $_FILES['csv_file']['tmp_name'];
    $fileNameOriginal = !empty($fileCustomName) ? $fileCustomName : $_FILES['csv_file']['name'];

    if (($handle = fopen($file, "r")) !== FALSE) {
        try {
            $headers = fgetcsv($handle, 1000, ",");
            if (!$headers) {
                echo json_encode(['ok' => false, 'message' => 'Empty CSV']);
                exit;
            }
            $headers = array_map('clean_csv_header', $headers);

            // 1. Get or Create Project
            if (empty($projectId)) {
                $stmt = $conn->prepare("SELECT ProjectID FROM Projects WHERE ProjectName = ?");
                $stmt->bind_param("s", $projectName);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($row = $res->fetch_assoc()) {
                    $projectId = $row['ProjectID'];
                } else {
                    $istmt = $conn->prepare("INSERT INTO Projects (ProjectName, Category) VALUES (?, ?)");
                    $istmt->bind_param("ss", $projectName, $categoryUpload);
                    $istmt->execute();
                    $projectId = $conn->insert_id;
                    $istmt->close();
                }
                $stmt->close();
            } else {
                $projectId = (int) $projectId;
            }

            // 1.5 Create File Record
            $pstmt = $conn->prepare("INSERT INTO Project_Files (ProjectID, FileName, Category) VALUES (?, ?, ?)");
            $pstmt->bind_param("iss", $projectId, $fileNameOriginal, $categoryUpload);
            $pstmt->execute();
            $fileId = $conn->insert_id;
            $pstmt->close();

            $parameterMap = []; // Normalized Header name -> ParameterID
            $headerIndices = []; // loose key -> index
            $rawHeadersFound = $headers;
            $nameHeaderKeys = ['athletename'];
            $emailHeaderKeys = ['athleteemail'];
            $idHeaderKeys = ['athleteid', 'id', 'athleteidref', 'athleteref', 'athleteno'];

            // 2. Parse Headers & Learn Parameters
            foreach ($headers as $index => $header) {
                $header = clean_csv_header($header);
                $normalizedHeader = strtolower($header);
                $normalizedHeaderKey = normalize_header_key($header);
                if ($normalizedHeaderKey === '') {
                    continue; // Ignore blank/garbled header cells safely.
                }
                $headerIndices[$normalizedHeaderKey] = $index;

                if (in_array($normalizedHeaderKey, $nameHeaderKeys, true) || in_array($normalizedHeaderKey, $emailHeaderKeys, true) || in_array($normalizedHeaderKey, $idHeaderKeys, true)) {
                    continue;
                }

                // Check if parameter exists (case-insensitive + trim + loose separator-insensitive)
                $stmt = $conn->prepare("
                SELECT ParameterID, Category, ParameterName
                FROM Parameters_Dictionary
                WHERE LOWER(TRIM(ParameterName)) = ?
                   OR LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(ParameterName), ' ', ''), '_', ''), '-', ''), '.', ''), '/', ''), '(', ''), ')', '')) = ?
                LIMIT 1
            ");
                $stmt->bind_param("ss", $normalizedHeader, $normalizedHeaderKey);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($row = $res->fetch_assoc()) {
                    $paramId = $row['ParameterID'];
                    // Keep canonical existing ParameterName; only refresh category if needed.
                    $existingCategory = normalize_category_name($row['Category'] ?? '');
                    if ($existingCategory !== $categoryUpload) {
                        $ustmt = $conn->prepare("UPDATE Parameters_Dictionary SET Category = ? WHERE ParameterID = ?");
                        $ustmt->bind_param("si", $categoryUpload, $paramId);
                        $ustmt->execute();
                        $ustmt->close();
                    }
                } else {
                    // Learn new parameter; tolerate race/legacy duplicates gracefully.
                    if (!$allowNewMetadata) {
                        echo json_encode(['ok' => false, 'message' => "Restricted: Metadata '{$normalizedHeader}' does not exist in the Parameters Dictionary. Project leads cannot add new parameters."]);
                        exit;
                    }
                    try {
                        $istmt = $conn->prepare("INSERT INTO Parameters_Dictionary (ParameterName, Category) VALUES (?, ?)");
                        $istmt->bind_param("ss", $normalizedHeader, $categoryUpload);
                        $istmt->execute();
                        $paramId = $conn->insert_id;
                        $istmt->close();
                    } catch (Exception $paramEx) {
                        // If duplicate-key happened, resolve by fetching the existing row and continue upload.
                        $fstmt = $conn->prepare("
                        SELECT ParameterID
                        FROM Parameters_Dictionary
                        WHERE LOWER(TRIM(ParameterName)) = ?
                           OR LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(ParameterName), ' ', ''), '_', ''), '-', ''), '.', ''), '/', ''), '(', ''), ')', '')) = ?
                        LIMIT 1
                    ");
                        $fstmt->bind_param("ss", $normalizedHeader, $normalizedHeaderKey);
                        $fstmt->execute();
                        $fres = $fstmt->get_result();
                        if ($frow = $fres->fetch_assoc()) {
                            $paramId = (int) $frow['ParameterID'];
                        } else {
                            throw $paramEx;
                        }
                        $fstmt->close();
                    }
                }
                $stmt->close();

                $parameterMap[$normalizedHeader] = $paramId;

                // Link to Project
                $pstmt = $conn->prepare("INSERT IGNORE INTO Project_Parameters (ProjectID, ParameterID) VALUES (?, ?)");
                $pstmt->bind_param("ii", $projectId, $paramId);
                $pstmt->execute();
                $pstmt->close();
            }

            // Detect if athleteid is a raw CSV column (fallback resolution key)
            $athleteIdColKey = null;
            foreach ($idHeaderKeys as $candidate) {
                if (isset($headerIndices[$candidate])) {
                    $athleteIdColKey = $candidate;
                    break;
                }
            }
            $athleteNameColKey = null;
            foreach ($nameHeaderKeys as $candidate) {
                if (isset($headerIndices[$candidate])) {
                    $athleteNameColKey = $candidate;
                    break;
                }
            }
            $athleteEmailColKey = null;
            foreach ($emailHeaderKeys as $candidate) {
                if (isset($headerIndices[$candidate])) {
                    $athleteEmailColKey = $candidate;
                    break;
                }
            }

            // 3. Process Rows
            $successCount = 0;
            $skippedCount = 0;
            $rowNumber = 1;

            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                $rowNumber++;
                // Check if the entire row is empty
                if (
                    empty(array_filter($data, function ($val) {
                        return trim($val) !== '';
                    }))
                ) {
                    $skippedCount++;
                    continue;
                }

                $athleteName = ($athleteNameColKey !== null && isset($headerIndices[$athleteNameColKey]) && isset($data[$headerIndices[$athleteNameColKey]])) ? trim($data[$headerIndices[$athleteNameColKey]]) : '';
                $athleteEmail = ($athleteEmailColKey !== null && isset($headerIndices[$athleteEmailColKey]) && isset($data[$headerIndices[$athleteEmailColKey]])) ? trim($data[$headerIndices[$athleteEmailColKey]]) : null;
                $athleteEmail = ($athleteEmail !== null && $athleteEmail !== '') ? $athleteEmail : null;

                // Fallback: use raw athleteid column if no athlete name column
                $rawAthleteId = null;
                if ($athleteIdColKey && isset($headerIndices[$athleteIdColKey]) && isset($data[$headerIndices[$athleteIdColKey]])) {
                    $rawAthleteId = trim($data[$headerIndices[$athleteIdColKey]]);
                }

                // Build Metrics JSON (before identity checks for intelligent fallback decisions)
                $metrics = [];
                $hasValidMetrics = false;
                foreach ($parameterMap as $pName => $pId) {
                    $metricHeaderKey = normalize_header_key($pName);
                    if (isset($headerIndices[$metricHeaderKey]) && isset($data[$headerIndices[$metricHeaderKey]])) {
                        $val = trim($data[$headerIndices[$metricHeaderKey]]);
                        $metrics[$pName] = normalize_csv_cell_value($val);
                        if ($val !== '') {
                            $hasValidMetrics = true;
                        }
                    }
                }

                // Preserve identity fields from CSV inside Metrics for full-column visibility in explorer.
                if (!empty($rawAthleteId)) {
                    $metrics['athleteid'] = normalize_csv_cell_value($rawAthleteId);
                }
                if (!empty($athleteName)) {
                    $metrics['athlete name'] = $athleteName;
                }
                if (!empty($athleteEmail)) {
                    $metrics['athlete email'] = $athleteEmail;
                }

                // Skip row only when it has no identity and no meaningful metric data.
                if (empty($athleteName) && empty($rawAthleteId) && !$hasValidMetrics) {
                    $skippedCount++;
                    continue;
                }

                // Missing ID/name but has valid metrics -> assign deterministic placeholder for this CSV row.
                if (empty($athleteName) && empty($rawAthleteId) && $hasValidMetrics) {
                    $rawAthleteId = "Unknown_Athlete_Row_" . $rowNumber;
                    $athleteName = $rawAthleteId;
                }

                try {
                    // --- Athlete & Reference Resolution ---
                    $sysAthleteUID = null;
                    $systemAthleteRef = null;

                    if (!empty($athleteName)) {
                        // Primary resolution: by name (+email when available)
                        if ($athleteEmail !== null) {
                            $stmt = $conn->prepare("SELECT AthleteID FROM Athletes WHERE AthleteName = ? AND (AthleteEmail = ? OR AthleteEmail IS NULL) LIMIT 1");
                            $stmt->bind_param("ss", $athleteName, $athleteEmail);
                        } else {
                            $stmt = $conn->prepare("SELECT AthleteID FROM Athletes WHERE AthleteName = ? LIMIT 1");
                            $stmt->bind_param("s", $athleteName);
                        }
                        $stmt->execute();
                        $res = $stmt->get_result();
                        if ($arow = $res->fetch_assoc()) {
                            $sysAthleteUID = $arow['AthleteID'];
                        } else {
                            $istmt = $conn->prepare("INSERT INTO Athletes (AthleteName, AthleteEmail) VALUES (?, ?)");
                            $istmt->bind_param("ss", $athleteName, $athleteEmail);
                            $istmt->execute();
                            $sysAthleteUID = $conn->insert_id;
                            $istmt->close();
                        }
                        $stmt->close();
                    }

                    // One system-generated UUID per ingested row (used for KPI "athletes" = distinct rows / system identities)
                    $systemAthleteRef = generate_uuid_v4();
                    $metrics['system_id'] = $systemAthleteRef;
                    // --- End Athlete & Reference Resolution ---

                    // FINAL VALIDATION: Ensure we have an AthleteID (Must not be NULL for DB constraint)
                    if ($sysAthleteUID === null) {
                        $skippedCount++;
                        continue;
                    }

                    $metricsJson = json_encode($metrics);
                    $rstmt = $conn->prepare("INSERT INTO Test_Results (ProjectID, AthleteID, Metrics, FileID, SysAthleteUID, system_athlete_ref) VALUES (?, ?, ?, ?, ?, ?)");
                    $rstmt->bind_param("iisiis", $projectId, $sysAthleteUID, $metricsJson, $fileId, $sysAthleteUID, $systemAthleteRef);
                    $rstmt->execute();
                    $rstmt->close();
                    $successCount++;
                } catch (Exception $rowEx) {
                    // Continue ingestion even if one row fails.
                    $skippedCount++;
                    continue;
                }
            }

            fclose($handle);
            $message = "CSV imported successfully. $successCount rows added.";
            if ($skippedCount > 0) {
                $foundHeadersLog = implode(', ', array_filter($rawHeadersFound, function ($h) {
                    return $h !== '';
                }));
                $expectedHeadersLog = 'AthleteID, Athlete ID, athlete_id, id';
                $message .= " Skipped $skippedCount rows due to missing IDs or empty data. Found headers: [" . $foundHeadersLog . "]. Expected one of: [" . $expectedHeadersLog . "].";
            }
            echo json_encode(['ok' => true, 'message' => $message, 'projectId' => $projectId]);
        } catch (Exception $e) {
            fclose($handle);
            echo json_encode(['ok' => false, 'message' => 'Upload failed: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['ok' => false, 'message' => 'Could not open file']);
    }
    exit;
};


$actionHandlers['get_all_parameters'] = function() use ($conn, $action) {
    $cat = $_GET['category'] ?? '';
    if (!empty($cat)) {
        $stmt = $conn->prepare("SELECT * FROM Parameters_Dictionary WHERE LOWER(IFNULL(Category, 'physical')) = LOWER(?) ORDER BY ParameterName");
        $stmt->bind_param("s", $cat);
        $stmt->execute();
        $res = $stmt->get_result();
        $list = [];
        while ($row = $res->fetch_assoc())
            $list[] = $row;
        $stmt->close();
    } else {
        $res = $conn->query("SELECT * FROM Parameters_Dictionary ORDER BY ParameterName");
        $list = [];
        while ($row = $res->fetch_assoc())
            $list[] = $row;
    }

    // Deduplication Logic: Normalize Input, Structural Cleaning, Compare and Resolve
    $final_list = [];
    $seen = [];
    foreach ($list as $row) {
        $raw_name = $row['ParameterName'];
        // Convert to lowercase, strip leading/trailing whitespace, and remove all standard separators
        $clean_key = preg_replace('/[\s\-\_.,]+/', '', strtolower(trim($raw_name)));

        // Use clean_key for comparison, display exactly once
        if (!isset($seen[$clean_key])) {
            $seen[$clean_key] = true;
            $final_list[] = $row;
        }
    }

    echo json_encode(['ok' => true, 'parameters' => $final_list]);
    exit;
};


$actionHandlers['get_categories'] = function() use ($conn, $action) {
    $categories = get_all_dynamic_categories($conn);
    echo json_encode(['ok' => true, 'categories' => $categories]);
    exit;
};


$actionHandlers['create_manual_project'] = function() use ($conn, $action) {
    $name = trim($_POST['project_name'] ?? '');
    $category = trim($_POST['category'] ?? 'General');
    $params = $_POST['params'] ?? []; // Array of parameter IDs

    if (empty($name) || empty($params)) {
        echo json_encode(['ok' => false, 'message' => 'Project name and parameters required']);
        exit;
    }

    $slugBase = slugify_project_name($name);
    $slug = $slugBase;
    $seq = 2;
    while (true) {
        $chk = $conn->prepare("SELECT ProjectID FROM Projects WHERE slug = ? LIMIT 1");
        $chk->bind_param("s", $slug);
        $chk->execute();
        $exists = $chk->get_result()->fetch_assoc();
        $chk->close();
        if (!$exists)
            break;
        $slug = $slugBase . '-' . $seq;
        $seq++;
    }
    $status = 'Draft';
    $createdBy = (int) ($_SESSION['user_id'] ?? 0);
    $stmt = $conn->prepare("INSERT INTO Projects (ProjectName, slug, status, created_by, Category) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssis", $name, $slug, $status, $createdBy, $category);
    $stmt->execute();
    $projectId = $conn->insert_id;
    $stmt->close();

    foreach ($params as $pid) {
        $pid = (int) $pid;
        $pstmt = $conn->prepare("INSERT INTO Project_Parameters (ProjectID, ParameterID) VALUES (?, ?)");
        $pstmt->bind_param("ii", $projectId, $pid);
        $pstmt->execute();
        $pstmt->close();
    }

    echo json_encode(['ok' => true, 'message' => 'Project created', 'projectId' => $projectId, 'slug' => $slug]);
    exit;
};


$actionHandlers['update_manual_project'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $params = $_POST['params'] ?? []; // Array of parameter IDs

    if ($projectId <= 0 || empty($params)) {
        echo json_encode(['ok' => false, 'message' => 'Project ID and parameters required']);
        exit;
    }

    $dstmt = $conn->prepare("DELETE FROM Project_Parameters WHERE ProjectID = ?");
    $dstmt->bind_param("i", $projectId);
    $dstmt->execute();
    $dstmt->close();

    foreach ($params as $pid) {
        $pid = (int) $pid;
        $pstmt = $conn->prepare("INSERT INTO Project_Parameters (ProjectID, ParameterID) VALUES (?, ?)");
        $pstmt->bind_param("ii", $projectId, $pid);
        $pstmt->execute();
        $pstmt->close();
    }

    echo json_encode(['ok' => true, 'message' => 'Project schema updated successfully.']);
    exit;
};


$actionHandlers['delete_parameters'] = function() use ($conn, $action) {
    $params = $_POST['params'] ?? [];
    if (empty($params)) {
        echo json_encode(['ok' => false, 'message' => 'No parameters provided']);
        exit;
    }

    $stmt1 = $conn->prepare("DELETE FROM Project_Parameters WHERE ParameterID = ?");
    $stmt2 = $conn->prepare("DELETE FROM Parameters_Dictionary WHERE ParameterID = ?");

    foreach ($params as $pid) {
        $pid = (int) $pid;
        $stmt1->bind_param("i", $pid);
        $stmt1->execute();

        $stmt2->bind_param("i", $pid);
        $stmt2->execute();
    }

    $stmt1->close();
    $stmt2->close();

    echo json_encode(['ok' => true, 'message' => 'Parameters deleted successfully.']);
    exit;
};


$actionHandlers['get_projects'] = function() use ($conn, $action) {
    $res = $conn->query("
        SELECT 
            p.ProjectID, 
            p.ProjectName, 
            p.slug, 
            p.status, 
            p.Category, 
            COALESCE(p.coordination_status, 'Draft') as coordination_status, 
            COALESCE(p.assigned_hod_id, 0) as assigned_hod_id,
            u_hod.username as hod_name,
            u_lead.username as lead_name,
            pm.UserID as lead_id
        FROM Projects p
        LEFT JOIN users u_hod ON u_hod.id = p.assigned_hod_id
        LEFT JOIN project_members pm ON pm.ProjectID = p.ProjectID AND pm.is_lead = 1
        LEFT JOIN users u_lead ON u_lead.id = pm.UserID
        GROUP BY p.ProjectID
        ORDER BY p.ProjectID DESC
    ");
    $list = [];
    while ($row = $res->fetch_assoc())
        $list[] = $row;
    echo json_encode(['ok' => true, 'projects' => $list]);
    exit;
};


$actionHandlers['get_project_categories'] = function() use ($conn, $action) {
    $list = get_all_dynamic_categories($conn);
    echo json_encode(['ok' => true, 'categories' => $list]);
    exit;
};


$actionHandlers['get_manage_category_usage'] = function() use ($conn, $action) {
    $categories = get_all_dynamic_categories($conn);
    $usage = [];

    foreach ($categories as $category) {
        $row = [
            'category' => $category,
            'project_count' => 0,
            'file_count' => 0,
            'parameter_count' => 0,
            'total_count' => 0
        ];

        $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM Projects WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
        $stmt->bind_param("s", $category);
        $stmt->execute();
        $row['project_count'] = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmt->close();

        $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM Project_Files WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
        $stmt->bind_param("s", $category);
        $stmt->execute();
        $row['file_count'] = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmt->close();

        $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM Parameters_Dictionary WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
        $stmt->bind_param("s", $category);
        $stmt->execute();
        $row['parameter_count'] = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmt->close();

        $row['total_count'] = $row['project_count'] + $row['file_count'] + $row['parameter_count'];
        $usage[] = $row;
    }

    echo json_encode(['ok' => true, 'categories' => $usage]);
    exit;
};


$actionHandlers['delete_project_category'] = function() use ($conn, $action) {
    $category = normalize_category_name($_POST['category'] ?? '');
    $moveTo = normalize_category_name(($_POST['move_to_category'] ?? '') !== '' ? $_POST['move_to_category'] : ($_POST['new_category'] ?? ''));
    $deleteParameters = (int) ($_POST['delete_parameters'] ?? 0) === 1;

    if ($category === '') {
        echo json_encode(['ok' => false, 'message' => 'Category is required.']);
        exit;
    }

    if ($moveTo !== '' && strcasecmp($moveTo, $category) === 0) {
        echo json_encode(['ok' => false, 'message' => 'Choose a different target category before deleting.']);
        exit;
    }

    $counts = [
        'project_count' => 0,
        'file_count' => 0,
        'parameter_count' => 0
    ];

    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM Projects WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
    $stmt->bind_param("s", $category);
    $stmt->execute();
    $counts['project_count'] = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();

    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM Project_Files WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
    $stmt->bind_param("s", $category);
    $stmt->execute();
    $counts['file_count'] = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();

    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM Parameters_Dictionary WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
    $stmt->bind_param("s", $category);
    $stmt->execute();
    $counts['parameter_count'] = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();

    $totalCount = $counts['project_count'] + $counts['file_count'] + $counts['parameter_count'];
    if ($totalCount <= 0) {
        echo json_encode(['ok' => true, 'message' => 'Category is already empty and no longer in use.', 'counts' => $counts]);
        exit;
    }

    if ($moveTo === '' && ($counts['project_count'] > 0 || $counts['file_count'] > 0)) {
        $message = $counts['file_count'] > 0
            ? 'This category still has files linked to it. Move those files to another category before deleting the category.'
            : 'This category is still linked to projects. Move those projects to another category before deleting the category.';
        echo json_encode(['ok' => false, 'message' => $message, 'requires_move' => true, 'counts' => $counts]);
        exit;
    }

    if ($moveTo === '' && !$deleteParameters) {
        echo json_encode(['ok' => false, 'message' => 'Choose another category to move items to, or delete the parameters in this category.', 'requires_move' => true, 'counts' => $counts]);
        exit;
    }

    try {
        $conn->begin_transaction();

        $movedProjects = 0;
        $movedFiles = 0;
        $movedParameters = 0;
        $deletedParameters = 0;

        if ($moveTo !== '') {
            $stmt = $conn->prepare("UPDATE Projects SET Category = ? WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
            $stmt->bind_param("ss", $moveTo, $category);
            $stmt->execute();
            $movedProjects = (int) $stmt->affected_rows;
            $stmt->close();

            $stmt = $conn->prepare("UPDATE Project_Files SET Category = ? WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
            $stmt->bind_param("ss", $moveTo, $category);
            $stmt->execute();
            $movedFiles = (int) $stmt->affected_rows;
            $stmt->close();
        }

        if ($deleteParameters) {
            $parameterIds = [];
            $stmt = $conn->prepare("SELECT ParameterID FROM Parameters_Dictionary WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
            $stmt->bind_param("s", $category);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $pid = (int) ($row['ParameterID'] ?? 0);
                if ($pid > 0) {
                    $parameterIds[] = $pid;
                }
            }
            $stmt->close();

            $parameterIds = array_values(array_unique($parameterIds));
            if (!empty($parameterIds)) {
                $stmtProject = $conn->prepare("DELETE FROM Project_Parameters WHERE ParameterID = ?");
                $stmtMapping = $conn->prepare("DELETE FROM Project_Parameters_Mapping WHERE ParameterID = ?");
                $stmtDict = $conn->prepare("DELETE FROM Parameters_Dictionary WHERE ParameterID = ?");

                foreach ($parameterIds as $pid) {
                    $stmtProject->bind_param("i", $pid);
                    $stmtProject->execute();

                    $stmtMapping->bind_param("i", $pid);
                    $stmtMapping->execute();

                    $stmtDict->bind_param("i", $pid);
                    $stmtDict->execute();
                    $deletedParameters += (int) $stmtDict->affected_rows;
                }

                $stmtProject->close();
                $stmtMapping->close();
                $stmtDict->close();
            }
        } elseif ($moveTo !== '') {
            $stmt = $conn->prepare("UPDATE Parameters_Dictionary SET Category = ? WHERE LOWER(TRIM(COALESCE(Category, ''))) = LOWER(?)");
            $stmt->bind_param("ss", $moveTo, $category);
            $stmt->execute();
            $movedParameters = (int) $stmt->affected_rows;
            $stmt->close();
        }

        $conn->commit();

        $messageParts = [];
        if ($moveTo !== '') {
            $messageParts[] = "linked projects/files moved to {$moveTo}";
            if (!$deleteParameters) {
                $messageParts[] = "parameters moved to {$moveTo}";
            }
        }
        if ($deleteParameters) {
            $messageParts[] = "{$deletedParameters} parameter(s) deleted";
        }
        if (empty($messageParts)) {
            $messageParts[] = 'category removed from active use';
        }

        echo json_encode([
            'ok' => true,
            'message' => 'Category updated: ' . implode('; ', $messageParts) . '.',
            'moved' => [
                'projects' => $movedProjects,
                'files' => $movedFiles,
                'parameters' => $movedParameters
            ],
            'deleted_parameters' => $deletedParameters
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'message' => 'Could not delete category: ' . $e->getMessage()]);
    }
    exit;
};


$actionHandlers['update_project_details'] = function() use ($conn, $action) {
    $projectIdsRaw = $_POST['project_id'] ?? ''; // Can be a single ID or comma-separated list
    $newName = trim($_POST['project_name'] ?? '');
    $newCategory = trim($_POST['category'] ?? '');
    $createCategory = trim($_POST['new_category'] ?? '');

    $ids = [];
    if (strpos($projectIdsRaw, ',') !== false) {
        $ids = array_filter(array_map('intval', explode(',', $projectIdsRaw)));
    } else {
        $id = (int) $projectIdsRaw;
        if ($id > 0)
            $ids[] = $id;
    }

    if (empty($ids)) {
        echo json_encode(['ok' => false, 'message' => 'No valid project IDs provided']);
        exit;
    }

    $finalCategory = !empty($createCategory) ? $createCategory : $newCategory;
    if (empty($finalCategory))
        $finalCategory = 'General';

    $dbErrors = [];
    $updatedCount = 0;

    foreach ($ids as $pid) {
        // Get current project name to update all rows that might be conceptually linked by name
        $stmt = $conn->prepare("SELECT ProjectName FROM Projects WHERE ProjectID = ?");
        $stmt->bind_param("i", $pid);
        $stmt->execute();
        $currentName = $stmt->get_result()->fetch_assoc()['ProjectName'] ?? '';
        $stmt->close();

        if ($currentName !== '') {
            // Update all projects with this name (to maintain conceptual grouping if applicable)
            // or just update this specific ID if target name is different.
            // For a true "Push", we update the name and category for all rows of that name.
            $stmt = $conn->prepare("UPDATE Projects SET ProjectName = ?, Category = ? WHERE ProjectName = ?");
            $stmt->bind_param("sss", $newName, $finalCategory, $currentName);
            if ($stmt->execute()) {
                $updatedCount += $stmt->affected_rows;
            } else {
                $dbErrors[] = $conn->error;
            }
            $stmt->close();
        }
    }

    if ($updatedCount > 0) {
        echo json_encode(['ok' => true, 'message' => "Successfully updated/pushed projects.", 'updated_rows' => $updatedCount]);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Update failed: ' . implode(', ', array_unique($dbErrors))]);
    }
    exit;
};


$actionHandlers['get_project_params'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $category = trim($_GET['category'] ?? '');
    $sql = "
        SELECT DISTINCT pd.ParameterName, pd.DataType, pd.ParameterID, pd.Category 
        FROM Project_Parameters pp
        JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID
        JOIN Projects p ON pp.ProjectID = p.ProjectID
        WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)
    ";
    $types = "i";
    $bindParams = [$projectId];

    if ($category !== '') {
        $sql .= " AND LOWER(IFNULL(pd.Category, 'physical')) = LOWER(?)";
        $types .= "s";
        $bindParams[] = $category;
    }

    $sql .= " ORDER BY pd.ParameterName ASC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$bindParams);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc())
        $list[] = $row;
    $stmt->close();
    echo json_encode(['ok' => true, 'parameters' => $list]);
    exit;
};


$actionHandlers['get_athletes'] = function() use ($conn, $action) {
    $res = $conn->query("SELECT * FROM Athletes ORDER BY AthleteName");
    $list = [];
    while ($row = $res->fetch_assoc())
        $list[] = $row;
    echo json_encode(['ok' => true, 'athletes' => $list]);
    exit;
};


$actionHandlers['save_manual_result'] = function() use ($conn, $action) {
    try {
        $projectId = (int) ($_POST['projectId'] ?? 0);
        $athleteId = (int) ($_POST['athleteId'] ?? 0);
        $fileId = $_POST['fileId'] ?? ''; // Optional
        $metrics = $_POST['metrics'] ?? []; // Associative array

        if ($projectId <= 0 || $athleteId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Project and Athlete required']);
            exit;
        }

        $normalizedMetrics = [];
        foreach ($metrics as $key => $val) {
            $normalizedMetrics[strtolower($key)] = is_numeric($val) ? (float) $val : $val;
        }

        $isNewSession = false;
        if (empty($fileId)) {
            $sessionName = "Manual Session - " . date("Y-m-d H:i:s");
            $istmt = $conn->prepare("INSERT INTO Project_Files (ProjectID, FileName) VALUES (?, ?)");
            $istmt->bind_param("is", $projectId, $sessionName);
            $istmt->execute();
            $fileId = $conn->insert_id;
            $istmt->close();
            $isNewSession = true;
        } else {
            $fileId = (int) $fileId;
        }

        // One system UUID per saved row so KPI athlete counts match distinct result rows
        $systemAthleteRef = generate_uuid_v4();
        $normalizedMetrics['system_id'] = $systemAthleteRef;
        $metricsJson = json_encode($normalizedMetrics);

        $stmt = $conn->prepare("INSERT INTO Test_Results (ProjectID, AthleteID, Metrics, FileID, SysAthleteUID, system_athlete_ref) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            echo json_encode(['ok' => false, 'message' => 'Prepare failed: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param("iisiis", $projectId, $athleteId, $metricsJson, $fileId, $athleteId, $systemAthleteRef);

        if ($stmt->execute()) {
            echo json_encode(['ok' => true, 'message' => 'Result saved within ' . ($isNewSession ? 'new manual session' : 'selected session')]);
        } else {
            echo json_encode(['ok' => false, 'message' => 'Save failed']);
        }
        $stmt->close();
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'message' => 'Save failed: ' . $e->getMessage()]);
    }
    exit;
};


$actionHandlers['get_project_results'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $fileId = $_GET['fileId'] ?? '';

    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid Project ID required']);
        exit;
    }

    if (empty($fileId) || $fileId === 'all') {
        $stmt = $conn->prepare("
                SELECT tr.ResultID, a.AthleteID, a.AthleteName, a.AthleteEmail, tr.Metrics, tr.DateRecorded, pf.FileName, tr.SysAthleteUID, tr.system_athlete_ref
            FROM Test_Results tr
            LEFT JOIN Athletes a ON tr.SysAthleteUID = a.AthleteID
            LEFT JOIN Project_Files pf ON tr.FileID = pf.FileID
            JOIN Projects p ON tr.ProjectID = p.ProjectID
            WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)
            ORDER BY tr.DateRecorded DESC
        ");
        $stmt->bind_param("i", $projectId);
    } else {
        $fileId = (int) $fileId;
        $stmt = $conn->prepare("
            SELECT tr.ResultID, a.AthleteID, a.AthleteName, a.AthleteEmail, tr.Metrics, tr.DateRecorded, pf.FileName, tr.SysAthleteUID, tr.system_athlete_ref
            FROM Test_Results tr
            LEFT JOIN Athletes a ON tr.SysAthleteUID = a.AthleteID
            LEFT JOIN Project_Files pf ON tr.FileID = pf.FileID
            JOIN Projects p ON tr.ProjectID = p.ProjectID
            WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?) AND tr.FileID = ?
            ORDER BY tr.DateRecorded DESC
        ");
        $stmt->bind_param("ii", $projectId, $fileId);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) {
        $row['Metrics'] = json_decode($row['Metrics'], true);
        $list[] = $row;
    }
    $stmt->close();
    echo json_encode(['ok' => true, 'results' => $list]);
    exit;
};


$actionHandlers['get_explorer_kpis'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $categoryId = $_GET['categoryId'] ?? '';
    $fileId = (int) ($_GET['fileId'] ?? 0);

    // Dynamic WHERE and JOINS
    $whereClauses = [];
    $params = [];
    $types = "";

    // Base filters
    if ($projectId > 0) {
        $whereClauses[] = "p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)";
        $params[] = $projectId;
        $types .= "i";
    }
    if (!empty($categoryId)) {
        $whereClauses[] = "pd.Category = ?";
        $params[] = $categoryId;
        $types .= "s";
    }
    if ($fileId > 0) {
        $whereClauses[] = "pf.FileID = ?";
        $params[] = $fileId;
        $types .= "i";
    }

    $whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

    // 1. Athletes Count — distinct system-generated ID per row (system_athlete_ref); legacy rows fall back to ResultID
    $athleteExtraWhere = $whereSql;
    $aSql = "
        SELECT COUNT(DISTINCT COALESCE(NULLIF(TRIM(tr.system_athlete_ref), ''), CONCAT('legacy_row_', tr.ResultID))) as cnt 
        FROM Test_Results tr 
        JOIN Projects p ON tr.ProjectID = p.ProjectID
        LEFT JOIN Project_Files pf ON tr.FileID = pf.FileID
    ";
    if (!empty($categoryId)) {
        $aSql .= " JOIN Project_Parameters pp ON tr.ProjectID = pp.ProjectID JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID ";
    }
    $astmt = $conn->prepare("$aSql $athleteExtraWhere");
    if (!empty($params))
        $astmt->bind_param($types, ...$params);
    $astmt->execute();
    $athletes = $astmt->get_result()->fetch_assoc()['cnt'] ?? 0;
    $astmt->close();

    // 2. Files/Sessions Count
    $fSql = "
        SELECT COUNT(DISTINCT pf.FileID) as cnt 
        FROM Project_Files pf 
        JOIN Projects p ON pf.ProjectID = p.ProjectID
    ";
    if (!empty($categoryId)) {
        $fSql .= " JOIN Project_Parameters pp ON pf.ProjectID = pp.ProjectID JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID ";
    }
    $fstmt = $conn->prepare("$fSql $whereSql");
    if (!empty($params))
        $fstmt->bind_param($types, ...$params);
    $fstmt->execute();
    $files = $fstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
    $fstmt->close();

    // 3. Rows/Data Points Count
    $rSql = "
        SELECT COUNT(*) as cnt 
        FROM Test_Results tr 
        JOIN Projects p ON tr.ProjectID = p.ProjectID
        LEFT JOIN Project_Files pf ON tr.FileID = pf.FileID
    ";
    if (!empty($categoryId)) {
        $rSql .= " JOIN Project_Parameters pp ON tr.ProjectID = pp.ProjectID JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID ";
    }
    $rstmt = $conn->prepare("$rSql $whereSql");
    if (!empty($params))
        $rstmt->bind_param($types, ...$params);
    $rstmt->execute();
    $rows = $rstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
    $rstmt->close();

    echo json_encode(['ok' => true, 'athletes' => $athletes, 'files' => $files, 'rows' => $rows]);
    exit;
};


$actionHandlers['get_project_files'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $category = trim($_GET['category'] ?? '');

    $sql = "
        SELECT pf.FileID, pf.FileName, pf.UploadedAt, pf.Category
        FROM Project_Files pf
        JOIN Projects p ON pf.ProjectID = p.ProjectID
        WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)
    ";

    $params = [$projectId];
    $types = "i";

    if ($category !== '') {
        $stems = [
            'nutritional' => ['nutri', 'nutrition', 'nutritional'],
            'physical' => ['phys', 'physical'],
            'cognitive' => ['cog', 'cognitive', 'cognition']
        ];

        $lowCat = strtolower($category);
        $matchConditions = ["LOWER(pf.Category) = LOWER(?)"];
        $queryParams = [$category];
        $types = "s";

        if (isset($stems[$lowCat])) {
            foreach ($stems[$lowCat] as $stem) {
                $matchConditions[] = "LOWER(pf.FileName) LIKE LOWER(?)";
                $queryParams[] = "%" . $stem . "%";
                $types .= "s";
            }
        } else {
            // Default fuzzy match if category is not in stem map
            $matchConditions[] = "LOWER(pf.FileName) LIKE LOWER(?)";
            $queryParams[] = "%" . $category . "%";
            $types .= "s";
        }

        $sql .= " AND (" . implode(" OR ", $matchConditions) . ")";
        $params = array_merge([$projectId], $queryParams);
        $types = "i" . $types;
    }

    $sql .= " ORDER BY pf.UploadedAt DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) {
        $list[] = $row;
    }
    $stmt->close();
    echo json_encode(['ok' => true, 'files' => $list]);
    exit;
};


$actionHandlers['delete_project_file'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $fileId = (int) ($_POST['fileId'] ?? 0);

    if ($projectId <= 0 || $fileId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid Project ID and File ID required']);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM Test_Results WHERE FileID = ?");
    $stmt->bind_param("i", $fileId);

    if ($stmt->execute()) {
        $fstmt = $conn->prepare("DELETE FROM Project_Files WHERE FileID = ?");
        $fstmt->bind_param("i", $fileId);
        $fstmt->execute();
        $fstmt->close();

        echo json_encode(['ok' => true, 'message' => 'Test data for the selected file has been deleted.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to delete file data.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['delete_project_data'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid Project ID required']);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM Test_Results WHERE ProjectID IN (SELECT p2.ProjectID FROM (SELECT ProjectID FROM Projects WHERE ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)) AS p2)");
    $stmt->bind_param("i", $projectId);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'All imported data for this project has been cleared.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to clear data.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['delete_project'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid Project ID required']);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM Projects WHERE ProjectName = (SELECT p2.ProjectName FROM (SELECT ProjectName FROM Projects WHERE ProjectID = ?) AS p2)");
    $stmt->bind_param("i", $projectId);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Project and all associated data have been deleted.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to delete project.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['delete_projects_bulk'] = function() use ($conn, $action) {
    $idsRaw = $_POST['projectIds'] ?? [];
    $ids = [];
    if (is_array($idsRaw)) {
        foreach ($idsRaw as $v) {
            $id = (int) $v;
            if ($id > 0)
                $ids[] = $id;
        }
    }
    $ids = array_values(array_unique($ids));
    if (empty($ids)) {
        echo json_encode(['ok' => false, 'message' => 'Select at least one valid project.']);
        exit;
    }

    $tableExists = static function (mysqli $db, string $table): bool {
        $safe = $db->real_escape_string($table);
        $q = $db->query("SHOW TABLES LIKE '{$safe}'");
        return $q && $q->num_rows > 0;
    };

    $cleanupStatements = [];
    if ($tableExists($conn, 'project_testee_results'))
        $cleanupStatements[] = ['label' => 'project_testee_results', 'sql' => "DELETE FROM project_testee_results WHERE project_id = ?"];
    if ($tableExists($conn, 'registrations'))
        $cleanupStatements[] = ['label' => 'registrations', 'sql' => "DELETE FROM registrations WHERE project_id = ?"];
    if ($tableExists($conn, 'project_form_fields'))
        $cleanupStatements[] = ['label' => 'project_form_fields', 'sql' => "DELETE FROM project_form_fields WHERE project_id = ?"];
    if ($tableExists($conn, 'Test_Results'))
        $cleanupStatements[] = ['label' => 'Test_Results', 'sql' => "DELETE FROM Test_Results WHERE ProjectID = ?"];
    if ($tableExists($conn, 'Project_Files'))
        $cleanupStatements[] = ['label' => 'Project_Files', 'sql' => "DELETE FROM Project_Files WHERE ProjectID = ?"];
    if ($tableExists($conn, 'Project_Parameters'))
        $cleanupStatements[] = ['label' => 'Project_Parameters', 'sql' => "DELETE FROM Project_Parameters WHERE ProjectID = ?"];

    $warnings = [];
    $deletedProjects = 0;
    foreach ($ids as $pid) {
        foreach ($cleanupStatements as $spec) {
            try {
                $st = $conn->prepare($spec['sql']);
                $st->bind_param("i", $pid);
                $st->execute();
                $st->close();
            } catch (Throwable $e) {
                $warnings[] = $spec['label'] . ': ' . trim((string) $e->getMessage());
            }
        }
        try {
            $delProj = $conn->prepare("DELETE FROM Projects WHERE ProjectID = ?");
            $delProj->bind_param("i", $pid);
            $delProj->execute();
            $deletedProjects += (int) $delProj->affected_rows;
            $delProj->close();
        } catch (Throwable $e) {
            $warnings[] = 'Projects: ' . trim((string) $e->getMessage());
        }
    }

    if ($deletedProjects > 0) {
        $msg = 'Selected projects deleted successfully.';
        if (!empty($warnings)) {
            $msg .= ' Warnings: ' . implode(' | ', array_slice($warnings, 0, 3));
        }
        echo json_encode(['ok' => true, 'message' => $msg, 'deleted_count' => $deletedProjects]);
    } else {
        $detail = !empty($warnings) ? implode(' | ', array_slice($warnings, 0, 5)) : 'No matching projects deleted.';
        echo json_encode(['ok' => false, 'message' => 'Bulk delete failed: ' . $detail]);
    }
    exit;
};


$actionHandlers['get_project_form_fields'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid project required']);
        exit;
    }
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $rows = seed_project_mapping_from_legacy($conn, $projectId, $userId);
    if (!$rows) {
        $stmt = $conn->prepare("SELECT id, field_label, field_type, is_mandatory, is_demographic, sort_order FROM project_form_fields WHERE project_id = ? ORDER BY sort_order ASC, id ASC");
        $stmt->bind_param("i", $projectId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = [
                'mapping_id' => (int) ($r['id'] ?? 0),
                'field_label' => (string) ($r['field_label'] ?? ''),
                'field_type' => (string) ($r['field_type'] ?? 'text'),
                'type' => (string) ($r['field_type'] ?? 'text'),
                'is_mandatory' => (int) ($r['is_mandatory'] ?? 0),
                'field_category' => !empty($r['is_demographic']) ? 0 : 1,
                'is_demographic' => !empty($r['is_demographic']) ? 1 : 0,
                'sort_order' => (int) ($r['sort_order'] ?? 0),
            ];
        }
        $stmt->close();
    }
    $fields = array_map(static function ($row) {
        $row['label'] = $row['field_label'] ?? ($row['label'] ?? '');
        $row['type'] = $row['field_type'] ?? ($row['type'] ?? 'text');
        $row['is_demographic'] = ((int) ($row['field_category'] ?? 1) === 0) ? 1 : 0;
        return $row;
    }, $rows);
    echo json_encode(['ok' => true, 'fields' => $fields]);
    exit;
};


$actionHandlers['save_project_form_fields'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $fieldsJson = (string) ($_POST['fields_json'] ?? '[]');
    $fields = json_decode($fieldsJson, true);
    if ($projectId <= 0 || !is_array($fields)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid payload']);
        exit;
    }
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $pstmt = $conn->prepare("SELECT COALESCE(coordination_status, 'Draft') AS coordination_status FROM Projects WHERE ProjectID = ? LIMIT 1");
    $pstmt->bind_param("i", $projectId);
    $pstmt->execute();
    $project = $pstmt->get_result()->fetch_assoc();
    $pstmt->close();
    if (!project_user_can_manage_mapping($conn, $projectId, $userId, (string) ($project['coordination_status'] ?? 'Draft'))) {
        echo json_encode(['ok' => false, 'message' => 'You cannot edit this project schema at the current workflow stage.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        $conn->query("DELETE FROM Project_Parameters_Mapping WHERE ProjectID = " . (int) $projectId);
        $ins = $conn->prepare("INSERT INTO Project_Parameters_Mapping (ProjectID, ParameterID, field_label, field_type, is_mandatory, field_category, sort_order, source_key, source_origin, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'manual', ?, ?)");
        foreach ($fields as $idx => $f) {
            $label = trim((string) ($f['field_label'] ?? $f['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $type = normalize_project_field_type($f['field_type'] ?? ($f['type'] ?? 'text'));
            $mandatory = !empty($f['is_mandatory']) ? 1 : 0;
            $fieldCategory = array_key_exists('field_category', $f)
                ? (int) $f['field_category']
                : (!empty($f['is_demographic']) ? 0 : 1);
            $sort = (int) ($f['sort_order'] ?? $idx);
            $sourceKey = trim((string) ($f['source_key'] ?? $label));
            $parameterId = (int) ($f['ParameterID'] ?? $f['parameter_id'] ?? 0);
            if ($parameterId <= 0) {
                $parameterId = null;
            }
            $ins->bind_param("iissiiisii", $projectId, $parameterId, $label, $type, $mandatory, $fieldCategory, $sort, $sourceKey, $userId, $userId);
            $ins->execute();
        }
        $ins->close();
        sync_project_compatibility_tables($conn, $projectId);
        $conn->commit();
        echo json_encode(['ok' => true, 'message' => 'Form fields saved.']);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'message' => 'Save failed: ' . $e->getMessage()]);
    }
    exit;
};


$actionHandlers['get_project_parameter_mapping'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid project required']);
        exit;
    }

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $pstmt = $conn->prepare("
        SELECT ProjectID, ProjectName, COALESCE(coordination_status, 'Draft') AS coordination_status,
               COALESCE(assigned_hod_id, 0) AS assigned_hod_id
        FROM Projects WHERE ProjectID = ? LIMIT 1
    ");
    $pstmt->bind_param("i", $projectId);
    $pstmt->execute();
    $project = $pstmt->get_result()->fetch_assoc();
    $pstmt->close();
    if (!$project) {
        echo json_encode(['ok' => false, 'message' => 'Project not found.']);
        exit;
    }

    // Parameter Setup must be project-specific and start fresh for new HOD assignments.
    // Keep only mappings explicitly saved through the setup workflow/manual editing.
    // Auto-seeded rows (family_seed, dictionary_seed, legacy, legacy_form_fields, etc.)
    // should appear only as discovered metrics on the right, not as preselected setup fields.
    $allFields = get_project_mapping_rows($conn, $projectId);
    $fields = array_values(array_filter($allFields, static function ($row) {
        $origin = trim((string) ($row['source_origin'] ?? ''));
        return in_array($origin, ['', 'workflow', 'manual'], true);
    }));
    $discoveries = discover_legacy_project_parameters($conn, $projectId);
    $discoveryScope = 'project';
    if (!$discoveries) {
        $discoveries = discover_uploaded_library_parameters($conn);
        $discoveryScope = 'library';
    }
    $buckets = ['demographics' => [], 'testing' => []];
    foreach ($fields as $field) {
        if ((int) ($field['field_category'] ?? 1) === 0) {
            $buckets['demographics'][] = $field;
        } else {
            $buckets['testing'][] = $field;
        }
    }

    $status = (string) ($project['coordination_status'] ?? 'Draft');
    $canManage = project_user_can_manage_mapping($conn, $projectId, $userId, $status);
    $canApprove = rbac_has_centre_head_dashboard() || rbac_session_has_it_console_access();
    echo json_encode([
        'ok' => true,
        'project' => $project,
        'fields' => $fields,
        'buckets' => $buckets,
        'discoveries' => $discoveries,
        'discovery_scope' => $discoveryScope,
        'permissions' => [
            'can_manage' => $canManage,
            'can_edit_live' => false,
            'is_lead' => rbac_is_project_lead($conn, $projectId, $userId),
            'is_hod' => rbac_is_assigned_project_hod($conn, $projectId, $userId),
            'can_approve' => $canApprove,
        ],
    ]);
    exit;
};


$actionHandlers['get_project_library_detail'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid project required']);
        exit;
    }

    $userId = (int) ($_SESSION['user_id'] ?? 0);

    $stmt = $conn->prepare("
        SELECT p.ProjectID, p.ProjectName, COALESCE(p.Category, 'General') AS Category,
               COALESCE(p.coordination_status, 'Draft') AS coordination_status,
               COALESCE(p.status, 'Draft') AS status, COALESCE(p.slug, '') AS slug,
               p.assigned_hod_id, COALESCE(u_hod.username, 'Unassigned') AS hod_name,
               pm_lead.UserID AS lead_id, COALESCE(u_lead.username, 'Unassigned') AS lead_name,
               COALESCE(u_creator.role, '') AS creator_role,
               CASE WHEN LOWER(COALESCE(u_creator.role, '')) LIKE '%centre head%' THEN 1 ELSE 0 END AS is_centre_head_created
        FROM Projects p
        LEFT JOIN users u_hod ON u_hod.id = p.assigned_hod_id
        LEFT JOIN project_members pm_lead ON pm_lead.ProjectID = p.ProjectID AND pm_lead.is_lead = 1
        LEFT JOIN users u_lead ON u_lead.id = pm_lead.UserID
        LEFT JOIN users u_creator ON u_creator.id = p.created_by
        WHERE p.ProjectID = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $projectId);
    $stmt->execute();
    $project = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$project) {
        echo json_encode(['ok' => false, 'message' => 'Project not found.']);
        exit;
    }

    $projectFamilyIds = get_project_family_ids($conn, $projectId);
    if (!$projectFamilyIds) {
        $projectFamilyIds = [$projectId];
    }
    $placeholders = implode(',', array_fill(0, count($projectFamilyIds), '?'));
    $types = str_repeat('i', count($projectFamilyIds));

    $files = [];
    $fstmt = $conn->prepare("
        SELECT FileID, FileName, UploadedAt, COALESCE(Category, 'General') AS Category
        FROM Project_Files
        WHERE ProjectID IN ($placeholders)
        ORDER BY UploadedAt DESC, FileID DESC
    ");
    $fstmt->bind_param($types, ...$projectFamilyIds);
    $fstmt->execute();
    $fres = $fstmt->get_result();
    while ($row = $fres->fetch_assoc()) {
        $files[] = $row;
    }
    $fstmt->close();

    $rows = [];
    $rstmt = $conn->prepare("
        SELECT ResultID, Metrics, DateRecorded, COALESCE(system_athlete_ref, '') AS system_athlete_ref
        FROM Test_Results
        WHERE ProjectID IN ($placeholders)
        ORDER BY DateRecorded DESC, ResultID DESC
        LIMIT 20
    ");
    $rstmt->bind_param($types, ...$projectFamilyIds);
    $rstmt->execute();
    $rres = $rstmt->get_result();
    while ($row = $rres->fetch_assoc()) {
        $decoded = json_decode((string) ($row['Metrics'] ?? '{}'), true);
        $row['Metrics'] = is_array($decoded) ? $decoded : [];
        $rows[] = $row;
    }
    $rstmt->close();

    $countStmt = $conn->prepare("SELECT COUNT(*) AS total_rows FROM Test_Results WHERE ProjectID IN ($placeholders)");
    $countStmt->bind_param($types, ...$projectFamilyIds);
    $countStmt->execute();
    $countRow = $countStmt->get_result()->fetch_assoc();
    $countStmt->close();
    $totalRows = (int) ($countRow['total_rows'] ?? 0);

    $fields = seed_project_mapping_from_legacy($conn, $projectId, $userId);
    $discoveries = discover_legacy_project_parameters($conn, $projectId);

    echo json_encode([
        'ok' => true,
        'project' => $project,
        'files' => $files,
        'rows' => $rows,
        'fields' => $fields,
        'discoveries' => $discoveries,
        'summary' => [
            'file_count' => count($files),
            'legacy_result_count' => $totalRows,
            'mapped_field_count' => count($fields),
            'discovery_count' => count($discoveries),
        ],
    ]);
    exit;
};


$actionHandlers['get_project_library_registry'] = function() use ($conn, $action) {
    $rows = [];
    $sql = "
        SELECT p.ProjectID, p.ProjectName, COALESCE(p.Category, 'General') AS Category,
               COALESCE(p.coordination_status, 'Draft') AS coordination_status,
               COALESCE(p.status, 'Draft') AS status,
               (SELECT COUNT(*) FROM Project_Files pf WHERE pf.ProjectID = p.ProjectID) AS file_count,
               (SELECT COUNT(*) FROM Test_Results tr WHERE tr.ProjectID = p.ProjectID) AS data_row_count,
               (SELECT COUNT(DISTINCT ppm.mapping_id) FROM Project_Parameters_Mapping ppm WHERE ppm.ProjectID = p.ProjectID) AS mapped_field_count
        FROM Projects p
        WHERE EXISTS (SELECT 1 FROM Project_Files pf WHERE pf.ProjectID = p.ProjectID)
           OR EXISTS (SELECT 1 FROM Test_Results tr WHERE tr.ProjectID = p.ProjectID)
        ORDER BY p.ProjectID DESC
    ";
    $res = $conn->query($sql);
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    echo json_encode(['ok' => true, 'projects' => $rows]);
    exit;
};


$actionHandlers['upsert_project_mapping_field'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $mappingId = (int) ($_POST['mappingId'] ?? 0);
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project']);
        exit;
    }
    $pstmt = $conn->prepare("SELECT COALESCE(coordination_status, 'Draft') AS coordination_status FROM Projects WHERE ProjectID = ? LIMIT 1");
    $pstmt->bind_param("i", $projectId);
    $pstmt->execute();
    $project = $pstmt->get_result()->fetch_assoc();
    $pstmt->close();
    $status = (string) ($project['coordination_status'] ?? 'Draft');
    if (!project_user_can_manage_mapping($conn, $projectId, $userId, $status)) {
        echo json_encode(['ok' => false, 'message' => 'You cannot edit this project schema right now.']);
        exit;
    }

    $fieldLabel = trim((string) ($_POST['field_label'] ?? ''));
    if ($fieldLabel === '') {
        echo json_encode(['ok' => false, 'message' => 'Field label is required.']);
        exit;
    }
    $fieldType = normalize_project_field_type($_POST['field_type'] ?? 'text');
    $isMandatory = !empty($_POST['is_mandatory']) ? 1 : 0;
    $fieldCategory = (int) ($_POST['field_category'] ?? 1);
    $sortOrder = (int) ($_POST['sort_order'] ?? 0);
    $sourceKey = trim((string) ($_POST['source_key'] ?? $fieldLabel));
    $sourceOrigin = trim((string) ($_POST['source_origin'] ?? 'manual'));
    $parameterId = (int) ($_POST['parameter_id'] ?? $_POST['ParameterID'] ?? 0);

    $conn->begin_transaction();
    try {
        if ($mappingId > 0) {
            $stmt = $conn->prepare("
                UPDATE Project_Parameters_Mapping
                SET ParameterID = ?, field_label = ?, field_type = ?, is_mandatory = ?, field_category = ?,
                    sort_order = ?, source_key = ?, source_origin = ?, updated_by = ?
                WHERE mapping_id = ? AND ProjectID = ?
            ");
            $stmt->bind_param("issiiissiii", $parameterId, $fieldLabel, $fieldType, $isMandatory, $fieldCategory, $sortOrder, $sourceKey, $sourceOrigin, $userId, $mappingId, $projectId);
            $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $conn->prepare("
                INSERT INTO Project_Parameters_Mapping
                (ProjectID, ParameterID, field_label, field_type, is_mandatory, field_category, sort_order, source_key, source_origin, created_by, updated_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("iissiiissii", $projectId, $parameterId, $fieldLabel, $fieldType, $isMandatory, $fieldCategory, $sortOrder, $sourceKey, $sourceOrigin, $userId, $userId);
            $stmt->execute();
            $mappingId = (int) $conn->insert_id;
            $stmt->close();
        }
        sync_project_compatibility_tables($conn, $projectId);
        $conn->commit();
        echo json_encode(['ok' => true, 'message' => 'Project parameter updated.', 'mappingId' => $mappingId]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'message' => 'Update failed: ' . $e->getMessage()]);
    }
    exit;
};


$actionHandlers['delete_project_mapping_field'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $mappingId = (int) ($_POST['mappingId'] ?? 0);
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($projectId <= 0 || $mappingId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid request']);
        exit;
    }
    $pstmt = $conn->prepare("SELECT COALESCE(coordination_status, 'Draft') AS coordination_status FROM Projects WHERE ProjectID = ? LIMIT 1");
    $pstmt->bind_param("i", $projectId);
    $pstmt->execute();
    $project = $pstmt->get_result()->fetch_assoc();
    $pstmt->close();
    if (!project_user_can_manage_mapping($conn, $projectId, $userId, (string) ($project['coordination_status'] ?? 'Draft'))) {
        echo json_encode(['ok' => false, 'message' => 'You cannot remove fields from this project right now.']);
        exit;
    }
    $stmt = $conn->prepare("DELETE FROM Project_Parameters_Mapping WHERE mapping_id = ? AND ProjectID = ?");
    $stmt->bind_param("ii", $mappingId, $projectId);
    $stmt->execute();
    $stmt->close();
    sync_project_compatibility_tables($conn, $projectId);
    echo json_encode(['ok' => true, 'message' => 'Field removed.']);
    exit;
};


$actionHandlers['publish_project_form'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid project required']);
        exit;
    }
    $stmt = $conn->prepare("SELECT ProjectName, COALESCE(slug, '') AS slug FROM Projects WHERE ProjectID = ? LIMIT 1");
    $stmt->bind_param("i", $projectId);
    $stmt->execute();
    $p = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$p) {
        echo json_encode(['ok' => false, 'message' => 'Project not found']);
        exit;
    }
    $slug = trim((string) $p['slug']);
    if ($slug === '') {
        $base = slugify_project_name((string) $p['ProjectName']);
        $slug = $base;
        $n = 2;
        while (true) {
            $c = $conn->prepare("SELECT ProjectID FROM Projects WHERE slug = ? AND ProjectID != ? LIMIT 1");
            $c->bind_param("si", $slug, $projectId);
            $c->execute();
            $exists = $c->get_result()->fetch_assoc();
            $c->close();
            if (!$exists)
                break;
            $slug = $base . '-' . $n;
            $n++;
        }
    }
    $status = 'Published';
    $up = $conn->prepare("UPDATE Projects SET slug = ?, status = ? WHERE ProjectID = ?");
    $up->bind_param("ssi", $slug, $status, $projectId);
    $up->execute();
    $up->close();
    $link = 'https://ilitmysport.com/register.php?project=' . rawurlencode($slug);
    echo json_encode(['ok' => true, 'message' => 'Project published.', 'slug' => $slug, 'link' => $link]);
    exit;
};

$actionHandlers['get_manage_projects_registry'] = function() use ($conn, $action) {
    $categoryFilter = trim($_GET['category'] ?? '');
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    $rows = [];
    $sql = "
        SELECT p.ProjectID, p.ProjectName, COALESCE(p.slug, '') AS slug, COALESCE(p.status, 'Draft') AS status,
               COALESCE(p.Category, 'General') AS Category,
               COALESCE(p.coordination_status, 'Draft') AS coordination_status,
               p.assigned_hod_id,
               COALESCE(u_hod.username, 'N/A') AS hod_name,
               pm_lead.UserID as lead_id,
               COALESCE(u_lead.username, 'Unassigned') as lead_name,
               p.created_by,
               COALESCE(u_creator.username, 'Admin') as creator_name,
               COALESCE(u_creator.role, '') as creator_role,
               CASE WHEN LOWER(COALESCE(u_creator.role, '')) LIKE '%centre head%' THEN 1 ELSE 0 END AS is_centre_head_created,
               p.created_at,
               (SELECT COUNT(*) FROM registrations r WHERE r.project_id = p.ProjectID) AS testee_count,
               (SELECT COUNT(*) FROM Project_Files pf INNER JOIN Projects p2 ON p2.ProjectID = pf.ProjectID WHERE p2.ProjectName = p.ProjectName) AS file_count,
               (SELECT COUNT(*) FROM Test_Results tr INNER JOIN Projects p3 ON p3.ProjectID = tr.ProjectID WHERE p3.ProjectName = p.ProjectName) AS legacy_result_count,
               (SELECT COUNT(DISTINCT ppm.mapping_id) FROM Project_Parameters_Mapping ppm WHERE ppm.ProjectID = p.ProjectID) AS mapped_field_count
        FROM Projects p
        LEFT JOIN users u_hod ON u_hod.id = p.assigned_hod_id
        LEFT JOIN project_members pm_lead ON pm_lead.ProjectID = p.ProjectID AND pm_lead.is_lead = 1
        LEFT JOIN users u_lead ON u_lead.id = pm_lead.UserID
        LEFT JOIN users u_creator ON u_creator.id = p.created_by
    ";

    $where = [];
    $params = [];
    $types = "";

    if ($categoryFilter !== '') {
        $where[] = "p.Category = ?";
        $params[] = $categoryFilter;
        $types .= "s";
    }

    try {
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }

        $sql .= " ORDER BY p.ProjectID DESC ";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }

        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        if (!$res) {
            throw new Exception("Get result failed: " . $stmt->error);
        }

        while ($r = $res->fetch_assoc())
            $rows[] = $r;

        echo json_encode(['ok' => true, 'projects' => $rows, 'uid' => $userId]);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'message' => 'Registry error: ' . $e->getMessage()]);
    }
    exit;
};


$actionHandlers['get_project_registrations'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid project required']);
        exit;
    }
    $rows = [];
    $stmt = $conn->prepare("
        SELECT r.id, r.unique_testee_id, r.full_name, r.phone, r.email, r.reg_date, r.project_demographics_json
        FROM registrations r
        WHERE r.project_id = ?
        ORDER BY r.reg_date DESC, r.id DESC
        LIMIT 2000
    ");
    $stmt->bind_param("i", $projectId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $json = $r['project_demographics_json'] ?? null;
        $r['project_demographics'] = null;
        $demographicBag = [];
        if (is_string($json) && trim($json) !== '') {
            $dec = json_decode($json, true);
            if (is_array($dec)) {
                $r['project_demographics'] = $dec;
                $demographicBag = $dec;
            }
        }

        $lookupFromDemographics = function (array $bag, array $keys): string {
            foreach ($keys as $k) {
                foreach ($bag as $bk => $bv) {
                    if (strtolower(trim((string) $bk)) === strtolower(trim((string) $k))) {
                        return trim((string) $bv);
                    }
                }
            }
            return '';
        };
        if (trim((string) ($r['full_name'] ?? '')) === '') {
            $nameFallback = $lookupFromDemographics($demographicBag, ['Full Name', 'Name', 'Athlete Name', 'Athletename']);
            if ($nameFallback !== '') {
                $r['full_name'] = $nameFallback;
            }
        }
        if (trim((string) ($r['phone'] ?? '')) === '') {
            $phoneFallback = $lookupFromDemographics($demographicBag, ['Phone', 'Phone Number', 'Mobile', 'Contact']);
            if ($phoneFallback !== '') {
                $r['phone'] = $phoneFallback;
            }
        }
        if (trim((string) ($r['email'] ?? '')) === '') {
            $emailFallback = $lookupFromDemographics($demographicBag, ['Email', 'E-mail', 'Athlete Email', 'Mail']);
            if ($emailFallback !== '') {
                $r['email'] = $emailFallback;
            }
        }
        unset($r['project_demographics_json']);
        $rows[] = $r;
    }
    $stmt->close();
    echo json_encode(['ok' => true, 'rows' => $rows, 'registrations' => $rows]);
    exit;
};


$actionHandlers['get_project_testees'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid project required']);
        exit;
    }
    $demographicFields = [];
    $mapped = seed_project_mapping_from_legacy($conn, $projectId, (int) ($_SESSION['user_id'] ?? 0));
    foreach ($mapped as $field) {
        if ((int) ($field['field_category'] ?? 1) !== 0) {
            continue;
        }
        $label = trim((string) ($field['field_label'] ?? ''));
        if ($label !== '') {
            $demographicFields[] = $label;
        }
    }
    $demographicFields = array_values(array_unique($demographicFields));
    $rows = [];
    $stmt = $conn->prepare("
        SELECT id, unique_testee_id, full_name, phone, email, reg_date, project_demographics_json
        FROM registrations
        WHERE project_id = ?
        ORDER BY reg_date DESC, id DESC
    ");
    $stmt->bind_param("i", $projectId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $r['project_demographics'] = null;
        $demographicBag = [];
        $json = $r['project_demographics_json'] ?? null;
        if (is_string($json) && trim($json) !== '') {
            $dec = json_decode($json, true);
            if (is_array($dec)) {
                $r['project_demographics'] = $dec;
                $demographicBag = $dec;
            }
        }

        $lookupFromDemographics = function (array $bag, array $keys): string {
            foreach ($keys as $k) {
                foreach ($bag as $bk => $bv) {
                    if (strtolower(trim((string) $bk)) === strtolower(trim((string) $k))) {
                        return trim((string) $bv);
                    }
                }
            }
            return '';
        };
        if (trim((string) ($r['full_name'] ?? '')) === '') {
            $nameFallback = $lookupFromDemographics($demographicBag, ['Full Name', 'Name', 'Athlete Name', 'Athletename']);
            if ($nameFallback !== '') {
                $r['full_name'] = $nameFallback;
            }
        }
        if (trim((string) ($r['phone'] ?? '')) === '') {
            $phoneFallback = $lookupFromDemographics($demographicBag, ['Phone', 'Phone Number', 'Mobile', 'Contact']);
            if ($phoneFallback !== '') {
                $r['phone'] = $phoneFallback;
            }
        }
        if (trim((string) ($r['email'] ?? '')) === '') {
            $emailFallback = $lookupFromDemographics($demographicBag, ['Email', 'E-mail', 'Athlete Email', 'Mail']);
            if ($emailFallback !== '') {
                $r['email'] = $emailFallback;
            }
        }
        unset($r['project_demographics_json']);
        $rows[] = $r;
    }
    $stmt->close();
    echo json_encode(['ok' => true, 'rows' => $rows, 'demographic_fields' => $demographicFields]);
    exit;
};


$actionHandlers['get_project_testing_fields'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid project required']);
        exit;
    }
    $rows = [];
    $mapped = seed_project_mapping_from_legacy($conn, $projectId, (int) ($_SESSION['user_id'] ?? 0));
    foreach ($mapped as $r) {
        if ((int) ($r['field_category'] ?? 1) !== 1) {
            continue;
        }
        $rows[] = [
            'id' => (int) ($r['mapping_id'] ?? 0),
            'field_label' => (string) ($r['field_label'] ?? ''),
            'field_type' => (string) ($r['field_type'] ?? 'text'),
            'is_mandatory' => (int) ($r['is_mandatory'] ?? 0),
        ];
    }
    echo json_encode(['ok' => true, 'fields' => $rows]);
    exit;
};


$actionHandlers['update_project_testee_demographics'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $registrationId = (int) ($_POST['registrationId'] ?? 0);
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $demographicsJson = (string) ($_POST['demographics_json'] ?? '{}');
    $demographics = json_decode($demographicsJson, true);
    if ($projectId <= 0 || $registrationId <= 0 || !is_array($demographics)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid demographics payload.']);
        exit;
    }

    $chk = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND project_id = ? LIMIT 1");
    $chk->bind_param("ii", $registrationId, $projectId);
    $chk->execute();
    $row = $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$row) {
        echo json_encode(['ok' => false, 'message' => 'Testee not found for this project.']);
        exit;
    }

    $normJson = json_encode($demographics, JSON_UNESCAPED_UNICODE);
    $up = $conn->prepare("UPDATE registrations SET full_name = ?, phone = ?, email = ?, project_demographics_json = ? WHERE id = ? AND project_id = ?");
    $up->bind_param("ssssii", $fullName, $phone, $email, $normJson, $registrationId, $projectId);
    if ($up->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Demographics updated.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to update demographics.']);
    }
    $up->close();
    exit;
};


$actionHandlers['save_project_testee_result'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $registrationId = (int) ($_POST['registrationId'] ?? 0);
    $metricsJson = (string) ($_POST['metrics_json'] ?? '{}');
    $enteredBy = (int) ($_SESSION['user_id'] ?? 0);
    $metrics = json_decode($metricsJson, true);
    if ($projectId <= 0 || $registrationId <= 0 || !is_array($metrics)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid payload']);
        exit;
    }
    $chk = $conn->prepare("SELECT unique_testee_id, COALESCE(full_name, '') AS full_name, COALESCE(email, '') AS email, COALESCE(project_demographics_json, '{}') AS project_demographics_json FROM registrations WHERE id = ? AND project_id = ? LIMIT 1");
    $chk->bind_param("ii", $registrationId, $projectId);
    $chk->execute();
    $reg = $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$reg) {
        echo json_encode(['ok' => false, 'message' => 'Testee not found for this project.']);
        exit;
    }
    $uid = (string) ($reg['unique_testee_id'] ?? '');
    $athleteName = trim((string) ($reg['full_name'] ?? ''));
    if ($athleteName === '') {
        $athleteName = $uid !== '' ? $uid : ('Project Testee ' . $registrationId);
    }
    $athleteEmail = trim((string) ($reg['email'] ?? ''));
    if ($athleteEmail === '') {
        $athleteEmail = null;
    }
    $demographics = json_decode((string) ($reg['project_demographics_json'] ?? '{}'), true);
    if (!is_array($demographics)) {
        $demographics = [];
    }
    $finalMetrics = array_merge($demographics, $metrics);
    $metricsJsonNorm = json_encode($metrics, JSON_UNESCAPED_UNICODE);
    $finalMetricsJson = json_encode($finalMetrics, JSON_UNESCAPED_UNICODE);

    $conn->begin_transaction();
    try {
        $sysAthleteUID = null;
        if ($athleteEmail !== null) {
            $athleteStmt = $conn->prepare("SELECT AthleteID FROM Athletes WHERE AthleteName = ? AND (AthleteEmail = ? OR AthleteEmail IS NULL) LIMIT 1");
            $athleteStmt->bind_param("ss", $athleteName, $athleteEmail);
        } else {
            $athleteStmt = $conn->prepare("SELECT AthleteID FROM Athletes WHERE AthleteName = ? LIMIT 1");
            $athleteStmt->bind_param("s", $athleteName);
        }
        $athleteStmt->execute();
        $athleteRow = $athleteStmt->get_result()->fetch_assoc();
        if ($athleteRow) {
            $sysAthleteUID = (int) ($athleteRow['AthleteID'] ?? 0);
        } else {
            $insertAthlete = $conn->prepare("INSERT INTO Athletes (AthleteName, AthleteEmail) VALUES (?, ?)");
            $insertAthlete->bind_param("ss", $athleteName, $athleteEmail);
            $insertAthlete->execute();
            $sysAthleteUID = (int) $conn->insert_id;
            $insertAthlete->close();
        }
        $athleteStmt->close();
        if ($sysAthleteUID <= 0) {
            throw new Exception('Could not resolve athlete profile for this testee.');
        }

        $ins = $conn->prepare("INSERT INTO project_testee_results (project_id, registration_id, testee_unique_id, metrics_json, entered_by) VALUES (?, ?, ?, ?, ?)");
        $ins->bind_param("iissi", $projectId, $registrationId, $uid, $metricsJsonNorm, $enteredBy);
        $ins->execute();
        $ins->close();

        $existing = $conn->prepare("SELECT ResultID FROM Test_Results WHERE ProjectID = ? AND session_id = ? ORDER BY ResultID DESC LIMIT 1");
        $existing->bind_param("is", $projectId, $uid);
        $existing->execute();
        $row = $existing->get_result()->fetch_assoc();
        $existing->close();

        if ($row) {
            $upd = $conn->prepare("UPDATE Test_Results SET AthleteID = ?, SysAthleteUID = ?, Metrics = ?, system_athlete_ref = ?, session_id = ? WHERE ResultID = ?");
            $resultId = (int) $row['ResultID'];
            $upd->bind_param("iisssi", $sysAthleteUID, $sysAthleteUID, $finalMetricsJson, $uid, $uid, $resultId);
            $upd->execute();
            $upd->close();
        } else {
            $insResult = $conn->prepare("INSERT INTO Test_Results (ProjectID, AthleteID, Metrics, SysAthleteUID, system_athlete_ref, session_id) VALUES (?, ?, ?, ?, ?, ?)");
            $insResult->bind_param("iisiss", $projectId, $sysAthleteUID, $finalMetricsJson, $sysAthleteUID, $uid, $uid);
            $insResult->execute();
            $insResult->close();
        }

        $up = $conn->prepare("UPDATE registrations SET is_completed_test = 1 WHERE id = ? AND project_id = ?");
        $up->bind_param("ii", $registrationId, $projectId);
        $up->execute();
        $up->close();

        $conn->commit();
        echo json_encode(['ok' => true, 'message' => 'Tester data saved.']);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'message' => 'Save failed: ' . $e->getMessage()]);
    }
    exit;
};


$actionHandlers['get_project_testee_results'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Valid project required']);
        exit;
    }
    $demographicFields = [];
    $mapped = seed_project_mapping_from_legacy($conn, $projectId, (int) ($_SESSION['user_id'] ?? 0));
    foreach ($mapped as $field) {
        if ((int) ($field['field_category'] ?? 1) !== 0) {
            continue;
        }
        $label = trim((string) ($field['field_label'] ?? ''));
        if ($label !== '') {
            $demographicFields[] = $label;
        }
    }
    $demographicFields = array_values(array_unique($demographicFields));
    $rows = [];
    $stmt = $conn->prepare("
        SELECT r.id, r.project_id, r.registration_id, r.testee_unique_id, r.metrics_json, r.created_at,
               reg.full_name, reg.phone, reg.email, COALESCE(reg.project_demographics_json, '{}') AS project_demographics_json
        FROM project_testee_results r
        INNER JOIN registrations reg ON reg.id = r.registration_id
        WHERE r.project_id = ?
        ORDER BY r.created_at DESC, r.id DESC
    ");
    $stmt->bind_param("i", $projectId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($rr = $res->fetch_assoc()) {
        $rr['metrics'] = [];
        if (!empty($rr['metrics_json'])) {
            $dec = json_decode((string) $rr['metrics_json'], true);
            if (is_array($dec))
                $rr['metrics'] = $dec;
        }
        $rr['project_demographics'] = [];
        $demoDec = json_decode((string) ($rr['project_demographics_json'] ?? '{}'), true);
        if (is_array($demoDec)) {
            $rr['project_demographics'] = $demoDec;
        }
        unset($rr['metrics_json']);
        unset($rr['project_demographics_json']);
        $rows[] = $rr;
    }
    $stmt->close();
    echo json_encode(['ok' => true, 'rows' => $rows, 'demographic_fields' => $demographicFields]);
    exit;
};


$actionHandlers['get_assignable_stakeholders'] = function() use ($conn, $action) {
    try {
        // Return all HODs and Specialists for assignment
        $hods = [];
        // More permissive HOD matching, fallback to username if name is missing
        $res = $conn->query("SELECT u.id, u.username, u.role, d.name as dept_name FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.is_hod = 1 OR u.role LIKE '%HOD%' OR u.role LIKE '%Head%' ORDER BY u.username");
        while ($r = $res->fetch_assoc()) {
            $r['display_name'] = $r['username'] . ($r['dept_name'] ? " - " . $r['dept_name'] : "");
            $hods[] = $r;
        }

        $leads = [];
        // Leads can be Specialists, CH, OR HODs
        $res = $conn->query("SELECT u.id, u.username, u.role, d.name as dept_name FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.role IN ('Specialist', 'Centre Head', 'Specialists') OR u.is_hod = 1 OR u.role LIKE '%HOD%' OR u.role LIKE '%Head%' ORDER BY u.username");
        while ($r = $res->fetch_assoc()) {
            $r['display_name'] = $r['username'] . ($r['dept_name'] ? " - " . $r['dept_name'] : "");
            $leads[] = $r;
        }

        echo json_encode(['ok' => true, 'hods' => $hods, 'leads' => $leads]);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'message' => 'Stakeholder fetch error: ' . $e->getMessage()]);
    }
    exit;
};


$actionHandlers['create_new_project'] = function() use ($conn, $action) {
    if (!rbac_has_centre_head_dashboard() && !rbac_session_has_it_console_access() && !rbac_user_is_specialist_equivalent()) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
        exit;
    }
    $name = trim((string) ($_POST['name'] ?? ''));
    $desc = trim((string) ($_POST['description'] ?? ''));
    $cat = trim((string) ($_POST['category'] ?? 'General'));
    $hodId = (int) ($_POST['hodId'] ?? 0);
    $leadId = (int) ($_POST['leadId'] ?? 0);

    if (empty($name)) {
        echo json_encode(['ok' => false, 'message' => 'Project Name required']);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO Projects (ProjectName, Description, Category, assigned_hod_id, coordination_status, created_by) VALUES (?, ?, ?, ?, 'Draft', ?)");
    $createdBy = (int) ($_SESSION['user_id'] ?? 0);
    $stmt->bind_param("ssiii", $name, $desc, $cat, $hodId, $createdBy);

    if ($stmt->execute()) {
        $projectId = $stmt->insert_id;
        // Assign Lead in project_members
        if ($leadId > 0) {
            $ins = $conn->prepare("INSERT INTO project_members (ProjectID, UserID, is_lead) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE is_lead = 1");
            $ins->bind_param("ii", $projectId, $leadId);
            $ins->execute();
            $ins->close();
        }
        echo json_encode(['ok' => true, 'message' => 'Project created successfully', 'projectId' => $projectId]);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Database error: ' . $stmt->error]);
    }
    $stmt->close();
    exit;
};


$actionHandlers['assign_project_lead'] = function() use ($conn, $action) {
    if (!rbac_has_centre_head_dashboard()) {
        echo json_encode(['ok' => false, 'message' => 'Only Centre Head can assign leads.']);
        exit;
    }
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $userId = (int) ($_POST['userId'] ?? 0);
    $isLead = !empty($_POST['isLead']) ? 1 : 0;

    if ($projectId <= 0 || $userId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project or user']);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO project_members (ProjectID, UserID, is_lead) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE is_lead = VALUES(is_lead)");
    $stmt->bind_param("iii", $projectId, $userId, $isLead);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Project lead status updated.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to update lead status.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['initiate_hod_review'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $hodId = (int) ($_POST['hodId'] ?? 0);
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    if ($projectId <= 0 || $hodId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project or HOD selection']);
        exit;
    }

    if (!rbac_has_centre_head_dashboard() && !rbac_session_has_it_console_access() && !rbac_user_is_specialist_equivalent()) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
        exit;
    }

    $stmt = $conn->prepare("UPDATE Projects SET coordination_status = 'Pending HOD', assigned_hod_id = ? WHERE ProjectID = ?");
    $stmt->bind_param("ii", $hodId, $projectId);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'HOD review initiated. Status updated.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to initiate review.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['submit_hod_params'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project']);
        exit;
    }

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if (!rbac_is_assigned_project_hod($conn, $projectId, $userId) && !rbac_has_centre_head_dashboard() && !rbac_session_has_it_console_access()) {
        echo json_encode(['ok' => false, 'message' => 'Only the assigned HOD can submit parameter setup.']);
        exit;
    }

    sync_project_compatibility_tables($conn, $projectId);
    $stmt = $conn->prepare("UPDATE Projects SET coordination_status = 'Awaiting Lead Refinement' WHERE ProjectID = ?");
    $stmt->bind_param("i", $projectId);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'HOD segregation submitted.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to update status.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['submit_lead_refinement'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project']);
        exit;
    }
    if (!rbac_is_project_lead($conn, $projectId, $userId) && !rbac_has_centre_head_dashboard() && !rbac_session_has_it_console_access()) {
        echo json_encode(['ok' => false, 'message' => 'Only the assigned Project Lead can submit refinement.']);
        exit;
    }
    sync_project_compatibility_tables($conn, $projectId);
    $stmt = $conn->prepare("UPDATE Projects SET coordination_status = 'Awaiting Centre Head Approval' WHERE ProjectID = ?");
    $stmt->bind_param("i", $projectId);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Lead refinement submitted for Centre Head approval.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to update status.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['centre_head_approve_parameters'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    if (!rbac_has_centre_head_dashboard() && !rbac_session_has_it_console_access()) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized: Only Centre Head or IT can approve this project.']);
        exit;
    }
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project']);
        exit;
    }

    $stmt = $conn->prepare("UPDATE Projects SET coordination_status = 'Verified' WHERE ProjectID = ?");
    $stmt->bind_param("i", $projectId);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Project verified. Centre Head can now send Go-Live to the Lead.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to update verification status.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['centre_head_go_live_without_publish'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    if (!rbac_has_centre_head_dashboard() && !rbac_session_has_it_console_access()) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized: Only Centre Head or IT can set LIVE.']);
        exit;
    }
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project']);
        exit;
    }

    // Mark project as LIVE in workflow, but do NOT publish the public registration link yet.
    // register.php requires Projects.status === 'Published'.
    $sync = true;
    sync_project_compatibility_tables($conn, $projectId);
    $stmt = $conn->prepare("UPDATE Projects SET coordination_status = 'Live', status = 'Draft', slug = NULL WHERE ProjectID = ?");
    $stmt->bind_param("i", $projectId);
    if ($stmt->execute()) {
        // Notify project lead(s) to create & publish the registration link.
        $leadsStmt = $conn->prepare("SELECT UserID FROM project_members WHERE ProjectID = ? AND is_lead = 1");
        $leadsStmt->bind_param("i", $projectId);
        $leadsStmt->execute();
        $leadsRes = $leadsStmt->get_result();

        $slugStmt = $conn->prepare("SELECT ProjectName FROM Projects WHERE ProjectID = ? LIMIT 1");
        $slugStmt->bind_param("i", $projectId);
        $slugStmt->execute();
        $proj = $slugStmt->get_result()->fetch_assoc();
        $slugStmt->close();

        $projectName = (string) ($proj['ProjectName'] ?? '');
        $subject = "Project LIVE: " . ($projectName !== '' ? $projectName : $projectId);
        $body = "Centre Head has set this project to LIVE. Please open your Live Registry, create and publish the demographics registration link, then share it with athletes.";

        $conn->query("CREATE TABLE IF NOT EXISTS system_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sender_user_id INT NOT NULL,
            recipient_type ENUM('all', 'role', 'department', 'user') NOT NULL,
            recipient_id VARCHAR(80) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_recipient (recipient_type, recipient_id),
            KEY idx_created (created_at)
        )");

        $senderUserId = (int) ($_SESSION['user_id'] ?? 0);
        $msgIns = $conn->prepare("INSERT INTO system_messages (sender_user_id, recipient_type, recipient_id, subject, body) VALUES (?, 'user', ?, ?, ?)");
        while ($leadRow = $leadsRes->fetch_assoc()) {
            $leadUserId = (int) ($leadRow['UserID'] ?? 0);
            if ($leadUserId <= 0) continue;
            $recipientId = (string) $leadUserId;
            $msgIns->bind_param("isss", $senderUserId, $recipientId, $subject, $body);
            $msgIns->execute();
        }
        if (isset($msgIns)) $msgIns->close();
        $leadsStmt->close();

        echo json_encode(['ok' => true, 'message' => 'Project marked LIVE (registration link not published yet).']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to set LIVE without publish.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['lead_publish_registration_link'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project']);
        exit;
    }
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid user']);
        exit;
    }
    if (!rbac_is_project_lead($conn, $projectId, $userId)) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized: Only the project lead can publish the registration link.']);
        exit;
    }

    $stmt = $conn->prepare("SELECT ProjectName, COALESCE(slug, '') AS slug FROM Projects WHERE ProjectID = ? LIMIT 1");
    $stmt->bind_param("i", $projectId);
    $stmt->execute();
    $proj = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$proj) {
        echo json_encode(['ok' => false, 'message' => 'Project not found.']);
        exit;
    }

    $slug = trim((string) ($proj['slug'] ?? ''));
    if ($slug === '') {
        $base = slugify_project_name((string) ($proj['ProjectName'] ?? ('project-' . $projectId)));
        $slug = $base;
        $n = 2;
        while (true) {
            $chk = $conn->prepare("SELECT ProjectID FROM Projects WHERE slug = ? AND ProjectID <> ? LIMIT 1");
            $chk->bind_param("si", $slug, $projectId);
            $chk->execute();
            $exists = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$exists) break;
            $slug = $base . '-' . $n;
            $n++;
        }
    }

    sync_project_compatibility_tables($conn, $projectId);
    $up = $conn->prepare("UPDATE Projects SET slug = ?, status = 'Published', coordination_status = 'Live' WHERE ProjectID = ?");
    $up->bind_param("si", $slug, $projectId);
    if ($up->execute()) {
        $up->close();
        $link = 'https://ilitmysport.com/register.php?project=' . rawurlencode($slug);
        echo json_encode(['ok' => true, 'message' => 'Registration link created and published.', 'slug' => $slug, 'link' => $link]);
        exit;
    }
    $up->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to publish registration link.']);
    exit;
};


$actionHandlers['approve_project_workflow'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    if (!rbac_has_centre_head_dashboard() && !rbac_session_has_it_console_access()) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized: Only Centre Head or IT can approve this project.']);
        exit;
    }
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project']);
        exit;
    }

    $slugStmt = $conn->prepare("SELECT ProjectName, COALESCE(slug, '') AS slug FROM Projects WHERE ProjectID = ? LIMIT 1");
    $slugStmt->bind_param("i", $projectId);
    $slugStmt->execute();
    $project = $slugStmt->get_result()->fetch_assoc();
    $slugStmt->close();
    $slug = trim((string) ($project['slug'] ?? ''));
    if ($slug === '') {
        $base = slugify_project_name((string) ($project['ProjectName'] ?? ('project-' . $projectId)));
        $slug = $base;
        $n = 2;
        while (true) {
            $chk = $conn->prepare("SELECT ProjectID FROM Projects WHERE slug = ? AND ProjectID <> ? LIMIT 1");
            $chk->bind_param("si", $slug, $projectId);
            $chk->execute();
            $exists = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$exists) {
                break;
            }
            $slug = $base . '-' . $n;
            $n++;
        }
    }

    sync_project_compatibility_tables($conn, $projectId);
    $stmt = $conn->prepare("UPDATE Projects SET coordination_status = 'Live', status = 'Published', slug = ? WHERE ProjectID = ?");
    $stmt->bind_param("si", $slug, $projectId);
    if ($stmt->execute()) {
        // Notify project lead(s) so they know to create/distribute the registration link.
        $leadsStmt = $conn->prepare("SELECT UserID FROM project_members WHERE ProjectID = ? AND is_lead = 1");
        $leadsStmt->bind_param("i", $projectId);
        $leadsStmt->execute();
        $leadsRes = $leadsStmt->get_result();

        $projectName = (string) ($project['ProjectName'] ?? '');
        $subject = "Project is LIVE: " . ($projectName !== '' ? $projectName : $projectId);
        $body = "Your project has been set to LIVE by Centre Head. Please open Live Registry in your dashboard, copy the registration link and share it with athletes.";

        $conn->query("CREATE TABLE IF NOT EXISTS system_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sender_user_id INT NOT NULL,
            recipient_type ENUM('all', 'role', 'department', 'user') NOT NULL,
            recipient_id VARCHAR(80) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_recipient (recipient_type, recipient_id),
            KEY idx_created (created_at)
        )");

        $senderUserId = (int) ($_SESSION['user_id'] ?? 0);
        $msgIns = $conn->prepare("INSERT INTO system_messages (sender_user_id, recipient_type, recipient_id, subject, body) VALUES (?, 'user', ?, ?, ?)");

        while ($leadRow = $leadsRes->fetch_assoc()) {
            $leadUserId = (int) ($leadRow['UserID'] ?? 0);
            if ($leadUserId <= 0) continue;
            $recipientId = (string) $leadUserId;
            $msgIns->bind_param("isss", $senderUserId, $recipientId, $subject, $body);
            $msgIns->execute();
        }

        if (isset($msgIns)) $msgIns->close();
        $leadsStmt->close();

        echo json_encode(['ok' => true, 'message' => 'Project is now LIVE. Lead has been notified.', 'slug' => $slug]);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Failed to update status.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['update_param_visibility'] = function() use ($conn, $action) {
    if (!rbac_has_centre_head_dashboard()) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
        exit;
    }
    $paramId = (int) ($_POST['paramId'] ?? 0);
    $level = $_POST['visibility_level'] ?? 'Specialist';
    if (!in_array($level, ['Public', 'Specialist', 'Restricted']))
        $level = 'Specialist';

    $stmt = $conn->prepare("UPDATE Parameters_Dictionary SET visibility_level = ? WHERE ParameterID = ?");
    $stmt->bind_param("si", $level, $paramId);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Visibility updated.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Update failed.']);
    }
    $stmt->close();
    exit;
};


$actionHandlers['get_assignable_specialists'] = function() use ($conn, $action) {
    $res = $conn->query("
        SELECT u.id, u.username AS name, d.name AS dept_name, u.is_hod
        FROM users u
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE u.role IN ('Specialist', 'Counsellor', 'Centre Head', 'IT Support', 'Super Admin') OR u.is_hod = 1
        ORDER BY d.name ASC, u.username ASC
    ");
    if (!$res) {
        echo json_encode(['ok' => false, 'message' => 'Failed to load specialists.']);
        exit;
    }
    $list = [];
    while ($r = $res->fetch_assoc()) {
        $r['display_name'] = $r['name'] . ($r['dept_name'] ? " - " . $r['dept_name'] : "");
        $list[] = $r;
    }
    echo json_encode(['ok' => true, 'users' => $list]);
    exit;
};


$actionHandlers['get_hod_for_department'] = function() use ($conn, $action) {
    $deptId = (int) ($_GET['deptId'] ?? 0);
    if ($deptId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid department']);
        exit;
    }
    $stmt = $conn->prepare("SELECT id, name FROM users WHERE department_id = ? AND is_hod = 1 LIMIT 1");
    $stmt->bind_param("i", $deptId);
    $stmt->execute();
    $hod = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$hod) {
        echo json_encode(['ok' => false, 'message' => 'No HOD currently assigned to this department.']);
    } else {
        echo json_encode(['ok' => true, 'hod' => $hod]);
    }
    exit;
};


$actionHandlers['search_parameters_dict'] = function() use ($conn, $action) {
    $q = trim($_GET['q'] ?? '');
    if (strlen($q) < 2) {
        echo json_encode(['ok' => true, 'results' => []]);
        exit;
    }
    $query = "SELECT ParameterID AS id, ParameterName AS name, Category FROM Parameters_Dictionary WHERE ParameterName LIKE ? LIMIT 20";
    $stmt = $conn->prepare($query);
    $search = "%$q%";
    $stmt->bind_param("s", $search);
    $stmt->execute();
    $res = $stmt->get_result();
    $data = [];
    while ($r = $res->fetch_assoc())
        $data[] = $r;
    echo json_encode(['ok' => true, 'results' => $data]);
    exit;
};


$actionHandlers['save_project_form_fields_bulk'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $fields = json_decode($_POST['fields_json'] ?? '[]', true);

    if ($projectId <= 0 || !is_array($fields)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid setup payload']);
        exit;
    }

    $conn->begin_transaction();
    try {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $pstmt = $conn->prepare("SELECT COALESCE(coordination_status, 'Draft') AS coordination_status FROM Projects WHERE ProjectID = ? LIMIT 1");
        $pstmt->bind_param("i", $projectId);
        $pstmt->execute();
        $project = $pstmt->get_result()->fetch_assoc();
        $pstmt->close();
        if (!project_user_can_manage_mapping($conn, $projectId, $userId, (string) ($project['coordination_status'] ?? 'Draft'))) {
            throw new Exception('You cannot update this project schema at the current workflow stage.');
        }
        $conn->query("DELETE FROM Project_Parameters_Mapping WHERE ProjectID = $projectId");
        $stmt = $conn->prepare("INSERT INTO Project_Parameters_Mapping (ProjectID, ParameterID, field_label, field_type, is_mandatory, field_category, sort_order, source_key, source_origin, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'workflow', ?, ?)");

        foreach ($fields as $idx => $f) {
            $label = (string) ($f['field_label'] ?? $f['label'] ?? '');
            if (empty($label) || $label === 'undefined') continue; 
            $type = normalize_project_field_type($f['field_type'] ?? ($f['type'] ?? 'text'));
            $mand = !empty($f['is_mandatory']) ? 1 : 0;
            $fieldCategory = array_key_exists('field_category', $f)
                ? (int) $f['field_category']
                : (!empty($f['is_demographic']) ? 0 : 1);
            $parameterId = (int) ($f['ParameterID'] ?? $f['parameter_id'] ?? 0);
            if ($parameterId <= 0) {
                $parameterId = null;
            }
            $sourceKey = (string) ($f['source_key'] ?? $label);
            $stmt->bind_param("iissiiisii", $projectId, $parameterId, $label, $type, $mand, $fieldCategory, $idx, $sourceKey, $userId, $userId);
            $stmt->execute();
        }
        $stmt->close();
        sync_project_compatibility_tables($conn, $projectId);
        $conn->commit();
        echo json_encode(['ok' => true, 'message' => 'Project parameters mapped successfully.']);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'message' => 'Save failed: ' . $e->getMessage()]);
    }
    exit;
};


$actionHandlers['get_project_form_fields'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project ID']);
        exit;
    }
    $stmt = $conn->prepare("SELECT field_label, field_label as label, field_type as type, is_mandatory, is_demographic FROM project_form_fields WHERE project_id = ? ORDER BY sort_order ASC");
    $stmt->bind_param("i", $projectId);
    $stmt->execute();
    $res = $stmt->get_result();
    $fields = [];
    while ($f = $res->fetch_assoc()) {
        $f['is_mandatory'] = (int) $f['is_mandatory'];
        $f['is_demographic'] = (int) $f['is_demographic'];
        $fields[] = $f;
    }
    $stmt->close();
    echo json_encode(['ok' => true, 'fields' => $fields]);
    exit;
};


$actionHandlers['force_live_project'] = function() use ($conn, $action) {
    if (!rbac_session_has_it_console_access()) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
        exit;
    }
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $slugStmt = $conn->prepare("SELECT ProjectName, COALESCE(slug, '') AS slug FROM Projects WHERE ProjectID = ? LIMIT 1");
    $slugStmt->bind_param("i", $projectId);
    $slugStmt->execute();
    $project = $slugStmt->get_result()->fetch_assoc();
    $slugStmt->close();
    $slug = trim((string) ($project['slug'] ?? ''));
    if ($slug === '') {
        $slug = slugify_project_name((string) ($project['ProjectName'] ?? ('project-' . $projectId)));
    }
    $stmt = $conn->prepare("UPDATE Projects SET coordination_status = 'Live', status = 'Published', slug = ? WHERE ProjectID = ?");
    $stmt->bind_param("si", $slug, $projectId);
    $stmt->execute();
    echo json_encode(['ok' => true, 'message' => 'Project status FORCED to LIVE.', 'slug' => $slug]);
    exit;
};


$actionHandlers['get_master_it_dataset'] = function() use ($conn, $action) {
    if (!rbac_session_has_it_console_access() && !rbac_has_centre_head_dashboard()) {
        echo json_encode(['ok' => false, 'message' => 'Access Denied']);
        exit;
    }

    $res = $conn->query("
        SELECT r.ResultID, p.ProjectID, p.ProjectName, tr.unique_testee_id, tr.full_name, r.Metrics, r.DateRecorded
        FROM test_results r
        JOIN Projects p ON p.ProjectID = r.ProjectID
        LEFT JOIN registrations tr ON tr.unique_testee_id = r.system_athlete_ref
        ORDER BY r.DateRecorded DESC LIMIT 500
    ");
    if (!$res) {
        $res = $conn->query("
            SELECT r.ResultID, p.ProjectID, p.ProjectName, tr.unique_testee_id, tr.full_name, r.Metrics, r.DateRecorded
            FROM Test_Results r
            JOIN Projects p ON p.ProjectID = r.ProjectID
            LEFT JOIN registrations tr ON tr.unique_testee_id = r.system_athlete_ref
            ORDER BY r.DateRecorded DESC LIMIT 500
        ");
    }
    if (!$res) {
        echo json_encode(['ok' => false, 'message' => 'Failed to load IT dataset.']);
        exit;
    }
    $data = [];
    while ($r = $res->fetch_assoc())
        $data[] = $r;
    echo json_encode(['ok' => true, 'dataset' => $data]);
    exit;
};


$actionHandlers['get_project_leads'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $res = $conn->query("SELECT UserID FROM project_members WHERE ProjectID = $projectId AND is_lead = 1");
    $list = [];
    while ($r = $res->fetch_assoc())
        $list[] = (int) $r['UserID'];
    echo json_encode(['ok' => true, 'leads' => $list]);
    exit;
};


$actionHandlers['get_project_registrations'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    if ($projectId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project ID']);
        exit;
    }

    // Fetch registrations for this project, ordered by newest first
    $stmt = $conn->prepare("SELECT id, unique_testee_id, full_name, is_completed_test FROM registrations WHERE project_id = ? ORDER BY id DESC LIMIT 50");
    $stmt->bind_param("i", $projectId);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($r = $res->fetch_assoc())
        $list[] = $r;
    $stmt->close();

    echo json_encode(['ok' => true, 'registrations' => $list]);
    exit;
};


$actionHandlers['get_testee_bridge_data'] = function() use ($conn, $action) {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $testeeId = trim($_GET['testeeId'] ?? ''); // This is unique_testee_id

    if ($projectId <= 0 || $testeeId === '') {
        echo json_encode(['ok' => false, 'message' => 'Missing project or testee ID']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, full_name, project_demographics_json FROM registrations WHERE unique_testee_id = ? AND project_id = ? LIMIT 1");
    $stmt->bind_param("si", $testeeId, $projectId);
    $stmt->execute();
    $reg = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$reg) {
        echo json_encode(['ok' => false, 'message' => 'Testee not found in this project.']);
        exit;
    }

    $demographics = json_decode($reg['project_demographics_json'] ?? '{}', true);
    if (!is_array($demographics)) {
        $demographics = [];
    }

    $fields = [];
    $mapped = seed_project_mapping_from_legacy($conn, $projectId, (int) ($_SESSION['user_id'] ?? 0));
    foreach ($mapped as $f) {
        if ((int) ($f['field_category'] ?? 1) !== 1) {
            continue;
        }
        $fields[] = [
            'id' => (int) ($f['mapping_id'] ?? 0),
            'field_label' => (string) ($f['field_label'] ?? ''),
            'field_type' => (string) ($f['field_type'] ?? 'text'),
            'is_mandatory' => (int) ($f['is_mandatory'] ?? 0),
        ];
    }

    echo json_encode([
        'ok' => true,
        'registrationId' => $reg['id'],
        'demographics' => $demographics,
        'testingFields' => $fields
    ]);
    exit;
};


$actionHandlers['submit_bridge_test'] = function() use ($conn, $action) {
    $projectId = (int) ($_POST['projectId'] ?? 0);
    $registrationId = (int) ($_POST['registrationId'] ?? 0);
    $demographicsJson = $_POST['demographics_json'] ?? '{}';
    $testingJson = $_POST['testing_json'] ?? '{}';
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    if ($projectId <= 0 || $registrationId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid project or registration']);
        exit;
    }

    $demo = json_decode($demographicsJson, true);
    $testing = json_decode($testingJson, true);
    if (!is_array($demo) || !is_array($testing)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid data format']);
        exit;
    }

    $finalMetrics = array_merge($demo, $testing);
    $metricsJsonStr = json_encode($finalMetrics, JSON_UNESCAPED_UNICODE);

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT unique_testee_id FROM registrations WHERE id = ?");
        $stmt->bind_param("i", $registrationId);
        $stmt->execute();
        $regRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $testeeUid = $regRow['unique_testee_id'] ?? '';

        $existing = $conn->prepare("SELECT ResultID FROM test_results WHERE ProjectID = ? AND session_id = ? ORDER BY ResultID DESC LIMIT 1");
        $existing->bind_param("is", $projectId, $testeeUid);
        $existing->execute();
        $existingRow = $existing->get_result()->fetch_assoc();
        $existing->close();
        if ($existingRow) {
            $updResult = $conn->prepare("UPDATE test_results SET Metrics = ?, system_athlete_ref = ?, session_id = ? WHERE ResultID = ?");
            $resultId = (int) $existingRow['ResultID'];
            $updResult->bind_param("sssi", $metricsJsonStr, $testeeUid, $testeeUid, $resultId);
            $updResult->execute();
            $updResult->close();
        } else {
            $ins = $conn->prepare("INSERT INTO test_results (ProjectID, AthleteID, SysAthleteUID, Metrics, system_athlete_ref, session_id) VALUES (?, 0, 0, ?, ?, ?)");
            $ins->bind_param("isss", $projectId, $metricsJsonStr, $testeeUid, $testeeUid);
            $ins->execute();
            $ins->close();
        }

        $testingJsonStr = json_encode($testing, JSON_UNESCAPED_UNICODE);
        $ptr = $conn->prepare("INSERT INTO project_testee_results (project_id, registration_id, testee_unique_id, metrics_json, entered_by) VALUES (?, ?, ?, ?, ?)");
        $ptr->bind_param("iissi", $projectId, $registrationId, $testeeUid, $testingJsonStr, $userId);
        $ptr->execute();
        $ptr->close();

        $up = $conn->prepare("UPDATE registrations SET is_public_registration = 0, is_completed_test = 1, project_demographics_json = ? WHERE id = ?");
        $newDemoJson = json_encode($demo, JSON_UNESCAPED_UNICODE);
        $up->bind_param("si", $newDemoJson, $registrationId);
        $up->execute();
        $up->close();

        $conn->commit();
        echo json_encode(['ok' => true, 'message' => 'Test results submitted and bridged successfully.']);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'message' => 'Bridge submission failed: ' . $e->getMessage()]);
    }
    exit;
};


$actionHandlers['get_departments'] = function() use ($conn, $action) {
    $res = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
    $list = [];
    while ($r = $res->fetch_assoc())
        $list[] = $r;
    echo json_encode(['ok' => true, 'departments' => $list]);
    exit;
};



if (isset($actionHandlers[$action])) {
    $actionHandlers[$action]();
} else {
    // Default error
    echo json_encode(['ok' => false, 'message' => 'Unknown action']);
}


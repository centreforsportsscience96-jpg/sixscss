<?php
require_once __DIR__ . '/includes/session_init.php';

// Security Check
$allowed_role = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed_role) {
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

    $tablesToUpdate = [
        'Test_Results' => [
            'DateRecorded' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
            'FileID' => 'INT NULL',
            'SysAthleteUID' => 'INT NULL',
            'system_athlete_ref' => 'VARCHAR(36) NULL'
        ],
        'Parameters_Dictionary' => [
            'Category' => "VARCHAR(50) DEFAULT 'Physical'"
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
} catch (Exception $e) {
    // If migration fails, we'll log it but try to proceed as the columns might already exist
}

// UUID Helper
if (!function_exists('generate_uuid_v4')) {
    function generate_uuid_v4() {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }
}

if (!function_exists('clean_csv_header')) {
    function clean_csv_header($value) {
        $value = is_string($value) ? $value : '';
        // Strip UTF-8 BOM when present on first header cell.
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value);
        return trim($value);
    }
}

if (!function_exists('normalize_header_key')) {
    function normalize_header_key($value) {
        $value = strtolower(clean_csv_header($value));
        // Loose key: case-insensitive and separator-insensitive.
        return preg_replace('/[^a-z0-9]+/', '', $value);
    }
}

if (!function_exists('normalize_category_name')) {
    function normalize_category_name($value) {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/\s+/', ' ', $value);
        return ucwords(strtolower($value));
    }
}

/**
 * Preserve CSV values in a stable form: whole numbers as int (no 1.0 in JSON),
 * non-whole numerics as float rounded slightly to reduce binary float noise.
 */
if (!function_exists('normalize_csv_cell_value')) {
    function normalize_csv_cell_value($val) {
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
// -----------------------------------------------------------------
// -----------------------------------------------------------------

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// API Route extension for Global Parameter Search
if ($_SERVER['REQUEST_METHOD'] === 'GET' && strpos($_SERVER['REQUEST_URI'], '/parameters') !== false && !isset($_GET['action'])) {
    $action = 'search_global_parameters';
}

if ($action === 'upload_csv') {
    $projectId = $_POST['project_id'] ?? '';
    $projectName = trim($_POST['project_name'] ?? '');

    if (!isset($_FILES['csv_file']) || (empty($projectId) && empty($projectName))) {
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
                $istmt = $conn->prepare("INSERT INTO Projects (ProjectName) VALUES (?)");
                $istmt->bind_param("s", $projectName);
                $istmt->execute();
                $projectId = $conn->insert_id;
                $istmt->close();
            }
            $stmt->close();
        } else {
            $projectId = (int)$projectId;
        }

        // 1.5 Create File Record
        $pstmt = $conn->prepare("INSERT INTO Project_Files (ProjectID, FileName) VALUES (?, ?)");
        $pstmt->bind_param("is", $projectId, $fileNameOriginal);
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
                        $paramId = (int)$frow['ParameterID'];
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
            if (empty(array_filter($data, function($val) { return trim($val) !== ''; }))) {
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
            $foundHeadersLog = implode(', ', array_filter($rawHeadersFound, function($h) { return $h !== ''; }));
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
}

if ($action === 'get_all_parameters') {
    $cat = $_GET['category'] ?? '';
    if (!empty($cat)) {
        $stmt = $conn->prepare("SELECT * FROM Parameters_Dictionary WHERE LOWER(IFNULL(Category, 'physical')) = LOWER(?) ORDER BY ParameterName");
        $stmt->bind_param("s", $cat);
        $stmt->execute();
        $res = $stmt->get_result();
        $list = [];
        while ($row = $res->fetch_assoc()) $list[] = $row;
        $stmt->close();
    } else {
        $res = $conn->query("SELECT * FROM Parameters_Dictionary ORDER BY ParameterName");
        $list = [];
        while ($row = $res->fetch_assoc()) $list[] = $row;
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
}

if ($action === 'get_categories') {
    $res = $conn->query("
        SELECT DISTINCT TRIM(Category) AS Category
        FROM Parameters_Dictionary
        WHERE Category IS NOT NULL AND TRIM(Category) <> ''
        ORDER BY Category ASC
    ");
    $categories = [];
    while ($row = $res->fetch_assoc()) {
        $cat = normalize_category_name($row['Category'] ?? '');
        if ($cat !== '' && !in_array($cat, $categories, true)) {
            $categories[] = $cat;
        }
    }
    if (empty($categories)) {
        $categories = ['Physical', 'Cognitive', 'Nutritional'];
    }
    echo json_encode(['ok' => true, 'categories' => $categories]);
    exit;
}

if ($action === 'create_manual_project') {
    $name = trim($_POST['project_name'] ?? '');
    $params = $_POST['params'] ?? []; // Array of parameter IDs

    if (empty($name) || empty($params)) {
        echo json_encode(['ok' => false, 'message' => 'Project name and parameters required']);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO Projects (ProjectName) VALUES (?)");
    $stmt->bind_param("s", $name);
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

    echo json_encode(['ok' => true, 'message' => 'Project created', 'projectId' => $projectId]);
    exit;
}

if ($action === 'update_manual_project') {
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
}

if ($action === 'delete_parameters') {
    $params = $_POST['params'] ?? [];
    if (empty($params)) {
        echo json_encode(['ok' => false, 'message' => 'No parameters provided']);
        exit;
    }

    $stmt1 = $conn->prepare("DELETE FROM Project_Parameters WHERE ParameterID = ?");
    $stmt2 = $conn->prepare("DELETE FROM Parameters_Dictionary WHERE ParameterID = ?");
    
    foreach ($params as $pid) {
        $pid = (int)$pid;
        $stmt1->bind_param("i", $pid);
        $stmt1->execute();
        
        $stmt2->bind_param("i", $pid);
        $stmt2->execute();
    }
    
    $stmt1->close();
    $stmt2->close();
    
    echo json_encode(['ok' => true, 'message' => 'Parameters deleted successfully.']);
    exit;
}

if ($action === 'get_projects') {
    $res = $conn->query("SELECT MIN(ProjectID) as ProjectID, ProjectName FROM Projects GROUP BY ProjectName ORDER BY MAX(DateCreated) DESC");
    $list = [];
    while ($row = $res->fetch_assoc())
        $list[] = $row;
    echo json_encode(['ok' => true, 'projects' => $list]);
    exit;
}

if ($action === 'get_project_params') {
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
}

if ($action === 'get_athletes') {
    $res = $conn->query("SELECT * FROM Athletes ORDER BY AthleteName");
    $list = [];
    while ($row = $res->fetch_assoc())
        $list[] = $row;
    echo json_encode(['ok' => true, 'athletes' => $list]);
    exit;
}

if ($action === 'save_manual_result') {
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
        $fileId = (int)$fileId;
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
}

if ($action === 'get_project_results') {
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
}

if ($action === 'get_explorer_kpis') {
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
    if (!empty($params)) $astmt->bind_param($types, ...$params);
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
    if (!empty($params)) $fstmt->bind_param($types, ...$params);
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
    if (!empty($params)) $rstmt->bind_param($types, ...$params);
    $rstmt->execute();
    $rows = $rstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
    $rstmt->close();

    echo json_encode(['ok' => true, 'athletes' => $athletes, 'files' => $files, 'rows' => $rows]);
    exit;
}

if ($action === 'get_project_files') {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $stmt = $conn->prepare("
        SELECT pf.FileID, pf.FileName, pf.UploadedAt 
        FROM Project_Files pf
        JOIN Projects p ON pf.ProjectID = p.ProjectID
        WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)
        ORDER BY pf.UploadedAt DESC
    ");
    $stmt->bind_param("i", $projectId);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) {
        $list[] = $row;
    }
    $stmt->close();
    echo json_encode(['ok' => true, 'files' => $list]);
    exit;
}

if ($action === 'delete_project_file') {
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
}

if ($action === 'delete_project_data') {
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
}

if ($action === 'delete_project') {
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
}

// Default error
echo json_encode(['ok' => false, 'message' => 'Unknown action']);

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

// --- SELF-MIGRATION: Ensure DateRecorded exists in Test_Results ---
$checkColumn = $conn->query("SHOW COLUMNS FROM Test_Results LIKE 'DateRecorded'");
if ($checkColumn && $checkColumn->num_rows == 0) {
    $conn->query("ALTER TABLE Test_Results ADD COLUMN DateRecorded TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
}

// Ensure Project_Files exists
$conn->query("CREATE TABLE IF NOT EXISTS Project_Files (
    FileID INT AUTO_INCREMENT PRIMARY KEY,
    ProjectID INT NOT NULL,
    FileName VARCHAR(255) NOT NULL,
    UploadedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ProjectID) REFERENCES Projects(ProjectID) ON DELETE CASCADE
)");

$checkFileColumn = $conn->query("SHOW COLUMNS FROM Test_Results LIKE 'FileID'");
if ($checkFileColumn && $checkFileColumn->num_rows == 0) {
    $conn->query("ALTER TABLE Test_Results ADD COLUMN FileID INT NULL");
    $conn->query("ALTER TABLE Test_Results ADD CONSTRAINT fk_file FOREIGN KEY (FileID) REFERENCES Project_Files(FileID) ON DELETE CASCADE");
}

// --- SELF-MIGRATION: Ensure Category exists in Parameters_Dictionary ---
$checkCatColumn = $conn->query("SHOW COLUMNS FROM Parameters_Dictionary LIKE 'Category'");
if ($checkCatColumn && $checkCatColumn->num_rows == 0) {
    $conn->query("ALTER TABLE Parameters_Dictionary ADD COLUMN Category VARCHAR(50) DEFAULT 'Physical'");
}
// Ensure existing NULL values are categorized properly
$conn->query("UPDATE Parameters_Dictionary SET Category = 'Physical' WHERE Category IS NULL");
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
    $categoryUpload = $_POST['parameter_category'] ?? 'Physical';
    $file = $_FILES['csv_file']['tmp_name'];
    $fileNameOriginal = !empty($fileCustomName) ? $fileCustomName : $_FILES['csv_file']['name'];

    if (($handle = fopen($file, "r")) !== FALSE) {
        $headers = fgetcsv($handle, 1000, ",");
        if (!$headers) {
            echo json_encode(['ok' => false, 'message' => 'Empty CSV']);
            exit;
        }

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
        $headerIndices = [];

        // 2. Parse Headers & Learn Parameters
        foreach ($headers as $index => $header) {
            $header = trim($header);
            $normalizedHeader = strtolower($header);

            if ($normalizedHeader === 'athlete name' || $normalizedHeader === 'athlete email') {
                $headerIndices[$normalizedHeader] = $index;
                continue;
            }

            // Check if parameter exists (Case-Insensitive Matching)
            $stmt = $conn->prepare("SELECT ParameterID, Category, ParameterName FROM Parameters_Dictionary WHERE LOWER(ParameterName) = ?");
            $stmt->bind_param("s", $normalizedHeader);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $paramId = $row['ParameterID'];
                // Override Logic: Update the existing parameter's name to the normalized one, and update category
                if ($row['ParameterName'] !== $normalizedHeader || $row['Category'] !== $categoryUpload) {
                    $ustmt = $conn->prepare("UPDATE Parameters_Dictionary SET ParameterName = ?, Category = ? WHERE ParameterID = ?");
                    $ustmt->bind_param("ssi", $normalizedHeader, $categoryUpload, $paramId);
                    $ustmt->execute();
                    $ustmt->close();
                }
            } else {
                // Learn new parameter
                $istmt = $conn->prepare("INSERT INTO Parameters_Dictionary (ParameterName, Category) VALUES (?, ?)");
                $istmt->bind_param("ss", $normalizedHeader, $categoryUpload);
                $istmt->execute();
                $paramId = $conn->insert_id;
                $istmt->close();
            }
            $stmt->close();

            $parameterMap[$normalizedHeader] = $paramId;
            $headerIndices[$normalizedHeader] = $index;

            // Link to Project
            $pstmt = $conn->prepare("INSERT IGNORE INTO Project_Parameters (ProjectID, ParameterID) VALUES (?, ?)");
            $pstmt->bind_param("ii", $projectId, $paramId);
            $pstmt->execute();
            $pstmt->close();
        }

        // 3. Process Rows
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $athleteName = isset($headerIndices['athlete name']) ? trim($data[$headerIndices['athlete name']]) : 'Unknown';
            $athleteEmail = isset($headerIndices['athlete email']) ? trim($data[$headerIndices['athlete email']]) : null;

            if (empty($athleteName))
                continue;

            // Get or Create Athlete
            $stmt = $conn->prepare("SELECT AthleteID FROM Athletes WHERE AthleteName = ? AND (AthleteEmail = ? OR AthleteEmail IS NULL)");
            $stmt->bind_param("ss", $athleteName, $athleteEmail);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $athleteId = $row['AthleteID'];
            } else {
                $istmt = $conn->prepare("INSERT INTO Athletes (AthleteName, AthleteEmail) VALUES (?, ?)");
                $istmt->bind_param("ss", $athleteName, $athleteEmail);
                $istmt->execute();
                $athleteId = $conn->insert_id;
                $istmt->close();
            }
            $stmt->close();

            // Build Metrics JSON
            $metrics = [];
            foreach ($parameterMap as $pName => $pId) {
                if (isset($headerIndices[$pName])) {
                    $val = trim($data[$headerIndices[$pName]]);
                    $metrics[$pName] = is_numeric($val) ? (float) $val : $val;
                }
            }

            $metricsJson = json_encode($metrics);
            $rstmt = $conn->prepare("INSERT INTO Test_Results (ProjectID, AthleteID, Metrics, FileID) VALUES (?, ?, ?, ?)");
            $rstmt->bind_param("iisi", $projectId, $athleteId, $metricsJson, $fileId);
            $rstmt->execute();
            $rstmt->close();
        }

        fclose($handle);
        echo json_encode(['ok' => true, 'message' => 'CSV imported and project created successfully', 'projectId' => $projectId]);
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
    $stmt = $conn->prepare("
        SELECT DISTINCT pd.ParameterName, pd.DataType, pd.ParameterID, pd.Category 
        FROM Project_Parameters pp
        JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID
        JOIN Projects p ON pp.ProjectID = p.ProjectID
        WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)
    ");
    $stmt->bind_param("i", $projectId);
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
    
    $metricsJson = json_encode($normalizedMetrics);
    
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

    $stmt = $conn->prepare("INSERT INTO Test_Results (ProjectID, AthleteID, Metrics, FileID) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("iisi", $projectId, $athleteId, $metricsJson, $fileId);

    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'message' => 'Result saved within ' . ($isNewSession ? 'new manual session' : 'selected session')]);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Save failed']);
    }
    $stmt->close();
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
            SELECT tr.ResultID, a.AthleteID, a.AthleteName, a.AthleteEmail, tr.Metrics, tr.DateRecorded, pf.FileName 
            FROM Test_Results tr
            JOIN Athletes a ON tr.AthleteID = a.AthleteID
            LEFT JOIN Project_Files pf ON tr.FileID = pf.FileID
            JOIN Projects p ON tr.ProjectID = p.ProjectID
            WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)
            ORDER BY tr.DateRecorded DESC
        ");
        $stmt->bind_param("i", $projectId);
    } else {
        $fileId = (int) $fileId;
        $stmt = $conn->prepare("
            SELECT tr.ResultID, a.AthleteID, a.AthleteName, a.AthleteEmail, tr.Metrics, tr.DateRecorded, pf.FileName 
            FROM Test_Results tr
            JOIN Athletes a ON tr.AthleteID = a.AthleteID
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

    if ($projectId > 0 && !empty($categoryId)) {
        // Both Project and Category
        $astmt = $conn->prepare("
            SELECT COUNT(DISTINCT tr.AthleteID) as cnt 
            FROM Test_Results tr 
            JOIN Project_Parameters pp ON tr.ProjectID = pp.ProjectID
            JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID
            JOIN Projects p ON tr.ProjectID = p.ProjectID 
            WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?) 
            AND pd.Category = ?
            AND tr.AthleteID IS NOT NULL AND tr.AthleteID != ''
        ");
        $astmt->bind_param("is", $projectId, $categoryId);
        $astmt->execute();
        $athletes = $astmt->get_result()->fetch_assoc()['cnt'] ?? 0;
        $astmt->close();

        $fstmt = $conn->prepare("
            SELECT COUNT(DISTINCT pf.FileID) as cnt 
            FROM Project_Files pf 
            JOIN Project_Parameters pp ON pf.ProjectID = pp.ProjectID
            JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID
            JOIN Projects p ON pf.ProjectID = p.ProjectID 
            WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?) 
            AND pd.Category = ?
        ");
        $fstmt->bind_param("is", $projectId, $categoryId);
        $fstmt->execute();
        $files = $fstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
        $fstmt->close();

        $rstmt = $conn->prepare("
            SELECT COUNT(*) as cnt 
            FROM Test_Results tr 
            JOIN Project_Parameters pp ON tr.ProjectID = pp.ProjectID
            JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID
            JOIN Projects p ON tr.ProjectID = p.ProjectID 
            WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?) 
            AND pd.Category = ?
            AND tr.AthleteID IS NOT NULL AND tr.AthleteID != ''
        ");
        $rstmt->bind_param("is", $projectId, $categoryId);
        $rstmt->execute();
        $rows = $rstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
        $rstmt->close();

    } elseif ($projectId > 0) {
        $astmt = $conn->prepare("SELECT COUNT(DISTINCT tr.AthleteID) as cnt FROM Test_Results tr JOIN Projects p ON tr.ProjectID = p.ProjectID WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?) AND tr.AthleteID IS NOT NULL AND tr.AthleteID != ''");
        $astmt->bind_param("i", $projectId);
        $astmt->execute();
        $athletes = $astmt->get_result()->fetch_assoc()['cnt'] ?? 0;
        $astmt->close();

        $fstmt = $conn->prepare("SELECT COUNT(DISTINCT pf.FileID) as cnt FROM Project_Files pf JOIN Projects p ON pf.ProjectID = p.ProjectID WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)");
        $fstmt->bind_param("i", $projectId);
        $fstmt->execute();
        $files = $fstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
        $fstmt->close();

        $rstmt = $conn->prepare("SELECT COUNT(*) as cnt FROM Test_Results tr JOIN Projects p ON tr.ProjectID = p.ProjectID WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)");
        $rstmt->bind_param("i", $projectId);
        $rstmt->execute();
        $rows = $rstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
        $rstmt->close();
    } elseif (!empty($categoryId)) {
        // Only Category Selected (Global Filter)
        $astmt = $conn->prepare("
            SELECT COUNT(DISTINCT tr.AthleteID) as cnt 
            FROM Test_Results tr 
            JOIN Project_Parameters pp ON tr.ProjectID = pp.ProjectID
            JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID
            WHERE pd.Category = ?
            AND tr.AthleteID IS NOT NULL AND tr.AthleteID != ''
        ");
        $astmt->bind_param("s", $categoryId);
        $astmt->execute();
        $athletes = $astmt->get_result()->fetch_assoc()['cnt'] ?? 0;
        $astmt->close();

        $fstmt = $conn->prepare("
            SELECT COUNT(DISTINCT pf.FileID) as cnt 
            FROM Project_Files pf 
            JOIN Project_Parameters pp ON pf.ProjectID = pp.ProjectID
            JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID
            WHERE pd.Category = ?
        ");
        $fstmt->bind_param("s", $categoryId);
        $fstmt->execute();
        $files = $fstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
        $fstmt->close();

        $rstmt = $conn->prepare("
            SELECT COUNT(*) as cnt 
            FROM Test_Results tr 
            JOIN Project_Parameters pp ON tr.ProjectID = pp.ProjectID
            JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID
            WHERE pd.Category = ?
            AND tr.AthleteID IS NOT NULL AND tr.AthleteID != ''
        ");
        $rstmt->bind_param("s", $categoryId);
        $rstmt->execute();
        $rows = $rstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
        $rstmt->close();
    } else {
        // Global count completely empty filters
        $resA = $conn->query("SELECT COUNT(DISTINCT AthleteID) as cnt FROM Test_Results WHERE AthleteID IS NOT NULL AND AthleteID != ''");
        $athletes = $resA->fetch_assoc()['cnt'] ?? 0;

        $resF = $conn->query("SELECT COUNT(*) as cnt FROM Project_Files");
        $files = $resF->fetch_assoc()['cnt'] ?? 0;

        $resR = $conn->query("SELECT COUNT(*) as cnt FROM Test_Results");
        $rows = $resR->fetch_assoc()['cnt'] ?? 0;
    }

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

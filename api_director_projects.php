<?php
/**
 * Read-only project APIs for Director. Keep SQL in sync with
 * get_manage_projects_registry, get_master_it_dataset, get_project_registrations
 * in includes/projects_api_core.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';

/**
 * Emit JSON safely. Invalid UTF-8 in Metrics / demographics can make json_encode()
 * return false and echo nothing — the browser then throws "Unexpected end of JSON input".
 */
function director_emit_json(array $payload): void
{
    $flags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $json = json_encode($payload, $flags);
    if ($json === false) {
        $err = json_last_error_msg();
        $fallback = ['ok' => false, 'message' => 'JSON encoding failed: ' . $err];
        $json = json_encode($fallback, $flags);
        if ($json === false) {
            header('Content-Type: text/plain; charset=utf-8', true, 500);
            echo '{"ok":false,"message":"JSON encoding failed"}';
            return;
        }
    }
    echo $json;
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || rbac_session_effective_role() !== 'Director') {
    director_emit_json(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$servername = 'localhost';
$username = 'ilitmysport_admin';
$password = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    director_emit_json(['ok' => false, 'message' => 'Database connection failed.']);
    exit;
}
$conn->set_charset('utf8mb4');

$action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? ''));

if ($action === 'get_manage_projects_registry') {
    $categoryFilter = trim($_GET['category'] ?? '');
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    $rows = [];
    // --- begin: mirror Centre Head registry (projects_api_core.php) ---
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
    $types = '';

    if ($categoryFilter !== '') {
        $where[] = 'p.Category = ?';
        $params[] = $categoryFilter;
        $types .= 's';
    }

    try {
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY p.ProjectID DESC ';

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('Prepare failed: ' . $conn->error);
        }

        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        if (!$res) {
            throw new Exception('Get result failed: ' . $stmt->error);
        }

        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $stmt->close();

        director_emit_json(['ok' => true, 'projects' => $rows, 'uid' => $userId]);
    } catch (Exception $e) {
        director_emit_json(['ok' => false, 'message' => 'Registry error: ' . $e->getMessage()]);
    }
    $conn->close();
    exit;
}

/**
 * Project Data Explorer (read-only) — same queries as api_dynamic_handler.php for IT/Centre Head.
 */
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
    $types = 'i';
    $bindParams = [$projectId];

    if ($category !== '') {
        $sql .= " AND LOWER(IFNULL(pd.Category, 'physical')) = LOWER(?)";
        $types .= 's';
        $bindParams[] = $category;
    }

    $sql .= ' ORDER BY pd.ParameterName ASC';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        director_emit_json(['ok' => false, 'message' => 'Prepare failed: ' . $conn->error]);
        $conn->close();
        exit;
    }
    $stmt->bind_param($types, ...$bindParams);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) {
        $list[] = $row;
    }
    $stmt->close();
    director_emit_json(['ok' => true, 'parameters' => $list]);
    $conn->close();
    exit;
}

if ($action === 'get_project_results') {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $fileId = $_GET['fileId'] ?? '';

    if ($projectId <= 0) {
        director_emit_json(['ok' => false, 'message' => 'Valid Project ID required']);
        $conn->close();
        exit;
    }

    if (empty($fileId) || $fileId === 'all') {
        $stmt = $conn->prepare("
            SELECT tr.ResultID, a.AthleteID, a.AthleteName, a.AthleteEmail, tr.Metrics, tr.DateRecorded, pf.FileName, tr.SysAthleteUID, tr.system_athlete_ref
            FROM Test_Results tr
            LEFT JOIN Athletes a ON tr.SysAthleteUID = a.AthleteID
            LEFT JOIN Project_Files pf ON tr.FileID = pf.FileID
            WHERE tr.ProjectID = ?
            ORDER BY tr.DateRecorded DESC
        ");
        $stmt->bind_param('i', $projectId);
    } else {
        $fileId = (int) $fileId;
        $stmt = $conn->prepare("
            SELECT tr.ResultID, a.AthleteID, a.AthleteName, a.AthleteEmail, tr.Metrics, tr.DateRecorded, pf.FileName, tr.SysAthleteUID, tr.system_athlete_ref
            FROM Test_Results tr
            LEFT JOIN Athletes a ON tr.SysAthleteUID = a.AthleteID
            LEFT JOIN Project_Files pf ON tr.FileID = pf.FileID
            WHERE tr.ProjectID = ? AND tr.FileID = ?
            ORDER BY tr.DateRecorded DESC
        ");
        $stmt->bind_param('ii', $projectId, $fileId);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) {
        $row['Metrics'] = json_decode((string) ($row['Metrics'] ?? ''), true);
        if (!is_array($row['Metrics'])) {
            $row['Metrics'] = [];
        }
        $list[] = $row;
    }
    $stmt->close();
    director_emit_json(['ok' => true, 'results' => $list]);
    $conn->close();
    exit;
}

if ($action === 'get_explorer_kpis') {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $categoryId = $_GET['categoryId'] ?? '';
    $fileId = (int) ($_GET['fileId'] ?? 0);

    $whereClauses = [];
    $params = [];
    $types = '';

    if ($projectId > 0) {
        $whereClauses[] = 'p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)';
        $params[] = $projectId;
        $types .= 'i';
    }
    if (!empty($categoryId)) {
        $whereClauses[] = 'pd.Category = ?';
        $params[] = $categoryId;
        $types .= 's';
    }
    if ($fileId > 0) {
        $whereClauses[] = 'pf.FileID = ?';
        $params[] = $fileId;
        $types .= 'i';
    }

    $whereSql = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

    $aSql = "
        SELECT COUNT(DISTINCT COALESCE(NULLIF(TRIM(tr.system_athlete_ref), ''), CONCAT('legacy_row_', tr.ResultID))) as cnt
        FROM Test_Results tr
        JOIN Projects p ON tr.ProjectID = p.ProjectID
        LEFT JOIN Project_Files pf ON tr.FileID = pf.FileID
    ";
    if (!empty($categoryId)) {
        $aSql .= ' JOIN Project_Parameters pp ON tr.ProjectID = pp.ProjectID JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID ';
    }
    $astmt = $conn->prepare("$aSql $whereSql");
    if (!empty($params)) {
        $astmt->bind_param($types, ...$params);
    }
    $astmt->execute();
    $athletes = $astmt->get_result()->fetch_assoc()['cnt'] ?? 0;
    $astmt->close();

    $fSql = "
        SELECT COUNT(DISTINCT pf.FileID) as cnt
        FROM Project_Files pf
        JOIN Projects p ON pf.ProjectID = p.ProjectID
    ";
    if (!empty($categoryId)) {
        $fSql .= ' JOIN Project_Parameters pp ON pf.ProjectID = pp.ProjectID JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID ';
    }
    $fstmt = $conn->prepare("$fSql $whereSql");
    if (!empty($params)) {
        $fstmt->bind_param($types, ...$params);
    }
    $fstmt->execute();
    $files = $fstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
    $fstmt->close();

    $rSql = "
        SELECT COUNT(DISTINCT tr.ResultID) as cnt
        FROM Test_Results tr
        JOIN Projects p ON tr.ProjectID = p.ProjectID
        LEFT JOIN Project_Files pf ON tr.FileID = pf.FileID
    ";
    if (!empty($categoryId)) {
        $rSql .= ' JOIN Project_Parameters pp ON tr.ProjectID = pp.ProjectID JOIN Parameters_Dictionary pd ON pp.ParameterID = pd.ParameterID ';
    }
    $rstmt = $conn->prepare("$rSql $whereSql");
    if (!empty($params)) {
        $rstmt->bind_param($types, ...$params);
    }
    $rstmt->execute();
    $rows = $rstmt->get_result()->fetch_assoc()['cnt'] ?? 0;
    $rstmt->close();

    director_emit_json(['ok' => true, 'athletes' => $athletes, 'files' => $files, 'rows' => $rows]);
    $conn->close();
    exit;
}

if ($action === 'get_project_files') {
    $projectId = (int) ($_GET['projectId'] ?? 0);
    $category = trim($_GET['category'] ?? '');

    $sql = "
        SELECT pf.FileID, pf.FileName, pf.UploadedAt, pf.Category
        FROM Project_Files pf
        JOIN Projects p ON pf.ProjectID = p.ProjectID
        WHERE p.ProjectName = (SELECT ProjectName FROM Projects WHERE ProjectID = ?)
    ";

    $params = [$projectId];
    $types = 'i';

    if ($category !== '') {
        $stems = [
            'nutritional' => ['nutri', 'nutrition', 'nutritional'],
            'physical' => ['phys', 'physical'],
            'cognitive' => ['cog', 'cognitive', 'cognition'],
        ];

        $lowCat = strtolower($category);
        $matchConditions = ['LOWER(pf.Category) = LOWER(?)'];
        $queryParams = [$category];
        $typesExtra = 's';

        if (isset($stems[$lowCat])) {
            foreach ($stems[$lowCat] as $stem) {
                $matchConditions[] = 'LOWER(pf.FileName) LIKE LOWER(?)';
                $queryParams[] = '%' . $stem . '%';
                $typesExtra .= 's';
            }
        } else {
            $matchConditions[] = 'LOWER(pf.FileName) LIKE LOWER(?)';
            $queryParams[] = '%' . $category . '%';
            $typesExtra .= 's';
        }

        $sql .= ' AND (' . implode(' OR ', $matchConditions) . ')';
        $params = array_merge([$projectId], $queryParams);
        $types = 'i' . $typesExtra;
    }

    $sql .= ' ORDER BY pf.UploadedAt DESC';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        director_emit_json(['ok' => false, 'message' => 'Prepare failed: ' . $conn->error]);
        $conn->close();
        exit;
    }
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) {
        $list[] = $row;
    }
    $stmt->close();
    director_emit_json(['ok' => true, 'files' => $list]);
    $conn->close();
    exit;
}

if ($action === 'get_master_it_dataset') {
    // Same data as projects_api_core get_master_it_dataset. Try Test_Results then test_results (MySQL table name casing).
    $sqlBody = "
        SELECT r.ResultID, p.ProjectName,
               COALESCE(NULLIF(TRIM(tr.unique_testee_id), ''), NULLIF(TRIM(r.system_athlete_ref), '')) AS unique_testee_id,
               tr.full_name,
               r.Metrics, r.DateRecorded
        FROM %s r
        INNER JOIN Projects p ON p.ProjectID = r.ProjectID
        LEFT JOIN registrations tr ON tr.unique_testee_id = r.system_athlete_ref
        ORDER BY r.DateRecorded DESC
        LIMIT 500
    ";
    $res = $conn->query(sprintf($sqlBody, 'Test_Results'));
    if (!$res) {
        $res = $conn->query(sprintf($sqlBody, 'test_results'));
    }
    if (!$res) {
        director_emit_json(['ok' => false, 'message' => 'Dataset query failed: ' . $conn->error]);
        $conn->close();
        exit;
    }
    $data = [];
    while ($r = $res->fetch_assoc()) {
        $data[] = $r;
    }
    director_emit_json(['ok' => true, 'dataset' => $data]);
    $conn->close();
    exit;
}

if ($action === 'get_project_registrations') {
    $projectId = (int) ($_GET['projectId'] ?? $_POST['projectId'] ?? 0);
    if ($projectId <= 0) {
        director_emit_json(['ok' => false, 'message' => 'Valid project required']);
        $conn->close();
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
    $stmt->bind_param('i', $projectId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $json = $r['project_demographics_json'] ?? null;
        $r['project_demographics'] = null;
        if (is_string($json) && trim($json) !== '') {
            $dec = json_decode($json, true);
            if (is_array($dec)) {
                $r['project_demographics'] = $dec;
            }
        }
        unset($r['project_demographics_json']);
        $rows[] = $r;
    }
    $stmt->close();
    director_emit_json(['ok' => true, 'rows' => $rows, 'registrations' => $rows]);
    $conn->close();
    exit;
}

director_emit_json(['ok' => false, 'message' => 'Invalid action']);
$conn->close();

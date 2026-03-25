<?php
require_once __DIR__ . '/includes/session_init.php';

// Security Check
$allowed_role = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed_role) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$category = $_GET['category'] ?? '';
$search = $_GET['search'] ?? '';
$searchLike = '%' . $search . '%';

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => "Connection failed: " . $conn->connect_error]);
    exit;
}

// Ensure Category exists (handled from api_dynamic_handler, but safe to assume it's created if they uploaded normally)

// 1. Fetch matching parameters
$stmtParams = $conn->prepare("SELECT ParameterID, ParameterName, Category FROM Parameters_Dictionary WHERE Category = ? AND ParameterName LIKE ? ORDER BY ParameterName");
$stmtParams->bind_param("ss", $category, $searchLike);
$stmtParams->execute();
$resParams = $stmtParams->get_result();
$parameters = [];
$paramNameList = [];
while ($row = $resParams->fetch_assoc()) {
    $parameters[] = $row;
    $paramNameList[] = $row['ParameterName']; // Track valid valid param names
}
$stmtParams->close();

// 2. Fetch associated test results (Global) where Metrics JSON contains the search string OR matches a parameter name exactly
// We use a query that gets everything and we filter those rows whose METRICS match EITHER (search string exists inside it) OR (the parameter matched the category and exists in JSON).

$query = "SELECT tr.ResultID, a.AthleteID, a.AthleteName, a.AthleteEmail, tr.Metrics, tr.DateRecorded, p.ProjectName 
          FROM Test_Results tr
          JOIN Athletes a ON tr.AthleteID = a.AthleteID
          JOIN Projects p ON tr.ProjectID = p.ProjectID";

$resRows = $conn->query($query);
$matchedData = [];

while ($row = $resRows->fetch_assoc()) {
    $metrics = json_decode($row['Metrics'], true);
    if (!is_array($metrics)) continue;

    $isMatch = false;
    
    // Condition A: Verify it has at least one metric belonging to the selected category (from $paramNameList)
    $hasCategoryParam = false;
    // Condition B: The metric name or value matches the search string
    $hasSearchMatch = empty($search) ? true : false; 

    foreach ($metrics as $k => $v) {
        if (in_array($k, $paramNameList)) {
            $hasCategoryParam = true;
        }

        if (!empty($search)) {
            // Check if search matches key or value
            if (stripos((string)$k, $search) !== false || stripos((string)$v, $search) !== false) {
                $hasSearchMatch = true;
            }
        }
    }

    // A row is valid if it contains at least one parameter belonging to the Category
    // AND the search query matches any field inside the json.
    // If the user wants ALL rows matching search (even if category param doesn't exist), the prompt said:
    // "Update filtering logic to return only parameters that match the selected Category"
    // AND "Ensure results include matching data from any record".
    // We will match the row if it satisfies both: contains the category param AND has the search query match!
    if ($hasCategoryParam && $hasSearchMatch) {
        // Only return the parameters that belong to the selected Category
        $filteredMetrics = [];
        foreach ($metrics as $k => $v) {
            if (in_array($k, $paramNameList)) {
                $filteredMetrics[$k] = $v;
            }
        }
        $row['Metrics'] = $filteredMetrics;
        $matchedData[] = $row;
    }
}

echo json_encode([
    'ok' => true,
    'parameters' => $parameters,
    'data' => $matchedData
]);
exit;

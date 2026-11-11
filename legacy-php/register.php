<?php
require_once __DIR__ . '/config/db.php';
date_default_timezone_set('Asia/Kolkata');
mysqli_report(MYSQLI_REPORT_OFF);

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    http_response_code(500);
    echo 'Database connection failed.';
    exit;
}
$conn->set_charset('utf8mb4');

function resolve_table_name(mysqli $conn, array $candidates): ?string
{
    foreach ($candidates as $name) {
        $q = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($name) . "'");
        if ($q && $q->num_rows > 0) {
            return $name;
        }
    }
    return null;
}

$projectsTable = resolve_table_name($conn, ['Projects', 'projects']);
$registrationsTable = resolve_table_name($conn, ['registrations', 'Registrations']);
if ($projectsTable === null || $registrationsTable === null) {
    http_response_code(500);
    echo 'Required database tables are missing.';
    exit;
}

// Defensive migrations for public registration linkage
$conn->query("CREATE TABLE IF NOT EXISTS project_form_fields (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    field_label VARCHAR(255) NOT NULL,
    field_type VARCHAR(40) NOT NULL DEFAULT 'text',
    is_mandatory TINYINT(1) NOT NULL DEFAULT 0,
    is_demographic TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_project (project_id)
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
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_project_bucket (ProjectID, field_category, sort_order)
)");
foreach ([
    'slug' => "ALTER TABLE `$projectsTable` ADD COLUMN slug VARCHAR(160) NULL UNIQUE",
    'status' => "ALTER TABLE `$projectsTable` ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT 'Draft'",
    'created_by' => "ALTER TABLE `$projectsTable` ADD COLUMN created_by INT NULL",
    'project_id' => "ALTER TABLE `$registrationsTable` ADD COLUMN project_id INT NULL",
    'unique_testee_id' => "ALTER TABLE `$registrationsTable` ADD COLUMN unique_testee_id VARCHAR(60) NULL",
    'project_demographics_json' => "ALTER TABLE `$registrationsTable` ADD COLUMN project_demographics_json JSON NULL",
    'is_public_registration' => "ALTER TABLE `$registrationsTable` ADD COLUMN is_public_registration TINYINT(1) DEFAULT 1",
    'is_completed_test' => "ALTER TABLE `$registrationsTable` ADD COLUMN is_completed_test TINYINT(1) DEFAULT 0",
] as $col => $sql) {
    $targetTable = (strpos($col, 'project_') === 0 || $col === 'unique_testee_id') ? $registrationsTable : $projectsTable;
    $cr = $conn->query("SHOW COLUMNS FROM `$targetTable` LIKE '" . $conn->real_escape_string($col) . "'");
    if ($cr && $cr->num_rows === 0) {
        @$conn->query($sql);
    }
}
$idx = $conn->query("SHOW INDEX FROM `$registrationsTable` WHERE Key_name = 'uk_unique_testee_id'");
if ($idx && $idx->num_rows === 0) {
    @$conn->query("ALTER TABLE `$registrationsTable` ADD UNIQUE INDEX uk_unique_testee_id (unique_testee_id)");
}

$slug = trim((string)($_GET['project'] ?? ''));
if ($slug === '') {
    http_response_code(400);
    echo 'Missing project slug.';
    exit;
}

$project = null;
$pstmt = $conn->prepare("SELECT ProjectID, ProjectName, COALESCE(status, 'Draft') AS status, COALESCE(slug, '') AS slug FROM `$projectsTable` WHERE slug = ? LIMIT 1");
if ($pstmt) {
    $pstmt->bind_param("s", $slug);
    $pstmt->execute();
    $project = $pstmt->get_result()->fetch_assoc();
    $pstmt->close();
}
if (!$project || strtolower((string)$project['status']) !== 'published') {
    http_response_code(404);
    echo 'Project form not found or not published.';
    exit;
}
$projectId = (int)$project['ProjectID'];

$fields = [];
$fstmt = $conn->prepare("SELECT mapping_id AS id, field_label, field_type, is_mandatory FROM Project_Parameters_Mapping WHERE ProjectID = ? AND field_category = 0 ORDER BY sort_order ASC, mapping_id ASC");
if ($fstmt) {
    $fstmt->bind_param("i", $projectId);
    $fstmt->execute();
    $res = $fstmt->get_result();
    while ($r = $res->fetch_assoc()) $fields[] = $r;
    $fstmt->close();
}
if (!$fields) {
    $fstmt = $conn->prepare("SELECT id, field_label, field_type, is_mandatory FROM project_form_fields WHERE project_id = ? AND is_demographic = 1 ORDER BY sort_order ASC, id ASC");
    if ($fstmt) {
        $fstmt->bind_param("i", $projectId);
        $fstmt->execute();
        $res = $fstmt->get_result();
        while ($r = $res->fetch_assoc()) $fields[] = $r;
        $fstmt->close();
    }
}
if (!$fields) {
    $fields = [
        ['id' => 0, 'field_label' => 'Full Name', 'field_type' => 'text', 'is_mandatory' => 1],
        ['id' => 0, 'field_label' => 'Phone', 'field_type' => 'tel', 'is_mandatory' => 1],
    ];
}

$success = false;
$error = '';
$uniqueId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payload = [];
    foreach ($fields as $f) {
        $key = 'field_' . (int)$f['id'];
        if ((int)$f['id'] === 0) {
            $key = 'field_' . strtolower(preg_replace('/[^a-z0-9]+/i', '_', (string)$f['field_label']));
        }
        $value = trim((string)($_POST[$key] ?? ''));
        if (!empty($f['is_mandatory']) && $value === '') {
            $error = 'Please fill required field: ' . $f['field_label'];
            break;
        }
        $payload[$f['field_label']] = $value;
    }

    if ($error === '') {
        $payloadLookup = function (array $bag, array $keys): string {
            foreach ($keys as $k) {
                foreach ($bag as $bk => $bv) {
                    if (strtolower(trim((string)$bk)) === strtolower(trim((string)$k))) {
                        return trim((string)$bv);
                    }
                }
            }
            return '';
        };
        $fullName = $payloadLookup($payload, ['Full Name', 'Name', 'Athlete Name', 'Athletename']);
        $phone = $payloadLookup($payload, ['Phone', 'Phone Number', 'Contact', 'Mobile']);
        $email = $payloadLookup($payload, ['Email', 'E-mail', 'Athlete Email', 'Mail']);
        $dob = trim((string)($payload['DOB'] ?? $payload['Date of Birth'] ?? ''));
        if ($fullName === '') $fullName = 'Project Testee';
        if ($phone === '') $phone = '0000000000';
        if ($dob === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) $dob = '1990-01-01';

        $yr = date('Y');
        $seq = 1;
        $pattern = 'PROJ-' . $yr . '-%';
        $seqStmt = $conn->prepare("SELECT unique_testee_id FROM `$registrationsTable` WHERE unique_testee_id LIKE ?");
        if ($seqStmt) {
            $seqStmt->bind_param("s", $pattern);
            $seqStmt->execute();
            $seqRes = $seqStmt->get_result();
            $maxFound = 0;
            while ($seqRes && ($sr = $seqRes->fetch_assoc())) {
                $uid = (string)($sr['unique_testee_id'] ?? '');
                if (preg_match('/^PROJ\-' . preg_quote($yr, '/') . '\-(\d{3,})$/', $uid, $m)) {
                    $n = (int)$m[1];
                    if ($n > $maxFound) $maxFound = $n;
                }
            }
            $seqStmt->close();
            $seq = $maxFound + 1;
        }
        $uniqueId = 'PROJ-' . $yr . '-' . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);

        // Keep category compatible with existing registrations schema constraints.
        $category = 'athlete';
        $gender = 'Unspecified';
        $address = '';
        $city = '';
        $state = '';
        $postal = '';
        $sportType = (string)$project['ProjectName'];
        $visitPurpose = 'Project Registration';
        $college = '';
        $courseType = '';
        $degreeYear = '';
        $coordName = '';
        $coordPhone = '';
        $coordEmail = '';
        $s1 = '';
        $s2 = '';
        $s3 = '';
        $referredBy = 'Public Project Link';
        $coachName = '';
        $coachPhone = '';
        $coachEmail = '';
        $paymentMode = '';
        $utrNo = '';
        $demographicsJson = json_encode($payload, JSON_UNESCAPED_UNICODE);

        $columnsAvailable = [];
        $crCols = $conn->query("SHOW COLUMNS FROM `$registrationsTable`");
        if ($crCols) {
            while ($c = $crCols->fetch_assoc()) {
                $columnsAvailable[strtolower((string)$c['Field'])] = true;
            }
        }

        $allData = [
            'full_name' => $fullName,
            'dob' => $dob,
            'gender' => $gender,
            'phone' => $phone,
            'email' => $email,
            'address' => $address,
            'city' => $city,
            'state' => $state,
            'postal_code' => $postal,
            'category' => $category,
            'sport_type' => $sportType,
            'visit_purpose' => $visitPurpose,
            'college' => $college,
            'course_type' => $courseType,
            'degree_year' => $degreeYear,
            'coord_name' => $coordName,
            'coord_phone' => $coordPhone,
            'coord_email' => $coordEmail,
            'strong_area_1' => $s1,
            'strong_area_2' => $s2,
            'strong_area_3' => $s3,
            'referred_by' => $referredBy,
            'coach_name' => $coachName,
            'coach_phone' => $coachPhone,
            'coach_email' => $coachEmail,
            'payment_mode' => $paymentMode,
            'utr_no' => $utrNo,
            'project_id' => $projectId,
            'unique_testee_id' => $uniqueId,
            'project_demographics_json' => $demographicsJson,
            'is_public_registration' => 1,
            'is_completed_test' => 0
        ];

        $insertCols = [];
        $insertVals = [];
        $insertTypes = '';
        foreach ($allData as $colName => $val) {
            if (!empty($columnsAvailable[strtolower($colName)])) {
                $insertCols[] = $colName;
                $insertVals[] = $val;
                $insertTypes .= ($colName === 'project_id') ? 'i' : 's';
            }
        }

        if (empty($insertCols)) {
            $error = 'Could not save registration: no compatible columns found.';
        } else {
            $ph = implode(',', array_fill(0, count($insertCols), '?'));
            $sql = "INSERT INTO `$registrationsTable` (" . implode(', ', $insertCols) . ") VALUES ($ph)";
            $ins = $conn->prepare($sql);
            if ($ins) {
                $ins->bind_param($insertTypes, ...$insertVals);
                if ($ins->execute()) {
                    $success = true;
                } else {
                    // Retry once on unique testee ID collision.
                    if (stripos((string)$ins->error, 'unique_testee_id') !== false) {
                        $seq++;
                        $uniqueId = 'PROJ-' . $yr . '-' . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
                        foreach ($insertCols as $idx => $cname) {
                            if ($cname === 'unique_testee_id') $insertVals[$idx] = $uniqueId;
                        }
                        $ins2 = $conn->prepare($sql);
                        if ($ins2) {
                            $ins2->bind_param($insertTypes, ...$insertVals);
                            if ($ins2->execute()) {
                                $success = true;
                            } else {
                                $error = 'Could not save registration: ' . $ins2->error;
                            }
                            $ins2->close();
                        } else {
                            $error = 'Could not prepare registration.';
                        }
                    } else {
                        $error = 'Could not save registration: ' . $ins->error;
                    }
                }
                $ins->close();
            } else {
                $error = 'Could not prepare registration.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Project Registration</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800">
    <div class="max-w-2xl mx-auto p-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
            <h1 class="text-2xl font-bold mb-1">Project Registration</h1>
            <p class="text-slate-500 mb-6"><?php echo htmlspecialchars((string)$project['ProjectName']); ?></p>

            <?php if ($success): ?>
                <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800">
                    <p class="font-semibold">Registration Successful</p>
                    <p class="text-sm mt-1">Your Unique ID: <strong><?php echo htmlspecialchars($uniqueId); ?></strong></p>
                </div>
            <?php else: ?>
                <?php if ($error !== ''): ?>
                    <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm mb-4"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                <form method="post" class="space-y-4">
                    <?php foreach ($fields as $f): ?>
                        <?php
                            $idPart = (int)$f['id'] === 0 ? strtolower(preg_replace('/[^a-z0-9]+/i', '_', (string)$f['field_label'])) : (string)(int)$f['id'];
                            $name = (int)$f['id'] === 0 ? ('field_' . $idPart) : ('field_' . (int)$f['id']);
                            $type = in_array($f['field_type'], ['text', 'email', 'date', 'number', 'tel'], true) ? $f['field_type'] : 'text';
                        ?>
                        <div>
                            <label class="block text-sm font-semibold mb-1"><?php echo htmlspecialchars((string)$f['field_label']); ?><?php echo !empty($f['is_mandatory']) ? ' *' : ''; ?></label>
                            <input type="<?php echo htmlspecialchars($type); ?>" name="<?php echo htmlspecialchars($name); ?>" value="<?php echo htmlspecialchars((string)($_POST[$name] ?? '')); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-lg" <?php echo !empty($f['is_mandatory']) ? 'required' : ''; ?>>
                        </div>
                    <?php endforeach; ?>
                    <button type="submit" class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold">Submit Registration</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>

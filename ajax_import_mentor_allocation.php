<?php
/**
 * Preview Excel/CSV mentor allocations for Internship Coordinator Mentor Management.
 */
ob_start();
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_batch_month_helper.php';
require_once __DIR__ . '/includes/SimpleXLSX.php';

function mentor_import_json(array $data): void
{
    ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function mentor_import_authorized(): bool
{
    if (!isset($_SESSION['is_logged_in'])) {
        return false;
    }

    $user_id = (int)($_SESSION['user_id'] ?? 0);
    $role = $_SESSION['role'] ?? '';
    $is_super_admin = ($role === 'Super Admin');
    if ($is_super_admin || rbac_is_super_user_admin_view()) {
        return true;
    }

    if ($user_id <= 0) {
        return false;
    }

    $conn_check = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
    if ($conn_check->connect_error) {
        return false;
    }
    $p = $conn_check->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
    $ok = ($p && $p->num_rows > 0);
    $conn_check->close();
    return $ok;
}

function mentor_import_name_key($value): string
{
    $value = strtolower(trim((string)$value));
    $value = preg_replace('/\s+/', ' ', $value);
    return preg_replace('/[^a-z0-9]+/', '', $value);
}

function mentor_import_tokens($value): array
{
    $value = strtolower(trim((string)$value));
    $parts = preg_split('/[^a-z0-9]+/', $value);
    $tokens = [];
    $skip = ['mr', 'mrs', 'ms', 'miss', 'dr', 'prof'];
    foreach ($parts as $part) {
        $part = trim((string)$part);
        if ($part === '' || strlen($part) <= 1 || in_array($part, $skip, true)) {
            continue;
        }
        $tokens[$part] = true;
    }
    return array_keys($tokens);
}

function mentor_import_college_match_score(string $excelCollege, string $systemCollege): int
{
    $a = mentor_import_name_key($excelCollege);
    $b = mentor_import_name_key($systemCollege);
    if ($a === '' || $b === '') {
        return 0;
    }
    if ($a === $b) {
        return 100;
    }
    if (strpos($a, $b) !== false || strpos($b, $a) !== false) {
        return 80;
    }
    similar_text($a, $b, $pct);
    return $pct >= 82 ? (int)$pct : 0;
}

function mentor_import_name_match_score(string $excelName, string $systemName): int
{
    $a = mentor_import_name_key($excelName);
    $b = mentor_import_name_key($systemName);
    if ($a === '' || $b === '') {
        return 0;
    }
    if ($a === $b) {
        return 100;
    }
    if (strpos($b, $a) !== false || strpos($a, $b) !== false) {
        return 94;
    }

    $excelTokens = mentor_import_tokens($excelName);
    $systemTokens = mentor_import_tokens($systemName);
    if (!empty($excelTokens) && !empty($systemTokens)) {
        $systemSet = array_fill_keys($systemTokens, true);
        $excelSet = array_fill_keys($excelTokens, true);
        $excelInSystem = 0;
        foreach ($excelTokens as $token) {
            if (isset($systemSet[$token])) {
                $excelInSystem++;
            }
        }
        if ($excelInSystem === count($excelTokens)) {
            return 92;
        }
        $systemInExcel = 0;
        foreach ($systemTokens as $token) {
            if (isset($excelSet[$token])) {
                $systemInExcel++;
            }
        }
        if ($systemInExcel === count($systemTokens)) {
            return 90;
        }
        $overlapRatio = max($excelInSystem / max(1, count($excelTokens)), $systemInExcel / max(1, count($systemTokens)));
        if ($overlapRatio >= 0.75) {
            return 84;
        }
    }

    similar_text($a, $b, $pct);
    return $pct >= 82 ? (int)$pct : 0;
}

function mentor_import_resolve_intern(string $excelName, string $excelCollege, array $interns): array
{
    $candidates = [];
    foreach ($interns as $intern) {
        $score = mentor_import_name_match_score($excelName, (string)($intern['name'] ?? ''));
        if ($score < 80) {
            continue;
        }
        $collegeScore = mentor_import_college_match_score($excelCollege, (string)($intern['college'] ?? ''));
        $candidates[] = [
            'intern' => $intern,
            'score' => $score,
            'college_score' => $collegeScore,
        ];
    }

    if (empty($candidates)) {
        return [[], 'Intern not found in the selected active cohort.'];
    }

    usort($candidates, function ($a, $b) {
        if ($a['score'] === $b['score']) {
            return $b['college_score'] <=> $a['college_score'];
        }
        return $b['score'] <=> $a['score'];
    });

    $bestScore = (int)$candidates[0]['score'];
    $best = array_values(array_filter($candidates, function ($candidate) use ($bestScore) {
        return (int)$candidate['score'] >= $bestScore - 4;
    }));

    if (count($best) > 1 && trim($excelCollege) !== '') {
        $bestCollegeScore = max(array_map(function ($candidate) {
            return (int)$candidate['college_score'];
        }, $best));
        if ($bestCollegeScore > 0) {
            $best = array_values(array_filter($best, function ($candidate) use ($bestCollegeScore) {
                return (int)$candidate['college_score'] === $bestCollegeScore;
            }));
        }
    }

    $matches = array_map(function ($candidate) {
        return $candidate['intern'];
    }, $best);

    if (count($matches) > 1) {
        return [$matches, trim($excelCollege) !== '' ? 'Multiple active interns still match this name and college.' : 'Multiple active interns match this name. Add a College column to disambiguate.'];
    }

    return [$matches, ''];
}

/**
 * Find the best matching mentor(s) by fuzzy name matching.
 * Returns an array with possible mentor matches and their scores.
 */
function mentor_import_resolve_mentor(string $excelMentorName, array $mentors_by_id): array
{
    $candidates = [];
    
    foreach ($mentors_by_id as $mentorId => $mentorInfo) {
        $score = mentor_import_name_match_score($excelMentorName, (string)($mentorInfo['name'] ?? ''));
        if ($score < 80) {
            continue;
        }
        $candidates[] = [
            'mentor' => $mentorInfo,
            'score' => $score,
        ];
    }

    if (empty($candidates)) {
        return [[], 'Mentor not found in mentor database.'];
    }

    usort($candidates, function ($a, $b) {
        return $b['score'] <=> $a['score'];
    });

    $bestScore = (int)$candidates[0]['score'];
    $best = array_values(array_filter($candidates, function ($candidate) use ($bestScore) {
        return (int)$candidate['score'] >= $bestScore - 6;
    }));

    $matches = array_map(function ($candidate) {
        return $candidate['mentor'];
    }, $best);

    if (count($matches) > 1) {
        return [$matches, 'Multiple mentors match this name.'];
    }

    return [$matches, ''];
}

function mentor_import_department_kind($value): string
{
    $key = mentor_import_name_key($value);
    $lcval = strtolower(trim((string)$value));
    
    // Exact matches for common abbreviations and full names
    if (in_array($key, ['snc', 'sc', 'sandc', 'strengthconditioning', 'strengthandconditioning'], true)) {
        return 'snc';
    }
    
    // Fuzzy matches for "Strength & Conditioning" variations
    if (strpos($key, 'strength') !== false && strpos($key, 'conditioning') !== false) {
        return 'snc';
    }
    
    // Handle "S&C" specifically
    if (preg_match('/s\s*&\s*c/i', $lcval)) {
        return 'snc';
    }
    
    return '';
}

function mentor_import_header_key($value): string
{
    $value = strtolower(trim((string)$value));
    $value = str_replace(["\xe2\x80\x93", "\xe2\x80\x94", "\xe2\x88\x92"], '-', $value);
    $value = preg_replace('/\b(\d+)(st|nd|rd|th)\b/', '$1', $value);
    return preg_replace('/[^a-z0-9]+/', '', $value);
}

function mentor_import_week_for_header($value): int
{
    $key = mentor_import_header_key($value);
    if ($key === '') {
        return 0;
    }

    if (preg_match('/week0*([1-4])/', $key, $m)) {
        return (int)$m[1];
    }

    $has_june = strpos($key, 'june') !== false || strpos($key, 'jun') !== false;
    if ((strpos($key, '8') !== false && strpos($key, '13') !== false) || ($has_june && strpos($key, '813') !== false)) {
        return 1;
    }
    if ((strpos($key, '15') !== false && strpos($key, '20') !== false) || ($has_june && strpos($key, '1520') !== false)) {
        return 2;
    }
    if ((strpos($key, '22') !== false && strpos($key, '27') !== false) || ($has_june && strpos($key, '2227') !== false)) {
        return 3;
    }
    if ((strpos($key, '29') !== false && strpos($key, '30') !== false) || ($has_june && strpos($key, '2930') !== false)) {
        return 4;
    }

    return 0;
}

function mentor_import_load_csv(string $path): array
{
    $rows = [];
    $fh = fopen($path, 'r');
    if (!$fh) {
        return $rows;
    }
    while (($row = fgetcsv($fh)) !== false) {
        $rows[] = $row;
    }
    fclose($fh);
    return $rows;
}

if (!mentor_import_authorized()) {
    mentor_import_json(['ok' => false, 'message' => 'Unauthorized']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    mentor_import_json(['ok' => false, 'message' => 'Invalid method']);
}

if (empty($_FILES['mentor_allocation_file']) || !is_array($_FILES['mentor_allocation_file'])) {
    mentor_import_json(['ok' => false, 'message' => 'Choose an Excel file to import.']);
}

$file = $_FILES['mentor_allocation_file'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    mentor_import_json(['ok' => false, 'message' => 'Upload failed. Please try again.']);
}

$tmp = (string)($file['tmp_name'] ?? '');
$original = (string)($file['name'] ?? '');
$ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
if (!in_array($ext, ['xlsx', 'csv'], true)) {
    mentor_import_json(['ok' => false, 'message' => 'Only .xlsx or .csv files are supported.']);
}

if ((int)($file['size'] ?? 0) > 8 * 1024 * 1024) {
    mentor_import_json(['ok' => false, 'message' => 'File is too large. Please upload a file under 8 MB.']);
}

$batch = resolveInternCohortBatch(isset($_POST['batch']) ? (string)$_POST['batch'] : null, getActiveBatchMonth());

if ($ext === 'xlsx') {
    $xlsx = \Shuchkin\SimpleXLSX::parse($tmp);
    if (!$xlsx) {
        mentor_import_json(['ok' => false, 'message' => 'Failed to read Excel file: ' . \Shuchkin\SimpleXLSX::parseError()]);
    }
    $rows = $xlsx->rows(0);
} else {
    $rows = mentor_import_load_csv($tmp);
}

if (empty($rows)) {
    mentor_import_json(['ok' => false, 'message' => 'The uploaded file has no rows.']);
}

$header_index = -1;
$name_col = -1;
$college_col = -1;
$week_cols = [];
foreach ($rows as $idx => $row) {
    if (!is_array($row)) {
        continue;
    }
    $candidate_name_col = -1;
    $candidate_college_col = -1;
    $candidate_week_cols = [];
    foreach ($row as $col => $cell) {
        $hkey = mentor_import_header_key($cell);
        if (
            $candidate_name_col < 0
            && (
                $hkey === 'internname'
                || $hkey === 'name'
                || strpos($hkey, 'internname') !== false
                || (strpos($hkey, 'intern') !== false && strpos($hkey, 'name') !== false)
            )
        ) {
            $candidate_name_col = (int)$col;
            continue;
        }
        if ($candidate_college_col < 0 && ($hkey === 'college' || strpos($hkey, 'college') !== false || strpos($hkey, 'institution') !== false)) {
            $candidate_college_col = (int)$col;
            continue;
        }
        $week = mentor_import_week_for_header($cell);
        if ($week >= 1 && $week <= 4) {
            $candidate_week_cols[$week] = (int)$col;
        }
    }
    if ($candidate_name_col >= 0 && !empty($candidate_week_cols)) {
        $header_index = (int)$idx;
        $name_col = $candidate_name_col;
        $college_col = $candidate_college_col;
        $week_cols = $candidate_week_cols;
        break;
    }
}

if ($header_index < 0 || $name_col < 0) {
    mentor_import_json(['ok' => false, 'message' => 'Could not find a header row with Intern Name and date-block columns.']);
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    mentor_import_json(['ok' => false, 'message' => 'Database error']);
}
$conn->set_charset('utf8mb4');

$cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr_cert || $cr_cert->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}

$interns = [];
$stmt = $conn->prepare("
    SELECT 
        id, 
        full_name, 
        COALESCE(college, '') AS college 
    FROM registrations 
    WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' 
    AND DATE_FORMAT(reg_date, '%Y-%m') = ? 
    AND COALESCE(certificate_issued, 0) = 0
    ORDER BY full_name
");
if ($stmt) {
    $stmt->bind_param('s', $batch);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $interns[] = [
            'id' => (int)$r['id'],
            'name' => (string)$r['full_name'],
            'college' => (string)($r['college'] ?? ''),
        ];
    }
    $stmt->close();
}

$mentors_by_name = [];
$mentors_by_id = [];
$mentors_by_department_kind = [
    'snc' => [],
];
$mentor_res = $conn->query("
    SELECT u.id, u.full_name, u.username, COALESCE(d.name, '') AS department_name,
           COALESCE(NULLIF(TRIM(u.full_name),''), NULLIF(TRIM(REPLACE(REPLACE(SUBSTRING_INDEX(u.username,'@',1),'.',' '),'_',' ')),''), u.username) AS display_name
    FROM users u
    LEFT JOIN departments d ON d.id = u.department_id
    INNER JOIN user_permissions up ON up.user_id = u.id
    INNER JOIN permissions p ON p.id = up.permission_id AND p.name = 'mentor'
    WHERE u.role = 'Specialist'
    ORDER BY display_name
");
if ($mentor_res) {
    while ($m = $mentor_res->fetch_assoc()) {
        $mentorId = (int)$m['id'];
        if ($mentorId <= 0) {
            continue;
        }
        $mentorInfo = [
            'id' => $mentorId,
            'name' => (string)$m['display_name'],
        ];
        $mentors_by_id[$mentorId] = $mentorInfo;
        $names = [
            $m['display_name'] ?? '',
            $m['full_name'] ?? '',
            $m['username'] ?? '',
            preg_replace('/@.*/', '', (string)($m['username'] ?? '')),
        ];
        foreach ($names as $candidate) {
            $key = mentor_import_name_key($candidate);
            if ($key === '') {
                continue;
            }
            if (!isset($mentors_by_name[$key])) {
                $mentors_by_name[$key] = [];
            }
            $mentors_by_name[$key][$mentorId] = $mentorInfo;
        }
        $deptKind = mentor_import_department_kind((string)($m['department_name'] ?? ''));
        if ($deptKind !== '') {
            $mentors_by_department_kind[$deptKind][$mentorId] = $mentorInfo;
        }
    }
}

$map_table = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
if ($map_table && $map_table->num_rows > 0 && !empty($mentors_by_id)) {
    $mapped_res = $conn->query("
        SELECT udm.user_id, COALESCE(d.name, '') AS department_name
        FROM user_department_mapping udm
        LEFT JOIN departments d ON d.id = udm.department_id
        INNER JOIN users u ON u.id = udm.user_id
        INNER JOIN user_permissions up ON up.user_id = u.id
        INNER JOIN permissions p ON p.id = up.permission_id AND p.name = 'mentor'
        WHERE u.role = 'Specialist'
    ");
    if ($mapped_res) {
        while ($dm = $mapped_res->fetch_assoc()) {
            $mentorId = (int)($dm['user_id'] ?? 0);
            if ($mentorId <= 0 || empty($mentors_by_id[$mentorId])) {
                continue;
            }
            $deptKind = mentor_import_department_kind((string)($dm['department_name'] ?? ''));
            if ($deptKind !== '') {
                $mentors_by_department_kind[$deptKind][$mentorId] = $mentors_by_id[$mentorId];
            }
        }
    }
}
$conn->close();

$preview_rows = [];
$unmatched_interns = [];
$invalid_mentors = [];
$rows_processed = 0;
$matched_rows = 0;
$successful_assignments = 0;

for ($ridx = $header_index + 1; $ridx < count($rows); $ridx++) {
    $row = is_array($rows[$ridx]) ? $rows[$ridx] : [];
    $excel_name = trim((string)($row[$name_col] ?? ''));
    if ($excel_name === '') {
        continue;
    }

    $rows_processed++;
    $row_number = $ridx + 1;
    $excel_college = $college_col >= 0 ? trim((string)($row[$college_col] ?? '')) : '';
    [$matches, $match_message] = mentor_import_resolve_intern($excel_name, $excel_college, $interns);
    $weeks = [];
    for ($week = 1; $week <= 4; $week++) {
        $weeks[(string)$week] = [
            'raw' => '',
            'mentor_id' => 0,
            'mentor_name' => '',
            'status' => 'blank',
            'message' => '',
            'candidates' => [],
        ];
    }

    if (count($matches) !== 1) {
        $message = $match_message !== '' ? $match_message : (count($matches) > 1 ? 'Multiple active interns match this name.' : 'Intern not found in the selected active cohort.');
        $unmatched_interns[] = [
            'row_number' => $row_number,
            'intern_name' => $excel_name,
            'college' => $excel_college,
            'message' => $message,
        ];
        $preview_rows[] = [
            'row_number' => $row_number,
            'matched' => false,
            'intern_id' => 0,
            'intern_name' => $excel_name,
            'excel_intern_name' => $excel_name,
            'excel_college' => $excel_college,
            'weeks' => $weeks,
            'message' => $message,
        ];
        continue;
    }

    $matched_rows++;
    foreach ($week_cols as $week => $col) {
        $raw_mentor = trim((string)($row[$col] ?? ''));
        if ($raw_mentor === '') {
            continue;
        }

        $department_kind = mentor_import_department_kind($raw_mentor);
        if ($department_kind !== '') {
            $department_mentors = array_values($mentors_by_department_kind[$department_kind] ?? []);
            if (count($department_mentors) === 1) {
                $weeks[(string)$week] = [
                    'raw' => $raw_mentor,
                    'mentor_id' => (int)$department_mentors[0]['id'],
                    'mentor_name' => (string)$department_mentors[0]['name'],
                    'status' => 'valid',
                    'message' => 'Resolved from Strength & Conditioning department.',
                    'candidates' => [],
                ];
                $successful_assignments++;
                continue;
            }
            if (count($department_mentors) > 1) {
                $weeks[(string)$week] = [
                    'raw' => $raw_mentor,
                    'mentor_id' => 0,
                    'mentor_name' => '',
                    'status' => 'department_choice',
                    'message' => 'Choose a Strength & Conditioning mentor.',
                    'candidates' => $department_mentors,
                ];
                continue;
            }
            $message = 'No Strength & Conditioning mentors found in the mentor database.';
            $weeks[(string)$week] = [
                'raw' => $raw_mentor,
                'mentor_id' => 0,
                'mentor_name' => '',
                'status' => 'invalid',
                'message' => $message,
                'candidates' => [],
            ];
            $invalid_mentors[] = [
                'row_number' => $row_number,
                'intern_name' => $excel_name,
                'week' => (int)$week,
                'mentor_name' => $raw_mentor,
                'message' => $message,
            ];
            continue;
        }

        // Try exact key match first (for performance)
        $mentor_key = mentor_import_name_key($raw_mentor);
        $mentor_matches = array_values($mentors_by_name[$mentor_key] ?? []);
        
        // If no exact match, use fuzzy matching against all mentors
        if (empty($mentor_matches)) {
            [$mentor_matches, $fuzzy_message] = mentor_import_resolve_mentor($raw_mentor, $mentors_by_id);
        }
        
        if (count($mentor_matches) === 1) {
            $weeks[(string)$week] = [
                'raw' => $raw_mentor,
                'mentor_id' => (int)$mentor_matches[0]['id'],
                'mentor_name' => (string)$mentor_matches[0]['name'],
                'status' => 'valid',
                'message' => '',
                'candidates' => [],
            ];
            $successful_assignments++;
        } elseif (count($mentor_matches) > 1) {
            // Multiple matches - offer as choices
            $weeks[(string)$week] = [
                'raw' => $raw_mentor,
                'mentor_id' => 0,
                'mentor_name' => '',
                'status' => 'department_choice',
                'message' => 'Multiple mentors match this name. Choose one.',
                'candidates' => $mentor_matches,
            ];
        } else {
            // No matches
            $message = 'Mentor not found in mentor database.';
            $weeks[(string)$week] = [
                'raw' => $raw_mentor,
                'mentor_id' => 0,
                'mentor_name' => '',
                'status' => 'invalid',
                'message' => $message,
                'candidates' => [],
            ];
            $invalid_mentors[] = [
                'row_number' => $row_number,
                'intern_name' => $excel_name,
                'week' => (int)$week,
                'mentor_name' => $raw_mentor,
                'message' => $message,
            ];
        }
    }

    $intern = $matches[0];
    $preview_rows[] = [
        'row_number' => $row_number,
        'matched' => true,
        'intern_id' => (int)$intern['id'],
        'intern_name' => (string)$intern['name'],
        'excel_intern_name' => $excel_name,
        'excel_college' => $excel_college,
        'weeks' => $weeks,
        'week_1_mentor_id' => (int)$weeks['1']['mentor_id'],
        'week_2_mentor_id' => (int)$weeks['2']['mentor_id'],
        'week_3_mentor_id' => (int)$weeks['3']['mentor_id'],
        'week_4_mentor_id' => (int)$weeks['4']['mentor_id'],
        'message' => '',
    ];
}

if ($rows_processed === 0) {
    mentor_import_json(['ok' => false, 'message' => 'No intern rows were found below the header row.']);
}

mentor_import_json([
    'ok' => true,
    'message' => 'Import preview generated.',
    'summary' => [
        'total_rows_processed' => $rows_processed,
        'successfully_matched_interns' => $matched_rows,
        'unmatched_interns' => count($unmatched_interns),
        'invalid_mentor_names' => count($invalid_mentors),
        'successful_assignments' => $successful_assignments,
    ],
    'preview_rows' => $preview_rows,
    'unmatched_interns' => $unmatched_interns,
    'invalid_mentors' => $invalid_mentors,
]);

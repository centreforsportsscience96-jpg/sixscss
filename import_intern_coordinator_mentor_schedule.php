<?php
/**
 * POST: multipart/form-data with field mentor_csv (CSV from Excel) and batch (Y-m).
 * Assigns week 1–4 mentors for the selected monthly cohort; same auth as export.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_batch_month_helper.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $conn_check = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_check->connect_error) {
        $p = $conn_check->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) {
            $has_coordinator_permission = true;
        }
        $conn_check->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission && !rbac_is_super_user_admin_view()) {
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'You do not have permission to import mentor schedules.'];
    header('Location: internship_coordinator.php?view=mentor');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: internship_coordinator.php?view=mentor');
    exit;
}

$active_batch_default = getActiveBatchMonth();
$selected_batch = resolveInternCohortBatch(isset($_POST['batch']) ? (string)$_POST['batch'] : null, $active_batch_default);

if (!isset($_FILES['mentor_csv']) || !is_array($_FILES['mentor_csv'])) {
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'No file uploaded.'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}

$up = $_FILES['mentor_csv'];
if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'Upload failed (error code ' . (int)($up['error'] ?? 0) . ').'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}

$maxBytes = 5 * 1024 * 1024;
if (($up['size'] ?? 0) > $maxBytes) {
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'File is too large (max 5 MB).'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}

$tmp = $up['tmp_name'] ?? '';
if ($tmp === '' || !is_uploaded_file($tmp)) {
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'Invalid upload.'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'Database connection failed.'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}
$conn->set_charset('utf8mb4');

$conn->query("CREATE TABLE IF NOT EXISTS intern_mentor_assignments (
    registration_id INT NOT NULL PRIMARY KEY,
    week_1_mentor_id INT NULL,
    week_2_mentor_id INT NULL,
    week_3_mentor_id INT NULL,
    week_4_mentor_id INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_week1 (week_1_mentor_id),
    KEY idx_week2 (week_2_mentor_id),
    KEY idx_week3 (week_3_mentor_id),
    KEY idx_week4 (week_4_mentor_id)
)");

$specialists = [];
$sr = $conn->query("
    SELECT u.id, COALESCE(NULLIF(TRIM(u.full_name),''), NULLIF(TRIM(REPLACE(REPLACE(SUBSTRING_INDEX(u.username,'@',1),'.',' '),'_',' ')),''), u.username) AS display_name
    FROM users u
    INNER JOIN user_permissions up ON up.user_id = u.id
    INNER JOIN permissions p ON p.id = up.permission_id AND p.name = 'mentor'
    WHERE u.role = 'Specialist'
    ORDER BY display_name
");
if ($sr && $sr->num_rows > 0) {
    while ($row = $sr->fetch_assoc()) {
        $specialists[] = ['id' => (int)$row['id'], 'display_name' => (string)$row['display_name']];
    }
}

$mentorLookup = [];
foreach ($specialists as $s) {
    $k = strtolower(trim($s['display_name']));
    if ($k === '') {
        continue;
    }
    if (!isset($mentorLookup[$k])) {
        $mentorLookup[$k] = [];
    }
    $mentorLookup[$k][] = (int)$s['id'];
}

$cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
$has_cert_col = ($cr_cert && $cr_cert->num_rows > 0);

$cohort_interns = [];
if ($has_cert_col) {
    $sql = "SELECT r.id, r.full_name, r.email
            FROM registrations r
            WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
            AND DATE_FORMAT(r.reg_date, '%Y-%m') = ?
            AND COALESCE(r.certificate_issued, 0) = 0
            ORDER BY r.batch_number ASC, r.full_name";
} else {
    $sql = "SELECT r.id, r.full_name, r.email
            FROM registrations r
            WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
            AND DATE_FORMAT(r.reg_date, '%Y-%m') = ?
            ORDER BY r.batch_number ASC, r.full_name";
}
$st = $conn->prepare($sql);
if (!$st) {
    $conn->close();
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'Could not load cohort interns.'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}
$st->bind_param('s', $selected_batch);
$st->execute();
$res = $st->get_result();
while ($row = $res->fetch_assoc()) {
    $cohort_interns[] = $row;
}
$st->close();

$internByEmail = [];
$internByName = [];
foreach ($cohort_interns as $i) {
    $rid = (int)$i['id'];
    $em = strtolower(trim((string)($i['email'] ?? '')));
    if ($em !== '') {
        $internByEmail[$em] = $rid;
    }
    $nm = strtolower(trim((string)($i['full_name'] ?? '')));
    if ($nm !== '') {
        if (!isset($internByName[$nm])) {
            $internByName[$nm] = [];
        }
        $internByName[$nm][] = $rid;
    }
}

$fp = fopen($tmp, 'rb');
if (!$fp) {
    $conn->close();
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'Could not read uploaded file.'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}

$headerRow = fgetcsv($fp);
if ($headerRow === false || empty($headerRow)) {
    fclose($fp);
    $conn->close();
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'The file is empty or missing a header row.'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}

if (isset($headerRow[0])) {
    $headerRow[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headerRow[0]);
}

$colMap = map_mentor_import_headers($headerRow);
if ($colMap['w1'] === null || $colMap['w2'] === null || $colMap['w3'] === null || $colMap['w4'] === null) {
    fclose($fp);
    $conn->close();
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'Header row must include Week 1–4 columns (use the same headers as Export Excel, or "Week 1", "Week 2", …).'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}
if ($colMap['intern_name'] === null && $colMap['email'] === null) {
    fclose($fp);
    $conn->close();
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'Header row must include "Intern Name" and/or "Email" to match interns.'];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}

$errors = [];
$saved = 0;
$lineNum = 1;
$nonEmptyRows = 0;

$ins = $conn->prepare("INSERT INTO intern_mentor_assignments (registration_id, week_1_mentor_id, week_2_mentor_id, week_3_mentor_id, week_4_mentor_id) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE week_1_mentor_id = VALUES(week_1_mentor_id), week_2_mentor_id = VALUES(week_2_mentor_id), week_3_mentor_id = VALUES(week_3_mentor_id), week_4_mentor_id = VALUES(week_4_mentor_id), updated_at = NOW()");
if (!$ins) {
    fclose($fp);
    $conn->close();
    $_SESSION['mentor_import_notice'] = ['ok' => false, 'message' => 'Could not prepare database save.', 'errors' => []];
    header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
    exit;
}

while (($row = fgetcsv($fp)) !== false) {
    $lineNum++;
    $nonEmpty = false;
    foreach ($row as $c) {
        if (trim((string)$c) !== '') {
            $nonEmpty = true;
            break;
        }
    }
    if (!$nonEmpty) {
        continue;
    }
    $nonEmptyRows++;

    $name = csv_cell($row, $colMap['intern_name']);
    $email = csv_cell($row, $colMap['email']);
    $regId = null;

    if ($email !== '') {
        $ek = strtolower($email);
        if (isset($internByEmail[$ek])) {
            $regId = $internByEmail[$ek];
        } else {
            $errors[] = "Line {$lineNum}: Email not in this cohort — {$email}";
            continue;
        }
    } else {
        if ($name === '') {
            $errors[] = "Line {$lineNum}: Provide Intern Name or Email.";
            continue;
        }
        $nk = strtolower($name);
        if (!isset($internByName[$nk]) || empty($internByName[$nk])) {
            $errors[] = "Line {$lineNum}: No intern named \"{$name}\" in this cohort.";
            continue;
        }
        if (count($internByName[$nk]) > 1) {
            $errors[] = "Line {$lineNum}: Duplicate name \"{$name}\" — use Email column to disambiguate.";
            continue;
        }
        $regId = $internByName[$nk][0];
    }

    $ids = [];
    $bad = false;
    foreach (['w1', 'w2', 'w3', 'w4'] as $wk => $key) {
        $wkNum = (int)substr($key, 1);
        $txt = csv_cell($row, $colMap[$key]);
        if ($txt === '') {
            $ids[] = 0;
            continue;
        }
        $resolved = resolve_mentor_import_name($txt, $mentorLookup);
        if ($resolved === null) {
            $errors[] = "Line {$lineNum}: Unknown or ambiguous mentor for Week {$wkNum}: \"{$txt}\" (must match Specialist mentor name exactly).";
            $bad = true;
            break;
        }
        $ids[] = $resolved;
    }
    if ($bad) {
        continue;
    }

    $w1 = (int)$ids[0];
    $w2 = (int)$ids[1];
    $w3 = (int)$ids[2];
    $w4 = (int)$ids[3];
    $rid = (int)$regId;
    $ins->bind_param('iiiii', $rid, $w1, $w2, $w3, $w4);
    if ($ins->execute()) {
        $saved++;
    } else {
        $errors[] = "Line {$lineNum}: Could not save assignment for registration {$rid}.";
    }
}

fclose($fp);
if ($ins) {
    $ins->close();
}
$conn->close();

if ($lineNum <= 1) {
    $msg = 'No data rows found — add at least one row below the header.';
    $ok = false;
} elseif ($nonEmptyRows === 0) {
    $msg = 'No data rows found (only blank lines after the header).';
    $ok = false;
} elseif ($saved === 0 && empty($errors)) {
    $msg = 'No assignments were saved. Check intern email/name and mentor names against this cohort.';
    $ok = false;
} else {
    $msg = "Imported {$saved} intern schedule(s).";
    if (!empty($errors)) {
        $msg .= ' ' . count($errors) . ' row(s) skipped or had issues.';
        if (count($errors) > 20) {
            $errors = array_slice($errors, 0, 20);
            $errors[] = '… (further messages omitted)';
        }
    }
    $ok = $saved > 0 || empty($errors);
}
$_SESSION['mentor_import_notice'] = [
    'ok' => $ok,
    'message' => $msg,
    'errors' => $errors,
];
header('Location: internship_coordinator.php?view=mentor&batch=' . rawurlencode($selected_batch));
exit;

/**
 * @return array{intern_name: ?int, email: ?int, w1: ?int, w2: ?int, w3: ?int, w4: ?int}
 */
function map_mentor_import_headers(array $headers)
{
    $map = ['intern_name' => null, 'email' => null, 'w1' => null, 'w2' => null, 'w3' => null, 'w4' => null];
    foreach ($headers as $i => $raw) {
        $h = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$raw)));
        $h = preg_replace('/\s+/', ' ', $h);
        if ($h === 'intern name' || $h === 'full name') {
            $map['intern_name'] = $i;
        } elseif ($h === 'email' || $h === 'e-mail') {
            $map['email'] = $i;
        } elseif (preg_match('/^week\s*1\b/', $h)) {
            $map['w1'] = $i;
        } elseif (preg_match('/^week\s*2\b/', $h)) {
            $map['w2'] = $i;
        } elseif (preg_match('/^week\s*3\b/', $h)) {
            $map['w3'] = $i;
        } elseif (preg_match('/^week\s*4\b/', $h)) {
            $map['w4'] = $i;
        }
    }
    if ($map['intern_name'] === null && $map['email'] === null && isset($headers[0])) {
        $map['intern_name'] = 0;
    }
    return $map;
}

function csv_cell(array $row, $idx)
{
    if ($idx === null || !isset($row[$idx])) {
        return '';
    }
    return trim((string)$row[$idx]);
}

/**
 * @param array<string, list<int>> $mentorLookup
 * @return int|null 0 = empty; null = unknown/ambiguous
 */
function resolve_mentor_import_name(string $name, array $mentorLookup)
{
    $name = trim($name);
    if ($name === '') {
        return 0;
    }
    $k = strtolower($name);
    if (!isset($mentorLookup[$k]) || empty($mentorLookup[$k])) {
        return null;
    }
    if (count($mentorLookup[$k]) > 1) {
        return null;
    }
    return (int)$mentorLookup[$k][0];
}

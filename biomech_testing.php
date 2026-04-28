<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? $_POST['registration_id'] ?? 0);
$appointment_id = (int)($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 0);
$requested_department_id = (int)($_GET['department_id'] ?? $_POST['department_id'] ?? 0);
if ($registration_id <= 0) {
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);
biomech_seed_catalog($conn);
biomech_refresh_followup_flags($conn);
dept_session_backfill_existing_departments($conn);

$spec = biomech_resolve_specialist($conn, $user_id);
if (!$spec) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}
$staff_id = (int)$spec['staff_id'];
$spec_name = (string)$spec['full_name'];
$dept = strtolower(trim((string)$spec['dept_name']));
$is_biomech = dept_session_kind_matches_name('biomech', $dept);
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('biomech', (string) ($mapped_department['name'] ?? ''))) {
        $is_biomech = true;
        break;
    }
}
if (!$is_biomech) {
    $conn->close();
    http_response_code(403);
    echo "Access denied: This module is only for Biomechanics specialists.";
    exit;
}

if ($appointment_id <= 0) {
    $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
}
[$session_department_id, $session_department_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, $appointment_id, '', $requested_department_id);
if ($session_department_id > 0 && !dept_session_kind_matches_name('biomech', $session_department_name)) {
    $conn->close();
    http_response_code(403);
    echo "Access denied: this session is not assigned under Biomechanics.";
    exit;
}

$ath = null;
$sa = $conn->prepare("SELECT id, full_name, email, sport_type, visit_purpose FROM registrations WHERE id = ? AND allotted_staff_id = ? AND COALESCE(appointment_status,'') IN ('Allotted','Extended') LIMIT 1");
$sa->bind_param("ii", $registration_id, $staff_id);
$sa->execute();
$ath = $sa->get_result()->fetch_assoc();
$sa->close();
if (!$ath) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$case = null;
$cs = $conn->prepare("SELECT * FROM biomech_cases WHERE athlete_id = ? AND specialist_id = ? AND status != 'Completed' ORDER BY created_at DESC LIMIT 1");
$cs->bind_param("ii", $registration_id, $staff_id);
$cs->execute();
$case = $cs->get_result()->fetch_assoc();
$cs->close();
if (!$case) {
    $tracking = 3;
    $ins = $conn->prepare("INSERT INTO biomech_cases (athlete_id, specialist_id, tracking_interval_months, status) VALUES (?, ?, ?, 'Testing')");
    $ins->bind_param("iii", $registration_id, $staff_id, $tracking);
    $ins->execute();
    $case_id = (int)$conn->insert_id;
    $ins->close();
    $case = ['id' => $case_id, 'status' => 'Testing', 'tracking_interval_months' => $tracking];
}
$case_id = (int)$case['id'];
$msg = '';
$err = '';
$generated_running_assessment_url = '';

if (!function_exists('biomech_build_running_assessment_url')) {
    function biomech_build_running_assessment_url(string $token): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $pathPrefix = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/biomech_testing.php'))), '/.');
        $relativePath = ($pathPrefix !== '' ? $pathPrefix : '') . '/ruuning_assessment.php';
        $query = '?token=' . urlencode($token);

        if ($host !== '') {
            return $scheme . '://' . $host . $relativePath . $query;
        }

        return $relativePath . $query;
    }
}

function biomech_external_upload_tests(): array
{
    return [
        'Balance' => [
            'Single Leg Balance Test',
            'Y Balance Test',
            'Star Excursion Balance Test',
        ],
        'Power' => [
            'Countermovement Jump',
            'Squat Jump',
            'Drop Jump',
            'Single Leg Countermovement Jump',
            'Single Leg Squat Jump',
            'Single Leg Drop Jump',
        ],
        'Strength' => [
            'Handheld Dynamometer',
            'Isokinetic Dynamometer',
        ],
        'Movement Analysis' => [
            'Movement Analysis',
        ],
    ];
}

function biomech_external_upload_flat_tests(): array
{
    $out = [];
    foreach (biomech_external_upload_tests() as $tests) {
        foreach ($tests as $test) {
            $out[] = $test;
        }
    }
    return $out;
}

function biomech_external_upload_public_href(string $path): string
{
    $path = trim(str_replace('\\', '/', $path));
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $path = ltrim($path, '/');
    $dir = dirname($_SERVER['SCRIPT_NAME'] ?? '/biomech_testing.php');
    $dir = rtrim(str_replace('\\', '/', (string)$dir), '/');
    return ($dir === '' || $dir === '.') ? '/' . $path : $dir . '/' . $path;
}

function biomech_external_upload_delete_file(string $relative_path): void
{
    $relative_path = ltrim(str_replace('\\', '/', trim($relative_path)), '/');
    if ($relative_path === '' || strpos($relative_path, 'uploads/biomech_external/') !== 0) {
        return;
    }
    $base = realpath(__DIR__ . '/uploads/biomech_external');
    $target = realpath(__DIR__ . '/' . $relative_path);
    if ($base && $target && strpos($target, $base) === 0 && is_file($target)) {
        @unlink($target);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_testing_data'])) {
    $selected = isset($_POST['selected_tests']) && is_array($_POST['selected_tests']) ? array_map('intval', $_POST['selected_tests']) : [];
    $validation_errors = [];
    $catalog_map = [];
    if (!empty($selected)) {
        $ids = implode(',', array_map('intval', $selected));
        $cq = $conn->query("SELECT * FROM biomech_test_catalog WHERE id IN ($ids)");
        while ($cq && ($row = $cq->fetch_assoc())) {
            $catalog_map[(int)$row['id']] = $row;
        }
    }
    foreach ($selected as $tid) {
        if ($tid <= 0) {
            continue;
        }
        $meta = $catalog_map[$tid] ?? null;
        if (!$meta) {
            continue;
        }
        $t1 = trim((string)($_POST['trial_1'][$tid] ?? ''));
        $t2 = trim((string)($_POST['trial_2'][$tid] ?? ''));
        $t3 = trim((string)($_POST['trial_3'][$tid] ?? ''));
        $t4 = trim((string)($_POST['trial_4'][$tid] ?? ''));
        $t5 = trim((string)($_POST['trial_5'][$tid] ?? ''));
        $fp = trim((string)($_POST['file_path'][$tid] ?? ''));
        $nt = trim((string)($_POST['notes'][$tid] ?? ''));
        $unit = (string)($meta['unit'] ?? '');
        $aggregation = (string)($meta['aggregation'] ?? 'NONE');
        $default_aggregation_method = (string)($meta['aggregation_method'] ?? biomech_default_aggregation_method((string)$meta['category'], (string)($meta['parameter_group'] ?? ''), $aggregation));
        $posted_aggregation_method = strtolower(trim((string)($_POST['aggregation_method'][$tid] ?? $default_aggregation_method)));
        $aggregation_method = in_array($posted_aggregation_method, ['mean', 'median', 'max', 'min'], true) ? $posted_aggregation_method : $default_aggregation_method;
        $trial_count = (int)($_POST['trial_count'][$tid] ?? ($meta['trial_count'] ?? 3));
        $trial_count = max(1, min(5, $trial_count));
        if ((string)$meta['data_type'] !== 'Multiple Trials') {
            $trial_count = 1;
        }
        $source_type = $fp !== '' ? 'external' : (trim((string)($_POST['source_type'][$tid] ?? 'manual')) === 'external' ? 'external' : 'manual');
        $file_reference = trim((string)($_POST['source_file_reference'][$tid] ?? $fp));
        $trials = array_slice([$t1, $t2, $t3, $t4, $t5], 0, $trial_count);
        $min_value = ($meta['min_value'] !== null && $meta['min_value'] !== '') ? (float)$meta['min_value'] : null;
        $max_value = ($meta['max_value'] !== null && $meta['max_value'] !== '') ? (float)$meta['max_value'] : null;
        if ((int)($meta['required'] ?? 0) === 1 && trim(implode('', $trials)) === '') {
            $validation_errors[] = (string)$meta['test_name'] . ' is required.';
            continue;
        }
        if ($unit !== '' || $min_value !== null || $max_value !== null) {
            foreach ($trials as $trial_value) {
                $trial_value = trim((string)$trial_value);
                if ($trial_value === '') {
                    continue;
                }
                if (!is_numeric($trial_value)) {
                    $validation_errors[] = (string)$meta['test_name'] . ' must be numeric' . ($unit !== '' ? ' (' . $unit . ')' : '') . '.';
                    continue 2;
                }
                $numeric_value = (float)$trial_value;
                if (($min_value !== null && $numeric_value < $min_value) || ($max_value !== null && $numeric_value > $max_value)) {
                    $validation_errors[] = (string)$meta['test_name'] . ' must be between ' . (string)$min_value . ' and ' . (string)$max_value . ($unit !== '' ? ' ' . $unit : '') . '.';
                    continue 2;
                }
            }
        }
        $final_value = biomech_calculate_final_value($trials, $aggregation_method);
        $structured_trials = [];
        foreach ($trials as $idx => $trial_value) {
            $structured_trials[] = [
                'trial_number' => ((string)$meta['data_type'] === 'Multiple Trials') ? ($idx + 1) : null,
                'value' => $trial_value,
            ];
        }
        $structured_payload = json_encode([
            'assessment_id' => $case_id,
            'category' => (string)$meta['category'],
            'test_name' => (string)$meta['test_name'],
            'parameter' => (string)$meta['test_name'],
            'unit' => $unit,
            'aggregation_method' => $aggregation_method,
            'trial_count' => $trial_count,
            'final_value' => $final_value,
            'source_type' => $source_type,
            'file_reference' => $file_reference,
            'trials' => $structured_trials,
        ], JSON_UNESCAPED_UNICODE);
        $up = $conn->prepare("INSERT INTO biomech_session_data (case_id, test_catalog_id, trial_1_value, trial_2_value, trial_3_value, trial_4_value, trial_5_value, file_path, notes, unit, aggregation, aggregation_method, trial_count, final_value, source_type, source_file_reference, structured_payload) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE trial_1_value=VALUES(trial_1_value), trial_2_value=VALUES(trial_2_value), trial_3_value=VALUES(trial_3_value), trial_4_value=VALUES(trial_4_value), trial_5_value=VALUES(trial_5_value), file_path=VALUES(file_path), notes=VALUES(notes), unit=VALUES(unit), aggregation=VALUES(aggregation), aggregation_method=VALUES(aggregation_method), trial_count=VALUES(trial_count), final_value=VALUES(final_value), source_type=VALUES(source_type), source_file_reference=VALUES(source_file_reference), structured_payload=VALUES(structured_payload)");
        $up->bind_param("iissssssssssissss", $case_id, $tid, $t1, $t2, $t3, $t4, $t5, $fp, $nt, $unit, $aggregation, $aggregation_method, $trial_count, $final_value, $source_type, $file_reference, $structured_payload);
        $up->execute();
        $up->close();
        biomech_replace_assessment_values($conn, $case_id, $meta, $trials, $final_value, $source_type, $file_reference, $aggregation_method);
    }
    if (!empty($validation_errors)) {
        $err = implode(' ', array_slice($validation_errors, 0, 5));
        if (count($validation_errors) > 5) {
            $err .= ' More validation issues remain.';
        }
        $msg = 'Valid entries were saved. Please correct the highlighted validation issues.';
    } else {
        $msg = 'Testing data saved.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['move_to_analysis'])) {
    $u = $conn->prepare("UPDATE biomech_cases SET status='Analysis' WHERE id=?");
    $u->bind_param("i", $case_id);
    $u->execute();
    $u->close();
    $conn->close();
    header("Location: biomech_analysis.php?case_id=" . $case_id);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_external_upload'])) {
    $allowed_external_tests = biomech_external_upload_flat_tests();
    $selected_external_tests = isset($_POST['selected_external_tests']) && is_array($_POST['selected_external_tests'])
        ? array_values(array_unique(array_map('trim', array_map('strval', $_POST['selected_external_tests']))))
        : [];

    if (empty($selected_external_tests) && trim((string)($_POST['external_test_name'] ?? '')) !== '') {
        $selected_external_tests = [trim((string)$_POST['external_test_name'])];
    }

    $saved_upload_count = 0;
    $external_errors = [];

    foreach ($selected_external_tests as $external_test_name) {
        if ($external_test_name === '' || !in_array($external_test_name, $allowed_external_tests, true)) {
            $external_errors[] = 'Please select a valid test.';
            continue;
        }

        $upload_file = null;
        if (isset($_FILES['external_upload_files']) && is_array($_FILES['external_upload_files']['name'] ?? null)) {
            $upload_file = [
                'name' => $_FILES['external_upload_files']['name'][$external_test_name] ?? '',
                'type' => $_FILES['external_upload_files']['type'][$external_test_name] ?? '',
                'tmp_name' => $_FILES['external_upload_files']['tmp_name'][$external_test_name] ?? '',
                'error' => $_FILES['external_upload_files']['error'][$external_test_name] ?? UPLOAD_ERR_NO_FILE,
                'size' => $_FILES['external_upload_files']['size'][$external_test_name] ?? 0,
            ];
        } elseif (isset($_FILES['external_upload_file'])) {
            $upload_file = $_FILES['external_upload_file'];
        }

        if (!$upload_file || (int)($upload_file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $external_errors[] = 'Please select a file for ' . $external_test_name . '.';
            continue;
        }
        if ((int)($upload_file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $external_errors[] = 'File upload failed for ' . $external_test_name . '.';
            continue;
        }

        $ext = strtolower(pathinfo((string)$upload_file['name'], PATHINFO_EXTENSION));
        $allowed_ext = ['pdf', 'csv', 'xlsx', 'jpg', 'jpeg', 'png'];
        if (!in_array($ext, $allowed_ext, true)) {
            $external_errors[] = 'Unsupported file format for ' . $external_test_name . '. Upload PDF, CSV, XLSX, JPG, or PNG.';
        } else {
            $dir = __DIR__ . '/uploads/biomech_external/' . date('Y') . '/' . date('m');
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                $external_errors[] = 'Could not create upload directory.';
            } else {
                $safe_name = preg_replace('/[^A-Za-z0-9_.-]/', '_', pathinfo((string)$upload_file['name'], PATHINFO_FILENAME));
                $safe_name = trim((string)$safe_name, '._');
                if ($safe_name === '') {
                    $safe_name = 'external_test_data';
                }
                $file_name = 'assessment_' . $case_id . '_' . substr(sha1($external_test_name . microtime(true)), 0, 10) . '_' . $safe_name . '.' . $ext;
                $target = $dir . '/' . $file_name;
                if (!move_uploaded_file((string)$upload_file['tmp_name'], $target)) {
                    $external_errors[] = 'Could not save uploaded file for ' . $external_test_name . '.';
                } else {
                    $rel = 'uploads/biomech_external/' . date('Y') . '/' . date('m') . '/' . $file_name;
                    $old_path = '';
                    $old = $conn->prepare("SELECT file_path FROM biomech_external_uploads WHERE assessment_id = ? AND test_name = ? LIMIT 1");
                    if ($old) {
                        $old->bind_param("is", $case_id, $external_test_name);
                        $old->execute();
                        $old_row = $old->get_result()->fetch_assoc();
                        $old_path = (string)($old_row['file_path'] ?? '');
                        $old->close();
                    }

                    $source_type = 'external_upload';
                    $original_name = (string)$upload_file['name'];
                    $up = $conn->prepare("INSERT INTO biomech_external_uploads (assessment_id, test_name, file_path, file_reference, original_file_name, source_type, uploaded_at) VALUES (?, ?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE file_path=VALUES(file_path), file_reference=VALUES(file_reference), original_file_name=VALUES(original_file_name), source_type=VALUES(source_type), uploaded_at=NOW(), updated_at=NOW()");
                    if ($up) {
                        $up->bind_param("isssss", $case_id, $external_test_name, $rel, $rel, $original_name, $source_type);
                        if ($up->execute()) {
                            if ($old_path !== '' && $old_path !== $rel) {
                                biomech_external_upload_delete_file($old_path);
                            }
                            $saved_upload_count++;
                        } else {
                            $external_errors[] = 'Could not save upload record for ' . $external_test_name . '.';
                            biomech_external_upload_delete_file($rel);
                        }
                        $up->close();
                    } else {
                        $external_errors[] = 'Could not prepare upload record for ' . $external_test_name . '.';
                        biomech_external_upload_delete_file($rel);
                    }
                }
            }
        }
    }

    if ($saved_upload_count > 0) {
        $msg = 'File uploaded successfully';
    }
    if (!empty($external_errors)) {
        $err = implode(' ', array_slice($external_errors, 0, 4));
        if (count($external_errors) > 4) {
            $err .= ' More upload issues remain.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_external_upload'])) {
    $upload_id = (int)($_POST['external_upload_id'] ?? 0);
    if ($upload_id > 0) {
        $existing_path = '';
        $sel = $conn->prepare("SELECT file_path FROM biomech_external_uploads WHERE id = ? AND assessment_id = ? LIMIT 1");
        if ($sel) {
            $sel->bind_param("ii", $upload_id, $case_id);
            $sel->execute();
            $row = $sel->get_result()->fetch_assoc();
            $existing_path = (string)($row['file_path'] ?? '');
            $sel->close();
        }
        $del = $conn->prepare("DELETE FROM biomech_external_uploads WHERE id = ? AND assessment_id = ?");
        if ($del) {
            $del->bind_param("ii", $upload_id, $case_id);
            if ($del->execute()) {
                biomech_external_upload_delete_file($existing_path);
                $msg = 'External upload deleted.';
            } else {
                $err = 'Could not delete upload.';
            }
            $del->close();
        }
    }
}

  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_running_assessment'])) {
    $to_email = trim((string)($_POST['running_assessment_email'] ?? ($ath['email'] ?? '')));
    if ($to_email === '' || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
      $err = 'Please enter a valid email address to send the running assessment form.';
    } else {
      try {
        if (function_exists('random_bytes')) {
            $token = bin2hex(random_bytes(24));
        } else {
            $token = bin2hex(hash('sha256', uniqid((string)$registration_id, true) . microtime(true), true));
        }
      } catch (\Throwable $e) {
        $token = bin2hex(hash('sha256', uniqid((string)$registration_id, true) . microtime(true), true));
      }
      $assessmentUrl = biomech_build_running_assessment_url($token);
      $generated_running_assessment_url = $assessmentUrl;
      $insReq = $conn->prepare("INSERT INTO biomech_runner_assessments (case_id, registration_id, specialist_id, recipient_email, token) VALUES (?, ?, ?, ?, ?)");
      if ($insReq) {
        try {
          $insReq->bind_param('iiiss', $case_id, $registration_id, $staff_id, $to_email, $token);
          $savedReq = $insReq->execute();
          if (!$savedReq) {
            $err = 'Database error: ' . $insReq->error;
          }
          $insReq->close();
        } catch (\Throwable $e) {
          $savedReq = false;
          $err = 'System error: ' . $e->getMessage();
        }

        if ($savedReq) {
          $athleteName = (string)($ath['full_name'] ?? 'Athlete');
          $safeName = htmlspecialchars($athleteName, ENT_QUOTES, 'UTF-8');
          $safeSpec = htmlspecialchars($spec_name, ENT_QUOTES, 'UTF-8');
          $safeLink = htmlspecialchars($assessmentUrl, ENT_QUOTES, 'UTF-8');
          $subject = 'Running Assessment Form - ILitMySport';
          $body = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#1f2937;line-height:1.5">'
            . '<p>Hello ' . $safeName . ',</p>'
            . '<p>Your biomechanics specialist has requested you to complete your running assessment form.</p>'
            . '<p><a href="' . $safeLink . '" style="display:inline-block;background:#005af5;color:#fff;text-decoration:none;padding:10px 16px;border-radius:8px;font-weight:700">Open Running Assessment Form</a></p>'
            . '<p>If the button does not work, use this link:<br><a href="' . $safeLink . '">' . $safeLink . '</a></p>'
            . '<p>Specialist: ' . $safeSpec . '</p>'
            . '<p style="font-size:12px;color:#64748b">This is an automated message from ILitMySport.</p>'
            . '</div>';

          $mailSent = false;
          $mailHelperPath = __DIR__ . '/includes/send_ilitmysport_mail.php';
          try {
            if (function_exists('send_ilitmysport_mail')) {
              $mailSent = send_ilitmysport_mail($to_email, $subject, $body, 'reports', []);
            } elseif (is_file($mailHelperPath)) {
              require_once $mailHelperPath;
              if (function_exists('send_ilitmysport_mail')) {
                $mailSent = send_ilitmysport_mail($to_email, $subject, $body, 'reports', []);
              }
            }
          } catch (\Throwable $e) {
            $mailSent = false;
          }

          if ($mailSent) {
            $msg = 'Running assessment form link sent to ' . $to_email . '.';
          } else {
            $msg = 'Running assessment form link created for ' . $to_email . '.';
            if ($err === '') {
              $err = 'Email could not be confirmed from the app, but the personal form link is ready below and can be opened or copied.';
            }
          }
        } else {
          if ($err === '') {
            $err = 'Could not save running assessment request.';
          }
        }
      } else {
        $err = 'Could not prepare running assessment request.';
      }
    }
  }

$catalog = [];
$category_order_sql = "FIELD(category,'History & Demographics','Anthropometry','Posture','Mobility & Flexibility','Balance','Power','Strength','Speed','Agility','Endurance','Movement Analysis')";
$cr = $conn->query("SELECT id, category, test_name, data_type, parameter_group, unit, aggregation, aggregation_method, trial_count, min_value, max_value, required FROM biomech_test_catalog ORDER BY $category_order_sql, parameter_group, test_name");
while ($cr && ($r = $cr->fetch_assoc())) {
    $catalog[] = $r;
}
$saved = [];
$sv = $conn->prepare("SELECT * FROM biomech_session_data WHERE case_id = ?");
$sv->bind_param("i", $case_id);
$sv->execute();
$rs = $sv->get_result();
while ($rs && ($r = $rs->fetch_assoc())) {
    $saved[(int)$r['test_catalog_id']] = $r;
}
$sv->close();

$history_cases = [];
$hq = $conn->prepare(
    "SELECT bc.id, bc.status, bc.created_at, bc.updated_at, "
    . "(SELECT COUNT(*) FROM biomech_reports br WHERE br.case_id = bc.id) AS report_count "
    . "FROM biomech_cases bc WHERE bc.athlete_id = ? AND bc.specialist_id = ? "
    . "ORDER BY bc.created_at DESC LIMIT 50"
);
$hq->bind_param("ii", $registration_id, $staff_id);
$hq->execute();
$hr = $hq->get_result();
while ($hr && ($row = $hr->fetch_assoc())) {
    $history_cases[] = $row;
}
$hq->close();

$latest_running_assessment = null;
$latest_running_assessment_url = '';
$ra = $conn->prepare("SELECT id, recipient_email, token, status, sent_at, submitted_at FROM biomech_runner_assessments WHERE case_id = ? AND specialist_id = ? ORDER BY id DESC LIMIT 1");
if ($ra) {
  $ra->bind_param('ii', $case_id, $staff_id);
  $ra->execute();
  $latest_running_assessment = $ra->get_result()->fetch_assoc() ?: null;
  $ra->close();
}
if (!empty($latest_running_assessment['token'])) {
  $latest_running_assessment_url = biomech_build_running_assessment_url((string)$latest_running_assessment['token']);
}

$external_upload_tests = biomech_external_upload_tests();
$external_uploads = [];
$eu = $conn->prepare("SELECT id, test_name, file_path, file_reference, original_file_name, source_type, uploaded_at FROM biomech_external_uploads WHERE assessment_id = ? ORDER BY uploaded_at DESC, id DESC");
if ($eu) {
    $eu->bind_param("i", $case_id);
    $eu->execute();
    $eur = $eu->get_result();
    while ($eur && ($row = $eur->fetch_assoc())) {
        $external_uploads[] = $row;
    }
    $eu->close();
}

$conn->close();

// Root-correct URL for report viewer (avoids ambiguous relative resolution vs uploads)
$biomech_script_dir = dirname($_SERVER['SCRIPT_NAME'] ?? '/biomech_testing.php');
$biomech_script_dir = str_replace('\\', '/', (string)$biomech_script_dir);
$biomech_script_dir = rtrim($biomech_script_dir, '/');
$biomech_view_prefix = ($biomech_script_dir === '' || $biomech_script_dir === '.') ? '' : $biomech_script_dir;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Biomechanics Clinical Workspace</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Outfit', sans-serif; }
    .glass-panel {
      background: rgba(255, 255, 255, 0.9);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      border: 1px solid rgba(255, 255, 255, 0.5);
    }
    .glass-badge {
      background: rgba(255, 255, 255, 0.2);
      backdrop-filter: blur(10px);
      border: 1px solid rgba(255, 255, 255, 0.3);
    }
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-track { background: #f1f5f9; }
    ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
  </style>
</head>
<body class="bg-gradient-to-br from-slate-50 via-blue-50/30 to-slate-100 text-slate-800 min-h-screen">
<div class="max-w-7xl mx-auto p-4 md:p-8">
  <!-- Header Section -->
  <header class="flex justify-between items-center mb-8">
    <div>
      <h1 class="text-3xl font-black text-[#0a192f] tracking-tight">Biomechanics Workspace</h1>
      <p class="text-slate-500 font-medium mt-1 flex items-center gap-2">
        <span class="w-2 h-2 rounded-full bg-blue-500 animate-pulse"></span>
        Testing & Data Collection — Session #<?php echo $case_id; ?>
      </p>
    </div>
    <a href="specialist_dashboard.php#specialist" class="flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-md transition text-slate-600 font-semibold group">
      <span class="group-hover:-translate-x-1 transition-transform">←</span> Back to Dashboard
    </a>
  </header>

  <?php if ($msg !== ''): ?>
    <div class="mb-6 p-4 glass-panel border-emerald-200 rounded-2xl text-emerald-800 flex items-center gap-3 animate-in fade-in slide-in-from-top-4 duration-300">
      <span class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600">✓</span>
      <span class="font-bold"><?php echo htmlspecialchars($msg); ?></span>
    </div>
  <?php endif; ?>

  <?php if ($err !== ''): ?>
    <div class="mb-6 p-4 glass-panel border-rose-200 rounded-2xl text-rose-700 flex items-center gap-3">
      <span class="w-8 h-8 rounded-full bg-rose-100 flex items-center justify-center text-rose-600">!</span>
      <span class="font-bold"><?php echo htmlspecialchars($err); ?></span>
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Reports History Column -->
    <aside class="lg:col-span-3 space-y-6">
      <section class="glass-panel rounded-2xl flex flex-col h-[75vh]">
        <div class="p-5 border-b border-slate-100">
          <h2 class="font-black text-xl text-[#0a192f]">Case History</h2>
          <p class="text-sm text-slate-500 mt-1">Previous assessments for <?php echo htmlspecialchars($ath['full_name'] ?? 'Athlete'); ?></p>
        </div>
        <div class="p-4 overflow-y-auto flex-1 space-y-4">
          <?php if (empty($history_cases)): ?>
            <div class="p-6 text-center">
              <div class="text-4xl mb-3">📁</div>
              <p class="text-sm text-slate-400">No prior cases found.</p>
            </div>
          <?php else: ?>
            <?php foreach ($history_cases as $hc):
                $hid = (int)$hc['id'];
                $st = (string)$hc['status'];
                $is_current = ($hid === $case_id);
                $rc = (int)($hc['report_count'] ?? 0);
                $dt = date('M j, Y', strtotime((string)$hc['created_at']));
                
                $status_color = 'bg-slate-100 text-slate-600';
                if ($st === 'Completed') $status_color = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                elseif ($st === 'Testing') $status_color = 'bg-blue-50 text-blue-700 border-blue-100';
            ?>
              <div class="p-4 rounded-2xl border <?php echo $is_current ? 'border-blue-500 bg-blue-50/30' : 'border-slate-100 bg-white'; ?> transition duration-200">
                <div class="flex items-center justify-between mb-2">
                  <span class="text-[10px] font-black uppercase text-slate-400">#<?php echo $hid; ?></span>
                  <?php if ($is_current): ?>
                    <span class="px-2 py-0.5 rounded-full bg-blue-600 text-[10px] font-bold text-white uppercase tracking-wider">Active</span>
                  <?php else: ?>
                    <span class="px-2 py-0.5 rounded-full <?php echo $status_color; ?> border text-[10px] font-bold uppercase tracking-wider"><?php echo $st; ?></span>
                  <?php endif; ?>
                </div>
                <p class="text-xs font-bold text-[#0a192f] mb-1"><?php echo $dt; ?></p>
                
                <div class="mt-3">
                  <?php if ($st === 'Completed' && $rc > 0):
                      $view_report_href = $biomech_view_prefix . '/biomech_report_view.php?case_id=' . $hid;
                  ?>
                    <a href="<?php echo htmlspecialchars($view_report_href, ENT_QUOTES, 'UTF-8'); ?>" class="w-full inline-block text-center py-2 rounded-xl bg-[#005af5] text-white text-xs font-bold shadow-sm shadow-blue-200 hover:bg-blue-700 transition">View Report</a>
                  <?php elseif ($st === 'Analysis' || $st === 'Interpretation'): ?>
                    <a href="biomech_analysis.php?case_id=<?php echo $hid; ?>" class="w-full inline-block text-center py-2 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition">Open Analysis</a>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    </aside>

    <!-- Main Content Area -->
    <main class="lg:col-span-9 space-y-6">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <section class="glass-panel rounded-3xl overflow-hidden md:col-span-2">
          <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-indigo-50/60 to-transparent flex items-center justify-between gap-4">
            <div>
              <h2 class="text-xl font-bold text-[#0a192f]">Running Assessment Form</h2>
              <p class="text-sm text-slate-500 mt-1">Send to athlete email and track submission status.</p>
            </div>
            <?php if (!empty($latest_running_assessment) && (string)$latest_running_assessment['status'] === 'Submitted'): ?>
              <a href="ruuning_assessment.php?request_id=<?php echo (int)$latest_running_assessment['id']; ?>" class="px-5 py-2.5 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold shadow-sm">View Form</a>
            <?php endif; ?>
          </div>
          <div class="p-6 grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
            <?php if (!empty($latest_running_assessment) && (string)$latest_running_assessment['status'] === 'Submitted'): ?>
              <div class="md:col-span-2 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 flex items-center justify-between gap-3">
                <div>
                  <p class="text-sm font-bold text-emerald-800">Assessment submitted by athlete</p>
                  <p class="text-xs text-emerald-700 mt-1">Use View Form to review submitted responses.</p>
                </div>
                <a href="ruuning_assessment.php?request_id=<?php echo (int)$latest_running_assessment['id']; ?>" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black">View Form</a>
              </div>
            <?php else: ?>
              <form method="post" class="md:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
                <div class="sm:col-span-2">
                  <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Send assessment to email</label>
                  <input type="email" name="running_assessment_email" value="<?php echo htmlspecialchars((string)($ath['email'] ?? ($latest_running_assessment['recipient_email'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded-2xl border-slate-200 bg-white px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition outline-none" placeholder="athlete@email.com" required>
                </div>
                <button type="submit" name="send_running_assessment" value="1" class="px-5 py-3 rounded-2xl bg-[#005af5] hover:bg-blue-700 text-white text-sm font-black shadow-sm">Send Form</button>
              </form>
            <?php endif; ?>
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600">
              <p><span class="font-bold text-slate-700">Status:</span> <?php echo htmlspecialchars((string)($latest_running_assessment['status'] ?? 'Not sent')); ?></p>
              <p class="mt-1"><span class="font-bold text-slate-700">Sent:</span> <?php echo !empty($latest_running_assessment['sent_at']) ? htmlspecialchars((string)$latest_running_assessment['sent_at']) : '—'; ?></p>
              <p class="mt-1"><span class="font-bold text-slate-700">Submitted:</span> <?php echo !empty($latest_running_assessment['submitted_at']) ? htmlspecialchars((string)$latest_running_assessment['submitted_at']) : '—'; ?></p>
            </div>
            <?php if ($latest_running_assessment_url !== ''): ?>
              <div class="md:col-span-3 rounded-2xl border border-blue-200 bg-blue-50/80 p-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                  <div>
                    <p class="text-sm font-bold text-blue-900">Personal running assessment link</p>
                    <p class="text-xs text-blue-700 mt-1">This link opens the athlete form directly and can be shared if email delivery fails.</p>
                  </div>
                  <div class="flex gap-2">
                    <a href="<?php echo htmlspecialchars($latest_running_assessment_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-black text-center">Open Link</a>
                    <button type="button" class="px-4 py-2 rounded-xl border border-blue-200 bg-white text-blue-700 text-xs font-black" data-copy-running-link="<?php echo htmlspecialchars($latest_running_assessment_url, ENT_QUOTES, 'UTF-8'); ?>">Copy Link</button>
                  </div>
                </div>
                <p class="mt-3 break-all rounded-xl bg-white/80 px-3 py-2 text-[11px] text-slate-700"><?php echo htmlspecialchars($latest_running_assessment_url, ENT_QUOTES, 'UTF-8'); ?></p>
              </div>
            <?php endif; ?>
          </div>
        </section>

        <!-- Test Selection Panel -->
        <section class="glass-panel rounded-3xl overflow-hidden">
          <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-blue-50/50 to-transparent">
            <h2 class="text-xl font-bold text-[#0a192f] flex items-center gap-2">
              🧪 Test Selector
            </h2>
            <p class="text-sm text-slate-500 mt-1">Choose standardized tests from the catalog</p>
          </div>
          <div class="p-6 space-y-4">
            <div class="relative">
              <select id="categorySelect" class="w-full rounded-2xl border-slate-200 bg-white/50 px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition outline-none appearance-none">
                <option value="">— Select Category —</option>
              </select>
              <div class="absolute right-4 top-1/2 -translate-y-1/2 pointer-events-none text-slate-400">▼</div>
            </div>
            <div id="testsWrap" class="space-y-2 max-h-[50vh] overflow-y-auto pr-2">
              <div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl">
                <p class="text-sm text-slate-400">Select a category above to load tests</p>
              </div>
            </div>
          </div>
        </section>

        <!-- Data Entry Stats/Quick Info -->
        <section class="glass-panel rounded-3xl p-6 bg-[#005af5] text-white overflow-hidden relative group">
          <div class="relative z-10 h-full flex flex-col justify-between">
            <div>
              <h2 class="text-2xl font-black mb-1">Session Data</h2>
              <p class="text-blue-100 text-sm opacity-80">Capture high-fidelity trial results</p>
            </div>
            <div class="mt-8 flex items-end justify-between">
              <div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-200 mb-1">Active Trials</p>
                <div class="flex items-baseline gap-2">
                  <span id="activeTestsCounter" class="text-5xl font-black italic">0</span>
                  <span class="text-blue-200 font-medium italic">Tests</span>
                </div>
              </div>
              <div class="w-16 h-16 rounded-full bg-white/20 flex items-center justify-center text-3xl">📊</div>
            </div>
          </div>
          <!-- Decorative element -->
          <div class="absolute -right-10 -bottom-10 w-48 h-48 bg-white/10 rounded-full blur-3xl group-hover:scale-110 transition duration-700"></div>
        </section>
      </div>

      <!-- External Test Upload Panel -->
      <section class="glass-panel rounded-3xl overflow-hidden shadow-lg shadow-blue-900/5">
        <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-cyan-50/60 to-transparent">
          <h2 class="text-xl font-bold text-[#0a192f]">Upload External Test Data</h2>
        </div>
        <div class="p-6 space-y-6">
          <form method="post" enctype="multipart/form-data" class="space-y-5">
            <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
              <div class="lg:col-span-5 space-y-1.5">
                <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Category</label>
                <select id="externalUploadCategory" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none" required>
                  <option value="">Select Category</option>
                  <?php foreach (array_keys($external_upload_tests) as $group_name): ?>
                    <option value="<?php echo htmlspecialchars((string)$group_name, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string)$group_name, ENT_QUOTES, 'UTF-8'); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="lg:col-span-3">
                <label class="inline-flex items-center gap-2 px-4 py-3 rounded-2xl border border-slate-200 bg-white text-sm font-bold text-slate-700 cursor-pointer">
                  <input type="checkbox" id="externalUploadSelectAll" class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500/20" disabled>
                  Select All
                </label>
              </div>
              <div class="lg:col-span-4">
                <button type="submit" name="save_external_upload" value="1" class="w-full px-5 py-3 rounded-2xl bg-[#005af5] hover:bg-blue-700 text-white text-sm font-black shadow-sm">Save Upload</button>
              </div>
            </div>
            <div id="externalUploadTestsWrap" class="space-y-3">
              <div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl">
                <p class="text-sm text-slate-400">Select a category to show tests</p>
              </div>
            </div>
          </form>

          <?php if (!empty($external_uploads)): ?>
            <div class="space-y-3">
              <?php foreach ($external_uploads as $upload):
                  $upload_id = (int)$upload['id'];
                  $file_ref = (string)($upload['file_reference'] ?? $upload['file_path'] ?? '');
                  $file_name = (string)($upload['original_file_name'] ?? basename($file_ref));
                  $file_href = biomech_external_upload_public_href($file_ref);
              ?>
                <div class="rounded-2xl border border-slate-100 bg-white p-4 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                  <div class="min-w-0">
                    <p class="text-sm font-black text-[#0a192f]"><?php echo htmlspecialchars((string)$upload['test_name'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="text-xs text-slate-500 truncate mt-1"><?php echo htmlspecialchars($file_name, ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="text-[10px] text-slate-400 mt-1">Uploaded: <?php echo htmlspecialchars((string)$upload['uploaded_at'], ENT_QUOTES, 'UTF-8'); ?></p>
                  </div>
                  <div class="flex flex-wrap items-center gap-2">
                    <?php if ($file_href !== ''): ?>
                      <a href="<?php echo htmlspecialchars($file_href, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="px-4 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-xs font-black">Open</a>
                    <?php endif; ?>
                    <form method="post" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                      <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
                      <input type="hidden" name="external_test_name" value="<?php echo htmlspecialchars((string)$upload['test_name'], ENT_QUOTES, 'UTF-8'); ?>">
                      <input type="file" name="external_upload_file" class="text-xs max-w-[220px]" accept=".pdf,.csv,.xlsx,.jpg,.jpeg,.png" required>
                      <button type="submit" name="save_external_upload" value="1" class="px-4 py-2 rounded-xl bg-white border border-blue-200 text-blue-700 text-xs font-black">Replace</button>
                    </form>
                    <form method="post" onsubmit="return confirm('Delete this uploaded file?');">
                      <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
                      <input type="hidden" name="external_upload_id" value="<?php echo $upload_id; ?>">
                      <button type="submit" name="delete_external_upload" value="1" class="px-4 py-2 rounded-xl bg-rose-50 border border-rose-100 text-rose-700 text-xs font-black">Delete</button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- Data Entry Matrix Panel -->
      <section class="glass-panel rounded-3xl overflow-hidden shadow-lg shadow-blue-900/5">
        <div class="p-6 border-b border-slate-100 flex justify-between items-center">
          <h2 class="text-xl font-bold text-[#0a192f]">Data Entry Matrix</h2>
          <div class="flex gap-2">
             <span class="px-3 py-1 bg-emerald-50 text-emerald-700 text-[10px] font-bold rounded-full border border-emerald-100">Auto-save Ready</span>
          </div>
        </div>
        <form id="testingForm" method="post" class="p-6">
          <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
          <div id="matrixRows" class="space-y-6">
            <div class="p-12 text-center bg-slate-50 rounded-3xl border-2 border-dashed border-slate-200">
               <div class="text-5xl mb-4 opacity-30">⚡</div>
               <p class="text-slate-500 font-medium">Select tests from the sidebar to populate the matrix</p>
            </div>
          </div>
          <div class="mt-10 flex flex-wrap gap-4 justify-between items-center pt-8 border-t border-slate-100">
            <a href="biomech_export_raw_data.php?case_id=<?php echo (int)$case_id; ?>" class="flex items-center gap-2 px-6 py-3 rounded-2xl bg-white border border-slate-200 text-slate-700 text-sm font-bold shadow-sm hover:shadow-md transition">
              📥 Export to Excel
            </a>
            <div class="flex gap-4">
              <button type="submit" name="save_testing_data" value="1" class="px-8 py-3 rounded-2xl bg-white border-2 border-blue-600 text-blue-600 text-sm font-black hover:bg-blue-50 transition">
                Save Progress
              </button>
              <button type="submit" name="move_to_analysis" value="1" class="px-8 py-3 rounded-2xl bg-[#005af5] text-white text-sm font-black shadow-lg shadow-blue-500/30 hover:bg-blue-700 transition transform hover:-translate-y-0.5 active:translate-y-0">
                Finish Testing →
              </button>
            </div>
          </div>
        </form>
      </section>
    </main>
  </div>
</div>

<script>
const catalog = <?php echo json_encode($catalog, JSON_UNESCAPED_UNICODE); ?>;
const saved = <?php echo json_encode($saved, JSON_UNESCAPED_UNICODE); ?>;
const caseId = <?php echo (int)$case_id; ?>;
const CATEGORY_ORDER = ['History & Demographics','Anthropometry','Posture','Mobility & Flexibility','Balance','Power','Strength','Speed','Agility','Endurance','Movement Analysis'];
const externalUploadTests = <?php echo json_encode($external_upload_tests, JSON_UNESCAPED_UNICODE); ?>;

function escAttr(v) {
  if (v == null) return '';
  return String(v).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');
}
function escHtml(v) {
  if (v == null) return '';
  return String(v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

const catSel = document.getElementById('categorySelect');
const testsWrap = document.getElementById('testsWrap');
const matrixRows = document.getElementById('matrixRows');
const activeTestsCounter = document.getElementById('activeTestsCounter');

const byCat = {};
catalog.filter(t => CATEGORY_ORDER.includes(t.category)).forEach(t=>{ if(!byCat[t.category]) byCat[t.category]=[]; byCat[t.category].push(t); });
CATEGORY_ORDER.forEach(c=>{ if(byCat[c]) { const o=document.createElement('option'); o.value=c; o.textContent=c; catSel.appendChild(o); } });

function cleanNumber(v) {
  const n = parseFloat(String(v || '').replace(/,/g, ''));
  return Number.isFinite(n) ? n : null;
}

function calcFinal(values, aggregation) {
  const nums = values.map(cleanNumber).filter(v => v !== null);
  if (!nums.length) return values.find(v => String(v || '').trim() !== '') || '';
  const method = String(aggregation || '').toLowerCase();
  if (method === 'avg' || method === 'mean') return (nums.reduce((a,b)=>a+b,0) / nums.length).toFixed(3).replace(/\.?0+$/, '');
  if (method === 'median') {
    const sorted = nums.slice().sort((a,b) => a - b);
    const mid = Math.floor(sorted.length / 2);
    return String(sorted.length % 2 ? sorted[mid] : ((sorted[mid - 1] + sorted[mid]) / 2).toFixed(3).replace(/\.?0+$/, ''));
  }
  if (method === 'max') return String(Math.max(...nums));
  if (method === 'min') return String(Math.min(...nums));
  return String(nums[0]);
}

function aggregationLabel(aggregation) {
  const method = String(aggregation || '').toLowerCase();
  if (method === 'avg' || method === 'mean') return 'Mean';
  if (method === 'median') return 'Median';
  if (method === 'max') return 'Max';
  if (method === 'min') return 'Min';
  return 'Single Value';
}

function buildSelector(cat){
  testsWrap.innerHTML='';
  if(!cat) {
    testsWrap.innerHTML = '<div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl"><p class="text-sm text-slate-400">Select a category above</p></div>';
    return;
  }
  (byCat[cat]||[]).forEach(t=>{
    const id='testchk_'+t.id;
    const isSaved = saved[t.id] ? true : false;
    const d=document.createElement('label');
    d.className='flex items-center gap-3 text-sm bg-white rounded-2xl px-4 py-3 border border-slate-100 cursor-pointer hover:border-blue-300 hover:shadow-sm transition';
    d.innerHTML=`<input type="checkbox" id="${id}" ${isSaved?'checked':''} data-test="${escAttr(JSON.stringify(t))}" class="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20 transition"> 
                 <div class="flex-1"><p class="font-bold text-[#0a192f]">${escHtml(t.test_name)}</p><p class="text-[10px] text-slate-400 font-medium uppercase tracking-wider">${escHtml(t.parameter_group || t.data_type)} - ${escHtml(t.data_type)}${t.unit ? ' - ' + escHtml(t.unit) : ''}</p></div>`;
    testsWrap.appendChild(d);
    d.querySelector('input').addEventListener('change', e=>toggleRow(t, e.target.checked));
    if(isSaved) toggleRow(t, true);
  });
}

function rowHtml(t){
  const s = saved[t.id] || {};
  const fp = s.file_path || '';
  const fpLabel = fp.split('/').pop() || 'Click to select file';
  return `<div id="row_${t.id}" class="group rounded-3xl border border-slate-100 bg-white p-6 hover:border-blue-100 hover:shadow-xl hover:shadow-blue-900/5 transition duration-300">
    <input type="hidden" name="selected_tests[]" value="${t.id}">
    <div class="flex items-center justify-between mb-4 pb-4 border-b border-slate-50">
       <div>
         <h3 class="font-black text-lg text-[#0a192f]">${escHtml(t.test_name)}</h3>
         <p class="text-[10px] text-blue-500 font-black uppercase tracking-widest">${escHtml(t.category)}</p>
       </div>
       <div class="w-10 h-10 rounded-full bg-blue-50 flex items-center justify-center text-blue-600 group-hover:rotate-12 transition">📐</div>
    </div>
    
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial 1</label>
        <input name="trial_1[${t.id}]" value="${escAttr(s.trial_1_value||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial 2</label>
        <input name="trial_2[${t.id}]" value="${escAttr(s.trial_2_value||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial 3</label>
        <input name="trial_3[${t.id}]" value="${escAttr(s.trial_3_value||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
    </div>
    
    <div class="mt-6 flex flex-wrap lg:flex-nowrap items-start gap-4">
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Supplementary File</label>
        <div class="flex items-center gap-2 p-1 bg-slate-50 border border-slate-200 rounded-2xl">
          <input type="hidden" name="file_path[${t.id}]" id="fp_${t.id}" value="${escAttr(fp)}">
          <input type="file" id="file_${t.id}" class="hidden" accept=".pdf,.xls,.xlsx,.png,.jpg,.jpeg,.webp">
          <button type="button" class="whitespace-nowrap px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold shadow-sm hover:shadow-md transition" onclick="document.getElementById('file_${t.id}').click()">Upload Files</button>
          <span id="file_label_${t.id}" class="text-[10px] text-slate-500 truncate px-2">${escHtml(fpLabel)}</span>
        </div>
      </div>
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Clinical Observations</label>
        <textarea name="notes[${t.id}]" rows="1" placeholder="Add specific notes for this test..." class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-medium focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none resize-none">${escHtml(s.notes||'')}</textarea>
      </div>
    </div>
  </div>`;
}

function rowHtmlDynamic(t){
  const s = saved[t.id] || {};
  const fp = s.file_path || '';
  const fpLabel = fp.split('/').pop() || 'Click to select file';
  const isMulti = t.data_type === 'Multiple Trials';
  const isFileOnly = t.data_type === 'File Upload';
  const aggregation = s.aggregation_method || t.aggregation_method || 'mean';
  const unit = t.unit || '';
  const savedTrialCount = parseInt(s.trial_count || t.trial_count || 3, 10);
  const trialCount = isMulti ? Math.max(1, Math.min(5, savedTrialCount || 3)) : 1;
  const savedValues = [s.trial_1_value || '', s.trial_2_value || '', s.trial_3_value || '', s.trial_4_value || '', s.trial_5_value || ''];
  const finalValue = s.final_value || calcFinal(savedValues.slice(0, trialCount), aggregation);
  const min = t.min_value !== null && t.min_value !== undefined ? `min="${escAttr(t.min_value)}"` : '';
  const max = t.max_value !== null && t.max_value !== undefined ? `max="${escAttr(t.max_value)}"` : '';
  const numericType = unit && unit !== 'RPE' ? 'number' : 'text';
  const inputMode = numericType === 'number' ? 'decimal' : 'text';
  const trialInputs = isMulti ? `
    <div class="mb-4 flex flex-wrap items-end gap-3">
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial Count</label>
        <input type="number" min="1" max="5" name="trial_count[${t.id}]" id="trial_count_${t.id}" value="${trialCount}" data-trial-count="${t.id}" class="w-24 rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Aggregation Method</label>
        <select name="aggregation_method[${t.id}]" id="aggregation_${t.id}" data-aggregation-select="${t.id}" class="rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
          ${['mean','median','max','min'].map(method => `<option value="${method}" ${method === aggregation ? 'selected' : ''}>${method}</option>`).join('')}
        </select>
      </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
      ${[1,2,3,4,5].map(i => `<div class="space-y-1.5" data-trial-slot="${t.id}" data-trial-index="${i}" ${i > trialCount ? 'style="display:none"' : ''}>
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial ${i}${unit ? ' (' + escHtml(unit) + ')' : ''}</label>
        <input type="${numericType}" inputmode="${inputMode}" step="any" ${min} ${max} data-trial-input="${t.id}" name="trial_${i}[${t.id}]" value="${escAttr(s['trial_' + i + '_value']||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>`).join('')}
    </div>` : `
    <div class="grid grid-cols-1 gap-4">
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">${isFileOnly ? 'Observation / Summary' : 'Value'}${unit ? ' (' + escHtml(unit) + ')' : ''}</label>
        ${isFileOnly ? `<textarea data-trial-input="${t.id}" name="trial_1[${t.id}]" rows="3" placeholder="Add observational input or paste extracted text..." class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none resize-none">${escHtml(s.trial_1_value||'')}</textarea>` : `<input type="${numericType}" inputmode="${inputMode}" step="any" ${min} ${max} data-trial-input="${t.id}" name="trial_1[${t.id}]" value="${escAttr(s.trial_1_value||'')}" placeholder="${unit ? 'Enter ' + escAttr(unit) : 'Enter value'}" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">`}
        <input type="hidden" name="trial_count[${t.id}]" value="1">
        <input type="hidden" name="aggregation_method[${t.id}]" value="${escAttr(aggregation)}">
        <input type="hidden" name="trial_2[${t.id}]" value="">
        <input type="hidden" name="trial_3[${t.id}]" value="">
        <input type="hidden" name="trial_4[${t.id}]" value="">
        <input type="hidden" name="trial_5[${t.id}]" value="">
      </div>
    </div>`;
  return `<div id="row_${t.id}" class="group rounded-3xl border border-slate-100 bg-white p-6 hover:border-blue-100 hover:shadow-xl hover:shadow-blue-900/5 transition duration-300">
    <input type="hidden" name="selected_tests[]" value="${t.id}">
    <input type="hidden" name="source_type[${t.id}]" id="source_${t.id}" value="${escAttr(s.source_type || (fp ? 'external' : 'manual'))}">
    <input type="hidden" name="source_file_reference[${t.id}]" id="source_file_${t.id}" value="${escAttr(s.source_file_reference || fp)}">
    <div class="flex items-center justify-between gap-4 mb-4 pb-4 border-b border-slate-50">
       <div>
         <h3 class="font-black text-lg text-[#0a192f]">${escHtml(t.test_name)}</h3>
         <p class="text-[10px] text-blue-500 font-black uppercase tracking-widest">${escHtml(t.category)}${t.parameter_group ? ' / ' + escHtml(t.parameter_group) : ''}</p>
       </div>
       <div class="text-right min-w-[120px]">
         <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">${aggregationLabel(aggregation)}</p>
         <p class="text-lg font-black text-[#0a192f]"><span id="final_${t.id}">${escHtml(finalValue)}</span>${unit ? ' <span class="text-xs text-slate-400">' + escHtml(unit) + '</span>' : ''}</p>
       </div>
    </div>
    ${trialInputs}
    <div class="mt-6 flex flex-wrap lg:flex-nowrap items-start gap-4">
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">External Software File</label>
        <div class="flex items-center gap-2 p-1 bg-slate-50 border border-slate-200 rounded-2xl">
          <input type="hidden" name="file_path[${t.id}]" id="fp_${t.id}" value="${escAttr(fp)}">
          <input type="file" id="file_${t.id}" class="hidden" accept=".pdf,.xls,.xlsx,.png,.jpg,.jpeg,.webp">
          <button type="button" class="whitespace-nowrap px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold shadow-sm hover:shadow-md transition" onclick="document.getElementById('file_${t.id}').click()">Upload</button>
          <span id="file_label_${t.id}" class="text-[10px] text-slate-500 truncate px-2">${escHtml(fpLabel)}</span>
        </div>
        <p id="extract_status_${t.id}" class="text-[10px] text-slate-400 ml-1">${s.source_type === 'external' ? 'External source linked' : 'Manual entry'}</p>
      </div>
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Notes</label>
        <textarea name="notes[${t.id}]" rows="1" placeholder="Add clinical notes..." class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-medium focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none resize-none">${escHtml(s.notes||'')}</textarea>
      </div>
    </div>
  </div>`;
}

let activeRowsCount = 0;
function updateCounter(){
    activeTestsCounter.textContent = activeRowsCount;
}

function toggleRow(t, on){ 
    const id='row_'+t.id; 
    const ex=document.getElementById(id); 
    if(on && !ex){ 
        if(activeRowsCount === 0) matrixRows.innerHTML = '';
        matrixRows.insertAdjacentHTML('beforeend', rowHtmlDynamic(t)); 
        bindUpload(t.id);
        bindCalculation(t);
        activeRowsCount++;
    } if(!on && ex){ 
        ex.remove(); 
        activeRowsCount--;
        if(activeRowsCount === 0) {
            matrixRows.innerHTML = '<div class="p-12 text-center bg-slate-50 rounded-3xl border-2 border-dashed border-slate-200"><div class="text-5xl mb-4 opacity-30">⚡</div><p class="text-slate-500 font-medium">Select tests from the sidebar to populate the matrix</p></div>';
        }
    } 
    updateCounter();
}

function bindCalculation(t) {
  const inputs = Array.from(document.querySelectorAll(`[data-trial-input="${t.id}"]`));
  const finalEl = document.getElementById('final_' + t.id);
  const countInput = document.getElementById('trial_count_' + t.id);
  const aggregationSelect = document.getElementById('aggregation_' + t.id);
  const update = () => {
    if (!finalEl) return;
    const trialCount = countInput ? Math.max(1, Math.min(5, parseInt(countInput.value || '3', 10) || 3)) : inputs.length;
    if (countInput) countInput.value = String(trialCount);
    document.querySelectorAll(`[data-trial-slot="${t.id}"]`).forEach(slot => {
      const idx = parseInt(slot.getAttribute('data-trial-index') || '1', 10);
      slot.style.display = idx <= trialCount ? '' : 'none';
    });
    const method = aggregationSelect ? aggregationSelect.value : (t.aggregation_method || 'mean');
    finalEl.textContent = calcFinal(inputs.slice(0, trialCount).map(input => input.value), method);
  };
  inputs.forEach(input => input.addEventListener('input', update));
  if (countInput) countInput.addEventListener('input', update);
  if (aggregationSelect) aggregationSelect.addEventListener('change', update);
  update();
}

function bindUpload(testId){
  const input = document.getElementById('file_'+testId); if(!input) return;
  input.addEventListener('change', ()=>{
    if(!input.files || !input.files[0]) return;
    const btn = input.nextElementSibling;
    const originalText = btn.textContent;
    btn.textContent = 'Uploading...';
    btn.disabled = true;

    const fd = new FormData(); fd.append('case_id', String(caseId)); fd.append('test_catalog_id', String(testId)); fd.append('upload_file', input.files[0]);
    fetch('biomech_upload.php',{method:'POST', body:fd}).then(r=>r.json()).then(d=>{
      btn.textContent = originalText;
      btn.disabled = false;
      if(!d.ok){ alert(d.message||'Upload failed'); return; }
      document.getElementById('fp_'+testId).value = d.file_path || '';
      const source = document.getElementById('source_'+testId);
      const sourceFile = document.getElementById('source_file_'+testId);
      if (source) source.value = 'external';
      if (sourceFile) sourceFile.value = d.file_path || '';
      document.getElementById('file_label_'+testId).textContent = d.file_path.split('/').pop() || 'Uploaded';
      const status = document.getElementById('extract_status_'+testId);
      const extracted = d.extracted_values || {};
      const values = Object.values(extracted).filter(v => String(v || '').trim() !== '');
      const trialInputs = Array.from(document.querySelectorAll(`[data-trial-input="${testId}"]`));
      if (values.length && trialInputs.length) {
        const countInput = document.getElementById('trial_count_' + testId);
        if (countInput) {
          const currentCount = parseInt(countInput.value || '3', 10) || 3;
          countInput.value = String(Math.max(currentCount, Math.min(5, values.length)));
        }
        trialInputs.forEach((el, idx) => {
          if (values[idx] !== undefined) el.value = values[idx];
        });
        trialInputs[0].dispatchEvent(new Event('input'));
        if (status) status.textContent = 'Extracted values auto-filled from upload';
      } else if (status) {
        status.textContent = d.extraction_message || 'File linked; no values detected for auto-fill';
      }
    }).catch(()=>{
        btn.textContent = originalText;
        btn.disabled = false;
        alert('Upload failed');
    });
  }, {once:true});
}

catSel.addEventListener('change', ()=>buildSelector(catSel.value));

const externalUploadCategory = document.getElementById('externalUploadCategory');
const externalUploadTestsWrap = document.getElementById('externalUploadTestsWrap');
const externalUploadSelectAll = document.getElementById('externalUploadSelectAll');

function renderExternalUploadTests(category) {
  if (!externalUploadTestsWrap) return;
  const tests = externalUploadTests[category] || [];
  externalUploadTestsWrap.innerHTML = '';
  if (externalUploadSelectAll) {
    externalUploadSelectAll.checked = false;
    externalUploadSelectAll.disabled = tests.length === 0;
  }
  if (!tests.length) {
    externalUploadTestsWrap.innerHTML = '<div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl"><p class="text-sm text-slate-400">Select a category to show tests</p></div>';
    return;
  }

  tests.forEach((testName, index) => {
    const row = document.createElement('div');
    row.className = 'rounded-2xl border border-slate-100 bg-white p-4 grid grid-cols-1 lg:grid-cols-12 gap-3 items-center';
    row.innerHTML = `
      <label class="lg:col-span-5 flex items-center gap-3 cursor-pointer">
        <input type="checkbox" name="selected_external_tests[]" value="${escAttr(testName)}" data-external-test-checkbox class="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20">
        <span class="text-sm font-black text-[#0a192f]">${escHtml(testName)}</span>
      </label>
      <div class="lg:col-span-7">
        <div class="flex items-center gap-2 p-1 bg-slate-50 border border-slate-200 rounded-2xl">
          <input type="file" id="externalUploadFile_${index}" name="external_upload_files[${escAttr(testName)}]" class="hidden" accept=".pdf,.csv,.xlsx,.jpg,.jpeg,.png" data-external-file-input>
          <button type="button" class="whitespace-nowrap px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold shadow-sm hover:shadow-md transition" data-external-file-button>Select File</button>
          <span class="text-xs text-slate-500 truncate px-2" data-external-file-name>No file selected</span>
        </div>
      </div>`;
    const checkbox = row.querySelector('[data-external-test-checkbox]');
    const fileInput = row.querySelector('[data-external-file-input]');
    const fileButton = row.querySelector('[data-external-file-button]');
    const fileName = row.querySelector('[data-external-file-name]');
    fileButton.addEventListener('click', () => {
      checkbox.checked = true;
      fileInput.click();
    });
    fileInput.addEventListener('change', () => {
      if (fileInput.files && fileInput.files[0]) {
        checkbox.checked = true;
        fileName.textContent = fileInput.files[0].name;
      } else {
        fileName.textContent = 'No file selected';
      }
      syncExternalUploadSelectAll();
    });
    checkbox.addEventListener('change', () => {
      if (!checkbox.checked) {
        fileInput.value = '';
        fileName.textContent = 'No file selected';
      }
      syncExternalUploadSelectAll();
    });
    externalUploadTestsWrap.appendChild(row);
  });
}

function syncExternalUploadSelectAll() {
  if (!externalUploadSelectAll || !externalUploadTestsWrap) return;
  const boxes = Array.from(externalUploadTestsWrap.querySelectorAll('[data-external-test-checkbox]'));
  externalUploadSelectAll.checked = boxes.length > 0 && boxes.every(box => box.checked);
}

if (externalUploadCategory && externalUploadTestsWrap) {
  externalUploadCategory.addEventListener('change', () => {
    renderExternalUploadTests(externalUploadCategory.value);
  });
}

if (externalUploadSelectAll && externalUploadTestsWrap) {
  externalUploadSelectAll.addEventListener('change', () => {
    const boxes = Array.from(externalUploadTestsWrap.querySelectorAll('[data-external-test-checkbox]'));
    boxes.forEach(box => {
      box.checked = externalUploadSelectAll.checked;
      if (!box.checked) {
        const row = box.closest('.rounded-2xl');
        const fileInput = row ? row.querySelector('[data-external-file-input]') : null;
        const fileName = row ? row.querySelector('[data-external-file-name]') : null;
        if (fileInput) fileInput.value = '';
        if (fileName) fileName.textContent = 'No file selected';
      }
    });
  });
}

document.querySelectorAll('[data-copy-running-link]').forEach((button) => {
  button.addEventListener('click', async () => {
    const link = button.getAttribute('data-copy-running-link') || '';
    if (!link) return;

    try {
      await navigator.clipboard.writeText(link);
      const originalText = button.textContent;
      button.textContent = 'Copied';
      setTimeout(() => {
        button.textContent = originalText;
      }, 1500);
    } catch (error) {
      window.prompt('Copy this running assessment link:', link);
    }
  });
});
</script>
</body></html>

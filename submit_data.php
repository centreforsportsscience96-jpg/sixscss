<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: register.html');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Location: register.html?error=1');
    exit;
}

// --- 1. CAPTURE BASIC DATA ---
$full_name = $_POST['fullName'] ?? '';
$dob = $_POST['dob'] ?? '';
$gender = $_POST['gender'] ?? '';
$phone = $_POST['phone'] ?? '';
$email = $_POST['email'] ?? '';
$address = $_POST['address'] ?? '';
$city = $_POST['city'] ?? '';
$state = $_POST['state'] ?? '';
$postal_code = $_POST['postalCode'] ?? '';
$category = $_POST['category'] ?? '';

$sport_type = $_POST['sportType'] ?? '';
if ($sport_type === 'Other') { $sport_type = $_POST['otherSport'] ?? 'Other'; }

$visit_purpose = $_POST['purpose'] ?? ($_POST['visitorPurpose'] ?? '');
if ($visit_purpose === 'Other') {
    $visit_purpose = $_POST['otherPurpose'] ?? ($_POST['otherVisitorPurpose'] ?? 'Other');
}

$college = $_POST['college'] ?? '';
if ($college === 'Other') { $college = $_POST['otherCollege'] ?? 'Other'; }

$course_type = $_POST['courseType'] ?? '';
$degree_year = $_POST['degreeYear'] ?? '';
$specialization = trim($_POST['specialization'] ?? '');
$degree_completion_date = !empty($_POST['degreeCompletionDate']) ? trim($_POST['degreeCompletionDate']) : null;
$coord_name = $_POST['coordinatorName'] ?? '';
$coord_phone = $_POST['coordinatorPhone'] ?? '';
$coord_email = $_POST['coordinatorEmail'] ?? '';
$strong_area_1 = $_POST['strongArea1'] ?? '';
$strong_area_2 = $_POST['strongArea2'] ?? '';
$strong_area_3 = $_POST['strongArea3'] ?? '';
$referred_by = $_POST['referredBy'] ?? '';
$coach_name = $_POST['coachName'] ?? '';
$coach_phone = $_POST['coachPhone'] ?? '';
$coach_email = $_POST['coachEmail'] ?? '';
$payment_mode = $_POST['paymentMode'] ?? '';
$utr_no = $_POST['utrNo'] ?? '';

$level = trim($_POST['level'] ?? '');
$current_role = trim($_POST['currentRole'] ?? '');
$dominant_side = trim($_POST['dominantSide'] ?? '');
$how_know_css = trim($_POST['howKnowCss'] ?? '');

$preferred_date = null;
$preferred_time_slot = null;
if ($category !== 'intern') {
    $preferred_date = !empty($_POST['preferred_date']) ? trim($_POST['preferred_date']) : null;
    $preferred_time_slot = !empty($_POST['preferred_time_slot']) ? trim($_POST['preferred_time_slot']) : null;
}

/** Reject past visit dates / ended time slots (same rules as register.html; Asia/Kolkata). */
function registration_reject_preference(string $message): void
{
    $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    if ($is_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $message]);
        exit;
    }
    header('Location: register.html?error=invalid_visit_pref');
    exit;
}

if ($category !== 'intern' && $preferred_date !== null && $preferred_date !== '' && $preferred_time_slot !== null && $preferred_time_slot !== '') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $preferred_date)) {
        registration_reject_preference('Invalid visit date. Please go back and select a valid date.');
    }
    $tz = new DateTimeZone('Asia/Kolkata');
    $now_dt = new DateTimeImmutable('now', $tz);
    $today_ymd = $now_dt->format('Y-m-d');
    $now_minutes = (int)$now_dt->format('H') * 60 + (int)$now_dt->format('i');

    $slot_end_minutes = [
        '9:00 AM - 10:00 AM' => 600,
        '10:00 AM - 11:00 AM' => 660,
        '11:00 AM - 12:00 PM' => 720,
        '12:00 PM - 1:00 PM' => 780,
        '2:00 PM - 3:00 PM' => 900,
        '3:00 PM - 4:00 PM' => 960,
        '4:00 PM - 5:00 PM' => 1020,
    ];

    if ($preferred_date < $today_ymd) {
        registration_reject_preference('Visit date cannot be in the past. Please choose today or a future date.');
    }

    $pref_day = DateTimeImmutable::createFromFormat('Y-m-d', $preferred_date, $tz);
    if (!$pref_day || $pref_day->format('Y-m-d') !== $preferred_date) {
        registration_reject_preference('Invalid visit date. Please select a valid date.');
    }
    if ((int)$pref_day->format('w') === 0) {
        registration_reject_preference('Sundays are not available. Please choose another day.');
    }

    if ($preferred_date === $today_ymd) {
        if (!isset($slot_end_minutes[$preferred_time_slot])) {
            registration_reject_preference('Invalid time slot for today. Please refresh the form and choose an available slot.');
        }
        if ($now_minutes >= $slot_end_minutes[$preferred_time_slot]) {
            registration_reject_preference('That time slot has already ended for today. Please choose a later slot or another day.');
        }
    } elseif (!isset($slot_end_minutes[$preferred_time_slot])) {
        registration_reject_preference('Invalid time slot. Please select a valid option from the list.');
    }
}

$blood_group = trim($_POST['blood_group'] ?? '');

$aadhaar_number = null;
$photo_path = null;
$noc_path = null;
$reason_for_internship = '';

if ($category === 'intern') {
    $reason_for_internship = trim($_POST['reason_for_internship'] ?? '');
    $aadhaar_raw = str_replace(' ', '', $_POST['aadhaarNumber'] ?? '');
    if (!preg_match('/^[0-9]{12}$/', $aadhaar_raw)) {
        header('Location: register.html?error=aadhaar');
        exit;
    }
    $aadhaar_number = $aadhaar_raw;

    $max_size = 50 * 1024; // 50 KB
    $allowed = ['image/jpeg', 'image/jpg', 'image/png'];
    $photo = $_FILES['intern_photo'] ?? null;
    $noc_brought = !empty($_POST['noc_brought']);
    if (!$photo || $photo['error'] !== UPLOAD_ERR_OK || !in_array($photo['type'] ?? '', $allowed) || ($photo['size'] ?? 0) > $max_size) {
        header('Location: register.html?error=photo');
        exit;
    }
    if (!$noc_brought) {
        header('Location: register.html?error=noc');
        exit;
    }
}

// Ensure preferred_date and preferred_time_slot columns exist (for non-intern registrations)
$cr_pd = $conn->query("SHOW COLUMNS FROM registrations LIKE 'preferred_date'");
if (!$cr_pd || $cr_pd->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN preferred_date DATE NULL DEFAULT NULL");
}
$cr_pts = $conn->query("SHOW COLUMNS FROM registrations LIKE 'preferred_time_slot'");
if (!$cr_pts || $cr_pts->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN preferred_time_slot VARCHAR(50) NULL DEFAULT NULL");
}
$cr_bg = $conn->query("SHOW COLUMNS FROM registrations LIKE 'blood_group'");
if (!$cr_bg || $cr_bg->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN blood_group VARCHAR(10) NULL DEFAULT NULL");
}
$cr_spec = $conn->query("SHOW COLUMNS FROM registrations LIKE 'specialization'");
if (!$cr_spec || $cr_spec->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN specialization VARCHAR(200) NULL DEFAULT NULL");
}
$cr_dcd = $conn->query("SHOW COLUMNS FROM registrations LIKE 'degree_completion_date'");
if (!$cr_dcd || $cr_dcd->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN degree_completion_date DATE NULL DEFAULT NULL");
}

// --- Duplicate phone check: prevent multiple registrations with same number ---
$phone_normalized = preg_replace('/\D/', '', trim($phone));
if (strlen($phone_normalized) >= 10) {
    $phone_normalized = substr($phone_normalized, -10);
    $chk = $conn->prepare("SELECT id, phone FROM registrations WHERE phone IS NOT NULL AND TRIM(phone) != ''");
    if ($chk) {
        $chk->execute();
        $res_chk = $chk->get_result();
        $chk->close();
        if ($res_chk) {
            while ($row = $res_chk->fetch_assoc()) {
                $db_phone = preg_replace('/\D/', '', $row['phone']);
                if (strlen($db_phone) >= 10) $db_phone = substr($db_phone, -10);
                if ($db_phone === $phone_normalized) {
                    $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
                    if ($is_ajax) {
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['ok' => false, 'message' => 'This phone number is already registered. Please contact the front desk if you need assistance.']);
                        exit;
                    }
                    header('Location: register.html?error=duplicate_phone');
                    exit;
                }
            }
        }
    }
}

// --- 2. INSERT REGISTRATION (with optional athlete/visitor columns if present) ---
$cols = "full_name, dob, gender, phone, email, address, city, state, postal_code, category, sport_type, visit_purpose, college, course_type, degree_year, coord_name, coord_phone, coord_email, strong_area_1, strong_area_2, strong_area_3, referred_by, coach_name, coach_phone, coach_email, payment_mode, utr_no";
$placeholders = "?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?";
$params = [$full_name, $dob, $gender, $phone, $email, $address, $city, $state, $postal_code, $category, $sport_type, $visit_purpose, $college, $course_type, $degree_year, $coord_name, $coord_phone, $coord_email, $strong_area_1, $strong_area_2, $strong_area_3, $referred_by, $coach_name, $coach_phone, $coach_email, $payment_mode, $utr_no];
$types = "sssssssssssssssssssssssssss";

$extra_cols = ['level', 'current_role', 'dominant_side', 'how_know_css', 'preferred_date', 'preferred_time_slot', 'blood_group', 'specialization', 'degree_completion_date'];
$extra_vals = [$level, $current_role, $dominant_side, $how_know_css, $preferred_date, $preferred_time_slot, $blood_group, $specialization, $degree_completion_date];
foreach ($extra_cols as $idx => $ec) {
    $cr = $conn->query("SHOW COLUMNS FROM registrations LIKE '" . $conn->real_escape_string($ec) . "'");
    if ($cr && $cr->num_rows > 0) {
        $cols .= ", " . $ec;
        $placeholders .= ", ?";
        $params[] = $extra_vals[$idx];
        $types .= "s";
    }
}

$stmt = $conn->prepare("INSERT INTO registrations ($cols) VALUES ($placeholders)");
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    $ok = $stmt->execute();
    $reg_id = $ok ? $conn->insert_id : 0;
    $stmt->close();
} else {
    $ok = false;
    $reg_id = 0;
}

// Prevent incomplete registrations (ghost entries)
if (trim((string)$full_name) === '' && trim((string)$email) === '') {
    if (isset($conn)) $conn->close();
    registration_reject_preference('Registration failed: Name and Email are required.');
}

if (!$ok) {
    $conn->close();
    $is_ajax_err = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    if ($is_ajax_err) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'Something went wrong. Please try again or contact support.']);
        exit;
    }
    header('Location: register.html?error=1');
    exit;
}

// --- 2a. Athlete / Special Athlete / Visitor: send Registration Successful email only (no user creation; onboarding done from IT) ---
if (in_array($category, ['athlete', 'special_athlete', 'visitor'], true) && $reg_id) {
    require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
    $registrant_email = trim($email);
    $category_display = $category === 'special_athlete' ? 'Special Athlete' : ($category === 'visitor' ? 'Visitor' : 'Athlete');
    $reg_date_formatted = date('d-M-Y');
    $phone_display = trim($phone) !== '' ? $phone : '—';

    if ($registrant_email !== '' && filter_var($registrant_email, FILTER_VALIDATE_EMAIL)) {
        $reg_success_subject = 'Registration Successful - Sports Science Engine';
        $reg_success_body = build_registration_success_body($full_name, $category_display, $phone_display, $reg_date_formatted, null, null);
        send_ilitmysport_mail($registrant_email, $reg_success_subject, $reg_success_body, 'registrations');
    }

    // Email to Coach/Trainer: "Your Athlete [name] has registered at CSS"
    $coach_email_trim = trim($coach_email);
    if ($coach_email_trim !== '' && filter_var($coach_email_trim, FILTER_VALIDATE_EMAIL) && in_array($category, ['athlete', 'special_athlete'], true)) {
        $coach_subject = 'Update: Your Athlete ' . $full_name . ' has registered at CSS';
        $coach_body = build_coach_athlete_notification_body($coach_name, $full_name, $sport_type ?: $visit_purpose ?: '—', $reg_date_formatted);
        send_ilitmysport_mail($coach_email_trim, $coach_subject, $coach_body, 'registrations');
    }
    if ($reg_id && in_array($category, ['athlete', 'special_athlete'], true) && $coach_email_trim !== '' && filter_var($coach_email_trim, FILTER_VALIDATE_EMAIL)) {
        $c_ob = $conn->query("SHOW COLUMNS FROM registrations LIKE 'coach_onboarded'");
        $c_ca = $conn->query("SHOW COLUMNS FROM registrations LIKE 'coach_access_active'");
        if ($c_ob && $c_ob->num_rows > 0 && $c_ca && $c_ca->num_rows > 0) {
            $conn->query("UPDATE registrations SET coach_onboarded = 0, coach_access_active = 0 WHERE id = " . (int) $reg_id);
        }
    }
}

// --- 3. INTERN: save files, batch code, create user ---
if ($category === 'intern' && $reg_id) {
    $reg_date = date('d-M-Y');
    $upload_dir = __DIR__ . '/uploads/interns/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $base = $reg_id . '_';
    $photo_mime = $photo['type'] ?? '';
    $ext = ($photo_mime === 'image/png') ? '.png' : '.jpg';
    $photo_path_rel = 'uploads/interns/' . $base . 'photo' . $ext;
    if (move_uploaded_file($photo['tmp_name'], $upload_dir . $base . 'photo' . $ext)) {
        $photo_path = $photo_path_rel;
    }
    // NOC is acknowledged as brought physically; no file upload (noc_path remains null)
    $noc_brought_int = 1; // validated above for intern

    $batch_code = '';
    $batch_number = 1;
    $has_batch_num = false;
    $crb = $conn->query("SHOW COLUMNS FROM registrations LIKE 'batch_number'");
    if ($crb && $crb->num_rows > 0) $has_batch_num = true;

    $batch_slug = trim($_POST['batch_slug'] ?? '');
    $use_batch_link = (preg_match('/^[0-9]{2}\/[0-9]{2}$/', $batch_slug) === 1);
    $batch_cap = 50;

    if ($use_batch_link) {
        // Batch link format: 001/MM/YY, 002/MM/YY, ... (cap 50 per batch)
        $slug_esc = $conn->real_escape_string($batch_slug);
        $latest = $conn->query("SELECT batch_code FROM registrations WHERE category = 'intern' AND batch_code LIKE '___/" . $slug_esc . "' AND LENGTH(batch_code) = 9 ORDER BY batch_code DESC LIMIT 1");
        $next_batch_num = 1;
        if ($latest && $latest->num_rows > 0) {
            $row = $latest->fetch_assoc();
            $last_code = $row['batch_code'];
            $next_batch_num = (int)substr($last_code, 0, 3);
            $count_r = $conn->query("SELECT COUNT(*) AS c FROM registrations WHERE category = 'intern' AND batch_code = '" . $conn->real_escape_string($last_code) . "'");
            $count_in_batch = 0;
            if ($count_r && $c = $count_r->fetch_row()) $count_in_batch = (int)$c[0];
            if ($count_in_batch >= $batch_cap) $next_batch_num++;
        }
        $batch_code = sprintf('%03d/%s', $next_batch_num, $batch_slug);
        $batch_number = $next_batch_num;
    } else {
        // Legacy: college-based batch code
        $college_short = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $college));
        $college_short = substr($college_short, 0, 3);
        if (strlen($college_short) < 3) {
            $college_short = str_pad($college_short, 3, 'X');
        }
        $month = date('m');
        $year = date('y');
        $key_esc = $conn->real_escape_string($college_short . '/' . $month . '/' . $year);
        $count_result = $conn->query("SELECT COUNT(*) FROM registrations WHERE category = 'intern' AND batch_code LIKE '%/" . $key_esc . "'");
        $seq = 1;
        if ($count_result && $row = $count_result->fetch_row()) {
            $seq = (int)$row[0] + 1;
        }
        $batch_code = sprintf('%02d/%s/%s/%s', $seq, $college_short, $month, $year);

        if ($has_batch_num) {
            $month_start = date('Y-m-01 00:00:00');
            $month_end = date('Y-m-t 23:59:59');
            
            $max_r = $conn->query("SELECT COALESCE(MAX(batch_number), 0) AS mx FROM registrations WHERE category = 'intern' AND reg_date >= '$month_start' AND reg_date <= '$month_end'");
            $max_batch = 0;
            if ($max_r && $r_max = $max_r->fetch_assoc()) $max_batch = (int)$r_max['mx'];
            
            if ($max_batch === 0) {
                $batch_number = 1;
            } else {
                $count_r = $conn->query("SELECT COUNT(*) AS c FROM registrations WHERE category = 'intern' AND batch_number = " . (int)$max_batch . " AND reg_date >= '$month_start' AND reg_date <= '$month_end'");
                $count_in_max = 0;
                if ($count_r && $r_cnt = $count_r->fetch_assoc()) $count_in_max = (int)$r_cnt['c'];
                $batch_number = ($count_in_max >= $batch_cap) ? $max_batch + 1 : $max_batch;
            }
        }
    }

    $has_reason_col = false;
    $cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'reason_for_internship'");
    if ($cr && $cr->num_rows > 0) $has_reason_col = true;
    $has_noc_brought = false;
    $crn = $conn->query("SHOW COLUMNS FROM registrations LIKE 'noc_brought'");
    if ($crn && $crn->num_rows > 0) $has_noc_brought = true;

    if ($has_reason_col && $has_batch_num && $has_noc_brought) {
        $upd = $conn->prepare("UPDATE registrations SET aadhaar_number = ?, photo_path = ?, noc_path = ?, noc_brought = ?, batch_code = ?, reason_for_internship = ?, batch_number = ? WHERE id = ?");
        if ($upd) { $upd->bind_param("sssissii", $aadhaar_number, $photo_path, $noc_path, $noc_brought_int, $batch_code, $reason_for_internship, $batch_number, $reg_id); $upd->execute(); $upd->close(); }
    } elseif ($has_reason_col && $has_batch_num) {
        $upd = $conn->prepare("UPDATE registrations SET aadhaar_number = ?, photo_path = ?, noc_path = ?, batch_code = ?, reason_for_internship = ?, batch_number = ? WHERE id = ?");
        if ($upd) { $upd->bind_param("sssssii", $aadhaar_number, $photo_path, $noc_path, $batch_code, $reason_for_internship, $batch_number, $reg_id); $upd->execute(); $upd->close(); }
    } elseif ($has_reason_col && $has_noc_brought) {
        $upd = $conn->prepare("UPDATE registrations SET aadhaar_number = ?, photo_path = ?, noc_path = ?, noc_brought = ?, batch_code = ?, reason_for_internship = ? WHERE id = ?");
        if ($upd) { $upd->bind_param("sssissi", $aadhaar_number, $photo_path, $noc_path, $noc_brought_int, $batch_code, $reason_for_internship, $reg_id); $upd->execute(); $upd->close(); }
    } elseif ($has_reason_col) {
        $upd = $conn->prepare("UPDATE registrations SET aadhaar_number = ?, photo_path = ?, noc_path = ?, batch_code = ?, reason_for_internship = ? WHERE id = ?");
        if ($upd) { $upd->bind_param("sssssi", $aadhaar_number, $photo_path, $noc_path, $batch_code, $reason_for_internship, $reg_id); $upd->execute(); $upd->close(); }
    } elseif ($has_batch_num && $has_noc_brought) {
        $upd = $conn->prepare("UPDATE registrations SET aadhaar_number = ?, photo_path = ?, noc_path = ?, noc_brought = ?, batch_code = ?, batch_number = ? WHERE id = ?");
        if ($upd) { $upd->bind_param("sssisii", $aadhaar_number, $photo_path, $noc_path, $noc_brought_int, $batch_code, $batch_number, $reg_id); $upd->execute(); $upd->close(); }
    } elseif ($has_batch_num) {
        $upd = $conn->prepare("UPDATE registrations SET aadhaar_number = ?, photo_path = ?, noc_path = ?, batch_code = ?, batch_number = ? WHERE id = ?");
        if ($upd) { $upd->bind_param("ssssii", $aadhaar_number, $photo_path, $noc_path, $batch_code, $batch_number, $reg_id); $upd->execute(); $upd->close(); }
    } elseif ($has_noc_brought) {
        $upd = $conn->prepare("UPDATE registrations SET aadhaar_number = ?, photo_path = ?, noc_path = ?, noc_brought = ?, batch_code = ? WHERE id = ?");
        if ($upd) { $upd->bind_param("sssisi", $aadhaar_number, $photo_path, $noc_path, $noc_brought_int, $batch_code, $reg_id); $upd->execute(); $upd->close(); }
    } else {
        $upd = $conn->prepare("UPDATE registrations SET aadhaar_number = ?, photo_path = ?, noc_path = ?, batch_code = ? WHERE id = ?");
        if ($upd) { $upd->bind_param("ssssi", $aadhaar_number, $photo_path, $noc_path, $batch_code, $reg_id); $upd->execute(); $upd->close(); }
    }

    $unique_id = 'INT' . str_pad((string)$reg_id, 5, '0', STR_PAD_LEFT);
    $plain_password = bin2hex(random_bytes(4));
    $password_hash = password_hash($plain_password, PASSWORD_DEFAULT);

    // Ensure intern_password_display exists so new intern passwords are shown on IT Interns page
    $col_disp = $conn->query("SHOW COLUMNS FROM users LIKE 'intern_password_display'");
    if (!$col_disp || $col_disp->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN intern_password_display VARCHAR(64) NULL DEFAULT NULL");
    }

    $users_has_reg = false;
    $check = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
    if ($check && $check->num_rows > 0) {
        $users_has_reg = true;
    }
    if ($users_has_reg) {
        $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, registration_id, intern_password_display) VALUES (?, ?, 'Interns', ?, ?)");
        if ($ins) {
            $ins->bind_param("ssis", $unique_id, $password_hash, $reg_id, $plain_password);
            $ins->execute();
            $ins->close();
        }
    } else {
        $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, intern_password_display) VALUES (?, ?, 'Interns', ?)");
        if ($ins) {
            $ins->bind_param("sss", $unique_id, $password_hash, $plain_password);
            $ins->execute();
            $ins->close();
        }
    }

    require_once __DIR__ . '/includes/session_init.php';
    $_SESSION['intern_show_credentials'] = true;
    $_SESSION['intern_unique_id'] = $unique_id;
    $_SESSION['intern_password'] = $plain_password;

    // Auto-allocate mentor to the newly registered intern
    if ($category === 'intern' && $reg_id > 0) {
        try {
            require_once __DIR__ . '/includes/mentor_rotation_helper.php';
            
            // Initialize rotation system
            mentor_rotation_init($conn);
            
            // Get batch month for the registration
            $batch_month = date('Y-m', strtotime($reg_date ?? 'now'));
            
            // Auto-allocate mentor (will assign same mentor to all 4 weeks)
            $allocation_result = auto_allocate_mentor_for_intern($conn, $reg_id, $batch_month);
            
            // Store allocation result in session for display on confirmation screen
            $_SESSION['mentor_auto_allocation'] = $allocation_result;
        } catch (\Throwable $t) {
            error_log("Mentor auto-allocation block failed in submit_data.php: " . $t->getMessage());
        }
    }

    // --- Registration success email (registrations@) for Intern — with credentials, to user + coach ---
    if (!function_exists('send_ilitmysport_mail')) {
        require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
    }
    $reg_success_recipients = array_filter(array_unique([trim($email), trim($coach_email)]), function ($e) { return $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL); });
    $phone_display = preg_match('/^[0-9]{10}$/', preg_replace('/\D/', '', $phone)) ? '+91 ' . substr(preg_replace('/\D/', '', $phone), 0, 5) . ' ' . substr(preg_replace('/\D/', '', $phone), 5) : $phone;
    $reg_success_body = build_registration_success_body($full_name, 'Intern', $phone_display, $reg_date, $unique_id, $plain_password);
    $subject = 'Registration Successful - Sports Science Engine';
    foreach ($reg_success_recipients as $to) {
        send_ilitmysport_mail($to, $subject, $reg_success_body, 'registrations');
    }
    // --- Email to Intern's College Coordinator (registrations@) ---
    $coord_email_trim = trim($coord_email);
    if ($coord_email_trim !== '' && filter_var($coord_email_trim, FILTER_VALIDATE_EMAIL)) {
        $coord_subject = 'Internship Registration: ' . $full_name . ' - Sports Science Engine';
        $course_display = $course_type ?: '—';
        if ($course_type === 'Master of Science' && $specialization !== '') $course_display .= ' - ' . $specialization;
        if (trim($degree_year ?? '') !== '') $course_display .= ' (' . trim($degree_year) . ')';
        if ($degree_year === 'Completed' && $degree_completion_date) $course_display .= ' ' . $degree_completion_date;
        $coord_body = build_coordinator_intern_notification_body($coord_name, $full_name, $college ?: '—', $course_display, $reg_date);
        send_ilitmysport_mail($coord_email_trim, $coord_subject, $coord_body, 'registrations');
    }
}

$conn->close();

$is_ajax_success = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
if ($is_ajax_success) {
    header('Content-Type: application/json; charset=utf-8');
    if ($category === 'intern' && $reg_id) {
        echo json_encode(['ok' => true, 'redirect' => 'registration_success_intern.php']);
    } else {
        echo json_encode(['ok' => true, 'redirect' => 'registration_success.html']);
    }
    exit;
}

if ($category === 'intern' && $reg_id) {
    header('Location: registration_success_intern.php');
    exit;
}

header('Location: registration_success.html');
exit;
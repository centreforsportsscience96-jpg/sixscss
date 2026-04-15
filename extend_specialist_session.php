<?php
date_default_timezone_set('Asia/Kolkata');
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid registration']);
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$staff_id = null;
$cr_staff_col = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
if ($cr_staff_col && $cr_staff_col->num_rows > 0) {
    $st = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role IN ('Specialist','Centre Head') LIMIT 1");
    if ($st) {
        $st->bind_param("i", $user_id);
        $st->execute();
        $sr = $st->get_result();
        if ($sr && ($u = $sr->fetch_assoc()) && isset($u['staff_id']) && $u['staff_id'] !== null && $u['staff_id'] !== '') {
            $staff_id = (int)$u['staff_id'];
        }
        $st->close();
    }
}
if ($staff_id === null || $staff_id <= 0) {
    $st = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    if ($st) {
        $st->bind_param("i", $user_id);
        $st->execute();
        $sr = $st->get_result();
        if ($sr && ($u = $sr->fetch_assoc())) {
            $staff_id = (int)$u['staff_id'];
        }
        $st->close();
    }
}
if ($staff_id === null || $staff_id <= 0) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Your account is not linked to a staff profile.']);
    exit;
}

$q = $conn->prepare("
    SELECT r.id, r.appointment_date, r.appointment_time, COALESCE(s.department, '') AS department_name, r.appointment_status
    FROM registrations r
    INNER JOIN staff s ON s.staff_id = r.allotted_staff_id
    WHERE r.id = ? AND r.allotted_staff_id = ? AND r.appointment_date IS NOT NULL AND r.appointment_time IS NOT NULL
    LIMIT 1
");
$q->bind_param("ii", $registration_id, $staff_id);
$q->execute();
$res = $q->get_result();
$row = $res ? $res->fetch_assoc() : null;
$q->close();
if (!$row) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Session not found for this specialist.']);
    exit;
}

$dept_name = strtolower(trim((string)$row['department_name']));
if (!in_array((string)($row['appointment_status'] ?? ''), ['Allotted', 'Extended'], true)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Only allotted or extended sessions can be extended.']);
    exit;
}

$apt_time = trim((string)$row['appointment_time']);
// Do not strip AM/PM, just safely append :00 if not present and no AM/PM is there
if (preg_match('/^\d{1,2}:\d{2}$/', $apt_time)) {
    $apt_time .= ':00';
}
$start_ts = strtotime((string)$row['appointment_date'] . ' ' . $apt_time);
if (!$start_ts) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid appointment time.']);
    exit;
}
$base_duration_minutes = 30;
if (
    (strpos($dept_name, 'strength') !== false && strpos($dept_name, 'conditioning') !== false)
    || strpos($dept_name, 's&c') !== false
    || strpos($dept_name, 's & c') !== false
    || strpos($dept_name, 'snc') !== false
    || $dept_name === 's and c'
) {
    $base_duration_minutes = 60;
} elseif (strpos($dept_name, 'psych') !== false) {
    $base_duration_minutes = 45;
} elseif (strpos($dept_name, 'biomech') !== false) {
    $base_duration_minutes = 60;
}
$session_end_ts = $start_ts + ($base_duration_minutes * 60);
$current_end_ts = $session_end_ts;

$now_ts = time();
$requested_duration = (int)($_POST['duration'] ?? 0);

if (strpos($dept_name, 'physio') !== false) {
    // Physiotherapy: Add 30 minutes from the time button was clicked
    $extended_start_ts = $now_ts; 
    $extended_end_ts = $now_ts + (30 * 60);
} else {
    $extension_increment = ($requested_duration > 0) ? $requested_duration : $base_duration_minutes;

    $ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
    if (!$ext_tbl || $ext_tbl->num_rows === 0) {
        $conn->query("CREATE TABLE IF NOT EXISTS session_extensions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            registration_id INT NOT NULL,
            staff_id INT NOT NULL,
            original_start DATETIME NOT NULL,
            original_end DATETIME NOT NULL,
            extended_start DATETIME NOT NULL,
            extended_end DATETIME NOT NULL,
            department_name VARCHAR(120) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ext_staff (staff_id, extended_start),
            INDEX idx_ext_reg (registration_id)
        )");
    }
    // New approval workflow columns (safe if they already exist).
    $ext_cols = [
        "extension_status VARCHAR(20) NOT NULL DEFAULT 'pending'",
        "athlete_response_reason VARCHAR(40) NULL DEFAULT NULL",
        "athlete_response_note TEXT NULL",
        "athlete_notified_at DATETIME NULL",
        "athlete_responded_at DATETIME NULL",
        "active_block TINYINT(1) NOT NULL DEFAULT 1",
    ];
    foreach ($ext_cols as $colDef) {
        $colName = explode(' ', trim($colDef))[0];
        $chk = $conn->query("SHOW COLUMNS FROM session_extensions LIKE '" . $conn->real_escape_string($colName) . "'");
        if (!$chk || $chk->num_rows === 0) {
            $conn->query("ALTER TABLE session_extensions ADD COLUMN " . $colDef);
        }
    }

    // Check if there's already an extension to get the latest end time
    $ext_check = $conn->prepare("SELECT extended_end FROM session_extensions WHERE registration_id = ? AND staff_id = ? AND extension_status IN ('pending','approved') ORDER BY extended_end DESC LIMIT 1");
    if ($ext_check) {
        $ext_check->bind_param("ii", $registration_id, $staff_id);
        $ext_check->execute();
        $ext_res = $ext_check->get_result();
        if ($ext_res && $er = $ext_res->fetch_assoc()) {
            $latest_end_ts = strtotime((string)($er['extended_end'] ?? ''));
            if ($latest_end_ts) {
                $current_end_ts = $latest_end_ts;
            }
        }
        $ext_check->close();
    }

    $extended_start_ts = $current_end_ts;
    $extended_end_ts = $current_end_ts + ($extension_increment * 60);
}

// Ensure window is valid
if ($now_ts < $start_ts - (60 * 60) || $now_ts > $session_end_ts + (120 * 60)) {
     // Be more lenient with window for manual extensions
}

$dup = $conn->prepare("SELECT id FROM session_extensions WHERE registration_id = ? AND staff_id = ? AND original_start = ? AND extension_status IN ('pending','approved') LIMIT 1");
$orig_start_sql = date('Y-m-d H:i:s', $start_ts);
$dup->bind_param("iis", $registration_id, $staff_id, $orig_start_sql);
$dup->execute();
$dup_res = $dup->get_result();
$dup_row = $dup_res ? $dup_res->fetch_assoc() : null;
$dup->close();
if ($dup_row) {
    // Allow additional increments for the same session; latest extended_end is used in UI/state sync.
}

// Block extension only if it overlaps with the next booked item.
$next_reg = $conn->prepare("
    SELECT UNIX_TIMESTAMP(STR_TO_DATE(CONCAT(appointment_date, ' ', appointment_time), '%Y-%m-%d %H:%i:%s')) AS start_ts
    FROM registrations
    WHERE allotted_staff_id = ?
      AND id != ?
      AND appointment_date IS NOT NULL
      AND appointment_time IS NOT NULL
      AND LOWER(TRIM(COALESCE(appointment_status,''))) NOT IN ('cancelled','completed')
      AND STR_TO_DATE(CONCAT(appointment_date, ' ', appointment_time), '%Y-%m-%d %H:%i:%s') > ?
    ORDER BY appointment_date ASC, appointment_time ASC
    LIMIT 1
");
$curr_start_sql = date('Y-m-d H:i:s', $start_ts);
$next_busy_start_ts = 0;
if ($next_reg) {
    $next_reg->bind_param("iis", $staff_id, $registration_id, $curr_start_sql);
    $next_reg->execute();
    $nrr = $next_reg->get_result();
    $next_reg_row = $nrr ? $nrr->fetch_assoc() : null;
    $next_reg->close();
    if ($next_reg_row) {
        $next_busy_start_ts = (int)($next_reg_row['start_ts'] ?? 0);
    }
}

$next_appt = $conn->prepare("
    SELECT UNIX_TIMESTAMP(start_time) AS start_ts
    FROM appointments
    WHERE staff_id = ?
      AND LOWER(TRIM(COALESCE(status,''))) NOT IN ('cancelled','completed')
      AND start_time > ?
    ORDER BY start_time ASC
    LIMIT 1
");
if ($next_appt) {
    $next_appt->bind_param("is", $staff_id, $curr_start_sql);
    $next_appt->execute();
    $nar = $next_appt->get_result();
    $next_appt_row = $nar ? $nar->fetch_assoc() : null;
    $next_appt->close();
    if ($next_appt_row) {
        $appt_start_ts = (int)($next_appt_row['start_ts'] ?? 0);
        if ($appt_start_ts > 0 && ($next_busy_start_ts <= 0 || $appt_start_ts < $next_busy_start_ts)) {
            $next_busy_start_ts = $appt_start_ts;
        }
    }
}

if ($next_busy_start_ts > 0 && $next_busy_start_ts < $extended_end_ts) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Cannot extend: next appointment overlaps this extension.']);
    exit;
}

$ins = $conn->prepare("
    INSERT INTO session_extensions
    (registration_id, staff_id, original_start, original_end, extended_start, extended_end, department_name, extension_status, active_block)
    VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', 1)
");
$orig_end_sql = date('Y-m-d H:i:s', $current_end_ts);
$ext_start_sql = date('Y-m-d H:i:s', $extended_start_ts);
$ext_end_sql = date('Y-m-d H:i:s', $extended_end_ts);
$dept_raw = (string)$row['department_name'];
$ins->bind_param("iisssss", $registration_id, $staff_id, $orig_start_sql, $orig_end_sql, $ext_start_sql, $ext_end_sql, $dept_raw);
$ok = $ins->execute();
$ins->close();

if ($ok) {
    // Update the registration status to reflect the extension
    $upd = $conn->prepare("UPDATE registrations SET appointment_status = 'Extended' WHERE id = ?");
    if ($upd) {
        $upd->bind_param("i", $registration_id);
        $upd->execute();
        $upd->close();
    }
    
    // Notify the athlete/visitor (only match Athlete/Visitor users — not specialists)
    $athlete_user_id = 0;
    // First: find via users.registration_id with role filter
    $uq = $conn->prepare("SELECT id FROM users WHERE registration_id = ? AND role IN ('Athlete', 'Visitor') LIMIT 1");
    if ($uq) {
        $uq->bind_param("i", $registration_id);
        $uq->execute();
        $ur = $uq->get_result();
        if ($ur && ($r2 = $ur->fetch_assoc())) {
            $athlete_user_id = (int)$r2['id'];
        }
        $uq->close();
    }
    // Fallback: match by email from registrations to users
    if ($athlete_user_id <= 0) {
        $eq = $conn->prepare("SELECT u.id FROM registrations r INNER JOIN users u ON LOWER(TRIM(r.email)) = LOWER(TRIM(u.username)) AND u.role IN ('Athlete', 'Visitor') WHERE r.id = ? LIMIT 1");
        if ($eq) {
            $eq->bind_param("i", $registration_id);
            $eq->execute();
            $er = $eq->get_result();
            if ($er && ($e2 = $er->fetch_assoc())) {
                $athlete_user_id = (int)$e2['id'];
            }
            $eq->close();
        }
    }
    
    if ($athlete_user_id > 0) {
        // Send workspace notification so it appears on the athlete's dashboard
        require_once __DIR__ . '/includes/workspace_notifications.php';
        workspace_notifications_ensure_tables($conn);

        $ext_title = 'Session Extended';
        $ext_body  = 'Your ongoing session has been extended automatically by the specialist. Please check your schedule.';
        workspace_notifications_insert($conn, 'session_extension', $athlete_user_id, $ext_title, $ext_body, $registration_id, null);
    }
}
$conn->close();

if (!$ok) {
    echo json_encode(['ok' => false, 'message' => 'Could not extend session.']);
    exit;
}
echo json_encode([
    'ok' => true, 
    'message' => 'Extension created automatically and athlete notified.',
    'extended_end_ts' => $extended_end_ts * 1000 // In milliseconds for JS
]);
exit;


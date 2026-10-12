<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

$role = rbac_session_effective_role();
$allowed = in_array($role, ['Specialist', 'Admin', 'IT Support', 'Frontdesk', 'Centre Head', 'Super Admin', 'Director', 'Department Head'], true);
if (!isset($_SESSION['is_logged_in']) || !$allowed) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Session error']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}
/** Prevent mysqli driver exceptions (PHP 8+) from becoming blank HTTP 500 responses. */
if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}
$conn->query("SET time_zone = '+05:30'");

require_once __DIR__ . '/includes/leave_policy_settings.php';
require_once __DIR__ . '/includes/national_holidays.php';
leave_policy_ensure_quota_table($conn);
leave_policy_ensure_leave_type_cmpl($conn);
$leave_policy = leave_policy_get_settings($conn);
$earned_leave_notice_days = max(0, (int)($leave_policy['earned_leave_notice_days'] ?? 7));
$restricted_holidays_days = max(0, (float)($leave_policy['restricted_holidays_days'] ?? 2));
$sick_leave_days = max(8.0, (float)($leave_policy['sick_leave_days'] ?? 8));

// Ensure schema exists (one-time or infrequent)
if (isset($_GET['ensure_schema'])) {
    save_leave_application_ensure_schema($conn);
}

// Initialize quota if not exists; keep EL/RH balance synced only when needed
leave_policy_ensure_quota_table($conn);
$conn->query("INSERT IGNORE INTO consultant_leave_quotas (user_id) VALUES ($user_id)");

$leave_type = strtoupper(trim($_POST['leave_type'] ?? ''));
if (!in_array($leave_type, ['EL', 'SL', 'RH', 'UPL', 'CMPL'], true)) {
    sendJson(['ok' => false, 'message' => 'Invalid leave type. Use EL, SL, RH, UPL, or Complimentary Leave (CMPL).']);
}
if ($leave_type === 'CMPL') {
    $cmplBal = leave_policy_cmpl_effective_balance($conn, $user_id, true);
    if ($cmplBal <= 0) {
        sendJson(['ok' => false, 'message' => 'You have no complimentary leave balance, or your allocation has expired. Contact IT Support to allocate complimentary leave.']);
    }
}
$sl_sub_type = strtoupper(trim((string)($_POST['sl_sub_type'] ?? '')));
if ($leave_type === 'SL' && !in_array($sl_sub_type, ['SL', 'CL'], true)) {
    sendJson(['ok' => false, 'message' => 'Please select Sick Leave or Casual Leave.']);
}

$start_date = trim($_POST['start_date'] ?? '');
$end_date = trim($_POST['end_date'] ?? '');
$reason = trim($_POST['reason'] ?? '');
$request_leave_from_user_id = (int)($_POST['request_leave_from_user_id'] ?? 0);
$handover_duties_user_id = (int)($_POST['handover_duties_user_id'] ?? 0);
$application_mode = trim((string)($_POST['application_mode'] ?? 'scheduled'));
if (!in_array($application_mode, ['scheduled', 'unscheduled'], true)) {
    $application_mode = 'scheduled';
}

if ($start_date === '' || $end_date === '') {
    sendJson(['ok' => false, 'message' => 'Start date and end date are required.']);
}

$start_ts = strtotime($start_date);
$end_ts = strtotime($end_date);
if (!$start_ts || !$end_ts || $start_ts > $end_ts) {
    sendJson(['ok' => false, 'message' => 'Invalid dates. End date must be on or after start date.']);
}

$start_date = date('Y-m-d', $start_ts);
$end_date = date('Y-m-d', $end_ts);
$half_day = !empty($_POST['half_day']) && (string)$_POST['half_day'] !== '0';

// Count only non-Sunday calendar days in the range (inclusive) — Sunday isn't a working day, so
// e.g. Saturday through Tuesday is 3 days (Sat, Mon, Tue), not 4.
$no_of_days = 0.0;
$walk_ts = $start_ts;
while ($walk_ts <= $end_ts) {
    if ((int)date('w', $walk_ts) !== 0) { // 0 = Sunday
        $no_of_days += 1.0;
    }
    $walk_ts = strtotime('+1 day', $walk_ts);
}
if ($no_of_days < 1) {
    sendJson(['ok' => false, 'message' => 'Selected date range contains no working days (Sundays are not counted as leave).']);
}
if ($half_day) {
    if ($start_date !== $end_date) {
        sendJson(['ok' => false, 'message' => 'Half day leave can only be applied for a single date.']);
    }
    $no_of_days = 0.5;
}

if ($leave_type === 'RH') {
    if ($start_date !== $end_date || abs($no_of_days - 1.0) > 0.001) {
        sendJson(['ok' => false, 'message' => 'Restricted Holiday can only be applied for one day at a time.']);
    }
    $declaredName = national_holidays_resolve_label($conn, $start_date);
    $staffHolidayName = '';
    $sh = $conn->prepare("SELECT holiday_name FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
    if ($sh) {
        $sh->bind_param('s', $start_date);
        $sh->execute();
        $shr = $sh->get_result();
        if ($shr && ($shrRow = $shr->fetch_assoc())) {
            $staffHolidayName = trim((string)($shrRow['holiday_name'] ?? ''));
        }
        $sh->close();
    }
    if ($declaredName !== '' || $staffHolidayName !== '') {
        sendJson(['ok' => false, 'message' => 'Restricted Holiday cannot be applied on declared holidays.']);
    }
}

if ($request_leave_from_user_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Please select Request leave from.']);
}
$rid = (int) $request_leave_from_user_id;
$saRes = $conn->query(
    "SELECT id FROM users WHERE id = " . $rid . " AND role IN ('Super Admin', 'Director') LIMIT 1"
);
$sa_ok = $saRes && $saRes->num_rows > 0;
if (!$sa_ok) {
    sendJson(['ok' => false, 'message' => 'Selected Request leave from user is invalid.']);
}

// Validate handover target (optional)
if ($handover_duties_user_id > 0) {
    if ($handover_duties_user_id === $user_id) {
        sendJson(['ok' => false, 'message' => 'Handover duties cannot be yourself.']);
    }

    $role_lower = strtolower(trim((string)$role));
    // Admin and Frontdesk share the same UI/role family in this app (see rbac_user_is_admin_equivalent),
    // so "Admin" alone must be treated the same as "Frontdesk" here — a plain substring check on
    // 'frontdesk'/'front desk' misses the bare "Admin" role and wrongly falls through to the
    // Specialist-only branch below.
    $is_frontdesk = rbac_user_is_admin_equivalent($role) || strpos($role_lower, 'frontdesk') !== false || strpos($role_lower, 'front desk') !== false;
    $is_it_support = ($role_lower === 'it support');

    if ($is_frontdesk) {
        // For Frontdesk: allow any valid user (IT Support / Staff) except themselves
        $hoRes = $conn->query(
            "SELECT id FROM users WHERE id = " . (int)$handover_duties_user_id . " AND active = 1 LIMIT 1"
        );
        $ho_ok = $hoRes && $hoRes->num_rows > 0;
        if (!$ho_ok) {
            sendJson(['ok' => false, 'message' => 'Invalid handover user.']);
        }
    } elseif ($is_it_support) {
        // For IT Support: must be an active IT Support member
        $hoRes = $conn->query(
            "SELECT id FROM users WHERE id = " . (int)$handover_duties_user_id . " AND role = 'IT Support' AND active = 1 LIMIT 1"
        );
        $ho_ok = $hoRes && $hoRes->num_rows > 0;
        if (!$ho_ok) {
            sendJson(['ok' => false, 'message' => 'Selected Handover duties user must be an active IT Support member.']);
        }
    } else {
        // For Specialists/others: must be an active Specialist in the organization (regardless of department)
        $hoRes = $conn->query(
            "SELECT id FROM users WHERE id = " . (int)$handover_duties_user_id . " AND role = 'Specialist' AND active = 1 LIMIT 1"
        );
        $ho_ok = $hoRes && $hoRes->num_rows > 0;
        if (!$ho_ok) {
            sendJson(['ok' => false, 'message' => 'Selected Handover duties user must be an active Specialist.']);
        }
    }
} else {
    $handover_duties_user_id = null;
}

// EL: minimum 7 days notice; otherwise treat as UPL
$notice_days = 0;
$today = date('Y-m-d');
$final_leave_type = $leave_type;
if ($leave_type === 'EL') {
    $notice_days = (int)floor(($start_ts - strtotime($today)) / 86400);
    if ($notice_days < $earned_leave_notice_days) {
        $final_leave_type = 'UPL';
    }
}

if ($leave_type === 'EL' || $leave_type === 'RH') {
    leave_policy_sync_earned_leave_balance($conn, $user_id, $role, $leave_policy);
}

// Sync SL/CL remaining balance for current leave year (global or personal probation cycle)
$leave_year = leave_policy_user_leave_year_bounds($conn, $user_id, date('Y-m-d'), $leave_policy);
$year_start = $leave_year['cycle_start'];
$year_end = $leave_year['cycle_end'];
$used_sl = 0.0;
$st_sl = $conn->prepare("SELECT COALESCE(SUM(no_of_days), 0) AS used FROM consultant_leave_applications WHERE user_id = ? AND leave_type = 'SL' AND status IN ('pending','approved') AND start_date BETWEEN ? AND ?");
if ($st_sl) {
    $st_sl->bind_param('iss', $user_id, $year_start, $year_end);
    $st_sl->execute();
    $sl_row = $st_sl->get_result()->fetch_assoc();
    $st_sl->close();
    $used_sl = (float)($sl_row['used'] ?? 0);
}
$sl_balance_expected = max(0.0, $sick_leave_days - $used_sl);
$conn->query("UPDATE consultant_leave_quotas SET sl_balance = " . (float)$sl_balance_expected . " WHERE user_id = " . (int)$user_id);

// Check Quota Balance
if (in_array($final_leave_type, ['EL', 'SL', 'RH', 'CMPL'], true)) {
    $col = '';
    if ($final_leave_type === 'EL') {
        $col = 'el_balance';
    } elseif ($final_leave_type === 'SL') {
        $col = 'sl_balance';
    } elseif ($final_leave_type === 'RH') {
        $col = 'rh_balance';
    } elseif ($final_leave_type === 'CMPL') {
        $col = 'cmpl_balance';
    }
    if ($final_leave_type === 'CMPL') {
        $balance = leave_policy_cmpl_effective_balance($conn, $user_id, true);
        if ($balance < $no_of_days) {
            sendJson(['ok' => false, 'message' => "Insufficient Complimentary Leave balance. Available: $balance, Requested: $no_of_days."]);
        }
    } elseif ($col !== '') {
        $qres = $conn->query("SELECT $col FROM consultant_leave_quotas WHERE user_id = $user_id LIMIT 1");
        if ($qres && ($qrow = $qres->fetch_assoc())) {
            $balance = (float)$qrow[$col];
            if ($balance < $no_of_days) {
                sendJson(['ok' => false, 'message' => "Insufficient $final_leave_type balance. Available: $balance, Requested: $no_of_days."]);
            }
        }
    }
}

$medical_certificate_path = null;
$is_sick_subtype = ($leave_type === 'SL' && $sl_sub_type === 'SL');
if ($is_sick_subtype) {
    $now = new DateTime('now');
    if ($start_date === $today && (int)$now->format('H') >= 9) {
        sendJson(['ok' => false, 'message' => 'Sick Leave for today can be applied before 9:00 AM only.']);
    }
}
if ($is_sick_subtype && $no_of_days > 2 && (empty($_FILES['medical_certificate']['name']) || ($_FILES['medical_certificate']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE)) {
    sendJson(['ok' => false, 'message' => 'Medical certificate is required for Sick Leave above 2 days.']);
}
if ($is_sick_subtype && !empty($_FILES['medical_certificate']['name']) && $_FILES['medical_certificate']['error'] === UPLOAD_ERR_OK) {
    $upload_dir = __DIR__ . '/uploads/leave_certificates/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    if (!empty($_FILES['medical_certificate']['size']) && (int)$_FILES['medical_certificate']['size'] > 51200) {
        sendJson(['ok' => false, 'message' => 'Medical certificate must be 50 KB or smaller.']);
    }
    $ext = strtolower(pathinfo($_FILES['medical_certificate']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
        sendJson(['ok' => false, 'message' => 'Medical certificate must be PDF, JPG, or PNG.']);
    }
    $filename = 'cert_' . $user_id . '_' . date('YmdHis') . '.' . $ext;
    if (move_uploaded_file($_FILES['medical_certificate']['tmp_name'], $upload_dir . $filename)) {
        $medical_certificate_path = 'uploads/leave_certificates/' . $filename;
    }
}
// For SL without file under 2 days: allowed for now

$stmt = $conn->prepare("INSERT INTO consultant_leave_applications (user_id, role, leave_type, leave_sub_type, application_mode, start_date, end_date, no_of_days, reason, request_leave_from_user_id, handover_duties_user_id, medical_certificate_path, notice_days, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
if (!$stmt) {
    sendJson(['ok' => false, 'message' => 'Database error: ' . ($conn->error ?: 'prepare failed')]);
}
$role_val = $role;
$med_path_bind = $medical_certificate_path !== null ? (string) $medical_certificate_path : '';
$sl_sub_type_val = ($final_leave_type === 'SL') ? $sl_sub_type : null;
$stmt->bind_param("issssssdsiisi", $user_id, $role_val, $final_leave_type, $sl_sub_type_val, $application_mode, $start_date, $end_date, $no_of_days, $reason, $request_leave_from_user_id, $handover_duties_user_id, $med_path_bind, $notice_days);
if ($stmt->execute()) {
    // Deduct from quota
    if (in_array($final_leave_type, ['EL', 'SL', 'RH', 'CMPL'], true)) {
        $col = '';
        if ($final_leave_type === 'EL') {
            $col = 'el_balance';
        } elseif ($final_leave_type === 'SL') {
            $col = 'sl_balance';
        } elseif ($final_leave_type === 'RH') {
            $col = 'rh_balance';
        } elseif ($final_leave_type === 'CMPL') {
            $col = 'cmpl_balance';
        }
        if ($col !== '') {
            $conn->query("UPDATE consultant_leave_quotas SET $col = $col - $no_of_days WHERE user_id = $user_id");
        }
    }
    $stmt->close();
    $conn->close();
    sendJson(['ok' => true, 'message' => 'Leave application submitted successfully. Approval is subject to operational schedules. You may follow up via official email.']);
}
$insErr = $stmt->error;
$stmt->close();
$conn->close();
sendJson(['ok' => false, 'message' => $insErr !== '' ? ('Could not save leave application: ' . $insErr) : 'Could not save leave application.']);

function save_leave_application_ensure_schema($conn) {
    $conn->query("CREATE TABLE IF NOT EXISTS consultant_leave_applications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        role VARCHAR(50) NOT NULL,
        leave_type ENUM('EL','SL','RH','UPL') NOT NULL,
        leave_sub_type ENUM('SL','CL') NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        no_of_days DECIMAL(5,2) NULL,
        reason TEXT NULL,
        medical_certificate_path VARCHAR(500) NULL,
        notice_days INT NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_user (user_id),
        KEY idx_dates (start_date, end_date),
        KEY idx_status (status)
    )");
    $cols = [
        'no_of_days' => "ALTER TABLE consultant_leave_applications ADD COLUMN no_of_days DECIMAL(5,2) NULL AFTER end_date",
        'request_leave_from_user_id' => "ALTER TABLE consultant_leave_applications ADD COLUMN request_leave_from_user_id INT NULL AFTER reason",
        'handover_duties_user_id' => "ALTER TABLE consultant_leave_applications ADD COLUMN handover_duties_user_id INT NULL AFTER request_leave_from_user_id",
        'application_mode' => "ALTER TABLE consultant_leave_applications ADD COLUMN application_mode ENUM('scheduled','unscheduled') NOT NULL DEFAULT 'scheduled' AFTER leave_type",
        'medical_certificate_path' => "ALTER TABLE consultant_leave_applications ADD COLUMN medical_certificate_path VARCHAR(500) NULL",
        'notice_days' => "ALTER TABLE consultant_leave_applications ADD COLUMN notice_days INT NULL",
        'leave_sub_type' => "ALTER TABLE consultant_leave_applications ADD COLUMN leave_sub_type ENUM('SL','CL') NULL AFTER leave_type"
    ];
    foreach ($cols as $col => $sql) {
        $c = $conn->query("SHOW COLUMNS FROM consultant_leave_applications LIKE '$col'");
        if (!$c || $c->num_rows === 0) {
            $conn->query($sql);
            continue;
        }
        if ($col === 'no_of_days') {
            $row = $c->fetch_assoc();
            $typeDef = strtolower((string)($row['Type'] ?? ''));
            if ($typeDef !== '' && strpos($typeDef, 'decimal') === false) {
                $conn->query("ALTER TABLE consultant_leave_applications MODIFY no_of_days DECIMAL(5,2) NULL");
            }
        }
    }
    $ltCol = $conn->query("SHOW COLUMNS FROM consultant_leave_applications LIKE 'leave_type'");
    if ($ltCol && ($ltRow = $ltCol->fetch_assoc())) {
        $typeDef = (string)($ltRow['Type'] ?? '');
        if (strpos($typeDef, "'CMPL'") === false) {
            $conn->query("ALTER TABLE consultant_leave_applications MODIFY leave_type ENUM('EL','SL','RH','UPL','CMPL') NOT NULL");
        }
    }
    leave_policy_ensure_quota_table($conn);
}

<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

function snc_json(array $payload): void
{
    echo json_encode($payload);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    snc_json(['ok' => false, 'message' => 'Unauthorized']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    snc_json(['ok' => false, 'message' => 'Invalid method']);
}

$input = file_get_contents('php://input');
$payload = json_decode($input, true);

if (!$payload) {
    snc_json(['ok' => false, 'message' => 'Invalid JSON payload.']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($payload['registration_id'] ?? 0);
$appointment_id = (int)($payload['appointment_id'] ?? 0);
$requested_department_id = (int)($payload['department_id'] ?? 0);

// athlete_id must always be the same trusted registration_id (from the hidden field the page sets
// server-side and every dept_session_authorize_* check below validates) — never the client-editable
// "Athlete ID" text box in the Basic Information section. That field used to be read straight into
// athlete_id, so typing a different number there would silently file the session report against a
// completely different athlete's registration than the one this specialist is actually authorized for.
$athlete_id_raw = (int)($payload['athlete_id'] ?? 0);
if ($registration_id > 0) {
    $athlete_id = $registration_id;
} else {
    $athlete_id = $athlete_id_raw;
    $registration_id = $athlete_id_raw;
}

$report_date = trim((string)($payload['report_date'] ?? date('Y-m-d')));
$duration_mins = (int)($payload['duration_mins'] ?? 0);
$total_duration_hours = $duration_mins / 60;
$session_load = (float)($payload['session_load'] ?? 0);

$sleep_duration = (float)($payload['sleep_duration'] ?? 0);
$sleep_quality = (int)($payload['sleep_quality'] ?? 0);
$stress_level = (int)($payload['fatigue_level'] ?? 0);
$muscle_soreness = (int)($payload['muscle_soreness'] ?? 0);

$acute_workload = (float)($payload['acwr_acute'] ?? 0);
$chronic_workload = (float)($payload['acwr_chronic'] ?? 0);
$acwr_ratio = (float)($payload['acwr_ratio'] ?? 0);

$deep_squat = trim((string)($payload['deep_squat'] ?? ''));
$pushup = trim((string)($payload['pushup'] ?? ''));
$fms_score = trim((string)($payload['fms_score'] ?? ''));
$report_payload_db = null;
if (array_key_exists('report_payload', $payload)) {
    if (is_array($payload['report_payload'])) {
        $report_payload_db = json_encode($payload['report_payload'], JSON_UNESCAPED_UNICODE);
    } else {
        $report_payload_raw = trim((string)$payload['report_payload']);
        if ($report_payload_raw !== '') {
            $decoded = json_decode($report_payload_raw, true);
            $report_payload_db = json_last_error() === JSON_ERROR_NONE
                ? json_encode($decoded, JSON_UNESCAPED_UNICODE)
                : $report_payload_raw;
        }
    }
}

// Complex JSON objects
$match_dates = !empty($payload['match_dates']) ? json_encode($payload['match_dates']) : null;
$skill_training_data = !empty($payload['skill_training_data']) ? json_encode($payload['skill_training_data']) : null;
$sc_training_data = !empty($payload['sc_training_data']) ? json_encode($payload['sc_training_data']) : null;
$exercise_log = !empty($payload['exercise_log']) ? json_encode($payload['exercise_log']) : null;
$upper_body_screening = !empty($payload['upper_body_screening']) ? json_encode($payload['upper_body_screening']) : null;
$lower_body_screening = !empty($payload['lower_body_screening']) ? json_encode($payload['lower_body_screening']) : null;
$stability_screening = !empty($payload['stability_screening']) ? json_encode($payload['stability_screening']) : null;

if ($duration_mins < 1 || $duration_mins > 360) {
    snc_json(['ok' => false, 'message' => 'Duration should be between 1 and 360 minutes.']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    snc_json(['ok' => false, 'message' => 'Database error.']);
}
$conn->set_charset('utf8mb4');
dept_session_ensure_report_department_column($conn, 'snc_session_reports');

// Ensure snc_session_reports table has all required columns
$snc_tbl_ok = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
if ($snc_tbl_ok && $snc_tbl_ok->num_rows > 0) {
    // Add missing columns if they don't exist
    $required_cols = [
        'training_type' => "VARCHAR(50) NULL COMMENT 'Strength, Power, Agility, Speed, Endurance, Recovery'",
        'duration_mins' => "INT NULL COMMENT 'Duration in minutes'",
        'session_rpe' => "INT NULL COMMENT 'Session RPE (1-10)'",
        'intensity' => "VARCHAR(80) NULL COMMENT 'Low / Moderate / High'",
        'fatigue_level' => "INT NULL COMMENT 'Fatigue level (1-10)'",
        'coach_notes' => "TEXT NULL COMMENT 'Coach notes and observations'",
        'performance_metrics' => "JSON NULL COMMENT 'Stores performance data and metrics'",
        'report_payload' => "LONGTEXT NULL COMMENT 'Full report snapshot as JSON'"
    ];
    
    foreach ($required_cols as $col_name => $col_def) {
        $col_check = $conn->query("SHOW COLUMNS FROM snc_session_reports LIKE '$col_name'");
        if (!$col_check || $col_check->num_rows === 0) {
            @$conn->query("ALTER TABLE snc_session_reports ADD COLUMN $col_name $col_def");
        }
    }
}

$st = $conn->prepare("
    SELECT s.staff_id, COALESCE(d.name, s.department, '') AS dept_name
    FROM staff s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.id = ? AND u.role = 'Specialist'
    LIMIT 1
");
$st->bind_param("i", $user_id);
$st->execute();
$specialist = $st->get_result()->fetch_assoc();
$st->close();
if (!$specialist) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'Specialist profile not found.']);
}

$staff_id = (int)($specialist['staff_id'] ?? 0);
$dept_name = strtolower(trim((string)($specialist['dept_name'] ?? '')));
$is_snc_profile = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('snc', (string) ($mapped_department['name'] ?? ''))) {
        $is_snc_profile = true;
        break;
    }
}
$is_snc_profile = $is_snc_profile || dept_session_kind_matches_name('snc', $dept_name);

if ($appointment_id <= 0) {
    $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
}

// Session-based: do not require current registrations allotment.
$ok_session = false;
$session_department_id = 0;
$session_department_name = '';
if ($appointment_id > 0) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'snc');
}
if (!$ok_session) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_allocation_history_kind($conn, $registration_id, $staff_id, 'snc', $requested_department_id);
}
if (!$ok_session) {
    [$ok_history, $history_dept_id, $history_dept_name] = dept_session_authorize_history_kind($conn, $registration_id, $staff_id, 'snc', $requested_department_id);
    if ($ok_history) {
        $ok_session = true;
        $session_department_id = (int)$history_dept_id;
        $session_department_name = (string)$history_dept_name;
    }
}
$is_snc_session = $session_department_name !== '' && dept_session_kind_matches_name('snc', $session_department_name);
if (!$is_snc_profile && !$is_snc_session) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'Only Strength & Conditioning sessions can submit this report.']);
}
if (!$ok_session || ($session_department_id > 0 && !$is_snc_session)) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'This active session is not assigned under Strength & Conditioning.']);
}

if ($appointment_id <= 0) {
    $dept_filter_sql = $requested_department_id > 0 ? " AND department_id = ? " : "";
    $aq = $conn->prepare("SELECT id FROM appointments WHERE registration_id = ? AND staff_id = ? $dept_filter_sql AND status != 'Cancelled' ORDER BY start_time DESC LIMIT 1");
    if ($aq) {
        if ($requested_department_id > 0) {
            $aq->bind_param("iii", $registration_id, $staff_id, $requested_department_id);
        } else {
            $aq->bind_param("ii", $registration_id, $staff_id);
        }
        $aq->execute();
        $ar = $aq->get_result();
        if ($ar && ($a = $ar->fetch_assoc())) {
            $appointment_id = (int)$a['id'];
        }
        $aq->close();
    }
}

// Re-validate after appointment fallback.
$ok_session = false;
$session_department_id = 0;
$session_department_name = '';
if ($appointment_id > 0) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'snc');
}
if (!$ok_session) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_allocation_history_kind($conn, $registration_id, $staff_id, 'snc', $requested_department_id);
}
if (!$ok_session) {
    [$ok_history, $history_dept_id, $history_dept_name] = dept_session_authorize_history_kind($conn, $registration_id, $staff_id, 'snc', $requested_department_id);
    if ($ok_history) {
        $ok_session = true;
        $session_department_id = (int)$history_dept_id;
        $session_department_name = (string)$history_dept_name;
    }
}
$is_snc_session = $session_department_name !== '' && dept_session_kind_matches_name('snc', $session_department_name);
if (!$is_snc_profile && !$is_snc_session) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'Only Strength & Conditioning sessions can submit this report.']);
}
if (!$ok_session || ($session_department_id > 0 && !$is_snc_session)) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'This active session is not assigned under Strength & Conditioning.']);
}

// Note: "Basic Information" (name, DOB, gender, phone, email, sport, training age, competition
// level, dominant side) mirrors the athlete's Registration form. It's intentionally disabled in the
// UI and never synced back from here — a specialist filing an S&C session report should not be able
// to alter an athlete's registration details through this form.

$apt_id_nullable = $appointment_id > 0 ? $appointment_id : null;

$ins = $conn->prepare("
    INSERT INTO snc_session_reports
    (appointment_id, athlete_id, specialist_id, report_date, total_duration_hours, 
    session_load, sleep_duration, sleep_quality, stress_level, muscle_soreness, 
    acute_workload, chronic_workload, acwr_ratio, deep_squat, pushup, fms_score, 
    match_dates, skill_training_data, sc_training_data, exercise_log,
    upper_body_screening, lower_body_screening, stability_screening, report_payload, department_id, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
");

if (!$ins) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'Insert preparation failed: ' . $conn->error]);
}

$ins->bind_param(
    "iiisddiiiidddsssssssssssi",
    $apt_id_nullable,
    $athlete_id,
    $staff_id,
    $report_date,
    $total_duration_hours,
    $session_load,
    $sleep_duration,
    $sleep_quality,
    $stress_level,
    $muscle_soreness,
    $acute_workload,
    $chronic_workload,
    $acwr_ratio,
    $deep_squat,
    $pushup,
    $fms_score,
    $match_dates,
    $skill_training_data,
    $sc_training_data,
    $exercise_log,
    $upper_body_screening,
    $lower_body_screening,
    $stability_screening,
    $report_payload_db,
    $session_department_id
);

$ok = $ins->execute();
$ins->close();

if (!$ok) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'Could not save SnC report: ' . $conn->error]);
}

if ($appointment_id > 0) {
    $up = $conn->prepare("UPDATE appointments SET report_locked = 1, session_status = 'Completed' WHERE id = ?");
    if ($up) {
        $up->bind_param("i", $appointment_id);
        $up->execute();
        $up->close();
    }
}

// Clear the active session slot from registrations so the athlete can book their next session directly
$upd_reg = $conn->prepare("UPDATE registrations SET appointment_date = NULL, appointment_time = NULL WHERE id = ? AND allotted_staff_id = ?");
if ($upd_reg) {
    $upd_reg->bind_param("ii", $registration_id, $staff_id);
    $upd_reg->execute();
    $upd_reg->close();
}

// Also update session_allocations status to completed
$tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($tbl_sa && $tbl_sa->num_rows > 0) {
    dept_session_ensure_session_allocations_department_column($conn);
    $dept_filter_sql = $session_department_id > 0 ? " AND department_id = ? " : "";
    $upd_sa = $conn->prepare("UPDATE session_allocations SET status = 'completed', updated_at = NOW() WHERE registration_id = ? AND staff_id = ? $dept_filter_sql AND status != 'cancelled' ORDER BY scheduled_date DESC, scheduled_time DESC LIMIT 1");
    if ($upd_sa) {
        if ($session_department_id > 0) {
            $upd_sa->bind_param("iii", $registration_id, $staff_id, $session_department_id);
        } else {
            $upd_sa->bind_param("ii", $registration_id, $staff_id);
        }
        $upd_sa->execute();
        $upd_sa->close();
    }
}

$conn->close();
snc_json([
    'ok' => true,
    'message' => 'SnC session report saved and finalized.',
    'redirect' => 'specialist_dashboard.php#specialist'
]);

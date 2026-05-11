<?php
require_once __DIR__ . '/includes/session_init.php';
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

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_POST['registration_id'] ?? 0);
$appointment_id = (int)($_POST['appointment_id'] ?? 0);
$training_type = trim((string)($_POST['training_type'] ?? ''));
$duration_mins = (int)($_POST['duration_mins'] ?? 0);
$session_rpe = (int)($_POST['session_rpe'] ?? 0);
$session_load = (int)($_POST['session_load'] ?? 0);
$intensity = trim((string)($_POST['intensity'] ?? ''));
$coach_notes = trim((string)($_POST['coach_notes'] ?? ''));
$sleep_quality = (int)($_POST['sleep_quality'] ?? 0);
$fatigue_level = (int)($_POST['fatigue_level'] ?? 0);
$muscle_soreness = (int)($_POST['muscle_soreness'] ?? 0);
$report_payload_raw = trim((string)($_POST['report_payload'] ?? ''));

$allowed_types = ['Strength', 'Power', 'Agility', 'Speed', 'Endurance', 'Recovery'];
if ($registration_id <= 0 || !in_array($training_type, $allowed_types, true)) {
    snc_json(['ok' => false, 'message' => 'Invalid request data.']);
}
if ($duration_mins < 1 || $duration_mins > 360) {
    snc_json(['ok' => false, 'message' => 'Duration should be between 1 and 345 minutes.']);
}
if ($session_rpe < 1 || $session_rpe > 10) {
    snc_json(['ok' => false, 'message' => 'Session RPE should be between 1 and 10.']);
}
$computed_load = $duration_mins * $session_rpe;
if ($session_load !== $computed_load) {
    $session_load = $computed_load;
}
foreach (['sleep_quality' => $sleep_quality, 'fatigue_level' => $fatigue_level, 'muscle_soreness' => $muscle_soreness] as $k => $v) {
    if ($v < 1 || $v > 10) {
        snc_json(['ok' => false, 'message' => 'Recovery sliders must be between 1 and 10.']);
    }
}
if (mb_strlen($intensity) > 80) {
    $intensity = mb_substr($intensity, 0, 80);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    snc_json(['ok' => false, 'message' => 'Database error.']);
}
$conn->set_charset('utf8mb4');

// Specialist identity and SnC access.
$specialist = null;
$st = $conn->prepare("
    SELECT s.staff_id, COALESCE(d.name, s.department, '') AS dept_name
    FROM staff s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.id = ? AND u.role IN ('Specialist','Centre Head')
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
$is_snc_profile = (
    strpos($dept_name, 'strength') !== false
    || strpos($dept_name, 'conditioning') !== false
    || strpos($dept_name, 's&c') !== false
    || strpos($dept_name, 'snc') !== false
    || $dept_name === 's and c'
);

// Registration must be actively allotted to this specialist.
$rq = $conn->prepare("SELECT id, appointment_date, appointment_time FROM registrations WHERE id = ? AND allotted_staff_id = ? AND COALESCE(appointment_status,'') IN ('Allotted','Extended') LIMIT 1");
$rq->bind_param("ii", $registration_id, $staff_id);
$rq->execute();
$reg = $rq->get_result()->fetch_assoc();
$rq->close();
if (!$reg) {
    // Fallback for reassigned clients: allow save if there is an active SnC appointment/allocation for this specialist.
    $snc_dept_id = 0;
    [$snc_dept_id] = dept_session_department_by_kind($conn, 'snc');
    if ($appointment_id <= 0) {
        $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', (int)$snc_dept_id);
    }
    [$tmp_dept_id, $tmp_dept_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, $appointment_id, '', (int)$snc_dept_id);
    $ok_snc = ($tmp_dept_id > 0 && dept_session_kind_matches_name('snc', $tmp_dept_name));
    if (!$ok_snc) {
        $sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
        if ($sa && $sa->num_rows > 0) {
            $saq = $conn->prepare("SELECT 1 FROM session_allocations WHERE registration_id = ? AND staff_id = ? AND COALESCE(session_type,'regular') = 'regular' ORDER BY updated_at DESC, id DESC LIMIT 1");
            if ($saq) {
                $saq->bind_param("ii", $registration_id, $staff_id);
                $saq->execute();
                $ok_snc = (bool)$saq->get_result()->fetch_assoc();
                $saq->close();
            }
        }
    }
    if ($ok_snc) {
        $reg = ['id' => $registration_id];
    } else {
        $conn->close();
        snc_json(['ok' => false, 'message' => 'This athlete is not in your active allotted list.']);
    }
}

if ($appointment_id <= 0) {
    $aq = $conn->prepare("SELECT id FROM appointments WHERE registration_id = ? AND staff_id = ? AND status != 'Cancelled' ORDER BY start_time DESC LIMIT 1");
    if ($aq) {
        $aq->bind_param("ii", $registration_id, $staff_id);
        $aq->execute();
        $ar = $aq->get_result();
        if ($ar && ($a = $ar->fetch_assoc())) {
            $appointment_id = (int)$a['id'];
        }
        $aq->close();
    }
}

[$session_department_id, $session_department_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, $appointment_id, '', 0);
$is_snc_session = $session_department_name !== '' && dept_session_kind_matches_name('snc', $session_department_name);
if (!$is_snc_profile && !$is_snc_session) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'Only Strength & Conditioning sessions can submit this report.']);
}
if ($session_department_id > 0 && !$is_snc_session) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'This active session is not assigned under Strength & Conditioning.']);
}

// Ensure report table exists (safe migration).
$conn->query("CREATE TABLE IF NOT EXISTS snc_session_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NULL,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    training_type ENUM('Strength', 'Power', 'Agility', 'Speed', 'Endurance', 'Recovery') NOT NULL,
    duration_mins INT NOT NULL,
    intensity VARCHAR(80) NULL,
    session_rpe INT NOT NULL,
    session_load INT NOT NULL,
    performance_metrics JSON NULL,
    sleep_quality INT NULL,
    fatigue_level INT NULL,
    muscle_soreness INT NULL,
    coach_notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_snc_appointment (appointment_id),
    INDEX idx_snc_athlete (athlete_id),
    INDEX idx_snc_specialist (specialist_id),
    INDEX idx_snc_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$col_rp = $conn->query("SHOW COLUMNS FROM snc_session_reports LIKE 'report_payload'");
if (!$col_rp || $col_rp->num_rows === 0) {
    $conn->query("ALTER TABLE snc_session_reports ADD COLUMN report_payload LONGTEXT NULL DEFAULT NULL AFTER coach_notes");
}

// Add optional locking/status columns on appointments if missing.
$col_rl = $conn->query("SHOW COLUMNS FROM appointments LIKE 'report_locked'");
if (!$col_rl || $col_rl->num_rows === 0) {
    $conn->query("ALTER TABLE appointments ADD COLUMN report_locked TINYINT(1) NOT NULL DEFAULT 0");
}
$col_ss = $conn->query("SHOW COLUMNS FROM appointments LIKE 'session_status'");
if (!$col_ss || $col_ss->num_rows === 0) {
    $conn->query("ALTER TABLE appointments ADD COLUMN session_status VARCHAR(32) NULL DEFAULT NULL");
}

$perf = [];
$ex_names = $_POST['exercise_name'] ?? null;
if (is_array($ex_names)) {
    $sets = is_array($_POST['exercise_sets'] ?? null) ? $_POST['exercise_sets'] : [];
    $reps = is_array($_POST['exercise_reps'] ?? null) ? $_POST['exercise_reps'] : [];
    $loads = is_array($_POST['exercise_load'] ?? null) ? $_POST['exercise_load'] : [];
    $rests = is_array($_POST['exercise_rest'] ?? null) ? $_POST['exercise_rest'] : [];
    $exercises = [];
    foreach ($ex_names as $i => $nm) {
        $nm = trim((string)$nm);
        if ($nm === '') {
            continue;
        }
        $repsValue = max(0, min(30, (int)($reps[$i] ?? 0)));
        $exercises[] = [
            'name' => $nm,
            'sets' => (int)($sets[$i] ?? 0),
            'reps' => $repsValue,
            'load' => trim((string)($loads[$i] ?? '')),
            'rest' => (int)($rests[$i] ?? 0),
        ];
    }
    if ($exercises !== []) {
        $perf['exercises'] = $exercises;
    }
}
if ($perf === []) {
    switch ($training_type) {
        case 'Strength':
            $perf['one_rm'] = (float)($_POST['strength_1rm'] ?? 0);
            $perf['sets'] = (int)($_POST['strength_sets'] ?? 0);
            $perf['reps'] = (int)($_POST['strength_reps'] ?? 0);
            $perf['total_load'] = (float)($_POST['strength_total_load'] ?? 0);
            break;
        case 'Agility':
            $perf['t_test_time'] = (float)($_POST['agility_t_test'] ?? 0);
            $perf['illinois_test'] = (float)($_POST['agility_illinois'] ?? 0);
            $perf['shuttle_run'] = (float)($_POST['agility_shuttle_run'] ?? 0);
            break;
        case 'Endurance':
            $perf['estimated_vo2max'] = (float)($_POST['endurance_vo2max'] ?? 0);
            $perf['yoyo_test_level'] = trim((string)($_POST['endurance_yoyo_level'] ?? ''));
            $perf['total_distance'] = (float)($_POST['endurance_total_distance'] ?? 0);
            break;
        case 'Speed':
        case 'Power':
        case 'Recovery':
            $perf['sprint_10m_time'] = (float)($_POST['speed_10m_time'] ?? 0);
            $perf['sprint_30m_time'] = (float)($_POST['speed_30m_time'] ?? 0);
            $perf['vertical_jump'] = (float)($_POST['power_vertical_jump'] ?? 0);
            $perf['power_output'] = (float)($_POST['power_output'] ?? 0);
            break;
    }
}
$performance_metrics = json_encode($perf, JSON_UNESCAPED_UNICODE);
if ($performance_metrics === false) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'Could not encode performance metrics.']);
}

$report_payload_db = $report_payload_raw !== '' ? $report_payload_raw : null;
if ($report_payload_db !== null) {
    json_decode($report_payload_raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $conn->close();
        snc_json(['ok' => false, 'message' => 'Invalid report payload JSON.']);
    }
}

$apt_id_nullable = $appointment_id > 0 ? $appointment_id : null;
$ins = $conn->prepare("
    INSERT INTO snc_session_reports
    (appointment_id, athlete_id, specialist_id, training_type, duration_mins, intensity, session_rpe, session_load, performance_metrics, sleep_quality, fatigue_level, muscle_soreness, coach_notes, report_payload, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
");
if (!$ins) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'Insert preparation failed.']);
}
$ins->bind_param(
    "iiisisiisiiiss",
    $apt_id_nullable,
    $registration_id,
    $staff_id,
    $training_type,
    $duration_mins,
    $intensity,
    $session_rpe,
    $session_load,
    $performance_metrics,
    $sleep_quality,
    $fatigue_level,
    $muscle_soreness,
    $coach_notes,
    $report_payload_db
);
$ok = $ins->execute();
$ins->close();

if (!$ok) {
    $conn->close();
    snc_json(['ok' => false, 'message' => 'Could not save SnC report.']);
}

if ($appointment_id > 0) {
    $up = $conn->prepare("UPDATE appointments SET report_locked = 1, session_status = 'Completed' WHERE id = ?");
    if ($up) {
        $up->bind_param("i", $appointment_id);
        $up->execute();
        $up->close();
    }
}

$conn->close();
snc_json([
    'ok' => true,
    'message' => 'SnC session report saved and finalized.',
    'redirect' => 'specialist_dashboard.php#specialist'
]);


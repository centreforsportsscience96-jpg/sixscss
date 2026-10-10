<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if (function_exists('mysqli_report')) {
    mysqli_report(defined('MYSQLI_REPORT_OFF') ? MYSQLI_REPORT_OFF : 0);
}

function nutrition_json(array $payload): void
{
    echo json_encode($payload);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    nutrition_json(['ok' => false, 'message' => 'Unauthorized']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    nutrition_json(['ok' => false, 'message' => 'Invalid method']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_POST['registration_id'] ?? 0);
$appointment_id = (int)($_POST['appointment_id'] ?? 0);
$requested_department_id = (int)($_POST['department_id'] ?? 0);
$edit_report_id = (int)($_POST['edit_report_id'] ?? 0);
$payload_json = (string)($_POST['report_payload'] ?? '');
if ($registration_id <= 0 || trim($payload_json) === '') {
    nutrition_json(['ok' => false, 'message' => 'Missing report data.']);
}

$decoded = json_decode($payload_json, true);
if (!is_array($decoded)) {
    nutrition_json(['ok' => false, 'message' => 'Invalid report payload.']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    nutrition_json(['ok' => false, 'message' => 'Database error.']);
}
$conn->set_charset('utf8mb4');
require_once __DIR__ . '/includes/report_edit_access.php';
report_edit_ensure_tables($conn);
$conn->query("CREATE TABLE IF NOT EXISTS nutrition_session_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NULL,
    department_id INT NULL,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    report_payload LONGTEXT NULL,
    specialist_free_edit_used TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_nutrition_appointment (appointment_id),
    INDEX idx_nutrition_department (department_id),
    INDEX idx_nutrition_athlete (athlete_id),
    INDEX idx_nutrition_specialist (specialist_id),
    INDEX idx_nutrition_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
dept_session_ensure_report_department_column($conn, 'nutrition_session_reports');
report_edit_ensure_specialist_free_edit_column($conn, 'nutrition_session_reports');
$col_payload = $conn->query("SHOW COLUMNS FROM nutrition_session_reports LIKE 'report_payload'");
if (!$col_payload || $col_payload->num_rows === 0) {
    @$conn->query("ALTER TABLE nutrition_session_reports ADD COLUMN report_payload LONGTEXT NULL AFTER specialist_id");
}

$st = $conn->prepare("
    SELECT s.staff_id, COALESCE(d.name, s.department, '') AS dept_name
    FROM staff s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.id = ? AND u.role IN ('Specialist','Centre Head')
    LIMIT 1
");
if (!$st) {
    $conn->close();
    nutrition_json(['ok' => false, 'message' => 'Specialist profile could not be verified.']);
}
$st->bind_param("i", $user_id);
$st->execute();
$res = $st->get_result();
$spec = $res ? $res->fetch_assoc() : null;
$st->close();
if (!$spec) {
    $conn->close();
    nutrition_json(['ok' => false, 'message' => 'Specialist profile not found.']);
}
$staff_id = (int)$spec['staff_id'];
$dept = strtolower(trim((string)$spec['dept_name']));
$is_nutrition = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('nutrition', (string) ($mapped_department['name'] ?? ''))) {
        $is_nutrition = true;
        break;
    }
}
$is_nutrition = $is_nutrition || dept_session_kind_matches_name('nutrition', $dept);
if (!$is_nutrition) {
    $conn->close();
    nutrition_json(['ok' => false, 'message' => 'Only Nutrition specialists can save this report.']);
}

if ($appointment_id <= 0) {
    $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
}

$session_department_id = 0;
$session_department_name = '';
$ok_session = false;
if ($appointment_id > 0) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'nutrition');
}
if (!$ok_session) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_allocation_history_kind($conn, $registration_id, $staff_id, 'nutrition', $requested_department_id);
}
if (!$ok_session) {
    [$ok_history, $history_dept_id, $history_dept_name] = dept_session_authorize_history_kind($conn, $registration_id, $staff_id, 'nutrition', $requested_department_id);
    if ($ok_history) {
        $ok_session = true;
        $session_department_id = (int)$history_dept_id;
        $session_department_name = (string)$history_dept_name;
    }
}
if (!$ok_session) {
    $conn->close();
    nutrition_json(['ok' => false, 'message' => 'This active session is not assigned under Nutrition.']);
}

$reg = null;
$rq = $conn->prepare("SELECT id FROM registrations WHERE id = ? LIMIT 1");
if ($rq) {
    $rq->bind_param("i", $registration_id);
    $rq->execute();
    $res = $rq->get_result();
    $reg = $res ? $res->fetch_assoc() : null;
    $rq->close();
}
if (!$reg) {
    $conn->close();
    nutrition_json(['ok' => false, 'message' => 'Athlete record not found.']);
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

if ($edit_report_id > 0) {
    $chk = $conn->prepare("SELECT id, athlete_id, specialist_id, appointment_id, department_id, specialist_free_edit_used FROM nutrition_session_reports WHERE id = ? LIMIT 1");
    if (!$chk) {
        $conn->close();
        nutrition_json(['ok' => false, 'message' => 'Could not verify report.']);
    }
    $chk->bind_param("i", $edit_report_id);
    $chk->execute();
    $res = $chk->get_result();
    $existing = $res ? $res->fetch_assoc() : null;
    $chk->close();
    if (!$existing || (int)$existing['athlete_id'] !== $registration_id || (int)$existing['specialist_id'] !== $staff_id) {
        $conn->close();
        nutrition_json(['ok' => false, 'message' => 'Report not found.']);
    }
    $existing_department_id = (int) ($existing['department_id'] ?? 0);
    $existing_department_name = '';
    if ($existing_department_id > 0) {
        $existing_department_name = dept_session_department_name_by_id($conn, $existing_department_id);
    }
    if ($existing_department_name === '' && (int)($existing['appointment_id'] ?? 0) > 0) {
        [, $existing_department_name] = dept_session_appointment_department($conn, (int)($existing['appointment_id'] ?? 0));
    }
    if ($existing_department_name !== '' && !dept_session_kind_matches_name('nutrition', $existing_department_name)) {
        $conn->close();
        nutrition_json(['ok' => false, 'message' => 'This report does not belong to a Nutrition session.']);
    }
    $nutrition_has_grant = report_edit_has_active_grant($conn, $user_id, 'nutrition_report', $edit_report_id);
    $nutrition_free_used = (int) ($existing['specialist_free_edit_used'] ?? 0);
    if (!$nutrition_has_grant && $nutrition_free_used !== 0) {
        $conn->close();
        nutrition_json(['ok' => false, 'message' => 'Edit access is required to update this report.']);
    }
    $up = $conn->prepare("UPDATE nutrition_session_reports SET report_payload = ?, specialist_free_edit_used = 1 WHERE id = ?");
    if (!$up) {
        $conn->close();
        nutrition_json(['ok' => false, 'message' => 'Update failed.']);
    }
    $up->bind_param("si", $payload_json, $edit_report_id);
    $ok = $up->execute();
    $up->close();
    if ($ok && $nutrition_has_grant) {
        report_edit_consume_grant($conn, $user_id, 'nutrition_report', $edit_report_id);
    }
} else {
    $ins = $conn->prepare("INSERT INTO nutrition_session_reports (appointment_id, athlete_id, specialist_id, report_payload, department_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    if (!$ins) {
        $conn->close();
        nutrition_json(['ok' => false, 'message' => 'Insert failed.']);
    }
    $apt_nullable = $appointment_id > 0 ? $appointment_id : null;
    $ins->bind_param("iiisi", $apt_nullable, $registration_id, $staff_id, $payload_json, $session_department_id);
    $ok = $ins->execute();
    $ins->close();
}

if (!$ok) {
    $conn->close();
    nutrition_json(['ok' => false, 'message' => 'Could not save report.']);
}

if ($appointment_id > 0) {
    $col_rl = $conn->query("SHOW COLUMNS FROM appointments LIKE 'report_locked'");
    if (!$col_rl || $col_rl->num_rows === 0) {
        $conn->query("ALTER TABLE appointments ADD COLUMN report_locked TINYINT(1) NOT NULL DEFAULT 0");
    }
    $col_ss = $conn->query("SHOW COLUMNS FROM appointments LIKE 'session_status'");
    if (!$col_ss || $col_ss->num_rows === 0) {
        $conn->query("ALTER TABLE appointments ADD COLUMN session_status VARCHAR(32) NULL DEFAULT NULL");
    }
    $up = $conn->prepare("UPDATE appointments SET report_locked = 1, session_status = 'Completed' WHERE id = ?");
    if ($up) {
        $up->bind_param("i", $appointment_id);
        $up->execute();
        $up->close();
    }
}

if ($edit_report_id <= 0) {
    $upd_reg = $conn->prepare("UPDATE registrations SET appointment_date = NULL, appointment_time = NULL WHERE id = ? AND allotted_staff_id = ?");
    if ($upd_reg) {
        $upd_reg->bind_param("ii", $registration_id, $staff_id);
        $upd_reg->execute();
        $upd_reg->close();
    }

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
}

$redirect = 'specialist_dashboard.php#specialist';
if ($edit_report_id > 0) {
    $redirect = 'nutrition_session_report.php?registration_id=' . $registration_id . '&view_report_id=' . $edit_report_id . '&source=dashboard';
}
$conn->close();
nutrition_json(['ok' => true, 'message' => 'Nutrition report saved.', 'redirect' => $redirect]);

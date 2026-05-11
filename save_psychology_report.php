<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if (function_exists('mysqli_report')) {
    mysqli_report(defined('MYSQLI_REPORT_OFF') ? MYSQLI_REPORT_OFF : 0);
}

function psych_json(array $payload): void
{
    echo json_encode($payload);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    psych_json(['ok' => false, 'message' => 'Unauthorized']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    psych_json(['ok' => false, 'message' => 'Invalid method']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_POST['registration_id'] ?? 0);
$appointment_id = (int)($_POST['appointment_id'] ?? 0);
$requested_department_id = (int)($_POST['department_id'] ?? 0);
$edit_report_id = (int)($_POST['edit_report_id'] ?? 0);
$payload_json = (string)($_POST['report_payload'] ?? '');
if ($registration_id <= 0 || trim($payload_json) === '') {
    psych_json(['ok' => false, 'message' => 'Missing report data.']);
}

$decoded = json_decode($payload_json, true);
if (!is_array($decoded)) {
    psych_json(['ok' => false, 'message' => 'Invalid report payload.']);
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    psych_json(['ok' => false, 'message' => 'Database error.']);
}
$conn->set_charset('utf8mb4');
require_once __DIR__ . '/includes/report_edit_access.php';
report_edit_ensure_tables($conn);
$conn->query("CREATE TABLE IF NOT EXISTS psychology_session_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NULL,
    department_id INT NULL,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    report_payload LONGTEXT NULL,
    specialist_free_edit_used TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_psych_appointment (appointment_id),
    INDEX idx_psych_department (department_id),
    INDEX idx_psych_athlete (athlete_id),
    INDEX idx_psych_specialist (specialist_id),
    INDEX idx_psych_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
dept_session_ensure_report_department_column($conn, 'psychology_session_reports');
report_edit_ensure_specialist_free_edit_column($conn, 'psychology_session_reports');
$col_payload = $conn->query("SHOW COLUMNS FROM psychology_session_reports LIKE 'report_payload'");
if (!$col_payload || $col_payload->num_rows === 0) {
    @$conn->query("ALTER TABLE psychology_session_reports ADD COLUMN report_payload LONGTEXT NULL AFTER specialist_id");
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
    psych_json(['ok' => false, 'message' => 'Specialist profile could not be verified.']);
}
$st->bind_param("i", $user_id);
$st->execute();
$res = $st->get_result();
$spec = $res ? $res->fetch_assoc() : null;
$st->close();
if (!$spec) {
    $conn->close();
    psych_json(['ok' => false, 'message' => 'Specialist profile not found.']);
}
$staff_id = (int)$spec['staff_id'];
$dept = strtolower(trim((string)$spec['dept_name']));
$is_psych = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('psych', (string) ($mapped_department['name'] ?? ''))) {
        $is_psych = true;
        break;
    }
}
$is_psych = $is_psych || dept_session_kind_matches_name('psych', $dept);
if (!$is_psych) {
    $conn->close();
    psych_json(['ok' => false, 'message' => 'Only Psychology specialists can save this report.']);
}

if ($appointment_id <= 0) {
    $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
}

[$session_department_id, $session_department_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, $appointment_id, '', $requested_department_id);
if ($session_department_id > 0 && !dept_session_kind_matches_name('psych', $session_department_name)) {
    $cur = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND allotted_staff_id = ? AND COALESCE(appointment_status,'') IN ('Allotted','Extended') LIMIT 1");
    $is_current_psych_allotment = false;
    if ($cur) {
        $cur->bind_param("ii", $registration_id, $staff_id);
        $cur->execute();
        $is_current_psych_allotment = (bool)$cur->get_result()->fetch_assoc();
        $cur->close();
    }
    if ($is_current_psych_allotment) {
        [$psych_dept_id, $psych_dept_name] = dept_session_department_by_kind($conn, 'psych');
        $session_department_id = $psych_dept_id;
        $session_department_name = $psych_dept_name !== '' ? $psych_dept_name : 'Psychology';
        $appointment_id = 0;
    } else {
        $conn->close();
        psych_json(['ok' => false, 'message' => 'This active session is not assigned under Psychology.']);
    }
}

// Allow HOD or allotted specialist
$is_hod_of_dept = false;
$u_hod_q = $conn->prepare("SELECT is_hod, department_id FROM users WHERE id = ? LIMIT 1");
$u_hod = [];
if ($u_hod_q) {
    $u_hod_q->bind_param("i", $user_id);
    $u_hod_q->execute();
    $res = $u_hod_q->get_result();
    $u_hod = $res ? $res->fetch_assoc() : [];
    $u_hod_q->close();
}
$is_hod_of_dept = !empty($u_hod['is_hod']);

if ($is_hod_of_dept) {
    // HOD can save reports for any patient that belongs to their department
    $hod_dept_id = (int)($u_hod['department_id'] ?? 0);
    $rq = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND (allotted_staff_id = ? OR allotted_department_id = ? OR referred_to_department_id = ?) LIMIT 1");
    if ($rq) {
        $rq->bind_param("iiii", $registration_id, $staff_id, $hod_dept_id, $hod_dept_id);
    }
} else {
    // Normal specialist can only save for patients specifically allotted to them
    $rq = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND allotted_staff_id = ? AND COALESCE(appointment_status,'') IN ('Allotted','Extended') LIMIT 1");
    if ($rq) {
        $rq->bind_param("ii", $registration_id, $staff_id);
    }
}

$reg = null;
if ($rq) {
    $rq->execute();
    $res = $rq->get_result();
    $reg = $res ? $res->fetch_assoc() : null;
    $rq->close();
}

if (!$reg && !$is_hod_of_dept) {
    // Fallback for reassigned clients: allow save if there is an active Psychology appointment/allocation for this specialist.
    if ($requested_department_id <= 0) {
        [$psych_dept_id] = dept_session_department_by_kind($conn, 'psych');
        $requested_department_id = (int)$psych_dept_id;
        if ($requested_department_id <= 0) {
            foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $md) {
                $md_id = (int)($md['id'] ?? 0);
                $md_name = (string)($md['name'] ?? '');
                if ($md_id > 0 && dept_session_kind_matches_name('psych', $md_name)) {
                    $requested_department_id = $md_id;
                    break;
                }
            }
        }
    }
    if ($appointment_id <= 0) {
        $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
    }
    [$tmp_dept_id, $tmp_dept_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, $appointment_id, '', $requested_department_id);
    $ok_psych = ($tmp_dept_id > 0 && dept_session_kind_matches_name('psych', $tmp_dept_name));
    if (!$ok_psych) {
        $sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
        if ($sa && $sa->num_rows > 0) {
            $saq = $conn->prepare("SELECT 1 FROM session_allocations WHERE registration_id = ? AND staff_id = ? AND COALESCE(session_type,'regular') = 'regular' ORDER BY updated_at DESC, id DESC LIMIT 1");
            if ($saq) {
                $saq->bind_param("ii", $registration_id, $staff_id);
                $saq->execute();
                $ok_psych = (bool)$saq->get_result()->fetch_assoc();
                $saq->close();
            }
        }
    }
    if ($ok_psych) {
        $reg = ['id' => $registration_id];
    }
}

if (!$reg && !$is_hod_of_dept) {
    // Final fallback (Reports list / reassignment): allow save if this specialist has any regular session_allocation for athlete.
    $sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa && $sa->num_rows > 0) {
        $saq = $conn->prepare("SELECT 1 FROM session_allocations WHERE registration_id = ? AND staff_id = ? AND COALESCE(session_type,'regular') = 'regular' ORDER BY updated_at DESC, id DESC LIMIT 1");
        if ($saq) {
            $saq->bind_param("ii", $registration_id, $staff_id);
            $saq->execute();
            $has_any_allocation = (bool)$saq->get_result()->fetch_assoc();
            $saq->close();
            if ($has_any_allocation) {
                if ($requested_department_id <= 0) {
                    [$psych_dept_id] = dept_session_department_by_kind($conn, 'psych');
                    $requested_department_id = (int)$psych_dept_id;
                    if ($requested_department_id <= 0) {
                        foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $md) {
                            $md_id = (int)($md['id'] ?? 0);
                            $md_name = (string)($md['name'] ?? '');
                            if ($md_id > 0 && dept_session_kind_matches_name('psych', $md_name)) {
                                $requested_department_id = $md_id;
                                break;
                            }
                        }
                    }
                }
                $reg = ['id' => $registration_id];
            }
        }
    }
}

if (!$reg) {
    $conn->close();
    psych_json(['ok' => false, 'message' => 'Athlete is not in your active allotted list or department queue.']);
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
    $chk = $conn->prepare("SELECT id, athlete_id, specialist_id, appointment_id, department_id, specialist_free_edit_used FROM psychology_session_reports WHERE id = ? LIMIT 1");
    if (!$chk) {
        $conn->close();
        psych_json(['ok' => false, 'message' => 'Could not verify report.']);
    }
    $chk->bind_param("i", $edit_report_id);
    $chk->execute();
    $res = $chk->get_result();
    $existing = $res ? $res->fetch_assoc() : null;
    $chk->close();
    if (!$existing || (int)$existing['athlete_id'] !== $registration_id || (int)$existing['specialist_id'] !== $staff_id) {
        $conn->close();
        psych_json(['ok' => false, 'message' => 'Report not found.']);
    }
    $existing_department_id = (int) ($existing['department_id'] ?? 0);
    $existing_department_name = '';
    if ($existing_department_id > 0) {
        $dpt = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
        if ($dpt) {
            $dpt->bind_param('i', $existing_department_id);
            $dpt->execute();
            $drow = $dpt->get_result()->fetch_assoc();
            $dpt->close();
            $existing_department_name = trim((string) ($drow['name'] ?? ''));
        }
    }
    if ($existing_department_name === '') {
        [, $existing_department_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, (int) ($existing['appointment_id'] ?? 0));
    }
    if ($existing_department_name !== '' && !dept_session_kind_matches_name('psych', $existing_department_name)) {
        $conn->close();
        psych_json(['ok' => false, 'message' => 'This report does not belong to a Psychology session.']);
    }
    $psych_has_grant = report_edit_has_active_grant($conn, $user_id, 'psychology_report', $edit_report_id);
    $psych_free_used = (int) ($existing['specialist_free_edit_used'] ?? 0);
    if (!$psych_has_grant && $psych_free_used !== 0) {
        $conn->close();
        psych_json(['ok' => false, 'message' => 'Edit access is required to update this report.']);
    }
    $up = $conn->prepare("UPDATE psychology_session_reports SET report_payload = ?, specialist_free_edit_used = 1 WHERE id = ?");
    if (!$up) {
        $conn->close();
        psych_json(['ok' => false, 'message' => 'Update failed.']);
    }
    $up->bind_param("si", $payload_json, $edit_report_id);
    $ok = $up->execute();
    $up->close();
    if ($ok && $psych_has_grant) {
        report_edit_consume_grant($conn, $user_id, 'psychology_report', $edit_report_id);
    }
} else {
    $ins = $conn->prepare("INSERT INTO psychology_session_reports (appointment_id, athlete_id, specialist_id, report_payload, department_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    if (!$ins) {
        $conn->close();
        psych_json(['ok' => false, 'message' => 'Insert failed.']);
    }
    $apt_nullable = $appointment_id > 0 ? $appointment_id : null;
    $ins->bind_param("iiisi", $apt_nullable, $registration_id, $staff_id, $payload_json, $session_department_id);
    $ok = $ins->execute();
    $ins->close();
}

if (!$ok) {
    $conn->close();
    psych_json(['ok' => false, 'message' => 'Could not save report.']);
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

// Clear the active session slot from registrations so the athlete can book their next session directly
if ($edit_report_id <= 0) {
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
}

$redirect = 'specialist_dashboard.php#specialist';
if ($edit_report_id > 0) {
    $redirect = 'psychology_session_report.php?registration_id=' . $registration_id . '&view_report_id=' . $edit_report_id . '&source=dashboard';
}
$conn->close();
psych_json(['ok' => true, 'message' => 'Psychology report saved.', 'redirect' => $redirect]);


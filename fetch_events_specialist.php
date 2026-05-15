<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode([]);
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode([]);
    exit;
}

$filter_staff_request = isset($_GET['filter_staff_id']) ? (int) $_GET['filter_staff_id'] : 0;
$is_super_user_specialist_view = function_exists('rbac_is_super_user_specialist_view') && rbac_is_super_user_specialist_view();
$requested_hod_department_id = $is_super_user_specialist_view
    ? (int)($_GET['hod_department_id'] ?? ($_SESSION['super_user_hod_department_id'] ?? 0))
    : 0;

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode([]);
    exit;
}

// Build an assignment map from appointment_requests to use as the source of truth for filtering all sources
$assignment_truth = [];
$at_res = $conn->query("SELECT registration_id, requested_date, slot_start_time, assigned_staff_id FROM appointment_requests WHERE status IN ('pending', 'assigned', 'auto_assigned', 'booked')");
if ($at_res) {
    while ($at_row = $at_res->fetch_assoc()) {
        $at_time = substr((string)$at_row['slot_start_time'], 0, 5);
        $at_key = (int)$at_row['registration_id'] . '|' . $at_row['requested_date'] . '|' . $at_time;
        $assignment_truth[$at_key] = (int)$at_row['assigned_staff_id'];
    }
}

$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE staff ADD COLUMN user_id INT NULL DEFAULT NULL AFTER staff_id");
}

// Resolve staff_id for this user, and whether they are HOD (then we show all in department)
$staff_id = null;
$is_hod = false;
$hod_department_id = null;
$has_hod = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
$has_dept = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'")->num_rows > 0;
$user_cols = "id";
if ($has_hod) $user_cols .= ", is_hod";
if ($has_dept) $user_cols .= ", department_id";
$has_staff_col = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'")->num_rows > 0;
if ($has_staff_col) $user_cols .= ", staff_id";
$stmt_u = $conn->prepare("SELECT " . $user_cols . " FROM users WHERE id = ? AND role IN ('Specialist', 'Centre Head', 'Department Head')");
if ($stmt_u) {
    $stmt_u->bind_param("i", $user_id);
    $stmt_u->execute();
    $ru = $stmt_u->get_result();
    if ($ru && $ru->num_rows > 0) {
        $urow = $ru->fetch_assoc();
        if ($has_staff_col && !empty($urow['staff_id'])) $staff_id = (int)$urow['staff_id'];
        if ($has_hod && !empty($urow['is_hod'])) $is_hod = true;
        if ($has_dept && !empty($urow['department_id'])) $hod_department_id = (int)$urow['department_id'];
    }
    $stmt_u->close();
}

if ($is_super_user_specialist_view && $requested_hod_department_id > 0) {
    // Super User emulation does not have specialist/staff rows; force HOD scope to selected department.
    $is_hod = true;
    $hod_department_id = $requested_hod_department_id;
    $_SESSION['super_user_hod_department_id'] = $hod_department_id;
}
if ($staff_id === null) {
    $stmt_s = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    if ($stmt_s) {
        $stmt_s->bind_param("i", $user_id);
        $stmt_s->execute();
        $rs = $stmt_s->get_result();
        if ($rs && $rs->num_rows > 0) $staff_id = (int)$rs->fetch_assoc()['staff_id'];
        $stmt_s->close();
    }
}

// Staff IDs to include: only this specialist, or all specialists in department if HOD
$staff_ids = [];
if ($is_hod && $hod_department_id > 0) {
    $st = $conn->prepare("SELECT s.staff_id FROM staff s INNER JOIN users u ON u.id = s.user_id WHERE u.role = 'Specialist' AND u.department_id = ?");
    if ($st) {
        $st->bind_param("i", $hod_department_id);
        $st->execute();
        $rr = $st->get_result();
        while ($rr && $row = $rr->fetch_assoc()) $staff_ids[] = (int)$row['staff_id'];
        $st->close();
    }
    if (empty($staff_ids) && $staff_id !== null) $staff_ids = [$staff_id];
} elseif ($staff_id !== null) {
    $staff_ids = [$staff_id];
}

// HOD only: narrow calendar to one department specialist (must belong to same department list).
if ($is_hod && $filter_staff_request > 0 && !empty($staff_ids)) {
    if (in_array($filter_staff_request, $staff_ids, true)) {
        $staff_ids = [$filter_staff_request];
    }
}

$events = [];
$event_dedupe = [];
$event_seen = function($registration_id, $start) use (&$event_dedupe) {
    if (empty($registration_id) || empty($start)) {
        return false;
    }
    // Normalize T9:00 to T09:00 for consistent deduplication
    $parts = explode('T', (string)$start);
    if (count($parts) === 2) {
        $date = $parts[0];
        $time = $parts[1];
        if (preg_match('/^(\d):/', $time)) {
            $time = '0' . $time;
        }
        $start = $date . 'T' . $time;
    }
    $key = (int)$registration_id . '|' . substr((string)$start, 0, 16);
    if (isset($event_dedupe[$key])) {
        return true;
    }
    $event_dedupe[$key] = true;
    return false;
};

// 1) Schedule blocks: for this specialist only, or all in department if HOD
if (!empty($staff_ids)) {
    $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
    $sql = "SELECT sb.schedule_date, sb.schedule_hour, sb.status, s.full_name, s.role 
            FROM schedule_blocks sb 
            JOIN staff s ON sb.staff_id = s.staff_id 
            WHERE sb.staff_id IN ($placeholders)";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param(str_repeat('i', count($staff_ids)), ...$staff_ids);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $start_datetime = $row['schedule_date'] . 'T' . $row['schedule_hour'];
                $end_datetime = date('Y-m-d\TH:i:s', strtotime($start_datetime . ' +1 hour'));
                $color = '#16a34a';
                if ($row['status'] == 'Blocked') $color = '#2563eb';
                $events[] = [
                    'title' => $row['full_name'] . ' (' . $row['status'] . ')',
                    'start' => $start_datetime,
                    'end' => $end_datetime,
                    'backgroundColor' => $color,
                    'borderColor' => $color,
                    'textColor' => '#ffffff',
                    'extendedProps' => [
                        'type' => 'schedule_block',
                    ],
                ];
            }
        }
    }
}

// 1.5) Appointments table: Modern scheduler bookings
$tbl_appts = $conn->query("SHOW TABLES LIKE 'appointments'");
if ($tbl_appts && $tbl_appts->num_rows > 0 && !empty($staff_ids)) {
    $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
    $sql_appts = "SELECT a.id, a.registration_id, a.staff_id, a.department_id, a.service_type, a.resource_id, a.start_time, a.end_time, a.status,
                         r.full_name AS patient_name, r.email AS patient_email, s.full_name AS specialist_name, d.name AS department_name
                  FROM appointments a
                  LEFT JOIN registrations r ON r.id = a.registration_id
                  LEFT JOIN staff s ON s.staff_id = a.staff_id
                  LEFT JOIN departments d ON d.id = a.department_id
                  WHERE a.staff_id IN ($placeholders) AND a.status IN ('Completed', 'No-Show')
                  ORDER BY a.start_time ASC";
    $stmt_appts = $conn->prepare($sql_appts);
    if ($stmt_appts) {
        $stmt_appts->bind_param(str_repeat('i', count($staff_ids)), ...$staff_ids);
        $stmt_appts->execute();
        $res_appts = $stmt_appts->get_result();
        while ($row = $res_appts->fetch_assoc()) {
            $start = str_replace(' ', 'T', $row['start_time']);
            $end = str_replace(' ', 'T', $row['end_time']);

            if ($event_seen($row['registration_id'], $start)) {
                continue;
            }

            // Only keep completed/no-show here; scheduled bookings come from appointment_requests.

            $title = ($row['patient_name'] ?: 'Athlete') . ' – ' . ($row['service_type'] ?: 'Session');
            if ($is_hod && count($staff_ids) > 1) {
                $title .= ' (' . ($row['specialist_name'] ?: '') . ')';
            }
            $color = '#2563eb';
            if ($row['status'] === 'Completed') $color = '#4b5563';
            if ($row['status'] === 'No-Show') $color = '#dc2626';
            
            $events[] = [
                'id' => 'app-' . $row['id'],
                'title' => $title,
                'start' => $start,
                'end' => $end,
                'backgroundColor' => $color,
                'borderColor' => $color,
                'textColor' => '#ffffff',
                'extendedProps' => [
                    'type' => 'appointment',
                    'appointmentId' => (int)$row['id'],
                    'registrationId' => (int)$row['registration_id'],
                    'staffId' => (int)$row['staff_id'],
                    'patientName' => $row['patient_name'],
                    'patientEmail' => $row['patient_email'] ?? '',
                    'specialistName' => $row['specialist_name'],
                    'departmentName' => $row['department_name'],
                    'serviceType' => $row['service_type'],
                    'status' => $row['status'],
                    'resourceId' => (int)($row['resource_id'] ?? 0),
                ],
            ];
        }
        $stmt_appts->close();
    }
}

// 1.6) Appointment requests (pending + booked/assigned) - MOVED UP TO BE PRIMARY SOURCE
$tbl_ar = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
if ($tbl_ar && $tbl_ar->num_rows > 0) {
    $ar_where = ["LOWER(TRIM(ar.status)) IN ('pending','assigned','auto_assigned','booked')"];
    $ar_params = [];
    $ar_types = '';

    if ($is_hod && $hod_department_id > 0) {
        $ar_where[] = "ar.department_id = ?";
        $ar_params[] = $hod_department_id;
        $ar_types .= 'i';
    } elseif ($staff_id !== null) {
        // For specialists: show appointment requests for their primary assignment OR any departments they're mapped to
        $mapped_depts = [];
        $udm_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
        if ($udm_check && $udm_check->num_rows > 0) {
            $udm_stmt = $conn->prepare("SELECT DISTINCT department_id FROM user_department_mapping WHERE user_id = (SELECT user_id FROM staff WHERE staff_id = ? LIMIT 1)");
            if ($udm_stmt) {
                $udm_stmt->bind_param('i', $staff_id);
                $udm_stmt->execute();
                $udm_result = $udm_stmt->get_result();
                while ($udm_row = $udm_result->fetch_assoc()) {
                    $mapped_depts[] = (int)$udm_row['department_id'];
                }
                $udm_stmt->close();
            }
        }
        
        if (!empty($mapped_depts)) {
            $dept_placeholders = implode(',', array_fill(0, count($mapped_depts), '?'));
            $ar_where[] = "(ar.assigned_staff_id = ? OR (ar.assigned_staff_id IS NULL AND ar.department_id IN ($dept_placeholders)))";
            $ar_params[] = $staff_id;
            $ar_params = array_merge($ar_params, $mapped_depts);
            $ar_types .= 'i' . str_repeat('i', count($mapped_depts));
        } else {
            // Fallback if no user_department_mapping exists
            $ar_where[] = "(ar.assigned_staff_id = ? OR (ar.assigned_staff_id IS NULL AND ar.department_id = (SELECT u.department_id FROM users u INNER JOIN staff s ON s.user_id = u.id WHERE s.staff_id = ? LIMIT 1)))";
            $ar_params[] = $staff_id;
            $ar_params[] = $staff_id;
            $ar_types .= 'ii';
        }
    }

    $ar_sql = "SELECT ar.id, ar.registration_id, ar.department_id, ar.requested_date, ar.slot_start_time, ar.slot_end_time, ar.status, ar.assigned_staff_id,
                      r.full_name AS patient_name, d.name AS department_name, s.full_name AS specialist_name
               FROM appointment_requests ar
               INNER JOIN registrations r ON r.id = ar.registration_id
               LEFT JOIN departments d ON d.id = ar.department_id
               LEFT JOIN staff s ON s.staff_id = ar.assigned_staff_id
               WHERE " . implode(' AND ', $ar_where);
    
    $ar_stmt = $conn->prepare($ar_sql);
    if ($ar_stmt) {
        if ($ar_types !== '') $ar_stmt->bind_param($ar_types, ...$ar_params);
        $ar_stmt->execute();
        $ar_res = $ar_stmt->get_result();
        while ($row = $ar_res->fetch_assoc()) {
            $status = strtolower(trim((string)($row['status'] ?? '')));
            $date = $row['requested_date'];
            $start_time = $row['slot_start_time'];
            $end_time = $row['slot_end_time'];
            
            $start = $date . 'T' . $start_time;
            $end = $date . 'T' . $end_time;

            if ($event_seen($row['registration_id'], $start)) {
                continue;
            }
            
            $spec_name = $row['specialist_name'] ?: ($row['department_name'] ?: 'Unassigned');
            $title = ($row['patient_name'] ?: 'Athlete') . ' - ' . $spec_name;
            $event_type = ($status === 'pending') ? 'appointment_request' : 'appointment';
            
            // Standard colors
            $color = '#2563eb'; // Blue for pending
            $report_url = '';
            $resolved_dept_id = (int)$row['department_id'];
            if ($status === 'booked' || $status === 'assigned' || $status === 'auto_assigned') {
                $color = '#059669'; // Green for booked/assigned (Allotted)
                $title = ($row['patient_name'] ?: 'Athlete') . ' - Allotted';
                if ($is_hod && count($staff_ids) > 1) {
                    $title .= ' (' . $spec_name . ')';
                }

                // Resolve reporting context for 'allotted' appearance
                if (function_exists('dept_session_resolve_department')) {
                    [$r_dept_id, $r_dept_name] = dept_session_resolve_department($conn, (int)$row['registration_id'], (int)$row['assigned_staff_id'], 0, $date, (int)$row['department_id']);
                    [$report_dept_id, $report_dept_name, $report_dept_kind] = dept_session_staff_report_department_for_session($conn, (int)$row['assigned_staff_id'], $r_dept_name, (int)$r_dept_id);
                    if ($report_dept_kind !== '') {
                        $r_dept_id = (int)$report_dept_id;
                        $r_dept_name = $report_dept_name;
                    }
                    $resolved_dept_id = $r_dept_id;
                    $report_url = dept_session_report_url_for_department($conn, (int)$row['registration_id'], $r_dept_name, 0, $r_dept_id, 'scheduler');
                }
            }

            $events[] = [
                'id' => 'req-' . $row['id'],
                'title' => $title,
                'start' => $start,
                'end' => $end,
                'backgroundColor' => $color,
                'borderColor' => $color,
                'textColor' => '#ffffff',
                'extendedProps' => [
                    'type' => ($status === 'booked' || $status === 'assigned' || $status === 'auto_assigned') ? 'allotted' : $event_type,
                    'requestId' => (int)$row['id'],
                    'registrationId' => (int)$row['registration_id'],
                    'staffId' => (int)$row['assigned_staff_id'],
                    'patientName' => $row['patient_name'],
                    'specialistName' => $row['specialist_name'],
                    'departmentName' => $row['department_name'],
                    'departmentId' => $resolved_dept_id,
                    'status' => $row['status'],
                    'reportUrl' => $report_url,
                ],
            ];
        }
        $ar_stmt->close();
    }
}

// 1.7) Session Allocations table: Modern mapping for allotted/counselling
$tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($tbl_sa && $tbl_sa->num_rows > 0 && !empty($staff_ids)) {
    $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
    $sql_sa = "SELECT sa.id, sa.registration_id, sa.staff_id, sa.scheduled_date, sa.scheduled_time, sa.session_type, sa.status,
                      r.full_name AS patient_name, s.full_name AS specialist_name, u.department_id AS staff_dept_id
               FROM session_allocations sa
               INNER JOIN registrations r ON r.id = sa.registration_id
               INNER JOIN staff s ON s.staff_id = sa.staff_id
               LEFT JOIN users u ON u.id = s.user_id
               WHERE sa.staff_id IN ($placeholders) AND LOWER(COALESCE(sa.status,'')) != 'cancelled'
               ORDER BY sa.scheduled_date ASC, sa.scheduled_time ASC";
    $stmt_sa = $conn->prepare($sql_sa);
    if ($stmt_sa) {
        $stmt_sa->bind_param(str_repeat('i', count($staff_ids)), ...$staff_ids);
        $stmt_sa->execute();
        $res_sa = $stmt_sa->get_result();
        while ($row = $res_sa->fetch_assoc()) {
            $date = is_string($row['scheduled_date']) ? trim(explode(' ', $row['scheduled_date'])[0]) : date('Y-m-d', strtotime($row['scheduled_date']));
            $time = (string)$row['scheduled_time'];
            if (preg_match('/^\d{1,2}:\d{2}$/', $time)) $time .= ':00';

            // STRICT FILTER: If there is no matching request or a different specialist assigned, skip
            $check_time = substr($time, 0, 5);
            $check_key = (int)$row['registration_id'] . '|' . $date . '|' . $check_time;
            if (!isset($assignment_truth[$check_key]) || $assignment_truth[$check_key] !== (int)$row['staff_id']) {
                continue;
            }

            $start = $date . 'T' . $time;
            if ($event_seen($row['registration_id'], $start)) {
                continue;
            }
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +45 minutes'));
            
            $type = ($row['session_type'] === 'counselling') ? 'counselling' : 'allotted';
            $title = ($row['patient_name'] ?: 'Athlete') . ' – ' . ucfirst($type);
            if ($is_hod && count($staff_ids) > 1) {
                $title .= ' (' . ($row['specialist_name'] ?: '') . ')';
            }
            
            $color = ($type === 'counselling') ? '#7c3aed' : '#059669';
            if (strtolower($row['status']) === 'completed') $color = '#4b5563';
            
            $events[] = [
                'id' => 'sa-' . $row['id'],
                'title' => $title,
                'start' => $start,
                'end' => $end,
                'backgroundColor' => $color,
                'borderColor' => $color,
                'textColor' => '#ffffff',
                'extendedProps' => [
                    'type' => $type,
                    'registrationId' => (int)$row['registration_id'],
                    'staffId' => (int)$row['staff_id'],
                    'patientName' => $row['patient_name'],
                    'specialistName' => $row['specialist_name'],
                ],
            ];
        }
        $stmt_sa->close();
    }
}

// 2) Allocations: patients allotted to this specialist (or to any specialist in department if HOD)
$has_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'")->num_rows > 0;
$has_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'")->num_rows > 0;
if (!empty($staff_ids) && $has_date && $has_time) {
    $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
    $alloc_sql = "SELECT r.id AS registration_id, r.allotted_staff_id, r.allotted_department_id, r.appointment_date, r.appointment_time, r.full_name AS patient_name, s.full_name AS specialist_name, 
                         COALESCE(d_reg.name, s.department, '') AS department_name
                  FROM registrations r
                  INNER JOIN staff s ON r.allotted_staff_id = s.staff_id
                  LEFT JOIN departments d_reg ON d_reg.id = r.allotted_department_id
                  WHERE r.allotted_staff_id IN ($placeholders) AND r.appointment_date IS NOT NULL AND r.appointment_time IS NOT NULL
                    AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'";
    $stmt_a = $conn->prepare($alloc_sql);
    if ($stmt_a) {
        $stmt_a->bind_param(str_repeat('i', count($staff_ids)), ...$staff_ids);
        $stmt_a->execute();
        $alloc = $stmt_a->get_result();
        $stmt_a->close();
        if ($alloc && $alloc->num_rows > 0) {
            while ($row = $alloc->fetch_assoc()) {
                $date = $row['appointment_date'];
                $time = $row['appointment_time'];
                if (strlen($time) === 5) $time .= ':00';

                // STRICT FILTER: If there is no matching request or a different specialist assigned, skip
                $check_time = substr($time, 0, 5);
                $check_key = (int)$row['registration_id'] . '|' . $date . '|' . $check_time;
                if (!isset($assignment_truth[$check_key]) || $assignment_truth[$check_key] !== (int)$row['allotted_staff_id']) {
                    continue;
                }

                $start_datetime = $date . 'T' . $time;
                
                if ($event_seen($row['registration_id'], $start_datetime)) {
                    continue;
                }

                $end_datetime = date('Y-m-d\TH:i:s', strtotime($start_datetime . ' +1 hour'));
                $title = $row['patient_name'];
                if ($is_hod && count($staff_ids) > 1) $title .= ' (' . $row['specialist_name'] . ')';
                [$resolved_dept_id, $resolved_dept_name] = dept_session_resolve_department($conn, (int)$row['registration_id'], (int)$row['allotted_staff_id'], 0, $date, (int)$row['allotted_department_id']);
                [$report_dept_id, $report_dept_name, $report_dept_kind] = dept_session_staff_report_department_for_session($conn, (int)$row['allotted_staff_id'], $resolved_dept_name, (int)$resolved_dept_id);
                if ($report_dept_kind !== '') {
                    $resolved_dept_id = (int)$report_dept_id;
                    $resolved_dept_name = $report_dept_name;
                }
                $report_url = dept_session_report_url_for_department($conn, (int)$row['registration_id'], $resolved_dept_name, 0, $resolved_dept_id, 'scheduler');

                $events[] = [
                    'title' => $title,
                    'start' => $start_datetime,
                    'end' => $end_datetime,
                    'backgroundColor' => '#059669',
                    'borderColor' => '#047857',
                    'textColor' => '#ffffff',
                    'extendedProps' => [
                        'type' => 'allotted',
                        'registrationId' => (int)$row['registration_id'],
                        'staffId' => (int)$row['allotted_staff_id'],
                        'patientName' => $row['patient_name'],
                        'specialistName' => $row['specialist_name'],
                        'departmentName' => $row['department_name'],
                        'departmentId' => (int)$row['allotted_department_id'],
                        'reportUrl' => $report_url,
                    ],
                ];
            }
        }
    }
}

// 3) Counselling assignments: for this specialist only, or all in department if HOD
$has_counsellor = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'")->num_rows > 0;
$has_reg_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'reg_date'")->num_rows > 0;
if (!empty($staff_ids) && $has_counsellor && $has_reg_date) {
    $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
    $couns_sql = "SELECT r.reg_date, r.full_name AS patient_name, s.full_name AS counsellor_name,
                         r.counselling_scheduled_date, r.counselling_scheduled_time, r.counselling_completed
                  FROM registrations r
                  INNER JOIN staff s ON r.counsellor_staff_id = s.staff_id
                  WHERE r.counsellor_staff_id IN ($placeholders) 
                    AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
                    AND r.reg_date IS NOT NULL AND TRIM(COALESCE(r.reg_date,'')) != ''";
    $stmt_c = $conn->prepare($couns_sql);
    if ($stmt_c) {
        $stmt_c->bind_param(str_repeat('i', count($staff_ids)), ...$staff_ids);
        $stmt_c->execute();
        $couns = $stmt_c->get_result();
        $stmt_c->close();
        if ($couns && $couns->num_rows > 0) {
            $has_cs_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_date'")->num_rows > 0;
            $has_cs_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_time'")->num_rows > 0;
            while ($row = $couns->fetch_assoc()) {
                $date = null;
                $time = '13:00:00';
                if ($has_cs_date && $has_cs_time && !empty($row['counselling_scheduled_date']) && !empty($row['counselling_scheduled_time'])) {
                    $date = $row['counselling_scheduled_date'];
                    $time = $row['counselling_scheduled_time'];
                    if (strpos($date, ' ') !== false) $date = trim(explode(' ', $date)[0]);
                    if (strlen($time) === 5) $time .= ':00';
                } else {
                    $date = $row['reg_date'];
                    if (strpos($date, ' ') !== false) $date = trim(explode(' ', $date)[0]);
                }
                $start_datetime = $date . 'T' . $time;
                $end_datetime = date('Y-m-d\TH:i:s', strtotime($start_datetime . ' +30 minutes'));
                $completed = !empty($row['counselling_completed']);
                $title = $row['patient_name'] . ' – Counselling';
                if ($is_hod && count($staff_ids) > 1) $title .= ' (' . $row['counsellor_name'] . ')';
                if ($completed) $title .= ' ✓';
                $events[] = [
                    'title' => $title,
                    'start' => $start_datetime,
                    'end' => $end_datetime,
                    'backgroundColor' => $completed ? '#4b5563' : '#7c3aed',
                    'borderColor' => $completed ? '#374151' : '#6d28d9',
                    'textColor' => '#ffffff',
                    'extendedProps' => ['type' => 'counselling']
                ];
            }
        }
    }
}

// 4) Department allocations: allotted to dept, not yet to specialist (HOD “all specialists” view only)
$has_allotted_dept = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'")->num_rows > 0;
if ($is_hod && $hod_department_id > 0 && $has_allotted_dept && $has_reg_date && $filter_staff_request <= 0) {
    $dept_sql = "SELECT r.reg_date, r.full_name AS patient_name, d.name AS dept_name
                 FROM registrations r
                 INNER JOIN departments d ON r.allotted_department_id = d.id
                 WHERE r.allotted_department_id = ? AND (r.allotted_staff_id IS NULL OR r.allotted_staff_id = 0)
                   AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
                   AND r.reg_date IS NOT NULL AND TRIM(COALESCE(r.reg_date,'')) != ''";
    $stmt_d = $conn->prepare($dept_sql);
    if ($stmt_d) {
        $stmt_d->bind_param('i', $hod_department_id);
        $stmt_d->execute();
        $dept_alloc = $stmt_d->get_result();
        $stmt_d->close();
        if ($dept_alloc && $dept_alloc->num_rows > 0) {
            while ($row = $dept_alloc->fetch_assoc()) {
                $date = $row['reg_date'];
                if (strpos($date, ' ') !== false) $date = trim(explode(' ', $date)[0]);
                $start_datetime = $date . 'T10:00:00';
                $end_datetime = date('Y-m-d\TH:i:s', strtotime($start_datetime . ' +1 hour'));
                $events[] = [
                    'title' => $row['patient_name'] . ' – Unassigned Dept',
                    'start' => $start_datetime,
                    'end' => $end_datetime,
                    'backgroundColor' => '#059669',
                    'borderColor' => '#047857',
                    'textColor' => '#ffffff',
                    'extendedProps' => ['type' => 'department_alloc']
                ];
            }
        }
    }
}

// 5) Approved consultant leave (same staff scope as above — self for specialists; all dept specialists for HOD)
require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);
if (!empty($staff_ids)) {
    $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
    $leave_sql = "SELECT c.id, c.start_date, c.end_date, c.leave_type, s.staff_id,
            COALESCE(NULLIF(TRIM(s.full_name), ''), u.username) AS display_name
     FROM consultant_leave_applications c
     INNER JOIN staff s ON s.user_id = c.user_id
     INNER JOIN users u ON u.id = c.user_id
     WHERE c.status = 'approved' AND s.staff_id IN ($placeholders)";
    $stmt_lv = $conn->prepare($leave_sql);
    if ($stmt_lv) {
        $stmt_lv->bind_param(str_repeat('i', count($staff_ids)), ...$staff_ids);
        $stmt_lv->execute();
        $lv_res = $stmt_lv->get_result();
        $stmt_lv->close();
        if ($lv_res) {
            while ($row = $lv_res->fetch_assoc()) {
                $sid = (int) ($row['staff_id'] ?? 0);
                $sd = (string) ($row['start_date'] ?? '');
                $ed = (string) ($row['end_date'] ?? '');
                if ($sid <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sd) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ed)) {
                    continue;
                }
                $endExclusive = date('Y-m-d', strtotime($ed . ' +1 day'));
                $lt = (string) ($row['leave_type'] ?? '');
                $name = (string) ($row['display_name'] ?? 'Staff');
                $title = 'Leave — ' . $name . ' (' . $lt . ')';
                $events[] = [
                    'id' => 'leave-app-' . (int) ($row['id'] ?? 0) . '-' . $sid,
                    'title' => $title,
                    'start' => $sd,
                    'end' => $endExclusive,
                    'allDay' => true,
                    'backgroundColor' => '#dc2626',
                    'borderColor' => '#b91c1c',
                    'textColor' => '#ffffff',
                    'extendedProps' => [
                        'type' => 'approved_leave',
                        'staffId' => $sid,
                        'leaveType' => $lt,
                        'staffName' => $name,
                        'leaveFrom' => $sd,
                        'leaveTo' => $ed,
                    ],
                ];
            }
        }
    }
}

// 6) Centre Head meetings affecting this staff scope
require_once __DIR__ . '/includes/centre_head_meeting_helper.php';
centre_head_meeting_append_specialist_events($conn, $events, $staff_ids);

// 7) Scheduler activities for this specialist scope
$tbl_act = $conn->query("SHOW TABLES LIKE 'scheduler_activities'");
if ($tbl_act && $tbl_act->num_rows > 0) {
    $aw = ["sa.start_at IS NOT NULL", "sa.end_at IS NOT NULL"];
    $ap = [];
    $at = '';
    if (!empty($staff_ids)) {
        $pl = implode(',', array_fill(0, count($staff_ids), '?'));
        if ($is_hod && $hod_department_id > 0 && $filter_staff_request <= 0) {
            $aw[] = "(sa.department_id = ? OR sa.staff_id IN ($pl))";
            $ap[] = (int)$hod_department_id;
            $at .= 'i' . str_repeat('i', count($staff_ids));
            foreach ($staff_ids as $sid) $ap[] = (int)$sid;
        } else {
            $aw[] = "sa.staff_id IN ($pl)";
            $at .= str_repeat('i', count($staff_ids));
            foreach ($staff_ids as $sid) $ap[] = (int)$sid;
        }
    }
    $sqlA = "SELECT sa.id, sa.title, sa.notes, sa.start_at, sa.end_at, sa.staff_id, sa.department_id,
                    COALESCE(NULLIF(TRIM(u.full_name), ''), u.username, 'User') AS created_by_name
             FROM scheduler_activities sa
             LEFT JOIN users u ON u.id = sa.user_id
             WHERE " . implode(' AND ', $aw) . "
             ORDER BY sa.start_at ASC";
    $stA = $conn->prepare($sqlA);
    if ($stA) {
        if ($at !== '') $stA->bind_param($at, ...$ap);
        $stA->execute();
        $ra = $stA->get_result();
        while ($ra && $row = $ra->fetch_assoc()) {
            $events[] = [
                'id' => 'activity-' . (int)($row['id'] ?? 0),
                'title' => 'Activity — ' . (string)($row['title'] ?? 'Task'),
                'start' => str_replace(' ', 'T', (string)($row['start_at'] ?? '')),
                'end' => str_replace(' ', 'T', (string)($row['end_at'] ?? '')),
                'backgroundColor' => '#0f766e',
                'borderColor' => '#0d9488',
                'textColor' => '#ffffff',
                'extendedProps' => [
                    'type' => 'scheduler_activity',
                    'activityId' => (int)($row['id'] ?? 0),
                    'notes' => (string)($row['notes'] ?? ''),
                    'createdByName' => (string)($row['created_by_name'] ?? 'User'),
                    'staffId' => (int)($row['staff_id'] ?? 0),
                    'departmentId' => (int)($row['department_id'] ?? 0),
                ],
            ];
        }
    }
}

// 8) Appointment requests (pending + booked/assigned)
$tbl_ar = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
if ($tbl_ar && $tbl_ar->num_rows > 0) {
    $ar_where = ["LOWER(TRIM(ar.status)) IN ('pending','assigned','auto_assigned','booked')"];
    $ar_params = [];
    $ar_types = '';

    if ($is_hod && $hod_department_id > 0) {
        if (!empty($staff_ids)) {
            $staff_placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
            $ar_where[] = "(ar.department_id = ? OR ar.assigned_staff_id IN ($staff_placeholders))";
            $ar_params[] = $hod_department_id;
            foreach ($staff_ids as $sid) {
                $ar_params[] = (int)$sid;
            }
            $ar_types .= 'i' . str_repeat('i', count($staff_ids));
        } else {
            $ar_where[] = "ar.department_id = ?";
            $ar_params[] = $hod_department_id;
            $ar_types .= 'i';
        }
    } elseif ($staff_id !== null) {
        // For specialists: show appointment requests for their primary assignment OR any departments they're mapped to
        $mapped_depts = [];
        $udm_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
        if ($udm_check && $udm_check->num_rows > 0) {
            $udm_stmt = $conn->prepare("SELECT DISTINCT department_id FROM user_department_mapping WHERE user_id = (SELECT user_id FROM staff WHERE staff_id = ? LIMIT 1)");
            if ($udm_stmt) {
                $udm_stmt->bind_param('i', $staff_id);
                $udm_stmt->execute();
                $udm_result = $udm_stmt->get_result();
                while ($udm_row = $udm_result->fetch_assoc()) {
                    $mapped_depts[] = (int)$udm_row['department_id'];
                }
                $udm_stmt->close();
            }
        }
        
        if (!empty($mapped_depts)) {
            $dept_placeholders = implode(',', array_fill(0, count($mapped_depts), '?'));
            $ar_where[] = "(ar.assigned_staff_id = ? OR (ar.assigned_staff_id IS NULL AND ar.department_id IN ($dept_placeholders)))";
            $ar_params[] = $staff_id;
            $ar_params = array_merge($ar_params, $mapped_depts);
            $ar_types .= 'i' . str_repeat('i', count($mapped_depts));
        } else {
            // Fallback if no user_department_mapping exists
            $ar_where[] = "(ar.assigned_staff_id = ? OR (ar.assigned_staff_id IS NULL AND ar.department_id = (SELECT u.department_id FROM users u INNER JOIN staff s ON s.user_id = u.id WHERE s.staff_id = ? LIMIT 1)))";
            $ar_params[] = $staff_id;
            $ar_params[] = $staff_id;
            $ar_types .= 'ii';
        }
    }

    $ar_sql = "SELECT ar.id, ar.registration_id, ar.department_id, ar.requested_date, ar.slot_start_time, ar.slot_end_time, ar.status, ar.assigned_staff_id,
                      r.full_name AS patient_name, d.name AS department_name, s.full_name AS specialist_name
               FROM appointment_requests ar
               INNER JOIN registrations r ON r.id = ar.registration_id
               LEFT JOIN departments d ON d.id = ar.department_id
               LEFT JOIN staff s ON s.staff_id = ar.assigned_staff_id
               WHERE " . implode(' AND ', $ar_where);
    
    $ar_stmt = $conn->prepare($ar_sql);
    if ($ar_stmt) {
        if ($ar_types !== '') $ar_stmt->bind_param($ar_types, ...$ar_params);
        $ar_stmt->execute();
        $ar_res = $ar_stmt->get_result();
        while ($row = $ar_res->fetch_assoc()) {
            $status = strtolower(trim((string)($row['status'] ?? '')));
            $date = $row['requested_date'];
            $start_time = $row['slot_start_time'];
            $end_time = $row['slot_end_time'];
            
            $start = $date . 'T' . $start_time;
            $end = $date . 'T' . $end_time;

            if ($event_seen($row['registration_id'], $start)) {
                continue;
            }
            
            $spec_name = $row['specialist_name'] ?: ($row['department_name'] ?: 'Unassigned');
            $title = ($row['patient_name'] ?: 'Athlete') . ' - ' . $spec_name;
            $event_type = ($status === 'pending') ? 'appointment_request' : 'appointment';
            $events[] = [
                'id' => 'req-' . $row['id'],
                'title' => $title,
                'start' => $start,
                'end' => $end,
                'backgroundColor' => '#2563eb',
                'borderColor' => '#1d4ed8',
                'textColor' => '#ffffff',
                'extendedProps' => [
                    'type' => $event_type,
                    'requestId' => (int)$row['id'],
                    'registrationId' => (int)$row['registration_id'],
                    'staffId' => (int)$row['assigned_staff_id'],
                    'patientName' => $row['patient_name'],
                    'specialistName' => $row['specialist_name'],
                    'departmentName' => $row['department_name'],
                    'status' => $row['status'],
                ],
            ];
        }
        $ar_stmt->close();
    }
}

echo json_encode($events);
$conn->close();

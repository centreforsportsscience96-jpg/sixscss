<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

header('Content-Type: application/json');
register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array((int)($error['type'] ?? 0), [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json');
        }
        echo json_encode([
            'ok' => false,
            'message' => 'fetch_events_specialist fatal error',
            'error' => basename((string)($error['file'] ?? '')) . ':' . (int)($error['line'] ?? 0) . ' ' . (string)($error['message'] ?? ''),
        ]);
    }
});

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
$requested_hod_department_id = (int)($_GET['hod_department_id'] ?? ($_SESSION['active_hod_dept_id'] ?? ($_SESSION['super_user_hod_department_id'] ?? 0)));

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode([]);
    exit;
}

function specialist_scheduler_staff_ids_for_department(mysqli $conn, int $department_id): array
{
    if ($department_id <= 0) {
        return [];
    }

    $staff_ids = [];
    $add_staff_id = function ($sid) use (&$staff_ids) {
        $sid = (int)$sid;
        if ($sid > 0) {
            $staff_ids[$sid] = $sid;
        }
    };

    $department_name = '';
    $dn = $conn->query("SELECT name FROM departments WHERE id = " . (int)$department_id . " LIMIT 1");
    if ($dn && ($dr = $dn->fetch_assoc())) {
        $department_name = trim((string)($dr['name'] ?? ''));
    }

    $st = $conn->prepare("SELECT s.staff_id FROM staff s INNER JOIN users u ON u.id = s.user_id WHERE LOWER(TRIM(u.role)) IN ('specialist', 'specialists', 'centre head', 'department head') AND u.department_id = ?");
    if ($st) {
        $st->bind_param("i", $department_id);
        $st->execute();
        $rr = $st->get_result();
        while ($rr && $row = $rr->fetch_assoc()) {
            $add_staff_id($row['staff_id'] ?? 0);
        }
        $st->close();
    }

    $map = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($map && $map->num_rows > 0) {
        $mst = $conn->prepare("
            SELECT s.staff_id
            FROM user_department_mapping udm
            INNER JOIN users u ON u.id = udm.user_id
            INNER JOIN staff s ON s.user_id = u.id
            WHERE LOWER(TRIM(u.role)) IN ('specialist', 'specialists', 'centre head', 'department head') AND udm.department_id = ?
        ");
        if ($mst) {
            $mst->bind_param("i", $department_id);
            $mst->execute();
            $mrr = $mst->get_result();
            while ($mrr && $row = $mrr->fetch_assoc()) {
                $add_staff_id($row['staff_id'] ?? 0);
            }
            $mst->close();
        }
    }

    if ($department_name !== '') {
        $dst = $conn->prepare("SELECT staff_id FROM staff WHERE department = ?");
        if ($dst) {
            $dst->bind_param("s", $department_name);
            $dst->execute();
            $drr = $dst->get_result();
            while ($drr && $row = $drr->fetch_assoc()) {
                $add_staff_id($row['staff_id'] ?? 0);
            }
            $dst->close();
        }
    }

    return array_values($staff_ids);
}

function specialist_scheduler_resolve_hod_context(mysqli $conn, int $user_id, int $preferred_department_id): array
{
    $candidates = [];
    $add_candidate = function ($dept_id, $dept_name, $is_primary) use (&$candidates) {
        $dept_id = (int)$dept_id;
        if ($dept_id <= 0) {
            return;
        }
        $candidates[$dept_id] = [
            'id' => $dept_id,
            'name' => trim((string)$dept_name),
            'is_primary' => !empty($is_primary),
        ];
    };

    $map = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($map && $map->num_rows > 0) {
        $st = $conn->prepare("
            SELECT udm.department_id, COALESCE(d.name, '') AS dept_name, udm.is_primary
            FROM user_department_mapping udm
            LEFT JOIN departments d ON d.id = udm.department_id
            WHERE udm.user_id = ? AND udm.is_hod = 1
            ORDER BY udm.is_primary DESC, udm.department_id ASC
        ");
        if ($st) {
            $st->bind_param('i', $user_id);
            $st->execute();
            $res = $st->get_result();
            while ($res && $row = $res->fetch_assoc()) {
                $add_candidate($row['department_id'] ?? 0, $row['dept_name'] ?? '', $row['is_primary'] ?? 0);
            }
            $st->close();
        }
    }

    $legacy = $conn->prepare("SELECT is_hod, role, department_id FROM users WHERE id = ? LIMIT 1");
    if ($legacy) {
        $legacy->bind_param('i', $user_id);
        $legacy->execute();
        $row = $legacy->get_result()->fetch_assoc();
        $legacy->close();
        $legacy_is_hod = $row && (!empty($row['is_hod']) || in_array((string)($row['role'] ?? ''), ['Department Head', 'Centre Head'], true));
        $legacy_dept_id = (int)($row['department_id'] ?? 0);
        if ($legacy_is_hod && $legacy_dept_id > 0 && !isset($candidates[$legacy_dept_id])) {
            $dept_name = '';
            $dn = $conn->query("SELECT name FROM departments WHERE id = " . $legacy_dept_id . " LIMIT 1");
            if ($dn && ($dr = $dn->fetch_assoc())) {
                $dept_name = (string)($dr['name'] ?? '');
            }
            $add_candidate($legacy_dept_id, $dept_name, true);
        }
    }

    if (empty($candidates)) {
        return [false, 0, ''];
    }

    if ($preferred_department_id > 0 && isset($candidates[$preferred_department_id])) {
        $chosen = $candidates[$preferred_department_id];
    } else {
        $chosen = null;
        foreach ($candidates as $candidate) {
            if (!empty($candidate['is_primary'])) {
                $chosen = $candidate;
                break;
            }
        }
        if (!$chosen) {
            $chosen = reset($candidates);
        }
    }

    return [true, (int)$chosen['id'], (string)$chosen['name']];
}

// Build an assignment map from appointment_requests to use as the source of truth for filtering all sources
$assignment_truth = [];
$at_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
if ($at_tbl && $at_tbl->num_rows > 0) {
    $at_res = $conn->query("SELECT registration_id, requested_date, slot_start_time, assigned_staff_id FROM appointment_requests WHERE status IN ('pending', 'assigned', 'auto_assigned', 'booked')");
    if ($at_res) {
        while ($at_row = $at_res->fetch_assoc()) {
            $at_time = substr((string)$at_row['slot_start_time'], 0, 5);
            $at_key = (int)$at_row['registration_id'] . '|' . $at_row['requested_date'] . '|' . $at_time;
            $assignment_truth[$at_key] = (int)$at_row['assigned_staff_id'];
        }
    }
}

$allocation_truth = [];
$sat_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($sat_tbl && $sat_tbl->num_rows > 0) {
    $sat_res = $conn->query("SELECT registration_id, scheduled_date, scheduled_time, staff_id FROM session_allocations WHERE LOWER(COALESCE(status,'')) != 'cancelled'");
    if ($sat_res) {
        while ($sat_row = $sat_res->fetch_assoc()) {
            $sat_time = substr((string)$sat_row['scheduled_time'], 0, 5);
            $sat_key = (int)$sat_row['registration_id'] . '|' . $sat_row['scheduled_date'] . '|' . $sat_time;
            $allocation_truth[$sat_key] = (int)$sat_row['staff_id'];
        }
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
} elseif ($user_id > 0) {
    list($mapped_is_hod, $mapped_hod_department_id, $mapped_hod_department_name) = specialist_scheduler_resolve_hod_context($conn, $user_id, $requested_hod_department_id);
    if ($mapped_is_hod && $mapped_hod_department_id > 0) {
        $is_hod = true;
        $hod_department_id = $mapped_hod_department_id;
        $_SESSION['active_hod_dept_id'] = $hod_department_id;
    }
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
    $staff_ids = specialist_scheduler_staff_ids_for_department($conn, (int)$hod_department_id);
    if (empty($staff_ids) && $staff_id !== null) $staff_ids = [$staff_id];
} elseif ($staff_id !== null) {
    $staff_ids = [$staff_id];
}

// HOD only: narrow calendar to the specialist chosen in the filter dropdown.
if ($is_hod && $filter_staff_request > 0) {
    if (empty($staff_ids) || in_array($filter_staff_request, $staff_ids, true)) {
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

$cancelled_slot_keys = [];
$cancelled_event_rows = [];
$scheduler_slot_key = static function (int $registration_id, string $date, string $time): string {
    return $registration_id . '|' . $date . '|' . substr($time, 0, 5);
};

if (!empty($staff_ids)) {
    $tbl_ar_cancel = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($tbl_ar_cancel && $tbl_ar_cancel->num_rows > 0) {
        $ph = implode(',', array_fill(0, count($staff_ids), '?'));
        $types = str_repeat('i', count($staff_ids));
        $sql_cr = "SELECT ar.id, ar.registration_id, ar.requested_date, ar.slot_start_time, ar.slot_end_time, ar.assigned_staff_id,
                          r.full_name AS patient_name, s.full_name AS specialist_name
                   FROM appointment_requests ar
                   INNER JOIN registrations r ON r.id = ar.registration_id
                   LEFT JOIN staff s ON s.staff_id = ar.assigned_staff_id
                   WHERE LOWER(TRIM(COALESCE(ar.status,''))) = 'cancelled'
                     AND ar.assigned_staff_id IN ($ph)";
        $st_cr = $conn->prepare($sql_cr);
        if ($st_cr) {
            $st_cr->bind_param($types, ...$staff_ids);
            $st_cr->execute();
            $res_cr = $st_cr->get_result();
            while ($res_cr && ($crow = $res_cr->fetch_assoc())) {
                $date = (string)$crow['requested_date'];
                $start_time = (string)$crow['slot_start_time'];
                $end_time = (string)$crow['slot_end_time'];
                if (strlen($start_time) === 5) {
                    $start_time .= ':00';
                }
                if (strlen($end_time) === 5) {
                    $end_time .= ':00';
                }
                $sk = $scheduler_slot_key((int)$crow['registration_id'], $date, $start_time);
                $cancelled_slot_keys[$sk] = true;
                $start = $date . 'T' . $start_time;
                $end = $date . 'T' . $end_time;
                $title = ($crow['patient_name'] ?: 'Athlete') . ' - Cancelled';
                if ($is_hod && count($staff_ids) > 1) {
                    $title .= ' (' . ($crow['specialist_name'] ?: '') . ')';
                }
                $cancelled_event_rows[] = [
                    'id' => 'req-cancelled-' . (int)$crow['id'],
                    'title' => $title,
                    'start' => $start,
                    'end' => $end,
                    'backgroundColor' => '#dc2626',
                    'borderColor' => '#dc2626',
                    'textColor' => '#ffffff',
                    'extendedProps' => [
                        'type' => 'cancelled',
                        'requestId' => (int)$crow['id'],
                        'registrationId' => (int)$crow['registration_id'],
                        'staffId' => (int)$crow['assigned_staff_id'],
                        'patientName' => $crow['patient_name'],
                        'specialistName' => $crow['specialist_name'],
                        'status' => 'cancelled',
                    ],
                ];
            }
            $st_cr->close();
        }
    }

    $tbl_ap_cancel = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($tbl_ap_cancel && $tbl_ap_cancel->num_rows > 0) {
        $ph = implode(',', array_fill(0, count($staff_ids), '?'));
        $types = str_repeat('i', count($staff_ids));
        $sql_ac = "SELECT a.id, a.registration_id, a.staff_id, a.start_time, a.end_time,
                          r.full_name AS patient_name, s.full_name AS specialist_name
                   FROM appointments a
                   INNER JOIN registrations r ON r.id = a.registration_id
                   LEFT JOIN staff s ON s.staff_id = a.staff_id
                   WHERE LOWER(TRIM(COALESCE(a.status,''))) = 'cancelled'
                     AND a.staff_id IN ($ph)";
        $st_ac = $conn->prepare($sql_ac);
        if ($st_ac) {
            $st_ac->bind_param($types, ...$staff_ids);
            $st_ac->execute();
            $res_ac = $st_ac->get_result();
            while ($res_ac && ($crow = $res_ac->fetch_assoc())) {
                $start_sql = (string)$crow['start_time'];
                $end_sql = (string)$crow['end_time'];
                $date = substr($start_sql, 0, 10);
                $time = substr($start_sql, 11, 8);
                $sk = $scheduler_slot_key((int)$crow['registration_id'], $date, $time);
                if (isset($cancelled_slot_keys[$sk])) {
                    continue;
                }
                $cancelled_slot_keys[$sk] = true;
                $start = str_replace(' ', 'T', $start_sql);
                $end = str_replace(' ', 'T', $end_sql);
                $title = ($crow['patient_name'] ?: 'Athlete') . ' - Cancelled';
                if ($is_hod && count($staff_ids) > 1) {
                    $title .= ' (' . ($crow['specialist_name'] ?: '') . ')';
                }
                $cancelled_event_rows[] = [
                    'id' => 'app-cancelled-' . (int)$crow['id'],
                    'title' => $title,
                    'start' => $start,
                    'end' => $end,
                    'backgroundColor' => '#dc2626',
                    'borderColor' => '#dc2626',
                    'textColor' => '#ffffff',
                    'extendedProps' => [
                        'type' => 'cancelled',
                        'appointmentId' => (int)$crow['id'],
                        'registrationId' => (int)$crow['registration_id'],
                        'staffId' => (int)$crow['staff_id'],
                        'patientName' => $crow['patient_name'],
                        'specialistName' => $crow['specialist_name'],
                        'status' => 'cancelled',
                    ],
                ];
            }
            $st_ac->close();
        }
    }
}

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
if ($tbl_appts && $tbl_appts->num_rows > 0 && (!empty($staff_ids) || ($is_hod && $hod_department_id > 0))) {
    $has_appt_dept_col = false;
    $appt_dept_col = $conn->query("SHOW COLUMNS FROM appointments LIKE 'department_id'");
    if ($appt_dept_col && $appt_dept_col->num_rows > 0) {
        $has_appt_dept_col = true;
    }
    $appt_where = ["a.status != 'Cancelled'"];
    $appt_params = [];
    $appt_types = '';
    if ($is_hod && $hod_department_id > 0 && $filter_staff_request <= 0) {
        if ($has_appt_dept_col && !empty($staff_ids)) {
            $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
            $appt_where[] = "(a.department_id = ? OR a.staff_id IN ($placeholders))";
            $appt_params[] = (int)$hod_department_id;
            $appt_types .= 'i';
            foreach ($staff_ids as $sid) {
                $appt_params[] = (int)$sid;
                $appt_types .= 'i';
            }
        } elseif ($has_appt_dept_col) {
            $appt_where[] = "a.department_id = ?";
            $appt_params[] = (int)$hod_department_id;
            $appt_types .= 'i';
        } elseif (!empty($staff_ids)) {
            $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
            $appt_where[] = "a.staff_id IN ($placeholders)";
            foreach ($staff_ids as $sid) {
                $appt_params[] = (int)$sid;
                $appt_types .= 'i';
            }
        } else {
            $appt_where[] = "1 = 0";
        }
    } else {
        $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
        $appt_where[] = "a.staff_id IN ($placeholders)";
        foreach ($staff_ids as $sid) {
            $appt_params[] = (int)$sid;
            $appt_types .= 'i';
        }
    }
    $appt_dept_select = $has_appt_dept_col ? "a.department_id" : "0 AS department_id";
    $appt_dept_join = $has_appt_dept_col ? "LEFT JOIN departments d ON d.id = a.department_id" : "";
    $appt_dept_name_select = $has_appt_dept_col ? "d.name AS department_name" : "'' AS department_name";
    $sql_appts = "SELECT a.id, a.registration_id, a.staff_id, $appt_dept_select, a.service_type, a.resource_id, a.start_time, a.end_time, a.status,
                         r.full_name AS patient_name, r.email AS patient_email, s.full_name AS specialist_name, $appt_dept_name_select
                  FROM appointments a
                  LEFT JOIN registrations r ON r.id = a.registration_id
                  LEFT JOIN staff s ON s.staff_id = a.staff_id
                  $appt_dept_join
                  WHERE " . implode(' AND ', $appt_where) . "
                  ORDER BY a.start_time ASC";
    $stmt_appts = $conn->prepare($sql_appts);
    if ($stmt_appts) {
        if ($appt_types !== '') $stmt_appts->bind_param($appt_types, ...$appt_params);
        $stmt_appts->execute();
        $res_appts = $stmt_appts->get_result();
        while ($row = $res_appts->fetch_assoc()) {
            $start = str_replace(' ', 'T', $row['start_time']);
            $end = str_replace(' ', 'T', $row['end_time']);
            $check_date = substr((string)$row['start_time'], 0, 10);
            $check_time = substr((string)$row['start_time'], 11, 5);
            $check_key = (int)$row['registration_id'] . '|' . $check_date . '|' . $check_time;
            $status_norm = strtolower(trim((string)($row['status'] ?? '')));

            if (isset($cancelled_slot_keys[$check_key])) {
                continue;
            }

            // STRICT FILTER: If appointment_requests table exists, check if this session has a corresponding request
            $at_tbl_exists = ($conn->query("SHOW TABLES LIKE 'appointment_requests'")->num_rows > 0);
            if ($at_tbl_exists && !isset($assignment_truth[$check_key])) {
                continue;
            }

            if ($status_norm === 'scheduled' && (isset($assignment_truth[$check_key]) || isset($allocation_truth[$check_key]))) {
                continue;
            }

            if ($event_seen($row['registration_id'], $start)) {
                continue;
            }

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
        if ($filter_staff_request > 0 && !empty($staff_ids)) {
            $staff_placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
            $ar_where[] = "ar.assigned_staff_id IN ($staff_placeholders)";
            foreach ($staff_ids as $sid) {
                $ar_params[] = (int)$sid;
                $ar_types .= 'i';
            }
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

            $slot_key = $scheduler_slot_key((int)$row['registration_id'], (string)$date, (string)$start_time);
            if (isset($cancelled_slot_keys[$slot_key])) {
                continue;
            }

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
if ($tbl_sa && $tbl_sa->num_rows > 0 && (!empty($staff_ids) || ($is_hod && $hod_department_id > 0))) {
    $has_sa_dept_col = false;
    $sa_dept_col = $conn->query("SHOW COLUMNS FROM session_allocations LIKE 'department_id'");
    if ($sa_dept_col && $sa_dept_col->num_rows > 0) {
        $has_sa_dept_col = true;
    }
    $sa_where = ["LOWER(COALESCE(sa.status,'')) != 'cancelled'"];
    $sa_params = [];
    $sa_types = '';
    if ($is_hod && $hod_department_id > 0 && $filter_staff_request <= 0) {
        if ($has_sa_dept_col && !empty($staff_ids)) {
            $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
            $sa_where[] = "(sa.department_id = ? OR sa.staff_id IN ($placeholders))";
            $sa_params[] = (int)$hod_department_id;
            $sa_types .= 'i';
            foreach ($staff_ids as $sid) {
                $sa_params[] = (int)$sid;
                $sa_types .= 'i';
            }
        } elseif ($has_sa_dept_col) {
            $sa_where[] = "sa.department_id = ?";
            $sa_params[] = (int)$hod_department_id;
            $sa_types .= 'i';
        } elseif (!empty($staff_ids)) {
            $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
            $sa_where[] = "sa.staff_id IN ($placeholders)";
            foreach ($staff_ids as $sid) {
                $sa_params[] = (int)$sid;
                $sa_types .= 'i';
            }
        } else {
            $sa_where[] = "1 = 0";
        }
    } else {
        $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
        $sa_where[] = "sa.staff_id IN ($placeholders)";
        foreach ($staff_ids as $sid) {
            $sa_params[] = (int)$sid;
            $sa_types .= 'i';
        }
    }
    $sql_sa = "SELECT sa.id, sa.registration_id, sa.staff_id, sa.scheduled_date, sa.scheduled_time, sa.session_type, sa.status,
                      r.full_name AS patient_name, s.full_name AS specialist_name, u.department_id AS staff_dept_id
               FROM session_allocations sa
               INNER JOIN registrations r ON r.id = sa.registration_id
               INNER JOIN staff s ON s.staff_id = sa.staff_id
               LEFT JOIN users u ON u.id = s.user_id
               WHERE " . implode(' AND ', $sa_where) . "
               ORDER BY sa.scheduled_date ASC, sa.scheduled_time ASC";
    $stmt_sa = $conn->prepare($sql_sa);
    if ($stmt_sa) {
        if ($sa_types !== '') $stmt_sa->bind_param($sa_types, ...$sa_params);
        $stmt_sa->execute();
        $res_sa = $stmt_sa->get_result();
        while ($row = $res_sa->fetch_assoc()) {
            $date = is_string($row['scheduled_date']) ? trim(explode(' ', $row['scheduled_date'])[0]) : date('Y-m-d', strtotime($row['scheduled_date']));
            $time = (string)$row['scheduled_time'];
            if (preg_match('/^\d{1,2}:\d{2}$/', $time)) $time .= ':00';

            // If a request exists for this slot, it remains authoritative for the assigned specialist.
            $check_time = substr($time, 0, 5);
            $check_key = (int)$row['registration_id'] . '|' . $date . '|' . $check_time;
            if (isset($cancelled_slot_keys[$check_key])) {
                continue;
            }

            // STRICT FILTER: If appointment_requests table exists and session is not counselling, check if this session has a corresponding request
            if ($row['session_type'] !== 'counselling') {
                $at_tbl_exists = ($conn->query("SHOW TABLES LIKE 'appointment_requests'")->num_rows > 0);
                if ($at_tbl_exists && !isset($assignment_truth[$check_key])) {
                    continue;
                }
            }

            if (isset($assignment_truth[$check_key]) && $assignment_truth[$check_key] !== (int)$row['staff_id']) {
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
if ((!empty($staff_ids) || ($is_hod && $hod_department_id > 0)) && $has_date && $has_time) {
    $has_reg_allotted_dept_col = false;
    $reg_dept_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
    if ($reg_dept_col && $reg_dept_col->num_rows > 0) {
        $has_reg_allotted_dept_col = true;
    }
    $alloc_where = [
        "r.appointment_date IS NOT NULL",
        "r.appointment_time IS NOT NULL",
        "LOWER(TRIM(COALESCE(r.category,''))) != 'intern'",
        "LOWER(TRIM(COALESCE(r.appointment_status,''))) NOT IN ('cancelled')"
    ];
    $alloc_params = [];
    $alloc_types = '';
    if ($is_hod && $hod_department_id > 0 && $filter_staff_request <= 0) {
        if ($has_reg_allotted_dept_col && !empty($staff_ids)) {
            $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
            $alloc_where[] = "(r.allotted_department_id = ? OR r.allotted_staff_id IN ($placeholders))";
            $alloc_params[] = (int)$hod_department_id;
            $alloc_types .= 'i';
            foreach ($staff_ids as $sid) {
                $alloc_params[] = (int)$sid;
                $alloc_types .= 'i';
            }
        } elseif ($has_reg_allotted_dept_col) {
            $alloc_where[] = "r.allotted_department_id = ?";
            $alloc_params[] = (int)$hod_department_id;
            $alloc_types .= 'i';
        } elseif (!empty($staff_ids)) {
            $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
            $alloc_where[] = "r.allotted_staff_id IN ($placeholders)";
            foreach ($staff_ids as $sid) {
                $alloc_params[] = (int)$sid;
                $alloc_types .= 'i';
            }
        } else {
            $alloc_where[] = "1 = 0";
        }
    } else {
        $placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
        $alloc_where[] = "r.allotted_staff_id IN ($placeholders)";
        foreach ($staff_ids as $sid) {
            $alloc_params[] = (int)$sid;
            $alloc_types .= 'i';
        }
    }
    $reg_dept_select = $has_reg_allotted_dept_col ? "r.allotted_department_id" : "0 AS allotted_department_id";
    $reg_dept_join = $has_reg_allotted_dept_col ? "LEFT JOIN departments d_reg ON d_reg.id = r.allotted_department_id" : "";
    $reg_dept_name_select = $has_reg_allotted_dept_col ? "COALESCE(d_reg.name, s.department, '') AS department_name" : "COALESCE(s.department, '') AS department_name";
    $alloc_sql = "SELECT r.id AS registration_id, r.allotted_staff_id, $reg_dept_select, r.appointment_date, r.appointment_time, r.full_name AS patient_name, s.full_name AS specialist_name,
                         $reg_dept_name_select
                  FROM registrations r
                  INNER JOIN staff s ON r.allotted_staff_id = s.staff_id
                  $reg_dept_join
                  WHERE " . implode(' AND ', $alloc_where);
    $stmt_a = $conn->prepare($alloc_sql);
    if ($stmt_a) {
        if ($alloc_types !== '') $stmt_a->bind_param($alloc_types, ...$alloc_params);
        $stmt_a->execute();
        $alloc = $stmt_a->get_result();
        $stmt_a->close();
        if ($alloc && $alloc->num_rows > 0) {
            while ($row = $alloc->fetch_assoc()) {
                $date = $row['appointment_date'];
                $time = $row['appointment_time'];
                if (strlen($time) === 5) $time .= ':00';

                // If a request exists for this slot, it remains authoritative for the assigned specialist.
                $check_time = substr($time, 0, 5);
                $check_key = (int)$row['registration_id'] . '|' . $date . '|' . $check_time;
                if (isset($cancelled_slot_keys[$check_key])) {
                    continue;
                }

                // STRICT FILTER: If appointment_requests table exists, check if this session has a corresponding request
                $at_tbl_exists = ($conn->query("SHOW TABLES LIKE 'appointment_requests'")->num_rows > 0);
                if ($at_tbl_exists && !isset($assignment_truth[$check_key])) {
                    continue;
                }

                if (isset($assignment_truth[$check_key]) && $assignment_truth[$check_key] !== (int)$row['allotted_staff_id']) {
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
    } elseif ($is_hod && $hod_department_id > 0 && $filter_staff_request <= 0) {
        $aw[] = "sa.department_id = ?";
        $ap[] = (int)$hod_department_id;
        $at .= 'i';
    } else {
        $aw[] = "1 = 0";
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
        if ($filter_staff_request > 0 && !empty($staff_ids)) {
            $staff_placeholders = implode(',', array_fill(0, count($staff_ids), '?'));
            $ar_where[] = "ar.assigned_staff_id IN ($staff_placeholders)";
            foreach ($staff_ids as $sid) {
                $ar_params[] = (int)$sid;
                $ar_types .= 'i';
            }
        } elseif (!empty($staff_ids)) {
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

            $slot_key = $scheduler_slot_key((int)$row['registration_id'], (string)$date, (string)$start_time);
            if (isset($cancelled_slot_keys[$slot_key])) {
                continue;
            }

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

foreach ($cancelled_event_rows as $cancelled_event) {
    $events[] = $cancelled_event;
}

echo json_encode($events);
$conn->close();

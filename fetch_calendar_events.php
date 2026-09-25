<?php
/**
 * Role-based calendar events API for Central Scheduler (FullCalendar).
 * GET params: view=mine|department|master, staff_id, department_id, resource_id (filters).
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode([]);
    exit;
}

require_once __DIR__ . '/includes/rbac.php';
/** Use effective role so active role in Admin/Frontdesk view gets the same calendar scope as Admin. */
$role = trim((string) rbac_session_effective_role());
/** Lowercase role for tolerant matching (sidebar/UI may differ from DB casing). */
$roleNorm = strtolower($role);
$is_centre_head_mgmt = function_exists('rbac_has_centre_head_dashboard') && rbac_has_centre_head_dashboard();
$allowed_role_norms = ['super admin', 'director', 'admin', 'frontdesk', 'it support', 'specialist', 'department head'];
if (!in_array($roleNorm, $allowed_role_norms, true) && !$is_centre_head_mgmt) {
    echo json_encode([]);
    exit;
}
$user_id = (int)($_SESSION['user_id'] ?? 0);
$view = trim($_GET['view'] ?? 'master');
$filter_staff_id = isset($_GET['staff_id']) ? (int)$_GET['staff_id'] : null;
$filter_department_id = isset($_GET['department_id']) ? (int)$_GET['department_id'] : null;
$filter_resource_id = isset($_GET['resource_id']) ? (int)$_GET['resource_id'] : null;

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode([]);
    exit;
}

function calendar_events_normalize_time_hhmm($time_raw) {
    $time_str = trim((string)$time_raw);
    if ($time_str === '') return '';
    if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $time_str, $m)) {
        return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    }
    return '';
}

function calendar_events_format_iso_datetime($datetime_raw) {
    $raw = trim((string)$datetime_raw);
    if ($raw === '') return null;
    $ts = strtotime($raw);
    if ($ts === false || $ts <= 0) return null;
    return date('Y-m-d\TH:i:s', $ts);
}

// Build an assignment map from appointment_requests to use as the source of truth for filtering all sources
$assignment_truth = [];
$use_request_appointments = false;
$at_res = $conn->query("SELECT registration_id, requested_date, slot_start_time, assigned_staff_id FROM appointment_requests WHERE LOWER(TRIM(status)) IN ('pending', 'assigned', 'auto_assigned', 'booked', 'scheduled')");
if ($at_res) {
    $use_request_appointments = true;
    while ($at_row = $at_res->fetch_assoc()) {
        $at_time = calendar_events_normalize_time_hhmm($at_row['slot_start_time']);
        if ($at_time === '') continue;
        $at_key = (int)$at_row['registration_id'] . '|' . $at_row['requested_date'] . '|' . $at_time;
        $assignment_truth[$at_key] = (int)$at_row['assigned_staff_id'];
    }
}

// Resolve role-based scope: who can see what
$scope_staff_id = null;   // Specialist: only their schedule
$scope_department_id = null; // HOD: only their department
$viewer_department_id = 0; // Always the user's department row (for Centre Head meeting visibility)
$can_see_all = false;

if (in_array($roleNorm, ['super admin', 'director', 'admin', 'frontdesk', 'it support'], true) || $is_centre_head_mgmt) {
    $can_see_all = true;
} elseif ($roleNorm === 'specialist' || $roleNorm === 'department head') {
    $staff_id_col = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'")->num_rows > 0;
    $dept_col = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'")->num_rows > 0;
    $hod_col = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
    // Load by user id only — session vs DB role strings can differ; do not filter users.role here.
    $stmt = $conn->prepare("SELECT staff_id, department_id, is_hod FROM users WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            $scope_staff_id = $staff_id_col && isset($row['staff_id']) && $row['staff_id'] !== null && $row['staff_id'] !== '' ? (int)$row['staff_id'] : null;
            if ($scope_staff_id === null && $staff_id_col) {
                $s2 = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
                $s2->bind_param("i", $user_id);
                $s2->execute();
                $r2 = $s2->get_result()->fetch_assoc();
                $s2->close();
                if ($r2) {
                    $scope_staff_id = (int)$r2['staff_id'];
                }
            }
            $scope_department_id = $dept_col ? (int)($row['department_id'] ?? 0) : 0;
            $is_hod = $hod_col && !empty($row['is_hod']);
            if ($roleNorm === 'specialist' && !$is_hod) {
                $scope_department_id = null;
            }
            if ($roleNorm === 'department head' && $is_hod) {
                $scope_staff_id = null;
            }
        }
    }
    // If session is Specialist but users row was missing / staff_id empty, resolve staff_id like fetch_events_specialist.php.
    if ($roleNorm === 'specialist' && ($scope_staff_id === null || $scope_staff_id === 0)) {
        $s3 = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
        if ($s3) {
            $s3->bind_param("i", $user_id);
            $s3->execute();
            $r3 = $s3->get_result()->fetch_assoc();
            $s3->close();
            if ($r3 && isset($r3['staff_id'])) {
                $scope_staff_id = (int)$r3['staff_id'];
            }
        }
    }
}

$events = [];

if (!$use_request_appointments) {
    $tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
}
if (!$use_request_appointments && $tbl && $tbl->num_rows > 0) {
    $where = ["a.status != 'Cancelled'"];
    $joins = "FROM appointments a
        LEFT JOIN registrations r ON r.id = a.registration_id
        LEFT JOIN staff s ON s.staff_id = a.staff_id
        LEFT JOIN departments d ON d.id = a.department_id";
    $params = [];
    $types = '';

    if ($can_see_all) {
        if ($view === 'mine' && $scope_staff_id) {
            $where[] = "a.staff_id = ?";
            $params[] = $scope_staff_id;
            $types .= 'i';
        } elseif ($view === 'department' && $filter_department_id) {
            $where[] = "a.department_id = ?";
            $params[] = $filter_department_id;
            $types .= 'i';
        } elseif ($view === 'department' && $scope_department_id && !$filter_department_id) {
            $where[] = "a.department_id = ?";
            $params[] = $scope_department_id;
            $types .= 'i';
        }
    } else {
        // Specialist HOD has both staff_id and department_id: Department View must show whole dept (align with specialist scheduler).
        if ($view === 'department' && $scope_department_id !== null) {
            $where[] = "a.department_id = ?";
            $params[] = $scope_department_id;
            $types .= 'i';
        } elseif ($scope_staff_id !== null) {
            $where[] = "a.staff_id = ?";
            $params[] = $scope_staff_id;
            $types .= 'i';
        } elseif ($scope_department_id !== null) {
            $where[] = "a.department_id = ?";
            $params[] = $scope_department_id;
            $types .= 'i';
        }
    }

    if ($filter_staff_id) {
        $where[] = "a.staff_id = ?";
        $params[] = $filter_staff_id;
        $types .= 'i';
    }
    if ($filter_department_id && $can_see_all) {
        $idx = array_search('a.department_id = ?', $where);
        if ($idx === false) {
            $where[] = "a.department_id = ?";
            $params[] = $filter_department_id;
            $types .= 'i';
        }
    }
    if ($filter_resource_id) {
        $where[] = "a.resource_id = ?";
        $params[] = $filter_resource_id;
        $types .= 'i';
    }

    $sql = "SELECT a.id, a.registration_id, a.staff_id, a.department_id, a.service_type, a.resource_id, a.start_time, a.end_time, a.status,
            r.full_name AS patient_name, s.full_name AS specialist_name, d.name AS department_name
            $joins
            WHERE " . implode(' AND ', $where) . "
            ORDER BY a.start_time ASC";
    $stmt = $conn->prepare($sql);
    if ($stmt && ($types === '' || count($params) > 0)) {
        if ($types !== '') $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $start = calendar_events_format_iso_datetime($row['start_time']);
            $end = calendar_events_format_iso_datetime($row['end_time']);
            if (!$start) continue;
            if (!$end) $end = $start;

            $check_date = substr($start, 0, 10);
            $check_time = substr($start, 11, 5);
            $check_key = (int)$row['registration_id'] . '|' . $check_date . '|' . $check_time;
            if (isset($assignment_truth[$check_key]) && (int)$assignment_truth[$check_key] > 0 && (int)$assignment_truth[$check_key] !== (int)$row['staff_id']) {
                continue;
            }

            $title = ($row['patient_name'] ?: 'Athlete') . ' – ' . ($row['service_type'] ?: 'Session') . ' (' . ($row['specialist_name'] ?: '') . ')';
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
                'extendedProps' => [
                    'type' => 'appointment',
                    'appointmentId' => (int)$row['id'],
                    'registrationId' => (int)$row['registration_id'],
                    'staffId' => (int)$row['staff_id'],
                    'patientName' => $row['patient_name'],
                    'specialistName' => $row['specialist_name'],
                    'departmentName' => $row['department_name'],
                    'serviceType' => $row['service_type'],
                    'status' => $row['status'],
                ],
            ];
        }
        $stmt->close();
    }
}

// Prefer session_allocations table for allotted + counselling (counselling assign & session booking stored there)
$tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
$use_session_allocations = ($tbl_sa && $tbl_sa->num_rows > 0);

if ($use_session_allocations) {
    if (!$use_request_appointments) {
        // ---- Allotted (regular session) events from session_allocations ----
        $sa_where = ["sa.session_type = 'regular'", "(r.category IS NULL OR LOWER(TRIM(r.category)) != 'intern')"];
        $sa_params = [];
        $sa_types = '';
        if ($can_see_all) {
            if ($view === 'mine' && $scope_staff_id !== null && $scope_staff_id > 0) {
                $sa_where[] = "sa.staff_id = ?";
                $sa_params[] = $scope_staff_id;
                $sa_types .= 'i';
            } elseif ($view === 'department' && ($filter_department_id || $scope_department_id)) {
                $dept_id = $filter_department_id ?: $scope_department_id;
                $sa_where[] = "u.department_id = ?";
                $sa_params[] = $dept_id;
                $sa_types .= 'i';
            }
        } else {
            if ($view === 'department' && $scope_department_id !== null) {
                $sa_where[] = "u.department_id = ?";
                $sa_params[] = $scope_department_id;
                $sa_types .= 'i';
            } elseif ($scope_staff_id !== null) {
                $sa_where[] = "sa.staff_id = ?";
                $sa_params[] = $scope_staff_id;
                $sa_types .= 'i';
            } elseif ($scope_department_id !== null) {
                $sa_where[] = "u.department_id = ?";
                $sa_params[] = $scope_department_id;
                $sa_types .= 'i';
            }
        }
        if ($filter_staff_id) {
            $sa_where[] = "sa.staff_id = ?";
            $sa_params[] = $filter_staff_id;
            $sa_types .= 'i';
        }
        if ($filter_department_id && $can_see_all) {
            $idx = array_search('u.department_id = ?', $sa_where);
            if ($idx === false) {
                $sa_where[] = "u.department_id = ?";
                $sa_params[] = $filter_department_id;
                $sa_types .= 'i';
            }
        }
        $sa_sql = "SELECT sa.id AS allocation_id, sa.registration_id, sa.staff_id, 
                         sa.scheduled_date, 
                         sa.scheduled_time, 
                         sa.status,
                         r.full_name AS patient_name, s.full_name AS specialist_name
                  FROM session_allocations sa
                  INNER JOIN registrations r ON r.id = sa.registration_id
                  INNER JOIN staff s ON s.staff_id = sa.staff_id
                  LEFT JOIN users u ON s.user_id = u.id
                  WHERE " . implode(' AND ', $sa_where);
        $sa_stmt = $conn->prepare($sa_sql);
        if ($sa_stmt && ($sa_types === '' || count($sa_params) > 0)) {
            if ($sa_types !== '') $sa_stmt->bind_param($sa_types, ...$sa_params);
            $sa_stmt->execute();
            $sa_res = $sa_stmt->get_result();
            while ($row = $sa_res->fetch_assoc()) {
                $date = is_string($row['scheduled_date']) ? trim(explode(' ', $row['scheduled_date'])[0]) : date('Y-m-d', strtotime($row['scheduled_date']));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
                $timeRaw = $row['scheduled_time'];
                $time = is_string($timeRaw) ? trim($timeRaw) : '';
                if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $time, $tm)) {
                    $time = sprintf('%02d:%02d:%02d', (int)$tm[1], (int)$tm[2], isset($tm[3]) ? (int)$tm[3] : 0);
                } elseif (strlen($time) === 5 && preg_match('/^\d{1,2}:\d{2}$/', $time)) {
                    $time .= ':00';
                } elseif (is_numeric($timeRaw) && (int)$timeRaw >= 0 && (int)$timeRaw < 86400) {
                    $secs = (int)$timeRaw;
                    $time = sprintf('%02d:%02d:%02d', (int)floor($secs / 3600), (int)floor(($secs % 3600) / 60), $secs % 60);
                } else {
                    $time = '09:00:00';
                }

                $check_time = calendar_events_normalize_time_hhmm($time);
                $check_key = (int)$row['registration_id'] . '|' . $date . '|' . $check_time;
                if (isset($assignment_truth[$check_key]) && (int)$assignment_truth[$check_key] > 0 && (int)$assignment_truth[$check_key] !== (int)$row['staff_id']) {
                    continue;
                }

                $start = calendar_events_format_iso_datetime($date . ' ' . $time);
                if (!$start) continue;
                $end = date('Y-m-d\TH:i:s', strtotime($start . ' +45 minutes'));
                $title = ($row['patient_name'] ?: 'Athlete') . ' – Allotted (' . ($row['specialist_name'] ?: '') . ')';
                $events[] = [
                    'id' => 'allotted-' . $row['registration_id'] . '-' . ($row['allocation_id'] ?? 0),
                    'title' => $title,
                    'start' => $start,
                    'end' => $end,
                    'backgroundColor' => '#059669',
                    'borderColor' => '#047857',
                    'extendedProps' => [
                        'type' => 'allotted',
                        'registrationId' => (int)$row['registration_id'],
                        'staffId' => (int)$row['staff_id'],
                        'patientName' => $row['patient_name'],
                        'specialistName' => $row['specialist_name'],
                    ],
                ];
            }
            $sa_stmt->close();
        }

        // Build dedupe keys from session_allocations-backed allotted events (registration + date + time)
        $allotted_seen_keys = [];
        foreach ($events as $ev) {
            if (($ev['extendedProps']['type'] ?? '') !== 'allotted') {
                continue;
            }
            $rid = (int) ($ev['extendedProps']['registrationId'] ?? 0);
            $start = $ev['start'] ?? '';
            if ($rid <= 0 || $start === '') {
                continue;
            }
            if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{1,2}:\d{2})/', (string) $start, $m)) {
                $time = $m[2];
                if (preg_match('/^\d:/', $time)) $time = '0' . $time;
                $allotted_seen_keys[$rid . '|' . $m[1] . '|' . substr($time, 0, 5)] = true;
            }
        }

        // Always merge allotted rows from registrations (same source as specialist_scheduler fetch_events_specialist.php).
        // Previously we skipped rows when a session_allocations row existed; date/time/join mismatches then hid HOD assignments from the Scheduler.
        $has_allotted_cols = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_staff_id'")->num_rows > 0
            && $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'")->num_rows > 0
            && $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'")->num_rows > 0;
        if ($has_allotted_cols) {
            $legacy_where = ["r.allotted_staff_id IS NOT NULL", "r.appointment_date IS NOT NULL", "r.appointment_time IS NOT NULL", "LOWER(TRIM(COALESCE(r.category,''))) != 'intern'"];
            $legacy_params = [];
            $legacy_types = '';
            if ($can_see_all) {
                if ($view === 'mine' && $scope_staff_id !== null && $scope_staff_id > 0) {
                    $legacy_where[] = "r.allotted_staff_id = ?"; $legacy_params[] = $scope_staff_id; $legacy_types .= 'i';
                } elseif ($view === 'department' && ($filter_department_id || $scope_department_id)) {
                    $dept_id = $filter_department_id ?: $scope_department_id;
                    $legacy_where[] = "u.department_id = ?"; $legacy_params[] = $dept_id; $legacy_types .= 'i';
                }
            } else {
                if ($view === 'department' && $scope_department_id !== null) {
                    $legacy_where[] = "u.department_id = ?"; $legacy_params[] = $scope_department_id; $legacy_types .= 'i';
                } elseif ($scope_staff_id !== null) {
                    $legacy_where[] = "r.allotted_staff_id = ?"; $legacy_params[] = $scope_staff_id; $legacy_types .= 'i';
                } elseif ($scope_department_id !== null) {
                    $legacy_where[] = "u.department_id = ?"; $legacy_params[] = $scope_department_id; $legacy_types .= 'i';
                }
            }
            if ($filter_staff_id) {
                $legacy_where[] = "r.allotted_staff_id = ?"; $legacy_params[] = $filter_staff_id; $legacy_types .= 'i';
            }
            if ($filter_department_id && $can_see_all && array_search('u.department_id = ?', $legacy_where) === false) {
                $legacy_where[] = "u.department_id = ?"; $legacy_params[] = $filter_department_id; $legacy_types .= 'i';
            }
            $legacy_sql = "SELECT r.id AS registration_id, r.full_name AS patient_name, r.appointment_date, r.appointment_time, s.staff_id, s.full_name AS specialist_name
                      FROM registrations r INNER JOIN staff s ON r.allotted_staff_id = s.staff_id LEFT JOIN users u ON s.user_id = u.id
                      WHERE " . implode(' AND ', $legacy_where);
            $legacy_stmt = $conn->prepare($legacy_sql);
            if ($legacy_stmt && ($legacy_types === '' || count($legacy_params) > 0)) {
                if ($legacy_types !== '') $legacy_stmt->bind_param($legacy_types, ...$legacy_params);
                $legacy_stmt->execute();
                $legacy_res = $legacy_stmt->get_result();
                while ($row = $legacy_res->fetch_assoc()) {
                    $date = is_string($row['appointment_date']) ? trim(explode(' ', $row['appointment_date'])[0]) : date('Y-m-d', strtotime($row['appointment_date']));
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
                    $timeRaw = $row['appointment_time'];
                    $time = is_string($timeRaw) ? trim($timeRaw) : '';
                    if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $time, $tm)) {
                        $time = sprintf('%02d:%02d:%02d', (int)$tm[1], (int)$tm[2], isset($tm[3]) ? (int)$tm[3] : 0);
                    } elseif (strlen($time) === 5 && preg_match('/^\d{1,2}:\d{2}$/', $time)) { $time .= ':00';
                    } elseif (is_numeric($timeRaw) && (int)$timeRaw >= 0 && (int)$timeRaw < 86400) {
                        $secs = (int)$timeRaw;
                        $time = sprintf('%02d:%02d:%02d', (int)floor($secs / 3600), (int)floor(($secs % 3600) / 60), $secs % 60);
                    } else { $time = '09:00:00'; }

                    $check_time = calendar_events_normalize_time_hhmm($time);
                    $check_key = (int)$row['registration_id'] . '|' . $date . '|' . $check_time;
                    if (isset($assignment_truth[$check_key]) && (int)$assignment_truth[$check_key] > 0 && (int)$assignment_truth[$check_key] !== (int)$row['staff_id']) {
                        continue;
                    }

                    $start = calendar_events_format_iso_datetime($date . ' ' . $time);
                    if (!$start) continue;
                    $dedupe_key = (int) $row['registration_id'] . '|' . $date . '|' . $check_time;
                    if (isset($allotted_seen_keys[$dedupe_key])) {
                        continue;
                    }
                    $allotted_seen_keys[$dedupe_key] = true;
                    $end = date('Y-m-d\TH:i:s', strtotime($start . ' +45 minutes'));
                    $events[] = [
                        'id' => 'allotted-reg-' . $row['registration_id'],
                        'title' => ($row['patient_name'] ?: 'Athlete') . ' – Allotted (' . ($row['specialist_name'] ?: '') . ')',
                        'start' => $start, 'end' => $end,
                        'backgroundColor' => '#059669', 'borderColor' => '#047857',
                        'extendedProps' => ['type' => 'allotted', 'registrationId' => (int)$row['registration_id'], 'staffId' => (int)$row['staff_id'], 'patientName' => $row['patient_name'], 'specialistName' => $row['specialist_name']],
                    ];
                }
                $legacy_stmt->close();
            }
        }
    }

    // ---- Counselling events from session_allocations ----
    $csa_where = ["sa.session_type = 'counselling'", "(r.category IS NULL OR LOWER(TRIM(r.category)) != 'intern')"];
    $csa_params = [];
    $csa_types = '';
    if ($can_see_all) {
        if ($view === 'mine' && $scope_staff_id !== null && $scope_staff_id > 0) {
            $csa_where[] = "sa.staff_id = ?";
            $csa_params[] = $scope_staff_id;
            $csa_types .= 'i';
        } elseif ($view === 'department' && ($filter_department_id || $scope_department_id)) {
            $dept_id = $filter_department_id ?: $scope_department_id;
            $csa_where[] = "u.department_id = ?";
            $csa_params[] = $dept_id;
            $csa_types .= 'i';
        }
    } else {
        if ($view === 'department' && $scope_department_id !== null) {
            $csa_where[] = "u.department_id = ?";
            $csa_params[] = $scope_department_id;
            $csa_types .= 'i';
        } elseif ($scope_staff_id !== null) {
            $csa_where[] = "sa.staff_id = ?";
            $csa_params[] = $scope_staff_id;
            $csa_types .= 'i';
        } elseif ($scope_department_id !== null) {
            $csa_where[] = "u.department_id = ?";
            $csa_params[] = $scope_department_id;
            $csa_types .= 'i';
        }
    }
    if ($filter_staff_id) {
        $csa_where[] = "sa.staff_id = ?";
        $csa_params[] = $filter_staff_id;
        $csa_types .= 'i';
    }
    if ($filter_department_id && $can_see_all) {
        $idx = array_search('u.department_id = ?', $csa_where);
        if ($idx === false) {
            $csa_where[] = "u.department_id = ?";
            $csa_params[] = $filter_department_id;
            $csa_types .= 'i';
        }
    }
    $csa_sql = "SELECT sa.id AS allocation_id, sa.registration_id, sa.staff_id, 
                     COALESCE(r.counselling_scheduled_date, sa.scheduled_date) AS scheduled_date, 
                     COALESCE(r.counselling_scheduled_time, sa.scheduled_time) AS scheduled_time, 
                     sa.status,
                     r.full_name AS patient_name, COALESCE(r.counselling_completed, 0) AS counselling_completed, s.full_name AS counsellor_name
              FROM session_allocations sa
              INNER JOIN registrations r ON r.id = sa.registration_id
              INNER JOIN staff s ON s.staff_id = sa.staff_id
              LEFT JOIN users u ON s.user_id = u.id
              WHERE " . implode(' AND ', $csa_where);
    $csa_stmt = $conn->prepare($csa_sql);
    if ($csa_stmt && ($csa_types === '' || count($csa_params) > 0)) {
        if ($csa_types !== '') $csa_stmt->bind_param($csa_types, ...$csa_params);
        $csa_stmt->execute();
        $csa_res = $csa_stmt->get_result();
        while ($row = $csa_res->fetch_assoc()) {
            $dateRaw = $row['scheduled_date'];
            if ($dateRaw === null || $dateRaw === '') continue;
            $date = is_string($dateRaw) ? trim(explode(' ', $dateRaw)[0]) : date('Y-m-d', strtotime((string)$dateRaw));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
            $timeRaw = $row['scheduled_time'];
            $time = is_string($timeRaw) ? trim($timeRaw) : '';
            if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $time, $tm)) {
                $time = sprintf('%02d:%02d:%02d', (int)$tm[1], (int)$tm[2], isset($tm[3]) ? (int)$tm[3] : 0);
            } elseif (strlen($time) === 5 && preg_match('/^\d{1,2}:\d{2}$/', $time)) {
                $time .= ':00';
            } elseif (is_numeric($timeRaw) && (int)$timeRaw >= 0 && (int)$timeRaw < 86400) {
                $secs = (int)$timeRaw;
                $time = sprintf('%02d:%02d:%02d', (int)floor($secs / 3600), (int)floor(($secs % 3600) / 60), $secs % 60);
            } else {
                $time = '09:00:00';
            }
            $start = $date . 'T' . $time;
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +30 minutes'));
            $completed = !empty($row['counselling_completed']) || (isset($row['status']) && strtolower($row['status']) === 'completed');
            $title = ($row['patient_name'] ?: 'Athlete') . ' – Counselling (' . ($row['counsellor_name'] ?: '') . ')';
            if ($completed) $title .= ' ✓';
            $events[] = [
                'id' => 'counselling-' . $row['registration_id'] . '-' . ($row['allocation_id'] ?? 0),
                'title' => $title,
                'start' => $start,
                'end' => $end,
                'backgroundColor' => $completed ? '#4b5563' : '#7c3aed',
                'borderColor' => $completed ? '#374151' : '#6d28d9',
                'extendedProps' => [
                    'type' => 'counselling',
                    'registrationId' => (int)$row['registration_id'],
                    'staffId' => (int)$row['staff_id'],
                    'patientName' => $row['patient_name'],
                    'counsellorName' => $row['counsellor_name'],
                    'completed' => (bool)$completed,
                ],
            ];
        }
        $csa_stmt->close();
    }
} else {
    // Fallback: allotted + counselling from registrations (when session_allocations table does not exist)
    $has_allotted = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_staff_id'")->num_rows > 0;
    $has_app_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'")->num_rows > 0;
    $has_app_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'")->num_rows > 0;
    if ($has_allotted && $has_app_date && $has_app_time) {
        $allot_where = ["r.allotted_staff_id IS NOT NULL", "r.appointment_date IS NOT NULL", "r.appointment_time IS NOT NULL", "LOWER(TRIM(COALESCE(r.category,''))) != 'intern'"];
        $allot_params = []; $allot_types = '';
        if ($can_see_all) {
            if ($view === 'mine' && $scope_staff_id !== null && $scope_staff_id > 0) {
                $allot_where[] = "r.allotted_staff_id = ?"; $allot_params[] = $scope_staff_id; $allot_types .= 'i';
            } elseif ($view === 'department' && ($filter_department_id || $scope_department_id)) {
                $dept_id = $filter_department_id ?: $scope_department_id;
                $allot_where[] = "u.department_id = ?"; $allot_params[] = $dept_id; $allot_types .= 'i';
            }
        } else {
            if ($view === 'department' && $scope_department_id !== null) {
                $allot_where[] = "u.department_id = ?"; $allot_params[] = $scope_department_id; $allot_types .= 'i';
            } elseif ($scope_staff_id !== null) {
                $allot_where[] = "r.allotted_staff_id = ?"; $allot_params[] = $scope_staff_id; $allot_types .= 'i';
            } elseif ($scope_department_id !== null) {
                $allot_where[] = "u.department_id = ?"; $allot_params[] = $scope_department_id; $allot_types .= 'i';
            }
        }
        if ($filter_staff_id) { $allot_where[] = "r.allotted_staff_id = ?"; $allot_params[] = $filter_staff_id; $allot_types .= 'i'; }
        if ($filter_department_id && $can_see_all) {
            if (array_search('u.department_id = ?', $allot_where) === false) {
                $allot_where[] = "u.department_id = ?"; $allot_params[] = $filter_department_id; $allot_types .= 'i';
            }
        }
        $allot_sql = "SELECT r.id AS registration_id, r.full_name AS patient_name, r.appointment_date, r.appointment_time, s.staff_id, s.full_name AS specialist_name
                  FROM registrations r INNER JOIN staff s ON r.allotted_staff_id = s.staff_id LEFT JOIN users u ON s.user_id = u.id
                  WHERE " . implode(' AND ', $allot_where);
        $allot_stmt = $conn->prepare($allot_sql);
        if ($allot_stmt && ($allot_types === '' || count($allot_params) > 0)) {
            if ($allot_types !== '') $allot_stmt->bind_param($allot_types, ...$allot_params);
            $allot_stmt->execute();
            $allot_res = $allot_stmt->get_result();
            while ($row = $allot_res->fetch_assoc()) {
                $date = is_string($row['appointment_date']) ? trim(explode(' ', $row['appointment_date'])[0]) : date('Y-m-d', strtotime($row['appointment_date']));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
                $timeRaw = $row['appointment_time'];
                $time = is_string($timeRaw) ? trim($timeRaw) : '';
                if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $time, $tm)) {
                    $time = sprintf('%02d:%02d:%02d', (int)$tm[1], (int)$tm[2], isset($tm[3]) ? (int)$tm[3] : 0);
                } elseif (strlen($time) === 5 && preg_match('/^\d{1,2}:\d{2}$/', $time)) { $time .= ':00';
                } elseif (is_numeric($timeRaw) && (int)$timeRaw >= 0 && (int)$timeRaw < 86400) {
                    $secs = (int)$timeRaw;
                    $time = sprintf('%02d:%02d:%02d', (int)floor($secs / 3600), (int)floor(($secs % 3600) / 60), $secs % 60);
                } else { $time = '09:00:00'; }
                $start = $date . 'T' . $time;
                $end = date('Y-m-d\TH:i:s', strtotime($start . ' +45 minutes'));
                $events[] = [
                    'id' => 'allotted-' . $row['registration_id'],
                    'title' => ($row['patient_name'] ?: 'Athlete') . ' – Allotted (' . ($row['specialist_name'] ?: '') . ')',
                    'start' => $start, 'end' => $end,
                    'backgroundColor' => '#059669', 'borderColor' => '#047857',
                    'extendedProps' => ['type' => 'allotted', 'registrationId' => (int)$row['registration_id'], 'staffId' => (int)$row['staff_id'], 'patientName' => $row['patient_name'], 'specialistName' => $row['specialist_name']],
                ];
            }
            $allot_stmt->close();
        }
    }

    $has_counsellor = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'")->num_rows > 0;
    $has_cs_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_date'")->num_rows > 0;
    $has_cs_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_time'")->num_rows > 0;
    if (!$has_cs_date) { $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_date DATE NULL DEFAULT NULL"); $has_cs_date = true; }
    if (!$has_cs_time) { $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_time TIME NULL DEFAULT NULL"); $has_cs_time = true; }
    if ($has_counsellor && $has_cs_date && $has_cs_time) {
        $need_dept_join = false;
        $couns_where = ["r.counsellor_staff_id IS NOT NULL", "(r.category IS NULL OR LOWER(TRIM(r.category)) != 'intern')"];
        $couns_params = []; $couns_types = '';
        if ($can_see_all) {
            if ($view === 'mine' && $scope_staff_id !== null && $scope_staff_id > 0) {
                $couns_where[] = "r.counsellor_staff_id = ?"; $couns_params[] = $scope_staff_id; $couns_types .= 'i';
            } elseif ($view === 'department' && ($filter_department_id || $scope_department_id)) {
                $need_dept_join = true;
                $dept_id = $filter_department_id ?: $scope_department_id;
                $couns_where[] = "u.department_id = ?"; $couns_params[] = $dept_id; $couns_types .= 'i';
            }
        } else {
            if ($view === 'department' && $scope_department_id !== null) {
                $need_dept_join = true;
                $couns_where[] = "u.department_id = ?"; $couns_params[] = $scope_department_id; $couns_types .= 'i';
            } elseif ($scope_staff_id !== null) {
                $couns_where[] = "r.counsellor_staff_id = ?"; $couns_params[] = $scope_staff_id; $couns_types .= 'i';
            } elseif ($scope_department_id !== null) {
                $need_dept_join = true;
                $couns_where[] = "u.department_id = ?"; $couns_params[] = $scope_department_id; $couns_types .= 'i';
            }
        }
        if ($filter_staff_id) { $couns_where[] = "r.counsellor_staff_id = ?"; $couns_params[] = $filter_staff_id; $couns_types .= 'i'; }
        if ($filter_department_id && $can_see_all && !$need_dept_join) {
            $need_dept_join = true;
            $couns_where[] = "u.department_id = ?"; $couns_params[] = $filter_department_id; $couns_types .= 'i';
        }
        $join_clause = $need_dept_join ? " INNER JOIN staff s ON r.counsellor_staff_id = s.staff_id LEFT JOIN users u ON s.user_id = u.id" : " INNER JOIN staff s ON r.counsellor_staff_id = s.staff_id";
        $couns_sql = "SELECT r.id AS registration_id, r.full_name AS patient_name, r.counselling_scheduled_date, r.counselling_scheduled_time, r.counselling_completed, s.staff_id, s.full_name AS counsellor_name
                  FROM registrations r" . $join_clause . "
                  WHERE " . implode(' AND ', $couns_where) . " AND r.counselling_scheduled_date IS NOT NULL AND r.counselling_scheduled_time IS NOT NULL";
        $cstmt = $conn->prepare($couns_sql);
        if ($cstmt) {
            if ($couns_types !== '' && count($couns_params) > 0) $cstmt->bind_param($couns_types, ...$couns_params);
            $cstmt->execute();
            $cres = $cstmt->get_result();
            while ($row = $cres->fetch_assoc()) {
                $dateRaw = $row['counselling_scheduled_date'];
                if ($dateRaw === null || $dateRaw === '') continue;
                $date = is_string($dateRaw) ? trim(explode(' ', $dateRaw)[0]) : date('Y-m-d', strtotime((string)$dateRaw));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
                $timeRaw = $row['counselling_scheduled_time'];
                $time = is_string($timeRaw) ? trim($timeRaw) : '';
                if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $time, $tm)) {
                    $time = sprintf('%02d:%02d:%02d', (int)$tm[1], (int)$tm[2], isset($tm[3]) ? (int)$tm[3] : 0);
                } elseif (strlen($time) === 5 && preg_match('/^\d{1,2}:\d{2}$/', $time)) { $time .= ':00';
                } elseif (is_numeric($timeRaw) && (int)$timeRaw >= 0 && (int)$timeRaw < 86400) {
                    $secs = (int)$timeRaw;
                    $time = sprintf('%02d:%02d:%02d', (int)floor($secs / 3600), (int)floor(($secs % 3600) / 60), $secs % 60);
                } else { $time = '09:00:00'; }
                $start = $date . 'T' . $time;
                $end = date('Y-m-d\TH:i:s', strtotime($start . ' +30 minutes'));
                $completed = !empty($row['counselling_completed']);
                $title = ($row['patient_name'] ?: 'Athlete') . ' – Counselling (' . ($row['counsellor_name'] ?: '') . ')';
                if ($completed) $title .= ' ✓';
                $events[] = [
                    'id' => 'counselling-' . $row['registration_id'],
                    'title' => $title, 'start' => $start, 'end' => $end,
                    'backgroundColor' => $completed ? '#4b5563' : '#7c3aed', 'borderColor' => $completed ? '#374151' : '#6d28d9',
                    'extendedProps' => ['type' => 'counselling', 'registrationId' => (int)$row['registration_id'], 'staffId' => (int)$row['staff_id'], 'patientName' => $row['patient_name'], 'counsellorName' => $row['counsellor_name'], 'completed' => $completed],
                ];
            }
        }
    }
}

// ---- Appointment Requests (not yet booked) ----
// Included after both modern and fallback sources to allow deduplication using seen keys.
$tbl_ar = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
if ($tbl_ar && $tbl_ar->num_rows > 0) {
    // Include pending, assigned, auto_assigned, booked, scheduled.
    $ar_where = ["LOWER(TRIM(ar.status)) IN ('pending', 'assigned', 'auto_assigned', 'booked', 'scheduled')"];
    $ar_params = [];
    $ar_types = '';

    if ($can_see_all) {
        if ($view === 'mine' && $scope_staff_id) {
            $ar_where[] = "ar.assigned_staff_id = ?";
            $ar_params[] = $scope_staff_id;
            $ar_types .= 'i';
        } elseif ($view === 'department' && ($filter_department_id || $scope_department_id)) {
            $did = $filter_department_id ?: $scope_department_id;
            $ar_where[] = "ar.department_id = ?";
            $ar_params[] = $did;
            $ar_types .= 'i';
        }
    } else {
        if ($view === 'department' && $scope_department_id !== null) {
            $ar_where[] = "ar.department_id = ?";
            $ar_params[] = $scope_department_id;
            $ar_types .= 'i';
        } elseif ($scope_staff_id !== null) {
            $ar_where[] = "ar.assigned_staff_id = ?";
            $ar_params[] = $scope_staff_id;
            $ar_types .= 'i';
        } elseif ($scope_department_id !== null) {
            $ar_where[] = "ar.department_id = ?";
            $ar_params[] = $scope_department_id;
            $ar_types .= 'i';
        }
    }

    if ($filter_staff_id) {
        $ar_where[] = "ar.assigned_staff_id = ?";
        $ar_params[] = $filter_staff_id;
        $ar_types .= 'i';
    }
    if ($filter_department_id && $can_see_all && array_search('ar.department_id = ?', $ar_where) === false) {
        $ar_where[] = "ar.department_id = ?";
        $ar_params[] = $filter_department_id;
        $ar_types .= 'i';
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

        // Build a dedupe map from already added events (allotted/counselling)
        $seen_session_keys = [];
        foreach ($events as $ev) {
            $rid = (int) ($ev['extendedProps']['registrationId'] ?? 0);
            $start = (string) ($ev['start'] ?? '');
            if ($rid > 0 && $start !== '') {
                $date = substr($start, 0, 10);
                $time = substr($start, 11, 5);
                if (preg_match('/^\d:/', $time)) $time = '0' . $time;
                $key = $rid . '|' . $date . '|' . $time;
                $seen_session_keys[$key] = true;
            }
        }

        while ($row = $ar_res->fetch_assoc()) {
            $date = $row['requested_date'];
            $start_time = $row['slot_start_time'];
            $end_time = $row['slot_end_time'];
            
            $start = calendar_events_format_iso_datetime($date . ' ' . $start_time);
            $end = calendar_events_format_iso_datetime($date . ' ' . $end_time);
            if (!$start) continue;
            if (!$end) $end = $start;

            $t_start_norm = calendar_events_normalize_time_hhmm($start_time);
            $dedupe_key = (int)$row['registration_id'] . '|' . $date . '|' . $t_start_norm;
            if (isset($seen_session_keys[$dedupe_key])) {
                continue;
            }
            
            $t_start = date('g:i A', strtotime($start_time));
            $t_end = date('g:i A', strtotime($end_time));
            $spec_name = $row['specialist_name'] ?: ($row['department_name'] ?: 'Unassigned');
            $title = ($row['patient_name'] ?: 'Athlete') . ' - ' . $spec_name . ' (' . $t_start . ' - ' . $t_end . ')';
            $events[] = [
                'id' => 'req-' . $row['id'],
                'title' => $title,
                'start' => $start,
                'end' => $end,
                'backgroundColor' => '#059669',
                'borderColor' => '#047857',
                'extendedProps' => [
                    'type' => 'appointment_request',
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

// Approved leave (consultant_leave_applications) — visible on schedulers; allocations blocked in get_slot_snapshot / booking.
require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);
$leave_q = $conn->query(
    "SELECT c.id, c.start_date, c.end_date, c.leave_type, s.staff_id,
            COALESCE(NULLIF(TRIM(s.full_name), ''), u.username) AS display_name,
            u.department_id AS uid_dept
     FROM consultant_leave_applications c
     INNER JOIN staff s ON s.user_id = c.user_id
     INNER JOIN users u ON u.id = c.user_id
     WHERE c.status = 'approved'"
);
if ($leave_q) {
    while ($row = $leave_q->fetch_assoc()) {
        $sid = (int) ($row['staff_id'] ?? 0);
        $sd = (string) ($row['start_date'] ?? '');
        $ed = (string) ($row['end_date'] ?? '');
        if ($sid <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sd) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ed)) {
            continue;
        }
        $uidDept = (int) ($row['uid_dept'] ?? 0);
        if ($can_see_all) {
            if ($filter_staff_id && $sid !== $filter_staff_id) {
                continue;
            }
            if ($filter_department_id && $uidDept !== $filter_department_id) {
                continue;
            }
        } else {
            if ($scope_staff_id !== null && $sid !== $scope_staff_id) {
                continue;
            }
            if ($view === 'department' && $scope_department_id !== null && $uidDept !== $scope_department_id) {
                continue;
            }
        }
        $endExclusive = date('Y-m-d', strtotime($ed . ' +1 day'));
        $lt = (string) ($row['leave_type'] ?? '');
        $title = 'Leave — ' . ($row['display_name'] ?? 'Staff') . ' (' . $lt . ')';
        $events[] = [
            'id' => 'leave-app-' . (int) ($row['id'] ?? 0) . '-' . $sid,
            'title' => $title,
            'start' => $sd,
            'end' => $endExclusive,
            'allDay' => true,
            'backgroundColor' => '#f43f5e',
            'borderColor' => '#f43f5e',
            'textColor' => '#ffffff',
            'extendedProps' => [
                'type' => 'approved_leave',
                'staffId' => $sid,
                'leaveType' => $lt,
                'staffName' => (string) ($row['display_name'] ?? 'Staff'),
                'leaveFrom' => $sd,
                'leaveTo' => $ed,
            ],
        ];
    }
}

// Centre Head meetings (visible to management roles; department / targeted user for specialists)
require_once __DIR__ . '/includes/centre_head_meeting_helper.php';
centre_head_meeting_append_calendar_events($conn, $events, [
    'can_see_all' => $can_see_all,
    'user_id' => $user_id,
    'viewer_department_id' => $viewer_department_id,
]);

// Scheduler activities
$sa_tbl2 = $conn->query("SHOW TABLES LIKE 'scheduler_activities'");
if ($sa_tbl2 && $sa_tbl2->num_rows > 0) {
    $aw = ["sa.start_at IS NOT NULL", "sa.end_at IS NOT NULL"];
    $ap = [];
    $at = '';
    if ($can_see_all) {
        if ($view === 'mine' && $scope_staff_id) {
            $aw[] = "sa.staff_id = ?";
            $ap[] = $scope_staff_id;
            $at .= 'i';
        } elseif ($view === 'department' && ($filter_department_id || $scope_department_id)) {
            $did = $filter_department_id ?: $scope_department_id;
            $aw[] = "sa.department_id = ?";
            $ap[] = (int)$did;
            $at .= 'i';
        }
    } else {
        if ($view === 'department' && $scope_department_id !== null) {
            $aw[] = "sa.department_id = ?";
            $ap[] = (int)$scope_department_id;
            $at .= 'i';
        } elseif ($scope_staff_id !== null) {
            $aw[] = "sa.staff_id = ?";
            $ap[] = (int)$scope_staff_id;
            $at .= 'i';
        } elseif ($scope_department_id !== null) {
            $aw[] = "sa.department_id = ?";
            $ap[] = (int)$scope_department_id;
            $at .= 'i';
        }
    }
    if ($filter_staff_id) {
        $aw[] = "sa.staff_id = ?";
        $ap[] = $filter_staff_id;
        $at .= 'i';
    }
    if ($filter_department_id && $can_see_all) {
        $aw[] = "sa.department_id = ?";
        $ap[] = $filter_department_id;
        $at .= 'i';
    }
    $sqlA = "SELECT sa.id, sa.title, sa.notes, sa.start_at, sa.end_at, sa.staff_id, sa.department_id,
                    COALESCE(NULLIF(TRIM(u.full_name), ''), u.username, 'User') AS created_by_name,
                    COALESCE(d.name, '') AS department_name
             FROM scheduler_activities sa
             LEFT JOIN users u ON u.id = sa.user_id
             LEFT JOIN departments d ON d.id = sa.department_id
             WHERE " . implode(' AND ', $aw) . "
             ORDER BY sa.start_at ASC";
    $stA = $conn->prepare($sqlA);
    if ($stA) {
        if ($at !== '') $stA->bind_param($at, ...$ap);
        $stA->execute();
        $rsA = $stA->get_result();
        while ($rsA && $rA = $rsA->fetch_assoc()) {
            $events[] = [
                'id' => 'activity-' . (int)($rA['id'] ?? 0),
                'title' => 'Activity — ' . (string)($rA['title'] ?? 'Task'),
                'start' => str_replace(' ', 'T', (string)($rA['start_at'] ?? '')),
                'end' => str_replace(' ', 'T', (string)($rA['end_at'] ?? '')),
                'backgroundColor' => '#0d9488',
                'borderColor' => '#0f766e',
                'extendedProps' => [
                    'type' => 'scheduler_activity',
                    'activityId' => (int)($rA['id'] ?? 0),
                    'notes' => (string)($rA['notes'] ?? ''),
                    'createdByName' => (string)($rA['created_by_name'] ?? 'User'),
                    'departmentName' => (string)($rA['department_name'] ?? ''),
                    'staffId' => (int)($rA['staff_id'] ?? 0),
                    'departmentId' => (int)($rA['department_id'] ?? 0),
                ],
            ];
        }
        $stA->close();
    }
}

// Always return a JSON array of events (appointments + session_allocations or registrations for allotted/counselling)
if (!is_array($events)) {
    $events = [];
}
echo json_encode(array_values($events));
$conn->close();

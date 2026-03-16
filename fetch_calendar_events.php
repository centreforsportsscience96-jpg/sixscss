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

$role = $_SESSION['role'] ?? '';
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

// Resolve role-based scope: who can see what
$scope_staff_id = null;   // Specialist: only their schedule
$scope_department_id = null; // HOD: only their department
$can_see_all = false;

if (in_array($role, ['Super Admin', 'Admin', 'Frontdesk'], true)) {
    $can_see_all = true;
} elseif ($role === 'Specialist' || $role === 'Department Head') {
    $staff_id_col = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'")->num_rows > 0;
    $dept_col = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'")->num_rows > 0;
    $hod_col = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
    $stmt = $conn->prepare("SELECT staff_id, department_id, is_hod FROM users WHERE id = ? AND role IN ('Specialist', 'Department Head') LIMIT 1");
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
                if ($r2) $scope_staff_id = (int)$r2['staff_id'];
            }
            $scope_department_id = $dept_col ? (int)($row['department_id'] ?? 0) : 0;
            $is_hod = $hod_col && !empty($row['is_hod']);
            if ($role === 'Specialist' && !$is_hod) {
                $scope_department_id = null;
            }
            if ($role === 'Department Head' && $is_hod) {
                $scope_staff_id = null;
            }
        }
    }
}

$events = [];

$tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
if ($tbl && $tbl->num_rows > 0) {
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
        if ($scope_staff_id !== null) {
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
            $start = $row['start_time'];
            $end = $row['end_time'];
            if (strpos($start, ' ') === false) $start .= ' 00:00:00';
            if (strpos($end, ' ') === false) $end .= ' 00:00:00';
            $start = str_replace(' ', 'T', $start);
            $end = str_replace(' ', 'T', $end);
            if (strlen($start) === 19) $start = substr($start, 0, 19);
            if (strlen($end) === 19) $end = substr($end, 0, 19);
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

// Counselling assignments: show as events at counselling_scheduled_date + counselling_scheduled_time (30 min)
$has_counsellor = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'")->num_rows > 0;
$has_cs_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_date'")->num_rows > 0;
$has_cs_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_time'")->num_rows > 0;
if (!$has_cs_date) { $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_date DATE NULL DEFAULT NULL"); $has_cs_date = true; }
if (!$has_cs_time) { $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_time TIME NULL DEFAULT NULL"); $has_cs_time = true; }
if ($has_counsellor && $has_cs_date && $has_cs_time) {
    $couns_where = ["r.counsellor_staff_id IS NOT NULL", "LOWER(TRIM(COALESCE(r.category,''))) != 'intern'"];
    $couns_params = [];
    $couns_types = '';
    if ($can_see_all) {
        if ($view === 'mine' && $scope_staff_id) {
            $couns_where[] = "r.counsellor_staff_id = ?";
            $couns_params[] = $scope_staff_id;
            $couns_types .= 'i';
        } elseif ($view === 'department' && ($filter_department_id || $scope_department_id)) {
            $dept_id = $filter_department_id ?: $scope_department_id;
            $couns_where[] = "u.department_id = ?";
            $couns_params[] = $dept_id;
            $couns_types .= 'i';
        }
    } else {
        if ($scope_staff_id !== null) {
            $couns_where[] = "r.counsellor_staff_id = ?";
            $couns_params[] = $scope_staff_id;
            $couns_types .= 'i';
        } elseif ($scope_department_id !== null) {
            $couns_where[] = "u.department_id = ?";
            $couns_params[] = $scope_department_id;
            $couns_types .= 'i';
        }
    }
    if ($filter_staff_id) {
        $couns_where[] = "r.counsellor_staff_id = ?";
        $couns_params[] = $filter_staff_id;
        $couns_types .= 'i';
    }
    $couns_sql = "SELECT r.id AS registration_id, r.full_name AS patient_name, r.counselling_scheduled_date, r.counselling_scheduled_time, r.counselling_completed,
                         s.staff_id, s.full_name AS counsellor_name
                  FROM registrations r
                  INNER JOIN staff s ON r.counsellor_staff_id = s.staff_id
                  LEFT JOIN users u ON s.user_id = u.id
                  WHERE " . implode(' AND ', $couns_where) . "
                    AND r.counselling_scheduled_date IS NOT NULL AND r.counselling_scheduled_time IS NOT NULL
                    AND TRIM(COALESCE(r.counselling_scheduled_date,'')) != '' AND TRIM(COALESCE(r.counselling_scheduled_time,'')) != ''";
    $cstmt = $conn->prepare($couns_sql);
    if ($cstmt && ($couns_types === '' || count($couns_params) > 0)) {
        if ($couns_types !== '') $cstmt->bind_param($couns_types, ...$couns_params);
        $cstmt->execute();
        $cres = $cstmt->get_result();
        while ($row = $cres->fetch_assoc()) {
            $dateRaw = $row['counselling_scheduled_date'];
            $date = is_string($dateRaw) ? trim(explode(' ', $dateRaw)[0]) : date('Y-m-d', strtotime($dateRaw));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
            $timeRaw = $row['counselling_scheduled_time'];
            $time = is_string($timeRaw) ? trim($timeRaw) : '';
            if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $time, $tm)) {
                $time = sprintf('%02d:%02d:%02d', (int)$tm[1], (int)$tm[2], isset($tm[3]) ? (int)$tm[3] : 0);
            } elseif (strlen($time) === 5 && preg_match('/^\d{1,2}:\d{2}$/', $time)) {
                $time .= ':00';
            } else {
                $time = '09:00:00';
            }
            $start = $date . 'T' . $time;
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +30 minutes'));
            $completed = !empty($row['counselling_completed']);
            $title = ($row['patient_name'] ?: 'Athlete') . ' – Counselling (' . ($row['counsellor_name'] ?: '') . ')';
            if ($completed) $title .= ' ✓';
            $events[] = [
                'id' => 'counselling-' . $row['registration_id'],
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
                    'completed' => $completed,
                ],
            ];
        }
        $cstmt->close();
    }
}

echo json_encode($events);
$conn->close();

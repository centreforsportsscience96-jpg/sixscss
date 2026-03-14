<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json');

// Central Scheduler: Front desk & Super Admin see everything (schedule blocks + all allocations)
if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode([]);
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die(json_encode([]));
}

$events = [];

// 1) Schedule blocks (all staff)
$sql = "SELECT sb.schedule_date, sb.schedule_hour, sb.status, s.full_name, s.role 
        FROM schedule_blocks sb 
        JOIN staff s ON sb.staff_id = s.staff_id";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $start_datetime = $row['schedule_date'] . 'T' . $row['schedule_hour'];
        $end_datetime = date('Y-m-d\TH:i:s', strtotime($start_datetime . ' +1 hour'));
        $color = '#16a34a';
        if ($row['status'] == 'Blocked') {
            $color = ($row['role'] == 'Intern') ? '#ca8a04' : '#2563eb';
        }
        $events[] = [
            'title' => $row['full_name'] . ' (' . $row['status'] . ')',
            'start' => $start_datetime,
            'end' => $end_datetime,
            'backgroundColor' => $color,
            'borderColor' => $color
        ];
    }
}

// 2) Allocations: patients allotted to specialists (with date/time)
$has_cols = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'")->num_rows > 0
    && $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'")->num_rows > 0
    && $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_staff_id'")->num_rows > 0;
if ($has_cols) {
    $alloc = $conn->query("
        SELECT r.appointment_date, r.appointment_time, r.full_name AS patient_name, s.full_name AS specialist_name
        FROM registrations r
        INNER JOIN staff s ON r.allotted_staff_id = s.staff_id
        WHERE r.allotted_staff_id IS NOT NULL AND r.appointment_date IS NOT NULL AND r.appointment_time IS NOT NULL
          AND COALESCE(TRIM(r.appointment_date),'') != '' AND COALESCE(r.appointment_time,'') != ''
          AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
    ");
    if ($alloc && $alloc->num_rows > 0) {
        while ($row = $alloc->fetch_assoc()) {
            $date = $row['appointment_date'];
            $time = $row['appointment_time'];
            if (strlen($time) === 5) $time .= ':00';
            $start_datetime = $date . 'T' . $time;
            $end_datetime = date('Y-m-d\TH:i:s', strtotime($start_datetime . ' +1 hour'));
            $events[] = [
                'title' => $row['patient_name'] . ' (with ' . $row['specialist_name'] . ')',
                'start' => $start_datetime,
                'end' => $end_datetime,
                'backgroundColor' => '#d97706',
                'borderColor' => '#b45309'
            ];
        }
    }
}

// 3) Counselling assignments: use counselling_scheduled_date/time if set (duration 30 min), else reg_date + 1 PM
$has_counsellor = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'")->num_rows > 0;
$has_reg_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'reg_date'")->num_rows > 0;
$has_cs_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_date'")->num_rows > 0;
$has_cs_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_scheduled_time'")->num_rows > 0;
if (!$has_cs_date) { $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_date DATE NULL DEFAULT NULL"); $has_cs_date = true; }
if (!$has_cs_time) { $conn->query("ALTER TABLE registrations ADD COLUMN counselling_scheduled_time TIME NULL DEFAULT NULL"); $has_cs_time = true; }
if ($has_counsellor && $has_reg_date) {
    // Show all counselling sessions (pending and completed) so details stay visible after completion
    $couns = $conn->query("
        SELECT r.reg_date, r.full_name AS patient_name, s.full_name AS counsellor_name,
               r.counselling_scheduled_date, r.counselling_scheduled_time, r.counselling_completed
        FROM registrations r
        INNER JOIN staff s ON r.counsellor_staff_id = s.staff_id
        WHERE r.counsellor_staff_id IS NOT NULL
          AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
          AND r.reg_date IS NOT NULL AND TRIM(COALESCE(r.reg_date,'')) != ''
    ");
    if ($couns && $couns->num_rows > 0) {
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
            $title = $row['patient_name'] . ' – Counselling (' . $row['counsellor_name'] . ')';
            if ($completed) $title .= ' ✓';
            $events[] = [
                'title' => $title,
                'start' => $start_datetime,
                'end' => $end_datetime,
                'backgroundColor' => $completed ? '#4b5563' : '#7c3aed',
                'borderColor' => $completed ? '#374151' : '#6d28d9'
            ];
        }
    }
}

// 4) Department allocations: allotted to dept, not yet to specialist (use reg_date + 10:00)
$has_dept = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'")->num_rows > 0;
if ($has_dept && $has_reg_date) {
    $dept_alloc = $conn->query("
        SELECT r.reg_date, r.full_name AS patient_name, d.name AS dept_name
        FROM registrations r
        INNER JOIN departments d ON r.allotted_department_id = d.id
        WHERE r.allotted_department_id IS NOT NULL AND (r.allotted_staff_id IS NULL OR r.allotted_staff_id = 0)
          AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
          AND r.reg_date IS NOT NULL AND TRIM(COALESCE(r.reg_date,'')) != ''
    ");
    if ($dept_alloc && $dept_alloc->num_rows > 0) {
        while ($row = $dept_alloc->fetch_assoc()) {
            $date = $row['reg_date'];
            if (strpos($date, ' ') !== false) $date = trim(explode(' ', $date)[0]);
            $start_datetime = $date . 'T10:00:00';
            $end_datetime = date('Y-m-d\TH:i:s', strtotime($start_datetime . ' +1 hour'));
            $events[] = [
                'title' => $row['patient_name'] . ' – Dept (' . $row['dept_name'] . ')',
                'start' => $start_datetime,
                'end' => $end_datetime,
                'backgroundColor' => '#059669',
                'borderColor' => '#047857'
            ];
        }
    }
}

echo json_encode($events);
$conn->close();
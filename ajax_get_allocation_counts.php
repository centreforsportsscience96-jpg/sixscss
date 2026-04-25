<?php
/**
 * Lightweight endpoint: returns specialist & counsellor allocation counts for the
 * logged-in user so the dashboard badges can be refreshed in real time.
 * Returns JSON:
 * {
 *   specialist_allotted: N,
 *   specialist_department: N,
 *   specialist_requests: N,
 *   specialist_total: N,
 *   counsellor: N,
 *   workspace_total: N
 * }
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode([
        'specialist_allotted' => 0,
        'specialist_department' => 0,
        'specialist_requests' => 0,
        'specialist_total' => 0,
        'counsellor' => 0,
        'workspace_total' => 0,
    ]);
    exit;
}

$user_id  = (int)($_SESSION['user_id'] ?? 0);
$servername = 'localhost';
$username   = 'ilitmysport_admin';
$password   = 'CSSsixs@123';
$dbname     = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode([
        'specialist_allotted' => 0,
        'specialist_department' => 0,
        'specialist_requests' => 0,
        'specialist_total' => 0,
        'counsellor' => 0,
        'workspace_total' => 0,
    ]);
    exit;
}

$staff_id = null;
$is_hod = false;
$hod_department_id = 0;
$can_appt_requests = false;
$cr = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
if ($cr && $cr->num_rows > 0) {
    $st = $conn->prepare("SELECT staff_id FROM users WHERE id = ? LIMIT 1");
    if ($st) {
        $st->bind_param('i', $user_id);
        $st->execute();
        $r = $st->get_result()->fetch_assoc();
        $st->close();
        if ($r && isset($r['staff_id']) && $r['staff_id'] !== null) {
            $staff_id = (int)$r['staff_id'];
        }
    }
}
if ($staff_id === null) {
    $st = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    if ($st) {
        $st->bind_param('i', $user_id);
        $st->execute();
        $r = $st->get_result()->fetch_assoc();
        $st->close();
        if ($r) $staff_id = (int)$r['staff_id'];
    }
}

$specialist_allotted_count = 0;
$specialist_department_count = 0;
$specialist_requests_count = 0;
$counsellor_count = 0;

if ($user_id > 0) {
    $perm_names = [];
    $pr = $conn->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . (int)$user_id);
    if ($pr && $pr->num_rows > 0) {
        while ($row = $pr->fetch_assoc()) {
            $perm_names[(string)$row['name']] = true;
        }
    }
    $can_appt_requests = !empty($perm_names['appointment_requests']);

    $hod_col = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
    $dept_col = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
    if ($hod_col && $hod_col->num_rows > 0 && $dept_col && $dept_col->num_rows > 0) {
        $st_hod = $conn->prepare("SELECT is_hod, department_id FROM users WHERE id = ? AND role IN ('Specialist','Centre Head') LIMIT 1");
        if ($st_hod) {
            $st_hod->bind_param('i', $user_id);
            $st_hod->execute();
            $hr = $st_hod->get_result()->fetch_assoc();
            $st_hod->close();
            if ($hr) {
                $is_hod = !empty($hr['is_hod']) && (string)$hr['is_hod'] !== '0';
                $hod_department_id = (int)($hr['department_id'] ?? 0);
            }
        }
    }
}

if ($staff_id !== null && $staff_id > 0) {
    // Specialist allocated-to-you count
    $has_counsellor_col = false;
    $counsellor_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'");
    if ($counsellor_col && $counsellor_col->num_rows > 0) {
        $has_counsellor_col = true;
    }
    $where = "COALESCE(appointment_status,'') IN ('Allotted','Extended') AND LOWER(TRIM(COALESCE(category,''))) != 'intern' AND allotted_staff_id = " . $staff_id;
    if ($has_counsellor_col) {
        $where .= " AND (COALESCE(counselling_completed, 0) = 1 OR counsellor_staff_id IS NULL)";
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM registrations WHERE $where");
    if ($res && ($row = $res->fetch_assoc())) {
        $specialist_allotted_count = (int)$row['c'];
        
        // If not HOD, filter to only Today's Queue as per user request
        if (!$is_hod) {
            $today_val = date('Y-m-d');
            // Exclude sessions that are today but whose scheduled time + 30 minutes has already passed (matching dashboard auto-complete logic)
            $res_today = $conn->query("
                SELECT COUNT(*) AS c 
                FROM registrations 
                WHERE ($where) 
                  AND appointment_date = '$today_val'
                  AND (STR_TO_DATE(CONCAT(appointment_date, ' ', appointment_time), '%Y-%m-%d %H:%i:%s') + INTERVAL 30 MINUTE) > NOW()
            ");
            if ($res_today && ($row_t = $res_today->fetch_assoc())) {
                $specialist_allotted_count = (int)$row_t['c'];
            }
        }
    }

    // Specialist allocated-to-department count (HOD only)
    if ($is_hod && $hod_department_id > 0) {
        $has_allotted_department_col = false;
        $dept_col2 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
        if ($dept_col2 && $dept_col2->num_rows > 0) {
            $has_allotted_department_col = true;
        }
        if ($has_allotted_department_col) {
            $res_dept = $conn->query("SELECT COUNT(*) AS c FROM registrations WHERE allotted_department_id = " . (int)$hod_department_id . " AND (allotted_staff_id IS NULL OR allotted_staff_id = 0) AND LOWER(TRIM(COALESCE(category,''))) != 'intern'");
            if ($res_dept && ($row_dept = $res_dept->fetch_assoc())) {
                $specialist_department_count = (int)$row_dept['c'];
            }
        }
    }

    // Booked Appointments count
    $ar_department_id = 0;
    if ($is_hod && $hod_department_id > 0) {
        $ar_department_id = (int)$hod_department_id;
    } elseif ($can_appt_requests && $user_id > 0) {
        $st_ud = $conn->prepare("SELECT department_id FROM users WHERE id = ? AND department_id IS NOT NULL AND department_id > 0 LIMIT 1");
        if ($st_ud) {
            $st_ud->bind_param('i', $user_id);
            $st_ud->execute();
            $udr = $st_ud->get_result()->fetch_assoc();
            $st_ud->close();
            if ($udr) {
                $ar_department_id = (int)($udr['department_id'] ?? 0);
            }
        }
    }
    if ($ar_department_id > 0) {
        $ar_table = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
        if ($ar_table && $ar_table->num_rows > 0) {
            // Must match specialist_dashboard.php: only rows with a valid registration (same as INNER JOIN there).
            $res_ar = $conn->query("
                SELECT COUNT(*) AS c
                FROM appointment_requests ar
                INNER JOIN registrations r ON r.id = ar.registration_id
                WHERE ar.department_id = " . (int) $ar_department_id . "
                AND LOWER(TRIM(COALESCE(ar.status,''))) = 'pending'
            ");
            if ($res_ar && ($row_ar = $res_ar->fetch_assoc())) {
                $specialist_requests_count = (int)$row_ar['c'];
            }
        }
    }

    // Counsellor count — only incomplete counselling sessions
    if ($has_counsellor_col) {
        $has_cc_col = false;
        $cc_check = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_completed'");
        if ($cc_check && $cc_check->num_rows > 0) $has_cc_col = true;
        $has_cs_col = false;
        $cs_check = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_status'");
        if ($cs_check && $cs_check->num_rows > 0) $has_cs_col = true;

        $c_where = "counsellor_staff_id = $staff_id";
        if ($has_cc_col) {
            $c_where .= " AND COALESCE(counselling_completed, 0) = 0";
        }
        if ($has_cs_col) {
            $c_where .= " AND LOWER(TRIM(COALESCE(counselling_status,''))) != 'completed'";
        }
        $res2 = $conn->query("SELECT COUNT(*) AS c FROM registrations WHERE $c_where");
        if ($res2 && ($row2 = $res2->fetch_assoc())) {
            $counsellor_count = (int)$row2['c'];
        }
    }
}

$conn->close();

if (!$is_hod) {
    // For non-HOD specialists, the badge should strictly match Today's Queue
    $specialist_total = $specialist_allotted_count;
} else {
    $specialist_total = $specialist_allotted_count + $specialist_department_count + $specialist_requests_count;
}

echo json_encode([
    'specialist_allotted' => $specialist_allotted_count,
    'specialist_department' => $specialist_department_count,
    'specialist_requests' => $specialist_requests_count,
    'specialist_total' => $specialist_total,
    'counsellor' => $counsellor_count,
    'workspace_total' => $specialist_total + $counsellor_count,
]);

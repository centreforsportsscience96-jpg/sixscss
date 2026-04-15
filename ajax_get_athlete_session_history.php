<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json');

// 2. Check Auth
if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

// 3. Inputs
$registration_id = (int) ($_GET['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'No patient ID provided.']);
    exit;
}

// 4. DB Connection
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed.']);
    exit;
}

// 5. Fetch Athlete Details
$q_ath = "SELECT r.full_name, r.email, s.department 
          FROM registrations r 
          LEFT JOIN staff s ON r.allotted_staff_id = s.staff_id 
          WHERE r.id = $registration_id LIMIT 1";
$res_ath = $conn->query($q_ath);
$athlete = ($res_ath) ? $res_ath->fetch_assoc() : null;

if (!$athlete) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Patient record not found.']);
    exit;
}

$name = (string) $athlete['full_name'];
$email = (string) $athlete['email'];
$dept_main = (string) ($athlete['department'] ?? '');
$viewer_dept = '';

$user_id = (int) ($_SESSION['user_id'] ?? 0);
if ($user_id > 0) {
    $st_viewer = $conn->prepare("\n        SELECT COALESCE(d.name, s.department, '') AS dept_name\n        FROM staff s\n        LEFT JOIN users u ON u.id = s.user_id\n        LEFT JOIN departments d ON d.id = u.department_id\n        WHERE s.user_id = ?\n        LIMIT 1\n    ");
    if ($st_viewer) {
        $st_viewer->bind_param('i', $user_id);
        $st_viewer->execute();
        $viewer_row = $st_viewer->get_result()->fetch_assoc();
        $st_viewer->close();
        $viewer_dept = trim((string) ($viewer_row['dept_name'] ?? ''));
    }
}

$history = [];

function session_history_duration_label(string $departmentName, string $purpose = ''): string
{
    $scan = strtolower(trim($departmentName . ' ' . $purpose));
    if (
        (strpos($scan, 'strength') !== false && strpos($scan, 'conditioning') !== false)
        || strpos($scan, 's&c') !== false
        || strpos($scan, 's & c') !== false
        || strpos($scan, 'snc') !== false
        || $scan === 's and c'
    ) {
        return '1 hour';
    }
    if (strpos($scan, 'psych') !== false) {
        return '45 min';
    }
    if (strpos($scan, 'biomech') !== false) {
        return '1 hour';
    }

    return '30 min';
}

// 6. Priority: session_allocations
$tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($tbl_sa && $tbl_sa->num_rows > 0) {
    $q_sa = "SELECT sa.scheduled_date, sa.scheduled_time, sa.status, sa.session_type,
                    COALESCE(st.department, '') AS department_name
             FROM session_allocations sa
             LEFT JOIN staff st ON st.staff_id = sa.staff_id
             WHERE sa.registration_id = $registration_id 
             ORDER BY sa.scheduled_date DESC, sa.scheduled_time DESC";
    $res_sa = $conn->query($q_sa);
    if ($res_sa) {
        while ($r = $res_sa->fetch_assoc()) {
            $row_dept = trim((string) ($r['department_name'] ?? ''));
            if ($row_dept === '') {
                $row_dept = $dept_main;
            }
            if ($row_dept === '') {
                $row_dept = $viewer_dept;
            }
            $purpose = ($r['session_type'] === 'regular') ? $row_dept : (string) $r['session_type'];
            $history[] = [
                'date' => $r['scheduled_date'],
                'time' => $r['scheduled_time'],
                'status' => ucfirst((string) $r['status']),
                'purpose' => $purpose,
                'dept' => $row_dept,
                'duration' => session_history_duration_label($row_dept, $purpose)
            ];
        }
    }
}

// 7. Context: registrations history (exclude self)
if ($email !== '') {
    $esc_email = $conn->real_escape_string($email);
    $q_reg = "SELECT r.appointment_date, r.appointment_time, r.visit_purpose, s.department, r.appointment_status 
              FROM registrations r
              LEFT JOIN staff s ON r.allotted_staff_id = s.staff_id
              WHERE r.email = '$esc_email' AND r.id != $registration_id
              ORDER BY r.appointment_date DESC, r.appointment_time DESC";
    $res_reg = $conn->query($q_reg);
    if ($res_reg) {
        while ($r = $res_reg->fetch_assoc()) {
            $dept = (string) ($r['department'] ?? '');
            if (trim($dept) === '') {
                $dept = $dept_main !== '' ? $dept_main : $viewer_dept;
            }
            $purpose = (string) ($r['visit_purpose'] ?? '');
            $history[] = [
                'date' => $r['appointment_date'],
                'time' => $r['appointment_time'],
                'status' => $r['appointment_status'],
                'purpose' => $purpose,
                'dept' => $dept,
                'duration' => session_history_duration_label($dept, $purpose)
            ];
        }
    }
}

$conn->close();

// 8. Return
echo json_encode([
    'ok' => true,
    'full_name' => $name,
    'history' => $history
]);
exit;

<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json');

// 2. Check Auth
if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

// 3. Inputs
$registration_id = (int)($_GET['registration_id'] ?? 0);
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

$name = (string)$athlete['full_name'];
$email = (string)$athlete['email'];
$dept_main = (string)($athlete['department'] ?? '');

$history = [];

// 6. Priority: session_allocations
$tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($tbl_sa && $tbl_sa->num_rows > 0) {
    $q_sa = "SELECT scheduled_date, scheduled_time, status, session_type 
             FROM session_allocations 
             WHERE registration_id = $registration_id 
             ORDER BY scheduled_date DESC, scheduled_time DESC";
    $res_sa = $conn->query($q_sa);
    if ($res_sa) {
        while ($r = $res_sa->fetch_assoc()) {
            $history[] = [
                'date' => $r['scheduled_date'],
                'time' => $r['scheduled_time'],
                'status' => ucfirst((string)$r['status']),
                'purpose' => ($r['session_type'] === 'regular') ? $dept_main : $r['session_type'],
                'dept' => $dept_main,
                'duration' => '30 min'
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
            $history[] = [
                'date' => $r['appointment_date'],
                'time' => $r['appointment_time'],
                'status' => $r['appointment_status'],
                'purpose' => $r['visit_purpose'],
                'dept' => (string)($r['department'] ?? ''),
                'duration' => '30 min'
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

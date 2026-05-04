<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$registration_id = (int)($_GET['registration_id'] ?? $_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid registration']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$stmt = $conn->prepare("SELECT r.id, r.full_name, r.email, r.phone, r.category, r.visit_purpose, r.sport_type, r.reg_date, r.appointment_date, r.appointment_time, r.appointment_status, r.allotted_staff_id, r.allotted_department_id, r.referred_to_department_id, r.referred_to_department, s.full_name AS specialist_name, COALESCE(d_allotted.name, d_referred.name, '') AS allotted_department_name FROM registrations r LEFT JOIN staff s ON s.staff_id = r.allotted_staff_id LEFT JOIN departments d_allotted ON d_allotted.id = r.allotted_department_id LEFT JOIN departments d_referred ON d_referred.id = r.referred_to_department_id WHERE r.id = ? LIMIT 1");
$stmt->bind_param("i", $registration_id);
$stmt->execute();
$res = $stmt->get_result();
$athlete = $res ? $res->fetch_assoc() : null;
$stmt->close();
if (!$athlete) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Athlete not found']);
    exit;
}
$patient_id = 'REG-' . $athlete['id'];
$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'patient_id'");
if ($cr && $cr->num_rows > 0) {
    $g = $conn->query("SELECT patient_id FROM registrations WHERE id = " . (int)$registration_id . " LIMIT 1");
    if ($g && $g->num_rows > 0 && ($row = $g->fetch_assoc()) && !empty(trim($row['patient_id'] ?? ''))) {
        $patient_id = trim($row['patient_id']);
    }
}
$athlete['patient_id'] = $patient_id;
$athlete['specialist_name'] = isset($athlete['specialist_name']) ? trim($athlete['specialist_name']) : '';
$athlete['appointment_date'] = isset($athlete['appointment_date']) ? $athlete['appointment_date'] : null;
$athlete['appointment_time'] = isset($athlete['appointment_time']) ? $athlete['appointment_time'] : null;
$athlete['appointment_status'] = isset($athlete['appointment_status']) ? $athlete['appointment_status'] : null;
$athlete['allotted_department_id'] = isset($athlete['allotted_department_id']) ? (int)$athlete['allotted_department_id'] : 0;
$athlete['allotted_department_name'] = trim((string)($athlete['allotted_department_name'] ?? ''));
if ($athlete['allotted_department_name'] === '') {
    $athlete['allotted_department_name'] = trim((string)($athlete['referred_to_department'] ?? ''));
}

$package = null;
$tbl = $conn->query("SHOW TABLES LIKE 'patient_packages'");
if ($tbl && $tbl->num_rows > 0) {
    $today = date('Y-m-d');
    $p = $conn->prepare("SELECT id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date, status FROM patient_packages WHERE registration_id = ? AND status = 'Active' AND validity_end_date >= ? ORDER BY id DESC LIMIT 1");
    $p->bind_param("is", $registration_id, $today);
    $p->execute();
    $pr = $p->get_result();
    if ($pr && $row = $pr->fetch_assoc()) {
        $package = [
            'package_name' => $row['package_name'],
            'physio_remaining' => max(0, (int)$row['physio_total'] - (int)$row['physio_used']),
            'physio_total' => (int)$row['physio_total'],
            'snc_remaining' => max(0, (int)$row['snc_total'] - (int)$row['snc_used']),
            'snc_total' => (int)$row['snc_total'],
            'psych_remaining' => max(0, (int)$row['psych_total'] - (int)$row['psych_used']),
            'psych_total' => (int)$row['psych_total'],
            'validity_end_date' => $row['validity_end_date'],
        ];
    }
    $p->close();
}

$conn->close();
echo json_encode(['ok' => true, 'athlete' => $athlete, 'package' => $package]);

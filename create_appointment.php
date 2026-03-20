<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
$staff_id = (int)($_POST['staff_id'] ?? 0);
$department_id = (int)($_POST['department_id'] ?? 0);
$service_type = trim($_POST['service_type'] ?? '');
$resource_id = isset($_POST['resource_id']) ? (int)$_POST['resource_id'] : null;
$start_time = trim($_POST['start_time'] ?? '');
$duration_mins = isset($_POST['duration_mins']) ? (int)$_POST['duration_mins'] : 30;

if ($registration_id <= 0 || $staff_id <= 0 || $department_id <= 0 || $start_time === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing required fields']);
    exit;
}

$start_dt = date('Y-m-d H:i:s', strtotime($start_time));
if (!$start_dt) {
    echo json_encode(['ok' => false, 'message' => 'Invalid start time']);
    exit;
}
if ((strtotime($start_dt) - time()) < (20 * 60)) {
    echo json_encode(['ok' => false, 'message' => 'Booking is closed for this slot. Please book at least 20 minutes before session start.']);
    exit;
}
if ($duration_mins <= 0) $duration_mins = 30;
$end_dt = date('Y-m-d H:i:s', strtotime($start_dt . ' +' . $duration_mins . ' minutes'));

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS appointments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    staff_id INT NOT NULL,
    department_id INT NOT NULL,
    service_type VARCHAR(100) NULL,
    resource_id INT NULL,
    start_time DATETIME NOT NULL,
    end_time DATETIME NOT NULL,
    status ENUM('Scheduled', 'Completed', 'Cancelled', 'No-Show') NOT NULL DEFAULT 'Scheduled',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_staff (staff_id),
    KEY idx_department (department_id),
    KEY idx_resource (resource_id),
    KEY idx_start (start_time)
)");

if ($resource_id > 0) {
    $conflict = $conn->prepare("SELECT id FROM appointments WHERE resource_id = ? AND status = 'Scheduled' AND start_time < ? AND end_time > ?");
    $conflict->bind_param("iss", $resource_id, $end_dt, $start_dt);
    $conflict->execute();
    if ($conflict->get_result()->num_rows > 0) {
        $conflict->close();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'This equipment/room is already booked for the selected time. Choose another slot or resource.']);
        exit;
    }
    $conflict->close();
}

$staff_dept = $conn->prepare("SELECT department FROM staff WHERE staff_id = ? LIMIT 1");
$staff_dept->bind_param("i", $staff_id);
$staff_dept->execute();
$sd = $staff_dept->get_result()->fetch_assoc();
$staff_dept->close();
$dept_lower = $sd ? strtolower(trim($sd['department'] ?? '')) : '';
$credit_type = null;
if (strpos($dept_lower, 'physio') !== false) $credit_type = 'physio';
elseif (strpos($dept_lower, 'strength') !== false || strpos($dept_lower, 'conditioning') !== false || $dept_lower === 's and c') $credit_type = 'snc';
elseif (strpos($dept_lower, 'psych') !== false) $credit_type = 'psych';

$tbl_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
if ($tbl_pp && $tbl_pp->num_rows > 0 && $credit_type) {
    $today = date('Y-m-d');
    $pkg = $conn->prepare("SELECT id, physio_used, physio_total, snc_used, snc_total, psych_used, psych_total FROM patient_packages WHERE registration_id = ? AND status = 'Active' AND validity_end_date >= ? ORDER BY id DESC LIMIT 1");
    $pkg->bind_param("is", $registration_id, $today);
    $pkg->execute();
    $prow = $pkg->get_result()->fetch_assoc();
    $pkg->close();
    if (!$prow) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'No active package with sessions remaining for this department. Please renew or select pay-per-session.']);
        exit;
    }
    $has = false;
    if ($credit_type === 'physio') $has = (int)$prow['physio_used'] < (int)$prow['physio_total'];
    elseif ($credit_type === 'snc') $has = (int)$prow['snc_used'] < (int)$prow['snc_total'];
    elseif ($credit_type === 'psych') $has = (int)$prow['psych_used'] < (int)$prow['psych_total'];
    if (!$has) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'No sessions remaining for this department in the athlete\'s package.']);
        exit;
    }
}

$res_id = $resource_id > 0 ? $resource_id : 0;
$ins = $conn->prepare("INSERT INTO appointments (registration_id, staff_id, department_id, service_type, resource_id, start_time, end_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Scheduled')");
$ins->bind_param("iiisisss", $registration_id, $staff_id, $department_id, $service_type, $res_id, $start_dt, $end_dt);
if (!$ins->execute()) {
    $ins->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to create appointment']);
    exit;
}
$appointment_id = $conn->insert_id;
$ins->close();

if ($tbl_pp && $tbl_pp->num_rows > 0 && $credit_type && $prow) {
    $pkg_id = (int)$prow['id'];
    $physio_used = (int)$prow['physio_used'];
    $snc_used = (int)$prow['snc_used'];
    $psych_used = (int)$prow['psych_used'];
    $physio_total = (int)$prow['physio_total'];
    $snc_total = (int)$prow['snc_total'];
    $psych_total = (int)$prow['psych_total'];
    if ($credit_type === 'physio') $physio_used++;
    elseif ($credit_type === 'snc') $snc_used++;
    elseif ($credit_type === 'psych') $psych_used++;
    $upd = $conn->prepare("UPDATE patient_packages SET physio_used = ?, snc_used = ?, psych_used = ?, status = CASE WHEN ? >= physio_total AND ? >= snc_total AND ? >= psych_total THEN 'Completed' ELSE status END WHERE id = ?");
    $upd->bind_param("iiiiiii", $physio_used, $snc_used, $psych_used, $physio_used, $snc_used, $psych_used, $pkg_id);
    $upd->execute();
    $upd->close();
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Appointment created', 'appointment_id' => $appointment_id]);
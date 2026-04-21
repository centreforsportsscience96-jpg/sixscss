<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Athlete') {
    header('Location: login.html');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: athlete_dashboard.php?page=appointments');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$department_id = (int)($_POST['department_id'] ?? 0);
if ($department_id <= 0) {
    header('Location: athlete_dashboard.php?page=appointments&error=' . urlencode('Please select a department.'));
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Location: athlete_dashboard.php?page=appointments&error=' . urlencode('Database error.'));
    exit;
}

// Get athlete's registration (same as dashboard: by login email)
$registration_id = null;
$stmt_u = $conn->prepare("SELECT username FROM users WHERE id = ? AND role = 'Athlete'");
if ($stmt_u) {
    $stmt_u->bind_param("i", $user_id);
    $stmt_u->execute();
    $res_u = $stmt_u->get_result();
    if ($res_u && $res_u->num_rows > 0) {
        $login_email = strtolower(trim($res_u->fetch_assoc()['username'] ?? ''));
        $stmt_u->close();
        if ($login_email !== '') {
            $stmt_reg = $conn->prepare("SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete') AND (project_id IS NULL OR project_id = 0) ORDER BY reg_date DESC LIMIT 1");
            if ($stmt_reg) {
                $stmt_reg->bind_param("s", $login_email);
                $stmt_reg->execute();
                $reg_res = $stmt_reg->get_result();
                if ($reg_res && $reg_res->num_rows > 0) {
                    $registration_id = (int)$reg_res->fetch_assoc()['id'];
                }
                $stmt_reg->close();
            }
        }
    }
}

if ($registration_id === null) {
    $conn->close();
    header('Location: athlete_dashboard.php?page=appointments&error=' . urlencode('No athlete registration linked to your account.'));
    exit;
}

// Ensure department exists
$chk = $conn->query("SELECT id FROM departments WHERE id = " . $department_id . " LIMIT 1");
if (!$chk || $chk->num_rows === 0) {
    $conn->close();
    header('Location: athlete_dashboard.php?page=appointments&error=' . urlencode('Department not found.'));
    exit;
}

// Ensure registrations has allotted_department_id
$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");
}
$cr2 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_status'");
if (!$cr2 || $cr2->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN appointment_status VARCHAR(50) NULL DEFAULT NULL");
}

// Allocate this registration to the department (same as front-desk "Send to Department")
$stmt = $conn->prepare("UPDATE registrations SET allotted_department_id = ?, allotted_staff_id = NULL, appointment_status = 'Allocated to Dept', appointment_date = NULL, appointment_time = NULL WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete')");
if (!$stmt) {
    $conn->close();
    header('Location: athlete_dashboard.php?page=appointments&error=' . urlencode('Update failed.'));
    exit;
}
$stmt->bind_param("ii", $department_id, $registration_id);
$done = $stmt->execute() && $stmt->affected_rows > 0;
$stmt->close();
if ($done) {
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notify_dept_allocation($conn, $registration_id, $department_id);
}
$conn->close();

if (!$done) {
    header('Location: athlete_dashboard.php?page=appointments&error=' . urlencode('Booking failed.'));
    exit;
}
header('Location: athlete_dashboard.php?page=appointments&success=1');
exit;

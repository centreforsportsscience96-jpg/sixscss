<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html");
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: specialist_dashboard.php");
    exit;
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    header("Location: specialist_dashboard.php");
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}

// Ensure columns exist
$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN referred_to_department VARCHAR(100) NULL DEFAULT NULL");
}
$cr2 = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'");
if (!$cr2 || $cr2->num_rows === 0) {
    $conn->query("ALTER TABLE counselling_notes ADD COLUMN form_data JSON NULL");
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$staff_id = null;
$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if ($col && $col->num_rows > 0) {
    $r2 = $conn->query("SELECT staff_id FROM staff WHERE user_id = " . $user_id . " LIMIT 1");
    if ($r2 && $r2->num_rows > 0) $staff_id = (int)$r2->fetch_row()[0];
}
if ($staff_id === null) {
    $cr3 = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
    if ($cr3 && $cr3->num_rows > 0) {
        $stmt = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role = 'Specialist'");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        $row = $r ? $r->fetch_assoc() : null;
        if ($row && !empty($row['staff_id'])) $staff_id = (int)$row['staff_id'];
        $stmt->close();
    }
}

$note_date = date('Y-m-d');
$referred_to = trim($_POST['referred_to'] ?? '');
$counsellor_remarks = trim($_POST['counsellor_remarks'] ?? '');
$note_text = $counsellor_remarks;

$form_data = [
    'occupation' => trim($_POST['occupation'] ?? ''),
    'other_occupation' => trim($_POST['other_occupation'] ?? ''),
    'department' => trim($_POST['department'] ?? ''),
    'physio_complaint' => trim($_POST['physio_complaint'] ?? ''),
    'problem_type' => trim($_POST['problem_type'] ?? ''),
    'pain_area' => trim($_POST['pain_area'] ?? ''),
    'medical_history' => trim($_POST['medical_history'] ?? ''),
    'bio_assessment_category' => trim($_POST['bio_assessment_category'] ?? ''),
    'bio_tests' => isset($_POST['bio_tests']) && is_array($_POST['bio_tests']) ? $_POST['bio_tests'] : [],
    'snc_category' => trim($_POST['snc_category'] ?? ''),
    'snc_goals' => trim($_POST['snc_goals'] ?? ''),
    'psych_params' => isset($_POST['psych_params']) && is_array($_POST['psych_params']) ? $_POST['psych_params'] : [],
    'integrated_goals' => trim($_POST['integrated_goals'] ?? ''),
    'selected_package' => trim($_POST['selected_package'] ?? ''),
    'custom_package_name' => trim($_POST['custom_package_name'] ?? ''),
    'custom_physio_total' => (int) ($_POST['custom_physio_total'] ?? 0),
    'custom_snc_total' => (int) ($_POST['custom_snc_total'] ?? 0),
    'custom_psych_total' => (int) ($_POST['custom_psych_total'] ?? 0),
    'custom_package_validity_days' => (int) ($_POST['custom_package_validity_days'] ?? 30),
    'financial_consent' => isset($_POST['financial_consent']) && $_POST['financial_consent'] ? '1' : '0',
    'referred_to' => $referred_to,
    'vip' => isset($_POST['vip']) && $_POST['vip'] ? '1' : '0',
    'vip_referred_by' => trim($_POST['vip_referred_by'] ?? ''),
    'counsellor_remarks' => $counsellor_remarks,
];
$form_data['custom_physio_total'] = max(0, min(500, (int) ($form_data['custom_physio_total'] ?? 0)));
$form_data['custom_snc_total'] = max(0, min(500, (int) ($form_data['custom_snc_total'] ?? 0)));
$form_data['custom_psych_total'] = max(0, min(500, (int) ($form_data['custom_psych_total'] ?? 0)));
$form_data['custom_package_validity_days'] = max(1, min(365, (int) ($form_data['custom_package_validity_days'] ?? 30)));
if (($form_data['selected_package'] ?? '') === 'Custom_Package') {
    if ($form_data['custom_physio_total'] + $form_data['custom_snc_total'] + $form_data['custom_psych_total'] <= 0) {
        $conn->close();
        header('Location: view_profile.php?id=' . $registration_id . '&err=custom_pkg');
        exit;
    }
}
$form_data_json = json_encode($form_data);

$stmt = $conn->prepare("INSERT INTO counselling_notes (registration_id, staff_id, note_date, note_text, refer_to_department, form_data) VALUES (?, ?, ?, ?, ?, ?)");
$stmt->bind_param("iissss", $registration_id, $staff_id, $note_date, $note_text, $referred_to, $form_data_json);
$stmt->execute();
$stmt->close();

$referred_to_department_id = null;
if ($referred_to !== '') {
    $dept_name = $referred_to;
    if (stripos($dept_name, 'Strength') !== false) $dept_name = 'Strength & Conditioning';
    if (stripos($dept_name, 'Biomechanics') !== false) $dept_name = 'Biomechanics';
    if (stripos($dept_name, 'Physiotherapy') !== false) $dept_name = 'Physiotherapy';
    if (stripos($dept_name, 'Psychology') !== false) $dept_name = 'Psychology';
    if (stripos($dept_name, 'Nutrition') !== false) $dept_name = 'Nutrition';
    $d = $conn->prepare("SELECT id FROM departments WHERE name = ? LIMIT 1");
    if ($d) {
        $d->bind_param("s", $dept_name);
        $d->execute();
        $dr = $d->get_result();
        if ($dr && $dr->num_rows > 0) $referred_to_department_id = (int)$dr->fetch_assoc()['id'];
        $d->close();
    }
}

$has_ref_id = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department_id'")->num_rows > 0;
$ref_dept_id = $referred_to_department_id !== null ? $referred_to_department_id : 0;
if ($has_ref_id) {
    $upd = $conn->prepare("UPDATE registrations SET referred_to_department = ?, referred_to_department_id = ? WHERE id = ?");
    $upd->bind_param("sii", $referred_to, $ref_dept_id, $registration_id);
} else {
    $upd = $conn->prepare("UPDATE registrations SET referred_to_department = ? WHERE id = ?");
    $upd->bind_param("si", $referred_to, $registration_id);
}
$upd->execute();
$upd->close();

if (!empty($_POST['mark_counselling_complete'])) {
    $cs = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_status'");
    if (!$cs || $cs->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN counselling_status VARCHAR(32) NULL DEFAULT NULL");
    }
    $cc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_completed'");
    if ($cc && $cc->num_rows > 0) {
        $conn->query("UPDATE registrations SET counselling_completed = 1, counselling_status = 'completed' WHERE id = " . (int)$registration_id);
    }
}

$conn->close();
if (!empty($_POST['mark_counselling_complete'])) {
    header("Location: specialist_dashboard.php#counsellor");
} else {
    header("Location: view_profile.php?id=" . $registration_id . "&saved=1");
}
exit;

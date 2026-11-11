<?php
require_once __DIR__ . '/config/db.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: joining_information_form.php');
    exit;
}

$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Location: joining_information_form.php?error=1');
    exit;
}

// Ensure joining_date column exists (for tables created before this field was added)
$chk = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'joining_date'");
if ($chk && $chk->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN joining_date DATE NULL AFTER id");
}

// IT onboarding timestamp (set when credentials email is sent from info@)
$ob = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'onboarded_at'");
if ($ob && $ob->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN onboarded_at DATETIME NULL DEFAULT NULL");
    $conn->query("UPDATE joining_form_submissions SET onboarded_at = COALESCE(created_at, NOW()) WHERE onboarded_at IS NULL");
}

$bgcol = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'blood_group'");
if ($bgcol && $bgcol->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN blood_group VARCHAR(20) NULL DEFAULT NULL AFTER email");
}

$full_name = trim($_POST['full_name'] ?? '');
if ($full_name === '') {
    header('Location: joining_information_form.php?error=name');
    exit;
}

$allowed_blood = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
$blood_group_raw = isset($_POST['blood_group']) ? trim((string) $_POST['blood_group']) : '';
if ($blood_group_raw === '' || !in_array($blood_group_raw, $allowed_blood, true)) {
    header('Location: joining_information_form.php?error=1');
    exit;
}
$blood_group = $blood_group_raw;

// Duplicate contact number check: prevent same person registering twice
$contact_number = !empty($_POST['contact_number']) ? trim($_POST['contact_number']) : null;
if ($contact_number !== null && $contact_number !== '') {
    $contact_norm = preg_replace('/\D/', '', $contact_number);
    if (strlen($contact_norm) >= 10) {
        $contact_norm = substr($contact_norm, -10);
        $chk = $conn->prepare("SELECT id, contact_number FROM joining_form_submissions WHERE contact_number IS NOT NULL AND TRIM(contact_number) != ''");
        if ($chk) {
            $chk->execute();
            $res_chk = $chk->get_result();
            $chk->close();
            if ($res_chk) {
                while ($row = $res_chk->fetch_assoc()) {
                    $db_contact = preg_replace('/\D/', '', $row['contact_number']);
                    if (strlen($db_contact) >= 10) $db_contact = substr($db_contact, -10);
                    if ($db_contact === $contact_norm) {
                        header('Location: joining_information_form.php?error=duplicate');
                        exit;
                    }
                }
            }
        }
    }
}

$joining_date = !empty($_POST['joining_date']) ? $_POST['joining_date'] : null;
$dob = !empty($_POST['dob']) ? $_POST['dob'] : null;
$gender = !empty($_POST['gender']) ? trim($_POST['gender']) : null;
$email = !empty($_POST['email']) ? trim($_POST['email']) : null;
$permanent_address_line1 = !empty($_POST['permanent_address_line1']) ? trim($_POST['permanent_address_line1']) : null;
$permanent_address_line2 = !empty($_POST['permanent_address_line2']) ? trim($_POST['permanent_address_line2']) : null;
$permanent_postal_code = !empty($_POST['permanent_postal_code']) ? trim($_POST['permanent_postal_code']) : null;
$permanent_city = !empty($_POST['permanent_city']) ? trim($_POST['permanent_city']) : null;
$permanent_state = !empty($_POST['permanent_state']) ? trim($_POST['permanent_state']) : null;
$permanent_country = !empty($_POST['permanent_country']) ? trim($_POST['permanent_country']) : null;
$present_address_line1 = !empty($_POST['present_address_line1']) ? trim($_POST['present_address_line1']) : null;
$present_address_line2 = !empty($_POST['present_address_line2']) ? trim($_POST['present_address_line2']) : null;
$present_postal_code = !empty($_POST['present_postal_code']) ? trim($_POST['present_postal_code']) : null;
$present_city = !empty($_POST['present_city']) ? trim($_POST['present_city']) : null;
$present_state = !empty($_POST['present_state']) ? trim($_POST['present_state']) : null;
$present_country = !empty($_POST['present_country']) ? trim($_POST['present_country']) : null;
$position_job_title = !empty($_POST['position_job_title']) ? trim($_POST['position_job_title']) : null;
$department = !empty($_POST['department']) ? trim($_POST['department']) : null;
$bank_name = !empty($_POST['bank_name']) ? trim($_POST['bank_name']) : null;
$account_holder_name = !empty($_POST['account_holder_name']) ? trim($_POST['account_holder_name']) : null;
$account_number = !empty($_POST['account_number']) ? trim($_POST['account_number']) : null;
$ifsc_code = !empty($_POST['ifsc_code']) ? trim($_POST['ifsc_code']) : null;
$employee_signature_date = !empty($_POST['employee_signature_date']) ? $_POST['employee_signature_date'] : null;
$hr_representative_name = !empty($_POST['hr_representative_name']) ? trim($_POST['hr_representative_name']) : null;
$hr_signature_date = !empty($_POST['hr_signature_date']) ? $_POST['hr_signature_date'] : null;

$employment_type = '';
if (!empty($_POST['employment_type']) && is_array($_POST['employment_type'])) {
    $employment_type = implode(', ', array_map('trim', $_POST['employment_type']));
}
$documents_submitted = '';
if (!empty($_POST['documents']) && is_array($_POST['documents'])) {
    $documents_submitted = implode(', ', array_map('trim', $_POST['documents']));
}

$stmt = $conn->prepare("INSERT INTO joining_form_submissions (
  joining_date, full_name, dob, gender, contact_number, email, blood_group,
  permanent_address_line1, permanent_address_line2, permanent_postal_code, permanent_city, permanent_state, permanent_country,
  present_address_line1, present_address_line2, present_postal_code, present_city, present_state, present_country,
  position_job_title, employment_type, department, documents_submitted,
  bank_name, account_holder_name, account_number, ifsc_code,
  employee_signature_date, hr_representative_name, hr_signature_date
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
if (!$stmt) {
    $conn->close();
    header('Location: joining_information_form.php?error=1');
    exit;
}
$stmt->bind_param("ssssssssssssssssssssssssssssss",
    $joining_date, $full_name, $dob, $gender, $contact_number, $email, $blood_group,
    $permanent_address_line1, $permanent_address_line2, $permanent_postal_code, $permanent_city, $permanent_state, $permanent_country,
    $present_address_line1, $present_address_line2, $present_postal_code, $present_city, $present_state, $present_country,
    $position_job_title, $employment_type, $department, $documents_submitted,
    $bank_name, $account_holder_name, $account_number, $ifsc_code,
    $employee_signature_date, $hr_representative_name, $hr_signature_date
);

if ($stmt->execute()) {
    $stmt->close();
    $row_for_email = [
        'joining_date' => $joining_date,
        'full_name' => $full_name,
        'email' => $email,
        'position_job_title' => $position_job_title,
        'department' => $department,
    ];
    require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
    send_joining_form_submission_confirmation_email($row_for_email);
    $conn->close();
    header('Location: joining_information_form.php?success=1');
    exit;
}

$stmt->close();
$conn->close();
header('Location: joining_information_form.php?error=1');
exit;

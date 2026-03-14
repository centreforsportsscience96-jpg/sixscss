<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in'])) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}
$role = $_SESSION['role'] ?? '';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$reg_id = (int)($_SESSION['registration_id'] ?? 0);

if ($role === 'Coach' || $user_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Profile save not available for this account.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}

$conn->query("CREATE TABLE IF NOT EXISTS user_profiles (
    user_id INT PRIMARY KEY,
    full_name VARCHAR(255) NULL,
    email VARCHAR(255) NULL,
    phone VARCHAR(50) NULL,
    dob DATE NULL,
    date_of_joining DATE NULL,
    gender VARCHAR(20) NULL,
    blood_group VARCHAR(10) NULL,
    address TEXT NULL,
    emergency_contact_name VARCHAR(255) NULL,
    emergency_contact_phone VARCHAR(50) NULL,
    qualifications VARCHAR(255) NULL,
    specialization VARCHAR(255) NULL,
    years_experience VARCHAR(100) NULL,
    professional_aim TEXT NULL,
    photo_path VARCHAR(500) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

$full_name = trim($_POST['full_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$dob = trim($_POST['dob'] ?? '');
$date_of_joining = trim($_POST['date_of_joining'] ?? '');
$gender = trim($_POST['gender'] ?? '');
$blood_group = trim($_POST['blood_group'] ?? '');
$address = trim($_POST['address'] ?? '');
$emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
$emergency_contact_phone = trim($_POST['emergency_contact_phone'] ?? '');
$qualifications = trim($_POST['qualifications'] ?? '');
$specialization = trim($_POST['specialization'] ?? '');
$years_experience = trim($_POST['years_experience'] ?? '');
$professional_aim = trim($_POST['professional_aim'] ?? '');

function parseDate($s) {
    $s = trim($s);
    if ($s === '') return null;
    if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $s, $m))
        return sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
    $t = strtotime($s);
    return ($t && $t > 0) ? date('Y-m-d', $t) : null;
}
$dob = parseDate($dob);
$date_of_joining = parseDate($date_of_joining);

$photo_path = null;
if (!empty($_FILES['profile_photo']['tmp_name']) && is_uploaded_file($_FILES['profile_photo']['tmp_name'])) {
    $allowed = ['image/jpeg', 'image/png', 'image/gif'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($_FILES['profile_photo']['tmp_name']);
    if (!in_array($mime, $allowed, true)) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Invalid image type. Use JPG, PNG or GIF.']);
    }
    if ($_FILES['profile_photo']['size'] > 2 * 1024 * 1024) {
        $conn->close();
        sendJson(['ok' => false, 'message' => 'Image must be under 2MB.']);
    }
    $dir = __DIR__ . '/uploads/profile_photos/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $ext = pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION) ?: 'jpg';
    $filename = 'profile_' . $user_id . '_' . time() . '.' . preg_replace('/[^a-z0-9]/i', '', $ext);
    $path = $dir . $filename;
    if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $path)) {
        $photo_path = 'uploads/profile_photos/' . $filename;
    }
}

$stmt = $conn->prepare("SELECT user_id FROM user_profiles WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$exists = ($stmt->get_result()->num_rows > 0);
$stmt->close();

if ($photo_path) {
    $sql = "INSERT INTO user_profiles (user_id, full_name, email, phone, dob, date_of_joining, gender, blood_group, address, emergency_contact_name, emergency_contact_phone, qualifications, specialization, years_experience, professional_aim, photo_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE full_name=VALUES(full_name), email=VALUES(email), phone=VALUES(phone), dob=VALUES(dob), date_of_joining=VALUES(date_of_joining), gender=VALUES(gender), blood_group=VALUES(blood_group), address=VALUES(address), emergency_contact_name=VALUES(emergency_contact_name), emergency_contact_phone=VALUES(emergency_contact_phone), qualifications=VALUES(qualifications), specialization=VALUES(specialization), years_experience=VALUES(years_experience), professional_aim=VALUES(professional_aim), photo_path=VALUES(photo_path)";
    $st = $conn->prepare($sql);
    $st->bind_param("isssssssssssssss", $user_id, $full_name, $email, $phone, $dob, $date_of_joining, $gender, $blood_group, $address, $emergency_contact_name, $emergency_contact_phone, $qualifications, $specialization, $years_experience, $professional_aim, $photo_path);
} else {
    $sql = "INSERT INTO user_profiles (user_id, full_name, email, phone, dob, date_of_joining, gender, blood_group, address, emergency_contact_name, emergency_contact_phone, qualifications, specialization, years_experience, professional_aim) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE full_name=VALUES(full_name), email=VALUES(email), phone=VALUES(phone), dob=VALUES(dob), date_of_joining=VALUES(date_of_joining), gender=VALUES(gender), blood_group=VALUES(blood_group), address=VALUES(address), emergency_contact_name=VALUES(emergency_contact_name), emergency_contact_phone=VALUES(emergency_contact_phone), qualifications=VALUES(qualifications), specialization=VALUES(specialization), years_experience=VALUES(years_experience), professional_aim=VALUES(professional_aim)";
    $st = $conn->prepare($sql);
    $st->bind_param("issssssssssssss", $user_id, $full_name, $email, $phone, $dob, $date_of_joining, $gender, $blood_group, $address, $emergency_contact_name, $emergency_contact_phone, $qualifications, $specialization, $years_experience, $professional_aim);
}
if (!$st->execute()) {
    $st->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Failed to save profile.']);
}
$st->close();

if ($role === 'Interns' && $reg_id > 0) {
    $college = trim($_POST['college'] ?? '');
    $course_type = trim($_POST['course_type'] ?? '');
    $degree_year = trim($_POST['degree_year'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $postal_code = trim($_POST['postal_code'] ?? '');
    $rdob = $dob !== null ? $dob : '';
    $upd = $conn->prepare("UPDATE registrations SET full_name=?, phone=?, dob=?, gender=?, address=?, college=?, course_type=?, degree_year=?, state=?, postal_code=? WHERE id=? AND LOWER(TRIM(COALESCE(category,'')))='intern'");
    if ($upd) {
        $upd->bind_param("ssssssssssi", $full_name, $phone, $rdob, $gender, $address, $college, $course_type, $degree_year, $state, $postal_code, $reg_id);
        $upd->execute();
        $upd->close();
    }
}

$conn->close();
sendJson(['ok' => true, 'message' => 'Profile saved successfully.']);
?>

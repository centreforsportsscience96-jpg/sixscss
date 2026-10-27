<?php
require_once __DIR__ . '/config/db.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Access denied.");
}

$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');

// Ensure dedicated coach registrations table exists.
$conn->query("CREATE TABLE IF NOT EXISTS coach_registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) NULL,
    last_name VARCHAR(100) NOT NULL,
    date_of_birth DATE NOT NULL,
    age INT NULL,
    gender VARCHAR(50) NOT NULL,
    nationality VARCHAR(100) NOT NULL,
    primary_language VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    phone_number VARCHAR(20) NOT NULL,
    address_line1 VARCHAR(255) NOT NULL,
    address_line2 VARCHAR(255) NULL,
    pin_code VARCHAR(6) NOT NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) NOT NULL,
    primary_sports VARCHAR(255) NOT NULL,
    years_experience INT NOT NULL,
    coaching_role VARCHAR(100) NOT NULL,
    coaching_level VARCHAR(100) NOT NULL,
    certifications TEXT NULL,
    institution_name VARCHAR(255) NOT NULL,
    institution_type VARCHAR(100) NOT NULL,
    dyes_location VARCHAR(100) NULL,
    consent_given TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_coach_email (email),
    INDEX idx_institution (institution_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Ensure registrations table supports coach onboarding payload.
$chk_data = $conn->query("SHOW COLUMNS FROM registrations LIKE 'coach_form_data'");
if ($chk_data && $chk_data->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN coach_form_data LONGTEXT NULL");
}
$chk_name = $conn->query("SHOW COLUMNS FROM registrations LIKE 'coach_name'");
if ($chk_name && $chk_name->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN coach_name VARCHAR(255) NULL");
}
$chk_email = $conn->query("SHOW COLUMNS FROM registrations LIKE 'coach_email'");
if ($chk_email && $chk_email->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN coach_email VARCHAR(255) NULL");
}

$firstName = trim((string)($_POST['firstName'] ?? $_POST['field_firstName'] ?? ''));
$middleName = trim((string)($_POST['middleName'] ?? $_POST['field_middleName'] ?? ''));
$lastName = trim((string)($_POST['lastName'] ?? $_POST['field_lastName'] ?? ''));
$email = strtolower(trim((string)($_POST['email'] ?? $_POST['field_email'] ?? '')));

if ($firstName === '' || $lastName === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $conn->close();
    die("Required fields are missing or invalid.");
}

$fullName = trim($firstName . ' ' . $middleName . ' ' . $lastName);
$regDate = date('Y-m-d');
$category = 'coach';
$dob = trim((string)($_POST['dob'] ?? $_POST['field_dob'] ?? ''));

// Normalize "Other" values for reporting.
$gender = trim((string)($_POST['gender'] ?? $_POST['field_gender'] ?? ''));
$otherGender = trim((string)($_POST['otherGenderText'] ?? $_POST['field_gender_other'] ?? ''));
if (strcasecmp($gender, 'Other') === 0 && $otherGender !== '') {
    $gender = $otherGender;
}
$role = trim((string)($_POST['role'] ?? $_POST['field_role'] ?? ''));
$otherRole = trim((string)($_POST['otherRoleText'] ?? $_POST['field_role_other'] ?? ''));
if (strcasecmp($role, 'Other') === 0 && $otherRole !== '') {
    $role = $otherRole;
}
$club = trim((string)($_POST['club'] ?? $_POST['field_club'] ?? ''));
$otherClub = trim((string)($_POST['otherClubText'] ?? $_POST['field_club_other'] ?? ''));
if (strcasecmp($club, 'Other') === 0 && $otherClub !== '') {
    $club = $otherClub;
}
$dyesLocation = trim((string)($_POST['dyesLocation'] ?? $_POST['field_dyesLocation'] ?? ''));
$otherDyesLocation = trim((string)($_POST['otherDyesLocationText'] ?? $_POST['field_dyesLocation_other'] ?? ''));
if (strcasecmp($dyesLocation, 'Other') === 0 && $otherDyesLocation !== '') {
    $dyesLocation = $otherDyesLocation;
}
$nationality = trim((string)($_POST['nationality'] ?? $_POST['field_nationality'] ?? ''));
$primaryLanguage = trim((string)($_POST['language'] ?? $_POST['field_language'] ?? ''));
$phoneNumber = trim((string)($_POST['phone'] ?? $_POST['field_phone'] ?? ''));
$addressLine1 = trim((string)($_POST['addressLine1'] ?? $_POST['field_address1'] ?? ''));
$addressLine2 = trim((string)($_POST['addressLine2'] ?? $_POST['field_address2'] ?? ''));
$pinCode = trim((string)($_POST['pin'] ?? $_POST['field_pin'] ?? ''));
$city = trim((string)($_POST['city'] ?? $_POST['field_city'] ?? ''));
$state = trim((string)($_POST['state'] ?? $_POST['field_state'] ?? ''));
$primarySports = trim((string)($_POST['sport'] ?? $_POST['field_sport'] ?? ''));
$yearsExperience = (int)trim((string)($_POST['experience'] ?? $_POST['field_experience'] ?? '0'));
$coachingLevel = trim((string)($_POST['level'] ?? $_POST['field_level'] ?? ''));
$certifications = trim((string)($_POST['certifications'] ?? $_POST['field_certifications'] ?? ''));
$institutionType = trim((string)($_POST['instType'] ?? $_POST['field_instType'] ?? ''));
$consentGiven = (!empty($_POST['consent']) || !empty($_POST['field_consent'])) ? 1 : 0;

if (
    $dob === '' || $gender === '' || $nationality === '' || $primaryLanguage === '' ||
    $phoneNumber === '' || $addressLine1 === '' || $pinCode === '' || $city === '' ||
    $state === '' || $primarySports === '' || $yearsExperience < 0 || $role === '' ||
    $coachingLevel === '' || $club === '' || $institutionType === '' || $consentGiven !== 1
) {
    $conn->close();
    die("Required fields are missing or invalid.");
}

$payload = [
    'firstName' => $firstName,
    'middleName' => $middleName,
    'lastName' => $lastName,
    'fullName' => $fullName,
    'dob' => $dob,
    'age' => trim((string)($_POST['age'] ?? $_POST['field_age'] ?? '')),
    'gender' => $gender,
    'nationality' => $nationality,
    'language' => $primaryLanguage,
    'email' => $email,
    'phone' => $phoneNumber,
    'addressLine1' => $addressLine1,
    'addressLine2' => $addressLine2,
    'pin' => $pinCode,
    'city' => $city,
    'state' => $state,
    'sport' => $primarySports,
    'experience' => (string)$yearsExperience,
    'role' => $role,
    'level' => $coachingLevel,
    'certifications' => $certifications,
    'club' => $club,
    'instType' => $institutionType,
    'dyesLocation' => $dyesLocation,
    'consent' => $consentGiven,
];

$jsonData = json_encode($payload, JSON_UNESCAPED_UNICODE);

// Store in dedicated coach table (upsert by unique email).
$ageRaw = trim((string)($_POST['age'] ?? $_POST['field_age'] ?? ''));
$ageValue = ($ageRaw === '' || !is_numeric($ageRaw)) ? null : (int)$ageRaw;
$upsertCoach = $conn->prepare(
    "INSERT INTO coach_registrations (
        first_name, middle_name, last_name, date_of_birth, age, gender, nationality, primary_language,
        email, phone_number, address_line1, address_line2, pin_code, city, state,
        primary_sports, years_experience, coaching_role, coaching_level, certifications,
        institution_name, institution_type, dyes_location, consent_given
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        first_name = VALUES(first_name),
        middle_name = VALUES(middle_name),
        last_name = VALUES(last_name),
        date_of_birth = VALUES(date_of_birth),
        age = VALUES(age),
        gender = VALUES(gender),
        nationality = VALUES(nationality),
        primary_language = VALUES(primary_language),
        phone_number = VALUES(phone_number),
        address_line1 = VALUES(address_line1),
        address_line2 = VALUES(address_line2),
        pin_code = VALUES(pin_code),
        city = VALUES(city),
        state = VALUES(state),
        primary_sports = VALUES(primary_sports),
        years_experience = VALUES(years_experience),
        coaching_role = VALUES(coaching_role),
        coaching_level = VALUES(coaching_level),
        certifications = VALUES(certifications),
        institution_name = VALUES(institution_name),
        institution_type = VALUES(institution_type),
        dyes_location = VALUES(dyes_location),
        consent_given = VALUES(consent_given)"
);
if ($upsertCoach) {
    $coachBindTypes = str_repeat('s', 4) . 'i' . str_repeat('s', 11) . 'i' . str_repeat('s', 6) . 'i';
    $upsertCoach->bind_param(
        $coachBindTypes,
        $firstName,
        $middleName,
        $lastName,
        $dob,
        $ageValue,
        $gender,
        $nationality,
        $primaryLanguage,
        $email,
        $phoneNumber,
        $addressLine1,
        $addressLine2,
        $pinCode,
        $city,
        $state,
        $primarySports,
        $yearsExperience,
        $role,
        $coachingLevel,
        $certifications,
        $club,
        $institutionType,
        $dyesLocation,
        $consentGiven
    );
    if (!$upsertCoach->execute()) {
        error_log("Coach registration upsert failed: " . $upsertCoach->error);
    }
    $upsertCoach->close();
}

// Keep registrations mirror for IT Onboard coach tab + onboarding workflows.
$stmt = $conn->prepare("INSERT INTO registrations (full_name, email, coach_name, coach_email, reg_date, coach_form_data, category) VALUES (?, ?, ?, ?, ?, ?, ?)");
if ($stmt) {
    $stmt->bind_param("sssssss", $fullName, $email, $fullName, $email, $regDate, $jsonData, $category);
    if ($stmt->execute()) {
        require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
        if (function_exists('send_ilitmysport_mail')) {
            $subject = 'Registration Successful - Sports Science Engine';
            $body = "
                <div style='font-family: sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #eee; border-radius: 10px;'>
                    <h2 style='color: #005af5;'>Registration Received!</h2>
                    <p>Hello <strong>" . htmlspecialchars($fullName) . "</strong>,</p>
                    <p>Thank you for registering as a Coach/Professional with Sports Science Engine. Your profile has been successfully submitted for review.</p>
                    <p>Our IT team will provision your system access shortly. You will receive another email with your portal credentials once your onboarding is complete.</p>
                    <hr style='border: 0; border-top: 1px solid #eee; margin: 20px 0;'>
                    <p style='font-size: 12px; color: #999;'>This is an automated message from Sports Science Engine. Please do not reply directly to this email.</p>
                </div>
            ";
            send_ilitmysport_mail($email, $subject, $body, 'registrations');
        }
    } else {
        error_log("Coach registration insert failed: " . $stmt->error);
    }
    $stmt->close();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration Successful</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 min-h-screen flex items-center justify-center p-6">
    <div class="max-w-md w-full bg-white rounded-3xl shadow-xl p-10 text-center border border-slate-100">
        <div class="w-20 h-20 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-6 text-4xl">
            ✓
        </div>
        <h1 class="text-2xl font-black text-slate-800 mb-2">Registration Successful!</h1>
        <p class="text-slate-500 text-sm font-medium mb-8">Thank you, <?php echo htmlspecialchars($fullName); ?>. Your details have been recorded and sent to our team.</p>
        <a href="login.html" class="inline-block w-full py-4 bg-[#0a192f] text-white rounded-2xl font-black uppercase tracking-widest text-xs hover:bg-slate-800 transition-all">Go to Login</a>
    </div>
</body>
</html>

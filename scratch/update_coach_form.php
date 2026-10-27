<?php
require_once dirname(__DIR__) . '/config/db.php';
$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$default_fields = [
    ["id" => "firstName", "type" => "short", "title" => "First Name", "required" => true],
    ["id" => "middleName", "type" => "short", "title" => "Middle Name", "required" => false],
    ["id" => "lastName", "type" => "short", "title" => "Last Name", "required" => true],
    ["id" => "dob", "type" => "date", "title" => "Date of Birth", "required" => true],
    ["id" => "age", "type" => "number", "title" => "Age", "required" => false],
    ["id" => "gender", "type" => "multiple_choice", "title" => "Gender", "required" => true, "options" => ["Male", "Female", "Other", "Prefer not to say"]],
    ["id" => "nationality", "type" => "short", "title" => "Nationality", "required" => true],
    ["id" => "language", "type" => "short", "title" => "Primary Language", "required" => true],
    ["id" => "email", "type" => "email", "title" => "Primary Email Address", "required" => true],
    ["id" => "phone", "type" => "tel", "title" => "Mobile Number", "required" => true],
    ["id" => "address1", "type" => "short", "title" => "Work Address Line 1", "required" => true],
    ["id" => "address2", "type" => "short", "title" => "Address Line 2", "required" => false],
    ["id" => "pin", "type" => "short", "title" => "PIN Code", "required" => true],
    ["id" => "city", "type" => "short", "title" => "City", "required" => true],
    ["id" => "state", "type" => "short", "title" => "State", "required" => true],
    ["id" => "sport", "type" => "short", "title" => "Primary Sport(s)", "required" => true],
    ["id" => "experience", "type" => "number", "title" => "Years of Experience", "required" => true],
    ["id" => "role", "type" => "multiple_choice", "title" => "Coaching Specialization/Role", "required" => true, "options" => ["Head Coach", "Assistant Coach", "Strength & Conditioning Coach", "Technical/Skills Coach", "Rehab Specialist", "Other"]],
    ["id" => "level", "type" => "multiple_choice", "title" => "Coaching Level", "required" => true, "options" => ["Elite/Professional", "National", "State", "Collegiate/University", "Youth/Academy", "Amateur"]],
    ["id" => "certifications", "type" => "paragraph", "title" => "Certifications & Licenses", "required" => false],
    ["id" => "club", "type" => "multiple_choice", "title" => "Current Club / Team / Academy Name", "required" => true, "options" => ["ROOTS Academy", "Other"]],
    ["id" => "instType", "type" => "multiple_choice", "title" => "Institution Type", "required" => true, "options" => ["DYES", "Government", "Private Academy", "School/University", "Independent/Freelance"]],
    ["id" => "dyesLocation", "type" => "multiple_choice", "title" => "DYES Location (If applicable)", "required" => false, "options" => ["Bengaluru", "Mysuru", "Belagavi", "Dharwad", "Kalaburagi", "Mangaluru", "Other"]],
    ["id" => "consent", "type" => "checkbox", "title" => "Consent Declaration: I confirm I have permission from the athlete/parent to receive sensitive medical and performance reports.", "required" => true]
];

$json = json_encode($default_fields);

// Update database so results are immediate
$stmt = $conn->prepare("UPDATE coach_form_settings SET setting_value = ? WHERE setting_key = 'questions_json'");
if ($stmt) {
    $stmt->bind_param("s", $json);
    if ($stmt->execute()) {
        echo "Database updated successfully.\n";
    } else {
        echo "Error updating database: " . $stmt->error . "\n";
    }
    $stmt->close();
} else {
    echo "Error preparing statement: " . $conn->error . "\n";
}

$conn->close();
?>

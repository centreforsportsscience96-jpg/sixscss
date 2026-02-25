<?php
// ============================================
// CREDENTIALS
// ============================================
$servername = "localhost";
$username = "ilitmysport_admin"; // <--- UPDATE THIS
$password = "CSSsixs@123";        // <--- UPDATE THIS
$dbname = "ilitmysport_sportdb";    // <--- UPDATE THIS
// ============================================

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }

// --- 1. CAPTURE BASIC DATA ---
$full_name = $_POST['fullName'] ?? '';
$dob = $_POST['dob'] ?? '';
$gender = $_POST['gender'] ?? '';
$phone = $_POST['phone'] ?? '';
$email = $_POST['email'] ?? '';
$address = $_POST['address'] ?? '';
$state = $_POST['state'] ?? '';
$postal_code = $_POST['postalCode'] ?? '';
$category = $_POST['category'] ?? '';

// --- 2. HANDLE "OTHER" LOGIC ---
$sport_type = $_POST['sportType'] ?? '';
if ($sport_type === 'Other') { $sport_type = $_POST['otherSport'] ?? 'Other'; }

$visit_purpose = $_POST['purpose'] ?? ($_POST['visitorPurpose'] ?? '');
if ($visit_purpose === 'Other') { 
    $visit_purpose = $_POST['otherPurpose'] ?? ($_POST['otherVisitorPurpose'] ?? 'Other'); 
}

$college = $_POST['college'] ?? '';
if ($college === 'Other') { $college = $_POST['otherCollege'] ?? 'Other'; }

$course_type = $_POST['courseType'] ?? '';
$degree_year = $_POST['degreeYear'] ?? '';

$coord_name = $_POST['coordinatorName'] ?? '';
$coord_phone = $_POST['coordinatorPhone'] ?? '';
$coord_email = $_POST['coordinatorEmail'] ?? '';

// --- 3. INSERT INTO DATABASE ---
$stmt = $conn->prepare("INSERT INTO registrations 
(full_name, dob, gender, phone, email, address, state, postal_code, category, sport_type, visit_purpose, college, course_type, degree_year, coord_name, coord_phone, coord_email) 
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

$stmt->bind_param("sssssssssssssssss", 
    $full_name, $dob, $gender, $phone, $email, $address, $state, $postal_code, $category, 
    $sport_type, $visit_purpose, $college, $course_type, $degree_year, 
    $coord_name, $coord_phone, $coord_email
);

if ($stmt->execute()) {
    // --- THIS IS THE NEW REDIRECT LOGIC ---
    // It pops up a small alert confirming success, then instantly routes to the dashboard
    $safe_name = htmlspecialchars($full_name, ENT_QUOTES);
    echo "<script>
            alert('✅ Registration Successful for $safe_name!');
            window.location.href = 'admin_dashboard.php';
          </script>";
} else {
    echo "Error: " . $stmt->error;
}

$stmt->close();
$conn->close();
?>
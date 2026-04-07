<?php
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Access denied.");
}

// Ensure registrations table has metadata storage
$chk = $conn->query("SHOW COLUMNS FROM registrations LIKE 'coach_form_data'");
if ($chk && $chk->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN coach_form_data LONGTEXT NULL");
}

$answers = [];
$firstName = '';
$lastName = '';
$email = '';

foreach ($_POST as $key => $val) {
    if (strpos($key, 'field_') === 0) {
        $fid = substr($key, 6);
        $answers[$fid] = $val;
        
        if ($fid === 'firstName') $firstName = trim((string)$val);
        if ($fid === 'lastName') $lastName = trim((string)$val);
        if ($fid === 'email') $email = strtolower(trim((string)$val));
    }
}

if ($email === '') {
    die("Email is required.");
}

$fullName = trim($firstName . ' ' . $lastName);
if ($fullName === '') $fullName = 'Coach / Professional';

$jsonData = json_encode($answers, JSON_UNESCAPED_UNICODE);
$regDate = date('Y-m-d');
$category = 'coach'; // Internal categorization

// Insert into registrations so it appears in the Onboard Hub Coach tab
// We map these fields specifically because it_athlete_visitors.php pulls them
$stmt = $conn->prepare("INSERT INTO registrations (full_name, email, coach_name, coach_email, reg_date, coach_form_data, category) VALUES (?, ?, ?, ?, ?, ?, ?)");
if ($stmt) {
    $stmt->bind_param("sssssss", $fullName, $email, $fullName, $email, $regDate, $jsonData, $category);
    if ($stmt->execute()) {
        // Send success email via registrations@ilitmysport.com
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
            // Sending from registrations@ilitmysport.com as requested
            send_ilitmysport_mail($email, $subject, $body, 'registrations');
        }
    } else {
        error_log("Coach registration insert failed: " . $stmt->error);
    }
    $stmt->close();
}

$conn->close();

// Success response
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

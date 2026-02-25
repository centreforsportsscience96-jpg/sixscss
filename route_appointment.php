<?php
session_start();

// DATABASE CONNECTION
$servername = "localhost";
$username = "ilitmysport_admin"; // <-- Your DB username
$password = "CSSsixs@123";       // <-- Your DB password
$dbname = "ilitmysport_sportdb"; // <-- Your DB name

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) die("Database Connection Failed.");

// Get the Registration ID from the URL
$reg_id = $_GET['id'] ?? 0;

if ($reg_id > 0) {
    // 1. Check the Need (For testing, we assume Physiotherapy at 10 AM today)
    $req_department = 'Physiotherapy'; 
    $req_date = date('Y-m-d'); 
    $req_hour = '10:00:00';    

    // 2. Availability Check: Find an AVAILABLE SPECIALIST
    $check_specialist = $conn->prepare("
        SELECT sb.block_id, s.staff_id, s.full_name 
        FROM schedule_blocks sb
        JOIN staff s ON sb.staff_id = s.staff_id
        WHERE s.role = 'Specialist' 
        AND s.department = ? 
        AND sb.schedule_date = ? 
        AND sb.schedule_hour = ? 
        AND sb.status = 'Available'
        LIMIT 1
    ");
    $check_specialist->bind_param("sss", $req_department, $req_date, $req_hour);
    $check_specialist->execute();
    $specialist_result = $check_specialist->get_result();

    if ($specialist_result->num_rows > 0) {
        // SPECIALIST IS AVAILABLE
        $row = $specialist_result->fetch_assoc();
        $assigned_staff_id = $row['staff_id'];
        $block_id = $row['block_id'];
        $assigned_name = $row['full_name'];

        // Mark slot as "Blocked"
        $conn->query("UPDATE schedule_blocks SET status = 'Blocked' WHERE block_id = $block_id");
        $alert_msg = "Success! Assigned to Specialist: $assigned_name. Slot is now blocked.";

    } else {
        // SPECIALIST NOT AVAILABLE -> ASSIGN INTERN
        $check_intern = $conn->prepare("SELECT staff_id, full_name FROM staff WHERE role = 'Intern' AND department = ? LIMIT 1");
        $check_intern->bind_param("s", $req_department);
        $check_intern->execute();
        $intern_result = $check_intern->get_result();
        
        if ($intern_result->num_rows > 0) {
            $intern_row = $intern_result->fetch_assoc();
            $assigned_staff_id = $intern_row['staff_id'];
            $assigned_name = $intern_row['full_name'];
            $alert_msg = "Specialists unavailable. Fallback Protocol engaged. Assigned to Intern: $assigned_name.";
        } else {
            $assigned_staff_id = NULL;
            $alert_msg = "CRITICAL: No Specialists AND No Interns available!";
        }
    }

    // 3. Status Update
    if ($assigned_staff_id) {
        $update_reg = $conn->prepare("UPDATE registrations SET appointment_status = 'Allotted', allotted_staff_id = ? WHERE id = ?");
        $update_reg->bind_param("ii", $assigned_staff_id, $reg_id);
        $update_reg->execute();
    }

    // THIS IS THE FIX: It will pop up the result, then take you to the central scheduler!
    echo "<script>alert('$alert_msg'); window.location.href='scheduler.html';</script>";
} else {
    echo "No Registration ID provided.";
}
?>
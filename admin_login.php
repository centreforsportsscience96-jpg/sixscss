<?php
session_start();

// --- CONFIGURATION ---
$admin_password = "CSSsixs@123"; // Your secure password
// ---------------------

// Check if data was sent from the login.html form
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // Capture the role and password sent from the form
    $role = $_POST['role'] ?? 'Unknown';
    $password = $_POST['password'] ?? '';

    // Check if the password matches
    if ($password === $admin_password) {
        
        // Success! Create the secure session
        $_SESSION['is_logged_in'] = true;
        $_SESSION['role'] = $role;
        $_SESSION['is_admin'] = true; // Kept this just in case you still use view_data.php
        
        // --- SMART TRAFFIC COP REDIRECTION ---
        if ($role === 'Specialist') {
            // Send Specialists to their clinical workspace
            header("Location: specialist_dashboard.php");
        } else if ($role === 'Interns') {
            // Send Interns to their specific dashboard (You can create intern_dashboard.php next!)
            header("Location: intern_dashboard.php"); 
        } else {
            // Admins, Super Admins, and Department Heads go to the Front Desk
            header("Location: admin_dashboard.php");
        }
        exit;
        
    } else {
        // Wrong password! Send them back to the login screen with an error pop-up
        echo "<script>alert('Incorrect Password for $role'); window.location.href='login.html';</script>";
        exit;
    }
} else {
    // If someone tries to visit admin_login.php directly in the URL without using the form, send them to the login page
    header("Location: login.html");
    exit;
}
?>
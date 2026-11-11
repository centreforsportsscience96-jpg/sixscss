<?php
require_once __DIR__ . '/config/db.php';
/**
 * Daily Cron Script: Send Attendance reminders at 9:00 AM and 9:15 AM IST.
 * Roles targeted: Specialist, Admin (Frontdesk), IT Support.
 */

date_default_timezone_set('Asia/Kolkata');

$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    exit("DB Connection Failed.\n");
}
$conn->query("SET time_zone = '+05:30'");

// Ensure system_messages table exists
$conn->query("CREATE TABLE IF NOT EXISTS system_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_user_id INT NOT NULL,
    recipient_type ENUM('all', 'role', 'department', 'user') NOT NULL,
    recipient_id VARCHAR(80) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_recipient (recipient_type, recipient_id),
    KEY idx_created (created_at)
)");

$today = date('Y-m-d');
$hour = (int)date('G');
$minute = (int)date('i');

// Allow manual triggers for simulation/testing: ?action=9am or ?action=915am
$action = $_GET['action'] ?? $_POST['action'] ?? $argv[1] ?? '';

$run_900 = false;
$run_915 = false;

if ($action === '9am' || $action === '900') {
    $run_900 = true;
} elseif ($action === '915am' || $action === '915') {
    $run_915 = true;
} else {
    // Standard cron time window checks (runs only once per window by checking if already sent today)
    if ($hour === 9 && $minute >= 0 && $minute < 15) {
        $run_900 = true;
    } elseif ($hour === 9 && $minute >= 15 && $minute < 30) {
        $run_915 = true;
    }
}

if ($run_900) {
    echo "Processing 9:00 AM attendance notifications...\n";
    // Target roles: Specialist, Admin (Frontdesk), IT Support
    $roles = ['Specialist', 'Admin', 'IT Support'];
    
    foreach ($roles as $role) {
        // Prevent duplicate 9:00 AM role notifications for today
        $dup_stmt = $conn->prepare("
            SELECT id FROM system_messages 
            WHERE recipient_type = 'role' 
              AND recipient_id = ? 
              AND subject = 'Mark Attendance' 
              AND DATE(created_at) = ?
            LIMIT 1
        ");
        if ($dup_stmt) {
            $dup_stmt->bind_param("ss", $role, $today);
            $dup_stmt->execute();
            $dup_res = $dup_stmt->get_result();
            $dup_stmt->close();
            if ($dup_res && $dup_res->num_rows > 0) {
                echo "9:00 AM notification already sent for role '$role' today. Skipping.\n";
                continue;
            }
        }

        // Insert notification
        $body = "Daily Reminder: Please mark your attendance for today in the Attendance panel.";
        $ins = $conn->prepare("
            INSERT INTO system_messages (sender_user_id, recipient_type, recipient_id, subject, body, created_at) 
            VALUES (0, 'role', ?, 'Mark Attendance', ?, NOW())
        ");
        if ($ins) {
            $ins->bind_param("ss", $role, $body);
            if ($ins->execute()) {
                echo "Notification sent to role '$role'.\n";
            }
            $ins->close();
        }
    }
}

if ($run_915) {
    echo "Processing 9:15 AM check & reminder for unmarked attendance...\n";
    
    // Fetch active users in roles: Specialist, Admin, IT Support
    $roles_str = "'Specialist', 'Admin', 'IT Support'";
    $users_res = $conn->query("
        SELECT id, username, role 
        FROM users 
        WHERE role IN ($roles_str)
    ");
    
    if ($users_res) {
        while ($user = $users_res->fetch_assoc()) {
            $uid = (int)$user['id'];
            $username = $user['username'];
            $role = $user['role'];

            // Check if user has marked attendance as "In Office" today in staff_attendance
            $att_stmt = $conn->prepare("
                SELECT id 
                FROM staff_attendance 
                WHERE user_id = ? 
                  AND attendance_date = ? 
                  AND start_type = 'in_office'
                LIMIT 1
            ");
            if ($att_stmt) {
                $att_stmt->bind_param("is", $uid, $today);
                $att_stmt->execute();
                $att_res = $att_stmt->get_result();
                $att_stmt->close();
                
                // If they have marked "In Office" attendance, do not send the reminder
                if ($att_res && $att_res->num_rows > 0) {
                    echo "User '$username' ($role) has marked In Office attendance. No reminder needed.\n";
                    continue;
                }
            }

            // Verify they haven't already received a 9:15 AM reminder today
            $rem_stmt = $conn->prepare("
                SELECT id 
                FROM system_messages 
                WHERE recipient_type = 'user' 
                  AND recipient_id = ? 
                  AND subject = 'Mark Attendance (Reminder)' 
                  AND DATE(created_at) = ?
                LIMIT 1
            ");
            if ($rem_stmt) {
                $rem_stmt->bind_param("is", $uid, $today);
                $rem_stmt->execute();
                $rem_res = $rem_stmt->get_result();
                $rem_stmt->close();
                if ($rem_res && $rem_res->num_rows > 0) {
                    echo "Reminder already sent to user '$username' ($role) today. Skipping.\n";
                    continue;
                }
            }

            // Send 9:15 AM personalized reminder message to user
            $body = "Urgent: You did not mark your attendance as In Office yet. Please mark your attendance immediately.";
            $ins = $conn->prepare("
                INSERT INTO system_messages (sender_user_id, recipient_type, recipient_id, subject, body, created_at) 
                VALUES (0, 'user', ?, 'Mark Attendance (Reminder)', ?, NOW())
            ");
            if ($ins) {
                $recipient_id_str = (string)$uid;
                $ins->bind_param("ss", $recipient_id_str, $body);
                if ($ins->execute()) {
                    echo "Reminder sent to user '$username' ($role).\n";
                }
                $ins->close();
            }
        }
    }
}

$conn->close();
echo "Attendance notification script run completed.\n";
?>

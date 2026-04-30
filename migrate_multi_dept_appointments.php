<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: text/plain; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || $_SESSION['role'] !== 'Super Admin') {
    die("Access denied. Super Admin only.");
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

echo "Starting Migration: Aligning Multi-Department Specialist Appointments...\n\n";

// 1. Find all specialists mapped to multiple departments
$multi_dept_users = $conn->query("
    SELECT user_id, COUNT(*) as dept_count 
    FROM user_department_mapping 
    GROUP BY user_id 
    HAVING dept_count > 1
");

$affected_appointments = 0;
$affected_requests = 0;

if ($multi_dept_users && $multi_dept_users->num_rows > 0) {
    while ($u = $multi_dept_users->fetch_assoc()) {
        $user_id = (int)$u['user_id'];
        
        // Get staff_id
        $st_res = $conn->query("SELECT staff_id FROM staff WHERE user_id = $user_id LIMIT 1");
        if (!$st_res || $st_res->num_rows === 0) continue;
        $staff_id = (int)$st_res->fetch_assoc()['staff_id'];
        
        // Get all departments for this user
        $depts = [];
        $dq = $conn->query("SELECT department_id, is_primary FROM user_department_mapping WHERE user_id = $user_id");
        $primary_id = 0;
        while($dr = $dq->fetch_assoc()) {
            $depts[] = (int)$dr['department_id'];
            if ($dr['is_primary']) $primary_id = (int)$dr['department_id'];
        }
        
        echo "Processing Specialist ID $staff_id (User ID $user_id). Departments: " . implode(',', $depts) . " (Primary: $primary_id)\n";
        
        // We look for appointments where department_id = primary_id 
        // but perhaps the service_type or package context suggests another department.
        // Or, more reliably, if we find an appointment_request for a secondary department 
        // that resulted in an appointment for the primary department.
        
        $req_sync = $conn->query("
            SELECT ar.id as request_id, ar.department_id as intended_dept_id, a.id as appointment_id, a.department_id as actual_dept_id
            FROM appointment_requests ar
            INNER JOIN appointments a ON a.registration_id = ar.registration_id 
                AND DATE(a.start_time) = ar.requested_date 
                AND TIME(a.start_time) = ar.slot_start_time
            WHERE ar.assigned_staff_id = $staff_id
              AND ar.department_id != a.department_id
              AND ar.department_id IN (" . implode(',', $depts) . ")
        ");
        
        if ($req_sync) {
            while ($row = $req_sync->fetch_assoc()) {
                $app_id = (int)$row['appointment_id'];
                $intended = (int)$row['intended_dept_id'];
                $actual = (int)$row['actual_dept_id'];
                
                echo "  - Found mismatch: Appointment $app_id (Dept: $actual) should be Dept: $intended based on request.\n";
                $conn->query("UPDATE appointments SET department_id = $intended WHERE id = $app_id");
                $affected_appointments++;
            }
        }
        
        // Also check if registrations have the wrong allotted_department_id for this staff
        $reg_sync = $conn->query("
            UPDATE registrations r
            INNER JOIN appointment_requests ar ON ar.registration_id = r.id AND ar.assigned_staff_id = r.allotted_staff_id
            SET r.allotted_department_id = ar.department_id
            WHERE r.allotted_staff_id = $staff_id
              AND r.allotted_department_id != ar.department_id
              AND ar.status = 'approved'
              AND ar.department_id IN (" . implode(',', $depts) . ")
        ");
        if ($conn->affected_rows > 0) {
            echo "  - Updated " . $conn->affected_rows . " registrations allotted departments.\n";
            $affected_requests += $conn->affected_rows;
        }
    }
} else {
    echo "No multi-department specialists found with mapping.\n";
}

echo "\nMigration Complete.\n";
echo "Appointments updated: $affected_appointments\n";
echo "Registrations updated: $affected_requests\n";

$conn->close();
?>

<?php
header('Content-Type: application/json');

// DATABASE CONNECTION
$servername = "localhost";
$username = "ilitmysport_admin"; // <-- Update this
$password = "CSSsixs@123";       // <-- Update this
$dbname = "ilitmysport_sportdb"; // <-- Update this

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { 
    die(json_encode([])); // Return empty array on failure
}

$events = [];

// Query the live schedule blocks and the staff details
$sql = "SELECT sb.schedule_date, sb.schedule_hour, sb.status, s.full_name, s.role 
        FROM schedule_blocks sb 
        JOIN staff s ON sb.staff_id = s.staff_id";
        
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        // Combine Date and Time for FullCalendar format (YYYY-MM-DDTHH:MM:SS)
        $start_datetime = $row['schedule_date'] . 'T' . $row['schedule_hour'];
        
        // Add 1 hour to get the end time
        $end_datetime = date('Y-m-d\TH:i:s', strtotime($start_datetime . ' +1 hour'));
        
        // Color Coding Logic
        $color = '#16a34a'; // Default Green for 'Available'
        
        if ($row['status'] == 'Blocked') {
            if ($row['role'] == 'Intern') {
                $color = '#ca8a04'; // Yellow for Interns
            } else {
                $color = '#2563eb'; // Blue for Specialists
            }
        }

        // Add this specific block to our events array
        $events[] = [
            'title' => $row['full_name'] . ' (' . $row['status'] . ')',
            'start' => $start_datetime,
            'end' => $end_datetime,
            'backgroundColor' => $color,
            'borderColor' => $color
        ];
    }
}

// Send the data back to the calendar
echo json_encode($events);

$conn->close();
?>
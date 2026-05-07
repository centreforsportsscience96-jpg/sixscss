<?php
$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) die("Connection failed");

// Index for leave balance sync: (user_id, role, attendance_date, status)
$conn->query("ALTER TABLE staff_attendance ADD INDEX IF NOT EXISTS idx_leave_sync (user_id, role, attendance_date, status)");

// Index for consultant_leave_applications: (user_id, role, leave_type, status, start_date)
$conn->query("ALTER TABLE consultant_leave_applications ADD INDEX IF NOT EXISTS idx_leave_sync_apps (user_id, role, leave_type, status, start_date)");

echo "Indexes added successfully.";
?>

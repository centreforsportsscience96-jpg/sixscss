-- Specialist Attendance Module
-- One row per specialist per day: one start (In Office / Out of Office) and one optional end (End of Day).
-- Server-side timestamps only. Link users (Specialist) to staff for scheduler availability.
--
-- For a specialist to appear as "available for booking" in the scheduler:
-- 1. They must mark "In Office" for today in My Attendance (and not yet mark "End of Day").
-- 2. Their portal user must be linked to a staff record: UPDATE users SET staff_id = <staff_id> WHERE id = <user_id> AND role = 'Specialist';
--    (staff_id comes from the staff table; link the Specialist login to the corresponding staff row.)

-- Link Specialist portal users to staff (for "available for booking" in scheduler).
-- Run once. If the column already exists, MySQL will error; ignore or run: SHOW COLUMNS FROM users LIKE 'staff_id';
ALTER TABLE users ADD COLUMN staff_id INT NULL;

CREATE TABLE IF NOT EXISTS specialist_attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL COMMENT 'users.id (Specialist)',
    attendance_date DATE NOT NULL,
    start_type ENUM('in_office', 'out_of_office') NOT NULL,
    start_ts DATETIME NOT NULL COMMENT 'Server timestamp when start was marked',
    location VARCHAR(255) NULL COMMENT 'Required when start_type = out_of_office',
    reason TEXT NULL COMMENT 'Optional when out_of_office',
    end_ts DATETIME NULL COMMENT 'Server timestamp when End of Day was marked',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_specialist_date (user_id, attendance_date),
    KEY idx_date (attendance_date),
    KEY idx_user_date (user_id, attendance_date),
    KEY idx_in_office (attendance_date, start_type, end_ts)
);

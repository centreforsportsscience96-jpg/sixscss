-- Run once: creates table for Specialist-marked intern attendance (daily).
-- One row per intern per date. Default is present; Specialist can mark absent.

CREATE TABLE IF NOT EXISTS intern_attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    attendance_date DATE NOT NULL,
    registration_id INT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'present',
    marked_by INT NULL,
    marked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_date_intern (attendance_date, registration_id),
    KEY idx_date (attendance_date),
    KEY idx_reg (registration_id)
);

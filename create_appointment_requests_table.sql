-- Appointment requests from athletes (book to their referred department).
-- HOD sees these in "Appointment Requests" and assigns a specialist.
CREATE TABLE IF NOT EXISTS appointment_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    department_id INT NOT NULL,
    requested_date DATE NOT NULL,
    slot_start_time TIME NOT NULL,
    slot_end_time TIME NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    assigned_staff_id INT NULL DEFAULT NULL,
    assigned_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dept_status (department_id, status),
    INDEX idx_reg (registration_id),
    INDEX idx_requested (requested_date)
);

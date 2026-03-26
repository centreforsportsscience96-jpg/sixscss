-- Clinical Physiotherapy Reporting Module
-- Step 1: Database Architecture

CREATE TABLE IF NOT EXISTS physio_cases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    primary_complaint VARCHAR(255) NOT NULL,
    current_phase ENUM('Initial', 'Progress', 'Reassessment', 'Discharged') NOT NULL DEFAULT 'Initial',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    closed_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_physio_case_athlete (athlete_id),
    INDEX idx_physio_case_specialist (specialist_id),
    INDEX idx_physio_case_phase (current_phase)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS physio_session_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    appointment_id INT NULL,
    subjective_notes TEXT NULL,
    objective_notes TEXT NULL,
    assessment TEXT NULL,
    plan_treatment_done TEXT NULL,
    report_status ENUM('Draft', 'Finalized') NOT NULL DEFAULT 'Draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_physio_report_case (case_id),
    INDEX idx_physio_report_appointment (appointment_id),
    CONSTRAINT fk_physio_reports_case
        FOREIGN KEY (case_id) REFERENCES physio_cases(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

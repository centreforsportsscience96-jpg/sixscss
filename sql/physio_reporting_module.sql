-- Step 1: Drop the old tables if they exist (WARNING: This deletes existing test reports)
DROP TABLE IF EXISTS physio_session_reports;
DROP TABLE IF EXISTS physio_cases;

-- Step 2: Create the Master Case Table
CREATE TABLE physio_cases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    assessment_name VARCHAR(255) NULL COMMENT 'Brief assessment title from UI',
    primary_complaint VARCHAR(255) NULL,
    current_phase ENUM('Initial', 'Progress', 'Reassessment', 'Discharged') NOT NULL DEFAULT 'Initial',
    physio_phase_step INT NOT NULL DEFAULT 1 COMMENT '1:Initial, 2:Progress, 3:Reassessment, 4:Full, 5:Closed',
    snc_referral_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    closed_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_physio_case_athlete (athlete_id),
    INDEX idx_physio_case_specialist (specialist_id),
    INDEX idx_physio_case_phase (current_phase)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Step 3: Create the Detailed Session Reports Table
CREATE TABLE physio_session_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    appointment_id INT NULL,
    report_date DATE NOT NULL,
    
    -- 1. Subjective Assessment
    chief_complaints JSON NULL COMMENT 'Stores the dynamic list of complaints',
    hopi TEXT NULL COMMENT 'History of Present Illness',
    
    -- 2. Pain Assessment
    pain_location VARCHAR(255) NULL,
    vas_score INT NULL COMMENT 'VAS Scale 0-10',
    pain_type VARCHAR(100) NULL COMMENT 'Sharp, Dull, Aching, Burning',
    aggravating_factors TEXT NULL,
    relieving_factors TEXT NULL,
    
    -- 3. Medical History
    past_medical_history TEXT NULL,
    past_surgical_history TEXT NULL,
    relevant_history TEXT NULL,
    
    -- 4. Objective Assessment - Observation
    local_observation JSON NULL COMMENT 'Stores the dynamic list of local observations',
    posture VARCHAR(255) NULL,
    gait VARCHAR(255) NULL,
    
    -- 5. Objective Assessment - Palpation
    tenderness JSON NULL COMMENT 'Stores dynamic list of tenderness grades',
    temperature VARCHAR(100) NULL,
    edema VARCHAR(255) NULL,
    
    -- 6. On Examination (Using JSON to store the complex dynamic tables)
    rom_data JSON NULL COMMENT 'Stores Range of Motion joint tables',
    mmt_data JSON NULL COMMENT 'Stores Manual Muscle Testing tables',
    joint_play VARCHAR(255) NULL,
    accessory_joint_movement VARCHAR(255) NULL,
    additional_exam_notes TEXT NULL,
    
    -- 7. Diagnosis & Investigation
    special_tests TEXT NULL,
    final_diagnosis VARCHAR(255) NULL,
    
    -- 8. Physiotherapy Management
    patient_education JSON NULL COMMENT 'Stores selected checkboxes & others',
    treatment_notes TEXT NULL COMMENT 'Exercises & Treatment Notes',
    home_advice TEXT NULL,
    
    -- System Metadata
    report_status ENUM('Draft', 'Finalized') NOT NULL DEFAULT 'Draft',
    report_phase_step INT NULL COMMENT 'Snapshotted phase step at time of report',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_physio_report_case (case_id),
    INDEX idx_physio_report_appointment (appointment_id),
    CONSTRAINT fk_physio_reports_case
        FOREIGN KEY (case_id) REFERENCES physio_cases(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Step 2: Create the Comprehensive S&C Reports Table
CREATE TABLE snc_session_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NULL,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    report_date DATE NOT NULL,

    -- Session Summary Fields
    training_type VARCHAR(50) NULL COMMENT 'Strength, Power, Agility, Speed, Endurance, Recovery',
    duration_mins INT NULL COMMENT 'Duration in minutes',
    session_rpe INT NULL COMMENT 'Session RPE (1-10)',
    intensity VARCHAR(80) NULL COMMENT 'Low / Moderate / High',
    session_load DECIMAL(8,2) NULL COMMENT 'Duration × RPE',

    -- 1. Season Periodization Module
    season_phase VARCHAR(50) NULL COMMENT 'off_season, on_season, competition',
    match_dates JSON NULL COMMENT 'Stores dynamic array of match dates',

    -- 2. Training Details Module
    skill_training_data JSON NULL COMMENT 'Stores {type, duration, rpe_planned, rpe_perceived}',
    sc_training_data JSON NULL COMMENT 'Stores {type, duration, rpe_planned, rpe_perceived}',
    total_duration_hours DECIMAL(5,2) NULL,

    -- 3. Exercise Log Module
    exercise_log JSON NULL COMMENT 'Stores array of objects: {exercise, sets, reps, load, rest}',

    -- 4. Wellness Score Module
    sleep_duration DECIMAL(4,2) NULL,
    sleep_quality INT NULL,
    stress_level INT NULL,
    fatigue_level INT NULL COMMENT 'Alias for stress_level',
    muscle_soreness INT NULL,

    -- 5. ACWR Monitoring Module
    acute_workload DECIMAL(8,2) NULL,
    chronic_workload DECIMAL(8,2) NULL,
    acwr_ratio DECIMAL(5,2) NULL,

    -- 6. Injury Risk Screening Module
    scapular_dyskinesia VARCHAR(100) NULL,
    upper_body_screening JSON NULL COMMENT 'Stores Left/Right values for upper body tests',
    thoracic_rotation VARCHAR(100) NULL,
    sit_and_reach VARCHAR(100) NULL,
    lower_body_screening JSON NULL COMMENT 'Stores Left/Right values for lower body tests',
    prone_plank VARCHAR(100) NULL,
    stability_screening JSON NULL COMMENT 'Stores Left/Right values for stability tests',
    deep_squat VARCHAR(50) NULL,
    pushup VARCHAR(50) NULL,
    fms_score VARCHAR(50) NULL,
    screening_summary TEXT NULL,

    -- 7. Coach Notes & Performance Metrics
    coach_notes TEXT NULL COMMENT 'Coach notes and observations',
    performance_metrics JSON NULL COMMENT 'Stores performance data and metrics',

    -- 8. Document & System Metadata
    pdf_file_path VARCHAR(255) NULL COMMENT 'Path to uploaded PDF if provided',
    report_payload LONGTEXT NULL COMMENT 'Full report snapshot as JSON',
    report_status ENUM('Draft', 'Finalized') NOT NULL DEFAULT 'Draft',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Indexes for fast querying
    INDEX idx_snc_appointment (appointment_id),
    INDEX idx_snc_athlete (athlete_id),
    INDEX idx_snc_specialist (specialist_id),
    INDEX idx_snc_date (report_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
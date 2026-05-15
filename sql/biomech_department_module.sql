-- Biomechanics Department Workflow & Reporting Module

CREATE TABLE IF NOT EXISTS biomech_cases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    tracking_interval_months INT NOT NULL DEFAULT 3,
    status ENUM('Testing', 'Analysis', 'Interpretation', 'Reporting', 'Completed') NOT NULL DEFAULT 'Testing',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_biomech_case_athlete (athlete_id),
    INDEX idx_biomech_case_specialist (specialist_id),
    INDEX idx_biomech_case_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_test_catalog (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(100) NOT NULL,
    test_name VARCHAR(180) NOT NULL,
    data_type ENUM('Single', 'Multiple Trials', 'File Upload') NOT NULL DEFAULT 'Single',
    parameter_group VARCHAR(100) NULL,
    unit VARCHAR(40) NULL,
    aggregation ENUM('NONE','AVG','MAX','MIN') NOT NULL DEFAULT 'NONE',
    aggregation_method ENUM('mean','median','max','min','sum') NULL,
    trial_count TINYINT UNSIGNED NOT NULL DEFAULT 3,
    min_value DECIMAL(12,3) NULL,
    max_value DECIMAL(12,3) NULL,
    required TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_biomech_test_name (category, test_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_session_data (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    test_catalog_id INT NOT NULL,
    trial_1_value VARCHAR(100) NULL,
    trial_2_value VARCHAR(100) NULL,
    trial_3_value VARCHAR(100) NULL,
    trial_4_value VARCHAR(100) NULL,
    trial_5_value VARCHAR(100) NULL,
    trial_6_value VARCHAR(100) NULL,
    file_path VARCHAR(500) NULL,
    notes TEXT NULL,
    unit VARCHAR(40) NULL,
    aggregation ENUM('NONE','AVG','MAX','MIN') NOT NULL DEFAULT 'NONE',
    aggregation_method ENUM('mean','median','max','min','sum') NULL,
    trial_count TINYINT UNSIGNED NOT NULL DEFAULT 3,
    final_value VARCHAR(100) NULL,
    source_type ENUM('manual','external') NOT NULL DEFAULT 'manual',
    source_file_reference VARCHAR(500) NULL,
    structured_payload LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_biomech_session_case (case_id),
    INDEX idx_biomech_session_test (test_catalog_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_assessment_values (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assessment_id INT NOT NULL,
    category VARCHAR(100) NOT NULL,
    test_name VARCHAR(180) NOT NULL,
    parameter VARCHAR(180) NOT NULL,
    trial_number INT NULL,
    value VARCHAR(100) NULL,
    unit VARCHAR(40) NULL,
    final_value VARCHAR(100) NULL,
    aggregation_method ENUM('mean','median','max','min','sum') NULL,
    source_type ENUM('manual','external') NOT NULL DEFAULT 'manual',
    file_reference VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_biomech_assessment_case (assessment_id),
    INDEX idx_biomech_assessment_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_external_uploads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assessment_id INT NOT NULL,
    test_name VARCHAR(180) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_reference VARCHAR(500) NOT NULL,
    original_file_name VARCHAR(255) NULL,
    source_type VARCHAR(40) NOT NULL DEFAULT 'external_upload',
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_biomech_external_assessment (assessment_id),
    INDEX idx_biomech_external_test (test_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_demographic_data (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    subcategory VARCHAR(100) NOT NULL,
    parameter_key VARCHAR(120) NOT NULL,
    parameter_name VARCHAR(180) NOT NULL,
    input_type ENUM('text','number','select','date','textarea') NOT NULL DEFAULT 'text',
    value TEXT NULL,
    structured_payload LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_biomech_demographic_case (case_id),
    INDEX idx_biomech_demographic_athlete (athlete_id),
    INDEX idx_biomech_demographic_specialist (specialist_id),
    INDEX idx_biomech_demographic_subcategory (subcategory)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_case_analysis (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    analysis_json JSON NULL,
    interpretation_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_biomech_analysis_case (case_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    athlete_report_json JSON NULL,
    coach_report_json JSON NULL,
    tech_staff_report_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_biomech_report_case (case_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_report_values (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    report_id INT NULL,
    test_catalog_id INT NOT NULL,
    entry_batch_id VARCHAR(40) NULL,
    category VARCHAR(100) NOT NULL,
    parameter_group VARCHAR(100) NULL,
    parameter_name VARCHAR(180) NOT NULL,
    trial_number INT NULL,
    value VARCHAR(100) NULL,
    value_numeric DECIMAL(14,4) NULL,
    trial_1_value VARCHAR(100) NULL,
    trial_2_value VARCHAR(100) NULL,
    trial_3_value VARCHAR(100) NULL,
    trial_4_value VARCHAR(100) NULL,
    trial_5_value VARCHAR(100) NULL,
    trial_6_value VARCHAR(100) NULL,
    final_value VARCHAR(100) NULL,
    unit VARCHAR(40) NULL,
    aggregation_method ENUM('mean','median','max','min','sum') NULL,
    source_type ENUM('manual','external') NOT NULL DEFAULT 'manual',
    file_reference VARCHAR(500) NULL,
    notes TEXT NULL,
    structured_payload LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_biomech_report_value_case (case_id),
    INDEX idx_biomech_report_value_report (report_id),
    INDEX idx_biomech_report_value_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO biomech_report_values (
    case_id,
    test_catalog_id,
    entry_batch_id,
    category,
    parameter_group,
    parameter_name,
    trial_1_value,
    trial_2_value,
    trial_3_value,
    trial_4_value,
    trial_5_value,
    trial_6_value,
    final_value,
    unit,
    aggregation_method,
    source_type,
    file_reference,
    notes,
    structured_payload
)
SELECT
    sd.case_id,
    sd.test_catalog_id,
    CONCAT('legacy-session-', sd.id),
    tc.category,
    tc.parameter_group,
    tc.test_name,
    sd.trial_1_value,
    sd.trial_2_value,
    sd.trial_3_value,
    sd.trial_4_value,
    sd.trial_5_value,
    sd.trial_6_value,
    sd.final_value,
    sd.unit,
    sd.aggregation_method,
    sd.source_type,
    COALESCE(NULLIF(sd.source_file_reference, ''), sd.file_path),
    sd.notes,
    sd.structured_payload
FROM biomech_session_data sd
INNER JOIN biomech_test_catalog tc ON tc.id = sd.test_catalog_id
WHERE NOT EXISTS (
    SELECT 1
    FROM biomech_report_values rv
    WHERE rv.entry_batch_id = CONCAT('legacy-session-', sd.id)
);

CREATE TABLE IF NOT EXISTS biomech_runner_assessments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    registration_id INT NOT NULL,
    specialist_id INT NOT NULL,
    form_type ENUM('running','demographic') NOT NULL DEFAULT 'running',
    recipient_email VARCHAR(255) NOT NULL,
    token VARCHAR(80) NOT NULL,
    status ENUM('Sent', 'Submitted', 'Expired') NOT NULL DEFAULT 'Sent',
    form_payload LONGTEXT NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submitted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_biomech_running_assessment_token (token),
    INDEX idx_biomech_running_assessment_case (case_id),
    INDEX idx_biomech_running_assessment_registration (registration_id),
    INDEX idx_biomech_running_assessment_specialist (specialist_id),
    INDEX idx_biomech_running_assessment_form_type (form_type),
    INDEX idx_biomech_running_assessment_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO biomech_test_catalog
    (category, test_name, data_type, parameter_group, unit, aggregation, aggregation_method, trial_count, min_value, max_value, required)
VALUES
    ('Posture', 'Foot Posture Index (FPI-6)', 'Multiple Trials', 'Foot Mechanics', 'score', 'NONE', 'sum', 6, -2.000, 2.000, 0)
ON DUPLICATE KEY UPDATE
    data_type = VALUES(data_type),
    parameter_group = VALUES(parameter_group),
    unit = VALUES(unit),
    aggregation = VALUES(aggregation),
    aggregation_method = VALUES(aggregation_method),
    trial_count = VALUES(trial_count),
    min_value = VALUES(min_value),
    max_value = VALUES(max_value),
    required = VALUES(required);

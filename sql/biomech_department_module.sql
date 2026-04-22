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
    aggregation_method ENUM('mean','median','max','min') NULL,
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
    file_path VARCHAR(500) NULL,
    notes TEXT NULL,
    unit VARCHAR(40) NULL,
    aggregation ENUM('NONE','AVG','MAX','MIN') NOT NULL DEFAULT 'NONE',
    aggregation_method ENUM('mean','median','max','min') NULL,
    trial_count TINYINT UNSIGNED NOT NULL DEFAULT 3,
    final_value VARCHAR(100) NULL,
    source_type ENUM('manual','external') NOT NULL DEFAULT 'manual',
    source_file_reference VARCHAR(500) NULL,
    structured_payload LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_case_test (case_id, test_catalog_id),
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
    aggregation_method ENUM('mean','median','max','min') NULL,
    source_type ENUM('manual','external') NOT NULL DEFAULT 'manual',
    file_reference VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_biomech_assessment_value (assessment_id, test_name, parameter, trial_number),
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
    UNIQUE KEY uq_biomech_external_assessment_test (assessment_id, test_name),
    INDEX idx_biomech_external_assessment (assessment_id),
    INDEX idx_biomech_external_test (test_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_case_analysis (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    analysis_json JSON NULL,
    interpretation_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_biomech_analysis_case (case_id)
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

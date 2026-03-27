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
    UNIQUE KEY uq_biomech_test_name (category, test_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS biomech_session_data (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_id INT NOT NULL,
    test_catalog_id INT NOT NULL,
    trial_1_value VARCHAR(100) NULL,
    trial_2_value VARCHAR(100) NULL,
    trial_3_value VARCHAR(100) NULL,
    file_path VARCHAR(500) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_case_test (case_id, test_catalog_id),
    INDEX idx_biomech_session_case (case_id),
    INDEX idx_biomech_session_test (test_catalog_id)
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

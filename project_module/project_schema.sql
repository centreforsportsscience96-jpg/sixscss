CREATE TABLE IF NOT EXISTS projects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_name VARCHAR(255) NOT NULL,
    project_code VARCHAR(80) NOT NULL,
    structure_type ENUM('school', 'organization') NOT NULL DEFAULT 'school',
    project_lead_user_id INT NULL,
    specialist_budget INT NOT NULL DEFAULT 0,
    intern_budget INT NOT NULL DEFAULT 0,
    signoff_status ENUM('Pending', 'Completed') NOT NULL DEFAULT 'Pending',
    signed_off_by_user_id INT NULL,
    signed_off_at DATETIME NULL,
    created_by_user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_projects_code (project_code),
    KEY idx_projects_lead (project_lead_user_id),
    CONSTRAINT fk_projects_lead_user FOREIGN KEY (project_lead_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_projects_created_by FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_projects_signed_by FOREIGN KEY (signed_off_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS project_subgroups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    parent_id INT NULL,
    subgroup_level TINYINT NOT NULL,
    subgroup_name VARCHAR(255) NOT NULL,
    is_feeder_level TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_subgroups_project (project_id),
    KEY idx_subgroups_parent (parent_id),
    CONSTRAINT fk_project_subgroups_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_subgroups_parent FOREIGN KEY (parent_id) REFERENCES project_subgroups(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS project_roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    role_code ENUM('PM', 'PL') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    assigned_by_user_id INT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_project_roles_user_role (user_id, role_code),
    KEY idx_project_roles_user (user_id),
    CONSTRAINT fk_project_roles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_roles_assigned_by FOREIGN KEY (assigned_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS project_staffing (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subgroup_id INT NOT NULL,
    user_id INT NOT NULL,
    staffing_role ENUM('Specialist', 'Intern') NOT NULL,
    assigned_by_user_id INT NOT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_project_staffing_subgroup_user (subgroup_id, user_id),
    KEY idx_project_staffing_user (user_id),
    CONSTRAINT fk_project_staffing_subgroup FOREIGN KEY (subgroup_id) REFERENCES project_subgroups(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_staffing_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_staffing_assigned_by FOREIGN KEY (assigned_by_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS project_testing_parameters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    parameter_key VARCHAR(100) NOT NULL,
    parameter_label VARCHAR(150) NOT NULL,
    parameter_type ENUM('text', 'number', 'select') NOT NULL DEFAULT 'number',
    parameter_purpose ENUM('Testing', 'Registration') NOT NULL DEFAULT 'Testing',
    domain_name VARCHAR(100) NULL,
    test_name VARCHAR(100) NULL,
    created_by_user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_project_testing_parameter (project_id, parameter_key),
    CONSTRAINT fk_project_testing_parameter_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_testing_parameter_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS athlete_status (
    id INT AUTO_INCREMENT PRIMARY KEY,
    athlete_id_code VARCHAR(50) NULL,
    project_id INT NOT NULL,
    location_id INT NULL,
    sport_id INT NULL,
    subgroup_id INT NOT NULL,
    athlete_name VARCHAR(255) NOT NULL,
    athlete_identifier VARCHAR(100) NULL,
    status_flag ENUM('Complete', 'Absent') NOT NULL DEFAULT 'Absent',
    captured_payload JSON NULL,
    captured_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_athlete_status_project (project_id),
    KEY idx_athlete_status_subgroup (subgroup_id),
    KEY idx_athlete_id_code (athlete_id_code),
    CONSTRAINT fk_athlete_status_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_athlete_status_subgroup FOREIGN KEY (subgroup_id) REFERENCES project_subgroups(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS athlete_testing_results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    athlete_id INT NOT NULL,
    athlete_status_id INT NULL,
    athlete_project_id VARCHAR(60) NULL,
    athlete_code VARCHAR(60) NULL,
    athlete_name VARCHAR(255) NULL,
    project_id INT NOT NULL,
    structure_id INT NULL,
    location_id INT NULL,
    sport_id INT NULL,
    parameter_key VARCHAR(120) NULL,
    parameter_label VARCHAR(255) NULL,
    parameter_value TEXT NULL,
    testing_values JSON NULL,
    tested_by INT NOT NULL,
    tested_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_atr_athlete (athlete_id),
    UNIQUE KEY uk_atr_athlete_param (athlete_status_id, parameter_key),
    KEY idx_atr_project (project_id),
    KEY idx_atr_context (project_id, location_id, sport_id),
    KEY idx_atr_tested_by (tested_by),
    CONSTRAINT fk_atr_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_atr_athlete_status FOREIGN KEY (athlete_status_id) REFERENCES athlete_status(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS project_parameter_mappings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    location_id INT NOT NULL,
    sport_id INT NOT NULL,
    parameter_ids JSON NOT NULL,
    registration_mode ENUM('global', 'custom') NOT NULL DEFAULT 'global',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_project_mapping (project_id, location_id, sport_id),
    CONSTRAINT fk_ppm_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_ppm_location FOREIGN KEY (location_id) REFERENCES project_subgroups(id) ON DELETE CASCADE,
    CONSTRAINT fk_ppm_sport FOREIGN KEY (sport_id) REFERENCES project_subgroups(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS project_structure_mappings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    location_id INT NULL,
    sport_id INT NULL,
    structure_json JSON NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_psm_project (project_id),
    KEY idx_psm_project_location (project_id, location_id),
    KEY idx_psm_project_sport (project_id, sport_id),
    CONSTRAINT fk_psm_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
);

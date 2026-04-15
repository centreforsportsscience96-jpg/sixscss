-- Dynamic Project & Data Ingestion Schema
-- NOTE: Self-migrations in api_dynamic_handler.php add columns at runtime if missing.
-- This file reflects the full live schema.

CREATE TABLE IF NOT EXISTS Athletes (
    AthleteID INT AUTO_INCREMENT PRIMARY KEY,  -- This IS the sys_athlete_uid
    AthleteName VARCHAR(255) NOT NULL,
    AthleteEmail VARCHAR(255) NULL
);

CREATE TABLE IF NOT EXISTS Projects (
    ProjectID INT AUTO_INCREMENT PRIMARY KEY,
    ProjectName VARCHAR(255) NOT NULL,
    DateCreated TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS Parameters_Dictionary (
    ParameterID INT AUTO_INCREMENT PRIMARY KEY,
    ParameterName VARCHAR(255) UNIQUE NOT NULL,
    DataType VARCHAR(50) DEFAULT 'decimal',
    Category VARCHAR(50) DEFAULT 'Physical'        -- Added via self-migration
);

CREATE TABLE IF NOT EXISTS Project_Parameters (
    ProjectID INT NOT NULL,
    ParameterID INT NOT NULL,
    PRIMARY KEY (ProjectID, ParameterID),
    FOREIGN KEY (ProjectID) REFERENCES Projects(ProjectID) ON DELETE CASCADE,
    FOREIGN KEY (ParameterID) REFERENCES Parameters_Dictionary(ParameterID) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS Project_Parameters_Mapping (
    mapping_id INT AUTO_INCREMENT PRIMARY KEY,
    ProjectID INT NOT NULL,
    ParameterID INT NULL,
    field_label VARCHAR(255) NOT NULL,
    field_type VARCHAR(40) NOT NULL DEFAULT 'text',
    is_mandatory TINYINT(1) NOT NULL DEFAULT 0,
    field_category TINYINT(1) NOT NULL DEFAULT 1, -- 0 demographic, 1 testing
    sort_order INT NOT NULL DEFAULT 0,
    source_key VARCHAR(255) NULL,
    source_origin VARCHAR(40) NOT NULL DEFAULT 'legacy',
    created_by INT NULL,
    updated_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_project_field (ProjectID, field_label),
    INDEX idx_project_bucket (ProjectID, field_category, sort_order),
    FOREIGN KEY (ProjectID) REFERENCES Projects(ProjectID) ON DELETE CASCADE,
    FOREIGN KEY (ParameterID) REFERENCES Parameters_Dictionary(ParameterID) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS Project_Files (
    FileID INT AUTO_INCREMENT PRIMARY KEY,
    ProjectID INT NOT NULL,
    FileName VARCHAR(255) NOT NULL,
    UploadedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ProjectID) REFERENCES Projects(ProjectID) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS Test_Results (
    ResultID INT AUTO_INCREMENT PRIMARY KEY,
    ProjectID INT NOT NULL,
    AthleteID INT NOT NULL,                        -- Legacy: kept for FK integrity
    Metrics JSON NOT NULL,
    DateRecorded TIMESTAMP DEFAULT CURRENT_TIMESTAMP,  -- Added via self-migration
    FileID INT NULL,                               -- Added via self-migration
    SysAthleteUID INT NULL,                        -- Added via self-migration; system source-of-truth for athlete identity
    system_athlete_ref VARCHAR(36) NULL,           -- Added via self-migration; grouping ref generated during ingestion
    session_id VARCHAR(64) NULL,
    FOREIGN KEY (ProjectID) REFERENCES Projects(ProjectID) ON DELETE CASCADE,
    FOREIGN KEY (AthleteID) REFERENCES Athletes(AthleteID) ON DELETE CASCADE,
    FOREIGN KEY (FileID) REFERENCES Project_Files(FileID) ON DELETE CASCADE,
    INDEX idx_sys_athlete_uid (SysAthleteUID),
    INDEX idx_sys_athlete_ref (system_athlete_ref),
    INDEX idx_session_id (session_id)
);

-- Public project registration form workflow
ALTER TABLE Projects
    ADD COLUMN IF NOT EXISTS slug VARCHAR(160) NULL UNIQUE,
    ADD COLUMN IF NOT EXISTS status VARCHAR(16) NOT NULL DEFAULT 'Draft',
    ADD COLUMN IF NOT EXISTS created_by INT NULL;

CREATE TABLE IF NOT EXISTS project_form_fields (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    field_label VARCHAR(255) NOT NULL,
    field_type VARCHAR(40) NOT NULL DEFAULT 'text',
    is_mandatory TINYINT(1) NOT NULL DEFAULT 0,
    is_demographic TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_project (project_id),
    FOREIGN KEY (project_id) REFERENCES Projects(ProjectID) ON DELETE CASCADE
);

ALTER TABLE registrations
    ADD COLUMN IF NOT EXISTS project_id INT NULL,
    ADD COLUMN IF NOT EXISTS unique_testee_id VARCHAR(60) NULL,
    ADD COLUMN IF NOT EXISTS project_demographics_json JSON NULL,
    ADD INDEX idx_project_id (project_id),
    ADD UNIQUE INDEX uk_unique_testee_id (unique_testee_id);

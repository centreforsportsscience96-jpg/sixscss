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
    FOREIGN KEY (ProjectID) REFERENCES Projects(ProjectID) ON DELETE CASCADE,
    FOREIGN KEY (AthleteID) REFERENCES Athletes(AthleteID) ON DELETE CASCADE,
    FOREIGN KEY (FileID) REFERENCES Project_Files(FileID) ON DELETE CASCADE,
    INDEX idx_sys_athlete_uid (SysAthleteUID),
    INDEX idx_sys_athlete_ref (system_athlete_ref)
);

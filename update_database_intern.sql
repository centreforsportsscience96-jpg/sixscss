-- ============================================================
-- SQL to update database for Intern features
-- Run this in phpMyAdmin (SQL tab) or MySQL command line.
-- Run each block; if you get "Duplicate column name" ignore it.
-- ============================================================

-- 1. REGISTRATIONS TABLE: add intern columns
-- ------------------------------------------
ALTER TABLE registrations ADD COLUMN aadhaar_number VARCHAR(12) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN photo_path VARCHAR(255) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN noc_path VARCHAR(255) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN batch_code VARCHAR(20) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN photo_verified TINYINT(1) DEFAULT 0;
ALTER TABLE registrations ADD COLUMN noc_verified TINYINT(1) DEFAULT 0;
ALTER TABLE registrations ADD COLUMN amount_paid VARCHAR(50) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN reason_for_internship TEXT DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN batch_number INT NULL;

-- 2. USERS TABLE: link Intern logins to registration
-- --------------------------------------------------
ALTER TABLE users ADD COLUMN registration_id INT NULL;

-- ============================================================
-- If you prefer to run as one statement (MySQL 8.0.12+ only):
-- ============================================================
-- ALTER TABLE registrations
--   ADD COLUMN IF NOT EXISTS aadhaar_number VARCHAR(12) DEFAULT NULL,
--   ADD COLUMN IF NOT EXISTS photo_path VARCHAR(255) DEFAULT NULL,
--   ADD COLUMN IF NOT EXISTS noc_path VARCHAR(255) DEFAULT NULL,
--   ADD COLUMN IF NOT EXISTS batch_code VARCHAR(20) DEFAULT NULL;
-- ALTER TABLE users ADD COLUMN IF NOT EXISTS registration_id INT NULL;

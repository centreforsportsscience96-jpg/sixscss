-- Joining Information Form: settings (section visibility) and submissions table.
-- Run this once to create tables and default section visibility.

-- Section visibility: Section 1 = Personal Details + Employment. Section 2 = Documents, Bank, Declaration.
CREATE TABLE IF NOT EXISTS joining_form_settings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(64) NOT NULL UNIQUE,
  setting_value VARCHAR(255) NOT NULL DEFAULT '1',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT IGNORE INTO joining_form_settings (setting_key, setting_value) VALUES
('section_1_enabled', '1'),
('section_2_enabled', '1');

-- Submissions from the Joining Information Form
CREATE TABLE IF NOT EXISTS joining_form_submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  joining_date DATE NULL,
  full_name VARCHAR(255) NOT NULL,
  dob DATE NULL,
  gender VARCHAR(20) NULL,
  contact_number VARCHAR(50) NULL,
  email VARCHAR(255) NULL,
  permanent_address_line1 VARCHAR(500) NULL,
  permanent_address_line2 VARCHAR(500) NULL,
  permanent_postal_code VARCHAR(20) NULL,
  permanent_city VARCHAR(100) NULL,
  permanent_state VARCHAR(100) NULL,
  permanent_country VARCHAR(100) NULL,
  present_address_line1 VARCHAR(500) NULL,
  present_address_line2 VARCHAR(500) NULL,
  present_postal_code VARCHAR(20) NULL,
  present_city VARCHAR(100) NULL,
  present_state VARCHAR(100) NULL,
  present_country VARCHAR(100) NULL,
  position_job_title VARCHAR(255) NULL,
  employment_type VARCHAR(255) NULL COMMENT 'Comma-separated: Full-Time, Part-Time, Contract, Intern, Consulting',
  department VARCHAR(100) NULL COMMENT 'e.g. Physiotherapy, Psychology, Strength and Conditioning, etc.',
  documents_submitted VARCHAR(500) NULL COMMENT 'Comma-separated list of document names',
  bank_name VARCHAR(255) NULL,
  account_holder_name VARCHAR(255) NULL,
  account_number VARCHAR(100) NULL,
  ifsc_code VARCHAR(50) NULL,
  employee_signature_date DATE NULL,
  hr_representative_name VARCHAR(255) NULL,
  hr_signature_date DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Add department column if table already exists (run once):
-- ALTER TABLE joining_form_submissions ADD COLUMN department VARCHAR(100) NULL COMMENT 'e.g. Physiotherapy, Psychology, etc.' AFTER employment_type;

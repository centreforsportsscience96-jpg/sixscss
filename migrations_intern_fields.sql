-- Run once to add intern-specific columns to registrations and link users to registrations.

-- Registrations: Aadhaar, photo, NOC, batch code
ALTER TABLE registrations
  ADD COLUMN IF NOT EXISTS aadhaar_number VARCHAR(12) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS photo_path VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS noc_path VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS batch_code VARCHAR(20) DEFAULT NULL;

-- If your MySQL version does not support ADD COLUMN IF NOT EXISTS, run these one by one (ignore errors if column exists):
-- ALTER TABLE registrations ADD COLUMN aadhaar_number VARCHAR(12) DEFAULT NULL;
-- ALTER TABLE registrations ADD COLUMN photo_path VARCHAR(255) DEFAULT NULL;
-- ALTER TABLE registrations ADD COLUMN noc_path VARCHAR(255) DEFAULT NULL;
-- ALTER TABLE registrations ADD COLUMN batch_code VARCHAR(20) DEFAULT NULL;

-- Users: link Intern logins to a registration
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS registration_id INT NULL;

-- ALTER TABLE users ADD COLUMN registration_id INT NULL;

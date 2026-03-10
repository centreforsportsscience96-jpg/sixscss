-- Internship Coordinator role and certificate tracking
-- Run once. If column/permission already exists, you may see a duplicate error; skip that statement.

-- 1) Add new permission for Internship Coordinator
INSERT IGNORE INTO permissions (name, display_label) VALUES ('internship_coordinator', 'Internship Co-ordinator Role');

-- 2) Track certificate issuance on registrations (interns)
ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0;

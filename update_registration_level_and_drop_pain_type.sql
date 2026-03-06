-- Run this after updating the registration form (Level dropdown + remove Pain Area / Type of Problem).
-- 1) Update level column comment to reflect new dropdown values.
-- 2) Remove columns that are no longer collected: pain_area, type_of_problem, type_of_problem_other
--
-- Note: DROP COLUMN IF EXISTS requires MySQL 8.0.29+. On older MySQL, run the three
-- ALTERs without "IF EXISTS" and ignore errors for columns that do not exist.

-- Update level column (VARCHAR(50) is enough for "International Level", "Olympian", etc.)
ALTER TABLE registrations MODIFY COLUMN level VARCHAR(50) NULL COMMENT 'Recreational/Club Level/District Level/Zonal Level/State Level/National Level/International Level/Olympian';

-- Drop columns no longer used by the form
ALTER TABLE registrations DROP COLUMN IF EXISTS pain_area;
ALTER TABLE registrations DROP COLUMN IF EXISTS type_of_problem_other;
ALTER TABLE registrations DROP COLUMN IF EXISTS type_of_problem;

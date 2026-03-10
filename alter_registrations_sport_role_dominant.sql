-- Add current_role and dominant_side to registrations table.
-- Run once. If a column already exists, you will get "Duplicate column name"; skip that statement or comment it out.

ALTER TABLE registrations ADD COLUMN current_role VARCHAR(100) NULL DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN dominant_side VARCHAR(50) NULL DEFAULT NULL;

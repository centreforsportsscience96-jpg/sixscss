-- Add pre_paid to registrations (Frontdesk verification)
ALTER TABLE registrations ADD COLUMN pre_paid TINYINT(1) DEFAULT 0;

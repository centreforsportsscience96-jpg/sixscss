-- Preferred visit date and time slot for non-intern registrations.
-- Used when users (Athlete, Visitor, Special Athlete) select date and time slot on the registration form.
-- Sundays are excluded on the form; this table only stores the chosen date and slot.
-- Run this once on your database. submit_data.php can also add these columns automatically on first use.

-- Add preferred_date (date user selected for visit)
ALTER TABLE registrations ADD COLUMN preferred_date DATE NULL DEFAULT NULL;

-- Add preferred_time_slot (e.g. "9:00 AM - 10:00 AM")
ALTER TABLE registrations ADD COLUMN preferred_time_slot VARCHAR(50) NULL DEFAULT NULL;

-- If you already have these columns, you will get an error. In that case run only the ALTER(s) you need,
-- or use this safe variant (MySQL 5.x / MariaDB):
--
-- SET @dbname = DATABASE();
-- SET @preferred_date_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'registrations' AND COLUMN_NAME = 'preferred_date');
-- SET @preferred_time_slot_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'registrations' AND COLUMN_NAME = 'preferred_time_slot');
--
-- SET @sql = IF(@preferred_date_exists = 0, 'ALTER TABLE registrations ADD COLUMN preferred_date DATE NULL DEFAULT NULL', 'SELECT 1');
-- PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
--
-- SET @sql = IF(@preferred_time_slot_exists = 0, 'ALTER TABLE registrations ADD COLUMN preferred_time_slot VARCHAR(50) NULL DEFAULT NULL', 'SELECT 1');
-- PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

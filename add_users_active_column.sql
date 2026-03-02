-- Run once: allows deactivating Intern logins (Super Admin / Specialist can reactivate).
-- If you get "Duplicate column" error, the column already exists.
ALTER TABLE users ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1;

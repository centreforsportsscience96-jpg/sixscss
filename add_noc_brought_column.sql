-- ============================================================
-- Add noc_brought column to registrations (NOC acknowledgment)
-- Run this in phpMyAdmin (SQL tab) or MySQL command line.
-- ============================================================
-- NOC is no longer uploaded; intern acknowledges they brought it.
-- This column stores that acknowledgment (1 = yes, 0 = no).

ALTER TABLE registrations ADD COLUMN noc_brought TINYINT(1) DEFAULT 0;

-- Optional: backfill existing interns who had NOC uploaded (treat as brought)
-- UPDATE registrations SET noc_brought = 1 WHERE category = 'intern' AND noc_path IS NOT NULL AND (noc_brought IS NULL OR noc_brought = 0);

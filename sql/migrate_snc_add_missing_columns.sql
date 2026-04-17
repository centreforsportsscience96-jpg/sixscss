-- Migration: Add missing columns to snc_session_reports table
-- This script adds the columns that were referenced in the PHP code but missing from the original schema

ALTER TABLE snc_session_reports ADD COLUMN IF NOT EXISTS training_type VARCHAR(50) NULL COMMENT 'Strength, Power, Agility, Speed, Endurance, Recovery' AFTER specialist_id;

ALTER TABLE snc_session_reports ADD COLUMN IF NOT EXISTS duration_mins INT NULL COMMENT 'Duration in minutes' AFTER training_type;

ALTER TABLE snc_session_reports ADD COLUMN IF NOT EXISTS session_rpe INT NULL COMMENT 'Session RPE (1-10)' AFTER duration_mins;

ALTER TABLE snc_session_reports ADD COLUMN IF NOT EXISTS intensity VARCHAR(80) NULL COMMENT 'Low / Moderate / High' AFTER session_rpe;

ALTER TABLE snc_session_reports ADD COLUMN IF NOT EXISTS fatigue_level INT NULL COMMENT 'Fatigue level (1-10)' AFTER stress_level;

ALTER TABLE snc_session_reports ADD COLUMN IF NOT EXISTS coach_notes TEXT NULL COMMENT 'Coach notes and observations' AFTER fms_score;

ALTER TABLE snc_session_reports ADD COLUMN IF NOT EXISTS performance_metrics JSON NULL COMMENT 'Stores performance data and metrics' AFTER coach_notes;

ALTER TABLE snc_session_reports ADD COLUMN IF NOT EXISTS report_payload LONGTEXT NULL COMMENT 'Full report snapshot as JSON' AFTER performance_metrics;

-- Verify the new columns exist
SHOW COLUMNS FROM snc_session_reports WHERE Field IN ('training_type', 'duration_mins', 'session_rpe', 'intensity', 'fatigue_level', 'coach_notes', 'performance_metrics', 'report_payload');

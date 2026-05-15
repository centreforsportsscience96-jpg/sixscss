-- Normalized Biomechanics/Sports Science schema migration
-- Purpose: module-separated, parameter-wise, append-only storage for analytics/AI/longitudinal tracking.

ALTER TABLE biomech_session_data DROP INDEX IF EXISTS uq_case_test;
ALTER TABLE biomech_assessment_values DROP INDEX IF EXISTS uq_biomech_assessment_value;
ALTER TABLE biomech_demographic_data DROP INDEX IF EXISTS uq_biomech_demographic_parameter;
ALTER TABLE biomech_case_analysis DROP INDEX IF EXISTS uq_biomech_analysis_case;
ALTER TABLE biomech_report_values DROP INDEX IF EXISTS uq_biomech_report_value_case_test;
ALTER TABLE biomech_external_uploads DROP INDEX IF EXISTS uq_biomech_external_assessment_test;

ALTER TABLE biomech_session_data
    ADD COLUMN IF NOT EXISTS entry_batch_id VARCHAR(40) NULL AFTER test_catalog_id,
    ADD COLUMN IF NOT EXISTS parameter_name VARCHAR(180) NULL AFTER entry_batch_id,
    ADD COLUMN IF NOT EXISTS trial_number INT NULL AFTER parameter_name,
    ADD COLUMN IF NOT EXISTS value VARCHAR(100) NULL AFTER trial_number,
    ADD COLUMN IF NOT EXISTS value_numeric DECIMAL(14,4) NULL AFTER value,
    ADD COLUMN IF NOT EXISTS captured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER structured_payload;

ALTER TABLE biomech_assessment_values
    ADD COLUMN IF NOT EXISTS test_catalog_id INT NULL AFTER assessment_id,
    ADD COLUMN IF NOT EXISTS entry_batch_id VARCHAR(40) NULL AFTER test_catalog_id,
    ADD COLUMN IF NOT EXISTS value_numeric DECIMAL(14,4) NULL AFTER value,
    ADD COLUMN IF NOT EXISTS captured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER file_reference;

ALTER TABLE biomech_demographic_data
    ADD COLUMN IF NOT EXISTS response_id INT NULL AFTER specialist_id,
    ADD COLUMN IF NOT EXISTS entry_batch_id VARCHAR(40) NULL AFTER response_id,
    ADD COLUMN IF NOT EXISTS value_numeric DECIMAL(14,4) NULL AFTER value,
    ADD COLUMN IF NOT EXISTS recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER structured_payload;

ALTER TABLE biomech_runner_assessments
    ADD COLUMN IF NOT EXISTS parent_request_id INT NULL AFTER id,
    ADD COLUMN IF NOT EXISTS entry_type ENUM('request','response_value') NOT NULL DEFAULT 'request' AFTER parent_request_id,
    ADD COLUMN IF NOT EXISTS question_key VARCHAR(180) NULL AFTER form_type,
    ADD COLUMN IF NOT EXISTS question_label VARCHAR(255) NULL AFTER question_key,
    ADD COLUMN IF NOT EXISTS answer_value TEXT NULL AFTER question_label,
    ADD COLUMN IF NOT EXISTS answer_numeric DECIMAL(14,4) NULL AFTER answer_value;

ALTER TABLE biomech_case_analysis
    ADD COLUMN IF NOT EXISTS analysis_type ENUM('analysis','interpretation') NULL AFTER case_id,
    ADD COLUMN IF NOT EXISTS field_key VARCHAR(120) NULL AFTER analysis_type,
    ADD COLUMN IF NOT EXISTS field_label VARCHAR(180) NULL AFTER field_key,
    ADD COLUMN IF NOT EXISTS field_value TEXT NULL AFTER field_label,
    ADD COLUMN IF NOT EXISTS created_by INT NULL AFTER field_value,
    ADD COLUMN IF NOT EXISTS recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER created_by;

ALTER TABLE biomech_reports
    ADD COLUMN IF NOT EXISTS athlete_summary TEXT NULL AFTER case_id,
    ADD COLUMN IF NOT EXISTS athlete_visualization_links TEXT NULL AFTER athlete_summary,
    ADD COLUMN IF NOT EXISTS coach_technique_interpretation TEXT NULL AFTER athlete_visualization_links,
    ADD COLUMN IF NOT EXISTS coach_notes_text TEXT NULL AFTER coach_technique_interpretation,
    ADD COLUMN IF NOT EXISTS tech_detailed_interpretation TEXT NULL AFTER coach_notes_text,
    ADD COLUMN IF NOT EXISTS tech_actionable_training_plan TEXT NULL AFTER tech_detailed_interpretation;

ALTER TABLE biomech_report_values
    ADD COLUMN IF NOT EXISTS entry_batch_id VARCHAR(40) NULL AFTER test_catalog_id,
    ADD COLUMN IF NOT EXISTS trial_number INT NULL AFTER parameter_name,
    ADD COLUMN IF NOT EXISTS value VARCHAR(100) NULL AFTER trial_number,
    ADD COLUMN IF NOT EXISTS value_numeric DECIMAL(14,4) NULL AFTER value;

CREATE INDEX IF NOT EXISTS idx_biomech_session_latest
    ON biomech_session_data (case_id, test_catalog_id, trial_number, id);
CREATE INDEX IF NOT EXISTS idx_biomech_assessment_parameter
    ON biomech_assessment_values (assessment_id, test_catalog_id, trial_number, id);
CREATE INDEX IF NOT EXISTS idx_biomech_demographic_latest
    ON biomech_demographic_data (case_id, parameter_key, id);
CREATE INDEX IF NOT EXISTS idx_biomech_runner_parent
    ON biomech_runner_assessments (parent_request_id, entry_type);
CREATE INDEX IF NOT EXISTS idx_biomech_analysis_field
    ON biomech_case_analysis (case_id, analysis_type, field_key, id);
CREATE INDEX IF NOT EXISTS idx_biomech_report_value_latest
    ON biomech_report_values (case_id, test_catalog_id, trial_number, id);

-- Backfill normalized raw trial rows from legacy trial_1_value...trial_6_value columns.
INSERT INTO biomech_session_data (
    case_id, test_catalog_id, entry_batch_id, parameter_name, trial_number, value,
    value_numeric, unit, aggregation, aggregation_method, trial_count, final_value,
    source_type, source_file_reference, file_path, notes, structured_payload, captured_at
)
SELECT case_id, test_catalog_id, CONCAT('legacy-', id), NULL, 1, trial_1_value,
       CASE WHEN trial_1_value REGEXP '^-?[0-9]+(\\.[0-9]+)?$' THEN CAST(trial_1_value AS DECIMAL(14,4)) ELSE NULL END,
       unit, aggregation, aggregation_method, trial_count, final_value, source_type,
       source_file_reference, file_path, notes, structured_payload, created_at
FROM biomech_session_data
WHERE trial_number IS NULL AND value IS NULL AND COALESCE(trial_1_value, '') <> '';

INSERT INTO biomech_session_data (
    case_id, test_catalog_id, entry_batch_id, parameter_name, trial_number, value,
    value_numeric, unit, aggregation, aggregation_method, trial_count, final_value,
    source_type, source_file_reference, file_path, notes, structured_payload, captured_at
)
SELECT case_id, test_catalog_id, CONCAT('legacy-', id), NULL, 2, trial_2_value,
       CASE WHEN trial_2_value REGEXP '^-?[0-9]+(\\.[0-9]+)?$' THEN CAST(trial_2_value AS DECIMAL(14,4)) ELSE NULL END,
       unit, aggregation, aggregation_method, trial_count, final_value, source_type,
       source_file_reference, file_path, notes, structured_payload, created_at
FROM biomech_session_data
WHERE trial_number IS NULL AND value IS NULL AND COALESCE(trial_2_value, '') <> '';

INSERT INTO biomech_session_data (
    case_id, test_catalog_id, entry_batch_id, parameter_name, trial_number, value,
    value_numeric, unit, aggregation, aggregation_method, trial_count, final_value,
    source_type, source_file_reference, file_path, notes, structured_payload, captured_at
)
SELECT case_id, test_catalog_id, CONCAT('legacy-', id), NULL, 3, trial_3_value,
       CASE WHEN trial_3_value REGEXP '^-?[0-9]+(\\.[0-9]+)?$' THEN CAST(trial_3_value AS DECIMAL(14,4)) ELSE NULL END,
       unit, aggregation, aggregation_method, trial_count, final_value, source_type,
       source_file_reference, file_path, notes, structured_payload, created_at
FROM biomech_session_data
WHERE trial_number IS NULL AND value IS NULL AND COALESCE(trial_3_value, '') <> '';

-- Foreign keys. Run after cleaning any orphan records.
ALTER TABLE biomech_session_data
    ADD CONSTRAINT fk_biomech_session_case FOREIGN KEY (case_id) REFERENCES biomech_cases(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_biomech_session_catalog FOREIGN KEY (test_catalog_id) REFERENCES biomech_test_catalog(id);
ALTER TABLE biomech_assessment_values
    ADD CONSTRAINT fk_biomech_assessment_case FOREIGN KEY (assessment_id) REFERENCES biomech_cases(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_biomech_assessment_catalog FOREIGN KEY (test_catalog_id) REFERENCES biomech_test_catalog(id);
ALTER TABLE biomech_demographic_data
    ADD CONSTRAINT fk_biomech_demo_case FOREIGN KEY (case_id) REFERENCES biomech_cases(id) ON DELETE CASCADE;
ALTER TABLE biomech_runner_assessments
    ADD CONSTRAINT fk_biomech_runner_case FOREIGN KEY (case_id) REFERENCES biomech_cases(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_biomech_runner_parent FOREIGN KEY (parent_request_id) REFERENCES biomech_runner_assessments(id) ON DELETE CASCADE;
ALTER TABLE biomech_case_analysis
    ADD CONSTRAINT fk_biomech_analysis_case FOREIGN KEY (case_id) REFERENCES biomech_cases(id) ON DELETE CASCADE;
ALTER TABLE biomech_reports
    ADD CONSTRAINT fk_biomech_reports_case FOREIGN KEY (case_id) REFERENCES biomech_cases(id) ON DELETE CASCADE;
ALTER TABLE biomech_report_values
    ADD CONSTRAINT fk_biomech_report_value_case FOREIGN KEY (case_id) REFERENCES biomech_cases(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_biomech_report_value_report FOREIGN KEY (report_id) REFERENCES biomech_reports(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_biomech_report_value_catalog FOREIGN KEY (test_catalog_id) REFERENCES biomech_test_catalog(id);
ALTER TABLE biomech_external_uploads
    ADD CONSTRAINT fk_biomech_external_case FOREIGN KEY (assessment_id) REFERENCES biomech_cases(id) ON DELETE CASCADE;

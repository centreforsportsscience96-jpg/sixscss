-- Add Department field to Joining Form submissions (run if joining_form_submissions already exists).
ALTER TABLE joining_form_submissions
ADD COLUMN department VARCHAR(100) NULL COMMENT 'e.g. Physiotherapy, Psychology, Strength and Conditioning, etc.'
AFTER employment_type;

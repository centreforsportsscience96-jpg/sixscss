-- Table for specialist-created assessments (weekly/final) per intern.
-- Optional: run this if you want the table created upfront.
-- save_specialist_intern_assessment.php also creates the table if it does not exist.

CREATE TABLE IF NOT EXISTS specialist_intern_assessments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    assessment_type VARCHAR(32) NOT NULL,
    basis TEXT NOT NULL,
    created_by_user_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    INDEX (registration_id),
    INDEX (assessment_type)
);

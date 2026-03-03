-- Pre-Evaluation: one submission per intern (by registration_id)
CREATE TABLE IF NOT EXISTS intern_pre_evaluation (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    q1 CHAR(1) NULL, q2 CHAR(1) NULL, q3 CHAR(1) NULL, q4 CHAR(1) NULL, q5 CHAR(1) NULL,
    q6 CHAR(1) NULL, q7 CHAR(1) NULL, q8 CHAR(1) NULL, q9 CHAR(1) NULL, q10 CHAR(1) NULL,
    q11 CHAR(1) NULL, q12 CHAR(1) NULL, q13 CHAR(1) NULL, q14 CHAR(1) NULL, q15 CHAR(1) NULL,
    q16 CHAR(1) NULL, q17 CHAR(1) NULL, q18 CHAR(1) NULL, q19 CHAR(1) NULL, q20 CHAR(1) NULL,
    q21_text TEXT NULL,
    q22_text TEXT NULL,
    total_marks INT NOT NULL DEFAULT 0,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_registration (registration_id),
    KEY idx_registration (registration_id)
);

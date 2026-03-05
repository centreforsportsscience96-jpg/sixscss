-- Live Start/End Assessment control for Intern Pre-Evaluation.
-- batch_code stores the batch number as string ('1', '2', ...) to match Batch 1, Batch 2 in the UI.
CREATE TABLE IF NOT EXISTS batch_assessments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    batch_code VARCHAR(50) NOT NULL COMMENT 'Batch identifier e.g. 1, 2 for Batch 1, Batch 2',
    status ENUM('pending', 'active', 'completed') NOT NULL DEFAULT 'pending',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_batch (batch_code)
);

-- Optional: seed rows for Batch 1 and Batch 2 so they appear in the Mentor UI immediately
INSERT IGNORE INTO batch_assessments (batch_code, status) VALUES ('1', 'pending'), ('2', 'pending');

-- Batch program start date: when the coordinator clicks "Start Batch", Day 1 of the 24-day internship starts from this date for all interns in that batch.
-- batch_link.php creates this table automatically if it does not exist.

CREATE TABLE IF NOT EXISTS batch_start_dates (
    batch_code VARCHAR(20) PRIMARY KEY,
    start_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

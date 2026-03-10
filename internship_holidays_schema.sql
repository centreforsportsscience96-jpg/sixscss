-- Holidays for internship 24-day period, per batch (custom holidays only; Sundays are implicit).
-- Run once. Duplicate (batch_number, holiday_date) are prevented by unique key.

CREATE TABLE IF NOT EXISTS internship_holidays (
    id INT AUTO_INCREMENT PRIMARY KEY,
    batch_number INT NOT NULL,
    holiday_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_batch_date (batch_number, holiday_date),
    KEY idx_batch (batch_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

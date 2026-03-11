-- Colleges and their Internship Coordinator details (used on registration page).
-- Pre-load from register.html; new entries from Manage Colleges appear on registration.

CREATE TABLE IF NOT EXISTS internship_colleges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    college_name VARCHAR(255) NOT NULL,
    coordinator_name VARCHAR(255) DEFAULT '',
    coordinator_phone VARCHAR(20) DEFAULT '',
    coordinator_email VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_college_name (college_name),
    KEY idx_college_name (college_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

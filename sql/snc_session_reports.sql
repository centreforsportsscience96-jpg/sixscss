-- Strength & Conditioning Session Report module
-- Run this in ilitmysport_sportdb

CREATE TABLE IF NOT EXISTS snc_session_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NULL,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    training_type ENUM('Strength', 'Power', 'Agility', 'Speed', 'Endurance', 'Recovery') NOT NULL,
    duration_mins INT NOT NULL,
    intensity VARCHAR(80) NULL,
    session_rpe INT NOT NULL,
    session_load INT NOT NULL,
    performance_metrics JSON NULL,
    sleep_quality INT NULL,
    fatigue_level INT NULL,
    muscle_soreness INT NULL,
    coach_notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_snc_appointment (appointment_id),
    INDEX idx_snc_athlete (athlete_id),
    INDEX idx_snc_specialist (specialist_id),
    INDEX idx_snc_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

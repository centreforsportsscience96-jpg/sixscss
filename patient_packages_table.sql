-- Session Credit (Wallet) model: one row per purchased package per athlete.
-- Run once, or let complete_payment.php create the table automatically.

CREATE TABLE IF NOT EXISTS patient_packages (
    id                  INT          AUTO_INCREMENT PRIMARY KEY,
    registration_id     INT          NOT NULL,
    package_name        VARCHAR(100) NOT NULL DEFAULT '',
    physio_total        INT          NOT NULL DEFAULT 0,
    physio_used         INT          NOT NULL DEFAULT 0,
    snc_total           INT          NOT NULL DEFAULT 0,
    snc_used            INT          NOT NULL DEFAULT 0,
    psych_total         INT          NOT NULL DEFAULT 0,
    psych_used          INT          NOT NULL DEFAULT 0,
    validity_end_date    DATE         NOT NULL,
    status              ENUM('Active', 'Completed', 'Expired') NOT NULL DEFAULT 'Active',
    created_at          TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_registration (registration_id),
    INDEX idx_status (status),
    INDEX idx_validity (validity_end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Package wallet: session credits per department (physio/snc/psych)';

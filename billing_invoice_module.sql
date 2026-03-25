-- Billing & Invoice Module SQL (Step 1)
-- Run once in ilitmysport_sportdb

ALTER TABLE registrations
  ADD COLUMN IF NOT EXISTS billing_category ENUM('DYES','GETHNA','VIP','Regular') NULL DEFAULT NULL
  COMMENT 'Regular includes Visitors and all non-DYES/GETHNA/VIP athlete sources';

CREATE TABLE IF NOT EXISTS billing_controls (
  control_key VARCHAR(64) PRIMARY KEY,
  control_value VARCHAR(255) NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO billing_controls (control_key, control_value)
VALUES ('dyes_session_count', '0')
ON DUPLICATE KEY UPDATE control_key = control_key;

CREATE TABLE IF NOT EXISTS treatment_prices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  treatment_code VARCHAR(64) NOT NULL UNIQUE,
  treatment_name VARCHAR(150) NOT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  is_extra_treatment TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS invoices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  invoice_id VARCHAR(40) NOT NULL UNIQUE,
  athlete_id INT NOT NULL,
  billed_to VARCHAR(50) NOT NULL, -- Athlete / DYES / GETHNA
  total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  installment_plan TINYINT(1) NOT NULL DEFAULT 0,
  number_of_installments INT NOT NULL DEFAULT 1,
  status VARCHAR(32) NOT NULL DEFAULT 'Generated',
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_athlete_id (athlete_id),
  INDEX idx_created_at (created_at)
);

CREATE TABLE IF NOT EXISTS invoice_lines (
  id INT AUTO_INCREMENT PRIMARY KEY,
  invoice_pk INT NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_invoice_pk (invoice_pk),
  CONSTRAINT fk_invoice_lines_invoice FOREIGN KEY (invoice_pk) REFERENCES invoices(id) ON DELETE CASCADE
);


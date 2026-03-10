-- IT Dashboard / Super Admin control panel schema
-- Run this SQL once to create permissions, user_permissions, and packages tables.
-- Also ensures users table has full_name and suspended columns.

-- 1) Permissions lookup table
CREATE TABLE IF NOT EXISTS permissions (
    id              INT          AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(80)  NOT NULL COMMENT 'Machine name, e.g. view_billing',
    display_label   VARCHAR(120) NOT NULL COMMENT 'UI label, e.g. View Billing',
    UNIQUE KEY uk_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) User–permission mapping (granular checkbox access)
CREATE TABLE IF NOT EXISTS user_permissions (
    user_id       INT NOT NULL,
    permission_id INT NOT NULL,
    PRIMARY KEY (user_id, permission_id),
    KEY idx_user (user_id),
    KEY idx_permission (permission_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Clinic packages & pricing (Master Data)
CREATE TABLE IF NOT EXISTS packages (
    id           INT          AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(100) NOT NULL COMMENT 'Internal/slug name',
    display_name VARCHAR(150) NOT NULL COMMENT 'Display name',
    price        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    duration_info VARCHAR(100) NULL DEFAULT NULL COMMENT 'e.g. 7 sessions, 1 month',
    category     VARCHAR(50)  NULL DEFAULT NULL COMMENT 'physio, snc, psych, integrated',
    sort_order   INT          NOT NULL DEFAULT 0,
    is_active    TINYINT(1)   NOT NULL DEFAULT 1,
    created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_category (category),
    KEY idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default permissions (insert only if missing)
INSERT IGNORE INTO permissions (name, display_label) VALUES
('view_billing', 'View Billing'),
('manage_billing', 'Manage Billing'),
('manage_appointments', 'Manage Appointments'),
('access_medical_notes', 'Access Medical Notes'),
('view_reports', 'View Reports'),
('manage_users', 'Manage Users'),
('manage_packages', 'Manage Packages'),
('view_system_logs', 'View System Logs');

-- 4) Ensure users table has full_name and suspended (run once; safe to run multiple times only if your DB supports IF NOT EXISTS for columns)
-- MySQL 5.7: run these manually if columns are missing:
-- ALTER TABLE users ADD COLUMN full_name VARCHAR(120) NULL DEFAULT NULL;
-- ALTER TABLE users ADD COLUMN suspended TINYINT(1) NOT NULL DEFAULT 0;
-- it_dashboard.php also adds these columns automatically when the page loads.

-- ============================================================
-- Departments, HOD and Specialists under departments
-- Run in phpMyAdmin or MySQL. Run each statement; ignore "Duplicate column" if already applied.
-- ============================================================

-- 1. Departments table
CREATE TABLE IF NOT EXISTS departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Link users to department and mark HOD
ALTER TABLE users ADD COLUMN department_id INT NULL;
ALTER TABLE users ADD COLUMN is_hod TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE users ADD INDEX idx_department (department_id);

-- Optional: foreign key (uncomment if desired)
-- ALTER TABLE users ADD CONSTRAINT fk_user_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL;

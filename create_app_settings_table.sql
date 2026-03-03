-- Application settings (key-value). Store coach default password hash and other config here.
CREATE TABLE IF NOT EXISTS app_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_setting_key (setting_key)
);

-- Passwords are set in PHP on first login (hashes for Coach and Super Admin master).
-- Keys used: coach_default_password_hash, super_admin_master_password_hash
-- To change a password: UPDATE app_settings SET setting_value = '<new_hash>' WHERE setting_key = '..._hash';
-- Generate new hash in PHP: echo password_hash('your_password', PASSWORD_DEFAULT);

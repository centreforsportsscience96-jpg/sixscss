-- Approximate per-day application usage (staff roles). Updated on each request via includes/user_usage_tick.php.

CREATE TABLE IF NOT EXISTS user_daily_app_usage (
    user_id INT NOT NULL,
    usage_date DATE NOT NULL,
    first_seen_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    total_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, usage_date),
    KEY idx_usage_date (usage_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

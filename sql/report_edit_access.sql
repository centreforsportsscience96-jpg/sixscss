-- Report edit access workflow (IT approval) — generic for all specialist report types
-- context_type examples: biomech_case (context_id = biomech_cases.id)

CREATE TABLE IF NOT EXISTS report_edit_access_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    requester_user_id INT NOT NULL,
    context_type VARCHAR(64) NOT NULL,
    context_id INT NOT NULL,
    subject VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    status ENUM('pending','approved','declined') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL DEFAULT NULL,
    resolved_by_user_id INT NULL DEFAULT NULL,
    KEY idx_requester (requester_user_id),
    KEY idx_context (context_type, context_id),
    KEY idx_status (status),
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS report_edit_grants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    specialist_user_id INT NOT NULL,
    context_type VARCHAR(64) NOT NULL,
    context_id INT NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_grant_lookup (specialist_user_id, context_type, context_id, active),
    KEY idx_request (request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

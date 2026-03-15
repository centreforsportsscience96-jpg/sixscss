-- Internal Messages and Notifications
-- Run this once to create tables for the clinic messaging system.

-- 1. system_messages: broadcast and targeted messages
-- recipient_type: 'all' = all staff or all interns (see recipient_id); 'role' = specific role; 'department' = department id; 'user' = specific user id
-- recipient_id: e.g. 'All Staff', 'Interns', 'Specialist', 'Admin', 'IT Support', or department id, or user id
CREATE TABLE IF NOT EXISTS system_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_user_id INT NOT NULL,
    recipient_type ENUM('all', 'role', 'department', 'user') NOT NULL,
    recipient_id VARCHAR(80) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_recipient (recipient_type, recipient_id),
    KEY idx_created (created_at)
);

-- 2. message_reads: per-user read receipts
CREATE TABLE IF NOT EXISTS message_reads (
    message_id INT NOT NULL,
    user_id INT NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (message_id, user_id),
    KEY idx_user (user_id),
    KEY idx_message (message_id)
);

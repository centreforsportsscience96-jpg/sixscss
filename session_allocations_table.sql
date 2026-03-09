-- Session allocations: record every allocation (counselling session or regular session after counselling).
-- Run this once to create the table. Then ensure assign_counsellor.php and book_appointment.php
-- INSERT into this table when an allocation is made (in addition to updating registrations).

CREATE TABLE IF NOT EXISTS session_allocations (
    id                  INT          AUTO_INCREMENT PRIMARY KEY,
    registration_id     INT          NOT NULL COMMENT 'FK to registrations.id',
    staff_id            INT          NOT NULL COMMENT 'FK to staff.staff_id (counsellor or allotted specialist)',
    session_type        VARCHAR(20)  NOT NULL DEFAULT 'counselling' COMMENT 'counselling | regular',
    scheduled_date      DATE         NOT NULL,
    scheduled_time      TIME         NULL,
    status              VARCHAR(30)  NOT NULL DEFAULT 'scheduled' COMMENT 'scheduled | completed | cancelled | no_show',
    created_at          TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_registration (registration_id),
    INDEX idx_staff (staff_id),
    INDEX idx_session_type (session_type),
    INDEX idx_scheduled (scheduled_date, scheduled_time),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='All session allocations: counselling assignments and regular post-counselling appointments';

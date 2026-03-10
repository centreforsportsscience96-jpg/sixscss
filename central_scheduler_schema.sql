-- Central Scheduler / Live Calendar: appointments, resources, service types
-- Run once. Ensures unified calendar events with resource allocation and service mapping.

-- 1) Resources (equipment/rooms) to prevent double-booking
CREATE TABLE IF NOT EXISTS resources (
    id              INT          AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(80)  NOT NULL COMMENT 'Machine name, e.g. motion_capture_lab',
    display_label   VARCHAR(120) NOT NULL COMMENT 'e.g. Motion Capture Lab',
    department_id   INT          NULL DEFAULT NULL COMMENT 'Optional: restrict to department',
    UNIQUE KEY uk_name (name),
    KEY idx_dept (department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Service types (duration mapping: e.g. Physiotherapy 30 min, VIP 90 min)
CREATE TABLE IF NOT EXISTS service_types (
    id              INT          AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(80)  NOT NULL,
    display_label   VARCHAR(120) NOT NULL,
    duration_mins   INT          NOT NULL DEFAULT 30,
    department_id   INT          NULL DEFAULT NULL COMMENT 'Optional: link to department',
    KEY idx_dept (department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Appointments (unified calendar table)
CREATE TABLE IF NOT EXISTS appointments (
    id              INT          AUTO_INCREMENT PRIMARY KEY,
    registration_id INT          NOT NULL COMMENT 'Athlete',
    staff_id        INT          NOT NULL COMMENT 'Specialist',
    department_id   INT          NOT NULL,
    service_type    VARCHAR(100) NULL DEFAULT NULL COMMENT 'e.g. VO2 Max, Physiotherapy, Biomechanics Assessment',
    resource_id     INT          NULL DEFAULT NULL COMMENT 'Equipment/room – for conflict check',
    start_time      DATETIME     NOT NULL,
    end_time        DATETIME     NOT NULL,
    status          ENUM('Scheduled', 'Completed', 'Cancelled', 'No-Show') NOT NULL DEFAULT 'Scheduled',
    created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_staff (staff_id),
    KEY idx_department (department_id),
    KEY idx_registration (registration_id),
    KEY idx_resource (resource_id),
    KEY idx_start (start_time),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default resources
INSERT IGNORE INTO resources (name, display_label) VALUES
('motion_capture_lab', 'Motion Capture Lab'),
('biomechanics_lab', 'Biomechanics Lab'),
('physio_room_1', 'Physio Room 1'),
('physio_room_2', 'Physio Room 2'),
('snc_floor', 'S&C Floor'),
('psych_room', 'Psychology Room');

-- Seed default service types (duration in minutes)
INSERT IGNORE INTO service_types (name, display_label, duration_mins) VALUES
('physiotherapy', 'Physiotherapy', 30),
('physio_vip', 'Physiotherapy (VIP)', 90),
('vo2_max', 'VO2 Max', 45),
('biomechanics_assessment', 'Biomechanics Assessment', 60),
('snc_session', 'S&C Session', 60),
('psychology_session', 'Psychology Session', 45),
('counselling', 'Counselling', 30);

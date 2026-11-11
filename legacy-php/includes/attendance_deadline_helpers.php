<?php
require_once __DIR__ . '/db.php';
date_default_timezone_set('Asia/Kolkata');

function attendance_get_db_connection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if ($conn->connect_error) {
        return null;
    }
    $conn->query("SET time_zone = '+05:30'");
    return $conn;
}

function attendance_ensure_tables_exist($conn) {
    if (!$conn) return;
    
    // Ensure config table exists
    $conn->query("CREATE TABLE IF NOT EXISTS attendance_deadline_config (
        id INT AUTO_INCREMENT PRIMARY KEY,
        deadline_time TIME NOT NULL DEFAULT '09:30:00',
        restriction_enabled TINYINT(1) NOT NULL DEFAULT 0
    )");
    
    // Check if afternoon_deadline_time column exists in attendance_deadline_config
    $col_check = $conn->query("SHOW COLUMNS FROM attendance_deadline_config LIKE 'afternoon_deadline_time'");
    if (!$col_check || $col_check->num_rows === 0) {
        $conn->query("ALTER TABLE attendance_deadline_config ADD COLUMN afternoon_deadline_time TIME NOT NULL DEFAULT '14:00:00'");
    }
    
    // Seed default if empty
    $conn->query("INSERT INTO attendance_deadline_config (id, deadline_time, restriction_enabled, afternoon_deadline_time)
                  SELECT 1, '09:30:00', 0, '14:00:00'
                  FROM DUAL
                  WHERE NOT EXISTS (SELECT 1 FROM attendance_deadline_config WHERE id = 1)");
                  
    // Ensure approvals table exists
    $conn->query("CREATE TABLE IF NOT EXISTS specialist_attendance_approvals (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        approved_by INT NOT NULL,
        approved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_user_date (user_id, attendance_date)
    )");

    // Ensure afternoon shift users table exists
    $conn->query("CREATE TABLE IF NOT EXISTS specialist_afternoon_shift (
        user_id INT PRIMARY KEY
    )");

    // Ensure schedule table exists
    $conn->query("CREATE TABLE IF NOT EXISTS attendance_deadline_schedule (
        id INT AUTO_INCREMENT PRIMARY KEY,
        shift_type ENUM('morning', 'afternoon') NOT NULL,
        day_of_week VARCHAR(15) NULL,
        specific_date DATE NULL,
        deadline_time TIME NOT NULL,
        UNIQUE KEY unique_schedule (shift_type, day_of_week, specific_date)
    )");
}

function attendance_get_deadline_settings($conn) {
    attendance_ensure_tables_exist($conn);
    $res = $conn->query("SELECT deadline_time, restriction_enabled, afternoon_deadline_time FROM attendance_deadline_config WHERE id = 1");
    if ($res && $row = $res->fetch_assoc()) {
        return [
            'deadline_time' => $row['deadline_time'],
            'restriction_enabled' => (bool)$row['restriction_enabled'],
            'afternoon_deadline_time' => $row['afternoon_deadline_time']
        ];
    }
    return [
        'deadline_time' => '09:30:00',
        'restriction_enabled' => false,
        'afternoon_deadline_time' => '14:00:00'
    ];
}

function attendance_get_afternoon_shift_users($conn) {
    attendance_ensure_tables_exist($conn);
    $users = [];
    $res = $conn->query("SELECT user_id FROM specialist_afternoon_shift");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $users[] = (int)$row['user_id'];
        }
    }
    return $users;
}

function attendance_set_afternoon_shift_users($conn, $user_ids) {
    attendance_ensure_tables_exist($conn);
    // Clear existing
    $conn->query("DELETE FROM specialist_afternoon_shift");
    if (is_array($user_ids) && !empty($user_ids)) {
        $stmt = $conn->prepare("INSERT INTO specialist_afternoon_shift (user_id) VALUES (?)");
        if ($stmt) {
            foreach ($user_ids as $uid) {
                $uid = (int)$uid;
                if ($uid > 0) {
                    $stmt->bind_param("i", $uid);
                    $stmt->execute();
                }
            }
            $stmt->close();
        }
    }
}

function attendance_get_weekly_schedule($conn) {
    attendance_ensure_tables_exist($conn);
    $schedule = [
        'morning' => [],
        'afternoon' => []
    ];
    $res = $conn->query("SELECT shift_type, day_of_week, deadline_time FROM attendance_deadline_schedule WHERE day_of_week IS NOT NULL");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $schedule[$row['shift_type']][$row['day_of_week']] = $row['deadline_time'];
        }
    }
    return $schedule;
}

function attendance_set_weekly_schedule($conn, $schedules) {
    attendance_ensure_tables_exist($conn);
    if (!is_array($schedules)) return;
    foreach ($schedules as $shift => $days) {
        if ($shift !== 'morning' && $shift !== 'afternoon') continue;
        foreach ($days as $day => $time) {
            $day = trim($day);
            $time = trim($time);
            if ($time === '') {
                // Delete if time is empty (falls back to defaults)
                $stmt = $conn->prepare("DELETE FROM attendance_deadline_schedule WHERE shift_type = ? AND day_of_week = ? AND specific_date IS NULL");
                if ($stmt) {
                    $stmt->bind_param("ss", $shift, $day);
                    $stmt->execute();
                    $stmt->close();
                }
            } else {
                if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $time, $m)) {
                    $formatted_time = $m[1] . ':' . $m[2] . ':00';
                } else {
                    continue;
                }
                $stmt = $conn->prepare("INSERT INTO attendance_deadline_schedule (shift_type, day_of_week, specific_date, deadline_time) VALUES (?, ?, NULL, ?) ON DUPLICATE KEY UPDATE deadline_time = ?");
                if ($stmt) {
                    $stmt->bind_param("ssss", $shift, $day, $formatted_time, $formatted_time);
                    $stmt->execute();
                    $stmt->close();
                }
            }
        }
    }
}

function attendance_get_specialist_status($conn, $user_id, $date) {
    // 1. Check if checked in (specialist_attendance record exists)
    $stmt = $conn->prepare("SELECT start_type FROM specialist_attendance WHERE user_id = ? AND attendance_date = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("is", $user_id, $date);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $stmt->close();
            return 'Approved'; // checked in
        }
        $stmt->close();
    }
    
    // 2. Check if approved by IT Support
    $stmt = $conn->prepare("SELECT id FROM specialist_attendance_approvals WHERE user_id = ? AND attendance_date = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("is", $user_id, $date);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $stmt->close();
            return 'Approved'; // approved
        }
        $stmt->close();
    }
    
    // Check if Sunday or Holiday
    $isSunday = date('w', strtotime($date)) === '0';
    $isHoliday = false;
    
    require_once __DIR__ . '/national_holidays.php';
    $holidayLabel = national_holidays_resolve_label($conn, $date);
    if ($holidayLabel !== '') {
        $isHoliday = true;
    }
    
    if (!$isHoliday) {
        $hStmt = $conn->prepare("SELECT 1 FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
        if ($hStmt) {
            $hStmt->bind_param("s", $date);
            $hStmt->execute();
            $hRes = $hStmt->get_result();
            if ($hRes && $hRes->num_rows > 0) {
                $isHoliday = true;
            }
            $hStmt->close();
        }
    }
    
    if ($isSunday || $isHoliday) {
        return 'Pending';
    }
    
    // 3. Evaluate deadline settings
    $settings = attendance_get_deadline_settings($conn);
    if (!$settings['restriction_enabled']) {
        return 'Pending';
    }
    
    // Check if the user is in the afternoon shift
    $is_afternoon = false;
    $sh_stmt = $conn->prepare("SELECT 1 FROM specialist_afternoon_shift WHERE user_id = ? LIMIT 1");
    if ($sh_stmt) {
        $sh_stmt->bind_param("i", $user_id);
        $sh_stmt->execute();
        $sh_res = $sh_stmt->get_result();
        if ($sh_res && $sh_res->num_rows > 0) {
            $is_afternoon = true;
        }
        $sh_stmt->close();
    }
    
    $shift_type = $is_afternoon ? 'afternoon' : 'morning';
    $day_name = date('l', strtotime($date));
    $resolved_deadline = null;
    
    // 1. Check specific date override
    $stmt = $conn->prepare("SELECT deadline_time FROM attendance_deadline_schedule WHERE shift_type = ? AND specific_date = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ss", $shift_type, $date);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $row = $res->fetch_assoc()) {
            $resolved_deadline = $row['deadline_time'];
        }
        $stmt->close();
    }
    
    // 2. Check day-of-week override
    if (!$resolved_deadline) {
        $stmt = $conn->prepare("SELECT deadline_time FROM attendance_deadline_schedule WHERE shift_type = ? AND day_of_week = ? AND specific_date IS NULL LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("ss", $shift_type, $day_name);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $row = $res->fetch_assoc()) {
                $resolved_deadline = $row['deadline_time'];
            }
            $stmt->close();
        }
    }
    
    // 3. Fall back to configuration defaults
    if (!$resolved_deadline) {
        $resolved_deadline = ($shift_type === 'afternoon') ? $settings['afternoon_deadline_time'] : $settings['deadline_time'];
    }
    
    $currentTime = date('H:i:s');
    $currentDate = date('Y-m-d');
    
    // If the check date is in the past, or today after the deadline, it is Blocked
    if ($date < $currentDate) {
        return 'Blocked';
    } elseif ($date === $currentDate) {
        if ($currentTime > $resolved_deadline) {
            return 'Blocked';
        }
    }
    
    return 'Pending';
}

function attendance_is_super_admin_enabled($conn): bool {
    if (!$conn || $conn->connect_error) {
        return true;
    }
    attendance_ensure_tables_exist($conn);
    $conn->query("CREATE TABLE IF NOT EXISTS attendance_settings (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    $res = $conn->query("SELECT setting_value FROM attendance_settings WHERE setting_key = 'super_admin_as_staff' LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        return (int)$row['setting_value'] === 1;
    }
    return true; // Default enabled
}

function attendance_set_super_admin_enabled($conn, bool $enabled): bool {
    if (!$conn || $conn->connect_error) {
        return false;
    }
    attendance_is_super_admin_enabled($conn);
    $val = $enabled ? '1' : '0';
    $stmt = $conn->prepare("INSERT INTO attendance_settings (setting_key, setting_value) VALUES ('super_admin_as_staff', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    if ($stmt) {
        $stmt->bind_param("ss", $val, $val);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
    return false;
}


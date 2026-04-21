<?php

function biomech_ensure_tables(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS biomech_cases (
        id INT AUTO_INCREMENT PRIMARY KEY,
        athlete_id INT NOT NULL,
        specialist_id INT NOT NULL,
        tracking_interval_months INT NOT NULL DEFAULT 3,
        status ENUM('Testing', 'Analysis', 'Interpretation', 'Reporting', 'Completed') NOT NULL DEFAULT 'Testing',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_biomech_case_athlete (athlete_id),
        INDEX idx_biomech_case_specialist (specialist_id),
        INDEX idx_biomech_case_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_test_catalog (
        id INT AUTO_INCREMENT PRIMARY KEY,
        category VARCHAR(100) NOT NULL,
        test_name VARCHAR(180) NOT NULL,
        data_type ENUM('Single', 'Multiple Trials', 'File Upload') NOT NULL DEFAULT 'Single',
        UNIQUE KEY uq_biomech_test_name (category, test_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_session_data (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        test_catalog_id INT NOT NULL,
        trial_1_value VARCHAR(100) NULL,
        trial_2_value VARCHAR(100) NULL,
        trial_3_value VARCHAR(100) NULL,
        file_path VARCHAR(500) NULL,
        notes TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_case_test (case_id, test_catalog_id),
        INDEX idx_biomech_session_case (case_id),
        INDEX idx_biomech_session_test (test_catalog_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_case_analysis (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        analysis_json JSON NULL,
        interpretation_json JSON NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_biomech_analysis_case (case_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_reports (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        athlete_report_json JSON NULL,
        coach_report_json JSON NULL,
        tech_staff_report_json JSON NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_biomech_report_case (case_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_followup_flags (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        due_on DATE NOT NULL,
        flag_status ENUM('Pending', 'Due', 'Overdue', 'Dismissed') NOT NULL DEFAULT 'Pending',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_biomech_flag_case (case_id),
        INDEX idx_biomech_flag_due (due_on, flag_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_runner_assessments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        registration_id INT NOT NULL,
        specialist_id INT NOT NULL,
        recipient_email VARCHAR(255) NOT NULL,
        token VARCHAR(80) NOT NULL,
        status ENUM('Sent', 'Submitted', 'Expired') NOT NULL DEFAULT 'Sent',
        form_payload LONGTEXT NULL,
        sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        submitted_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_biomech_running_assessment_token (token),
        INDEX idx_biomech_running_assessment_case (case_id),
        INDEX idx_biomech_running_assessment_registration (registration_id),
        INDEX idx_biomech_running_assessment_specialist (specialist_id),
        INDEX idx_biomech_running_assessment_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $runner_tbl_ok = $conn->query("SHOW TABLES LIKE 'biomech_runner_assessments'");
    if ($runner_tbl_ok && $runner_tbl_ok->num_rows > 0) {
        $required_cols = [
            'case_id' => 'INT NOT NULL',
            'registration_id' => 'INT NOT NULL',
            'specialist_id' => 'INT NOT NULL',
            'recipient_email' => 'VARCHAR(255) NOT NULL',
            'token' => 'VARCHAR(80) NOT NULL',
            'status' => "ENUM('Sent', 'Submitted', 'Expired') NOT NULL DEFAULT 'Sent'",
            'form_payload' => 'LONGTEXT NULL',
            'sent_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'submitted_at' => 'DATETIME NULL',
            'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        ];
        foreach ($required_cols as $col_name => $col_def) {
            $col_check = $conn->query("SHOW COLUMNS FROM biomech_runner_assessments LIKE '$col_name'");
            if (!$col_check || $col_check->num_rows === 0) {
                @$conn->query("ALTER TABLE biomech_runner_assessments ADD COLUMN $col_name $col_def");
            }
        }

        $required_indexes = [
            'uq_biomech_running_assessment_token' => 'UNIQUE KEY uq_biomech_running_assessment_token (token)',
            'idx_biomech_running_assessment_case' => 'INDEX idx_biomech_running_assessment_case (case_id)',
            'idx_biomech_running_assessment_registration' => 'INDEX idx_biomech_running_assessment_registration (registration_id)',
            'idx_biomech_running_assessment_specialist' => 'INDEX idx_biomech_running_assessment_specialist (specialist_id)',
            'idx_biomech_running_assessment_status' => 'INDEX idx_biomech_running_assessment_status (status)',
        ];
        foreach ($required_indexes as $index_name => $index_def) {
            $idx_check = $conn->query("SHOW INDEX FROM biomech_runner_assessments WHERE Key_name = '$index_name'");
            if ($idx_check && $idx_check->num_rows === 0) {
                $conn->query("ALTER TABLE biomech_runner_assessments ADD $index_def");
            }
        }
    }
}

function biomech_seed_catalog(mysqli $conn): void
{
    $seed = [
        ['History', 'Injury and training history', 'Single'],
        ['Anthropometry', 'Height / Weight / Body composition', 'Single'],
        ['Posture', 'Static posture screen', 'File Upload'],
        ['Mobility', 'Joint mobility screen', 'Multiple Trials'],
        ['Balance', 'Single-leg balance test', 'Multiple Trials'],
        ['Power', 'Countermovement jump', 'Multiple Trials'],
        ['Power', 'Drop jump', 'Multiple Trials'],
        ['Power', 'Medicine ball throw', 'Multiple Trials'],
        ['Strength', 'Isometric mid-thigh pull', 'File Upload'],
        ['Strength', '1RM profile', 'Multiple Trials'],
        ['Speed', '10m sprint', 'Multiple Trials'],
        ['Speed', '30m sprint', 'Multiple Trials'],
        ['Agility', 'T-test', 'Multiple Trials'],
        ['Agility', 'Illinois agility test', 'Multiple Trials'],
        ['Endurance', 'Yo-Yo test', 'Multiple Trials'],
        ['Movement Analysis', 'Video-based movement analysis', 'File Upload'],
    ];
    $st = $conn->prepare("INSERT IGNORE INTO biomech_test_catalog (category, test_name, data_type) VALUES (?, ?, ?)");
    if (!$st) {
        return;
    }
    foreach ($seed as $row) {
        $cat = $row[0];
        $test = $row[1];
        $type = $row[2];
        $st->bind_param("sss", $cat, $test, $type);
        $st->execute();
    }
    $st->close();
}

function biomech_refresh_followup_flags(mysqli $conn): void
{
    $q = $conn->query("SELECT id, created_at, tracking_interval_months, status FROM biomech_cases WHERE status = 'Completed'");
    if (!$q) {
        return;
    }
    while ($r = $q->fetch_assoc()) {
        $case_id = (int)$r['id'];
        $created = strtotime((string)$r['created_at']);
        $interval = max(1, (int)$r['tracking_interval_months']);
        if (!$created) {
            continue;
        }
        $due_ts = strtotime('+' . $interval . ' months', $created);
        $today = strtotime(date('Y-m-d'));
        $days_left = (int)floor(($due_ts - $today) / 86400);
        $status = 'Pending';
        if ($days_left < 0) {
            $status = 'Overdue';
        } elseif ($days_left <= 7) {
            $status = 'Due';
        }
        $due_on = date('Y-m-d', $due_ts);
        $up = $conn->prepare("INSERT INTO biomech_followup_flags (case_id, due_on, flag_status) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE due_on = VALUES(due_on), flag_status = VALUES(flag_status)");
        if ($up) {
            $up->bind_param("iss", $case_id, $due_on, $status);
            $up->execute();
            $up->close();
        }
    }
}

function biomech_resolve_specialist(mysqli $conn, int $user_id): ?array
{
    $st = $conn->prepare("
        SELECT s.staff_id, s.full_name, COALESCE(d.name, s.department, '') AS dept_name
        FROM staff s
        INNER JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE u.id = ? AND u.role = 'Specialist'
        LIMIT 1
    ");
    if (!$st) {
        return null;
    }
    $st->bind_param("i", $user_id);
    $st->execute();
    $out = $st->get_result()->fetch_assoc();
    $st->close();
    return $out ?: null;
}


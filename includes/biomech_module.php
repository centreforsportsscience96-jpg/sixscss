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
        parameter_group VARCHAR(100) NULL,
        unit VARCHAR(40) NULL,
        aggregation ENUM('NONE','AVG','MAX','MIN') NOT NULL DEFAULT 'NONE',
        aggregation_method ENUM('mean','median','max','min','sum') NULL,
        trial_count TINYINT UNSIGNED NOT NULL DEFAULT 3,
        min_value DECIMAL(12,3) NULL,
        max_value DECIMAL(12,3) NULL,
        required TINYINT(1) NOT NULL DEFAULT 0,
        UNIQUE KEY uq_biomech_test_name (category, test_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_session_data (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        test_catalog_id INT NOT NULL,
        trial_1_value VARCHAR(100) NULL,
        trial_2_value VARCHAR(100) NULL,
        trial_3_value VARCHAR(100) NULL,
        trial_4_value VARCHAR(100) NULL,
        trial_5_value VARCHAR(100) NULL,
        trial_6_value VARCHAR(100) NULL,
        file_path VARCHAR(500) NULL,
        notes TEXT NULL,
        unit VARCHAR(40) NULL,
        aggregation ENUM('NONE','AVG','MAX','MIN') NOT NULL DEFAULT 'NONE',
        aggregation_method ENUM('mean','median','max','min','sum') NULL,
        trial_count TINYINT UNSIGNED NOT NULL DEFAULT 3,
        final_value VARCHAR(100) NULL,
        source_type ENUM('manual','external') NOT NULL DEFAULT 'manual',
        source_file_reference VARCHAR(500) NULL,
        structured_payload LONGTEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_case_test (case_id, test_catalog_id),
        INDEX idx_biomech_session_case (case_id),
        INDEX idx_biomech_session_test (test_catalog_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_assessment_values (
        id INT AUTO_INCREMENT PRIMARY KEY,
        assessment_id INT NOT NULL,
        category VARCHAR(100) NOT NULL,
        test_name VARCHAR(180) NOT NULL,
        parameter VARCHAR(180) NOT NULL,
        trial_number INT NULL,
        value VARCHAR(100) NULL,
        unit VARCHAR(40) NULL,
        final_value VARCHAR(100) NULL,
        aggregation_method ENUM('mean','median','max','min','sum') NULL,
        source_type ENUM('manual','external') NOT NULL DEFAULT 'manual',
        file_reference VARCHAR(500) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_biomech_assessment_value (assessment_id, test_name, parameter, trial_number),
        INDEX idx_biomech_assessment_case (assessment_id),
        INDEX idx_biomech_assessment_category (category)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_external_uploads (
        id INT AUTO_INCREMENT PRIMARY KEY,
        assessment_id INT NOT NULL,
        test_name VARCHAR(180) NOT NULL,
        file_path VARCHAR(500) NOT NULL,
        file_reference VARCHAR(500) NOT NULL,
        original_file_name VARCHAR(255) NULL,
        source_type VARCHAR(40) NOT NULL DEFAULT 'external_upload',
        uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_biomech_external_assessment_test (assessment_id, test_name),
        INDEX idx_biomech_external_assessment (assessment_id),
        INDEX idx_biomech_external_test (test_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_demographic_data (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        athlete_id INT NOT NULL,
        specialist_id INT NOT NULL,
        subcategory VARCHAR(100) NOT NULL,
        parameter_key VARCHAR(120) NOT NULL,
        parameter_name VARCHAR(180) NOT NULL,
        input_type ENUM('text','number','select','date','textarea') NOT NULL DEFAULT 'text',
        value TEXT NULL,
        structured_payload LONGTEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_biomech_demographic_parameter (case_id, parameter_key),
        INDEX idx_biomech_demographic_case (case_id),
        INDEX idx_biomech_demographic_athlete (athlete_id),
        INDEX idx_biomech_demographic_specialist (specialist_id),
        INDEX idx_biomech_demographic_subcategory (subcategory)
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
        form_type ENUM('running','demographic') NOT NULL DEFAULT 'running',
        recipient_email VARCHAR(255) NOT NULL,
        token VARCHAR(80) NOT NULL,
        status ENUM('Sent', 'Submitted', 'Expired', 'Invalidated') NOT NULL DEFAULT 'Sent',
        form_payload LONGTEXT NULL,
        sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        submitted_at DATETIME NULL,
        invalidated_at DATETIME NULL,
        invalidated_by INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_biomech_running_assessment_token (token),
        INDEX idx_biomech_running_assessment_case (case_id),
        INDEX idx_biomech_running_assessment_registration (registration_id),
        INDEX idx_biomech_running_assessment_specialist (specialist_id),
        INDEX idx_biomech_running_assessment_form_type (form_type),
        INDEX idx_biomech_running_assessment_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS biomech_benchmarks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        test_name VARCHAR(180) NOT NULL,
        category VARCHAR(100) NOT NULL,
        sub_category VARCHAR(120) NULL,
        min_age INT NULL,
        max_age INT NULL,
        gender ENUM('All','Male','Female') NOT NULL DEFAULT 'All',
        direction ENUM('higher_better','lower_better','within_range') NOT NULL DEFAULT 'higher_better',
        excellent_min DECIMAL(12,3) NULL,
        excellent_max DECIMAL(12,3) NULL,
        excellent_label VARCHAR(80) NULL,
        good_min DECIMAL(12,3) NULL,
        good_max DECIMAL(12,3) NULL,
        good_label VARCHAR(80) NULL,
        average_min DECIMAL(12,3) NULL,
        average_max DECIMAL(12,3) NULL,
        average_label VARCHAR(80) NULL,
        poor_label VARCHAR(80) NULL,
        interpretation_excellent TEXT NULL,
        interpretation_good TEXT NULL,
        interpretation_average TEXT NULL,
        interpretation_poor TEXT NULL,
        unit VARCHAR(40) NULL,
        reference_source VARCHAR(255) NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_biomech_benchmark_category (category),
        INDEX idx_biomech_benchmark_test (test_name),
        INDEX idx_biomech_benchmark_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    biomech_ensure_columns($conn, 'biomech_test_catalog', [
        'parameter_group' => 'VARCHAR(100) NULL',
        'unit' => 'VARCHAR(40) NULL',
        'aggregation' => "ENUM('NONE','AVG','MAX','MIN') NOT NULL DEFAULT 'NONE'",
        'aggregation_method' => "ENUM('mean','median','max','min','sum') NULL",
        'trial_count' => 'TINYINT UNSIGNED NOT NULL DEFAULT 3',
        'min_value' => 'DECIMAL(12,3) NULL',
        'max_value' => 'DECIMAL(12,3) NULL',
        'required' => 'TINYINT(1) NOT NULL DEFAULT 0',
    ]);
    biomech_ensure_columns($conn, 'biomech_session_data', [
        'unit' => 'VARCHAR(40) NULL',
        'aggregation' => "ENUM('NONE','AVG','MAX','MIN') NOT NULL DEFAULT 'NONE'",
        'aggregation_method' => "ENUM('mean','median','max','min','sum') NULL",
        'trial_count' => 'TINYINT UNSIGNED NOT NULL DEFAULT 3',
        'trial_4_value' => 'VARCHAR(100) NULL',
        'trial_5_value' => 'VARCHAR(100) NULL',
        'trial_6_value' => 'VARCHAR(100) NULL',
        'final_value' => 'VARCHAR(100) NULL',
        'source_type' => "ENUM('manual','external') NOT NULL DEFAULT 'manual'",
        'source_file_reference' => 'VARCHAR(500) NULL',
        'structured_payload' => 'LONGTEXT NULL',
    ]);
    biomech_ensure_columns($conn, 'biomech_assessment_values', [
        'aggregation_method' => "ENUM('mean','median','max','min','sum') NULL",
    ]);
    biomech_ensure_columns($conn, 'biomech_external_uploads', [
        'assessment_id' => 'INT NOT NULL',
        'test_name' => 'VARCHAR(180) NOT NULL',
        'file_path' => 'VARCHAR(500) NOT NULL',
        'file_reference' => 'VARCHAR(500) NOT NULL',
        'original_file_name' => 'VARCHAR(255) NULL',
        'source_type' => "VARCHAR(40) NOT NULL DEFAULT 'external_upload'",
        'uploaded_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        'updated_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
    ]);
    biomech_ensure_columns($conn, 'biomech_demographic_data', [
        'case_id' => 'INT NOT NULL',
        'athlete_id' => 'INT NOT NULL',
        'specialist_id' => 'INT NOT NULL',
        'subcategory' => 'VARCHAR(100) NOT NULL',
        'parameter_key' => 'VARCHAR(120) NOT NULL',
        'parameter_name' => 'VARCHAR(180) NOT NULL',
        'input_type' => "ENUM('text','number','select','date','textarea') NOT NULL DEFAULT 'text'",
        'value' => 'TEXT NULL',
        'structured_payload' => 'LONGTEXT NULL',
        'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        'updated_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
    ]);
    biomech_ensure_columns($conn, 'biomech_runner_assessments', [
        'case_id' => 'INT NOT NULL',
        'registration_id' => 'INT NOT NULL',
        'specialist_id' => 'INT NOT NULL',
        'form_type' => "ENUM('running','demographic') NOT NULL DEFAULT 'running'",
        'recipient_email' => 'VARCHAR(255) NOT NULL',
        'token' => 'VARCHAR(80) NOT NULL',
        'status' => "ENUM('Sent', 'Submitted', 'Expired', 'Invalidated') NOT NULL DEFAULT 'Sent'",
        'form_payload' => 'LONGTEXT NULL',
        'sent_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        'submitted_at' => 'DATETIME NULL',
        'invalidated_at' => 'DATETIME NULL',
        'invalidated_by' => 'INT NULL',
        'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        'updated_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
    ]);
    @$conn->query("ALTER TABLE biomech_runner_assessments MODIFY status ENUM('Sent', 'Submitted', 'Expired', 'Invalidated') NOT NULL DEFAULT 'Sent'");
    biomech_ensure_columns($conn, 'biomech_benchmarks', [
        'test_name' => 'VARCHAR(180) NOT NULL',
        'category' => 'VARCHAR(100) NOT NULL',
        'sub_category' => 'VARCHAR(120) NULL',
        'min_age' => 'INT NULL',
        'max_age' => 'INT NULL',
        'gender' => "ENUM('All','Male','Female') NOT NULL DEFAULT 'All'",
        'direction' => "ENUM('higher_better','lower_better','within_range') NOT NULL DEFAULT 'higher_better'",
        'excellent_min' => 'DECIMAL(12,3) NULL',
        'excellent_max' => 'DECIMAL(12,3) NULL',
        'excellent_label' => 'VARCHAR(80) NULL',
        'good_min' => 'DECIMAL(12,3) NULL',
        'good_max' => 'DECIMAL(12,3) NULL',
        'good_label' => 'VARCHAR(80) NULL',
        'average_min' => 'DECIMAL(12,3) NULL',
        'average_max' => 'DECIMAL(12,3) NULL',
        'average_label' => 'VARCHAR(80) NULL',
        'poor_label' => 'VARCHAR(80) NULL',
        'interpretation_excellent' => 'TEXT NULL',
        'interpretation_good' => 'TEXT NULL',
        'interpretation_average' => 'TEXT NULL',
        'interpretation_poor' => 'TEXT NULL',
        'unit' => 'VARCHAR(40) NULL',
        'reference_source' => 'VARCHAR(255) NULL',
        'is_active' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        'updated_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
    ]);

    foreach (['biomech_test_catalog', 'biomech_session_data', 'biomech_assessment_values'] as $table) {
        $safe_table = preg_replace('/[^A-Za-z0-9_]/', '', $table);
        @$conn->query("ALTER TABLE $safe_table MODIFY aggregation_method ENUM('mean','median','max','min','sum') NULL");
    }

    $required_indexes = [
        'uq_biomech_running_assessment_token' => 'UNIQUE KEY uq_biomech_running_assessment_token (token)',
        'idx_biomech_running_assessment_case' => 'INDEX idx_biomech_running_assessment_case (case_id)',
        'idx_biomech_running_assessment_registration' => 'INDEX idx_biomech_running_assessment_registration (registration_id)',
        'idx_biomech_running_assessment_specialist' => 'INDEX idx_biomech_running_assessment_specialist (specialist_id)',
        'idx_biomech_running_assessment_form_type' => 'INDEX idx_biomech_running_assessment_form_type (form_type)',
        'idx_biomech_running_assessment_status' => 'INDEX idx_biomech_running_assessment_status (status)',
    ];
    foreach ($required_indexes as $index_name => $index_def) {
        $idx_check = $conn->query("SHOW INDEX FROM biomech_runner_assessments WHERE Key_name = '$index_name'");
        if ($idx_check && $idx_check->num_rows === 0) {
            @$conn->query("ALTER TABLE biomech_runner_assessments ADD $index_def");
        }
    }

    // Older live DBs may predate invalidated_* columns; silent ALTER failures left SELECTs crashing.
    biomech_ensure_runner_assessments_invalidation_columns($conn);
}

function biomech_ensure_columns(mysqli $conn, string $table, array $columns): void
{
    foreach ($columns as $col_name => $col_def) {
        $safe_table = preg_replace('/[^A-Za-z0-9_]/', '', $table);
        $safe_col = preg_replace('/[^A-Za-z0-9_]/', '', $col_name);
        $col_check = $conn->query("SHOW COLUMNS FROM `$safe_table` LIKE '" . $conn->real_escape_string($safe_col) . "'");
        if (!$col_check || $col_check->num_rows === 0) {
            $sql = "ALTER TABLE `$safe_table` ADD COLUMN `$safe_col` $col_def";
            try {
                $conn->query($sql);
            } catch (\Throwable $e) {
                @$conn->query($sql);
            }
        }
    }
}

/**
 * Ensures biomech_runner_assessments has invalidated_at / invalidated_by (required by biomech_testing.php).
 * Re-runs safely; tolerates failed ALTERs where privileges are missing.
 */
function biomech_ensure_runner_assessments_invalidation_columns(mysqli $conn): void
{
    $tRes = $conn->query("SHOW TABLES LIKE 'biomech_runner_assessments'");
    if (!$tRes || $tRes->num_rows === 0) {
        return;
    }
    $table = 'biomech_runner_assessments';
    foreach ([
        'invalidated_at' => 'DATETIME NULL',
        'invalidated_by' => 'INT NULL',
    ] as $col => $def) {
        $safeCol = preg_replace('/[^A-Za-z0-9_]/', '', $col);
        if ($safeCol === '') {
            continue;
        }
        $chk = $conn->query("SHOW COLUMNS FROM `$table` LIKE '" . $conn->real_escape_string($safeCol) . "'");
        if ($chk && $chk->num_rows > 0) {
            continue;
        }
        $variants = [
            "ALTER TABLE `$table` ADD COLUMN `$safeCol` $def AFTER submitted_at",
            "ALTER TABLE `$table` ADD COLUMN `$safeCol` $def AFTER sent_at",
            "ALTER TABLE `$table` ADD COLUMN `$safeCol` $def",
        ];
        foreach ($variants as $sql) {
            try {
                if ($conn->query($sql)) {
                    break;
                }
            } catch (\Throwable $e) {
                try {
                    @$conn->query($sql);
                } catch (\Throwable $e2) {
                    // leave missing; page may still 500 until DBA runs ALTER
                }
            }
        }
    }
}

function biomech_seed_catalog(mysqli $conn): void
{
    $seed = biomech_catalog_seed_rows();
    $st = $conn->prepare("INSERT INTO biomech_test_catalog (category, test_name, data_type, parameter_group, unit, aggregation, aggregation_method, trial_count, min_value, max_value, required) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE data_type=VALUES(data_type), parameter_group=VALUES(parameter_group), unit=VALUES(unit), aggregation=VALUES(aggregation), aggregation_method=VALUES(aggregation_method), trial_count=VALUES(trial_count), min_value=VALUES(min_value), max_value=VALUES(max_value), required=VALUES(required)");
    if (!$st) {
        return;
    }
    $existing_body_fat = $conn->query("SELECT 1 FROM biomech_test_catalog WHERE category='Anthropometry' AND test_name='Body Fat %' LIMIT 1");
    if ($existing_body_fat && $existing_body_fat->num_rows === 0) {
        @$conn->query("UPDATE biomech_test_catalog SET test_name='Body Fat %' WHERE category='Anthropometry' AND test_name='Body fat'");
    } else {
        @$conn->query("DELETE FROM biomech_test_catalog WHERE category='Anthropometry' AND test_name='Body fat'");
    }
    @$conn->query("DELETE FROM biomech_test_catalog WHERE category='Anthropometry' AND test_name IN ('Height / Weight / Body composition', 'Height / Weight / Body Composition', 'Height/Weight/Body composition', 'Height/Weight/Body Composition')");

    foreach ($seed as $row) {
        [$cat, $test, $type, $group, $unit, $aggregation, $min, $max, $required] = $row;
        $required = (int)$required;
        $aggregation_method = biomech_default_aggregation_method($cat, $group, $aggregation);
        $trial_count = ($type === 'Multiple Trials') ? 3 : 1;
        $st->bind_param("sssssssiddi", $cat, $test, $type, $group, $unit, $aggregation, $aggregation_method, $trial_count, $min, $max, $required);
        $st->execute();
    }
    $st->close();

    $fpi = $conn->prepare("INSERT INTO biomech_test_catalog (category, test_name, data_type, parameter_group, unit, aggregation, aggregation_method, trial_count, min_value, max_value, required) VALUES ('Posture', 'Foot Posture Index (FPI-6)', 'Multiple Trials', 'Foot Mechanics', 'score', 'NONE', 'sum', 6, -2.000, 2.000, 0) ON DUPLICATE KEY UPDATE data_type=VALUES(data_type), parameter_group=VALUES(parameter_group), unit=VALUES(unit), aggregation=VALUES(aggregation), aggregation_method=VALUES(aggregation_method), trial_count=VALUES(trial_count), min_value=VALUES(min_value), max_value=VALUES(max_value), required=VALUES(required)");
    if ($fpi) {
        $fpi->execute();
        $fpi->close();
    }
}

function biomech_catalog_seed_rows(): array
{
    $rows = [
        ['History & Demographics', 'Name', 'Single', 'Profile', '', 'NONE', null, null, 1],
        ['History & Demographics', 'Age / DOB', 'Single', 'Profile', '', 'NONE', null, null, 1],
        ['History & Demographics', 'Gender', 'Single', 'Profile', '', 'NONE', null, null, 1],
        ['History & Demographics', 'Sport', 'Single', 'Profile', '', 'NONE', null, null, 1],
        ['History & Demographics', 'Event', 'Single', 'Profile', '', 'NONE', null, null, 0],
        ['History & Demographics', 'Dominant Hand', 'Single', 'Profile', '', 'NONE', null, null, 0],
        ['History & Demographics', 'Dominant Leg', 'Single', 'Profile', '', 'NONE', null, null, 0],
        ['History & Demographics', 'Date of Assessment', 'Single', 'Profile', '', 'NONE', null, null, 1],
        ['History & Demographics', 'Training Season', 'Single', 'Training', '', 'NONE', null, null, 0],
        ['History & Demographics', 'Training Frequency', 'Single', 'Training', 'sessions/week', 'NONE', 0, 21, 0],
        ['History & Demographics', 'Training Volume', 'Single', 'Training', 'hours/week', 'NONE', 0, 80, 0],
        ['History & Demographics', 'Training Intensity (RPE)', 'Single', 'Training', 'RPE', 'NONE', 0, 10, 0],
        ['History & Demographics', 'Training Type', 'Single', 'Training', '', 'NONE', null, null, 0],
        ['History & Demographics', 'Injury History', 'Single', 'Medical', '', 'NONE', null, null, 0],
        ['Anthropometry', 'Height', 'Single', 'Anthropometry', 'cm', 'NONE', 40, 260, 1],
        ['Anthropometry', 'Weight', 'Single', 'Anthropometry', 'kg', 'NONE', 10, 250, 1],
        ['Anthropometry', 'BMI', 'Single', 'Anthropometry', 'kg/m2', 'NONE', 10, 60, 0],
        ['Anthropometry', 'Body Fat %', 'Single', 'Anthropometry', '%', 'NONE', 1, 70, 0],
        ['Anthropometry', 'Body Water %', 'Single', 'Anthropometry', '%', 'NONE', 20, 80, 0],
        ['Anthropometry', 'Bone Mass', 'Single', 'Anthropometry', 'kg', 'NONE', 0, 20, 0],
        ['Anthropometry', 'Arm length', 'Single', 'Anthropometry', 'cm', 'NONE', 10, 120, 0],
        ['Anthropometry', 'Forearm length', 'Single', 'Anthropometry', 'cm', 'NONE', 5, 80, 0],
        ['Anthropometry', 'Hand length', 'Single', 'Anthropometry', 'cm', 'NONE', 5, 35, 0],
        ['Anthropometry', 'Hand span', 'Single', 'Anthropometry', 'cm', 'NONE', 5, 40, 0],
        ['Anthropometry', 'Shoulder width', 'Single', 'Anthropometry', 'cm', 'NONE', 15, 80, 0],
        ['Anthropometry', 'Hip width', 'Single', 'Anthropometry', 'cm', 'NONE', 15, 80, 0],
        ['Anthropometry', 'Foot length', 'Single', 'Anthropometry', 'cm', 'NONE', 5, 45, 0],
        ['Anthropometry', 'Tibia length', 'Single', 'Anthropometry', 'cm', 'NONE', 10, 80, 0],
        ['Posture', 'Head tilt', 'Single', 'Front View', '', 'NONE', null, null, 0],
        ['Posture', 'Shoulder level', 'Single', 'Front View', '', 'NONE', null, null, 0],
        ['Posture', 'Arm to trunk distance', 'Single', 'Front View', '', 'NONE', null, null, 0],
        ['Posture', 'Tibial rotation', 'Single', 'Front View', '', 'NONE', null, null, 0],
        ['Posture', 'Scapula level', 'Single', 'Back View', '', 'NONE', null, null, 0],
        ['Posture', 'Foot posture', 'Single', 'Back View', '', 'NONE', null, null, 0],
        ['Posture', 'Cervical posture', 'Single', 'Side View', '', 'NONE', null, null, 0],
        ['Posture', 'Thoracic posture', 'Single', 'Side View', '', 'NONE', null, null, 0],
        ['Posture', 'Lumbar posture', 'Single', 'Side View', '', 'NONE', null, null, 0],
        ['Posture', 'Knee posture', 'Single', 'Side View', '', 'NONE', null, null, 0],
    ];

    $rows = array_merge($rows, [
        ['Mobility & Flexibility', 'Overhead mobility', 'Multiple Trials', 'Shoulder', '', 'AVG', null, null, 0],
        ['Mobility & Flexibility', "Apley's test", 'Multiple Trials', 'Shoulder', '', 'AVG', null, null, 0],
        ['Mobility & Flexibility', 'Internal rotation', 'Multiple Trials', 'Shoulder', 'deg', 'AVG', 0, 180, 0],
        ['Mobility & Flexibility', 'External rotation', 'Multiple Trials', 'Shoulder', 'deg', 'AVG', 0, 180, 0],
        ['Mobility & Flexibility', 'Spinal flexion', 'Multiple Trials', 'Spine', 'deg', 'AVG', 0, 180, 0],
        ['Mobility & Flexibility', 'Spinal extension', 'Multiple Trials', 'Spine', 'deg', 'AVG', 0, 120, 0],
        ['Mobility & Flexibility', 'Thoracic flexion', 'Multiple Trials', 'Spine', 'deg', 'AVG', 0, 120, 0],
        ['Mobility & Flexibility', 'Thoracic extension', 'Multiple Trials', 'Spine', 'deg', 'AVG', 0, 120, 0],
        ['Mobility & Flexibility', 'Thoracic rotation', 'Multiple Trials', 'Spine', 'deg', 'AVG', 0, 120, 0],
        ['Mobility & Flexibility', 'Sit and reach', 'Multiple Trials', 'Lower Limb', 'cm', 'MAX', -50, 80, 0],
        ['Mobility & Flexibility', 'Knee to wall', 'Multiple Trials', 'Lower Limb', 'cm', 'AVG', 0, 30, 0],
        ['Mobility & Flexibility', 'Ankle dorsiflexion', 'Multiple Trials', 'Lower Limb', 'deg', 'AVG', 0, 80, 0],
        ['Mobility & Flexibility', 'Ankle plantarflexion', 'Multiple Trials', 'Lower Limb', 'deg', 'AVG', 0, 90, 0],
        ['Mobility & Flexibility', 'Popliteal angle', 'Multiple Trials', 'Lower Limb', 'deg', 'AVG', 0, 180, 0],
        ['Mobility & Flexibility', 'Hip internal rotation', 'Multiple Trials', 'Lower Limb', 'deg', 'AVG', 0, 90, 0],
        ['Mobility & Flexibility', 'Hip external rotation', 'Multiple Trials', 'Lower Limb', 'deg', 'AVG', 0, 90, 0],
        ['Balance', 'Single leg balance test (force plate)', 'Multiple Trials', 'Balance', 'sec', 'AVG', 0, 600, 0],
        ['Balance', 'Y balance test', 'Multiple Trials', 'Balance', 'cm', 'AVG', 0, 200, 0],
        ['Balance', 'Star excursion balance test', 'Multiple Trials', 'Balance', 'cm', 'AVG', 0, 200, 0],
    ]);

    foreach (['Countermovement jump', 'Squat jump', 'Drop jump', 'Single leg CMJ', 'Single leg squat jump', 'Single leg drop jump'] as $name) {
        $rows[] = ['Power', $name, 'Multiple Trials', 'Lower Body', 'cm', 'MAX', 0, 150, 0];
    }
    foreach (['Broad jump', 'Single leg broad jump', 'Crossover jump', 'Triple jump'] as $name) {
        $rows[] = ['Power', $name, 'Multiple Trials', 'Lower Body', 'cm', 'MAX', 0, 1200, 0];
    }
    foreach (['Med ball throw', 'Rotational med ball throw', 'Overhead med ball throw'] as $name) {
        $rows[] = ['Power', $name, 'Multiple Trials', 'Upper Body', 'm', 'MAX', 0, 30, 0];
    }
    foreach (['Deadlift', 'Squat', 'Bench press', 'Overhead press', 'Dumbbell row', 'Grip strength'] as $name) {
        $rows[] = ['Strength', $name, 'Multiple Trials', '1RM', 'kg', 'MAX', 0, 500, 0];
    }
    foreach (['Plank', 'Side plank', 'Flexor endurance', 'Biering-Sorensen'] as $name) {
        $rows[] = ['Strength', $name, 'Multiple Trials', 'Core', 'sec', 'AVG', 0, 900, 0];
    }
    foreach (['Ankle', 'Knee', 'Hip', 'Trunk', 'Shoulder'] as $name) {
        $rows[] = ['Strength', $name . ' dynamometer', 'Multiple Trials', 'Dynamometer', 'N', 'AVG', 0, 5000, 0];
    }
    foreach (['Knee flexors', 'Knee extensors'] as $name) {
        $rows[] = ['Strength', $name, 'Multiple Trials', 'Isokinetic', 'Nm', 'AVG', 0, 1000, 0];
    }
    foreach (['10m sprint', '20m sprint', '30m sprint', '30m fly', '50m sprint'] as $name) {
        $rows[] = ['Speed', $name, 'Multiple Trials', 'Speed', 'sec', 'MIN', 0, 90, 0];
    }
    foreach (['T-test', 'Illinois test', '5-0-5 test'] as $name) {
        $rows[] = ['Agility', $name, 'Multiple Trials', 'Agility', 'sec', 'MIN', 0, 180, 0];
    }
    $rows = array_merge($rows, [
        ['Endurance', '400m', 'Multiple Trials', 'Single Value / Best', 'sec', 'MIN', 0, 900, 0],
        ['Endurance', '800m', 'Multiple Trials', 'Single Value / Best', 'sec', 'MIN', 0, 1800, 0],
        ['Endurance', 'Yo-Yo test', 'Multiple Trials', 'Single Value / Best', 'm', 'MAX', 0, 6000, 0],
        ['Endurance', 'Cooper test', 'Multiple Trials', 'Single Value / Best', 'm', 'MAX', 0, 6000, 0],
        ['Endurance', 'RAST', 'Multiple Trials', 'Single Value / Best', 'W', 'MAX', 0, 3000, 0],
        ['Endurance', 'Pushups', 'Single', 'Muscular Endurance', 'count', 'NONE', 0, 300, 0],
        ['Endurance', 'Pullups', 'Single', 'Muscular Endurance', 'count', 'NONE', 0, 150, 0],
        ['Endurance', 'Crunches', 'Single', 'Muscular Endurance', 'count', 'NONE', 0, 500, 0],
        ['Endurance', 'Squats', 'Single', 'Muscular Endurance', 'count', 'NONE', 0, 500, 0],
        ['Movement Analysis', 'Video / observational inputs', 'File Upload', 'Movement', '', 'NONE', null, null, 0],
        ['Movement Analysis', 'File upload + notes', 'File Upload', 'Movement', '', 'NONE', null, null, 0],
    ]);

    return $rows;
}

function biomech_default_aggregation_method(string $category, string $group = '', string $legacy_aggregation = ''): string
{
    $category_l = strtolower(trim($category));
    $group_l = strtolower(trim($group));
    $legacy_l = strtolower(trim($legacy_aggregation));

    if ($category_l === 'speed' || $category_l === 'agility') {
        return 'min';
    }
    if ($category_l === 'power') {
        return 'max';
    }
    if ($category_l === 'strength') {
        if (strpos($group_l, 'medical') !== false || strpos($group_l, 'rehab') !== false) {
            return 'mean';
        }
        return 'max';
    }
    if ($category_l === 'balance') {
        return 'mean';
    }
    if ($category_l === 'mobility & flexibility' || strpos($category_l, 'mobility') !== false) {
        return $legacy_l === 'max' ? 'max' : 'mean';
    }
    if (strpos($category_l, 'medical') !== false || strpos($category_l, 'rehab') !== false) {
        return 'mean';
    }
    if ($legacy_l === 'avg') {
        return 'mean';
    }
    if (in_array($legacy_l, ['mean', 'median', 'max', 'min', 'sum'], true)) {
        return $legacy_l;
    }
    return 'mean';
}

function biomech_calculate_final_value(array $values, string $aggregation): string
{
    $numbers = [];
    foreach ($values as $value) {
        $value = trim((string)$value);
        if ($value !== '' && is_numeric($value)) {
            $numbers[] = (float)$value;
        }
    }
    if (empty($numbers)) {
        foreach ($values as $value) {
            $value = trim((string)$value);
            if ($value !== '') {
                return $value;
            }
        }
        return '';
    }
    $aggregation_l = strtolower(trim($aggregation));
    sort($numbers);
    if ($aggregation_l === 'avg' || $aggregation_l === 'mean') {
        $result = array_sum($numbers) / count($numbers);
    } elseif ($aggregation_l === 'median') {
        $mid = (int)floor(count($numbers) / 2);
        $result = (count($numbers) % 2) ? $numbers[$mid] : (($numbers[$mid - 1] + $numbers[$mid]) / 2);
    } elseif ($aggregation_l === 'max') {
        $result = max($numbers);
    } elseif ($aggregation_l === 'min') {
        $result = min($numbers);
    } elseif ($aggregation_l === 'sum') {
        $result = array_sum($numbers);
    } else {
        $result = $numbers[0];
    }
    return rtrim(rtrim(number_format($result, 3, '.', ''), '0'), '.');
}

function biomech_replace_assessment_values(mysqli $conn, int $case_id, array $catalog_row, array $trials, string $final_value, string $source_type, string $file_reference, string $aggregation_method = ''): void
{
    $test_name = (string)$catalog_row['test_name'];
    $del = $conn->prepare("DELETE FROM biomech_assessment_values WHERE assessment_id = ? AND test_name = ?");
    if ($del) {
        $del->bind_param("is", $case_id, $test_name);
        $del->execute();
        $del->close();
    }

    $ins = $conn->prepare("INSERT INTO biomech_assessment_values (assessment_id, category, test_name, parameter, trial_number, value, unit, final_value, aggregation_method, source_type, file_reference) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$ins) {
        return;
    }
    $category = (string)$catalog_row['category'];
    $parameter = $test_name;
    $unit = (string)($catalog_row['unit'] ?? '');
    if ($aggregation_method === '') {
        $aggregation_method = (string)($catalog_row['aggregation_method'] ?? biomech_default_aggregation_method($category, (string)($catalog_row['parameter_group'] ?? ''), (string)($catalog_row['aggregation'] ?? '')));
    }
    foreach ($trials as $idx => $value) {
        $value = trim((string)$value);
        if ($value === '') {
            continue;
        }
        $trial_number = ((string)$catalog_row['data_type'] === 'Multiple Trials') ? ((int)$idx + 1) : null;
        $ins->bind_param("isssissssss", $case_id, $category, $test_name, $parameter, $trial_number, $value, $unit, $final_value, $aggregation_method, $source_type, $file_reference);
        $ins->execute();
    }
    $ins->close();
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

/**
 * Fetch one associative row from a statement without requiring mysqlnd.
 * mysqli_stmt::get_result() exists in some builds but returns false when mysqlnd is absent.
 */
function biomech_mysqli_stmt_fetch_assoc(mysqli_stmt $stmt): ?array
{
    if (method_exists($stmt, 'get_result')) {
        $res = @$stmt->get_result();
        if ($res instanceof mysqli_result) {
            $row = $res->fetch_assoc();
            return $row ?: null;
        }
    }

    $meta = $stmt->result_metadata();
    if (!$meta) {
        return null;
    }
    $row = [];
    $bind = [];
    while ($field = $meta->fetch_field()) {
        $row[$field->name] = null;
        $bind[] = &$row[$field->name];
    }
    $meta->free();
    if (!empty($bind)) {
        @call_user_func_array([$stmt, 'bind_result'], $bind);
    }
    @$stmt->store_result();
    if (!$stmt->fetch()) {
        return null;
    }
    $out = [];
    foreach ($row as $k => $v) {
        $out[$k] = $v;
    }
    return $out;
}

function biomech_resolve_specialist(mysqli $conn, int $user_id): ?array
{
    try {
        $st = $conn->prepare("
        SELECT s.staff_id, s.full_name, COALESCE(d.name, s.department, '') AS dept_name
        FROM staff s
        INNER JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE u.id = ? AND u.role = 'Specialist'
        LIMIT 1
    ");
    } catch (\Throwable $e) {
        return null;
    }
    if (!$st) {
        return null;
    }
    $st->bind_param("i", $user_id);
    try {
        $st->execute();
    } catch (\Throwable $e) {
        $st->close();
        return null;
    }
    $out = biomech_mysqli_stmt_fetch_assoc($st);
    $st->close();
    return $out ?: null;
}

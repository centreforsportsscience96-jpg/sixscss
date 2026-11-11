<?php
/**
 * Helper for internship batch period and holiday-aware working days.
 * Uses 24-day period from batch MIN(reg_date); Sundays + internship_holidays = holidays.
 * For batch-link batches (001/MM/YY), program start is from batch_start_dates when set.
 */

/**
 * Get the effective program start date for an intern (day 1 of 24).
 * For batch-link batches (batch_code like 001/MM/YY), uses batch_start_dates if set; else reg_date.
 * @param mysqli $conn
 * @param string|null $batch_code e.g. 001/03/26 or 01/ABC/03/26
 * @param string $reg_date Y-m-d
 * @return string Y-m-d
 */
function get_intern_program_start_date($conn, $batch_code, $reg_date) {
    if (empty($batch_code) || strlen($batch_code) !== 9 || substr_count($batch_code, '/') !== 2) {
        return $reg_date;
    }
    $stmt = $conn->prepare("SELECT start_date FROM batch_start_dates WHERE batch_code = ? LIMIT 1");
    if (!$stmt) return $reg_date;
    $stmt->bind_param("s", $batch_code);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if ($row && !empty($row['start_date'])) {
        return $row['start_date'];
    }
    return $reg_date;
}

/**
 * Returns per-batch: period_start, period_end, holiday_dates (array), total_working_days.
 * @param mysqli $conn
 * @return array [ batch_number => ['period_start'=>'Y-m-d', 'period_end'=>'Y-m-d', 'holiday_dates'=>[], 'total_working_days'=>int], ... ]
 */
function get_batch_holiday_info($conn) {
    $info = [];
    $batches = [];
    $br = $conn->query("SELECT DISTINCT batch_number FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND batch_number IS NOT NULL AND batch_number > 0 ORDER BY batch_number");
    if (!$br || $br->num_rows === 0) return $info;
    while ($b = $br->fetch_assoc()) $batches[] = (int)$b['batch_number'];

    foreach ($batches as $batch_number) {
        $min_r = $conn->prepare("SELECT MIN(reg_date) AS period_start FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND batch_number = ?");
        $min_r->bind_param("i", $batch_number);
        $min_r->execute();
        $mr = $min_r->get_result()->fetch_assoc();
        $min_r->close();
        if (!$mr || empty($mr['period_start'])) continue;
        $period_start = $mr['period_start'];
        $period_end = date('Y-m-d', strtotime($period_start . ' +23 days'));
        $sundays = [];
        $start_ts = strtotime($period_start);
        $end_ts = strtotime($period_end);
        for ($t = $start_ts; $t <= $end_ts; $t += 86400) {
            if ((int)date('w', $t) === 0) $sundays[] = date('Y-m-d', $t);
        }
        $custom = [];
        $table_exists = $conn->query("SHOW TABLES LIKE 'internship_holidays'")->num_rows > 0;
        if ($table_exists) {
            $cust = $conn->prepare("SELECT holiday_date FROM internship_holidays WHERE batch_number = ? ORDER BY holiday_date");
            $cust->bind_param("i", $batch_number);
            $cust->execute();
            $cr = $cust->get_result();
            while ($row = $cr->fetch_assoc()) $custom[] = $row['holiday_date'];
            $cust->close();
        }
        $holiday_dates = array_values(array_unique(array_merge($sundays, $custom)));
        sort($holiday_dates);
        $total_working_days = 24 - count($holiday_dates);
        $info[$batch_number] = [
            'period_start' => $period_start,
            'period_end' => $period_end,
            'holiday_dates' => $holiday_dates,
            'total_working_days' => max(1, $total_working_days),
        ];
    }
    return $info;
}

/**
 * Count working days from reg_date up to and including end_date (use min(today, period_end) as end_date).
 * @param string $reg_date Y-m-d
 * @param string $period_end Y-m-d
 * @param array $holiday_dates list of Y-m-d
 * @return int
 */
function get_working_days_elapsed($reg_date, $period_end, $holiday_dates) {
    $today = date('Y-m-d');
    $end = $period_end;
    if ($today < $end) $end = $today;
    if ($reg_date > $end) return 0;
    $set = array_flip($holiday_dates);
    $count = 0;
    $t = strtotime($reg_date);
    $end_ts = strtotime($end);
    while ($t <= $end_ts) {
        $d = date('Y-m-d', $t);
        if (!isset($set[$d])) $count++;
        $t += 86400;
    }
    return $count;
}

/**
 * Current intern week (1–4) based on working days elapsed since program start.
 * Working days = exclude Sundays and dates in internship_holidays for the intern's batch.
 * Week 1 = days 1–6, Week 2 = 7–12, Week 3 = 13–18, Week 4 = 19–24.
 *
 * @param mysqli $conn
 * @param string $program_start_date Y-m-d (use get_intern_program_start_date first)
 * @param int|null $batch_number for internship_holidays lookup (use null if no batch)
 * @return array ['week' => 1|2|3|4, 'day_start' => int, 'day_end' => int, 'working_days_elapsed' => int]
 */
function getCurrentInternWeek($conn, $program_start_date, $batch_number = null) {
    $today = date('Y-m-d');
    if ($program_start_date > $today) {
        return ['week' => 1, 'day_start' => 1, 'day_end' => 6, 'working_days_elapsed' => 0];
    }
    $holiday_dates = [];
    $start_ts = strtotime($program_start_date);
    $end_ts = strtotime($program_start_date . ' +60 days');
    for ($t = $start_ts; $t <= $end_ts; $t += 86400) {
        if ((int)date('w', $t) === 0) {
            $holiday_dates[] = date('Y-m-d', $t);
        }
    }
    if ($batch_number !== null && $batch_number > 0) {
        $table_exists = $conn->query("SHOW TABLES LIKE 'internship_holidays'");
        if ($table_exists && $table_exists->num_rows > 0) {
            $stmt = $conn->prepare("SELECT holiday_date FROM internship_holidays WHERE batch_number = ? ORDER BY holiday_date");
            $stmt->bind_param("i", $batch_number);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $holiday_dates[] = $row['holiday_date'];
            }
            $stmt->close();
        }
    }
    $holiday_set = array_flip(array_unique($holiday_dates));
    $working_days_elapsed = 0;
    $t = $start_ts;
    while ($t <= strtotime($today)) {
        $d = date('Y-m-d', $t);
        if (!isset($holiday_set[$d])) {
            $working_days_elapsed++;
        }
        $t += 86400;
    }
    if ($working_days_elapsed <= 0) {
        return ['week' => 1, 'day_start' => 1, 'day_end' => 6, 'working_days_elapsed' => 0];
    }
    $week = (int)min(4, ceil($working_days_elapsed / 6));
    $day_start = ($week - 1) * 6 + 1;
    $day_end = min($week * 6, 24);
    return ['week' => $week, 'day_start' => $day_start, 'day_end' => $day_end, 'working_days_elapsed' => $working_days_elapsed];
}

/**
 * First day of the 24 working-day window for certificate eligibility.
 * Uses each intern's registration date (not batch official start) so "Day N of 24"
 * matches time since they registered; batch start is only for mentor weeks / assessments.
 *
 * @param string|null $reg_date Y-m-d from registrations.reg_date
 * @return string Y-m-d
 */
function get_intern_certificate_period_start_date($reg_date) {
    $d = trim((string)$reg_date);
    if ($d === '') {
        return date('Y-m-d');
    }
    return substr($d, 0, 10);
}

/**
 * Intern progress: total = 24 working days, excluding only Sundays.
 * Coordinator-declared holidays are included in the 24 (not subtracted).
 * Pass get_intern_certificate_period_start_date(reg_date) for certificate/issue UI.
 * @param string $reg_date Y-m-d
 * @return array ['days_elapsed' => int, 'period_end' => 'Y-m-d', 'total_days' => 24]
 */
function get_intern_progress_excluding_sundays_only($reg_date) {
    $today = date('Y-m-d');
    $total = 24;
    $count = 0;
    $period_end = $reg_date;
    $t = strtotime($reg_date);
    while ($count < $total) {
        $d = date('Y-m-d', $t);
        if ((int)date('w', $t) !== 0) $count++;
        $period_end = $d;
        $t += 86400;
    }
    $end_ts = strtotime($period_end);
    if ($today < $period_end) $end_ts = strtotime($today);
    $elapsed = 0;
    $t = strtotime($reg_date);
    while ($t <= $end_ts) {
        if ((int)date('w', $t) !== 0) $elapsed++;
        $t += 86400;
    }
    return ['days_elapsed' => $elapsed, 'period_end' => $period_end, 'total_days' => $total];
}

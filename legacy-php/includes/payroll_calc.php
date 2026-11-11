<?php
/**
 * Shared payroll calculation helpers.
 * Reuses the same attendance/leave/deduction logic as it_salary_management.php
 * so every payslip stays consistent with the Salary Management report.
 */

if (!function_exists('payroll_ensure_tables')) {
    function payroll_ensure_tables($conn): void {
        $conn->query("CREATE TABLE IF NOT EXISTS staff_employee_info (
            user_id INT NOT NULL PRIMARY KEY,
            employee_number VARCHAR(50) DEFAULT NULL,
            function_dept VARCHAR(150) DEFAULT NULL,
            designation VARCHAR(150) DEFAULT NULL,
            location VARCHAR(255) DEFAULT NULL,
            aadhaar_no VARCHAR(20) DEFAULT NULL,
            pan_no VARCHAR(20) DEFAULT NULL,
            tax_regime VARCHAR(50) DEFAULT 'Regular Tax Regime',
            date_of_joining DATE DEFAULT NULL,
            tds_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            bank_name VARCHAR(255) DEFAULT NULL,
            account_number VARCHAR(100) DEFAULT NULL,
            ifsc_code VARCHAR(50) DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");
        $checkDesigCol = $conn->query("SHOW COLUMNS FROM staff_employee_info LIKE 'designation'");
        if ($checkDesigCol && $checkDesigCol->num_rows === 0) {
            $conn->query("ALTER TABLE staff_employee_info ADD COLUMN designation VARCHAR(150) DEFAULT NULL AFTER function_dept");
        }

        // Bank Name, Account Number & IFSC Code used to live per-month in staff_bank_details;
        // they're now a single sticky value per staff member, same as Function/Designation/Location.
        $checkBankCol = $conn->query("SHOW COLUMNS FROM staff_employee_info LIKE 'bank_name'");
        if ($checkBankCol && $checkBankCol->num_rows === 0) {
            $conn->query("ALTER TABLE staff_employee_info ADD COLUMN bank_name VARCHAR(255) DEFAULT NULL, ADD COLUMN account_number VARCHAR(100) DEFAULT NULL, ADD COLUMN ifsc_code VARCHAR(50) DEFAULT NULL");
            $hasLegacyBankTable = $conn->query("SHOW TABLES LIKE 'staff_bank_details'");
            if ($hasLegacyBankTable && $hasLegacyBankTable->num_rows > 0) {
                $conn->query("INSERT INTO staff_employee_info (user_id, bank_name, account_number, ifsc_code)
                    SELECT b.user_id, b.bank_name, b.account_number, b.ifsc_code
                    FROM staff_bank_details b
                    INNER JOIN (SELECT user_id, MAX(salary_month) AS latest_month FROM staff_bank_details GROUP BY user_id) latest
                        ON latest.user_id = b.user_id AND latest.latest_month = b.salary_month
                    ON DUPLICATE KEY UPDATE bank_name = VALUES(bank_name), account_number = VALUES(account_number), ifsc_code = VALUES(ifsc_code)");
            }
        }

        $conn->query("CREATE TABLE IF NOT EXISTS staff_salary_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            salary_month VARCHAR(7) DEFAULT NULL,
            deduct_pt TINYINT(1) NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_user_month (user_id, salary_month)
        )");
        // Migrate staff_salary_settings to be scoped per month (PT used to apply to every month at once).
        $checkPTMonthCol = $conn->query("SHOW COLUMNS FROM staff_salary_settings LIKE 'salary_month'");
        if ($checkPTMonthCol && $checkPTMonthCol->num_rows === 0) {
            $conn->query("ALTER TABLE staff_salary_settings ADD COLUMN salary_month VARCHAR(7) DEFAULT NULL");
            $currMonth = date('Y-m');
            $conn->query("UPDATE staff_salary_settings SET salary_month = '$currMonth' WHERE salary_month IS NULL");

            $ptIdxCheck = $conn->query("SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'staff_salary_settings' AND INDEX_NAME = 'uk_user'");
            if ($ptIdxCheck && $ptIdxCheck->num_rows > 0) {
                $conn->query("ALTER TABLE staff_salary_settings DROP INDEX uk_user");
            }
            $conn->query("ALTER TABLE staff_salary_settings ADD UNIQUE KEY uk_user_month (user_id, salary_month)");
        }

        $conn->query("CREATE TABLE IF NOT EXISTS staff_attendance_adjustment (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            salary_month VARCHAR(7) NOT NULL,
            present_days DECIMAL(6,2) DEFAULT NULL,
            absent_days DECIMAL(6,2) DEFAULT NULL,
            paid_leave_days DECIMAL(6,2) DEFAULT NULL,
            note VARCHAR(255) DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_user_month (user_id, salary_month)
        )");

        $conn->query("CREATE TABLE IF NOT EXISTS payroll_publish_status (
            salary_month VARCHAR(7) NOT NULL PRIMARY KEY,
            published TINYINT(1) NOT NULL DEFAULT 0,
            published_by INT DEFAULT NULL,
            published_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");
    }
}

/**
 * Whether a given month's payroll has been published for the Admin dashboard to see.
 */
if (!function_exists('payroll_is_month_published')) {
    function payroll_is_month_published($conn, string $month): bool {
        $stmt = $conn->prepare("SELECT published FROM payroll_publish_status WHERE salary_month = ?");
        $stmt->bind_param('s', $month);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (bool) $row['published'] : false;
    }
}

if (!function_exists('payroll_set_publish_status')) {
    function payroll_set_publish_status($conn, string $month, bool $published, int $byUserId): bool {
        $pub = $published ? 1 : 0;
        $stmt = $conn->prepare("INSERT INTO payroll_publish_status (salary_month, published, published_by, published_at)
            VALUES (?, ?, ?, IF(?, NOW(), NULL))
            ON DUPLICATE KEY UPDATE published = VALUES(published), published_by = VALUES(published_by), published_at = VALUES(published_at)");
        $stmt->bind_param('siii', $month, $pub, $byUserId, $pub);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('payroll_count_calendar_days')) {
    function payroll_count_calendar_days(string $from, string $to): int {
        $diff = strtotime($to) - strtotime($from);
        return (int) round($diff / (60 * 60 * 24)) + 1;
    }
}

if (!function_exists('payroll_count_scheduled_working_days')) {
    function payroll_count_scheduled_working_days(string $from, string $to, array $holidays): int {
        $cnt = 0;
        $d = $from;
        while ($d <= $to) {
            if (date('w', strtotime($d)) !== '0' && !isset($holidays[$d]))
                $cnt++;
            $d = date('Y-m-d', strtotime($d . ' +1 day'));
        }
        return $cnt;
    }
}

if (!function_exists('payroll_count_sundays')) {
    function payroll_count_sundays(string $from, string $to): int {
        $cnt = 0;
        $d = $from;
        while ($d <= $to) {
            if (date('w', strtotime($d)) === '0')
                $cnt++;
            $d = date('Y-m-d', strtotime($d . ' +1 day'));
        }
        return $cnt;
    }
}

if (!function_exists('payroll_get_month_holidays')) {
    function payroll_get_month_holidays($conn, string $month_start, string $month_end): array {
        require_once __DIR__ . '/national_holidays.php';
        $holidayYear = (int) date('Y', strtotime($month_start));
        national_holidays_seed_year($conn, $holidayYear);

        $holidays = [];
        $hRes = $conn->query("SELECT holiday_date FROM staff_holidays WHERE holiday_date BETWEEN '$month_start' AND '$month_end'");
        if ($hRes) while ($h = $hRes->fetch_assoc()) $holidays[$h['holiday_date']] = true;

        $nhRes = $conn->query("SELECT holiday_date FROM national_holidays WHERE holiday_date BETWEEN '$month_start' AND '$month_end' AND is_active=1");
        if ($nhRes) while ($nh = $nhRes->fetch_assoc()) $holidays[$nh['holiday_date']] = true;

        return $holidays;
    }
}

/**
 * Computes present/paid-leave/UPL/absent day counts and the resulting deduction
 * for one staff member in a given month. Mirrors it_salary_management.php exactly.
 */
if (!function_exists('payroll_calc_user')) {
    function payroll_calc_user($conn, int $uid, string $month_start, string $calc_end, array $holidays, int $totalWorkingDays, float $monthlySalary): array {
        // 1. Present dates
        $presentDates = [];
        $pSt = $conn->prepare("SELECT attendance_date FROM staff_attendance WHERE user_id=? AND attendance_date BETWEEN ? AND ? AND status='Present'");
        if ($pSt) {
            $pSt->bind_param('iss', $uid, $month_start, $calc_end);
            $pSt->execute();
            $pRes = $pSt->get_result();
            while ($pRow = $pRes->fetch_assoc()) $presentDates[$pRow['attendance_date']] = true;
            $pSt->close();
        }
        $spSt = $conn->prepare("SELECT attendance_date FROM specialist_attendance WHERE user_id=? AND attendance_date BETWEEN ? AND ? AND start_type!='leave'");
        if ($spSt) {
            $spSt->bind_param('iss', $uid, $month_start, $calc_end);
            $spSt->execute();
            $spRes = $spSt->get_result();
            while ($spRow = $spRes->fetch_assoc()) $presentDates[$spRow['attendance_date']] = true;
            $spSt->close();
        }

        // 2. Approved leaves
        $leaves = [];
        $lSt = $conn->prepare("SELECT leave_type, start_date, end_date, no_of_days FROM consultant_leave_applications WHERE user_id=? AND status='approved' AND start_date<=? AND end_date>=?");
        if ($lSt) {
            $lSt->bind_param('iss', $uid, $calc_end, $month_start);
            $lSt->execute();
            $lRes = $lSt->get_result();
            while ($lr = $lRes->fetch_assoc()) {
                $ls = max($lr['start_date'], $month_start);
                $le = min($lr['end_date'], $calc_end);

                $app_start = $lr['start_date'];
                $app_end = $lr['end_date'];

                $app_holidays = [];
                $ahRes = $conn->query("SELECT holiday_date FROM staff_holidays WHERE holiday_date BETWEEN '$app_start' AND '$app_end'");
                if ($ahRes) while ($ah = $ahRes->fetch_assoc()) $app_holidays[$ah['holiday_date']] = true;
                $anhRes = $conn->query("SELECT holiday_date FROM national_holidays WHERE holiday_date BETWEEN '$app_start' AND '$app_end' AND is_active=1");
                if ($anhRes) while ($anh = $anhRes->fetch_assoc()) $app_holidays[$anh['holiday_date']] = true;

                $total_scheduled_leave_days = payroll_count_scheduled_working_days($app_start, $app_end, $app_holidays);
                $no_of_days = $lr['no_of_days'] !== null ? (float) $lr['no_of_days'] : (float) $total_scheduled_leave_days;

                $weight = 1.0;
                if ($total_scheduled_leave_days > 0) {
                    $weight = min(1.0, $no_of_days / $total_scheduled_leave_days);
                }

                $d = $ls;
                while ($d <= $le) {
                    if (date('w', strtotime($d)) !== '0' && !isset($holidays[$d])) {
                        $leaves[$d] = ['type' => $lr['leave_type'], 'weight' => $weight];
                    }
                    $d = date('Y-m-d', strtotime($d . ' +1 day'));
                }
            }
            $lSt->close();
        }

        // 3. Walk scheduled working days
        $presentDays = 0.0;
        $paidLeaveDays = 0.0;
        $uplDays = 0.0;
        $absentDays = 0.0;

        $d = $month_start;
        while ($d <= $calc_end) {
            if (date('w', strtotime($d)) === '0' || isset($holidays[$d])) {
                $d = date('Y-m-d', strtotime($d . ' +1 day'));
                continue;
            }

            $has_leave = isset($leaves[$d]);
            $is_present = isset($presentDates[$d]);

            if ($has_leave) {
                $ltype = $leaves[$d]['type'];
                $weight = $leaves[$d]['weight'];

                if ($ltype === 'UPL') {
                    $uplDays += $weight;
                } else {
                    $paidLeaveDays += $weight;
                }

                if ($is_present) {
                    if ($weight < 1.0) $presentDays += (1.0 - $weight);
                } else {
                    if ($weight < 1.0) $absentDays += (1.0 - $weight);
                }
            } else {
                if ($is_present) $presentDays += 1.0;
                else $absentDays += 1.0;
            }

            $d = date('Y-m-d', strtotime($d . ' +1 day'));
        }

        $sundaysInMonth = payroll_count_sundays($month_start, $calc_end);
        $presentDays += $sundaysInMonth;

        $deductionDays = $absentDays + $uplDays;
        $dailyRate = $totalWorkingDays > 0 ? $monthlySalary / $totalWorkingDays : 0;
        $deduction = $dailyRate * $deductionDays;

        return [
            'present_days' => $presentDays,
            'paid_leave_days' => $paidLeaveDays,
            'upl_days' => $uplDays,
            'absent_days' => $absentDays,
            'deduction_days' => $deductionDays,
            'daily_rate' => $dailyRate,
            'deduction' => $deduction,
            'sundays' => $sundaysInMonth,
        ];
    }
}

if (!function_exists('payroll_number_to_words')) {
    function payroll_number_to_words(float $number): string {
        $number = round((float) $number, 2);
        $n = (int) floor($number);
        if ($n === 0) return 'ZERO ONLY';
        $ones = ['', 'ONE', 'TWO', 'THREE', 'FOUR', 'FIVE', 'SIX', 'SEVEN', 'EIGHT', 'NINE', 'TEN',
            'ELEVEN', 'TWELVE', 'THIRTEEN', 'FOURTEEN', 'FIFTEEN', 'SIXTEEN', 'SEVENTEEN', 'EIGHTEEN', 'NINETEEN'];
        $tens = ['', '', 'TWENTY', 'THIRTY', 'FORTY', 'FIFTY', 'SIXTY', 'SEVENTY', 'EIGHTY', 'NINETY'];
        $to_words_2 = function ($x) use ($ones, $tens) {
            if ($x < 20) return $ones[$x];
            return trim($tens[(int) ($x / 10)] . ' ' . $ones[$x % 10]);
        };
        $to_words_3 = function ($x) use ($ones, $to_words_2) {
            if ($x < 100) return $to_words_2($x);
            return trim($ones[(int) ($x / 100)] . ' HUNDRED ' . (($x % 100) ? $to_words_2($x % 100) : ''));
        };
        $parts = [];
        if ($n >= 10000000) {
            $parts[] = $to_words_2((int) ($n / 10000000)) . ' CRORE';
            $n %= 10000000;
        }
        if ($n >= 100000) {
            $parts[] = $to_words_2((int) ($n / 100000)) . ' LAKH';
            $n %= 100000;
        }
        if ($n >= 1000) {
            $parts[] = $to_words_2((int) ($n / 1000)) . ' THOUSAND';
            $n %= 1000;
        }
        if ($n > 0) $parts[] = $to_words_3($n);
        return trim(implode(' ', $parts)) . ' ONLY';
    }
}

<?php

if (!function_exists('national_holidays_get_defaults')) {
    function national_holidays_get_defaults(): array {
        return [
            ['key' => 'republic_day', 'name' => 'Republic Day', 'month_day' => '01-26'],
            ['key' => 'independence_day', 'name' => 'Independence Day', 'month_day' => '08-15'],
            ['key' => 'gandhi_jayanti', 'name' => 'Gandhi Jayanti', 'month_day' => '10-02'],
        ];
    }
}

if (!function_exists('national_holidays_ensure_table')) {
    function national_holidays_ensure_table($conn) {
        if (!$conn || $conn->connect_error) {
            return false;
        }

        $conn->query("CREATE TABLE IF NOT EXISTS national_holidays (
            holiday_key VARCHAR(50) NOT NULL PRIMARY KEY,
            holiday_name VARCHAR(120) NOT NULL,
            holiday_date DATE NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_holiday_date (holiday_date),
            KEY idx_is_active (is_active)
        )");

        return true;
    }
}

if (!function_exists('national_holidays_year_dates')) {
    function national_holidays_year_dates(int $year): array {
        $dates = [];
        foreach (national_holidays_get_defaults() as $holiday) {
            $dates[] = [
                'key' => $year . '_' . $holiday['key'],
                'name' => $holiday['name'],
                'date' => sprintf('%04d-%s', $year, $holiday['month_day']),
            ];
        }
        return $dates;
    }
}

if (!function_exists('national_holidays_get_label_for_date')) {
    function national_holidays_get_label_for_date(string $ymd): string {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            return '';
        }
        $monthDay = substr($ymd, 5, 5);
        foreach (national_holidays_get_defaults() as $holiday) {
            if ($holiday['month_day'] === $monthDay) {
                return $holiday['name'];
            }
        }
        return '';
    }
}

if (!function_exists('national_holidays_resolve_label')) {
    function national_holidays_resolve_label($conn, string $ymd): string {
        if ($conn && !$conn->connect_error && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            national_holidays_ensure_table($conn);
            $stmt = $conn->prepare("SELECT holiday_name FROM national_holidays WHERE holiday_date = ? AND is_active = 1 LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('s', $ymd);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && ($row = $res->fetch_assoc())) {
                    $stmt->close();
                    return trim((string)($row['holiday_name'] ?? ''));
                }
                $stmt->close();
            }
        }

        return national_holidays_get_label_for_date($ymd);
    }
}

if (!function_exists('national_holidays_seed_year')) {
    function national_holidays_seed_year($conn, int $year): bool {
        if (!$conn || $conn->connect_error || $year < 1900) {
            return false;
        }

        national_holidays_ensure_table($conn);

        $stmt = $conn->prepare("INSERT IGNORE INTO national_holidays (holiday_key, holiday_name, holiday_date, is_active) VALUES (?, ?, ?, 1)");
        if (!$stmt) {
            return false;
        }

        foreach (national_holidays_year_dates($year) as $holiday) {
            $stmt->bind_param('sss', $holiday['key'], $holiday['name'], $holiday['date']);
            $stmt->execute();
        }
        $stmt->close();

        return true;
    }
}

if (!function_exists('national_holidays_fetch_year')) {
    function national_holidays_fetch_year($conn, int $year): array {
        if (!$conn || $conn->connect_error) {
            return national_holidays_year_dates($year);
        }

        national_holidays_seed_year($conn, $year);
        $rows = [];
        $stmt = $conn->prepare("SELECT holiday_key, holiday_name, holiday_date, is_active FROM national_holidays WHERE YEAR(holiday_date) = ? ORDER BY holiday_date ASC");
        if ($stmt) {
            $stmt->bind_param('i', $year);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
            $stmt->close();
        }

        return !empty($rows) ? $rows : national_holidays_year_dates($year);
    }
}
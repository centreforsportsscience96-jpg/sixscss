<?php
/**
 * Shared leave policy settings for the leave application modal.
 * Stores one editable policy profile for the IT Support team.
 */

if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

if (!function_exists('leave_policy_ensure_table')) {
    function leave_policy_ensure_table($conn) {
        if (!$conn || $conn->connect_error) {
            return false;
        }

        $conn->query("CREATE TABLE IF NOT EXISTS leave_policy_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            policy_heading VARCHAR(255) NOT NULL DEFAULT 'CSSB Consultant Leave Policy',
            policy_description TEXT NULL,
            annual_entitlement_days DECIMAL(5,2) NOT NULL DEFAULT 12.00,
            working_days_per_leave_day INT NOT NULL DEFAULT 20,
            entitlement_note TEXT NULL,
            max_carryforward_days DECIMAL(5,2) NOT NULL DEFAULT 30.00,
            carryforward_note TEXT NULL,
            earned_leave_days DECIMAL(5,2) NOT NULL DEFAULT 15.00,
            earned_leave_notice_days INT NOT NULL DEFAULT 7,
            restricted_holidays_days DECIMAL(5,2) NOT NULL DEFAULT 2.00,
            restricted_holidays_note TEXT NULL,
            sick_leave_days DECIMAL(5,2) NOT NULL DEFAULT 8.00,
            sick_leave_requirement VARCHAR(255) NOT NULL DEFAULT 'medical certificate mandatory',
            unpaid_leave_text VARCHAR(255) NOT NULL DEFAULT 'otherwise UPL',
            unscheduled_note TEXT NULL,
            leave_cycle_start_month INT NOT NULL DEFAULT 4,
            leave_cycle_start_day INT NOT NULL DEFAULT 1,
            updated_by INT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");

        $cols = [
            'policy_heading' => "ALTER TABLE leave_policy_settings ADD COLUMN policy_heading VARCHAR(255) NOT NULL DEFAULT 'CSSB Consultant Leave Policy' AFTER id",
            'policy_description' => "ALTER TABLE leave_policy_settings ADD COLUMN policy_description TEXT NULL AFTER policy_heading",
            'annual_entitlement_days' => "ALTER TABLE leave_policy_settings ADD COLUMN annual_entitlement_days DECIMAL(5,2) NOT NULL DEFAULT 12.00 AFTER policy_description",
            'working_days_per_leave_day' => "ALTER TABLE leave_policy_settings ADD COLUMN working_days_per_leave_day INT NOT NULL DEFAULT 20 AFTER annual_entitlement_days",
            'entitlement_note' => "ALTER TABLE leave_policy_settings ADD COLUMN entitlement_note TEXT NULL AFTER working_days_per_leave_day",
            'max_carryforward_days' => "ALTER TABLE leave_policy_settings ADD COLUMN max_carryforward_days DECIMAL(5,2) NOT NULL DEFAULT 30.00 AFTER entitlement_note",
            'carryforward_note' => "ALTER TABLE leave_policy_settings ADD COLUMN carryforward_note TEXT NULL AFTER max_carryforward_days",
            'earned_leave_days' => "ALTER TABLE leave_policy_settings ADD COLUMN earned_leave_days DECIMAL(5,2) NOT NULL DEFAULT 15.00 AFTER carryforward_note",
            'earned_leave_notice_days' => "ALTER TABLE leave_policy_settings ADD COLUMN earned_leave_notice_days INT NOT NULL DEFAULT 7 AFTER earned_leave_days",
            'restricted_holidays_days' => "ALTER TABLE leave_policy_settings ADD COLUMN restricted_holidays_days DECIMAL(5,2) NOT NULL DEFAULT 2.00 AFTER earned_leave_notice_days",
            'restricted_holidays_note' => "ALTER TABLE leave_policy_settings ADD COLUMN restricted_holidays_note TEXT NULL AFTER restricted_holidays_days",
            'sick_leave_days' => "ALTER TABLE leave_policy_settings ADD COLUMN sick_leave_days DECIMAL(5,2) NOT NULL DEFAULT 8.00 AFTER earned_leave_notice_days",
            'sick_leave_requirement' => "ALTER TABLE leave_policy_settings ADD COLUMN sick_leave_requirement VARCHAR(255) NOT NULL DEFAULT 'medical certificate mandatory' AFTER sick_leave_days",
            'unpaid_leave_text' => "ALTER TABLE leave_policy_settings ADD COLUMN unpaid_leave_text VARCHAR(255) NOT NULL DEFAULT 'otherwise UPL' AFTER sick_leave_requirement",
            'unscheduled_note' => "ALTER TABLE leave_policy_settings ADD COLUMN unscheduled_note TEXT NULL AFTER unpaid_leave_text",
            'updated_by' => "ALTER TABLE leave_policy_settings ADD COLUMN updated_by INT NULL AFTER unscheduled_note",
            'leave_cycle_start_month' => "ALTER TABLE leave_policy_settings ADD COLUMN leave_cycle_start_month INT NOT NULL DEFAULT 4 AFTER unscheduled_note",
            'leave_cycle_start_day' => "ALTER TABLE leave_policy_settings ADD COLUMN leave_cycle_start_day INT NOT NULL DEFAULT 1 AFTER leave_cycle_start_month",
        ];
        foreach ($cols as $col => $sql) {
            $chk = $conn->query("SHOW COLUMNS FROM leave_policy_settings LIKE '" . $conn->real_escape_string($col) . "'");
            if (!$chk || $chk->num_rows === 0) {
                $conn->query($sql);
            }
        }

        $res = $conn->query("SELECT id FROM leave_policy_settings ORDER BY id ASC LIMIT 1");
        if (!$res || $res->num_rows === 0) {
            $stmt = $conn->prepare("INSERT INTO leave_policy_settings (policy_heading, policy_description, annual_entitlement_days, working_days_per_leave_day, entitlement_note, max_carryforward_days, carryforward_note, earned_leave_days, earned_leave_notice_days, restricted_holidays_days, restricted_holidays_note, sick_leave_days, sick_leave_requirement, unpaid_leave_text, unscheduled_note, leave_cycle_start_month, leave_cycle_start_day) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $heading = 'CSSB Consultant Leave Policy';
                $description = 'Annual entitlement is 12 days, earned gradually at 1 day for every 20 working days. SL 8 days/year (medical certificate mandatory); otherwise UPL.';
                $annual_entitlement_days = 12.00;
                $working_days_per_leave_day = 20;
                $entitlement_note = 'Earned gradually: 1 day of EL for every 20 working days completed. Example: 100 working days = 5 days of EL.';
                $max_carryforward_days = 30.00;
                $carryforward_note = 'Carry forward: Up to 30 days of unused EL can be carried to the next year. Any unused balance beyond 30 days will be forfeited.';
                $el_days = 12.00;
                $el_notice = 7;
                $rh_days = 2.00;
                $rh_note = 'Restricted holidays: 2 days per year for any two festivals of choice, excluding declared holidays.';
                $sl_days = 8.00;
                $sl_req = 'medical certificate mandatory';
                $upl_text = 'otherwise UPL';
                $unscheduled = 'Leave without prior notice (EL) or without medical certificate (SL) is treated as Unpaid Leave (UPL) with payout deduction.';
                $leaveCycleM = 4;
                $leaveCycleD = 1;
                $stmt->bind_param('ssdisdsdidsdsssii', $heading, $description, $annual_entitlement_days, $working_days_per_leave_day, $entitlement_note, $max_carryforward_days, $carryforward_note, $el_days, $el_notice, $rh_days, $rh_note, $sl_days, $sl_req, $upl_text, $unscheduled, $leaveCycleM, $leaveCycleD);
                $stmt->execute();
                $stmt->close();
            }
        } else {
            $row = $res->fetch_assoc();
            $existingId = (int)($row['id'] ?? 0);
            if ($existingId > 0) {
                $current = $conn->query("SELECT sick_leave_days, policy_description FROM leave_policy_settings WHERE id = " . $existingId . " LIMIT 1");
                if ($current && ($curRow = $current->fetch_assoc())) {
                    $curSick = (float)($curRow['sick_leave_days'] ?? 0);
                    $curDesc = (string)($curRow['policy_description'] ?? '');
                    if ($curSick < 8.0 || strpos($curDesc, 'SL 6 days/year') !== false) {
                        $newDesc = $curDesc;
                        if (strpos($newDesc, 'SL 6 days/year') !== false) {
                            $newDesc = str_replace('SL 6 days/year', 'SL 8 days/year', $newDesc);
                        }
                        $upd = $conn->prepare("UPDATE leave_policy_settings SET sick_leave_days = 8.00, policy_description = ?, updated_at = NOW() WHERE id = ?");
                        if ($upd) {
                            $upd->bind_param('si', $newDesc, $existingId);
                            $upd->execute();
                            $upd->close();
                        }
                    }
                }
            }
        }

        return true;
    }
}

if (!function_exists('leave_policy_get_settings')) {
    function leave_policy_get_settings($conn) {
        $defaults = [
            'policy_heading' => 'CSSB Consultant Leave Policy',
            'policy_description' => 'Annual entitlement is 12 days, earned gradually at 1 day for every 20 working days. SL 8 days/year (medical certificate mandatory); otherwise UPL.',
            'annual_entitlement_days' => 12.00,
            'working_days_per_leave_day' => 20,
            'entitlement_note' => 'Earned gradually: 1 day of EL for every 20 working days completed. Example: 100 working days = 5 days of EL.',
            'max_carryforward_days' => 30.00,
            'carryforward_note' => 'Carry forward: Up to 30 days of unused EL can be carried to the next year. Any unused balance beyond 30 days will be forfeited.',
            'earned_leave_days' => 12.00,
            'earned_leave_notice_days' => 7,
            'restricted_holidays_days' => 2.00,
            'restricted_holidays_note' => 'Restricted holidays: 2 days per year for any two festivals of choice, excluding declared holidays.',
            'sick_leave_days' => 8.00,
            'sick_leave_requirement' => 'medical certificate mandatory',
            'unpaid_leave_text' => 'otherwise UPL',
            'unscheduled_note' => 'Leave without prior notice (EL) or without medical certificate (SL) is treated as Unpaid Leave (UPL) with payout deduction.',
            'leave_cycle_start_month' => 4,
            'leave_cycle_start_day' => 1,
            'updated_by' => null,
        ];

        if (!$conn || $conn->connect_error) {
            return $defaults;
        }

        $fullSelect = "SELECT policy_heading, policy_description, annual_entitlement_days, working_days_per_leave_day, entitlement_note, max_carryforward_days, carryforward_note, earned_leave_days, earned_leave_notice_days, restricted_holidays_days, restricted_holidays_note, sick_leave_days, sick_leave_requirement, unpaid_leave_text, unscheduled_note, leave_cycle_start_month, leave_cycle_start_day, updated_by FROM leave_policy_settings ORDER BY id ASC LIMIT 1";
        $legacySelect = "SELECT policy_heading, policy_description, annual_entitlement_days, working_days_per_leave_day, entitlement_note, max_carryforward_days, carryforward_note, earned_leave_days, earned_leave_notice_days, restricted_holidays_days, restricted_holidays_note, sick_leave_days, sick_leave_requirement, unpaid_leave_text, unscheduled_note, updated_by FROM leave_policy_settings ORDER BY id ASC LIMIT 1";

        $res = false;
        try {
            $res = $conn->query($fullSelect);
        } catch (Throwable $e) {
            $res = false;
        }
        if (!$res) {
            leave_policy_ensure_table($conn);
            try {
                $res = $conn->query($fullSelect);
            } catch (Throwable $e) {
                $res = false;
            }
        }
        if (!$res) {
            try {
                $res = $conn->query($legacySelect);
            } catch (Throwable $e) {
                $res = false;
            }
        }

        if ($res && ($row = $res->fetch_assoc())) {
            $row['earned_leave_days'] = isset($row['annual_entitlement_days']) ? (float)$row['annual_entitlement_days'] : (float)($row['earned_leave_days'] ?? 12);
            $row['sick_leave_days'] = max(8.0, (float)($row['sick_leave_days'] ?? 8));
            $row['leave_cycle_start_month'] = max(1, min(12, (int)($row['leave_cycle_start_month'] ?? 4)));
            $row['leave_cycle_start_day'] = max(1, min(31, (int)($row['leave_cycle_start_day'] ?? 1)));
            return array_merge($defaults, $row);
        }

        return $defaults;
    }
}

if (!function_exists('leave_policy_save_settings')) {
    function leave_policy_save_settings($conn, array $settings, $updatedBy = null) {
        if (!$conn || $conn->connect_error) {
            return false;
        }

        leave_policy_ensure_table($conn);

        $heading = trim((string)($settings['policy_heading'] ?? 'CSSB Consultant Leave Policy'));
        $description = trim((string)($settings['policy_description'] ?? ''));
        $annual_entitlement_days = (float)($settings['annual_entitlement_days'] ?? ($settings['earned_leave_days'] ?? 12));
        $working_days_per_leave_day = (int)($settings['working_days_per_leave_day'] ?? 20);
        $entitlement_note = trim((string)($settings['entitlement_note'] ?? ''));
        $max_carryforward_days = (float)($settings['max_carryforward_days'] ?? 30);
        $carryforward_note = trim((string)($settings['carryforward_note'] ?? ''));
        $el_days = (float)($settings['earned_leave_days'] ?? $annual_entitlement_days);
        $el_notice = (int)($settings['earned_leave_notice_days'] ?? 7);
        $rh_days = (float)($settings['restricted_holidays_days'] ?? 2);
        $rh_note = trim((string)($settings['restricted_holidays_note'] ?? ''));
        $sl_days = max(8.0, (float)($settings['sick_leave_days'] ?? 8));
        $sl_req = trim((string)($settings['sick_leave_requirement'] ?? 'medical certificate mandatory'));
        $upl_text = trim((string)($settings['unpaid_leave_text'] ?? 'otherwise UPL'));
        $unscheduled = trim((string)($settings['unscheduled_note'] ?? ''));
        $leaveCycleMonth = (int)($settings['leave_cycle_start_month'] ?? 4);
        $leaveCycleDay = (int)($settings['leave_cycle_start_day'] ?? 1);
        $leaveCycleMonth = max(1, min(12, $leaveCycleMonth));
        $leaveCycleDay = max(1, min(31, $leaveCycleDay));
        $tRef = mktime(0, 0, 0, $leaveCycleMonth, 1, 2024);
        if ($tRef !== false) {
            $leaveCycleDay = min($leaveCycleDay, (int)date('t', $tRef));
        }
        $updatedBy = (int)($updatedBy ?? 0);

        if ($heading === '') $heading = 'CSSB Consultant Leave Policy';
        if ($description === '') {
            $description = 'Annual entitlement is ' . rtrim(rtrim(number_format($annual_entitlement_days, 2, '.', ''), '0'), '.') . ' days, earned gradually at 1 day for every ' . $working_days_per_leave_day . ' working days. SL ' . rtrim(rtrim(number_format($sl_days, 2, '.', ''), '0'), '.') . ' days/year (' . $sl_req . '); ' . $upl_text . '.';
        }

        $stmt = $conn->prepare("SELECT id FROM leave_policy_settings ORDER BY id ASC LIMIT 1");
        if (!$stmt) return false;
        $stmt->execute();
        $res = $stmt->get_result();
        $existingId = ($res && ($row = $res->fetch_assoc())) ? (int)$row['id'] : 0;
        $stmt->close();

        if ($existingId > 0) {
            $stmt = $conn->prepare("UPDATE leave_policy_settings SET policy_heading = ?, policy_description = ?, annual_entitlement_days = ?, working_days_per_leave_day = ?, entitlement_note = ?, max_carryforward_days = ?, carryforward_note = ?, earned_leave_days = ?, earned_leave_notice_days = ?, restricted_holidays_days = ?, restricted_holidays_note = ?, sick_leave_days = ?, sick_leave_requirement = ?, unpaid_leave_text = ?, unscheduled_note = ?, leave_cycle_start_month = ?, leave_cycle_start_day = ?, updated_by = ?, updated_at = NOW() WHERE id = ?");
            if (!$stmt) return false;
            $stmt->bind_param('ssdisdsdidsdsssiiii', $heading, $description, $annual_entitlement_days, $working_days_per_leave_day, $entitlement_note, $max_carryforward_days, $carryforward_note, $el_days, $el_notice, $rh_days, $rh_note, $sl_days, $sl_req, $upl_text, $unscheduled, $leaveCycleMonth, $leaveCycleDay, $updatedBy, $existingId);
        } else {
            $stmt = $conn->prepare("INSERT INTO leave_policy_settings (policy_heading, policy_description, annual_entitlement_days, working_days_per_leave_day, entitlement_note, max_carryforward_days, carryforward_note, earned_leave_days, earned_leave_notice_days, restricted_holidays_days, restricted_holidays_note, sick_leave_days, sick_leave_requirement, unpaid_leave_text, unscheduled_note, leave_cycle_start_month, leave_cycle_start_day, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) return false;
            $stmt->bind_param('ssdisdsdidsdsssiii', $heading, $description, $annual_entitlement_days, $working_days_per_leave_day, $entitlement_note, $max_carryforward_days, $carryforward_note, $el_days, $el_notice, $rh_days, $rh_note, $sl_days, $sl_req, $upl_text, $unscheduled, $leaveCycleMonth, $leaveCycleDay, $updatedBy);
        }

        $ok = $stmt->execute();
        $stmt->close();
        return (bool)$ok;
    }
}

if (!function_exists('leave_policy_resolve_attendance_role')) {
    function leave_policy_resolve_attendance_role($role) {
        $norm = strtolower(trim((string)$role));
        if ($norm === '') return '';
        if (strpos($norm, 'it support') !== false || $norm === 'it') return 'IT Support';
        if (strpos($norm, 'specialist') !== false) return 'Specialist';
        if (strpos($norm, 'frontdesk') !== false || strpos($norm, 'front desk') !== false) return 'Frontdesk';
        if (strpos($norm, 'department head') !== false) return 'Department Head';
        if ($norm === 'admin') return 'Admin';
        if (strpos($norm, 'super admin') !== false) return 'Super Admin';
        return trim((string)$role);
    }
}

/**
 * First calendar day of the leave / attendance cycle for a given anchor year.
 */
if (!function_exists('leave_policy_cycle_anchor_date')) {
    function leave_policy_cycle_anchor_date(int $anchorYear, int $month, int $day): string {
        $month = max(1, min(12, $month));
        $t = mktime(0, 0, 0, $month, 1, $anchorYear);
        if ($t === false) {
            return sprintf('%04d-04-01', $anchorYear);
        }
        $maxd = (int)date('t', $t);
        $day = max(1, min($maxd, $day));
        return sprintf('%04d-%02d-%02d', $anchorYear, $month, $day);
    }
}

if (!function_exists('leave_policy_format_leave_cycle_range')) {
    function leave_policy_format_leave_cycle_range(array $bounds): string {
        $a = (string)($bounds['cycle_start'] ?? '');
        $b = (string)($bounds['cycle_end'] ?? '');
        if ($a === '' || $b === '') {
            return '';
        }
        $ta = strtotime($a . ' 00:00:00');
        $tb = strtotime($b . ' 00:00:00');
        if ($ta === false || $tb === false) {
            return $a . ' – ' . $b;
        }
        return date('j M Y', $ta) . ' – ' . date('j M Y', $tb);
    }
}

if (!function_exists('leave_policy_cycle_anchor_phrase')) {
    function leave_policy_cycle_anchor_phrase(array $policy): string {
        $m = max(1, min(12, (int)($policy['leave_cycle_start_month'] ?? 4)));
        $d = max(1, min(31, (int)($policy['leave_cycle_start_day'] ?? 1)));
        $t = mktime(0, 0, 0, $m, 1, 2020);
        if ($t !== false) {
            $d = min($d, (int)date('t', $t));
        }
        $ts = mktime(0, 0, 0, $m, $d, 2020);
        return $ts !== false ? date('j F', $ts) : ($d . '/' . $m);
    }
}

/**
 * Leave / attendance policy year from leave_cycle_start_month/day (default 1 Apr).
 * Pass $policy null for April–March behaviour. Returns cycle containing $ymd and previous cycle.
 *
 * @return array{cycle_start:string,cycle_end:string,prev_cycle_start:string,prev_cycle_end:string,april_start_year:int}
 */
if (!function_exists('leave_policy_leave_year_bounds')) {
    /**
     * @param string $ymd
     * @param array|null $policy
     */
    function leave_policy_leave_year_bounds($ymd, $policy = null) {
        $ymd = (string)$ymd;
        $startMonth = 4;
        $startDay = 1;
        if (is_array($policy)) {
            $startMonth = (int)($policy['leave_cycle_start_month'] ?? 4);
            $startDay = (int)($policy['leave_cycle_start_day'] ?? 1);
        }
        $startMonth = max(1, min(12, $startMonth));
        $startDay = max(1, min(31, $startDay));

        $ts = strtotime($ymd . ' 00:00:00');
        if ($ts === false) {
            $ts = strtotime(date('Y-m-d') . ' 00:00:00');
        }
        $y = (int)date('Y', $ts);

        $thisYearAnchor = leave_policy_cycle_anchor_date($y, $startMonth, $startDay);
        $thisAnchorTs = strtotime($thisYearAnchor . ' 00:00:00');
        if ($thisAnchorTs !== false && $ts < $thisAnchorTs) {
            $anchorYear = $y - 1;
        } else {
            $anchorYear = $y;
        }

        $cycleStart = leave_policy_cycle_anchor_date($anchorYear, $startMonth, $startDay);
        $nextStart = leave_policy_cycle_anchor_date($anchorYear + 1, $startMonth, $startDay);
        $nextTs = strtotime($nextStart . ' 00:00:00');
        $cycleEnd = ($nextTs !== false) ? date('Y-m-d', $nextTs - 86400) : $cycleStart;
        $prevStart = leave_policy_cycle_anchor_date($anchorYear - 1, $startMonth, $startDay);
        $startTs = strtotime($cycleStart . ' 00:00:00');
        $prevEnd = ($startTs !== false) ? date('Y-m-d', $startTs - 86400) : $cycleStart;

        return [
            'cycle_start' => $cycleStart,
            'cycle_end' => $cycleEnd,
            'prev_cycle_start' => $prevStart,
            'prev_cycle_end' => $prevEnd,
            'april_start_year' => $anchorYear,
        ];
    }
}

/**
 * IT Support: for the current leave year, stop counting prior attendance toward EL earned,
 * drop carry-forward from the prior leave year, and re-sync balance from today onward.
 */
if (!function_exists('leave_policy_parse_date_input')) {
    /** Accept YYYY-MM-DD or DD-MM-YYYY; returns YYYY-MM-DD or null. */
    function leave_policy_parse_date_input(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $raw : null;
        }
        if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $raw, $m)) {
            $d = (int)$m[1];
            $mo = (int)$m[2];
            $y = (int)$m[3];

            return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
        }

        return null;
    }
}

if (!function_exists('leave_policy_get_user_probation_start')) {
    /** Probation / personal cycle start (IT-set). Null if using global leave year only. */
    function leave_policy_get_user_probation_start(mysqli $conn, int $userId): ?string
    {
        $userId = (int)$userId;
        if ($userId <= 0 || !$conn || $conn->connect_error) {
            return null;
        }
        leave_policy_ensure_quota_table($conn);
        $res = $conn->query(
            "SELECT el_acc_start_override FROM consultant_leave_quotas WHERE user_id = $userId LIMIT 1"
        );
        if (!$res || !($row = $res->fetch_assoc())) {
            return null;
        }
        $raw = trim((string)($row['el_acc_start_override'] ?? ''));
        if ($raw === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return null;
        }

        return $raw;
    }
}

if (!function_exists('leave_policy_user_leave_year_bounds')) {
    /**
     * Leave/attendance year for a user. Probation staff use a personal cycle from their start date.
     *
     * @return array{cycle_start:string,cycle_end:string,prev_cycle_start:string,prev_cycle_end:string,april_start_year:int,probation_start:?string}
     */
    function leave_policy_user_leave_year_bounds(mysqli $conn, int $userId, string $ymd, $policy = null): array
    {
        $probStart = leave_policy_get_user_probation_start($conn, $userId);
        if ($probStart === null) {
            $bounds = leave_policy_leave_year_bounds($ymd, $policy);

            return array_merge($bounds, ['probation_start' => null]);
        }

        $ts = strtotime($ymd . ' 00:00:00');
        if ($ts === false) {
            $ts = strtotime(date('Y-m-d') . ' 00:00:00');
        }
        $y = (int)date('Y', $ts);
        $parts = explode('-', $probStart);
        $m = max(1, min(12, (int)($parts[1] ?? 4)));
        $d = max(1, min(31, (int)($parts[2] ?? 1)));

        $thisYearAnchor = leave_policy_cycle_anchor_date($y, $m, $d);
        $thisAnchorTs = strtotime($thisYearAnchor . ' 00:00:00');
        $anchorYear = ($thisAnchorTs !== false && $ts < $thisAnchorTs) ? $y - 1 : $y;

        $cycleStart = leave_policy_cycle_anchor_date($anchorYear, $m, $d);
        if (strcmp($probStart, $cycleStart) > 0) {
            $cycleStart = $probStart;
        }

        $nextStart = leave_policy_cycle_anchor_date($anchorYear + 1, $m, $d);
        $nextTs = strtotime($nextStart . ' 00:00:00');
        $cycleEnd = ($nextTs !== false) ? date('Y-m-d', $nextTs - 86400) : $cycleStart;
        $prevStart = leave_policy_cycle_anchor_date($anchorYear - 1, $m, $d);
        if (strcmp($probStart, $prevStart) > 0) {
            $prevStart = $probStart;
        }
        $startTs = strtotime($cycleStart . ' 00:00:00');
        $prevEnd = ($startTs !== false) ? date('Y-m-d', $startTs - 86400) : $cycleStart;

        return [
            'cycle_start' => $cycleStart,
            'cycle_end' => $cycleEnd,
            'prev_cycle_start' => $prevStart,
            'prev_cycle_end' => $prevEnd,
            'april_start_year' => $anchorYear,
            'probation_start' => $probStart,
        ];
    }
}

if (!function_exists('leave_policy_set_user_probation_start')) {
    /**
     * IT only: start personal attendance/EL cycle from a date (no carry-forward from before).
     */
    function leave_policy_set_user_probation_start(mysqli $conn, int $userId, string $startDate): bool
    {
        $userId = (int)$userId;
        $startDate = trim($startDate);
        if ($userId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !$conn || $conn->connect_error) {
            return false;
        }

        leave_policy_ensure_quota_table($conn);
        $ts = strtotime($startDate . ' 00:00:00');
        $y = ($ts !== false) ? (int)date('Y', $ts) : (int)date('Y');
        $m = ($ts !== false) ? (int)date('m', $ts) : 4;
        $d = ($ts !== false) ? (int)date('d', $ts) : 1;
        $thisYearAnchor = leave_policy_cycle_anchor_date($y, $m, $d);
        $thisAnchorTs = strtotime($thisYearAnchor . ' 00:00:00');
        $aprilYear = ($thisAnchorTs !== false && $ts !== false && $ts < $thisAnchorTs) ? $y - 1 : $y;
        $conn->query("INSERT IGNORE INTO consultant_leave_quotas (user_id) VALUES ($userId)");
        $st = $conn->prepare(
            'UPDATE consultant_leave_quotas SET el_acc_start_override = ?, el_skip_carryforward = 1, el_quota_cycle_april_year = ?, updated_at = NOW() WHERE user_id = ?'
        );
        if (!$st) {
            return false;
        }
        $st->bind_param('sii', $startDate, $aprilYear, $userId);
        $ok = $st->execute();
        $st->close();

        return (bool)$ok;
    }
}

if (!function_exists('leave_policy_clear_user_probation_start')) {
    function leave_policy_clear_user_probation_start(mysqli $conn, int $userId): bool
    {
        $userId = (int)$userId;
        if ($userId <= 0 || !$conn || $conn->connect_error) {
            return false;
        }
        leave_policy_ensure_quota_table($conn);
        $policy = leave_policy_get_settings($conn);
        $bounds = leave_policy_leave_year_bounds(date('Y-m-d'), $policy);
        $aprilYear = (int)$bounds['april_start_year'];
        $conn->query("INSERT IGNORE INTO consultant_leave_quotas (user_id) VALUES ($userId)");
        $st = $conn->prepare(
            'UPDATE consultant_leave_quotas SET el_acc_start_override = NULL, el_skip_carryforward = 0, el_quota_cycle_april_year = ?, updated_at = NOW() WHERE user_id = ?'
        );
        if (!$st) {
            return false;
        }
        $st->bind_param('ii', $aprilYear, $userId);
        $ok = $st->execute();
        $st->close();

        return (bool)$ok;
    }
}

if (!function_exists('leave_policy_reset_user_el_accrual')) {
    function leave_policy_reset_user_el_accrual($conn, int $userId): bool {
        return leave_policy_set_user_probation_start($conn, $userId, date('Y-m-d'));
    }
}

if (!function_exists('leave_policy_sync_earned_leave_balance')) {
    /**
     * @param array|null $policy
     */
    function leave_policy_sync_earned_leave_balance($conn, $userId, $role = '', $policy = null) {
        $userId = (int)$userId;
        if ($userId <= 0 || !$conn || $conn->connect_error) {
            return ['working_days' => 0, 'earned_total' => 0.0, 'used_days' => 0.0, 'carry_forward' => 0.0, 'balance' => 0.0];
        }

        if ($policy === null || !is_array($policy)) {
            $policy = leave_policy_get_settings($conn);
        }
        $workingDaysPerLeaveDay = max(1, (int)($policy['working_days_per_leave_day'] ?? 20));
        $annualEntitlement = max(0.0, (float)($policy['annual_entitlement_days'] ?? ($policy['earned_leave_days'] ?? 12)));
        $restrictedHolidayDays = max(0.0, (float)($policy['restricted_holidays_days'] ?? 2));
        $maxCarryForwardDays = max(0.0, (float)($policy['max_carryforward_days'] ?? 30));

        $resolvedRole = leave_policy_resolve_attendance_role($role);
        if ($resolvedRole === '') {
            $resolvedRole = leave_policy_resolve_attendance_role($_SESSION['role'] ?? '');
        }

        $today = date('Y-m-d');
        $bounds = leave_policy_user_leave_year_bounds($conn, $userId, $today, $policy);
        $yearStart = $bounds['cycle_start'];
        $yearEnd = $bounds['cycle_end'];
        $prevYearStart = $bounds['prev_cycle_start'];
        $prevYearEnd = $bounds['prev_cycle_end'];
        $aprilYear = (int)$bounds['april_start_year'];
        $periodEnd = $today;
        if (strcmp($periodEnd, $yearEnd) > 0) {
            $periodEnd = $yearEnd;
        }

        leave_policy_ensure_quota_table($conn);

        $accOverride = null;
        $skipCarry = false;
        $q_flags = $conn->query("SELECT el_acc_start_override, el_skip_carryforward, el_quota_cycle_april_year FROM consultant_leave_quotas WHERE user_id = $userId LIMIT 1");
        if ($q_flags && ($qf = $q_flags->fetch_assoc())) {
            $storedAprilY = isset($qf['el_quota_cycle_april_year']) ? (int)$qf['el_quota_cycle_april_year'] : 0;
            $rawO = $qf['el_acc_start_override'] ?? null;
            if ($rawO !== null && $rawO !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$rawO)) {
                $accOverride = (string)$rawO;
            }
            $skipCarry = !empty($qf['el_skip_carryforward']);
            if ($storedAprilY !== $aprilYear) {
                if ($accOverride !== null) {
                    $conn->query(
                        'UPDATE consultant_leave_quotas SET el_quota_cycle_april_year = ' . (int)$aprilYear
                        . ' WHERE user_id = ' . (int)$userId
                    );
                } else {
                    $conn->query(
                        'UPDATE consultant_leave_quotas SET el_acc_start_override = NULL, el_skip_carryforward = 0, el_quota_cycle_april_year = '
                        . (int)$aprilYear . ' WHERE user_id = ' . (int)$userId
                    );
                    $accOverride = null;
                    $skipCarry = false;
                }
            }
        }

        $attendanceFrom = $yearStart;
        if ($accOverride !== null && strcmp($accOverride, $attendanceFrom) > 0) {
            $attendanceFrom = $accOverride;
        }

        $workingDays = 0;
        $st = $conn->prepare("SELECT COUNT(*) AS c FROM staff_attendance WHERE user_id = ? AND attendance_date BETWEEN ? AND ? AND status = 'Present'");
        if ($st) {
            $st->bind_param('iss', $userId, $attendanceFrom, $periodEnd);
            $st->execute();
            $res = $st->get_result();
            if ($res && ($row = $res->fetch_assoc())) {
                $workingDays = (int)($row['c'] ?? 0);
            }
            $st->close();
        }

        $earnedTotal = floor($workingDays / $workingDaysPerLeaveDay);
        if ($annualEntitlement > 0) {
            $earnedTotal = min($earnedTotal, (int)floor($annualEntitlement));
        }

        $prevWorkingDays = 0;
        $stPrev = $conn->prepare("SELECT COUNT(*) AS c FROM staff_attendance WHERE user_id = ? AND attendance_date BETWEEN ? AND ? AND status = 'Present'");
        if ($stPrev) {
            $stPrev->bind_param('iss', $userId, $prevYearStart, $prevYearEnd);
            $stPrev->execute();
            $resPrev = $stPrev->get_result();
            if ($resPrev && ($rowPrev = $resPrev->fetch_assoc())) {
                $prevWorkingDays = (int)($rowPrev['c'] ?? 0);
            }
            $stPrev->close();
        }

        $prevEarnedTotal = floor($prevWorkingDays / $workingDaysPerLeaveDay);
        if ($annualEntitlement > 0) {
            $prevEarnedTotal = min($prevEarnedTotal, (int)floor($annualEntitlement));
        }

        $prevUsedDays = 0.0;
        $stPrevUsed = $conn->prepare("SELECT COALESCE(SUM(COALESCE(no_of_days, 1)), 0) AS used_days FROM consultant_leave_applications WHERE user_id = ? AND leave_type = 'EL' AND status IN ('pending', 'approved') AND start_date BETWEEN ? AND ?");
        if ($stPrevUsed) {
            $stPrevUsed->bind_param('iss', $userId, $prevYearStart, $prevYearEnd);
            $stPrevUsed->execute();
            $resPrevUsed = $stPrevUsed->get_result();
            if ($resPrevUsed && ($rowPrevUsed = $resPrevUsed->fetch_assoc())) {
                $prevUsedDays = (float)($rowPrevUsed['used_days'] ?? 0);
            }
            $stPrevUsed->close();
        }

        $carryForward = 0.0;
        if (!$skipCarry) {
            $carryForward = max(0.0, (float)$prevEarnedTotal - $prevUsedDays);
            if ($maxCarryForwardDays > 0) {
                $carryForward = min($carryForward, $maxCarryForwardDays);
            }
        }

        $usedDays = 0.0;
        $st2 = $conn->prepare("SELECT COALESCE(SUM(COALESCE(no_of_days, 1)), 0) AS used_days FROM consultant_leave_applications WHERE user_id = ? AND leave_type = 'EL' AND status IN ('pending', 'approved') AND start_date BETWEEN ? AND ?");
        if ($st2) {
            $st2->bind_param('iss', $userId, $yearStart, $periodEnd);
            $st2->execute();
            $res2 = $st2->get_result();
            if ($res2 && ($row2 = $res2->fetch_assoc())) {
                $usedDays = (float)($row2['used_days'] ?? 0);
            }
            $st2->close();
        }

        $balance = max(0.0, (float)$carryForward + (float)$earnedTotal - $usedDays);

        $rhUsedDays = 0.0;
        $stRhUsed = $conn->prepare("SELECT COALESCE(SUM(COALESCE(no_of_days, 1)), 0) AS used_days FROM consultant_leave_applications WHERE user_id = ? AND leave_type = 'RH' AND status IN ('pending', 'approved') AND start_date BETWEEN ? AND ?");
        if ($stRhUsed) {
            $stRhUsed->bind_param('iss', $userId, $yearStart, $periodEnd);
            $stRhUsed->execute();
            $resRhUsed = $stRhUsed->get_result();
            if ($resRhUsed && ($rowRhUsed = $resRhUsed->fetch_assoc())) {
                $rhUsedDays = (float)($rowRhUsed['used_days'] ?? 0);
            }
            $stRhUsed->close();
        }
        $rhBalance = max(0.0, $restrictedHolidayDays - $rhUsedDays);

        // Optimized: Check if user exists in quota table, only ensure schema if query fails
        $q_existing = $conn->query("SELECT user_id FROM consultant_leave_quotas WHERE user_id = $userId LIMIT 1");
        if (!$q_existing) {
            leave_policy_ensure_quota_table($conn);
            $q_existing = $conn->query("SELECT user_id FROM consultant_leave_quotas WHERE user_id = $userId LIMIT 1");
        }

        if ($q_existing && $q_existing->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE consultant_leave_quotas SET el_balance = ?, rh_balance = ?, el_quota_cycle_april_year = ?, updated_at = NOW() WHERE user_id = ?");
            if ($stmt) {
                $stmt->bind_param('ddii', $balance, $rhBalance, $aprilYear, $userId);
                $stmt->execute();
                $stmt->close();
            }
        } else {
            $stmt = $conn->prepare("INSERT INTO consultant_leave_quotas (user_id, el_balance, rh_balance, sl_balance, el_quota_cycle_april_year) VALUES (?, ?, ?, 8.00, ?)");
            if ($stmt) {
                $stmt->bind_param('iddi', $userId, $balance, $rhBalance, $aprilYear);
                $stmt->execute();
                $stmt->close();
            }
        }

        return [
            'working_days' => $workingDays,
            'earned_total' => (float)$earnedTotal,
            'used_days' => (float)$usedDays,
            'carry_forward' => (float)$carryForward,
            'balance' => (float)$balance,
            'restricted_holidays_balance' => (float)$rhBalance,
            'role' => $resolvedRole,
        ];
    }
}

if (!function_exists('leave_policy_ensure_quota_table')) {
    function leave_policy_ensure_quota_table($conn) {
        if (!$conn || $conn->connect_error) return;
        $conn->query("CREATE TABLE IF NOT EXISTS consultant_leave_quotas (
            user_id INT PRIMARY KEY,
            el_balance DECIMAL(5,2) DEFAULT 12.00,
            rh_balance DECIMAL(5,2) DEFAULT 2.00,
            sl_balance DECIMAL(5,2) DEFAULT 8.00,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");
        $quotaRhCol = $conn->query("SHOW COLUMNS FROM consultant_leave_quotas LIKE 'rh_balance'");
        if (!$quotaRhCol || $quotaRhCol->num_rows === 0) {
            $conn->query("ALTER TABLE consultant_leave_quotas ADD COLUMN rh_balance DECIMAL(5,2) DEFAULT 2.00 AFTER el_balance");
        }
        $quotaCols = [
            'el_acc_start_override' => "ALTER TABLE consultant_leave_quotas ADD COLUMN el_acc_start_override DATE NULL DEFAULT NULL AFTER sl_balance",
            'el_skip_carryforward' => "ALTER TABLE consultant_leave_quotas ADD COLUMN el_skip_carryforward TINYINT(1) NOT NULL DEFAULT 0 AFTER el_acc_start_override",
            'el_quota_cycle_april_year' => "ALTER TABLE consultant_leave_quotas ADD COLUMN el_quota_cycle_april_year SMALLINT NULL DEFAULT NULL AFTER el_skip_carryforward",
        ];
        foreach ($quotaCols as $col => $sql) {
            $chk = $conn->query("SHOW COLUMNS FROM consultant_leave_quotas LIKE '" . $conn->real_escape_string($col) . "'");
            if (!$chk || $chk->num_rows === 0) {
                $conn->query($sql);
            }
        }
        $cmplCol = $conn->query("SHOW COLUMNS FROM consultant_leave_quotas LIKE 'cmpl_balance'");
        if (!$cmplCol || $cmplCol->num_rows === 0) {
            $conn->query("ALTER TABLE consultant_leave_quotas ADD COLUMN cmpl_balance DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER rh_balance");
        }
        $cmplExpCol = $conn->query("SHOW COLUMNS FROM consultant_leave_quotas LIKE 'cmpl_balance_expires_at'");
        if (!$cmplExpCol || $cmplExpCol->num_rows === 0) {
            $conn->query("ALTER TABLE consultant_leave_quotas ADD COLUMN cmpl_balance_expires_at DATETIME NULL DEFAULT NULL AFTER cmpl_balance");
        }
    }
}

if (!function_exists('leave_policy_cmpl_is_expired')) {
    function leave_policy_cmpl_is_expired(?string $expiresAt): bool
    {
        $expiresAt = trim((string)($expiresAt ?? ''));
        if ($expiresAt === '') {
            return false;
        }
        $ts = strtotime($expiresAt);

        return $ts !== false && $ts <= time();
    }
}

if (!function_exists('leave_policy_cmpl_effective_balance')) {
    /**
     * Complimentary balance available to apply (0 if expired). Optionally clears expired allocation in DB.
     */
    function leave_policy_cmpl_effective_balance(mysqli $conn, int $userId, bool $clearWhenExpired = true): float
    {
        if ($userId <= 0 || !$conn || $conn->connect_error) {
            return 0.0;
        }
        leave_policy_ensure_quota_table($conn);
        $st = $conn->prepare(
            'SELECT COALESCE(cmpl_balance, 0) AS bal, cmpl_balance_expires_at
             FROM consultant_leave_quotas WHERE user_id = ? LIMIT 1'
        );
        if (!$st) {
            return 0.0;
        }
        $st->bind_param('i', $userId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$row) {
            return 0.0;
        }
        $bal = (float)($row['bal'] ?? 0);
        if ($bal <= 0) {
            return 0.0;
        }
        $expiresAt = (string)($row['cmpl_balance_expires_at'] ?? '');
        if ($expiresAt !== '' && leave_policy_cmpl_is_expired($expiresAt)) {
            if ($clearWhenExpired) {
                $clr = $conn->prepare(
                    'UPDATE consultant_leave_quotas SET cmpl_balance = 0, cmpl_balance_expires_at = NULL WHERE user_id = ?'
                );
                if ($clr) {
                    $clr->bind_param('i', $userId);
                    $clr->execute();
                    $clr->close();
                }
            }

            return 0.0;
        }

        return $bal;
    }
}

if (!function_exists('leave_policy_cmpl_set_allocation')) {
    /** Set complimentary days; expiry is one calendar month from allocation when balance > 0. */
    function leave_policy_cmpl_set_allocation(mysqli $conn, int $userId, float $balance): bool
    {
        if ($userId <= 0 || !$conn || $conn->connect_error) {
            return false;
        }
        leave_policy_ensure_quota_table($conn);
        $conn->query("INSERT IGNORE INTO consultant_leave_quotas (user_id, cmpl_balance) VALUES ($userId, 0)");

        if ($balance <= 0) {
            $st = $conn->prepare(
                'UPDATE consultant_leave_quotas SET cmpl_balance = 0, cmpl_balance_expires_at = NULL WHERE user_id = ?'
            );
            if (!$st) {
                return false;
            }
            $st->bind_param('i', $userId);
            $ok = $st->execute();
            $st->close();

            return $ok;
        }

        $expiresAt = date('Y-m-d H:i:s', strtotime('+1 month'));
        $st = $conn->prepare(
            'UPDATE consultant_leave_quotas SET cmpl_balance = ?, cmpl_balance_expires_at = ? WHERE user_id = ?'
        );
        if (!$st) {
            return false;
        }
        $st->bind_param('dsi', $balance, $expiresAt, $userId);
        $ok = $st->execute();
        $st->close();

        return $ok;
    }
}

if (!function_exists('leave_policy_ensure_leave_type_cmpl')) {
    /** Allow CMPL (complimentary leave) in consultant_leave_applications.leave_type. */
    function leave_policy_ensure_leave_type_cmpl(mysqli $conn): void
    {
        if (!$conn || $conn->connect_error) {
            return;
        }
        $ltCol = $conn->query("SHOW COLUMNS FROM consultant_leave_applications LIKE 'leave_type'");
        if (!$ltCol || !($ltRow = $ltCol->fetch_assoc())) {
            return;
        }
        $typeDef = (string)($ltRow['Type'] ?? '');
        if (stripos($typeDef, "'CMPL'") !== false) {
            return;
        }
        if (stripos($typeDef, 'enum') !== false) {
            $conn->query("ALTER TABLE consultant_leave_applications MODIFY leave_type ENUM('EL','SL','RH','UPL','CMPL') NOT NULL");
        }
    }
}

if (!function_exists('leave_policy_format_days_value')) {
    function leave_policy_format_days_value($days): string
    {
        $value = (float) $days;
        $formatted = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }
}

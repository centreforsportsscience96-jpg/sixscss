<?php
/**
 * Shared leave policy settings for the leave application modal.
 * Stores one editable policy profile for the IT Support team.
 */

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
        ];
        foreach ($cols as $col => $sql) {
            $chk = $conn->query("SHOW COLUMNS FROM leave_policy_settings LIKE '" . $conn->real_escape_string($col) . "'");
            if (!$chk || $chk->num_rows === 0) {
                $conn->query($sql);
            }
        }

        $res = $conn->query("SELECT id FROM leave_policy_settings ORDER BY id ASC LIMIT 1");
        if (!$res || $res->num_rows === 0) {
            $stmt = $conn->prepare("INSERT INTO leave_policy_settings (policy_heading, policy_description, annual_entitlement_days, working_days_per_leave_day, entitlement_note, max_carryforward_days, carryforward_note, earned_leave_days, earned_leave_notice_days, restricted_holidays_days, restricted_holidays_note, sick_leave_days, sick_leave_requirement, unpaid_leave_text, unscheduled_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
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
                $updatedBy = 0;
                $stmt->bind_param('ssdisdsidissdssss', $heading, $description, $annual_entitlement_days, $working_days_per_leave_day, $entitlement_note, $max_carryforward_days, $carryforward_note, $el_days, $el_notice, $rh_days, $rh_note, $sl_days, $sl_req, $upl_text, $unscheduled);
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
            'updated_by' => null,
        ];

        if (!$conn || $conn->connect_error) {
            return $defaults;
        }

        // Optimized: Try to select first, only ensure table if it fails
        $res = $conn->query("SELECT policy_heading, policy_description, annual_entitlement_days, working_days_per_leave_day, entitlement_note, max_carryforward_days, carryforward_note, earned_leave_days, earned_leave_notice_days, restricted_holidays_days, restricted_holidays_note, sick_leave_days, sick_leave_requirement, unpaid_leave_text, unscheduled_note, updated_by FROM leave_policy_settings ORDER BY id ASC LIMIT 1");
        if (!$res) {
            leave_policy_ensure_table($conn);
            $res = $conn->query("SELECT policy_heading, policy_description, annual_entitlement_days, working_days_per_leave_day, entitlement_note, max_carryforward_days, carryforward_note, earned_leave_days, earned_leave_notice_days, restricted_holidays_days, restricted_holidays_note, sick_leave_days, sick_leave_requirement, unpaid_leave_text, unscheduled_note, updated_by FROM leave_policy_settings ORDER BY id ASC LIMIT 1");
        }

        if ($res && ($row = $res->fetch_assoc())) {
            $row['earned_leave_days'] = isset($row['annual_entitlement_days']) ? (float)$row['annual_entitlement_days'] : (float)($row['earned_leave_days'] ?? 12);
            $row['sick_leave_days'] = max(8.0, (float)($row['sick_leave_days'] ?? 8));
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
            $stmt = $conn->prepare("UPDATE leave_policy_settings SET policy_heading = ?, policy_description = ?, annual_entitlement_days = ?, working_days_per_leave_day = ?, entitlement_note = ?, max_carryforward_days = ?, carryforward_note = ?, earned_leave_days = ?, earned_leave_notice_days = ?, restricted_holidays_days = ?, restricted_holidays_note = ?, sick_leave_days = ?, sick_leave_requirement = ?, unpaid_leave_text = ?, unscheduled_note = ?, updated_by = ?, updated_at = NOW() WHERE id = ?");
            if (!$stmt) return false;
            $stmt->bind_param('ssdisdsdidisdssii', $heading, $description, $annual_entitlement_days, $working_days_per_leave_day, $entitlement_note, $max_carryforward_days, $carryforward_note, $el_days, $el_notice, $rh_days, $rh_note, $sl_days, $sl_req, $upl_text, $unscheduled, $updatedBy, $existingId);
        } else {
            $stmt = $conn->prepare("INSERT INTO leave_policy_settings (policy_heading, policy_description, annual_entitlement_days, working_days_per_leave_day, entitlement_note, max_carryforward_days, carryforward_note, earned_leave_days, earned_leave_notice_days, restricted_holidays_days, restricted_holidays_note, sick_leave_days, sick_leave_requirement, unpaid_leave_text, unscheduled_note, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) return false;
            $stmt->bind_param('ssdisdsdidisdsss', $heading, $description, $annual_entitlement_days, $working_days_per_leave_day, $entitlement_note, $max_carryforward_days, $carryforward_note, $el_days, $el_notice, $rh_days, $rh_note, $sl_days, $sl_req, $upl_text, $unscheduled, $updatedBy);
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
 * Leave policy year: 1 April through 31 March (Indian financial / academic style).
 * Returns date bounds for the cycle containing $ymd, and the previous cycle.
 *
 * @return array{cycle_start:string,cycle_end:string,prev_cycle_start:string,prev_cycle_end:string,april_start_year:int}
 */
if (!function_exists('leave_policy_leave_year_bounds')) {
    function leave_policy_leave_year_bounds(string $ymd): array {
        $ts = strtotime($ymd);
        if ($ts === false) {
            $ts = time();
        }
        $m = (int)date('n', $ts);
        $y = (int)date('Y', $ts);
        if ($m >= 4) {
            $startY = $y;
        } else {
            $startY = $y - 1;
        }
        $cycleStart = sprintf('%04d-04-01', $startY);
        $cycleEnd = sprintf('%04d-03-31', $startY + 1);
        $prevStart = sprintf('%04d-04-01', $startY - 1);
        $prevEnd = sprintf('%04d-03-31', $startY);
        return [
            'cycle_start' => $cycleStart,
            'cycle_end' => $cycleEnd,
            'prev_cycle_start' => $prevStart,
            'prev_cycle_end' => $prevEnd,
            'april_start_year' => $startY,
        ];
    }
}

/**
 * IT Support: for the current leave year, stop counting prior attendance toward EL earned,
 * drop carry-forward from the prior leave year, and re-sync balance from today onward.
 */
if (!function_exists('leave_policy_reset_user_el_accrual')) {
    function leave_policy_reset_user_el_accrual($conn, int $userId): bool {
        $userId = (int)$userId;
        if ($userId <= 0 || !$conn || $conn->connect_error) {
            return false;
        }
        leave_policy_ensure_quota_table($conn);
        $today = date('Y-m-d');
        $bounds = leave_policy_leave_year_bounds($today);
        $aprilYear = (int)$bounds['april_start_year'];
        $conn->query("INSERT IGNORE INTO consultant_leave_quotas (user_id) VALUES ($userId)");
        $st = $conn->prepare('UPDATE consultant_leave_quotas SET el_acc_start_override = ?, el_skip_carryforward = 1, el_quota_cycle_april_year = ?, updated_at = NOW() WHERE user_id = ?');
        if (!$st) {
            return false;
        }
        $st->bind_param('sii', $today, $aprilYear, $userId);
        $ok = $st->execute();
        $st->close();
        return (bool)$ok;
    }
}

if (!function_exists('leave_policy_sync_earned_leave_balance')) {
    function leave_policy_sync_earned_leave_balance($conn, $userId, $role = '', array $policy = null) {
        $userId = (int)$userId;
        if ($userId <= 0 || !$conn || $conn->connect_error) {
            return ['working_days' => 0, 'earned_total' => 0.0, 'used_days' => 0.0, 'carry_forward' => 0.0, 'balance' => 0.0];
        }

        if ($policy === null) {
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
        $bounds = leave_policy_leave_year_bounds($today);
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
            if ($storedAprilY !== $aprilYear) {
                $conn->query("UPDATE consultant_leave_quotas SET el_acc_start_override = NULL, el_skip_carryforward = 0, el_quota_cycle_april_year = " . (int)$aprilYear . " WHERE user_id = " . (int)$userId);
            } else {
                $rawO = $qf['el_acc_start_override'] ?? null;
                if ($rawO !== null && $rawO !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$rawO)) {
                    $accOverride = (string)$rawO;
                }
                $skipCarry = !empty($qf['el_skip_carryforward']);
            }
        }

        $attendanceFrom = $yearStart;
        if ($accOverride !== null && strcmp($accOverride, $yearStart) > 0) {
            $attendanceFrom = $accOverride;
        }

        $workingDays = 0;
        $st = $conn->prepare("SELECT COUNT(*) AS c FROM staff_attendance WHERE user_id = ? AND role = ? AND attendance_date BETWEEN ? AND ? AND status = 'Present'");
        if ($st) {
            $st->bind_param('isss', $userId, $resolvedRole, $attendanceFrom, $periodEnd);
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
        $stPrev = $conn->prepare("SELECT COUNT(*) AS c FROM staff_attendance WHERE user_id = ? AND role = ? AND attendance_date BETWEEN ? AND ? AND status = 'Present'");
        if ($stPrev) {
            $stPrev->bind_param('isss', $userId, $resolvedRole, $prevYearStart, $prevYearEnd);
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
        $stPrevUsed = $conn->prepare("SELECT COALESCE(SUM(COALESCE(no_of_days, 1)), 0) AS used_days FROM consultant_leave_applications WHERE user_id = ? AND role = ? AND leave_type = 'EL' AND status IN ('pending', 'approved') AND start_date BETWEEN ? AND ?");
        if ($stPrevUsed) {
            $stPrevUsed->bind_param('isss', $userId, $resolvedRole, $prevYearStart, $prevYearEnd);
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
        $st2 = $conn->prepare("SELECT COALESCE(SUM(COALESCE(no_of_days, 1)), 0) AS used_days FROM consultant_leave_applications WHERE user_id = ? AND role = ? AND leave_type = 'EL' AND status IN ('pending', 'approved') AND start_date BETWEEN ? AND ?");
        if ($st2) {
            $st2->bind_param('isss', $userId, $resolvedRole, $yearStart, $periodEnd);
            $st2->execute();
            $res2 = $st2->get_result();
            if ($res2 && ($row2 = $res2->fetch_assoc())) {
                $usedDays = (float)($row2['used_days'] ?? 0);
            }
            $st2->close();
        }

        $balance = max(0.0, (float)$carryForward + (float)$earnedTotal - $usedDays);

        $rhUsedDays = 0.0;
        $stRhUsed = $conn->prepare("SELECT COALESCE(SUM(COALESCE(no_of_days, 1)), 0) AS used_days FROM consultant_leave_applications WHERE user_id = ? AND role = ? AND leave_type = 'RH' AND status IN ('pending', 'approved') AND start_date BETWEEN ? AND ?");
        if ($stRhUsed) {
            $stRhUsed->bind_param('isss', $userId, $resolvedRole, $yearStart, $periodEnd);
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
    }
}

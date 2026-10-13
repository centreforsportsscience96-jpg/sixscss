<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
rbac_require_it_console_access();
require_once __DIR__ . '/includes/leave_policy_settings.php';
require_once __DIR__ . '/includes/national_holidays.php';
require_once __DIR__ . '/includes/office_locations.php';

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->query("SET time_zone = '+05:30'");

$currentHolidayYear = (int) date('Y');
national_holidays_seed_year($conn, $currentHolidayYear);

// Ensure declared holidays table exists with festival-name support
$conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
    holiday_date DATE NOT NULL,
    holiday_name VARCHAR(120) NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_holiday_date (holiday_date)
)");
$staffHolidayCol = $conn->query("SHOW COLUMNS FROM staff_holidays LIKE 'holiday_name'");
if (!$staffHolidayCol || $staffHolidayCol->num_rows === 0) {
    $conn->query("ALTER TABLE staff_holidays ADD COLUMN holiday_name VARCHAR(120) NULL DEFAULT '' AFTER holiday_date");
}

// Ensure attendance_rules table exists
$conn->query("CREATE TABLE IF NOT EXISTS attendance_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_name VARCHAR(120) NOT NULL,
    rule_description TEXT NULL,
    applicable_to VARCHAR(50) NOT NULL DEFAULT 'All',
    applicable_college VARCHAR(255) NULL DEFAULT NULL,
    rule_value VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_applicable (applicable_to),
    KEY idx_active (is_active)
)");
// Add applicable_college column for existing installations
$col_check = $conn->query("SHOW COLUMNS FROM attendance_rules LIKE 'applicable_college'");
if ($col_check && $col_check->num_rows === 0) {
    $conn->query("ALTER TABLE attendance_rules ADD COLUMN applicable_college VARCHAR(255) NULL DEFAULT NULL AFTER applicable_to");
}

// Colleges list (from intern registrations) for "Interns from specific college" rules
$colleges = [];
$cr = $conn->query("SELECT DISTINCT college FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND college IS NOT NULL AND TRIM(college) != '' ORDER BY college");
if ($cr && $cr->num_rows > 0) {
    while ($row = $cr->fetch_assoc())
        $colleges[] = $row['college'];
}

// Seed system rules (already enforced in attendance pages) if not present
$seed_check = $conn->query("SELECT 1 FROM attendance_rules WHERE rule_name = 'Attendance page visible from' LIMIT 1");
if (!$seed_check || $seed_check->num_rows === 0) {
    $system_rules = [
        [
            'Attendance page visible from',
            'My attendance page is visible only after 8:55 AM. Before that, users see a message that marking opens at 8:55 AM.',
            'All',
            '08:55',
        ],
        [
            'Mark attendance window',
            'Users can mark start of day only between 8:55 AM and 9:30 AM. After 9:30 AM they cannot mark start.',
            'All',
            '08:55 – 09:30',
        ],
        [
            'Absent after deadline',
            'If a user fails to mark attendance (start) before 9:30 AM, they are marked absent for that day.',
            'All',
            '09:30',
        ],
        [
            'Default end time',
            'Default end-of-day time is 7:00 PM. If a user does not mark end of day, the system uses 7:00 PM as their end time.',
            'All',
            '19:00',
        ],
    ];
    $ins = $conn->prepare("INSERT INTO attendance_rules (rule_name, rule_description, applicable_to, applicable_college, rule_value) VALUES (?, ?, ?, NULL, ?)");
    if ($ins) {
        foreach ($system_rules as $r) {
            $ins->bind_param("ssss", $r[0], $r[1], $r[2], $r[3]);
            $ins->execute();
        }
        $ins->close();
    }
}

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['declare_holidays'])) {
        $raw_dates = isset($_POST['holiday_dates']) && is_array($_POST['holiday_dates']) ? $_POST['holiday_dates'] : [];
        $raw_names = isset($_POST['holiday_names']) && is_array($_POST['holiday_names']) ? $_POST['holiday_names'] : [];
        $seen = [];
        $pairs = [];
        foreach ($raw_dates as $idx => $d) {
            $d = trim((string) $d);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))
                continue;
            if (isset($seen[$d]))
                continue;
            $seen[$d] = true;
            $name = trim((string) ($raw_names[$idx] ?? ''));
            $pairs[] = ['date' => $d, 'name' => $name];
        }

        if (empty($pairs)) {
            $error_msg = 'Please select at least one valid holiday date.';
        } else {
            // Ensure staff_holidays table has a holiday_name column
            $conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
                holiday_date DATE NOT NULL,
                holiday_name VARCHAR(120) NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uk_holiday_date (holiday_date)
            )");

            $colCheck = $conn->query("SHOW COLUMNS FROM staff_holidays LIKE 'holiday_name'");
            if (!$colCheck || $colCheck->num_rows === 0) {
                $conn->query("ALTER TABLE staff_holidays ADD COLUMN holiday_name VARCHAR(120) NULL DEFAULT '' AFTER holiday_date");
            }

            $ins = $conn->prepare("INSERT INTO staff_holidays (holiday_date, holiday_name) VALUES (?, ?) ON DUPLICATE KEY UPDATE holiday_name = VALUES(holiday_name)");
            if ($ins) {
                foreach ($pairs as $p) {
                    $ins->bind_param('ss', $p['date'], $p['name']);
                    $ins->execute();
                }
                $ins->close();
                $success_msg = 'Holidays declared successfully.';
            } else {
                $error_msg = 'Failed to save holidays.';
            }
        }
    } elseif (isset($_POST['update_declared_holiday'])) {
        $originalDate = trim((string) ($_POST['original_holiday_date'] ?? ''));
        $newDate = trim((string) ($_POST['edit_holiday_date'] ?? ''));
        $newName = trim((string) ($_POST['edit_holiday_name'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $originalDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate)) {
            $error_msg = 'Invalid holiday date provided for update.';
        } else {
            $newName = substr($newName, 0, 120);
            $canUpdate = true;
            if ($originalDate !== $newDate) {
                $existsStmt = $conn->prepare("SELECT 1 FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
                if ($existsStmt) {
                    $existsStmt->bind_param('s', $newDate);
                    $existsStmt->execute();
                    $existsRes = $existsStmt->get_result();
                    if ($existsRes && $existsRes->num_rows > 0) {
                        $canUpdate = false;
                        $error_msg = 'A declared holiday already exists on the selected date.';
                    }
                    $existsStmt->close();
                }
            }
            if ($canUpdate) {
                $upd = $conn->prepare("UPDATE staff_holidays SET holiday_date = ?, holiday_name = ? WHERE holiday_date = ? LIMIT 1");
                if ($upd) {
                    $upd->bind_param('sss', $newDate, $newName, $originalDate);
                    if ($upd->execute()) {
                        $success_msg = 'Declared holiday updated successfully.';
                    } else {
                        $error_msg = 'Failed to update declared holiday.';
                    }
                    $upd->close();
                } else {
                    $error_msg = 'Failed to update declared holiday.';
                }
            }
        }
    } elseif (isset($_POST['delete_declared_holiday_date'])) {
        $deleteDate = trim((string) ($_POST['delete_declared_holiday_date'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $deleteDate)) {
            $error_msg = 'Invalid holiday date selected for deletion.';
        } else {
            $del = $conn->prepare("DELETE FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
            if ($del) {
                $del->bind_param('s', $deleteDate);
                if ($del->execute()) {
                    $success_msg = 'Declared holiday removed successfully.';
                } else {
                    $error_msg = 'Failed to remove declared holiday.';
                }
                $del->close();
            } else {
                $error_msg = 'Failed to remove declared holiday.';
            }
        }
    } elseif (isset($_POST['save_national_holidays'])) {
        national_holidays_ensure_table($conn);
        $submitted = isset($_POST['national_holiday_dates']) && is_array($_POST['national_holiday_dates']) ? $_POST['national_holiday_dates'] : [];
        $defs = national_holidays_get_defaults();
        $ok = true;
        $stmt = $conn->prepare("INSERT INTO national_holidays (holiday_key, holiday_name, holiday_date, is_active) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE holiday_name = VALUES(holiday_name), holiday_date = VALUES(holiday_date), is_active = 1");
        if ($stmt) {
            foreach ($defs as $def) {
                $key = $currentHolidayYear . '_' . $def['key'];
                $name = $def['name'];
                $date = trim((string) ($submitted[$def['key']] ?? ''));
                if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    $ok = false;
                    break;
                }
                $stmt->bind_param('sss', $key, $name, $date);
                if (!$stmt->execute()) {
                    $ok = false;
                    break;
                }
            }
            $stmt->close();
        } else {
            $ok = false;
        }

        if ($ok) {
            $success_msg = 'National holidays updated successfully.';
        } else {
            $error_msg = 'Could not save national holidays.';
        }
    } elseif (isset($_POST['save_leave_policy'])) {
        $policy_heading = trim($_POST['policy_heading'] ?? '');
        $policy_description = trim($_POST['policy_description'] ?? '');
        $annual_entitlement_days = (float) ($_POST['annual_entitlement_days'] ?? 12);
        $working_days_per_leave_day = (int) ($_POST['working_days_per_leave_day'] ?? 20);
        $entitlement_note = trim($_POST['entitlement_note'] ?? '');
        $max_carryforward_days = (float) ($_POST['max_carryforward_days'] ?? 30);
        $carryforward_note = trim($_POST['carryforward_note'] ?? '');
        $earned_leave_days = (float) ($_POST['earned_leave_days'] ?? 15);
        $earned_leave_notice_days = (int) ($_POST['earned_leave_notice_days'] ?? 7);
        $restricted_holidays_days = (float) ($_POST['restricted_holidays_days'] ?? 2);
        $restricted_holidays_note = trim($_POST['restricted_holidays_note'] ?? '');
        $sick_leave_days = (float) ($_POST['sick_leave_days'] ?? 8);
        $sick_leave_requirement = trim($_POST['sick_leave_requirement'] ?? 'medical certificate mandatory');
        $unpaid_leave_text = trim($_POST['unpaid_leave_text'] ?? 'otherwise UPL');
        $unscheduled_note = trim($_POST['unscheduled_note'] ?? '');

        if ($annual_entitlement_days < 0 || $working_days_per_leave_day < 1 || $earned_leave_days < 0 || $restricted_holidays_days < 0 || $sick_leave_days < 0 || $earned_leave_notice_days < 0 || $max_carryforward_days < 0) {
            $error_msg = 'Leave policy values must be non-negative.';
        } else {
            $cycle_preserve = leave_policy_get_settings($conn);
            $settings = [
                'policy_heading' => $policy_heading,
                'policy_description' => $policy_description,
                'annual_entitlement_days' => $annual_entitlement_days,
                'working_days_per_leave_day' => $working_days_per_leave_day,
                'entitlement_note' => $entitlement_note,
                'max_carryforward_days' => $max_carryforward_days,
                'carryforward_note' => $carryforward_note,
                'earned_leave_days' => $earned_leave_days,
                'earned_leave_notice_days' => $earned_leave_notice_days,
                'restricted_holidays_days' => $restricted_holidays_days,
                'restricted_holidays_note' => $restricted_holidays_note,
                'sick_leave_days' => $sick_leave_days,
                'sick_leave_requirement' => $sick_leave_requirement,
                'unpaid_leave_text' => $unpaid_leave_text,
                'unscheduled_note' => $unscheduled_note,
                'leave_cycle_start_month' => (int) ($cycle_preserve['leave_cycle_start_month'] ?? 4),
                'leave_cycle_start_day' => (int) ($cycle_preserve['leave_cycle_start_day'] ?? 1),
            ];
            if (leave_policy_save_settings($conn, $settings, (int) ($_SESSION['user_id'] ?? 0))) {
                $success_msg = 'Leave policy updated successfully.';
            } else {
                $error_msg = 'Could not save leave policy.';
            }
        }
    } elseif (isset($_POST['bulk_fix_it_support_el'])) {
        // Bulk repair: correct wrongly-stored role='Admin' rows for IT Support/Frontdesk/Super Admin
        // users (bug in save_it_staff_attendance.php / ajax_import_staff_attendance.php — all three
        // roles were collapsed into 'Admin' at write time, now fixed at the source), then resync EL.
        $policy_for_bulk = leave_policy_get_settings($conn);
        $fixRoles = ['IT Support', 'Frontdesk', 'Super Admin'];
        $bulkUsers = [];
        $roleQ = $conn->prepare("SELECT id, role, COALESCE(full_name, username) AS name FROM users WHERE role = ? AND is_active = 1");
        if ($roleQ) {
            foreach ($fixRoles as $fixRole) {
                $roleQ->bind_param('s', $fixRole);
                $roleQ->execute();
                $rRes = $roleQ->get_result();
                while ($rRow = $rRes->fetch_assoc()) {
                    $bulkUsers[] = $rRow;
                }
            }
            $roleQ->close();
        }
        $fixedTotal = 0;
        foreach ($bulkUsers as $bUser) {
            $bUid = (int) $bUser['id'];
            $bRole = (string) $bUser['role'];
            // Step 1: correct any rows saved with role='Admin' that should be this user's real role.
            $bUpd = $conn->prepare("UPDATE staff_attendance SET role = ?, updated_at = NOW() WHERE user_id = ? AND role = 'Admin'");
            if ($bUpd) {
                $bUpd->bind_param('si', $bRole, $bUid);
                $bUpd->execute();
                $fixedTotal += max(0, (int) $bUpd->affected_rows);
                $bUpd->close();
            }
            // Step 2: resync EL balance
            leave_policy_sync_earned_leave_balance($conn, $bUid, $bRole, $policy_for_bulk);
        }
        $success_msg = 'EL accrual fixed and synced for ' . count($bulkUsers) . ' IT Support/Frontdesk/Super Admin user(s). Corrected ' . $fixedTotal . ' attendance record(s) with wrong role. All balances are now up to date.';
    } elseif (isset($_POST['reset_el_accrual_user'])) {
        $uid = (int) ($_POST['reset_el_user_id'] ?? 0);
        if ($uid <= 0) {
            $error_msg = 'Select a user to reset earned leave accrual.';
        } else {
            $roleStmt = $conn->prepare("SELECT role FROM users WHERE id = ? AND role IN ('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'Centre Head', 'IT Support', 'Super Admin') LIMIT 1");
            $roleOk = false;
            $roleVal = '';
            if ($roleStmt) {
                $roleStmt->bind_param('i', $uid);
                $roleStmt->execute();
                $roleRes = $roleStmt->get_result();
                if ($roleRes && ($rr = $roleRes->fetch_assoc())) {
                    $roleOk = true;
                    $roleVal = (string) ($rr['role'] ?? '');
                }
                $roleStmt->close();
            }
            if (!$roleOk) {
                $error_msg = 'Invalid user for EL accrual reset.';
            } elseif (leave_policy_reset_user_el_accrual($conn, $uid)) {
                $policy_for_sync = leave_policy_get_settings($conn);
                leave_policy_sync_earned_leave_balance($conn, $uid, $roleVal, $policy_for_sync);
                $bounds_msg = leave_policy_user_leave_year_bounds($conn, $uid, date('Y-m-d'), $policy_for_sync);
                $range_msg = leave_policy_format_leave_cycle_range($bounds_msg);
                $success_msg = 'Earned leave accrual was reset for the selected user. Their EL balance now follows attendance from today within their leave year'
                    . ($range_msg !== '' ? ' (' . $range_msg . ')' : '')
                    . ', with no carry-forward from the previous leave year.';
            } else {
                $error_msg = 'Could not reset earned leave accrual.';
            }
        }
    } elseif (isset($_POST['add_rule'])) {
        $rule_name = trim($_POST['rule_name'] ?? '');
        $rule_description = trim($_POST['rule_description'] ?? '');
        $applicable_to = trim($_POST['applicable_to'] ?? 'All');
        $applicable_college = ($applicable_to === 'Interns' && !empty(trim($_POST['applicable_college'] ?? ''))) ? trim($_POST['applicable_college']) : null;
        $rule_value = trim($_POST['rule_value'] ?? '');
        if ($rule_name !== '') {
            $stmt = $conn->prepare("INSERT INTO attendance_rules (rule_name, rule_description, applicable_to, applicable_college, rule_value) VALUES (?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("sssss", $rule_name, $rule_description, $applicable_to, $applicable_college, $rule_value);
                if ($stmt->execute()) {
                    $success_msg = 'Attendance rule added successfully.';
                } else {
                    $error_msg = 'Could not save rule.';
                }
                $stmt->close();
            } else {
                $error_msg = 'Database error.';
            }
        } else {
            $error_msg = 'Rule name is required.';
        }
    } elseif (isset($_POST['delete_rule_id'])) {
        $id = (int) $_POST['delete_rule_id'];
        if ($id > 0) {
            $conn->query("DELETE FROM attendance_rules WHERE id = " . $id);
            $success_msg = 'Rule removed.';
        }
    } elseif (isset($_POST['toggle_rule_id'])) {
        $id = (int) $_POST['toggle_rule_id'];
        if ($id > 0) {
            $conn->query("UPDATE attendance_rules SET is_active = NOT is_active WHERE id = " . $id);
            $success_msg = 'Rule updated.';
        }
    } elseif (isset($_POST['update_rule']) && isset($_POST['edit_rule_id'])) {
        $id = (int) $_POST['edit_rule_id'];
        $rule_name = trim($_POST['rule_name'] ?? '');
        $rule_description = trim($_POST['rule_description'] ?? '');
        $applicable_to = trim($_POST['applicable_to'] ?? 'All');
        $applicable_college = ($applicable_to === 'Interns' && !empty(trim($_POST['applicable_college'] ?? ''))) ? trim($_POST['applicable_college']) : null;
        $rule_value = trim($_POST['rule_value'] ?? '');
        if ($id > 0 && $rule_name !== '') {
            $stmt = $conn->prepare("UPDATE attendance_rules SET rule_name = ?, rule_description = ?, applicable_to = ?, applicable_college = ?, rule_value = ?, is_active = 1, updated_at = NOW() WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("sssssi", $rule_name, $rule_description, $applicable_to, $applicable_college, $rule_value, $id);
                if ($stmt->execute()) {
                    $success_msg = 'Rule updated and set to active. It will now apply across the software.';
                } else {
                    $error_msg = 'Could not update rule.';
                }
                $stmt->close();
            } else {
                $error_msg = 'Database error.';
            }
        } else {
            $error_msg = $id <= 0 ? 'Invalid rule.' : 'Rule name is required.';
        }
    } elseif (isset($_POST['update_attendance_deadline_settings'])) {
        if (rbac_session_effective_role() === 'IT Support') {
            $raw_time = $_POST['deadline_time'] ?? '09:30';
            if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $raw_time, $m)) {
                $deadline = $m[1] . ':' . $m[2] . ':00';
            } else {
                $deadline = '09:30:00';
            }
            
            $raw_afternoon_time = $_POST['afternoon_deadline_time'] ?? '14:00';
            if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $raw_afternoon_time, $m)) {
                $afternoon_deadline = $m[1] . ':' . $m[2] . ':00';
            } else {
                $afternoon_deadline = '14:00:00';
            }
            
            $enabled = isset($_POST['restriction_enabled']) ? 1 : 0;
            
            $stmt = $conn->prepare("UPDATE attendance_deadline_config SET deadline_time = ?, afternoon_deadline_time = ?, restriction_enabled = ? WHERE id = 1");
            if ($stmt) {
                $stmt->bind_param("ssi", $deadline, $afternoon_deadline, $enabled);
                if ($stmt->execute()) {
                    $success_msg = "Attendance access settings saved successfully.";
                } else {
                    $error_msg = "Failed to save settings.";
                }
                $stmt->close();
            } else {
                $error_msg = "Failed to save settings.";
            }
            
            require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
            $afternoon_users = isset($_POST['afternoon_users']) && is_array($_POST['afternoon_users']) ? $_POST['afternoon_users'] : [];
            attendance_set_afternoon_shift_users($conn, $afternoon_users);
            
            $weekly_schedule = isset($_POST['weekly_schedule']) && is_array($_POST['weekly_schedule']) ? $_POST['weekly_schedule'] : [];
            attendance_set_weekly_schedule($conn, $weekly_schedule);
        } else {
            $error_msg = "Unauthorized: Only IT Support can update settings.";
        }
    }
}
require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
$deadline_settings = attendance_get_deadline_settings($conn);
$afternoon_users_list = attendance_get_afternoon_shift_users($conn);
$weekly_schedule_settings = attendance_get_weekly_schedule($conn);

$specialist_users = [];
$sp_res = $conn->query("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS staff_name FROM users u LEFT JOIN user_profiles up ON up.user_id = u.id WHERE u.role = 'Specialist' ORDER BY staff_name ASC");
if ($sp_res) {
    while ($sp_row = $sp_res->fetch_assoc()) {
        $specialist_users[] = $sp_row;
    }
}


$rules = [];
$res = $conn->query("SELECT id, rule_name, rule_description, applicable_to, applicable_college, rule_value, is_active, created_at FROM attendance_rules ORDER BY created_at DESC");
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc())
        $rules[] = $row;
}

$leave_policy = leave_policy_get_settings($conn);
$leave_year_bounds = leave_policy_leave_year_bounds(date('Y-m-d'), $leave_policy);
$leave_year_label = leave_policy_format_leave_cycle_range($leave_year_bounds);
$leave_cycle_anchor_phrase = leave_policy_cycle_anchor_phrase($leave_policy);
$el_reset_staff_options = [];
$stElStaff = $conn->query("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS staff_name, u.role FROM users u LEFT JOIN user_profiles up ON up.user_id = u.id WHERE u.role IN ('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'Centre Head', 'IT Support', 'Super Admin') ORDER BY staff_name ASC");
if ($stElStaff) {
    while ($er = $stElStaff->fetch_assoc()) {
        $el_reset_staff_options[] = $er;
    }
}
$policy_heading = (string) ($leave_policy['policy_heading'] ?? 'CSSB Consultant Leave Policy');
$policy_description = (string) ($leave_policy['policy_description'] ?? 'Annual entitlement is 12 days, earned gradually at 1 day for every 20 working days. SL 8 days/year (medical certificate mandatory); otherwise UPL.');
$annual_entitlement_days = (float) ($leave_policy['annual_entitlement_days'] ?? ($leave_policy['earned_leave_days'] ?? 12));
$working_days_per_leave_day = max(1, (int) ($leave_policy['working_days_per_leave_day'] ?? 20));
$entitlement_note = (string) ($leave_policy['entitlement_note'] ?? 'Earned gradually: 1 day of EL for every 20 working days completed. Example: 100 working days = 5 days of EL.');
$max_carryforward_days = (float) ($leave_policy['max_carryforward_days'] ?? 30);
$carryforward_note = (string) ($leave_policy['carryforward_note'] ?? 'Carry forward: Up to 30 days of unused EL can be carried to the next year. Any unused balance beyond 30 days will be forfeited.');
$earned_leave_days = (float) ($leave_policy['earned_leave_days'] ?? $annual_entitlement_days);
$earned_leave_notice_days = max(0, (int) ($leave_policy['earned_leave_notice_days'] ?? 7));
$restricted_holidays_days = max(0, (float) ($leave_policy['restricted_holidays_days'] ?? 2));
$restricted_holidays_note = (string) ($leave_policy['restricted_holidays_note'] ?? 'Restricted holidays: 2 days per year for any two festivals of choice, excluding declared holidays.');
$sick_leave_days = max(8.0, (float) ($leave_policy['sick_leave_days'] ?? 8));
$sick_leave_requirement = (string) ($leave_policy['sick_leave_requirement'] ?? 'medical certificate mandatory');
$unpaid_leave_text = (string) ($leave_policy['unpaid_leave_text'] ?? 'otherwise UPL');
$unscheduled_note = (string) ($leave_policy['unscheduled_note'] ?? 'Leave without prior notice (EL) or without medical certificate (SL) is treated as Unpaid Leave (UPL) with payout deduction.');
$national_holiday_rows = national_holidays_fetch_year($conn, $currentHolidayYear);
$national_holiday_dates = [];
foreach ($national_holiday_rows as $holiday_row) {
    $national_holiday_dates[(string) ($holiday_row['holiday_key'] ?? '')] = (string) ($holiday_row['holiday_date'] ?? '');
}
$declared_holiday_rows = [];
$dhr = $conn->query("SELECT holiday_date, holiday_name FROM staff_holidays ORDER BY holiday_date ASC");
if ($dhr) {
    while ($row = $dhr->fetch_assoc())
        $declared_holiday_rows[] = $row;
}
$office_locations_all = office_locations_get_all($conn);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Attendance – IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        ::-webkit-scrollbar {
            height: 6px;
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $it_nav_active = 'attendance';
    $it_on_dashboard = false;
    require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Attendance';
        $it_header_subtitle = 'Control attendance for all roles and manage attendance rules.';
        $it_header_extra = '<a href="it_dashboard.php" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6">
            <?php if ($success_msg): ?>
                <div class="mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl">
                    <?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl">
                    <?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <!-- Tabs Navigation -->
            <div class="mb-6 flex flex-wrap gap-2 bg-slate-100/60 p-1.5 rounded-xl border border-slate-200/50 max-w-fit">
                <button type="button" class="js-tab-btn px-4 py-2 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer whitespace-nowrap rounded-lg text-slate-500 hover:text-slate-800" data-tab="control">Attendance Control</button>
                <?php if (rbac_session_effective_role() === 'IT Support'): ?>
                    <button type="button" class="js-tab-btn px-4 py-2 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer whitespace-nowrap rounded-lg text-slate-500 hover:text-slate-800" data-tab="lockout">Access Deadlines</button>
                <?php endif; ?>
                <button type="button" class="js-tab-btn px-4 py-2 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer whitespace-nowrap rounded-lg text-slate-500 hover:text-slate-800" data-tab="locations">Office Locations</button>
                <button type="button" class="js-tab-btn px-4 py-2 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer whitespace-nowrap rounded-lg text-slate-500 hover:text-slate-800" data-tab="national-holidays">National Holidays</button>
                <button type="button" class="js-tab-btn px-4 py-2 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer whitespace-nowrap rounded-lg text-slate-500 hover:text-slate-800" data-tab="leave-policies">Leave Policies</button>
                <button type="button" class="js-tab-btn px-4 py-2 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer whitespace-nowrap rounded-lg text-slate-500 hover:text-slate-800" data-tab="rules">Attendance Rules</button>
            </div>

            <div id="tab-content-control" class="js-tab-content hidden">
                <div class="mb-8 bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                    <h2 class="text-lg font-black text-slate-800 border-b border-slate-100 pb-2 mb-4">Attendance control</h2>
                    <p class="text-slate-500 text-sm mb-4">View and manage attendance by role. Use the links below to open the relevant attendance pages.</p>
                    <div class="flex flex-wrap gap-4">
                        <a href="it_staff_attendance.php" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition text-sm font-semibold shadow-sm">Admin / Staff Attendance</a>
                        <a href="it_interns_attendance.php" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition text-sm font-semibold shadow-sm">Interns List &amp; Attendance</a>
                    </div>
                    <div class="mt-5 flex flex-wrap gap-4 items-center">
                        <button type="button" id="btnDeclareHolidays" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-sm font-semibold transition shadow-sm">Declare holidays</button>
                        <p class="text-slate-400 text-sm">Holiday dates will override Absent in Staff Attendance and Super Admin export.</p>
                    </div>

                    <div class="mt-6 border border-slate-200 rounded-xl overflow-hidden">
                        <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
                            <h3 class="text-sm font-black text-slate-700">All declared holidays</h3>
                            <span class="text-xs text-slate-500 font-semibold"><?php echo count($declared_holiday_rows); ?> total</span>
                        </div>
                        <?php if (!empty($declared_holiday_rows)): ?>
                            <div class="divide-y divide-slate-100 bg-white">
                                <?php foreach ($declared_holiday_rows as $declared_row):
                                    $declared_date_raw = (string) ($declared_row['holiday_date'] ?? '');
                                    $declared_name = trim((string) ($declared_row['holiday_name'] ?? ''));
                                    $declared_date_label = $declared_date_raw !== '' ? date('d M, Y', strtotime($declared_date_raw)) : '';
                                    ?>
                                    <div class="px-4 py-3 flex items-center justify-between gap-3">
                                        <form method="post" class="min-w-0 flex-1 flex flex-wrap items-center gap-2">
                                            <input type="hidden" name="update_declared_holiday" value="1">
                                            <input type="hidden" name="original_holiday_date" value="<?php echo htmlspecialchars($declared_date_raw, ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="date" name="edit_holiday_date" value="<?php echo htmlspecialchars($declared_date_raw, ENT_QUOTES, 'UTF-8'); ?>" required class="px-3 py-1.5 text-xs border border-slate-200 rounded-lg text-slate-700 bg-white">
                                            <input type="text" name="edit_holiday_name" value="<?php echo htmlspecialchars($declared_name, ENT_QUOTES, 'UTF-8'); ?>" maxlength="120" placeholder="Festival name" class="min-w-[170px] flex-1 px-3 py-1.5 text-xs border border-slate-200 rounded-lg text-slate-700 bg-white">
                                            <button type="submit" class="px-3 py-1.5 text-xs rounded-lg border border-blue-200 bg-blue-50 text-blue-600 hover:bg-blue-100 font-semibold transition">Update</button>
                                        </form>
                                        <form method="post" class="shrink-0" onsubmit="return confirm('Delete this declared holiday?');">
                                            <input type="hidden" name="delete_declared_holiday_date" value="<?php echo htmlspecialchars($declared_date_raw, ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="px-3 py-1.5 text-xs rounded-lg border border-red-200 bg-red-50 text-red-600 hover:bg-red-100 font-semibold transition">Delete</button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="px-4 py-4 bg-white text-sm text-slate-500">No declared holidays yet.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div> <!-- End tab-content-control -->

            <?php if (rbac_session_effective_role() === 'IT Support'): ?>
            <div id="tab-content-lockout" class="js-tab-content hidden">
                <div class="mb-8 bg-white rounded-2xl border border-slate-100 p-6 shadow-sm animate-in">
                    <h2 class="text-lg font-black text-slate-800 border-b border-slate-100 pb-2 mb-4">Attendance Access Settings</h2>
                    <p class="text-slate-500 text-sm mb-4">Configure the daily attendance deadline restriction for Specialists.</p>
                    
                    <form id="attendance-deadline-form" method="POST" class="space-y-4 max-w-md">
                        <input type="hidden" name="update_attendance_deadline_settings" value="1">
                        
                        <div class="flex flex-col gap-1.5">
                            <label class="text-xs font-semibold text-slate-600">Morning Shift Deadline (Daily Cutoff Time)</label>
                            <input type="time" name="deadline_time" required
                                   value="<?php echo htmlspecialchars(isset($deadline_settings['deadline_time']) ? substr($deadline_settings['deadline_time'], 0, 5) : '09:30'); ?>"
                                   class="px-4 py-2 border border-slate-200 rounded-lg text-slate-700 bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition text-sm">
                        </div>
                    
                    <div class="flex flex-col gap-1.5">
                        <label class="text-xs font-semibold text-slate-600">Afternoon Shift Deadline (Daily Cutoff Time)</label>
                        <input type="time" name="afternoon_deadline_time" required
                               value="<?php echo htmlspecialchars(isset($deadline_settings['afternoon_deadline_time']) ? substr($deadline_settings['afternoon_deadline_time'], 0, 5) : '14:00'); ?>"
                               class="px-4 py-2 border border-slate-200 rounded-lg text-slate-700 bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition text-sm">
                    </div>

                    <div class="flex flex-col gap-2">
                        <label class="text-xs font-semibold text-slate-600">Assign Specialists to Afternoon Shift</label>
                        <div class="border border-slate-200 rounded-xl p-4 max-h-48 overflow-y-auto space-y-2.5 bg-slate-50/50">
                            <?php if (empty($specialist_users)): ?>
                                <p class="text-xs text-slate-400">No Specialist records found.</p>
                            <?php else: ?>
                                <?php foreach ($specialist_users as $sp): 
                                    $is_checked = in_array((int)$sp['id'], $afternoon_users_list, true);
                                ?>
                                    <label class="flex items-center gap-3 text-xs font-medium text-slate-700 cursor-pointer select-none">
                                        <input type="checkbox" name="afternoon_users[]" value="<?php echo $sp['id']; ?>"
                                               <?php echo $is_checked ? 'checked' : ''; ?>
                                               class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                        <span><?php echo htmlspecialchars($sp['staff_name']); ?> (ID: #<?php echo $sp['id']; ?>)</span>
                                    </label>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="flex flex-col gap-2">
                        <label class="text-xs font-semibold text-slate-600">Weekly Cutoff Overrides (Leave blank to use default shift deadlines)</label>
                        <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white shadow-sm p-4">
                            <table class="w-full text-left text-xs border-collapse">
                                <thead>
                                    <tr class="border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                        <th class="pb-2">Day of Week</th>
                                        <th class="pb-2 text-center">Morning Cutoff</th>
                                        <th class="pb-2 text-center">Afternoon Cutoff</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                                    <?php 
                                    $weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
                                    foreach ($weekdays as $day):
                                        $m_time = isset($weekly_schedule_settings['morning'][$day]) ? substr($weekly_schedule_settings['morning'][$day], 0, 5) : '';
                                        $a_time = isset($weekly_schedule_settings['afternoon'][$day]) ? substr($weekly_schedule_settings['afternoon'][$day], 0, 5) : '';
                                    ?>
                                        <tr>
                                            <td class="py-2.5 font-bold"><?php echo $day; ?></td>
                                            <td class="py-2.5 text-center">
                                                <input type="time" name="weekly_schedule[morning][<?php echo $day; ?>]" 
                                                       value="<?php echo htmlspecialchars($m_time); ?>"
                                                       class="px-2 py-1 text-xs border border-slate-200 rounded bg-white outline-none w-28 text-center focus:ring-1 focus:ring-blue-500">
                                            </td>
                                            <td class="py-2.5 text-center">
                                                <input type="time" name="weekly_schedule[afternoon][<?php echo $day; ?>]" 
                                                       value="<?php echo htmlspecialchars($a_time); ?>"
                                                       class="px-2 py-1 text-xs border border-slate-200 rounded bg-white outline-none w-28 text-center focus:ring-1 focus:ring-blue-500">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <div class="flex items-center justify-between p-4 bg-slate-50 border border-slate-100 rounded-xl">
                        <div class="flex flex-col gap-0.5">
                            <span class="text-xs font-semibold text-slate-800">Enable Attendance Restriction</span>
                            <span class="text-[10px] text-slate-400">Lock Specialist dashboard if checked in late</span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="restriction_enabled" value="1" 
                                   class="sr-only peer" <?php echo !empty($deadline_settings['restriction_enabled']) ? 'checked' : ''; ?>>
                            <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-600"></div>
                        </label>
                    </div>
                    
                    <div class="p-4 bg-blue-50 border border-blue-100 rounded-xl">
                        <p class="text-xs text-blue-800 leading-relaxed font-semibold">
                            Employees must mark their attendance before the configured deadline. If they fail to do so, attendance will be locked and dashboard access will be restricted until IT Support grants access. Afternoon shift members will be evaluated against the Afternoon Shift Deadline.
                        </p>
                    </div>
                    
                    <div class="pt-3">
                        <button type="submit" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-sm hover:shadow transition-all uppercase tracking-wider">Save Settings</button>
                    </div>
                </form>
            </div>
            </div> <!-- End tab-content-lockout -->
            <?php endif; ?>

            <!-- Office Locations Management -->
            <div id="tab-content-locations" class="js-tab-content hidden">

            <!-- Geo-Fencing Setup (100m Perimeter) Card -->
            <div class="mb-8 bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
                <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-blue-50/60 via-white to-slate-50">
                    <div class="flex flex-wrap justify-between items-center gap-3">
                        <div>
                            <div class="flex items-center gap-2 mb-1">
                                <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-blue-600 text-white text-xs font-black shadow-sm">📍</span>
                                <h2 class="text-lg font-black text-slate-800">Geo-Fencing Configuration</h2>
                                <span id="geoFencePerimeterBadge" class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-100 text-blue-700 border border-blue-200">100m Perimeter</span>
                            </div>
                            <p class="text-slate-500 text-sm">Select an office location and configure its GPS coordinates and allowed perimeter radius. When staff mark <strong class="text-slate-700">"In Office"</strong> or <strong class="text-slate-700">"Return to Office"</strong> on the My Attendance page, they must be within the configured perimeter radius of the location.</p>
                        </div>
                    </div>
                </div>

                <div class="p-6 bg-slate-50/50">
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                        <!-- Location Dropdown -->
                        <div class="md:col-span-4">
                            <label for="geoFenceLocationSelect" class="block text-slate-700 text-xs font-bold uppercase tracking-wider mb-1.5">Select Office Location</label>
                            <select id="geoFenceLocationSelect" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 font-semibold focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition shadow-sm text-sm">
                                <option value="">— Select Location —</option>
                                <?php foreach ($office_locations_all as $ol): ?>
                                    <option value="<?php echo (int)$ol['id']; ?>"
                                            data-name="<?php echo htmlspecialchars($ol['location_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-lat="<?php echo $ol['latitude'] !== null ? htmlspecialchars((string)$ol['latitude'], ENT_QUOTES, 'UTF-8') : ''; ?>"
                                            data-lng="<?php echo $ol['longitude'] !== null ? htmlspecialchars((string)$ol['longitude'], ENT_QUOTES, 'UTF-8') : ''; ?>"
                                            data-radius="<?php echo (int)($ol['geofence_radius'] ?: 100); ?>">
                                        <?php echo htmlspecialchars($ol['location_name']); ?> <?php echo $ol['latitude'] !== null ? '📍 (Configured - ' . (int)($ol['geofence_radius'] ?: 100) . 'm)' : '(No GPS)'; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Latitude -->
                        <div class="md:col-span-3">
                            <label for="geoFenceLatitude" class="block text-slate-700 text-xs font-bold uppercase tracking-wider mb-1.5">Latitude Co-ordinate</label>
                            <input type="number" step="any" id="geoFenceLatitude" placeholder="e.g. 12.97160000"
                                   class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 font-mono text-sm focus:ring-2 focus:ring-blue-500 outline-none transition shadow-sm">
                        </div>

                        <!-- Longitude -->
                        <div class="md:col-span-3">
                            <label for="geoFenceLongitude" class="block text-slate-700 text-xs font-bold uppercase tracking-wider mb-1.5">Longitude Co-ordinate</label>
                            <input type="number" step="any" id="geoFenceLongitude" placeholder="e.g. 77.59460000"
                                   class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 font-mono text-sm focus:ring-2 focus:ring-blue-500 outline-none transition shadow-sm">
                        </div>

                        <!-- Allowed Radius (Editable) -->
                        <div class="md:col-span-2">
                            <label for="geoFenceRadius" class="block text-slate-700 text-xs font-bold uppercase tracking-wider mb-1.5">Allowed Radius</label>
                            <div class="relative">
                                <input type="number" min="10" max="50000" step="5" id="geoFenceRadius" placeholder="100" value="100"
                                       class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 font-bold text-sm focus:ring-2 focus:ring-blue-500 outline-none transition shadow-sm pr-16 text-center">
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400 pointer-events-none">meters</span>
                            </div>
                        </div>
                    </div>

                    <!-- Actions & Status row -->
                    <div class="mt-5 flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-200/70">
                        <div class="flex items-center gap-2" id="geoFenceCurrentStatusWrap">
                            <span id="geoFenceStatusBadge" class="text-xs font-semibold text-slate-500 italic">Select a location above to view or update its co-ordinates and allowed radius.</span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" id="btnUseCurrentGps"
                                     class="px-4 py-2.5 bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5">
                                <span>📡</span> Get Current Device GPS
                            </button>
                            <button type="button" id="btnSaveGeoFenceCoords"
                                    class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5 tracking-wider uppercase">
                                <span>💾</span> Save Geo-Fence Co-ordinates
                            </button>
                        </div>
                    </div>

                    <div id="geoFenceFeedbackMsg" class="mt-3 p-3 rounded-xl text-xs font-semibold hidden"></div>
                </div>

                <div class="p-4 bg-blue-50/70 border-t border-blue-100 flex items-start gap-3">
                    <span class="text-base text-blue-600">ℹ️</span>
                    <p class="text-xs text-blue-900 leading-relaxed font-medium">
                        <strong>Geo-Fencing Rule:</strong> Geo-fencing is activated strictly when staff or specialists mark <strong>"In Office"</strong> or <strong>"Return to Office"</strong>. When clicked, their current location is checked against the configured perimeter radius. Other attendance actions (Out of Office, Leave, End of Day) are unrestricted.
                    </p>
                </div>
            </div>

            <!-- In Office locations list -->
            <div class="mb-8 bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
                <div class="p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-4">
                    <div>
                        <h2 class="text-lg font-black text-slate-800">In Office Locations Registry</h2>
                        <p class="text-slate-500 text-sm">Manage the dropdown values and active status shown in My Attendance.</p>
                    </div>
                    <button type="button" id="btnAddOfficeLocation"
                        class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg transition shadow-sm text-sm">+
                        Add location</button>
                </div>

                <!-- Add location inline form -->
                <div id="addOfficeLocationForm" class="hidden p-6 border-b border-slate-100 bg-slate-50">
                    <h3 class="text-sm font-bold text-slate-800 mb-3">New location</h3>
                    <div class="flex flex-wrap items-end gap-3 max-w-3xl">
                        <div class="flex-1 min-w-[200px]">
                            <label class="block text-slate-600 text-xs font-semibold mb-1">Location name</label>
                            <input type="text" id="newOfficeLocationName" maxlength="255" required
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                                placeholder="e.g. CSS Koramangala">
                        </div>
                        <div class="min-w-[130px]">
                            <label class="block text-slate-600 text-xs font-semibold mb-1">Latitude (optional)</label>
                            <input type="number" step="any" id="newOfficeLocationLat" placeholder="e.g. 12.9716"
                                class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none text-sm font-mono">
                        </div>
                        <div class="min-w-[130px]">
                            <label class="block text-slate-600 text-xs font-semibold mb-1">Longitude (optional)</label>
                            <input type="number" step="any" id="newOfficeLocationLng" placeholder="e.g. 77.5946"
                                class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none text-sm font-mono">
                        </div>
                        <div class="min-w-[120px]">
                            <label class="block text-slate-600 text-xs font-semibold mb-1">Radius (meters)</label>
                            <input type="number" min="10" step="5" id="newOfficeLocationRadius" placeholder="100" value="100"
                                class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none text-sm font-bold text-center">
                        </div>
                        <button type="button" id="btnSaveNewOfficeLocation"
                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg transition text-sm">Save</button>
                        <button type="button" id="btnCancelAddOfficeLocation"
                            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 font-semibold rounded-lg transition text-sm">Cancel</button>
                    </div>
                    <div id="addOfficeLocationMsg" class="mt-2 text-sm hidden"></div>
                </div>

                <!-- Locations table -->
                <div class="divide-y divide-slate-100 bg-white" id="officeLocationsListWrap">
                    <?php if (empty($office_locations_all)): ?>
                        <div class="px-6 py-4 text-sm text-slate-500" id="officeLocationsEmpty">No office locations
                            configured yet. Click "+ Add location" to create one.</div>
                    <?php else: ?>
                        <?php foreach ($office_locations_all as $ol): ?>
                            <div class="px-6 py-3 flex items-center justify-between gap-3 group office-location-row"
                                data-id="<?php echo (int) $ol['id']; ?>"
                                data-name="<?php echo htmlspecialchars($ol['location_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-lat="<?php echo $ol['latitude'] !== null ? htmlspecialchars((string)$ol['latitude'], ENT_QUOTES, 'UTF-8') : ''; ?>"
                                data-lng="<?php echo $ol['longitude'] !== null ? htmlspecialchars((string)$ol['longitude'], ENT_QUOTES, 'UTF-8') : ''; ?>"
                                data-radius="<?php echo (int)($ol['geofence_radius'] ?: 100); ?>">
                                <div class="flex items-center gap-3 min-w-0 flex-1 flex-wrap">
                                    <span
                                        class="office-loc-name font-semibold text-sm text-slate-700"><?php echo htmlspecialchars($ol['location_name']); ?></span>
                                    <span
                                        class="px-2 py-0.5 rounded text-[0.65rem] font-bold <?php echo (int) $ol['is_active'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'; ?>">
                                        <?php echo (int) $ol['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                    <?php if ($ol['latitude'] !== null && $ol['longitude'] !== null): ?>
                                        <span class="px-2.5 py-0.5 rounded text-[0.7rem] font-mono font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                            📍 <?php echo number_format((float)$ol['latitude'], 6) . ', ' . number_format((float)$ol['longitude'], 6); ?> (<?php echo (int)($ol['geofence_radius'] ?: 100); ?>m)
                                        </span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 rounded text-[0.65rem] font-medium bg-slate-100 text-slate-400">
                                            No GPS co-ordinates
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <button type="button"
                                        class="office-loc-edit px-3 py-1.5 text-xs rounded-lg border border-blue-200 bg-blue-50 text-blue-600 hover:bg-blue-100 font-semibold transition"
                                        data-id="<?php echo (int) $ol['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($ol['location_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-lat="<?php echo $ol['latitude'] !== null ? htmlspecialchars((string)$ol['latitude'], ENT_QUOTES, 'UTF-8') : ''; ?>"
                                        data-lng="<?php echo $ol['longitude'] !== null ? htmlspecialchars((string)$ol['longitude'], ENT_QUOTES, 'UTF-8') : ''; ?>"
                                        data-radius="<?php echo (int)($ol['geofence_radius'] ?: 100); ?>">Edit</button>
                                    <button type="button"
                                        class="office-loc-toggle px-3 py-1.5 text-xs rounded-lg border font-semibold transition <?php echo (int) $ol['is_active'] ? 'border-amber-200 bg-amber-50 text-amber-600 hover:bg-amber-100' : 'border-emerald-200 bg-emerald-50 text-emerald-600 hover:bg-emerald-100'; ?>"
                                        data-id="<?php echo (int) $ol['id']; ?>">
                                        <?php echo (int) $ol['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                    </button>
                                    <button type="button"
                                        class="office-loc-delete px-3 py-1.5 text-xs rounded-lg border border-red-200 bg-red-50 text-red-600 hover:bg-red-100 font-semibold transition"
                                        data-id="<?php echo (int) $ol['id']; ?>">Delete</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Edit modal (inline) -->
                <div id="editOfficeLocationModal" class="fixed inset-0 z-50 hidden" aria-modal="true" role="dialog">
                    <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" id="editOfficeLocBackdrop"></div>
                    <div class="relative z-10 min-h-full flex items-center justify-center p-4">
                        <div
                            class="w-full max-w-sm rounded-2xl border border-slate-100 bg-white shadow-2xl overflow-hidden">
                            <div
                                class="px-5 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50">
                                <h3 class="text-sm font-bold text-slate-800">Edit location</h3>
                                <button type="button" id="btnCloseEditOfficeLoc"
                                    class="text-slate-400 hover:text-slate-600 transition">✕</button>
                            </div>
                            <div class="p-5 space-y-4">
                                <input type="hidden" id="editOfficeLocId" value="">
                                <div>
                                    <label class="block text-slate-600 text-xs font-semibold mb-1">Location name</label>
                                    <input type="text" id="editOfficeLocName" maxlength="255"
                                        class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none text-sm">
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-slate-600 text-xs font-semibold mb-1">Latitude</label>
                                        <input type="number" step="any" id="editOfficeLocLat" placeholder="e.g. 12.9716"
                                            class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none text-xs font-mono">
                                    </div>
                                    <div>
                                        <label class="block text-slate-600 text-xs font-semibold mb-1">Longitude</label>
                                        <input type="number" step="any" id="editOfficeLocLng" placeholder="e.g. 77.5946"
                                            class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none text-xs font-mono">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-slate-600 text-xs font-semibold mb-1">Allowed Radius (meters)</label>
                                    <input type="number" min="10" step="5" id="editOfficeLocRadius" placeholder="100" value="100"
                                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold">
                                </div>
                                <div id="editOfficeLocMsg" class="text-sm hidden"></div>
                                <div class="flex justify-end gap-2">
                                    <button type="button" id="btnCancelEditOfficeLoc"
                                        class="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold text-sm transition">Cancel</button>
                                    <button type="button" id="btnSaveEditOfficeLoc"
                                        class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm transition shadow-sm">Save
                                        changes</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-3 bg-slate-50 border-t border-slate-100">
                    <p class="text-xs text-slate-400">"Other" is always shown as the last option. Active locations
                        appear in the dropdown across all attendance pages.</p>
                </div>
            </div>
            </div> <!-- End tab-content-locations -->

            <div id="tab-content-national-holidays" class="js-tab-content hidden">
            <div class="mb-8 bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
                <div class="p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-4">
                    <div>
                        <h2 class="text-lg font-black text-slate-800">Mandatory national holidays</h2>
                        <p class="text-slate-500 text-sm">Edit these dates in IT Support. They apply to all employees
                            and recur every year.</p>
                    </div>
                    <span
                        class="px-3 py-1 rounded-full bg-amber-100 text-amber-700 text-xs font-bold uppercase tracking-widest">3
                        days</span>
                </div>
                <form method="post" class="p-6 space-y-4">
                    <input type="hidden" name="save_national_holidays" value="1">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Republic Day</label>
                            <input type="date" name="national_holiday_dates[republic_day]"
                                value="<?php echo htmlspecialchars($national_holiday_dates['republic_day'] ?? ($currentHolidayYear . '-01-26')); ?>"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Independence Day</label>
                            <input type="date" name="national_holiday_dates[independence_day]"
                                value="<?php echo htmlspecialchars($national_holiday_dates['independence_day'] ?? ($currentHolidayYear . '-08-15')); ?>"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Gandhi Jayanti</label>
                            <input type="date" name="national_holiday_dates[gandhi_jayanti]"
                                value="<?php echo htmlspecialchars($national_holiday_dates['gandhi_jayanti'] ?? ($currentHolidayYear . '-10-02')); ?>"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <button type="submit"
                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-semibold transition shadow-sm">Save
                            national holidays</button>
                        <p class="text-slate-400 text-sm">These dates will be shown as holidays on all attendance pages.
                        </p>
                    </div>
                </form>
            </div>
            </div> <!-- End tab-content-national-holidays -->
 
            <div id="tab-content-leave-policies" class="js-tab-content hidden">
            <div id="leave-policies"
                class="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm mb-8">
                <div class="p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-4">
                    <div>
                        <h2 class="text-lg font-black text-slate-800">Leave policies</h2>
                        <p class="text-slate-500 text-sm">Edit the leave policy text and thresholds used by IT Support
                            and other leave forms. Accrual, carry-forward, EL/RH usage, and sick/casual (SL) quotas use
                            the leave year <strong
                                class="text-slate-700"><?php echo htmlspecialchars($leave_year_label); ?></strong>
                            (cycle starts <?php echo htmlspecialchars($leave_cycle_anchor_phrase); ?> each year). To
                            change the start date, use <a href="it_leave_management.php?tab=calendar"
                                class="text-blue-600 font-semibold hover:underline">Leave calendar cycle</a>.</p>
                    </div>
                </div>
                <div class="p-6 grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <form method="post" class="space-y-4">
                        <input type="hidden" name="save_leave_policy" value="1">
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Policy heading</label>
                            <input type="text" name="policy_heading"
                                value="<?php echo htmlspecialchars($policy_heading); ?>"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Policy description</label>
                            <textarea name="policy_description" rows="3"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none resize-none"><?php echo htmlspecialchars($policy_description); ?></textarea>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-slate-600 text-sm font-semibold mb-1">Annual entitlement
                                    days</label>
                                <input type="number" step="0.5" min="0" name="annual_entitlement_days"
                                    value="<?php echo htmlspecialchars((string) $annual_entitlement_days); ?>"
                                    class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>
                            <div>
                                <label class="block text-slate-600 text-sm font-semibold mb-1">Working days per EL
                                    day</label>
                                <input type="number" step="1" min="1" name="working_days_per_leave_day"
                                    value="<?php echo (int) $working_days_per_leave_day; ?>"
                                    class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>
                            <div>
                                <label class="block text-slate-600 text-sm font-semibold mb-1">EL notice days</label>
                                <input type="number" step="1" min="0" name="earned_leave_notice_days"
                                    value="<?php echo (int) $earned_leave_notice_days; ?>"
                                    class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-slate-600 text-sm font-semibold mb-1">Restricted holidays
                                    days</label>
                                <input type="number" step="0.5" min="0" name="restricted_holidays_days"
                                    value="<?php echo htmlspecialchars((string) $restricted_holidays_days); ?>"
                                    class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Accrual note</label>
                            <textarea name="entitlement_note" rows="3"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none resize-none"><?php echo htmlspecialchars($entitlement_note); ?></textarea>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-slate-600 text-sm font-semibold mb-1">Max carry forward
                                    days</label>
                                <input type="number" step="0.5" min="0" name="max_carryforward_days"
                                    value="<?php echo htmlspecialchars((string) $max_carryforward_days); ?>"
                                    class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                                <p class="text-slate-400 text-xs mt-1">Maximum days that can be carried from previous
                                    year (e.g., 30)</p>
                            </div>
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Carry forward note</label>
                            <textarea name="carryforward_note" rows="3"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none resize-none"><?php echo htmlspecialchars($carryforward_note); ?></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Restricted holidays
                                note</label>
                            <textarea name="restricted_holidays_note" rows="3"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none resize-none"><?php echo htmlspecialchars($restricted_holidays_note); ?></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Sick/Casual leave days per
                                year</label>
                            <input type="number" step="0.5" min="0" name="sick_leave_days"
                                value="<?php echo htmlspecialchars((string) $sick_leave_days); ?>"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                            <p class="text-slate-400 text-xs mt-1">Editable annual quota for Sick/Casual leave used
                                across IT Support leave forms.</p>
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">SL requirement text</label>
                            <input type="text" name="sick_leave_requirement"
                                value="<?php echo htmlspecialchars($sick_leave_requirement); ?>"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">UPL label text</label>
                            <input type="text" name="unpaid_leave_text"
                                value="<?php echo htmlspecialchars($unpaid_leave_text); ?>"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Unscheduled note</label>
                            <textarea name="unscheduled_note" rows="3"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none resize-none"><?php echo htmlspecialchars($unscheduled_note); ?></textarea>
                        </div>
                        <div class="flex flex-wrap gap-3 pt-2">
                            <button type="submit"
                                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-semibold transition shadow-sm">Save
                                leave policy</button>
                        </div>
                    </form>

                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                        <h3 class="text-sm font-black uppercase tracking-widest text-slate-500 mb-4">Current preview
                        </h3>
                        <div class="space-y-3 text-sm text-slate-600 leading-relaxed">
                            <p class="font-bold text-slate-800"><?php echo htmlspecialchars($policy_heading); ?></p>
                            <p><?php echo htmlspecialchars($policy_description); ?></p>
                            <ul class="list-disc ml-5 space-y-1">
                                <li>Annual entitlement:
                                    <?php echo htmlspecialchars(rtrim(rtrim(number_format($annual_entitlement_days, 2, '.', ''), '0'), '.')); ?>
                                    days.</li>
                                <li>Accrual: 1 EL day for every <?php echo (int) $working_days_per_leave_day; ?> working
                                    days.</li>
                                <li>Earned Leave label:
                                    <?php echo htmlspecialchars(rtrim(rtrim(number_format($earned_leave_days, 2, '.', ''), '0'), '.')); ?>
                                    days/year.</li>
                                <li>Earned Leave notice: <?php echo (int) $earned_leave_notice_days; ?> days.</li>
                                <li>Restricted holidays:
                                    <?php echo htmlspecialchars(rtrim(rtrim(number_format($restricted_holidays_days, 2, '.', ''), '0'), '.')); ?>
                                    days/year.</li>
                                <li>Carry forward: Max
                                    <?php echo htmlspecialchars(rtrim(rtrim(number_format($max_carryforward_days, 2, '.', ''), '0'), '.')); ?>
                                    days can be carried to next year.</li>
                                <li>Sick/Casual Leave:
                                    <?php echo htmlspecialchars(rtrim(rtrim(number_format($sick_leave_days, 2, '.', ''), '0'), '.')); ?>
                                    days/year.</li>
                                <li>SL requirement: <?php echo htmlspecialchars($sick_leave_requirement); ?>.</li>
                                <li>UPL: <?php echo htmlspecialchars($unpaid_leave_text); ?>.</li>
                            </ul>
                            <p class="text-slate-500"><strong>Accrual:</strong>
                                <?php echo htmlspecialchars($entitlement_note); ?></p>
                            <p class="text-slate-500"><strong>Carry Forward:</strong>
                                <?php echo htmlspecialchars($carryforward_note); ?></p>
                            <p class="text-slate-500"><strong>Restricted Holidays:</strong>
                                <?php echo htmlspecialchars($restricted_holidays_note); ?></p>
                            <p class="text-slate-500"><?php echo htmlspecialchars($unscheduled_note); ?></p>
                        </div>
                    </div>

                    <div class="lg:col-span-2 border-t border-slate-100 pt-6 mt-2">
                        <!-- Bulk Fix: correct wrong role stored in staff_attendance and resync all IT Support EL -->
                        <div class="mb-6 p-4 rounded-xl border border-amber-200 bg-amber-50">
                            <h3 class="text-sm font-black text-slate-800 mb-1">Fix &amp; Sync EL for IT Support,
                                Frontdesk &amp; Super Admin staff</h3>
                            <p class="text-slate-500 text-sm mb-3">If IT Support, Frontdesk, or Super Admin staff show 0
                                EL despite having 20+ working days, click this to correct attendance records
                                (mis-stored as role='Admin') and resync leave balances for all of them at once.</p>
                            <form method="post"
                                onsubmit="return confirm('Fix and sync EL accrual for ALL IT Support, Frontdesk, and Super Admin staff?');">
                                <input type="hidden" name="bulk_fix_it_support_el" value="1">
                                <button type="submit"
                                    class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-sm font-semibold transition shadow-sm">Fix
                                    &amp; Sync EL for IT Support, Frontdesk &amp; Super Admin</button>
                            </form>
                        </div>

                        <h3 class="text-sm font-black text-slate-800 mb-2">Reset earned leave (EL) for a user</h3>
                        <p class="text-slate-500 text-sm mb-4">Quick reset: attendance from <strong
                                class="text-slate-700">today</strong> only within the current leave year
                            (<?php echo htmlspecialchars($leave_year_label); ?>). For probation with a <strong>specific
                                start date</strong> and a personal anniversary cycle, use <a
                                href="it_leave_management.php?tab=probation"
                                class="text-blue-600 font-semibold hover:underline">Probation cycles</a> instead.</p>
                        <form method="post" class="flex flex-wrap items-end gap-3"
                            onsubmit="return confirm('Reset EL accrual for this user for the current leave year?');">
                            <input type="hidden" name="reset_el_accrual_user" value="1">
                            <div class="min-w-[220px] flex-1">
                                <label class="block text-slate-600 text-xs font-semibold mb-1">User</label>
                                <select name="reset_el_user_id" required
                                    class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">Select user...</option>
                                    <?php foreach ($el_reset_staff_options as $eso): ?>
                                        <option value="<?php echo (int) $eso['id']; ?>">
                                            <?php echo htmlspecialchars((string) ($eso['staff_name'] ?? '') . ' — ' . (string) ($eso['role'] ?? '')); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit"
                                class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-sm font-semibold transition shadow-sm shrink-0">Reset
                                EL accrual</button>
                        </form>
                    </div>
                </div>
            </div>
            </div> <!-- End tab-content-leave-policies -->

            <div id="tab-content-rules" class="js-tab-content hidden">
            <div class="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
                <div class="p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-4">
                    <h2 class="text-lg font-black text-slate-800">Attendance rules</h2>
                    <button type="button" id="btnAddRule"
                        class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg transition shadow-sm">Add
                        Attendance rules</button>
                </div>

                <div id="addRuleForm" class="hidden p-6 border-b border-slate-100 bg-slate-50">
                    <h3 class="text-md font-bold text-slate-800 mb-4">New attendance rule</h3>
                    <form method="post" class="space-y-4 max-w-xl">
                        <input type="hidden" name="add_rule" value="1">
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Rule name</label>
                            <input type="text" name="rule_name" required
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none"
                                placeholder="e.g. Mark present window start">
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Description
                                (optional)</label>
                            <textarea name="rule_description" rows="2"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none resize-none"
                                placeholder="When staff can mark attendance start..."></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Applies to</label>
                            <select name="applicable_to" id="add_applicable_to"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="All">All</option>
                                <option value="Interns">Interns</option>
                                <option value="Specialist">Specialist</option>
                                <option value="Admin">Admin</option>
                            </select>
                        </div>
                        <div id="add_college_wrap" class="hidden">
                            <label class="block text-slate-600 text-sm font-semibold mb-1">College (optional)</label>
                            <select name="applicable_college" id="add_applicable_college"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="">All colleges</option>
                                <?php foreach ($colleges as $c): ?>
                                    <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="text-slate-400 text-xs mt-1">Leave as "All colleges" to apply to all interns, or
                                pick a college to apply only to interns from that college.</p>
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Value (optional)</label>
                            <div class="flex">
                                <input type="text" name="rule_value" id="add_rule_value"
                                    class="flex-1 px-4 py-2 bg-white border border-slate-200 rounded-l-lg rounded-r-none text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none border-r-0"
                                    placeholder="e.g. 08:55">
                                <div class="relative flex-shrink-0">
                                    <input type="time" id="add_value_time_picker"
                                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                                        style="min-width: 44px; min-height: 42px;" title="Choose time"
                                        aria-label="Choose time">
                                    <span
                                        class="value-time-icon flex items-center justify-center px-3 py-2 bg-white border border-slate-200 rounded-r-lg text-slate-400 pointer-events-none"
                                        aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <button type="submit"
                                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg transition">Save
                                rule</button>
                            <button type="button" id="btnCancelRule"
                                class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 font-semibold rounded-lg transition">Cancel</button>
                        </div>
                    </form>
                </div>

                <div id="editRuleForm" class="hidden p-6 border-b border-slate-100 bg-slate-50">
                    <h3 class="text-md font-bold text-slate-800 mb-4">Edit attendance rule</h3>
                    <form method="post" class="space-y-4 max-w-xl" id="formEditRule">
                        <input type="hidden" name="update_rule" value="1">
                        <input type="hidden" name="edit_rule_id" id="edit_rule_id" value="">
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Rule name</label>
                            <input type="text" name="rule_name" id="edit_rule_name" required
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none"
                                placeholder="e.g. Mark present window start">
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Description
                                (optional)</label>
                            <textarea name="rule_description" id="edit_rule_description" rows="2"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none resize-none"
                                placeholder="When staff can mark attendance start..."></textarea>
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Applies to</label>
                            <select name="applicable_to" id="edit_applicable_to"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="All">All</option>
                                <option value="Interns">Interns</option>
                                <option value="Specialist">Specialist</option>
                                <option value="Admin">Admin</option>
                            </select>
                        </div>
                        <div id="edit_college_wrap" class="hidden">
                            <label class="block text-slate-600 text-sm font-semibold mb-1">College (optional)</label>
                            <select name="applicable_college" id="edit_applicable_college"
                                class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="">All colleges</option>
                                <?php foreach ($colleges as $c): ?>
                                    <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="text-slate-400 text-xs mt-1">Leave as "All colleges" to apply to all interns, or
                                pick a college to apply only to interns from that college.</p>
                        </div>
                        <div>
                            <label class="block text-slate-600 text-sm font-semibold mb-1">Value (optional)</label>
                            <div class="flex">
                                <input type="text" name="rule_value" id="edit_rule_value"
                                    class="flex-1 px-4 py-2 bg-white border border-slate-200 rounded-l-lg rounded-r-none text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none border-r-0"
                                    placeholder="e.g. 08:55">
                                <div class="relative flex-shrink-0">
                                    <input type="time" id="edit_value_time_picker"
                                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                                        style="min-width: 44px; min-height: 42px;" title="Choose time"
                                        aria-label="Choose time">
                                    <span
                                        class="value-time-icon flex items-center justify-center px-3 py-2 bg-white border border-slate-200 rounded-r-lg text-slate-400 pointer-events-none"
                                        aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <button type="submit"
                                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg transition">Save
                                changes (rule will be active)</button>
                            <button type="button" id="btnCancelEditRule"
                                class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 font-semibold rounded-lg transition">Cancel</button>
                        </div>
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr
                                class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-100">
                                <th class="p-4 font-semibold">Rule name</th>
                                <th class="p-4 font-semibold">Description</th>
                                <th class="p-4 font-semibold">Applies to</th>
                                <th class="p-4 font-semibold">Value</th>
                                <th class="p-4 font-semibold">Status</th>
                                <th class="p-4 font-semibold text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-sm">
                            <?php if (empty($rules)): ?>
                                <tr>
                                    <td colspan="6" class="p-8 text-center text-slate-500">No attendance rules yet. Click
                                        <strong>Add Attendance rules</strong> to create one.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rules as $r): ?>
                                    <tr class="hover:bg-slate-50">
                                        <td class="p-4 font-semibold text-slate-800">
                                            <?php echo htmlspecialchars($r['rule_name']); ?></td>
                                        <td class="p-4 text-slate-500">
                                            <?php echo htmlspecialchars($r['rule_description'] ?? '—'); ?></td>
                                        <td class="p-4 text-slate-500"><?php
                                        $applies_display = $r['applicable_to'];
                                        if ($r['applicable_to'] === 'Interns' && !empty(trim($r['applicable_college'] ?? ''))) {
                                            $applies_display .= ' (' . htmlspecialchars($r['applicable_college']) . ')';
                                        }
                                        echo $applies_display;
                                        ?></td>
                                        <td class="p-4 text-slate-500"><?php echo htmlspecialchars($r['rule_value'] ?? '—'); ?>
                                        </td>
                                        <td class="p-4">
                                            <span
                                                class="px-2 py-1 rounded text-xs font-semibold <?php echo (int) $r['is_active'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'; ?>">
                                                <?php echo (int) $r['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td class="p-4 text-right font-medium">
                                            <button type="button"
                                                class="text-amber-600 hover:text-amber-800 text-sm transition edit-rule-btn"
                                                data-id="<?php echo (int) $r['id']; ?>"
                                                data-name="<?php echo htmlspecialchars($r['rule_name']); ?>"
                                                data-desc="<?php echo htmlspecialchars($r['rule_description'] ?? ''); ?>"
                                                data-applies="<?php echo htmlspecialchars($r['applicable_to']); ?>"
                                                data-college="<?php echo htmlspecialchars($r['applicable_college'] ?? ''); ?>"
                                                data-value="<?php echo htmlspecialchars($r['rule_value'] ?? ''); ?>">Edit</button>
                                            <form method="post" class="inline-block ml-3"
                                                onsubmit="return confirm('Toggle active status?');">
                                                <input type="hidden" name="toggle_rule_id" value="<?php echo (int) $r['id']; ?>">
                                                <button type="submit"
                                                    class="text-blue-600 hover:text-blue-800 text-sm transition"><?php echo (int) $r['is_active'] ? 'Deactivate' : 'Activate'; ?></button>
                                            </form>
                                            <form method="post" class="inline-block ml-3"
                                                onsubmit="return confirm('Remove this rule?');">
                                                <input type="hidden" name="delete_rule_id" value="<?php echo (int) $r['id']; ?>">
                                                <button type="submit"
                                                    class="text-red-600 hover:text-red-800 text-sm transition">Remove</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            </div> <!-- End tab-content-rules -->
        </div>
    </main>

    <!-- Declare holidays modal -->
    <div id="holidayModal" class="fixed inset-0 z-50 hidden" aria-modal="true" role="dialog">
        <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" id="holidayModalBackdrop"></div>
        <div class="relative z-10 min-h-full flex items-center justify-center p-4">
            <div class="w-full max-w-md rounded-2xl border border-slate-100 bg-white shadow-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50">
                    <h3 class="text-lg font-bold text-slate-800">Declare holidays</h3>
                    <button type="button" id="btnCancelHolidayModal"
                        class="text-slate-400 hover:text-slate-600 transition">✕</button>
                </div>
                <form method="post" class="p-5 space-y-4" id="holidayDeclareForm">
                    <input type="hidden" name="declare_holidays" value="1">
                    <div>
                        <label class="block text-sm font-semibold text-slate-600 mb-2">Select dates</label>
                        <div id="holidayDatesWrap" class="space-y-2"></div>
                        <button type="button" id="btnAddHolidayDate"
                            class="mt-3 px-3 py-2 bg-slate-50 border border-slate-200 hover:bg-slate-100 text-slate-700 font-medium rounded-lg text-sm transition tracking-tight">
                            + Add date
                        </button>
                        <p class="text-slate-400 text-xs mt-2">These dates will override Staff Attendance “Absent” as
                            “Holiday”.</p>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" id="btnCancelHoliday"
                            class="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold transition">Cancel</button>
                        <button type="submit"
                            class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 shadow-sm text-white font-semibold transition">
                            Declare
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Tab switching logic
            var activeTab = localStorage.getItem('it_attendance_active_tab') || 'control';
            var urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('tab')) {
                activeTab = urlParams.get('tab');
            }
            
            function switchTab(tabName) {
                localStorage.setItem('it_attendance_active_tab', tabName);
                
                document.querySelectorAll('.js-tab-btn').forEach(function (btn) {
                    if (btn.getAttribute('data-tab') === tabName) {
                        btn.className = "js-tab-btn px-4 py-2 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer whitespace-nowrap rounded-lg bg-white text-blue-600 shadow-sm border border-slate-200/50";
                    } else {
                        btn.className = "js-tab-btn px-4 py-2 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer whitespace-nowrap rounded-lg text-slate-500 hover:text-slate-800";
                    }
                });
                
                document.querySelectorAll('.js-tab-content').forEach(function (content) {
                    if (content.id === 'tab-content-' + tabName) {
                        content.style.setProperty('display', 'block', 'important');
                        content.classList.remove('hidden');
                    } else {
                        content.style.setProperty('display', 'none', 'important');
                        content.classList.add('hidden');
                    }
                });
            }
            
            document.querySelectorAll('.js-tab-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    switchTab(this.getAttribute('data-tab'));
                });
            });
            
            switchTab(activeTab);

            var btnAdd = document.getElementById('btnAddRule');
            var btnCancel = document.getElementById('btnCancelRule');
            var formBlock = document.getElementById('addRuleForm');
            var editFormBlock = document.getElementById('editRuleForm');
            if (btnAdd && formBlock) {
                btnAdd.addEventListener('click', function () {
                    editFormBlock.classList.add('hidden');
                    formBlock.classList.remove('hidden');
                });
            }
            if (btnCancel && formBlock) {
                btnCancel.addEventListener('click', function () {
                    formBlock.classList.add('hidden');
                });
            }
            document.getElementById('btnCancelEditRule').addEventListener('click', function () {
                if (editFormBlock) editFormBlock.classList.add('hidden');
            });
            var addTimePicker = document.getElementById('add_value_time_picker');
            var addValueInput = document.getElementById('add_rule_value');
            var editTimePicker = document.getElementById('edit_value_time_picker');
            var editValueInput = document.getElementById('edit_rule_value');

            function syncTimePickerFromValue(timeInput, valueInput) {
                if (!timeInput || !valueInput) return;
                var val = (valueInput.value || '').trim();
                if (/^\d{1,2}:\d{2}$/.test(val)) timeInput.value = val;
            }

            function toggleCollegeWrap(appliesToSelect, wrapId, collegeSelectId) {
                var wrap = document.getElementById(wrapId);
                var sel = document.getElementById(appliesToSelect);
                if (wrap && sel) {
                    if (sel.value === 'Interns') wrap.classList.remove('hidden');
                    else wrap.classList.add('hidden');
                }
            }
            document.getElementById('add_applicable_to').addEventListener('change', function () {
                toggleCollegeWrap('add_applicable_to', 'add_college_wrap', 'add_applicable_college');
            });
            document.getElementById('edit_applicable_to').addEventListener('change', function () {
                toggleCollegeWrap('edit_applicable_to', 'edit_college_wrap', 'edit_applicable_college');
            });
            if (document.getElementById('add_applicable_to').value === 'Interns') document.getElementById('add_college_wrap').classList.remove('hidden');

            document.querySelectorAll('.edit-rule-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var id = this.getAttribute('data-id');
                    var name = this.getAttribute('data-name');
                    var desc = this.getAttribute('data-desc');
                    var applies = this.getAttribute('data-applies');
                    var college = this.getAttribute('data-college') || '';
                    var value = this.getAttribute('data-value') || '';
                    document.getElementById('edit_rule_id').value = id;
                    document.getElementById('edit_rule_name').value = name || '';
                    document.getElementById('edit_rule_description').value = desc || '';
                    document.getElementById('edit_applicable_to').value = applies || 'All';
                    document.getElementById('edit_applicable_college').value = college;
                    document.getElementById('edit_rule_value').value = value;
                    formBlock.classList.add('hidden');
                    editFormBlock.classList.remove('hidden');
                    toggleCollegeWrap('edit_applicable_to', 'edit_college_wrap', 'edit_applicable_college');
                    syncTimePickerFromValue(editTimePicker, editValueInput);
                });
            });

            // Time picker: input is overlaid on icon so user click opens native picker (programmatic click is blocked by browsers)
            addTimePicker.addEventListener('change', function () {
                var v = this.value;
                if (v) addValueInput.value = v.substring(0, 5);
            });
            btnAdd && btnAdd.addEventListener('click', function () {
                syncTimePickerFromValue(addTimePicker, addValueInput);
            });

            editTimePicker.addEventListener('change', function () {
                var v = this.value;
                if (v) editValueInput.value = v.substring(0, 5);
            });

            // Holidays modal logic
            var btnDeclareHolidays = document.getElementById('btnDeclareHolidays');
            var holidayModal = document.getElementById('holidayModal');
            var holidayModalBackdrop = document.getElementById('holidayModalBackdrop');
            var btnCancelHolidayModal = document.getElementById('btnCancelHolidayModal');
            var btnCancelHoliday = document.getElementById('btnCancelHoliday');
            var holidayDatesWrap = document.getElementById('holidayDatesWrap');
            var btnAddHolidayDate = document.getElementById('btnAddHolidayDate');

            function createHolidayDateRow() {
                var row = document.createElement('div');
                row.className = 'flex items-center gap-2';

                var dateWrap = document.createElement('div');
                dateWrap.className = 'flex-1';
                var input = document.createElement('input');
                input.type = 'date';
                input.name = 'holiday_dates[]';
                input.required = true;
                input.className = 'w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none transition';
                dateWrap.appendChild(input);

                var nameWrap = document.createElement('div');
                nameWrap.className = 'flex-1';
                var nameInput = document.createElement('input');
                nameInput.type = 'text';
                nameInput.name = 'holiday_names[]';
                nameInput.placeholder = 'Festival name (optional)';
                nameInput.className = 'w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none transition';
                nameWrap.appendChild(nameInput);

                var rm = document.createElement('button');
                rm.type = 'button';
                rm.className = 'px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-red-500 hover:bg-red-50 hover:text-red-600 font-medium transition text-sm';
                rm.textContent = 'Remove';
                rm.addEventListener('click', function () {
                    row.remove();
                });

                row.appendChild(dateWrap);
                row.appendChild(nameWrap);
                row.appendChild(rm);
                return row;
            }

            function openHolidayModal() {
                if (!holidayModal || !holidayDatesWrap) return;
                holidayModal.classList.remove('hidden');
                if (holidayDatesWrap.children.length === 0) {
                    holidayDatesWrap.appendChild(createHolidayDateRow());
                }
            }

            function closeHolidayModal() {
                if (!holidayModal) return;
                holidayModal.classList.add('hidden');
            }

            if (btnDeclareHolidays) {
                btnDeclareHolidays.addEventListener('click', function () {
                    openHolidayModal();
                });
            }
            if (holidayModalBackdrop) holidayModalBackdrop.addEventListener('click', closeHolidayModal);
            if (btnCancelHolidayModal) btnCancelHolidayModal.addEventListener('click', closeHolidayModal);
            if (btnCancelHoliday) btnCancelHoliday.addEventListener('click', closeHolidayModal);

            if (btnAddHolidayDate && holidayDatesWrap) {
                btnAddHolidayDate.addEventListener('click', function () {
                    holidayDatesWrap.appendChild(createHolidayDateRow());
                });
            }
            // === Geo-Fencing Setup ===
            var geoFenceLocSelect = document.getElementById('geoFenceLocationSelect');
            var geoFenceLatInput = document.getElementById('geoFenceLatitude');
            var geoFenceLngInput = document.getElementById('geoFenceLongitude');
            var geoFenceRadiusInput = document.getElementById('geoFenceRadius');
            var geoFencePerimeterBadge = document.getElementById('geoFencePerimeterBadge');
            var geoFenceStatusBadge = document.getElementById('geoFenceStatusBadge');
            var btnSaveGeoFenceCoords = document.getElementById('btnSaveGeoFenceCoords');
            var btnUseCurrentGps = document.getElementById('btnUseCurrentGps');
            var geoFenceFeedbackMsg = document.getElementById('geoFenceFeedbackMsg');

            function showGeoFenceMsg(text, isError) {
                if (!geoFenceFeedbackMsg) return;
                geoFenceFeedbackMsg.textContent = text;
                geoFenceFeedbackMsg.className = 'mt-3 p-3 rounded-xl text-xs font-semibold ' + (isError ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200');
                geoFenceFeedbackMsg.classList.remove('hidden');
            }

            function updateGeoFenceFormForSelected() {
                if (!geoFenceLocSelect) return;
                var opt = geoFenceLocSelect.options[geoFenceLocSelect.selectedIndex];
                if (!opt || !opt.value) {
                    if (geoFenceLatInput) geoFenceLatInput.value = '';
                    if (geoFenceLngInput) geoFenceLngInput.value = '';
                    if (geoFenceRadiusInput) geoFenceRadiusInput.value = '100';
                    if (geoFencePerimeterBadge) geoFencePerimeterBadge.textContent = '100m Perimeter';
                    if (geoFenceStatusBadge) {
                        geoFenceStatusBadge.innerHTML = 'Select a location above to view or update its co-ordinates and allowed radius.';
                        geoFenceStatusBadge.className = 'text-xs font-semibold text-slate-500 italic';
                    }
                    return;
                }
                var lat = opt.getAttribute('data-lat') || '';
                var lng = opt.getAttribute('data-lng') || '';
                var radius = opt.getAttribute('data-radius') || '100';
                if (geoFenceLatInput) geoFenceLatInput.value = lat;
                if (geoFenceLngInput) geoFenceLngInput.value = lng;
                if (geoFenceRadiusInput) geoFenceRadiusInput.value = radius;
                if (geoFencePerimeterBadge) geoFencePerimeterBadge.textContent = radius + 'm Perimeter';
                if (geoFenceStatusBadge) {
                    var cleanName = (opt.getAttribute('data-name') || opt.text).replace(/\s*\(.*\)/, '');
                    if (lat && lng) {
                        geoFenceStatusBadge.innerHTML = '✅ <strong class="text-emerald-700">Active Geo-Fence for ' + cleanName + ':</strong> Lat ' + parseFloat(lat).toFixed(6) + ', Lng ' + parseFloat(lng).toFixed(6) + ' (<strong class="text-blue-700">' + radius + 'm</strong> perimeter)';
                        geoFenceStatusBadge.className = 'text-xs font-medium text-emerald-800 bg-emerald-50 px-3 py-1 rounded-lg border border-emerald-200';
                    } else {
                        geoFenceStatusBadge.innerHTML = '⚠️ <strong class="text-amber-700">No GPS co-ordinates configured yet</strong> for ' + cleanName + '. Enter co-ordinates or click "Get Current Device GPS". Allowed radius: <strong class="text-blue-700">' + radius + 'm</strong>.';
                        geoFenceStatusBadge.className = 'text-xs font-medium text-amber-800 bg-amber-50 px-3 py-1 rounded-lg border border-amber-200';
                    }
                }
            }

            if (geoFenceLocSelect) {
                geoFenceLocSelect.addEventListener('change', updateGeoFenceFormForSelected);
            }

            if (geoFenceRadiusInput) {
                geoFenceRadiusInput.addEventListener('input', function() {
                    var rVal = parseInt(this.value, 10);
                    if (!isNaN(rVal) && rVal > 0 && geoFencePerimeterBadge) {
                        geoFencePerimeterBadge.textContent = rVal + 'm Perimeter';
                    }
                });
            }

            if (btnUseCurrentGps) {
                btnUseCurrentGps.addEventListener('click', function() {
                    if (!navigator.geolocation) {
                        showGeoFenceMsg('Geolocation is not supported by your browser.', true);
                        return;
                    }
                    btnUseCurrentGps.disabled = true;
                    btnUseCurrentGps.textContent = '📡 Detecting GPS...';
                    navigator.geolocation.getCurrentPosition(function(pos) {
                        btnUseCurrentGps.disabled = false;
                        btnUseCurrentGps.innerHTML = '<span>📡</span> Get Current Device GPS';
                        var lat = pos.coords.latitude.toFixed(8);
                        var lng = pos.coords.longitude.toFixed(8);
                        if (geoFenceLatInput) geoFenceLatInput.value = lat;
                        if (geoFenceLngInput) geoFenceLngInput.value = lng;
                        showGeoFenceMsg('Device GPS captured: ' + lat + ', ' + lng + ' (Accuracy ±' + Math.round(pos.coords.accuracy) + 'm). Click "Save Geo-Fence Co-ordinates" to apply.', false);
                    }, function(err) {
                        btnUseCurrentGps.disabled = false;
                        btnUseCurrentGps.innerHTML = '<span>📡</span> Get Current Device GPS';
                        showGeoFenceMsg('Failed to acquire GPS location: ' + (err.message || 'Permission denied'), true);
                    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
                });
            }

            if (btnSaveGeoFenceCoords) {
                btnSaveGeoFenceCoords.addEventListener('click', function() {
                    if (!geoFenceLocSelect || !geoFenceLocSelect.value) {
                        showGeoFenceMsg('Please select an office location from the dropdown first.', true);
                        return;
                    }
                    var locId = geoFenceLocSelect.value;
                    var lat = geoFenceLatInput ? geoFenceLatInput.value.trim() : '';
                    var lng = geoFenceLngInput ? geoFenceLngInput.value.trim() : '';
                    var radiusStr = geoFenceRadiusInput ? geoFenceRadiusInput.value.trim() : '100';

                    if (!lat || !lng) {
                        showGeoFenceMsg('Please enter both latitude and longitude coordinates.', true);
                        return;
                    }
                    var latNum = parseFloat(lat);
                    var lngNum = parseFloat(lng);
                    if (isNaN(latNum) || latNum < -90 || latNum > 90) {
                        showGeoFenceMsg('Latitude must be a valid number between -90 and 90 degrees.', true);
                        return;
                    }
                    if (isNaN(lngNum) || lngNum < -180 || lngNum > 180) {
                        showGeoFenceMsg('Longitude must be a valid number between -180 and 180 degrees.', true);
                        return;
                    }
                    var radiusNum = parseInt(radiusStr, 10);
                    if (isNaN(radiusNum) || radiusNum < 10) {
                        showGeoFenceMsg('Allowed radius must be at least 10 meters.', true);
                        return;
                    }

                    btnSaveGeoFenceCoords.disabled = true;
                    btnSaveGeoFenceCoords.textContent = 'Saving...';

                    var fd = new FormData();
                    fd.append('action', 'save_coordinates');
                    fd.append('id', locId);
                    fd.append('latitude', latNum);
                    fd.append('longitude', lngNum);
                    fd.append('geofence_radius', radiusNum);

                    fetch('ajax_office_locations.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function(r) {
                            return r.text().then(function(text) {
                                var d;
                                try {
                                    d = JSON.parse(text);
                                } catch (e) {
                                    throw new Error('Server returned invalid response (status ' + r.status + '): ' + text.substring(0, 160));
                                }
                                if (!r.ok && d && d.error) {
                                    throw new Error(d.error);
                                }
                                return d;
                            });
                        })
                        .then(function(d) {
                            if (d.ok) {
                                showGeoFenceMsg('✅ ' + (d.message || ('Geo-fence co-ordinates saved successfully (' + radiusNum + 'm perimeter)!')), false);
                                setTimeout(function() { location.reload(); }, 900);
                            } else {
                                showGeoFenceMsg(d.error || 'Failed to save co-ordinates.', true);
                                btnSaveGeoFenceCoords.disabled = false;
                                btnSaveGeoFenceCoords.innerHTML = '<span>💾</span> Save Geo-Fence Co-ordinates';
                            }
                        })
                        .catch(function(err) {
                            showGeoFenceMsg((err && err.message) ? err.message : 'Network error while saving co-ordinates.', true);
                            btnSaveGeoFenceCoords.disabled = false;
                            btnSaveGeoFenceCoords.innerHTML = '<span>💾</span> Save Geo-Fence Co-ordinates';
                        });
                });
            }

            // === Office Locations CRUD ===
            var btnAddOfficeLoc = document.getElementById('btnAddOfficeLocation');
            var addOfficeLocForm = document.getElementById('addOfficeLocationForm');
            var btnCancelAddOfficeLoc = document.getElementById('btnCancelAddOfficeLocation');
            var btnSaveNewOfficeLoc = document.getElementById('btnSaveNewOfficeLocation');
            var newOfficeLocName = document.getElementById('newOfficeLocationName');
            var newOfficeLocLat = document.getElementById('newOfficeLocationLat');
            var newOfficeLocLng = document.getElementById('newOfficeLocationLng');
            var newOfficeLocRadius = document.getElementById('newOfficeLocationRadius');
            var addOfficeLocMsg = document.getElementById('addOfficeLocationMsg');

            // Add form toggle
            if (btnAddOfficeLoc && addOfficeLocForm) {
                btnAddOfficeLoc.addEventListener('click', function () {
                    addOfficeLocForm.classList.remove('hidden');
                    if (newOfficeLocName) newOfficeLocName.focus();
                });
            }
            if (btnCancelAddOfficeLoc && addOfficeLocForm) {
                btnCancelAddOfficeLoc.addEventListener('click', function () {
                    addOfficeLocForm.classList.add('hidden');
                    if (newOfficeLocName) newOfficeLocName.value = '';
                    if (newOfficeLocLat) newOfficeLocLat.value = '';
                    if (newOfficeLocLng) newOfficeLocLng.value = '';
                    if (newOfficeLocRadius) newOfficeLocRadius.value = '100';
                    if (addOfficeLocMsg) addOfficeLocMsg.classList.add('hidden');
                });
            }

            // Save new location
            if (btnSaveNewOfficeLoc) {
                btnSaveNewOfficeLoc.addEventListener('click', function () {
                    var name = newOfficeLocName ? newOfficeLocName.value.trim() : '';
                    if (!name) { showOfficeLocMsg(addOfficeLocMsg, 'Please enter a location name.', true); return; }
                    var radiusVal = (newOfficeLocRadius && newOfficeLocRadius.value.trim() !== '') ? parseInt(newOfficeLocRadius.value, 10) : 100;
                    if (isNaN(radiusVal) || radiusVal < 10) {
                        showOfficeLocMsg(addOfficeLocMsg, 'Allowed radius must be at least 10 meters.', true);
                        return;
                    }
                    btnSaveNewOfficeLoc.disabled = true;
                    var fd = new FormData();
                    fd.append('action', 'add');
                    fd.append('location_name', name);
                    if (newOfficeLocLat && newOfficeLocLat.value.trim() !== '') {
                        fd.append('latitude', newOfficeLocLat.value.trim());
                    }
                    if (newOfficeLocLng && newOfficeLocLng.value.trim() !== '') {
                        fd.append('longitude', newOfficeLocLng.value.trim());
                    }
                    fd.append('geofence_radius', radiusVal);

                    fetch('ajax_office_locations.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (d) {
                            if (d.ok) {
                                location.reload();
                            } else {
                                showOfficeLocMsg(addOfficeLocMsg, d.error || 'Error', true);
                            }
                        })
                        .catch(function () { showOfficeLocMsg(addOfficeLocMsg, 'Network error.', true); })
                        .finally(function () { btnSaveNewOfficeLoc.disabled = false; });
                });
            }

            // Edit modal
            var editOfficeLocModal = document.getElementById('editOfficeLocationModal');
            var editOfficeLocBackdrop = document.getElementById('editOfficeLocBackdrop');
            var btnCloseEditOfficeLoc = document.getElementById('btnCloseEditOfficeLoc');
            var btnCancelEditOfficeLoc = document.getElementById('btnCancelEditOfficeLoc');
            var btnSaveEditOfficeLoc = document.getElementById('btnSaveEditOfficeLoc');
            var editOfficeLocId = document.getElementById('editOfficeLocId');
            var editOfficeLocName = document.getElementById('editOfficeLocName');
            var editOfficeLocLat = document.getElementById('editOfficeLocLat');
            var editOfficeLocLng = document.getElementById('editOfficeLocLng');
            var editOfficeLocRadius = document.getElementById('editOfficeLocRadius');
            var editOfficeLocMsg = document.getElementById('editOfficeLocMsg');

            function openEditOfficeLocModal(id, name, lat, lng, radius) {
                if (!editOfficeLocModal) return;
                editOfficeLocId.value = id;
                editOfficeLocName.value = name;
                if (editOfficeLocLat) editOfficeLocLat.value = lat || '';
                if (editOfficeLocLng) editOfficeLocLng.value = lng || '';
                if (editOfficeLocRadius) editOfficeLocRadius.value = radius || 100;
                editOfficeLocMsg.classList.add('hidden');
                editOfficeLocModal.classList.remove('hidden');
            }
            function closeEditOfficeLocModal() {
                if (editOfficeLocModal) editOfficeLocModal.classList.add('hidden');
            }
            if (editOfficeLocBackdrop) editOfficeLocBackdrop.addEventListener('click', closeEditOfficeLocModal);
            if (btnCloseEditOfficeLoc) btnCloseEditOfficeLoc.addEventListener('click', closeEditOfficeLocModal);
            if (btnCancelEditOfficeLoc) btnCancelEditOfficeLoc.addEventListener('click', closeEditOfficeLocModal);

            document.querySelectorAll('.office-loc-edit').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    openEditOfficeLocModal(
                        this.getAttribute('data-id'),
                        this.getAttribute('data-name'),
                        this.getAttribute('data-lat') || '',
                        this.getAttribute('data-lng') || '',
                        this.getAttribute('data-radius') || '100'
                    );
                });
            });

            if (btnSaveEditOfficeLoc) {
                btnSaveEditOfficeLoc.addEventListener('click', function () {
                    var id = editOfficeLocId.value;
                    var name = editOfficeLocName.value.trim();
                    if (!name) { showOfficeLocMsg(editOfficeLocMsg, 'Please enter a location name.', true); return; }
                    var editRadiusVal = (editOfficeLocRadius && editOfficeLocRadius.value.trim() !== '') ? parseInt(editOfficeLocRadius.value, 10) : 100;
                    if (isNaN(editRadiusVal) || editRadiusVal < 10) {
                        showOfficeLocMsg(editOfficeLocMsg, 'Allowed radius must be at least 10 meters.', true);
                        return;
                    }
                    btnSaveEditOfficeLoc.disabled = true;
                    var fd = new FormData();
                    fd.append('action', 'update');
                    fd.append('id', id);
                    fd.append('location_name', name);
                    if (editOfficeLocLat) fd.append('latitude', editOfficeLocLat.value.trim());
                    if (editOfficeLocLng) fd.append('longitude', editOfficeLocLng.value.trim());
                    fd.append('geofence_radius', editRadiusVal);

                    fetch('ajax_office_locations.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (d) {
                            if (d.ok) {
                                location.reload();
                            } else {
                                showOfficeLocMsg(editOfficeLocMsg, d.error || 'Error', true);
                            }
                        })
                        .catch(function () { showOfficeLocMsg(editOfficeLocMsg, 'Network error.', true); })
                        .finally(function () { btnSaveEditOfficeLoc.disabled = false; });
                });
            }

            // Toggle active/inactive
            document.querySelectorAll('.office-loc-toggle').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var id = this.getAttribute('data-id');
                    var fd = new FormData();
                    fd.append('action', 'toggle');
                    fd.append('id', id);
                    fetch('ajax_office_locations.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (d) { if (d.ok) location.reload(); });
                });
            });

            // Delete
            document.querySelectorAll('.office-loc-delete').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!confirm('Delete this office location? This cannot be undone.')) return;
                    var id = this.getAttribute('data-id');
                    var fd = new FormData();
                    fd.append('action', 'delete');
                    fd.append('id', id);
                    fetch('ajax_office_locations.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (d) { if (d.ok) location.reload(); });
                });
            });

            function showOfficeLocMsg(el, text, isError) {
                if (!el) return;
                el.textContent = text;
                el.className = 'mt-2 text-sm ' + (isError ? 'text-red-600' : 'text-emerald-600');
                el.classList.remove('hidden');
            }
        });
    </script>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');

            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }

                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>

</body>

</html>
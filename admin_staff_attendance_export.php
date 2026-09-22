<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

$role = $_SESSION['role'] ?? '';
$effective_role = function_exists('rbac_session_effective_role') ? rbac_session_effective_role() : $role;
if (!isset($_SESSION['is_logged_in']) || !in_array($effective_role, ['Admin', 'Super Admin', 'Director', 'Frontdesk', 'IT Support'], true)) {
    die("Unauthorized access.");
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error)
    die("Database connection failed.");

$type = $_GET['type'] ?? 'monthly';
$pivot_date = $_GET['date'] ?? date('Y-m-d');

if ($type === 'monthly') {
    $start_date = date('Y-m-01', strtotime($pivot_date));
    $end_date = date('Y-m-t', strtotime($pivot_date));
    $filename = "Staff_Attendance_Report_" . date('M_Y', strtotime($pivot_date)) . ".xlsx";
    $month_name = strtoupper(date('F', strtotime($start_date)));
    $last_day = date('d', strtotime($end_date));
    $title = "Statistical Report of Attendance - 1st $month_name to {$last_day}th - " . date('Y', strtotime($start_date));
} else {
    $day_of_week = date('N', strtotime($pivot_date));
    $start_date = date('Y-m-d', strtotime($pivot_date . " - " . ($day_of_week - 1) . " days"));
    $end_date = date('Y-m-d', strtotime($start_date . " + 6 days"));
    $filename = "Staff_Attendance_Report_" . $start_date . "_to_" . $end_date . ".xlsx";
    $title = "Statistical Report of Attendance - " . date('jS M', strtotime($start_date)) . " to " . date('jS M', strtotime($end_date)) . " - " . date('Y', strtotime($start_date));
}

require_once __DIR__ . '/includes/attendance_deadline_helpers.php';
$super_admin_enabled = attendance_is_super_admin_enabled($conn);

$staff_roles = ['Admin', 'IT Support', 'Department Head', 'Frontdesk', 'Specialist', 'Centre Head'];
if ($super_admin_enabled) {
    $staff_roles[] = 'Super Admin';
}
$roles_in = "'" . implode("','", $staff_roles) . "'";

// Optional suspension columns (added by it_dashboard.php).
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended'");
$has_suspended_col = ($colChk && $colChk->num_rows > 0);
$colChk = $conn->query("SHOW COLUMNS FROM users LIKE 'suspended_at'");
$has_suspended_at_col = ($colChk && $colChk->num_rows > 0);
$suspend_select = ($has_suspended_col ? ", COALESCE(suspended, 0) AS suspended" : ", 0 AS suspended")
    . ($has_suspended_at_col ? ", suspended_at" : ", NULL AS suspended_at");

if (!function_exists('clean_staff_display_name')) {
    function clean_staff_display_name(?string $name, ?string $username = ''): string
    {
        $n = trim((string)$name);
        if ($n === '' || strpos($n, '@') !== false) {
            $raw = ($n !== '' && strpos($n, '@') !== false) ? $n : (string)$username;
            $c = preg_replace('/@(css\.com|gmail\.com|ilitmysport\.com|[\w\.-]+)$/i', '', $raw);
            $c = preg_replace('/[._]+/', ' ', $c);
            $c = preg_replace('/[0-9]+/', '', $c);
            $c = trim($c);
            return $c !== '' ? ucwords($c) : 'Staff Member';
        }
        return $n;
    }
}

// 1. Fetch users
$users = [];
$uRes = $conn->query("SELECT u.id, u.username, u.active,
    COALESCE(
        NULLIF(TRIM(up.full_name), ''),
        NULLIF(TRIM((SELECT s.full_name FROM staff s WHERE s.user_id = u.id AND s.full_name != '' AND s.full_name NOT LIKE '%@%' LIMIT 1)), ''),
        NULLIF(TRIM(u.full_name), ''),
        NULLIF(TRIM((SELECT r.full_name FROM registrations r WHERE (r.id = u.registration_id OR r.email = u.username) AND r.full_name != '' AND r.full_name NOT LIKE '%@%' LIMIT 1)), '')
    ) AS name,
    u.role $suspend_select
    FROM users u
    LEFT JOIN user_profiles up ON up.user_id = u.id
    WHERE u.role IN ($roles_in)
      AND (u.active IS NULL OR u.active != 0)
      AND u.username NOT LIKE 'INT%'
      AND LOWER(TRIM(COALESCE(u.role, ''))) NOT IN ('intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users')
      AND (u.registration_id IS NULL OR u.registration_id = 0 OR u.registration_id NOT IN (SELECT r.id FROM registrations r WHERE LOWER(TRIM(COALESCE(r.category, ''))) IN ('intern', 'interns', 'athlete', 'athletes', 'visitor', 'visitors', 'coach', 'coaches', 'client', 'clients', 'patient', 'patients', 'external', 'student', 'user', 'users')))
    ORDER BY FIELD(u.role, 'Director', 'Super Admin', 'Admin', 'Department Head', 'Frontdesk', 'Specialist', 'IT Support'), name");
    $sa_bad_keys = ['director', 'intern', 'interns', 'athlete', 'athletes', 'coach', 'coaches', 'visitor', 'visitors', 'client', 'clients', 'patient', 'patients', 'parent', 'parents', 'user', 'users'];
    if (!$super_admin_enabled) {
        $sa_bad_keys[] = 'superadmin';
        $sa_bad_keys[] = 'super admin';
    }
    while ($row = $uRes->fetch_assoc()) {
        if (isset($row['active']) && (int)$row['active'] === 0) {
            continue;
        }
        $row['name'] = clean_staff_display_name($row['name'] ?? '', $row['username'] ?? '');
        if (strpos(strtoupper(trim((string)($row['username'] ?? ''))), 'INT') === 0 || strpos(strtoupper(trim((string)($row['name'] ?? ''))), 'INT') === 0 || in_array(strtolower($row['role'] ?? ''), $sa_bad_keys, true)) {
            continue;
        }
        $users[$row['id']] = $row;
    }

// 2. Fetch holidays
$holidays = [];
$hRes = $conn->query("SELECT holiday_date FROM staff_holidays WHERE holiday_date BETWEEN '$start_date' AND '$end_date'");
while ($h = $hRes->fetch_assoc())
    $holidays[$h['holiday_date']] = true;

// 3. Fetch attendance records
$attendance = [];
$aRes = $conn->query("SELECT user_id, attendance_date, start_ts, end_ts, status FROM staff_attendance WHERE attendance_date BETWEEN '$start_date' AND '$end_date'");
while ($a = $aRes->fetch_assoc()) {
    $attendance[$a['user_id']][$a['attendance_date']] = $a;
}

// 3b. Fetch first check-in times from logs to avoid showing 2nd in-time after Out of Office
$firstInTimes = [];
$specLogTbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance_log'");
if ($specLogTbl && $specLogTbl->num_rows > 0) {
    $specLogQuery = "SELECT user_id, attendance_date, MIN(logged_at) AS first_in 
                     FROM specialist_attendance_log 
                     WHERE attendance_date BETWEEN '$start_date' AND '$end_date'
                       AND action IN ('start_in_office', 'start_out_of_office', 'switch_in_office')
                     GROUP BY user_id, attendance_date";
    $specLogRes = $conn->query($specLogQuery);
    if ($specLogRes) {
        while ($row = $specLogRes->fetch_assoc()) {
            $uid = (int)$row['user_id'];
            $d = $row['attendance_date'];
            $firstInTimes[$uid][$d] = $row['first_in'];
        }
    }
}
$staffLogTbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
if ($staffLogTbl && $staffLogTbl->num_rows > 0) {
    $staffLogQuery = "SELECT user_id, attendance_date, MIN(logged_at) AS first_in 
                     FROM staff_attendance_log 
                     WHERE attendance_date BETWEEN '$start_date' AND '$end_date'
                       AND action IN ('start_in_office', 'start_out_of_office', 'switch_in_office')
                     GROUP BY user_id, attendance_date";
    $staffLogRes = $conn->query($staffLogQuery);
    if ($staffLogRes) {
        while ($row = $staffLogRes->fetch_assoc()) {
            $uid = (int)$row['user_id'];
            $d = $row['attendance_date'];
            if (!isset($firstInTimes[$uid][$d]) || $row['first_in'] < $firstInTimes[$uid][$d]) {
                $firstInTimes[$uid][$d] = $row['first_in'];
            }
        }
    }
}

// 4. Fetch approved leaves
$leaves = [];
$lRes = $conn->query("SELECT user_id, leave_type, start_date, end_date FROM consultant_leave_applications WHERE status = 'approved' AND (start_date <= '$end_date' AND end_date >= '$start_date')");
while ($l = $lRes->fetch_assoc()) {
    $curr_l = $l['start_date'];
    while ($curr_l <= $l['end_date']) {
        if ($curr_l >= $start_date && $curr_l <= $end_date) {
            $leaves[$l['user_id']][$curr_l] = $l['leave_type'];
        }
        $curr_l = date('Y-m-d', strtotime($curr_l . " + 1 day"));
    }
}

// Dates array
$dates = [];
$curr = $start_date;
while ($curr <= $end_date) {
    $dates[] = $curr;
    $curr = date('Y-m-d', strtotime($curr . " + 1 day"));
}

// Suspension handling: a suspended user is only reported for the days they were still
// active. `suspend_cutoff` is the first date (inclusive) from which they must be excluded.
// A user suspended on/before the period start has no active days and is dropped entirely.
foreach ($users as $uid => $u) {
    $cutoff = null;
    if (!empty($u['suspended'])) {
        $cutoff = !empty($u['suspended_at'])
            ? date('Y-m-d', strtotime($u['suspended_at']))
            : $start_date; // suspended, but no recorded date -> treat as before this period
    }
    if ($cutoff !== null && $cutoff <= $start_date) {
        unset($users[$uid]);
        continue;
    }
    $users[$uid]['suspend_cutoff'] = $cutoff;
}

header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

// Late threshold: 09:15 AM
$late_threshold = "09:15:00";

?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel"
    xmlns="http://www.w3.org/TR/REC-html40">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <style>
        table {
            border-collapse: collapse;
        }

        td,
        th {
            border: 1px solid #000000;
            padding: 4px;
            font-family: 'Calibri', sans-serif;
            font-size: 10pt;
            vertical-align: middle;
        }

        .header-row {
            background-color: #335b8e;
            color: #ffffff;
            font-weight: bold;
            text-align: center;
            font-size: 12pt;
        }

        .sub-header {
            background-color: #fce4d6;
            font-weight: bold;
            text-align: center;
        }

        .date-header {
            background-color: #ffcc99;
            font-weight: bold;
            text-align: center;
        }

        .month-col {
            background-color: #9bc2e6;
            font-weight: bold;
            text-align: center;
        }

        .sl-col {
            background-color: #7f7f7f;
            color: #ffffff;
            font-weight: bold;
            text-align: center;
        }

        .in-label {
            background-color: #92d050;
            font-weight: bold;
            text-align: center;
        }

        .out-label {
            background-color: #ff0000;
            color: #ffffff;
            font-weight: bold;
            text-align: center;
        }

        .sun-cell {
            color: #ff0000;
            text-align: center;
            font-weight: bold;
        }

        .late-time {
            background-color: #ff0000;
            color: #ffffff;
            font-weight: bold;
        }

        .status-cell {
            text-align: center;
            font-weight: bold;
        }

        .name-cell {
            font-weight: bold;
            text-align: center;
        }

        .role-cell {
            text-align: center;
            font-size: 8pt;
        }
    </style>
</head>

<body>
    <table>
        <tr>
            <th colspan="<?php echo count($dates) + 4; ?>" class="header-row"><?php echo $title; ?></th>
        </tr>
        <tr>
            <th rowspan="3" class="sl-col">Sl no.</th>
            <th rowspan="2" class="month-col"><?php echo date('M-y', strtotime($start_date)); ?></th>
            <th rowspan="3" class="sub-header">Day</th>
            <?php foreach ($dates as $d): ?>
                <th class="sun-cell"><?php echo strtoupper(date('D', strtotime($d))); ?></th>
            <?php endforeach; ?>
            <th rowspan="3" class="sub-header">TOTAL DAYS</th>
            <th rowspan="3" class="sub-header">Leaves</th>
            <th rowspan="3" class="sub-header">No Of Day Worked</th>
        </tr>
        <tr>
            <?php foreach ($dates as $d): ?>
                <th class="date-header"><?php echo date('j', strtotime($d)); ?></th>
            <?php endforeach; ?>
        </tr>
        <tr>
            <th class="sub-header">Name / Role</th>
            <?php foreach ($dates as $d): ?>
                <th class="sub-header"></th>
            <?php endforeach; ?>
            <th class="sub-header"></th>
            <th class="sub-header"></th>
            <th class="sub-header"></th>
        </tr>

        <?php $sl = 1;
        foreach ($users as $uid => $u):
            $suspendCutoff = $u['suspend_cutoff'] ?? null;
            $activeDays = 0;
            foreach ($dates as $d) {
                if ($suspendCutoff === null || $d < $suspendCutoff) $activeDays++;
            }
            ?>
            <!-- IN ROW -->
            <tr>
                <td rowspan="2" class="status-cell"><?php echo $sl++; ?></td>
                <td class="name-cell"><?php echo strtoupper($u['name']); ?></td>
                <td class="in-label">IN</td>
                <?php
                $presentCount = 0;
                $leaveCount = 0;
                foreach ($dates as $d):
                    if ($suspendCutoff !== null && $d >= $suspendCutoff) {
                        echo "<td class=\"status-cell\">&mdash;</td>";
                        continue;
                    }
                    $isSun = date('w', strtotime($d)) === '0';
                    $isHol = isset($holidays[$d]);
                    $leaveType = $leaves[$uid][$d] ?? null;
                    $att = $attendance[$uid][$d] ?? null;

                    $cellText = "";
                    $cellClass = "status-cell";

                    if ($isSun) {
                        $cellText = "Sun";
                        $cellClass = "sun-cell";
                    } elseif ($isHol) {
                        $cellText = "Hol";
                        $cellClass = "status-cell";
                    } elseif ($leaveType) {
                        $leaveCount++;
                        $cellText = ($leaveType === 'SL') ? "S/L" : (($leaveType === 'EL') ? "C/L" : "Leave");
                        $cellClass = "status-cell";
                    } elseif ($att && $att['status'] === 'Present') {
                        $presentCount++;
                        $resolved_start = $firstInTimes[$uid][$d] ?? $att['start_ts'];
                        $time = $resolved_start ? date('H:i', strtotime($resolved_start)) : "09:00";
                        $cellText = $time;
                        if ($resolved_start && date('H:i:s', strtotime($resolved_start)) > $late_threshold) {
                            $cellClass .= " late-time";
                        }
                    } else {
                        $cellText = "";
                    }
                    echo "<td class=\"$cellClass\">$cellText</td>";
                endforeach;
                ?>
                <td rowspan="2" class="status-cell"><?php echo $activeDays; ?></td>
                <td rowspan="2" class="status-cell"><?php echo $leaveCount; ?></td>
                <td rowspan="2" class="status-cell"><?php echo $presentCount; ?></td>
            </tr>
            <!-- OUT ROW -->
            <tr>
                <td class="role-cell"><?php echo strtoupper($u['role']); ?></td>
                <td class="out-label">OUT</td>
                <?php foreach ($dates as $d):
                    if ($suspendCutoff !== null && $d >= $suspendCutoff) {
                        echo "<td class=\"status-cell\">&mdash;</td>";
                        continue;
                    }
                    $isSun = date('w', strtotime($d)) === '0';
                    $isHol = isset($holidays[$d]);
                    $leaveType = $leaves[$uid][$d] ?? null;
                    $att = $attendance[$uid][$d] ?? null;

                    $cellText = "";
                    $cellClass = "status-cell";

                    if ($isSun) {
                        $cellText = "Sun";
                        $cellClass = "sun-cell";
                    } elseif ($isHol || $leaveType) {
                        $cellText = "";
                    } elseif ($att && $att['status'] === 'Present') {
                        $cellText = $att['end_ts'] ? date('H:i', strtotime($att['end_ts'])) : "18:00";
                    }
                    echo "<td class=\"$cellClass\">$cellText</td>";
                endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </table>
</body>

</html>
<?php
$conn->close();
exit;

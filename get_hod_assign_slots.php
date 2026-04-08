<?php
/**
 * HOD assign modal: offered slots 9:00–21:00 with department buffer (X−1−5 / X−1−10).
 *
 * Why slots can be empty (see JSON `hint` / `slots_empty_reason`):
 * 1) specialist_attendance — no open row for that date, or not in_office (returns early with message).
 * 2) Same calendar day + override_same_day not set — each slot is hidden once "now" is past
 *    (slot_start − BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START). Late in the day this can remove ALL slots.
 * 3) override_same_day=1 — the 41-minute rule is NOT applied; slots still start after client "now"
 *    on the same calendar day. Attendance in (1) still required.
 * 4) All generated starts are already booked in registrations for that staff/date.
 */
require_once __DIR__ . '/includes/session_init.php';

$__scheduling_rules = __DIR__ . '/includes/scheduling_buffer_rules.php';
if (is_file($__scheduling_rules)) {
    require_once $__scheduling_rules;
}

/**
 * Defensive: if includes/scheduling_buffer_rules.php is missing on the server, outdated, or
 * failed to register the helper, define the same small API here so slot math still runs.
 */
if (!function_exists('scheduling_booking_buffer_minutes_for_department_name')) {
    if (!defined('BOOKING_BUFFER_MINUTES')) {
        define('BOOKING_BUFFER_MINUTES', 10);
    }
    if (!defined('BOOKING_BUFFER_MINUTES_PHYSIO')) {
        define('BOOKING_BUFFER_MINUTES_PHYSIO', 5);
    }
    function scheduling_booking_buffer_minutes_for_department_name(string $name): int
    {
        $dn = strtolower(trim($name));
        if ($dn === '') {
            return (int) BOOKING_BUFFER_MINUTES;
        }
        if (strpos($dn, 'physio') !== false) {
            return (int) BOOKING_BUFFER_MINUTES_PHYSIO;
        }
        return (int) BOOKING_BUFFER_MINUTES;
    }
}
if (!defined('BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START')) {
    define('BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START', 41);
}

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Kolkata');
if (function_exists('ini_set')) {
    @ini_set('display_errors', '0');
}

function sse_hod_slots_json_out(array $payload): void
{
    $flags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $json = json_encode($payload, $flags);
    if ($json === false || $json === '') {
        echo '{"ok":false,"message":"Response encoding failed"}';
        return;
    }
    echo $json;
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    sse_hod_slots_json_out(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$conn = null;
try {
    if (function_exists('mysqli_report')) {
        mysqli_report(defined('MYSQLI_REPORT_OFF') ? MYSQLI_REPORT_OFF : 0);
    }

    $date = trim($_GET['date'] ?? '');
    $staff_id = (int)($_GET['staff_id'] ?? 0);
    $department_id = (int)($_GET['department_id'] ?? 0);

    if ($date === '' || $staff_id <= 0 || $department_id <= 0) {
        sse_hod_slots_json_out(['ok' => false, 'message' => 'Missing date, staff_id, or department_id']);
        exit;
    }

    $ts = strtotime($date);
    if (!$ts || date('Y-m-d', $ts) !== $date) {
        sse_hod_slots_json_out(['ok' => false, 'message' => 'Invalid date']);
        exit;
    }

    $user_id = (int)($_SESSION['user_id'] ?? 0);
    $conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
    if ($conn->connect_error) {
        sse_hod_slots_json_out(['ok' => false, 'message' => 'Database error']);
        exit;
    }
    $conn->set_charset('utf8mb4');

    $hod_col_res = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
    $has_hod = ($hod_col_res && $hod_col_res->num_rows > 0);
    $hod_res = $conn->query(
        'SELECT is_hod, department_id FROM users WHERE id = ' . (int)$user_id
        . " AND role IN ('Specialist','Centre Head') LIMIT 1"
    );
    $u = ($hod_res && $hod_res->num_rows > 0) ? $hod_res->fetch_assoc() : null;
    if (!$u || !$has_hod || empty($u['is_hod']) || (int)($u['department_id'] ?? 0) !== $department_id) {
        $conn->close();
        sse_hod_slots_json_out([
            'ok' => false,
            'message' => 'RBAC: You must be HOD for this department (is_hod + department_id match the assign modal).',
            'hint' => 'Check users.is_hod=1 and users.department_id equals the hidden assignModalDeptId.',
        ]);
        exit;
    }

    $att_table = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
    if (!$att_table || $att_table->num_rows === 0) {
        $conn->close();
        sse_hod_slots_json_out(['ok' => false, 'message' => 'Attendance table not configured']);
        exit;
    }

    $staff_user = $conn->query('SELECT user_id FROM staff WHERE staff_id = ' . (int)$staff_id . ' LIMIT 1');
    if (!$staff_user || $staff_user->num_rows === 0) {
        $conn->close();
        sse_hod_slots_json_out(['ok' => false, 'message' => 'Invalid specialist']);
        exit;
    }
    $srow = $staff_user->fetch_assoc();
    $staff_user_id = (int)($srow['user_id'] ?? 0);
    if ($staff_user_id <= 0) {
        $conn->close();
        sse_hod_slots_json_out(['ok' => false, 'message' => 'Invalid specialist account']);
        exit;
    }

    $att_sql = 'SELECT id, start_type FROM specialist_attendance WHERE user_id = ' . (int)$staff_user_id
        . " AND attendance_date = '" . $conn->real_escape_string($date) . "' AND end_ts IS NULL LIMIT 1";
    $att_res = $conn->query($att_sql);
    if (!$att_res || $att_res->num_rows === 0) {
        $conn->close();
        sse_hod_slots_json_out([
            'ok' => true,
            'slots' => [],
            'message' => "Specialist hasn't marked attendance",
            'hint' => 'No specialist_attendance row for this user on the selected date (or day is closed / end_ts set).',
        ]);
        exit;
    }
    $att_row = $att_res->fetch_assoc();
    if (($att_row['start_type'] ?? '') !== 'in_office') {
        $conn->close();
        sse_hod_slots_json_out([
            'ok' => true,
            'slots' => [],
            'message' => 'Specialist is Out of Office on this date.',
            'hint' => 'start_type is not in_office.',
        ]);
        exit;
    }

    $today = date('Y-m-d');
    $is_today = ($date === $today);
    $override_same_day = isset($_GET['override_same_day']) && (string)$_GET['override_same_day'] === '1';
    // When override is on, never apply BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START.
    $apply_same_day_deadline = $is_today && !$override_same_day;

    $client_now = trim($_GET['now'] ?? '');
    if ($client_now !== '' && preg_match('/^(\d{1,2}):(\d{2})$/', $client_now, $nm)) {
        $client_now = sprintf('%02d:%02d', (int)$nm[1], (int)$nm[2]);
    }
    $now_hm = null;
    $now_total = null;
    if ($is_today) {
        $now_hm = ($client_now !== '' ? $client_now : date('H:i'));
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $now_hm, $nm2)) {
            $now_total = ((int)$nm2[1] * 60) + (int)$nm2[2];
        }
    }

    $dept = $conn->query('SELECT name FROM departments WHERE id = ' . (int)$department_id . ' LIMIT 1');
    $dept_name = ($dept && $dept->num_rows > 0) ? (string)$dept->fetch_assoc()['name'] : '';
    $dn = strtolower($dept_name);
    $slot_duration_min = 30;
    if ((strpos($dn, 'strength') !== false && strpos($dn, 'conditioning') !== false) || strpos($dn, 's&c') !== false || $dn === 's and c') {
        $slot_duration_min = 60;
    } elseif (strpos($dn, 'psych') !== false) {
        $slot_duration_min = 45;
    } elseif (strpos($dn, 'biomech') !== false) {
        $slot_duration_min = 60;
    }

    $gap_min = scheduling_booking_buffer_minutes_for_department_name($dept_name);
    $start_day_min = 9 * 60;
    $end_day_min = 21 * 60;

    $slots = [];
    $skipped_past_due_to_now = 0;
    $cur = $start_day_min;
    while (true) {
        $slot_end_min = $cur + $slot_duration_min;
        if ($slot_end_min > $end_day_min) {
            break;
        }
        $slot_start = sprintf('%02d:%02d', (int) floor($cur / 60), $cur % 60);
        $slot_end = sprintf('%02d:%02d', (int) floor($slot_end_min / 60), $slot_end_min % 60);

        if ($apply_same_day_deadline && $now_total !== null) {
            $deadline_min = $cur - (int) BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START;
            if ($now_total > $deadline_min) {
                $cur = $slot_end_min + $gap_min;
                continue;
            }
        }

        if ($is_today && $override_same_day && $now_total !== null && $cur <= $now_total) {
            $skipped_past_due_to_now++;
            $cur = $slot_end_min + $gap_min;
            continue;
        }

        $slots[] = [
            'start' => $slot_start,
            'end' => $slot_end,
            'label' => $slot_start . ' – ' . $slot_end,
        ];
        $cur = $slot_end_min + $gap_min;
    }

    $slots_before_booked_filter = count($slots);

    $booked = $conn->query(
        'SELECT appointment_time FROM registrations WHERE allotted_staff_id = ' . (int)$staff_id
    . " AND appointment_date = '" . $conn->real_escape_string($date) . "' AND appointment_time IS NOT NULL"
    . " AND COALESCE(appointment_status,'') IN ('Allotted','Extended')"
    );
    $taken_norm = [];
    if ($booked && $booked->num_rows > 0) {
        while ($r = $booked->fetch_assoc()) {
            $tt = $r['appointment_time'] ?? null;
            if ($tt === null || $tt === '') {
                continue;
            }
            $s = is_string($tt) ? trim($tt) : (string)$tt;
            if (preg_match('/^(\d{1,2}):(\d{2})/', $s, $tm)) {
                $taken_norm[] = sprintf('%02d:%02d:00', (int)$tm[1], (int)$tm[2]);
            }
        }
    }

    $slots = array_values(array_filter($slots, function ($s) use ($taken_norm) {
        $start = $s['start'] ?? '';
        if (!is_string($start) || strlen($start) !== 5) {
            return true;
        }
        $t = $start . ':00';
        foreach ($taken_norm as $b) {
            if ($b === $t) {
                return false;
            }
        }
        return true;
    }));

    $hint = null;
    $slots_empty_reason = null;
    if (count($slots) === 0) {
        if ($slots_before_booked_filter === 0) {
            if ($apply_same_day_deadline && $now_total !== null) {
                $slots_empty_reason = 'same_day_deadline';
                $hint = 'All slots for today are past the same-day booking cutoff (41 minutes before each start). '
                    . 'Enable "Unlock same-day cutoff" or choose tomorrow\'s date.';
            } elseif ($skipped_past_due_to_now > 0) {
                $slots_empty_reason = 'all_past_today';
                $hint = 'No slots left for the rest of today — all start times are before the current time.';
            } else {
                $slots_empty_reason = 'no_slots_generated';
                $hint = 'No slot windows in 9:00–21:00 for this department duration (unexpected).';
            }
        } else {
            $slots_empty_reason = 'all_booked';
            $hint = 'Every offered start time already has an appointment for this specialist on this date.';
        }
    }

    $conn->close();
    $conn = null;

    $out = [
        'ok' => true,
        'slots' => $slots,
        'department' => $dept_name,
        'booking_buffer_minutes' => $gap_min,
        'same_day_override' => $override_same_day,
        'same_day_deadline_applied' => $apply_same_day_deadline,
    ];
    if ($hint !== null) {
        $out['hint'] = $hint;
        $out['slots_empty_reason'] = $slots_empty_reason;
        $out['message'] = $hint;
    }
    sse_hod_slots_json_out($out);
} catch (Throwable $e) {
    if ($conn instanceof mysqli) {
        @$conn->close();
    }
    sse_hod_slots_json_out([
        'ok' => false,
        'message' => $e->getMessage(),
        'debug' => [
            'exception' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ],
    ]);
}

// Block pending/approved extension windows for this specialist too.
$ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
if ($ext_tbl && $ext_tbl->num_rows > 0) {
    $ext_col = $conn->query("SHOW COLUMNS FROM session_extensions LIKE 'extension_status'");
    if ($ext_col && $ext_col->num_rows > 0) {
        $ext_q = $conn->query("
            SELECT extended_start, extended_end
            FROM session_extensions
            WHERE staff_id = " . (int)$staff_id . "
              AND active_block = 1
              AND COALESCE(extension_status,'pending') IN ('pending','approved')
              AND DATE(extended_start) = '" . $conn->real_escape_string($date) . "'
        ");
        if ($ext_q) {
            while ($er = $ext_q->fetch_assoc()) {
                $sTs = strtotime((string)($er['extended_start'] ?? ''));
                $eTs = strtotime((string)($er['extended_end'] ?? ''));
                if (!$sTs || !$eTs || $eTs <= $sTs) {
                    continue;
                }
                $cur = $sTs;
                while ($cur < $eTs) {
                    $taken_norm[] = date('H:i:00', $cur);
                    $cur += 60;
                }
            }
        }
    }
}

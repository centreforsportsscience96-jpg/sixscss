<?php
/**
 * Facility scheduling buffers (appointments + session_allocations timeline).
 *
 * Booking rule: gap between sessions uses BOOKING_BUFFER_MINUTES (10) by default;
 * Physiotherapy departments use BOOKING_BUFFER_MINUTES_PHYSIO (5). New start X must satisfy
 * previous_block_end <= X − gap minutes, and next_block_start >= new_end + gap minutes.
 *
 * Cancellation rule (X − 1 − 20): for appointment starting at X, the immediately previous
 * block on the same specialist must end <= X − 20 minutes.
 */

if (!defined('BOOKING_BUFFER_MINUTES')) {
    define('BOOKING_BUFFER_MINUTES', 10);
}
/** Gap between consecutive session starts for Physiotherapy (X−1−5 style spacing). */
if (!defined('BOOKING_BUFFER_MINUTES_PHYSIO')) {
    define('BOOKING_BUFFER_MINUTES_PHYSIO', 5);
}

/**
 * Minutes between offered slot starts / booking buffer from department or service label (e.g. "Physiotherapy").
 */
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
if (!defined('CANCELLATION_BUFFER_MINUTES')) {
    define('CANCELLATION_BUFFER_MINUTES', 20);
}
/** Wall-clock: cancellation must be requested on or before (session start − this many minutes). E.g. 9:00 → by 8:09 (51 min before). */
if (!defined('CANCELLATION_CUTOFF_MINS_BEFORE_START')) {
    // UX requirement: booked appointment cancellation until 2 hours before start.
    define('CANCELLATION_CUTOFF_MINS_BEFORE_START', 120);
}
/**
 * Same-day booking / assignment (wall clock): booking must be completed on or before
 * (session_start − BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START), or the slot is blocked.
 * Example: 9:00 AM session → last bookable time 8:19:00 AM (41 minutes before 9:00).
 */
if (!defined('BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START')) {
    define('BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START', 41);
}

/**
 * @return array<int, array{s_ts:int,e_ts:int,src:string}>
 */
function scheduling_normalize_intervals(array $raw): array
{
    usort($raw, function ($a, $b) {
        return $a['s_ts'] <=> $b['s_ts'];
    });
    return $raw;
}

/**
 * Parse one session_allocations row into [start,end] SQL datetimes or null.
 */
function scheduling_sa_row_interval(mysqli $conn, array $row): ?array
{
    static $dept_durations = null;
    if ($dept_durations === null) {
        $dept_durations = [];
        $dr = $conn->query("SELECT name, session_duration FROM departments");
        if ($dr) {
            while ($drow = $dr->fetch_assoc()) {
                $dept_durations[strtolower(trim($drow['name']))] = (int)$drow['session_duration'];
            }
        }
    }

    $date = trim((string)($row['scheduled_date'] ?? ''));
    $time = trim((string)($row['scheduled_time'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return null;
    }
    if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $time)) {
        $time = '09:00:00';
    }
    if (strlen($time) === 5) {
        $time .= ':00';
    }
    
    $session_type = strtolower(trim((string)($row['session_type'] ?? 'regular')));
    $mins = 30; // base default

    if ($session_type === 'counselling') {
        $mins = $dept_durations['counselling'] ?? 30;
    } else {
        // Find registration's department
        $reg_id = (int)($row['registration_id'] ?? 0);
        if ($reg_id > 0) {
            $rq = $conn->query("SELECT referred_to_department FROM registrations WHERE id = $reg_id LIMIT 1");
            if ($rq && $rr = $rq->fetch_assoc()) {
                $dept_name = strtolower(trim($rr['referred_to_department'] ?? ''));
                if ($dept_name !== '' && isset($dept_durations[$dept_name])) {
                    $mins = $dept_durations[$dept_name];
                } else {
                    // Try fallback
                    $derived = scheduling_default_duration_for_service($conn, $dept_name);
                    if ($derived !== null) $mins = $derived;
                }
            }
        }
    }

    $start = $date . ' ' . $time;
    $end = date('Y-m-d H:i:s', strtotime($start . ' +' . $mins . ' minutes'));
    $s_ts = strtotime($start);
    $e_ts = strtotime($end);
    if (!$s_ts || !$e_ts) {
        return null;
    }
    return ['start' => $start, 'end' => $end, 's_ts' => $s_ts, 'e_ts' => $e_ts, 'src' => 'allocation'];
}

/**
 * Intervals for a specialist: non-cancelled appointments + session_allocations.
 *
 * @return array<int, array{s_ts:int,e_ts:int,src:string}>
 */
/**
 * @param array<int,int> $staff_ids
 * @return array<int, array<int, array{s_ts:int,e_ts:int,src:string}>>
 */
function scheduling_get_staff_timelines_batch(mysqli $conn, array $staff_ids, int $exclude_appointment_id = 0): array
{
    $staff_ids = array_values(array_unique(array_filter(array_map('intval', $staff_ids))));
    $map = [];
    foreach ($staff_ids as $id) {
        $map[$id] = [];
    }
    if (empty($staff_ids)) {
        return $map;
    }
    $in = implode(',', $staff_ids);

    $sql = "SELECT staff_id, start_time, end_time FROM appointments WHERE status != 'Cancelled' AND staff_id IN ($in)";
    if ($exclude_appointment_id > 0) {
        $sql .= ' AND id != ' . (int)$exclude_appointment_id;
    }
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $sid = (int)$row['staff_id'];
            if (!isset($map[$sid])) {
                continue;
            }
            $s_ts = strtotime($row['start_time']);
            $e_ts = strtotime($row['end_time']);
            if ($s_ts && $e_ts) {
                $map[$sid][] = ['s_ts' => $s_ts, 'e_ts' => $e_ts, 'src' => 'appointment'];
            }
        }
    }

    $tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($tbl && $tbl->num_rows > 0) {
        $q = "SELECT staff_id, session_type, scheduled_date, scheduled_time FROM session_allocations WHERE staff_id IN ($in) AND LOWER(COALESCE(status,'')) != 'cancelled'";
        $sar = $conn->query($q);
        if ($sar) {
            while ($row = $sar->fetch_assoc()) {
                $sid = (int)$row['staff_id'];
                if (!isset($map[$sid])) {
                    continue;
                }
                $iv = scheduling_sa_row_interval($conn, $row);
                if ($iv) {
                    $map[$sid][] = ['s_ts' => $iv['s_ts'], 'e_ts' => $iv['e_ts'], 'src' => 'allocation'];
                }
            }
        }
    }

    foreach ($map as $sid => $list) {
        $map[$sid] = scheduling_normalize_intervals($list);
    }

    return $map;
}

function scheduling_get_staff_timeline(mysqli $conn, int $staff_id, int $exclude_appointment_id = 0): array
{
    $out = [];
    $sql = 'SELECT id, start_time, end_time FROM appointments WHERE staff_id = ? AND status != \'Cancelled\'';
    if ($exclude_appointment_id > 0) {
        $sql .= ' AND id != ?';
    }
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($exclude_appointment_id > 0) {
            $stmt->bind_param('ii', $staff_id, $exclude_appointment_id);
        } else {
            $stmt->bind_param('i', $staff_id);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && $row = $res->fetch_assoc()) {
            $s_ts = strtotime($row['start_time']);
            $e_ts = strtotime($row['end_time']);
            if ($s_ts && $e_ts) {
                $out[] = ['s_ts' => $s_ts, 'e_ts' => $e_ts, 'src' => 'appointment'];
            }
        }
        $stmt->close();
    }

    $tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($tbl && $tbl->num_rows > 0) {
        $sa = $conn->prepare("SELECT session_type, scheduled_date, scheduled_time FROM session_allocations WHERE staff_id = ? AND LOWER(COALESCE(status,'')) != 'cancelled'");
        if ($sa) {
            $sa->bind_param('i', $staff_id);
            $sa->execute();
            $sar = $sa->get_result();
            while ($sar && $row = $sar->fetch_assoc()) {
                $iv = scheduling_sa_row_interval($conn, $row);
                if ($iv) {
                    $out[] = ['s_ts' => $iv['s_ts'], 'e_ts' => $iv['e_ts'], 'src' => 'allocation'];
                }
            }
            $sa->close();
        }
    }

    return scheduling_normalize_intervals($out);
}

/**
 * Like scheduling_get_staff_timeline but excludes one session_allocation row (by registration_id)
 * so X−1−20 validation can run for cancelling that allocation.
 *
 * @return array<int, array{s_ts:int,e_ts:int,src:string}>
 */
function scheduling_get_staff_timeline_excluding_registration_allocation(mysqli $conn, int $staff_id, int $exclude_registration_id): array
{
    $out = [];
    $sql = 'SELECT id, start_time, end_time FROM appointments WHERE staff_id = ? AND status != \'Cancelled\'';
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('i', $staff_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && $row = $res->fetch_assoc()) {
            $s_ts = strtotime($row['start_time']);
            $e_ts = strtotime($row['end_time']);
            if ($s_ts && $e_ts) {
                $out[] = ['s_ts' => $s_ts, 'e_ts' => $e_ts, 'src' => 'appointment'];
            }
        }
        $stmt->close();
    }

    $tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($tbl && $tbl->num_rows > 0 && $exclude_registration_id > 0) {
        $sa = $conn->prepare("SELECT session_type, scheduled_date, scheduled_time FROM session_allocations WHERE staff_id = ? AND LOWER(COALESCE(status,'')) != 'cancelled' AND registration_id != ?");
        if ($sa) {
            $sa->bind_param('ii', $staff_id, $exclude_registration_id);
            $sa->execute();
            $sar = $sa->get_result();
            while ($sar && $row = $sar->fetch_assoc()) {
                $iv = scheduling_sa_row_interval($conn, $row);
                if ($iv) {
                    $out[] = ['s_ts' => $iv['s_ts'], 'e_ts' => $iv['e_ts'], 'src' => 'allocation'];
                }
            }
            $sa->close();
        }
    } elseif ($tbl && $tbl->num_rows > 0) {
        $sa = $conn->prepare("SELECT session_type, scheduled_date, scheduled_time FROM session_allocations WHERE staff_id = ? AND LOWER(COALESCE(status,'')) != 'cancelled'");
        if ($sa) {
            $sa->bind_param('i', $staff_id);
            $sa->execute();
            $sar = $sa->get_result();
            while ($sar && $row = $sar->fetch_assoc()) {
                $iv = scheduling_sa_row_interval($conn, $row);
                if ($iv) {
                    $out[] = ['s_ts' => $iv['s_ts'], 'e_ts' => $iv['e_ts'], 'src' => 'allocation'];
                }
            }
            $sa->close();
        }
    }

    return scheduling_normalize_intervals($out);
}

/**
 * X−1−20 buffer check for cancelling an HOD-assigned session (session_allocations / registrations allotment).
 *
 * @return array{approved:bool,reason:string,rule:string}
 */
function scheduling_validate_allocation_cancellation(mysqli $conn, int $staff_id, int $registration_id, string $alloc_start_sql): array
{
    if ($staff_id <= 0) {
        return ['approved' => true, 'reason' => '', 'rule' => ''];
    }
    $x_ts = strtotime($alloc_start_sql);
    if (!$x_ts) {
        return ['approved' => false, 'reason' => 'Invalid session start time.', 'rule' => ''];
    }
    $intervals = scheduling_get_staff_timeline_excluding_registration_allocation($conn, $staff_id, $registration_id);
    $max_prev_end = null;
    foreach ($intervals as $iv) {
        if ($iv['e_ts'] <= $x_ts) {
            $max_prev_end = $max_prev_end === null ? $iv['e_ts'] : max($max_prev_end, $iv['e_ts']);
        }
    }
    if ($max_prev_end === null) {
        return ['approved' => true, 'reason' => '', 'rule' => ''];
    }
    $need_before = $x_ts - (CANCELLATION_BUFFER_MINUTES * 60);
    if ($max_prev_end > $need_before) {
        return [
            'approved' => false,
            'reason' => 'Cancellation rule (X−1−20): the previous session on this specialist does not end at least ' . CANCELLATION_BUFFER_MINUTES . ' minutes before this session start — cancellation not allowed.',
            'rule' => 'X-1-20',
        ];
    }

    return ['approved' => true, 'reason' => '', 'rule' => ''];
}

/**
 * Athlete timeline: their appointments + allocations (same registration).
 *
 * @return array<int, array{s_ts:int,e_ts:int,src:string}>
 */
function scheduling_get_athlete_timeline(mysqli $conn, int $registration_id, int $exclude_appointment_id = 0): array
{
    $out = [];
    $sql = 'SELECT id, start_time, end_time FROM appointments WHERE registration_id = ? AND status != \'Cancelled\'';
    if ($exclude_appointment_id > 0) {
        $sql .= ' AND id != ?';
    }
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($exclude_appointment_id > 0) {
            $stmt->bind_param('ii', $registration_id, $exclude_appointment_id);
        } else {
            $stmt->bind_param('i', $registration_id);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && $row = $res->fetch_assoc()) {
            $s_ts = strtotime($row['start_time']);
            $e_ts = strtotime($row['end_time']);
            if ($s_ts && $e_ts) {
                $out[] = ['s_ts' => $s_ts, 'e_ts' => $e_ts, 'src' => 'appointment'];
            }
        }
        $stmt->close();
    }

    $tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($tbl && $tbl->num_rows > 0) {
        $sa = $conn->prepare("SELECT session_type, scheduled_date, scheduled_time FROM session_allocations WHERE registration_id = ? AND LOWER(COALESCE(status,'')) != 'cancelled'");
        if ($sa) {
            $sa->bind_param('i', $registration_id);
            $sa->execute();
            $sar = $sa->get_result();
            while ($sar && $row = $sar->fetch_assoc()) {
                $iv = scheduling_sa_row_interval($conn, $row);
                if ($iv) {
                    $out[] = ['s_ts' => $iv['s_ts'], 'e_ts' => $iv['e_ts'], 'src' => 'allocation'];
                }
            }
            $sa->close();
        }
    }

    return scheduling_normalize_intervals($out);
}

/**
 * @param array<int, array{s_ts:int,e_ts:int,src:string}> $intervals
 * @return array{approved:bool,reason:string,rule:string}
 */
function scheduling_validate_booking_buffers(array $intervals, int $start_ts, int $end_ts, int $buffer_seconds, string $context_label = 'schedule'): array
{
    $buf_mins = max(1, (int) round($buffer_seconds / 60));
    $rule_tag = 'X-1-' . $buf_mins;

    foreach ($intervals as $iv) {
        if (!($iv['e_ts'] <= $start_ts || $iv['s_ts'] >= $end_ts)) {
            return [
                'approved' => false,
                'reason' => 'Overlaps an existing session on ' . $context_label . '.',
                'rule' => 'overlap',
            ];
        }
    }

    $max_prev_end = null;
    foreach ($intervals as $iv) {
        if ($iv['e_ts'] <= $start_ts) {
            $max_prev_end = $max_prev_end === null ? $iv['e_ts'] : max($max_prev_end, $iv['e_ts']);
        }
    }
    if ($max_prev_end !== null && $start_ts < $max_prev_end + $buffer_seconds) {
        return [
            'approved' => false,
            'reason' => 'Booking rule (' . $rule_tag . '): previous session ends too close to this start — need at least ' . $buf_mins . ' minutes clear before X on ' . $context_label . '.',
            'rule' => $rule_tag,
        ];
    }

    $min_next_start = null;
    foreach ($intervals as $iv) {
        if ($iv['s_ts'] >= $end_ts) {
            $min_next_start = $min_next_start === null ? $iv['s_ts'] : min($min_next_start, $iv['s_ts']);
        }
    }
    if ($min_next_start !== null && $min_next_start < $end_ts + $buffer_seconds) {
        return [
            'approved' => false,
            'reason' => 'Booking rule (' . $rule_tag . '): next session starts too soon after this booking ends — need at least ' . $buf_mins . ' minutes gap on ' . $context_label . '.',
            'rule' => $rule_tag,
        ];
    }

    return ['approved' => true, 'reason' => '', 'rule' => ''];
}

/**
 * @return array{approved:bool,reason:string,rule:string}
 */
function scheduling_validate_cancellation(mysqli $conn, int $appointment_id, int $staff_id, string $appt_start_sql): array
{
    if ($staff_id <= 0) {
        return ['approved' => true, 'reason' => '', 'rule' => ''];
    }
    $x_ts = strtotime($appt_start_sql);
    if (!$x_ts) {
        return ['approved' => false, 'reason' => 'Invalid appointment start time.', 'rule' => ''];
    }
    $intervals = scheduling_get_staff_timeline($conn, $staff_id, $appointment_id);
    $max_prev_end = null;
    foreach ($intervals as $iv) {
        if ($iv['e_ts'] <= $x_ts) {
            $max_prev_end = $max_prev_end === null ? $iv['e_ts'] : max($max_prev_end, $iv['e_ts']);
        }
    }
    if ($max_prev_end === null) {
        return ['approved' => true, 'reason' => '', 'rule' => ''];
    }
    $need_before = $x_ts - (CANCELLATION_BUFFER_MINUTES * 60);
    if ($max_prev_end > $need_before) {
        return [
            'approved' => false,
            'reason' => 'Cancellation rule (X−1−20): the previous session on this specialist does not end at least ' . CANCELLATION_BUFFER_MINUTES . ' minutes before this appointment start — cancellation not allowed.',
            'rule' => 'X-1-20',
        ];
    }

    return ['approved' => true, 'reason' => '', 'rule' => ''];
}

/**
 * Default duration minutes from service_type name (fetched from departments table).
 */
function scheduling_default_duration_for_service(mysqli $conn, string $service_type): ?int
{
    $s = trim($service_type);
    if ($s === '') {
        return null;
    }
    if (strpos(strtolower($s), 'vip') !== false) {
        return null;
    }

    $stmt = $conn->prepare("SELECT session_duration FROM departments WHERE name = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $s);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $row = $res->fetch_assoc()) {
            $stmt->close();
            return (int)$row['session_duration'];
        }
        $stmt->close();
    }

    // Fallback logic if department name doesn't match exactly
    $sl = strtolower($s);
    if (strpos($sl, 'physio') !== false || strpos($sl, 'physiotherapy') !== false) {
        $name = 'Physiotherapy';
    } elseif (strpos($sl, 'snc') !== false || strpos($sl, 'strength') !== false || strpos($sl, 'conditioning') !== false || strpos($sl, 's and c') !== false) {
        $name = 'S and C';
    } elseif (strpos($sl, 'counselling') !== false) {
        $name = 'Counselling';
    } else {
        return null;
    }

    $stmt = $conn->prepare("SELECT session_duration FROM departments WHERE name = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $name);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $row = $res->fetch_assoc()) {
            $stmt->close();
            return (int)$row['session_duration'];
        }
        $stmt->close();
    }

    return null;
}

<?php
/**
 * Loads active attendance rule values from attendance_rules and returns time values used by
 * attendance pages and cron. Call get_attendance_time_config($conn) with an open DB connection.
 * Returns: open_minutes (e.g. 535 = 8:55), close_minutes (e.g. 570 = 9:30), default_end_time (e.g. '19:00:00').
 */
function parse_time_to_minutes($value) {
    if ($value === null || $value === '') return null;
    $value = trim($value);
    if (preg_match('/^(\d{1,2}):(\d{2})(?:\s*[–\-]\s*(\d{1,2}):(\d{2}))?$/u', $value, $m)) {
        return (int)$m[1] * 60 + (int)$m[2];
    }
    if (preg_match('/^(\d{1,2}):(\d{2})$/u', $value, $m)) {
        return (int)$m[1] * 60 + (int)$m[2];
    }
    return null;
}

function parse_time_to_string($value) {
    if ($value === null || $value === '') return null;
    $value = trim($value);
    if (preg_match('/^(\d{1,2}):(\d{2})$/u', $value, $m)) {
        return sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
    }
    if (preg_match('/^(\d{1,2}):(\d{2})\s*[–\-]/u', $value, $m)) {
        return sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
    }
    return null;
}

/**
 * Pick best matching rule value for a given rule name: prefer role+college match, then role, then All.
 */
function pick_rule_value($candidates, $role, $college) {
    $college = $college !== null && $college !== '' ? trim($college) : null;
    $best = null;
    $best_score = -1;
    foreach ($candidates as $r) {
        $app_to = $r['applicable_to'] ?? 'All';
        $app_col = isset($r['applicable_college']) ? trim((string)$r['applicable_college']) : null;
        if ($app_col === '') $app_col = null;
        $score = 0;
        if ($app_to === 'All') $score = 1;
        elseif ($app_to === $role && $app_col === null) $score = 2;
        elseif ($app_to === $role && $college !== null && $app_col === $college) $score = 3;
        else continue;
        if ($score > $best_score) {
            $best_score = $score;
            $best = $r['rule_value'];
        }
    }
    return $best;
}

/**
 * @param mysqli $conn Database connection (must be open)
 * @param string|null $role Optional role (e.g. 'Interns') for rule targeting
 * @param string|null $college Optional college name when role is Interns (from registrations.college)
 * @return array{open_minutes: int, close_minutes: int, default_end_time: string, open_display: string, close_display: string}
 */
function get_attendance_time_config($conn, $role = null, $college = null) {
    $defaults = [
        'open_minutes' => 8 * 60 + 55,
        'close_minutes' => 9 * 60 + 30,
        'default_end_time' => '19:00:00',
        'open_display' => '8:55 AM',
        'close_display' => '9:30 AM',
    ];

    $res = @$conn->query("SELECT rule_name, rule_value, applicable_to, applicable_college FROM attendance_rules WHERE is_active = 1");
    if (!$res || $res->num_rows === 0) {
        return $defaults;
    }
    $by_name = [];
    while ($row = $res->fetch_assoc()) {
        $by_name[$row['rule_name']][] = $row;
    }
    $rules = [];
    foreach ($by_name as $name => $candidates) {
        $val = null;
        if ($role !== null && $role !== '') {
            $val = pick_rule_value($candidates, $role, $college);
        } else {
            foreach ($candidates as $r) {
                if (($r['applicable_to'] ?? '') === 'All') {
                    $val = $r['rule_value'];
                    break;
                }
            }
            if ($val === null && !empty($candidates)) $val = $candidates[0]['rule_value'];
        }
        if ($val !== null) $rules[$name] = $val;
    }

    $open_minutes = null;
    $close_minutes = null;
    $default_end_time = null;

    if (!empty($rules['Attendance page visible from'])) {
        $open_minutes = parse_time_to_minutes($rules['Attendance page visible from']);
    }
    if ($open_minutes === null && !empty($rules['Mark attendance window'])) {
        $v = $rules['Mark attendance window'];
        if (preg_match('/^(\d{1,2}):(\d{2})\s*[–\-]\s*(\d{1,2}):(\d{2})$/u', trim($v), $m)) {
            $open_minutes = (int)$m[1] * 60 + (int)$m[2];
        }
    }
    if ($open_minutes === null) $open_minutes = $defaults['open_minutes'];

    if (!empty($rules['Absent after deadline'])) {
        $close_minutes = parse_time_to_minutes($rules['Absent after deadline']);
    }
    if ($close_minutes === null && !empty($rules['Mark attendance window'])) {
        $v = $rules['Mark attendance window'];
        if (preg_match('/^(\d{1,2}):(\d{2})\s*[–\-]\s*(\d{1,2}):(\d{2})$/u', trim($v), $m)) {
            $close_minutes = (int)$m[3] * 60 + (int)$m[4];
        }
    }
    if ($close_minutes === null) $close_minutes = $defaults['close_minutes'];

    // Interns (except Manjunatha College of Physiotherapy): Mark Attendance window 8:55 AM – 10:00 AM, active immediately
    if ($role === 'Interns') {
        $college_trim = $college !== null ? trim((string)$college) : '';
        $is_manjunatha = (strcasecmp($college_trim, 'Manjunatha College of Physiotherapy') === 0);
        if (!$is_manjunatha) {
            $open_minutes = 8 * 60 + 55;   // 8:55 AM
            $close_minutes = 10 * 60 + 0;  // 10:00 AM
        }
    }

    if (!empty($rules['Default end time'])) {
        $default_end_time = parse_time_to_string($rules['Default end time']);
    }
    if ($default_end_time === null) $default_end_time = $defaults['default_end_time'];

    $format_display = function($mins) {
        $h = (int)floor($mins / 60);
        $m = $mins % 60;
        if ($h < 12) return $h . ':' . sprintf('%02d', $m) . ' AM';
        if ($h === 12) return '12:' . sprintf('%02d', $m) . ' PM';
        return ($h - 12) . ':' . sprintf('%02d', $m) . ' PM';
    };

    return [
        'open_minutes' => $open_minutes,
        'close_minutes' => $close_minutes,
        'default_end_time' => $default_end_time,
        'open_display' => $format_display($open_minutes),
        'close_display' => $format_display($close_minutes),
    ];
}

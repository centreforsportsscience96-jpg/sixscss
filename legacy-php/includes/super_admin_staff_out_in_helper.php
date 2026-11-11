<?php
/**
 * Super Admin staff attendance display helpers:
 * - Out / In office: switch_out_of_office / switch_in_office from logs
 * - Start of day: first start_in_office | start_out_of_office | start_leave (Save start of day),
 *   not staff_attendance.start_ts (which updates on return from out-of-office)
 */

function super_admin_out_in_from_events(array $events_chronological) {
    $lastOut = null;
    $lastInAfterOut = null;
    foreach ($events_chronological as $e) {
        $a = $e['action'] ?? '';
        $t = $e['logged_at'] ?? '';
        if ($t === '') {
            continue;
        }
        if ($a === 'switch_out_of_office') {
            $lastOut = $t;
            $lastInAfterOut = null;
        } elseif ($a === 'switch_in_office' && $lastOut !== null) {
            $lastInAfterOut = $t;
        }
    }
    $fmt = function ($ts) {
        if (!$ts || strtotime($ts) === false) {
            return '';
        }
        return date('g:i A', strtotime($ts));
    };
    return [
        'out_office' => $lastOut ? $fmt($lastOut) : '',
        'in_office' => $lastInAfterOut ? $fmt($lastInAfterOut) : '',
    ];
}

/**
 * @return array user_id => ['out_office','in_office','start_of_day'] — start_of_day from log when available
 */
function super_admin_fetch_out_in_map(mysqli $conn, array $list, $date) {
    $map = [];
    $specIds = [];
    $staffPairs = [];
    foreach ($list as $r) {
        $uid = (int)($r['user_id'] ?? 0);
        if ($uid <= 0) {
            continue;
        }
        $map[$uid] = ['out_office' => '', 'in_office' => '', 'start_of_day' => ''];
        $role = $r['role'] ?? '';
        if ($role === 'Specialist' || $role === 'Centre Head') {
            $specIds[] = $uid;
        } elseif ($role === 'Admin' || $role === 'IT Support') {
            $staffPairs[$uid . '|' . $role] = true;
        }
    }

    $specIds = array_values(array_unique(array_filter($specIds)));
    if (!empty($specIds)) {
        $tbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance_log'");
        if ($tbl && $tbl->num_rows > 0) {
            $placeholders = implode(',', array_fill(0, count($specIds), '?'));
            $types = str_repeat('i', count($specIds)) . 's';
            $params = array_merge($specIds, [$date]);
            $sql = "SELECT user_id, logged_at, action FROM specialist_attendance_log
                    WHERE user_id IN ($placeholders) AND attendance_date = ?
                    AND action IN ('switch_out_of_office','switch_in_office')
                    ORDER BY user_id, logged_at ASC";
            $st = $conn->prepare($sql);
            if ($st) {
                $st->bind_param($types, ...$params);
                $st->execute();
                $res = $st->get_result();
                $byUser = [];
                while ($row = $res->fetch_assoc()) {
                    $u = (int)$row['user_id'];
                    if (!isset($byUser[$u])) {
                        $byUser[$u] = [];
                    }
                    $byUser[$u][] = $row;
                }
                $st->close();
                foreach ($byUser as $uid => $ev) {
                    if (isset($map[$uid])) {
                        $p = super_admin_out_in_from_events($ev);
                        $map[$uid]['out_office'] = $p['out_office'];
                        $map[$uid]['in_office'] = $p['in_office'];
                    }
                }
            }
            // Day start (Save start of day) — first start_* log entry
            $sql2 = "SELECT user_id, MIN(logged_at) AS t FROM specialist_attendance_log
                     WHERE user_id IN ($placeholders) AND attendance_date = ?
                     AND action IN ('start_in_office','start_out_of_office','start_leave')
                     GROUP BY user_id";
            $st2 = $conn->prepare($sql2);
            if ($st2) {
                $st2->bind_param($types, ...$params);
                $st2->execute();
                $r2 = $st2->get_result();
                while ($row = $r2->fetch_assoc()) {
                    $u = (int)$row['user_id'];
                    $t = $row['t'] ?? '';
                    if (isset($map[$u]) && $t !== '' && strtotime($t) !== false) {
                        $map[$u]['start_of_day'] = date('g:i A', strtotime($t));
                    }
                }
                $st2->close();
            }
        }
    }

    $staffUids = [];
    foreach ($list as $r) {
        if (in_array($r['role'] ?? '', ['Admin', 'IT Support'], true)) {
            $staffUids[] = (int)$r['user_id'];
        }
    }
    $staffUids = array_values(array_unique(array_filter($staffUids)));
    if (!empty($staffUids)) {
        $tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance_log'");
        if ($tbl && $tbl->num_rows > 0) {
            $placeholders = implode(',', array_fill(0, count($staffUids), '?'));
            $types = str_repeat('i', count($staffUids)) . 's';
            $params = array_merge($staffUids, [$date]);
            $sql = "SELECT user_id, role, logged_at, action FROM staff_attendance_log
                    WHERE user_id IN ($placeholders) AND attendance_date = ?
                    AND action IN ('switch_out_of_office','switch_in_office')
                    ORDER BY user_id, role, logged_at ASC";
            $st = $conn->prepare($sql);
            if ($st) {
                $st->bind_param($types, ...$params);
                $st->execute();
                $res = $st->get_result();
                $byKey = [];
                while ($row = $res->fetch_assoc()) {
                    $k = (int)$row['user_id'] . '|' . ($row['role'] ?? '');
                    if (empty($staffPairs[$k])) {
                        continue;
                    }
                    if (!isset($byKey[$k])) {
                        $byKey[$k] = [];
                    }
                    $byKey[$k][] = $row;
                }
                $st->close();
                foreach ($byKey as $k => $ev) {
                    [$uid] = explode('|', $k, 2);
                    $uid = (int)$uid;
                    if (isset($map[$uid])) {
                        $p = super_admin_out_in_from_events($ev);
                        $map[$uid]['out_office'] = $p['out_office'];
                        $map[$uid]['in_office'] = $p['in_office'];
                    }
                }
            }
            $sql2 = "SELECT user_id, role, MIN(logged_at) AS t FROM staff_attendance_log
                     WHERE user_id IN ($placeholders) AND attendance_date = ?
                     AND action IN ('start_in_office','start_out_of_office','start_leave')
                     GROUP BY user_id, role";
            $st2 = $conn->prepare($sql2);
            if ($st2) {
                $st2->bind_param($types, ...$params);
                $st2->execute();
                $r2 = $st2->get_result();
                while ($row = $r2->fetch_assoc()) {
                    $k = (int)$row['user_id'] . '|' . ($row['role'] ?? '');
                    if (empty($staffPairs[$k])) {
                        continue;
                    }
                    $uid = (int)$row['user_id'];
                    $t = $row['t'] ?? '';
                    if (isset($map[$uid]) && $t !== '' && strtotime($t) !== false) {
                        $map[$uid]['start_of_day'] = date('g:i A', strtotime($t));
                    }
                }
                $st2->close();
            }
        }
    }

    return $map;
}

/**
 * Start Time cell: log-based start of day, else staff_attendance.start_ts (cron / legacy).
 */
function super_admin_display_start_time(array $row, array $extras) {
    if (!empty($extras['start_of_day'])) {
        return $extras['start_of_day'];
    }
    if (!empty($row['start_ts']) && strtotime($row['start_ts']) !== false) {
        return date('g:i A', strtotime($row['start_ts']));
    }
    return '';
}

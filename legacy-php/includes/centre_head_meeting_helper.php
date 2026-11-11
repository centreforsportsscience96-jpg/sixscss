<?php
/**
 * Centre Head scheduled meetings: schema, allocation blocking, calendar payloads.
 */
declare(strict_types=1);

function centre_head_meeting_ensure_schema(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS cross_department_meetings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        created_by INT NOT NULL,
        title VARCHAR(200) NOT NULL,
        meeting_at DATETIME NOT NULL,
        meeting_end DATETIME NULL,
        location VARCHAR(200) NULL,
        notes TEXT NULL,
        departments_csv VARCHAR(500) NULL,
        scope VARCHAR(20) NOT NULL DEFAULT 'department',
        department_id INT NULL,
        target_user_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_cdm_time (meeting_at),
        KEY idx_cdm_dept (department_id),
        KEY idx_cdm_target (target_user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    foreach (
        [
            'meeting_end' => 'ALTER TABLE cross_department_meetings ADD COLUMN meeting_end DATETIME NULL AFTER meeting_at',
            'scope' => "ALTER TABLE cross_department_meetings ADD COLUMN scope VARCHAR(20) NOT NULL DEFAULT 'department' AFTER departments_csv",
            'department_id' => 'ALTER TABLE cross_department_meetings ADD COLUMN department_id INT NULL AFTER scope',
            'target_user_id' => 'ALTER TABLE cross_department_meetings ADD COLUMN target_user_id INT NULL AFTER department_id',
        ] as $col => $sql
    ) {
        $chk = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cross_department_meetings' AND COLUMN_NAME = '" . $conn->real_escape_string($col) . "'");
        if (!$chk || $chk->num_rows === 0) {
            $conn->query($sql);
        }
    }
}

/**
 * @return array{0: string, 1: string} ISO-like datetime strings for overlap checks
 */
function centre_head_meeting_window_bounds(array $row): array
{
    $start = trim((string) ($row['meeting_at'] ?? ''));
    $endRaw = isset($row['meeting_end']) ? trim((string) $row['meeting_end']) : '';
    $tsStart = $start !== '' ? strtotime($start) : false;
    if ($tsStart === false) {
        return [date('Y-m-d H:i:s'), date('Y-m-d H:i:s')];
    }
    if ($endRaw !== '') {
        $tsEnd = strtotime($endRaw);
        if ($tsEnd !== false && $tsEnd > $tsStart) {
            return [date('Y-m-d H:i:s', $tsStart), date('Y-m-d H:i:s', $tsEnd)];
        }
    }

    return [date('Y-m-d H:i:s', $tsStart), date('Y-m-d H:i:s', $tsStart + 3600)];
}

/**
 * @return string|null Error message when assignment must be blocked
 */
function centre_head_meeting_assignment_blocked_message(mysqli $conn, int $staff_id, string $appointment_date, string $appointment_time): ?string
{
    if ($staff_id <= 0) {
        return null;
    }
    centre_head_meeting_ensure_schema($conn);
    $st = $conn->prepare(
        'SELECT s.staff_id, s.user_id, u.department_id
         FROM staff s
         INNER JOIN users u ON u.id = s.user_id
         WHERE s.staff_id = ?
         LIMIT 1'
    );
    if (!$st) {
        return null;
    }
    $st->bind_param('i', $staff_id);
    $st->execute();
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $st->close();
    if (!$row) {
        return null;
    }
    $userId = (int) ($row['user_id'] ?? 0);
    $deptId = (int) ($row['department_id'] ?? 0);
    $time = $appointment_time;
    if (strlen($time) === 5) {
        $time .= ':00';
    }
    $sessionStart = strtotime($appointment_date . ' ' . $time);
    if ($sessionStart === false) {
        return null;
    }
    $sessionEnd = $sessionStart + 3600;
    $sStart = date('Y-m-d H:i:s', $sessionStart);
    $sEnd = date('Y-m-d H:i:s', $sessionEnd);

    $q = $conn->prepare(
        'SELECT id, title, meeting_at, meeting_end, scope, department_id, target_user_id
         FROM cross_department_meetings
         WHERE meeting_at < ? AND COALESCE(meeting_end, DATE_ADD(meeting_at, INTERVAL 1 HOUR)) > ?'
    );
    if (!$q) {
        return null;
    }
    $q->bind_param('ss', $sEnd, $sStart);
    $q->execute();
    $resM = $q->get_result();
    $q->close();
    if (!$resM) {
        return null;
    }
    while ($m = $resM->fetch_assoc()) {
        $scope = strtolower(trim((string) ($m['scope'] ?? 'department')));
        if ($scope === '') {
            $scope = 'department';
        }
        if ($scope === 'user') {
            $tid = (int) ($m['target_user_id'] ?? 0);
            if ($tid > 0 && $tid === $userId) {
                return 'This time overlaps a Centre Head meeting scheduled for you. Choose another slot.';
            }
            continue;
        }
        $mdid = (int) ($m['department_id'] ?? 0);
        if ($mdid > 0 && $deptId > 0 && $mdid === $deptId) {
            return 'This time overlaps a department meeting scheduled by Centre Head. No sessions can be allocated to the department during that window.';
        }
    }

    return null;
}


/**
 * Build one FullCalendar-style event array for a meeting row (timed, not all-day).
 *
 * @return array<string, mixed>
 */
function centre_head_meeting_to_calendar_event(array $m): array
{
    [$ms, $me] = centre_head_meeting_window_bounds($m);
    $start = str_replace(' ', 'T', $ms);
    $end = str_replace(' ', 'T', $me);
    $scope = strtolower(trim((string) ($m['scope'] ?? 'department')));
    $label = (string) ($m['title'] ?? 'Meeting');
    $departmentName = trim((string) ($m['department_name'] ?? ''));
    $targetUserName = trim((string) ($m['target_user_name'] ?? ''));
    if ($scope === 'user') {
        $label = 'Meeting (1:1) — ' . $label;
    } else {
        $label = 'Dept meeting — ' . $label;
    }

    return [
        'id' => 'ch-meeting-' . (int) ($m['id'] ?? 0),
        'title' => $label,
        'start' => $start,
        'end' => $end,
        'backgroundColor' => '#7c3aed',
        'borderColor' => '#6d28d9',
        'textColor' => '#ffffff',
        'extendedProps' => [
            'type' => 'centre_head_meeting',
            'meetingId' => (int) ($m['id'] ?? 0),
            'scope' => $scope,
            'departmentId' => (int) ($m['department_id'] ?? 0),
            'targetUserId' => (int) ($m['target_user_id'] ?? 0),
            'departmentName' => $departmentName,
            'targetUserName' => $targetUserName,
            'location' => (string) ($m['location'] ?? ''),
            'notes' => (string) ($m['notes'] ?? ''),
        ],
    ];
}

/**
 * Central scheduler: who can see which meetings.
 *
 * @param array{can_see_all?: bool, user_id?: int, viewer_department_id?: int} $ctx
 */
function centre_head_meeting_append_calendar_events(mysqli $conn, array &$events, array $ctx): void
{
    centre_head_meeting_ensure_schema($conn);
    $res = $conn->query("SELECT m.*, d.name AS department_name,
                                COALESCE(NULLIF(TRIM(t.full_name), ''), t.username, '') AS target_user_name
                         FROM cross_department_meetings m
                         LEFT JOIN departments d ON d.id = m.department_id
                         LEFT JOIN users t ON t.id = m.target_user_id
                         ORDER BY m.meeting_at ASC");
    if (!$res) {
        return;
    }
    $canSeeAll = !empty($ctx['can_see_all']);
    $uid = (int) ($ctx['user_id'] ?? 0);
    $viewerDept = (int) ($ctx['viewer_department_id'] ?? 0);
    while ($m = $res->fetch_assoc()) {
        if ($canSeeAll) {
            $events[] = centre_head_meeting_to_calendar_event($m);

            continue;
        }
        $sc = strtolower(trim((string) ($m['scope'] ?? 'department')));
        if ($sc === '') {
            $sc = 'department';
        }
        if ($sc === 'user') {
            $tid = (int) ($m['target_user_id'] ?? 0);
            if ($tid > 0 && $tid === $uid) {
                $events[] = centre_head_meeting_to_calendar_event($m);
            }

            continue;
        }
        $mdid = (int) ($m['department_id'] ?? 0);
        if ($mdid > 0 && $viewerDept > 0 && $mdid === $viewerDept) {
            $events[] = centre_head_meeting_to_calendar_event($m);
        }
    }
}

/**
 * Specialist / HOD scheduler (fetch_events_specialist): meetings affecting listed staff.
 *
 * @param int[] $staff_ids
 */
function centre_head_meeting_append_specialist_events(mysqli $conn, array &$events, array $staff_ids): void
{
    centre_head_meeting_ensure_schema($conn);
    $staff_ids = array_values(array_unique(array_filter(array_map('intval', $staff_ids))));
    if ($staff_ids === []) {
        return;
    }
    $in = implode(',', $staff_ids);
    $mapRes = $conn->query(
        "SELECT s.staff_id, s.user_id, COALESCE(u.department_id, 0) AS department_id
         FROM staff s
         INNER JOIN users u ON u.id = s.user_id
         WHERE s.staff_id IN ({$in})"
    );
    $byUser = [];
    $byDept = [];
    if ($mapRes) {
        while ($r = $mapRes->fetch_assoc()) {
            $sid = (int) ($r['staff_id'] ?? 0);
            $byUser[(int) ($r['user_id'] ?? 0)] = true;
            $byDept[(int) ($r['department_id'] ?? 0)] = true;
        }
    }
    $res = $conn->query("SELECT m.*, d.name AS department_name,
                                COALESCE(NULLIF(TRIM(t.full_name), ''), t.username, '') AS target_user_name
                         FROM cross_department_meetings m
                         LEFT JOIN departments d ON d.id = m.department_id
                         LEFT JOIN users t ON t.id = m.target_user_id
                         ORDER BY m.meeting_at ASC");
    if (!$res) {
        return;
    }
    while ($m = $res->fetch_assoc()) {
        $show = false;
        $sc = strtolower(trim((string) ($m['scope'] ?? 'department')));
        if ($sc === 'user') {
            $tid = (int) ($m['target_user_id'] ?? 0);
            if ($tid > 0 && isset($byUser[$tid])) {
                $show = true;
            }
        } else {
            $mdid = (int) ($m['department_id'] ?? 0);
            if ($mdid > 0 && isset($byDept[$mdid])) {
                $show = true;
            }
        }
        if ($show) {
            $events[] = centre_head_meeting_to_calendar_event($m);
        }
    }
}

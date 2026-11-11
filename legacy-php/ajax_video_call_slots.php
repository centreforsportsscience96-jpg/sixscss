<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/video_call_helpers.php';
header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = trim($_GET['action'] ?? $_POST['action'] ?? '');

$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');

ensure_video_call_schema($conn);

$session_role = strtolower(trim((string)($_SESSION['role'] ?? '')));
$is_it_user = in_array($session_role, ['it support', 'super admin', 'admin'], true);

switch ($action) {

    // 1. Get available slots for front desk booking
    case 'get_available_slots':
        $staff_id = (int)($_GET['staff_id'] ?? $_POST['staff_id'] ?? 0);
        $date = trim($_GET['date'] ?? $_POST['date'] ?? '');
        $dept_id = (int)($_GET['department_id'] ?? $_POST['department_id'] ?? 0);

        if ($staff_id <= 0 || $date === '') {
            echo json_encode(['ok' => true, 'slots' => []]);
            exit;
        }

        $slots = video_call_get_available_slots($conn, $staff_id, $date, $dept_id);
        echo json_encode(['ok' => true, 'slots' => $slots]);
        break;

    // 2. Get specialists by department (or all)
    case 'get_specialists':
        $dept_id = (int)($_GET['department_id'] ?? $_POST['department_id'] ?? 0);
        $dept_name = trim($_GET['department_name'] ?? $_POST['department_name'] ?? '');

        // Role exclusion filter: never include administrative/management accounts
        $role_filter = "AND (u.active IS NULL OR u.active = 1) AND COALESCE(u.suspended, 0) = 0 AND LOWER(TRIM(u.role)) NOT IN ('athlete', 'visitor', 'intern', 'super admin', 'super user', 'director', 'admin', 'it support', 'centre head', 'accountant')";

        $specialists = [];
        if ($dept_id > 0) {
            $sql = "SELECT DISTINCT s.staff_id, s.full_name, s.user_id,
                           GROUP_CONCAT(DISTINCT d.name SEPARATOR ', ') AS department_name
                    FROM staff s
                    INNER JOIN users u ON u.id = s.user_id
                    LEFT JOIN user_department_mapping udm ON udm.user_id = u.id
                    LEFT JOIN departments d ON (d.id = udm.department_id OR d.id = u.department_id)
                    WHERE (udm.department_id = ? OR u.department_id = ?)
                      {$role_filter}
                    GROUP BY s.staff_id
                    ORDER BY s.full_name ASC";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('ii', $dept_id, $dept_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $specialists[] = [
                        'staff_id' => (int)$r['staff_id'],
                        'full_name' => trim((string)$r['full_name']),
                        'department_name' => (string)($r['department_name'] ?? '')
                    ];
                }
                $stmt->close();
            }
        } elseif ($dept_name !== '' && strtolower($dept_name) !== 'specialists') {
            // Flexible matching for department name / aliases
            $dept_like = '%' . $dept_name . '%';
            $dn_low = strtolower($dept_name);
            if ($dn_low === 's and c' || $dn_low === 's & c' || strpos($dn_low, 'strength') !== false) {
                $dept_like = '%Strength%';
            } elseif (strpos($dn_low, 'physio') !== false) {
                $dept_like = '%Physio%';
            } elseif (strpos($dn_low, 'psych') !== false) {
                $dept_like = '%Psych%';
            } elseif (strpos($dn_low, 'nutri') !== false) {
                $dept_like = '%Nutri%';
            } elseif (strpos($dn_low, 'bio') !== false) {
                $dept_like = '%Bio%';
            } elseif (strpos($dn_low, 'physiol') !== false) {
                $dept_like = '%Physiol%';
            }

            $sql = "SELECT DISTINCT s.staff_id, s.full_name, s.user_id,
                           GROUP_CONCAT(DISTINCT d.name SEPARATOR ', ') AS department_name
                    FROM staff s
                    INNER JOIN users u ON u.id = s.user_id
                    LEFT JOIN user_department_mapping udm ON udm.user_id = u.id
                    LEFT JOIN departments d ON (d.id = udm.department_id OR d.id = u.department_id)
                    WHERE (d.name LIKE ? OR LOWER(d.name) = LOWER(?))
                      {$role_filter}
                    GROUP BY s.staff_id
                    ORDER BY s.full_name ASC";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('ss', $dept_like, $dept_name);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $specialists[] = [
                        'staff_id' => (int)$r['staff_id'],
                        'full_name' => trim((string)$r['full_name']),
                        'department_name' => (string)($r['department_name'] ?? '')
                    ];
                }
                $stmt->close();
            }
        } else {
            // All active specialists
            $sql = "SELECT DISTINCT s.staff_id, s.full_name, s.user_id,
                           GROUP_CONCAT(DISTINCT d.name SEPARATOR ', ') AS department_name
                    FROM staff s
                    INNER JOIN users u ON u.id = s.user_id
                    LEFT JOIN user_department_mapping udm ON udm.user_id = u.id
                    LEFT JOIN departments d ON (d.id = udm.department_id OR d.id = u.department_id)
                    WHERE 1=1
                      {$role_filter}
                    GROUP BY s.staff_id
                    ORDER BY s.full_name ASC";
            $res = $conn->query($sql);
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $specialists[] = [
                        'staff_id' => (int)$r['staff_id'],
                        'full_name' => trim((string)$r['full_name']),
                        'department_name' => (string)($r['department_name'] ?? '')
                    ];
                }
            }
        }

        echo json_encode(['ok' => true, 'specialists' => $specialists]);
        break;

    // 3. Create video call slot(s) - IT Support / Admin only
    case 'create_slots':
        if (!$is_it_user) {
            echo json_encode(['ok' => false, 'message' => 'Permission denied. IT access required.']);
            exit;
        }

        @set_time_limit(180);

        $staff_id = (int)($_POST['staff_id'] ?? 0);
        $dept_id = (int)($_POST['department_id'] ?? 0);
        $date_mode = trim($_POST['date_mode'] ?? 'everyday');
        $start_time = trim($_POST['start_time'] ?? '');
        $end_time = trim($_POST['end_time'] ?? '');
        $platform = trim($_POST['platform'] ?? 'Google Meet');
        $meeting_link = trim($_POST['meeting_link'] ?? '');
        $duration_minutes = (int)($_POST['duration_minutes'] ?? 30);
        $is_bulk = (string)($_POST['is_bulk'] ?? '') === '1';

        if ($staff_id <= 0 || $start_time === '' || $end_time === '') {
            echo json_encode(['ok' => false, 'message' => 'Please select Specialist, Start Time, and End Time.']);
            exit;
        }

        // Build target dates array according to chosen Date Mode:
        // 1. Apply for everyday
        // 2. Apply for custom date range
        $target_dates = [];
        if ($date_mode === 'everyday') {
            $start_date = trim($_POST['start_date'] ?? $_POST['slot_date'] ?? date('Y-m-d'));
            $repeat_days = (int)($_POST['repeat_days'] ?? 30);
            if ($repeat_days < 1) $repeat_days = 1;
            if ($repeat_days > 365) $repeat_days = 365;

            $s_ts = strtotime($start_date);
            if (!$s_ts) {
                echo json_encode(['ok' => false, 'message' => 'Invalid start date provided for everyday schedule.']);
                exit;
            }
            for ($i = 0; $i < $repeat_days; $i++) {
                $target_dates[] = date('Y-m-d', strtotime("+{$i} days", $s_ts));
            }
        } elseif ($date_mode === 'custom_range') {
            $start_date = trim($_POST['start_date'] ?? $_POST['slot_date'] ?? date('Y-m-d'));
            $end_date = trim($_POST['end_date'] ?? $start_date);
            $days_raw = $_POST['days_of_week'] ?? '';
            $days_filter = is_array($days_raw) ? $days_raw : array_filter(array_map('trim', explode(',', (string)$days_raw)));

            $s_ts = strtotime($start_date);
            $e_ts = strtotime($end_date);
            if (!$s_ts || !$e_ts) {
                echo json_encode(['ok' => false, 'message' => 'Invalid date range provided.']);
                exit;
            }
            if ($e_ts < $s_ts) {
                $e_ts = $s_ts;
            }

            $cur_ts = $s_ts;
            $count = 0;
            $max_days = 365;
            while ($cur_ts <= $e_ts && $count < $max_days) {
                $day_abbr = date('D', $cur_ts); // Mon, Tue, Wed, Thu, Fri, Sat, Sun
                if (empty($days_filter) || in_array($day_abbr, $days_filter, true)) {
                    $target_dates[] = date('Y-m-d', $cur_ts);
                }
                $cur_ts = strtotime('+1 day', $cur_ts);
                $count++;
            }
        } else {
            // Fallback for single date
            $slot_date = trim($_POST['slot_date'] ?? $_POST['start_date'] ?? '');
            if ($slot_date !== '' && strtotime($slot_date)) {
                $target_dates[] = $slot_date;
            }
        }

        if (empty($target_dates)) {
            echo json_encode(['ok' => false, 'message' => 'No valid dates were matched for this schedule.']);
            exit;
        }

        // Resolve department if not explicitly given
        if ($dept_id <= 0) {
            $qd = $conn->prepare("SELECT u.department_id FROM users u INNER JOIN staff s ON s.user_id = u.id WHERE s.staff_id = ? LIMIT 1");
            if ($qd) {
                $qd->bind_param('i', $staff_id);
                $qd->execute();
                $r = $qd->get_result()->fetch_assoc();
                $dept_id = (int)($r['department_id'] ?? 0);
                $qd->close();
            }
        }

        if ($platform === '') {
            $platform = 'Google Meet';
        }

        $dummy_start = strtotime('2000-01-01 ' . $start_time);
        $dummy_end = strtotime('2000-01-01 ' . $end_time);

        if (!$dummy_start || !$dummy_end || $dummy_end <= $dummy_start) {
            echo json_encode(['ok' => false, 'message' => 'End Time must be after Start Time.']);
            exit;
        }

        // Build list of time chunks (e.g. 10:00-10:30, 10:30-11:00 or single slot)
        $time_chunks = [];
        if ($is_bulk && $duration_minutes >= 10) {
            $cur_t = $dummy_start;
            while ($cur_t + ($duration_minutes * 60) <= $dummy_end) {
                $s_time = date('H:i:00', $cur_t);
                $e_time = date('H:i:00', $cur_t + ($duration_minutes * 60));
                $time_chunks[] = [
                    'start' => $s_time,
                    'end' => $e_time
                ];
                $cur_t += ($duration_minutes * 60);
            }
        } else {
            $time_chunks[] = [
                'start' => date('H:i:00', $dummy_start),
                'end' => date('H:i:00', $dummy_end)
            ];
        }

        if (empty($time_chunks)) {
            echo json_encode(['ok' => false, 'message' => 'No valid slots could be generated with the given time range and duration.']);
            exit;
        }

        $inserted = 0;
        $skipped_conflicts = 0;

        $chk = $conn->prepare("SELECT id FROM specialist_video_call_slots 
                              WHERE staff_id = ? AND slot_date = ? AND is_active = 1
                                AND ((start_time < ? AND end_time > ?) OR (start_time = ?)) LIMIT 1");

        $ins = $conn->prepare("INSERT INTO specialist_video_call_slots (staff_id, department_id, slot_date, start_time, end_time, platform, meeting_link, is_active)
                               VALUES (?, ?, ?, ?, ?, ?, ?, 1)");

        foreach ($target_dates as $cur_date) {
            foreach ($time_chunks as $chunk) {
                $s_t = $chunk['start'];
                $e_t = $chunk['end'];

                // If meeting link is entered by IT, use it; if blank, generate fresh unique link per slot
                $m_link = ($meeting_link !== '') ? $meeting_link : generate_meeting_link($platform);

                // Check collision
                if ($chk) {
                    $chk->bind_param('issss', $staff_id, $cur_date, $e_t, $s_t, $s_t);
                    $chk->execute();
                    $collision = $chk->get_result()->fetch_assoc();
                    if ($collision) {
                        $skipped_conflicts++;
                        continue;
                    }
                }

                // Insert slot
                if ($ins) {
                    $ins->bind_param('iisssss', $staff_id, $dept_id, $cur_date, $s_t, $e_t, $platform, $m_link);
                    if ($ins->execute()) {
                        $inserted++;
                    }
                }
            }
        }

        if ($chk) $chk->close();
        if ($ins) $ins->close();

        if ($inserted === 0 && $skipped_conflicts > 0) {
            echo json_encode(['ok' => false, 'message' => "All {$skipped_conflicts} slot(s) conflict with existing slots for this specialist."]);
            exit;
        }

        $date_count = count($target_dates);
        $chunks_per_day = count($time_chunks);
        $msg = "Successfully added {$inserted} video call slot(s) across {$date_count} day(s).";
        if ($skipped_conflicts > 0) {
            $msg .= " ({$skipped_conflicts} conflicting slot(s) skipped)";
        }
        echo json_encode([
            'ok' => true,
            'message' => $msg,
            'inserted_count' => $inserted,
            'date_count' => $date_count,
            'slots_per_day' => $chunks_per_day
        ]);
        break;

    // 4. List all slots with filters for IT Management
    case 'list_slots':
        $filter_staff_id = (int)($_GET['staff_id'] ?? 0);
        $filter_dept_id = (int)($_GET['department_id'] ?? 0);
        $filter_date = trim($_GET['date'] ?? '');
        $filter_status = trim($_GET['status'] ?? 'all'); // all, available, booked, inactive

        $sql = "SELECT s.*, 
                       COALESCE(d.name, '') AS department_name, 
                       COALESCE(st.full_name, 'Specialist') AS specialist_name,
                       r.full_name AS athlete_name,
                       r.phone AS athlete_phone,
                       r.email AS athlete_email
                FROM specialist_video_call_slots s
                LEFT JOIN departments d ON d.id = s.department_id
                LEFT JOIN staff st ON st.staff_id = s.staff_id
                LEFT JOIN registrations r ON r.id = s.booked_registration_id
                WHERE 1=1";

        if ($filter_staff_id > 0) {
            $sql .= " AND s.staff_id = " . (int)$filter_staff_id;
        }
        if ($filter_dept_id > 0) {
            $sql .= " AND s.department_id = " . (int)$filter_dept_id;
        }
        if ($filter_date !== '') {
            $sql .= " AND s.slot_date = '" . $conn->real_escape_string($filter_date) . "'";
        }
        if ($filter_status === 'available') {
            $sql .= " AND s.is_booked = 0 AND s.is_active = 1";
        } elseif ($filter_status === 'booked') {
            $sql .= " AND s.is_booked = 1";
        } elseif ($filter_status === 'inactive') {
            $sql .= " AND s.is_active = 0";
        }

        $sql .= " ORDER BY s.slot_date DESC, s.start_time ASC LIMIT 300";

        $res = $conn->query($sql);
        $items = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $start_ts = strtotime($r['slot_date'] . ' ' . $r['start_time']);
                $end_ts = strtotime($r['slot_date'] . ' ' . $r['end_time']);
                $formatted_time = ($start_ts && $end_ts) ? (date('g:i A', $start_ts) . ' - ' . date('g:i A', $end_ts)) : ($r['start_time'] . ' - ' . $r['end_time']);
                $formatted_date = $start_ts ? date('d M Y (D)', $start_ts) : $r['slot_date'];

                $items[] = [
                    'id' => (int)$r['id'],
                    'staff_id' => (int)$r['staff_id'],
                    'specialist_name' => $r['specialist_name'],
                    'department_id' => (int)$r['department_id'],
                    'department_name' => $r['department_name'],
                    'slot_date' => $r['slot_date'],
                    'formatted_date' => $formatted_date,
                    'start_time' => $r['start_time'],
                    'end_time' => $r['end_time'],
                    'formatted_time' => $formatted_time,
                    'platform' => $r['platform'],
                    'meeting_link' => $r['meeting_link'],
                    'is_booked' => (int)$r['is_booked'],
                    'booked_registration_id' => (int)$r['booked_registration_id'],
                    'athlete_name' => $r['athlete_name'],
                    'athlete_phone' => $r['athlete_phone'],
                    'athlete_email' => $r['athlete_email'],
                    'is_active' => (int)$r['is_active'],
                    'created_at' => $r['created_at'],
                ];
            }
        }

        echo json_encode(['ok' => true, 'slots' => $items]);
        break;

    // 5. Toggle slot active status
    case 'toggle_status':
        if (!$is_it_user) {
            echo json_encode(['ok' => false, 'message' => 'Permission denied. IT access required.']);
            exit;
        }

        $slot_id = (int)($_POST['slot_id'] ?? 0);
        $is_active = (int)($_POST['is_active'] ?? 0) === 1 ? 1 : 0;

        if ($slot_id <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Invalid slot ID']);
            exit;
        }

        $up = $conn->prepare("UPDATE specialist_video_call_slots SET is_active = ? WHERE id = ?");
        if ($up) {
            $up->bind_param('ii', $is_active, $slot_id);
            $up->execute();
            $up->close();
            echo json_encode(['ok' => true, 'message' => 'Slot status updated successfully']);
        } else {
            echo json_encode(['ok' => false, 'message' => 'Failed to update slot']);
        }
        break;

    // 6. Delete slot
    case 'delete_slot':
        if (!$is_it_user) {
            echo json_encode(['ok' => false, 'message' => 'Permission denied. IT access required.']);
            exit;
        }

        $slot_id = (int)($_POST['slot_id'] ?? 0);
        if ($slot_id <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Invalid slot ID']);
            exit;
        }

        // Cannot delete if already booked
        $chk = $conn->prepare("SELECT is_booked FROM specialist_video_call_slots WHERE id = ? LIMIT 1");
        if ($chk) {
            $chk->bind_param('i', $slot_id);
            $chk->execute();
            $row = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($row && (int)$row['is_booked'] === 1) {
                echo json_encode(['ok' => false, 'message' => 'Cannot delete a slot that has already been booked by an athlete. You may deactivate it instead.']);
                exit;
            }
        }

        $del = $conn->prepare("DELETE FROM specialist_video_call_slots WHERE id = ?");
        if ($del) {
            $del->bind_param('i', $slot_id);
            $del->execute();
            $del->close();
            echo json_encode(['ok' => true, 'message' => 'Slot deleted successfully']);
        } else {
            echo json_encode(['ok' => false, 'message' => 'Failed to delete slot']);
        }
        break;

    // 7. Generate a meeting link on the fly for preview
    case 'generate_link':
        $platform = trim($_GET['platform'] ?? $_POST['platform'] ?? 'Google Meet');
        $link = generate_meeting_link($platform);
        echo json_encode(['ok' => true, 'link' => $link, 'platform' => $platform]);
        break;

    default:
        echo json_encode(['ok' => false, 'message' => 'Unknown action']);
        break;
}

$conn->close();


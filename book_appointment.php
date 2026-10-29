<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_hod_override.php';
require_once __DIR__ . '/includes/appointment_mail_helper.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
require_once __DIR__ . '/includes/video_call_helpers.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
date_default_timezone_set('Asia/Kolkata');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int) ($_POST['registration_id'] ?? 0);
$staff_id = (int) ($_POST['staff_id'] ?? 0);
$requested_department_id = (int) ($_POST['department_id'] ?? 0);
$appointment_date = trim($_POST['appointment_date'] ?? '');
$appointment_time = trim($_POST['appointment_time'] ?? '');
$is_express_booking = (string)($_POST['express_booking'] ?? '') === '1';
$allow_group_double_booking = (string)($_POST['allow_group_double_booking'] ?? '') === '1';
$group_session_id = (int)($_POST['group_session_id'] ?? 0);
$group_name = trim((string)($_POST['group_name'] ?? ''));
$specialist_self_book = (string)($_POST['specialist_self_book'] ?? '') === '1';
$appointment_type = strtolower(trim((string)($_POST['appointment_type'] ?? 'regular')));
$video_call_slot_id = (int)($_POST['slot_id'] ?? 0);
$meeting_platform = trim((string)($_POST['meeting_platform'] ?? 'Google Meet'));
$meeting_link = trim((string)($_POST['meeting_link'] ?? ''));
$athlete_email_input = trim((string)($_POST['athlete_email'] ?? ''));
$session_role = strtolower(trim((string)($_SESSION['role'] ?? '')));
$can_express_bypass_package = $is_express_booking && in_array($session_role, ['frontdesk', 'front desk', 'admin', 'super admin', 'director', 'it support', 'centre head'], true);
if ($registration_id <= 0 || $staff_id <= 0 || $appointment_date === '' || $appointment_time === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing registration_id, staff_id, appointment_date, or appointment_time']);
    exit;
}

$ts = strtotime($appointment_date);
if (!$ts || date('Y-m-d', $ts) !== $appointment_date) {
    echo json_encode(['ok' => false, 'message' => 'Invalid appointment_date']);
    exit;
}

$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');
ensure_video_call_schema($conn);

$slot_end_time = '';
if ($appointment_type === 'video_call' && $video_call_slot_id > 0) {
    $slot_q = $conn->prepare("SELECT staff_id, department_id, slot_date, start_time, end_time, platform, meeting_link, is_booked, is_active FROM specialist_video_call_slots WHERE id = ? LIMIT 1");
    if ($slot_q) {
        $slot_q->bind_param('i', $video_call_slot_id);
        $slot_q->execute();
        $slot_row = $slot_q->get_result()->fetch_assoc();
        $slot_q->close();

        if (!$slot_row) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Selected video call slot not found.']);
            exit;
        }
        if ((int)$slot_row['is_active'] !== 1) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Selected video call slot is no longer active.']);
            exit;
        }
        if ((int)$slot_row['is_booked'] === 1) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Selected video call slot has already been booked. Please choose another slot.']);
            exit;
        }

        if ($staff_id <= 0) $staff_id = (int)$slot_row['staff_id'];
        if ($requested_department_id <= 0) $requested_department_id = (int)$slot_row['department_id'];
        if ($appointment_date === '') $appointment_date = (string)$slot_row['slot_date'];
        if ($appointment_time === '') $appointment_time = (string)$slot_row['start_time'];
        if (!empty($slot_row['end_time'])) $slot_end_time = (string)$slot_row['end_time'];
        if ($meeting_platform === '') $meeting_platform = (string)$slot_row['platform'];
        if ($meeting_link === '') $meeting_link = (string)$slot_row['meeting_link'];
    }
}
if ($appointment_type === 'video_call' && $meeting_link === '') {
    $meeting_link = generate_meeting_link($meeting_platform);
}

$registration_billing_category = 'Regular';
$has_billing_category_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'billing_category'");
$select_billing_expr = ($has_billing_category_col && $has_billing_category_col->num_rows > 0)
    ? "COALESCE(billing_category, '') AS billing_category"
    : "'' AS billing_category";
$billing_stmt = $conn->prepare("SELECT {$select_billing_expr}, COALESCE(referred_by, '') AS referred_by FROM registrations WHERE id = ? LIMIT 1");
if ($billing_stmt) {
    $billing_stmt->bind_param('i', $registration_id);
    $billing_stmt->execute();
    $billing_row = $billing_stmt->get_result()->fetch_assoc();
    $billing_stmt->close();
    if ($billing_row) {
        $explicit_category = strtoupper(trim((string)($billing_row['billing_category'] ?? '')));
        $referred_by = strtoupper(trim((string)($billing_row['referred_by'] ?? '')));
        if (in_array($explicit_category, ['DYES', 'GETHNA', 'VIP'], true)) {
            $registration_billing_category = $explicit_category;
        } elseif ($referred_by !== '') {
            if (strpos($referred_by, 'DYES') !== false) {
                $registration_billing_category = 'DYES';
            } elseif (strpos($referred_by, 'GETHNA') !== false) {
                $registration_billing_category = 'GETHNA';
            } elseif (strpos($referred_by, 'VIP') !== false) {
                $registration_billing_category = 'VIP';
            }
        }
    }
}
$can_skip_package_requirement = $can_express_bypass_package || in_array($registration_billing_category, ['DYES', 'GETHNA', 'VIP'], true);

if ($specialist_self_book) {
    if (!rbac_user_is_specialist_equivalent($_SESSION['role'] ?? '')) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
        exit;
    }
    $cat_stmt = $conn->prepare("SELECT LOWER(TRIM(COALESCE(category,''))) AS cat FROM registrations WHERE id = ? LIMIT 1");
    if ($cat_stmt) {
        $cat_stmt->bind_param('i', $registration_id);
        $cat_stmt->execute();
        $cat_row = $cat_stmt->get_result()->fetch_assoc();
        $cat_stmt->close();
        if (!$cat_row) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Registration not found']);
            exit;
        }
        if ((string)($cat_row['cat'] ?? '') === 'intern') {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Intern registrations cannot be booked through this flow.']);
            exit;
        }
    }
    $booking_user_id_early = (int)($_SESSION['user_id'] ?? 0);
    $self_staff_id = 0;
    if ($booking_user_id_early > 0) {
        $ss = $conn->prepare('SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1');
        if ($ss) {
            $ss->bind_param('i', $booking_user_id_early);
            $ss->execute();
            $ss_row = $ss->get_result()->fetch_assoc();
            $ss->close();
            if ($ss_row) {
                $self_staff_id = (int)($ss_row['staff_id'] ?? 0);
            }
        }
        if ($self_staff_id <= 0) {
            $uc = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
            if ($uc && $uc->num_rows > 0) {
                $us = $conn->prepare("SELECT staff_id FROM users WHERE id = ? LIMIT 1");
                if ($us) {
                    $us->bind_param('i', $booking_user_id_early);
                    $us->execute();
                    $ur = $us->get_result()->fetch_assoc();
                    $us->close();
                    if ($ur && !empty($ur['staff_id'])) {
                        $self_staff_id = (int)$ur['staff_id'];
                    }
                }
            }
        }
    }
    if ($self_staff_id <= 0 || $self_staff_id !== $staff_id) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'You can only book appointments on your own calendar.']);
        exit;
    }
    $can_skip_package_requirement = true;
}

// Ensure registrations has appointment columns (session allotment only — used after counselling is done)
foreach (['appointment_status', 'allotted_staff_id', 'appointment_date', 'appointment_time'] as $c) {
    $r = $conn->query("SHOW COLUMNS FROM registrations LIKE '$c'");
    if (!$r || $r->num_rows === 0) {
        if ($c === 'appointment_status') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_status VARCHAR(50) NULL DEFAULT NULL");
        if ($c === 'allotted_staff_id') $conn->query("ALTER TABLE registrations ADD COLUMN allotted_staff_id INT NULL DEFAULT NULL");
        if ($c === 'appointment_date') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_date DATE NULL DEFAULT NULL");
        if ($c === 'appointment_time') $conn->query("ALTER TABLE registrations ADD COLUMN appointment_time TIME NULL DEFAULT NULL");
    }
}

// Normalize time to HH:MM or HH:MM:SS for TIME column
if (preg_match('/^(\d{1,2}):(\d{2})/', $appointment_time, $m)) {
    $appointment_time = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
}

// Serialize concurrent booking attempts for the same specialist+slot. The overlap checks below
// (against appointments/appointment_requests/session_allocations/session_extensions) are plain
// SELECTs, not protected by a DB constraint — without this lock, two near-simultaneous requests
// for the same staff_id+date+time could both pass the checks and both insert a real double-booking.
// A MySQL named lock is connection-scoped, so it's released automatically by every $conn->close()
// call below (success or any early-exit failure) — no explicit RELEASE_LOCK needed at each exit.
$booking_lock_key = 'book_appt:' . $staff_id . ':' . $appointment_date . ':' . $appointment_time;
$booking_lock_acquired = false;
$booking_lock_stmt = $conn->prepare('SELECT GET_LOCK(?, 5) AS got');
if ($booking_lock_stmt) {
    $booking_lock_stmt->bind_param('s', $booking_lock_key);
    $booking_lock_stmt->execute();
    $booking_lock_row = $booking_lock_stmt->get_result()->fetch_assoc();
    $booking_lock_stmt->close();
    $booking_lock_acquired = $booking_lock_row && (int) ($booking_lock_row['got'] ?? 0) === 1;
}
if (!$booking_lock_acquired) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'This slot is being booked by someone else right now. Please try again in a moment.']);
    exit;
}

// Front-desk booking rule: booking must happen at least 20 minutes before session start.
// Department HOD may POST override_booking_lead_time=1 to bypass (same account must have users.is_hod).
$scheduled_ts = strtotime($appointment_date . ' ' . $appointment_time);
if (!$scheduled_ts) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Invalid appointment date/time']);
    exit;
}
$booking_user_id = (int)($_SESSION['user_id'] ?? 0);
$override_same_day_deadline = (
    (string)($_POST['override_same_day_deadline'] ?? '') === '1'
    || (string)($_POST['override_booking_lead_time'] ?? '') === '1'
);
$override_lead = $override_same_day_deadline;
$session_role_norm = strtolower(trim((string)($_SESSION['role'] ?? '')));
$privileged_roles = ['frontdesk', 'front desk', 'admin', 'super admin', 'director', 'it support', 'centre head', 'department head', 'specialist', 'admin/frontdesk', 'admin / frontdesk', 'admin/front desk', 'admin / front desk'];
$is_privileged_role = in_array($session_role_norm, $privileged_roles, true);
if (!$is_privileged_role) {
    // Be resilient to formatting like "Admin / Front Desk", "Admin/Frontdesk", etc.
    $role_compact = preg_replace('/\s+/', '', $session_role_norm);
    if ($role_compact !== null) {
        $is_privileged_role = (
            strpos($role_compact, 'frontdesk') !== false
            || (strpos($role_compact, 'front') !== false && strpos($role_compact, 'desk') !== false)
            || (strpos($role_compact, 'admin') !== false && strpos($role_compact, 'front') !== false)
        );
    }
}
$is_hod = scheduling_user_is_department_hod($conn, $booking_user_id);
$hod_ok = $is_privileged_role || $is_hod || rbac_has_centre_head_dashboard();

$is_video_call = ($appointment_type === 'video_call' || $video_call_slot_id > 0);
$slot_date = date('Y-m-d', $scheduled_ts);
$today = date('Y-m-d');
$is_backdated = ($slot_date < $today);
$allow_backdated = $is_privileged_role;

if (!$is_video_call) {
    if ($slot_date === $today && !($override_same_day_deadline && $hod_ok)) {
        $deadline_ts = $scheduled_ts - (BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START * 60);
        if (time() > $deadline_ts) {
            $conn->close();
            echo json_encode([
                'ok' => false,
                'message' => 'Same-day booking for this slot has closed. You must book on or before ' . date('g:i A', $deadline_ts) . ' for a session starting at ' . date('g:i A', $scheduled_ts) . '. Use “Unlock closed slots” if appropriate.'
            ]);
            exit;
        }
    }

    if (($scheduled_ts - time()) < (20 * 60)) {
        if (!($override_lead && $hod_ok) && !($is_backdated && $allow_backdated)) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Booking is closed for this slot. Please book at least 20 minutes before session start. HOD: use “override” with your HOD login if appropriate.']);
            exit;
        }
    }
} else {
    // For video call appointments: slot is explicitly pre-configured by IT.
    // Ensure the slot date is not in the past, and on today it hasn't already ended.
    $v_end_ts = !empty($slot_end_time) ? strtotime($appointment_date . ' ' . $slot_end_time) : ($scheduled_ts + 1800);
    if ($slot_date < $today || ($slot_date === $today && time() > $v_end_ts)) {
        $conn->close();
        echo json_encode([
            'ok' => false,
            'message' => 'This video call appointment slot has already ended. Please select an upcoming slot.'
        ]);
        exit;
    }
}

require_once __DIR__ . '/includes/scheduling_calendar_availability.php';
$cal_block = scheduling_calendar_date_blocks_booking($conn, $appointment_date);
if ($cal_block !== null) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => $cal_block]);
    exit;
}

require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);
if (consultant_leave_is_staff_blocked_on_date($conn, $staff_id, $appointment_date)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'This specialist is on approved leave for the selected date and cannot be allocated.']);
    exit;
}

// Athlete/Visitor booking: must book only for their already-assigned specialist.
// Also prevent overwriting an existing scheduled slot.
$session_role_norm = strtolower(trim((string) ($_SESSION['role'] ?? '')));
if (in_array($session_role_norm, ['athlete', 'visitor'], true)) {
    $regCheck = $conn->prepare("SELECT allotted_staff_id, appointment_date, appointment_time FROM registrations WHERE id = ? LIMIT 1");
    if ($regCheck) {
        $regCheck->bind_param("i", $registration_id);
        $regCheck->execute();
        $regRow = $regCheck->get_result()->fetch_assoc();
        $regCheck->close();

        if (!$regRow) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Registration not found']);
            exit;
        }

        $assignedStaff = (int)($regRow['allotted_staff_id'] ?? 0);
        if ($assignedStaff <= 0) {
            $tblAp = $conn->query("SHOW TABLES LIKE 'appointments'");
            if ($tblAp && $tblAp->num_rows > 0) {
                $stAp = $conn->prepare("SELECT staff_id FROM appointments WHERE registration_id = ? AND status != 'Cancelled' AND staff_id IS NOT NULL AND staff_id > 0 ORDER BY start_time DESC LIMIT 1");
                if ($stAp) {
                    $stAp->bind_param('i', $registration_id);
                    $stAp->execute();
                    $apRow = $stAp->get_result()->fetch_assoc();
                    $stAp->close();
                    if ($apRow && (int)($apRow['staff_id'] ?? 0) > 0) {
                        $assignedStaff = (int)$apRow['staff_id'];
                    }
                }
            }
        }
        $existingDate = trim((string)($regRow['appointment_date'] ?? ''));
        $existingTime = trim((string)($regRow['appointment_time'] ?? ''));

        if ($assignedStaff <= 0 || $assignedStaff !== $staff_id) {
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'You can only book for your assigned specialist']);
            exit;
        }

        if ($existingDate !== '' && $existingTime !== '') {
            $existing_ts = strtotime($existingDate . ' ' . $existingTime);
            $now_ts = time();
            // Buffer: 4 hours after scheduled start. If that's in the past, consider it stale.
            $is_stale = ($existing_ts && $existing_ts < ($now_ts - 14400));
            
            if (!$is_stale) {
                $conn->close();
                echo json_encode(['ok' => false, 'message' => 'This appointment slot is already scheduled. To change it, cancel first.']);
                exit;
            }
        }
    }
}

// Slot lock: no double-booking for the same specialist date + time.
// Exception: explicit group booking can book multiple athletes into the same slot (Frontdesk/Admin only).
$skip_slot_lock = ($allow_group_double_booking && $hod_ok);
if (!$skip_slot_lock) {
    $conflict_found = false;
    $req_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($req_tbl && $req_tbl->num_rows > 0) {
        $req_stmt = $conn->prepare("SELECT slot_start_time, slot_end_time FROM appointment_requests WHERE assigned_staff_id = ? AND requested_date = ? AND COALESCE(status,'') NOT IN ('cancelled','rejected')");
        if ($req_stmt) {
            $req_stmt->bind_param('is', $staff_id, $appointment_date);
            $req_stmt->execute();
            $req_res = $req_stmt->get_result();
            while ($req_res && $row = $req_res->fetch_assoc()) {
                $req_start = strtotime($appointment_date . ' ' . (string)$row['slot_start_time']);
                $req_end = strtotime($appointment_date . ' ' . (string)$row['slot_end_time']);
                if ($req_start < $scheduled_ts + 1 && $req_end > $scheduled_ts) {
                    $conflict_found = true;
                    break;
                }
            }
            $req_stmt->close();
        }
    } else {
        $conflictStmt = $conn->prepare("
            SELECT id
            FROM registrations
            WHERE id <> ?
              AND allotted_staff_id = ?
              AND appointment_date = ?
              AND COALESCE(appointment_status,'') IN ('Allotted','Extended')
              AND (appointment_time = ? OR TIME(appointment_time) = TIME(?))
            LIMIT 1
        ");
        if ($conflictStmt) {
            $conflictStmt->bind_param("iisss", $registration_id, $staff_id, $appointment_date, $appointment_time, $appointment_time);
            $conflictStmt->execute();
            $conflictRow = $conflictStmt->get_result()->fetch_assoc();
            $conflictStmt->close();
            if ($conflictRow) {
                $conflict_found = true;
            }
        }
    }

    if ($conflict_found) {
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Selected time slot is already booked for this specialist.']);
        exit;
    }
}

// IMPORTANT: Use explicit department_id parameter when provided to ensure appointment-specific department is used
$target_dept_id = ($requested_department_id > 0) ? $requested_department_id : 0;

// Only fall back to registration's allotted department if no explicit request
if ($target_dept_id <= 0) {
    $rd = $conn->prepare("SELECT allotted_department_id FROM registrations WHERE id = ? LIMIT 1");
    if ($rd) {
        $rd->bind_param("i", $registration_id);
        $rd->execute();
        $rr = $rd->get_result()->fetch_assoc();
        $rd->close();
        $target_dept_id = (int) ($rr['allotted_department_id'] ?? 0);
    }
}

// Only fall back to specialist's mapped departments if no registration department found
if ($target_dept_id <= 0) {
    // First check if specialist has user_department_mapping entries
    $udm_tbl = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($udm_tbl && $udm_tbl->num_rows > 0) {
        $udm_stmt = $conn->prepare("SELECT department_id FROM user_department_mapping WHERE user_id = (SELECT user_id FROM staff WHERE staff_id = ? LIMIT 1) ORDER BY is_primary DESC LIMIT 1");
        if ($udm_stmt) {
            $udm_stmt->bind_param("i", $staff_id);
            $udm_stmt->execute();
            $udm_res = $udm_stmt->get_result()->fetch_assoc();
            $udm_stmt->close();
            if ($udm_res) {
                $target_dept_id = (int)$udm_res['department_id'];
            }
        }
    }
}

// Final fallback to legacy users.department_id if nothing else worked
if ($target_dept_id <= 0) {
    $ud = $conn->prepare("SELECT u.department_id FROM users u INNER JOIN staff s ON s.user_id = u.id WHERE s.staff_id = ? LIMIT 1");
    if ($ud) {
        $ud->bind_param("i", $staff_id);
        $ud->execute();
        $ur = $ud->get_result()->fetch_assoc();
        $ud->close();
        if ($ur) $target_dept_id = (int)$ur['department_id'];
    }
}
if ($requested_department_id > 0 && !dept_session_staff_is_mapped_to_department($conn, $staff_id, $requested_department_id)) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Selected specialist is not mapped to the selected department. Please submit a department request for HOD assignment.']);
    exit;
}

$staff_dept = '';
if ($target_dept_id > 0) {
    $dnq = $conn->prepare("SELECT name FROM departments WHERE id = ? LIMIT 1");
    if ($dnq) {
        $dnq->bind_param("i", $target_dept_id);
        $dnq->execute();
        $dnr = $dnq->get_result()->fetch_assoc();
        $dnq->close();
        if ($dnr) $staff_dept = (string)$dnr['name'];
    }
}

// Calculate end time based on department duration
$duration_mins = 30; // Default
$derived_dur = scheduling_default_duration_for_service($conn, $staff_dept);
if ($derived_dur !== null && $derived_dur > 0) {
    $duration_mins = $derived_dur;
}
$end_time_ts = $scheduled_ts + ($duration_mins * 60);
$appointment_end_time = date('H:i:s', $end_time_ts);
if ($is_video_call && !empty($slot_end_time)) {
    $appointment_end_time = $slot_end_time;
    $end_time_ts = strtotime($appointment_date . ' ' . $appointment_end_time);
}
$slot_start_dt = $appointment_date . ' ' . $appointment_time;
$slot_end_dt = date('Y-m-d H:i:s', $end_time_ts);

$overlap_found = false;
$overlap_message = '';
$use_request_timeline = false;
$req_table_check = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
if ($req_table_check && $req_table_check->num_rows > 0) {
    $use_request_timeline = true;
}

if (!$use_request_timeline) {
    $apt_tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($apt_tbl && $apt_tbl->num_rows > 0) {
        $apt_stmt = $conn->prepare("SELECT id FROM appointments WHERE staff_id = ? AND status != 'Cancelled' AND start_time < ? AND end_time > ? LIMIT 1");
        if ($apt_stmt) {
            $apt_stmt->bind_param('iss', $staff_id, $slot_end_dt, $slot_start_dt);
            $apt_stmt->execute();
            if ($apt_stmt->get_result()->num_rows > 0) {
                $overlap_found = true;
                $overlap_message = 'Selected specialist already has an appointment in this time slot.';
            }
            $apt_stmt->close();
        }
    }
}

// For explicit group bookings, allow multiple athletes in same slot.
// Still keep hard overlap checks against real appointments and extensions.
if (!$overlap_found && !($allow_group_double_booking && $hod_ok) && $use_request_timeline) {
    $req_stmt = $conn->prepare("SELECT slot_start_time, slot_end_time, COALESCE(status,'') AS status FROM appointment_requests WHERE assigned_staff_id = ? AND requested_date = ? AND COALESCE(status,'') NOT IN ('cancelled','rejected')");
    if ($req_stmt) {
        $req_stmt->bind_param('is', $staff_id, $appointment_date);
        $req_stmt->execute();
        $req_res = $req_stmt->get_result();
        while ($req_res && $row = $req_res->fetch_assoc()) {
            $req_start = strtotime($appointment_date . ' ' . (string)$row['slot_start_time']);
            $req_end = strtotime($appointment_date . ' ' . (string)$row['slot_end_time']);
            if ($req_start < $end_time_ts && $req_end > $scheduled_ts) {
                $overlap_found = true;
                $overlap_message = 'Selected specialist already has a booking in this time slot.';
                break;
            }
        }
        $req_stmt->close();
    }
}

if (!$overlap_found && !($allow_group_double_booking && $hod_ok) && !$use_request_timeline) {
    $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa_tbl && $sa_tbl->num_rows > 0) {
        $sa_stmt = $conn->prepare("SELECT session_type, scheduled_time FROM session_allocations WHERE staff_id = ? AND scheduled_date = ? AND LOWER(COALESCE(status,'')) != 'cancelled'");
        if ($sa_stmt) {
            $sa_stmt->bind_param('is', $staff_id, $appointment_date);
            $sa_stmt->execute();
            $sa_res = $sa_stmt->get_result();
            while ($sa_res && $row = $sa_res->fetch_assoc()) {
                $time = trim((string)($row['scheduled_time'] ?? ''));
                if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $time)) {
                    $time = '09:00:00';
                }
                if (strlen($time) === 5) {
                    $time .= ':00';
                }
                $sa_start = strtotime($appointment_date . ' ' . $time);
                $type = strtolower(trim((string)($row['session_type'] ?? 'regular')));
                $mins = $type === 'counselling' ? 30 : 45;
                $sa_end = $sa_start + ($mins * 60);
                if ($sa_start < $end_time_ts && $sa_end > $scheduled_ts) {
                    $overlap_found = true;
                    $overlap_message = 'Selected specialist already has a session in this time slot.';
                    break;
                }
            }
            $sa_stmt->close();
        }
    }
}

if (!$overlap_found && !$use_request_timeline) {
    $ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
    if ($ext_tbl && $ext_tbl->num_rows > 0) {
        $ext_stmt = $conn->prepare("SELECT extended_start, extended_end FROM session_extensions WHERE staff_id = ? AND active_block = 1 AND COALESCE(extension_status,'pending') IN ('pending','approved') AND DATE(extended_start) = ?");
        if ($ext_stmt) {
            $ext_stmt->bind_param('is', $staff_id, $appointment_date);
            $ext_stmt->execute();
            $ext_res = $ext_stmt->get_result();
            while ($ext_res && $row = $ext_res->fetch_assoc()) {
                $ext_start = strtotime((string)$row['extended_start']);
                $ext_end = strtotime((string)$row['extended_end']);
                if ($ext_start < $end_time_ts && $ext_end > $scheduled_ts) {
                    $overlap_found = true;
                    $overlap_message = 'Selected specialist is already booked in this time slot.';
                    break;
                }
            }
            $ext_stmt->close();
        }
    }
}

if ($overlap_found) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => $overlap_message]);
    exit;
}

$dept_lower = strtolower($staff_dept);
$credit_type = null;
if (strpos($dept_lower, 'physio') !== false) {
    $credit_type = 'physio';
} elseif (strpos($dept_lower, 'strength') !== false || strpos($dept_lower, 'conditioning') !== false || strpos($dept_lower, 's and c') !== false || $dept_lower === 's&c') {
    $credit_type = 'snc';
} elseif (strpos($dept_lower, 'psych') !== false) {
    $credit_type = 'psych';
}

// Session Credit (Wallet): active package with available credits for this department.
// NOTE: an exhausted/expired package no longer blocks booking — it is booked as a regular
// (non-package) session instead, with a notice surfaced to the booking user.
$tbl_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
$package_credit_check = null;
$package_expired_notice = '';
if (!$can_skip_package_requirement && $tbl_pp && $tbl_pp->num_rows > 0 && $credit_type !== null) {
    require_once __DIR__ . '/includes/patient_package_helpers.php';
    $package_credit_check = patient_package_get_available_credits($conn, $registration_id, $credit_type);

    if (($package_credit_check['total'] ?? 0) > 0 && ($package_credit_check['remaining'] ?? 0) <= 0) {
        $package_expired_notice = 'This patient\'s ' . ucfirst($credit_type) . ' package has expired/is fully used (' . $package_credit_check['used'] . '/' . $package_credit_check['total'] . '). Booked as a regular session instead.';
    }
}

$conn->begin_transaction();
try {
    // Determine department_id for session_allocations and appointment_requests
    // Use explicit requested_department_id if provided, fallback to registration's allotted, then specialist's mapped departments
    $dept_id = 0;
    if ($requested_department_id > 0) {
        $dept_id = $requested_department_id;
    } else {
        $rd = $conn->prepare("SELECT allotted_department_id FROM registrations WHERE id = ? LIMIT 1");
        if ($rd) {
            $rd->bind_param("i", $registration_id);
            $rd->execute();
            $rr = $rd->get_result()->fetch_assoc();
            $rd->close();
            $reg_dept_id = (int) ($rr['allotted_department_id'] ?? 0);
            if ($reg_dept_id > 0) {
                $dept_id = $reg_dept_id;
            }
        }
    }
    
    // Check user_department_mapping for specialist's departments if still not found
    if ($dept_id <= 0) {
        $udm_tbl = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
        if ($udm_tbl && $udm_tbl->num_rows > 0) {
            $udm_stmt = $conn->prepare("SELECT department_id FROM user_department_mapping WHERE user_id = (SELECT user_id FROM staff WHERE staff_id = ? LIMIT 1) ORDER BY is_primary DESC LIMIT 1");
            if ($udm_stmt) {
                $udm_stmt->bind_param("i", $staff_id);
                $udm_stmt->execute();
                $udm_res = $udm_stmt->get_result()->fetch_assoc();
                $udm_stmt->close();
                if ($udm_res) {
                    $dept_id = (int)$udm_res['department_id'];
                }
            }
        }
    }
    
    // Final fallback to legacy users.department_id
    if ($dept_id <= 0) {
        $ud = $conn->prepare("SELECT u.department_id FROM users u INNER JOIN staff s ON s.user_id = u.id WHERE s.staff_id = ? LIMIT 1");
        if ($ud) {
            $ud->bind_param("i", $staff_id);
            $ud->execute();
            $ur = $ud->get_result()->fetch_assoc();
            $ud->close();
            if ($ur && !empty($ur['department_id'])) {
                $dept_id = (int)$ur['department_id'];
            }
        }
    }

    if ($appointment_type === 'video_call' && $video_call_slot_id > 0) {
        $book_slot_stmt = $conn->prepare("UPDATE specialist_video_call_slots SET is_booked = 1, booked_registration_id = ? WHERE id = ? AND is_booked = 0 AND is_active = 1");
        if ($book_slot_stmt) {
            $book_slot_stmt->bind_param('ii', $registration_id, $video_call_slot_id);
            $book_slot_stmt->execute();
            $slot_affected = $book_slot_stmt->affected_rows;
            $book_slot_stmt->close();
            if ($slot_affected <= 0) {
                $conn->rollback();
                $conn->close();
                echo json_encode(['ok' => false, 'message' => 'Selected video call slot was just booked by another user. Please choose another slot.']);
                exit;
            }
        }
    }

    if ($athlete_email_input !== '' && filter_var($athlete_email_input, FILTER_VALIDATE_EMAIL)) {
        $up_e = $conn->prepare("UPDATE registrations SET email = ? WHERE id = ?");
        if ($up_e) {
            $up_e->bind_param('si', $athlete_email_input, $registration_id);
            $up_e->execute();
            $up_e->close();
        }
    }

    $stmt = $conn->prepare("UPDATE registrations SET allotted_staff_id = ?, appointment_status = 'Allotted', appointment_date = ?, appointment_time = ?, allotted_department_id = ?, appointment_type = ?, meeting_platform = ?, meeting_link = ? WHERE id = ?");
    if (!$stmt) {
        $conn->rollback();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Update failed']);
        exit;
    }
    $stmt->bind_param("ississsi", $staff_id, $appointment_date, $appointment_time, $dept_id, $appointment_type, $meeting_platform, $meeting_link, $registration_id);
    $exec_ok = $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    // MySQL may return affected_rows=0 when values are unchanged; treat that as success if the row exists.
    $row_exists = false;
    if ($exec_ok && $affected === 0) {
        $chk = $conn->prepare("SELECT 1 FROM registrations WHERE id = ? LIMIT 1");
        if ($chk) {
            $chk->bind_param("i", $registration_id);
            $chk->execute();
            $row_exists = $chk->get_result()->num_rows > 0;
            $chk->close();
        }
    }

    $done = $exec_ok && ($affected > 0 || $row_exists);
    if (!$done) {
        $conn->rollback();
        $conn->close();
        echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
        exit;
    }

    // Deduct session credit on the first active package row with capacity (FIFO); aligns with patient_package_get_available_credits aggregation
    if (!$can_skip_package_requirement && $tbl_pp && $tbl_pp->num_rows > 0 && $credit_type !== null) {
        if ($package_credit_check === null) {
            $package_credit_check = patient_package_get_available_credits($conn, $registration_id, $credit_type);
        }

        if (($package_credit_check['total'] ?? 0) <= 0) {
            // No package entitlement for this department; continue without wallet deduction.
        } elseif (($package_credit_check['remaining'] ?? 0) <= 0) {
            // Package expired/fully used: book as a regular (non-package) session — no wallet deduction,
            // no blocking. $package_expired_notice was already set above and is surfaced in the response.
        } elseif (!patient_package_increment_dept_used($conn, $registration_id, $credit_type)) {
            $conn->rollback();
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'Could not update package session count. Please try again or contact support.']);
            exit;
        }
    }

    $conn->query("CREATE TABLE IF NOT EXISTS session_allocations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        staff_id INT NOT NULL,
        department_id INT NULL,
        session_type VARCHAR(20) NOT NULL DEFAULT 'counselling',
        scheduled_date DATE NOT NULL,
        scheduled_time TIME NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'scheduled',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_registration (registration_id),
        INDEX idx_staff (staff_id),
        INDEX idx_scheduled (scheduled_date, scheduled_time)
    )");
    dept_session_ensure_session_allocations_department_column($conn);
    // Optional group metadata columns (if present / used by group sessions).
    $colsRes = $conn->query("SHOW COLUMNS FROM session_allocations");
    $existingCols = [];
    if ($colsRes) {
        while ($c = $colsRes->fetch_assoc()) {
            $existingCols[] = $c['Field'];
        }
    }
    if (!in_array('group_session_id', $existingCols, true)) {
        // Only add when used to avoid schema churn.
        if ($allow_group_double_booking || $group_session_id > 0 || $group_name !== '') {
            $conn->query("ALTER TABLE session_allocations ADD COLUMN group_session_id INT NULL DEFAULT NULL");
        }
    }
    if (!in_array('group_name', $existingCols, true)) {
        if ($allow_group_double_booking || $group_session_id > 0 || $group_name !== '') {
            $conn->query("ALTER TABLE session_allocations ADD COLUMN group_name VARCHAR(160) NULL DEFAULT NULL");
        }
    }

    $has_group_cols = in_array('group_session_id', $existingCols, true) || in_array('group_name', $existingCols, true);
    if (!$has_group_cols && ($allow_group_double_booking || $group_session_id > 0 || $group_name !== '')) {
        // Re-scan after possible ALTERs
        $colsRes2 = $conn->query("SHOW COLUMNS FROM session_allocations");
        $existingCols = [];
        if ($colsRes2) {
            while ($c = $colsRes2->fetch_assoc()) {
                $existingCols[] = $c['Field'];
            }
        }
        $has_group_cols = in_array('group_session_id', $existingCols, true) || in_array('group_name', $existingCols, true);
    }

    $alloc_session_type = ($appointment_type === 'video_call') ? 'video_call' : 'regular';
    if ($has_group_cols) {
        $gid = ($group_session_id > 0) ? $group_session_id : null;
        $gname = ($group_name !== '') ? $group_name : null;
        $ins = $conn->prepare("INSERT INTO session_allocations (registration_id, staff_id, department_id, session_type, scheduled_date, scheduled_time, status, group_session_id, group_name, appointment_type, meeting_platform, meeting_link) VALUES (?, ?, ?, ?, ?, ?, 'scheduled', ?, ?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param("iiisssissss", $registration_id, $staff_id, $dept_id, $alloc_session_type, $appointment_date, $appointment_time, $gid, $gname, $appointment_type, $meeting_platform, $meeting_link);
            $ins->execute();
            $ins->close();
        }
    } else {
        $ins = $conn->prepare("INSERT INTO session_allocations (registration_id, staff_id, department_id, session_type, scheduled_date, scheduled_time, status, appointment_type, meeting_platform, meeting_link) VALUES (?, ?, ?, ?, ?, ?, 'scheduled', ?, ?, ?)");
        if ($ins) {
            $ins->bind_param("iiissssss", $registration_id, $staff_id, $dept_id, $alloc_session_type, $appointment_date, $appointment_time, $appointment_type, $meeting_platform, $meeting_link);
            $ins->execute();
            $ins->close();
        }
    }

    
    $conn->query("CREATE TABLE IF NOT EXISTS appointment_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        department_id INT NOT NULL,
        requested_date DATE NOT NULL,
        slot_start_time TIME NOT NULL,
        slot_end_time TIME NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        assigned_staff_id INT NULL DEFAULT NULL,
        assigned_at DATETIME NULL DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_dept_status (department_id, status),
        INDEX idx_reg (registration_id)
    )");
    
    $ins_req = $conn->prepare("INSERT INTO appointment_requests (registration_id, department_id, requested_date, slot_start_time, slot_end_time, status, assigned_staff_id, assigned_at) VALUES (?, ?, ?, ?, ?, 'auto_assigned', ?, NOW())");
    if ($ins_req) {
        $ins_req->bind_param("iisssi", $registration_id, $dept_id, $appointment_date, $appointment_time, $appointment_end_time, $staff_id);
        $ins_req->execute();
        $ins_req->close();
    }

    // Normalize booking history: every valid booking must have an appointments row.
    if ($dept_id > 0) {
        $apt_id_created = dept_session_ensure_appointment_record(
            $conn,
            $registration_id,
            $staff_id,
            $dept_id,
            $appointment_date,
            $appointment_time,
            $appointment_end_time,
            $staff_dept
        );
        if ($appointment_type === 'video_call') {
            $up_apt = $conn->prepare("UPDATE appointments SET appointment_type = ?, meeting_platform = ?, meeting_link = ? WHERE registration_id = ? AND staff_id = ? AND DATE(start_time) = ?");
            if ($up_apt) {
                $up_apt->bind_param('sssiis', $appointment_type, $meeting_platform, $meeting_link, $registration_id, $staff_id, $appointment_date);
                $up_apt->execute();
                $up_apt->close();
            }
        }
    }

    if ($group_session_id > 0) {
        $upGs = $conn->prepare("UPDATE group_sessions SET assigned_staff_id = ?, assigned_at = NOW(), status = 'assigned' WHERE id = ?");
        if ($upGs) {
            $upGs->bind_param('ii', $staff_id, $group_session_id);
            $upGs->execute();
            $upGs->close();
        }
    }

    $conn->commit();
    require_once __DIR__ . '/includes/reschedule_queue_helpers.php';
    reschedule_queue_resolve_for_registration($conn, $registration_id);
} catch (Exception $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Booking failed. Please try again.']);
    exit;
}
require_once __DIR__ . '/includes/workspace_notifications.php';
workspace_clear_dept_allocation_notifications($conn, $registration_id);
workspace_notify_allotted_to_specialist($conn, $registration_id, $staff_id, $appointment_date, $appointment_time);
if ($appointment_type === 'video_call') {
    send_video_call_appointment_booked_mail($conn, $registration_id, $staff_id, $appointment_date, $appointment_time, $meeting_platform, $meeting_link);
    send_video_call_specialist_host_mail($conn, $registration_id, $staff_id, $appointment_date, $appointment_time, $meeting_platform, $meeting_link);
} else {
    send_appointment_booked_mail($conn, $registration_id, $staff_id, $appointment_date, $appointment_time);
}

// DYES Session Counter: tracks sessions actually booked for DYES clients (not bills completed —
// one DYES package bill can cover many sessions, so the counter increments per booking here, and
// cancel_appointment.php decrements it symmetrically when a booked session is cancelled).
if ($registration_billing_category === 'DYES') {
    require_once __DIR__ . '/billing_calculator.php';
    ensure_billing_schema($conn);
    set_dyes_session_count($conn, get_dyes_session_count($conn) + 1);
}

$conn->close();
$final_message = ($appointment_type === 'video_call')
    ? 'Video call appointment booked successfully! Meeting link sent to athlete.'
    : 'Appointment booked successfully';
if ($package_expired_notice !== '') {
    $final_message .= '. ' . $package_expired_notice;
}
echo json_encode(['ok' => true, 'message' => $final_message, 'package_expired' => $package_expired_notice !== '']);

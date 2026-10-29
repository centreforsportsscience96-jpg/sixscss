<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
require_once __DIR__ . '/includes/video_call_helpers.php';

// Handle active HOD department switching
if (isset($_GET['active_hod_dept_id'])) {
    $_SESSION['active_hod_dept_id'] = (int) $_GET['active_hod_dept_id'];
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$active_role = rbac_session_effective_role();
$user_id = (int) ($_SESSION['user_id'] ?? 0);
$is_hod = false;
$hod_department_id = 0;
$hod_department_name = '';
$is_super_user_specialist_view = false;
$forced_hod_department_id = 0;
$super_user_hod_departments = [];

// Specialists can always access the dashboard; attendance is not required for access.
// My Attendance page still shows status (including "marked absent" if they failed to mark in time).

$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}
dept_session_backfill_existing_departments($conn);
ensure_video_call_schema($conn);

// Resolve staff_id and HOD status for this Specialist
$staff_id = null;
$user_departments = [];
$is_physio_specialist = false;
$is_snc_specialist = false;
$is_biomech_specialist = false;
$is_psych_specialist = false;

if ($user_id > 0) {
    // 1. Resolve staff_id
    $cr = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
    if ($cr && $cr->num_rows > 0) {
        $stmt = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role IN ('Specialist','Centre Head','Department Head')");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && ($row = $r->fetch_assoc()) && isset($row['staff_id']) && $row['staff_id'] !== null && $row['staff_id'] !== '') {
            $staff_id = (int) $row['staff_id'];
        }
        $stmt->close();
    }
    if ($staff_id === null) {
        $stmt = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $r = $stmt->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $staff_id = (int) $row['staff_id'];
            }
            $stmt->close();
        }
    }

    // 2. Fetch all departments for this user
    $map_stmt = $conn->prepare("
        SELECT udm.department_id, d.name AS dept_name, udm.is_hod, udm.is_primary
        FROM user_department_mapping udm
        INNER JOIN departments d ON d.id = udm.department_id
        WHERE udm.user_id = ?
    ");
    if ($map_stmt) {
        $map_stmt->bind_param("i", $user_id);
        $map_stmt->execute();
        $map_res = $map_stmt->get_result();
        $primary_dept_id = 0;
        while ($m_row = $map_res->fetch_assoc()) {
            $user_departments[] = [
                'id' => (int) $m_row['department_id'],
                'name' => trim($m_row['dept_name']),
                'is_hod' => (bool) $m_row['is_hod'],
                'is_primary' => (bool) $m_row['is_primary']
            ];

            if ($m_row['is_primary']) {
                $primary_dept_id = (int) $m_row['department_id'];
            }

            // Set capability flags
            $dept_lower = strtolower($m_row['dept_name']);
            if (strpos($dept_lower, 'physio') !== false)
                $is_physio_specialist = true;
            if (
                strpos($dept_lower, 'strength') !== false
                || strpos($dept_lower, 'conditioning') !== false
                || strpos($dept_lower, 's&c') !== false
                || strpos($dept_lower, 'snc') !== false
                || $dept_lower === 's and c'
            )
                $is_snc_specialist = true;
            if (strpos($dept_lower, 'biomech') !== false)
                $is_biomech_specialist = true;
            if (strpos($dept_lower, 'psych') !== false)
                $is_psych_specialist = true;
        }
        $map_stmt->close();
    }

    // 3. Resolve active HOD status
    $hod_candidates = array_filter($user_departments, function ($d) {
        return $d['is_hod'];
    });

    // Fallback: Check if the user is an HOD in the legacy users table or has the HOD role
    $legacy_hod_check = $conn->prepare("SELECT is_hod, role, department_id FROM users WHERE id = ? LIMIT 1");
    if ($legacy_hod_check) {
        $legacy_hod_check->bind_param("i", $user_id);
        $legacy_hod_check->execute();
        $legacy_res = $legacy_hod_check->get_result()->fetch_assoc();
        $legacy_hod_check->close();
        if ($legacy_res && ($legacy_res['is_hod'] == 1 || $legacy_res['role'] === 'Department Head' || $legacy_res['role'] === 'Centre Head')) {
            $legacy_dept_id = (int) $legacy_res['department_id'];
            // If they aren't already in the candidates (because they weren't mapped), add them as a virtual candidate
            $already_in = false;
            foreach ($hod_candidates as $hc) {
                if ($hc['id'] === $legacy_dept_id) {
                    $already_in = true;
                    break;
                }
            }
            if (!$already_in && $legacy_dept_id > 0) {
                $dn_q = $conn->query("SELECT name FROM departments WHERE id = $legacy_dept_id LIMIT 1");
                $dn_r = $dn_q ? $dn_q->fetch_assoc() : null;
                $hod_candidates[] = [
                    'id' => $legacy_dept_id,
                    'name' => $dn_r ? trim($dn_r['name']) : 'Department #' . $legacy_dept_id,
                    'is_hod' => true,
                    'is_primary' => true
                ];
            }
        }
    }

    if (!empty($hod_candidates)) {
        $is_hod = true;

        // Pick active HOD department
        $active_id = $_SESSION['active_hod_dept_id'] ?? 0;
        $active_found = null;
        if ($active_id > 0) {
            foreach ($hod_candidates as $hc) {
                if ($hc['id'] === $active_id) {
                    $active_found = $hc;
                    break;
                }
            }
        }

        // Fallback to primary or first candidate
        if (!$active_found) {
            foreach ($hod_candidates as $hc) {
                if ($hc['is_primary']) {
                    $active_found = $hc;
                    break;
                }
            }
        }
        if (!$active_found) {
            $active_found = reset($hod_candidates);
        }

        if ($active_found) {
            $hod_department_id = $active_found['id'];
            $hod_department_name = $active_found['name'];
            $_SESSION['active_hod_dept_id'] = $hod_department_id;
        }
    }
}

// Global variable for backward compatibility in parts of the dashboard
$specialist_dept_name_raw = !empty($user_departments) ? $user_departments[0]['name'] : '';



// Logged-in user display name and photo for header
$current_user_name = trim($_SESSION['login_username'] ?? '');
$current_user_photo = '';
if ($user_id > 0) {
    $prof = $conn->query("SHOW TABLES LIKE 'user_profiles'");
    if ($prof && $prof->num_rows > 0) {
        $st = $conn->prepare("SELECT full_name, photo_path FROM user_profiles WHERE user_id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                if (!empty(trim($row['full_name'] ?? '')))
                    $current_user_name = trim($row['full_name']);
                if (!empty(trim($row['photo_path'] ?? '')))
                    $current_user_photo = trim($row['photo_path']);
            }
            $st->close();
        }
    }
    if ($current_user_name === '' || strpos($current_user_name, '@') !== false) {
        $st = $conn->prepare("SELECT full_name, username FROM users WHERE id = ? AND role IN ('Specialist','Centre Head') LIMIT 1");
        if ($st) {
            $st->bind_param("i", $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $fn = trim($row['full_name'] ?? '');
                if ($fn !== '' && strpos($fn, '@') === false)
                    $current_user_name = $fn;
                elseif ($current_user_name === '' && !empty($row['username']))
                    $current_user_name = $row['username'];
            }
            $st->close();
        }
    }
}
if ($current_user_name === '')
    $current_user_name = 'Specialist';

$has_internship_coordinator_permission = false;
$can_mentor = false;
$can_counsellor = false;
$can_people_dept = false;
$can_appt_requests = false;
if ($user_id > 0) {
    $perm_coord = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . (int) $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
    if ($perm_coord && $perm_coord->num_rows > 0)
        $has_internship_coordinator_permission = true;
    $perm_names = [];
    $pr = $conn->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . (int) $user_id);
    if ($pr && $pr->num_rows > 0) {
        while ($row = $pr->fetch_assoc())
            $perm_names[$row['name']] = true;
    }
    $can_mentor = !empty($perm_names['mentor']);
    $can_counsellor = !empty($perm_names['counsellor']);
    $can_people_dept = !empty($perm_names['people_allocated_to_department']);
    $can_appt_requests = !empty($perm_names['appointment_requests']);

    // Provide sensible defaults for Specialist roles - if no explicit permissions, enable tabs for specialists
    if ($active_role === 'Specialist' || rbac_user_is_specialist_equivalent()) {
        // All specialists should have access to mentor tab
        if (!$can_mentor && !empty($user_departments)) {
            $can_mentor = true;
        }
        // All specialists with staff_id should have access to counsellor tab
        if (!$can_counsellor && $staff_id !== null) {
            $can_counsellor = true;
        }
        // HODs should have access to department allocation tabs
        if ($is_hod && !$can_people_dept) {
            $can_people_dept = true;
        }
        if ($is_hod && !$can_appt_requests) {
            $can_appt_requests = true;
        }
    }
}

$user_department_id_for_tabs = 0;
if ($is_hod && $hod_department_id > 0) {
    $user_department_id_for_tabs = $hod_department_id;
} elseif (!empty($user_departments)) {
    foreach ($user_departments as $ud) {
        if ($ud['is_primary']) {
            $user_department_id_for_tabs = $ud['id'];
            break;
        }
    }
    if ($user_department_id_for_tabs <= 0) {
        $user_department_id_for_tabs = $user_departments[0]['id'];
    }
}
if ($user_department_id_for_tabs <= 0 && $user_id > 0) {
    $udt = $conn->query('SELECT department_id FROM users WHERE id = ' . (int) $user_id . ' LIMIT 1');
    if ($udt && ($udrow = $udt->fetch_assoc())) {
        $user_department_id_for_tabs = (int) ($udrow['department_id'] ?? 0);
    }
}
$show_patient_subtabs = $is_hod || ($can_appt_requests && $user_department_id_for_tabs > 0);
$has_counsellor_col = false;
$cr2 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'");
if ($cr2 && $cr2->num_rows > 0)
    $has_counsellor_col = true;
$cr_cs = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_status'");
if (!$cr_cs || $cr_cs->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_status VARCHAR(32) NULL DEFAULT NULL");
}

// --- Tab 1: Specialist — only show patients allotted for SESSION (after counselling done). If assigned for counselling only, they show in Counsellor tab only.
$specialist_where = "COALESCE(r.appointment_status,'') IN ('Allotted','Extended') AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'";
if ($staff_id !== null) {
    $specialist_where .= " AND r.allotted_staff_id = " . $staff_id;
}
if ($has_counsellor_col) {
    $specialist_where .= " AND (COALESCE(r.counselling_completed, 0) = 1 OR r.counsellor_staff_id IS NULL OR COALESCE(r.appointment_status,'') IN ('Allotted','Extended'))";
}
$has_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'")->num_rows > 0;
$pp_cols = $has_pp ? ", pp.physio_total, pp.physio_used, pp.snc_total, pp.snc_used, pp.psych_total, pp.psych_used" : "";
$pp_join = $has_pp ? " LEFT JOIN patient_packages pp ON pp.registration_id = r.id AND pp.status = 'Active' AND pp.validity_end_date >= CURDATE() AND pp.id = (SELECT MAX(p2.id) FROM patient_packages p2 WHERE p2.registration_id = r.id AND p2.status = 'Active' AND p2.validity_end_date >= CURDATE())" : "";
$my_patients = $conn->query("
    SELECT r.*, r.allotted_department_id AS allotted_department_id, r.category AS category, s.full_name as specialist_name, s.department,
           d_reg.name AS booked_department_name
    FROM registrations r
    LEFT JOIN staff s ON r.allotted_staff_id = s.staff_id
    LEFT JOIN departments d_reg ON d_reg.id = r.allotted_department_id
    " . $pp_join . "
    WHERE " . $specialist_where . "
    ORDER BY r.reg_date DESC
");
$specialist_list = [];
if ($my_patients && $my_patients->num_rows > 0) {
    while ($row = $my_patients->fetch_assoc())
        $specialist_list[] = $row;
}

// Build an assignment map from appointment_requests to use as the source of truth for filtering
$assignment_truth = [];
$ar_tbl_check = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
$ar_tbl_exists = ($ar_tbl_check && $ar_tbl_check->num_rows > 0);
if ($ar_tbl_exists) {
    $at_res = $conn->query("SELECT registration_id, requested_date, slot_start_time, assigned_staff_id FROM appointment_requests WHERE LOWER(TRIM(status)) IN ('pending', 'assigned', 'auto_assigned', 'booked', 'scheduled')");
    if ($at_res) {
        while ($at_row = $at_res->fetch_assoc()) {
            $raw_t = trim((string)$at_row['slot_start_time']);
            $at_time = '';
            if (preg_match('/^(\d{1,2}):(\d{2})/', $raw_t, $m)) {
                $at_time = sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
            } else {
                $at_time = substr($raw_t, 0, 5);
            }
            $at_key = (int)$at_row['registration_id'] . '|' . $at_row['requested_date'] . '|' . $at_time;
            $assignment_truth[$at_key] = (int)$at_row['assigned_staff_id'];
        }
    }
    
    // Filter $specialist_list: only drop if explicitly reassigned to a different specialist
    $filtered_specialist_list = [];
    foreach ($specialist_list as $row) {
        $d = trim((string)($row['appointment_date'] ?? ''));
        $t = trim((string)($row['appointment_time'] ?? ''));
        if ($d !== '' && $t !== '') {
            $t_norm = '';
            if (preg_match('/^(\d{1,2}):(\d{2})/', $t, $m)) {
                $t_norm = sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
            } else {
                $t_norm = substr($t, 0, 5);
            }
            $check_key = (int)$row['id'] . '|' . $d . '|' . $t_norm;
            if (isset($assignment_truth[$check_key]) && (int)$assignment_truth[$check_key] > 0 && (int)$assignment_truth[$check_key] !== (int)$row['allotted_staff_id']) {
                continue; // Reassigned to a different specialist
            }
        }
        $filtered_specialist_list[] = $row;
    }
    $specialist_list = $filtered_specialist_list;
}

$session_extended_by_session_key = [];
$session_extension_end_by_session_key = [];
$dept_allocated_list = [];
$appointment_requests_list = [];
$counsellor_list = [];
$session_extended_by_session_key = [];
$session_extension_end_by_session_key = [];
$dept_allocated_list = [];
$appointment_requests_list = [];
$counsellor_list = [];
if (!empty($specialist_list)) {
    $ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
    if ($ext_tbl && $ext_tbl->num_rows > 0) {
        $reg_ids = [];
        foreach ($specialist_list as $sr) {
            $rid = (int) ($sr['id'] ?? 0);
            if ($rid > 0) {
                $reg_ids[] = $rid;
            }
        }
        $reg_ids = array_values(array_unique($reg_ids));
        if (!empty($reg_ids)) {
            $in_ids = implode(',', $reg_ids);
            $ext_res = $conn->query("
                SELECT registration_id, original_start, extended_end
                FROM session_extensions
                WHERE registration_id IN ($in_ids)
                  AND COALESCE(extension_status,'pending') IN ('pending','approved')
                  AND active_block = 1
            ");
            if ($ext_res) {
                while ($er = $ext_res->fetch_assoc()) {
                    $rid = (int) ($er['registration_id'] ?? 0);
                    $orig_start = trim((string) ($er['original_start'] ?? ''));
                    if ($rid > 0 && $orig_start !== '') {
                        $orig_start_ts = strtotime($orig_start);
                        if (!$orig_start_ts) {
                            continue;
                        }
                        $session_key = $rid . '|' . date('Y-m-d H:i', $orig_start_ts);
                        $session_extended_by_session_key[$session_key] = true;
                        $extended_end = trim((string) ($er['extended_end'] ?? ''));
                        $extended_end_ts = $extended_end !== '' ? strtotime($extended_end) : false;
                        if ($extended_end_ts) {
                            $session_extension_end_by_session_key[$session_key] = (int) $extended_end_ts;
                        }
                    }
                }
            }
        }
    }
}
$dept_allocated_list = $dept_allocated_list ?? [];
$appointment_requests_list = $appointment_requests_list ?? [];
$counsellor_list = $counsellor_list ?? [];
$allotted_count = count($specialist_list);
$completed_where = "appointment_status='Completed' AND LOWER(TRIM(COALESCE(category,''))) != 'intern'";
if ($staff_id !== null) {
    $completed_where .= " AND allotted_staff_id = " . (int) $staff_id;
}
$completed_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE " . $completed_where)->fetch_row()[0] ?? 0;

// --- Specialist: My Reports (show even if athlete now allotted elsewhere) ---
$my_reports_list = [];
if ($staff_id !== null && (int)$staff_id > 0) {
    $staff_id_int = (int)$staff_id;

    $union_parts = [];
    $res_snc = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
    if ($res_snc && $res_snc->num_rows > 0) {
        $union_parts[] = "SELECT 'snc' AS kind, id AS report_id, athlete_id, created_at AS created_at FROM snc_session_reports WHERE specialist_id = {$staff_id_int}";
    }
    $res_psych = $conn->query("SHOW TABLES LIKE 'psychology_session_reports'");
    if ($res_psych && $res_psych->num_rows > 0) {
        $union_parts[] = "SELECT 'psych' AS kind, id AS report_id, athlete_id, created_at AS created_at FROM psychology_session_reports WHERE specialist_id = {$staff_id_int}";
    }
    // Physio reports are tied to cases.
    $res_physio_cases = $conn->query("SHOW TABLES LIKE 'physio_cases'");
    $res_physio_reports = $conn->query("SHOW TABLES LIKE 'physio_session_reports'");
    if ($res_physio_cases && $res_physio_cases->num_rows > 0 && $res_physio_reports && $res_physio_reports->num_rows > 0) {
        $union_parts[] = "SELECT 'physio' AS kind, pr.id AS report_id, pc.athlete_id AS athlete_id, pr.created_at AS created_at
                          FROM physio_session_reports pr
                          INNER JOIN physio_cases pc ON pc.id = pr.case_id
                          WHERE pc.specialist_id = {$staff_id_int}";
    }
    // Biomech reports are tied to cases; view page takes case_id.
    $res_biomech_cases = $conn->query("SHOW TABLES LIKE 'biomech_cases'");
    $res_biomech_reports = $conn->query("SHOW TABLES LIKE 'biomech_reports'");
    if ($res_biomech_cases && $res_biomech_cases->num_rows > 0 && $res_biomech_reports && $res_biomech_reports->num_rows > 0) {
        $union_parts[] = "SELECT 'biomech' AS kind, bc.id AS report_id, bc.athlete_id AS athlete_id, br.created_at AS created_at
                          FROM biomech_cases bc
                          INNER JOIN biomech_reports br ON br.case_id = bc.id
                          WHERE bc.specialist_id = {$staff_id_int}";
    }

    if (!empty($union_parts)) {
        $sql = "SELECT kind, report_id, athlete_id, created_at FROM (" . implode(" UNION ALL ", $union_parts) . ") x ORDER BY created_at DESC, report_id DESC";
        $res = $conn->query($sql);
        if ($res) {
            $seen_athletes = [];
            while ($row = $res->fetch_assoc()) {
                $athlete_id = (int)($row['athlete_id'] ?? 0);
                if ($athlete_id <= 0) continue;
                $ath = null;
                $aq = $conn->prepare("SELECT id, full_name, sport_type, visit_purpose, allotted_staff_id, allotted_department_id, appointment_status FROM registrations WHERE id = ? LIMIT 1");
                if ($aq) {
                    $aq->bind_param('i', $athlete_id);
                    $aq->execute();
                    $ath = $aq->get_result()->fetch_assoc();
                    $aq->close();
                }
                if (!$ath) continue;

                $kind = (string)($row['kind'] ?? '');
                $report_id = (int)($row['report_id'] ?? 0);
                $created_at = (string)($row['created_at'] ?? '');

                // Keep only latest report per athlete (across kinds)
                if (isset($seen_athletes[$athlete_id])) continue;
                $seen_athletes[$athlete_id] = true;

                $dept_label = 'Session Report';
                $view_url = '';
                if ($kind === 'snc') {
                    $dept_label = 'Strength & Conditioning';
                    $view_url = 'snc_report_view.php?report_id=' . $report_id . '&source=dashboard';
                } elseif ($kind === 'psych') {
                    $dept_label = 'Psychology';
                    $view_url = 'psychology_report_view.php?report_id=' . $report_id . '&source=dashboard';
                } elseif ($kind === 'physio') {
                    $dept_label = 'Physiotherapy';
                    $view_url = 'physio_report_view.php?report_id=' . $report_id . '&source=dashboard';
                } elseif ($kind === 'biomech') {
                    $dept_label = 'Biomechanics';
                    $view_url = 'biomech_report_view.php?case_id=' . $report_id;
                }

                $my_reports_list[] = [
                    'athlete_id' => $athlete_id,
                    'full_name' => (string)($ath['full_name'] ?? ''),
                    'sport_type' => (string)($ath['sport_type'] ?? ''),
                    'visit_purpose' => (string)($ath['visit_purpose'] ?? ''),
                    'dept_label' => $dept_label,
                    'created_at' => $created_at,
                    'view_url' => $view_url,
                    'current_allotted_staff_id' => (int)($ath['allotted_staff_id'] ?? 0),
                    'current_allotted_department_id' => (int)($ath['allotted_department_id'] ?? 0),
                    'current_appointment_status' => (string)($ath['appointment_status'] ?? ''),
                ];
            }
        }
    }
}

// --- Tab 2: Mentor — clicking the tab goes directly to specialist_interns.php (no content here)

// Ensure counselling_completed exists on registrations (so athlete can show again at front desk after counselling)
$cc_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_completed'");
if (!$cc_col || $cc_col->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_completed TINYINT(1) NOT NULL DEFAULT 0");
}

// --- Tab 3: Counsellor — users assigned to this staff for counselling (show both pending and completed)
$counsellor_list = [];
if ($has_counsellor_col && $staff_id !== null) {
    $counsellor_res = $conn->query("
        SELECT r.*, s.full_name as counsellor_name
        FROM registrations r
        LEFT JOIN staff s ON r.counsellor_staff_id = s.staff_id
        WHERE r.counsellor_staff_id = " . $staff_id . "
        ORDER BY COALESCE(r.counselling_completed, 0) ASC, r.reg_date DESC
    ");
    if ($counsellor_res && $counsellor_res->num_rows > 0) {
        while ($row = $counsellor_res->fetch_assoc())
            $counsellor_list[] = $row;
    }
} else {
    // No column or no staff_id: show empty list (Super Admin can assign later)
}

// --- HOD only: "Allocated to the Department" — only when Front desk has sent the athlete here (after payment)
$dept_allocated_list = [];
$hod_department_specialists = [];
if ($is_hod && $hod_department_id > 0) {
    $cr_dept = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
    if (!$cr_dept || $cr_dept->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");
    }
    $dept_alloc_sql = "
        SELECT r.*, s.full_name as assigned_specialist_name 
        FROM registrations r 
        LEFT JOIN staff s ON r.allotted_staff_id = s.staff_id
        LEFT JOIN users u ON s.user_id = u.id
        LEFT JOIN user_department_mapping udm ON udm.user_id = u.id AND udm.department_id = " . (int) $hod_department_id . "
        WHERE (
            r.allotted_department_id = " . (int) $hod_department_id . "
            OR (
                r.allotted_staff_id > 0 
                AND (u.department_id = " . (int) $hod_department_id . " OR udm.id IS NOT NULL)
                AND r.appointment_status IN ('Allotted', 'Extended')
            )
        )
        AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
        ORDER BY r.reg_date DESC
    ";
    $dept_alloc = $conn->query($dept_alloc_sql);
    if ($dept_alloc && $dept_alloc->num_rows > 0) {
        while ($r = $dept_alloc->fetch_assoc())
            $dept_allocated_list[] = $r;
    }
    // Specialists in this department who are In Office today (for HOD assign dropdown)
    // Start from users + attendance so we include everyone in office even if staff.user_id was not set
    $today = date('Y-m-d');
    $att_tbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
    if ($att_tbl && $att_tbl->num_rows > 0) {
        $hod_users = $conn->query("
            SELECT DISTINCT u.id AS user_id, u.username, u.full_name, COALESCE(d.name, '') AS dept_name
            FROM users u
            LEFT JOIN departments d ON d.id = u.department_id
            LEFT JOIN user_department_mapping udm ON udm.user_id = u.id AND udm.department_id = " . (int) $hod_department_id . "
            INNER JOIN specialist_attendance a ON a.user_id = u.id AND a.attendance_date = '" . $conn->real_escape_string($today) . "'
            AND a.start_type = 'in_office' AND a.end_ts IS NULL
            WHERE (u.role IN ('Specialist','Centre Head','Counsellor') OR u.role = 'Department Head')
            AND (u.department_id = " . (int) $hod_department_id . " OR udm.id IS NOT NULL)
            ORDER BY u.is_hod ASC, u.full_name ASC, u.username ASC
        ");
    } else {
        $hod_users = $conn->query("
            SELECT DISTINCT u.id AS user_id, u.username, u.full_name, COALESCE(d.name, '') AS dept_name
            FROM users u
            LEFT JOIN departments d ON d.id = u.department_id
            LEFT JOIN user_department_mapping udm ON udm.user_id = u.id AND udm.department_id = " . (int) $hod_department_id . "
            WHERE (u.role IN ('Specialist','Centre Head','Counsellor') OR u.role = 'Department Head')
            AND (u.department_id = " . (int) $hod_department_id . " OR udm.id IS NOT NULL)
            ORDER BY u.is_hod ASC, u.full_name ASC, u.username ASC
        ");
    }
    if ($hod_users && $hod_users->num_rows > 0) {
        while ($urow = $hod_users->fetch_assoc()) {
            $uid = (int) $urow['user_id'];
            $name = trim($urow['full_name'] ?? '');
            if ($name === '' || strpos($name, '@') !== false) {
                $un = $urow['username'] ?? '';
                $at = strpos($un, '@');
                $name = ($at !== false) ? ucfirst(strtolower(substr($un, 0, $at))) : $un;
            }
            if ($name === '')
                $name = 'Staff #' . $uid;
            $dept_name = trim($urow['dept_name'] ?? '') ?: $hod_department_name;
            $staff_row = $conn->query("SELECT staff_id, full_name, department FROM staff WHERE user_id = $uid LIMIT 1");
            if ($staff_row && $staff_row->num_rows > 0) {
                $s = $staff_row->fetch_assoc();
                if (!dept_session_staff_is_mapped_to_department($conn, (int) $s['staff_id'], (int) $hod_department_id)) {
                    continue;
                }
                $hod_department_specialists[] = [
                    'staff_id' => (int) $s['staff_id'],
                    'full_name' => trim($s['full_name'] ?? '') !== '' && strpos($s['full_name'], '@') === false ? $s['full_name'] : $name,
                    'department' => $s['department'] ?? $dept_name,
                ];
            } else {
                $ins = $conn->prepare("INSERT INTO staff (full_name, role, department, user_id) VALUES (?, 'Specialist', ?, ?)");
                if ($ins) {
                    $ins->bind_param("ssi", $name, $dept_name, $uid);
                    if ($ins->execute()) {
                        $hod_department_specialists[] = [
                            'staff_id' => (int) $conn->insert_id,
                            'full_name' => $name,
                            'department' => $dept_name,
                        ];
                    }
                    $ins->close();
                }
            }
        }
    }
    // Booked Appointments from athletes (pending) or direct bookings for this department
    $appointment_requests_list = [];
    $ar_table = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    $ap_table = $conn->query("SHOW TABLES LIKE 'appointments'");

    if ($ar_table && $ar_table->num_rows > 0) {
        $union_sql = "
            SELECT ar.id AS request_id, ar.registration_id, ar.requested_date, ar.slot_start_time, ar.slot_end_time, ar.status, ar.assigned_staff_id,
                   r.full_name, r.phone, r.email, COALESCE(d.name, '') AS department_name, 'request' AS _source
            FROM appointment_requests ar
            INNER JOIN registrations r ON r.id = ar.registration_id
            LEFT JOIN departments d ON d.id = ar.department_id
            WHERE ar.department_id = " . (int) $hod_department_id . "
            AND (LOWER(TRIM(COALESCE(ar.status,''))) = 'pending' OR (LOWER(TRIM(COALESCE(ar.status,''))) IN ('assigned', 'auto_assigned', 'booked') AND ar.requested_date >= CURDATE()))
        ";

        if ($ap_table && $ap_table->num_rows > 0) {
            $union_sql .= "
                UNION ALL
                SELECT a.id AS request_id, a.registration_id, DATE(a.start_time) AS requested_date, TIME(a.start_time) AS slot_start_time, TIME(a.end_time) AS slot_end_time, 'booked' AS status, a.staff_id AS assigned_staff_id,
                       r.full_name, r.phone, r.email, COALESCE(d.name, '') AS department_name, 'appointment' AS _source
                FROM appointments a
                INNER JOIN registrations r ON r.id = a.registration_id
                LEFT JOIN departments d ON d.id = a.department_id
                WHERE a.department_id = " . (int) $hod_department_id . "
                AND a.status = 'Scheduled'
                AND a.start_time >= CURDATE()
                AND NOT EXISTS (
                    SELECT 1 FROM appointment_requests ar2 
                    WHERE ar2.registration_id = a.registration_id 
                    AND ar2.requested_date = DATE(a.start_time) 
                    AND ar2.slot_start_time = TIME(a.start_time)
                )
            ";
        }

        $union_sql .= " ORDER BY requested_date ASC, slot_start_time ASC";

        $ar_res = $conn->query($union_sql);
        if ($ar_res && $ar_res->num_rows > 0) {
            while ($row = $ar_res->fetch_assoc()) {
                $appointment_requests_list[] = $row;
            }
        }
    }
} else {
    $appointment_requests_list = [];
}

// HOD may lack people_allocated_to_department but still need this list; also cover appointment_requests permission + users.department_id
$ar_department_id = ($is_hod && $hod_department_id > 0) ? $hod_department_id : 0;
if ($ar_department_id <= 0 && $can_appt_requests && $user_id > 0) {
    $udept = $conn->prepare('SELECT department_id FROM users WHERE id = ? AND department_id IS NOT NULL AND department_id > 0 LIMIT 1');
    if ($udept) {
        $udept->bind_param('i', $user_id);
        $udept->execute();
        $udr = $udept->get_result()->fetch_assoc();
        $udept->close();
        if ($udr) {
            $ar_department_id = (int) ($udr['department_id'] ?? 0);
        }
    }
}
if ($ar_department_id > 0 && empty($appointment_requests_list)) {
    $ar_table2 = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    $ap_table2 = $conn->query("SHOW TABLES LIKE 'appointments'");

    if ($ar_table2 && $ar_table2->num_rows > 0) {
        $union_sql2 = "
            SELECT ar.id AS request_id, ar.registration_id, ar.requested_date, ar.slot_start_time, ar.slot_end_time, ar.status, ar.assigned_staff_id,
                   r.full_name, r.phone, r.email, COALESCE(d.name, '') AS department_name, 'request' AS _source
            FROM appointment_requests ar
            INNER JOIN registrations r ON r.id = ar.registration_id
            LEFT JOIN departments d ON d.id = ar.department_id
            WHERE ar.department_id = " . (int) $ar_department_id . "
            AND (LOWER(TRIM(COALESCE(ar.status,''))) = 'pending' OR (LOWER(TRIM(COALESCE(ar.status,''))) IN ('assigned', 'auto_assigned', 'booked') AND ar.requested_date >= CURDATE()))
        ";

        if ($ap_table2 && $ap_table2->num_rows > 0) {
            $union_sql2 .= "
                UNION ALL
                SELECT a.id AS request_id, a.registration_id, DATE(a.start_time) AS requested_date, TIME(a.start_time) AS slot_start_time, TIME(a.end_time) AS slot_end_time, 'booked' AS status, a.staff_id AS assigned_staff_id,
                       r.full_name, r.phone, r.email, COALESCE(d.name, '') AS department_name, 'appointment' AS _source
                FROM appointments a
                INNER JOIN registrations r ON r.id = a.registration_id
                LEFT JOIN departments d ON d.id = a.department_id
                WHERE a.department_id = " . (int) $ar_department_id . "
                AND a.status = 'Scheduled'
                AND a.start_time >= CURDATE()
                AND NOT EXISTS (
                    SELECT 1 FROM appointment_requests ar2 
                    WHERE ar2.registration_id = a.registration_id 
                    AND ar2.requested_date = DATE(a.start_time) 
                    AND ar2.slot_start_time = TIME(a.start_time)
                )
            ";
        }

        $union_sql2 .= " ORDER BY requested_date ASC, slot_start_time ASC";

        $ar_res2 = $conn->query($union_sql2);
        if ($ar_res2 && $ar_res2->num_rows > 0) {
            while ($row = $ar_res2->fetch_assoc()) {
                $appointment_requests_list[] = $row;
            }
        }
    }
}

$dept_allocated_count = count($dept_allocated_list);
$appointment_requests_count = count($appointment_requests_list);
$counsellor_count = count($counsellor_list);

$ar_department_name = $hod_department_name;
if ($ar_department_name === '' && $ar_department_id > 0) {
    $adn = $conn->query('SELECT name FROM departments WHERE id = ' . (int) $ar_department_id . ' LIMIT 1');
    if ($adn && ($adrow = $adn->fetch_assoc())) {
        $ar_department_name = trim((string) ($adrow['name'] ?? ''));
    }
}

// Recompute counts after all specialist/HOD lists are fully built.
$allotted_count_raw = count($specialist_list);
$allotted_count = $allotted_count_raw;
$dept_allocated_count = count($dept_allocated_list);
$appointment_requests_count = count($appointment_requests_list);
$counsellor_count = count($counsellor_list);
$counsellor_pending_count = 0;
$counsellor_completed_count = 0;
foreach ($counsellor_list as $counsellor_row_for_count) {
    $counselling_status_for_count = strtolower(trim((string) ($counsellor_row_for_count['counselling_status'] ?? '')));
    $counselling_completed_for_count = !empty($counsellor_row_for_count['counselling_completed']);
    if ($counselling_status_for_count === 'completed' || $counselling_completed_for_count) {
        $counsellor_completed_count++;
    } else {
        $counsellor_pending_count++;
    }
}
$specialist_role_badge_count = 0; // Will be properly calculated after queue filtering
$counsellor_notification_count = $counsellor_pending_count;
$requested_workspace_role = strtolower(trim((string) ($_GET['role'] ?? '')));
$initial_workspace_role = in_array($requested_workspace_role, ['specialist', 'counsellor'], true) ? $requested_workspace_role : 'specialist';

// Booked appointments KPI list (regular allotted/extended sessions) — most recent first.
$appointments_kpi_list = [];
$kpi_staff_id = ($staff_id !== null && $staff_id > 0) ? (int) $staff_id : 0;
foreach ($specialist_list as $row) {
    $d = trim((string) ($row['appointment_date'] ?? ''));
    $t = trim((string) ($row['appointment_time'] ?? ''));
    if ($d === '' || $t === '')
        continue;
    $t2 = $t;
    if (strlen($t2) === 5)
        $t2 .= ':00';
    $ts = strtotime($d . ' ' . $t2);
    if (!$ts) {
        continue;
    }

    // Calculate session end time to auto-reduce count when time passes
    $row_dept = trim((string) ($row['department'] ?? ''));
    $row_purpose = trim((string) ($row['visit_purpose'] ?? ''));
    $dept_seed = $row_dept !== '' ? $row_dept : $specialist_dept_name_raw;
    
    // Multi-dept support: resolve the department dynamically, prioritizing appointments for today
    $row_appt_id = (int) ($row['appointment_id'] ?? 0);
    $row_reg_id = (int) ($row['id'] ?? 0);
    [$resolved_dept_id, $resolved_dept_name] = dept_session_resolve_department($conn, $row_reg_id, $kpi_staff_id, $row_appt_id, date('Y-m-d', $ts), (int)($row['allotted_department_id'] ?? 0));
    $check_dept_name = $resolved_dept_name;
    if ($check_dept_name === '') {
        $check_dept_name = $dept_seed; // fallback
    }
    
    $combined_dept_scan = trim($check_dept_name . ' ' . $row_purpose);
    $session_duration_min = specialist_dashboard_session_duration_min($combined_dept_scan);

    $session_key = ((int) ($row['id'] ?? 0)) . '|' . date('Y-m-d H:i', $ts);
    $default_end_ts = $ts + ($session_duration_min * 60);
    $end_ts = (int) ($session_extension_end_by_session_key[$session_key] ?? $default_end_ts);
    $has_active_extension = !empty($session_extended_by_session_key[$session_key]);

    $row_status = strtolower(trim((string) ($row['appointment_status'] ?? '')));
    $is_past = (time() > $ts);
    $is_session_ended = (time() > $end_ts);

    // Resolve department for completion check (multi-dept specialist support)
    $row_appt_id_kpi = (int) ($row['appointment_id'] ?? 0);
    $row_reg_id_kpi = (int) ($row['id'] ?? 0);
    [$resolved_dept_id_kpi, $resolved_dept_name_kpi] = dept_session_resolve_department($conn, $row_reg_id_kpi, $kpi_staff_id, $row_appt_id_kpi, date('Y-m-d', $ts), (int)($row['allotted_department_id'] ?? 0));
    $check_dept_name_for_kpi = ($resolved_dept_name_kpi !== '') ? $resolved_dept_name_kpi : $specialist_dept_name_raw;

    $kpi_completed = false;
    if ($kpi_staff_id > 0) {
        $kpi_completed = specialist_dashboard_is_booked_session_completed($conn, $row, $kpi_staff_id, $check_dept_name_for_kpi);
    }

    // If the session time has passed, consider it completed for the KPI count UNLESS it is extended
    if ($is_session_ended && $row_status !== 'extended') {
        $kpi_completed = true;
    }

    // An active extension or 'Extended' status must keep the session live regardless of the time.
    if ($has_active_extension || strtolower($row_status) === 'extended') {
        $kpi_completed = false;
    }

    $appointments_kpi_list[] = [
        'row' => $row,
        'start_ts' => $ts,
        'effective_end_ts' => $end_ts,
        'is_past' => $is_past,
        'kpi_completed' => $kpi_completed,
        'has_active_extension' => $has_active_extension,
    ];
}

// Supplement with direct scheduler bookings from the 'appointments' table
if ($kpi_staff_id > 0) {
    $check_ap = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($check_ap && $check_ap->num_rows > 0) {
        $st_ap_direct = $conn->prepare("
            SELECT a.id, a.registration_id, a.department_id, a.start_time, a.status, r.full_name, r.id AS reg_id, r.category, r.sport_type, r.visit_purpose,
                   d_app.name AS booked_department_name,
                   COALESCE(a.appointment_type, r.appointment_type, 'regular') AS appointment_type,
                   COALESCE(a.meeting_platform, r.meeting_platform, 'Google Meet') AS meeting_platform,
                   COALESCE(a.meeting_link, r.meeting_link, '') AS meeting_link
            FROM appointments a
            INNER JOIN registrations r ON r.id = a.registration_id
            LEFT JOIN departments d_app ON d_app.id = a.department_id
            WHERE a.staff_id = ? AND a.status = 'Scheduled' AND a.start_time >= CURDATE()
        ");
        if ($st_ap_direct) {
            $st_ap_direct->bind_param('i', $kpi_staff_id);
            $st_ap_direct->execute();
            $res_ap_direct = $st_ap_direct->get_result();
            while ($row_apd = $res_ap_direct->fetch_assoc()) {
                $ts_apd = strtotime($row_apd['start_time']);
                if (!$ts_apd)
                    continue;

                // Only skip if explicitly reassigned to a different specialist
                if (!empty($ar_tbl_exists)) {
                    $check_time_apd = date('H:i', $ts_apd);
                    $check_key_apd = (int)$row_apd['reg_id'] . '|' . date('Y-m-d', $ts_apd) . '|' . $check_time_apd;
                    if (isset($assignment_truth[$check_key_apd]) && (int)$assignment_truth[$check_key_apd] > 0 && (int)$assignment_truth[$check_key_apd] !== (int)$kpi_staff_id) {
                        continue;
                    }
                }

                // Deduplicate against specialist_list-based entries
                $is_dup = false;
                foreach ($appointments_kpi_list as $existing) {
                    if ((int) $existing['row']['id'] === (int) $row_apd['reg_id'] && $existing['start_ts'] === $ts_apd) {
                        $is_dup = true;
                        break;
                    }
                }
                if ($is_dup)
                    continue;

                // Calculate end time for direct appointments too
                $apd_dept_id = (int)($row_apd['department_id'] ?? 0);
                $apd_dept_name = '';
                if ($apd_dept_id > 0) {
                    $dn_q = $conn->query("SELECT name FROM departments WHERE id = $apd_dept_id LIMIT 1");
                    if ($dn_q && $dn_r = $dn_q->fetch_assoc()) $apd_dept_name = $dn_r['name'];
                }
                if ($apd_dept_name === '') $apd_dept_name = $specialist_dept_name_raw;
                
                $combined_apd_dept_scan = trim($apd_dept_name . ' ' . (string) ($row_apd['visit_purpose'] ?? ''));
                $session_duration_min_apd = specialist_dashboard_session_duration_min($combined_apd_dept_scan);

                $session_key_apd = ((int) ($row_apd['reg_id'] ?? 0)) . '|' . date('Y-m-d H:i', $ts_apd);
                $default_end_ts_apd = $ts_apd + ($session_duration_min_apd * 60);
                $end_ts_apd = (int) ($session_extension_end_by_session_key[$session_key_apd] ?? $default_end_ts_apd);
                $has_active_extension_apd = !empty($session_extended_by_session_key[$session_key_apd]);
                $is_session_ended_apd = (time() > $end_ts_apd);
                $kpi_completed_apd = $is_session_ended_apd;
                if ($has_active_extension_apd && !$is_session_ended_apd) {
                    $kpi_completed_apd = false;
                }

                $appointments_kpi_list[] = [
                    'row' => [
                        'id' => $row_apd['reg_id'],
                        'appointment_id' => $row_apd['id'],
                        'allotted_department_id' => (int) $row_apd['department_id'],
                        'full_name' => $row_apd['full_name'],
                        'appointment_date' => date('Y-m-d', $ts_apd),
                        'appointment_time' => date('H:i:s', $ts_apd),
                        'status' => 'Scheduled',
                        'category' => $row_apd['category'],
                        'sport_type' => $row_apd['sport_type'],
                        'visit_purpose' => $row_apd['visit_purpose'],
                        'booked_department_name' => $row_apd['booked_department_name'],
                        'appointment_type' => $row_apd['appointment_type'],
                        'meeting_platform' => $row_apd['meeting_platform'],
                        'meeting_link' => $row_apd['meeting_link']
                    ],
                    'start_ts' => $ts_apd,
                    'effective_end_ts' => $end_ts_apd,
                    'is_past' => (time() > $ts_apd),
                    'kpi_completed' => $kpi_completed_apd,
                    'has_active_extension' => $has_active_extension_apd,
                ];
            }
            $st_ap_direct->close();
        }
    }
}
usort($appointments_kpi_list, function ($a, $b) {
    return ($b['start_ts'] ?? 0) <=> ($a['start_ts'] ?? 0);
});

$today_queue_list = [];
$other_sessions_list = [];
$upcoming_future_count = 0;

$today_date = date('Y-m-d');
$now_ts = time();

foreach ($appointments_kpi_list as $item) {
    $item_date = date('Y-m-d', $item['start_ts']);
    $is_done = !empty($item['kpi_completed']);

    if ($item_date === $today_date && !$is_done) {
        $today_queue_list[] = $item;
    } else {
        $other_sessions_list[] = $item;
        if ($item['start_ts'] > $now_ts && !$is_done) {
            $upcoming_future_count++;
        }
    }
}

// Synchronize KPI cards
$allotted_count = count($today_queue_list);
$appointments_kpi_count = $upcoming_future_count;

require_once __DIR__ . '/includes/specialist_queue_ack_meta.php';
require_once __DIR__ . '/includes/dashboard_notification_ack.php';
$specialist_today_queue_sig = specialist_queue_sig_from_today_list($today_queue_list);
$specialist_queue_ack_row = dashboard_notification_ack_get($conn, (int) $user_id, 'specialist_today_queue');
$specialist_queue_ack_sig = is_array($specialist_queue_ack_row) ? (string) ($specialist_queue_ack_row['sig'] ?? '') : '';
// Badge matches Today's Queue count only; cleared after viewing Specialist tab until the queue fingerprint changes
$specialist_role_badge_count = ($allotted_count > 0 && $specialist_today_queue_sig !== $specialist_queue_ack_sig) ? $allotted_count : 0;

// Re-sort Today's Queue by time ASC (primary focus)
usort($today_queue_list, function ($a, $b) {
    return ($a['start_ts'] ?? 0) <=> ($b['start_ts'] ?? 0);
});
// Re-sort Other Sessions by time DESC (past on top or future on top? the user said ORDER BY session_time DESC for past)
usort($other_sessions_list, function ($a, $b) {
    return ($b['start_ts'] ?? 0) <=> ($a['start_ts'] ?? 0);
});

/**
 * Helper to render a patient row with dynamic badges
 * @param array $item
 * @param mysqli $conn
 * @param int|string $staff_id
 * @param string $specialist_dept_name_raw
 * @param int $primary_dept_id
 * @param bool $highlight
 */
function render_specialist_patient_row(array $item, mysqli $conn, $staff_id, string $specialist_dept_name_raw, int $primary_dept_id, bool $highlight = false)
{
    $row = $item['row'];
    $start_ts = $item['start_ts'];
    $kpi_completed = !empty($item['kpi_completed']);
    $reg_id = (int) ($row['id'] ?? 0);

    // Session-based department for display + navigation:
    // resolve from appointments.department_id for the viewer specialist at this date/time.
    $patient_dept_id = 0;
    $patient_dept_name = '';

    // Duration
    $purpose_str = (string) ($row['visit_purpose'] ?? '');
    $combined_dept_scan = trim(($specialist_dept_name_raw !== '' ? $specialist_dept_name_raw : '') . ' ' . $purpose_str);
    $duration_min = specialist_dashboard_session_duration_min($combined_dept_scan);

    $end_ts = (int) ($item['effective_end_ts'] ?? ($start_ts + ($duration_min * 60)));
    $has_active_extension = !empty($item['has_active_extension']);
    $now = time();


    // Video Call check
    $row_is_video = (
        strtolower(trim((string)($row['appointment_type'] ?? ''))) === 'video_call'
        || !empty($row['meeting_link'])
    );
    $row_platform = trim((string)($row['meeting_platform'] ?? 'Google Meet'));
    $row_meeting_link = trim((string)($row['meeting_link'] ?? ''));

    // Badges logic
    $badge_html = '';
    if ($row_is_video) {
        $p_icon = (stripos($row_platform, 'zoom') !== false) ? '🟦' : '📹';
        $p_label = !empty($row_platform) ? $row_platform : 'Google Meet';
        $badge_html .= "<span class='inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-blue-100 text-blue-700 border border-blue-200 shadow-xs mr-1.5 mb-1'>{$p_icon} Video Call ({$p_label})</span> ";
        $badge_html .= "<span class='inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-indigo-100 text-indigo-700 border border-indigo-200 shadow-xs mr-1.5 mb-1' title='You are the Meeting Host'>👑 Meeting Host</span> ";
    }
    $is_today = (date('Y-m-d', $start_ts) === date('Y-m-d'));

    if ($is_today && !$kpi_completed) {
        if ($now >= $start_ts && $now < $end_ts) {
            $badge_html = '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 animate-pulse border border-green-200">● In Progress</span>';
        } elseif ($now >= $end_ts) {
            $badge_html = '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800 border border-amber-200">Pending Note</span>';
        }
    }

    $purpose = $row['visit_purpose'] ?? '';
    if (!empty($row['sport_type']))
        $purpose = $row['sport_type'] . ' – ' . $purpose;

    $session_date_str = date('Y-m-d', $start_ts);
    $session_staff_id = (int) $staff_id;
    $session_time_str = (string) ($row['appointment_time'] ?? '');
    [$appt_id, $patient_dept_id, $patient_dept_name, $patient_dept_kind, $patient_dept_source] = dept_session_resolve_report_context_from_history(
        $conn,
        $reg_id,
        $session_staff_id,
        [],
        $session_date_str,
        $session_time_str
    );

    $can_fill_report = false;
    if ($patient_dept_source !== '') {
        [$report_dept_id, $report_dept_name, $report_dept_kind] = dept_session_staff_report_department_for_session(
            $conn,
            $session_staff_id,
            $patient_dept_name,
            $patient_dept_id
        );
        if ($report_dept_kind !== '') {
            $patient_dept_id = (int) $report_dept_id;
            $patient_dept_name = $report_dept_name;
            $can_fill_report = true;
        }
    }

    $fill_report_url = $can_fill_report
        ? dept_session_report_url_for_department($conn, $reg_id, $patient_dept_name, (int)$appt_id, (int)$patient_dept_id, 'dashboard')
        : ('view_profile.php?id=' . $reg_id);

    $is_future_date = (date('Y-m-d', $start_ts) > date('Y-m-d'));
    $row_class = 'hover:bg-white/80';
    if ($highlight)
        $row_class = 'mystic-glow-row';
    elseif ($is_future_date && !$kpi_completed)
        $row_class = 'golden-gradient-row';

    // Get completed count for badge
    $c_email = $conn->real_escape_string($row['email'] ?? '');
    $comp_count = 0;
    if ($c_email !== '') {
        $c_res = $conn->query("SELECT COUNT(*) as c FROM registrations WHERE email = '$c_email' AND (COALESCE(appointment_status,'') = 'Completed')");
        if ($c_res && ($cr = $c_res->fetch_assoc()))
            $comp_count = (int) $cr['c'];
    }

    $start_ms = $start_ts * 1000;
    $end_ms = $end_ts * 1000;
    echo "<tr class='$row_class transition js-session-countdown-row cursor-pointer' data-reg-id='$reg_id' data-start-ts='$start_ms' data-end-ts='$end_ms' data-kpi-completed='" . ($kpi_completed ? '1' : '0') . "' data-extension-active='" . ($has_active_extension ? '1' : '0') . "' onclick='showAthleteHistory($reg_id)'>";
    echo "<td class='p-4' data-label='Client'>
            <div class='flex flex-col'>
                <div class='flex items-center gap-2'>
                    <span class='font-bold text-[#0a192f]'>" . htmlspecialchars($row['full_name']) . "</span>
                    " . ($comp_count > 0 ? "<span class='bg-emerald-100 text-emerald-700 text-[10px] font-black px-1.5 py-0.5 rounded border border-emerald-200 shadow-sm'>$comp_count</span>" : "") . "
                </div>
                <div class='mt-1'>$badge_html</div>
            </div>
          </td>";
    echo "<td class='p-4 text-xs font-bold text-slate-500' data-label='Dept'>" . htmlspecialchars($patient_dept_name) . "</td>";
    echo "<td class='p-4 text-slate-600' data-label='Sport / Purpose'>" . htmlspecialchars($purpose) . "</td>";
    echo "<td class='p-4 text-blue-400 font-medium' data-label='Assigned To'>" . htmlspecialchars($row['specialist_name'] ?? '—') . "</td>";
    echo "<td class='p-4 text-slate-600' data-label='Session time'><span class='bg-slate-50 px-2 py-1 rounded text-xs font-medium'>" . specialist_dashboard_session_time_label($row) . "</span></td>";
    echo "<td class='p-4 text-right'>";
    echo "<div class='flex flex-col sm:flex-row items-end sm:items-center justify-end gap-2.5'>";
    if ($row_is_video && !empty($row_meeting_link)) {
        $host_launch_url = video_call_get_host_link($row_meeting_link, $row_platform);
        echo "<a href='" . htmlspecialchars($host_launch_url, ENT_QUOTES, 'UTF-8') . "' target='_blank' rel='noopener noreferrer' class='inline-flex items-center gap-1.5 px-3 py-1.5 bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white rounded-lg text-xs font-bold transition shadow-sm whitespace-nowrap' title='You are the Meeting Host' onclick='event.stopPropagation();'>👑 Start Meeting (Host)</a>";
    }
    if (!$kpi_completed && $is_today) {
        echo "<span class='session-countdown hidden text-xs font-mono font-bold bg-slate-50 text-slate-600 px-2.5 py-1 rounded border border-slate-200'></span>";
        echo "<button type='button' class='btn-stop-session hidden px-3 py-1.5 bg-red-50 text-red-600 rounded border border-red-200 text-xs font-bold hover:bg-red-100 transition shadow-sm' onclick='event.stopPropagation(); stopSession($reg_id, this)'>Stop</button>";
        echo "<button type='button' class='btn-extend-session hidden px-3 py-1.5 bg-purple-50 text-purple-600 rounded border border-purple-200 text-xs font-bold hover:bg-purple-100 transition shadow-sm' 
                data-registration-id='$reg_id' 
                data-is-snc='" . (dept_session_kind_matches_name('snc', $patient_dept_name) ? '1' : '0') . "' 
                data-is-physio='" . (dept_session_kind_matches_name('physio', $patient_dept_name) ? '1' : '0') . "' 
                onclick='event.stopPropagation(); extendSession($reg_id, this)'>Extend</button>";
        echo "<span class='session-completed-label hidden text-xs font-bold text-emerald-600 bg-emerald-50 px-2.5 py-1 rounded border border-emerald-200'>✅ Completed</span>";
    }
    if ($kpi_completed) {
        echo "<span class='text-xs font-bold text-emerald-600 bg-emerald-50 px-2.5 py-1 rounded border border-emerald-200'>✅ Completed</span>";
    }
    if ($can_fill_report) {
        echo "<a href='" . htmlspecialchars($fill_report_url, ENT_QUOTES, 'UTF-8') . "' class='inline-block w-full sm:w-auto text-center bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition shadow-sm' onclick='event.stopPropagation();'>View Report</a>";
    } else {
        echo "<a href='" . htmlspecialchars($fill_report_url, ENT_QUOTES, 'UTF-8') . "' class='inline-block w-full sm:w-auto text-center bg-slate-200 hover:bg-slate-300 text-slate-700 px-3 py-2 rounded border border-slate-300 text-xs transition shadow-sm' onclick='event.stopPropagation();'>View</a>";
    }
    echo "</div>";
    echo "</td>";
    echo "</tr>";
}

/**
 * @param array<string,mixed> $row Registration row with appointment_date, appointment_time
 */
function specialist_dashboard_session_time_label(array $row)
{
    $d = trim((string) ($row['appointment_date'] ?? ''));
    $t = trim((string) ($row['appointment_time'] ?? ''));
    if ($d === '' || $t === '') {
        return '—';
    }
    $t2 = $t;
    if (strlen($t2) === 5) {
        $t2 .= ':00';
    } elseif (preg_match('/^(\d{1,2}):(\d{2})/', $t2, $m)) {
        $t2 = sprintf('%02d:%02d:00', (int) $m[1], (int) $m[2]);
    }
    $ts = strtotime($d . ' ' . $t2);
    if ($ts) {
        return htmlspecialchars(date('M j, Y', $ts) . ' · ' . date('g:i A', $ts), ENT_QUOTES, 'UTF-8');
    }
    $short = strlen($t) > 5 ? substr($t, 0, 5) : $t;

    return htmlspecialchars($d . ' · ' . $short, ENT_QUOTES, 'UTF-8');
}

/**
 * Infer session duration from department name.
 */
function specialist_dashboard_session_duration_min(string $department_name): int
{
    $dept = strtolower(trim($department_name));
    if (
        (strpos($dept, 'strength') !== false && strpos($dept, 'conditioning') !== false)
        || strpos($dept, 's&c') !== false
        || strpos($dept, 's & c') !== false
        || strpos($dept, 'snc') !== false
        || $dept === 's and c'
    ) {
        return 60;
    }
    if (strpos($dept, 'psych') !== false) {
        return 45;
    }
    if (strpos($dept, 'biomech') !== false) {
        return 60;
    }
    return 30;
}

function specialist_dashboard_latest_report_url(mysqli $conn, int $registrationId, string $departmentName, int $staffId = 0): string
{
    if ($registrationId <= 0) {
        return '';
    }

    $dept = strtolower(trim($departmentName));
    $staffId = (int)$staffId;
    $has_staff = $staffId > 0;
    if (strpos($dept, 'physio') !== false) {
        $tbl = $conn->query("SHOW TABLES LIKE 'physio_session_reports'");
        if ($tbl && $tbl->num_rows > 0) {
            $q = $conn->prepare("
                SELECT pr.id
                FROM physio_session_reports pr
                INNER JOIN physio_cases pc ON pc.id = pr.case_id
                WHERE pc.athlete_id = ?
                  " . ($has_staff ? "AND pc.specialist_id = ?" : "") . "
                ORDER BY pr.created_at DESC, pr.id DESC
                LIMIT 1
            ");
            if ($q) {
                if ($has_staff) {
                    $q->bind_param('ii', $registrationId, $staffId);
                } else {
                    $q->bind_param('i', $registrationId);
                }
                $q->execute();
                $row = $q->get_result()->fetch_assoc();
                $q->close();
                if ($row) {
                    return 'physio_report_view.php?report_id=' . (int) $row['id'] . '&source=dashboard';
                }
            }
        }
    } elseif (
        strpos($dept, 'strength') !== false
        || strpos($dept, 'conditioning') !== false
        || strpos($dept, 's&c') !== false
        || strpos($dept, 'snc') !== false
        || strpos($dept, 's & c') !== false
    ) {
        $tbl = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
        if ($tbl && $tbl->num_rows > 0) {
            $q = $conn->prepare("SELECT id FROM snc_session_reports WHERE athlete_id = ? " . ($has_staff ? "AND specialist_id = ?" : "") . " ORDER BY created_at DESC, id DESC LIMIT 1");
            if ($q) {
                if ($has_staff) {
                    $q->bind_param('ii', $registrationId, $staffId);
                } else {
                    $q->bind_param('i', $registrationId);
                }
                $q->execute();
                $row = $q->get_result()->fetch_assoc();
                $q->close();
                if ($row) {
                    return 'snc_report_view.php?report_id=' . (int) $row['id'] . '&source=dashboard';
                }
            }
        }
    } elseif (strpos($dept, 'biomech') !== false) {
        $tbl = $conn->query("SHOW TABLES LIKE 'biomech_reports'");
        if ($tbl && $tbl->num_rows > 0) {
            $q = $conn->prepare("
                SELECT bc.id
                FROM biomech_cases bc
                INNER JOIN biomech_reports br ON br.case_id = bc.id
                WHERE bc.athlete_id = ?
                  " . ($has_staff ? "AND bc.specialist_id = ?" : "") . "
                ORDER BY br.created_at DESC, br.id DESC
                LIMIT 1
            ");
            if ($q) {
                if ($has_staff) {
                    $q->bind_param('ii', $registrationId, $staffId);
                } else {
                    $q->bind_param('i', $registrationId);
                }
                $q->execute();
                $row = $q->get_result()->fetch_assoc();
                $q->close();
                if ($row) {
                    return 'biomech_report_view.php?case_id=' . (int) $row['id'];
                }
            }
        }
    } elseif (strpos($dept, 'psych') !== false) {
        $tbl = $conn->query("SHOW TABLES LIKE 'psychology_session_reports'");
        if ($tbl && $tbl->num_rows > 0) {
            $q = $conn->prepare("SELECT id FROM psychology_session_reports WHERE athlete_id = ? " . ($has_staff ? "AND specialist_id = ?" : "") . " ORDER BY created_at DESC, id DESC LIMIT 1");
            if ($q) {
                if ($has_staff) {
                    $q->bind_param('ii', $registrationId, $staffId);
                } else {
                    $q->bind_param('i', $registrationId);
                }
                $q->execute();
                $row = $q->get_result()->fetch_assoc();
                $q->close();
                if ($row) {
                    return 'psychology_session_report.php?registration_id=' . $registrationId . '&view_report_id=' . (int) $row['id'] . '&source=dashboard';
                }
            }
        }
    }

    return '';
}

/**
 * @param array<string,mixed> $row Registration row
 */
function specialist_dashboard_appointment_start_ts(array $row): ?int
{
    $d = trim((string) ($row['appointment_date'] ?? ''));
    $t = trim((string) ($row['appointment_time'] ?? ''));
    if ($d === '' || $t === '') {
        return null;
    }
    $t2 = $t;
    if (strlen($t2) === 5) {
        $t2 .= ':00';
    } elseif (preg_match('/^(\d{1,2}):(\d{2})/', $t2, $m)) {
        $t2 = sprintf('%02d:%02d:00', (int) $m[1], (int) $m[2]);
    }
    $ts = strtotime($d . ' ' . $t2);

    return $ts ?: null;
}

/**
 * Whether this booked slot is considered completed (report filed / allocation completed / registration status).
 *
 * @param array<string,mixed> $row Registration row
 */
function specialist_dashboard_is_booked_session_completed(mysqli $conn, array $row, int $staffId, string $specialistDeptName): bool
{
    $st = strtolower(trim((string) ($row['appointment_status'] ?? '')));
    if ($st === 'completed') {
        return true;
    }
    // If the status is 'Extended', it should always return false regardless of the time.
    if ($st === 'extended') {
        return false;
    }

    $rid = (int) ($row['id'] ?? 0);
    $d = trim((string) ($row['appointment_date'] ?? ''));
    $t = trim((string) ($row['appointment_time'] ?? ''));
    if ($rid <= 0 || $d === '' || $t === '') {
        return false;
    }
    $t2 = $t;
    if (strlen($t2) === 5) {
        $t2 .= ':00';
    } elseif (preg_match('/^(\d{1,2}):(\d{2})/', $t2, $m)) {
        $t2 = sprintf('%02d:%02d:00', (int) $m[1], (int) $m[2]);
    }

    $saTbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($saTbl && $saTbl->num_rows > 0) {
        $sa = $conn->prepare("SELECT status FROM session_allocations WHERE registration_id = ? AND staff_id = ? AND scheduled_date = ? AND session_type = 'regular' AND TIME(scheduled_time) = TIME(?) LIMIT 1");
        if ($sa) {
            $sa->bind_param('iiss', $rid, $staffId, $d, $t2);
            $sa->execute();
            $sr = $sa->get_result()->fetch_assoc();
            $sa->close();
            if ($sr) {
                $s = strtolower(trim((string) ($sr['status'] ?? '')));
                if (in_array($s, ['completed', 'complete', 'done'], true)) {
                    return true;
                }
            }
        }
    }

    $deptLower = strtolower(trim($specialistDeptName));

    if (strpos($deptLower, 'physio') !== false) {
        $pt = $conn->query("SHOW TABLES LIKE 'physio_session_reports'");
        if ($pt && $pt->num_rows > 0) {
            $q = $conn->prepare("SELECT 1 FROM physio_session_reports pr INNER JOIN physio_cases pc ON pc.id = pr.case_id WHERE pc.athlete_id = ? AND pc.specialist_id = ? AND pr.report_status = 'Finalized' AND DATE(pr.created_at) = ? LIMIT 1");
            if ($q) {
                $q->bind_param('iis', $rid, $staffId, $d);
                $q->execute();
                $ok = $q->get_result()->num_rows > 0;
                $q->close();
                if ($ok) {
                    return true;
                }
            }
        }
    }

    if (
        strpos($deptLower, 'strength') !== false
        || strpos($deptLower, 'conditioning') !== false
        || strpos($deptLower, 's&c') !== false
        || strpos($deptLower, 'snc') !== false
        || $deptLower === 's and c'
    ) {
        $tbl = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
        if ($tbl && $tbl->num_rows > 0) {
            $scheduled_start = $d . ' ' . $t2;
            $appointment_id = 0;
            $apt_tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
            if ($apt_tbl && $apt_tbl->num_rows > 0) {
                $apt = $conn->prepare("SELECT id FROM appointments WHERE registration_id = ? AND staff_id = ? AND start_time = ? LIMIT 1");
                if ($apt) {
                    $apt->bind_param('iis', $rid, $staffId, $scheduled_start);
                    $apt->execute();
                    $apt_row = $apt->get_result()->fetch_assoc();
                    $apt->close();
                    if ($apt_row) {
                        $appointment_id = (int) ($apt_row['id'] ?? 0);
                    }
                }
            }
            if ($appointment_id > 0) {
                $q = $conn->prepare('SELECT 1 FROM snc_session_reports WHERE appointment_id = ? AND athlete_id = ? AND specialist_id = ? LIMIT 1');
                if ($q) {
                    $q->bind_param('iii', $appointment_id, $rid, $staffId);
                    $q->execute();
                    $ok = $q->get_result()->num_rows > 0;
                    $q->close();
                    if ($ok) {
                        return true;
                    }
                }
            } else {
                $q = $conn->prepare('SELECT 1 FROM snc_session_reports WHERE athlete_id = ? AND specialist_id = ? AND created_at >= ? LIMIT 1');
                if ($q) {
                    $q->bind_param('iis', $rid, $staffId, $scheduled_start);
                    $q->execute();
                    $ok = $q->get_result()->num_rows > 0;
                    $q->close();
                    if ($ok) {
                        return true;
                    }
                }
            }
        }
    }

    if (strpos($deptLower, 'psych') !== false) {
        $tbl = $conn->query("SHOW TABLES LIKE 'psychology_session_reports'");
        if ($tbl && $tbl->num_rows > 0) {
            $q = $conn->prepare('SELECT 1 FROM psychology_session_reports WHERE athlete_id = ? AND specialist_id = ? AND DATE(created_at) = ? LIMIT 1');
            if ($q) {
                $q->bind_param('iis', $rid, $staffId, $d);
                $q->execute();
                $ok = $q->get_result()->num_rows > 0;
                $q->close();
                if ($ok) {
                    return true;
                }
            }
        }
    }

    return false;
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Multi-Role Workspace | Specialist</title>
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

        .mystic-glow-row {
            background: linear-gradient(90deg, rgba(255, 255, 255, 0.9) 0%, rgba(249, 250, 255, 1) 50%, rgba(255, 255, 255, 0.9) 100%);
            position: relative;
            box-shadow: inset 0 0 20px rgba(99, 102, 241, 0.03);
        }

        .mystic-glow-row::after {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(to bottom, #6366f1, #a855f7, #ec4899);
            border-radius: 4px 0 0 4px;
        }

        .mystic-glow-row:hover {
            box-shadow: 0 0 20px rgba(168, 85, 247, 0.15);
            background: linear-gradient(90deg, rgba(255, 255, 255, 1) 0%, rgba(245, 243, 255, 1) 50%, rgba(255, 255, 255, 1) 100%);
        }

        .golden-gradient-row {
            background: linear-gradient(90deg, rgba(255, 255, 255, 0.9) 0%, rgba(255, 248, 230, 1) 50%, rgba(255, 255, 255, 0.9) 100%);
            position: relative;
            box-shadow: inset 0 0 15px rgba(245, 158, 11, 0.05);
        }

        .golden-gradient-row::after {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(to bottom, #f59e0b, #d97706, #b45309);
            border-radius: 4px 0 0 4px;
        }

        .golden-gradient-row:hover {
            background: linear-gradient(90deg, rgba(255, 255, 255, 1) 0%, rgba(255, 251, 235, 1) 50%, rgba(255, 255, 255, 1) 100%);
        }

        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }

        * {
            -webkit-tap-highlight-color: transparent;
        }

        /* Glassmorphism allocation badge */
        .glass-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 3px;
            min-width: 44px;
            height: 22px;
            padding: 0 8px;
            font-size: 10px;
            font-weight: 900;
            letter-spacing: 0.02em;
            color: #fff;
            background: rgba(220, 38, 38, 0.75);
            backdrop-filter: blur(12px) saturate(180%);
            -webkit-backdrop-filter: blur(12px) saturate(180%);
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 9999px;
            box-shadow:
                0 2px 8px rgba(220, 38, 38, 0.35),
                inset 0 1px 2px rgba(255, 255, 255, 0.15);
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
            transition: opacity 0.2s ease, transform 0.2s ease;
        }

        .glass-badge.hidden {
            display: none;
        }

        @keyframes notification-bell-swing {

            0%,
            100% {
                transform-origin: top center;
                transform: rotate(0deg);
            }

            15% {
                transform: rotate(14deg);
            }

            30% {
                transform: rotate(-11deg);
            }

            45% {
                transform: rotate(8deg);
            }

            60% {
                transform: rotate(-5deg);
            }

            75% {
                transform: rotate(3deg);
            }
        }

        #notificationBell.notification-bell-unread {
            animation: notification-bell-swing 2.2s ease-in-out infinite;
            color: #005af5;
        }

        /* Responsive Dashboard Optimizations */
        @media (max-width: 768px) {
            .kpi-grid {
                grid-template-columns: repeat(2, 1fr) !important;
                gap: 0.75rem !important;
            }

            .kpi-card {
                padding: 1rem !important;
                flex-direction: column !important;
                align-items: center !important;
                text-align: center !important;
            }

            .kpi-card>div:first-child {
                order: 2;
            }

            .kpi-card>div:last-child {
                order: 1;
                margin-bottom: 0.5rem;
            }

            .kpi-card p:first-child {
                font-size: 0.65rem !important;
            }

            .kpi-card p:last-child {
                font-size: 1.5rem !important;
            }

            /* Table to card transformation */
            .responsive-table thead {
                display: none !important;
            }

            .responsive-table tr {
                display: flex !important;
                flex-direction: column !important;
                margin-bottom: 1rem !important;
                background: white !important;
                border: 1px solid rgba(0, 0, 0, 0.05) !important;
                border-radius: 1.25rem !important;
                padding: 1rem !important;
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05) !important;
            }

            .responsive-table td {
                display: flex !important;
                justify-content: space-between !important;
                align-items: center !important;
                padding: 0.5rem 0 !important;
                border: none !important;
                text-align: left !important;
                width: 100% !important;
            }

            .responsive-table td[data-label]::before {
                content: attr(data-label) !important;
                font-size: 0.7rem !important;
                font-weight: 800 !important;
                text-transform: uppercase !important;
                color: #94a3b8 !important;
                letter-spacing: 0.05em !important;
            }

            .responsive-table td:last-child {
                border-top: 1px solid #f1f5f9 !important;
                margin-top: 0.5rem !important;
                padding-top: 1rem !important;
                justify-content: center !important;
            }

            .responsive-table .mystic-glow-row::after {
                height: 4px;
                width: 100%;
                border-radius: 4px 4px 0 0;
            }

            /* General padding adjustments */
            main header {
                padding: 1.25rem !important;
            }

            .role-content {
                padding: 1.25rem !important;
            }
        }

        /* ==========================================================================
           TAB BACKGROUND ANIMATIONS & STYLES (Applies to all screen sizes)
           ========================================================================== */

        /* Real Folder-Style Workspace Tab Container with Ambient Aurora Background Glow */
        .specialist-tab-bar {
            border-bottom: 2px solid #cbd5e1 !important;
            position: relative !important;
            gap: 0.5rem !important;
            margin-bottom: 1.75rem !important;
            padding-top: 0.625rem !important;
            background: linear-gradient(180deg, rgba(248, 250, 252, 0.6) 0%, rgba(241, 245, 249, 0.85) 100%) !important;
            border-radius: 1.25rem 1.25rem 0 0 !important;
            padding-left: 0.75rem !important;
            padding-right: 0.75rem !important;
            overflow: hidden !important;
            box-shadow: inset 0 1px 3px rgba(255, 255, 255, 0.8), 0 4px 16px -4px rgba(0, 0, 0, 0.04) !important;
        }

        /* Dynamic Rotating Ambient Aurora Background Animation inside Tab Bar */
        .specialist-tab-bar::before {
            content: '' !important;
            position: absolute !important;
            top: -60% !important;
            left: -20% !important;
            width: 140% !important;
            height: 220% !important;
            background: radial-gradient(circle at 20% 40%, rgba(0, 90, 245, 0.12), transparent 45%),
                        radial-gradient(circle at 75% 50%, rgba(147, 51, 234, 0.12), transparent 45%),
                        radial-gradient(circle at 45% 85%, rgba(6, 182, 212, 0.1), transparent 45%) !important;
            animation: tabAuroraShift 10s ease-in-out infinite alternate !important;
            pointer-events: none !important;
            z-index: 0 !important;
        }

        @keyframes tabAuroraShift {
            0% {
                transform: translateY(0) scale(1) rotate(0deg);
                filter: hue-rotate(0deg);
            }
            50% {
                transform: translateY(-8px) scale(1.04) rotate(1deg);
                filter: hue-rotate(25deg);
            }
            100% {
                transform: translateY(4px) scale(0.98) rotate(-1deg);
                filter: hue-rotate(50deg);
            }
        }

        /* Animated Shimmer Laser Light Beam along the bottom border of Tab Container */
        .specialist-tab-bar::after {
            content: '' !important;
            position: absolute !important;
            bottom: 0 !important;
            left: -100% !important;
            width: 50% !important;
            height: 2px !important;
            background: linear-gradient(90deg, transparent 0%, rgba(0, 90, 245, 0.9) 50%, transparent 100%) !important;
            animation: tabBorderBeam 4s linear infinite !important;
            z-index: 5 !important;
            pointer-events: none !important;
        }

        @keyframes tabBorderBeam {
            0% { left: -50%; }
            100% { left: 150%; }
        }

        /* Tab Base Properties */
        .patient-list-tab {
            position: relative !important;
            cursor: pointer !important;
            user-select: none !important;
            -webkit-tap-highlight-color: transparent !important;
            border-top-left-radius: 1rem !important;
            border-top-right-radius: 1rem !important;
            border-bottom-left-radius: 0 !important;
            border-bottom-right-radius: 0 !important;
            font-size: 0.9375rem !important;
            font-weight: 700 !important;
            padding: 0.75rem 1.375rem !important;
            transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1) !important;
            margin-bottom: -2px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 0.625rem !important;
            overflow: hidden !important;
        }

        .patient-list-tab:active {
            transform: translateY(1px) scale(0.98) !important;
        }

        /* ACTIVE TAB: Raised folder tab with dynamic background shimmer beam & active glow */
        .patient-list-tab.tab-active {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 60%, #f1f5f9 100%) !important;
            color: #005af5 !important;
            border-top: 3px solid #005af5 !important;
            border-left: 2px solid #cbd5e1 !important;
            border-right: 2px solid #cbd5e1 !important;
            border-bottom: 2px solid #ffffff !important;
            box-shadow: 0 -6px 20px -2px rgba(0, 90, 245, 0.16), 0 4px 12px rgba(0, 0, 0, 0.06) !important;
            z-index: 10 !important;
            font-weight: 800 !important;
        }

        /* Floating Shimmer Light Beam sweeping inside Active Tab Background */
        .patient-list-tab.tab-active::before {
            content: '' !important;
            position: absolute !important;
            top: 0 !important;
            left: -150% !important;
            width: 100% !important;
            height: 100% !important;
            background: linear-gradient(90deg, 
                transparent 0%, 
                rgba(255, 255, 255, 0.85) 45%, 
                rgba(0, 90, 245, 0.18) 50%, 
                rgba(255, 255, 255, 0.85) 55%, 
                transparent 100%) !important;
            transform: skewX(-25deg) !important;
            animation: activeTabShimmer 3.5s infinite ease-in-out !important;
            pointer-events: none !important;
            z-index: 1 !important;
        }

        @keyframes activeTabShimmer {
            0% { left: -150%; }
            35% { left: 150%; }
            100% { left: 150%; }
        }

        /* Pulsing Glow Indicator Bar under Active Tab */
        .patient-list-tab.tab-active .tab-active-indicator {
            display: block !important;
            position: absolute !important;
            bottom: -2px !important;
            left: 0 !important;
            right: 0 !important;
            height: 3px !important;
            background: linear-gradient(90deg, #005af5 0%, #3b82f6 50%, #6366f1 100%) !important;
            box-shadow: 0 -2px 10px rgba(0, 90, 245, 0.8) !important;
            border-radius: 3px 3px 0 0 !important;
            animation: indicatorGlowPulse 2.2s ease-in-out infinite alternate !important;
        }

        @keyframes indicatorGlowPulse {
            0% { filter: brightness(1) drop-shadow(0 0 2px rgba(0, 90, 245, 0.5)); }
            100% { filter: brightness(1.3) drop-shadow(0 0 6px rgba(59, 130, 246, 0.9)); }
        }

        .patient-list-tab.tab-active .tab-badge {
            background: rgba(0, 90, 245, 0.12) !important;
            color: #005af5 !important;
            border: 1px solid rgba(0, 90, 245, 0.25) !important;
            box-shadow: inset 0 1px 2px rgba(0, 90, 245, 0.15) !important;
        }

        /* INACTIVE TAB: Interactive radial hover background animation */
        .patient-list-tab.tab-inactive {
            background: rgba(241, 245, 249, 0.85) !important;
            color: #64748b !important;
            border-top: 2px solid #e2e8f0 !important;
            border-left: 1px solid #e2e8f0 !important;
            border-right: 1px solid #e2e8f0 !important;
            border-bottom: 2px solid #cbd5e1 !important;
            z-index: 1 !important;
            opacity: 0.9 !important;
        }

        /* Liquid radial light spotlight on inactive tab background */
        .patient-list-tab.tab-inactive::before {
            content: '' !important;
            position: absolute !important;
            top: 0 !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            background: radial-gradient(circle at center, rgba(0, 90, 245, 0.15), transparent 75%) !important;
            opacity: 0 !important;
            transition: opacity 0.3s ease !important;
            pointer-events: none !important;
        }

        .patient-list-tab.tab-inactive:hover::before {
            opacity: 1 !important;
        }

        .patient-list-tab.tab-inactive:hover {
            background: #ffffff !important;
            color: #005af5 !important;
            border-top-color: #93c5fd !important;
            border-left-color: #cbd5e1 !important;
            border-right-color: #cbd5e1 !important;
            opacity: 1 !important;
            transform: translateY(-3px) scale(1.02) !important;
            box-shadow: 0 -4px 14px rgba(0, 90, 245, 0.12) !important;
        }

        .patient-list-tab.tab-inactive .tab-badge {
            background: #ef4444 !important;
            color: #ffffff !important;
            box-shadow: 0 2px 6px rgba(239, 68, 68, 0.35) !important;
            animation: badgePulseGlow 2.5s infinite !important;
        }

        @keyframes badgePulseGlow {
            0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.6); }
            70% { box-shadow: 0 0 0 6px rgba(239, 68, 68, 0); }
            100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
        }

        .patient-list-panel {
            animation: tabContentFadeIn 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards !important;
        }

        @keyframes tabContentFadeIn {
            0% {
                opacity: 0;
                transform: translateY(10px) scale(0.995);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        /* Top Role Tabs Segmented Control Background Animation */
        .role-tab-bar-wrap {
            position: relative;
            background: linear-gradient(135deg, rgba(241, 245, 249, 0.95) 0%, rgba(226, 232, 240, 0.95) 100%);
            border: 1px solid rgba(203, 213, 225, 0.8);
            backdrop-filter: blur(12px);
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.03), 0 4px 12px rgba(0, 0, 0, 0.04);
            overflow: hidden;
        }

        .role-tab-bar-wrap::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle at 30% 50%, rgba(0, 90, 245, 0.08), transparent 50%),
                        radial-gradient(circle at 70% 50%, rgba(139, 92, 246, 0.08), transparent 50%);
            animation: tabAuroraShift 8s ease-in-out infinite alternate;
            pointer-events: none;
        }

        /* Specialist Dashboard Header - Gradient Off-White Background */
        .specialist-header {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%) !important;
            border-bottom: 1px solid rgba(203, 213, 225, 0.8) !important;
            box-shadow: 0 4px 20px -4px rgba(15, 23, 42, 0.05) !important;
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
        }
        .specialist-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, rgba(0, 90, 245, 0.08) 0%, rgba(203, 213, 225, 0.6) 50%, rgba(139, 92, 246, 0.08) 100%);
            pointer-events: none;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <!-- Decorative background blobs -->
    <div
        class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0">
    </div>
    <div
        class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0">
    </div>
    <?php
    $nav_active = 'dashboard';
    $workspace_title = 'Clinical Workspace';
    $workspace_subtitle = 'Client flow, appointments, and department actions.';
    // Pass allocation counts so the sidebar Workspace badge is correct
    $sidebar_workspace_badge = ($specialist_role_badge_count + $counsellor_notification_count);
    include __DIR__ . '/includes/specialist_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <!-- Header -->
        <header class="h-[100px] min-h-[100px] specialist-header bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-10 relative px-6 flex justify-between items-center shrink-0" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn"
                    class="md:hidden mr-2 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">
                        <?php echo htmlspecialchars($workspace_title); ?></h1>
                    <div class="flex items-center gap-2 mt-1">
                        <p class="text-[0.65rem] font-bold text-slate-400 uppercase tracking-widest">
                            <?php echo htmlspecialchars($active_role === 'Admin' ? 'Admin / Front Desk' : $active_role); ?><?php if ($is_hod): ?>
                                <span class="text-blue-600 font-black">(HOD)</span><?php endif; ?>
                        </p>
                        <?php if ($workspace_subtitle): ?>
                            <span class="text-slate-300">•</span>
                        <?php endif; ?>
                        <p class="text-xs md:text-sm text-slate-500 font-medium">
                            <?php echo htmlspecialchars($workspace_subtitle); ?></p>

                        <?php
                        $hod_count = count(array_filter($user_departments, function ($d) {
                            return $d['is_hod'];
                        }));
                        if ($is_hod && $hod_count > 1): ?>
                            <form method="get" action="specialist_dashboard.php" class="flex items-center gap-1.5 ml-2">
                                <span class="text-[10px] font-bold text-slate-400 uppercase">Queue:</span>
                                <select name="active_hod_dept_id" onchange="this.form.submit()"
                                    class="text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-100 rounded px-1.5 py-0.5 focus:outline-none cursor-pointer hover:bg-blue-100 transition">
                                    <?php foreach ($user_departments as $ud):
                                        if (!$ud['is_hod'])
                                            continue; ?>
                                        <option value="<?php echo $ud['id']; ?>" <?php echo ($ud['id'] === $hod_department_id) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($ud['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-3 ml-auto">
                <?php if ($is_biomech_specialist): ?>
                    <a href="biomech_benchmark_library.php"
                        class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-white/80 border border-slate-200 text-slate-600 hover:text-[#005af5] hover:border-blue-200 hover:bg-white transition shadow-sm"
                        title="Benchmark Library" aria-label="Benchmark Library">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5S19.832 5.477 21 6.253v13C19.832 18.477 18.246 18 16.5 18s-3.332.477-4.5 1.253" />
                        </svg>
                        <span class="hidden lg:inline text-xs font-black">Benchmarks</span>
                    </a>
                <?php endif; ?>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <!-- Tab bar (segmented pill control) -->
        <?php
        $role_tab_active_class = 'bg-white text-slate-900 shadow-sm';
        $role_tab_inactive_class = 'text-slate-500 hover:text-slate-800';
        ?>
            <div class="px-6 pt-4 pb-0">
                <div class="role-tab-bar-wrap inline-flex items-center gap-1 p-1 rounded-2xl">
                    <button type="button" id="tabSpecialist"
                        class="role-tab relative inline-flex items-center gap-2 px-5 py-2 rounded-xl text-sm font-semibold transition <?php echo $initial_workspace_role === 'specialist' ? $role_tab_active_class : $role_tab_inactive_class; ?>"
                        data-role="specialist">
                        <span>Specialist</span>
                        <?php if ($specialist_role_badge_count > 0): ?>
                            <span id="badge-tab-specialist" class="glass-badge">🔴
                                <?php echo min($specialist_role_badge_count, 99); ?></span>
                        <?php else: ?>
                            <span id="badge-tab-specialist" class="glass-badge hidden">🔴 0</span>
                        <?php endif; ?>
                    </button>
                    <button type="button" id="tabMentor"
                        class="role-tab inline-flex items-center px-5 py-2 rounded-xl text-sm font-semibold transition text-slate-500 hover:text-slate-800"
                        data-role="mentor">Mentor</button>
                    <button type="button" id="tabCounsellor"
                        class="role-tab relative inline-flex items-center gap-2 px-5 py-2 rounded-xl text-sm font-semibold transition <?php echo $initial_workspace_role === 'counsellor' ? $role_tab_active_class : $role_tab_inactive_class; ?>"
                        data-role="counsellor">
                        <span>Counsellor</span>
                        <?php if ($counsellor_notification_count > 0): ?>
                            <span id="badge-tab-counsellor" class="glass-badge">🔴
                                <?php echo min($counsellor_notification_count, 99); ?></span>
                        <?php else: ?>
                            <span id="badge-tab-counsellor" class="glass-badge hidden">🔴 0</span>
                        <?php endif; ?>
                    </button>
                </div>
            </div>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
                <!-- Tab 1: Specialist (default) -->
                <div id="content-specialist"
                    class="role-content<?php echo $initial_workspace_role === 'specialist' ? '' : ' hidden'; ?>">
                    <input type="hidden" id="specialistQueueAckSig"
                        value="<?php echo htmlspecialchars($specialist_today_queue_sig, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" id="specialistQueueAckCnt" value="<?php echo (int) $allotted_count; ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                        <a href="specialist_attendance.php"
                            class="block p-4 bg-[#005af5]/10 border border-[#005af5]/50 rounded-xl text-[#005af5] hover:bg-blue-50 transition">
                            <span class="font-medium">📋 My Attendance</span>
                            <span class="block text-sm text-slate-600 mt-1 font-normal">Mark In Office / Out of Office and end of day.</span>
                        </a>
                        <a href="specialist_book_appointment.php"
                            class="block p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 hover:bg-emerald-100 transition">
                            <span class="font-medium">📆 Book appointment</span>
                            <span class="block text-sm text-emerald-700/90 mt-1 font-normal">Book on your calendar for any registered person (not interns), including future dates.</span>
                        </a>
                    </div>
                    <div class="kpi-grid grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                        <div
                            class="kpi-card bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
                            <div>
                                <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Today's Queue</p>
                                <p class="text-3xl font-extrabold text-[#0a192f] mt-1"><?php echo $allotted_count; ?></p>
                            </div>
                            <div
                                class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-400 text-2xl">
                                ⏳</div>
                        </div>
                        <div
                            class="kpi-card bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
                            <div>
                                <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Completed Sessions
                                </p>
                                <p class="text-3xl font-extrabold text-[#0a192f] mt-1"><?php echo $completed_count; ?></p>
                            </div>
                            <div
                                class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-[#005af5] text-2xl">
                                ✅</div>
                        </div>
                        <button type="button" id="appointmentsKpiCard"
                            class="kpi-card bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between w-full cursor-pointer text-left hover:shadow-md transition">
                            <div>
                                <p
                                    class="text-slate-500 text-sm font-semibold uppercase tracking-wider flex items-center gap-2">
                                    Upcoming Appointments
                                    <?php if ($appointments_kpi_count > 0): ?>
                                        <span class="glass-badge scale-90 origin-left">🔴
                                            <?php echo min($appointments_kpi_count, 99); ?></span>
                                    <?php endif; ?>
                                </p>
                                <p class="text-3xl font-extrabold text-[#0a192f] mt-1">
                                    <?php echo $appointments_kpi_count; ?>
                                </p>
                            </div>
                            <div
                                class="w-12 h-12 rounded-full bg-sky-500/20 flex items-center justify-center text-sky-500 text-2xl">
                                📅</div>
                        </button>
                    </div>
                    <div class="specialist-tab-bar flex flex-wrap items-end gap-2 border-b-2 border-slate-200/80 mb-6 relative pt-2">
                        <button type="button" id="patientTabAllotted"
                            class="patient-list-tab tab-active flex-1 sm:flex-none px-6 py-3 rounded-t-2xl font-black text-sm flex items-center justify-center gap-2.5 transition-all duration-300 relative z-10"
                            data-list="allotted">
                            <span class="text-base">👥</span>
                            <span>My Clients</span>
                            <span id="badge-subtab-allotted"
                                class="tab-badge text-xs font-black px-2.5 py-0.5 rounded-full transition-all<?php echo $specialist_role_badge_count > 0 ? '' : ' hidden'; ?>">🔴
                                <?php echo min($specialist_role_badge_count, 99); ?></span>
                            <div class="tab-active-indicator"></div>
                        </button>
                        <button type="button" id="patientTabReports"
                            class="patient-list-tab tab-inactive flex-1 sm:flex-none px-6 py-3 rounded-t-2xl font-bold text-sm flex items-center justify-center gap-2.5 transition-all duration-300 relative z-10"
                            data-list="reports">
                            <span class="text-base">📊</span>
                            <span>My Reports</span>
                            <span id="badge-subtab-reports"
                                class="tab-badge text-xs font-black px-2.5 py-0.5 rounded-full transition-all<?php echo !empty($my_reports_list) ? '' : ' hidden'; ?>">🔴
                                <?php echo min(count($my_reports_list), 99); ?></span>
                            <div class="tab-active-indicator hidden"></div>
                        </button>
                        <?php if ($can_people_dept): ?>
                            <button type="button" id="patientTabDept"
                                class="patient-list-tab tab-inactive flex-1 sm:flex-none px-6 py-3 rounded-t-2xl font-bold text-sm flex items-center justify-center gap-2.5 transition-all duration-300 relative z-10"
                                data-list="dept">
                                <span class="text-base">🏥</span>
                                <span>Dept Queue</span>
                                <span id="badge-subtab-dept"
                                    class="tab-badge text-xs font-black px-2.5 py-0.5 rounded-full transition-all<?php echo $dept_allocated_count > 0 ? '' : ' hidden'; ?>">🔴
                                    <?php echo min($dept_allocated_count, 99); ?></span>
                                <div class="tab-active-indicator hidden"></div>
                            </button>
                        <?php endif; ?>
                        <?php if ($can_appt_requests): ?>
                            <button type="button" id="patientTabApptRequests"
                                class="patient-list-tab tab-inactive flex-1 sm:flex-none px-6 py-3 rounded-t-2xl font-bold text-sm flex items-center justify-center gap-2.5 transition-all duration-300 relative z-10"
                                data-list="appt_requests">
                                <span class="text-base">📅</span>
                                <span>Appointments</span>
                                <span id="badge-subtab-appt"
                                    class="tab-badge text-xs font-black px-2.5 py-0.5 rounded-full transition-all<?php echo $appointment_requests_count > 0 ? '' : ' hidden'; ?>">🔴
                                    <?php echo min($appointment_requests_count, 99); ?></span>
                                <div class="tab-active-indicator hidden"></div>
                            </button>
                        <?php endif; ?>
                    </div>
                    <div id="patientListAllotted" class="patient-list-panel">
                        <!-- Today's Queue Section -->
                        <div
                            class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden mb-8">
                            <div class="p-6 border-b border-white/50 bg-gradient-to-r from-blue-50/50 to-transparent">
                                <h2 class="text-lg font-bold text-[#0a192f] flex items-center gap-2">
                                    📅 Today's Queue
                                    <span
                                        class="bg-blue-100 text-blue-700 text-[10px] px-2 py-0.5 rounded-full"><?php echo count($today_queue_list); ?>
                                        sessions</span>
                                </h2>
                                <p class="text-slate-500 text-sm mt-1">Your primary focus for today. High-priority clients
                                    scheduled within current hours.</p>
                            </div>
                            <div class="overflow-x-auto custom-scrollbar">
                                <table class="w-full text-left border-collapse responsive-table">
                                    <thead>
                                        <tr
                                            class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                            <th class="p-4 font-medium">Client</th>
                                            <th class="p-4 font-medium">Dept</th>
                                            <th class="p-4 font-medium">Sport / Purpose</th>
                                            <th class="p-4 font-medium">Assigned To</th>
                                            <th class="p-4 font-medium">Session time</th>
                                            <th class="p-4 font-medium text-right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-white/50 text-sm">
                                        <?php
                                        if (!empty($today_queue_list)) {
                                            foreach ($today_queue_list as $item) {
                                                render_specialist_patient_row($item, $conn, $staff_id, $specialist_dept_name_raw, $user_department_id_for_tabs, true);
                                            }
                                        } else {
                                            echo "<tr><td colspan='5' class='p-8 text-center text-slate-500'>No sessions scheduled for today.</td></tr>";
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Upcoming & Past Sessions Section (Secondary) -->
                        <div
                            class="bg-white/60 backdrop-blur-xl shadow-sm border border-white/40 rounded-2xl overflow-hidden opacity-90 hover:opacity-100 transition-opacity">
                            <div class="p-6 flex justify-between items-center bg-slate-50/30 border-b border-white/40">
                                <h2 class="text-lg font-bold text-slate-700 flex items-center gap-2">
                                    ⏳ Upcoming & Past Sessions
                                    <span
                                        class="bg-slate-200 text-slate-600 text-[10px] px-2 py-0.5 rounded-full"><?php echo count($other_sessions_list); ?>
                                        total</span>
                                </h2>
                            </div>
                            <div class="overflow-x-auto custom-scrollbar">
                                <table class="w-full text-left border-collapse border-t border-white/50 responsive-table">
                                    <thead>
                                        <tr class="bg-slate-50/50 text-slate-400 text-[10px] uppercase tracking-wider">
                                            <th class="p-4 font-medium">Client</th>
                                            <th class="p-4 font-medium">Dept</th>
                                            <th class="p-4 font-medium">Sport / Purpose</th>
                                            <th class="p-4 font-medium">Assigned To</th>
                                            <th class="p-4 font-medium">Session time</th>
                                            <th class="p-4 font-medium text-right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-white/40 text-xs">
                                        <?php
                                        if (!empty($other_sessions_list)) {
                                            foreach ($other_sessions_list as $item) {
                                                render_specialist_patient_row($item, $conn, $staff_id, $specialist_dept_name_raw, $user_department_id_for_tabs, false);
                                            }
                                        } else {
                                            echo "<tr><td colspan='5' class='p-8 text-center text-slate-400'>No past or future sessions found.</td></tr>";
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div id="patientListReports" class="patient-list-panel hidden">
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden mb-8">
                            <div class="p-6 border-b border-white/50 bg-gradient-to-r from-emerald-50/50 to-transparent">
                                <h2 class="text-lg font-bold text-[#0a192f] flex items-center gap-2">📄 My Reports</h2>
                                <p class="text-slate-500 text-sm mt-1">
                                    Shows the latest filled report per client that you have completed, even if the client is now allotted to another department/specialist.
                                </p>
                            </div>
                            <div class="overflow-x-auto custom-scrollbar">
                                <table class="w-full text-left border-collapse responsive-table">
                                    <thead>
                                        <tr class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                            <th class="p-4 font-medium">Client</th>
                                            <th class="p-4 font-medium">Department</th>
                                            <th class="p-4 font-medium">Sport / Purpose</th>
                                            <th class="p-4 font-medium">Report date</th>
                                            <th class="p-4 font-medium text-right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-white/50 text-sm">
                                        <?php if (!empty($my_reports_list)): ?>
                                            <?php foreach ($my_reports_list as $rr): ?>
                                                <?php
                                                $purpose = (string)($rr['visit_purpose'] ?? '');
                                                if (!empty($rr['sport_type'])) {
                                                    $purpose = (string)$rr['sport_type'] . ' – ' . $purpose;
                                                }
                                                $still_mine = ((int)($rr['current_allotted_staff_id'] ?? 0) === (int)$staff_id);
                                                ?>
                                                <tr class="hover:bg-white/80 transition">
                                                    <td class="p-4 font-bold text-[#0a192f]" data-label="Client">
                                                        <?php echo htmlspecialchars((string)$rr['full_name']); ?>
                                                        <?php if (!$still_mine): ?>
                                                            <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-bold border border-amber-200 uppercase">Re-allotted</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="p-4 text-slate-600" data-label="Department"><?php echo htmlspecialchars((string)$rr['dept_label']); ?></td>
                                                    <td class="p-4 text-slate-600" data-label="Purpose"><?php echo htmlspecialchars($purpose); ?></td>
                                                    <td class="p-4 text-slate-600" data-label="Date"><?php echo htmlspecialchars((string)$rr['created_at']); ?></td>
                                                    <td class="p-4 text-right" data-label="Action">
                                                        <?php if (!empty($rr['view_url'])): ?>
                                                            <a href="<?php echo htmlspecialchars((string)$rr['view_url'], ENT_QUOTES, 'UTF-8'); ?>"
                                                                class="inline-block bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-2 rounded border border-emerald-600 text-xs transition font-semibold">View Report</a>
                                                        <?php else: ?>
                                                            <span class="inline-block bg-slate-100 text-slate-400 px-3 py-2 rounded border border-slate-200 text-xs font-semibold cursor-not-allowed">No Report</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="5" class="p-8 text-center text-slate-500">No completed reports found under your account yet.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php if ($can_people_dept): ?>
                        <div id="patientListDept" class="patient-list-panel hidden">
                            <?php if ($can_people_dept): ?>
                                <div
                                    class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                                    <div class="p-6 border-b border-white/50">
                                        <h2 class="text-lg font-bold text-[#0a192f]">Clients Allocated to the Department</h2>
                                        <p class="text-slate-500 text-sm mt-1">Clients sent to
                                            <?php echo $hod_department_name !== '' ? htmlspecialchars($hod_department_name) : 'your department'; ?>
                                            by Front desk (after payment). Specialist dropdown is based on this row's
                                            <strong>Session time</strong>: all specialists in this department are shown by default,
                                            except those already booked in that slot or on leave. Click Assign to confirm specialist
                                            assignment.
                                        </p>
                                    </div>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left border-collapse responsive-table">
                                            <thead>
                                                <tr
                                                    class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                                    <th class="p-4 font-medium">Name</th>
                                                    <th class="p-4 font-medium">Sport / Purpose</th>
                                                    <th class="p-4 font-medium">Session time</th>
                                                    <th class="p-4 font-medium">Contact</th>
                                                    <th class="p-4 font-medium">Specialist</th>
                                                    <th class="p-4 font-medium text-right">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-white/50 text-sm">
                                                <?php
                                                if (!empty($dept_allocated_list)) {
                                                    foreach ($dept_allocated_list as $row) {
                                                        $purpose = $row['visit_purpose'] ?? '';
                                                        if (!empty($row['sport_type']))
                                                            $purpose = $row['sport_type'] . ' – ' . $purpose;
                                                        $rid = (int) $row['id'];
                                                        $row_date = trim((string) ($row['appointment_date'] ?? ''));
                                                        $row_time_raw = trim((string) ($row['appointment_time'] ?? ''));
                                                        $row_time = $row_time_raw;
                                                        if (preg_match('/^(\d{1,2}):(\d{2})/', $row_time_raw, $tm)) {
                                                            $row_time = sprintf('%02d:%02d:00', (int) $tm[1], (int) $tm[2]);
                                                        }

                                                        $dept_staff_id = (int) ($row['allotted_staff_id'] ?? 0);
                                                        $row_assigned_dept_id = (int) ($row['allotted_department_id'] ?? 0);
                                                        // Resolve department dynamically, prioritizing appointments for the session date
                                                        [$resolved_p_dept_id, $resolved_p_dept_name] = dept_session_resolve_department($conn, $rid, $dept_staff_id, 0, $row_date, (int)($row['allotted_department_id'] ?? 0));
                                                        $p_dept_id = $resolved_p_dept_id;
                                                        $p_dept_name = $resolved_p_dept_name;

                                                        $dept_report_name_lc = strtolower(trim((string) $p_dept_name));

                                                        $view_report_url = specialist_dashboard_latest_report_url($conn, $rid, $dept_report_name_lc, (int) $staff_id);

                                                        echo "<tr class='hover:bg-white/80 transition' data-reg-id='" . $rid . "' data-session-date='" . htmlspecialchars($row_date, ENT_QUOTES) . "' data-session-time='" . htmlspecialchars($row_time, ENT_QUOTES) . "'>";
                                                        echo "<td class='p-4 font-bold text-[#0a192f]' data-label='Client'>" . htmlspecialchars($row['full_name']) . "</td>";
                                                        echo "<td class='p-4 text-slate-600' data-label='Purpose'>" . htmlspecialchars($purpose) . "</td>";
                                                        echo "<td class='p-4 text-slate-600' data-label='Time'><span class='bg-slate-50 px-2 py-1 rounded text-xs font-medium dept-session-time'>" . specialist_dashboard_session_time_label($row) . "</span></td>";
                                                        echo "<td class='p-4 text-slate-500' data-label='Contact'>" . htmlspecialchars($row['phone'] ?? '—') . "</td>";
                                                        echo "<td class='p-4 text-slate-600' data-label='Specialist'>";
                                                        if (!empty($row['allotted_staff_id']) && !empty($row['assigned_specialist_name'])) {
                                                            echo "<span class='inline-flex items-center gap-1.5 px-2 py-1 rounded bg-blue-50 text-blue-700 text-[10px] font-bold border border-blue-100 uppercase tracking-tighter'>" . htmlspecialchars($row['assigned_specialist_name']) . "</span>";
                                                        } else {
                                                            $row_dept_name_inner = trim((string) ($row['department'] ?? ''));
                                                            if ($row_dept_name_inner === '')
                                                                $row_dept_name_inner = trim((string) $hod_department_name);
                                                            echo "<button type='button' class='assign-patient-btn text-blue-500 hover:text-blue-700 italic cursor-pointer font-medium' data-reg-id='" . $rid . "' data-name='" . htmlspecialchars($row['full_name'], ENT_QUOTES) . "' data-department='" . htmlspecialchars($row_dept_name_inner, ENT_QUOTES) . "' data-department-id='" . (int) $hod_department_id . "'>Unassigned</button>";
                                                        }
                                                        echo "</td>";
                                                        echo "<td class='p-4 text-right'>";
                                                        echo "<div class='flex flex-col sm:flex-row gap-2 justify-end'>";
                                                        if ($view_report_url !== '') {
                                                            echo "<a href='" . htmlspecialchars($view_report_url, ENT_QUOTES, 'UTF-8') . "' class='inline-block bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-2 rounded border border-emerald-600 text-xs transition font-semibold'>View Report</a>";
                                                        } else {
                                                            echo "<span class='inline-block bg-slate-100 text-slate-400 px-3 py-2 rounded border border-slate-200 text-xs font-semibold cursor-not-allowed'>No Report</span>";
                                                        }
                                                        $row_dept_name = trim((string) ($row['department'] ?? ''));
                                                        if ($row_dept_name === '') {
                                                            $row_dept_name = trim((string) $hod_department_name);
                                                        }
                                                        $btn_text = (!empty($row['allotted_staff_id'])) ? 'Reassign' : 'Assign';
                                                        echo "<button type='button' class='assign-patient-btn bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition font-semibold' data-reg-id='" . $rid . "' data-name='" . htmlspecialchars($row['full_name'], ENT_QUOTES) . "' data-department='" . htmlspecialchars($row_dept_name, ENT_QUOTES) . "' data-department-id='" . (int) $hod_department_id . "'>" . $btn_text . "</button>";
                                                        echo "</div>";
                                                        echo "</td>";
                                                        echo "</tr>";
                                                    }
                                                } else {
                                                    echo "<tr><td colspan='6' class='p-8 text-center text-slate-500'>No clients allocated to the department. Front desk sends athletes here after payment using &quot;Send to Department&quot; on the dashboard.</td></tr>";
                                                }
                                                ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <?php
                            else: ?>
                                <div
                                    class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                                    <div class="p-8 text-center text-slate-500">You do not have permission to view this section.
                                        Contact your administrator for access.</div>
                                </div>
                                <?php
                            endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($can_appt_requests): ?>
                        <div id="patientListApptRequests" class="patient-list-panel hidden">
                            <div
                                class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                                <div class="p-6 border-b border-white/50">
                                    <h2 class="text-lg font-bold text-[#0a192f]">Booked Appointments</h2>
                                    <p class="text-slate-500 text-sm mt-1">Athletes have requested appointments.
                                        <?php if ($is_hod): ?>Assign each request below.<?php else: ?>Only your HOD can assign
                                            these requests.<?php endif; ?>
                                    </p>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left border-collapse responsive-table">
                                        <thead>
                                            <tr
                                                class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                                <th class="p-4 font-medium">Athlete</th>
                                                <th class="p-4 font-medium">Department</th>
                                                <th class="p-4 font-medium">Contact</th>
                                                <th class="p-4 font-medium">Requested date</th>
                                                <th class="p-4 font-medium">Time slot</th>
                                                <?php if ($is_hod): ?>
                                                    <th class="p-4 font-medium">Assign to Specialist</th>
                                                    <th class="p-4 font-medium text-right">Action</th>
                                                <?php endif; ?>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-white/50 text-sm">
                                            <?php
                                            if (!empty($appointment_requests_list)) {
                                                foreach ($appointment_requests_list as $ar) {
                                                    $req_id = (int) $ar['request_id'];
                                                    $slot_start = $ar['slot_start_time'];
                                                    $slot_end = $ar['slot_end_time'];
                                                    if (is_string($slot_start) && strlen($slot_start) > 5)
                                                        $slot_start = substr($slot_start, 0, 5);
                                                    if (is_string($slot_end) && strlen($slot_end) > 5)
                                                        $slot_end = substr($slot_end, 0, 5);
                                                    $slot_label = $slot_start . ' – ' . $slot_end;
                                                    echo "<tr class='hover:bg-white/80 transition' data-request-id='" . $req_id . "'>";
                                                    echo "<td class='p-4 font-bold text-[#0a192f]' data-label='Athlete'>" . htmlspecialchars($ar['full_name']) . "</td>";
                                                    echo "<td class='p-4 text-xs font-medium text-slate-500' data-label='Department'>" . htmlspecialchars($ar['department_name'] ?? '—') . "</td>";
                                                    echo "<td class='p-4 text-slate-500' data-label='Contact'>" . htmlspecialchars($ar['phone'] ?? $ar['email'] ?? '—') . "</td>";
                                                    echo "<td class='p-4 text-slate-600' data-label='Requested Date'>" . htmlspecialchars($ar['requested_date']) . "</td>";
                                                    echo "<td class='p-4 text-slate-600' data-label='Time Slot'>" . htmlspecialchars($slot_label) . "</td>";
                                                    if ($is_hod) {
                                                        $is_assignable = in_array(strtolower(trim((string) ($ar['status'] ?? ''))), ['pending', 'auto_assigned'], true);
                                                        echo "<td class='p-4' data-label='Specialist'>";
                                                        if ($is_assignable) {
                                                            echo "<select class='assign-request-specialist-select w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f] text-sm' data-request-id='" . $req_id . "'>";
                                                            echo "<option value=''>— Select specialist —</option>";
                                                            foreach ($hod_department_specialists as $spec) {
                                                                echo "<option value='" . (int) $spec['staff_id'] . "'>" . htmlspecialchars($spec['full_name']) . "</option>";
                                                            }
                                                            echo "</select>";
                                                        } else {
                                                            $assigned_name = 'Specialist';
                                                            foreach ($hod_department_specialists as $spec) {
                                                                if ((int) $spec['staff_id'] === (int) ($ar['assigned_staff_id'] ?? 0)) {
                                                                    $assigned_name = $spec['full_name'];
                                                                    break;
                                                                }
                                                            }
                                                            if ($assigned_name === 'Specialist' && !empty($ar['assigned_staff_id'])) {
                                                                $ssq = $conn->prepare('SELECT full_name FROM staff WHERE staff_id=? LIMIT 1');
                                                                if ($ssq) {
                                                                    $ssq->bind_param('i', $ar['assigned_staff_id']);
                                                                    $ssq->execute();
                                                                    $ssr = $ssq->get_result()->fetch_assoc();
                                                                    $ssq->close();
                                                                    if ($ssr) {
                                                                        $assigned_name = $ssr['full_name'];
                                                                    }
                                                                }
                                                            }
                                                            echo "<span class='text-emerald-700 font-semibold bg-emerald-50 px-3 py-1 rounded border border-emerald-100 text-xs'>" . ($ar['status'] === 'assigned' ? "Assigned to " : "Booked directly to ") . htmlspecialchars($assigned_name) . "</span>";
                                                        }
                                                        echo "</td>";

                                                        echo "<td class='p-4 text-right'>";
                                                        if ($is_assignable) {
                                                            echo "<button type='button' class='assign-request-btn w-full sm:w-auto bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition' data-request-id='" . $req_id . "' data-name='" . htmlspecialchars($ar['full_name'], ENT_QUOTES) . "'>Assign</button>";
                                                        } else {
                                                            echo "<span class='text-slate-400 text-[10px] font-bold uppercase tracking-wider'>" . ($ar['status'] === 'assigned' ? 'Assigned' : 'Auto-assigned') . "</span>";
                                                        }
                                                        echo "</td>";
                                                    }
                                                    echo "</tr>";
                                                }
                                            } else {
                                                echo "<tr><td colspan='" . ($is_hod ? '6' : '4') . "' class='p-8 text-center text-slate-500'>No pending Booked Appointments. Athletes will appear here when they book from their dashboard.</td></tr>";
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- HOD: Assign client modal (date + time slot) -->
                <div id="assignPatientModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
                    <div class="flex min-h-full items-center justify-center p-4">
                        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity"
                            id="assignModalBackdrop"></div>
                        <div
                            class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl max-w-md w-full p-6">
                            <h3 class="text-lg font-bold text-[#0a192f] mb-4">Assign client to specialist</h3>
                            <p id="assignModalPatientName" class="text-slate-500 text-sm mb-4"></p>
                            <p id="assignModalSpecialistName" class="text-[#005af5] font-medium mb-4"></p>
                            <input type="hidden" id="assignModalRegId" value="">
                            <input type="hidden" id="assignModalStaffId" value="">
                            <input type="hidden" id="assignModalDeptId" value="<?php echo (int) $hod_department_id; ?>">
                            <input type="hidden" id="assignModalDeptName"
                                value="<?php echo htmlspecialchars($hod_department_name ?? '', ENT_QUOTES); ?>">
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-slate-500 text-sm mb-1">Date</label>
                                    <input type="date" id="assignModalDate"
                                        class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg"
                                        min="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div id="assignModalSlotWrap" class="hidden">
                                    <label class="block text-slate-500 text-sm mb-1">Time slot</label>
                                    <div id="assignModalSlotGrid"
                                        class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-48 overflow-y-auto rounded-lg border border-slate-300 p-3 bg-slate-50/50 backdrop-blur-sm shadow-inner">
                                    </div>
                                    <input type="hidden" id="assignModalSlotValue" value="">
                                    <p id="assignModalSlotHint" class="text-slate-500 text-xs mt-1"></p>
                                    <label class="mt-2 flex items-start gap-2 text-xs text-slate-600 cursor-pointer">
                                        <input type="checkbox" id="assignModalOverrideDeadline"
                                            class="mt-0.5 rounded border-slate-300">
                                        <span><strong>Unlock same-day cutoff</strong> — show slots after 8:19 AM for a 9:00
                                            AM session (41 min rule; matches Central Scheduler). Physiotherapy uses
                                            <strong>5 min</strong> between offered slots; other departments <strong>10
                                                min</strong>. Use only when necessary.</span>
                                    </label>
                                </div>
                                <div id="assignModalSpecialistWrap" class="hidden">
                                    <label class="block text-slate-500 text-sm mb-1">Specialist (in office &amp; free for
                                        this slot)</label>
                                    <select id="assignModalSpecialistSelect"
                                        class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg">
                                        <option value="">Select slot first</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mt-6 flex justify-end gap-3">
                                <button type="button" id="assignModalCancel"
                                    class="px-4 py-2 bg-gray-600 hover:bg-gray-500 text-white rounded-lg transition">Cancel</button>
                                <button type="button" id="assignModalConfirm"
                                    class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg font-medium transition disabled:opacity-50"
                                    disabled>Confirm Assign</button>
                            </div>
                        </div>
                    </div>
                </div>


                <!-- Premium Assignment Modal -->
                <div id="confirmDeptAssignModal" class="fixed inset-0 z-[100] hidden overflow-y-auto" aria-hidden="true">
                    <div class="flex min-h-screen items-center justify-center p-4">
                        <div class="fixed inset-0 bg-[#0a192f]/40 backdrop-blur-md transition-opacity"
                            id="confirmDeptAssignBackdrop"></div>

                        <div
                            class="relative bg-white/95 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-2xl max-w-md w-full overflow-hidden transform transition-all">
                            <div class="p-8">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-2xl font-black text-[#0a192f] tracking-tight">Assign Specialist</h3>
                                    <div
                                        class="w-10 h-10 rounded-full bg-blue-50 flex items-center justify-center text-blue-600">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                                        </svg>
                                    </div>
                                </div>

                                <input type="hidden" id="confirmDeptAssignRegId" value="">
                                <input type="hidden" id="confirmDeptAssignStaffId" value="">

                                <div class="space-y-6">
                                    <div class="bg-slate-50/50 p-4 rounded-2xl border border-slate-100">
                                        <p class="text-[10px] uppercase font-bold text-slate-400 tracking-widest mb-1">
                                            Client Name</p>
                                        <p id="confirmDeptAssignPatient" class="text-lg font-bold text-[#0a192f]">—</p>
                                    </div>

                                    <div>
                                        <label
                                            class="block text-[10px] uppercase font-bold text-slate-400 tracking-widest mb-2 px-1">Choose
                                            Specialist</label>
                                        <div class="relative">
                                            <select id="confirmDeptAssignSpecialistSelect"
                                                class="w-full bg-white border-2 border-slate-100 rounded-2xl px-5 py-4 text-[#0a192f] font-bold text-base appearance-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 transition-all outline-none shadow-sm">
                                                <option value="">— Loading Specialists… —</option>
                                            </select>
                                            <div
                                                class="absolute right-5 top-1/2 -translate-y-1/2 pointer-events-none text-slate-400">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20"
                                                    fill="currentColor">
                                                    <path fill-rule="evenodd"
                                                        d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                        clip-rule="evenodd" />
                                                </svg>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-10 flex flex-col gap-3">
                                    <button type="button" id="confirmDeptAssignBtn"
                                        class="w-full py-4 bg-[#005af5] hover:bg-blue-700 text-white rounded-2xl font-black text-sm tracking-wide transition-all shadow-lg shadow-blue-500/20 disabled:opacity-50 disabled:shadow-none hover:-translate-y-0.5 active:translate-y-0">
                                        Confirm Assignment
                                    </button>
                                    <button type="button" id="confirmDeptAssignCancel"
                                        class="w-full py-4 bg-transparent hover:bg-slate-50 text-slate-500 rounded-2xl font-bold text-sm transition-all">
                                        Maybe later
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab 2: Mentor — no content; clicking the tab navigates directly to specialist_interns.php -->

                <!-- Tab 3: Counsellor -->
                <div id="content-counsellor"
                    class="role-content<?php echo $initial_workspace_role === 'counsellor' ? '' : ' hidden'; ?>">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl">
                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Pending Counselling</p>
                            <p class="text-3xl font-extrabold text-[#0a192f] mt-1">
                                <?php echo (int) $counsellor_pending_count; ?>
                            </p>
                        </div>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl">
                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Completed</p>
                            <p class="text-3xl font-extrabold text-[#0a192f] mt-1">
                                <?php echo (int) $counsellor_completed_count; ?>
                            </p>
                        </div>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl">
                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Assigned</p>
                            <p class="text-3xl font-extrabold text-[#0a192f] mt-1"><?php echo (int) $counsellor_count; ?>
                            </p>
                        </div>
                    </div>
                    <div class="mb-6 p-4 bg-[#005af5]/10 border border-[#005af5]/50 rounded-xl text-indigo-900 shadow-sm">
                        <span class="font-bold text-[#005af5]">💬 Counsellor view</span> — When Front Desk assigns a case to
                        you via &quot;Assign to Counsellor&quot;, it appears here. Review the case and use <strong>View
                            Profile &amp; Counsel</strong> to open the profile and counselling form, add notes, and mark the
                        session as Completed when done.
                    </div>
                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                        <div class="p-6 border-b border-white/50">
                            <h2 class="text-lg font-bold text-[#0a192f]">Assigned for Counselling</h2>
                            <p class="text-slate-500 text-sm mt-1">Cases assigned from the Front Desk. Pending cases appear
                                first, followed by completed sessions.</p>
                            <div class="mt-4">
                                <input type="text" id="counsellor-search"
                                    placeholder="Search by name, category, contact, or status..."
                                    class="w-full md:w-96 bg-slate-50 border border-slate-300 text-[#0a192f] placeholder:text-slate-400 px-3 py-2 rounded-lg text-sm outline-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]">
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr
                                        class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                        <th class="p-4 font-medium">Name</th>
                                        <th class="p-4 font-medium">Category</th>
                                        <th class="p-4 font-medium">Contact</th>
                                        <th class="p-4 font-medium">Status</th>
                                        <th class="p-4 font-medium text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/50 text-sm">
                                    <?php
                                    if (!empty($counsellor_list)) {
                                        foreach ($counsellor_list as $row) {
                                            $cat = ucwords(str_replace('_', ' ', trim($row['category'] ?? '')));
                                            $c_status = strtolower(trim((string) ($row['counselling_status'] ?? '')));
                                            $cc_flag = !empty($row['counselling_completed']);
                                            $is_done = ($c_status === 'completed') || $cc_flag;
                                            echo "<tr class='hover:bg-white/80 transition counsellor-row'>";
                                            echo "<td class='p-4 font-medium text-[#0a192f] counsellor-name'>" . htmlspecialchars($row['full_name']) . "</td>";
                                            echo "<td class='p-4 text-slate-500 counsellor-category'>" . htmlspecialchars($cat) . "</td>";
                                            echo "<td class='p-4 text-slate-500 counsellor-contact'>" . htmlspecialchars($row['phone'] ?? '—') . "</td>";
                                            echo "<td class='p-4'>";
                                            if ($is_done) {
                                                echo "<span class='text-green-600 font-semibold counsellor-status'>Completed</span>";
                                            } else {
                                                echo "<span class='text-[#005af5] counsellor-status'>Pending</span>";
                                            }
                                            echo "</td>";
                                            echo "<td class='p-4 text-right'>";
                                            if ($is_done) {
                                                echo "<a href='view_profile.php?id=" . (int) $row['id'] . "&show_counselling_notes=1' class='inline-block bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-2 rounded border border-emerald-600 text-xs font-semibold transition'>View Counselling Notes</a>";
                                            } else {
                                                echo "<a href='view_profile.php?id=" . (int) $row['id'] . "' class='inline-block bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition'>View Profile &amp; Counsel</a>";
                                            }
                                            echo "</td></tr>";
                                        }
                                    } else {
                                        $msg = 'No athletes assigned to you for counselling.';
                                        if (!$has_counsellor_col) {
                                            $msg .= ' Ask an admin to enable counselling assignment for athlete registrations.';
                                        } elseif ($staff_id === null) {
                                            $msg .= ' Your login is not linked to a staff profile. Ask an admin to link your account in <strong>Manage Staff</strong> (Link to login) so assigned athletes appear here.';
                                        }
                                        echo "<tr><td colspan='5' class='p-8 text-center text-slate-500'>" . $msg . "</td></tr>";
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
        </div>
    </main>

    <!-- Counselling Form Modal (placeholder – form coming soon) -->
    <div id="counselModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" id="counselModalBackdrop">
            </div>
            <div
                class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-hidden">
                <div class="p-6 border-b border-white/50 flex justify-between items-center">
                    <h3 class="text-lg font-bold">Counselling Form — <span id="counselModalName"></span></h3>
                    <button type="button" id="counselModalClose"
                        class="text-slate-500 hover:text-white p-1 rounded">✕</button>
                </div>
                <form id="counsellingForm" class="p-6 overflow-y-auto max-h-[60vh]">
                    <input type="hidden" name="registration_id" id="counselRegId" value="">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Date of session</label>
                            <input type="date" name="note_date" id="counselNoteDate"
                                class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg"
                                required>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Refer to department</label>
                            <select name="refer_to_department" id="counselReferToDept"
                                class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg">
                                <option value="">— None —</option>
                                <option value="Strength and conditioning">Strength and conditioning</option>
                                <option value="Physiotherapy">Physiotherapy</option>
                                <option value="Biomechanics">Biomechanics</option>
                                <option value="Nutrition">Nutrition</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Notes</label>
                            <textarea name="note_text" id="counselNoteText" rows="6"
                                class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg"
                                placeholder="Type your counselling notes here. These will be saved and visible to the front desk."></textarea>
                        </div>
                    </div>
                    <div class="mt-6 flex justify-between items-center gap-3 flex-wrap">
                        <button type="button" id="counselMarkCompletedBtn"
                            class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg font-bold transition">Mark
                            session as Completed</button>
                        <div class="flex gap-3">
                            <button type="button" id="counselModalCancel"
                                class="px-4 py-2 bg-gray-600 hover:bg-gray-500 text-white rounded-lg transition">Cancel</button>
                            <button type="submit"
                                class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg font-medium transition">Save
                                notes</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Appointments KPI Modal -->
    <div id="appointmentsKpiModal" class="fixed inset-0 z-[98] hidden overflow-y-auto" aria-modal="true" role="dialog">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60 js-close-appointments-kpi"></div>
            <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-3xl border border-slate-200">
                <div class="p-4 border-b border-slate-100 bg-slate-50 rounded-t-2xl flex justify-between items-center">
                    <h3 class="text-lg font-bold text-slate-800">Appointments</h3>
                    <button type="button" id="appointmentsKpiModalClose"
                        class="text-slate-500 hover:text-slate-700 p-1">✕</button>
                </div>
                <div class="p-4 overflow-x-auto">
                    <?php if (empty($appointments_kpi_list)): ?>
                        <p class="text-slate-500 text-sm">No booked appointments yet.</p>
                    <?php else: ?>
                        <table class="w-full text-left text-sm border-collapse">
                            <thead>
                                <tr class="text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                                    <th class="p-3 font-semibold">Athlete</th>
                                    <th class="p-3 font-semibold">Date &amp; time</th>
                                    <th class="p-3 font-semibold">Status</th>
                                    <th class="p-3 font-semibold text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($appointments_kpi_list as $item):
                                    $row = $item['row'];
                                    $rid = (int) ($row['id'] ?? 0);
                                    $kpi_completed = !empty($item['kpi_completed']);
                                    $is_past = !empty($item['is_past']);
                                    $show_cancel = !$kpi_completed && !$is_past && $rid > 0;
                                    $status_label = $kpi_completed ? 'Appointment Completed' : 'Appointment Booked';
                                    $status_class = $kpi_completed ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-700 border border-slate-200';
                                    ?>
                                    <?php
                                    $item_is_video = (
                                        strtolower(trim((string)($row['appointment_type'] ?? ''))) === 'video_call'
                                        || !empty($row['meeting_link'])
                                    );
                                    $item_meeting_link = trim((string)($row['meeting_link'] ?? ''));
                                    ?>
                                    <tr>
                                        <td class="p-3 font-medium text-slate-800">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span><?php echo htmlspecialchars((string) ($row['full_name'] ?? $row['patient_name'] ?? '—')); ?></span>
                                                <?php if ($item_is_video): ?>
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700 border border-blue-200">📹 Video Call</span>
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-indigo-100 text-indigo-700 border border-indigo-200" title="You are the Meeting Host">👑 Host</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="p-3 text-slate-600">
                                            <?php echo specialist_dashboard_session_time_label($row); ?>
                                        </td>
                                        <td class="p-3"><span
                                                class="inline-flex px-2 py-0.5 rounded-md text-xs font-medium <?php echo $status_class; ?>"><?php echo htmlspecialchars($status_label); ?></span>
                                        </td>
                                        <td class="p-3 text-right">
                                            <div class="flex items-center justify-end gap-2">
                                                <?php if ($item_is_video && !empty($item_meeting_link)): ?>
                                                    <?php $host_item_url = video_call_get_host_link($item_meeting_link, (string)($row['meeting_platform'] ?? '')); ?>
                                                    <a href="<?php echo htmlspecialchars($host_item_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"
                                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white rounded-lg text-xs font-bold transition shadow-sm whitespace-nowrap" title="You are the Meeting Host">
                                                        👑 Start as Host
                                                    </a>
                                                <?php endif; ?>
                                                <?php if ($show_cancel): ?>
                                                    <button type="button"
                                                        class="appointments-kpi-cancel-btn inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-red-600 hover:bg-red-500 text-white text-xs font-semibold disabled:opacity-50"
                                                        data-registration-id="<?php echo $rid; ?>">
                                                        Cancel
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-slate-400 text-xs">—</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Appointment Cancel Reason Modal -->
    <div id="appointmentCancelReasonModal" class="fixed inset-0 z-[99] hidden overflow-y-auto" aria-modal="true"
        role="dialog">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60 js-close-appointment-cancel-reason"></div>
            <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-md border border-slate-200">
                <div class="p-4 border-b border-slate-100 bg-slate-50 rounded-t-2xl flex justify-between items-center">
                    <h3 class="text-lg font-bold text-slate-800">Cancel appointment</h3>
                    <button type="button" id="appointmentCancelReasonModalClose"
                        class="text-slate-500 hover:text-slate-700 p-1">✕</button>
                </div>
                <div class="p-4 space-y-3">
                    <input type="hidden" id="appointmentCancelReasonRegId" value="">
                    <p class="text-sm text-slate-600">Enter a cancellation reason (required).</p>
                    <textarea id="appointmentCancelReasonInput"
                        class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg min-h-[92px]"
                        placeholder="Reason for cancellation" required></textarea>
                    <p id="appointmentCancelReasonMsg" class="hidden text-sm"></p>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" id="appointmentCancelReasonBtnClose"
                            class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 font-semibold text-sm hover:bg-slate-50">Close</button>
                        <button type="button" id="appointmentCancelReasonConfirmBtn"
                            class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-500 text-white font-semibold text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                            disabled>Confirm Cancel</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {

            const HOD_DEPARTMENT_ID = <?php echo (int) ($hod_department_id ?? 0); ?>;
            const HOD_DEPARTMENT_NAME = '<?php echo addslashes($hod_department_name ?? ''); ?>';
            var activeRole = <?php echo json_encode($initial_workspace_role); ?>;
            var tabSpecialist = document.getElementById('tabSpecialist');
            var tabMentor = document.getElementById('tabMentor');
            var tabCounsellor = document.getElementById('tabCounsellor');
            var contentSpecialist = document.getElementById('content-specialist');
            var contentMentor = document.getElementById('content-mentor');
            var contentCounsellor = document.getElementById('content-counsellor');
            var navSpecialist = document.getElementById('nav-specialist');
            var navMentor = document.getElementById('nav-mentor');
            var navCounsellor = document.getElementById('nav-counsellor');

            // CSS classes for active and inactive tabs
            var activeClasses = ['bg-white', 'text-slate-900', 'shadow-sm'];
            var inactiveClasses = ['text-slate-500', 'hover:text-slate-800'];

            function ackSpecialistQueueIfApplicable() {
                var sigEl = document.getElementById('specialistQueueAckSig');
                var cntEl = document.getElementById('specialistQueueAckCnt');
                if (!sigEl || !cntEl) return;
                var fd = new URLSearchParams();
                fd.set('context', 'specialist_today_queue');
                fd.set('sig', sigEl.value || '');
                fd.set('cnt', cntEl.value || '0');
                fetch('api_ack_dashboard_notifications.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: fd.toString()
                }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d && d.ok && typeof window.clearSpecialistQueueBadgeUI === 'function') {
                        window.clearSpecialistQueueBadgeUI();
                    }
                }).catch(function () {});
            }

            function setTabActive(tab, isActive) {
                if (!tab) return;
                if (isActive) {
                    inactiveClasses.forEach(function (c) { tab.classList.remove(c); });
                    activeClasses.forEach(function (c) { tab.classList.add(c); });
                } else {
                    activeClasses.forEach(function (c) { tab.classList.remove(c); });
                    inactiveClasses.forEach(function (c) { tab.classList.add(c); });
                }
            }

            function setActiveRole(role) {
                role = (role === 'counsellor' || role === 'mentor') ? role : 'specialist';
                activeRole = role;
                [contentSpecialist, contentMentor, contentCounsellor].forEach(function (el) { if (el) el.classList.add('hidden'); });
                [navSpecialist, navMentor, navCounsellor].forEach(function (el) { if (el) el.classList.add('hidden'); });

                setTabActive(tabSpecialist, false);
                setTabActive(tabMentor, false);
                setTabActive(tabCounsellor, false);

                // Toggle mentor-related sidebar items
                var mentorNavItems = document.querySelectorAll('.js-mentor-nav');
                mentorNavItems.forEach(function (el) {
                    if (role === 'mentor') {
                        el.classList.remove('hidden');
                    } else {
                        el.classList.add('hidden');
                    }
                });

                if (role === 'specialist') {
                    if (contentSpecialist) contentSpecialist.classList.remove('hidden');
                    if (navSpecialist) navSpecialist.classList.remove('hidden');
                    setTabActive(tabSpecialist, true);
                    ackSpecialistQueueIfApplicable();
                } else if (role === 'mentor') {
                    // Mentor role is now handled by specialist_interns.php
                    setTabActive(tabMentor, true);
                } else {
                    if (contentCounsellor) contentCounsellor.classList.remove('hidden');
                    if (navCounsellor) navCounsellor.classList.remove('hidden');
                    setTabActive(tabCounsellor, true);
                }
                if (window.history && window.history.replaceState) {
                    var nextUrl = new URL(window.location.href);
                    nextUrl.searchParams.set('role', role);
                    nextUrl.hash = '';
                    window.history.replaceState({}, '', nextUrl.toString());
                }
            }

            if (tabSpecialist) tabSpecialist.addEventListener('click', function () { setActiveRole('specialist'); });
            if (tabMentor) tabMentor.addEventListener('click', function () { window.location.href = 'specialist_interns.php?filter=interns-list#interns-list'; return; });
            if (tabCounsellor) tabCounsellor.addEventListener('click', function () { setActiveRole('counsellor'); });

            var roleParam = new URLSearchParams(window.location.search || '').get('role');
            var hash = (window.location.hash || '').replace('#', '');

            // Priority for initial view: Hash > URL Param > PHP-provided activeRole
            var effectiveRole = hash || roleParam || activeRole || 'specialist';

            if (effectiveRole === 'mentor' && tabMentor) {
                window.location.href = 'specialist_interns.php?filter=interns-list#interns-list';
                return;
            } else if (effectiveRole === 'counsellor' && tabCounsellor) {
                setActiveRole('counsellor');
            } else {
                setActiveRole('specialist');
            }

            window.__specialistRoleTabsReady = true;

            // HOD: Client list sub-tabs (Allotted / Allocated to Dept / Booked Appointments)
            var patientTabAllotted = document.getElementById('patientTabAllotted');
            var patientTabReports = document.getElementById('patientTabReports');
            var patientTabDept = document.getElementById('patientTabDept');
            var patientTabApptRequests = document.getElementById('patientTabApptRequests');
            var patientListAllotted = document.getElementById('patientListAllotted');
            var patientListReports = document.getElementById('patientListReports');
            var patientListDept = document.getElementById('patientListDept');
            var patientListApptRequests = document.getElementById('patientListApptRequests');

            var activePatientTabClasses = ['tab-active'];
            var inactivePatientTabClasses = ['tab-inactive'];

            function switchPatientTab(activeTab, activePanel) {
                [patientTabAllotted, patientTabReports, patientTabDept, patientTabApptRequests].forEach(function (tab) {
                    if (!tab) return;
                    tab.classList.remove('tab-active');
                    tab.classList.add('tab-inactive');
                    var ind = tab.querySelector('.tab-active-indicator');
                    if (ind) ind.classList.add('hidden');
                });
                [patientListAllotted, patientListReports, patientListDept, patientListApptRequests].forEach(function (panel) {
                    if (panel) panel.classList.add('hidden');
                });

                if (activeTab) {
                    activeTab.classList.remove('tab-inactive');
                    activeTab.classList.add('tab-active');
                    var activeInd = activeTab.querySelector('.tab-active-indicator');
                    if (activeInd) activeInd.classList.remove('hidden');
                }
                if (activePanel) {
                    activePanel.classList.remove('hidden');
                }
            }

            if (patientTabAllotted) {
                patientTabAllotted.addEventListener('click', function () {
                    switchPatientTab(patientTabAllotted, patientListAllotted);
                });
            }
            if (patientTabReports) {
                patientTabReports.addEventListener('click', function () {
                    switchPatientTab(patientTabReports, patientListReports);
                });
            }
            if (patientTabDept) {
                patientTabDept.addEventListener('click', function () {
                    switchPatientTab(patientTabDept, patientListDept);
                });
            }
            if (patientTabApptRequests) {
                patientTabApptRequests.addEventListener('click', function () {
                    switchPatientTab(patientTabApptRequests, patientListApptRequests);
                });
            }

            // KPI Card Click Listeners for quick tab switching
            var todayKpiCard = document.querySelector('.kpi-card:nth-child(1)'); // Today's Queue
            if (todayKpiCard && patientTabAllotted) {
                todayKpiCard.style.cursor = 'pointer';
                todayKpiCard.addEventListener('click', function () {
                    switchPatientTab(patientTabAllotted, patientListAllotted);
                    patientTabAllotted.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    ackSpecialistQueueIfApplicable();
                });
            }
            var apptKpiCard = document.getElementById('appointmentsKpiCard');
            if (apptKpiCard && patientTabApptRequests) {
                apptKpiCard.addEventListener('click', function () {
                    switchPatientTab(patientTabApptRequests, patientListApptRequests);
                    patientTabApptRequests.scrollIntoView({ behavior: 'smooth', block: 'center' });
                });
            }

            // HOD: Assign client to specialist — open modal, then pick date + slot
            var assignModal = document.getElementById('assignPatientModal');
            var assignModalRegId = document.getElementById('assignModalRegId');
            var assignModalStaffId = document.getElementById('assignModalStaffId');
            var assignModalDeptId = document.getElementById('assignModalDeptId');
            var assignModalPatientName = document.getElementById('assignModalPatientName');
            var assignModalSpecialistName = document.getElementById('assignModalSpecialistName');
            var assignModalDate = document.getElementById('assignModalDate');
            var assignModalSlotWrap = document.getElementById('assignModalSlotWrap');
            var assignModalSlotHint = document.getElementById('assignModalSlotHint');
            var assignModalConfirm = document.getElementById('assignModalConfirm');

            function openAssignModal(regId, patientName, staffId, specialistName) {
                if (!assignModalRegId) return;
                assignModalRegId.value = regId;
                assignModalStaffId.value = staffId;
                if (assignModalPatientName) assignModalPatientName.textContent = 'Client: ' + patientName;
                if (assignModalSpecialistName) assignModalSpecialistName.textContent = 'Specialist: ' + specialistName;
                assignModalDate.value = '';
                var slotGrid = document.getElementById('assignModalSlotGrid');
                if (slotGrid) slotGrid.innerHTML = '';
                var slotValueEl = document.getElementById('assignModalSlotValue');
                if (slotValueEl) slotValueEl.value = '';
                assignModalSlotWrap.classList.add('hidden');
                var specialistWrap = document.getElementById('assignModalSpecialistWrap');
                var specialistSelect = document.getElementById('assignModalSpecialistSelect');
                if (specialistWrap) specialistWrap.classList.add('hidden');
                if (specialistSelect) specialistSelect.innerHTML = '<option value="">Select slot first</option>';
                var assignOverride = document.getElementById('assignModalOverrideDeadline');
                if (assignOverride) assignOverride.checked = false;
                assignModalConfirm.disabled = true;
                if (assignModal) assignModal.classList.remove('hidden');
            }

            function closeAssignModal() {
                if (assignModal) assignModal.classList.add('hidden');
            }

            function saveDeptProposedSlotFromModal() {
                var regId = assignModalRegId ? assignModalRegId.value : '';
                var date = assignModalDate ? assignModalDate.value : '';
                var slotValueEl = document.getElementById('assignModalSlotValue');
                var slotVal = slotValueEl ? slotValueEl.value : '';
                if (!regId || !date || !slotVal || slotVal.indexOf('|') === -1) return;
                var parts = slotVal.split('|');
                var fd = new FormData();
                fd.append('registration_id', regId);
                fd.append('appointment_date', date);
                fd.append('appointment_time', parts[0]);
                fetch('save_dept_proposed_slot.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.ok) return;
                        var row = document.querySelector('#patientListDept tr[data-reg-id="' + regId + '"]');
                        var span = row ? row.querySelector('.dept-session-time') : null;
                        if (span && parts[0]) {
                            var tRaw = parts[0];
                            var t = tRaw.length >= 5 ? tRaw.substring(0, 5) : tRaw;
                            var ds = date + 'T' + (t.length === 5 ? t + ':00' : tRaw);
                            var dd = new Date(ds);
                            if (!isNaN(dd.getTime())) {
                                span.textContent = dd.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) + ' · ' + dd.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
                            } else {
                                span.textContent = date + ' · ' + t;
                            }
                        }
                    })
                    .catch(function () { });
            }

            function doAssignModalSlotSelected(slotVal) {
                var specialistWrap = document.getElementById('assignModalSpecialistWrap');
                var specialistSelect = document.getElementById('assignModalSpecialistSelect');
                var deptNameEl = document.getElementById('assignModalDeptName');
                var dateEl = document.getElementById('assignModalDate');
                if (!slotVal || slotVal.indexOf('|') === -1) {
                    if (specialistWrap) specialistWrap.classList.add('hidden');
                    assignModalConfirm.disabled = true;
                    return;
                }
                var parts = slotVal.split('|');
                var time = parts[0];
                var date = dateEl ? dateEl.value : '';
                var deptName = deptNameEl ? deptNameEl.value : '';
                if (!date || !deptName) { assignModalConfirm.disabled = true; return; }
                specialistSelect.innerHTML = '<option value="">Loading…</option>';
                specialistWrap.classList.remove('hidden');
                var preStaffId = assignModalStaffId ? assignModalStaffId.value : '';
                var deptId = assignModalDeptId ? (assignModalDeptId.value || '') : '';
                fetch('get_in_office_specialists.php?department=' + encodeURIComponent(deptName) + '&department_id=' + encodeURIComponent(deptId) + '&date=' + encodeURIComponent(date) + '&time=' + encodeURIComponent(time))
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        specialistSelect.innerHTML = '<option value="">— Choose specialist —</option>';
                        var foundPreSelected = false;
                        if (data.ok && data.specialists && data.specialists.length > 0) {
                            data.specialists.forEach(function (s) {
                                var opt = document.createElement('option');
                                opt.value = s.staff_id;
                                opt.textContent = s.full_name;
                                if (String(s.staff_id) === String(preStaffId)) {
                                    foundPreSelected = true;
                                    opt.selected = true;
                                }
                                specialistSelect.appendChild(opt);
                            });
                        }
                        if (preStaffId && !foundPreSelected && assignModalSpecialistName) {
                            var label = (assignModalSpecialistName.textContent || '').replace(/^Specialist:\s*/i, '').trim() || 'Selected specialist';
                            var opt = document.createElement('option');
                            opt.value = preStaffId;
                            opt.textContent = label;
                            opt.selected = true;
                            specialistSelect.insertBefore(opt, specialistSelect.firstChild.nextSibling);
                        }
                        assignModalConfirm.disabled = !specialistSelect.value;
                    })
                    .catch(function () {
                        specialistSelect.innerHTML = '<option value="">Error loading specialists</option>';
                        assignModalConfirm.disabled = true;
                    });
            }

            if (assignModalDate) {
                assignModalDate.addEventListener('change', function () {
                    var date = this.value;
                    var staffId = assignModalStaffId ? assignModalStaffId.value : '';
                    var deptId = assignModalDeptId ? assignModalDeptId.value : '';
                    if (!date || !staffId || !deptId) {
                        assignModalSlotWrap.classList.add('hidden');
                        var sw = document.getElementById('assignModalSpecialistWrap');
                        if (sw) sw.classList.add('hidden');
                        return;
                    }
                    var sw = document.getElementById('assignModalSpecialistWrap');
                    if (sw) sw.classList.add('hidden');
                    var slotValueEl = document.getElementById('assignModalSlotValue');
                    if (slotValueEl) slotValueEl.value = '';
                    var slotGrid = document.getElementById('assignModalSlotGrid');
                    if (slotGrid) slotGrid.innerHTML = '<p class="text-slate-500 col-span-full py-3">Loading slots…</p>';
                    assignModalSlotWrap.classList.remove('hidden');
                    var now = new Date();
                    var todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
                    var overrideEl = document.getElementById('assignModalOverrideDeadline');
                    var slotsUrl;
                    try {
                        slotsUrl = new URL('get_hod_assign_slots.php', window.location.href);
                    } catch (e0) {
                        slotsUrl = new URL((typeof window.__SSE_API_BASE__ === 'string' ? window.__SSE_API_BASE__ : '') + 'get_hod_assign_slots.php', window.location.origin);
                    }
                    slotsUrl.searchParams.set('date', date);
                    slotsUrl.searchParams.set('staff_id', String(staffId));
                    slotsUrl.searchParams.set('department_id', String(deptId));
                    if (date === todayStr) {
                        slotsUrl.searchParams.set('now', String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0'));
                    }
                    if (overrideEl && overrideEl.checked) {
                        slotsUrl.searchParams.set('override_same_day', '1');
                    }
                    fetch(slotsUrl.toString(), { credentials: 'same-origin', cache: 'no-store' })
                        .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return { ok: false, message: 'Invalid JSON', _raw: t }; } }); })
                        .then(function (data) {
                            if (slotGrid) slotGrid.innerHTML = '';
                            if (data.ok && data.slots && data.slots.length > 0) {
                                data.slots.forEach(function (s) {
                                    var card = document.createElement('button');
                                    card.type = 'button';
                                    card.className = 'assign-slot-card text-left px-3 py-2.5 rounded-lg border border-slate-300 bg-slate-50/80 hover:border-[#005af5] hover:bg-amber-900/20 text-slate-600 hover:text-white transition text-sm';
                                    card.dataset.start = s.start;
                                    card.dataset.end = s.end;
                                    card.innerHTML = '<span class="font-medium">' + (s.label || s.start + ' – ' + s.end) + '</span>';
                                    card.onclick = function () {
                                        document.querySelectorAll('.assign-slot-card').forEach(function (c) {
                                            c.classList.remove('border-[#005af5]', 'bg-amber-900/30', 'text-white', 'ring-2', 'ring-amber-500');
                                            c.classList.add('border-slate-300', 'text-slate-600');
                                        });
                                        this.classList.remove('border-slate-300', 'text-slate-600');
                                        this.classList.add('border-[#005af5]', 'bg-amber-900/30', 'text-white', 'ring-2', 'ring-amber-500');
                                        var val = this.dataset.start + '|' + this.dataset.end;
                                        if (slotValueEl) slotValueEl.value = val;
                                        doAssignModalSlotSelected(val);
                                        saveDeptProposedSlotFromModal();
                                    };
                                    slotGrid.appendChild(card);
                                });
                                var deptLower = (data.department || '').toLowerCase();
                                var gapMin = (typeof data.booking_buffer_minutes === 'number' && !isNaN(data.booking_buffer_minutes)) ? data.booking_buffer_minutes : (deptLower.indexOf('physio') !== -1 ? 5 : 10);
                                var base = 'Sessions 9:00–21:00. X−1−' + gapMin + ': ' + gapMin + ' min gap between offered slots. Same day: e.g. 9:00 AM slot only if assigned on or before 8:19 AM (otherwise blocked) unless unlocked below. ';
                                if (deptLower.indexOf('strength') !== -1 && deptLower.indexOf('conditioning') !== -1) {
                                    assignModalSlotHint.textContent = base + 'S&C: 60 min blocks.';
                                } else if (deptLower.indexOf('psych') !== -1) {
                                    assignModalSlotHint.textContent = base + 'Psychology: 45 min blocks.';
                                } else {
                                    assignModalSlotHint.textContent = base + 'Default: 30 min blocks.';
                                }
                            } else {
                                var emptyMsg = data.hint || data.message || 'No slots for this date.';
                                if (!data.ok && data.debug) {
                                    emptyMsg = (data.message || '') + (data.debug.exception ? (' — ' + data.debug.exception) : '');
                                }
                                assignModalSlotHint.textContent = emptyMsg;
                                if (slotGrid && (!data.ok || !data.slots || data.slots.length === 0)) {
                                    var info = document.createElement('p');
                                    info.className = 'text-amber-700 col-span-full py-2 text-xs';
                                    info.textContent = emptyMsg;
                                    slotGrid.appendChild(info);
                                }
                            }
                            assignModalConfirm.disabled = true;
                        })
                        .catch(function () {
                            if (slotGrid) slotGrid.innerHTML = '<p class="text-slate-500 col-span-full py-3">Network error loading slots.</p>';
                            assignModalConfirm.disabled = true;
                        });
                });
            }
            var assignOverrideDeadlineEl = document.getElementById('assignModalOverrideDeadline');
            if (assignOverrideDeadlineEl) assignOverrideDeadlineEl.addEventListener('change', function () {
                if (assignModalDate && assignModalDate.value) assignModalDate.dispatchEvent(new Event('change'));
            });
            if (document.getElementById('assignModalSpecialistSelect')) document.getElementById('assignModalSpecialistSelect').addEventListener('change', function () { assignModalConfirm.disabled = !this.value; });
            if (document.getElementById('assignModalCancel')) document.getElementById('assignModalCancel').addEventListener('click', closeAssignModal);
            if (document.getElementById('assignModalBackdrop')) document.getElementById('assignModalBackdrop').addEventListener('click', closeAssignModal);
            if (assignModalConfirm) {
                assignModalConfirm.addEventListener('click', function () {
                    var regId = assignModalRegId ? assignModalRegId.value : '';
                    var specialistSelect = document.getElementById('assignModalSpecialistSelect');
                    var staffId = specialistSelect ? specialistSelect.value : (assignModalStaffId ? assignModalStaffId.value : '');
                    var date = assignModalDate ? assignModalDate.value : '';
                    var slotValueEl = document.getElementById('assignModalSlotValue');
                    var slotVal = slotValueEl ? slotValueEl.value : '';
                    if (!regId || !staffId || !date || !slotVal || slotVal.indexOf('|') === -1) return;
                    var parts = slotVal.split('|');
                    var fd = new FormData();
                    fd.append('registration_id', regId);
                    fd.append('staff_id', staffId);
                    fd.append('appointment_date', date);
                    fd.append('appointment_time', parts[0]);
                    var ovr = document.getElementById('assignModalOverrideDeadline');
                    if (ovr && ovr.checked) fd.append('override_same_day_deadline', '1');
                    fd.append('hod_dept_id', HOD_DEPARTMENT_ID);
                    assignModalConfirm.disabled = true;
                    fetch('assign_patient_to_specialist.php', { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data.ok) {
                                alert(data.message || 'Assigned.');
                                closeAssignModal();
                                window.location.reload();
                            } else {
                                alert(data.message || 'Failed.');
                                assignModalConfirm.disabled = false;
                            }
                        })
                        .catch(function () { alert('Request failed.'); assignModalConfirm.disabled = false; });
                });
            }

            function formatDisplayDate(isoDate) {
                if (!isoDate) return '—';
                var d = new Date(isoDate + 'T00:00:00');
                return isNaN(d.getTime()) ? isoDate : d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
            }
            function formatDisplayTime(hms) {
                if (!hms) return '—';
                var t = String(hms).substring(0, 5);
                var d = new Date('2000-01-01T' + t + ':00');
                return isNaN(d.getTime()) ? t : d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
            }
            function parseSessionLabelToIsoParts(label) {
                var out = { date: '', time: '' };
                if (!label) return out;
                var normalized = String(label).replace(/\u00b7/g, ' ').replace(/\s+/g, ' ').trim();
                var m = normalized.match(/([A-Za-z]{3,9}\s+\d{1,2},\s+\d{4}).*?(\d{1,2}):(\d{2})\s*([AP]M)/i);
                if (!m) return out;
                var monthMap = { jan: 1, january: 1, feb: 2, february: 2, mar: 3, march: 3, apr: 4, april: 4, may: 5, jun: 6, june: 6, jul: 7, july: 7, aug: 8, august: 8, sep: 9, sept: 9, september: 9, oct: 10, october: 10, nov: 11, november: 11, dec: 12, december: 12 };
                var dm = m[1].match(/^([A-Za-z]{3,9})\s+(\d{1,2}),\s*(\d{4})$/);
                if (!dm) return out;
                var mon = monthMap[(dm[1] || '').toLowerCase()];
                var day = parseInt(dm[2], 10);
                var year = parseInt(dm[3], 10);
                if (!mon || !day || !year) return out;
                var hh = parseInt(m[2], 10);
                var mm = parseInt(m[3], 10);
                var ap = (m[4] || '').toUpperCase();
                if (ap === 'PM' && hh < 12) hh += 12;
                if (ap === 'AM' && hh === 12) hh = 0;
                out.date = String(year) + '-' + String(mon).padStart(2, '0') + '-' + String(day).padStart(2, '0');
                out.time = String(hh).padStart(2, '0') + ':' + String(mm).padStart(2, '0') + ':00';
                return out;
            }
            var confirmDeptAssignModal = document.getElementById('confirmDeptAssignModal');
            var confirmDeptAssignBackdrop = document.getElementById('confirmDeptAssignBackdrop');
            var confirmDeptAssignCancel = document.getElementById('confirmDeptAssignCancel');
            var confirmDeptAssignBtn = document.getElementById('confirmDeptAssignBtn');
            var confirmDeptAssignSpecialistSelect = document.getElementById('confirmDeptAssignSpecialistSelect');
            function updateConfirmDeptAssignAvailability() {
                if (!confirmDeptAssignSpecialistSelect || !confirmDeptAssignBtn) return;
                var selectedOption = confirmDeptAssignSpecialistSelect.options[confirmDeptAssignSpecialistSelect.selectedIndex];
                confirmDeptAssignBtn.disabled = !selectedOption || !selectedOption.value;
            }
            function closeConfirmDeptAssignModal() {
                if (confirmDeptAssignModal) confirmDeptAssignModal.classList.add('hidden');
            }
            if (confirmDeptAssignBackdrop) confirmDeptAssignBackdrop.addEventListener('click', closeConfirmDeptAssignModal);
            if (confirmDeptAssignCancel) confirmDeptAssignCancel.addEventListener('click', closeConfirmDeptAssignModal);
            if (confirmDeptAssignSpecialistSelect) {
                confirmDeptAssignSpecialistSelect.addEventListener('change', function () {
                    document.getElementById('confirmDeptAssignStaffId').value = this.value || '';
                    updateConfirmDeptAssignAvailability();
                });
            }

            document.querySelectorAll('.assign-patient-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var regId = this.getAttribute('data-reg-id');
                    var name = this.getAttribute('data-name') || 'Client';
                    var row = this.closest('tr');
                    var date = row ? (row.getAttribute('data-session-date') || '') : '';
                    var time = row ? (row.getAttribute('data-session-time') || '') : '';
                    var deptName = this.getAttribute('data-department') || HOD_DEPARTMENT_NAME || '';
                    var deptId = this.getAttribute('data-department-id') || '';
                    if (!deptName) {
                        alert('Department is missing for this client row.');
                        return;
                    }
                    document.getElementById('confirmDeptAssignRegId').value = regId || '';
                    document.getElementById('confirmDeptAssignStaffId').value = '';
                    document.getElementById('confirmDeptAssignPatient').textContent = name;
                    if (confirmDeptAssignSpecialistSelect) {
                        confirmDeptAssignSpecialistSelect.innerHTML = '<option value="">Loading specialists…</option>';
                        confirmDeptAssignSpecialistSelect.disabled = true;
                    }
                    if (confirmDeptAssignModal) confirmDeptAssignModal.classList.remove('hidden');
                    if (confirmDeptAssignBtn) confirmDeptAssignBtn.disabled = true;
                    var specialistsUrl = 'get_in_office_specialists.php?department=' + encodeURIComponent(deptName) + '&department_id=' + encodeURIComponent(deptId) + '&include_all=1';
                    fetch(specialistsUrl, { credentials: 'same-origin', cache: 'no-store' })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (!confirmDeptAssignSpecialistSelect) return;
                            confirmDeptAssignSpecialistSelect.innerHTML = '<option value="">— Select specialist —</option>';
                            if (data && data.ok && Array.isArray(data.specialists) && data.specialists.length) {
                                data.specialists.forEach(function (s) {
                                    var opt = document.createElement('option');
                                    opt.value = s.staff_id;
                                    opt.textContent = s.full_name;
                                    confirmDeptAssignSpecialistSelect.appendChild(opt);
                                });
                                confirmDeptAssignSpecialistSelect.disabled = false;
                            } else {
                                confirmDeptAssignSpecialistSelect.innerHTML = '<option value="">— No specialists found —</option>';
                                confirmDeptAssignSpecialistSelect.disabled = false;
                            }
                            updateConfirmDeptAssignAvailability();
                        })
                        .catch(function () {
                            if (!confirmDeptAssignSpecialistSelect) return;
                            confirmDeptAssignSpecialistSelect.innerHTML = '<option value="">— Could not load specialists —</option>';
                            confirmDeptAssignSpecialistSelect.disabled = false;
                            if (confirmDeptAssignBtn) confirmDeptAssignBtn.disabled = true;
                        });
                });
            });
            if (confirmDeptAssignBtn) {
                confirmDeptAssignBtn.addEventListener('click', function () {
                    var regId = document.getElementById('confirmDeptAssignRegId').value || '';
                    var staffId = document.getElementById('confirmDeptAssignStaffId').value || '';
                    if (!regId || !staffId) return;
                    var fd = new FormData();
                    fd.append('registration_id', regId);
                    fd.append('staff_id', staffId);
                    fd.append('hod_dept_id', HOD_DEPARTMENT_ID);
                    confirmDeptAssignBtn.disabled = true;
                    fetch('assign_patient_to_specialist.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data && data.ok) {
                                alert(data.message || 'Assigned.');
                                closeConfirmDeptAssignModal();
                                window.location.reload();
                            } else {
                                alert((data && data.message) ? data.message : 'Failed.');
                                confirmDeptAssignBtn.disabled = false;
                            }
                        })
                        .catch(function () {
                            alert('Request failed.');
                            confirmDeptAssignBtn.disabled = false;
                        });
                });
            }

            // HOD: Remove from department allocation list
            document.querySelectorAll('.remove-dept-allocation-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var regId = this.getAttribute('data-reg-id');
                    var name = this.getAttribute('data-name') || 'this client';
                    if (!regId) return;
                    if (!confirm('Remove ' + name + ' from People Allocated to the Department?')) return;
                    var fd = new FormData();
                    fd.append('registration_id', regId);
                    fetch('remove_department_allocation.php', { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data.ok) {
                                var row = btn.closest('tr');
                                if (row) row.remove();
                                alert(data.message || 'Removed from department allocation.');
                            } else {
                                alert(data.message || 'Could not remove allocation.');
                            }
                        })
                        .catch(function () { alert('Request failed.'); });
                });
            });

            // HOD: Assign appointment request to specialist
            document.querySelectorAll('.assign-request-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var requestId = this.getAttribute('data-request-id');
                    var row = this.closest('tr');
                    var select = row ? row.querySelector('.assign-request-specialist-select') : null;
                    var staffId = select ? select.value : '';
                    if (!staffId) {
                        alert('Please select a specialist first.');
                        return;
                    }
                    var fd = new FormData();
                    fd.append('request_id', requestId);
                    fd.append('staff_id', staffId);
                    fd.append('hod_dept_id', HOD_DEPARTMENT_ID);
                    fetch('assign_appointment_request.php', { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data.ok) {
                                alert(data.message || 'Assigned.');
                                window.location.reload();
                            } else {
                                alert(data.message || 'Failed.');
                            }
                        })
                        .catch(function () { alert('Request failed.'); });
                });
            });

            // Counselling modal
            var counselModal = document.getElementById('counselModal');
            var counselModalName = document.getElementById('counselModalName');
            var counselRegId = document.getElementById('counselRegId');
            var counselNoteDate = document.getElementById('counselNoteDate');
            var counselNoteText = document.getElementById('counselNoteText');
            var counselForm = document.getElementById('counsellingForm');
            if (!counselNoteDate.value) counselNoteDate.value = new Date().toISOString().slice(0, 10);

            document.querySelectorAll('.open-counsel-modal').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var id = this.getAttribute('data-reg-id');
                    var name = this.getAttribute('data-name') || 'Client';
                    if (counselRegId) counselRegId.value = id;
                    if (counselModalName) counselModalName.textContent = name;
                    if (counselNoteDate) counselNoteDate.value = new Date().toISOString().slice(0, 10);
                    if (counselNoteText) counselNoteText.value = '';
                    var counselReferToDept = document.getElementById('counselReferToDept');
                    if (counselReferToDept) counselReferToDept.value = '';
                    if (counselModal) counselModal.classList.remove('hidden');
                    // Load saved notes for this registration so they see what they entered before
                    fetch('get_counselling_notes.php?registration_id=' + encodeURIComponent(id))
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data.ok && data.note_date) {
                                if (counselNoteDate) counselNoteDate.value = data.note_date;
                                if (counselNoteText) counselNoteText.value = data.note_text || '';
                                if (counselReferToDept && data.refer_to_department) counselReferToDept.value = data.refer_to_department;
                            }
                        })
                        .catch(function () { });
                });
            });
            function closeCounselModal() {
                if (counselModal) counselModal.classList.add('hidden');
            }
            if (document.getElementById('counselModalClose')) document.getElementById('counselModalClose').addEventListener('click', closeCounselModal);
            if (document.getElementById('counselModalCancel')) document.getElementById('counselModalCancel').addEventListener('click', closeCounselModal);
            if (document.getElementById('counselModalBackdrop')) document.getElementById('counselModalBackdrop').addEventListener('click', closeCounselModal);

            if (counselForm) {
                counselForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var fd = new FormData(counselForm);
                    fetch('save_counselling_notes.php', { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data.ok) {
                                alert('Counselling note saved. It will appear on the front desk dashboard.');
                                closeCounselModal();
                            } else {
                                alert(data.message || 'Could not save.');
                            }
                        })
                        .catch(function () { alert('Request failed.'); });
                });
            }

            var counsellorSearch = document.getElementById('counsellor-search');
            if (counsellorSearch) {
                counsellorSearch.addEventListener('input', function () {
                    var q = (this.value || '').toLowerCase().trim();
                    document.querySelectorAll('.counsellor-row').forEach(function (row) {
                        var name = (row.querySelector('.counsellor-name') || {}).textContent || '';
                        var cat = (row.querySelector('.counsellor-category') || {}).textContent || '';
                        var contact = (row.querySelector('.counsellor-contact') || {}).textContent || '';
                        var status = (row.querySelector('.counsellor-status') || {}).textContent || '';
                        var hay = (name + ' ' + cat + ' ' + contact + ' ' + status).toLowerCase();
                        row.style.display = hay.indexOf(q) !== -1 ? '' : 'none';
                    });
                });
            }

            var counselMarkCompletedBtn = document.getElementById('counselMarkCompletedBtn');
            if (counselMarkCompletedBtn) {
                counselMarkCompletedBtn.addEventListener('click', function () {
                    var regId = counselRegId ? counselRegId.value : '';
                    if (!regId) return;
                    if (!confirm('Mark this counselling session as Completed? The Front Desk will see the status and can process payment.')) return;
                    var fd = new FormData();
                    fd.append('registration_id', regId);
                    fetch('complete_counselling_session.php', { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data.ok) {
                                alert(data.message || 'Session marked as Completed.');
                                closeCounselModal();
                                window.location.href = 'specialist_dashboard.php?role=counsellor';
                            } else {
                                alert(data.message || 'Could not mark as completed.');
                            }
                        })
                        .catch(function () { alert('Request failed.'); });
                });
            }

            function nearestSessionActionWrapFrom(el) {
                return el ? el.closest('.specialist-session-actions') : null;
            }

            function removeSessionRowByRegId(regId) {
                var wrap = document.querySelector('.specialist-session-actions[data-registration-id="' + String(regId) + '"]');
                if (!wrap) return;
                var tr = wrap.closest('tr');
                if (tr) tr.remove();
            }

            function parseSessionStartFromLocalAttrs(wrap) {
                var ds = wrap.getAttribute('data-session-date') || '';
                var ts = wrap.getAttribute('data-session-time') || '';
                if (!/^\d{4}-\d{2}-\d{2}$/.test(ds)) return 0;
                var m = String(ts).match(/^(\d{1,2}):(\d{2})/);
                if (!m) return 0;
                var hh = parseInt(m[1], 10), mm = parseInt(m[2], 10);
                if (isNaN(hh) || isNaN(mm)) return 0;
                var d = new Date(ds + 'T' + String(hh).padStart(2, '0') + ':' + String(mm).padStart(2, '0') + ':00');
                if (isNaN(d.getTime())) return 0;
                return Math.floor(d.getTime() / 1000);
            }

            function refreshSessionControlButtonsByTime() {
                var nowSec = Math.floor(Date.now() / 1000);
                document.querySelectorAll('.specialist-session-actions').forEach(function (wrap) {
                    var startTs = parseSessionStartFromLocalAttrs(wrap);
                    if (startTs <= 0) {
                        startTs = parseInt(wrap.getAttribute('data-session-start-ts') || '0', 10);
                    }
                    var durationMin = parseInt(wrap.getAttribute('data-session-duration-min') || '0', 10);
                    if (!durationMin || durationMin <= 0) durationMin = 30;
                    var endTs = startTs > 0 ? (startTs + durationMin * 60) : parseInt(wrap.getAttribute('data-session-end-ts') || '0', 10);
                    var hasExtended = wrap.getAttribute('data-session-has-extended') === '1';
                    var hasNextBooked = wrap.getAttribute('data-has-next-booked') === '1';
                    var stopBtn = wrap.querySelector('.session-stop-btn');
                    var extendBtn = wrap.querySelector('.extend-session-btn');
                    if (!stopBtn || !extendBtn || startTs <= 0 || endTs <= 0 || endTs <= startTs) {
                        if (stopBtn) stopBtn.classList.add('hidden');
                        if (extendBtn) extendBtn.classList.add('hidden');
                        return;
                    }
                    var stopWindowEnd = startTs + (15 * 60);
                    var extendWindowStart = endTs - (15 * 60);
                    var showStop = (nowSec >= startTs && nowSec <= stopWindowEnd);
                    var showExtend = (!hasExtended && !hasNextBooked && nowSec >= extendWindowStart && nowSec <= endTs);
                    stopBtn.classList.toggle('hidden', !showStop);
                    extendBtn.classList.toggle('hidden', !showExtend);
                });
            }

            function refreshSessionExtensionStatesFromServer() {
                var wraps = Array.prototype.slice.call(document.querySelectorAll('.specialist-session-actions'));
                if (!wraps.length) return;
                var ids = [];
                var sessionKeys = [];
                wraps.forEach(function (w) {
                    var rid = parseInt(w.getAttribute('data-registration-id') || '0', 10);
                    if (!rid || rid <= 0) return;
                    ids.push(rid);
                    var startTs = parseInt(w.getAttribute('data-session-start-ts') || '0', 10);
                    if (!startTs || startTs <= 0) {
                        startTs = parseSessionStartFromLocalAttrs(w);
                    }
                    if (startTs && startTs > 0) {
                        var dt = new Date(startTs * 1000);
                        var yyyy = dt.getFullYear();
                        var mm = String(dt.getMonth() + 1).padStart(2, '0');
                        var dd = String(dt.getDate()).padStart(2, '0');
                        var hh = String(dt.getHours()).padStart(2, '0');
                        var mi = String(dt.getMinutes()).padStart(2, '0');
                        var ss = String(dt.getSeconds()).padStart(2, '0');
                        sessionKeys.push(String(rid) + '|' + (yyyy + '-' + mm + '-' + dd + ' ' + hh + ':' + mi + ':' + ss));
                    }
                });
                ids = ids.filter(function (v, i, a) { return a.indexOf(v) === i; });
                if (!ids.length) return;
                var url = 'get_session_extension_states.php?registration_ids=' + encodeURIComponent(ids.join(','));
                if (sessionKeys.length) {
                    url += '&session_keys=' + encodeURIComponent(sessionKeys.join(','));
                }
                fetch(url, { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data || !data.ok || !data.states) return;
                        wraps.forEach(function (w) {
                            var rid = String(parseInt(w.getAttribute('data-registration-id') || '0', 10));
                            if (!rid || rid === '0') return;
                            var hasActive = !!data.states[rid];
                            w.setAttribute('data-session-has-extended', hasActive ? '1' : '0');
                        });
                        refreshSessionControlButtonsByTime();
                    })
                    .catch(function () { });
            }

            document.addEventListener('click', function (e) {
                var stopBtn = e.target.closest('.session-stop-btn');
                if (stopBtn) {
                    var regId = stopBtn.getAttribute('data-registration-id');
                    if (!regId) return;
                    if (!confirm('Stop this session now? This will mark it as interrupted and send it to Front Desk reschedule queue.')) return;
                    var fdStop = new FormData();
                    fdStop.append('registration_id', regId);
                    fetch('stop_specialist_session.php', { method: 'POST', body: fdStop, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data && data.ok) {
                                removeSessionRowByRegId(regId);
                                refreshSessionControlButtonsByTime();
                                alert(data.message || 'Session stopped and sent to reschedule queue.');
                            } else {
                                alert((data && data.message) ? data.message : 'Could not stop session.');
                            }
                        })
                        .catch(function () { alert('Request failed.'); });
                    return;
                }

                var extendBtn = e.target.closest('.extend-session-btn');
                if (extendBtn) {
                    var regIdEx = extendBtn.getAttribute('data-registration-id');
                    if (!regIdEx) return;
                    if (!confirm('Extend this session to the next department slot?')) return;
                    var fdEx = new FormData();
                    fdEx.append('registration_id', regIdEx);
                    fetch('extend_specialist_session.php', { method: 'POST', body: fdEx, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data && data.ok) {
                                var wrap = nearestSessionActionWrapFrom(extendBtn);
                                if (wrap) {
                                    wrap.setAttribute('data-session-has-extended', '1');
                                }
                                refreshSessionControlButtonsByTime();
                                alert(data.message || 'Session extended.');
                            } else {
                                alert((data && data.message) ? data.message : 'Could not extend session.');
                            }
                        })
                        .catch(function () { alert('Request failed.'); });
                }
            });

            refreshSessionControlButtonsByTime();
            setInterval(refreshSessionControlButtonsByTime, 15000);
            refreshSessionExtensionStatesFromServer();
            setInterval(refreshSessionExtensionStatesFromServer, 30000);
        });
    </script>

    <script>
        (function () {
            var bell = document.getElementById('notificationBell');
            var badge = document.getElementById('notificationBadge');
            var panel = document.getElementById('notificationPanel');
            var listEl = document.getElementById('notificationList');
            var loadingEl = document.getElementById('notificationLoading');
            var emptyEl = document.getElementById('notificationEmpty');
            var closeBtn = document.getElementById('notificationPanelClose');
            if (!bell || !badge || !panel || !listEl) return;

            var cachedMessages = [];
            function fetchNotifications() {
                var xhr = new XMLHttpRequest();
                xhr.open('GET', 'api_get_notifications.php');
                xhr.onload = function () {
                    if (xhr.status !== 200) return;
                    try {
                        var data = JSON.parse(xhr.responseText);
                        if (!data.ok) return;
                        cachedMessages = data.messages || [];
                        var unread = data.unread_count || 0;
                        if (unread > 0) {
                            badge.textContent = unread > 99 ? '99+' : String(unread);
                            badge.classList.remove('hidden');
                            bell.classList.add('notification-bell-unread');
                        } else {
                            badge.classList.add('hidden');
                            bell.classList.remove('notification-bell-unread');
                        }
                        renderList();
                    } catch (e) { }
                };
                xhr.send();
            }
            function renderList() {
                if (loadingEl) loadingEl.classList.add('hidden');
                if (cachedMessages.length === 0) {
                    if (emptyEl) emptyEl.classList.remove('hidden');
                    listEl.querySelectorAll('.notif-item').forEach(function (n) { n.remove(); });
                    return;
                }
                if (emptyEl) emptyEl.classList.add('hidden');
                listEl.querySelectorAll('.notif-item').forEach(function (n) { n.remove(); });
                cachedMessages.forEach(function (msg) {
                    var isUnread = !msg.read_at;
                    var src = msg.source || 'system';
                    var div = document.createElement('div');
                    div.className = 'notif-item p-3 rounded-lg border ' + (isUnread ? 'bg-blue-50 border-blue-200' : 'bg-white border-slate-200');
                    div.setAttribute('data-id', msg.id);
                    div.setAttribute('data-source', src);
                    var bodyShort = (msg.body || '').replace(/</g, '&lt;').substring(0, 120) + (msg.body && msg.body.length > 120 ? '…' : '');
                    var bodyFull = (msg.body || '').replace(/</g, '&lt;').replace(/\n/g, '<br>');
                    var readBtnHtml = isUnread
                        ? '<button type="button" class="notif-read-btn mt-2 px-3 py-1 rounded-lg bg-[#005af5] text-white text-xs font-bold hover:bg-blue-700">Read</button>'
                        : '';
                    div.innerHTML = '<p class="font-medium text-[#0a192f] text-sm">' + (msg.subject || 'No subject').replace(/</g, '&lt;') + '</p>' +
                        '<p class="notif-body-short text-slate-500 text-xs mt-1">' + bodyShort + '</p>' +
                        '<p class="notif-body-full text-slate-500 text-xs mt-1 hidden whitespace-pre-wrap">' + bodyFull + '</p>' +
                        '<p class="text-slate-500 text-xs mt-1">' + (msg.sender_name || '').replace(/</g, '&lt;') + ' · ' + (msg.created_at || '').replace(/</g, '&lt;') + '</p>' +
                        readBtnHtml;
                    div.style.cursor = 'default';
                    div.addEventListener('click', function (ev) {
                        if (ev.target && ev.target.classList && ev.target.classList.contains('notif-read-btn')) return;
                        var shortP = div.querySelector('.notif-body-short');
                        var fullP = div.querySelector('.notif-body-full');
                        if (shortP && fullP) {
                            var showingFull = !fullP.classList.contains('hidden');
                            if (showingFull) { shortP.classList.remove('hidden'); fullP.classList.add('hidden'); }
                            else { shortP.classList.add('hidden'); fullP.classList.remove('hidden'); }
                        }
                    });
                    var readBtn = div.querySelector('.notif-read-btn');
                    if (readBtn) {
                        readBtn.addEventListener('click', function (ev) {
                            ev.stopPropagation();
                            markRead(msg.id, src, function () {
                                msg.read_at = '1';
                                div.classList.remove('bg-blue-50', 'border-blue-200');
                                div.classList.add('bg-white', 'border-slate-200');
                                readBtn.remove();
                                fetchNotifications();
                            });
                        });
                    }
                    listEl.appendChild(div);
                });
            }
            function markRead(messageId, source, onDone) {
                var form = new FormData();
                form.append('message_id', messageId);
                form.append('source', source || 'system');
                var xhr = new XMLHttpRequest();
                xhr.open('POST', 'api_mark_message_read.php');
                xhr.onload = function () {
                    if (onDone) onDone();
                };
                xhr.onerror = function () {
                    if (onDone) onDone();
                };
                xhr.send(form);
            }
            function markAllNotificationsRead(done) {
                var x = new XMLHttpRequest();
                x.open('POST', 'api_mark_all_notifications_read.php');
                x.onload = function () { if (done) done(); };
                x.onerror = function () { if (done) done(); };
                x.send();
            }
            bell.addEventListener('click', function (e) {
                e.stopPropagation();
                if (panel.classList.contains('hidden')) {
                    if (loadingEl) loadingEl.classList.remove('hidden');
                    if (emptyEl) emptyEl.classList.add('hidden');
                    listEl.querySelectorAll('.notif-item').forEach(function (n) { n.remove(); });
                    markAllNotificationsRead(function () {
                        fetchNotifications();
                        panel.classList.remove('hidden');
                    });
                } else {
                    panel.classList.add('hidden');
                }
            });
            if (closeBtn) closeBtn.addEventListener('click', function () { panel.classList.add('hidden'); });
            document.addEventListener('click', function (e) {
                if (panel && !panel.classList.contains('hidden') && !panel.contains(e.target) && !bell.contains(e.target)) panel.classList.add('hidden');
            });
            setInterval(fetchNotifications, 30000);
            fetchNotifications();
        })();
    </script>

    <script>
        (function () {
            var kpiCard = document.getElementById('appointmentsKpiCard');
            var kpiModal = document.getElementById('appointmentsKpiModal');
            var kpiModalClose = document.getElementById('appointmentsKpiModalClose');

            var cancelModal = document.getElementById('appointmentCancelReasonModal');
            var cancelModalClose = document.getElementById('appointmentCancelReasonModalClose');
            var cancelBtnClose = document.getElementById('appointmentCancelReasonBtnClose');
            var cancelConfirmBtn = document.getElementById('appointmentCancelReasonConfirmBtn');
            var cancelReasonInput = document.getElementById('appointmentCancelReasonInput');
            var cancelReasonMsg = document.getElementById('appointmentCancelReasonMsg');
            var cancelHiddenRegId = document.getElementById('appointmentCancelReasonRegId');

            function openEl(el) { if (el) el.classList.remove('hidden'); }
            function closeEl(el) { if (el) el.classList.add('hidden'); }

            if (kpiCard && kpiModal) {
                kpiCard.addEventListener('click', function () { openEl(kpiModal); });
            }
            if (kpiModalClose) {
                kpiModalClose.addEventListener('click', function () { closeEl(kpiModal); });
            }
            document.querySelectorAll('.js-close-appointments-kpi').forEach(function (el) {
                el.addEventListener('click', function () { closeEl(kpiModal); });
            });

            function openCancelModal(regId) {
                if (!cancelModal) return;
                if (cancelHiddenRegId) cancelHiddenRegId.value = String(regId || '');
                if (cancelReasonInput) cancelReasonInput.value = '';
                if (cancelReasonMsg) { cancelReasonMsg.classList.add('hidden'); cancelReasonMsg.textContent = ''; }
                if (cancelConfirmBtn) cancelConfirmBtn.disabled = true;
                openEl(cancelModal);
            }

            document.querySelectorAll('.appointments-kpi-cancel-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var rid = btn.getAttribute('data-registration-id') || '';
                    if (rid) openCancelModal(rid);
                });
            });

            if (cancelModalClose) cancelModalClose.addEventListener('click', function () { closeEl(cancelModal); });
            if (cancelBtnClose) cancelBtnClose.addEventListener('click', function () { closeEl(cancelModal); });
            document.querySelectorAll('.js-close-appointment-cancel-reason').forEach(function (el) {
                el.addEventListener('click', function () { closeEl(cancelModal); });
            });

            if (cancelReasonInput && cancelConfirmBtn) {
                cancelReasonInput.addEventListener('input', function () {
                    cancelConfirmBtn.disabled = !String(cancelReasonInput.value || '').trim();
                });
            }

            if (cancelConfirmBtn) {
                cancelConfirmBtn.addEventListener('click', function () {
                    var regId = cancelHiddenRegId ? cancelHiddenRegId.value : '';
                    var reason = cancelReasonInput ? cancelReasonInput.value : '';
                    reason = String(reason || '').trim();
                    if (!regId) return;
                    if (!reason) {
                        if (cancelReasonMsg) {
                            cancelReasonMsg.textContent = 'Reason is required.';
                            cancelReasonMsg.classList.remove('hidden');
                        }
                        return;
                    }

                    cancelConfirmBtn.disabled = true;
                    var fd = new FormData();
                    fd.append('registration_id', regId);
                    fd.append('require_reason', '1');
                    fd.append('reason', reason);

                    fetch('cancel_session_allocation.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data.ok) {
                                closeEl(cancelModal);
                                if (kpiModal) closeEl(kpiModal);
                                window.location.reload();
                            } else {
                                if (cancelReasonMsg) {
                                    cancelReasonMsg.textContent = data.message || 'Could not cancel appointment.';
                                    cancelReasonMsg.classList.remove('hidden');
                                }
                                cancelConfirmBtn.disabled = false;
                            }
                        })
                        .catch(function () {
                            if (cancelReasonMsg) {
                                cancelReasonMsg.textContent = 'Request failed.';
                                cancelReasonMsg.classList.remove('hidden');
                            }
                            cancelConfirmBtn.disabled = false;
                        });
                });
            }
        })();
    </script>

    <script>
        // ---- Session Countdown Timer ----
        (function () {
            window.stopSession = function (regId, btn) {
                if (!confirm("Are you sure you want to stop this session early? This will resolve it immediately.")) return;
                btn.disabled = true;
                var fd = new FormData();
                fd.append('registration_id', regId);
                fetch('stop_specialist_session.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        alert(data.message || 'Session Stopped');
                        window.location.reload();
                    }).catch(function () { alert("Error connecting to server."); btn.disabled = false; });
            };

            window.extendSession = function (regId, btn) {
                var isSnc = btn.getAttribute('data-is-snc') === '1';
                var isPhysio = btn.getAttribute('data-is-physio') === '1';

                if (isSnc) {
                    // Show S&C Modal
                    var modal = document.getElementById('sncExtendModal');
                    modal.classList.remove('hidden');

                    var backdrop = document.getElementById('sncExtendBackdrop');
                    var cancelBtn = document.getElementById('sncExtendCancel');

                    var closeModal = function () { modal.classList.add('hidden'); };
                    backdrop.onclick = closeModal;
                    cancelBtn.onclick = closeModal;

                    document.querySelectorAll('.snc-dur-btn').forEach(function (dbtn) {
                        dbtn.onclick = function () {
                            var mins = dbtn.getAttribute('data-mins');
                            performExtension(regId, btn, mins);
                            closeModal();
                        };
                    });
                } else {
                    // Default/Physio behavior
                    var msg = isPhysio ? "Extend this session by 30 minutes?" : "Are you sure you want to extend this session?";
                    if (!confirm(msg)) return;
                    performExtension(regId, btn, 0);
                }
            };

            window.showAthleteHistory = function (regId) {
                var modal = document.getElementById('historyModal');
                var container = document.getElementById('historyList');
                var title = document.getElementById('historyModalTitle');

                modal.classList.remove('hidden');
                container.innerHTML = '<div class="flex justify-center p-8"><div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div></div>';

                fetch('ajax_get_athlete_session_history.php?registration_id=' + regId)
                    .then(function (r) {
                        if (!r.ok) {
                            throw new Error('HTTP ' + r.status);
                        }
                        return r.json();
                    })
                    .then(function (data) {
                        if (!data.ok) {
                            container.innerHTML = '<p class="text-center text-slate-500 p-8">' + (data.message || 'Error loading history.') + '</p>';
                            return;
                        }
                        title.textContent = 'Session History: ' + data.full_name;
                        if (!data.history || data.history.length === 0) {
                            container.innerHTML = '<p class="text-center text-slate-500 p-8">No previous sessions found.</p>';
                            return;
                        }

                        var html = '<div class="space-y-3">';
                        data.history.forEach(function (h) {
                            var statusColor = h.status === 'Completed' ? 'text-emerald-600 bg-emerald-50' : 'text-slate-600 bg-slate-50';
                            html += '<div class="p-4 rounded-xl border border-slate-100 hover:bg-slate-50 transition">' +
                                '<div class="flex justify-between items-start mb-2">' +
                                '<span class="text-xs font-black uppercase tracking-widest text-slate-400">' + h.date + '</span>' +
                                '<span class="text-[10px] font-bold px-2 py-0.5 rounded-full ' + statusColor + '">' + h.status + '</span>' +
                                '</div>' +
                                '<div class="flex justify-between items-center">' +
                                '<div>' +
                                '<p class="text-sm font-bold text-slate-800">' + (h.dept || h.purpose || 'Session') + '</p>' +
                                '<p class="text-xs text-slate-500">' + (h.purpose || 'Duration') + '</p>' +
                                '</div>' +
                                '<div class="text-right">' +
                                '<p class="text-xs font-bold text-blue-600">' + h.time + '</p>' +
                                '<p class="text-[10px] text-slate-400">' + h.duration + '</p>' +
                                '</div>' +
                                '</div>' +
                                '</div>';
                        });
                        html += '</div>';
                        container.innerHTML = html;
                    })
                    .catch(function (err) {
                        container.innerHTML = '<div class="text-center p-8"><p class="text-red-500 mb-2">Failed to connect to server.</p><p class="text-[10px] text-slate-400">' + err.message + '</p></div>';
                    });
            }

            window.closeHistoryModal = function () {
                document.getElementById('historyModal').classList.add('hidden');
            }

            function performExtension(regId, btn, duration) {
                var row = btn ? btn.closest('.js-session-countdown-row') : null;
                var actionWrap = btn ? btn.closest('.specialist-session-actions') : null;
                btn.disabled = true;
                if (row) {
                    row.setAttribute('data-extension-pending', '1');
                }
                if (actionWrap) {
                    actionWrap.setAttribute('data-session-has-extended', '1');
                }
                var fd = new FormData();
                fd.append('registration_id', regId);
                if (duration > 0) fd.append('duration', duration);

                fetch('extend_specialist_session.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (res) {
                        return res.text().then(function (text) {
                            try { return JSON.parse(text); }
                            catch (e) { throw new Error("JSON Parse Error: " + text.substring(0, 300)); }
                        });
                    })
                    .then(function (data) {
                        if (row) {
                            row.setAttribute('data-extension-pending', '0');
                        }
                        if (data.ok) {
                            alert(data.message || 'Session extended.');
                            console.log("New End Time Received:", data.extended_end_ts);
                            // Automatically update the timer
                            if (data.extended_end_ts) {
                                if (row) {
                                    row.setAttribute('data-end-ts', String(data.extended_end_ts));
                                    row.setAttribute('data-extension-active', '1');
                                    row.setAttribute('data-kpi-completed', '0'); // Safety to prevent updateTimers from hiding row
                                    var completedEl = row.querySelector('.session-completed-label');
                                    if (completedEl) completedEl.classList.add('hidden');
                                    var countdownEl = row.querySelector('.session-countdown');
                                    if (countdownEl) countdownEl.classList.remove('hidden');
                                    // Force immediate timer refresh
                                    if (typeof updateTimers === 'function') updateTimers();
                                }
                                if (actionWrap) {
                                    actionWrap.setAttribute('data-session-has-extended', '1');
                                    actionWrap.setAttribute('data-session-end-ts', String(Math.round(Number(data.extended_end_ts) / 1000)));
                                }
                                refreshTimerExtensionStatesFromServer();
                            } else {
                                window.location.reload();
                            }
                        } else {
                            alert(data.message || 'Error extending session.');
                            btn.disabled = false;
                        }
                    }).catch(function (error) {
                        if (row) {
                            row.setAttribute('data-extension-pending', '0');
                        }
                        alert("Server error details: " + error.message);
                        btn.disabled = false;
                    });
            }

            function refreshTimerExtensionStatesFromServer() {
                function toTsMs(value) {
                    var n = Number(value);
                    if (!isFinite(n) || n <= 0) return 0;
                    if (n < 100000000000) n = n * 1000;
                    return Math.round(n);
                }

                var rows = Array.prototype.slice.call(document.querySelectorAll('.js-session-countdown-row'));
                if (!rows.length) return;

                var ids = [];
                var sessionKeys = [];

                rows.forEach(function (row) {
                    var regId = parseInt(row.getAttribute('data-reg-id') || '0', 10);
                    var startMs = toTsMs(row.getAttribute('data-start-ts') || '0');
                    if (!regId || !startMs) return;

                    ids.push(regId);

                    var dt = new Date(startMs);
                    if (isNaN(dt.getTime())) return;
                    var yyyy = dt.getFullYear();
                    var mm = String(dt.getMonth() + 1).padStart(2, '0');
                    var dd = String(dt.getDate()).padStart(2, '0');
                    var hh = String(dt.getHours()).padStart(2, '0');
                    var mi = String(dt.getMinutes()).padStart(2, '0');
                    var ss = String(dt.getSeconds()).padStart(2, '0');
                    sessionKeys.push(String(regId) + '|' + (yyyy + '-' + mm + '-' + dd + ' ' + hh + ':' + mi + ':' + ss));
                });

                ids = ids.filter(function (v, i, a) { return a.indexOf(v) === i; });
                if (!ids.length) return;

                var url = 'get_session_extension_states.php?registration_ids=' + encodeURIComponent(ids.join(','));
                if (sessionKeys.length) {
                    url += '&session_keys=' + encodeURIComponent(sessionKeys.join(','));
                }

                fetch(url, { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data || !data.ok) return;

                        rows.forEach(function (row) {
                            var regId = String(parseInt(row.getAttribute('data-reg-id') || '0', 10));
                            if (!regId || regId === '0') return;

                            var hasActiveExtension = !!(data.states && data.states[regId]);
                            row.setAttribute('data-extension-active', hasActiveExtension ? '1' : '0');

                            var endTs = data.end_times && data.end_times[regId] ? toTsMs(data.end_times[regId]) : 0;
                            if (endTs > 0) {
                                row.setAttribute('data-end-ts', String(endTs));
                                row.setAttribute('data-kpi-completed', '0');
                                var completedEl = row.querySelector('.session-completed-label');
                                if (completedEl) completedEl.classList.add('hidden');
                            }
                        });

                        updateTimers();
                    })
                    .catch(function () { });
            }

            function updateTimers() {
                function toTsMs(value) {
                    var n = Number(value);
                    if (!isFinite(n) || n <= 0) return 0;
                    if (n < 100000000000) n = n * 1000;
                    return Math.round(n);
                }

                var now = Date.now();
                var rows = document.querySelectorAll('.js-session-countdown-row');
                rows.forEach(function (row) {
                    var kpiCompleted = row.getAttribute('data-kpi-completed') === '1';
                    var extensionPending = row.getAttribute('data-extension-pending') === '1';
                    var startTs = toTsMs(row.getAttribute('data-start-ts') || '0');
                    var endTs = toTsMs(row.getAttribute('data-end-ts') || '0');
                    if (kpiCompleted || startTs === 0 || endTs === 0) return;

                    var countdownEl = row.querySelector('.session-countdown');
                    var completedEl = row.querySelector('.session-completed-label');
                    var stopBtn = row.querySelector('.btn-stop-session');
                    var extendBtn = row.querySelector('.btn-extend-session');

                    var isExtended = row.getAttribute('data-extension-active') === '1' || row.getAttribute('data-extension-pending') === '1';

                    if (!countdownEl || !completedEl) return;

                    if (extensionPending) {
                        countdownEl.textContent = 'Updating...';
                        countdownEl.classList.remove('hidden');
                        completedEl.classList.add('hidden');
                        if (stopBtn) stopBtn.classList.add('hidden');
                        if (extendBtn) extendBtn.classList.add('hidden');
                    } else if (now >= startTs && now < endTs) {
                        var diff = endTs - now;
                        var totalSeconds = Math.floor(diff / 1000);
                        var m = Math.floor(totalSeconds / 60);
                        var s = totalSeconds % 60;
                        countdownEl.textContent = '⏳ ' + m.toString().padStart(2, '0') + ':' + s.toString().padStart(2, '0');
                        countdownEl.classList.remove('hidden');
                        completedEl.classList.add('hidden');

                        // Show Stop Session during first 15 mins
                        if (stopBtn) {
                            if (now <= startTs + (15 * 60 * 1000)) stopBtn.classList.remove('hidden');
                            else stopBtn.classList.add('hidden');
                        }

                        // Show Extend Session during last 15 mins
                        if (extendBtn) {
                            if (now >= endTs - (15 * 60 * 1000)) extendBtn.classList.remove('hidden');
                            else extendBtn.classList.add('hidden');
                        }
                    } else if (now >= endTs) {
                        if (isExtended) {
                            // If extended but time passed, show Pending Note or similar?
                            // For now, keep it live if JS thinks it's extended
                            countdownEl.classList.add('hidden');
                            completedEl.textContent = '⏳ Extended Session ended';
                            completedEl.classList.remove('hidden');
                        } else {
                            countdownEl.classList.add('hidden');
                            completedEl.textContent = '✅ Completed';
                            completedEl.classList.remove('hidden');
                        }
                        if (stopBtn) stopBtn.classList.add('hidden');
                        if (extendBtn) extendBtn.classList.add('hidden');
                    }
                });
            }

            refreshTimerExtensionStatesFromServer();
            updateTimers();
            setInterval(refreshTimerExtensionStatesFromServer, 30000);
            setInterval(updateTimers, 1000);
        })();
    </script>

    <script>
        // ---- Allocation Badge Real-time Polling ----
        (function () {
            function setBadge(el, count) {
                if (!el) return;
                if (count > 0) {
                    el.textContent = '🔴 ' + (count > 99 ? '99+' : count);
                    el.classList.remove('hidden');
                } else {
                    el.classList.add('hidden');
                }
            }

            window.__specialistQueueBadgeInitial = <?php echo (int) $specialist_role_badge_count; ?>;
            window.__lastCounsellorPollCount = 0;

            window.applySpecialistWorkspaceBadges = function (counsellorCount) {
                var spec = window.__specialistQueueBadgeInitial || 0;
                var c = counsellorCount || 0;
                window.__lastCounsellorPollCount = c;
                setBadge(document.getElementById('badge-tab-specialist'), spec);
                setBadge(document.getElementById('badge-subtab-allotted'), spec);
                setBadge(document.getElementById('badge-sidebar-workspace'), spec + c);
            };

            window.clearSpecialistQueueBadgeUI = function () {
                window.__specialistQueueBadgeInitial = 0;
                window.applySpecialistWorkspaceBadges(window.__lastCounsellorPollCount || 0);
            };

            function updateAllocationBadges() {
                fetch('ajax_get_allocation_counts.php', { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        window.applySpecialistWorkspaceBadges(d.counsellor || 0);
                        setBadge(document.getElementById('badge-tab-counsellor'), d.counsellor || 0);
                        setBadge(document.getElementById('badge-subtab-dept'), d.specialist_department || 0);
                        setBadge(document.getElementById('badge-subtab-appt'), d.specialist_requests || 0);
                    })
                    .catch(function () { /* silently fail — don't break the UI */ });
            }

            updateAllocationBadges();
            setInterval(updateAllocationBadges, 30000);
        })();
    </script>

    <script>
        // Fallback tab handlers for role tabs + patient subtabs.
        // Keeps UI interactive even if the main dashboard script exits early.
        document.addEventListener('DOMContentLoaded', function () {
            if (window.__specialistRoleTabsReady) return;
            var mentorBtn = document.getElementById('tabMentor');
            var counsellorBtn = document.getElementById('tabCounsellor');
            var specialistBtn = document.getElementById('tabSpecialist');

            var specialistPanel = document.getElementById('content-specialist');
            var counsellorPanel = document.getElementById('content-counsellor');

            var patientTabAllotted = document.getElementById('patientTabAllotted');
            var patientTabDept = document.getElementById('patientTabDept');
            var patientTabAppt = document.getElementById('patientTabApptRequests');

            var patientListAllotted = document.getElementById('patientListAllotted');
            var patientListDept = document.getElementById('patientListDept');
            var patientListAppt = document.getElementById('patientListApptRequests');

            var roleActiveClasses = ['bg-white', 'text-slate-900', 'shadow-sm'];
            var roleInactiveClasses = ['text-slate-500', 'hover:text-slate-800'];
            var patientActiveClasses = ['tab-active'];
            var patientInactiveClasses = ['tab-inactive'];

            function setClasses(el, onClasses, offClasses, active) {
                if (!el) return;
                if (active) {
                    offClasses.forEach(function (c) { el.classList.remove(c); });
                    onClasses.forEach(function (c) { el.classList.add(c); });
                } else {
                    onClasses.forEach(function (c) { el.classList.remove(c); });
                    offClasses.forEach(function (c) { el.classList.add(c); });
                }
            }

            function showRole(role) {
                if (specialistPanel) specialistPanel.classList.add('hidden');
                if (counsellorPanel) counsellorPanel.classList.add('hidden');

                setClasses(specialistBtn, roleActiveClasses, roleInactiveClasses, role === 'specialist');
                setClasses(counsellorBtn, roleActiveClasses, roleInactiveClasses, role === 'counsellor');
                setClasses(mentorBtn, roleActiveClasses, roleInactiveClasses, role === 'mentor');

                if (role === 'counsellor') {
                    if (counsellorPanel) counsellorPanel.classList.remove('hidden');
                    if (window.history && window.history.replaceState) {
                        var counsellorUrl = new URL(window.location.href);
                        counsellorUrl.searchParams.set('role', 'counsellor');
                        counsellorUrl.hash = '';
                        window.history.replaceState({}, '', counsellorUrl.toString());
                    }
                } else if (role === 'specialist') {
                    if (specialistPanel) specialistPanel.classList.remove('hidden');
                    if (window.history && window.history.replaceState) {
                        var specialistUrl = new URL(window.location.href);
                        specialistUrl.searchParams.set('role', 'specialist');
                        specialistUrl.hash = '';
                        window.history.replaceState({}, '', specialistUrl.toString());
                    }
                }
            }

            function showPatientPanel(tab, panel) {
                [patientListAllotted, patientListDept, patientListAppt].forEach(function (p) {
                    if (p) p.classList.add('hidden');
                });
                [patientTabAllotted, patientTabDept, patientTabAppt].forEach(function (t) {
                    if (!t) return;
                    var ind = t.querySelector('.tab-active-indicator');
                    if (t === tab) {
                        t.classList.remove('tab-inactive');
                        t.classList.add('tab-active');
                        if (ind) ind.classList.remove('hidden');
                    } else {
                        t.classList.remove('tab-active');
                        t.classList.add('tab-inactive');
                        if (ind) ind.classList.add('hidden');
                    }
                });
                if (panel) panel.classList.remove('hidden');
            }

            if (mentorBtn) {
                mentorBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    window.location.href = 'specialist_interns.php?filter=interns-list#interns-list';
                });
            }

            if (counsellorBtn) {
                counsellorBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    showRole('counsellor');
                });
            }

            if (specialistBtn) {
                specialistBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    showRole('specialist');
                });
            }

            if (patientTabAllotted) {
                patientTabAllotted.addEventListener('click', function (e) {
                    e.preventDefault();
                    showPatientPanel(patientTabAllotted, patientListAllotted);
                });
            }

            if (patientTabDept) {
                patientTabDept.addEventListener('click', function (e) {
                    e.preventDefault();
                    showPatientPanel(patientTabDept, patientListDept);
                });
            }

            if (patientTabAppt) {
                patientTabAppt.addEventListener('click', function (e) {
                    e.preventDefault();
                    showPatientPanel(patientTabAppt, patientListAppt);
                });
            }

            var fallbackRoleParam = new URLSearchParams(window.location.search || '').get('role');
            var fallbackHash = (window.location.hash || '').replace('#', '');
            if (fallbackRoleParam === 'counsellor' || fallbackHash === 'counsellor') {
                showRole('counsellor');
            } else {
                showRole('specialist');
            }
        });
    </script>

    <!-- Client Session History Modal -->
    <div id="historyModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeHistoryModal()"></div>
        <div
            class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden transform transition-all flex flex-col max-h-[85vh]">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                <h3 id="historyModalTitle" class="text-xl font-bold text-slate-800">Session History</h3>
                <button type="button" onclick="closeHistoryModal()"
                    class="text-slate-400 hover:text-slate-600">✕</button>
            </div>
            <div id="historyList" class="p-6 overflow-y-auto custom-scrollbar flex-1 bg-slate-50/30">
                <!-- Loaded via AJAX -->
            </div>
            <div class="p-4 bg-slate-50 border-t border-slate-100 flex justify-end">
                <button type="button" onclick="closeHistoryModal()"
                    class="px-6 py-2 bg-slate-800 text-white rounded-xl text-sm font-bold hover:bg-slate-900 transition shadow-sm">Close</button>
            </div>
        </div>
    </div>

    <?php // ---- Session Extension Modal for S&C ---- ?>
    <div id="sncExtendModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" id="sncExtendBackdrop"></div>
        <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden transform transition-all">
            <div class="p-6">
                <h3 class="text-xl font-bold text-slate-800 mb-2">Extend S&C Session</h3>
                <p class="text-sm text-slate-500 mb-6">Select the additional duration for this session.</p>
                <div class="grid grid-cols-3 gap-3">
                    <button type="button"
                        class="snc-dur-btn p-3 rounded-xl border-2 border-slate-100 hover:border-blue-500 hover:bg-blue-50 transition font-bold text-slate-700"
                        data-mins="30">30 min</button>
                    <button type="button"
                        class="snc-dur-btn p-3 rounded-xl border-2 border-slate-100 hover:border-blue-500 hover:bg-blue-50 transition font-bold text-slate-700"
                        data-mins="45">45 min</button>
                    <button type="button"
                        class="snc-dur-btn p-3 rounded-xl border-2 border-slate-100 hover:border-blue-500 hover:bg-blue-50 transition font-bold text-slate-700"
                        data-mins="60">60 min</button>
                </div>
            </div>
            <div class="p-4 bg-slate-50 border-t border-slate-100 flex justify-end">
                <button type="button" id="sncExtendCancel"
                    class="px-4 py-2 text-sm font-bold text-slate-500 hover:text-slate-800 transition">Cancel</button>
            </div>
        </div>
    </div>
    <?php
    $conn->close(); ?>
</body>

</html>

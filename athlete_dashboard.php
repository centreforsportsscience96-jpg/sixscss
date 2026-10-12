<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/booking_department_helpers.php';
require_once __DIR__ . '/includes/patient_package_helpers.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

$session_role = rbac_session_effective_role();
if (!rbac_session_is_athlete_or_visitor()) {
    header("Location: login.html");
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$page = $_GET['page'] ?? 'profile';
if (!in_array($page, ['profile', 'appointments', 'scheduler', 'reports'], true)) {
    $page = 'profile';
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

$user_row = null;
$profile_data = null;

$has_users_registration_id = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'")->num_rows > 0;
$user_select_cols = 'id, username, role, created_at';
if ($has_users_registration_id) {
    $user_select_cols .= ', registration_id';
}

if ($user_id > 0) {
    $stmt = $conn->prepare('SELECT ' . $user_select_cols . ' FROM users WHERE id = ? AND role IN (\'Athlete\', \'Visitor\')');
    if ($stmt) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $user_row = $res->fetch_assoc();
            $login_email = trim($user_row['username'] ?? '');

            $reg_id_linked = 0;
            if ($has_users_registration_id && !empty($user_row['registration_id'])) {
                $reg_id_linked = (int) $user_row['registration_id'];
            }

            if ($reg_id_linked > 0) {
                $stmt_reg = $conn->prepare("SELECT * FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor') AND (project_id IS NULL OR project_id = 0) LIMIT 1");
                if ($stmt_reg) {
                    $stmt_reg->bind_param('i', $reg_id_linked);
                    $stmt_reg->execute();
                    $reg_res = $stmt_reg->get_result();
                    if ($reg_res && $reg_res->num_rows > 0) {
                        $profile_data = $reg_res->fetch_assoc();
                    }
                    $stmt_reg->close();
                }
            }

            if ($profile_data === null && $login_email !== '') {
                $email_lower = strtolower($login_email);
                // Prefer the row with the most filled registration fields (avoids picking a newer empty duplicate over the original form submission).
                $stmt_reg = $conn->prepare("SELECT * FROM registrations WHERE LOWER(TRIM(COALESCE(email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor') AND (project_id IS NULL OR project_id = 0) ORDER BY (
                    (CASE WHEN phone IS NOT NULL AND TRIM(phone) != '' THEN 1 ELSE 0 END) +
                    (CASE WHEN dob IS NOT NULL AND TRIM(COALESCE(dob,'')) != '' THEN 1 ELSE 0 END) +
                    (CASE WHEN gender IS NOT NULL AND TRIM(COALESCE(gender,'')) != '' THEN 1 ELSE 0 END) +
                    (CASE WHEN address IS NOT NULL AND TRIM(COALESCE(address,'')) != '' THEN 1 ELSE 0 END) +
                    (CASE WHEN sport_type IS NOT NULL AND TRIM(COALESCE(sport_type,'')) != '' THEN 1 ELSE 0 END) +
                    (CASE WHEN visit_purpose IS NOT NULL AND TRIM(COALESCE(visit_purpose,'')) != '' THEN 1 ELSE 0 END)
                ) DESC, reg_date DESC, id DESC LIMIT 1");
                if ($stmt_reg) {
                    $stmt_reg->bind_param('s', $email_lower);
                    $stmt_reg->execute();
                    $reg_res = $stmt_reg->get_result();
                    if ($reg_res && $reg_res->num_rows > 0) {
                        $profile_data = $reg_res->fetch_assoc();
                    }
                    $stmt_reg->close();
                }
            }
        }
        $stmt->close();
    }
    if ($profile_data !== null) {
        $profile_data = array_change_key_case($profile_data, CASE_LOWER);
    }
}

// For appointments page: load departments, lists, and bookable department
$departments = [];
$my_booking_dept_name = null;
$athlete_appointments_list = [];
$athlete_appointment_requests = [];
$athlete_reg_queue_slot = null;
$pending_extension_prompts = [];
$appt_book_dept_id = 0;
$appt_book_dept_name = '';
$resolved_assigned_staff_id = 0;
if ($page === 'appointments' || $page === 'scheduler') {
    $dept_res = $conn->query("SELECT id, name FROM departments ORDER BY name");
    if ($dept_res && $dept_res->num_rows > 0) {
        while ($d = $dept_res->fetch_assoc()) {
            $departments[] = $d;
        }
    }
    if ($profile_data && !empty($profile_data['id'])) {
        $aid = (int) $profile_data['id'];

        /** After HOD assigns a specialist, registrations.allotted_department_id is cleared — resolve dept from specialist's user.department_id */
        $resolve_dept_from_staff = static function (mysqli $c, int $staffId): array {
            if ($staffId <= 0) {
                return [0, ''];
            }
            $st = $c->prepare("SELECT u.department_id, d.name AS dept_join_name, TRIM(COALESCE(s.department,'')) AS staff_dept_label
                FROM staff s
                INNER JOIN users u ON u.id = s.user_id AND u.role IN ('Specialist','Centre Head')
                LEFT JOIN departments d ON d.id = u.department_id
                WHERE s.staff_id = ? LIMIT 1");
            if (!$st) {
                return [0, ''];
            }
            $st->bind_param('i', $staffId);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$row) {
                return [0, ''];
            }
            $uid = (int) ($row['department_id'] ?? 0);
            $nm = trim((string) ($row['dept_join_name'] ?? ''));
            if ($uid > 0 && $nm !== '') {
                return [$uid, $nm];
            }
            $label = trim((string) ($row['staff_dept_label'] ?? ''));
            if ($label !== '') {
                $d2 = $c->prepare('SELECT id, name FROM departments WHERE TRIM(name) = ? LIMIT 1');
                if ($d2) {
                    $d2->bind_param('s', $label);
                    $d2->execute();
                    $r2 = $d2->get_result()->fetch_assoc();
                    $d2->close();
                    if ($r2) {
                        return [(int) ($r2['id'] ?? 0), trim((string) ($r2['name'] ?? ''))];
                    }
                }
            }
            return [0, ''];
        };

        $alloc = $conn->query("SELECT r.allotted_department_id, d.name FROM registrations r LEFT JOIN departments d ON d.id = r.allotted_department_id WHERE r.id = $aid AND (r.allotted_staff_id IS NULL OR r.allotted_staff_id = 0) LIMIT 1");
        if ($alloc && $alloc->num_rows > 0) {
            $arow = $alloc->fetch_assoc();
            if (!empty($arow['allotted_department_id']) && !empty($arow['name'])) {
                $my_booking_dept_name = $arow['name'];
            }
        }

        // Specialist on registration, or latest non-cancelled appointment (HOD may clear allotted_staff_id on registration after assigning)
        $resolved_assigned_staff_id = (int) ($profile_data['allotted_staff_id'] ?? 0);
        if ($resolved_assigned_staff_id <= 0) {
            $tblAp0 = $conn->query("SHOW TABLES LIKE 'appointments'");
            if ($tblAp0 && $tblAp0->num_rows > 0) {
                $stR0 = $conn->prepare("SELECT staff_id FROM appointments WHERE registration_id = ? AND status != 'Cancelled' AND staff_id IS NOT NULL AND staff_id > 0 ORDER BY start_time DESC LIMIT 1");
                if ($stR0) {
                    $stR0->bind_param('i', $aid);
                    $stR0->execute();
                    $rr0 = $stR0->get_result()->fetch_assoc();
                    $stR0->close();
                    if ($rr0 && (int) ($rr0['staff_id'] ?? 0) > 0) {
                        $resolved_assigned_staff_id = (int) $rr0['staff_id'];
                    }
                }
            }
        }

        $tblAp = $conn->query("SHOW TABLES LIKE 'appointments'");
        if ($tblAp && $tblAp->num_rows > 0) {
            $stAp = $conn->prepare("SELECT a.id, a.staff_id, a.start_time, a.end_time, a.status, a.service_type, d.name AS dept_name, s.full_name AS specialist_name
                FROM appointments a
                LEFT JOIN departments d ON d.id = a.department_id
                LEFT JOIN staff s ON s.staff_id = a.staff_id
                WHERE a.registration_id = ? AND a.status != 'Cancelled'
                ORDER BY a.start_time DESC
                LIMIT 100");
            if ($stAp) {
                $stAp->bind_param('i', $aid);
                $stAp->execute();
                $resAp = $stAp->get_result();
                while ($resAp && ($row = $resAp->fetch_assoc())) {
                    $athlete_appointments_list[] = $row;
                }
                $stAp->close();
            }
        }

        $tblAr = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
        if ($tblAr && $tblAr->num_rows > 0) {
            $stAr = $conn->prepare("SELECT ar.id, ar.requested_date, ar.slot_start_time, ar.slot_end_time, ar.status, ar.created_at, d.name AS dept_name
                FROM appointment_requests ar
                LEFT JOIN departments d ON d.id = ar.department_id
                WHERE ar.registration_id = ?
                ORDER BY ar.created_at DESC
                LIMIT 50");
            if ($stAr) {
                $stAr->bind_param('i', $aid);
                $stAr->execute();
                $resAr = $stAr->get_result();
                while ($resAr && ($row = $resAr->fetch_assoc())) {
                    $athlete_appointment_requests[] = $row;
                }
                $stAr->close();
            }
        }

        $appDate = trim((string) ($profile_data['appointment_date'] ?? ''));
        $appTime = trim((string) ($profile_data['appointment_time'] ?? ''));
        $appStat = trim((string) ($profile_data['appointment_status'] ?? ''));

        $is_app_stale = false;
        if ($appDate !== '' && $appTime !== '') {
            $app_ts = strtotime($appDate . ' ' . $appTime);
            if ($app_ts && $app_ts < (time() - 86400)) {
                $is_app_stale = true;
            }
        }

        if (!$is_app_stale && $appDate !== '' && $appTime !== '' && in_array($appStat, ['Allotted', 'Extended', 'Pending', 'Allocated to Dept'], true)) {
            $specName = '';
            $sid = (int) ($profile_data['allotted_staff_id'] ?? 0);
            if ($sid > 0) {
                $stS = $conn->prepare('SELECT full_name FROM staff WHERE staff_id = ? LIMIT 1');
                if ($stS) {
                    $stS->bind_param('i', $sid);
                    $stS->execute();
                    $rs = $stS->get_result()->fetch_assoc();
                    $stS->close();
                    if ($rs) {
                        $specName = trim((string) ($rs['full_name'] ?? ''));
                    }
                }
            }
            $deptNameQ = '';
            $did = (int) ($profile_data['allotted_department_id'] ?? 0);
            if ($did > 0) {
                $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
                if ($dq) {
                    $dq->bind_param('i', $did);
                    $dq->execute();
                    $dr = $dq->get_result()->fetch_assoc();
                    $dq->close();
                    if ($dr) {
                        $deptNameQ = trim((string) ($dr['name'] ?? ''));
                    }
                }
            }
            if ($deptNameQ === '' && $sid > 0) {
                [, $deptNameQ] = $resolve_dept_from_staff($conn, $sid);
            }
            $athlete_reg_queue_slot = [
                'appointment_date' => $appDate,
                'appointment_time' => $appTime,
                'appointment_status' => $appStat,
                'specialist_name' => $specName,
                'dept_name' => $deptNameQ,
            ];
        }

        // Persistent extension confirmation prompt (shows after original session end until athlete responds).
        $ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
        if ($ext_tbl && $ext_tbl->num_rows > 0) {
            $ext_cols = $conn->query("SHOW COLUMNS FROM session_extensions LIKE 'extension_status'");
            if ($ext_cols && $ext_cols->num_rows > 0) {
                $ext_sql = $conn->prepare("
                    SELECT se.id, se.original_start, se.original_end, se.extended_start, se.extended_end,
                           se.department_name, st.full_name AS specialist_name
                    FROM session_extensions se
                    LEFT JOIN staff st ON st.staff_id = se.staff_id
                    WHERE se.registration_id = ?
                      AND COALESCE(se.extension_status,'pending') = 'pending'
                      AND (se.athlete_responded_at IS NULL OR se.athlete_responded_at = '0000-00-00 00:00:00')
                    ORDER BY se.created_at ASC
                ");
                if ($ext_sql) {
                    $ext_sql->bind_param('i', $aid);
                    $ext_sql->execute();
                    $ext_res = $ext_sql->get_result();
                    while ($ext_res && ($er = $ext_res->fetch_assoc())) {
                        $pending_extension_prompts[] = $er;
                    }
                    $ext_sql->close();
                }
            }
        }

        $refId = (int) ($profile_data['referred_to_department_id'] ?? 0);
        $refName = trim((string) ($profile_data['referred_to_department'] ?? ''));
        if ($refId > 0 && $refName !== '') {
            $appt_book_dept_id = $refId;
            $appt_book_dept_name = $refName;
        } elseif ($refName !== '') {
            $resolvedRefId = booking_resolve_department_id_from_referred_text($conn, $refName);
            if ($resolvedRefId > 0) {
                $appt_book_dept_id = $resolvedRefId;
                $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
                if ($dq) {
                    $dq->bind_param('i', $resolvedRefId);
                    $dq->execute();
                    $dr = $dq->get_result()->fetch_assoc();
                    $dq->close();
                    $appt_book_dept_name = $dr && trim((string) ($dr['name'] ?? '')) !== ''
                        ? trim((string) $dr['name'])
                        : $refName;
                } else {
                    $appt_book_dept_name = $refName;
                }
            }
        }
        if ($appt_book_dept_id <= 0) {
            $allocDeptId = (int) ($profile_data['allotted_department_id'] ?? 0);
            if ($allocDeptId > 0) {
                $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
                if ($dq) {
                    $dq->bind_param('i', $allocDeptId);
                    $dq->execute();
                    $dr = $dq->get_result()->fetch_assoc();
                    $dq->close();
                    if ($dr && trim((string) ($dr['name'] ?? '')) !== '') {
                        $appt_book_dept_id = $allocDeptId;
                        $appt_book_dept_name = trim((string) $dr['name']);
                    }
                }
            }
        }
        if ($appt_book_dept_id <= 0) {
            $staffForDept = (int) ($profile_data['allotted_staff_id'] ?? 0);
            if ($staffForDept <= 0 && $resolved_assigned_staff_id > 0) {
                $staffForDept = $resolved_assigned_staff_id;
            }
            [$fromStaffDeptId, $fromStaffDeptName] = $resolve_dept_from_staff($conn, $staffForDept);
            if ($fromStaffDeptId > 0 && $fromStaffDeptName !== '') {
                $appt_book_dept_id = $fromStaffDeptId;
                $appt_book_dept_name = $fromStaffDeptName;
            }
        }
    }
}

// Booking eligibility guard: athletes cannot request new slots once package sessions are fully used.
$athlete_pkg_total_sessions = 0;
$athlete_pkg_used_sessions = 0;
$athlete_pkg_limit_reached = false;
if (($session_role ?? '') === 'Athlete' && $profile_data && !empty($profile_data['id'])) {
    $regIdForBooking = (int) ($profile_data['id'] ?? 0);
    $tblPpBooking = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if ($tblPpBooking && $tblPpBooking->num_rows > 0) {
        require_once __DIR__ . '/includes/patient_package_helpers.php';
        $globalCredits = patient_package_get_global_credits($conn, $regIdForBooking);
        $athlete_pkg_total_sessions = $globalCredits['total'];
        $athlete_pkg_used_sessions = $globalCredits['used'];
        if ($athlete_pkg_total_sessions > 0) {
            $athlete_pkg_limit_reached = $athlete_pkg_used_sessions >= $athlete_pkg_total_sessions;
        }
    }
}

// Reports page: counselling label, package wallet (multi-session boxes), specialist-saved reports only
$report_package = null;
$report_package_wallet = null;
$pkg_total_sessions = 0;
$pkg_used_sessions = 0;
$pkg_show_session_boxes = false;
$pkg_extra_locked_boxes = 4;
$athlete_reports_feed = [];
$athlete_counselling_notes_feed = [];
$report_counselling_fd = null;
$pkg_validity_end = null;
if ($page === 'reports' && $profile_data && !empty($profile_data['id'])) {
    try {
        $regIdForReport = (int) $profile_data['id'];

        $tblNotes = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
    if ($tblNotes && $tblNotes->num_rows > 0) {
        $ccForm = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'");
        $hasFormCol = $ccForm && $ccForm->num_rows > 0;
        $ccCnCr = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'created_at'");
        $hasCnCreatedCol = $ccCnCr && $ccCnCr->num_rows > 0;
        if ($hasFormCol) {
            $pkgOrder = $hasCnCreatedCol ? "ORDER BY note_date DESC, created_at DESC" : "ORDER BY note_date DESC";
            $stmtPkg = $conn->prepare("SELECT form_data FROM counselling_notes WHERE registration_id = ? $pkgOrder LIMIT 1");
            if ($stmtPkg) {
                $stmtPkg->bind_param("i", $regIdForReport);
                $stmtPkg->execute();
                $resPkg = $stmtPkg->get_result();
                if ($resPkg && $resPkg->num_rows > 0) {
                    $rowPkg = $resPkg->fetch_assoc();
                    if (!empty($rowPkg['form_data'])) {
                        $fd = is_string($rowPkg['form_data']) ? json_decode($rowPkg['form_data'], true) : $rowPkg['form_data'];
                        if (is_array($fd)) {
                            $report_counselling_fd = $fd;
                            if (!empty($fd['selected_package'])) {
                                $report_package = (string) $fd['selected_package'];
                            }
                        }
                    }
                }
                $stmtPkg->close();
            }
        }
    }

    $tblPp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    $has_pp_created_col = false;
    if ($tblPp && $tblPp->num_rows > 0) {
        $ccPpCr = $conn->query("SHOW COLUMNS FROM patient_packages LIKE 'created_at'");
        $has_pp_created_col = $ccPpCr && $ccPpCr->num_rows > 0;
    }
    if ($tblPp && $tblPp->num_rows > 0) {
        // Latest wallet row (any status / validity) so progress survives after package expires or is completed.
        $stPp = $conn->prepare(
            $has_pp_created_col
                ? 'SELECT package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date, status, created_at FROM patient_packages WHERE registration_id = ? ORDER BY id DESC LIMIT 1'
                : 'SELECT package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date, status FROM patient_packages WHERE registration_id = ? ORDER BY id DESC LIMIT 1'
        );
        if ($stPp) {
            $stPp->bind_param('i', $regIdForReport);
            $stPp->execute();
            $rp = $stPp->get_result();
            if ($rp && ($w = $rp->fetch_assoc())) {
                $report_package_wallet = $w;
                $pt = (int) ($w['physio_total'] ?? 0);
                $stt = (int) ($w['snc_total'] ?? 0);
                $pkt = (int) ($w['psych_total'] ?? 0);
                $pkg_total_sessions = $pt + $stt + $pkt;
                $pkg_used_sessions = (int) ($w['physio_used'] ?? 0) + (int) ($w['snc_used'] ?? 0) + (int) ($w['psych_used'] ?? 0);
                $pn = trim((string) ($w['package_name'] ?? ''));
                if ($pn !== '') {
                    $report_package = $pn;
                }
                $vDateRaw = $w['validity_end_date'] ?? null;
                if ($vDateRaw && $vDateRaw !== '0000-00-00') {
                    $pkg_validity_end = date('M j, Y', strtotime((string)$vDateRaw));
                }
            }
            $stPp->close();
        }
    }

    // NEW: Also check user_packages table (the new IT assignment system) if no valid wallet row found or if wallet is empty
    if ($regIdForReport > 0 && ($report_package_wallet === null || $pkg_total_sessions <= 0)) {
        $stUp = $conn->prepare("
            SELECT up.package_id, p.name as package_name, p.duration_info, up.completed_sessions, up.remaining_sessions 
            FROM user_packages up 
            JOIN packages p ON p.id = up.package_id 
            WHERE up.registration_id = ? 
            ORDER BY up.updated_at DESC LIMIT 1
        ");
        if ($stUp) {
            $stUp->bind_param('i', $regIdForReport);
            if ($stUp->execute()) {
                $rup = $stUp->get_result();
                if ($rup && ($wup = $rup->fetch_assoc())) {
                    $up_name = trim((string)($wup['package_name'] ?? ''));
                    if ($up_name !== '') {
                        $report_package = $up_name;
                        $catalogKey = $up_name;
                        // For the wallet snapshot, we use the sum from duration_info
                        $up_dur = (string)($wup['duration_info'] ?? '');
                        $up_total = patient_package_extract_sessions($up_dur);
                        $pkg_total_sessions = $up_total;
                        $pkg_used_sessions = (int)($wup['completed_sessions'] ?? 0);
                        
                        // Create a dummy wallet row so the rest of the UI works
                        if ($report_package_wallet === null) {
                            $report_package_wallet = [
                                'package_name' => $up_name,
                                'physio_total' => 0, 'snc_total' => 0, 'psych_total' => 0,
                                'physio_used' => 0, 'snc_used' => 0, 'psych_used' => 0,
                                'status' => 'Active'
                            ];
                            // Heuristically assign total to the right bucket for KPI rendering later if needed
                            if (stripos($up_name, 'physio') !== false) $report_package_wallet['physio_total'] = $up_total;
                            elseif (stripos($up_name, 'snc') !== false || stripos($up_name, 'strength') !== false) $report_package_wallet['snc_total'] = $up_total;
                            elseif (stripos($up_name, 'psych') !== false) $report_package_wallet['psych_total'] = $up_total;
                            else $report_package_wallet['snc_total'] = $up_total;
                            
                            $report_package_wallet['physio_used'] = $report_package_wallet['physio_total'] > 0 ? $pkg_used_sessions : 0;
                            $report_package_wallet['snc_used'] = $report_package_wallet['snc_total'] > 0 ? $pkg_used_sessions : 0;
                            $report_package_wallet['psych_used'] = $report_package_wallet['psych_total'] > 0 ? $pkg_used_sessions : 0;
                            $report_package_wallet['created_at'] = (string)($wup['updated_at'] ?? date('Y-m-d H:i:s'));
                        }
                    }
                }
            }
            $stUp->close();
        }
    }

    // If DB totals are missing/zero (legacy row, manual entry) but package name matches billing catalogue, use canonical totals.
    $catalogKey = trim((string) ($report_package ?? ''));
    if ($catalogKey === '' && $report_package_wallet !== null) {
        $catalogKey = trim((string) ($report_package_wallet['package_name'] ?? ''));
    }
    $customTotals = patient_package_custom_totals_from_form_data($report_counselling_fd);
    if ($customTotals !== null) {
        $cat = $customTotals;
    } else {
        $cat = patient_package_catalog_session_totals($catalogKey, $conn);
    }
    $catSum = $cat['physio'] + $cat['snc'] + $cat['psych'];
    if ($catSum > 1 && $pkg_total_sessions <= 1) {
        $pkg_total_sessions = $catSum;
        if ($report_package_wallet !== null) {
            $pkg_used_sessions = min(
                $pkg_total_sessions,
                (int) ($report_package_wallet['physio_used'] ?? 0)
                    + (int) ($report_package_wallet['snc_used'] ?? 0)
                    + (int) ($report_package_wallet['psych_used'] ?? 0)
            );
        } else {
            $pkg_used_sessions = min($pkg_used_sessions, $pkg_total_sessions);
        }
    }

    if ($pkg_total_sessions > 0 && $pkg_used_sessions > $pkg_total_sessions) {
        $pkg_used_sessions = $pkg_total_sessions;
    }
    $pkg_show_session_boxes = $pkg_total_sessions > 1;

    // Tick boxes from completed appointments (not counselling), only after this package wallet row was created (or earliest package row).
    $pkg_started_at_mysql = null;
    if ($report_package_wallet !== null && !empty($report_package_wallet['created_at'])) {
        $pkg_started_at_mysql = (string) $report_package_wallet['created_at'];
    } elseif ($has_pp_created_col ?? false) {
        $minPkg = $conn->query('SELECT MIN(created_at) AS t FROM patient_packages WHERE registration_id = ' . (int) $regIdForReport);
        if ($minPkg && ($mpr = $minPkg->fetch_assoc()) && !empty($mpr['t'])) {
            $pkg_started_at_mysql = (string) $mpr['t'];
        }
    }
    if ($pkg_show_session_boxes && $pkg_total_sessions > 0) {
        $tbl_sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
        if ($tbl_sa && $tbl_sa->num_rows > 0) {
            if ($pkg_started_at_mysql !== null && trim($pkg_started_at_mysql) !== '') {
                $from_prog = patient_package_count_session_allocations($conn, $regIdForReport, $pkg_started_at_mysql);
            } else {
                $from_prog = patient_package_count_session_allocations($conn, $regIdForReport, null);
            }
            $pkg_used_sessions = min($pkg_total_sessions, max(0, $from_prog));
        } elseif ($pkg_started_at_mysql !== null && trim($pkg_started_at_mysql) !== '') {
            $from_prog = patient_package_count_completed_appointments($conn, $regIdForReport, $pkg_started_at_mysql);
            $pkg_used_sessions = min($pkg_total_sessions, max(0, $from_prog));
        } elseif ($report_package_wallet !== null) {
            $from_prog = patient_package_count_completed_appointments($conn, $regIdForReport, null);
            $pkg_used_sessions = min($pkg_total_sessions, max(0, $from_prog));
        }
    }

    $tblCounselling = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
    if ($tblCounselling && $tblCounselling->num_rows > 0) {
        $cn_has_note_text = false;
        $cn_has_refer_to_department = false;
        $cn_has_created_at = false;
        $cn_has_specialist_id = false;
        $cc = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'note_text'");
        if ($cc && $cc->num_rows > 0) $cn_has_note_text = true;
        $cc = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'refer_to_department'");
        if ($cc && $cc->num_rows > 0) $cn_has_refer_to_department = true;
        $cc = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'created_at'");
        if ($cc && $cc->num_rows > 0) $cn_has_created_at = true;
        $cc = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'specialist_id'");
        if ($cc && $cc->num_rows > 0) $cn_has_specialist_id = true;

        $select_note_text = $cn_has_note_text ? "cn.note_text" : "'' AS note_text";
        $select_refer = $cn_has_refer_to_department ? "cn.refer_to_department" : "'' AS refer_to_department";
        $select_created = $cn_has_created_at ? "cn.created_at" : "NULL AS created_at";
        $join_staff = $cn_has_specialist_id ? "LEFT JOIN staff s ON s.staff_id = cn.specialist_id" : "LEFT JOIN staff s ON 1=0";
        $order_by = $cn_has_created_at
            ? "ORDER BY cn.note_date DESC, cn.created_at DESC, cn.id DESC"
            : "ORDER BY cn.note_date DESC, cn.id DESC";

        $stCn = $conn->prepare("
            SELECT
                cn.id,
                cn.note_date,
                $select_note_text,
                $select_refer,
                $select_created,
                COALESCE(s.full_name, '') AS specialist_name
            FROM counselling_notes cn
            $join_staff
            WHERE cn.registration_id = ?
            $order_by
            LIMIT 100
        ");
        if ($stCn) {
            $stCn->bind_param('i', $regIdForReport);
            $stCn->execute();
            $rCn = $stCn->get_result();
            while ($rCn && ($rw = $rCn->fetch_assoc())) {
                $athlete_counselling_notes_feed[] = $rw;
            }
            $stCn->close();
        }
    }

    $pushReport = static function (string $kind, int $id, string $createdAt, string $label, string $specName, string $href): array {
        $ts = strtotime($createdAt) ?: 0;
        return [
            'kind' => $kind,
            'id' => $id,
            'created_at' => $createdAt,
            'label' => $label,
            'specialist_name' => $specName,
            'href' => $href,
            '_ts' => $ts,
        ];
    };

    $tblSncList = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
    if ($tblSncList && $tblSncList->num_rows > 0) {
        $stSncCol = $conn->query("SHOW COLUMNS FROM snc_session_reports LIKE 'training_type'");
        $hasSncTrainingType = $stSncCol && $stSncCol->num_rows > 0;
        $selectTrainingType = $hasSncTrainingType ? "sr.training_type" : "'' AS training_type";

        dept_session_ensure_report_department_column($conn, 'snc_session_reports');
        $stSncList = $conn->prepare("SELECT sr.id, sr.created_at, sr.appointment_id, sr.department_id, $selectTrainingType, COALESCE(s.full_name, '') AS specialist_name FROM snc_session_reports sr LEFT JOIN staff s ON s.staff_id = sr.specialist_id WHERE sr.athlete_id = ? AND sr.specialist_id IS NOT NULL AND sr.specialist_id > 0 ORDER BY sr.created_at DESC LIMIT 100");
        if ($stSncList) {
            $stSncList->bind_param('i', $regIdForReport);
            $stSncList->execute();
            $rsSnc = $stSncList->get_result();
            while ($rsSnc && ($rw = $rsSnc->fetch_assoc())) {
                $dept_name = '';
                $dept_id = (int) ($rw['department_id'] ?? 0);
                if ($dept_id > 0) {
                    $dept_name = dept_session_department_name_by_id($conn, $dept_id);
                }
                if ($dept_name === '' && (int)($rw['appointment_id'] ?? 0) > 0) {
                    [, $dept_name] = dept_session_appointment_department($conn, (int)($rw['appointment_id'] ?? 0));
                }
                if ($dept_name !== '' && !dept_session_kind_matches_name('snc', $dept_name)) {
                    continue;
                }
                $sid = (int) ($rw['id'] ?? 0);
                $stype = trim((string) ($rw['training_type'] ?? ''));
                $typeDisp = $stype !== '' ? str_replace('_', ' ', $stype) : 'S&C session';
                $athlete_reports_feed[] = $pushReport('snc', $sid, (string) ($rw['created_at'] ?? ''), $typeDisp, trim((string) ($rw['specialist_name'] ?? '')), 'snc_report_view.php?report_id=' . $sid . '&source=athlete_reports');
            }
            $stSncList->close();
        }
    }

    $tblPhysio = $conn->query("SHOW TABLES LIKE 'physio_session_reports'");
    $tblPc = $conn->query("SHOW TABLES LIKE 'physio_cases'");
    if ($tblPhysio && $tblPhysio->num_rows > 0 && $tblPc && $tblPc->num_rows > 0) {
        $stPhyCol = $conn->query("SHOW COLUMNS FROM physio_session_reports LIKE 'report_status'");
        $hasPhyReportStatus = $stPhyCol && $stPhyCol->num_rows > 0;
        $selectReportStatus = $hasPhyReportStatus ? "pr.report_status" : "'' AS report_status";

        dept_session_ensure_report_department_column($conn, 'physio_session_reports');
        $stPh = $conn->prepare("SELECT pr.id, pr.created_at, pr.appointment_id, pr.department_id, $selectReportStatus, COALESCE(st.full_name, '') AS specialist_name FROM physio_session_reports pr INNER JOIN physio_cases pc ON pc.id = pr.case_id LEFT JOIN staff st ON st.staff_id = pc.specialist_id WHERE pc.athlete_id = ? AND pc.specialist_id IS NOT NULL AND pc.specialist_id > 0 ORDER BY pr.created_at DESC LIMIT 100");
        if ($stPh) {
            $stPh->bind_param('i', $regIdForReport);
            $stPh->execute();
            $rph = $stPh->get_result();
            while ($rph && ($rw = $rph->fetch_assoc())) {
                $dept_name = '';
                $dept_id = (int) ($rw['department_id'] ?? 0);
                if ($dept_id > 0) {
                    $dept_name = dept_session_department_name_by_id($conn, $dept_id);
                }
                if ($dept_name === '' && (int)($rw['appointment_id'] ?? 0) > 0) {
                    [, $dept_name] = dept_session_appointment_department($conn, (int)($rw['appointment_id'] ?? 0));
                }
                if ($dept_name !== '' && !dept_session_kind_matches_name('physio', $dept_name)) {
                    continue;
                }
                $pid = (int) ($rw['id'] ?? 0);
                $rs = trim((string) ($rw['report_status'] ?? ''));
                $lbl = $rs !== '' ? $rs : 'Physiotherapy session';
                $athlete_reports_feed[] = $pushReport('physio', $pid, (string) ($rw['created_at'] ?? ''), $lbl, trim((string) ($rw['specialist_name'] ?? '')), 'physio_report_view.php?report_id=' . $pid . '&source=athlete_reports');
            }
            $stPh->close();
        }
    }

    $tblPsych = $conn->query("SHOW TABLES LIKE 'psychology_session_reports'");
    if ($tblPsych && $tblPsych->num_rows > 0) {
        dept_session_ensure_report_department_column($conn, 'psychology_session_reports');
        $stPsy = $conn->prepare("SELECT psr.id, psr.created_at, psr.appointment_id, psr.department_id, COALESCE(s.full_name, '') AS specialist_name FROM psychology_session_reports psr LEFT JOIN staff s ON s.staff_id = psr.specialist_id WHERE psr.athlete_id = ? AND psr.specialist_id IS NOT NULL AND psr.specialist_id > 0 ORDER BY psr.created_at DESC LIMIT 100");
        if ($stPsy) {
            $stPsy->bind_param('i', $regIdForReport);
            $stPsy->execute();
            $rpsy = $stPsy->get_result();
            while ($rpsy && ($rw = $rpsy->fetch_assoc())) {
                $dept_name = '';
                $dept_id = (int) ($rw['department_id'] ?? 0);
                if ($dept_id > 0) {
                    $dept_name = dept_session_department_name_by_id($conn, $dept_id);
                }
                if ($dept_name === '' && (int)($rw['appointment_id'] ?? 0) > 0) {
                    [, $dept_name] = dept_session_appointment_department($conn, (int)($rw['appointment_id'] ?? 0));
                }
                if ($dept_name !== '' && !dept_session_kind_matches_name('psych', $dept_name)) {
                    continue;
                }
                $xid = (int) ($rw['id'] ?? 0);
                $athlete_reports_feed[] = $pushReport('psych', $xid, (string) ($rw['created_at'] ?? ''), 'Psychology session', trim((string) ($rw['specialist_name'] ?? '')), 'psychology_report_view.php?report_id=' . $xid . '&source=athlete_reports');
            }
            $stPsy->close();
        }
    }

    $tblNutrition = $conn->query("SHOW TABLES LIKE 'nutrition_session_reports'");
    if ($tblNutrition && $tblNutrition->num_rows > 0) {
        dept_session_ensure_report_department_column($conn, 'nutrition_session_reports');
        $stNut = $conn->prepare("SELECT nsr.id, nsr.created_at, nsr.appointment_id, nsr.department_id, COALESCE(s.full_name, '') AS specialist_name FROM nutrition_session_reports nsr LEFT JOIN staff s ON s.staff_id = nsr.specialist_id WHERE nsr.athlete_id = ? AND nsr.specialist_id IS NOT NULL AND nsr.specialist_id > 0 ORDER BY nsr.created_at DESC LIMIT 100");
        if ($stNut) {
            $stNut->bind_param('i', $regIdForReport);
            $stNut->execute();
            $rnut = $stNut->get_result();
            while ($rnut && ($rw = $rnut->fetch_assoc())) {
                $dept_name = '';
                $dept_id = (int) ($rw['department_id'] ?? 0);
                if ($dept_id > 0) {
                    $dept_name = dept_session_department_name_by_id($conn, $dept_id);
                }
                if ($dept_name === '' && (int)($rw['appointment_id'] ?? 0) > 0) {
                    [, $dept_name] = dept_session_appointment_department($conn, (int)($rw['appointment_id'] ?? 0));
                }
                if ($dept_name !== '' && !dept_session_kind_matches_name('nutrition', $dept_name)) {
                    continue;
                }
                $nid = (int) ($rw['id'] ?? 0);
                $athlete_reports_feed[] = $pushReport('nutrition', $nid, (string) ($rw['created_at'] ?? ''), 'Nutrition session', trim((string) ($rw['specialist_name'] ?? '')), 'nutrition_report_view.php?report_id=' . $nid . '&source=athlete_reports');
            }
            $stNut->close();
        }
    }

        usort($athlete_reports_feed, static function (array $a, array $b): int {
            return ($b['_ts'] <=> $a['_ts']);
        });
    } catch (\Throwable $e) {
        // Output the actual HTTP 500 error cause inline to the user to fix it!
        die('<div style="background:#fff;padding:20px;border:1px solid red;color:red;font-family:monospace;margin:20px;">' . htmlspecialchars((string)$e) . '</div>');
    }
}

// -------- Athlete Notifications --------
$athlete_notifs = [];

if ($profile_data && !empty($profile_data['id'])) {
    $_aid = (int) $profile_data['id'];

    // 1. Upcoming confirmed appointments (next 7 days)
    $nq1 = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($nq1 && $nq1->num_rows > 0) {
        $nq1s = $conn->prepare("SELECT COUNT(*) AS c FROM appointments
            WHERE registration_id = ? AND status NOT IN ('Cancelled','Completed')
            AND start_time >= NOW() AND start_time <= DATE_ADD(NOW(), INTERVAL 7 DAY)");
        if ($nq1s) {
            $nq1s->bind_param('i', $_aid);
            $nq1s->execute();
            $nq1r = $nq1s->get_result()->fetch_assoc();
            $nq1s->close();
            $c1 = (int)($nq1r['c'] ?? 0);
            if ($c1 > 0) {
                $athlete_notifs[] = [
                    'icon'  => '📅',
                    'label' => $c1 . ' upcoming appointment' . ($c1 > 1 ? 's' : '') . ' in the next 7 days',
                    'href'  => 'athlete_dashboard.php?page=appointments',
                    'type'  => 'info',
                ];
            }
        }
    }

    // 2. Pending Booked Appointments
    $nq2 = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($nq2 && $nq2->num_rows > 0) {
        $nq2s = $conn->prepare("SELECT COUNT(*) AS c FROM appointment_requests
            WHERE registration_id = ? AND LOWER(TRIM(status)) = 'pending'");
        if ($nq2s) {
            $nq2s->bind_param('i', $_aid);
            $nq2s->execute();
            $nq2r = $nq2s->get_result()->fetch_assoc();
            $nq2s->close();
            $c2 = (int)($nq2r['c'] ?? 0);
            if ($c2 > 0) {
                $athlete_notifs[] = [
                    'icon'  => '⏳',
                    'label' => $c2 . ' appointment request' . ($c2 > 1 ? 's' : '') . ' awaiting confirmation',
                    'href'  => 'athlete_dashboard.php?page=appointments',
                    'type'  => 'warning',
                ];
            }
        }
    }

    // 3. New session reports (last 7 days)
    $_new_reports = 0;
    foreach (['snc_session_reports' => 'athlete_id', 'physio_session_reports|physio_cases' => '', 'psychology_session_reports' => 'athlete_id'] as $_tbl => $_col) {
        // Simple count per table
    }
    // Count across all report tables added in last 7 days
    $report_tables = [
        ['snc_session_reports', 'athlete_id'],
        ['psychology_session_reports', 'athlete_id'],
    ];
    foreach ($report_tables as [$rtbl, $rcol]) {
        $rchk = $conn->query("SHOW TABLES LIKE '$rtbl'");
        if ($rchk && $rchk->num_rows > 0) {
            $colchk = $conn->query("SHOW COLUMNS FROM `$rtbl` LIKE 'created_at'");
            if ($colchk && $colchk->num_rows > 0) {
                $rqs = $conn->prepare("SELECT COUNT(*) AS c FROM `$rtbl` WHERE `$rcol` = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
                if ($rqs) {
                    $rqs->bind_param('i', $_aid);
                    $rqs->execute();
                    $rqr = $rqs->get_result()->fetch_assoc();
                    $rqs->close();
                    $_new_reports += (int)($rqr['c'] ?? 0);
                }
            }
        }
    }
    if ($_new_reports > 0) {
        $athlete_notifs[] = [
            'icon'  => '📋',
            'label' => $_new_reports . ' new session report' . ($_new_reports > 1 ? 's' : '') . ' available',
            'href'  => 'athlete_dashboard.php?page=reports',
            'type'  => 'success',
        ];
    }

    // 4. Pending session extension prompts
    if (!empty($pending_extension_prompts)) {
        $ec = count($pending_extension_prompts);
        $athlete_notifs[] = [
            'icon'  => '🔔',
            'label' => $ec . ' session extension' . ($ec > 1 ? 's' : '') . ' awaiting your response',
            'href'  => 'athlete_dashboard.php?page=appointments',
            'type'  => 'warning',
        ];
    }

    // 5. Workspace notifications (direct messages, auto-approved extensions, etc.)
    $wn_count = 0;
    $nq5 = $conn->query("SHOW TABLES LIKE 'workspace_notifications'");
    if ($nq5 && $nq5->num_rows > 0) {
        $nq5s = $conn->prepare("
            SELECT w.id, w.title, w.body, w.created_at, mr.read_at
            FROM workspace_notifications w
            LEFT JOIN workspace_notification_reads mr ON mr.notification_id = w.id AND mr.user_id = ?
            WHERE w.recipient_user_id = ?
            ORDER BY w.created_at DESC
            LIMIT 5
        ");
        if ($nq5s) {
            $nq5s->bind_param('ii', $user_id, $user_id);
            $nq5s->execute();
            $nq5r = $nq5s->get_result();
            while ($nq5r && ($wn = $nq5r->fetch_assoc())) {
                $is_unread = empty($wn['read_at']);
                if ($is_unread) $wn_count++;
                
                $athlete_notifs[] = [
                    'icon'  => '🔔',
                    'label' => $wn['title'],
                    'href'  => 'athlete_dashboard.php?page=appointments',
                    'type'  => $is_unread ? 'info' : 'secondary',
                ];
            }
            $nq5s->close();
        }
    }

    require_once __DIR__ . '/includes/athlete_notification_ack_logic.php';
    $snap = athlete_notification_ack_snapshot($conn, $_aid, $pending_extension_prompts, $user_id);
    $ack_athlete = dashboard_notification_ack_get($conn, $user_id, 'athlete');
    $ec = count($pending_extension_prompts);
    $athlete_notif_count = athlete_notification_unread_badge_count($ack_athlete, $snap, $ec);
} else {
    $athlete_notif_count = 0;
}

// Package KPI cards sourced from latest counselling notes form_data.
$athlete_package_kpi_cards = [];
$athlete_package_kpi_title = '';
if ($profile_data && !empty($profile_data['id'])) {
    $kpi_reg_id = (int) ($profile_data['id'] ?? 0);
    if ($kpi_reg_id > 0) {
        // Primary source: package totals stored on athlete record at counselling save time.
        $stored_pkg_name = trim((string)($profile_data['package_selected'] ?? ''));
        $stored_physio = max(0, (int)($profile_data['package_physio_sessions'] ?? 0));
        $stored_snc = max(0, (int)($profile_data['package_snc_sessions'] ?? 0));
        $stored_psych = max(0, (int)($profile_data['package_psych_sessions'] ?? 0));
        if ($stored_pkg_name !== '' || $stored_physio > 0 || $stored_snc > 0 || $stored_psych > 0) {
            $athlete_package_kpi_title = $stored_pkg_name;

            // If this is a catalog package and stored totals are stale (e.g., package mapping changed),
            // recompute from the current helper mapping using package_selected.
            if ($stored_pkg_name !== '' && $stored_pkg_name !== 'Custom_Package') {
                $recomputed = patient_package_catalog_session_totals($stored_pkg_name, $conn);
                if (is_array($recomputed)) {
                    $rePhys = (int)($recomputed['physio'] ?? 0);
                    $reSnc = (int)($recomputed['snc'] ?? 0);
                    $rePsych = (int)($recomputed['psych'] ?? 0);
                    if (($rePhys + $reSnc + $rePsych) > 0) {
                        $stored_physio = $rePhys;
                        $stored_snc = $reSnc;
                        $stored_psych = $rePsych;
                    }
                }
            }

            $physioCredits = patient_package_get_available_credits($conn, $kpi_reg_id, 'physio');
            if ($physioCredits['total'] > 0) {
                $athlete_package_kpi_cards[] = [
                    'department' => 'Physiotherapy', 
                    'total'      => $physioCredits['total'], 
                    'used'       => $physioCredits['used'], 
                    'remaining'  => $physioCredits['remaining']
                ];
            }
            $sncCredits = patient_package_get_available_credits($conn, $kpi_reg_id, 'snc');
            if ($sncCredits['total'] > 0) {
                $athlete_package_kpi_cards[] = [
                    'department' => 'Strength & Conditioning', 
                    'total'      => $sncCredits['total'], 
                    'used'       => $sncCredits['used'], 
                    'remaining'  => $sncCredits['remaining']
                ];
            }
            $psychCredits = patient_package_get_available_credits($conn, $kpi_reg_id, 'psych');
            if ($psychCredits['total'] > 0) {
                $athlete_package_kpi_cards[] = [
                    'department' => 'Psychology', 
                    'total'      => $psychCredits['total'], 
                    'used'       => $psychCredits['used'], 
                    'remaining'  => $psychCredits['remaining']
                ];
            }

        }
    }
}

$display_name = '';
if ($profile_data) {
    $display_name = trim($profile_data['full_name'] ?? '') ?: trim($user_row['username'] ?? '') ?: 'Athlete';
} else {
    $display_name = trim($user_row['username'] ?? '') ?: 'Athlete';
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
    <title>Athlete Dashboard - SPORTS SCIENCE ENGINE</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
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

    <!-- Sidebar (Desktop only) -->
    <aside id="desktop-sidebar"
        class="hidden md:flex w-72 bg-white/40 backdrop-blur-3xl border-r border-white/40 shadow-sm transition-all duration-300 flex-col flex-shrink-0 min-h-0 overflow-hidden z-10 relative">

        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-black tracking-wider text-[#0a192f] flex items-center gap-2 text-center md:text-left">
                SPORTS SCIENCE ENGINE
            </div>
            <p class="text-[10px] text-slate-500 mt-2 text-center md:text-left">Logged in as: <span class="text-[#005af5] font-bold">Athlete</span>
            </p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="athlete_dashboard.php?page=profile"
                class="flex items-center gap-3 px-4 py-3 rounded-lg font-medium transition-all duration-300 transform hover:translate-x-1 <?php echo $page === 'profile' ? 'bg-blue-100 text-[#005af5] shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-white shadow-none'; ?>">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                My Profile
            </a>
            <a href="athlete_dashboard.php?page=appointments"
                class="flex items-center gap-3 px-4 py-3 rounded-lg font-medium transition-all duration-300 transform hover:translate-x-1 <?php echo $page === 'appointments' ? 'bg-blue-100 text-[#005af5] shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-white shadow-none'; ?>">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                Appointments
            </a>
            <a href="athlete_dashboard.php?page=scheduler"
                class="flex items-center gap-3 px-4 py-3 rounded-lg font-medium transition-all duration-300 transform hover:translate-x-1 <?php echo $page === 'scheduler' ? 'bg-blue-100 text-[#005af5] shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-white shadow-none'; ?>">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                Scheduler
            </a>
            <a href="athlete_dashboard.php?page=reports"
                class="flex items-center gap-3 px-4 py-3 rounded-lg font-medium transition-all duration-300 transform hover:translate-x-1 <?php echo $page === 'reports' ? 'bg-blue-100 text-[#005af5] shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-white shadow-none'; ?>">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                Reports
            </a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html"
                class="flex items-center justify-center gap-2 w-full px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition-all duration-300 transform hover:-translate-y-0.5 shadow-sm font-medium">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" /></svg>
                Logout
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-transparent z-40 relative p-4 md:p-6 flex justify-between items-center shrink-0">
            <div class="flex items-center justify-between flex-1 gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-[#0a192f]">
                        <?php echo $page === 'profile' ? 'My Profile' : ($page === 'appointments' ? 'Appointments' : ($page === 'scheduler' ? 'Scheduler' : 'Reports')); ?>
                    </h1>
                    <p class="text-slate-500 text-sm mt-1"><?php echo htmlspecialchars($display_name); ?></p>
                </div>
                <div class="flex items-center gap-3">
                    <!-- Notification Bell -->
                    <div class="relative" id="ath-notif-wrapper">
                        <button id="ath-notif-btn" type="button"
                            class="relative w-10 h-10 flex items-center justify-center rounded-xl border border-slate-200 bg-white/80 backdrop-blur hover:bg-white shadow-sm transition-all"
                            aria-label="Notifications">
                            <svg class="w-5 h-5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                            </svg>
                            <?php if ($athlete_notif_count > 0): ?>
                            <span id="ath-notif-badge" class="absolute -top-1 -right-1 w-5 h-5 flex items-center justify-center rounded-full bg-red-500 text-white text-[10px] font-black shadow">
                                <?php echo min($athlete_notif_count, 9); ?>
                            </span>
                            <?php endif; ?>
                        </button>

                        <!-- Dropdown panel -->
                        <div id="ath-notif-panel"
                            class="absolute right-0 mt-2 w-80 bg-white border border-slate-200 rounded-2xl shadow-2xl z-50 hidden"
                            style="top:100%;">
                            <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                                <p class="text-sm font-bold text-slate-800">Notifications</p>
                            <?php if ($athlete_notif_count > 0): ?>
                            <span id="ath-notif-new-label" class="text-xs font-bold bg-red-100 text-red-600 px-2 py-0.5 rounded-full"><?php echo $athlete_notif_count; ?> new</span>
                            <?php else: ?>
                            <span id="ath-notif-new-label" class="text-xs text-slate-400">All clear</span>
                            <?php endif; ?>
                            </div>
                            <?php if (empty($athlete_notifs)): ?>
                            <div class="px-4 py-6 text-center">
                                <span class="text-3xl block mb-2">✅</span>
                                <p class="text-sm text-slate-400 font-medium">No new notifications</p>
                                <p class="text-xs text-slate-300 mt-1">You're all up to date!</p>
                            </div>
                            <?php else: ?>
                            <ul class="divide-y divide-slate-50 max-h-72 overflow-y-auto">
                                <?php foreach ($athlete_notifs as $n): ?>
                                <?php
                                    $notif_bg = 'bg-slate-100';
                                    if ($n['type'] === 'warning') $notif_bg = 'bg-amber-100';
                                    elseif ($n['type'] === 'info')    $notif_bg = 'bg-blue-100';
                                    elseif ($n['type'] === 'success') $notif_bg = 'bg-green-100';
                                ?>
                                <li>
                                    <a href="<?php echo htmlspecialchars($n['href']); ?>"
                                        class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                                        <span class="w-9 h-9 flex-shrink-0 flex items-center justify-center rounded-xl <?php echo $notif_bg; ?> text-lg"><?php echo $n['icon']; ?></span>
                                        <span class="text-sm text-slate-700 font-medium leading-snug"><?php echo htmlspecialchars($n['label']); ?></span>
                                    </a>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="px-4 py-3 border-t border-slate-100 text-center">
                                <p class="text-xs text-slate-400">Tap a notification to navigate</p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <a href="athlete_dashboard.php?page=scheduler"
                        class="<?php echo $page === 'scheduler' ? 'hidden' : 'inline-flex'; ?> items-center gap-2 px-4 py-2 rounded-lg border border-[#005af5]/20 bg-white text-[#005af5] hover:bg-[#005af5] hover:text-white text-sm font-semibold transition">
                        Scheduler
                    </a>
                </div>
            </div>
        </header>

              <!-- Mobile Navigation (Top-bar) -->
        <nav class="md:hidden bg-white/40 backdrop-blur-3xl border-b border-white/30 px-4 py-2.5 sticky top-0 z-20 overflow-x-auto shadow-sm custom-h-scrollbar shrink-0">

            <div class="flex items-center justify-start gap-3 min-w-max">
                <a href="athlete_dashboard.php?page=profile" 
                    class="flex items-center gap-2 px-5 py-2.5 rounded-2xl text-[11px] font-black uppercase tracking-wider transition-all duration-300 <?php echo $page === 'profile' ? 'bg-[#005af5] text-white shadow-xl shadow-[#005af5]/30' : 'text-slate-600 bg-white/60 border border-white/40 hover:bg-white hover:text-[#005af5]'; ?>">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                    Profile
                </a>
                <a href="athlete_dashboard.php?page=appointments" 
                    class="flex items-center gap-2 px-5 py-2.5 rounded-2xl text-[11px] font-black uppercase tracking-wider transition-all duration-300 <?php echo $page === 'appointments' ? 'bg-[#005af5] text-white shadow-xl shadow-[#005af5]/30' : 'text-slate-600 bg-white/60 border border-white/40 hover:bg-white hover:text-[#005af5]'; ?>">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                    Appointments
                </a>
                <a href="athlete_dashboard.php?page=scheduler" 
                    class="flex items-center gap-2 px-5 py-2.5 rounded-2xl text-[11px] font-black uppercase tracking-wider transition-all duration-300 <?php echo $page === 'scheduler' ? 'bg-[#005af5] text-white shadow-xl shadow-[#005af5]/30' : 'text-slate-600 bg-white/60 border border-white/40 hover:bg-white hover:text-[#005af5]'; ?>">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    Scheduler
                </a>
                <a href="athlete_dashboard.php?page=reports" 
                    class="flex items-center gap-2 px-5 py-2.5 rounded-2xl text-[11px] font-black uppercase tracking-wider transition-all duration-300 <?php echo $page === 'reports' ? 'bg-[#005af5] text-white shadow-xl shadow-[#005af5]/30' : 'text-slate-600 bg-white/60 border border-white/40 hover:bg-white hover:text-[#005af5]'; ?>">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                    Reports
                </a>
            </div>
        </nav>

        <div class="flex-1 overflow-y-auto overflow-x-hidden p-4 md:p-8 space-y-8 pb-20 custom-scrollbar scroll-smooth">
            <style>
                .custom-scrollbar::-webkit-scrollbar { width: 5px; }
                .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
                .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(0, 90, 245, 0.1); border-radius: 20px; }
                .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: rgba(0, 90, 245, 0.2); }
            </style>

            <?php if ($page === 'profile'): ?>

                <div class="max-w-full px-2 md:px-6">

                    <?php if ($user_row): ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl shadow-lg hover:shadow-xl transition-all duration-300 overflow-hidden transform hover:scale-[1.01]">
                            <div class="p-8 flex flex-col md:flex-row items-center gap-10 border-b border-white/50 bg-gradient-to-br from-white/60 to-transparent">
                                <?php
                                $photo_path = $profile_data ? trim($profile_data['photo_path'] ?? '') : '';
                                $initial = $display_name ? strtoupper(substr($display_name, 0, 1)) : 'A';
                                ?>
                                <div
                                    class="w-40 h-40 rounded-[2.5rem] bg-white border-8 border-white shadow-2xl flex items-center justify-center text-5xl font-black text-blue-600 flex-shrink-0 overflow-hidden relative transition-all duration-500 hover:scale-105 hover:rotate-3">
                                    <?php if ($photo_path): ?>
                                        <img src="<?php echo htmlspecialchars($photo_path); ?>" alt="Profile"
                                            class="w-full h-full object-cover"
                                            onerror="this.style.display='none'; var s=this.nextElementSibling; if(s) s.style.display='flex';">
                                        <span
                                            class="absolute inset-0 rounded-[2.5rem] bg-blue-50 flex items-center justify-center text-5xl font-black text-blue-600"
                                            style="display:none;"><?php echo $initial; ?></span>
                                    <?php else: ?>
                                        <span><?php echo $initial; ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 text-center md:text-left">
                                    <div class="inline-flex px-3 py-1 rounded-full bg-blue-100 text-blue-600 text-[10px] font-black uppercase tracking-widest mb-3 shadow-sm">Active Athlete</div>
                                    <h2 class="text-4xl font-black text-[#0a192f] tracking-tight mb-2"><?php echo htmlspecialchars($display_name); ?></h2>
                                    <div class="flex flex-wrap items-center justify-center md:justify-start gap-4 text-slate-500 text-sm">
                                        <span class="flex items-center gap-1.5 bg-white/50 px-3 py-1 rounded-lg border border-white/60 shadow-sm">
                                            <svg class="w-4 h-4 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                                            <?php echo htmlspecialchars($user_row['username']); ?>
                                        </span>
                                        <span class="flex items-center gap-1.5 bg-white/50 px-3 py-1 rounded-lg border border-white/60 shadow-sm">
                                            <svg class="w-4 h-4 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                                            Since <?php echo date('M Y', strtotime($user_row['created_at'])); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <div class="p-8 grid grid-cols-1 md:grid-cols-2 gap-10">
                                <?php if ($profile_data): ?>
                                    <?php
                                    $pd = $profile_data;
                                    $pv = static function ($key) use ($pd): string {
                                        $v = $pd[$key] ?? null;
                                        if ($v === null) {
                                            return '';
                                        }
                                        if (is_string($v)) {
                                            return trim($v);
                                        }

                                        return trim((string) $v);
                                    };
                                    $pdisp = static function (string $s): string {
                                        return $s === '' ? '—' : htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
                                    };
                                    ?>
                                    <div>
                                        <div class="flex items-center gap-3 mb-6 border-b border-slate-100 pb-3">
                                            <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center text-blue-500">
                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                                            </div>
                                            <h3 class="text-lg font-black text-[#0a192f] tracking-tight">Personal Details</h3>
                                        </div>
                                        <div class="space-y-4">
                                            <div class="flex justify-between items-center group">
                                                <span class="text-xs font-bold text-slate-400 uppercase tracking-widest">Phone Number</span>
                                                <span class="text-sm font-bold text-slate-700 bg-slate-50 px-3 py-1.5 rounded-xl border border-slate-100 group-hover:bg-blue-50 group-hover:border-blue-100 transition-all"><?php echo $pdisp($pv('phone')); ?></span>
                                            </div>
                                            <div class="flex justify-between items-center group">
                                                <span class="text-xs font-bold text-slate-400 uppercase tracking-widest">Birth Date</span>
                                                <span class="text-sm font-bold text-slate-700 bg-slate-50 px-3 py-1.5 rounded-xl border border-slate-100 group-hover:bg-blue-50 group-hover:border-blue-100 transition-all"><?php
                                                    $dobv = $pv('dob');
                                                    echo $dobv !== '' && strtotime($dobv) ? htmlspecialchars(date('d M Y', strtotime($dobv)), ENT_QUOTES, 'UTF-8') : '—';
                                                ?></span>
                                            </div>
                                            <div class="flex justify-between items-center group">
                                                <span class="text-xs font-bold text-slate-400 uppercase tracking-widest">Gender</span>
                                                <span class="text-[#0a192f] text-right"><?php echo $pdisp($pv('gender')); ?></span>
                                            </div>
                                            <div class="border-b border-white/50 pb-2">
                                                <span class="text-slate-500 block mb-1">Address</span>
                                                <span class="text-[#0a192f]"><?php
                                                    $addr = $pv('address');
                                                    echo $addr !== '' ? nl2br(htmlspecialchars($addr, ENT_QUOTES, 'UTF-8')) : '—';
                                                ?></span>
                                                <?php
                                                $city = $pv('city');
                                                $st = $pv('state');
                                                $zip = $pv('postal_code');
                                                $loc = trim($city . ($city !== '' && ($st !== '' || $zip !== '') ? ', ' : '') . $st . ($zip !== '' ? ' ' . $zip : ''));
                                                ?>
                                                <?php if ($loc !== ''): ?>
                                                    <span class="text-slate-500 text-xs block mt-1"><?php echo htmlspecialchars($loc, ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </dl>
                                    </div>
                                    <div>
                                        <h3 class="text-lg font-bold border-b border-white/50 pb-2 mb-4 text-[#005af5]">Visit Information</h3>
                                        <dl class="space-y-3 text-sm">
                                            <div class="flex justify-between border-b border-white/50 pb-2 gap-4">
                                                <span class="text-slate-500 shrink-0">Sport</span>
                                                <span class="text-[#0a192f] text-right"><?php echo $pdisp($pv('sport_type')); ?></span>
                                            </div>
                                            <div class="flex justify-between border-b border-white/50 pb-2 gap-4">
                                                <span class="text-slate-500 shrink-0">Visit Purpose</span>
                                                <span class="text-[#0a192f] text-right"><?php echo $pdisp($pv('visit_purpose')); ?></span>
                                            </div>
                                            <div class="flex justify-between border-b border-white/50 pb-2 gap-4">
                                                <span class="text-slate-500 shrink-0">Registered On</span>
                                                <span class="text-[#0a192f] text-right"><?php
                                                    $rd = $pv('reg_date');
                                                    echo $rd !== '' && strtotime($rd) ? htmlspecialchars(date('M j, Y', strtotime($rd)), ENT_QUOTES, 'UTF-8') : '—';
                                                ?></span>
                                            </div>
                                            <div class="flex justify-between border-b border-white/50 pb-2 gap-4">
                                                <span class="text-slate-500 shrink-0">Category</span>
                                                <span class="text-[#0a192f] text-right"><?php
                                                    $catv = $pv('category');
                                                    echo $catv !== '' ? htmlspecialchars(ucwords(str_replace('_', ' ', $catv)), ENT_QUOTES, 'UTF-8') : '—';
                                                ?></span>
                                            </div>
                                        </dl>
                                    </div>
                                <?php else: ?>
                                    <div class="md:col-span-2">
                                        <p class="text-slate-500">Profile details will appear here when your registration
                                            (athlete/special athlete) is linked to this account email.</p>
                                        <p class="text-slate-500 text-sm mt-2">Login ID: <strong
                                                class="text-white"><?php echo htmlspecialchars($user_row['username']); ?></strong>
                                        </p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div
                            class="mt-6 bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl shadow-lg hover:shadow-xl transition-all duration-300 overflow-hidden transform hover:scale-[1.01]">
                            <div class="p-8">
                                <h3 class="text-lg font-bold border-b border-white/50 pb-2 mb-4 text-[#005af5]">Change / Reset password</h3>
                                <p class="text-slate-500 text-sm mb-4">You can change your login password here at any time.
                                    After resetting, use your new password on the next login.</p>
                                <form id="changePasswordForm" class="space-y-4 max-w-md">
                                    <div>
                                        <label for="currentPassword"
                                            class="block text-slate-500 text-sm font-semibold mb-1">Current password</label>
                                        <input type="password" id="currentPassword" name="current_password" required
                                            class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg focus:ring-2 focus:ring-[#005af5]"
                                            placeholder="Current password">
                                    </div>
                                    <div>
                                        <label for="newPassword" class="block text-slate-500 text-sm font-semibold mb-1">New
                                            password</label>
                                        <input type="password" id="newPassword" name="new_password" required minlength="6"
                                            class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg focus:ring-2 focus:ring-[#005af5]"
                                            placeholder="At least 6 characters">
                                    </div>
                                    <div>
                                        <label for="confirmPassword"
                                            class="block text-slate-500 text-sm font-semibold mb-1">Confirm new password</label>
                                        <input type="password" id="confirmPassword" name="confirm_password" required
                                            minlength="6"
                                            class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg focus:ring-2 focus:ring-[#005af5]"
                                            placeholder="Confirm new password">
                                    </div>
                                    <button type="submit"
                                        class="px-6 py-2.5 bg-[#005af5] hover:bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:shadow-lg transition-all duration-300 transform hover:-translate-y-0.5">Change
                                        password</button>
                                    <span id="changePasswordMessage" class="ml-3 text-sm"></span>
                                </form>
                            </div>
                        </div>
                        <script>
                            (function () {
                                var form = document.getElementById('changePasswordForm');
                                if (!form) return;
                                form.addEventListener('submit', function (e) {
                                    e.preventDefault();
                                    var msgEl = document.getElementById('changePasswordMessage');
                                    var fd = new FormData(form);
                                    msgEl.textContent = 'Updating...';
                                    msgEl.className = 'ml-3 text-sm text-slate-500';
                                    fetch('api_athlete_change_password.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                        .then(function (r) { return r.json(); })
                                        .then(function (d) {
                                            msgEl.textContent = d.message || '';
                                            msgEl.className = 'ml-3 text-sm ' + (d.ok ? 'text-green-400' : 'text-red-400');
                                            if (d.ok) { form.reset(); }
                                        })
                                        .catch(function () { msgEl.textContent = 'Request failed.'; msgEl.className = 'ml-3 text-sm text-red-400'; });
                                });
                            })();
                        </script>
                    <?php else: ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-10 text-center text-slate-500 shadow-lg mt-4">
                            <p>Unable to load profile. Please try again later.</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($page === 'appointments'): ?>
                <?php
                $reg_id = $profile_data ? (int) ($profile_data['id'] ?? 0) : 0;
                
                // PRE-CALCULATE DEPARTMENT OPTIONS FOR BOOKING (needed for eligibility check)
                $request_dept_options_by_id = [];
                if ($reg_id > 0) {
                    $remPhysio = 0; $remSnc = 0; $remPsych = 0;
                    $tblPpBooking = $conn->query("SHOW TABLES LIKE 'patient_packages'");
                    if ($tblPpBooking && $tblPpBooking->num_rows > 0) {
                        require_once __DIR__ . '/includes/patient_package_helpers.php';
                        $remPhysio = patient_package_get_available_credits($conn, $reg_id, 'physio')['remaining'];
                        $remSnc = patient_package_get_available_credits($conn, $reg_id, 'snc')['remaining'];
                        $remPsych = patient_package_get_available_credits($conn, $reg_id, 'psych')['remaining'];
                    }

                    // Standard referral/allotment logic
                    if ($appt_book_dept_id > 0 && $appt_book_dept_name !== '') {
                        $request_dept_options_by_id[(int)$appt_book_dept_id] = [
                            'id' => (int)$appt_book_dept_id,
                            'name' => (string)$appt_book_dept_name,
                        ];
                    }

                    // Package-based logic: if they have credits in departments not yet listed
                    if (isset($departments) && is_array($departments)) {
                        foreach ($departments as $d) {
                            $did = (int)($d['id'] ?? 0);
                            $dn = strtolower(trim((string)($d['name'] ?? '')));
                            if ($did <= 0 || $dn === '') continue;

                            $prog = '';
                            if (strpos($dn, 'physio') !== false || strpos($dn, 'physiotherapy') !== false) $prog = 'physio';
                            elseif (strpos($dn, 'strength') !== false || strpos($dn, 'conditioning') !== false || strpos($dn, 's&c') !== false) $prog = 'snc';
                            elseif (strpos($dn, 'psych') !== false) $prog = 'psych';

                            if ($prog === '') continue;
                            $rem = ($prog === 'physio') ? $remPhysio : (($prog === 'snc') ? $remSnc : $remPsych);
                            if ($rem > 0) {
                                $request_dept_options_by_id[$did] = ['id' => $did, 'name' => trim((string)($d['name'] ?? ''))];
                            }
                        }
                    }
                }
                $request_dept_options = array_values($request_dept_options_by_id);
                $show_request_dept_select = count($request_dept_options) > 1;

                // If currently no department is assigned but they have credits, pick the first one as default
                if ($appt_book_dept_id <= 0 && count($request_dept_options) > 0) {
                    $appt_book_dept_id = $request_dept_options[0]['id'];
                    $appt_book_dept_name = $request_dept_options[0]['name'];
                }

                $has_confirmed_appts = $reg_id > 0 && (
                    count($athlete_appointments_list) > 0
                    || $athlete_reg_queue_slot !== null
                );
                $can_book_appt = $reg_id > 0 && count($request_dept_options) > 0 && !$athlete_pkg_limit_reached;

                // Direct-booking: if HOD already assigned a specialist (but no actual slot booked yet),
                // show specialist name + their available slots on this page too.
                // Use resolved_assigned_staff_id so we still see assignment when registration row was cleared after booking.
                $assigned_staff_id = (int) ($resolved_assigned_staff_id ?? 0);
                $has_assigned_slot = false;
                if (!empty($profile_data['appointment_date'] ?? '') && !empty($profile_data['appointment_time'] ?? '')) {
                    $app_date = $profile_data['appointment_date'];
                    if (strtotime($app_date) >= strtotime(date('Y-m-d')) && !in_array(strtolower(trim((string)($profile_data['appointment_status'] ?? ''))), ['completed', 'cancelled', 'stopped'])) {
                        $has_assigned_slot = true;
                    }
                }
                $assigned_staff_matches_booking_dept = $assigned_staff_id > 0
                    && $appt_book_dept_id > 0
                    && dept_session_staff_is_mapped_to_department($conn, $assigned_staff_id, (int)$appt_book_dept_id);
                $can_direct_book_assigned_specialist = $reg_id > 0 && $assigned_staff_id > 0 && !$show_request_dept_select && $assigned_staff_matches_booking_dept && !$has_assigned_slot && !$athlete_pkg_limit_reached;
                $assigned_specialist_name = '';
                if ($assigned_staff_id > 0) {
                    $spQ = $conn->prepare("SELECT full_name FROM staff WHERE staff_id = ? LIMIT 1");
                    if ($spQ) {
                        $spQ->bind_param('i', $assigned_staff_id);
                        $spQ->execute();
                        $spR = $spQ->get_result()->fetch_assoc();
                        $spQ->close();
                        if ($spR && isset($spR['full_name'])) {
                            $assigned_specialist_name = trim((string) $spR['full_name']);
                        }
                    }
                }
                if ($assigned_specialist_name === '' && $athlete_reg_queue_slot !== null) {
                    $qsn = trim((string) ($athlete_reg_queue_slot['specialist_name'] ?? ''));
                    if ($qsn !== '') {
                        $assigned_specialist_name = $qsn;
                    }
                }

                ?>

                <div class="max-w-full px-2 md:px-6 space-y-8">
                    <?php if (!empty($pending_extension_prompts)): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-amber-300 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-amber-200 bg-amber-50/70">
                                <h2 class="text-xl font-bold text-amber-900">Session Extension Confirmation</h2>
                                <p class="text-amber-800 text-sm mt-1">Please confirm if your completed session was extended. This request remains until you respond.</p>
                            </div>
                            <div class="p-6 space-y-4">
                                <?php foreach ($pending_extension_prompts as $px): ?>
                                    <?php
                                    $px_id = (int)($px['id'] ?? 0);
                                    $orig = trim((string)($px['original_start'] ?? ''));
                                    $exts = trim((string)($px['extended_start'] ?? ''));
                                    $exte = trim((string)($px['extended_end'] ?? ''));
                                    ?>
                                    <div class="rounded-xl border border-amber-200 p-4 bg-amber-50/40" data-extension-card="<?php echo $px_id; ?>">
                                        <p class="text-sm text-[#0a192f] font-semibold">
                                            Was the session extended?
                                        </p>
                                        <p class="text-xs text-slate-600 mt-1">
                                            Specialist: <strong><?php echo htmlspecialchars((string)($px['specialist_name'] ?? '—')); ?></strong>
                                            · Original: <strong><?php echo htmlspecialchars($orig !== '' ? date('d M Y H:i', strtotime($orig)) : '—'); ?></strong>
                                            · Extended window: <strong><?php echo htmlspecialchars($exts !== '' ? date('H:i', strtotime($exts)) : '—'); ?>–<?php echo htmlspecialchars($exte !== '' ? date('H:i', strtotime($exte)) : '—'); ?></strong>
                                        </p>
                                        <div class="mt-3 flex flex-wrap gap-2">
                                            <button type="button" class="ext-response-btn px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold" data-extension-id="<?php echo $px_id; ?>" data-decision="approved" onclick="submitExtensionResponse(this);">Yes, it was extended</button>
                                            <button type="button" class="ext-response-btn px-3 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold" data-extension-id="<?php echo $px_id; ?>" data-decision="rejected" data-reason="not_extended" onclick="submitExtensionResponse(this);">No, not extended</button>
                                            <button type="button" class="ext-response-other-btn px-3 py-2 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-semibold" data-extension-id="<?php echo $px_id; ?>" onclick="toggleExtensionOtherReason(this);">No (Other reason)</button>
                                        </div>
                                        <div class="mt-2 hidden" data-extension-other-wrap="<?php echo $px_id; ?>">
                                            <input type="text" class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm" placeholder="Enter reason" data-extension-other-input="<?php echo $px_id; ?>">
                                            <button type="button" class="mt-2 ext-response-btn px-3 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold" data-extension-id="<?php echo $px_id; ?>" data-decision="rejected" data-reason="other" data-use-other-input="1" onclick="submitExtensionResponse(this);">Submit reason</button>
                                        </div>
                                        <p class="mt-2 text-xs text-slate-500 hidden" data-extension-msg="<?php echo $px_id; ?>"></p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($reg_id > 0): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Your appointments</h2>
                                    <p class="text-slate-500 text-sm mt-1">Confirmed sessions from your calendar and queue.</p>
                                </div>
                            <div class="px-6 pb-6 mt-2 overflow-x-auto custom-h-scrollbar">
                                <?php if (!$has_confirmed_appts): ?>
                                    <div class="text-slate-500 text-sm text-center py-10 bg-slate-50/50 rounded-2xl border border-dashed border-slate-200">
                                        <p>No confirmed appointments yet.</p>
                                        <p class="text-xs mt-1">When a specialist confirms a slot, it will appear here.</p>
                                    </div>
                                <?php else: ?>
                                    <table class="min-w-full text-left text-sm whitespace-nowrap">
                                        <thead>
                                            <tr class="text-slate-400 border-b border-slate-100 uppercase text-[10px] font-black tracking-widest">
                                                <th class="pb-4 pr-4">Date &amp; time</th>
                                                <th class="pb-4 pr-4">Department</th>
                                                <th class="pb-4 pr-4">Specialist</th>
                                                <th class="pb-4 pr-4">Type</th>
                                                <th class="pb-4">Status</th>
                                                <th class="pb-4 pl-4 text-right">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody class="text-[#0a192f] divide-y divide-slate-50">
                                            <?php foreach ($athlete_appointments_list as $arow): ?>
                                                <?php
                                                $stRaw = (string) ($arow['start_time'] ?? '');
                                                $enRaw = (string) ($arow['end_time'] ?? '');
                                                $dtLabel = $stRaw !== '' ? date('d M Y, H:i', strtotime($stRaw)) : '—';
                                                if ($stRaw !== '' && $enRaw !== '') {
                                                    $dtLabel .= ' – ' . date('H:i', strtotime($enRaw));
                                                }
                                                ?>
                                                <tr class="group hover:bg-slate-50/50 transition-colors">
                                                    <td class="py-4 pr-4 font-medium"><?php echo htmlspecialchars($dtLabel); ?></td>
                                                    <td class="py-4 pr-4"><?php echo htmlspecialchars((string) ($arow['dept_name'] ?? '—')); ?></td>
                                                    <td class="py-4 pr-4 text-slate-600"><?php echo htmlspecialchars((string) ($arow['specialist_name'] ?? '—')); ?></td>
                                                    <td class="py-4 pr-4"><span class="text-xs px-2 py-1 rounded-md bg-slate-100 text-slate-500"><?php echo htmlspecialchars((string) ($arow['service_type'] ?? '') !== '' ? (string) $arow['service_type'] : 'Session'); ?></span></td>
                                                    <td class="py-4">
                                                        <?php $s = strtolower((string)($arow['status'] ?? '')); ?>
                                                        <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wide <?php echo $s === 'completed' ? 'bg-emerald-100 text-emerald-700' : 'bg-blue-100 text-blue-700'; ?>">
                                                            <?php echo htmlspecialchars((string) ($arow['status'] ?? '')); ?>
                                                        </span>
                                                    </td>
                                                    <td class="py-4 pl-4 text-right text-slate-300">—</td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if ($athlete_reg_queue_slot !== null): ?>
                                                <?php
                                                $q = $athlete_reg_queue_slot;
                                                $qd = (string) ($q['appointment_date'] ?? '');
                                                $qt = (string) ($q['appointment_time'] ?? '');
                                                $qLabel = $qd;
                                                if ($qt !== '') {
                                                    $qLabel .= (strlen($qd) ? ' ' : '') . substr($qt, 0, 5);
                                                }
                                                ?>
                                                <tr class="bg-[#005af5]/5 border-y border-[#005af5]/10">
                                                    <td class="py-4 pr-4 font-bold text-[#005af5]"><?php echo htmlspecialchars($qLabel); ?></td>
                                                    <td class="py-4 pr-4"><?php echo htmlspecialchars((string) ($q['dept_name'] ?? '—')); ?></td>
                                                    <td class="py-4 pr-4"><?php echo htmlspecialchars((string) ($q['specialist_name'] ?? '') !== '' ? (string) $q['specialist_name'] : 'To be assigned'); ?></td>
                                                    <td class="py-4 pr-4"><span class="text-xs font-bold text-[#005af5]">Allotted slot</span></td>
                                                    <td class="py-4"><span class="inline-flex px-2 py-0.5 rounded-md bg-emerald-500 text-white text-[10px] font-bold uppercase tracking-wide"><?php echo htmlspecialchars((string) ($q['appointment_status'] ?? '')); ?></span></td>
                                                    <?php
                                                    $qTimeRaw = trim((string) ($qt ?? ''));
                                                    $qTimeNorm = $qTimeRaw;
                                                    if (strlen($qTimeNorm) === 5) $qTimeNorm .= ':00';
                                                    $qStartTs = (!empty($qd) && $qTimeNorm !== '') ? strtotime($qd . ' ' . $qTimeNorm) : false;
                                                    $athlete_cancel_disabled = $qStartTs ? (time() > ($qStartTs - (120 * 60))) : true;
                                                    ?>
                                                    <td class="py-4 pl-4 text-right">
                                                        <button type="button"
                                                            class="athlete-cancel-appointment-btn inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-red-500 hover:bg-red-600 text-white text-xs font-bold transition shadow-sm disabled:opacity-50"
                                                            data-registration-id="<?php echo (int) $reg_id; ?>"
                                                            <?php echo $athlete_cancel_disabled ? 'disabled' : ''; ?>>
                                                            Cancel
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>

                            </div>
                        </div>

                        <!-- Athlete cancellation reason modal -->
                        <div id="athleteCancelReasonModal" class="fixed inset-0 z-[91] hidden overflow-y-auto" aria-modal="true" role="dialog">
                            <div class="flex min-h-full items-center justify-center p-4">
                                <div class="fixed inset-0 bg-black/60 js-close-athlete-cancel-appointment"></div>
                                <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-md border border-slate-200 p-6 z-10">
                                    <div class="flex justify-between items-center mb-4">
                                        <h3 class="text-lg font-bold text-slate-800">Cancel appointment</h3>
                                        <button type="button" id="athleteCancelReasonModalClose" class="text-slate-500 hover:text-slate-700 p-1">✕</button>
                                    </div>
                                    <div class="space-y-3">
                                        <input type="hidden" id="athleteCancelReasonRegId" value="">
                                        <p class="text-sm text-slate-600">Enter a cancellation reason (required).</p>
                                        <textarea id="athleteCancelReasonInput" class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg min-h-[92px]" placeholder="Reason for cancellation"></textarea>
                                        <p id="athleteCancelReasonMsg" class="hidden text-sm"></p>
                                        <div class="flex justify-end gap-2 pt-2">
                                            <button type="button" id="athleteCancelReasonBtnClose" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 font-semibold text-sm hover:bg-slate-50">Close</button>
                                            <button type="button" id="athleteCancelReasonConfirmBtn" class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-500 text-white font-semibold text-sm disabled:opacity-50 disabled:cursor-not-allowed" disabled>Confirm Cancel</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <script>
                            (function () {
                                var cancelModal = document.getElementById('athleteCancelReasonModal');
                                if (!cancelModal) return;

                                var closeBtn = document.getElementById('athleteCancelReasonModalClose');
                                var closeBtn2 = document.getElementById('athleteCancelReasonBtnClose');
                                var overlay = document.querySelector('.js-close-athlete-cancel-appointment');
                                var reasonInput = document.getElementById('athleteCancelReasonInput');
                                var reasonMsg = document.getElementById('athleteCancelReasonMsg');
                                var confirmBtn = document.getElementById('athleteCancelReasonConfirmBtn');
                                var hiddenRegId = document.getElementById('athleteCancelReasonRegId');

                                function openCancelModal(regId) {
                                    if (!cancelModal) return;
                                    if (hiddenRegId) hiddenRegId.value = String(regId || '');
                                    if (reasonInput) reasonInput.value = '';
                                    if (reasonMsg) { reasonMsg.classList.add('hidden'); reasonMsg.textContent = ''; }
                                    if (confirmBtn) confirmBtn.disabled = true;
                                    cancelModal.classList.remove('hidden');
                                }

                                function closeCancelModal() {
                                    if (cancelModal) cancelModal.classList.add('hidden');
                                }

                                if (overlay) overlay.addEventListener('click', closeCancelModal);
                                if (closeBtn) closeBtn.addEventListener('click', closeCancelModal);
                                if (closeBtn2) closeBtn2.addEventListener('click', closeCancelModal);

                                if (reasonInput && confirmBtn) {
                                    reasonInput.addEventListener('input', function () {
                                        confirmBtn.disabled = !String(reasonInput.value || '').trim();
                                    });
                                }

                                document.querySelectorAll('.athlete-cancel-appointment-btn').forEach(function (btn) {
                                    btn.addEventListener('click', function () {
                                        var rid = btn.getAttribute('data-registration-id');
                                        if (!rid) return;
                                        if (btn.disabled) return;
                                        openCancelModal(rid);
                                    });
                                });

                                if (confirmBtn) {
                                    confirmBtn.addEventListener('click', function () {
                                        var rid = hiddenRegId ? hiddenRegId.value : '';
                                        var reason = reasonInput ? reasonInput.value : '';
                                        reason = String(reason || '').trim();
                                        if (!rid) return;
                                        if (!reason) {
                                            if (reasonMsg) {
                                                reasonMsg.textContent = 'Reason is required.';
                                                reasonMsg.classList.remove('hidden');
                                            }
                                            return;
                                        }

                                        confirmBtn.disabled = true;
                                        if (reasonMsg) { reasonMsg.classList.add('hidden'); reasonMsg.textContent = ''; }

                                        var fd = new FormData();
                                        fd.append('registration_id', rid);
                                        fd.append('require_reason', '1');
                                        fd.append('reason', reason);

                                        fetch('cancel_session_allocation.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                            .then(function (r) { return r.json(); })
                                            .then(function (data) {
                                                if (data.ok) {
                                                    closeCancelModal();
                                                    window.location.reload();
                                                } else {
                                                    if (reasonMsg) {
                                                        reasonMsg.textContent = data.message || 'Could not cancel.';
                                                        reasonMsg.classList.remove('hidden');
                                                        reasonMsg.classList.add('text-red-500');
                                                    }
                                                    confirmBtn.disabled = false;
                                                }
                                            })
                                            .catch(function () {
                                                if (reasonMsg) {
                                                    reasonMsg.textContent = 'Request failed.';
                                                    reasonMsg.classList.remove('hidden');
                                                    reasonMsg.classList.add('text-red-500');
                                                }
                                                confirmBtn.disabled = false;
                                            });
                                    });
                                }
                            })();
                        </script>

                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">Booking requests</h2>
                                <p class="text-slate-500 text-sm mt-1">Requests waiting for the department to assign a specialist.</p>
                            </div>
                            <div class="px-6 pb-6 overflow-x-auto custom-h-scrollbar">
                                <?php if (count($athlete_appointment_requests) === 0): ?>
                                    <div class="text-slate-500 text-sm text-center py-10 bg-slate-50/50 rounded-2xl border border-dashed border-slate-200">
                                        <p>No booking requests yet.</p>
                                    </div>
                                <?php else: ?>
                                    <table class="min-w-full text-left text-sm whitespace-nowrap">
                                        <thead>
                                            <tr class="text-slate-400 border-b border-slate-100 uppercase text-[10px] font-black tracking-widest">
                                                <th class="pb-4 pr-4">Requested date</th>
                                                <th class="pb-4 pr-4">Time</th>
                                                <th class="pb-4 pr-4">Department</th>
                                                <th class="pb-4">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody class="text-[#0a192f] divide-y divide-slate-50">
                                            <?php foreach ($athlete_appointment_requests as $req): ?>
                                                <tr class="group hover:bg-slate-50/50 transition-colors">
                                                    <td class="py-4 pr-4 font-medium"><?php echo htmlspecialchars((string) ($req['requested_date'] ?? '')); ?></td>
                                                    <td class="py-4 pr-4">
                                                        <?php
                                                        $ss = substr((string) ($req['slot_start_time'] ?? ''), 0, 5);
                                                        $se = substr((string) ($req['slot_end_time'] ?? ''), 0, 5);
                                                        echo htmlspecialchars($ss . ($se !== '' && $se !== $ss ? ' – ' . $se : ''));
                                                        ?>
                                                    </td>
                                                    <td class="py-4 pr-4"><?php echo htmlspecialchars((string) ($req['dept_name'] ?? '—')); ?></td>
                                                    <td class="py-4">
                                                        <span class="inline-flex px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 text-[10px] font-bold uppercase tracking-wide border border-amber-100">
                                                            <?php echo htmlspecialchars((string) ($req['status'] ?? '')); ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($can_direct_book_assigned_specialist): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">Book Appointment</h2>
                                <p class="text-slate-500 text-sm mt-1">Choose a date and time. This booking goes directly to your assigned specialist.</p>
                            </div>
                            <div class="p-6 space-y-6">
                                <div>
                                    <label class="block text-slate-500 text-sm font-semibold mb-1">Department</label>
                                    <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($appt_book_dept_name !== '' ? $appt_book_dept_name : 'Assigned department'); ?></p>
                                </div>

                                <div>
                                    <label class="block text-slate-500 text-sm font-semibold mb-1">Specialist</label>
                                    <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($assigned_specialist_name !== '' ? $assigned_specialist_name : 'Assigned specialist'); ?></p>
                                </div>

                                <form id="directBookingForm">
                                    <input type="hidden" name="registration_id" value="<?php echo $reg_id; ?>">
                                    <input type="hidden" name="staff_id" value="<?php echo (int) $assigned_staff_id; ?>">
                                    <div class="space-y-4">
                                        <div>
                                            <label for="directApptDate" class="block text-slate-500 text-sm font-semibold mb-1">Select date</label>
                                            <input type="date" id="directApptDate" name="requested_date" min="<?php echo date('Y-m-d'); ?>"
                                                class="w-full bg-slate-50 border border-slate-200 text-[#0a192f] px-4 py-2.5 rounded-lg focus:ring-2 focus:ring-[#005af5] focus:border-transparent transition-all duration-200 shadow-sm"
                                                required>
                                        </div>
                                        <div id="directSlotSection" class="hidden">
                                            <label for="directApptSlot" class="block text-slate-500 text-sm font-semibold mb-1">Select time slot</label>
                                            <select id="directApptSlot" name="slot"
                                                class="w-full bg-slate-50 border border-slate-200 text-[#0a192f] px-4 py-2.5 rounded-lg focus:ring-2 focus:ring-[#005af5] focus:border-transparent transition-all duration-200 shadow-sm"
                                                required>
                                                <option value="">- Choose time -</option>
                                            </select>
                                            <p id="directSlotHint" class="text-slate-500 text-xs mt-1"></p>
                                        </div>
                                        <div class="pt-2">
                                            <button type="submit" id="directApptSubmitBtn"
                                                class="w-full bg-[#005af5] hover:bg-blue-600 text-white font-semibold py-3 px-4 rounded-lg shadow-md hover:shadow-lg disabled:opacity-50 disabled:hover:shadow-none disabled:hover:-translate-y-0 transform hover:-translate-y-0.5 transition-all duration-300"
                                                disabled>Book Appointment</button>
                                        </div>
                                    </div>
                                    <p id="directApptMessage" class="text-sm hidden"></p>
                                </form>
                            </div>
                        </div>

                        <script>
                            (function () {
                                var form = document.getElementById('directBookingForm');
                                var dateInput = document.getElementById('directApptDate');
                                var slotSelect = document.getElementById('directApptSlot');
                                var slotSection = document.getElementById('directSlotSection');
                                var slotHint = document.getElementById('directSlotHint');
                                var submitBtn = document.getElementById('directApptSubmitBtn');
                                var msgEl = document.getElementById('directApptMessage');
                                var staffId = form ? (form.querySelector('input[name="staff_id"]').value || '') : '';
                                var regId = form ? (form.querySelector('input[name="registration_id"]').value || '') : '';

                                function showMsg(text, isError) {
                                    if (!msgEl) return;
                                    msgEl.textContent = text;
                                    msgEl.className = 'text-sm ' + (isError ? 'text-red-400' : 'text-green-400');
                                    msgEl.classList.remove('hidden');
                                }

                                function setSlotLoading() {
                                    if (slotSelect) slotSelect.innerHTML = '<option value="">Loading...</option>';
                                    if (slotSection) slotSection.classList.remove('hidden');
                                    if (submitBtn) submitBtn.disabled = true;
                                }

                                dateInput.addEventListener('change', function () {
                                    var d = this.value;
                                    if (!d) {
                                        if (slotSection) slotSection.classList.add('hidden');
                                        if (slotSelect) slotSelect.innerHTML = '<option value="">- Choose time -</option>';
                                        if (submitBtn) submitBtn.disabled = true;
                                        return;
                                    }
                                    setSlotLoading();
                                    fetch('get_available_slots.php?staff_id=' + encodeURIComponent(staffId) + '&date=' + encodeURIComponent(d), { credentials: 'same-origin' })
                                        .then(function (r) { return r.json(); })
                                        .then(function (data) {
                                            if (!slotSelect) return;
                                            slotSelect.innerHTML = '<option value="">- Choose time -</option>';
                                            if (data.ok && data.slots && data.slots.length) {
                                                data.slots.forEach(function (s) {
                                                    var opt = document.createElement('option');
                                                    opt.value = s.time;
                                                    opt.textContent = s.label;
                                                    slotSelect.appendChild(opt);
                                                });
                                                if (slotHint) slotHint.textContent = 'Available slots for your assigned specialist.';
                                            } else {
                                                slotSelect.innerHTML = '<option value="">No slots available</option>';
                                                if (slotHint) slotHint.textContent = '';
                                            }
                                            if (submitBtn) submitBtn.disabled = slotSelect.value === '';
                                        })
                                        .catch(function () {
                                            if (!slotSelect) return;
                                            slotSelect.innerHTML = '<option value="">Error loading slots</option>';
                                            if (submitBtn) submitBtn.disabled = true;
                                        });
                                });

                                if (slotSelect) {
                                    slotSelect.addEventListener('change', function () { if (submitBtn) submitBtn.disabled = !this.value; });
                                }

                                if (form) {
                                    form.addEventListener('submit', function (e) {
                                        e.preventDefault();
                                        if (!slotSelect || !slotSelect.value) return;
                                        if (!dateInput || !dateInput.value) return;

                                        var fd = new FormData(form);
                                        fd.append('appointment_date', dateInput.value);
                                        fd.append('appointment_time', slotSelect.value);

                                        if (submitBtn) submitBtn.disabled = true;
                                        fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                            .then(function (r) { return r.json(); })
                                            .then(function (data) {
                                                if (data.ok) {
                                                    showMsg(data.message || 'Appointment booked successfully', false);
                                                    setTimeout(function () { window.location.reload(); }, 900);
                                                } else {
                                                    showMsg(data.message || 'Booking failed.', true);
                                                    if (submitBtn) submitBtn.disabled = false;
                                                }
                                            })
                                            .catch(function () {
                                                showMsg('Request failed.', true);
                                                if (submitBtn) submitBtn.disabled = false;
                                            });
                                    });
                                }
                            })();
                        </script>

                    <?php elseif ($can_book_appt): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">Book an appointment</h2>
                                <p class="text-slate-500 text-sm mt-1">Choose a date and time. Your request is sent to the department head for assignment.</p>
                            </div>
                            <div class="p-6 space-y-6">
                                <div>
                                    <label class="block text-slate-500 text-sm font-semibold mb-1">Department</label>
                                    <?php if (!empty($show_request_dept_select) && $show_request_dept_select): ?>
                                        <select id="apptDeptSelect"
                                            class="w-full bg-slate-50 border border-slate-200 text-[#0a192f] px-4 py-2.5 rounded-lg focus:ring-2 focus:ring-[#005af5] focus:border-transparent transition-all duration-200 shadow-sm"
                                            name="department_select">
                                            <?php foreach ($request_dept_options as $opt): ?>
                                                <?php
                                                $optId = (int) ($opt['id'] ?? 0);
                                                $optName = (string) ($opt['name'] ?? '');
                                                ?>
                                                <option value="<?php echo $optId; ?>" <?php echo ($optId === (int) $appt_book_dept_id) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($optName); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php else: ?>
                                        <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($appt_book_dept_name); ?></p>
                                    <?php endif; ?>
                                </div>
                                <?php if ($assigned_specialist_name !== ''): ?>
                                <div>
                                    <label class="block text-slate-500 text-sm font-semibold mb-1">Specialist</label>
                                    <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($assigned_specialist_name); ?></p>
                                    <p class="text-slate-400 text-xs mt-1">Your requests are routed with this assignment in mind. The department may confirm the same specialist for new slots.</p>
                                </div>
                                <?php endif; ?>
                                <form id="appointmentRequestForm">
                                    <input type="hidden" name="registration_id" value="<?php echo $reg_id; ?>">
                                    <input type="hidden" name="department_id" value="<?php echo (int) $appt_book_dept_id; ?>">
                                    <div class="space-y-4">
                                        <div>
                                            <label for="apptDate" class="block text-slate-500 text-sm font-semibold mb-1">Select
                                                date</label>
                                            <input type="date" id="apptDate" name="requested_date"
                                                min="<?php echo date('Y-m-d'); ?>"
                                                class="w-full bg-slate-50 border border-slate-200 text-[#0a192f] px-4 py-2.5 rounded-lg focus:ring-2 focus:ring-[#005af5] focus:border-transparent transition-all duration-200 shadow-sm"
                                                required>
                                        </div>
                                        <div id="slotSection" class="hidden">
                                            <label for="apptSlot" class="block text-slate-500 text-sm font-semibold mb-1">Select
                                                time slot</label>
                                            <select id="apptSlot" name="slot"
                                                class="w-full bg-slate-50 border border-slate-200 text-[#0a192f] px-4 py-2.5 rounded-lg focus:ring-2 focus:ring-[#005af5] focus:border-transparent transition-all duration-200 shadow-sm">
                                                <option value="">- Choose time -</option>
                                            </select>
                                            <p id="slotHint" class="text-slate-500 text-xs mt-1"></p>
                                        </div>
                                        <div class="pt-2">
                                            <button type="submit" id="apptSubmitBtn"
                                                class="w-full bg-[#005af5] hover:bg-blue-600 text-white font-semibold py-3 px-4 rounded-lg shadow-md hover:shadow-lg disabled:opacity-50 disabled:hover:shadow-none disabled:hover:-translate-y-0 transform hover:-translate-y-0.5 transition-all duration-300"
                                                disabled>Submit request</button>
                                        </div>
                                    </div>
                                </form>
                                <p id="apptMessage" class="text-sm hidden"></p>
                            </div>
                        </div>
                        <script>
                            (function () {
                                var form = document.getElementById('appointmentRequestForm');
                                var dateInput = document.getElementById('apptDate');
                                var slotSelect = document.getElementById('apptSlot');
                                var slotSection = document.getElementById('slotSection');
                                var slotHint = document.getElementById('slotHint');
                                var submitBtn = document.getElementById('apptSubmitBtn');
                                var msgEl = document.getElementById('apptMessage');
                                var deptSelect = document.getElementById('apptDeptSelect');
                                var deptIdInput = form.querySelector('input[name="department_id"]');
                                function getDeptId() {
                                    if (deptSelect) return deptSelect.value;
                                    return deptIdInput ? deptIdInput.value : '';
                                }
                                var regId = form.querySelector('input[name="registration_id"]').value;

                                function showMsg(text, isError) {
                                    msgEl.textContent = text;
                                    msgEl.className = 'text-sm ' + (isError ? 'text-red-400' : 'text-green-400');
                                    msgEl.classList.remove('hidden');
                                }

                                dateInput.addEventListener('change', function () {
                                    var d = this.value;
                                    if (!d) { slotSection.classList.add('hidden'); slotSelect.innerHTML = '<option value="">- Choose time -</option>'; submitBtn.disabled = true; return; }
                                    slotSelect.innerHTML = '<option value="">Loading...</option>';
                                    slotSection.classList.remove('hidden');
                                    fetch('get_appointment_slots.php?date=' + encodeURIComponent(d) + '&department_id=' + encodeURIComponent(getDeptId()))
                                        .then(function (r) { return r.json(); })
                                        .then(function (data) {
                                            slotSelect.innerHTML = '<option value="">- Choose time -</option>';
                                            if (data.ok && data.slots && data.slots.length) {
                                                data.slots.forEach(function (s) {
                                                    var opt = document.createElement('option');
                                                    opt.value = s.start + '|' + s.end;
                                                    opt.textContent = s.label;
                                                    slotSelect.appendChild(opt);
                                                });
                                                if (data.department && data.department.toLowerCase().indexOf('strength') !== -1) slotHint.textContent = '1-hour slots with 5-minute break (Strength & Conditioning).';
                                                else slotHint.textContent = '30-minute slots with 5-minute break.';
                                            } else {
                                                slotSelect.innerHTML = '<option value="">No slots available</option>';
                                            }
                                            submitBtn.disabled = slotSelect.value === '';
                                        })
                                        .catch(function () { slotSelect.innerHTML = '<option value="">Error loading slots</option>'; submitBtn.disabled = true; });
                                });

                                slotSelect.addEventListener('change', function () { submitBtn.disabled = !this.value; });

                                if (deptSelect && deptIdInput) {
                                    deptSelect.addEventListener('change', function () {
                                        deptIdInput.value = this.value;
                                        slotSection.classList.add('hidden');
                                        slotSelect.innerHTML = '<option value="">- Choose time -</option>';
                                        submitBtn.disabled = true;
                                        if (dateInput && dateInput.value) {
                                            try {
                                                dateInput.dispatchEvent(new Event('change'));
                                            } catch (e) {
                                                dateInput.fireEvent('onchange');
                                            }
                                        }
                                    });
                                }

                                form.addEventListener('submit', function (e) {
                                    e.preventDefault();
                                    var slotVal = slotSelect.value;
                                    if (!slotVal) return;
                                    var parts = slotVal.split('|');
                                    var fd = new FormData();
                                    fd.append('registration_id', regId);
                                    fd.append('department_id', getDeptId());
                                    fd.append('requested_date', dateInput.value);
                                    fd.append('slot_start', parts[0]);
                                    fd.append('slot_end', parts[1] || parts[0]);
                                    submitBtn.disabled = true;
                                    fetch('submit_appointment_request.php', { method: 'POST', body: fd })
                                        .then(function (r) { return r.json(); })
                                        .then(function (data) {
                                            if (data.ok) {
                                                showMsg(data.message, false);
                                                form.reset();
                                                slotSection.classList.add('hidden');
                                                slotSelect.innerHTML = '<option value="">- Choose time -</option>';
                                                setTimeout(function () { window.location.reload(); }, 900);
                                            } else {
                                                showMsg(data.message || 'Request failed.', true);
                                            }
                                            submitBtn.disabled = false;
                                        })
                                        .catch(function () { showMsg('Request failed.', true); submitBtn.disabled = false; });
                                });
                            })();
                        </script>
                    <?php endif; ?>

                    <?php if ($reg_id > 0 && !$can_book_appt): ?>
                        <div class="bg-amber-50/90 border border-amber-200 rounded-2xl p-5 text-sm text-amber-950">
                            <p class="font-semibold text-amber-900 mb-1">Booking not available yet</p>
                            <p class="text-amber-900/90">To request a new time slot, you need a counselling <strong>department referral</strong>, <strong>front-desk allocation</strong> to a department, or an <strong>assigned specialist</strong> with a department on their account. Confirmed sessions and requests above still apply.</p>
                        </div>
                    <?php endif; ?>

                    <?php if ($reg_id <= 0): ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-12 text-center shadow-lg mt-4">
                            <div
                                class="w-20 h-20 rounded-full bg-[#005af5]/10 flex items-center justify-center text-4xl mx-auto mb-4">
                                <span class="text-lg font-bold text-[#005af5]">A</span></div>
                            <h2 class="text-xl font-bold text-[#0a192f] mb-2">Appointments</h2>
                            <p class="text-slate-500">We could not link this login to an athlete registration. Complete onboarding or contact support. Once your profile is linked, your appointments and booking options will appear here.</p>
                        </div>
                    <?php endif; ?>
                </div>
                <script>
                    (function() {
                        function setExtensionButtonsDisabled(extensionId, disabled) {
                            document.querySelectorAll('[data-extension-id="' + extensionId + '"]').forEach(function(el) {
                                el.disabled = !!disabled;
                            });
                        }
                        function postExtensionResponse(btn) {
                            if (!btn) return;
                            var extensionId = btn.getAttribute('data-extension-id');
                            var decision = btn.getAttribute('data-decision');
                            var reason = btn.getAttribute('data-reason') || '';
                            var useOther = btn.getAttribute('data-use-other-input') === '1';
                            var note = '';
                            if (useOther) {
                                var input = document.querySelector('[data-extension-other-input="' + extensionId + '"]');
                                note = input ? String(input.value || '').trim() : '';
                                if (!note) {
                                    alert('Please enter reason');
                                    return;
                                }
                            }
                            var fd = new FormData();
                            fd.append('extension_id', extensionId);
                            fd.append('decision', decision);
                            if (reason) fd.append('reason', reason);
                            if (note) fd.append('note', note);
                            setExtensionButtonsDisabled(extensionId, true);
                            fetch('respond_session_extension.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                .then(function(r) { return r.json(); })
                                .then(function(data) {
                                    var msg = document.querySelector('[data-extension-msg="' + extensionId + '"]');
                                    if (msg) {
                                        msg.classList.remove('hidden');
                                        msg.textContent = data && data.message ? data.message : (data && data.ok ? 'Saved' : 'Failed');
                                    }
                                    if (data && data.ok) {
                                        var card = document.querySelector('[data-extension-card="' + extensionId + '"]');
                                        if (card) card.remove();
                                    } else {
                                        setExtensionButtonsDisabled(extensionId, false);
                                    }
                                })
                                .catch(function() {
                                    setExtensionButtonsDisabled(extensionId, false);
                                    alert('Request failed');
                                });
                        }
                        function toggleOtherReason(btn) {
                            if (!btn) return;
                            var extensionId = btn.getAttribute('data-extension-id');
                            var wrap = document.querySelector('[data-extension-other-wrap="' + extensionId + '"]');
                            if (wrap) wrap.classList.toggle('hidden');
                        }
                        window.submitExtensionResponse = postExtensionResponse;
                        window.toggleExtensionOtherReason = toggleOtherReason;
                        document.addEventListener('click', function(e) {
                            var otherBtn = e.target.closest('.ext-response-other-btn');
                            if (otherBtn) {
                                return;
                            }
                        });
                        setInterval(function() {
                            if (document.querySelector('[data-extension-card]')) {
                                window.location.reload();
                            }
                        }, 60000);
                    })();
                </script>
            <?php elseif ($page === 'scheduler'): ?>
                <?php 
                $reg_id = $profile_data ? (int) ($profile_data['id'] ?? 0) : 0; 
                $assigned_staff_id = (int) ($resolved_assigned_staff_id ?? 0);
                $has_assigned_slot = $profile_data
                    && !empty($profile_data['appointment_date'] ?? '')
                    && !empty($profile_data['appointment_time'] ?? '');

                $can_book_appt = $reg_id > 0 && $appt_book_dept_id > 0 && $appt_book_dept_name !== '' && !$athlete_pkg_limit_reached;
                $assigned_staff_matches_booking_dept = $assigned_staff_id > 0
                    && $appt_book_dept_id > 0
                    && dept_session_staff_is_mapped_to_department($conn, $assigned_staff_id, (int)$appt_book_dept_id);
                $can_direct_book_assigned_specialist = $reg_id > 0 && $assigned_staff_id > 0 && $assigned_staff_matches_booking_dept && !$has_assigned_slot && !$athlete_pkg_limit_reached;

                $assigned_specialist_name = '';
                if ($assigned_staff_id > 0) {
                    $spQ = $conn->prepare("SELECT full_name FROM staff WHERE staff_id = ? LIMIT 1");
                    if ($spQ) {
                        $spQ->bind_param('i', $assigned_staff_id);
                        $spQ->execute();
                        $spR = $spQ->get_result()->fetch_assoc();
                        $spQ->close();
                        if ($spR && isset($spR['full_name'])) {
                            $assigned_specialist_name = trim((string) $spR['full_name']);
                        }
                    }
                }

                $show_booking_modal = $can_direct_book_assigned_specialist || $can_book_appt;
                ?>
                <div class="max-w-full px-2 md:px-6">
                    <?php if ($reg_id <= 0): ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-12 text-center shadow-lg mt-4">
                            <div
                                class="w-20 h-20 rounded-full bg-[#005af5]/10 flex items-center justify-center text-4xl mx-auto mb-4">
                                <span class="text-lg font-bold text-[#005af5]">S</span></div>
                            <h2 class="text-xl font-bold text-[#0a192f] mb-2">Scheduler</h2>
                            <p class="text-slate-500">Your scheduler will appear once your registration is linked to this login.
                            </p>
                        </div>
                    <?php else: ?>
                        <div class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl shadow-lg hover:shadow-xl transition-all duration-300 overflow-hidden flex flex-col h-full transform hover:scale-[1.01]">
                            <div class="hidden md:block p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">My Scheduler</h2>
                                <p class="text-slate-500 text-sm mt-1">View your counselling sessions and specialist
                                    appointments. You can book appointments by clicking an available slot in the scheduler.</p>
                                <div class="mt-4 flex flex-wrap gap-3 text-xs text-slate-600">
                                    <span class="inline-flex items-center gap-2"><span
                                            class="w-3 h-3 rounded-full bg-blue-600"></span> Appointment</span>
                                    <span class="inline-flex items-center gap-2"><span
                                            class="w-3 h-3 rounded-full bg-emerald-600"></span> Allotted session</span>
                                    <span class="inline-flex items-center gap-2"><span
                                            class="w-3 h-3 rounded-full bg-amber-500"></span> Counselling</span>
                                </div>
                            </div>
                            <div class="p-2 md:p-6">
                                <style>
                                    @media (max-width: 768px) {
                                        #athleteSchedulerCalendar .fc-header-toolbar {
                                            flex-direction: column;
                                            gap: 0.5rem;
                                            margin-bottom: 0.75rem !important;
                                        }
                                        #athleteSchedulerCalendar .fc-toolbar-title {
                                            font-size: 1.25rem !important;
                                        }
                                        #athleteSchedulerCalendar .fc-button {
                                            padding: 0.25rem 0.5rem !important;
                                            font-size: 0.875rem !important;
                                            height: auto !important;
                                        }
                                        #athleteSchedulerCalendar .fc-timegrid-slot-label {
                                            font-size: 0.75rem !important;
                                        }
                                        /* Stack FullCalendar header items on narrow screens to prevent sideways overflow */
                                        #athleteSchedulerCalendar .fc-header-toolbar {
                                            flex-wrap: wrap;
                                            justify-content: center;
                                            gap: 0.5rem;
                                            position: relative;
                                            z-index: 20;
                                        }
                                        #athleteSchedulerCalendar .fc-toolbar-title {
                                            font-size: 1.25rem !important;
                                        }
                                        #athleteSchedulerCalendar .fc-button {
                                            padding: 0.35rem 0.6rem !important;
                                            font-size: 0.85rem !important;
                                        }
                                        /* Safe text-scaling for squeezed columns in Week view on mobile */
                                        #athleteSchedulerCalendar .fc-timegrid-slot-label {
                                            font-size: 0.75rem !important;
                                        }
                                        #athleteSchedulerCalendar .fc-col-header-cell-cushion {
                                            font-size: 0.7rem !important;
                                            padding: 2px !important;
                                        }
                                        #athleteSchedulerCalendar .fc-event-title,
                                        #athleteSchedulerCalendar .fc-event-time {
                                            font-size: 0.65rem !important;
                                            line-height: 1.1 !important;
                                        }
                                    }
                                </style>
                                <div id="athleteSchedulerCalendar"
                                    class="bg-white rounded-xl border border-slate-100 shadow-inner min-h-[680px] p-2 md:p-4"></div>
                                <p id="athleteSchedulerError" class="hidden mt-3 text-sm text-red-500"></p>
                            </div>
                        </div>

                        <!-- Booking Modal -->
                        <div id="bookingModal" class="fixed inset-0 z-[60] hidden overflow-y-auto" aria-modal="true">
                            <div class="flex min-h-full items-center justify-center p-4">
                                <div class="fixed inset-0 bg-black/60" onclick="closeBookingModal()"></div>
                                <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-md border border-slate-200 p-6 z-10">
                                    <div class="flex justify-between items-center mb-4">
                                        <h2 class="text-xl font-bold text-[#0a192f]">Book Appointment</h2>
                                        <button type="button" onclick="closeBookingModal()" class="text-slate-500 hover:text-slate-700 p-1">✕</button>
                                    </div>
                                    <?php if ($show_booking_modal): ?>
                                        <?php if ($can_direct_book_assigned_specialist): ?>
                                            <div class="mb-4">
                                                <label class="block text-slate-500 text-sm font-semibold mb-1">Department</label>
                                                <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($appt_book_dept_name !== '' ? $appt_book_dept_name : 'Assigned department'); ?></p>
                                            </div>
                                            <div class="mb-4">
                                                <label class="block text-slate-500 text-sm font-semibold mb-1">Specialist</label>
                                                <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($assigned_specialist_name !== '' ? $assigned_specialist_name : 'Assigned specialist'); ?></p>
                                            </div>
                                        <?php else: ?>
                                            <div class="mb-4">
                                                <label class="block text-slate-500 text-sm font-semibold mb-1">Department</label>
                                                <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($appt_book_dept_name); ?></p>
                                            </div>
                                        <?php endif; ?>
                                        <form id="schedulerBookingForm">
                                            <input type="hidden" name="registration_id" value="<?php echo $reg_id; ?>">
                                            <input type="hidden" name="department_id" value="<?php echo (int) $appt_book_dept_id; ?>">
                                            <input type="hidden" name="staff_id" value="<?php echo (int) ($can_direct_book_assigned_specialist ? $assigned_staff_id : 0); ?>">
                                            <div class="space-y-4">
                                                <div>
                                                    <label class="block text-slate-500 text-sm font-semibold mb-1">Date</label>
                                                    <input type="date" id="sBookingDate" name="requested_date" min="<?php echo date('Y-m-d'); ?>" class="w-full bg-slate-50 border border-slate-200 text-[#0a192f] px-4 py-2.5 rounded-lg focus:ring-2 focus:ring-[#005af5] outline-none" required readonly>
                                                </div>
                                                <div id="sSlotSection">
                                                    <label class="block text-slate-500 text-sm font-semibold mb-1">Select time slot</label>
                                                    <select id="sBookingSlot" name="slot" class="w-full bg-slate-50 border border-slate-200 text-[#0a192f] px-4 py-2.5 rounded-lg focus:ring-2 focus:ring-[#005af5] outline-none" required>
                                                        <option value="">- Choose time -</option>
                                                    </select>
                                                    <p id="sSlotHint" class="text-slate-500 text-xs mt-1"></p>
                                                    <p id="sAvailabilityMsg" class="text-xs mt-2 font-bold hidden"></p>
                                                </div>
                                                <div class="pt-2">
                                                    <button type="submit" id="sBookingSubmitBtn" class="w-full bg-[#005af5] hover:bg-blue-600 text-white font-semibold py-3 px-4 rounded-lg shadow-md transition-all duration-300 disabled:opacity-50" disabled><?php echo $can_direct_book_assigned_specialist ? 'Book Appointment' : 'Submit request'; ?></button>
                                                </div>
                                                <p id="sBookingMessage" class="text-sm hidden"></p>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-900">
                                            <p class="font-semibold mb-1">Booking not available yet</p>
                                            <?php if ($athlete_pkg_limit_reached): ?>
                                                <p>You cannot book new slots because all sessions in your current package are completed (<?php echo (int) $athlete_pkg_used_sessions; ?> / <?php echo (int) $athlete_pkg_total_sessions; ?>).</p>
                                            <?php else: ?>
                                                <p>To request a new time slot, you need a counselling department referral, front-desk allocation to a department, or an assigned specialist.</p>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <script>
                            function closeBookingModal() {
                                var m = document.getElementById('bookingModal');
                                if (m) m.classList.add('hidden');
                            }
                            function openBookingModal(dateStr, timeStr) {
                                var m = document.getElementById('bookingModal');
                                if (!m) return;
                                var dateInput = document.getElementById('sBookingDate');
                                if (dateInput) {
                                    dateInput.value = dateStr;
                                    loadSlotsForDate(dateStr, timeStr);
                                }
                                m.classList.remove('hidden');
                            }

                            <?php if ($show_booking_modal): ?>
                            function pad2(n) { n = n | 0; return (n < 10 ? '0' : '') + n; }
                            /** Normalize to HH:mm (server + FullCalendar may omit leading zeros). */
                            function normHM(t) {
                                if (!t || typeof t !== 'string') return '';
                                var p = t.replace(/^T/, '').split(':');
                                if (p.length < 2) return '';
                                var h = parseInt(p[0], 10), m = parseInt(p[1], 10);
                                if (isNaN(h) || isNaN(m)) return '';
                                h = ((h % 24) + 24) % 24;
                                m = ((m % 60) + 60) % 60;
                                return pad2(h) + ':' + pad2(m);
                            }
                            function minsFromHM(hm) {
                                var p = (hm || '').split(':');
                                var h = parseInt(p[0], 10) || 0;
                                var m = parseInt(p[1], 10) || 0;
                                return h * 60 + m;
                            }
                            /** True if clicked time matches slot start or falls inside [start, end). */
                            function slotMatchesClick(s, wantNorm) {
                                if (!wantNorm) return false;
                                var sn = normHM(s.time || s.start);
                                var en = normHM(s.end || '');
                                if (sn === wantNorm) return true;
                                var wm = minsFromHM(wantNorm);
                                var sm = minsFromHM(sn);
                                if (!en) {
                                    // Direct mode doesn't specify end in the JSON; usually 30-min sessions.
                                    var em = sm + 30;
                                    return wm >= sm && wm < em;
                                }
                                var em = minsFromHM(en);
                                if (em > sm) return wm >= sm && wm < em;
                                return wm >= sm || wm < em;
                            }
                            function loadSlotsForDate(dateStr, timeStr) {
                                var slotSelect = document.getElementById('sBookingSlot');
                                var slotHint = document.getElementById('sSlotHint');
                                var availMsg = document.getElementById('sAvailabilityMsg');
                                var submitBtn = document.getElementById('sBookingSubmitBtn');
                                var directBookingMode = <?php echo $can_direct_book_assigned_specialist ? 'true' : 'false'; ?>;
                                var assignedStaffId = <?php echo (int)$assigned_staff_id; ?>;
                                var deptId = <?php echo (int)$appt_book_dept_id; ?>;
                                var wantNorm = normHM(timeStr || '');
                                
                                slotSelect.innerHTML = '<option value="">Loading...</option>';
                                if (availMsg) { availMsg.classList.add('hidden'); availMsg.textContent = ''; }
                                submitBtn.disabled = true;

                                var fetchUrl = directBookingMode 
                                    ? 'get_available_slots.php?staff_id=' + encodeURIComponent(assignedStaffId) + '&date=' + encodeURIComponent(dateStr)
                                    : 'get_appointment_slots.php?date=' + encodeURIComponent(dateStr) + '&department_id=' + encodeURIComponent(deptId);

                                 function handleSlotResponse(data) {
                                    slotSelect.innerHTML = '<option value="">- Choose time -</option>';
                                    if (data.ok && data.slots && data.slots.length) {
                                        var foundTime = false;
                                        data.slots.forEach(function (s) {
                                            var opt = document.createElement('option');
                                            opt.value = directBookingMode ? s.time : (s.start + '|' + s.end);
                                            opt.textContent = s.label;
                                            slotSelect.appendChild(opt);
                                            
                                            if (wantNorm && !foundTime && slotMatchesClick(s, wantNorm)) {
                                                opt.selected = true;
                                                foundTime = true;
                                            }
                                        });

                                        if (foundTime) {
                                            slotSelect.dispatchEvent(new Event('change'));
                                        }

                                        if (directBookingMode) {
                                            slotHint.textContent = 'Available slots for your assigned specialist.';
                                        } else {
                                            if (data.department && data.department.toLowerCase().indexOf('strength') !== -1) 
                                                slotHint.textContent = '1-hour slots with 5-minute break (Strength & Conditioning).';
                                            else 
                                                slotHint.textContent = '30-minute slots with 5-minute break.';
                                        }
                                        
                                        if (wantNorm && availMsg) {
                                            availMsg.classList.remove('hidden');
                                            if (foundTime) {
                                                availMsg.textContent = '✓ Specialist is available';
                                                availMsg.className = 'text-xs mt-2 font-bold text-emerald-600';
                                            } else {
                                                availMsg.textContent = '✗ Specialist is busy at ' + wantNorm + '. Please select another slot.';
                                                availMsg.className = 'text-xs mt-2 font-bold text-rose-600';
                                            }
                                        }
                                        submitBtn.disabled = !foundTime;
                                    } else {
                                        slotSelect.innerHTML = '<option value="">No slots available</option>';
                                        slotHint.textContent = '';
                                        if (wantNorm && availMsg) {
                                            availMsg.classList.remove('hidden');
                                            availMsg.textContent = '✗ No slots available on this date.';
                                            availMsg.className = 'text-xs mt-2 font-bold text-rose-600';
                                        }
                                    }
                                 }

                                 fetch(fetchUrl, { credentials: 'same-origin' })
                                     .then(function (r) { return r.json(); })
                                     .then(handleSlotResponse)
                                     .catch(function () { 
                                         slotSelect.innerHTML = '<option value="">Error loading slots</option>'; 
                                         submitBtn.disabled = true; 
                                     });
                            }

                            (function() {
                                var form = document.getElementById('schedulerBookingForm');
                                var slotSelect = document.getElementById('sBookingSlot');
                                var submitBtn = document.getElementById('sBookingSubmitBtn');
                                var msgEl = document.getElementById('sBookingMessage');
                                var directBookingMode = <?php echo $can_direct_book_assigned_specialist ? 'true' : 'false'; ?>;
                                
                                if (slotSelect) {
                                    slotSelect.addEventListener('change', function () { 
                                        submitBtn.disabled = !this.value;
                                        // Update availability info when manually changed
                                        var availMsg = document.getElementById('sAvailabilityMsg');
                                        if (availMsg) {
                                            if (this.value) {
                                                var lbl = slotSelect.options[slotSelect.selectedIndex].text;
                                                var tPart = lbl.split(' - ')[0].split(' – ')[0]; // support both hyphen types
                                                availMsg.textContent = '✓ Specialist is available ';
                                                availMsg.className = 'text-xs mt-2 font-bold text-emerald-600';
                                                availMsg.classList.remove('hidden');
                                            } else {
                                                availMsg.classList.add('hidden');
                                            }
                                        }
                                    });
                                }

                                if (form) {
                                    form.addEventListener('submit', function (e) {
                                        e.preventDefault();
                                        var slotVal = slotSelect.value;
                                        if (!slotVal) return;
                                        var fd = new FormData(form);
                                        
                                        submitBtn.disabled = true;
                                        if (directBookingMode) {
                                            var dateInput = document.getElementById('sBookingDate');
                                            fd.append('appointment_date', dateInput ? dateInput.value : '');
                                            fd.append('appointment_time', slotVal);
                                            fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                                .then(function (r) { return r.json(); })
                                                .then(function (data) {
                                                    if (data.ok) {
                                                        msgEl.textContent = data.message || 'Appointment booked successfully';
                                                        msgEl.className = 'text-sm text-green-400 mt-2 block';
                                                        setTimeout(function () { window.location.reload(); }, 900);
                                                    } else {
                                                        msgEl.textContent = data.message || 'Booking failed.';
                                                        msgEl.className = 'text-sm text-red-400 mt-2 block';
                                                        submitBtn.disabled = false;
                                                    }
                                                })
                                                .catch(function () {
                                                    msgEl.textContent = 'Booking failed.';
                                                    msgEl.className = 'text-sm text-red-400 mt-2 block';
                                                    submitBtn.disabled = false;
                                                });
                                        } else {
                                            var parts = slotVal.split('|');
                                            fd.append('slot_start', parts[0]);
                                            fd.append('slot_end', parts[1] || parts[0]);
                                            fetch('submit_appointment_request.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                                .then(function (r) { return r.json(); })
                                                .then(function (data) {
                                                    if (data.ok) {
                                                        msgEl.textContent = data.message;
                                                        msgEl.className = 'text-sm text-green-400 mt-2 block';
                                                        setTimeout(function () { window.location.reload(); }, 900);
                                                    } else {
                                                        msgEl.textContent = data.message || 'Request failed.';
                                                        msgEl.className = 'text-sm text-red-400 mt-2 block';
                                                        submitBtn.disabled = false;
                                                    }
                                                })
                                                .catch(function () {
                                                    msgEl.textContent = 'Request failed.';
                                                    msgEl.className = 'text-sm text-red-400 mt-2 block';
                                                    submitBtn.disabled = false;
                                                });
                                        }
                                    });
                                }
                            })();
                            <?php endif; ?>

                            (function () {
                                var calendarEl = document.getElementById('athleteSchedulerCalendar');
                                var errorEl = document.getElementById('athleteSchedulerError');
                                if (!calendarEl) return;
                                
                                function showCalendarLoadError() {
                                    if (!errorEl) return;
                                    errorEl.textContent = 'Scheduler unavailable: FullCalendar failed to load.';
                                    errorEl.classList.remove('hidden');
                                }
                                
                                function initCalendar() {
                                    if (!window.FullCalendar || !window.FullCalendar.Calendar) {
                                        showCalendarLoadError();
                                        return;
                                    }
                                
                                var initialViewMode = window.innerWidth < 768 ? 'timeGridDay' : 'timeGridWeek';
                                var rightToolbar = window.innerWidth < 768 ? 'timeGridDay,timeGridWeek,dayGridMonth' : 'timeGridWeek,timeGridDay,dayGridMonth';

                                var calendar = new FullCalendar.Calendar(calendarEl, {
                                    initialView: initialViewMode,
                                    height: 'auto',
                                    nowIndicator: true,
                                    slotMinTime: '06:00:00',
                                    slotMaxTime: '22:00:00',
                                    customButtons: {
                                        myCustomToday: {
                                            text: 'today',
                                            click: function() {
                                                calendar.today();
                                                if (window.innerWidth < 768) {
                                                    calendar.changeView('timeGridDay');
                                                }
                                            }
                                        }
                                    },
                                    headerToolbar: { left: 'prev,next myCustomToday', center: 'title', right: rightToolbar },
                                    buttonText: { week: 'week', day: 'day', month: 'month' },
                                    events: function (fetchInfo, success, failure) {
                                        var startD = fetchInfo.startStr.split('T')[0];
                                        var endD = fetchInfo.endStr.split('T')[0];
                                        var fetchUrl = 'fetch_athlete_scheduler_events.php?registration_id=<?php echo (int)$reg_id; ?>&start=' + encodeURIComponent(startD) + '&end=' + encodeURIComponent(endD);
                                        fetch(fetchUrl, { credentials: 'same-origin' })
                                            .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                                            .then(function (data) {
                                                if (errorEl) errorEl.classList.add('hidden');
                                                success(Array.isArray(data) ? data : []);
                                            })
                                            .catch(function () {
                                                if (errorEl) {
                                                    errorEl.textContent = 'Could not load scheduler events right now.';
                                                    errorEl.classList.remove('hidden');
                                                }
                                                failure();
                                            });
                                    },
                                    dateClick: function (info) {
                                        <?php if ($show_booking_modal): ?>
                                            var d = info.date;
                                            var clickedDate = d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
                                            var timeStr = pad2(d.getHours()) + ':' + pad2(d.getMinutes());
                                            
                                            var dtRaw = new Date();
                                            var today = new Date(dtRaw.getTime() - (dtRaw.getTimezoneOffset() * 60000)).toISOString().split('T')[0];
                                            if (clickedDate < today) {
                                                if (errorEl) {
                                                    errorEl.textContent = 'Cannot book appointments on past dates.';
                                                    errorEl.classList.remove('hidden');
                                                    setTimeout(function() { errorEl.classList.add('hidden'); }, 3500);
                                                }
                                                return;
                                            }
                                            openBookingModal(clickedDate, timeStr);
                                        <?php else: ?>
                                            if (errorEl) {
                                                <?php if ($athlete_pkg_limit_reached): ?>
                                                errorEl.textContent = 'Booking is unavailable: all sessions in your package are completed.';
                                                <?php else: ?>
                                                errorEl.textContent = 'Booking is currently unavailable.';
                                                <?php endif; ?>
                                                errorEl.classList.remove('hidden');
                                                setTimeout(function () { errorEl.classList.add('hidden'); }, 3500);
                                            }
                                        <?php endif; ?>
                                    },
                                    eventClick: function (info) {
                                        var ep = info.event.extendedProps || {};
                                        var details = [];
                                        if (ep.type) details.push('Type: ' + ep.type);
                                        if (ep.departmentName) details.push('Department: ' + ep.departmentName);
                                        if (ep.specialistName) details.push('Specialist: ' + ep.specialistName);
                                        if (ep.counsellorName) details.push('Counsellor: ' + ep.counsellorName);
                                        if (ep.status) details.push('Status: ' + ep.status);
                                        
                                        var msg = (info.event.title || 'Session') + (details.length ? '\n\n' + details.join('\n') : '');
                                        if (errorEl) {
                                            errorEl.innerText = msg;
                                            errorEl.style.whiteSpace = 'pre-wrap';
                                            errorEl.classList.remove('text-red-500', 'hidden');
                                            errorEl.classList.add('text-blue-600', 'p-3', 'bg-blue-50', 'rounded-lg');
                                            
                                            setTimeout(function() { 
                                                errorEl.classList.add('hidden', 'text-red-500'); 
                                                errorEl.classList.remove('text-blue-600', 'p-3', 'bg-blue-50', 'rounded-lg');
                                                errorEl.innerText = '';
                                            }, 7000);
                                        }
                                    }
                                });
                                calendar.render();
                                }
                                
                                // In some environments CDN scripts can load slightly late; retry before failing hard.
                                if (window.FullCalendar && window.FullCalendar.Calendar) {
                                    initCalendar();
                                } else {
                                    var tries = 0;
                                    var maxTries = 12;
                                    var timer = window.setInterval(function () {
                                        tries++;
                                        if (window.FullCalendar && window.FullCalendar.Calendar) {
                                            window.clearInterval(timer);
                                            initCalendar();
                                            return;
                                        }
                                        if (tries >= maxTries) {
                                            window.clearInterval(timer);
                                            showCalendarLoadError();
                                        }
                                    }, 250);
                                }
                            })();
                        </script>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="max-w-full px-2 md:px-6">
                    <?php if (!$profile_data || empty($profile_data['id'])): ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-12 text-center shadow-lg mt-4">
                            <div
                                class="w-20 h-20 rounded-full bg-[#005af5]/10 flex items-center justify-center text-4xl mx-auto mb-4">
                                <span class="text-lg font-bold text-[#005af5]">R</span></div>
                            <h2 class="text-xl font-bold text-[#0a192f] mb-2">Reports</h2>
                            <p class="text-slate-500">Your reports will appear here once your registration is linked to this
                                login.</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-8">
                            <!-- Premium Package & Sessions Overview (Repositioned to Top) -->
                            <div class="bg-white/40 backdrop-blur-3xl shadow-xl border border-white/60 rounded-[2.5rem] p-8 space-y-8 transition-all duration-500 hover:shadow-2xl">
                                <div class="flex items-center justify-between gap-4 border-b border-white/40 pb-6">
                                    <div>
                                        <h2 class="text-xl font-bold text-[#0a192f] tracking-tight">Active Plan & Credits</h2>
                                        <p class="text-slate-500 text-sm mt-1">Real-time tracking of your SSE package status.</p>
                                    </div>
                                    <div class="w-14 h-14 rounded-2xl bg-blue-500/10 flex items-center justify-center text-blue-600 shrink-0 shadow-inner">
                                        <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" /></svg>
                                    </div>
                                </div>

                                <div class="space-y-6">
                                    <div class="p-8 rounded-[2rem] bg-gradient-to-br from-[#0a192f] via-[#1e293b] to-[#0f172a] text-white shadow-2xl relative overflow-hidden group">
                                        <!-- Decorative elements -->
                                        <div class="absolute -right-16 -top-16 w-64 h-64 bg-blue-500/20 blur-[100px] rounded-full group-hover:bg-blue-500/30 transition-all duration-700"></div>
                                        <div class="absolute -left-10 -bottom-10 w-48 h-48 bg-indigo-500/10 blur-[80px] rounded-full"></div>
                                        
                                        <div class="relative z-10">
                                            <div class="flex justify-between items-start mb-6">
                                                <div>
                                                    <p class="text-blue-300 text-[10px] font-black uppercase tracking-[0.25em] mb-2 leading-none">Subscription Profile</p>
                                                    <?php if ($report_package): ?>
                                                        <?php $pkgDisplay = str_replace('_', ' ', $report_package); ?>
                                                        <div class="text-3xl font-black tracking-tighter"><?php echo htmlspecialchars($pkgDisplay); ?></div>
                                                    <?php else: ?>
                                                        <div class="text-slate-400 text-lg italic font-bold">Package Pending Registration</div>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($pkg_validity_end): ?>
                                                    <div class="text-right">
                                                        <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mb-1">Valid Until</p>
                                                        <div class="text-xs font-bold text-emerald-400 bg-emerald-400/10 px-3 py-1 rounded-full border border-emerald-400/20 inline-block"><?php echo $pkg_validity_end; ?></div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <?php if ($pkg_show_session_boxes): ?>
                                                <div class="mt-8">
                                                    <div class="flex items-center justify-between gap-3 mb-3">
                                                        <div class="flex items-center gap-2">
                                                            <div class="w-1.5 h-1.5 rounded-full bg-blue-400 animate-pulse"></div>
                                                            <span class="text-[10px] font-black uppercase tracking-widest text-blue-200/80">Usage Metrics</span>
                                                        </div>
                                                        <div class="text-[11px] font-black tracking-tight text-[#ffffff] bg-blue-600/40 backdrop-blur-md px-4 py-1.5 rounded-full border border-white/10 shadow-lg flex items-center gap-2">
                                                            <span class="opacity-70 uppercase tracking-widest text-[9px]">Completed:</span> <?php echo (int) $pkg_used_sessions; ?> 
                                                            <span class="w-px h-2.5 bg-white/20 mx-1"></span>
                                                            <span class="opacity-70 uppercase tracking-widest text-[9px]">Remaining:</span> <?php echo max(0, (int) $pkg_total_sessions - (int) $pkg_used_sessions); ?>
                                                        </div>
                                                    </div>
                                                    <?php
                                                    $pct = $pkg_total_sessions > 0 ? min(100, max(0, (int) round(($pkg_used_sessions / $pkg_total_sessions) * 100))) : 0;
                                                    ?>
                                                    <div class="w-full h-3.5 rounded-full bg-white/5 shadow-inner mb-2 overflow-hidden p-0.5 border border-white/5 relative">
                                                        <div class="h-full bg-gradient-to-r from-blue-500 via-blue-400 to-indigo-500 rounded-full transition-all duration-1000 shadow-[0_0_20px_rgba(59,130,246,0.6)]" style="width: <?php echo $pct; ?>%;">
                                                            <div class="absolute inset-0 bg-gradient-to-t from-black/20 to-transparent"></div>
                                                        </div>
                                                    </div>
                                                    <div class="flex justify-between items-center text-[10px] font-bold text-slate-500 tracking-wider">
                                                        <span>0% START</span>
                                                        <span class="text-blue-400"><?php echo $pct; ?>% PROGRESS</span>
                                                        <span>100% COMPLETE</span>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php if ($pkg_show_session_boxes): ?>
                                        <div class="p-8 rounded-[2rem] bg-white shadow-[inset_0_2px_15px_rgba(0,0,0,0.03)] border border-slate-100">
                                            <div class="flex items-center justify-center gap-3 mb-8">
                                                <div class="h-px bg-slate-200 flex-1"></div>
                                                <p class="text-[10px] font-black uppercase tracking-[0.25em] text-slate-400">Individual Session Tracking</p>
                                                <div class="h-px bg-slate-200 flex-1"></div>
                                            </div>
                                            <div class="flex flex-wrap gap-4 justify-center">
                                                <?php 
                                                $box_count = min(200, max(0, (int)$pkg_total_sessions));
                                                for ($i = 1; $i <= $box_count; $i++): 
                                                ?>
                                                    <?php $done = $i <= $pkg_used_sessions; ?>
                                                    <div class="group relative flex items-center justify-center w-11 h-11 rounded-2xl border-2 transition-all duration-500 <?php echo $done ? 'border-emerald-500/30 bg-emerald-500 text-white shadow-[0_10px_20px_rgba(16,185,129,0.25)]' : 'border-slate-100 bg-slate-50/50 text-slate-300 hover:border-blue-300 hover:bg-white hover:text-blue-500 hover:shadow-lg hover:-translate-y-1'; ?>" title="Session <?php echo $i; ?>">
                                                        <?php if ($done): ?>
                                                            <svg class="w-5 h-5 animate-pulse" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                        <?php else: ?>
                                                            <span class="text-[11px] font-black tracking-tight"><?php echo $i; ?></span>
                                                        <?php endif; ?>
                                                        
                                                        <!-- Tooltip -->
                                                        <div class="absolute bottom-full left-1/2 -translate-x-1/2 mb-3 px-3 py-1.5 bg-slate-900 text-white text-[9px] font-bold rounded-lg opacity-0 group-hover:opacity-100 transition-all pointer-events-none whitespace-nowrap z-50">
                                                            Session <?php echo $i; ?>: <?php echo $done ? 'COMPLETED' : 'PENDING'; ?>
                                                            <div class="absolute top-full left-1/2 -translate-x-1/2 -mt-1 border-4 border-transparent border-t-slate-900"></div>
                                                        </div>
                                                    </div>
                                                <?php endfor; ?>
                                                <?php for ($j = 0; $j < $pkg_extra_locked_boxes; $j++): ?>
                                                    <div class="flex items-center justify-center w-11 h-11 rounded-2xl border border-dashed border-slate-200 bg-slate-50/30 text-slate-300 opacity-40 cursor-not-allowed" title="Future slot">
                                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" /></svg>
                                                    </div>
                                                <?php endfor; ?>
                                            </div>
                                            <div class="mt-8 p-4 rounded-2xl bg-blue-50/50 border border-blue-100 flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full bg-blue-500/10 flex items-center justify-center text-blue-600">
                                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                </div>
                                                <p class="text-[10px] text-blue-800 font-medium leading-relaxed italic">Sessions are automatically marked as completed in the system after your specialist session is finalized.</p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                        <?php if (!empty($athlete_package_kpi_cards)): ?>
                            <div class="grid grid-cols-12 gap-6">
                                <?php foreach ($athlete_package_kpi_cards as $card): ?>
                                    <?php
                                    $dept = (string)($card['department'] ?? '');
                                    $card_icon = '📋';
                                    $card_colors = 'bg-blue-500/10 border-blue-200/50 text-blue-700';
                                    $grad_colors = 'from-blue-600 to-blue-400';
                                    
                                    if (stripos($dept, 'Physio') !== false) {
                                        $card_icon = '🏥'; $card_colors = 'bg-blue-500/15 border-blue-200/50 text-blue-700'; $grad_colors = 'from-blue-600 to-blue-400';
                                    } elseif (stripos($dept, 'Strength') !== false || stripos($dept, 'S&C') !== false) {
                                        $card_icon = '🏋️'; $card_colors = 'bg-emerald-500/15 border-emerald-200/50 text-emerald-700'; $grad_colors = 'from-emerald-600 to-emerald-400';
                                    } elseif (stripos($dept, 'Psych') !== false) {
                                        $card_icon = '🧠'; $card_colors = 'bg-violet-500/15 border-violet-200/50 text-violet-700'; $grad_colors = 'from-violet-600 to-violet-400';
                                    }
                                    ?>
                                    <div class="col-span-12 sm:col-span-6 lg:col-span-4 relative group overflow-hidden rounded-[2rem] border border-white/60 bg-white/40 backdrop-blur-2xl shadow-xl transition-all duration-500 hover:shadow-2xl hover:-translate-y-1.5 p-7">
                                        <!-- Decorative gradient blob -->
                                        <div class="absolute -right-10 -top-10 w-36 h-36 blur-3xl opacity-20 bg-gradient-to-br <?php echo $grad_colors; ?> group-hover:opacity-40 transition-opacity"></div>
                                        
                                        <div class="flex items-center gap-4 mb-6">
                                            <div class="w-14 h-14 flex items-center justify-center rounded-2xl <?php echo $card_colors; ?> text-2xl shadow-inner"><?php echo $card_icon; ?></div>
                                            <div>
                                                <p class="text-[10px] font-black uppercase tracking-[0.15em] text-slate-400 leading-none mb-1">Department</p>
                                                <h3 class="text-base font-bold text-slate-800 leading-tight"><?php echo htmlspecialchars($dept); ?></h3>
                                            </div>
                                        </div>
                                        
                                        <div class="mt-8 flex items-end justify-between">
                                            <div>
                                                <div class="flex items-center gap-2 mb-1.5">
                                                    <span class="text-[10px] font-black uppercase tracking-widest text-slate-400">Completed</span>
                                                    <span class="text-[11px] font-bold text-slate-700"><?php echo $card['used']; ?></span>
                                                </div>
                                                <p class="text-[10px] font-black uppercase tracking-[0.15em] text-slate-400 leading-none mb-2">Remaining</p>
                                                <div class="text-5xl font-black tracking-tight bg-clip-text text-transparent bg-gradient-to-br <?php echo $grad_colors; ?>"><?php echo $card['remaining']; ?></div>
                                            </div>
                                            <div class="pb-1">
                                                <div class="text-[10px] font-bold text-slate-400 text-right mb-2 text-xs">Progress</div>
                                                <?php $pct = $card['total'] > 0 ? min(100, max(0, (int) round(($card['used'] / $card['total']) * 100))) : 0; ?>
                                                <div class="h-2 w-24 bg-slate-200/60 rounded-full overflow-hidden backdrop-blur-sm border border-white/20">
                                                    <div class="h-full bg-gradient-to-r <?php echo $grad_colors; ?> rounded-full shadow-[0_0_8px_rgba(0,0,0,0.1)] transition-all duration-1000" style="width: <?php echo $pct; ?>%"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <div class="bg-white/80 backdrop-blur-3xl shadow-xl border border-white/60 rounded-[2.5rem] overflow-hidden">
                            <div class="p-8 border-b border-white/40 flex items-center justify-between gap-4 bg-gradient-to-r from-blue-50/50 to-transparent">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Specialist Reports</h2>
                                    <p class="text-slate-500 text-sm mt-1">Detailed session notes from your specialists.</p>
                                </div>
                                <div class="w-14 h-14 rounded-2xl bg-[#005af5]/10 flex items-center justify-center text-[#005af5] shrink-0 shadow-inner">
                                    <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                </div>
                            </div>
                            <div class="divide-y divide-slate-100/50">
                                <?php if (count($athlete_reports_feed) > 0): ?>
                                    <?php foreach ($athlete_reports_feed as $item): ?>
                                        <?php
                                        $k = $item['kind'];
                                        $badge = $k === 'snc' ? 'S&C' : ($k === 'physio' ? 'Physio' : 'Psych');
                                        $badgeCls = $k === 'snc' ? 'bg-sky-100 text-sky-700' : ($k === 'physio' ? 'bg-cyan-100 text-cyan-800' : 'bg-violet-100 text-violet-800');
                                        $sdt = htmlspecialchars((string) ($item['created_at'] ?? ''));
                                        $specn = trim((string) ($item['specialist_name'] ?? ''));
                                        ?>
                                        <div class="group">
                                            <a href="<?php echo htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'); ?>" class="flex items-center justify-between gap-4 p-6 hover:bg-white transition-all duration-300">
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex items-center gap-2 mb-2">
                                                        <span class="text-[10px] font-black uppercase tracking-widest px-2.5 py-1 rounded-lg <?php echo $badgeCls; ?> shadow-sm"><?php echo htmlspecialchars($badge); ?></span>
                                                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider"><?php echo $sdt; ?></span>
                                                    </div>
                                                    <p class="font-bold text-[#0a192f] text-lg mb-1 group-hover:text-[#005af5] transition-colors"><?php echo htmlspecialchars((string) ($item['label'] ?? 'Report')); ?></p>
                                                    <?php if ($specn !== ''): ?>
                                                        <p class="text-sm text-slate-500 flex items-center gap-1.5">
                                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                                                            <?php echo htmlspecialchars($specn); ?>
                                                        </p>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="w-10 h-10 rounded-full border border-slate-100 flex items-center justify-center text-[#005af5] group-hover:bg-[#005af5] group-hover:text-white transition-all duration-300 shadow-sm">
                                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" /></svg>
                                                </div>
                                            </a>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="p-8 text-center bg-slate-50/50">
                                        <p class="text-sm text-slate-600"><span class="font-semibold text-[#0a192f]">Reports:</span> No specialist session reports on file yet.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50 flex items-center justify-between gap-4">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Counselling notes</h2>
                                    <p class="text-slate-500 text-sm mt-1">Notes saved by your counsellor are shown here.</p>
                                </div>
                                <div class="w-14 h-14 rounded-full bg-indigo-500/10 flex items-center justify-center text-sm font-bold text-indigo-700 shrink-0">CN</div>
                            </div>
                            <?php if (!empty($profile_data['counselling_notes_summary'])): ?>
                                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                                    <div class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Current Session Plan</div>
                                    <div class="text-sm font-bold text-slate-700 bg-white p-3 rounded-xl border border-slate-200 shadow-sm leading-relaxed">
                                        <?php echo htmlspecialchars($profile_data['counselling_notes_summary']); ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php if (count($athlete_counselling_notes_feed) > 0): ?>
                                <ul class="divide-y divide-slate-100">
                                    <?php foreach ($athlete_counselling_notes_feed as $note): ?>
                                        <?php
                                            $nDate = trim((string)($note['note_date'] ?? ''));
                                            $nCreated = trim((string)($note['created_at'] ?? ''));
                                            $nWhen = $nDate !== '' ? date('M j, Y', strtotime($nDate)) : ($nCreated !== '' ? date('M j, Y g:i A', strtotime($nCreated)) : '—');
                                            $nSpec = trim((string)($note['specialist_name'] ?? ''));
                                            $nRefer = trim((string)($note['refer_to_department'] ?? ''));
                                            $nTextRaw = trim((string)($note['note_text'] ?? ''));
                                            $nText = $nTextRaw !== '' ? $nTextRaw : 'No note text provided.';
                                            $nLimit = 180;
                                            $nLen = function_exists('mb_strlen') ? mb_strlen($nText, 'UTF-8') : strlen($nText);
                                            $nIsLong = $nLen > $nLimit;
                                            if ($nIsLong) {
                                                $nPreview = function_exists('mb_substr')
                                                    ? mb_substr($nText, 0, $nLimit, 'UTF-8') . '...'
                                                    : substr($nText, 0, $nLimit) . '...';
                                            } else {
                                                $nPreview = $nText;
                                            }
                                        ?>
                                        <li class="p-4">
                                            <div class="flex flex-wrap items-center gap-2 mb-1">
                                                <span class="text-[10px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-md bg-indigo-500/15 text-indigo-700">Counselling</span>
                                                <span class="text-xs text-slate-500"><?php echo htmlspecialchars($nWhen); ?></span>
                                                <?php if ($nSpec !== ''): ?>
                                                    <span class="text-xs text-slate-500">· <?php echo htmlspecialchars($nSpec); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($nRefer !== ''): ?>
                                                <p class="text-xs text-cyan-700 font-medium mb-1">Referred to: <?php echo htmlspecialchars($nRefer); ?></p>
                                            <?php endif; ?>
                                            <p class="text-sm text-slate-700 whitespace-pre-line counselling-note-preview"><?php echo htmlspecialchars($nPreview); ?></p>
                                            <?php if ($nIsLong): ?>
                                                <p class="text-sm text-slate-700 whitespace-pre-line hidden counselling-note-full mt-2"><?php echo htmlspecialchars($nText); ?></p>
                                                <button
                                                    type="button"
                                                    class="mt-2 text-xs font-semibold text-[#005af5] hover:underline counselling-note-toggle"
                                                    data-expanded="0"
                                                >
                                                    View full counselling note
                                                </button>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <div class="p-6">
                                    <p class="text-sm text-slate-600"><span class="font-semibold text-[#0a192f]">Counselling notes:</span> No counselling notes on file yet.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function () {

            // ---- Notification bell toggle ----
            var notifBtn   = document.getElementById('ath-notif-btn');
            var notifPanel = document.getElementById('ath-notif-panel');
            if (notifBtn && notifPanel) {
                notifBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var wasHidden = notifPanel.classList.contains('hidden');
                    notifPanel.classList.toggle('hidden');
                    // Small animation
                    if (!notifPanel.classList.contains('hidden')) {
                        notifPanel.style.opacity = '0';
                        notifPanel.style.transform = 'translateY(-6px)';
                        notifPanel.style.transition = 'opacity 0.18s ease, transform 0.18s ease';
                        requestAnimationFrame(function () {
                            notifPanel.style.opacity = '1';
                            notifPanel.style.transform = 'translateY(0)';
                        });
                        if (wasHidden) {
                            fetch('api_ack_dashboard_notifications.php', {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                body: 'context=athlete'
                            }).then(function (r) { return r.json(); }).then(function (d) {
                                if (d && d.ok) {
                                    var badge = document.getElementById('ath-notif-badge');
                                    if (badge) badge.classList.add('hidden');
                                    var nl = document.getElementById('ath-notif-new-label');
                                    if (nl) {
                                        nl.textContent = 'All clear';
                                        nl.className = 'text-xs text-slate-400';
                                    }
                                }
                            }).catch(function () {});
                        }
                    }
                });
                document.addEventListener('click', function (e) {
                    if (!notifPanel.contains(e.target) && e.target !== notifBtn) {
                        notifPanel.classList.add('hidden');
                    }
                });
                notifPanel.querySelectorAll('a').forEach(function (a) {
                    a.addEventListener('click', function () { notifPanel.classList.add('hidden'); });
                });
            }

            // ---- Counselling notes expand/collapse ----
            document.querySelectorAll('.counselling-note-toggle').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var li = btn.closest('li');
                    if (!li) return;
                    var preview = li.querySelector('.counselling-note-preview');
                    var full = li.querySelector('.counselling-note-full');
                    if (!preview || !full) return;

                    var expanded = btn.getAttribute('data-expanded') === '1';
                    if (expanded) {
                        preview.classList.remove('hidden');
                        full.classList.add('hidden');
                        btn.setAttribute('data-expanded', '0');
                        btn.textContent = 'View full counselling note';
                    } else {
                        preview.classList.add('hidden');
                        full.classList.remove('hidden');
                        btn.setAttribute('data-expanded', '1');
                        btn.textContent = 'Hide full counselling note';
                    }
                });
            });
        });
    </script>
    <?php include __DIR__ . '/includes/floating_faq_roles.php'; ?>
</body>
<?php $conn->close(); ?>
</html>

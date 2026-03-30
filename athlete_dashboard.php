<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/booking_department_helpers.php';
require_once __DIR__ . '/includes/patient_package_helpers.php';

$session_role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !in_array($session_role, ['Athlete', 'Visitor'], true)) {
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
                $stmt_reg = $conn->prepare("SELECT * FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor') LIMIT 1");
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
                $stmt_reg = $conn->prepare("SELECT * FROM registrations WHERE LOWER(TRIM(COALESCE(email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor') ORDER BY (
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
$appt_book_dept_id = 0;
$appt_book_dept_name = '';
if ($page === 'appointments') {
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

        $tblAp = $conn->query("SHOW TABLES LIKE 'appointments'");
        if ($tblAp && $tblAp->num_rows > 0) {
            $stAp = $conn->prepare("SELECT a.id, a.start_time, a.end_time, a.status, a.service_type, d.name AS dept_name, s.full_name AS specialist_name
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
        if ($appDate !== '' && $appTime !== '' && in_array($appStat, ['Allotted', 'Pending', 'Allocated to Dept'], true)) {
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
            [$fromStaffDeptId, $fromStaffDeptName] = $resolve_dept_from_staff($conn, $staffForDept);
            if ($fromStaffDeptId > 0 && $fromStaffDeptName !== '') {
                $appt_book_dept_id = $fromStaffDeptId;
                $appt_book_dept_name = $fromStaffDeptName;
            }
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
$report_counselling_fd = null;
if ($page === 'reports' && $profile_data && !empty($profile_data['id'])) {
    $regIdForReport = (int) $profile_data['id'];

    $tblNotes = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
    if ($tblNotes && $tblNotes->num_rows > 0) {
        $hasFormCol = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'")->num_rows > 0;
        if ($hasFormCol) {
            $stmtPkg = $conn->prepare("SELECT form_data FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, created_at DESC LIMIT 1");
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
    $has_pp_created_col = $tblPp && $tblPp->num_rows > 0 && $conn->query("SHOW COLUMNS FROM patient_packages LIKE 'created_at'")->num_rows > 0;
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
            }
            $stPp->close();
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
        $cat = patient_package_catalog_session_totals($catalogKey);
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
        $stSncList = $conn->prepare("SELECT sr.id, sr.created_at, sr.training_type, COALESCE(s.full_name, '') AS specialist_name FROM snc_session_reports sr LEFT JOIN staff s ON s.staff_id = sr.specialist_id WHERE sr.athlete_id = ? AND sr.specialist_id IS NOT NULL AND sr.specialist_id > 0 ORDER BY sr.created_at DESC LIMIT 100");
        if ($stSncList) {
            $stSncList->bind_param('i', $regIdForReport);
            $stSncList->execute();
            $rsSnc = $stSncList->get_result();
            while ($rsSnc && ($rw = $rsSnc->fetch_assoc())) {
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
        $stPh = $conn->prepare("SELECT pr.id, pr.created_at, pr.report_status, COALESCE(st.full_name, '') AS specialist_name FROM physio_session_reports pr INNER JOIN physio_cases pc ON pc.id = pr.case_id LEFT JOIN staff st ON st.staff_id = pc.specialist_id WHERE pc.athlete_id = ? AND pc.specialist_id IS NOT NULL AND pc.specialist_id > 0 ORDER BY pr.created_at DESC LIMIT 100");
        if ($stPh) {
            $stPh->bind_param('i', $regIdForReport);
            $stPh->execute();
            $rph = $stPh->get_result();
            while ($rph && ($rw = $rph->fetch_assoc())) {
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
        $stPsy = $conn->prepare("SELECT psr.id, psr.created_at, COALESCE(s.full_name, '') AS specialist_name FROM psychology_session_reports psr LEFT JOIN staff s ON s.staff_id = psr.specialist_id WHERE psr.athlete_id = ? AND psr.specialist_id IS NOT NULL AND psr.specialist_id > 0 ORDER BY psr.created_at DESC LIMIT 100");
        if ($stPsy) {
            $stPsy->bind_param('i', $regIdForReport);
            $stPsy->execute();
            $rpsy = $stPsy->get_result();
            while ($rpsy && ($rw = $rpsy->fetch_assoc())) {
                $xid = (int) ($rw['id'] ?? 0);
                $athlete_reports_feed[] = $pushReport('psych', $xid, (string) ($rw['created_at'] ?? ''), 'Psychology session', trim((string) ($rw['specialist_name'] ?? '')), 'psychology_report_view.php?report_id=' . $xid . '&source=athlete_reports');
            }
            $stPsy->close();
        }
    }

    usort($athlete_reports_feed, static function (array $a, array $b): int {
        return ($b['_ts'] <=> $a['_ts']);
    });
}

$conn->close();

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

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar"
        class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-black tracking-wider text-[#0a192f] flex items-center gap-2">
                SPORTS SCIENCE ENGINE
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-[#005af5] font-bold">Athlete</span>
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

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16">
                    </path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1 gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-[#0a192f]">
                        <?php echo $page === 'profile' ? 'My Profile' : ($page === 'appointments' ? 'Appointments' : ($page === 'scheduler' ? 'Scheduler' : 'Reports')); ?>
                    </h1>
                    <p class="text-slate-500 text-sm mt-1"><?php echo htmlspecialchars($display_name); ?></p>
                </div>
                <a href="athlete_dashboard.php?page=scheduler"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-[#005af5]/20 bg-white text-[#005af5] hover:bg-[#005af5] hover:text-white text-sm font-semibold transition">
                    Scheduler
                </a>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if ($page === 'profile'): ?>
                <div class="max-w-4xl mx-auto">
                    <?php if ($user_row): ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl shadow-lg hover:shadow-xl transition-all duration-300 overflow-hidden transform hover:scale-[1.01]">
                            <div class="p-8 flex flex-col md:flex-row items-center gap-8 border-b border-white/50">
                                <?php
                                $photo_path = $profile_data ? trim($profile_data['photo_path'] ?? '') : '';
                                $initial = $display_name ? strtoupper(substr($display_name, 0, 1)) : 'A';
                                ?>
                                <div
                                    class="w-32 h-32 rounded-full bg-slate-50 border-4 border-white shadow-lg flex items-center justify-center text-4xl text-slate-500 flex-shrink-0 overflow-hidden relative transition-transform duration-300 hover:scale-105">
                                    <?php if ($photo_path): ?>
                                        <img src="<?php echo htmlspecialchars($photo_path); ?>" alt="Profile"
                                            class="w-full h-full object-cover"
                                            onerror="this.style.display='none'; var s=this.nextElementSibling; if(s) s.style.display='flex';">
                                        <span
                                            class="absolute inset-0 rounded-full bg-slate-50 flex items-center justify-center text-4xl text-slate-500"
                                            style="display:none;"><?php echo $initial; ?></span>
                                    <?php else: ?>
                                        <span><?php echo $initial; ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 text-center md:text-left">
                                    <h2 class="text-2xl font-bold text-[#0a192f]"><?php echo htmlspecialchars($display_name); ?>
                                    </h2>
                                    <p class="text-[#005af5] font-medium mt-1">Athlete</p>
                                    <p class="text-slate-500 text-sm mt-2">Email:
                                        <?php echo htmlspecialchars($user_row['username']); ?>
                                    </p>
                                    <p class="text-slate-500 text-xs mt-1">Account created:
                                        <?php echo date('M j, Y', strtotime($user_row['created_at'])); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="p-8 grid grid-cols-1 md:grid-cols-2 gap-8">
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
                                        <h3 class="text-lg font-bold border-b border-white/50 pb-2 mb-4 text-[#005af5]">Personal Details</h3>
                                        <dl class="space-y-3 text-sm">
                                            <div class="flex justify-between border-b border-white/50 pb-2 gap-4">
                                                <span class="text-slate-500 shrink-0">Phone</span>
                                                <span class="text-[#0a192f] text-right"><?php echo $pdisp($pv('phone')); ?></span>
                                            </div>
                                            <div class="flex justify-between border-b border-white/50 pb-2 gap-4">
                                                <span class="text-slate-500 shrink-0">Date of Birth</span>
                                                <span class="text-[#0a192f] text-right"><?php
                                                    $dobv = $pv('dob');
                                                    echo $dobv !== '' && strtotime($dobv) ? htmlspecialchars(date('M j, Y', strtotime($dobv)), ENT_QUOTES, 'UTF-8') : '—';
                                                ?></span>
                                            </div>
                                            <div class="flex justify-between border-b border-white/50 pb-2 gap-4">
                                                <span class="text-slate-500 shrink-0">Gender</span>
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
                $login_email_for_appts = strtolower(trim((string) ($user_row['username'] ?? '')));

                // Build all registration IDs linked to this login email (handles duplicate/legacy registration rows).
                $appointment_lookup_reg_ids = [];
                if ($reg_id > 0) $appointment_lookup_reg_ids[$reg_id] = true;
                if ($login_email_for_appts !== '') {
                    $esc_email = $conn->real_escape_string($login_email_for_appts);
                    $resIds = $conn->query("
                        SELECT id
                        FROM registrations
                        WHERE LOWER(TRIM(COALESCE(email,''))) = '{$esc_email}'
                          AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete','special_athlete','visitor')
                        ORDER BY reg_date DESC, id DESC
                    ");
                    if ($resIds) {
                        while ($rowId = $resIds->fetch_assoc()) {
                            $rid = (int) ($rowId['id'] ?? 0);
                            if ($rid > 0) $appointment_lookup_reg_ids[$rid] = true;
                        }
                    }
                }
                $appointment_lookup_reg_ids = array_values(array_map('intval', array_keys($appointment_lookup_reg_ids)));
                if ($reg_id <= 0 && !empty($appointment_lookup_reg_ids)) {
                    $reg_id = (int) $appointment_lookup_reg_ids[0];
                }

                // Allocated sessions are written by `book_appointment.php` into `session_allocations`.
                $athlete_session_allocations_list = [];
                $tblSa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
                if ($tblSa && $tblSa->num_rows > 0 && !empty($appointment_lookup_reg_ids)) {
                    $sa_ids_csv = implode(',', array_map('intval', $appointment_lookup_reg_ids));
                    $resSa = $conn->query("
                        SELECT
                            sa.scheduled_date,
                            sa.scheduled_time,
                            COALESCE(sa.status, '') AS alloc_status,
                            COALESCE(sa.session_type, '') AS session_type,
                            COALESCE(st.full_name, '') AS specialist_name,
                            COALESCE(st.department, '') AS dept_name
                        FROM session_allocations sa
                        LEFT JOIN staff st ON st.staff_id = sa.staff_id
                        WHERE sa.registration_id IN ({$sa_ids_csv})
                          AND LOWER(TRIM(COALESCE(sa.session_type,''))) != 'counselling'
                          AND LOWER(TRIM(COALESCE(sa.status,''))) != 'cancelled'
                        ORDER BY sa.scheduled_date DESC, sa.scheduled_time ASC
                        LIMIT 200
                    ");
                    if ($resSa) {
                        while ($rowSa = $resSa->fetch_assoc()) {
                            $athlete_session_allocations_list[] = $rowSa;
                        }
                    }
                }

                $has_confirmed_appts = (
                    count($athlete_appointments_list) > 0
                    || $athlete_reg_queue_slot !== null
                    || count($athlete_session_allocations_list) > 0
                );

                $can_book_appt = $reg_id > 0 && $appt_book_dept_id > 0 && $appt_book_dept_name !== '';
                $show_appointments_cards = $has_confirmed_appts || count($athlete_appointment_requests) > 0 || $can_book_appt || $reg_id > 0;

                // Temporary debug banner (only when explicitly enabled in URL)
                if (isset($_GET['debug_sessions']) && (string) $_GET['debug_sessions'] === '1') {
                    $matchedRegIds = is_array($appointment_lookup_reg_ids) ? $appointment_lookup_reg_ids : [];
                    $matchedRegIds = array_values($matchedRegIds);
                    echo '<div style="margin:16px auto 0; max-width:900px; padding:12px 14px; border:1px solid rgba(239,68,68,0.35); background:rgba(239,68,68,0.08); border-radius:12px; color:#b91c1c; font-size:13px;">';
                    echo '<strong>DEBUG (appointments)</strong><br>';
                    echo 'resolved profile reg_id: <strong>' . htmlspecialchars((string) $reg_id) . '</strong><br>';
                    echo 'email-matched registration_ids: <strong>' . htmlspecialchars(implode(',', $matchedRegIds)) . '</strong><br>';
                    echo 'athlete_appointments_list count: <strong>' . htmlspecialchars((string) count($athlete_appointments_list)) . '</strong><br>';
                    echo 'athlete_reg_queue_slot present: <strong>' . htmlspecialchars($athlete_reg_queue_slot !== null ? 'yes' : 'no') . '</strong><br>';
                    echo 'session_allocations fetched count: <strong>' . htmlspecialchars((string) count($athlete_session_allocations_list)) . '</strong><br>';
                    echo 'appointment_requests count: <strong>' . htmlspecialchars((string) count($athlete_appointment_requests)) . '</strong><br>';
                    echo 'show_appointments_cards: <strong>' . htmlspecialchars($show_appointments_cards ? 'true' : 'false') . '</strong>';
                    echo '</div>';
                }

                // --- Your Session Balance (per-department remaining sessions) ---
                // Matches the same "active package + validity_end_date >= today" logic as get_patient_package.php.
                $session_balance_cards = [];
                if ($reg_id > 0) {
                    $today = date('Y-m-d');
                    $tblPp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
                    if ($tblPp && $tblPp->num_rows > 0) {
                        $hasNutritionTotal = $conn->query("SHOW COLUMNS FROM patient_packages LIKE 'nutrition_total'")->num_rows > 0;
                        $hasNutritionUsed = $conn->query("SHOW COLUMNS FROM patient_packages LIKE 'nutrition_used'")->num_rows > 0;
                        $selectCols = "physio_total, physio_used, snc_total, snc_used, psych_total, psych_used";
                        if ($hasNutritionTotal && $hasNutritionUsed) {
                            $selectCols .= ", nutrition_total, nutrition_used";
                        }

                        $stmtPkg = $conn->prepare("
                            SELECT $selectCols, validity_end_date, status
                            FROM patient_packages
                            WHERE registration_id = ? AND status = 'Active' AND validity_end_date >= ?
                            ORDER BY id DESC LIMIT 1
                        ");
                        if ($stmtPkg) {
                            $stmtPkg->bind_param('is', $reg_id, $today);
                            $stmtPkg->execute();
                            $resPkg = $stmtPkg->get_result();
                            $pkgRow = $resPkg ? $resPkg->fetch_assoc() : null;
                            $stmtPkg->close();

                            if ($pkgRow) {
                                $physio_total = (int) ($pkgRow['physio_total'] ?? 0);
                                $physio_used = (int) ($pkgRow['physio_used'] ?? 0);
                                $physio_remaining = max(0, $physio_total - $physio_used);
                                if ($physio_total > 0) {
                                    $session_balance_cards[] = [
                                        'label' => 'Physiotherapy',
                                        'total' => $physio_total,
                                        'used' => $physio_used,
                                        'remaining' => $physio_remaining,
                                    ];
                                }

                                $snc_total = (int) ($pkgRow['snc_total'] ?? 0);
                                $snc_used = (int) ($pkgRow['snc_used'] ?? 0);
                                $snc_remaining = max(0, $snc_total - $snc_used);
                                if ($snc_total > 0) {
                                    $session_balance_cards[] = [
                                        'label' => 'S&C',
                                        'total' => $snc_total,
                                        'used' => $snc_used,
                                        'remaining' => $snc_remaining,
                                    ];
                                }

                                $psych_total = (int) ($pkgRow['psych_total'] ?? 0);
                                $psych_used = (int) ($pkgRow['psych_used'] ?? 0);
                                $psych_remaining = max(0, $psych_total - $psych_used);
                                if ($psych_total > 0) {
                                    $session_balance_cards[] = [
                                        'label' => 'Psychology',
                                        'total' => $psych_total,
                                        'used' => $psych_used,
                                        'remaining' => $psych_remaining,
                                    ];
                                }

                                if ($hasNutritionTotal && $hasNutritionUsed) {
                                    $nut_total = (int) ($pkgRow['nutrition_total'] ?? 0);
                                    $nut_used = (int) ($pkgRow['nutrition_used'] ?? 0);
                                    $nut_remaining = max(0, $nut_total - $nut_used);
                                    if ($nut_total > 0) {
                                        $session_balance_cards[] = [
                                            'label' => 'Nutrition',
                                            'total' => $nut_total,
                                            'used' => $nut_used,
                                            'remaining' => $nut_remaining,
                                        ];
                                    }
                                }
                            }
                        }
                    }
                }
                ?>
                <div class="max-w-4xl mx-auto space-y-6">
                    <?php if ($reg_id > 0 && !empty($session_balance_cards)): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Your Session Balance</h2>
                                    <p class="text-slate-500 text-sm mt-1">Remaining sessions in your active package.</p>
                                </div>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                                    <?php foreach ($session_balance_cards as $c): ?>
                                        <?php
                                            $total = (int) ($c['total'] ?? 0);
                                            $remaining = (int) ($c['remaining'] ?? 0);
                                            $pct = $total > 0 ? (int) min(100, max(0, round(($remaining / $total) * 100))) : 0;
                                        ?>
                                        <div class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-4 shadow-sm">
                                            <p class="text-slate-500 text-[0.65rem] font-black uppercase tracking-widest">
                                                <?php echo htmlspecialchars((string) ($c['label'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                            </p>
                                            <div class="mt-3 w-full">
                                                <div class="w-full h-2 rounded-full bg-slate-100 shadow-inner overflow-hidden border border-slate-200">
                                                    <div class="h-full rounded-full bg-[#005af5] transition-all duration-300" style="width: <?php echo $pct; ?>%;"></div>
                                                </div>
                                                <div class="mt-2 text-xs text-slate-600 flex items-center justify-between gap-3">
                                                    <span class="text-[#005af5] font-semibold tabular-nums">
                                                        <?php echo $remaining; ?> / <?php echo $total; ?> Sessions Remaining
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($show_appointments_cards): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Your appointments</h2>
                                    <p class="text-slate-500 text-sm mt-1">Confirmed sessions from your calendar and queue.</p>
                                </div>
                            </div>
                            <div class="p-6 overflow-x-auto">
                                <?php if (!$has_confirmed_appts): ?>
                                    <p class="text-slate-500 text-sm text-center py-6">No confirmed appointments yet. When a specialist confirms a slot, it will appear here.</p>
                                <?php else: ?>
                                    <table class="min-w-full text-left text-sm">
                                        <thead>
                                            <tr class="text-slate-500 border-b border-slate-200">
                                                <th class="pb-3 pr-4 font-semibold">Date &amp; time</th>
                                                <th class="pb-3 pr-4 font-semibold">Department</th>
                                                <th class="pb-3 pr-4 font-semibold">Specialist</th>
                                                <th class="pb-3 pr-4 font-semibold">Type</th>
                                                <th class="pb-3 font-semibold">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody class="text-[#0a192f]">
                                            <?php foreach ($athlete_appointments_list as $arow): ?>
                                                <?php
                                                $stRaw = (string) ($arow['start_time'] ?? '');
                                                $enRaw = (string) ($arow['end_time'] ?? '');
                                                $dtLabel = $stRaw !== '' ? date('d M Y, H:i', strtotime($stRaw)) : '—';
                                                if ($stRaw !== '' && $enRaw !== '') {
                                                    $dtLabel .= ' – ' . date('H:i', strtotime($enRaw));
                                                }
                                                ?>
                                                <tr class="border-b border-slate-100">
                                                    <td class="py-3 pr-4 whitespace-nowrap"><?php echo htmlspecialchars($dtLabel); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($arow['dept_name'] ?? '—')); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($arow['specialist_name'] ?? '—')); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($arow['service_type'] ?? '') !== '' ? (string) $arow['service_type'] : 'Session'); ?></td>
                                                    <td class="py-3"><span class="inline-flex px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-xs font-medium"><?php echo htmlspecialchars((string) ($arow['status'] ?? '')); ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if (!empty($athlete_session_allocations_list)): ?>
                                                <?php foreach ($athlete_session_allocations_list as $sa): ?>
                                                    <?php
                                                    $sd = trim((string) ($sa['scheduled_date'] ?? ''));
                                                    $stRaw = trim((string) ($sa['scheduled_time'] ?? ''));
                                                    $st5 = $stRaw !== '' ? substr($stRaw, 0, 5) : '';
                                                    $ts = ($sd !== '' && $st5 !== '') ? strtotime($sd . ' ' . $st5) : false;
                                                    $dtLabel = '—';
                                                    if ($ts) {
                                                        $dtLabel = date('d M Y, H:i', $ts) . ' – ' . date('H:i', $ts + (30 * 60));
                                                    }

                                                    $dept = (string) ($sa['dept_name'] ?? '');
                                                    if (trim($dept) === '') $dept = '—';
                                                    $spec = (string) ($sa['specialist_name'] ?? '');
                                                    if (trim($spec) === '') $spec = '—';

                                                    $sessionType = (string) ($sa['session_type'] ?? '');
                                                    $typeDisp = $sessionType !== '' ? str_replace('_', ' ', $sessionType) : 'Session';
                                                    if (strtolower(trim($typeDisp)) === 'regular') $typeDisp = 'Session';

                                                    $allocStatusRaw = trim((string) ($sa['alloc_status'] ?? ''));
                                                    $allocStatusLower = strtolower($allocStatusRaw);
                                                    $statusText = 'Allotted';
                                                    if (in_array($allocStatusLower, ['completed', 'complete', 'done'], true)) {
                                                        $statusText = 'Completed';
                                                    } elseif (in_array($allocStatusLower, ['scheduled', 'allotted'], true)) {
                                                        $statusText = 'Allotted';
                                                    } elseif ($allocStatusRaw !== '') {
                                                        $statusText = $allocStatusRaw;
                                                    }
                                                    ?>
                                                    <tr class="border-b border-slate-100 bg-emerald-50/30">
                                                        <td class="py-3 pr-4 whitespace-nowrap"><?php echo htmlspecialchars($dtLabel); ?></td>
                                                        <td class="py-3 pr-4"><?php echo htmlspecialchars($dept); ?></td>
                                                        <td class="py-3 pr-4"><?php echo htmlspecialchars($spec); ?></td>
                                                        <td class="py-3 pr-4"><?php echo htmlspecialchars($typeDisp); ?></td>
                                                        <td class="py-3">
                                                            <span class="inline-flex px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-900 text-xs font-medium">
                                                                <?php echo htmlspecialchars($statusText); ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php elseif ($athlete_reg_queue_slot !== null): ?>
                                                <?php
                                                $q = $athlete_reg_queue_slot;
                                                $qd = (string) ($q['appointment_date'] ?? '');
                                                $qt = (string) ($q['appointment_time'] ?? '');
                                                $qLabel = $qd;
                                                if ($qt !== '') {
                                                    $qLabel .= (strlen($qd) ? ' ' : '') . substr($qt, 0, 5);
                                                }
                                                ?>
                                                <tr class="border-b border-slate-100 bg-emerald-50/40">
                                                    <td class="py-3 pr-4 whitespace-nowrap"><?php echo htmlspecialchars($qLabel); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($q['dept_name'] ?? '—')); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($q['specialist_name'] ?? '') !== '' ? (string) $q['specialist_name'] : 'To be assigned'); ?></td>
                                                    <td class="py-3 pr-4">Allotted slot</td>
                                                    <td class="py-3"><span class="inline-flex px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-xs font-medium"><?php echo htmlspecialchars((string) ($q['appointment_status'] ?? '')); ?></span></td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">Booking requests</h2>
                                <p class="text-slate-500 text-sm mt-1">Requests waiting for the department to assign a specialist.</p>
                            </div>
                            <div class="p-6 overflow-x-auto">
                                <?php if (count($athlete_appointment_requests) === 0): ?>
                                    <p class="text-slate-500 text-sm text-center py-6">No booking requests yet. Use “Book an appointment” below to request a time.</p>
                                <?php else: ?>
                                    <table class="min-w-full text-left text-sm">
                                        <thead>
                                            <tr class="text-slate-500 border-b border-slate-200">
                                                <th class="pb-3 pr-4 font-semibold">Requested date</th>
                                                <th class="pb-3 pr-4 font-semibold">Time</th>
                                                <th class="pb-3 pr-4 font-semibold">Department</th>
                                                <th class="pb-3 font-semibold">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody class="text-[#0a192f]">
                                            <?php foreach ($athlete_appointment_requests as $req): ?>
                                                <tr class="border-b border-slate-100">
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($req['requested_date'] ?? '')); ?></td>
                                                    <td class="py-3 pr-4 whitespace-nowrap">
                                                        <?php
                                                        $ss = substr((string) ($req['slot_start_time'] ?? ''), 0, 5);
                                                        $se = substr((string) ($req['slot_end_time'] ?? ''), 0, 5);
                                                        echo htmlspecialchars($ss . ($se !== '' && $se !== $ss ? ' – ' . $se : ''));
                                                        ?>
                                                    </td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($req['dept_name'] ?? '—')); ?></td>
                                                    <td class="py-3"><span class="inline-flex px-2 py-0.5 rounded-md bg-amber-50 text-amber-900 text-xs font-medium"><?php echo htmlspecialchars((string) ($req['status'] ?? '')); ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6">
                                <p class="text-slate-500 text-sm">No appointment data found for this account yet.</p>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($can_book_appt): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">Book an appointment</h2>
                                <p class="text-slate-500 text-sm mt-1">Choose a date and time. Your request is sent to the department head for assignment.</p>
                            </div>
                            <div class="p-6 space-y-6">
                                <div>
                                    <label class="block text-slate-500 text-sm font-semibold mb-1">Department</label>
                                    <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($appt_book_dept_name); ?>
                                    </p>
                                </div>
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
                                var deptId = form.querySelector('input[name="department_id"]').value;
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
                                    fetch('get_appointment_slots.php?date=' + encodeURIComponent(d) + '&department_id=' + encodeURIComponent(deptId))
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

                                form.addEventListener('submit', function (e) {
                                    e.preventDefault();
                                    var slotVal = slotSelect.value;
                                    if (!slotVal) return;
                                    var parts = slotVal.split('|');
                                    var fd = new FormData();
                                    fd.append('registration_id', regId);
                                    fd.append('department_id', deptId);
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
            <?php elseif ($page === 'scheduler'): ?>
                <?php $reg_id = $profile_data ? (int) ($profile_data['id'] ?? 0) : 0; ?>
                <div class="max-w-6xl mx-auto">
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
                            <div class="p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">My Scheduler</h2>
                                <p class="text-slate-500 text-sm mt-1">View your counselling sessions and specialist
                                    appointments. This view is read-only.</p>
                                <div class="mt-4 flex flex-wrap gap-3 text-xs text-slate-600">
                                    <span class="inline-flex items-center gap-2"><span
                                            class="w-3 h-3 rounded-full bg-blue-600"></span> Appointment</span>
                                    <span class="inline-flex items-center gap-2"><span
                                            class="w-3 h-3 rounded-full bg-emerald-600"></span> Allotted session</span>
                                    <span class="inline-flex items-center gap-2"><span
                                            class="w-3 h-3 rounded-full bg-amber-500"></span> Counselling</span>
                                </div>
                            </div>
                            <div class="p-6">
                                <div id="athleteSchedulerCalendar"
                                    class="bg-white rounded-xl border border-slate-100 shadow-inner min-h-[680px] p-2 md:p-4"></div>
                                <p id="athleteSchedulerError" class="hidden mt-3 text-sm text-red-500"></p>
                            </div>
                        </div>
                        <script>
                            (function () {
                                var calendarEl = document.getElementById('athleteSchedulerCalendar');
                                var errorEl = document.getElementById('athleteSchedulerError');
                                if (!calendarEl || typeof FullCalendar === 'undefined') return;
                                var calendar = new FullCalendar.Calendar(calendarEl, {
                                    initialView: 'timeGridWeek',
                                    height: 'auto',
                                    nowIndicator: true,
                                    slotMinTime: '06:00:00',
                                    slotMaxTime: '22:00:00',
                                    expandRows: true,
                                    headerToolbar: { left: 'prev,next today', center: 'title', right: 'timeGridWeek,timeGridDay,dayGridMonth' },
                                    buttonText: { today: 'today', week: 'week', day: 'day', month: 'month' },
                                    events: function (fetchInfo, success, failure) {
                                        fetch('fetch_athlete_scheduler_events.php?start=' + encodeURIComponent(fetchInfo.startStr) + '&end=' + encodeURIComponent(fetchInfo.endStr), { credentials: 'same-origin' })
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
                                    eventClick: function (info) {
                                        var ep = info.event.extendedProps || {};
                                        var details = [];
                                        if (ep.type) details.push('Type: ' + ep.type);
                                        if (ep.departmentName) details.push('Department: ' + ep.departmentName);
                                        if (ep.specialistName) details.push('Specialist: ' + ep.specialistName);
                                        if (ep.counsellorName) details.push('Counsellor: ' + ep.counsellorName);
                                        if (ep.status) details.push('Status: ' + ep.status);
                                        alert((info.event.title || 'Session') + (details.length ? '\n\n' + details.join('\n') : ''));
                                    }
                                });
                                calendar.render();
                            })();
                        </script>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="max-w-3xl mx-auto">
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
                        <div class="space-y-6">
                        <?php if (count($athlete_reports_feed) > 0): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50 flex items-center justify-between gap-4">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Your specialist reports</h2>
                                    <p class="text-slate-500 text-sm mt-1">Only session reports saved by your specialists for you appear here (read-only).</p>
                                </div>
                                <div class="w-14 h-14 rounded-full bg-[#005af5]/10 flex items-center justify-center text-sm font-bold text-[#005af5] shrink-0">R</div>
                            </div>
                            <ul class="divide-y divide-slate-100">
                                <?php foreach ($athlete_reports_feed as $item): ?>
                                    <?php
                                    $k = $item['kind'];
                                    $badge = $k === 'snc' ? 'S&C' : ($k === 'physio' ? 'Physio' : 'Psych');
                                    $badgeCls = $k === 'snc' ? 'bg-sky-500/15 text-sky-700' : ($k === 'physio' ? 'bg-cyan-500/15 text-cyan-800' : 'bg-violet-500/15 text-violet-800');
                                    $sdt = htmlspecialchars((string) ($item['created_at'] ?? ''));
                                    $specn = trim((string) ($item['specialist_name'] ?? ''));
                                    ?>
                                    <li>
                                        <a href="<?php echo htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'); ?>" class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-slate-50/80 transition">
                                            <div class="min-w-0 flex-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="text-[10px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-md <?php echo $badgeCls; ?>"><?php echo htmlspecialchars($badge); ?></span>
                                                    <p class="font-semibold text-[#0a192f]"><?php echo htmlspecialchars((string) ($item['label'] ?? 'Report')); ?></p>
                                                </div>
                                                <p class="text-xs text-slate-500 mt-0.5"><?php echo $sdt; ?><?php if ($specn !== ''): ?> · <?php echo htmlspecialchars($specn); ?><?php endif; ?></p>
                                            </div>
                                            <span class="text-sm font-semibold text-[#005af5] shrink-0">View →</span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php else: ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
                            <p class="text-sm text-slate-600"><span class="font-semibold text-[#0a192f]">Reports:</span> No specialist session reports on file yet. When your physiotherapy, strength &amp; conditioning, or psychology specialist saves a report after a session, it will appear here.</p>
                        </div>
                        <?php endif; ?>

                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8 space-y-6">
                            <div class="flex items-center justify-between gap-4 border-b border-white/50 pb-4">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Package &amp; sessions</h2>
                                    <p class="text-slate-500 text-sm">Package from billing and session credits used after completed visits.</p>
                                </div>
                                <div class="w-14 h-14 rounded-full bg-[#005af5]/10 flex items-center justify-center text-sm font-bold text-[#005af5]">
                                    R
                                </div>
                            </div>

                            <div class="space-y-4">
                                <div class="p-4 rounded-xl border border-[#005af5]/40 bg-amber-900/20">
                                    <div class="text-amber-300 text-xs font-semibold tracking-wider uppercase mb-1">Active package</div>
                                    <?php if ($report_package): ?>
                                        <?php $pkgDisplay = str_replace('_', ' ', $report_package); ?>
                                        <div class="text-white font-semibold text-lg"><?php echo htmlspecialchars($pkgDisplay); ?></div>
                                    <?php else: ?>
                                        <div class="text-slate-500 text-sm">Your package name will appear here after payment and counselling selection, or when an active package is on file.</div>
                                    <?php endif; ?>
                                </div>

                            <div class="p-4 rounded-xl border border-white/50 bg-slate-50/40 backdrop-blur-sm shadow-inner">
                                    <?php if ($pkg_show_session_boxes): ?>
                                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3 text-sm">
                                            <span class="text-slate-600">Session progress</span>
                                            <span class="text-[#005af5] font-semibold tabular-nums">
                                                <?php echo (int) $pkg_used_sessions; ?> / <?php echo (int) $pkg_total_sessions; ?> completed
                                            </span>
                                        </div>
                                        <?php
                                        $pct = $pkg_total_sessions > 0 ? min(100, max(0, (int) round(($pkg_used_sessions / $pkg_total_sessions) * 100))) : 0;
                                        ?>
                                        <div class="w-full h-2 rounded-full bg-slate-100 shadow-inner mb-4 overflow-hidden border border-slate-200">
                                            <div class="h-full bg-[#005af5] rounded-full transition-all duration-1000" style="width: <?php echo $pct; ?>%;"></div>
                                        </div>
                                        <p class="text-xs text-slate-500 mb-3">Progress uses your <strong>session allocations</strong> (excluding counselling), not cancelled, on or after your package start date, and either marked completed or already past. If that table is not in use, completed calendar appointments are used instead.</p>
                                        <div class="flex flex-wrap gap-2 justify-start">
                                            <?php for ($i = 1; $i <= $pkg_total_sessions; $i++): ?>
                                                <?php $done = $i <= $pkg_used_sessions; ?>
                                                <div class="relative flex flex-col items-center justify-center w-11 h-11 sm:w-12 sm:h-12 rounded-lg border-2 text-xs font-bold transition-all <?php echo $done ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white text-slate-400'; ?>" title="Session <?php echo $i; ?>">
                                                    <?php if ($done): ?>
                                                        <svg class="w-6 h-6 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                                    <?php else: ?>
                                                        <span class="tabular-nums"><?php echo $i; ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endfor; ?>
                                            <?php for ($j = 0; $j < $pkg_extra_locked_boxes; $j++): ?>
                                                <div class="flex flex-col items-center justify-center w-11 h-11 sm:w-12 sm:h-12 rounded-lg border-2 border-dashed border-slate-300 bg-slate-100/80 text-slate-400" title="Locked add-on slot">
                                                    <svg class="w-4 h-4 opacity-70" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/></svg>
                                                </div>
                                            <?php endfor; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-slate-500 text-sm">Session boxes appear when you have an active multi-session package (more than one session). Single-session or pay-per-session packages stay as a summary only.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');

            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }

                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body>

</html>
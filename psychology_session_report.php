<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (function_exists('mysqli_report')) {
    mysqli_report(defined('MYSQLI_REPORT_OFF') ? MYSQLI_REPORT_OFF : 0);
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? 0);
$appointment_id = (int)($_GET['appointment_id'] ?? 0);
$requested_department_id = (int)($_GET['department_id'] ?? 0);
$view_report_id = (int)($_GET['view_report_id'] ?? 0);
$source = trim((string)($_GET['source'] ?? 'dashboard'));
if ($registration_id <= 0) {
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
dept_session_backfill_existing_departments($conn);

$st = $conn->prepare("
    SELECT s.staff_id, s.full_name, COALESCE(d.name, s.department, '') AS dept_name
    FROM staff s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.id = ? AND u.role IN ('Specialist','Centre Head')
    LIMIT 1
");
if (!$st) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}
$st->bind_param("i", $user_id);
$st->execute();
$res = $st->get_result();
$spec = $res ? $res->fetch_assoc() : null;
$st->close();
if (!$spec) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}
$staff_id = (int)$spec['staff_id'];
$spec_name = (string)$spec['full_name'];
$dept = strtolower(trim((string)$spec['dept_name']));
$is_psych = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('psych', (string) ($mapped_department['name'] ?? ''))) {
        $is_psych = true;
        break;
    }
}
$is_psych = $is_psych || dept_session_kind_matches_name('psych', $dept);
if (!$is_psych) {
    $conn->close();
    http_response_code(403);
    echo "Access denied: This module is only for Psychology specialists.";
    exit;
}

// Allow department HOD or allotted specialist.
$is_hod_of_dept = false;
$u_hod_q = $conn->prepare("SELECT is_hod, department_id FROM users WHERE id = ? LIMIT 1");
$u_hod = [];
if ($u_hod_q) {
    $u_hod_q->bind_param("i", $user_id);
    $u_hod_q->execute();
    $res = $u_hod_q->get_result();
    $u_hod = $res ? $res->fetch_assoc() : [];
    $u_hod_q->close();
}
$hod_dept_id = (int)($_SESSION['active_hod_dept_id'] ?? 0);
if ($hod_dept_id <= 0) {
    $hod_dept_id = (int)($u_hod['department_id'] ?? 0);
}
$is_hod_of_dept = dept_session_user_is_hod_of_department($conn, $user_id, $hod_dept_id);

$ath = null;
if ($is_hod_of_dept) {
    // HOD can access any patient that is either allotted to them OR belongs to their department
    $a = $conn->prepare("SELECT * FROM registrations WHERE id = ? AND (allotted_staff_id = ? OR allotted_department_id = ? OR referred_to_department_id = ?) LIMIT 1");
    if ($a) {
        $a->bind_param("iiii", $registration_id, $staff_id, $hod_dept_id, $hod_dept_id);
    }
} else {
    // Normal specialist can only access patients allotted to them
    $a = $conn->prepare("SELECT * FROM registrations WHERE id = ? AND allotted_staff_id = ? AND COALESCE(appointment_status,'') IN ('Allotted','Extended') LIMIT 1");
    if ($a) {
        $a->bind_param("ii", $registration_id, $staff_id);
    }
}

if ($a) {
    $a->execute();
    $res = $a->get_result();
    $ath = $res ? $res->fetch_assoc() : null;
    $a->close();
}

if (!$ath) {
    // Fallback for reassigned clients: registrations.allotted_staff_id may be stale.
    // Allow access if there is an active Psychology appointment/allocation for this specialist or HOD's department.
    $cand = $conn->prepare("SELECT * FROM registrations WHERE id = ? LIMIT 1");
    $ath_candidate = null;
    if ($cand) {
        $cand->bind_param("i", $registration_id);
        $cand->execute();
        $ath_candidate = $cand->get_result()->fetch_assoc() ?: null;
        $cand->close();
    }

    if ($ath_candidate) {
        if ($requested_department_id <= 0) {
            [$psych_dept_id] = dept_session_department_by_kind($conn, 'psych');
            $requested_department_id = (int)$psych_dept_id;
            if ($requested_department_id <= 0) {
                foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $md) {
                    $md_id = (int)($md['id'] ?? 0);
                    $md_name = (string)($md['name'] ?? '');
                    if ($md_id > 0 && dept_session_kind_matches_name('psych', $md_name)) {
                        $requested_department_id = $md_id;
                        break;
                    }
                }
            }
        }
        if ($appointment_id <= 0) {
            $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
        }
        [$tmp_dept_id, $tmp_dept_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, $appointment_id, '', $requested_department_id);

        $ok_psych = ($tmp_dept_id > 0 && dept_session_kind_matches_name('psych', $tmp_dept_name));
        
        // Override: if the logged-in user is a psych specialist and this appointment explicitly belongs to them or their dept, allow it.
        // This handles cases where older appointments lack a department_id and fall back to the registration's referred department.
        if (!$ok_psych && $is_psych && $appointment_id > 0) {
            $check_appt = $conn->prepare("
                SELECT a.staff_id, COALESCE(u.department_id, 0) AS u_dept_id 
                FROM appointments a
                LEFT JOIN staff s ON a.staff_id = s.staff_id
                LEFT JOIN users u ON u.id = s.user_id
                WHERE a.id = ? 
                LIMIT 1
            ");
            if ($check_appt) {
                $check_appt->bind_param("i", $appointment_id);
                $check_appt->execute();
                $res_appt = $check_appt->get_result()->fetch_assoc();
                if ($res_appt) {
                    $a_staff = (int)($res_appt['staff_id'] ?? 0);
                    $a_dept = (int)($res_appt['u_dept_id'] ?? 0);
                    if ($a_staff === $staff_id) {
                        $ok_psych = true;
                    } else if ($is_hod_of_dept && $hod_dept_id > 0 && $a_dept === $hod_dept_id) {
                        $ok_psych = true;
                    }
                }
                $check_appt->close();
            }
        }
        if (!$ok_psych) {
            $sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
            if ($sa && $sa->num_rows > 0) {
                $saq = $conn->prepare("
                    SELECT sa.staff_id, COALESCE(u.department_id, 0) AS u_dept_id 
                    FROM session_allocations sa 
                    LEFT JOIN staff s ON sa.staff_id = s.staff_id
                    LEFT JOIN users u ON u.id = s.user_id
                    WHERE sa.registration_id = ? AND COALESCE(sa.session_type,'regular') = 'regular' 
                    ORDER BY sa.updated_at DESC, sa.id DESC LIMIT 1
                ");
                if ($saq) {
                    $saq->bind_param("i", $registration_id);
                    $saq->execute();
                    $res_sa = $saq->get_result()->fetch_assoc();
                    if ($res_sa) {
                        $s_staff = (int)($res_sa['staff_id'] ?? 0);
                        $s_dept = (int)($res_sa['u_dept_id'] ?? 0);
                        if ($s_staff === $staff_id) {
                            $ok_psych = true;
                        } else if ($is_hod_of_dept && $hod_dept_id > 0 && $s_dept === $hod_dept_id) {
                            $ok_psych = true;
                        }
                    }
                    $saq->close();
                }
            }
        }

        if ($ok_psych) {
            $ath = $ath_candidate;
        }
    }
}

if (!$ath) {
    // Final fallback (Reports list / reassignment): allow if there's *any* regular session_allocation
    // for the athlete, even when registrations.allotted_staff_id is stale.
    $sa = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa && $sa->num_rows > 0) {
        $saq = $conn->prepare("
            SELECT sa.staff_id, COALESCE(u.department_id, 0) AS u_dept_id 
            FROM session_allocations sa 
            LEFT JOIN staff s ON sa.staff_id = s.staff_id
            LEFT JOIN users u ON u.id = s.user_id
            WHERE sa.registration_id = ? AND COALESCE(sa.session_type,'regular') = 'regular' 
            ORDER BY sa.updated_at DESC, sa.id DESC LIMIT 1
        ");
        if ($saq) {
            $saq->bind_param("i", $registration_id);
            $saq->execute();
            $res_sa = $saq->get_result()->fetch_assoc();
            $saq->close();
            
            $has_any_allocation = false;
            if ($res_sa) {
                $s_staff = (int)($res_sa['staff_id'] ?? 0);
                $s_dept = (int)($res_sa['u_dept_id'] ?? 0);
                if ($s_staff === $staff_id) {
                    $has_any_allocation = true;
                } else if ($is_hod_of_dept && $hod_dept_id > 0 && $s_dept === $hod_dept_id) {
                    $has_any_allocation = true;
                }
            }
            
            if ($has_any_allocation) {
                $cand = $conn->prepare("SELECT * FROM registrations WHERE id = ? LIMIT 1");
                if ($cand) {
                    $cand->bind_param("i", $registration_id);
                    $cand->execute();
                    $ath = $cand->get_result()->fetch_assoc() ?: null;
                    $cand->close();
                }
                if ($requested_department_id <= 0) {
                    [$psych_dept_id] = dept_session_department_by_kind($conn, 'psych');
                    $requested_department_id = (int)$psych_dept_id;
                    if ($requested_department_id <= 0) {
                        foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $md) {
                            $md_id = (int)($md['id'] ?? 0);
                            $md_name = (string)($md['name'] ?? '');
                            if ($md_id > 0 && dept_session_kind_matches_name('psych', $md_name)) {
                                $requested_department_id = $md_id;
                                break;
                            }
                        }
                    }
                }
                if ($appointment_id <= 0) {
                    $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
                }
            }
        }
    }
}

if (!$ath) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS psychology_session_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NULL,
    department_id INT NULL,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    report_payload LONGTEXT NULL,
    specialist_free_edit_used TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_psych_appointment (appointment_id),
    INDEX idx_psych_department (department_id),
    INDEX idx_psych_athlete (athlete_id),
    INDEX idx_psych_specialist (specialist_id),
    INDEX idx_psych_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
dept_session_ensure_report_department_column($conn, 'psychology_session_reports');
report_edit_ensure_specialist_free_edit_column($conn, 'psychology_session_reports');
$col_payload = $conn->query("SHOW COLUMNS FROM psychology_session_reports LIKE 'report_payload'");
if (!$col_payload || $col_payload->num_rows === 0) {
    @$conn->query("ALTER TABLE psychology_session_reports ADD COLUMN report_payload LONGTEXT NULL AFTER specialist_id");
}

if ($appointment_id <= 0) {
    $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
}

[$session_department_id, $session_department_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, $appointment_id, '', $requested_department_id);
if ($session_department_id > 0 && !dept_session_kind_matches_name('psych', $session_department_name)) {
    $is_current_psych_allotment = ((int)($ath['allotted_staff_id'] ?? 0) === $staff_id)
        && in_array((string)($ath['appointment_status'] ?? ''), ['Allotted', 'Extended'], true);
        
    $has_explicit_appt = false;
    if ($is_psych && $appointment_id > 0) {
        $check_appt = $conn->prepare("
            SELECT a.staff_id, COALESCE(u.department_id, 0) AS u_dept_id 
            FROM appointments a
            LEFT JOIN staff s ON a.staff_id = s.staff_id
            LEFT JOIN users u ON u.id = s.user_id
            WHERE a.id = ? 
            LIMIT 1
        ");
        if ($check_appt) {
            $check_appt->bind_param("i", $appointment_id);
            $check_appt->execute();
            $res_appt = $check_appt->get_result()->fetch_assoc();
            if ($res_appt) {
                $a_staff = (int)($res_appt['staff_id'] ?? 0);
                $a_dept = (int)($res_appt['u_dept_id'] ?? 0);
                if ($a_staff === $staff_id) {
                    $has_explicit_appt = true;
                } else if ($is_hod_of_dept && $hod_dept_id > 0 && $a_dept === $hod_dept_id) {
                    $has_explicit_appt = true;
                }
            }
            $check_appt->close();
        }
    }

    if ($is_current_psych_allotment || $has_explicit_appt) {
        [$psych_dept_id, $psych_dept_name] = dept_session_department_by_kind($conn, 'psych');
        $session_department_id = $psych_dept_id;
        $session_department_name = $psych_dept_name !== '' ? $psych_dept_name : 'Psychology';
        if (!$has_explicit_appt) {
            $appointment_id = 0;
        }
    } else {
        $conn->close();
        http_response_code(403);
        echo "Access denied: this session is not assigned under Psychology.";
        exit;
    }
}

$history = [];
$latest_payload = null;
$selected_report = null;
if ($is_hod_of_dept) {
    $hq = $conn->prepare("SELECT id, specialist_id, department_id, appointment_id, report_payload, created_at, specialist_free_edit_used FROM psychology_session_reports WHERE athlete_id = ? ORDER BY created_at DESC");
    if ($hq) {
        $hq->bind_param("i", $registration_id);
    }
} else {
    $hq = $conn->prepare("SELECT id, specialist_id, department_id, appointment_id, report_payload, created_at, specialist_free_edit_used FROM psychology_session_reports WHERE athlete_id = ? AND specialist_id = ? ORDER BY created_at DESC");
    if ($hq) {
        $hq->bind_param("ii", $registration_id, $staff_id);
    }
}
if ($hq) {
    $hq->execute();
    $hr = $hq->get_result();
    while ($hr && ($row = $hr->fetch_assoc())) {
        if ($is_hod_of_dept) {
            $report_dept_id = (int)($row['department_id'] ?? 0);
            if ($report_dept_id <= 0) {
                [$report_dept_id] = dept_session_resolve_department($conn, $registration_id, (int)($row['specialist_id'] ?? 0), (int)($row['appointment_id'] ?? 0));
            }
            if (!dept_session_user_is_hod_of_department($conn, $user_id, $report_dept_id)) {
                continue;
            }
        }
        $p = null;
        if (!empty($row['report_payload']) && is_string($row['report_payload'])) {
            $d = json_decode((string)$row['report_payload'], true);
            if (is_array($d)) $p = $d;
        }
        if ($latest_payload === null && is_array($p)) $latest_payload = $p;
        if ($view_report_id > 0 && (int)$row['id'] === $view_report_id) {
            $selected_report = [
                'id' => (int)$row['id'],
                'specialist_id' => (int)($row['specialist_id'] ?? 0),
                'created_at' => (string)$row['created_at'],
                'payload' => $p,
                'specialist_free_edit_used' => (int)($row['specialist_free_edit_used'] ?? 0),
            ];
        }
        $history[] = [
            'id' => (int)$row['id'],
            'created_at' => (string)$row['created_at'],
            'athlete_name' => (string)($p['field_0'] ?? $ath['full_name'] ?? ''),
            'report_date' => (string)($p['field_6'] ?? ''),
        ];
    }
    $hq->close();
}

if ($view_report_id > 0 && $selected_report === null) {
    $conn->close();
    header("Location: psychology_session_report.php?registration_id=" . $registration_id . "&source=" . urlencode($source));
    exit;
}
if ($selected_report !== null && is_array($selected_report['payload'])) {
    $latest_payload = $selected_report['payload'];
}

report_edit_ensure_tables($conn);
$can_edit_selected = false;
$pending_edit_request = false;
$show_request_edit_access = false;
if ($selected_report !== null) {
    $ctx_type = 'psychology_report';
    $ctx_id = (int)$selected_report['id'];
    $is_psych_report_owner = ((int)($selected_report['specialist_id'] ?? 0) === $staff_id);
    $psych_has_grant = report_edit_has_active_grant($conn, $user_id, $ctx_type, $ctx_id);
    $psych_free_used = (int) ($selected_report['specialist_free_edit_used'] ?? 0);
    $can_edit_selected = $is_psych_report_owner && ($psych_has_grant || $psych_free_used === 0);
    $pending_edit_request = report_edit_has_pending_request($conn, $user_id, $ctx_type, $ctx_id);
    $show_request_edit_access = $is_psych_report_owner && !$can_edit_selected && !$pending_edit_request;
}
$conn->close();

$back_url = ($source === 'scheduler') ? 'specialist_scheduler.php' : 'specialist_dashboard.php#specialist';
$registration_prefill = [
    'athlete_name' => (string)($ath['full_name'] ?? ''),
    'athlete_id' => (string)($ath['id'] ?? ''),
    'dob' => (string)($ath['dob'] ?? ''),
    'gender' => (string)($ath['gender'] ?? ''),
    'phone' => (string)($ath['phone'] ?? ''),
    'email' => (string)($ath['email'] ?? ''),
    'report_date' => date('Y-m-d'),
    'age' => '',
    'father_name' => (string)($ath['father_name'] ?? ''),
    'mother_name' => (string)($ath['mother_name'] ?? ''),
    'sport' => (string)($ath['sport_type'] ?? ''),
    'state_city' => (string)($ath['state_city'] ?? ($ath['address'] ?? '')),
];
if (!empty($ath['dob'])) {
    $dob_ts = strtotime((string)$ath['dob']);
    if ($dob_ts) {
        $age_years = (int)date_diff(date_create(date('Y-m-d')), date_create(date('Y-m-d', $dob_ts)))->format('%y');
        $registration_prefill['age'] = (string)$age_years;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Psychology Report</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style type="text/tailwindcss">
        @layer components {
            .card-base { @apply rounded-xl border border-slate-200 bg-white p-6 shadow-sm transition-all duration-300; }
            .card-title { @apply mb-4 text-lg font-semibold text-indigo-900 border-b-2 border-slate-100 pb-2 flex justify-between items-center; }
            .sub-section-header { @apply mb-3 flex items-center justify-between bg-slate-100 p-2 rounded-md; }
            .input-base { @apply mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 shadow-sm placeholder:text-slate-400 disabled:bg-slate-50 disabled:text-slate-500; }
            .select-base { @apply input-base bg-white cursor-pointer; }
            .textarea-base { @apply input-base; }
            .btn-primary { @apply inline-flex items-center gap-2 rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-50 transition-colors; }
            .btn-danger { @apply text-slate-400 hover:text-red-500 transition-colors p-1 rounded-md hover:bg-red-50; }
            .form-label { @apply block text-sm font-medium text-slate-700 mb-1; }
            .calc-result { @apply text-xs font-bold text-indigo-600; }
        }
        @keyframes fade-in { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in { animation: fade-in 0.3s ease-out forwards; }
    </style>
    <style>
        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            body { background: #fff !important; }
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            .no-print, .sidebar, .header, #saveWrap, .btn-danger, .remove-trigger, .psych-section-toggle { display: none !important; }
            
            /* Main container */
            .min-h-svh { padding: 0 !important; }
            .mx-auto.max-w-7xl { max-width: none !important; margin: 0 !important; padding: 0 !important; }
            #reportRoot { display: block !important; }

            /* Branding & Title */
            body::before {
                content: "PSYCHOLOGY CONSULTATION REPORT";
                display: block;
                background: #0f172a;
                color: #ffffff;
                padding: 12px;
                text-align: center;
                font-size: 1.1rem;
                text-transform: uppercase;
                letter-spacing: 1px;
                margin-bottom: 20px;
                font-weight: bold;
            }
            
            /* Hide the main heading since we added the title bar above */
            h1.text-xl, h1.md\:text-3xl { display: none !important; }
            
            /* Hide history section */
            .order-2.lg\:order-1 { display: none !important; }
            
            /* Card formatting (acting as tables) */
            .card-base { 
                border: 1px solid #cbd5e1 !important; 
                border-radius: 0 !important; 
                box-shadow: none !important; 
                margin-bottom: 15px !important; 
                padding: 0 !important; 
                break-inside: avoid;
            }
            .card-title {
                background: #f1f5f9 !important;
                color: #334155 !important;
                padding: 10px !important;
                margin: 0 !important;
                border-bottom: 1px solid #cbd5e1 !important;
                font-size: 0.85rem !important;
                text-transform: uppercase !important;
            }
            
            /* Sub-sections */
            .sub-section-header {
                background: #f8fafc !important;
                border-top: 1px solid #cbd5e1;
                border-bottom: 1px solid #cbd5e1;
                padding: 8px !important;
                margin: 0 !important;
                border-radius: 0 !important;
            }
            .sub-section-header h3 {
                font-size: 0.75rem !important;
            }
            
            /* Grid Layout adjustments for Print */
            .grid { display: flex; flex-wrap: wrap; gap: 0 !important; }
            .grid > div { 
                border-bottom: 1px solid #cbd5e1; 
                padding: 8px 10px !important; 
                flex: 1 1 50%; 
                box-sizing: border-box; 
                display: flex;
                align-items: center;
            }
            .grid > div:nth-child(even) { border-left: 1px solid #cbd5e1; }
            .grid > div:last-child { border-bottom: none !important; }
            .grid > div:nth-last-child(2):nth-child(odd) { border-bottom: none !important; } /* If odd number, fix bottom borders */
            
            /* Linear layout rows (for sub sections) */
            .space-y-2 > div.flex {
                padding: 8px 10px !important;
                border-bottom: 1px solid #cbd5e1 !important;
                margin: 0 !important;
            }
            .space-y-2 > div.flex:last-child { border-bottom: none !important; }
            
            /* Labels and text */
            .form-label, .text-sm.font-medium {
                font-weight: bold !important;
                color: #475569 !important;
                font-size: 0.75rem !important;
                margin: 0 !important;
                width: 40%;
                flex-shrink: 0;
            }
            
            /* Inputs / Textareas / Selects */
            .input-base, .select-base, .textarea-base, .w-24, input[type="text"], input[type="number"] {
                border: none !important;
                background: transparent !important;
                padding: 0 !important;
                margin: 0 !important;
                resize: none !important;
                appearance: none !important;
                -webkit-appearance: none !important;
                color: #0f172a !important;
                font-weight: 700 !important;
                font-size: 0.85rem !important;
                box-shadow: none !important;
                width: auto !important;
                flex-grow: 1;
            }
            
            /* Hide placeholders */
            .input-base::-webkit-input-placeholder, textarea::-webkit-input-placeholder { color: transparent !important; }
            .input-base:-moz-placeholder, textarea:-moz-placeholder { color: transparent !important; }
            .input-base::-moz-placeholder, textarea::-moz-placeholder { color: transparent !important; }
            .input-base:-ms-input-placeholder, textarea:-ms-input-placeholder { color: transparent !important; }
            
            /* Specific textareas */
            textarea {
                padding: 10px !important;
                min-height: 40px !important;
                width: 100% !important;
            }
            
            /* Section padding fixes */
            #section-history > .grid, #section-social > .grid { margin-bottom: 0 !important; }
            #section-history .space-y-4 { padding: 10px !important; }
            #section-stressors { padding-bottom: 10px !important; }
            #section-stressors > .grid { padding: 10px; border-bottom: 1px solid #cbd5e1; }
            #section-stressors > .grid > div { border: none !important; padding: 4px 0 !important; }
            
            /* Signature section */
            #section-signature .max-w-md {
                display: flex;
                padding: 15px;
                align-items: center;
                gap: 10px;
            }
            
            /* Checkboxes */
            input[type="checkbox"] {
                appearance: none;
                display: none;
            }
            input[type="checkbox"]:checked::before {
                content: "☑";
                display: inline-block;
                color: #0f172a;
                font-size: 1.2rem;
                line-height: 1;
                margin-right: 5px;
            }
            input[type="checkbox"]:not(:checked)::before {
                content: "☐";
                display: inline-block;
                color: #475569;
                font-size: 1.2rem;
                line-height: 1;
                margin-right: 5px;
            }
            
            /* Force borders on card base */
            .border-t-4 { border-top-width: 1px !important; border-top-color: #cbd5e1 !important; }
            
            /* Hidden sections */
            .hidden { display: none !important; }
        }
    </style>
</head>
<body class="bg-slate-50 antialiased text-slate-900">
<div class="min-h-svh px-6 py-10 print:px-4 print:py-4">
    <div class="mx-auto max-w-7xl space-y-6">
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 mb-5">
            <div>
                <h1 class="text-xl md:text-3xl font-black text-slate-900 tracking-tight">Psychology Report</h1>
                <p class="text-[10px] md:text-xs text-slate-500 mt-1">Athlete: <?php echo htmlspecialchars((string)$ath['full_name']); ?> · Specialist: <?php echo htmlspecialchars($spec_name); ?></p>
            </div>
            <div class="w-full sm:w-auto flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                <?php if ($selected_report !== null && $show_request_edit_access): ?>
                    <button type="button" id="btnRequestEditAccess" class="px-3 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold">Request Edit Access</button>
                <?php elseif ($selected_report !== null && $can_edit_selected): ?>
                    <span class="text-[10px] font-semibold px-3 py-2 rounded-xl bg-emerald-100 text-emerald-700 border border-emerald-300">Edit mode</span>
                <?php endif; ?>
                <?php if ($selected_report !== null): ?>
                    <button type="button" onclick="window.print()" class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-sm font-bold no-print"><i class="fas fa-print mr-1"></i> Print</button>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="w-full sm:w-auto text-center px-4 py-2 rounded-xl border border-slate-300 bg-white text-sm font-semibold hover:bg-slate-50 shadow-sm no-print">Back</a>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <section class="order-2 lg:order-1 lg:col-span-3 card-base p-0 overflow-hidden">
                <div class="p-4 border-b border-slate-200">
                    <h2 class="font-black text-indigo-900">Reports History</h2>
                    <p class="text-[10px] text-slate-500 mt-1">Past reports for this athlete.</p>
                </div>
                <div class="p-3 space-y-2 max-h-[40vh] lg:max-h-[78vh] overflow-y-auto custom-scrollbar">
                    <?php if (empty($history)): ?>
                        <div class="text-xs text-slate-500 bg-slate-50 border border-slate-200 rounded-lg p-3">No previous reports.</div>
                    <?php else: ?>
                        <?php foreach ($history as $h): ?>
                            <article class="rounded-lg border border-slate-200 bg-slate-50 p-2.5">
                                <p class="text-[10px] font-bold text-indigo-700">Report #<?php echo (int)$h['id']; ?></p>
                                <p class="text-[10px] text-slate-500 mt-0.5"><?php echo htmlspecialchars((string)$h['created_at']); ?></p>
                                <div class="mt-2">
                                    <a href="psychology_session_report.php?registration_id=<?php echo (int)$registration_id; ?>&source=<?php echo urlencode($source); ?>&view_report_id=<?php echo (int)$h['id']; ?>" class="inline-flex items-center px-2 py-1 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-[10px] font-semibold">View</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="order-1 lg:order-2 lg:col-span-9 space-y-6">
                <div id="saveMsg" class="hidden mb-3 rounded-lg border px-3 py-2 text-sm"></div>
                <input type="hidden" id="registration_id" value="<?php echo (int)$registration_id; ?>">
                <input type="hidden" id="appointment_id" value="<?php echo (int)$appointment_id; ?>">
                <input type="hidden" id="department_id" value="<?php echo (int)$session_department_id; ?>">
                <input type="hidden" id="edit_report_id" value="<?php echo $selected_report !== null ? (int)$selected_report['id'] : 0; ?>">
                <?php if ($selected_report !== null): ?>
                    <div class="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-xs text-indigo-700">
                        Viewing saved report #<?php echo (int)$selected_report['id']; ?> (<?php echo htmlspecialchars((string)$selected_report['created_at']); ?>)
                    </div>
                <?php endif; ?>

                <div id="reportRoot" class="space-y-6">
                    <div class="bg-white border border-slate-200 rounded-xl p-4 no-print">
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-widest mb-3">Section visibility</p>
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 text-sm text-slate-700">
                            <label class="inline-flex items-center gap-2"><input type="checkbox" class="psych-section-toggle" data-target="section-history"> Player's History</label>
                            <label class="inline-flex items-center gap-2"><input type="checkbox" class="psych-section-toggle" data-target="section-stressors"> Psychological Stressors</label>
                            <label class="inline-flex items-center gap-2"><input type="checkbox" class="psych-section-toggle" data-target="section-social"> Social & Family History</label>
                            <label class="inline-flex items-center gap-2"><input type="checkbox" class="psych-section-toggle" data-target="section-concerns-detail"> Present Concerns</label>
                            <label class="inline-flex items-center gap-2"><input type="checkbox" class="psych-section-toggle" data-target="section-brain-training"> Brain Training Assessment</label>
                            <label class="inline-flex items-center gap-2"><input type="checkbox" class="psych-section-toggle" data-target="section-psych-assessment"> Psychological Assessment</label>
                            <label class="inline-flex items-center gap-2"><input type="checkbox" class="psych-section-toggle" data-target="section-extra"> Extra Assessments</label>
                            <label class="inline-flex items-center gap-2"><input type="checkbox" id="psych-other-toggle"> Other</label>
                        </div>
                        <div id="psych-other-wrap" class="mt-3 hidden">
                            <label class="form-label">Other assessment details</label>
                            <textarea id="psych-other-details" class="textarea-base" rows="3" placeholder="Enter other assessment details"></textarea>
                        </div>
                    </div>

                        <div id="section-basic" class="card-base">
                            <h2 class="card-title">Basic Information</h2>
                            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div><label class="form-label">Athlete Name</label><input id="basic-athlete-name" type="text" class="input-base" placeholder="Enter athlete name"></div>
                                <div><label class="form-label">Athlete ID</label><input id="basic-athlete-id" type="text" class="input-base" placeholder="Enter athlete ID"></div>
                                <div><label class="form-label">Date of Birth</label><input id="basic-dob" type="date" class="input-base"></div>
                                <div><label class="form-label">Gender</label><select id="basic-gender" class="select-base mt-0"><option value="">-- Select --</option><option>Male</option><option>Female</option><option>Other</option></select></div>
                                <div><label class="form-label">Phone</label><input id="basic-phone" type="text" class="input-base"></div>
                                <div><label class="form-label">Email</label><input id="basic-email" type="text" class="input-base"></div>
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 mt-6 pt-6 border-t border-slate-100">
                                <div><label class="form-label">Report date</label><input id="basic-report-date" type="date" class="input-base"></div>
                                <div><label class="form-label">Age</label><input id="basic-age" type="text" class="input-base"></div>
                                <div><label class="form-label">Father's Name</label><input id="basic-father-name" type="text" class="input-base"></div>
                                <div><label class="form-label">Mother's Name</label><input id="basic-mother-name" type="text" class="input-base"></div>
                                <div><label class="form-label">Sport</label><input id="basic-sport" type="text" class="input-base"></div>
                                <div><label class="form-label">State/City</label><input id="basic-state-city" type="text" class="input-base"></div>
                            </div>
                        </div>

                        <div class="card-base bg-slate-50/50">
                            <div class="flex items-center gap-8">
                                <span class="text-sm font-bold text-indigo-900 uppercase tracking-wider">Assessment Phase:</span>
                                <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="assessmentType" value="pre" class="h-5 w-5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"><span class="text-sm font-semibold text-slate-700">Pre-Assessment</span></label>
                                <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="assessmentType" value="post" class="h-5 w-5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"><span class="text-sm font-semibold text-slate-700">Post-Assessment</span></label>
                            </div>
                        </div>

                        <div id="section-history" class="card-base">
                            <h2 class="card-title">Player's History<button type="button" class="btn-danger remove-trigger" data-target="section-history"><i class="fas fa-times-circle"></i></button></h2>
                            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3 mb-6">
                                <div><label class="form-label">Playing since (Month/Year)</label><input type="text" class="input-base"></div>
                                <div><label class="form-label">Highest achievement</label><input type="text" class="input-base"></div>
                                <div><label class="form-label">Current level of playing</label><input type="text" class="input-base"></div>
                            </div>
                            <div class="space-y-4">
                                <div class="flex items-center justify-between border-b border-indigo-50 pb-2">
                                    <label class="form-label font-bold text-indigo-900 mb-0">Current Concerns</label>
                                    <button type="button" id="btn-add-concern" class="inline-flex items-center gap-1.5 rounded-md border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 transition-colors">
                                        <i class="fas fa-plus"></i> Add Concern
                                    </button>
                                </div>
                                <div id="concerns-list" class="space-y-2">
                                    <div class="flex items-center gap-2 animate-fade-in concern-row">
                                        <span class="text-xs font-bold text-slate-400 w-4 concern-index">1.</span>
                                        <input type="text" class="input-base mt-0 flex-1" placeholder="Describe concern">
                                        <button type="button" class="text-slate-300 hover:text-red-500 transition-colors p-1 btn-remove-concern"><i class="fas fa-trash-alt"></i></button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="section-stressors" class="card-base">
                            <h2 class="card-title">Current Psychological Stressor<button type="button" class="btn-danger remove-trigger" data-target="section-stressors"><i class="fas fa-times-circle"></i></button></h2>
                            <p class="mb-4 text-sm text-slate-500 italic">Select the number to denote its intensity (Scale 1-10).</p>
                            <div class="grid gap-x-4 gap-y-2 sm:grid-cols-2">
                                <?php
                                $stressor_labels = [
                                    'Lack of Focus (Due to external factors)',
                                    'Lack of Focus (Due to internal factors)',
                                    'Nervousness',
                                    'Performance Pressure',
                                ];
                                foreach ($stressor_labels as $label):
                                ?>
                                <div class="flex items-center justify-between bg-slate-50 p-2 rounded border border-slate-100">
                                    <label class="text-sm font-medium"><?php echo htmlspecialchars($label); ?></label>
                                    <select class="w-16 rounded border bg-white px-1 py-1 text-xs">
                                        <option value="">-</option>
                                        <?php for ($i = 1; $i <= 10; $i++): ?><option value="<?php echo $i; ?>"><?php echo $i; ?></option><?php endfor; ?>
                                    </select>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="mt-4 flex items-center gap-4">
                                <label class="flex items-center gap-2 cursor-pointer text-sm font-medium">
                                    <input type="checkbox" class="h-4 w-4 rounded border-slate-300 text-indigo-600"> None
                                </label>
                                <div class="flex items-center gap-2 flex-1">
                                    <label class="text-sm font-medium">Other:</label>
                                    <input type="text" class="input-base mt-0" placeholder="Specify other stressor">
                                </div>
                            </div>
                        </div>

                        <div id="section-social" class="card-base">
                            <h2 class="card-title">Social Environment & Family History<button type="button" class="btn-danger remove-trigger" data-target="section-social"><i class="fas fa-times-circle"></i></button></h2>
                            <h3 class="mb-3 text-sm font-bold text-slate-800">Social Environment</h3>
                            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 mb-6">
                                <div><label class="form-label text-xs">parents</label><input type="text" class="input-base"></div>
                                <div><label class="form-label text-xs">siblings</label><input type="text" class="input-base"></div>
                                <div><label class="form-label text-xs">friends</label><input type="text" class="input-base"></div>
                                <div><label class="form-label text-xs">relatives</label><input type="text" class="input-base"></div>
                            </div>
                            <h3 class="mb-3 text-sm font-bold text-slate-800 border-t pt-4">Family History of Medical and Mental Health Issues</h3>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div><label class="form-label">Maternal Family</label><input type="text" class="input-base"></div>
                                <div><label class="form-label">Paternal Family</label><input type="text" class="input-base"></div>
                            </div>
                        </div>

                        <div id="section-concerns-detail" class="card-base">
                            <h2 class="card-title">History of Present Concerns<button type="button" class="btn-danger remove-trigger" data-target="section-concerns-detail"><i class="fas fa-times-circle"></i></button></h2>
                            <p class="mb-4 text-xs text-slate-500">Please write why you chose your sport and your first match experience; also, please mention any issues you are facing and the reason behind those issues, like when/why/how they started.</p>
                            <textarea rows="4" class="textarea-base" placeholder="Enter history..."></textarea>
                        </div>

                        <div id="section-brain-training" class="card-base border-t-4 border-t-indigo-500">
                            <h2 class="card-title">Brain Training Assessment<button type="button" class="btn-danger remove-trigger" data-target="section-brain-training"><i class="fas fa-times-circle"></i></button></h2>
                            <div class="space-y-6">
                                <div id="sub-sensory">
                                    <div class="sub-section-header">
                                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-widest">1. Sensory Station Assessment</h3>
                                        <button type="button" class="text-slate-400 hover:text-red-500 remove-trigger" data-target="sub-sensory"><i class="fas fa-minus-circle"></i></button>
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">a) Visual clarity</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">b) Contrast sensitivity</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">c) Depth perception</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">d) Near far quickness</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">e) Perception span</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">f) Multiple object tracking</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">g) Reaction Time</label><input type="number" class="w-24 input-base mt-0"></div>
                                    </div>
                                </div>

                                <div id="sub-neurofeedback">
                                    <div class="sub-section-header">
                                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-widest">2. Neurofeedback Headset Training</h3>
                                        <button type="button" class="text-slate-400 hover:text-red-500 remove-trigger" data-target="sub-neurofeedback"><i class="fas fa-minus-circle"></i></button>
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">a) Neural activity (%)</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">b) Controls (sec)</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">c) Oxygenation (P)</label><input type="number" class="w-24 input-base mt-0"></div>
                                    </div>
                                </div>

                                <div id="sub-cognitive-trainer">
                                    <div class="sub-section-header">
                                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-widest">3. Brain Sensing Cognitive Trainer</h3>
                                        <button type="button" class="text-slate-400 hover:text-red-500 remove-trigger" data-target="sub-cognitive-trainer"><i class="fas fa-minus-circle"></i></button>
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Attention</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Spatial ability</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Decision making</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Memory</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Cognitive flexibility</label><input type="number" class="w-24 input-base mt-0"></div>
                                    </div>
                                </div>

                                <div id="sub-mot">
                                    <div class="sub-section-header">
                                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-widest">4. 3D - Multiple Object Tracking</h3>
                                        <button type="button" class="text-slate-400 hover:text-red-500 remove-trigger" data-target="sub-mot"><i class="fas fa-minus-circle"></i></button>
                                    </div>
                                    <div class="flex items-center justify-between py-1"><label class="text-sm font-medium">Tracking Speed</label><input type="number" step="0.1" class="w-24 input-base mt-0"></div>
                                </div>

                                <div id="sub-reaction">
                                    <div class="sub-section-header">
                                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-widest">5. Reaction Time & Hand-Eye Coordination</h3>
                                        <button type="button" class="text-slate-400 hover:text-red-500 remove-trigger" data-target="sub-reaction"><i class="fas fa-minus-circle"></i></button>
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Reaction Time (ms)</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Hand-Eye Coordination (cm)</label><input type="number" step="0.1" class="w-24 input-base mt-0"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="section-psych-assessment" class="card-base border-t-4 border-t-teal-500">
                            <h2 class="card-title">Psychological Assessment<button type="button" class="btn-danger remove-trigger" data-target="section-psych-assessment"><i class="fas fa-times-circle"></i></button></h2>
                            <div class="space-y-8">
                                <div id="sub-anxiety">
                                    <div class="sub-section-header">
                                        <h3 class="text-xs font-bold text-slate-800 uppercase">6. Competitive State Anxiety Test</h3>
                                        <button type="button" class="text-slate-400 hover:text-red-500 remove-trigger" data-target="sub-anxiety"><i class="fas fa-minus-circle"></i></button>
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Cognitive State anxiety</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Somatic State anxiety</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Self-confidence</label><input type="number" class="w-24 input-base mt-0"></div>
                                    </div>
                                </div>

                                <div id="sub-toughness">
                                    <div class="sub-section-header">
                                        <h3 class="text-xs font-bold text-slate-800 uppercase">7. Mental Toughness Test</h3>
                                        <button type="button" class="text-slate-400 hover:text-red-500 remove-trigger" data-target="sub-toughness"><i class="fas fa-minus-circle"></i></button>
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Commitment</label><input type="number" class="w-24 input-base mt-0 toughness-input"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Concentration</label><input type="number" class="w-24 input-base mt-0 toughness-input"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Control Under pressure</label><input type="number" class="w-24 input-base mt-0 toughness-input"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Confidence</label><input type="number" class="w-24 input-base mt-0 toughness-input"></div>
                                        <div class="flex items-center justify-between py-2 mt-2 bg-slate-50 px-2 font-bold border-t border-slate-300">
                                            <label class="text-sm">Total score</label>
                                            <span id="toughness-total" class="w-24 text-center">-</span>
                                        </div>
                                    </div>
                                </div>

                                <div id="sub-bigfive">
                                    <div class="sub-section-header">
                                        <h3 class="text-xs font-bold text-slate-800 uppercase">8. The Big Five Personality Test</h3>
                                        <button type="button" class="text-slate-400 hover:text-red-500 remove-trigger" data-target="sub-bigfive"><i class="fas fa-minus-circle"></i></button>
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Extroversion</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Agreeableness</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Conscientiousness</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Neuroticism</label><input type="number" class="w-24 input-base mt-0"></div>
                                        <div class="flex items-center justify-between py-1 border-b"><label class="text-sm font-medium">Openness to experience</label><input type="number" class="w-24 input-base mt-0"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="section-extra" class="card-base">
                            <h2 class="card-title">Extra Assessments <button type="button" class="btn-danger remove-trigger" data-target="section-extra"><i class="fas fa-times-circle"></i></button></h2>
                            <textarea rows="4" class="textarea-base" placeholder="Additional notes"></textarea>
                        </div>

                        <div id="section-signature" class="card-base">
                            <h2 class="card-title">Signature <button type="button" class="btn-danger remove-trigger" data-target="section-signature"><i class="fas fa-times-circle"></i></button></h2>
                            <div class="max-w-md"><label class="block text-sm font-semibold text-slate-700 mb-2">Psychologist Name</label><input type="text" class="input-base font-medium" placeholder="Enter Psychologist Name" value="<?php echo htmlspecialchars($spec_name, ENT_QUOTES, 'UTF-8'); ?>"></div>
                        </div>
                </div>
                <div id="saveWrap" class="flex items-center justify-end pt-4 pb-10 no-print">
                    <button id="saveReportBtn" type="button" class="btn-primary bg-emerald-600 hover:bg-emerald-700"><i class="fas fa-save text-xs"></i> Save Report</button>
                </div>
            </section>
        </div>
    </div>
</div>

<script>
const latestPayload = <?php echo json_encode($latest_payload, JSON_UNESCAPED_UNICODE); ?>;
const registrationPrefill = <?php echo json_encode($registration_prefill, JSON_UNESCAPED_UNICODE); ?>;
const selectedReportId = <?php echo $selected_report !== null ? (int)$selected_report['id'] : 0; ?>;
const canEditSelected = <?php echo $can_edit_selected ? 'true' : 'false'; ?>;
function normalizeDateForInput(raw) {
    const v = String(raw || '').trim();
    if (!v) return '';
    if (/^\d{4}-\d{2}-\d{2}$/.test(v)) return v;
    if (/^\d{2}-\d{2}-\d{4}$/.test(v)) {
        const p = v.split('-');
        return p[2] + '-' + p[1] + '-' + p[0];
    }
    const ts = Date.parse(v);
    if (!isNaN(ts)) {
        const d = new Date(ts);
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + day;
    }
    return '';
}
function setIfEmpty(id, value, isDate) {
    const el = document.getElementById(id);
    if (!el) return;
    if ((el.value || '').trim() !== '') return;
    const v = isDate ? normalizeDateForInput(value) : String(value || '');
    if (!v) return;
    el.value = v;
}
function applyRegistrationDefaults() {
    setIfEmpty('basic-athlete-name', registrationPrefill.athlete_name, false);
    setIfEmpty('basic-athlete-id', registrationPrefill.athlete_id, false);
    setIfEmpty('basic-dob', registrationPrefill.dob, true);
    setIfEmpty('basic-gender', registrationPrefill.gender, false);
    setIfEmpty('basic-phone', registrationPrefill.phone, false);
    setIfEmpty('basic-email', registrationPrefill.email, false);
    setIfEmpty('basic-report-date', registrationPrefill.report_date, true);
    setIfEmpty('basic-age', registrationPrefill.age, false);
    setIfEmpty('basic-father-name', registrationPrefill.father_name, false);
    setIfEmpty('basic-mother-name', registrationPrefill.mother_name, false);
    setIfEmpty('basic-sport', registrationPrefill.sport, false);
    setIfEmpty('basic-state-city', registrationPrefill.state_city, false);
}
function updateToughnessTotal() {
    const mtInputs = document.querySelectorAll('.toughness-input');
    const totalEl = document.getElementById('toughness-total');
    if (!totalEl || !mtInputs.length) return;
    let total = 0;
    let hasValue = false;
    mtInputs.forEach((inp) => {
        const val = parseInt(inp.value, 10);
        if (!isNaN(val)) {
            total += val;
            hasValue = true;
        }
    });
    totalEl.textContent = hasValue ? String(total) : '-';
}
function collectFields() {
    const root = document.getElementById('reportRoot');
    const fields = root.querySelectorAll('input, select, textarea');
    const payload = {};
    fields.forEach((el, idx) => {
        const key = 'field_' + idx;
        if (el.type === 'checkbox') payload[key] = el.checked ? '1' : '0';
        else payload[key] = el.value || '';
    });
    const other = document.getElementById('psych-other-details');
    payload.other_assessment_details = other ? String(other.value || '') : '';
    return payload;
}
function applyFields(payload) {
    if (!payload || typeof payload !== 'object') return;
    const root = document.getElementById('reportRoot');
    const fields = root.querySelectorAll('input, select, textarea');
    fields.forEach((el, idx) => {
        const key = 'field_' + idx;
        if (!(key in payload)) return;
        if (el.type === 'checkbox') el.checked = String(payload[key]) === '1';
        else el.value = String(payload[key] ?? '');
    });
    const other = document.getElementById('psych-other-details');
    const otherToggle = document.getElementById('psych-other-toggle');
    if (other && typeof payload.other_assessment_details !== 'undefined') {
        other.value = String(payload.other_assessment_details || '');
        if (otherToggle) otherToggle.checked = other.value.trim() !== '';
    }
}
function showSave(msg, ok) {
    const el = document.getElementById('saveMsg');
    el.textContent = msg;
    el.classList.remove('hidden');
    el.className = 'mb-3 rounded-lg border px-3 py-2 text-sm ' + (ok ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-red-50 border-red-200 text-red-700');
}
function applyDefaultPsychVisibility() {
    if (latestPayload) return;
    document.querySelectorAll('.psych-section-toggle').forEach((cb) => {
        const targetId = cb.getAttribute('data-target');
        const section = targetId ? document.getElementById(targetId) : null;
        if (!section) return;
        cb.checked = false;
        section.classList.add('hidden');
    });
}
function syncPsychSectionToggles() {
    document.querySelectorAll('.psych-section-toggle').forEach((cb) => {
        const targetId = cb.getAttribute('data-target');
        const section = targetId ? document.getElementById(targetId) : null;
        if (!section) return;
        cb.checked = !section.classList.contains('hidden');
    });
}
document.querySelectorAll('.psych-section-toggle').forEach((cb) => {
    cb.addEventListener('change', () => {
        const targetId = cb.getAttribute('data-target');
        const section = targetId ? document.getElementById(targetId) : null;
        if (!section) return;
        section.classList.toggle('hidden', !cb.checked);
        if (cb.checked) section.classList.add('animate-fade-in');
    });
});
const psychOtherToggle = document.getElementById('psych-other-toggle');
const psychOtherWrap = document.getElementById('psych-other-wrap');
function syncPsychOther() {
    if (!psychOtherWrap || !psychOtherToggle) return;
    psychOtherWrap.classList.toggle('hidden', !psychOtherToggle.checked);
}
if (psychOtherToggle) psychOtherToggle.addEventListener('change', syncPsychOther);
document.addEventListener('click', (e) => {
    const btn = e.target.closest('.remove-trigger');
    if (!btn) return;
    const targetId = btn.getAttribute('data-target');
    const section = document.getElementById(targetId);
    if (section) section.classList.add('hidden');
    syncPsychSectionToggles();
});
const btnAddConcern = document.getElementById('btn-add-concern');
const concernsList = document.getElementById('concerns-list');
if (btnAddConcern && concernsList) {
    const updateConcernIndices = () => {
        const rows = concernsList.querySelectorAll('.concern-row');
        rows.forEach((row, index) => {
            const indexEl = row.querySelector('.concern-index');
            if (indexEl) indexEl.textContent = (index + 1) + '.';
        });
    };
    btnAddConcern.addEventListener('click', () => {
        const index = concernsList.querySelectorAll('.concern-row').length + 1;
        const newRow = document.createElement('div');
        newRow.className = 'flex items-center gap-2 animate-fade-in concern-row';
        newRow.innerHTML = '<span class="text-xs font-bold text-slate-400 w-4 concern-index">' + index + '.</span><input type="text" class="input-base mt-0 flex-1" placeholder="Describe concern"><button type="button" class="text-slate-300 hover:text-red-500 transition-colors p-1 btn-remove-concern"><i class="fas fa-trash-alt"></i></button>';
        concernsList.appendChild(newRow);
    });
    concernsList.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-remove-concern');
        if (!btn) return;
        const rows = concernsList.querySelectorAll('.concern-row');
        const row = btn.closest('.concern-row');
        if (!row) return;
        if (rows.length > 1) {
            row.remove();
            updateConcernIndices();
        } else {
            const input = row.querySelector('input');
            if (input) input.value = '';
        }
    });
}
document.querySelectorAll('.toughness-input').forEach((input) => {
    input.addEventListener('input', updateToughnessTotal);
});
document.getElementById('saveReportBtn').addEventListener('click', () => {
    const fd = new FormData();
    fd.append('registration_id', document.getElementById('registration_id').value);
    fd.append('appointment_id', document.getElementById('appointment_id').value);
    fd.append('department_id', document.getElementById('department_id').value);
    fd.append('edit_report_id', document.getElementById('edit_report_id').value || '0');
    fd.append('report_payload', JSON.stringify(collectFields()));
    fetch('save_psychology_report.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (!d.ok) { showSave(d.message || 'Save failed.', false); return; }
            showSave(d.message || 'Saved.', true);
            setTimeout(() => {
                if (d.redirect) {
                    window.location.href = d.redirect;
                } else {
                    window.location.reload();
                }
            }, 700);
        })
        .catch(() => showSave('Network error while saving.', false));
});
if (latestPayload) applyFields(latestPayload);
applyRegistrationDefaults();
updateToughnessTotal();
applyDefaultPsychVisibility();
syncPsychSectionToggles();
syncPsychOther();
if (selectedReportId > 0 && !canEditSelected) {
    const root = document.getElementById('reportRoot');
    if (root) {
        root.querySelectorAll('input, select, textarea, button').forEach((el) => {
            if (el.classList.contains('remove-trigger')) return;
            if (el.id === 'saveReportBtn') return;
            if (el.id === 'btnRequestEditAccess') return;
            if (el.id === 'reqCancel' || el.id === 'reqSubmit') return;
            if (el.tagName === 'BUTTON') {
                if (el.id === 'btn-add-concern' || el.classList.contains('btn-remove-concern')) {
                    el.classList.add('hidden');
                }
                return;
            }
            el.setAttribute('disabled', 'disabled');
        });
    }
    const saveWrap = document.getElementById('saveWrap');
    if (saveWrap) saveWrap.classList.add('hidden');
}
</script>
<?php if ($selected_report !== null && $show_request_edit_access): ?>
<div id="modalRequestEdit" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
    <div class="bg-white border border-slate-200 rounded-2xl max-w-lg w-full p-6 shadow-xl">
        <h3 class="text-lg font-black text-slate-900 mb-1">Request edit access</h3>
        <p class="text-xs text-slate-500 mb-4">IT will review your request and notify you on approval/decline.</p>
        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Subject</label>
        <input type="text" id="reqSubject" maxlength="255" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm mb-3" placeholder="Short title">
        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Description</label>
        <textarea id="reqDescription" rows="4" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm mb-4" placeholder="Why you need to edit this report"></textarea>
        <p id="reqErr" class="text-sm text-red-600 mb-2 hidden"></p>
        <div class="flex justify-end gap-2">
            <button type="button" id="reqCancel" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-semibold hover:bg-slate-50">Cancel</button>
            <button type="button" id="reqSubmit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-sm font-bold text-white">Request</button>
        </div>
    </div>
</div>
<script>
(function() {
    const modal = document.getElementById('modalRequestEdit');
    const btn = document.getElementById('btnRequestEditAccess');
    const cancel = document.getElementById('reqCancel');
    const submit = document.getElementById('reqSubmit');
    const err = document.getElementById('reqErr');
    if (!modal || !btn || !cancel || !submit || !err) return;
    const openM = () => { modal.classList.remove('hidden'); err.classList.add('hidden'); };
    const closeM = () => modal.classList.add('hidden');
    btn.addEventListener('click', openM);
    cancel.addEventListener('click', closeM);
    modal.addEventListener('click', (e) => { if (e.target === modal) closeM(); });
    submit.addEventListener('click', () => {
        err.classList.add('hidden');
        const fd = new FormData();
        fd.append('context_type', 'psychology_report');
        fd.append('context_id', String(selectedReportId));
        fd.append('subject', (document.getElementById('reqSubject').value || '').trim());
        fd.append('description', (document.getElementById('reqDescription').value || '').trim());
        fetch('api_report_edit_request.php', { method: 'POST', body: fd })
            .then((r) => r.json())
            .then((d) => {
                if (d.ok) { window.location.reload(); return; }
                err.textContent = d.message || 'Request failed.';
                err.classList.remove('hidden');
            })
            .catch(() => {
                err.textContent = 'Network error.';
                err.classList.remove('hidden');
            });
    });
})();
</script>
<?php endif; ?>
</body>
</html>


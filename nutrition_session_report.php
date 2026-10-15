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
$is_nutrition = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('nutrition', (string) ($mapped_department['name'] ?? ''))) {
        $is_nutrition = true;
        break;
    }
}
$is_nutrition = $is_nutrition || dept_session_kind_matches_name('nutrition', $dept);
if (!$is_nutrition) {
    $conn->close();
    http_response_code(403);
    echo "Access denied: This module is only for Nutrition specialists.";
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
$a = $conn->prepare("SELECT * FROM registrations WHERE id = ? LIMIT 1");
if ($a) {
    $a->bind_param("i", $registration_id);
    $a->execute();
    $ath = $a->get_result()->fetch_assoc() ?: null;
    $a->close();
}
if (!$ath) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

if ($requested_department_id <= 0) {
    [$staff_nutrition_dept_id] = dept_session_staff_department_by_kind($conn, $staff_id, 'nutrition');
    if ((int)$staff_nutrition_dept_id > 0) {
        $requested_department_id = (int)$staff_nutrition_dept_id;
    } else {
        [$nutrition_dept_id] = dept_session_department_by_kind($conn, 'nutrition');
        $requested_department_id = (int)$nutrition_dept_id;
    }
}
if ($appointment_id <= 0) {
    $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
}

$conn->query("CREATE TABLE IF NOT EXISTS nutrition_session_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NULL,
    department_id INT NULL,
    athlete_id INT NOT NULL,
    specialist_id INT NOT NULL,
    report_payload LONGTEXT NULL,
    specialist_free_edit_used TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_nutrition_appointment (appointment_id),
    INDEX idx_nutrition_department (department_id),
    INDEX idx_nutrition_athlete (athlete_id),
    INDEX idx_nutrition_specialist (specialist_id),
    INDEX idx_nutrition_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
dept_session_ensure_report_department_column($conn, 'nutrition_session_reports');
report_edit_ensure_specialist_free_edit_column($conn, 'nutrition_session_reports');

// Dietary recall tables (client-filled pre-visit form, sent via QR/link).
$conn->query("CREATE TABLE IF NOT EXISTS nutrition_dietary_recalls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    specialist_id INT NULL,
    token VARCHAR(80) NOT NULL,
    status ENUM('Sent','Submitted','Invalidated') NOT NULL DEFAULT 'Sent',
    recall_date DATE NULL,
    client_name VARCHAR(255) NULL,
    height_cm VARCHAR(50) NULL,
    weight_kg VARCHAR(50) NULL,
    sport_reason VARCHAR(255) NULL,
    age_gender VARCHAR(100) NULL,
    meal_time_early_morning VARCHAR(20) NULL,
    meal_early_morning TEXT NULL,
    meal_time_breakfast VARCHAR(20) NULL,
    meal_breakfast TEXT NULL,
    meal_time_mid_morning_snack VARCHAR(20) NULL,
    meal_mid_morning_snack TEXT NULL,
    meal_time_lunch VARCHAR(20) NULL,
    meal_lunch TEXT NULL,
    meal_time_evening_snack VARCHAR(20) NULL,
    meal_evening_snack TEXT NULL,
    meal_time_dinner VARCHAR(20) NULL,
    meal_dinner TEXT NULL,
    meal_time_total_fluid_intake VARCHAR(20) NULL,
    meal_total_fluid_intake TEXT NULL,
    meal_time_training_sessions VARCHAR(20) NULL,
    meal_training_sessions TEXT NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submitted_at DATETIME NULL,
    invalidated_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_nutrition_recall_token (token),
    INDEX idx_nutrition_recall_registration (registration_id),
    INDEX idx_nutrition_recall_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

@$conn->query("ALTER TABLE nutrition_dietary_recalls ADD COLUMN meal_time_total_fluid_intake VARCHAR(20) NULL");
@$conn->query("ALTER TABLE nutrition_dietary_recalls ADD COLUMN meal_total_fluid_intake TEXT NULL");
@$conn->query("ALTER TABLE nutrition_dietary_recalls ADD COLUMN meal_time_training_sessions VARCHAR(20) NULL");
@$conn->query("ALTER TABLE nutrition_dietary_recalls ADD COLUMN meal_training_sessions TEXT NULL");

if ($appointment_id <= 0) {
    $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
}

// Session-based authorization (mirrors Psychology's authorization chain, 'nutrition' kind).
$session_department_id = 0;
$session_department_name = '';
$ok_session = false;

if ($appointment_id > 0) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'nutrition');
    if (!$ok_session && $is_hod_of_dept) {
        [$appt_dept_id, $appt_dept_name] = dept_session_appointment_department($conn, $appointment_id);
        if ($appt_dept_id > 0 && $hod_dept_id > 0 && $appt_dept_id === $hod_dept_id && ($appt_dept_name === '' || dept_session_kind_matches_name('nutrition', $appt_dept_name))) {
            $ok_session = true;
            $session_department_id = $appt_dept_id;
            $session_department_name = $appt_dept_name;
        }
    }
}
if (!$ok_session) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_allocation_history_kind($conn, $registration_id, $staff_id, 'nutrition', $requested_department_id);
}
if (!$ok_session) {
    [$ok_history, $history_dept_id, $history_dept_name] = dept_session_authorize_history_kind($conn, $registration_id, $staff_id, 'nutrition', $requested_department_id);
    if ($ok_history) {
        $ok_session = true;
        $session_department_id = (int)$history_dept_id;
        $session_department_name = (string)$history_dept_name;
    }
}
if (!$ok_session) {
    $conn->close();
    http_response_code(403);
    echo "Access denied: this session is not assigned under Nutrition.";
    exit;
}

// Report history for this athlete: FULL history across every Nutrition specialist, not just
// own/HOD-only, so any specialist picking up this athlete knows what treatment was already given.
$history = [];
$selected_report = null;
$hq = $conn->prepare("
    SELECT n.id, n.specialist_id, n.department_id, n.appointment_id, n.report_payload, n.created_at, n.specialist_free_edit_used,
           COALESCE(s.full_name, 'Specialist') AS specialist_name
    FROM nutrition_session_reports n
    LEFT JOIN staff s ON s.staff_id = n.specialist_id
    WHERE n.athlete_id = ?
    ORDER BY n.created_at DESC
");
if ($hq) $hq->bind_param("i", $registration_id);
if ($hq) {
    $hq->execute();
    $hr = $hq->get_result();
    while ($hr && ($row = $hr->fetch_assoc())) {
        $p = null;
        if (!empty($row['report_payload']) && is_string($row['report_payload'])) {
            $d = json_decode((string)$row['report_payload'], true);
            if (is_array($d)) $p = $d;
        }
        if ($view_report_id > 0 && (int)$row['id'] === $view_report_id) {
            $selected_report = [
                'id' => (int)$row['id'],
                'specialist_id' => (int)($row['specialist_id'] ?? 0),
                'specialist_name' => (string)($row['specialist_name'] ?? ''),
                'created_at' => (string)$row['created_at'],
                'payload' => $p ?: [],
                'specialist_free_edit_used' => (int)($row['specialist_free_edit_used'] ?? 0),
            ];
        }
        $history[] = [
            'id' => (int)$row['id'],
            'created_at' => (string)$row['created_at'],
            'date_of_assessment' => (string)($p['date_of_assessment'] ?? ''),
            'specialist_name' => (string)($row['specialist_name'] ?? ''),
            'specialist_free_edit_used' => (int)($row['specialist_free_edit_used'] ?? 0),
        ];
    }
    $hq->close();
}

report_edit_ensure_tables($conn);
report_edit_ensure_specialist_free_edit_column($conn, 'nutrition_session_reports');

$is_edit_mode = $view_report_id > 0 && $selected_report !== null;
$can_edit = true;
$pending_edit_request = false;
$show_request_edit_access = false;
if ($is_edit_mode) {
    $has_grant = report_edit_has_active_grant($conn, $user_id, 'nutrition_report', $view_report_id);
    $free_used = (int)($selected_report['specialist_free_edit_used'] ?? 0);
    $can_edit = $has_grant || $free_used === 0;
    $pending_edit_request = report_edit_has_pending_request($conn, $user_id, 'nutrition_report', $view_report_id);
    $show_request_edit_access = !$can_edit && !$pending_edit_request;
}
$existing_payload = $is_edit_mode ? ($selected_report['payload'] ?? []) : [];

// Dietary recall(s) for this patient (most recent first).
$recalls = [];
$rrq = $conn->prepare("SELECT * FROM nutrition_dietary_recalls WHERE registration_id = ? ORDER BY created_at DESC");
if ($rrq) {
    $rrq->bind_param("i", $registration_id);
    $rrq->execute();
    $rres = $rrq->get_result();
    while ($rres && ($rrow = $rres->fetch_assoc())) {
        $recalls[] = $rrow;
    }
    $rrq->close();
}

$conn->close();

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base_url = $scheme . '://' . $host . dirname($_SERVER['SCRIPT_NAME'] ?? '');
$base_url = rtrim(str_replace('\\', '/', $base_url), '/');

$latest_recall = !empty($recalls) ? $recalls[0] : null;
$latest_recall_url = '';
if ($latest_recall && !empty($latest_recall['token'])) {
    $latest_recall_url = $base_url . '/nutrition_dietary_recall_form.php?token=' . urlencode((string)$latest_recall['token']);
}

function nv(array $arr, string $key, string $default = ''): string
{
    return htmlspecialchars((string)($arr[$key] ?? $default), ENT_QUOTES, 'UTF-8');
}

// ---- Field schema for the fixed-structure Youth Athlete Nutritional Assessment Form ----
require_once __DIR__ . '/includes/nutrition_report_fields.php';
$FORM_SECTIONS = nutrition_report_form_sections();
$ANTHRO_ROWS = nutrition_report_anthro_rows();

$athlete_name = (string)($ath['full_name'] ?? '');
$readonly = $is_edit_mode && !$can_edit;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nutrition Report — <?php echo htmlspecialchars($athlete_name); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .field-label { display:block; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:#64748b; margin-bottom:4px; }
        .field-input { width:100%; padding:.55rem .75rem; border:1px solid #e2e8f0; border-radius:.6rem; font-size:.875rem; background:#fff; }
        .field-input:focus { outline:none; border-color:#3b82f6; box-shadow:0 0 0 2px rgba(59,130,246,.15); }
        .section-card { background:rgba(255,255,255,.9); border:1px solid #e2e8f0; border-radius:1.25rem; padding:1.5rem; margin-bottom:1.5rem; }
        .section-title { font-size:.95rem; font-weight:900; color:#0a192f; margin-bottom:1rem; padding-bottom:.5rem; border-bottom:2px solid #0a192f; }
        @media print {
            @page {
                size: A4 portrait;
                margin: 10mm 12mm 10mm 12mm;
            }
            body {
                background: #ffffff !important;
                color: #0a192f !important;
                font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
                font-size: 11px !important;
                line-height: 1.4 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .no-print, nav, header, footer {
                display: none !important;
            }
            .print-only {
                display: block !important;
            }
            .max-w-5xl, .max-w-7xl {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .section-card {
                background: #ffffff !important;
                border: 1px solid #cbd5e1 !important;
                border-radius: 6px !important;
                padding: 12px 16px !important;
                margin-bottom: 12px !important;
                box-shadow: none !important;
                page-break-inside: avoid !important;
            }
            .section-title {
                font-size: 11.5px !important;
                font-weight: 900 !important;
                text-transform: uppercase !important;
                letter-spacing: 0.05em !important;
                color: #0a192f !important;
                border-bottom: 2px solid #0a192f !important;
                padding-bottom: 4px !important;
                margin-bottom: 10px !important;
            }
            .field-label {
                font-size: 9px !important;
                font-weight: 700 !important;
                color: #64748b !important;
                text-transform: uppercase !important;
                letter-spacing: 0.04em !important;
                margin-bottom: 2px !important;
            }
            .field-group {
                page-break-inside: avoid !important;
            }
            .print-val {
                font-size: 10.5px !important;
                font-weight: 600 !important;
                color: #0a192f !important;
                min-height: 16px !important;
            }
            table {
                width: 100% !important;
                border-collapse: collapse !important;
            }
            thead th {
                background-color: #0a192f !important;
                color: #ffffff !important;
                font-size: 9px !important;
                font-weight: 800 !important;
                text-transform: uppercase !important;
                letter-spacing: 0.05em !important;
                padding: 6px 8px !important;
                border: 1px solid #0a192f !important;
            }
            tbody td {
                padding: 5px 8px !important;
                border: 1px solid #e2e8f0 !important;
                font-size: 10px !important;
            }
            tbody tr:nth-child(even) td {
                background-color: #f8fafc !important;
            }
        }

        /* Sidebar fly-in animations and styling */
        @keyframes flyInLeft {
            0% {
                opacity: 0;
                transform: translateX(-35px) scale(0.97);
            }
            65% {
                opacity: 0.95;
                transform: translateX(4px) scale(1.005);
            }
            100% {
                opacity: 1;
                transform: translateX(0) scale(1);
            }
        }
        @keyframes flyInItem {
            0% {
                opacity: 0;
                transform: translateY(12px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .animate-fly-in {
            animation: flyInLeft 0.45s cubic-bezier(0.16, 1, 0.3, 1) both;
        }
        .stagger-item {
            animation: flyInItem 0.35s cubic-bezier(0.16, 1, 0.3, 1) both;
        }
        .custom-scrollbar::-webkit-scrollbar {
            width: 5px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 999px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 999px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        @media (max-width: 1023px) {
            #previousReportsSidebar.mobile-open {
                position: fixed;
                inset: 0;
                z-index: 100;
                background-color: rgba(15, 23, 42, 0.6);
                backdrop-filter: blur(4px);
                display: flex;
                align-items: flex-start;
                justify-content: flex-start;
                padding: 1rem;
            }
            #previousReportsSidebar.mobile-open .nutrition-sidebar-card {
                width: 100%;
                max-width: 340px;
                max-height: 90vh;
                animation: flyInLeft 0.35s cubic-bezier(0.16, 1, 0.3, 1) both;
            }
            #previousReportsSidebar:not(.mobile-open) {
                display: none;
            }
        }
    </style>
<?php
if ($source === 'scheduler') {
    $back_url = 'specialist_scheduler.php';
} elseif (in_array($source, ['reports', 'specialist_reports', 'report'], true) || strpos($_SERVER['HTTP_REFERER'] ?? '', 'specialist_reports.php') !== false) {
    $back_url = 'specialist_reports.php';
} else {
    $back_url = 'specialist_dashboard.php#specialist';
}
?>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased">
    <div class="max-w-7xl mx-auto p-4 md:p-8">
        <!-- Printable Official Report Header Banner -->
        <div class="print-header hidden print:block mb-6 pb-4 border-b-2 border-[#0a192f]">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-black uppercase tracking-wider text-[#0a192f] leading-tight">CENTRE OF SPORTS SCIENCE (CSS)</h1>
                    <h2 class="text-xs font-bold text-slate-600 uppercase tracking-widest mt-0.5">Youth Athlete Nutritional Assessment Report</h2>
                </div>
                <div class="text-right text-[11px] font-semibold text-slate-600 leading-snug">
                    <p><span class="font-bold text-[#0a192f]">Assessment Date:</span> <?php echo date('d M Y'); ?></p>
                    <p><span class="font-bold text-[#0a192f]">Athlete Name:</span> <?php echo htmlspecialchars($athlete_name); ?></p>
                    <p><span class="font-bold text-[#0a192f]">Specialist:</span> <?php echo htmlspecialchars($spec_name); ?></p>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between mb-6 flex-wrap gap-3 no-print">
            <div>
                <h1 class="text-2xl font-black">Nutrition Report</h1>
                <p class="text-sm text-slate-500"><?php echo htmlspecialchars($athlete_name); ?> · Specialist: <?php echo htmlspecialchars($spec_name); ?></p>
            </div>
            <div class="flex items-center flex-wrap gap-2">
                <button type="button" id="btnToggleSidebar" class="no-print px-3.5 py-2 bg-white border border-slate-200 hover:border-blue-400 hover:bg-blue-50/50 text-[#0a192f] rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-sm transition cursor-pointer" title="Toggle Previous Reports Sidebar">
                    <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"/></svg>
                    <span>Previous Reports</span>
                    <span class="bg-blue-100 text-blue-700 text-[10px] px-1.5 py-0.5 rounded-full font-black"><?php echo count($history); ?></span>
                </button>

                <?php if ($selected_report !== null && $show_request_edit_access): ?>
                    <button type="button" id="btnRequestEditAccess" class="no-print px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold shadow-md shadow-amber-600/20 flex items-center gap-1.5 transition transform hover:-translate-y-0.5 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        Request Edit Access
                    </button>
                <?php elseif ($selected_report !== null && $pending_edit_request): ?>
                    <span class="no-print text-xs font-bold px-3 py-2 rounded-xl bg-amber-50 text-amber-700 border border-amber-200 flex items-center gap-1.5 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span> Edit Access Pending
                    </span>
                <?php elseif ($selected_report !== null && $can_edit): ?>
                    <span class="no-print text-xs font-bold px-3 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 flex items-center gap-1.5 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Edit Mode Active
                    </span>
                <?php endif; ?>

                <button type="button" onclick="openPrintPreview()" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-sm transition cursor-pointer" title="Open Print Preview">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    Print Preview
                </button>
                <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 shadow-sm">&larr; Back</a>
            </div>
        </div>

        <!-- Two-column Layout: Previous Reports Sidebar + Main Assessment Content -->
        <div class="flex flex-col lg:flex-row gap-6 items-start relative">
            <!-- Previous Reports Sidebar with Fly-In Animation -->
            <aside id="previousReportsSidebar" class="no-print w-full lg:w-80 lg:shrink-0 sticky top-4 z-30 transition-all duration-300">
                <div class="nutrition-sidebar-card bg-white rounded-2xl border border-slate-200/90 shadow-xl shadow-slate-200/40 overflow-hidden animate-fly-in">
                    <!-- Sidebar Header -->
                    <div class="p-4 bg-gradient-to-r from-slate-900 via-[#0a192f] to-slate-900 text-white flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-xl bg-blue-500/20 border border-blue-400/30 flex items-center justify-center text-blue-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </div>
                            <div>
                                <h2 class="text-sm font-black tracking-wide">Previous Reports</h2>
                                <p class="text-[10px] text-slate-300 font-medium">History for this athlete</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="bg-blue-500/20 text-blue-300 border border-blue-400/30 text-[10px] font-black px-2 py-0.5 rounded-full">
                                <?php echo count($history); ?>
                            </span>
                            <button type="button" id="btnCloseSidebar" class="lg:hidden p-1 text-slate-400 hover:text-white rounded-lg transition" title="Close sidebar">✕</button>
                        </div>
                    </div>

                    <!-- New Report Action Button -->
                    <div class="p-3 bg-slate-50 border-b border-slate-100">
                        <a href="nutrition_session_report.php?registration_id=<?php echo $registration_id; ?>&source=<?php echo htmlspecialchars($source); ?>"
                           class="w-full py-2.5 px-3 rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 transition-all shadow-sm <?php echo !$is_edit_mode ? 'bg-emerald-600 text-white ring-2 ring-emerald-600/30' : 'bg-white text-emerald-700 border border-emerald-300 hover:bg-emerald-50'; ?>">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>+ New Report</span>
                        </a>
                    </div>

                    <!-- Reports List -->
                    <div class="p-3 space-y-2.5 max-h-[calc(100vh-230px)] lg:max-h-[68vh] overflow-y-auto custom-scrollbar">
                        <?php if (empty($history)): ?>
                            <div class="p-6 text-center text-xs text-slate-400">
                                <svg class="w-10 h-10 mx-auto mb-2 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 13h6m-3-3v6m-9 1V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>
                                No previous reports found.
                            </div>
                        <?php else: ?>
                            <?php foreach ($history as $idx => $h):
                                $is_active = ($view_report_id === $h['id']);
                                $rep_date = !empty($h['date_of_assessment']) ? $h['date_of_assessment'] : date('Y-m-d', strtotime($h['created_at']));
                                $created_date = date('d M Y, h:i A', strtotime($h['created_at']));
                                $spec_author = !empty($h['specialist_name']) ? $h['specialist_name'] : $spec_name;
                            ?>
                            <a href="nutrition_session_report.php?registration_id=<?php echo $registration_id; ?>&view_report_id=<?php echo $h['id']; ?>&source=<?php echo htmlspecialchars($source); ?>"
                               class="stagger-item block p-3 rounded-xl border transition-all duration-200 group <?php echo $is_active ? 'bg-blue-50/90 border-blue-500 shadow-sm ring-1 ring-blue-500/20' : 'bg-white hover:bg-slate-50 border-slate-200/80 hover:border-blue-300 hover:shadow-sm'; ?>"
                               style="animation-delay: <?php echo min(500, $idx * 50); ?>ms;">
                                <div class="flex items-center justify-between mb-1.5">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-md <?php echo $is_active ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700 group-hover:bg-blue-100 group-hover:text-blue-800'; ?>">
                                            #<?php echo (int)$h['id']; ?>
                                        </span>
                                        <span class="text-xs font-bold text-slate-800">
                                            <?php echo htmlspecialchars($rep_date); ?>
                                        </span>
                                    </div>
                                    <?php if ($is_active): ?>
                                        <span class="flex items-center gap-1 text-[9px] font-black uppercase tracking-wider bg-blue-600 text-white px-2 py-0.5 rounded-full shadow-xs">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span> Viewing
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-[10px] text-slate-400 mb-2">
                                    Recorded: <?php echo $created_date; ?>
                                </div>
                                <div class="flex items-center justify-between text-[11px] text-slate-500 pt-2 border-t border-slate-100">
                                    <div class="flex items-center gap-1 text-slate-600 truncate max-w-[170px]" title="Specialist: <?php echo htmlspecialchars($spec_author); ?>">
                                        <svg class="w-3 h-3 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                        <span class="truncate"><?php echo htmlspecialchars($spec_author); ?></span>
                                    </div>
                                    <span class="text-[10px] font-bold text-blue-600 group-hover:translate-x-0.5 transition-transform inline-flex items-center gap-0.5">
                                        Open &rarr;
                                    </span>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>

            <!-- Main Content: Forms & Sections -->
            <main class="order-1 lg:order-2 flex-1 min-w-0 w-full space-y-6">

        <!-- ===================== 24-Hour Dietary Recall (client pre-visit form) ===================== -->
        <div class="section-card no-print">
            <p class="section-title">24-Hour Dietary Recall — Client Pre-Visit Form</p>
            <p class="text-xs text-slate-500 mb-4">Generate a unique QR code / link for this patient to fill in their 24-hour dietary recall themselves before the session. Once submitted, review it and add comments per field below.</p>

            <div id="recallGenerateBox" class="mb-4">
                <button type="button" id="btnGenerateRecall" class="px-4 py-2.5 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-black uppercase tracking-widest">
                    <?php echo !empty($recalls) ? 'Generate New Dietary Recall QR' : 'Generate Dietary Recall QR'; ?>
                </button>
            </div>

            <div id="recallQrBox" class="<?php echo empty($latest_recall_url) ? 'hidden' : ''; ?> mt-4 flex items-start gap-6 flex-wrap p-4 bg-slate-50 border border-slate-200 rounded-2xl">
                <div id="recallQrCanvas" class="bg-white p-3 rounded-xl border border-slate-200 shrink-0"></div>
                <div class="flex-1 min-w-[240px]">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">Shareable Link <?php if ($latest_recall): ?>(<?php echo htmlspecialchars((string)($latest_recall['recall_date'] ?? $latest_recall['created_at'])); ?>)<?php endif; ?></p>
                    <input type="text" id="recallLinkInput" readonly value="<?php echo htmlspecialchars($latest_recall_url, ENT_QUOTES, 'UTF-8'); ?>" class="field-input text-xs mb-2">
                    <button type="button" id="btnCopyRecallLink" class="text-xs font-bold text-blue-600 hover:text-blue-800">Copy link</button>
                    <p id="recallStatusText" class="text-xs font-bold mt-2 <?php echo ($latest_recall && $latest_recall['status'] === 'Submitted') ? 'text-emerald-600' : 'text-amber-600'; ?>">
                        <?php
                        if ($latest_recall) {
                            if ($latest_recall['status'] === 'Submitted') {
                                echo '✓ Form submitted by client on ' . htmlspecialchars((string)$latest_recall['submitted_at']);
                            } elseif ($latest_recall['status'] === 'Invalidated') {
                                echo 'Link invalidated';
                            } else {
                                echo 'Awaiting client submission…';
                            }
                        } else {
                            echo 'Awaiting client submission…';
                        }
                        ?>
                    </p>
                </div>
            </div>

            <?php if (!empty($recalls)): ?>
            <div class="mt-6 space-y-2">
                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Dietary Recall Submissions &amp; Forms</p>
                <?php foreach ($recalls as $rc): ?>
                    <?php
                    $rc_url = $base_url . '/nutrition_dietary_recall_form.php?token=' . urlencode((string)$rc['token']);
                    ?>
                    <div class="flex items-center justify-between p-3 bg-slate-50 border border-slate-200 rounded-xl gap-3 flex-wrap">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-black text-[#0a192f]"><?php echo htmlspecialchars((string)($rc['recall_date'] ?? $rc['created_at'])); ?></span>
                            <span class="text-[10px] font-bold uppercase tracking-widest px-2 py-0.5 rounded <?php echo $rc['status'] === 'Submitted' ? 'bg-emerald-100 text-emerald-700' : ($rc['status'] === 'Invalidated' ? 'bg-slate-200 text-slate-500' : 'bg-amber-100 text-amber-700'); ?>"><?php echo htmlspecialchars((string)$rc['status']); ?></span>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <button type="button" class="px-3 py-1.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 rounded-lg text-[10px] font-bold js-show-recall-qr"
                                data-url="<?php echo htmlspecialchars($rc_url, ENT_QUOTES, 'UTF-8'); ?>"
                                data-date="<?php echo htmlspecialchars((string)($rc['recall_date'] ?? $rc['created_at'])); ?>"
                                data-status="<?php echo htmlspecialchars((string)$rc['status']); ?>"
                                data-submitted="<?php echo htmlspecialchars((string)($rc['submitted_at'] ?? '')); ?>">
                                Show QR &amp; Link
                            </button>
                            <?php if ($rc['status'] === 'Submitted'): ?>
                                <a href="nutrition_dietary_recall_review.php?recall_id=<?php echo (int)$rc['id']; ?>" class="px-3 py-1.5 bg-[#0a192f] hover:bg-slate-800 text-white rounded-lg text-[10px] font-black uppercase tracking-widest">View &amp; Comment</a>
                            <?php else: ?>
                                <span class="text-[10px] font-bold text-slate-400">Not yet submitted</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- ===================== Youth Athlete Nutritional Assessment Form ===================== -->
        <form id="nutritionForm">
            <input type="hidden" name="registration_id" value="<?php echo $registration_id; ?>">
            <input type="hidden" name="appointment_id" value="<?php echo $appointment_id; ?>">
            <input type="hidden" name="department_id" value="<?php echo (int)$requested_department_id; ?>">
            <input type="hidden" name="edit_report_id" value="<?php echo $is_edit_mode ? (int)$selected_report['id'] : 0; ?>">

            <?php foreach ($FORM_SECTIONS as $section): ?>
                <div class="section-card">
                    <p class="section-title"><?php echo htmlspecialchars($section['title']); ?></p>
                    <?php if (!empty($section['note'])): ?>
                        <p class="text-xs italic text-slate-500 mb-4"><?php echo htmlspecialchars($section['note']); ?></p>
                    <?php endif; ?>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <?php foreach ($section['fields'] as $f): ?>
                            <?php
                            $key = $f[0]; $label = $f[1]; $type = $f[2]; $options = $f[3] ?? [];
                            $val = nv($existing_payload, $key);
                            $wide = ($type === 'textarea');
                            ?>
                            <?php if ($key === 'hei_score'): ?>
                                <div class="md:col-span-2 p-3 bg-gradient-to-r from-slate-50 via-amber-50/30 to-slate-50 border border-amber-200/80 rounded-2xl mb-2 shadow-xs">
                                    <div class="flex items-center justify-between mb-2 flex-wrap gap-2">
                                        <div>
                                            <label class="field-label mb-0 text-amber-950 font-black text-xs flex items-center gap-1.5">
                                                <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                                                Healthy Eating Index (HEI) Score (0 to 100)
                                            </label>
                                            <p class="text-[11px] text-slate-500 font-medium">Calculates the dietary quality gauge in the one-page report. Adjust freely or click auto-calculate.</p>
                                        </div>
                                        <button type="button" onclick="autoCalculateHEIScore()" class="px-3 py-1.5 text-xs font-bold bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer">
                                            <svg class="w-3.5 h-3.5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                            <span>Auto-Calculate from Assessment</span>
                                        </button>
                                    </div>
                                    <div class="no-print flex items-center gap-3">
                                        <input type="number" id="f_hei_score_num" name="f_hei_score" min="0" max="100" value="<?php echo htmlspecialchars((string)($val !== '' ? $val : '')); ?>" placeholder="Auto"
                                               oninput="syncHEISlider(this.value)"
                                               class="field-input w-24 text-center font-black text-base border-amber-300 focus:border-amber-500" <?php echo $readonly ? 'readonly' : ''; ?>>
                                        <input type="range" id="f_hei_score_range" min="0" max="100" value="<?php echo htmlspecialchars((string)($val !== '' ? $val : '74')); ?>"
                                               oninput="syncHEINum(this.value)"
                                               class="flex-1 accent-amber-500 cursor-pointer" <?php echo $readonly ? 'disabled' : ''; ?>>
                                        <div id="hei_rating_badge" class="px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider shrink-0 bg-amber-100 text-amber-800 border border-amber-300">
                                            Needs Improvement
                                        </div>
                                    </div>
                                    <div class="print-val hidden print:block text-xs font-bold text-[#0a192f]">
                                        Score: <?php echo ($val !== '') ? htmlspecialchars($val) : 'Dynamic / Calculated'; ?> / 100
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="<?php echo $wide ? 'md:col-span-2' : ''; ?> field-group">
                                    <label class="field-label"><?php echo htmlspecialchars($label); ?></label>
                                    <div class="no-print">
                                        <?php if ($type === 'textarea'): ?>
                                            <textarea name="f_<?php echo $key; ?>" rows="2" class="field-input" <?php echo $readonly ? 'readonly' : ''; ?>><?php echo $val; ?></textarea>
                                        <?php elseif ($type === 'select'): ?>
                                            <select name="f_<?php echo $key; ?>" class="field-input" <?php echo $readonly ? 'disabled' : ''; ?>>
                                                <?php foreach ($options as $opt): ?>
                                                    <option value="<?php echo htmlspecialchars($opt); ?>" <?php echo ($val === htmlspecialchars($opt)) ? 'selected' : ''; ?>><?php echo $opt === '' ? '— Select —' : htmlspecialchars($opt); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <input type="<?php echo $type; ?>" name="f_<?php echo $key; ?>" value="<?php echo $val; ?>" class="field-input" <?php echo $readonly ? 'readonly' : ''; ?>>
                                        <?php endif; ?>
                                    </div>
                                    <div class="print-val hidden print:block text-xs font-bold text-[#0a192f] border-b border-slate-200 pb-1 pt-0.5">
                                        <?php echo ($val !== '') ? nl2br(htmlspecialchars($val)) : '<span class="text-slate-400 font-normal italic">—</span>'; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($section['title'] === 'Section C — Medical & Training History'): ?>
                        </div>
                        <div class="section-card">
                            <p class="section-title">Section D — Anthropometry (ISAK Protocol)</p>
                            <div class="overflow-x-auto custom-scrollbar">
                                <table class="w-full text-left text-sm min-w-[500px]">
                                    <thead>
                                        <tr class="bg-slate-50 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                            <th class="p-2">Measurement</th>
                                            <th class="p-2">Value</th>
                                            <th class="p-2">Units</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php foreach ($ANTHRO_ROWS as $row): ?>
                                            <?php 
                                            [$rkey, $rlabel, $unit] = $row;
                                            $av = nv($existing_payload, 'anthro_' . $rkey . '_value');
                                            ?>
                                            <tr>
                                                <td class="p-2 font-bold text-[#0a192f]"><?php echo htmlspecialchars($rlabel); ?></td>
                                                <td class="p-2">
                                                    <span class="no-print"><input type="text" name="f_anthro_<?php echo $rkey; ?>_value" value="<?php echo $av; ?>" class="field-input min-w-[70px]" <?php echo $readonly ? 'readonly' : ''; ?>></span>
                                                    <span class="hidden print:inline font-bold text-[#0a192f]"><?php echo $av !== '' ? htmlspecialchars($av) : '—'; ?></span>
                                                </td>
                                                <td class="p-2 text-slate-500 font-semibold"><?php echo htmlspecialchars($unit); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <p class="text-xs italic text-slate-500 mt-3 no-print">DXA or other advanced methods used only where clinically indicated and available.</p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <!-- Printable Signature Section -->
            <div class="print-signature-grid hidden print:grid grid-cols-2 gap-8 mt-6 pt-4 border-t border-slate-300">
                <div>
                    <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-6">Nutritionist Signature / Stamp</p>
                    <div class="border-b border-slate-400 w-3/4 mb-1"></div>
                    <p class="text-xs font-bold text-[#0a192f]"><?php echo htmlspecialchars($spec_name); ?></p>
                    <p class="text-[10px] text-slate-500">Sports Nutritionist, CSS</p>
                </div>
                <div>
                    <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-6">Parent / Guardian Consent & Assent</p>
                    <div class="border-b border-slate-400 w-3/4 mb-1"></div>
                    <p class="text-xs font-bold text-[#0a192f]">Signature / Approval Recorded</p>
                    <p class="text-[10px] text-slate-500">Date: <?php echo date('d M Y'); ?></p>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full sm:w-auto no-print">
                <?php if (!$readonly): ?>
                    <button type="submit" id="btnSaveReport" class="w-full sm:w-auto px-6 py-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-sm font-black uppercase tracking-widest text-center justify-center">
                        <?php echo $is_edit_mode ? 'Update Report' : 'Save Report'; ?>
                    </button>
                <?php endif; ?>
                <button type="button" onclick="openPrintPreview()" class="w-full sm:w-auto px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-sm font-black uppercase tracking-widest text-center justify-center flex items-center justify-center gap-2 cursor-pointer shadow-sm" title="Open Print Preview">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    Print Preview
                </button>
                <span id="saveMsg" class="hidden text-sm font-bold text-center sm:text-left"></span>
            </div>
            <?php if ($readonly): ?>
            <div class="p-4 bg-amber-50 border border-amber-200 rounded-2xl flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs font-bold text-amber-800 mt-4 no-print shadow-sm">
                <div class="flex items-center gap-2.5">
                    <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <div>
                        <p class="font-extrabold text-amber-900 text-sm">This report is locked for editing.</p>
                        <p class="text-[11px] font-medium text-amber-700 mt-0.5">
                            <?php echo $pending_edit_request ? 'Your request for edit access is currently pending IT review.' : 'To make further changes or corrections, request edit access from IT.'; ?>
                        </p>
                    </div>
                </div>
                <?php if ($show_request_edit_access): ?>
                    <button type="button" class="btnRequestEditAccessTrigger px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-black uppercase tracking-wider shadow-sm transition shrink-0 cursor-pointer">
                        Request Edit Access
                    </button>
                <?php elseif ($pending_edit_request): ?>
                    <span class="px-3.5 py-1.5 rounded-xl bg-amber-100 text-amber-800 text-xs font-bold shrink-0">
                        ⏳ Pending IT Approval
                    </span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </form>
    </main>
</div>

    <script>
        var REGISTRATION_ID = <?php echo (int)$registration_id; ?>;
        var SPECIALIST_ID = <?php echo (int)$staff_id; ?>;

        function renderQrCode(url) {
            var canvas = document.getElementById('recallQrCanvas');
            if (!canvas || !url) return;
            canvas.innerHTML = '';
            new QRCode(canvas, { text: url, width: 160, height: 160 });
        }

        // Render QR code on load if a link value exists
        var recallLinkInput = document.getElementById('recallLinkInput');
        if (recallLinkInput && recallLinkInput.value) {
            renderQrCode(recallLinkInput.value);
        }
        // ---- Dietary recall QR generation ----
        var btnGenerateRecall = document.getElementById('btnGenerateRecall');
        if (btnGenerateRecall) {
            btnGenerateRecall.addEventListener('click', function () {
                btnGenerateRecall.disabled = true;
                btnGenerateRecall.textContent = 'Generating…';
                var fd = new FormData();
                fd.append('action', 'generate_token');
                fd.append('registration_id', REGISTRATION_ID);
                fd.append('specialist_id', SPECIALIST_ID);
                fetch('ajax_nutrition_recall.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (!d.ok) {
                            alert(d.message || 'Failed to generate link.');
                            btnGenerateRecall.disabled = false;
                            btnGenerateRecall.textContent = 'Generate New Dietary Recall QR';
                            return;
                        }
                        btnGenerateRecall.disabled = false;
                        btnGenerateRecall.textContent = 'Generate New Dietary Recall QR';
                        var qrBox = document.getElementById('recallQrBox');
                        if (qrBox) qrBox.classList.remove('hidden');
                        var linkInput = document.getElementById('recallLinkInput');
                        if (linkInput) linkInput.value = d.url;
                        var statusText = document.getElementById('recallStatusText');
                        if (statusText) {
                            statusText.textContent = 'Awaiting client submission…';
                            statusText.className = 'text-xs font-bold mt-2 text-amber-600';
                        }
                        renderQrCode(d.url);
                    })
                    .catch(function () {
                        alert('Network error.');
                        btnGenerateRecall.disabled = false;
                        btnGenerateRecall.textContent = 'Generate New Dietary Recall QR';
                    });
            });
        }

        // Handle "Show QR & Link" button clicks for individual recall rows
        document.querySelectorAll('.js-show-recall-qr').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var url = btn.getAttribute('data-url');
                var status = btn.getAttribute('data-status');
                var submittedAt = btn.getAttribute('data-submitted');

                var qrBox = document.getElementById('recallQrBox');
                if (qrBox) qrBox.classList.remove('hidden');

                var linkInput = document.getElementById('recallLinkInput');
                if (linkInput) linkInput.value = url;

                var statusText = document.getElementById('recallStatusText');
                if (statusText) {
                    if (status === 'Submitted') {
                        statusText.textContent = '✓ Form submitted by client' + (submittedAt ? (' on ' + submittedAt) : '');
                        statusText.className = 'text-xs font-bold mt-2 text-emerald-600';
                    } else if (status === 'Invalidated') {
                        statusText.textContent = 'Link invalidated';
                        statusText.className = 'text-xs font-bold mt-2 text-slate-500';
                    } else {
                        statusText.textContent = 'Awaiting client submission…';
                        statusText.className = 'text-xs font-bold mt-2 text-amber-600';
                    }
                }
                renderQrCode(url);
                qrBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        });
        var btnCopyRecallLink = document.getElementById('btnCopyRecallLink');
        if (btnCopyRecallLink) {
            btnCopyRecallLink.addEventListener('click', function () {
                var input = document.getElementById('recallLinkInput');
                if (!input || !input.value) return;
                input.select();
                document.execCommand('copy');
                btnCopyRecallLink.textContent = 'Copied!';
                setTimeout(function () { btnCopyRecallLink.textContent = 'Copy link'; }, 1500);
            });
        }

        // ---- Assessment form submit ----
        var form = document.getElementById('nutritionForm');
        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var payload = {};
                new FormData(form).forEach(function (value, key) {
                    if (key.indexOf('f_') === 0) {
                        payload[key.substring(2)] = value;
                    }
                });
                var fd = new FormData();
                fd.append('registration_id', form.registration_id.value);
                fd.append('appointment_id', form.appointment_id.value);
                fd.append('department_id', form.department_id.value);
                fd.append('edit_report_id', form.edit_report_id.value);
                fd.append('report_payload', JSON.stringify(payload));

                var btn = document.getElementById('btnSaveReport');
                var msg = document.getElementById('saveMsg');
                btn.disabled = true;
                btn.textContent = 'Saving…';
                fetch('save_nutrition_report.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        msg.classList.remove('hidden');
                        msg.textContent = d.message || (d.ok ? 'Saved.' : 'Error.');
                        msg.className = 'text-sm font-bold ' + (d.ok ? 'text-emerald-600' : 'text-rose-600');
                        if (d.ok) {
                            setTimeout(function () { window.location.href = d.redirect || 'specialist_dashboard.php#specialist'; }, 900);
                        } else {
                            btn.disabled = false;
                            btn.textContent = 'Save Report';
                        }
                    })
                    .catch(function () {
                        msg.classList.remove('hidden');
                        msg.textContent = 'Network error.';
                        msg.className = 'text-sm font-bold text-rose-600';
                        btn.disabled = false;
                        btn.textContent = 'Save Report';
                    });
            });
        }

        // ---- Open Print Preview Window ----
        window.openPrintPreview = function () {
            var regId = '<?php echo (int)$registration_id; ?>';
            var form = document.getElementById('nutritionForm');
            var viewReportId = form && form.edit_report_id ? form.edit_report_id.value : '<?php echo (int)($selected_report['id'] ?? $view_report_id ?? 0); ?>';
            var source = <?php echo json_encode($source, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

            var payload = {};
            if (form) {
                new FormData(form).forEach(function (value, key) {
                    if (key.indexOf('f_') === 0) {
                        payload[key.substring(2)] = value;
                    }
                });
            }

            // Create temporary hidden form to POST live data and open in a new tab
            var hiddenForm = document.createElement('form');
            hiddenForm.method = 'POST';
            hiddenForm.action = 'nutrition_print_preview.php';
            hiddenForm.target = '_blank';
            hiddenForm.style.display = 'none';

            var addField = function (n, v) {
                var inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = n;
                inp.value = v;
                hiddenForm.appendChild(inp);
            };

            addField('registration_id', regId);
            if (parseInt(viewReportId, 10) > 0) {
                addField('report_id', viewReportId);
            }
            addField('source', source || 'dashboard');
            if (Object.keys(payload).length > 0) {
                addField('preview_payload', JSON.stringify(payload));
            }

            document.body.appendChild(hiddenForm);
            hiddenForm.submit();
            setTimeout(function () {
                if (hiddenForm.parentNode) {
                    hiddenForm.parentNode.removeChild(hiddenForm);
                }
            }, 1000);
        };

        function updateHEIBadge(score) {
            var badge = document.getElementById('hei_rating_badge');
            if (!badge) return;
            score = parseInt(score, 10);
            if (isNaN(score)) {
                badge.className = 'px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider shrink-0 bg-slate-100 text-slate-600 border border-slate-300';
                badge.textContent = 'Auto / Dynamic';
            } else if (score > 80) {
                badge.className = 'px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider shrink-0 bg-emerald-100 text-emerald-800 border border-emerald-300';
                badge.textContent = 'Good / Optimal';
            } else if (score > 50) {
                badge.className = 'px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider shrink-0 bg-amber-100 text-amber-800 border border-amber-300';
                badge.textContent = 'Needs Improvement';
            } else {
                badge.className = 'px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider shrink-0 bg-rose-100 text-rose-800 border border-rose-300';
                badge.textContent = 'Needs Attention';
            }
        }

        function syncHEISlider(val) {
            var range = document.getElementById('f_hei_score_range');
            if (range && val !== '') {
                range.value = Math.max(0, Math.min(100, parseInt(val, 10) || 0));
            }
            updateHEIBadge(val);
        }

        function syncHEINum(val) {
            var num = document.getElementById('f_hei_score_num');
            if (num) {
                num.value = val;
            }
            updateHEIBadge(val);
        }

        function autoCalculateHEIScore() {
            var form = document.getElementById('nutritionForm');
            if (!form) return;
            var score = 60;

            var getVal = function(name) {
                var el = form.elements['f_' + name];
                return el ? (el.value || '').toLowerCase() : '';
            };

            var diary = getVal('food_diary_notes');
            var meal = getVal('meal_pattern');
            if (diary && diary !== '—' && diary !== 'na') score += 8;
            if (meal && meal !== '—' && meal !== 'na') score += 6;

            var hyd = getVal('hydration_habits');
            if (hyd.indexOf('l/day') !== -1 || hyd.indexOf('litre') !== -1 || hyd.indexOf('adequate') !== -1 || hyd.indexOf('good') !== -1) {
                score += 8;
            } else if (hyd && hyd !== '—' && hyd !== 'na') {
                score += 4;
            }

            var prot = getVal('b12_protein');
            if (prot.indexOf('adequate') !== -1 || prot.indexOf('high') !== -1 || prot.indexOf('good') !== -1) {
                score += 8;
            } else if (prot && prot !== '—' && prot !== 'na') {
                score += 4;
            }

            var iron = getVal('iron_status');
            if (iron.indexOf('low') !== -1 || iron.indexOf('deficient') !== -1 || iron.indexOf('borderline') !== -1 || iron.indexOf('anaemia') !== -1) {
                score -= 8;
            } else if (iron.indexOf('normal') !== -1 || iron.indexOf('adequate') !== -1) {
                score += 4;
            }

            var calc = getVal('calcium_vitamin_d');
            if (calc.indexOf('low') !== -1 || calc.indexOf('deficient') !== -1 || calc.indexOf('pain') !== -1 || calc.indexOf('fracture') !== -1) {
                score -= 6;
            } else if (calc.indexOf('normal') !== -1 || calc.indexOf('adequate') !== -1) {
                score += 4;
            }

            score = Math.max(20, Math.min(98, score));

            var num = document.getElementById('f_hei_score_num');
            var range = document.getElementById('f_hei_score_range');
            if (num) num.value = score;
            if (range) range.value = score;
            updateHEIBadge(score);

            if (typeof showToast === 'function') {
                showToast('Calculated HEI Score: ' + score + '/100 based on clinical findings', 'success');
            }
        }

        // Initialize badge on DOM ready
        document.addEventListener('DOMContentLoaded', function () {
            var num = document.getElementById('f_hei_score_num');
            if (num && num.value) {
                updateHEIBadge(num.value);
            }
        });
    </script>

    <!-- Modal: Request Edit Access -->
    <?php if ($view_report_id > 0 && ($show_request_edit_access || $pending_edit_request)): ?>
    <div id="modalRequestEdit" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm no-print" aria-modal="true" role="dialog">
        <div class="relative w-full max-w-lg bg-white rounded-3xl shadow-2xl border border-slate-200 p-6 md:p-8 transform transition-all animate-fly-in">
            <div class="flex items-center justify-between pb-4 mb-4 border-b border-slate-100">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center text-xl shadow-xs">
                        🔒
                    </div>
                    <div>
                        <h3 class="text-lg font-black text-slate-900 tracking-tight">Request Edit Access</h3>
                        <p class="text-xs text-slate-500 font-medium">Nutrition Report #<?php echo (int)$view_report_id; ?> · Athlete: <?php echo htmlspecialchars($athlete_name); ?></p>
                    </div>
                </div>
                <button type="button" id="reqCloseX" class="p-2 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 text-lg transition cursor-pointer" title="Close">✕</button>
            </div>
            
            <form id="formRequestEdit" class="space-y-4">
                <div>
                    <label for="reqSubject" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Subject <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="reqSubject" maxlength="255" required class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-sm focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none font-semibold text-slate-800 transition" value="Request edit access for Nutrition Report #<?php echo (int)$view_report_id; ?>">
                </div>
                <div>
                    <label for="reqDescription" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Reason for request <span class="text-red-500">*</span>
                    </label>
                    <textarea id="reqDescription" rows="4" required class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-sm focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none text-slate-800 transition placeholder-slate-400" placeholder="Please describe why this report needs editing and what changes or additions will be made..."></textarea>
                    <p class="text-[11px] text-slate-400 mt-1">IT will review this request and grant one-time edit access.</p>
                </div>
                
                <div id="reqErr" class="hidden p-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-xs font-bold"></div>
                <div id="reqSuccess" class="hidden p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold"></div>

                <div class="pt-3 flex items-center justify-end gap-3 border-t border-slate-100">
                    <button type="button" id="reqCancel" class="px-5 py-2.5 rounded-xl border border-slate-200 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" id="reqSubmit" class="px-6 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-black uppercase tracking-wider shadow-lg shadow-amber-600/25 transition flex items-center gap-2 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        <span>Submit Request</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script>
        // Sidebar Toggle (Desktop & Mobile Drawer)
        (function() {
            var btnToggle = document.getElementById('btnToggleSidebar');
            var btnClose = document.getElementById('btnCloseSidebar');
            var sidebar = document.getElementById('previousReportsSidebar');
            if (btnToggle && sidebar) {
                btnToggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    if (window.innerWidth < 1024) {
                        sidebar.classList.toggle('mobile-open');
                    } else {
                        // Desktop toggle: smoothly hide or re-trigger fly-in
                        var card = sidebar.querySelector('.nutrition-sidebar-card');
                        if (sidebar.classList.contains('lg:hidden')) {
                            sidebar.classList.remove('lg:hidden');
                            if (card) {
                                card.classList.remove('animate-fly-in');
                                void card.offsetWidth;
                                card.classList.add('animate-fly-in');
                            }
                        } else {
                            sidebar.classList.add('lg:hidden');
                        }
                    }
                });
            }
            if (btnClose && sidebar) {
                btnClose.addEventListener('click', function() {
                    sidebar.classList.remove('mobile-open');
                });
            }
            if (sidebar) {
                sidebar.addEventListener('click', function(e) {
                    if (e.target === sidebar) {
                        sidebar.classList.remove('mobile-open');
                    }
                });
            }
        })();

        // Request Edit Access Modal Logic
        (function() {
            var modal = document.getElementById('modalRequestEdit');
            var form = document.getElementById('formRequestEdit');
            var btnOpen = document.getElementById('btnRequestEditAccess');
            var triggers = document.querySelectorAll('.btnRequestEditAccessTrigger');
            var btnCancel = document.getElementById('reqCancel');
            var btnCloseX = document.getElementById('reqCloseX');
            var submitBtn = document.getElementById('reqSubmit');
            var errBox = document.getElementById('reqErr');
            var successBox = document.getElementById('reqSuccess');
            var reportId = <?php echo (int)$view_report_id; ?>;

            function openModal() {
                if (!modal) return;
                if (errBox) { errBox.textContent = ''; errBox.classList.add('hidden'); }
                if (successBox) { successBox.textContent = ''; successBox.classList.add('hidden'); }
                modal.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
                var desc = document.getElementById('reqDescription');
                if (desc) setTimeout(function() { desc.focus(); }, 100);
            }

            function closeModal() {
                if (!modal) return;
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            }

            if (btnOpen) btnOpen.addEventListener('click', openModal);
            triggers.forEach(function(el) { el.addEventListener('click', openModal); });
            if (btnCancel) btnCancel.addEventListener('click', closeModal);
            if (btnCloseX) btnCloseX.addEventListener('click', closeModal);
            if (modal) {
                modal.addEventListener('click', function(e) {
                    if (e.target === modal) closeModal();
                });
            }

            if (form) {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    var subj = (document.getElementById('reqSubject').value || '').trim();
                    var desc = (document.getElementById('reqDescription').value || '').trim();

                    if (!subj) {
                        if (errBox) { errBox.textContent = 'Please enter a subject.'; errBox.classList.remove('hidden'); }
                        return;
                    }
                    if (!desc) {
                        if (errBox) { errBox.textContent = 'Please provide a reason for the edit request.'; errBox.classList.remove('hidden'); }
                        return;
                    }

                    if (errBox) errBox.classList.add('hidden');
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        submitBtn.innerHTML = '<span>⏳</span> Submitting request…';
                    }

                    var fd = new FormData();
                    fd.append('context_type', 'nutrition_report');
                    fd.append('context_id', String(reportId));
                    fd.append('subject', subj);
                    fd.append('description', desc);

                    fetch('api_report_edit_request.php', {
                        method: 'POST',
                        body: fd,
                        credentials: 'same-origin'
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d && d.ok) {
                            if (successBox) {
                                successBox.textContent = '✓ Request submitted successfully! Reloading…';
                                successBox.classList.remove('hidden');
                            }
                            setTimeout(function() {
                                window.location.reload();
                            }, 1000);
                        } else {
                            throw new Error(d.message || 'Failed to submit request.');
                        }
                    })
                    .catch(function(err) {
                        if (errBox) {
                            errBox.textContent = err.message || 'Failed to submit request. Please try again.';
                            errBox.classList.remove('hidden');
                        }
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg> <span>Submit Request</span>';
                        }
                    });
                });
            }
        })();
    </script>
</body>
</html>

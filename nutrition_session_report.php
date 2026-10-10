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
$hq = $conn->prepare("SELECT id, specialist_id, department_id, appointment_id, report_payload, created_at, specialist_free_edit_used FROM nutrition_session_reports WHERE athlete_id = ? ORDER BY created_at DESC");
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
                'created_at' => (string)$row['created_at'],
                'payload' => $p ?: [],
                'specialist_free_edit_used' => (int)($row['specialist_free_edit_used'] ?? 0),
            ];
        }
        $history[] = [
            'id' => (int)$row['id'],
            'created_at' => (string)$row['created_at'],
            'date_of_assessment' => (string)($p['date_of_assessment'] ?? ''),
        ];
    }
    $hq->close();
}

$is_edit_mode = $view_report_id > 0 && $selected_report !== null;
$can_edit = true;
if ($is_edit_mode) {
    $has_grant = report_edit_has_active_grant($conn, $user_id, 'nutrition_report', $view_report_id);
    $free_used = (int)($selected_report['specialist_free_edit_used'] ?? 0);
    $can_edit = $has_grant || $free_used === 0;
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
                color-adjust: exact !important;
            }
            .no-print, nav, header, footer {
                display: none !important;
            }
            .print-only {
                display: block !important;
            }
            .max-w-5xl {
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
    <div class="max-w-5xl mx-auto p-4 md:p-8">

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
            <div class="flex items-center gap-2">
                <button type="button" onclick="window.print()" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-sm transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                    Print Report
                </button>
                <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50">&larr; Back</a>
            </div>
        </div>

        <?php if (!empty($history)): ?>
        <div class="section-card no-print">
            <p class="section-title">Previous Nutrition Reports</p>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($history as $h): ?>
                    <a href="nutrition_session_report.php?registration_id=<?php echo $registration_id; ?>&view_report_id=<?php echo $h['id']; ?>&source=<?php echo htmlspecialchars($source); ?>"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold border <?php echo $view_report_id === $h['id'] ? 'bg-blue-600 text-white border-blue-600' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'; ?>">
                        <?php echo htmlspecialchars($h['created_at']); ?><?php echo $h['date_of_assessment'] !== '' ? ' · ' . htmlspecialchars($h['date_of_assessment']) : ''; ?>
                    </a>
                <?php endforeach; ?>
                <a href="nutrition_session_report.php?registration_id=<?php echo $registration_id; ?>&source=<?php echo htmlspecialchars($source); ?>"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold border <?php echo !$is_edit_mode ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'; ?>">+ New Report</a>
            </div>
        </div>
        <?php endif; ?>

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
                        <?php endforeach; ?>
                    </div>

                    <?php if ($section['title'] === 'Section C — Medical & Training History'): ?>
                        </div>
                        <div class="section-card">
                            <p class="section-title">Section D — Anthropometry (ISAK Protocol, Percentile-Referenced)</p>
                            <div class="overflow-x-auto custom-scrollbar">
                                <table class="w-full text-left text-sm min-w-[500px]">
                                    <thead>
                                        <tr class="bg-slate-50 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                            <th class="p-2">Measurement</th>
                                            <th class="p-2">Value</th>
                                            <th class="p-2">Units</th>
                                            <th class="p-2">Percentile / Z-score (WHO/IAP)</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php foreach ($ANTHRO_ROWS as $row): ?>
                                            <?php 
                                            [$rkey, $rlabel, $unit] = $row;
                                            $av = nv($existing_payload, 'anthro_' . $rkey . '_value');
                                            $ap = nv($existing_payload, 'anthro_' . $rkey . '_percentile');
                                            ?>
                                            <tr>
                                                <td class="p-2 font-bold text-[#0a192f]"><?php echo htmlspecialchars($rlabel); ?></td>
                                                <td class="p-2">
                                                    <span class="no-print"><input type="text" name="f_anthro_<?php echo $rkey; ?>_value" value="<?php echo $av; ?>" class="field-input min-w-[70px]" <?php echo $readonly ? 'readonly' : ''; ?>></span>
                                                    <span class="hidden print:inline font-bold text-[#0a192f]"><?php echo $av !== '' ? htmlspecialchars($av) : '—'; ?></span>
                                                </td>
                                                <td class="p-2 text-slate-500 font-semibold"><?php echo htmlspecialchars($unit); ?></td>
                                                <td class="p-2">
                                                    <span class="no-print"><input type="text" name="f_anthro_<?php echo $rkey; ?>_percentile" value="<?php echo $ap; ?>" class="field-input min-w-[100px]" <?php echo $readonly ? 'readonly' : ''; ?> me-2"></span>
                                                    <span class="hidden print:inline font-semibold text-slate-700"><?php echo $ap !== '' ? htmlspecialchars($ap) : '—'; ?></span>
                                                </td>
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
                <button type="button" onclick="window.print()" class="w-full sm:w-auto px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-sm font-black uppercase tracking-widest text-center justify-center flex items-center justify-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                    Print Report
                </button>
                <span id="saveMsg" class="hidden text-sm font-bold text-center sm:text-left"></span>
            </div>
            <?php if ($readonly): ?>
            <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-xs font-bold text-amber-700 mt-3 no-print">This report is locked for editing. Request edit access from IT to make further changes.</div>
            <?php endif; ?>
        </form>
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
    </script>
</body>
</html>

<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
require_once __DIR__ . '/includes/report_branding.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header('Location: login.html');
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$registration_id = (int) ($_GET['registration_id'] ?? 0);
$appointment_id = (int) ($_GET['appointment_id'] ?? 0);
$requested_department_id = (int) ($_GET['department_id'] ?? 0);
$source = trim((string) ($_GET['source'] ?? 'dashboard'));
$snc_report_branding = report_branding_load();

if ($registration_id <= 0) {
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
dept_session_backfill_existing_departments($conn);

// Ensure snc_session_reports table has all required columns
$snc_tbl_ok = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
if ($snc_tbl_ok && $snc_tbl_ok->num_rows > 0) {
    // Add missing columns if they don't exist
    $required_cols = [
        'training_type' => "VARCHAR(50) NULL COMMENT 'Strength, Power, Agility, Speed, Endurance, Recovery'",
        'duration_mins' => "INT NULL COMMENT 'Duration in minutes'",
        'session_rpe' => "INT NULL COMMENT 'Session RPE (1-10)'",
        'intensity' => "VARCHAR(80) NULL COMMENT 'Low / Moderate / High'",
        'fatigue_level' => "INT NULL COMMENT 'Fatigue level (1-10)'",
        'coach_notes' => "TEXT NULL COMMENT 'Coach notes and observations'",
        'performance_metrics' => "JSON NULL COMMENT 'Stores performance data and metrics'",
        'report_payload' => "LONGTEXT NULL COMMENT 'Full report snapshot as JSON'"
    ];

    foreach ($required_cols as $col_name => $col_def) {
        $col_check = $conn->query("SHOW COLUMNS FROM snc_session_reports LIKE '$col_name'");
        if (!$col_check || $col_check->num_rows === 0) {
            @$conn->query("ALTER TABLE snc_session_reports ADD COLUMN $col_name $col_def");
        }
    }
}

$specialist = null;
$st = $conn->prepare("
    SELECT s.staff_id, s.full_name, COALESCE(d.name, s.department, '') AS dept_name
    FROM staff s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.id = ? AND u.role IN ('Specialist','Centre Head')
    LIMIT 1
");
$st->bind_param('i', $user_id);
$st->execute();
$specialist = $st->get_result()->fetch_assoc();
$st->close();

if (!$specialist) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$staff_id = (int) ($specialist['staff_id'] ?? 0);
$specialist_name = (string) ($specialist['full_name'] ?? 'Specialist');
$dept_name = strtolower(trim((string) ($specialist['dept_name'] ?? '')));
$is_snc_profile = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('snc', (string) ($mapped_department['name'] ?? ''))) {
        $is_snc_profile = true;
        break;
    }
}
$is_snc_profile = $is_snc_profile || dept_session_kind_matches_name('snc', $dept_name);

$athlete = null;
$cand = $conn->prepare("SELECT * FROM registrations WHERE id = ? LIMIT 1");
if ($cand) {
    $cand->bind_param("i", $registration_id);
    $cand->execute();
    $athlete = $cand->get_result()->fetch_assoc() ?: null;
    $cand->close();
}
if (!$athlete) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

// Session-based authorization (never depend on current registrations.allotted_staff_id / department):
// Prefer appointment_id; otherwise attempt to locate a matching appointment/allocation for this specialist.
if ($requested_department_id <= 0) {
    [$snc_dept_id] = dept_session_department_by_kind($conn, 'snc');
    $requested_department_id = (int)$snc_dept_id;
}

$session_department_id = 0;
$session_department_name = '';
$ok_session = false;

if ($appointment_id > 0) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'snc');
} else {
    $try_appt_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
    if ($try_appt_id > 0) {
        $appointment_id = (int)$try_appt_id;
        [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'snc');
    }
    if (!$ok_session) {
        [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_allocation_history_kind($conn, $registration_id, $staff_id, 'snc', $requested_department_id);
    }
}
if (!$ok_session) {
    [$ok_history, $history_dept_id, $history_dept_name] = dept_session_authorize_history_kind($conn, $registration_id, $staff_id, 'snc', $requested_department_id);
    if ($ok_history) {
        $ok_session = true;
        $session_department_id = (int)$history_dept_id;
        $session_department_name = (string)$history_dept_name;
    }
}
$is_snc_session = $session_department_name !== '' && dept_session_kind_matches_name('snc', $session_department_name);
if (!$is_snc_profile && !$is_snc_session) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied: SnC session report is only available for Strength & Conditioning specialists.';
    exit;
}
if (!$ok_session || ($session_department_id > 0 && !$is_snc_session)) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied: this session is not assigned under Strength & Conditioning.';
    exit;
}

if (!function_exists('snc_repair_pick_assoc')) {
    function snc_repair_pick_assoc(array $source, array $keys): string
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $source)) {
                return trim((string) $source[$key]);
            }
        }

        $normalized = [];
        foreach ($source as $source_key => $source_value) {
            $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', (string) $source_key));
            $normalized[$nk] = $source_value;
        }

        foreach ($keys as $key) {
            $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', $key));
            if (array_key_exists($nk, $normalized)) {
                return trim((string) $normalized[$nk]);
            }
        }

        return '';
    }
}

if (!function_exists('snc_repair_pick_row_value')) {
    function snc_repair_pick_row_value(array $row, array $keys)
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row)) {
                $value = $row[$key];
                if (is_string($value)) {
                    $value = trim($value);
                }
                if ($value !== '' && $value !== null) {
                    return $value;
                }
            }
        }

        $normalized = [];
        foreach ($row as $source_key => $source_value) {
            $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', (string) $source_key));
            if ($nk !== '') {
                $normalized[$nk] = $source_value;
            }
        }

        foreach ($keys as $key) {
            $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', $key));
            if (!array_key_exists($nk, $normalized)) {
                continue;
            }
            $value = $normalized[$nk];
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($value !== '' && $value !== null) {
                return $value;
            }
        }

        return null;
    }
}

if (!function_exists('snc_repair_decode_json_variants')) {
    function snc_repair_decode_json_variants($raw)
    {
        if (!is_string($raw)) {
            return is_array($raw) ? $raw : null;
        }

        $base = trim($raw);
        if ($base === '') {
            return null;
        }

        $candidates = [$base];
        $candidates[] = ltrim($base, "'\xEF\xBB\xBF");
        $candidates[] = stripslashes($base);
        $candidates[] = str_replace('""', '"', $base);

        if (strlen($base) >= 2 && $base[0] === '"' && substr($base, -1) === '"') {
            $unquoted = substr($base, 1, -1);
            $unquoted = str_replace(['\\"', '""'], ['"', '"'], $unquoted);
            $candidates[] = $unquoted;
            $candidates[] = stripslashes($unquoted);
        }

        foreach ($candidates as $candidate) {
            $decoded = json_decode((string) $candidate, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                continue;
            }
            if (is_string($decoded)) {
                $decoded2 = json_decode($decoded, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return $decoded2;
                }
            }
            return $decoded;
        }

        return null;
    }
}

if (!function_exists('snc_repair_normalize_exercises')) {
    function snc_repair_normalize_exercises($raw): array
    {
        $decoded = snc_repair_decode_json_variants($raw);
        if ($decoded === null) {
            return [];
        }
        if (is_array($decoded) && isset($decoded['exercises']) && is_array($decoded['exercises'])) {
            $decoded = $decoded['exercises'];
        }
        if (!is_array($decoded)) {
            return [];
        }
        if (array_keys($decoded) !== range(0, count($decoded) - 1)) {
            $decoded = [$decoded];
        }

        $rows = [];
        foreach ($decoded as $item) {
            if (is_string($item)) {
                $item = snc_repair_decode_json_variants($item);
            }
            if (!is_array($item)) {
                continue;
            }
            $name = snc_repair_pick_assoc($item, ['exercise_name', 'exerciseName', 'name', 'exercise']);
            if ($name === '') {
                continue;
            }
            $rows[] = [
                'exercise_name' => $name,
                'sets' => snc_repair_pick_assoc($item, ['sets', 'set', 'set_count']),
                'reps' => snc_repair_pick_assoc($item, ['reps', 'rep', 'repetitions']),
                'load' => snc_repair_pick_assoc($item, ['load', 'load_kg', 'loadKg', 'weight', 'weight_kg']),
                'rest' => snc_repair_pick_assoc($item, ['rest', 'rest_sec', 'restSec', 'rest_seconds']),
                'time' => snc_repair_pick_assoc($item, ['time', 'time_seconds', 'time_sec']),
                'distance' => snc_repair_pick_assoc($item, ['distance', 'distance_m', 'distance_meters'])
            ];
        }

        return $rows;
    }
}

if (!function_exists('snc_repair_existing_imported_logs')) {
    function snc_repair_existing_imported_logs(mysqli $conn, int $athlete_id, int $specialist_id): void
    {
        $q = $conn->prepare("\n            SELECT id, exercise_log, report_payload, performance_metrics\n            FROM snc_session_reports\n            WHERE athlete_id = ? AND specialist_id = ?\n        ");
        if (!$q) {
            return;
        }
        $q->bind_param('ii', $athlete_id, $specialist_id);
        $q->execute();
        $res = $q->get_result();

        $up = $conn->prepare('UPDATE snc_session_reports SET exercise_log = ?, performance_metrics = ? WHERE id = ?');
        if (!$up) {
            $q->close();
            return;
        }

        while ($res && ($row = $res->fetch_assoc())) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }

            $existing_raw = (string) ($row['exercise_log'] ?? '');
            $existing_norm = snc_repair_normalize_exercises($existing_raw);
            $source_norm = $existing_norm;

            if (empty($source_norm)) {
                $payload = snc_repair_decode_json_variants((string) ($row['report_payload'] ?? ''));
                if (is_array($payload)) {
                    $payload_ex = snc_repair_pick_row_value($payload, ['exercise_log', 'exercise log', 'exercises', 'Exercises', 'exerciseData', 'ExerciseData']);
                    $source_norm = snc_repair_normalize_exercises($payload_ex);
                }
            }

            if (empty($source_norm)) {
                continue;
            }

            $source_json = json_encode($source_norm, JSON_UNESCAPED_UNICODE);
            $perf_json = json_encode(['exercises' => $source_norm], JSON_UNESCAPED_UNICODE);

            $needs_update = false;
            if (trim($existing_raw) === '' || trim($existing_raw) === '[]') {
                $needs_update = true;
            }
            if (strpos($existing_raw, 'exerciseName') !== false || strpos($existing_raw, 'loadKg') !== false || strpos($existing_raw, 'restSec') !== false) {
                $needs_update = true;
            }
            if (empty($row['performance_metrics'])) {
                $needs_update = true;
            }

            if ($needs_update) {
                $up->bind_param('ssi', $source_json, $perf_json, $id);
                $up->execute();
            }
        }

        $up->close();
        $q->close();
    }
}

$snc_tbl_for_repair = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
if ($snc_tbl_for_repair && $snc_tbl_for_repair->num_rows > 0) {
    snc_repair_existing_imported_logs($conn, $registration_id, $staff_id);
}

$snc_history = [];
$snc_tbl = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
if ($snc_tbl && $snc_tbl->num_rows > 0) {
    // Every specialist authorized to view this athlete's S&C session sees the athlete's FULL S&C
    // report history across every specialist, not just their own — so whoever picks up this athlete
    // next knows what training/treatment has already been done (treatment-continuity, not per-owner scoping).
    $snc_history_sql = "
        SELECT id, report_date, training_type, session_rpe,
               COALESCE(duration_mins, ROUND(total_duration_hours * 60)) AS duration_mins,
               session_load, sleep_quality, stress_level AS fatigue_level, muscle_soreness,
               created_at, skill_training_data, sc_training_data, exercise_log, performance_metrics
        FROM snc_session_reports
        WHERE athlete_id = ?
        ORDER BY created_at DESC
    ";
    $hr = $conn->prepare($snc_history_sql);
    if ($hr) {
        $hr->bind_param('i', $registration_id);
        $hr->execute();
        $hres = $hr->get_result();
        while ($hres && ($hrow = $hres->fetch_assoc())) {
            $hrow['training_type'] = trim((string) ($hrow['training_type'] ?? ''));
            if ($hrow['training_type'] === '') {
                $hrow['training_type'] = 'S&C Session';
            }
            $hrow['session_rpe'] = (int) ($hrow['session_rpe'] ?? 0);
            $decodedPerf = [];
            if (!empty($hrow['performance_metrics'])) {
                $decodedPerf = json_decode((string) $hrow['performance_metrics'], true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedPerf)) {
                    $decodedPerf = [];
                }
            }
            if (empty($decodedPerf['exercises']) && !empty($hrow['exercise_log'])) {
                $decodedLog = json_decode((string) $hrow['exercise_log'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decodedLog)) {
                    $decodedPerf['exercises'] = array_map(function ($ex) {
                        return ['exercise_name' => (string) ($ex['exercise_name'] ?? $ex['name'] ?? 'Exercise')];
                    }, $decodedLog);
                }
            }
            $hrow['performance_metrics'] = $decodedPerf;
            $snc_history[] = $hrow;
        }
        $hr->close();
    }
}

// Read-only awareness view: what has this athlete had done in OTHER departments too,
// so any specialist (not just S&C, not just the HOD) can see the bigger treatment picture.
$snc_other_dept_history = dept_session_cross_department_report_history($conn, $registration_id);
unset($snc_other_dept_history['snc']); // S&C already has its own full-detail tab above

$conn->close();

// Progress Analytics' default "From Date" is normally "1 month ago" — but if this athlete's most
// recent session predates that entirely (e.g. they haven't trained in 6+ weeks), that default window
// contains zero of their real history and the charts render blank on first load even though data
// exists. Anchor the default window to their actual most recent session instead, so there's always
// something to see without the specialist having to already know to widen the date filter.
$analytics_default_from = date('Y-m-d', strtotime('-1 month'));
if (!empty($snc_history)) {
    $latest_snc_entry = $snc_history[0];
    $latest_snc_date = !empty($latest_snc_entry['report_date']) ? (string) $latest_snc_entry['report_date'] : substr((string) ($latest_snc_entry['created_at'] ?? ''), 0, 10);
    if ($latest_snc_date !== '' && $latest_snc_date < $analytics_default_from) {
        $analytics_default_from = date('Y-m-d', strtotime($latest_snc_date . ' -1 month'));
    }
}

if ($source === 'scheduler') {
    $back_url = 'specialist_scheduler.php';
} elseif (in_array($source, ['reports', 'specialist_reports', 'report'], true) || strpos($_SERVER['HTTP_REFERER'] ?? '', 'specialist_reports.php') !== false) {
    $back_url = 'specialist_reports.php';
} else {
    $back_url = 'specialist_dashboard.php#specialist';
}
$snc_athlete_prefill = $athlete;
$snc_specialist_name = $specialist_name;
$snc_assessment_readonly = false;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Strength &amp; Conditioning Session Report</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <style>
        .dept-history-tab {
            background-color: #f1f5f9;
            color: #64748b;
            border: 1px solid transparent;
        }

        .dept-history-tab.active-dept-tab {
            background-color: #e0f2fe;
            color: #0369a1;
            border-color: #bae6fd;
        }

        .card-base {
            border-radius: 0.75rem;
            border: 1px solid #e2e8f0;
            background-color: #fff;
            padding: 1.5rem;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            position: relative;
            transition: all 0.3s;
        }

        .card-title {
            margin-bottom: 1rem;
            font-size: 1.125rem;
            font-weight: 600;
            color: #0f172a;
            border-bottom: 2px solid #f1f5f9;
            padding-bottom: 0.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .input-base {
            margin-top: 0.25rem;
            display: block;
            width: 100%;
            border-radius: 0.375rem;
            border: 1px solid #cbd5e1;
            padding: 0.5rem 0.75rem;
            font-size: 0.875rem;
            color: #0f172a;
            outline: none;
            transition: all 0.2s;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }

        .input-base:focus {
            border-color: #0ea5e9;
            box-shadow: 0 0 0 1px #0ea5e9;
        }

        .input-base:disabled {
            background-color: #f8fafc;
            color: #64748b;
        }

        .select-base {
            background-color: #fff;
            cursor: pointer;
        }

        .textarea-base {
            resize: vertical;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border-radius: 0.375rem;
            background-color: #0284c7;
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #fff;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            transition: background-color 0.2s;
            border: none;
            cursor: pointer;
        }

        .btn-primary:hover {
            background-color: #0369a1;
        }

        .btn-primary:focus {
            outline: none;
            box-shadow: 0 0 0 2px #0ea5e9, 0 0 0 4px #fff;
        }

        .btn-primary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .btn-secondary {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border-radius: 0.375rem;
            border: 1px solid #cbd5e1;
            background-color: #fff;
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: #334155;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            transition: background-color 0.2s;
            cursor: pointer;
        }

        .btn-secondary:hover {
            background-color: #f8fafc;
        }

        .btn-secondary:focus {
            outline: none;
            box-shadow: 0 0 0 2px #0ea5e9, 0 0 0 4px #fff;
        }

        .btn-remove {
            color: #94a3b8;
            padding: 0.25rem;
            border-radius: 0.375rem;
            transition: all 0.2s;
            border: none;
            background: transparent;
            cursor: pointer;
        }

        .btn-remove:hover {
            color: #ef4444;
            background-color: #fef2f2;
        }

        .form-label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            color: #334155;
            margin-bottom: 0.25rem;
        }

        @keyframes fade-in {
            from {
                opacity: 0;
                transform: translateY(5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .animate-fade-in {
            animation: fade-in 0.3s ease-out forwards;
        }

        .report-document {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .report-page {
            position: relative;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            min-height: 1100px;
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        }

        .report-watermark {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 78px;
            font-weight: 900;
            letter-spacing: 0.08em;
            color: rgba(2, 132, 199, 0.08);
            transform: rotate(-28deg);
            white-space: pre-line;
            text-align: center;
            user-select: none;
            pointer-events: none;
            z-index: 0;
        }

        .report-brand-logo {
            max-height: 54px;
            max-width: 150px;
            object-fit: contain;
            border-radius: 0.25rem;
        }

        .report-brand-text {
            font-size: 12px;
            line-height: 1.4;
            color: #0f172a;
            white-space: pre-line;
        }

        .report-brand-footer-text {
            white-space: pre-line;
            font-size: 11px;
            line-height: 1.35;
        }

        .report-page-header,
        .report-page-footer {
            position: absolute;
            left: 36px;
            right: 36px;
            z-index: 2;
        }

        .report-page-header {
            top: 28px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 10px;
        }

        .report-page-footer {
            bottom: 18px;
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            font-size: 11px;
            color: #64748b;
        }

        .report-page-content {
            position: relative;
            z-index: 1;
            padding: 110px 36px 72px 36px;
        }

        @media print {
            body * {
                visibility: hidden;
            }

            #modalSncFullReport,
            #modalSncFullReport * {
                visibility: visible;
            }

            #modalSncFullReport {
                position: static !important;
                inset: auto !important;
                background: #fff !important;
                padding: 0 !important;
                display: block !important;
            }

            #modalSncFullReport>div {
                width: 100% !important;
                max-width: none !important;
                height: auto !important;
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }

            #sncReportBuffer {
                padding: 0 !important;
                overflow: visible !important;
                background: #fff !important;
            }

            .no-print {
                display: none !important;
            }

            .report-document {
                gap: 0 !important;
            }

            .report-page {
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                min-height: auto !important;
                page-break-after: always;
            }

            .report-page:last-child {
                page-break-after: auto;
            }
        }
    </style>
</head>

<body class="bg-slate-50 antialiased text-slate-900 min-h-screen">
    <div class="min-h-svh px-4 md:px-6 py-8">
        <div class="mx-auto max-w-none space-y-6">
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                <div class="w-full sm:w-auto">
                    <h1 class="text-xl md:text-2xl font-bold text-slate-900 tracking-tight">S&C Session Report</h1>
                    <p class="text-[10px] md:text-sm text-slate-500 mt-1">Full assessment, summary, and recovery
                        monitoring.</p>
                </div>
                <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>"
                    class="w-full sm:w-auto text-center btn-secondary justify-center">Back</a>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
                <div class="rounded-xl border border-slate-200 bg-white p-2.5 shadow-sm">
                    <p class="text-[10px] text-slate-500">Athlete</p>
                    <p class="text-xs md:text-sm font-bold text-slate-900 truncate">
                        <?php echo htmlspecialchars((string) $athlete['full_name']); ?>
                    </p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-2.5 shadow-sm">
                    <p class="text-[10px] text-slate-500">Specialist</p>
                    <p class="text-xs md:text-sm font-bold text-slate-900 truncate">
                        <?php echo htmlspecialchars($specialist_name); ?>
                    </p>
                </div>
                <div class="hidden lg:block rounded-xl border border-slate-200 bg-white p-2.5 shadow-sm">
                    <p class="text-[10px] text-slate-500">Session slot</p>
                    <p class="text-xs md:text-sm font-bold text-slate-900">
                        <?php echo htmlspecialchars((string) ($athlete['appointment_date'] ?? '—')); ?>
                        <?php echo htmlspecialchars((string) ($athlete['appointment_time'] ?? '')); ?>
                    </p>
                </div>
            </div>

            <!-- Tabbed Navigation -->
            <div class="flex border-b border-slate-200">
                <button id="tab-data-entry"
                    class="snc-tab px-6 py-3 text-sm font-bold border-b-2 border-sky-600 text-sky-600 transition-all">DATA
                    ENTRY</button>
                <button id="tab-analytics"
                    class="snc-tab px-6 py-3 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 transition-all">PROGRESS
                    ANALYTICS</button>
            </div>

            <div class="flex flex-col lg:flex-row gap-6">
                <section id="snc-history-sidebar"
                    class="order-2 lg:order-1 w-full lg:w-80 lg:flex-shrink-0 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden transition-all duration-300">
                    <div class="p-4 border-b border-slate-100 flex justify-between items-center">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Reports history</h2>
                            <p class="text-xs text-slate-500 mt-1">View past reports below.</p>
                        </div>
                        <span id="snc-session-count"
                            class="bg-sky-100 text-sky-800 text-[10px] font-bold px-2 py-1 rounded-full whitespace-nowrap">
                            <?php echo count($snc_history); ?> Sessions
                        </span>
                    </div>
                    <?php if (!empty($snc_other_dept_history)): ?>
                        <div class="px-3 pt-3 flex flex-wrap gap-1.5 border-b border-slate-100 pb-3">
                            <button type="button" class="dept-history-tab active-dept-tab text-[10px] font-bold px-2.5 py-1 rounded-full transition-all"
                                data-dept-tab="snc">🏋️ S&amp;C</button>
                            <?php foreach ($snc_other_dept_history as $dept_key => $dept_bucket): ?>
                                <button type="button" class="dept-history-tab text-[10px] font-bold px-2.5 py-1 rounded-full transition-all"
                                    data-dept-tab="<?php echo htmlspecialchars($dept_key); ?>">
                                    <?php echo htmlspecialchars((string) ($dept_bucket['icon'] ?? '📄')); ?>
                                    <?php echo htmlspecialchars((string) ($dept_bucket['label'] ?? ucfirst($dept_key))); ?>
                                    <span class="opacity-70">(<?php echo count($dept_bucket['reports'] ?? []); ?>)</span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <p class="px-4 pt-2 text-[10px] text-slate-500">This athlete has also had sessions in other departments — shown here for treatment-continuity awareness only.</p>
                    <?php endif; ?>
                    <div class="p-4 space-y-3 max-h-[50vh] lg:max-h-[72vh] overflow-y-auto custom-scrollbar">
                        <div data-dept-panel="snc" class="dept-history-panel space-y-3">
                        <?php if (empty($snc_history)): ?>
                            <p class="text-xs text-slate-500">No previous reports.</p>
                        <?php else: ?>
                            <?php $snc_total_reports = count($snc_history); ?>
                            <?php foreach ($snc_history as $h_idx => $h): ?>
                                <article class="rounded-xl border border-slate-100 bg-slate-50 p-3"
                                    data-snc-history-id="<?php echo (int) $h['id']; ?>">
                                    <div class="flex items-center justify-between gap-2">
                                        <div>
                                            <p class="text-[10px] font-bold text-sky-700 uppercase">
                                                <?php echo htmlspecialchars((string) $h['training_type']); ?>
                                            </p>
                                            <p class="text-[10px] font-semibold text-slate-600 mt-0.5">
                                                Report #<?php echo (int) ($snc_total_reports - (int) $h_idx); ?>
                                            </p>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <p class="text-[10px] text-slate-500">
                                                <?php echo htmlspecialchars((string) (!empty($h['report_date']) ? $h['report_date'] : $h['created_at'])); ?>
                                            </p>
                                            <button type="button"
                                                class="btn-delete-snc-history text-slate-400 hover:text-red-500 transition-colors"
                                                data-id="<?php echo (int) $h['id']; ?>" title="Delete Report">
                                                <i class="fas fa-trash text-[10px]"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <p class="text-[10px] text-slate-600 mt-1">
                                        <?php echo (int) ($h['duration_mins'] ?? 0); ?>m · Load
                                        <?php echo (int) ($h['session_load'] ?? 0); ?> · RPE
                                        <?php echo (int) ($h['session_rpe'] ?? 0); ?>
                                    </p>
                                    <div class="mt-2">
                                        <a href="snc_report_view.php?report_id=<?php echo (int) $h['id']; ?>&amp;source=<?php echo urlencode($source); ?>"
                                            class="inline-flex items-center px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-[10px] font-semibold">View
                                            report</a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </div>
                        <?php foreach ($snc_other_dept_history as $dept_key => $dept_bucket): ?>
                            <div data-dept-panel="<?php echo htmlspecialchars($dept_key); ?>" class="dept-history-panel space-y-3 hidden">
                                <?php if (empty($dept_bucket['reports'])): ?>
                                    <p class="text-xs text-slate-500">No previous reports.</p>
                                <?php else: ?>
                                    <?php foreach ($dept_bucket['reports'] as $dr): ?>
                                        <article class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="text-[10px] font-bold text-slate-700 uppercase">
                                                    <?php echo htmlspecialchars((string) ($dept_bucket['label'] ?? ucfirst($dept_key))); ?>
                                                </p>
                                                <p class="text-[10px] text-slate-500">
                                                    <?php echo htmlspecialchars((string) ($dr['date'] ?? '')); ?>
                                                </p>
                                            </div>
                                            <p class="text-[10px] text-slate-600 mt-1">
                                                By <?php echo htmlspecialchars((string) ($dr['specialist_name'] ?: 'Specialist')); ?>
                                            </p>
                                            <p class="text-[10px] text-slate-600 mt-1">
                                                <?php echo htmlspecialchars((string) ($dr['summary'] ?? '')); ?>
                                            </p>
                                        </article>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section id="snc-workspace-main" class="order-1 lg:order-2 flex-1 min-w-0 transition-all duration-300">
                    <div id="data-entry-view" class="space-y-6">
                        <div class="flex items-center justify-between">
                            <h2 class="text-base font-bold text-slate-900">Current Session Details</h2>
                            <button type="button" id="btn-import-previous-snc"
                                class="btn-secondary text-sky-600 border-sky-200 hover:bg-sky-50 shadow-sm text-xs py-1.5"
                                title="Import data from Excel">
                                <i class="fas fa-file-excel mr-1"></i> Import Excel Data
                            </button>
                            <input type="file" id="snc-excel-import"
                                accept=".csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel"
                                class="hidden">
                        </div>
                        <div id="sncAlert" class="hidden mb-4 rounded-xl border px-4 py-3 text-sm"></div>
                        <form id="sncReportForm" class="space-y-6">
                            <input type="hidden" name="registration_id" value="<?php echo (int) $registration_id; ?>">
                            <input type="hidden" name="appointment_id" value="<?php echo (int) $appointment_id; ?>">
                            <input type="hidden" name="department_id" value="<?php echo (int) $session_department_id; ?>">
                            <?php include __DIR__ . '/includes/snc_assessment_form.inc.php'; ?>
                            <div class="flex flex-col sm:flex-row justify-end items-stretch sm:items-center gap-3 no-print pb-8 w-full">
                                <button id="saveBtn" type="submit" class="btn-primary bg-sky-600 hover:bg-sky-700 w-full sm:w-auto justify-center py-3 sm:py-2 px-4 text-sm font-semibold rounded-xl min-h-[44px]">
                                    <i class="fas fa-save text-xs"></i> Save Session Report
                                </button>
                                <button id="btnCompleteGenerate" type="button"
                                    class="btn-primary bg-emerald-600 hover:bg-emerald-700 w-full sm:w-auto justify-center py-3 sm:py-2 px-4 text-sm font-semibold rounded-xl min-h-[44px]">
                                    <i class="fas fa-file-contract text-xs"></i> Complete Treatment and Generate Report
                                </button>
                            </div>
                        </form>
                    </div>

                    <div id="analytics-view" class="hidden space-y-6 animate-fade-in">
                        <!-- Date Range Selection Header -->
                        <div
                            class="card-base bg-slate-50/50 border-sky-100 flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4 py-4 px-4 sm:px-6">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 flex-1">
                                <div class="text-left">
                                    <label class="form-label text-[10px] uppercase tracking-wider text-slate-500">From
                                        Date</label>
                                    <input type="date" id="analytics-from-date" class="input-base"
                                        value="<?php echo htmlspecialchars($analytics_default_from, ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="text-left">
                                    <label class="form-label text-[10px] uppercase tracking-wider text-slate-500">To
                                        Date</label>
                                    <input type="date" id="analytics-to-date" class="input-base"
                                        value="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <button id="btn-apply-filters"
                                    class="btn-primary self-stretch sm:self-end py-[10px] h-[40px] flex justify-center w-full sm:w-auto">
                                    <i class="fas fa-filter"></i> Apply Filter
                                </button>
                            </div>
                        </div>

                        <!-- Pure JS Powered Analytics -->
                        <div class="grid grid-cols-1 gap-6">
                            <div
                                class="bg-slate-900 rounded-2xl sm:rounded-3xl p-3.5 sm:p-6 shadow-2xl border border-slate-800 transition-all hover:scale-[1.005]">
                                <h2
                                    class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4 sm:mb-6 flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-sky-500 animate-pulse"></span>
                                    Longitudinal Workload Analysis (ACWR)
                                </h2>
                                <div class="h-[250px] sm:h-[350px] md:h-[400px]">
                                    <canvas id="chart-acwr"></canvas>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div
                                    class="bg-slate-900 rounded-2xl sm:rounded-3xl p-3.5 sm:p-6 shadow-2xl border border-slate-800 transition-all hover:scale-[1.005]">
                                    <h2
                                        class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4 sm:mb-6 flex items-center gap-2">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                        Strength Progression (1RM Trend)
                                    </h2>
                                    <div class="h-[220px] sm:h-[280px] md:h-[300px]">
                                        <canvas id="chart-performance"></canvas>
                                    </div>
                                </div>
                                <div
                                    class="bg-slate-900 rounded-2xl sm:rounded-3xl p-3.5 sm:p-6 shadow-2xl border border-slate-800 transition-all hover:scale-[1.005]">
                                    <h2
                                        class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4 sm:mb-6 flex items-center gap-2">
                                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                        Session Intensity (RPE Distribution)
                                    </h2>
                                    <div class="h-[220px] sm:h-[280px] md:h-[300px]">
                                        <canvas id="chart-rpe"></canvas>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="bg-slate-900 rounded-2xl sm:rounded-3xl p-3.5 sm:p-6 shadow-2xl border border-slate-800 transition-all hover:scale-[1.005]">
                                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 mb-4 sm:mb-6">
                                    <h2
                                        class="text-xs font-black text-slate-400 uppercase tracking-widest flex items-center gap-2">
                                        <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                                        Strength Progression (Load Trend)
                                    </h2>
                                    <div class="flex bg-slate-800 rounded-lg p-1">
                                        <button id="load-filter-weekly" class="px-3 py-1 text-[10px] font-bold rounded-md transition-all bg-sky-600 text-white">Weekly</button>
                                        <button id="load-filter-monthly" class="px-3 py-1 text-[10px] font-bold rounded-md transition-all text-slate-400 hover:text-slate-200">Monthly</button>
                                    </div>
                                </div>
                                <div class="h-[250px] sm:h-[350px] md:h-[400px]">
                                    <canvas id="chart-load-progression"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <!-- Report Preview Modal -->
    <div id="modalSncFullReport"
        class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
        <div
            class="bg-white border border-slate-200 rounded-2xl max-w-5xl w-full h-[90vh] flex flex-col shadow-xl animate-fade-in">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                <div>
                    <h3 class="text-xl font-black text-slate-900">Strength & Conditioning — Full Report Preview</h3>
                    <p class="text-xs text-slate-500 mt-1">Consolidated history and workload analytics for
                        <?php echo htmlspecialchars((string) $athlete['full_name']); ?>.
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <button id="printFullReport"
                        class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-sm font-bold text-white flex items-center gap-2 no-print">
                        <i class="fas fa-file-pdf"></i> Download PDF
                    </button>
                    <button id="closeFullReport" class="text-slate-400 hover:text-slate-600 p-2 no-print"><i
                            class="fas fa-times text-xl"></i></button>
                </div>
            </div>
            <div id="sncReportBuffer" class="p-8 overflow-y-auto flex-1 bg-slate-50/50">
                <!-- Data will be injected here -->
                <div class="flex items-center justify-center h-full">
                    <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-sky-600"></div>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/includes/snc_assessment_workspace_scripts.php'; ?>
    <script>
        (function () {
            // Full Report Generation Logic
            const modalFullReport = document.getElementById('modalSncFullReport');
            const btnCompleteGenerate = document.getElementById('btnCompleteGenerate');
            const closeFullReport = document.getElementById('closeFullReport');
            const reportBuffer = document.getElementById('sncReportBuffer');
            const printBtn = document.getElementById('printFullReport');
            const reportBranding = {
                logoUrl: <?php echo json_encode((string) ($snc_report_branding['logo_url'] ?? ''), JSON_UNESCAPED_UNICODE); ?>,
                header: <?php echo json_encode((string) ($snc_report_branding['header'] ?? ''), JSON_UNESCAPED_UNICODE); ?>,
                footer: <?php echo json_encode((string) ($snc_report_branding['footer'] ?? ''), JSON_UNESCAPED_UNICODE); ?>,
                watermark: <?php echo json_encode((string) ($snc_report_branding['watermark'] ?? ''), JSON_UNESCAPED_UNICODE); ?>
            };
            const analyticsAthleteId = <?php echo (int) $registration_id; ?>;
            const analyticsSpecialistId = <?php echo (int) $staff_id; ?>;

            function escapeHtml(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function multilineHtml(value) {
                return escapeHtml(value).replace(/\n/g, '<br>');
            }

            if (btnCompleteGenerate) {
                btnCompleteGenerate.addEventListener('click', () => {
                    modalFullReport.classList.remove('hidden');
                    renderFullReport();
                });
            }

            if (closeFullReport) closeFullReport.addEventListener('click', () => modalFullReport.classList.add('hidden'));

            function renderFullReport() {
                const athleteId = <?php echo (int) $registration_id; ?>;
                const specialistId = <?php echo (int) $staff_id; ?>;
                reportBuffer.innerHTML = '<div class="flex items-center justify-center h-full"><div class="animate-spin rounded-full h-8 w-8 border-b-2 border-sky-600"></div></div>';

                fetch(`ajax_get_snc_analytics.php?athlete_id=${athleteId}&specialist_id=${specialistId}`)
                    .then(r => r.json())
                    .then(data => {
                        if (!data.ok) {
                            reportBuffer.innerHTML = '<p class="text-red-500 p-4">Error loading data.</p>';
                            return;
                        }

                        const orderedHistory = Array.isArray(data.history)
                            ? [...data.history].sort((a, b) => String(a.date || '').localeCompare(String(b.date || '')))
                            : [];
                        const latestEntry = orderedHistory.length ? orderedHistory[orderedHistory.length - 1] : null;
                        const rowsPerPage = 12;
                        const historyChunks = [];
                        for (let i = 0; i < orderedHistory.length; i += rowsPerPage) {
                            historyChunks.push(orderedHistory.slice(i, i + rowsPerPage));
                        }
                        const safeChunks = historyChunks.length ? historyChunks : [[]];
                        const generatedAt = new Date().toLocaleString();
                        const brandingHeaderText = (reportBranding.header || '').trim();
                        const brandingFooterText = (reportBranding.footer || '').trim();
                        const brandingWatermarkText = (reportBranding.watermark || '').trim();
                        const brandingLogoUrl = (reportBranding.logoUrl || '').trim();

                        const buildHeader = (pageNo, totalPages) => `
                        <div class="report-page-header flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                ${brandingLogoUrl ? `<img src="${escapeHtml(brandingLogoUrl)}" alt="" class="report-brand-logo">` : ''}
                                <div>
                                    ${brandingHeaderText ? `<p class="report-brand-text">${multilineHtml(brandingHeaderText)}</p>` : `<p class="text-[11px] font-black uppercase tracking-widest text-sky-700">ILit My Sport</p><p class="text-sm font-bold text-slate-900">Strength & Conditioning Full Report</p>`}
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-xs font-semibold text-slate-700">Athlete: <?php echo addslashes($athlete['full_name']); ?></p>
                                <p class="text-[11px] text-slate-500">ID: <?php echo (int) $registration_id; ?></p>
                                <p class="text-[11px] text-slate-500">Page ${pageNo} of ${totalPages}</p>
                            </div>
                        </div>
                    `;

                        const buildFooter = (pageNo, totalPages) => `
                        <div class="report-page-footer flex items-center justify-between">
                            <div class="report-brand-footer-text">${brandingFooterText ? multilineHtml(brandingFooterText) : `Generated: ${escapeHtml(generatedAt)}`}</div>
                            <p>Specialist: <?php echo addslashes($specialist_name); ?></p>
                            <p>Page ${pageNo}/${totalPages}</p>
                        </div>
                    `;

                        const pagesHtml = safeChunks.map((chunk, idx) => {
                            const pageNo = idx + 1;
                            const totalPages = safeChunks.length;
                            const tableRows = chunk.map(h => {
                                const perf = (h.performance?.exercises || [])
                                    .map(ex => {
                                        const name = ex?.exercise_name || 'Exercise';
                                        const oneRm = ex?.onerm;
                                        return (oneRm !== undefined && oneRm !== null && String(oneRm).trim() !== '')
                                            ? `${name}: ${oneRm}kg`
                                            : name;
                                    })
                                    .join(', ');
                                return `
                                <tr class="border-b border-slate-100 align-top">
                                    <td class="p-2.5 text-xs font-semibold text-slate-800">${h.date || '—'}</td>
                                    <td class="p-2.5 text-xs text-slate-600">${h.training_type || 'Training'}</td>
                                    <td class="p-2.5 text-xs text-center text-slate-700">${h.session_load ?? 0}</td>
                                    <td class="p-2.5 text-xs text-center text-slate-700">${h.duration_mins ?? 0}m</td>
                                    <td class="p-2.5 text-xs text-center text-slate-700">${h.session_rpe ?? 0}/10</td>
                                    <td class="p-2.5 text-xs text-center text-slate-700">${h.acute_load ?? 0}</td>
                                    <td class="p-2.5 text-xs text-center text-slate-700">${h.chronic_load ?? 0}</td>
                                    <td class="p-2.5 text-xs text-center font-bold ${h.acwr > 1.3 ? 'text-red-600' : 'text-emerald-600'}">${h.acwr ?? 0}</td>
                                    <td class="p-2.5 text-[11px] text-slate-500 break-words">${perf || '—'}</td>
                                </tr>
                            `;
                            }).join('');

                            return `
                            <section class="report-page">
                                ${brandingWatermarkText ? `<div class="report-watermark">${multilineHtml(brandingWatermarkText)}</div>` : ''}
                                ${buildHeader(pageNo, totalPages)}
                                <div class="report-page-content">
                                    ${idx === 0 ? `
                                        <div class="mb-6 pb-4 border-b border-slate-100">
                                            <h1 class="text-xl font-black text-slate-900 uppercase">Training Summary Report</h1>
                                            <p class="text-xs text-slate-500 mt-1">Historical log and workload analytics snapshot up to the latest saved report.</p>
                                        </div>
                                        <div class="grid grid-cols-3 gap-3 mb-6">
                                            <div class="p-3 bg-slate-50 rounded-lg border border-slate-100">
                                                <p class="text-[11px] text-slate-500 uppercase font-black">Latest Acute Load</p>
                                                <p class="text-lg font-bold text-slate-900">${latestEntry?.acute_load || 0}</p>
                                            </div>
                                            <div class="p-3 bg-slate-50 rounded-lg border border-slate-100">
                                                <p class="text-[11px] text-slate-500 uppercase font-black">Latest Chronic Load</p>
                                                <p class="text-lg font-bold text-slate-900">${latestEntry?.chronic_load || 0}</p>
                                            </div>
                                            <div class="p-3 bg-slate-50 rounded-lg border border-slate-100">
                                                <p class="text-[11px] text-slate-500 uppercase font-black">Final ACWR Ratio</p>
                                                <p class="text-lg font-bold ${latestEntry?.acwr > 1.3 ? 'text-red-600' : 'text-emerald-600'}">${latestEntry?.acwr || 0}</p>
                                            </div>
                                        </div>
                                    ` : `
                                        <div class="mb-4">
                                            <h2 class="text-sm font-black text-sky-700 uppercase tracking-widest">Historical Session Log (Continued)</h2>
                                        </div>
                                    `}

                                    <div class="overflow-hidden rounded-lg border border-slate-100">
                                        <table class="w-full table-fixed border-collapse">
                                            <thead>
                                                <tr class="bg-slate-50">
                                                    <th class="p-2.5 text-left text-[11px] uppercase tracking-wide text-slate-600">Date</th>
                                                    <th class="p-2.5 text-left text-[11px] uppercase tracking-wide text-slate-600">Type</th>
                                                    <th class="p-2.5 text-center text-[11px] uppercase tracking-wide text-slate-600">Load</th>
                                                    <th class="p-2.5 text-center text-[11px] uppercase tracking-wide text-slate-600">Duration</th>
                                                    <th class="p-2.5 text-center text-[11px] uppercase tracking-wide text-slate-600">RPE</th>
                                                    <th class="p-2.5 text-center text-[11px] uppercase tracking-wide text-slate-600">Acute</th>
                                                    <th class="p-2.5 text-center text-[11px] uppercase tracking-wide text-slate-600">Chronic</th>
                                                    <th class="p-2.5 text-center text-[11px] uppercase tracking-wide text-slate-600">ACWR</th>
                                                    <th class="p-2.5 text-left text-[11px] uppercase tracking-wide text-slate-600">Performance Highlight</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                ${tableRows || '<tr><td colspan="9" class="p-4 text-center text-sm text-slate-500">No saved reports found.</td></tr>'}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                ${buildFooter(pageNo, totalPages)}
                            </section>
                        `;
                        }).join('');

                        let html = `<div class="report-document">${pagesHtml}</div>`;
                        reportBuffer.innerHTML = html;
                    })
                    .catch(err => {
                        console.error(err);
                        reportBuffer.innerHTML = '<p class="text-red-500 p-4">Request failed.</p>';
                    });
            }

            if (printBtn) {
                printBtn.addEventListener('click', () => {
                    const originalTitle = document.title;
                    document.title = `SnC_Report_${new Date().toISOString().split('T')[0]}_<?php echo addslashes($athlete['full_name']); ?>`;
                    window.print();
                    document.title = originalTitle;
                });
            }

            // Tab switching logic
            const tabDataEntry = document.getElementById('tab-data-entry');
            const tabAnalytics = document.getElementById('tab-analytics');
            const viewDataEntry = document.getElementById('data-entry-view');
            const viewAnalytics = document.getElementById('analytics-view');

            let chartsInitialized = false;

            function switchTab(activeTab, otherTab, activeView, otherView) {
                activeTab.classList.remove('border-transparent', 'text-slate-500');
                activeTab.classList.add('border-sky-600', 'text-sky-600');
                otherTab.classList.add('border-transparent', 'text-slate-500');
                otherTab.classList.remove('border-sky-600', 'text-sky-600');
                activeView.classList.remove('hidden');
                otherView.classList.add('hidden');

                const sidebar = document.getElementById('snc-history-sidebar');

                // Sidebar is a flex sibling of the (flex-1) workspace now, not a grid column, so
                // hiding it is enough — the workspace naturally expands to fill the freed width.
                if (activeView.id === 'analytics-view') {
                    sidebar.classList.add('hidden');
                } else {
                    sidebar.classList.remove('hidden');
                }
            }

            if (tabDataEntry) tabDataEntry.addEventListener('click', () => switchTab(tabDataEntry, tabAnalytics, viewDataEntry, viewAnalytics));
            if (tabAnalytics) {
                tabAnalytics.addEventListener('click', () => {
                    switchTab(tabAnalytics, tabDataEntry, viewAnalytics, viewDataEntry);
                    if (!chartsInitialized) {
                        fetchAndRenderAnalytics();
                        chartsInitialized = true;
                    }
                });
            }

            const btnApplyFilters = document.getElementById('btn-apply-filters');
            if (btnApplyFilters) {
                btnApplyFilters.addEventListener('click', fetchAndRenderAnalytics);
            }

            // Cross-department "Reports history" sub-tabs (S&C + any other department this athlete has reports in)
            const deptHistoryTabs = document.querySelectorAll('.dept-history-tab');
            deptHistoryTabs.forEach(function (tabBtn) {
                tabBtn.addEventListener('click', function () {
                    const deptKey = tabBtn.getAttribute('data-dept-tab');
                    deptHistoryTabs.forEach(function (b) { b.classList.remove('active-dept-tab'); });
                    tabBtn.classList.add('active-dept-tab');
                    document.querySelectorAll('.dept-history-panel').forEach(function (panel) {
                        panel.classList.toggle('hidden', panel.getAttribute('data-dept-panel') !== deptKey);
                    });
                });
            });

            // Chart Rendering Logic
            let charts = {};
            let loadProgressionFilter = 'weekly';

            const btnLoadWeekly = document.getElementById('load-filter-weekly');
            const btnLoadMonthly = document.getElementById('load-filter-monthly');

            if (btnLoadWeekly) {
                btnLoadWeekly.addEventListener('click', () => {
                    loadProgressionFilter = 'weekly';
                    btnLoadWeekly.classList.add('bg-sky-600', 'text-white');
                    btnLoadWeekly.classList.remove('text-slate-400');
                    btnLoadMonthly.classList.remove('bg-sky-600', 'text-white');
                    btnLoadMonthly.classList.add('text-slate-400');
                    fetchAndRenderAnalytics();
                });
            }

            if (btnLoadMonthly) {
                btnLoadMonthly.addEventListener('click', () => {
                    loadProgressionFilter = 'monthly';
                    btnLoadMonthly.classList.add('bg-sky-600', 'text-white');
                    btnLoadMonthly.classList.remove('text-slate-400');
                    btnLoadWeekly.classList.remove('bg-sky-600', 'text-white');
                    btnLoadWeekly.classList.add('text-slate-400');
                    fetchAndRenderAnalytics();
                });
            }

            function fetchAndRenderAnalytics() {
                const fromDate = document.getElementById('analytics-from-date')?.value || '';
                const toDate = document.getElementById('analytics-to-date')?.value || '';

                fetch(`ajax_get_snc_analytics.php?athlete_id=${analyticsAthleteId}&specialist_id=${analyticsSpecialistId}`)
                    .then(r => r.json())
                    .then(data => {
                        if (!data.ok) return;

                        // Filter data by date range purely in JS for performance
                        const filteredHistory = data.history.filter(h => {
                            if (fromDate && h.date < fromDate) return false;
                            if (toDate && h.date > toDate) return false;
                            return true;
                        });

                        renderACWRChart(filteredHistory);
                        renderPerformanceChart(data.history); // Show full history for performance trend
                        renderRPEChart(filteredHistory);
                        renderLoadProgressionChart(data.history, loadProgressionFilter); // Show full history for load progression
                    })
                    .catch(err => console.error('Analytics fetch error:', err));
            }

            function renderACWRChart(history) {
                if (charts.acwr) charts.acwr.destroy();
                const ctxEx = document.getElementById('chart-acwr').getContext('2d');

                // Create Gradient for Acute Load
                const gradAcute = ctxEx.createLinearGradient(0, 0, 0, 400);
                gradAcute.addColorStop(0, 'rgba(14, 165, 233, 0.4)');
                gradAcute.addColorStop(1, 'rgba(14, 165, 233, 0)');

                charts.acwr = new Chart(ctxEx, {
                    type: 'bar',
                    data: {
                        labels: history.map(h => h.date),
                        datasets: [
                            {
                                label: 'Acute Load (7-Day Avg)',
                                data: history.map(h => h.acute_load),
                                backgroundColor: gradAcute,
                                borderColor: 'rgba(14, 165, 233, 1)',
                                borderWidth: 2,
                                borderRadius: 8,
                                order: 2
                            },
                            {
                                label: 'Chronic Load (28-Day Avg)',
                                data: history.map(h => h.chronic_load),
                                type: 'line',
                                borderColor: 'rgba(148, 163, 184, 0.6)',
                                borderWidth: 2,
                                borderDash: [5, 5],
                                pointRadius: 0,
                                fill: false,
                                tension: 0.4,
                                order: 1
                            },
                            {
                                label: 'ACWR Ratio (Banister)',
                                data: history.map(h => h.acwr),
                                type: 'line',
                                borderColor: '#fbbf24',
                                pointBackgroundColor: '#fbbf24',
                                pointBorderColor: '#fff',
                                pointHoverRadius: 6,
                                pointRadius: 4,
                                yAxisID: 'y1',
                                order: 0,
                                tension: 0.4,
                                borderWidth: 3
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 1500, easing: 'easeInOutQuart' },
                        plugins: {
                            legend: { position: 'top', labels: { color: '#94a3b8', font: { weight: 'bold', size: 11 } } },
                            tooltip: { backgroundColor: '#1e293b', titleColor: '#f1f5f9', bodyColor: '#cbd5e1', padding: 12, cornerRadius: 12 }
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: '#64748b' }, title: { display: true, text: 'Training Timeline', color: '#475569', font: { size: 10, weight: 'bold' } } },
                            y: { beginAtZero: true, grid: { color: 'rgba(71, 85, 105, 0.1)' }, ticks: { color: '#94a3b8' }, title: { display: true, text: 'Workload (Arbitrary Units)', color: '#475569', font: { size: 10, weight: 'bold' } } },
                            y1: { position: 'right', beginAtZero: true, grid: { display: false }, ticks: { color: '#fbbf24' }, title: { display: true, text: 'ACWR Ratio', color: '#fbbf24', font: { size: 10, weight: 'bold' } } }
                        }
                    }
                });
            }

            function renderPerformanceChart(history) {
                if (charts.performance) charts.performance.destroy();
                const ctxEx = document.getElementById('chart-performance').getContext('2d');

                const exerciseSet = new Set();
                history.forEach(h => {
                    if (h.performance && h.performance.exercises) {
                        h.performance.exercises.forEach(ex => exerciseSet.add(ex.exercise_name));
                    }
                });

                const topExercises = Array.from(exerciseSet).slice(0, 3);
                const datasets = topExercises.map((exName, idx) => {
                    const colors = ['#0ea5e9', '#10b981', '#f43f5e'];
                    return {
                        label: exName,
                        data: history.map(h => {
                            const ex = (h.performance?.exercises || []).find(e => e.exercise_name === exName);
                            return ex ? parseFloat(ex.onerm || 0) : null;
                        }),
                        borderColor: colors[idx % colors.length],
                        backgroundColor: colors[idx % colors.length] + '22',
                        fill: true,
                        tension: 0.4,
                        spanGaps: true,
                        pointRadius: 4,
                        pointHoverRadius: 8
                    };
                });

                charts.performance = new Chart(ctxEx, {
                    type: 'line',
                    data: { labels: history.map(h => h.date), datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 1500, easing: 'easeInOutQuart' },
                        plugins: {
                            legend: { position: 'top', labels: { color: '#94a3b8', font: { size: 10 } } },
                            tooltip: { backgroundColor: '#1e293b' }
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: '#64748b' }, title: { display: true, text: 'Timeline', color: '#475569', font: { size: 10 } } },
                            y: { beginAtZero: true, grid: { color: 'rgba(71, 85, 105, 0.1)' }, ticks: { color: '#94a3b8' }, title: { display: true, text: 'Estimated 1RM (kg)', color: '#475569', font: { size: 10 } } }
                        }
                    }
                });
            }

            function renderRPEChart(history) {
                if (charts.rpe) charts.rpe.destroy();
                const ctxEx = document.getElementById('chart-rpe').getContext('2d');

                const gradRpe = ctxEx.createLinearGradient(0, 0, 0, 300);
                gradRpe.addColorStop(0, 'rgba(244, 63, 94, 0.6)');
                gradRpe.addColorStop(1, 'rgba(244, 63, 94, 0.1)');

                charts.rpe = new Chart(ctxEx, {
                    type: 'bar',
                    data: {
                        labels: history.map(h => h.date),
                        datasets: [{
                            label: 'Internal Load Intensity',
                            data: history.map(h => h.session_rpe),
                            backgroundColor: gradRpe,
                            borderColor: '#f43f5e',
                            borderWidth: 2,
                            borderRadius: 12
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 1500, easing: 'easeInOutQuart' },
                        plugins: {
                            legend: { display: false },
                            tooltip: { backgroundColor: '#1e293b' }
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: '#64748b' }, title: { display: true, text: 'Session Date', color: '#475569', font: { size: 10 } } },
                            y: { min: 0, max: 10, grid: { color: 'rgba(71, 85, 105, 0.1)' }, ticks: { color: '#94a3b8', stepSize: 1 }, title: { display: true, text: 'Borg Intensity (0-10)', color: '#475569', font: { size: 10 } } }
                        }
                    }
                });
            }

            function renderLoadProgressionChart(history, filterType) {
                if (charts.loadProgression) charts.loadProgression.destroy();
                const ctxEx = document.getElementById('chart-load-progression').getContext('2d');

                // Helper to get ISO week
                function getWeek(date) {
                    const d = new Date(date);
                    d.setHours(0, 0, 0, 0);
                    d.setDate(d.getDate() + 4 - (d.getDay() || 7));
                    const yearStart = new Date(d.getFullYear(), 0, 1);
                    return Math.ceil((((d - yearStart) / 86400000) + 1) / 7);
                }

                const grouped = {};

                history.forEach(h => {
                    const date = new Date(h.date);
                    let key;
                    if (filterType === 'weekly') {
                        const week = getWeek(date);
                        key = `${date.getFullYear()}-W${String(week).padStart(2, '0')}`;
                    } else {
                        key = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
                    }

                    if (!grouped[key]) grouped[key] = { key, sum: 0, count: 0 };

                    let reportLoadSum = 0;
                    let reportLoadCount = 0;

                    if (h.performance && h.performance.exercises) {
                        h.performance.exercises.forEach(ex => {
                            const loadValue = parseFloat(ex.load || 0);
                            if (!isNaN(loadValue) && loadValue > 0) {
                                reportLoadSum += loadValue;
                                reportLoadCount++;
                            }
                        });
                    }

                    if (reportLoadCount > 0) {
                        const reportAvg = reportLoadSum / reportLoadCount;
                        grouped[key].sum += reportAvg;
                        grouped[key].count++;
                    }
                });

                const sortedKeys = Object.keys(grouped).sort();
                const dataPoints = sortedKeys.map(key => grouped[key].count > 0 ? (grouped[key].sum / grouped[key].count).toFixed(2) : null);

                const gradBlue = ctxEx.createLinearGradient(0, 0, 0, 400);
                gradBlue.addColorStop(0, 'rgba(59, 130, 246, 0.4)');
                gradBlue.addColorStop(1, 'rgba(59, 130, 246, 0)');

                const datasets = [{
                    label: 'Average Session Load',
                    data: dataPoints,
                    borderColor: '#3b82f6',
                    backgroundColor: gradBlue,
                    fill: true,
                    tension: 0.4,
                    spanGaps: true,
                    pointRadius: 6,
                    pointHoverRadius: 10,
                    borderWidth: 4,
                    pointBackgroundColor: '#3b82f6',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2
                }];

                charts.loadProgression = new Chart(ctxEx, {
                    type: 'line',
                    data: { labels: sortedKeys, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 1500, easing: 'easeInOutQuart' },
                        plugins: {
                            legend: { position: 'top', labels: { color: '#94a3b8', font: { size: 11, weight: 'bold' } } },
                            tooltip: { 
                                backgroundColor: '#1e293b', 
                                padding: 12, 
                                cornerRadius: 8,
                                callbacks: {
                                    label: function(context) {
                                        return `Avg Load: ${context.parsed.y} kg`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { grid: { color: 'rgba(71, 85, 105, 0.1)' }, ticks: { color: '#64748b' }, title: { display: true, text: filterType === 'weekly' ? 'Week' : 'Month', color: '#475569', font: { size: 10, weight: 'bold' } } },
                            y: { beginAtZero: true, grid: { color: 'rgba(71, 85, 105, 0.1)' }, ticks: { color: '#94a3b8' }, title: { display: true, text: 'Average Load (kg)', color: '#475569', font: { size: 10, weight: 'bold' } } }
                        }
                    }
                });
            }

            // Form Submission Logic
            var form = document.getElementById('sncReportForm');
            var alertBox = document.getElementById('sncAlert');
            var saveBtn = document.getElementById('saveBtn');
            function showAlert(type, msg) {
                if (!alertBox) return;
                alertBox.classList.remove('hidden', 'border-red-200', 'text-red-800', 'bg-red-50', 'border-emerald-200', 'text-emerald-800', 'bg-emerald-50');
                if (type === 'error') {
                    alertBox.classList.add('border-red-200', 'text-red-800', 'bg-red-50');
                } else {
                    alertBox.classList.add('border-emerald-200', 'text-emerald-800', 'bg-emerald-50');
                }
                alertBox.textContent = msg;
                alertBox.classList.remove('hidden');
            }
            if (!form) return;

            // Prevent form submission when pressing Enter in input fields
            form.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && (e.target.tagName === 'INPUT' || (e.target.tagName === 'SELECT' && e.target.name !== 'submit'))) {
                    // Allow Enter in textareas
                    if (e.target.tagName !== 'TEXTAREA') {
                        e.preventDefault();
                    }
                }
            });

            form.addEventListener('submit', function (e) {
                e.preventDefault();

                const snapshotPayload = (typeof window.collectSncAssessmentPayload === 'function')
                    ? window.collectSncAssessmentPayload()
                    : {};

                let payload = {
                    registration_id: document.querySelector('input[name="registration_id"]')?.value || '',
                    appointment_id: document.querySelector('input[name="appointment_id"]')?.value || '',
                    department_id: document.querySelector('input[name="department_id"]')?.value || '',
                    // athlete_id is intentionally NOT read from the "Athlete ID" box — that field is
                    // reference-only display of the registration id, never the write target. The
                    // server always derives athlete_id from the trusted registration_id above.
                    // Basic Information (name, DOB, gender, phone, email, sport, training age,
                    // competition level, dominant side) mirrors the Registration form and is
                    // disabled in the UI — a specialist filing a session report can't edit an
                    // athlete's registration details here, so none of it is sent on save.
                    report_date: document.getElementById('snc-report-date')?.value || '',
                    training_type: document.getElementById('snc-training-type')?.value || '',
                    intensity: document.querySelector('input[name="intensity"]')?.value || '',
                    coach_notes: document.querySelector('textarea[name="coach_notes"]')?.value || '',
                    duration_mins: document.getElementById('snc-duration-mins')?.value || '',
                    session_rpe: document.getElementById('snc-session-rpe')?.value || '',
                    session_load: document.getElementById('snc-session-load')?.value || '',
                    sleep_duration: document.getElementById('wellness-sleep-duration')?.value || '',
                    sleep_quality: document.getElementById('wellness-sleep-quality')?.value || '',
                    fatigue_level: document.getElementById('wellness-stress-level')?.value || '',
                    muscle_soreness: document.getElementById('wellness-soreness')?.value || '',
                    acwr_acute: document.getElementById('acute-workload')?.value || '',
                    acwr_chronic: document.getElementById('chronic-workload')?.value || '',
                    acwr_ratio: document.getElementById('acwr-ratio')?.textContent || '',
                    deep_squat: document.querySelector('input[name="screen_deep_squat"]')?.value || '',
                    pushup: document.querySelector('input[name="screen_pushup"]')?.value || '',
                    fms_score: document.querySelector('input[name="screen_fms"]')?.value || '',

                    match_dates: Array.from(document.querySelectorAll('#match-list input[type="date"]')).map(el => el.value).filter(v => v),

                    skill_training_data: {
                        type: document.querySelector('select[name="skill_training_type"]')?.value || '',
                        duration: document.getElementById('skill-duration')?.value || '',
                        rpe_planned: document.querySelector('input[name="skill_rpe_planned"]')?.value || '',
                        rpe_perceived: document.querySelector('input[name="skill_prpe"]')?.value || ''
                    },

                    sc_training_data: {
                        type: document.querySelector('select[name="sc_training_type"]')?.value || '',
                        duration: document.getElementById('sc-duration')?.value || '',
                        rpe_planned: document.querySelector('input[name="sc_rpe_planned"]')?.value || '',
                        rpe_perceived: document.getElementById('sc-rpe')?.value || ''
                    },

                    exercise_log: Array.from(document.querySelectorAll('#exercise-tbody tr')).map(tr => {
                        const inputs = tr.querySelectorAll('input');
                        return {
                            exercise_name: inputs[0] ? inputs[0].value : '',
                            sets: inputs[1] ? inputs[1].value : '',
                            reps: inputs[2] ? inputs[2].value : '',
                            load: inputs[3] ? inputs[3].value : '',
                            rest: inputs[4] ? inputs[4].value : '',
                            time: inputs[5] ? inputs[5].value : '',
                            distance: inputs[6] ? inputs[6].value : ''
                        };
                    }).filter(ex => ex.exercise_name.trim() !== ''),

                    report_payload: snapshotPayload
                };

                const screeningTables = document.querySelectorAll('#section-screening table');

                let upper_body = {};
                if (screeningTables.length > 0) {
                    Array.from(screeningTables[0].querySelectorAll('tbody tr')).forEach(tr => {
                        let testName = tr.cells[0].textContent.trim();
                        let r = tr.cells[1].querySelector('input')?.value || '';
                        let l = tr.cells[2].querySelector('input')?.value || '';
                        upper_body[testName] = { right: r, left: l };
                    });
                }
                payload.upper_body_screening = upper_body;

                let lower_body = {};
                if (screeningTables.length > 1) {
                    Array.from(screeningTables[1].querySelectorAll('tbody tr')).forEach(tr => {
                        let testName = tr.cells[0].textContent.trim();
                        let r = tr.cells[1].querySelector('input')?.value || '';
                        let l = tr.cells[2].querySelector('input')?.value || '';
                        lower_body[testName] = { right: r, left: l };
                    });
                }
                payload.lower_body_screening = lower_body;

                let stability = {};
                if (screeningTables.length > 2) {
                    Array.from(screeningTables[2].querySelectorAll('tbody tr')).forEach(tr => {
                        let testName = tr.cells[0].textContent.trim();
                        let r = tr.cells[1].querySelector('input')?.value || '';
                        let l = tr.cells[2].querySelector('input')?.value || '';
                        stability[testName] = { right: r, left: l };
                    });
                }
                payload.stability_screening = stability;

                saveBtn.disabled = true;

                fetch('ajax_save_snc_report.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.ok) {
                            showAlert('error', data.message || 'Could not save SnC report.');
                            saveBtn.disabled = false;
                            return;
                        }
                        showAlert('ok', data.message || 'SnC report saved.');
                        // Stay on this page after saving (previously navigated back to the specialist
                        // workspace, which broke the "keep filling in reports for this athlete" flow).
                        // Reload the same URL so the Reports history sidebar picks up the new report.
                        setTimeout(function () {
                            window.location.reload();
                        }, 700);
                    })
                    .catch(function () {
                        showAlert('error', 'Request failed.');
                        saveBtn.disabled = false;
                    });
            });
        })();
    </script>
</body>

</html>

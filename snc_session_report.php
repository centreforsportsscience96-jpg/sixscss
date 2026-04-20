<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? 0);
$appointment_id = (int)($_GET['appointment_id'] ?? 0);
$source = trim((string)($_GET['source'] ?? 'dashboard'));

if ($registration_id <= 0) {
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');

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
    WHERE u.id = ? AND u.role = 'Specialist'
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

$staff_id = (int)($specialist['staff_id'] ?? 0);
$specialist_name = (string)($specialist['full_name'] ?? 'Specialist');
$dept_name = strtolower(trim((string)($specialist['dept_name'] ?? '')));
$is_snc = false;
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('snc', (string) ($mapped_department['name'] ?? ''))) {
        $is_snc = true;
        break;
    }
}
$is_snc = $is_snc || dept_session_kind_matches_name('snc', $dept_name);
if (!$is_snc) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied: SnC session report is only available for Strength & Conditioning specialists.';
    exit;
}

$athlete = null;
$a = $conn->prepare("
    SELECT *
    FROM registrations
    WHERE id = ? AND allotted_staff_id = ? AND COALESCE(appointment_status,'') IN ('Allotted','Extended')
    LIMIT 1
");
$a->bind_param('ii', $registration_id, $staff_id);
$a->execute();
$athlete = $a->get_result()->fetch_assoc();
$a->close();
if (!$athlete) {
    $conn->close();
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

[$session_department_id, $session_department_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, $appointment_id);
if ($session_department_id > 0 && !dept_session_kind_matches_name('snc', $session_department_name)) {
    $conn->close();
    http_response_code(403);
    echo 'Access denied: this session is not assigned under Strength & Conditioning.';
    exit;
}

if ($appointment_id <= 0) {
    $apt = $conn->prepare("
        SELECT id FROM appointments
        WHERE registration_id = ? AND staff_id = ? AND status != 'Cancelled'
        ORDER BY start_time DESC LIMIT 1
    ");
    if ($apt) {
        $apt->bind_param('ii', $registration_id, $staff_id);
        $apt->execute();
        $ar = $apt->get_result();
        if ($ar && ($r = $ar->fetch_assoc())) {
            $appointment_id = (int)$r['id'];
        }
        $apt->close();
    }
}

$snc_history = [];
$snc_tbl = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
if ($snc_tbl && $snc_tbl->num_rows > 0) {
    $hr = $conn->prepare("
        SELECT id, report_date, total_duration_hours AS duration_mins, session_load,
               sleep_quality, stress_level AS fatigue_level, muscle_soreness, created_at,
               skill_training_data, sc_training_data, exercise_log
        FROM snc_session_reports
        WHERE athlete_id = ? AND specialist_id = ?
        ORDER BY created_at DESC
    ");
    if ($hr) {
        $hr->bind_param('ii', $registration_id, $staff_id);
        $hr->execute();
        $hres = $hr->get_result();
        while ($hres && ($hrow = $hres->fetch_assoc())) {
            $hrow['training_type'] = 'S&C Session';
            $hrow['session_rpe'] = 0; // Deprecated
            $hrow['performance_metrics'] = [];
            if (!empty($hrow['exercise_log'])) {
                $decoded = json_decode($hrow['exercise_log'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $hrow['performance_metrics']['exercises'] = array_map(function($ex) {
                        return ['exercise_name' => $ex['exercise_name'] ?? 'Exercise'];
                    }, $decoded);
                }
            }
            $snc_history[] = $hrow;
        }
        $hr->close();
    }
}

$conn->close();

$back_url = ($source === 'scheduler') ? 'specialist_scheduler.php' : 'specialist_dashboard.php#specialist';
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
    <style>

        .card-base { border-radius: 0.75rem; border: 1px solid #e2e8f0; background-color: #fff; padding: 1.5rem; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); position: relative; transition: all 0.3s; }
        .card-title { margin-bottom: 1rem; font-size: 1.125rem; font-weight: 600; color: #0f172a; border-bottom: 2px solid #f1f5f9; padding-bottom: 0.5rem; display: flex; justify-content: space-between; align-items: center; }
        .input-base { margin-top: 0.25rem; display: block; width: 100%; border-radius: 0.375rem; border: 1px solid #cbd5e1; padding: 0.5rem 0.75rem; font-size: 0.875rem; color: #0f172a; outline: none; transition: all 0.2s; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
        .input-base:focus { border-color: #0ea5e9; box-shadow: 0 0 0 1px #0ea5e9; }
        .input-base:disabled { background-color: #f8fafc; color: #64748b; }
        .select-base { background-color: #fff; cursor: pointer; }
        .textarea-base { resize: vertical; }
        .btn-primary { display: inline-flex; align-items: center; gap: 0.5rem; border-radius: 0.375rem; background-color: #0284c7; padding: 0.5rem 1rem; font-size: 0.875rem; font-weight: 600; color: #fff; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); transition: background-color 0.2s; border: none; cursor: pointer; }
        .btn-primary:hover { background-color: #0369a1; }
        .btn-primary:focus { outline: none; box-shadow: 0 0 0 2px #0ea5e9, 0 0 0 4px #fff; }
        .btn-primary:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-secondary { display: inline-flex; align-items: center; gap: 0.5rem; border-radius: 0.375rem; border: 1px solid #cbd5e1; background-color: #fff; padding: 0.5rem 1rem; font-size: 0.875rem; font-weight: 500; color: #334155; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); transition: background-color 0.2s; cursor: pointer; }
        .btn-secondary:hover { background-color: #f8fafc; }
        .btn-secondary:focus { outline: none; box-shadow: 0 0 0 2px #0ea5e9, 0 0 0 4px #fff; }
        .btn-remove { color: #94a3b8; padding: 0.25rem; border-radius: 0.375rem; transition: all 0.2s; border: none; background: transparent; cursor: pointer; }
        .btn-remove:hover { color: #ef4444; background-color: #fef2f2; }
        .form-label { display: block; font-size: 0.875rem; font-weight: 500; color: #334155; margin-bottom: 0.25rem; }

        @keyframes fade-in { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in { animation: fade-in 0.3s ease-out forwards; }
    </style>
</head>
<body class="bg-slate-50 antialiased text-slate-900 min-h-screen">
    <div class="min-h-svh px-4 md:px-6 py-8">
        <div class="mx-auto max-w-6xl space-y-6">
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                <div class="w-full sm:w-auto">
                    <h1 class="text-xl md:text-2xl font-bold text-slate-900 tracking-tight">S&C Session Report</h1>
                    <p class="text-[10px] md:text-sm text-slate-500 mt-1">Full assessment, summary, and recovery monitoring.</p>
                </div>
                <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="w-full sm:w-auto text-center btn-secondary justify-center">Back</a>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
                <div class="rounded-xl border border-slate-200 bg-white p-2.5 shadow-sm">
                    <p class="text-[10px] text-slate-500">Athlete</p>
                    <p class="text-xs md:text-sm font-bold text-slate-900 truncate"><?php echo htmlspecialchars((string)$athlete['full_name']); ?></p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-2.5 shadow-sm">
                    <p class="text-[10px] text-slate-500">Specialist</p>
                    <p class="text-xs md:text-sm font-bold text-slate-900 truncate"><?php echo htmlspecialchars($specialist_name); ?></p>
                </div>
                <div class="hidden lg:block rounded-xl border border-slate-200 bg-white p-2.5 shadow-sm">
                    <p class="text-[10px] text-slate-500">Session slot</p>
                    <p class="text-xs md:text-sm font-bold text-slate-900">
                        <?php echo htmlspecialchars((string)($athlete['appointment_date'] ?? '—')); ?>
                        <?php echo htmlspecialchars((string)($athlete['appointment_time'] ?? '')); ?>
                    </p>
                </div>
            </div>

            <!-- Tabbed Navigation -->
            <div class="flex border-b border-slate-200">
                <button id="tab-data-entry" class="snc-tab px-6 py-3 text-sm font-bold border-b-2 border-sky-600 text-sky-600 transition-all">DATA ENTRY</button>
                <button id="tab-analytics" class="snc-tab px-6 py-3 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 transition-all">PROGRESS ANALYTICS</button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <section id="snc-history-sidebar" class="order-2 lg:order-1 lg:col-span-4 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden transition-all duration-300">
                    <div class="p-4 border-b border-slate-100">
                        <h2 class="text-base font-bold text-slate-900">Reports history</h2>
                        <p class="text-xs text-slate-500 mt-1">View pastized reports below.</p>
                    </div>
                    <div class="p-4 space-y-3 max-h-[50vh] lg:max-h-[72vh] overflow-y-auto custom-scrollbar">
                        <?php if (empty($snc_history)): ?>
                            <p class="text-xs text-slate-500">No previous reports.</p>
                        <?php else: ?>
                            <?php foreach ($snc_history as $h): ?>
                                <article class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-[10px] font-bold text-sky-700 uppercase"><?php echo htmlspecialchars((string)$h['training_type']); ?></p>
                                        <p class="text-[10px] text-slate-500"><?php echo htmlspecialchars((string)$h['created_at']); ?></p>
                                    </div>
                                    <p class="text-[10px] text-slate-600 mt-1">
                                        <?php echo (int)($h['duration_mins'] ?? 0); ?>m · Load <?php echo (int)($h['session_load'] ?? 0); ?>
                                    </p>
                                    <div class="mt-2">
                                        <a href="snc_report_view.php?report_id=<?php echo (int)$h['id']; ?>&amp;source=<?php echo urlencode($source); ?>"
                                           class="inline-flex items-center px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-[10px] font-semibold">View report</a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <section id="snc-workspace-main" class="order-1 lg:order-2 lg:col-span-8 transition-all duration-300">
                    <div id="data-entry-view" class="space-y-6">
                        <div id="sncAlert" class="hidden mb-4 rounded-xl border px-4 py-3 text-sm"></div>
                        <form id="sncReportForm" class="space-y-6">
                            <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
                            <input type="hidden" name="appointment_id" value="<?php echo (int)$appointment_id; ?>">
                            <?php include __DIR__ . '/includes/snc_assessment_form.inc.php'; ?>
                            <div class="flex justify-end items-center gap-3 no-print pb-8">
                            <button id="saveBtn" type="submit" class="btn-primary bg-sky-600 hover:bg-sky-700">
                                <i class="fas fa-save text-xs"></i> Save Session Report
                            </button>
                            <button id="btnCompleteGenerate" type="button" class="btn-primary bg-emerald-600 hover:bg-emerald-700">
                                <i class="fas fa-file-contract text-xs"></i> Complete Treatment and Generate Report
                            </button>
                        </div>
                        </form>
                    </div>

                    <div id="analytics-view" class="hidden space-y-6 animate-fade-in">
                        <!-- Date Range Selection Header -->
                        <div class="card-base bg-slate-50/50 border-sky-100 flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4 py-4">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 flex-1">
                                <div class="text-left">
                                    <label class="form-label text-[10px] uppercase tracking-wider text-slate-500">From Date</label>
                                    <input type="date" id="analytics-from-date" class="input-base" value="<?php echo date('Y-m-d', strtotime('-1 month')); ?>">
                                </div>
                                <div class="text-left">
                                    <label class="form-label text-[10px] uppercase tracking-wider text-slate-500">To Date</label>
                                    <input type="date" id="analytics-to-date" class="input-base" value="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <button id="btn-apply-filters" class="btn-primary self-end py-[10px] h-[40px] flex justify-center">
                                    <i class="fas fa-filter"></i> Apply Filter
                                </button>
                            </div>
                        </div>

                        <!-- Pure JS Powered Analytics -->
                        <div class="grid grid-cols-1 gap-6">
                            <div class="bg-slate-900 rounded-3xl p-6 shadow-2xl border border-slate-800 transition-all hover:scale-[1.005]">
                                <h2 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-6 flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-sky-500 animate-pulse"></span>
                                    Longitudinal Workload Analysis (ACWR)
                                </h2>
                                <div class="h-[400px]">
                                    <canvas id="chart-acwr"></canvas>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="bg-slate-900 rounded-3xl p-6 shadow-2xl border border-slate-800 transition-all hover:scale-[1.005]">
                                    <h2 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-6 flex items-center gap-2">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                        Strength Progression (1RM Trend)
                                    </h2>
                                    <div class="h-[300px]">
                                        <canvas id="chart-performance"></canvas>
                                    </div>
                                </div>
                                <div class="bg-slate-900 rounded-3xl p-6 shadow-2xl border border-slate-800 transition-all hover:scale-[1.005]">
                                    <h2 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-6 flex items-center gap-2">
                                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                        Session Intensity (RPE Distribution)
                                    </h2>
                                    <div class="h-[300px]">
                                        <canvas id="chart-rpe"></canvas>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <!-- Report Preview Modal -->
    <div id="modalSncFullReport" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
        <div class="bg-white border border-slate-200 rounded-2xl max-w-5xl w-full h-[90vh] flex flex-col shadow-xl animate-fade-in">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                <div>
                    <h3 class="text-xl font-black text-slate-900">Strength & Conditioning — Full Report Preview</h3>
                    <p class="text-xs text-slate-500 mt-1">Consolidated history and workload analytics for <?php echo htmlspecialchars((string)$athlete['full_name']); ?>.</p>
                </div>
                <div class="flex items-center gap-3">
                    <button id="printFullReport" class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-sm font-bold text-white flex items-center gap-2 no-print">
                        <i class="fas fa-file-pdf"></i> Download PDF
                    </button>
                    <button id="closeFullReport" class="text-slate-400 hover:text-slate-600 p-2 no-print"><i class="fas fa-times text-xl"></i></button>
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

        if (btnCompleteGenerate) {
            btnCompleteGenerate.addEventListener('click', () => {
                modalFullReport.classList.remove('hidden');
                renderFullReport();
            });
        }

        if (closeFullReport) closeFullReport.addEventListener('click', () => modalFullReport.classList.add('hidden'));

        function renderFullReport() {
            const athleteId = <?php echo (int)$registration_id; ?>;
            reportBuffer.innerHTML = '<div class="flex items-center justify-center h-full"><div class="animate-spin rounded-full h-8 w-8 border-b-2 border-sky-600"></div></div>';
            
            fetch(`ajax_get_snc_analytics.php?athlete_id=${athleteId}`)
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) {
                        reportBuffer.innerHTML = '<p class="text-red-500 p-4">Error loading data.</p>';
                        return;
                    }
                    
                    let html = `
                        <div class="bg-white p-8 rounded-2xl shadow-sm border border-slate-200">
                            <div class="flex justify-between border-b pb-6 mb-8 border-slate-100">
                                <div>
                                    <h1 class="text-2xl font-black text-slate-900 uppercase">Training Summary Report</h1>
                                    <p class="text-sm text-slate-500 mt-1">S&C Performance & Workload Analytics</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm font-bold text-slate-900">Athlete: ${data.history[0]?.athlete_name || '<?php echo addslashes($athlete['full_name']); ?>'}</p>
                                    <p class="text-xs text-slate-500">ID: <?php echo (int)$registration_id; ?></p>
                                    <p class="text-xs text-slate-500">Date: ${new Date().toLocaleDateString()}</p>
                                </div>
                            </div>

                            <div class="space-y-10">
                                <section>
                                    <h2 class="text-sm font-black text-sky-700 uppercase tracking-widest mb-4">Historical Session Log</h2>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-sm">
                                            <thead>
                                                <tr class="bg-slate-50">
                                                    <th class="p-3 text-left">Date</th>
                                                    <th class="p-3 text-left">Type</th>
                                                    <th class="p-3 text-center">RPE</th>
                                                    <th class="p-3 text-center">ACWR</th>
                                                    <th class="p-3 text-left">Performance Highlight</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                ${data.history.reverse().map(h => {
                                                    const perf = (h.performance?.exercises || []).map(ex => `${ex.exercise_name}: ${ex.onerm}kg`).join(', ');
                                                    return `
                                                        <tr class="border-b border-slate-50">
                                                            <td class="p-3 font-semibold">${h.date}</td>
                                                            <td class="p-3 text-slate-600">${h.training_type || 'Training'}</td>
                                                            <td class="p-3 text-center">${h.session_rpe}/10</td>
                                                            <td class="p-3 text-center font-bold ${h.acwr > 1.3 ? 'text-red-600' : 'text-emerald-600'}">${h.acwr}</td>
                                                            <td class="p-3 text-xs text-slate-500 max-w-xs truncate">${perf || '—'}</td>
                                                        </tr>
                                                    `;
                                                }).join('')}
                                            </tbody>
                                        </table>
                                    </div>
                                </section>

                                <section>
                                    <h2 class="text-sm font-black text-sky-700 uppercase tracking-widest mb-4">Workload Metrics Summary</h2>
                                    <div class="grid grid-cols-3 gap-6">
                                        <div class="p-4 bg-slate-50 rounded-xl">
                                            <p class="text-xs text-slate-500 uppercase font-black">Latest Acute Load</p>
                                            <p class="text-xl font-bold text-slate-900">${data.history[0]?.acute_load || 0}</p>
                                        </div>
                                        <div class="p-4 bg-slate-50 rounded-xl">
                                            <p class="text-xs text-slate-500 uppercase font-black">Latest Chronic Load</p>
                                            <p class="text-xl font-bold text-slate-900">${data.history[0]?.chronic_load || 0}</p>
                                        </div>
                                        <div class="p-4 bg-slate-50 rounded-xl">
                                            <p class="text-xs text-slate-500 uppercase font-black">Final ACWR Ratio</p>
                                            <p class="text-xl font-bold ${data.history[0]?.acwr > 1.3 ? 'text-red-600' : 'text-emerald-600'}">${data.history[0]?.acwr || 0}</p>
                                        </div>
                                    </div>
                                </section>
                            </div>

                            <div class="mt-12 pt-8 border-t border-slate-100 flex justify-between">
                                <div class="text-center w-48">
                                    <div class="h-10 border-b border-slate-300 mb-2"></div>
                                    <p class="text-[10px] text-slate-500 uppercase font-bold">Specialist Signature</p>
                                    <p class="text-xs font-bold text-slate-900"><?php echo addslashes($specialist_name); ?></p>
                                </div>
                                <div class="text-center w-48">
                                    <div class="h-10 border-b border-slate-300 mb-2"></div>
                                    <p class="text-[10px] text-slate-500 uppercase font-bold">Athlete Acknowledgment</p>
                                </div>
                            </div>
                        </div>
                    `;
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
            const mainMain = document.getElementById('snc-workspace-main');

            if (activeView.id === 'analytics-view') {
                sidebar.classList.add('hidden');
                mainMain.classList.remove('lg:col-span-7');
                mainMain.classList.add('lg:col-span-12');
            } else {
                sidebar.classList.remove('hidden');
                mainMain.classList.remove('lg:col-span-12');
                mainMain.classList.add('lg:col-span-7');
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

        // Chart Rendering Logic
        let charts = {};

        function fetchAndRenderAnalytics() {
            const athleteId = <?php echo (int)$registration_id; ?>;
            const fromDate = document.getElementById('analytics-from-date')?.value || '';
            const toDate = document.getElementById('analytics-to-date')?.value || '';

            fetch(`ajax_get_snc_analytics.php?athlete_id=${athleteId}`)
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
                    renderPerformanceChart(filteredHistory);
                    renderRPEChart(filteredHistory);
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
                athlete_id: document.querySelector('input[name="basic_athlete_id"]')?.value || '',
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
                        rest: inputs[4] ? inputs[4].value : ''
                    };
                }).filter(ex => ex.exercise_name.trim() !== ''),

                report_payload: snapshotPayload
            };

            const screeningTables = document.querySelectorAll('#section-screening table');
            
            let upper_body = {};
            if(screeningTables.length > 0) {
                Array.from(screeningTables[0].querySelectorAll('tbody tr')).forEach(tr => {
                    let testName = tr.cells[0].textContent.trim();
                    let r = tr.cells[1].querySelector('input')?.value || '';
                    let l = tr.cells[2].querySelector('input')?.value || '';
                    upper_body[testName] = { right: r, left: l };
                });
            }
            payload.upper_body_screening = upper_body;

            let lower_body = {};
            if(screeningTables.length > 1) {
                Array.from(screeningTables[1].querySelectorAll('tbody tr')).forEach(tr => {
                    let testName = tr.cells[0].textContent.trim();
                    let r = tr.cells[1].querySelector('input')?.value || '';
                    let l = tr.cells[2].querySelector('input')?.value || '';
                    lower_body[testName] = { right: r, left: l };
                });
            }
            payload.lower_body_screening = lower_body;

            let stability = {};
            if(screeningTables.length > 2) {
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
                setTimeout(function () {
                    window.location.href = data.redirect || 'specialist_dashboard.php#specialist';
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

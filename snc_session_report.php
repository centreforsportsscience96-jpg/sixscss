<?php
require_once __DIR__ . '/includes/session_init.php';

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
$snc_tbl_chk = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
if ($snc_tbl_chk && $snc_tbl_chk->num_rows > 0) {
    $col_snc_rp = $conn->query("SHOW COLUMNS FROM snc_session_reports LIKE 'report_payload'");
    if (!$col_snc_rp || $col_snc_rp->num_rows === 0) {
        $conn->query('ALTER TABLE snc_session_reports ADD COLUMN report_payload LONGTEXT NULL DEFAULT NULL AFTER coach_notes');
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
$is_snc = (
    strpos($dept_name, 'strength') !== false
    || strpos($dept_name, 'conditioning') !== false
    || strpos($dept_name, 's&c') !== false
    || strpos($dept_name, 'snc') !== false
    || $dept_name === 's and c'
);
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
        SELECT id, training_type, duration_mins, intensity, session_rpe, session_load, performance_metrics,
               sleep_quality, fatigue_level, muscle_soreness, coach_notes, report_payload, created_at
        FROM snc_session_reports
        WHERE athlete_id = ? AND specialist_id = ?
        ORDER BY created_at DESC
    ");
    if ($hr) {
        $hr->bind_param('ii', $registration_id, $staff_id);
        $hr->execute();
        $hres = $hr->get_result();
        while ($hres && ($hrow = $hres->fetch_assoc())) {
            if (!empty($hrow['performance_metrics']) && is_string($hrow['performance_metrics'])) {
                $decoded = json_decode($hrow['performance_metrics'], true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $hrow['performance_metrics'] = $decoded;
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
    <style type="text/tailwindcss">
        @layer components {
            .card-base { @apply rounded-xl border border-slate-200 bg-white p-6 shadow-sm relative transition-all duration-300; }
            .card-title { @apply mb-4 text-lg font-semibold text-slate-900 border-b-2 border-slate-100 pb-2 flex justify-between items-center; }
            .input-base { @apply mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500 shadow-sm placeholder:text-slate-400 disabled:bg-slate-50 disabled:text-slate-500; }
            .select-base { @apply input-base bg-white cursor-pointer; }
            .textarea-base { @apply input-base; }
            .btn-primary { @apply inline-flex items-center gap-2 rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-2 disabled:opacity-50 transition-colors; }
            .btn-secondary { @apply inline-flex items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-2 disabled:opacity-50 transition-colors; }
            .btn-remove { @apply text-slate-400 hover:text-red-500 transition-colors p-1 rounded-md hover:bg-red-50; }
            .form-label { @apply block text-sm font-medium text-slate-700 mb-1; }
        }
        @keyframes fade-in { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in { animation: fade-in 0.3s ease-out forwards; }
    </style>
</head>
<body class="bg-slate-50 antialiased text-slate-900 min-h-screen">
    <div class="min-h-svh px-4 md:px-6 py-8">
        <div class="mx-auto max-w-6xl space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Strength &amp; Conditioning Session Report</h1>
                    <p class="text-sm text-slate-500 mt-1">Full assessment, session summary, and recovery — saved to the athlete record.</p>
                </div>
                <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="btn-secondary">Back</a>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                    <p class="text-xs text-slate-500">Athlete</p>
                    <p class="text-sm font-bold text-slate-900"><?php echo htmlspecialchars((string)$athlete['full_name']); ?></p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                    <p class="text-xs text-slate-500">Specialist</p>
                    <p class="text-sm font-bold text-slate-900"><?php echo htmlspecialchars($specialist_name); ?></p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                    <p class="text-xs text-slate-500">Session slot</p>
                    <p class="text-sm font-bold text-slate-900">
                        <?php echo htmlspecialchars((string)($athlete['appointment_date'] ?? '—')); ?>
                        <?php echo htmlspecialchars((string)($athlete['appointment_time'] ?? '')); ?>
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <section class="lg:col-span-5 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                    <div class="p-4 border-b border-slate-100">
                        <h2 class="text-base font-bold text-slate-900">Reports history</h2>
                        <p class="text-xs text-slate-500 mt-1">Open a finalized report (view-only) or start a new entry on the right.</p>
                    </div>
                    <div class="p-4 space-y-3 max-h-[72vh] overflow-y-auto">
                        <?php if (empty($snc_history)): ?>
                            <p class="text-xs text-slate-500">No previous SnC reports for this athlete.</p>
                        <?php else: ?>
                            <?php foreach ($snc_history as $h): ?>
                                <article class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-xs font-bold text-sky-700 uppercase"><?php echo htmlspecialchars((string)$h['training_type']); ?></p>
                                        <p class="text-[11px] text-slate-500"><?php echo htmlspecialchars((string)$h['created_at']); ?></p>
                                    </div>
                                    <p class="text-xs text-slate-600 mt-1">
                                        <?php echo (int)($h['duration_mins'] ?? 0); ?> min · RPE <?php echo (int)($h['session_rpe'] ?? 0); ?> · Load <?php echo (int)($h['session_load'] ?? 0); ?>
                                    </p>
                                    <?php if (!empty($h['report_payload'])): ?>
                                        <p class="text-[10px] text-emerald-700 font-semibold mt-1">Full assessment snapshot</p>
                                    <?php endif; ?>
                                    <?php if (!empty($h['performance_metrics']) && is_array($h['performance_metrics']) && !empty($h['performance_metrics']['exercises'])): ?>
                                        <p class="text-[10px] text-slate-500 mt-1"><?php echo count($h['performance_metrics']['exercises']); ?> exercise row(s)</p>
                                    <?php endif; ?>
                                    <div class="mt-2">
                                        <a href="snc_report_view.php?report_id=<?php echo (int)$h['id']; ?>&amp;source=<?php echo urlencode($source); ?>"
                                           class="inline-flex items-center px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-semibold">View report</a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="lg:col-span-7">
                    <div id="sncAlert" class="hidden mb-4 rounded-xl border px-4 py-3 text-sm"></div>
                    <form id="sncReportForm" class="space-y-6">
                        <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
                        <input type="hidden" name="appointment_id" value="<?php echo (int)$appointment_id; ?>">
                        <?php include __DIR__ . '/includes/snc_assessment_form.inc.php'; ?>
                        <div class="flex justify-end no-print pb-8">
                            <button id="saveBtn" type="submit" class="btn-primary bg-emerald-600 hover:bg-emerald-700">
                                <i class="fas fa-save text-xs"></i> Save &amp; finalize SnC report
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/includes/snc_assessment_workspace_scripts.php'; ?>
    <script>
    (function () {
        var form = document.getElementById('sncReportForm');
        var alertBox = document.getElementById('sncAlert');
        var saveBtn = document.getElementById('saveBtn');
        function showAlert(type, msg) {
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
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var payloadField = document.getElementById('snc-report-payload-field');
            if (payloadField && typeof window.collectSncAssessmentPayload === 'function') {
                try {
                    payloadField.value = JSON.stringify(window.collectSncAssessmentPayload());
                } catch (err) {
                    showAlert('error', 'Could not prepare report data.');
                    return;
                }
            }
            saveBtn.disabled = true;
            var fd = new FormData(form);
            fetch('save_snc_report.php', { method: 'POST', body: fd })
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

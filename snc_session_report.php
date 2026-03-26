<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? 0);
$appointment_id = (int)($_GET['appointment_id'] ?? 0);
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

// Resolve specialist and enforce SnC-only access.
$specialist = null;
$st = $conn->prepare("
    SELECT s.staff_id, s.full_name, COALESCE(d.name, s.department, '') AS dept_name
    FROM staff s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.id = ? AND u.role = 'Specialist'
    LIMIT 1
");
$st->bind_param("i", $user_id);
$st->execute();
$specialist = $st->get_result()->fetch_assoc();
$st->close();

if (!$specialist) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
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
    echo "Access denied: SnC session report is only available for Strength & Conditioning specialists.";
    exit;
}

// Validate registration context belongs to specialist's active allotted queue.
$athlete = null;
$a = $conn->prepare("
    SELECT id, full_name, phone, email, sport_type, visit_purpose, appointment_date, appointment_time
    FROM registrations
    WHERE id = ? AND allotted_staff_id = ? AND appointment_status = 'Allotted'
    LIMIT 1
");
$a->bind_param("ii", $registration_id, $staff_id);
$a->execute();
$athlete = $a->get_result()->fetch_assoc();
$a->close();
if (!$athlete) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

if ($appointment_id <= 0) {
    // Best-effort lookup in appointments table for this specialist+athlete.
    $apt = $conn->prepare("
        SELECT id
        FROM appointments
        WHERE registration_id = ? AND staff_id = ? AND status != 'Cancelled'
        ORDER BY start_time DESC
        LIMIT 1
    ");
    if ($apt) {
        $apt->bind_param("ii", $registration_id, $staff_id);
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
        SELECT training_type, duration_mins, intensity, session_rpe, session_load, performance_metrics, sleep_quality, fatigue_level, muscle_soreness, coach_notes, created_at
        FROM snc_session_reports
        WHERE athlete_id = ? AND specialist_id = ?
        ORDER BY created_at DESC
    ");
    if ($hr) {
        $hr->bind_param("ii", $registration_id, $staff_id);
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>SnC Session Report</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#0b1220] via-[#0f172a] to-[#111827] text-slate-100 min-h-screen">
    <div class="max-w-5xl mx-auto px-4 py-6 md:py-8">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
            <div>
                <h1 class="text-2xl font-black tracking-tight">Strength &amp; Conditioning Session Report</h1>
                <p class="text-xs text-slate-400 mt-1">Log session load, performance metrics, and recovery status.</p>
            </div>
            <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 rounded-xl border border-slate-600 bg-slate-800/60 text-slate-200 hover:bg-slate-700 transition text-sm font-semibold">Back</a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
            <div class="rounded-xl border border-slate-700 bg-slate-900/60 p-3">
                <p class="text-xs text-slate-400">Athlete</p>
                <p class="text-sm font-bold"><?php echo htmlspecialchars((string)$athlete['full_name']); ?></p>
            </div>
            <div class="rounded-xl border border-slate-700 bg-slate-900/60 p-3">
                <p class="text-xs text-slate-400">Specialist</p>
                <p class="text-sm font-bold"><?php echo htmlspecialchars($specialist_name); ?></p>
            </div>
            <div class="rounded-xl border border-slate-700 bg-slate-900/60 p-3">
                <p class="text-xs text-slate-400">Session Slot</p>
                <p class="text-sm font-bold">
                    <?php echo htmlspecialchars((string)($athlete['appointment_date'] ?? '—')); ?>
                    <?php echo htmlspecialchars((string)($athlete['appointment_time'] ?? '')); ?>
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <section class="lg:col-span-5 rounded-2xl border border-slate-700 bg-slate-900/70 overflow-hidden">
                <div class="p-4 border-b border-slate-700">
                    <h2 class="text-base font-black">Reports History</h2>
                    <p class="text-xs text-slate-400 mt-1">Past SnC reports for this athlete.</p>
                </div>
                <div class="p-4 space-y-3 max-h-[72vh] overflow-y-auto">
                    <?php if (empty($snc_history)): ?>
                        <div class="rounded-xl border border-slate-700 bg-slate-800/60 p-3 text-xs text-slate-400">No previous SnC reports found for this athlete.</div>
                    <?php else: ?>
                        <?php foreach ($snc_history as $h): ?>
                            <article class="rounded-xl border border-slate-700 bg-slate-800/60 p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-xs font-bold text-blue-300 uppercase"><?php echo htmlspecialchars((string)$h['training_type']); ?></p>
                                    <p class="text-[11px] text-slate-400"><?php echo htmlspecialchars((string)$h['created_at']); ?></p>
                                </div>
                                <p class="text-xs text-slate-300 mt-1">
                                    Duration: <?php echo (int)($h['duration_mins'] ?? 0); ?> mins |
                                    RPE: <?php echo (int)($h['session_rpe'] ?? 0); ?> |
                                    Load: <?php echo (int)($h['session_load'] ?? 0); ?>
                                </p>
                                <?php if (!empty($h['intensity'])): ?>
                                    <p class="text-xs text-slate-300 mt-1">Intensity: <?php echo htmlspecialchars((string)$h['intensity']); ?></p>
                                <?php endif; ?>
                                <?php if (!empty($h['performance_metrics']) && is_array($h['performance_metrics'])): ?>
                                    <div class="mt-2 text-xs text-slate-300">
                                        <p class="text-slate-400 mb-1">Metrics:</p>
                                        <?php foreach ($h['performance_metrics'] as $k => $v): ?>
                                            <?php
                                                if ($v === null || $v === '' || $v === 0 || $v === '0') {
                                                    continue;
                                                }
                                                $label = ucwords(str_replace('_', ' ', (string)$k));
                                            ?>
                                            <p><?php echo htmlspecialchars($label); ?>: <?php echo htmlspecialchars((string)$v); ?></p>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <p class="text-xs text-slate-300 mt-2">
                                    Recovery - Sleep: <?php echo (int)($h['sleep_quality'] ?? 0); ?>,
                                    Fatigue: <?php echo (int)($h['fatigue_level'] ?? 0); ?>,
                                    Soreness: <?php echo (int)($h['muscle_soreness'] ?? 0); ?>
                                </p>
                                <?php if (!empty($h['coach_notes'])): ?>
                                    <p class="text-xs text-slate-300 mt-2 whitespace-pre-wrap"><?php echo htmlspecialchars((string)$h['coach_notes']); ?></p>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="lg:col-span-7">
                <div id="sncAlert" class="hidden mb-4 rounded-xl border px-4 py-3 text-sm"></div>
                <form id="sncReportForm" class="space-y-4">
            <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
            <input type="hidden" name="appointment_id" value="<?php echo (int)$appointment_id; ?>">

            <section class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4 md:p-5">
                <h2 class="text-base font-black mb-3">Session Details</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Training Type</label>
                        <select id="training_type" name="training_type" required class="w-full rounded-xl border border-slate-600 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                            <option value="">Select</option>
                            <option value="Strength">Strength</option>
                            <option value="Power">Power</option>
                            <option value="Agility">Agility</option>
                            <option value="Speed">Speed</option>
                            <option value="Endurance">Endurance</option>
                            <option value="Recovery">Recovery</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Intensity</label>
                        <input type="text" name="intensity" maxlength="80" placeholder="Low / Moderate / High" class="w-full rounded-xl border border-slate-600 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Duration (mins)</label>
                        <input id="duration_mins" name="duration_mins" type="number" min="1" max="360" required class="w-full rounded-xl border border-slate-600 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Session RPE (1-10)</label>
                        <input id="session_rpe" name="session_rpe" type="number" min="1" max="10" required class="w-full rounded-xl border border-slate-600 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs text-slate-400 mb-1">Session Load (Duration × RPE)</label>
                        <input id="session_load" name="session_load" type="number" readonly class="w-full rounded-xl border border-slate-600 bg-slate-700 text-slate-100 px-3 py-2 text-sm">
                    </div>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4 md:p-5">
                <h2 class="text-base font-black mb-3">Dynamic Performance Metrics</h2>
                <p class="text-xs text-slate-400 mb-3">Only the selected training-type block appears.</p>

                <div id="metrics_strength" class="metric-block hidden transition-all duration-300 ease-out opacity-0 -translate-y-1">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <input name="strength_1rm" type="number" step="0.01" placeholder="1RM (kg)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="strength_sets" type="number" placeholder="Sets" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="strength_reps" type="number" placeholder="Reps" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="strength_total_load" type="number" step="0.01" placeholder="Total Load (kg)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                    </div>
                </div>

                <div id="metrics_agility" class="metric-block hidden transition-all duration-300 ease-out opacity-0 -translate-y-1">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <input name="agility_t_test" type="number" step="0.01" placeholder="T-Test Time (s)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="agility_illinois" type="number" step="0.01" placeholder="Illinois Test (s)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="agility_shuttle_run" type="number" step="0.01" placeholder="Shuttle Run (s)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                    </div>
                </div>

                <div id="metrics_endurance" class="metric-block hidden transition-all duration-300 ease-out opacity-0 -translate-y-1">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <input name="endurance_vo2max" type="number" step="0.01" placeholder="Estimated VO2max" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="endurance_yoyo_level" type="text" placeholder="Yo-Yo Test Level" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="endurance_total_distance" type="number" step="0.01" placeholder="Total Distance (m)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                    </div>
                </div>

                <div id="metrics_speed_power" class="metric-block hidden transition-all duration-300 ease-out opacity-0 -translate-y-1">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <input name="speed_10m_time" type="number" step="0.01" placeholder="10m Sprint Time (s)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="speed_30m_time" type="number" step="0.01" placeholder="30m Sprint Time (s)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="power_vertical_jump" type="number" step="0.01" placeholder="Vertical Jump (cm)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                        <input name="power_output" type="number" step="0.01" placeholder="Power Output (W)" class="rounded-xl border border-slate-600 bg-slate-800 px-3 py-2 text-sm">
                    </div>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4 md:p-5">
                <h2 class="text-base font-black mb-3">Recovery Status</h2>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Sleep Quality (1-10): <span id="sleep_quality_val">5</span></label>
                        <input id="sleep_quality" name="sleep_quality" type="range" min="1" max="10" value="5" class="w-full accent-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Fatigue Level (1-10): <span id="fatigue_level_val">5</span></label>
                        <input id="fatigue_level" name="fatigue_level" type="range" min="1" max="10" value="5" class="w-full accent-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Muscle Soreness (1-10): <span id="muscle_soreness_val">5</span></label>
                        <input id="muscle_soreness" name="muscle_soreness" type="range" min="1" max="10" value="5" class="w-full accent-blue-500">
                    </div>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-700 bg-slate-900/70 p-4 md:p-5">
                <h2 class="text-base font-black mb-3">Coach Notes</h2>
                <textarea name="coach_notes" rows="4" placeholder="Observations on technique, fatigue, minor tweaks..." class="w-full rounded-xl border border-slate-600 bg-slate-800 text-slate-100 px-3 py-2 text-sm"></textarea>
            </section>

            <div class="flex justify-end">
                <button id="saveBtn" type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-sm transition">
                    Save &amp; Finalize SnC Report
                </button>
            </div>
                </form>
            </section>
        </div>
    </div>

    <script>
    (function() {
        var form = document.getElementById('sncReportForm');
        var trainingType = document.getElementById('training_type');
        var duration = document.getElementById('duration_mins');
        var rpe = document.getElementById('session_rpe');
        var load = document.getElementById('session_load');
        var alertBox = document.getElementById('sncAlert');
        var saveBtn = document.getElementById('saveBtn');

        var blockMap = {
            Strength: 'metrics_strength',
            Agility: 'metrics_agility',
            Endurance: 'metrics_endurance',
            Speed: 'metrics_speed_power',
            Power: 'metrics_speed_power',
            Recovery: 'metrics_speed_power'
        };

        function showAlert(type, msg) {
            alertBox.classList.remove('hidden', 'border-red-300', 'text-red-700', 'bg-red-50', 'border-emerald-300', 'text-emerald-700', 'bg-emerald-50');
            if (type === 'error') {
                alertBox.classList.add('border-red-300', 'text-red-700', 'bg-red-50');
            } else {
                alertBox.classList.add('border-emerald-300', 'text-emerald-700', 'bg-emerald-50');
            }
            alertBox.textContent = msg;
        }

        function hideBlocks() {
            document.querySelectorAll('.metric-block').forEach(function(el) {
                el.classList.add('hidden', 'opacity-0', '-translate-y-1');
            });
        }

        function showBlockByTrainingType() {
            hideBlocks();
            var key = trainingType.value || '';
            var id = blockMap[key];
            if (!id) return;
            var block = document.getElementById(id);
            if (!block) return;
            block.classList.remove('hidden');
            requestAnimationFrame(function() {
                block.classList.remove('opacity-0', '-translate-y-1');
            });
        }

        function updateLoad() {
            var d = parseInt(duration.value || '0', 10);
            var s = parseInt(rpe.value || '0', 10);
            load.value = (d > 0 && s > 0) ? String(d * s) : '';
        }

        ['sleep_quality', 'fatigue_level', 'muscle_soreness'].forEach(function(id) {
            var input = document.getElementById(id);
            var label = document.getElementById(id + '_val');
            if (!input || !label) return;
            input.addEventListener('input', function() { label.textContent = input.value; });
        });

        trainingType.addEventListener('change', showBlockByTrainingType);
        duration.addEventListener('input', updateLoad);
        rpe.addEventListener('input', updateLoad);
        updateLoad();

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            saveBtn.disabled = true;
            var fd = new FormData(form);
            fetch('save_snc_report.php', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.ok) {
                        showAlert('error', data.message || 'Could not save SnC report.');
                        saveBtn.disabled = false;
                        return;
                    }
                    showAlert('ok', data.message || 'SnC report saved.');
                    setTimeout(function() {
                        window.location.href = data.redirect || 'specialist_dashboard.php#specialist';
                    }, 700);
                })
                .catch(function() {
                    showAlert('error', 'Request failed.');
                    saveBtn.disabled = false;
                });
        });
    })();
    </script>
</body>
</html>


<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
rbac_require_it_console_access();
require_once __DIR__ . '/includes/leave_policy_settings.php';

$success_msg = '';
$error_msg = '';

$servername = 'localhost';
$username = 'ilitmysport_admin';
$password = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->query("SET time_zone = '+05:30'");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance_calendar_cycle'])) {
    $m = (int)($_POST['leave_cycle_start_month'] ?? 4);
    $d = (int)($_POST['leave_cycle_start_day'] ?? 1);
    if ($m < 1 || $m > 12) {
        $error_msg = 'Month must be between 1 and 12.';
    } elseif ($d < 1 || $d > 31) {
        $error_msg = 'Day must be between 1 and 31.';
    } else {
        $settings = leave_policy_get_settings($conn);
        $settings['leave_cycle_start_month'] = $m;
        $settings['leave_cycle_start_day'] = $d;
        if (leave_policy_save_settings($conn, $settings, (int)($_SESSION['user_id'] ?? 0))) {
            $success_msg = 'Leave and attendance calendar cycle updated. EL accrual, carry-forward, and SL windows now use the new anchor date.';
        } else {
            $error_msg = 'Could not save calendar cycle.';
        }
    }
}

$leave_policy = leave_policy_get_settings($conn);
$cycle_month = (int)($leave_policy['leave_cycle_start_month'] ?? 4);
$cycle_day = (int)($leave_policy['leave_cycle_start_day'] ?? 1);
$leave_year_bounds = leave_policy_leave_year_bounds(date('Y-m-d'), $leave_policy);
$leave_year_label = leave_policy_format_leave_cycle_range($leave_year_bounds);
$anchor_phrase = leave_policy_cycle_anchor_phrase($leave_policy);
$conn->close();

$it_nav_active = 'leave_calendar_cycle';
$it_on_dashboard = false;
$page_title = 'Leave calendar cycle';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> — IT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Leave calendar cycle';
        $it_header_subtitle = 'Set the annual start date used for leave years, EL accrual, carry-forward, and SL quotas.';
        $it_header_extra = '<a href="it_attendance.php#leave-policies" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all">Leave policy</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6">
            <?php if ($success_msg !== ''): ?>
                <div class="mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg !== ''): ?>
                <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <div class="max-w-2xl bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100">
                    <h2 class="text-lg font-black text-slate-800">Cycle anchor</h2>
                    <p class="text-slate-500 text-sm mt-2">Each leave year runs from this month and day (inclusive) until the day before the same anchor next year. Default is 1 April (April–March cycle).</p>
                    <p class="text-sm text-slate-700 mt-4"><span class="font-semibold text-slate-500">Current leave year:</span> <?php echo htmlspecialchars($leave_year_label !== '' ? $leave_year_label : '—'); ?></p>
                    <p class="text-xs text-slate-500 mt-1">Anchor each year: <?php echo htmlspecialchars($anchor_phrase); ?></p>
                </div>
                <form method="post" class="p-6 space-y-6">
                    <input type="hidden" name="save_attendance_calendar_cycle" value="1">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="leave_cycle_start_month" class="block text-slate-600 text-sm font-semibold mb-1">Start month</label>
                            <select name="leave_cycle_start_month" id="leave_cycle_start_month" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 focus:ring-2 focus:ring-blue-500 outline-none">
                                <?php
                                for ($mi = 1; $mi <= 12; $mi++) {
                                    $tsm = mktime(0, 0, 0, $mi, 1, 2020);
                                    $ml = $tsm !== false ? date('F', $tsm) : (string)$mi;
                                    $sel = $mi === $cycle_month ? ' selected' : '';
                                    echo '<option value="' . $mi . '"' . $sel . '>' . htmlspecialchars($ml) . '</option>';
                                }
                                ?>
                            </select>
                        </div>
                        <div>
                            <label for="leave_cycle_start_day" class="block text-slate-600 text-sm font-semibold mb-1">Start day</label>
                            <input type="number" name="leave_cycle_start_day" id="leave_cycle_start_day" min="1" max="31" value="<?php echo (int)$cycle_day; ?>" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Quick presets</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="preset-cycle px-3 py-2 text-xs font-bold rounded-xl border border-slate-200 bg-slate-50 text-slate-700 hover:bg-blue-50 hover:border-blue-200 hover:text-blue-700 transition" data-m="4" data-d="1">1 April</button>
                            <button type="button" class="preset-cycle px-3 py-2 text-xs font-bold rounded-xl border border-slate-200 bg-slate-50 text-slate-700 hover:bg-blue-50 hover:border-blue-200 hover:text-blue-700 transition" data-m="1" data-d="1">1 January</button>
                            <button type="button" class="preset-cycle px-3 py-2 text-xs font-bold rounded-xl border border-slate-200 bg-slate-50 text-slate-700 hover:bg-blue-50 hover:border-blue-200 hover:text-blue-700 transition" data-m="7" data-d="1">1 July</button>
                        </div>
                    </div>
                    <p class="text-xs text-slate-500 leading-relaxed">Invalid days (for example 31 February) are clamped to the last day of the month when you save. Full policy text and numeric thresholds are still edited under <a href="it_attendance.php#leave-policies" class="text-blue-600 font-semibold hover:underline">Attendance → Leave policies</a>.</p>
                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        <button type="submit" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-sm font-bold shadow-sm transition">Save calendar cycle</button>
                        <a href="it_attendance.php" class="text-sm font-semibold text-slate-500 hover:text-blue-600">← Attendance registry</a>
                    </div>
                </form>
            </div>
        </div>
    </main>
    <script>
        document.querySelectorAll('.preset-cycle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var m = document.getElementById('leave_cycle_start_month');
                var d = document.getElementById('leave_cycle_start_day');
                if (m && d) {
                    m.value = btn.getAttribute('data-m') || '4';
                    d.value = btn.getAttribute('data-d') || '1';
                }
            });
        });
    </script>
</body>
</html>

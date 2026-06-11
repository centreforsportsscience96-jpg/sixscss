<?php
declare(strict_types=1);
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
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+05:30'");
leave_policy_ensure_quota_table($conn);

// 1. Handle Calendar Cycle Post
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

// 2. Fetch data for Calendar Cycle
$leave_policy = leave_policy_get_settings($conn);
$cycle_month = (int)($leave_policy['leave_cycle_start_month'] ?? 4);
$cycle_day = (int)($leave_policy['leave_cycle_start_day'] ?? 1);
$leave_year_bounds = leave_policy_leave_year_bounds(date('Y-m-d'), $leave_policy);
$leave_year_label = leave_policy_format_leave_cycle_range($leave_year_bounds);
$anchor_phrase = leave_policy_cycle_anchor_phrase($leave_policy);

$global_cycle_label = $leave_year_label;

// 3. Fetch data for Probation Cycles
$staff = [];
$sql_probation = "SELECT u.id,
               COALESCE(NULLIF(TRIM(up.full_name), ''), NULLIF(TRIM(u.full_name), ''), u.username) AS display_name,
               u.role,
               COALESCE(d.name, '') AS department_name,
               q.el_acc_start_override AS probation_start
        FROM users u
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN consultant_leave_quotas q ON q.user_id = u.id
        WHERE u.role IN ('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'Centre Head', 'IT Support', 'Super Admin')
        ORDER BY FIELD(u.role, 'Super Admin', 'IT Support', 'Centre Head', 'Department Head', 'Specialist', 'Admin', 'Frontdesk'), display_name ASC, u.username ASC";
$res_probation = $conn->query($sql_probation);
if ($res_probation) {
    while ($row = $res_probation->fetch_assoc()) {
        $uid = (int)$row['id'];
        $prob = trim((string)($row['probation_start'] ?? ''));
        $bounds = leave_policy_user_leave_year_bounds($conn, $uid, date('Y-m-d'), $leave_policy);
        $row['personal_cycle_label'] = ($prob !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $prob))
            ? leave_policy_format_leave_cycle_range($bounds)
            : '';
        $staff[] = $row;
    }
}

// 4. Fetch data for Complimentary Leave
$specialists = [];
$sql_cmpl = "SELECT u.id,
               COALESCE(NULLIF(TRIM(up.full_name), ''), NULLIF(TRIM(u.full_name), ''), u.username) AS display_name,
               u.role,
               COALESCE(d.name, '') AS department_name,
               COALESCE(q.cmpl_balance, 0) AS cmpl_balance,
               q.cmpl_balance_expires_at
        FROM users u
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN consultant_leave_quotas q ON q.user_id = u.id
        WHERE u.role IN ('Specialist', 'Centre Head', 'Department Head', 'IT Support')
        ORDER BY FIELD(u.role, 'IT Support', 'Specialist', 'Centre Head', 'Department Head'), display_name ASC, u.username ASC";
$res_cmpl = $conn->query($sql_cmpl);
if ($res_cmpl) {
    while ($row = $res_cmpl->fetch_assoc()) {
        $specialists[] = $row;
    }
}
$conn->close();

$it_nav_active = 'leave_management';
$it_on_dashboard = false;
$page_title = 'Leave Management';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> — IT Support</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', system-ui, sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Leave Management';
        $it_header_subtitle = 'Configure global calendar cycle start dates, staff probation personal cycles, and complimentary leave settings.';
        $it_header_extra = '<a href="it_attendance.php#leave-policies" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all">Leave Policies</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6">
            <?php if ($success_msg !== ''): ?>
                <div class="max-w-5xl mx-auto mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg !== ''): ?>
                <div class="max-w-5xl mx-auto mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <!-- Global Toast/Alert box for AJAX updates -->
            <div id="ajaxAlert" class="hidden max-w-5xl mx-auto mb-4 p-4 rounded-xl border text-sm font-semibold"></div>

            <!-- Beautiful Premium Tabs -->
            <div class="max-w-5xl mx-auto mb-6 bg-white/60 backdrop-blur-md p-1.5 rounded-2xl border border-slate-200 flex gap-2">
                <button onclick="switchTab('calendar')" id="tab-btn-calendar" class="flex-1 py-3 px-4 rounded-xl font-bold text-sm transition-all focus:outline-none flex items-center justify-center gap-2">
                    🗓️ Leave Calendar Cycle
                </button>
                <button onclick="switchTab('probation')" id="tab-btn-probation" class="flex-1 py-3 px-4 rounded-xl font-bold text-sm transition-all focus:outline-none flex items-center justify-center gap-2">
                    ⏳ Probation Cycles
                </button>
                <button onclick="switchTab('complimentary')" id="tab-btn-complimentary" class="flex-1 py-3 px-4 rounded-xl font-bold text-sm transition-all focus:outline-none flex items-center justify-center gap-2">
                    🎁 Complimentary Leave
                </button>
            </div>

            <!-- Tab Content 1: Leave Calendar Cycle -->
            <div id="tab-pane-calendar" class="tab-pane hidden max-w-5xl mx-auto">
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-200 bg-slate-50">
                        <h2 class="text-lg font-black text-slate-800">Cycle Anchor</h2>
                        <p class="text-slate-500 text-sm mt-2">Each leave year runs from this month and day (inclusive) until the day before the same anchor next year. Default is 1 April (April–March cycle).</p>
                        <div class="mt-4 p-4 bg-blue-50/50 border border-blue-100 rounded-xl text-sm">
                            <p class="text-slate-700"><span class="font-semibold text-slate-500">Current leave year:</span> <?php echo htmlspecialchars($leave_year_label !== '' ? $leave_year_label : '—'); ?></p>
                            <p class="text-xs text-slate-500 mt-1">Anchor each year: <?php echo htmlspecialchars($anchor_phrase); ?></p>
                        </div>
                    </div>
                    <form method="post" action="it_leave_management.php?tab=calendar" class="p-6 space-y-6">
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

            <!-- Tab Content 2: Probation Cycles -->
            <div id="tab-pane-probation" class="tab-pane hidden max-w-5xl mx-auto">
                <div class="mb-4 p-4 rounded-xl bg-white border border-slate-200 text-sm text-slate-600">
                    <p>Organisation leave year (everyone else): <strong class="text-slate-800"><?php echo htmlspecialchars($global_cycle_label !== '' ? $global_cycle_label : '—'); ?></strong>.</p>
                    <p class="mt-2">Set a <strong>cycle start date</strong> per person to start their own anniversary cycle from that day. Earned leave accrues from present attendance on and after that date only; carry-forward from before probation is not applied. Clear the date to return them to the global cycle.</p>
                </div>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm text-slate-600">Use <strong>YYYY-MM-DD</strong> or <strong>DD-MM-YYYY</strong>. Leave blank and save to clear probation.</p>
                        <button type="button" id="saveAllProbation" class="px-5 py-2 bg-blue-600 text-white text-sm font-bold rounded-xl hover:bg-blue-700 shadow-sm transition">Save probation cycles</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                                    <th class="px-6 py-3.5">Staff</th>
                                    <th class="px-6 py-3.5">Role</th>
                                    <th class="px-6 py-3.5">Department</th>
                                    <th class="px-6 py-3.5 w-44">Cycle start</th>
                                    <th class="px-6 py-3.5">Personal cycle</th>
                                    <th class="px-6 py-3.5 w-24"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($staff as $sp): ?>
                                <?php
                                $uid = (int)$sp['id'];
                                $probRaw = trim((string)($sp['probation_start'] ?? ''));
                                $probDisplay = ($probRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $probRaw))
                                    ? date('d-m-Y', strtotime($probRaw))
                                    : '';
                                ?>
                                <tr class="hover:bg-slate-50/80 transition-colors" data-user-id="<?php echo $uid; ?>">
                                    <td class="px-6 py-4 font-semibold text-slate-800"><?php echo htmlspecialchars((string)$sp['display_name']); ?></td>
                                    <td class="px-6 py-4 text-slate-600"><?php echo htmlspecialchars((string)$sp['role']); ?></td>
                                    <td class="px-6 py-4 text-slate-500"><?php echo htmlspecialchars((string)($sp['department_name'] ?: '—')); ?></td>
                                    <td class="px-6 py-4">
                                        <input type="text" class="prob-start-input w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 outline-none transition" placeholder="e.g. 15-06-2026" value="<?php echo htmlspecialchars($probDisplay); ?>" data-original="<?php echo htmlspecialchars($probDisplay); ?>">
                                    </td>
                                    <td class="px-6 py-4 text-slate-500 prob-cycle-label"><?php echo htmlspecialchars((string)($sp['personal_cycle_label'] ?: '—')); ?></td>
                                    <td class="px-6 py-4 text-right">
                                        <?php if ($probDisplay !== ''): ?>
                                        <button type="button" class="prob-clear-btn text-xs font-bold text-red-600 hover:text-red-800 transition">Clear</button>
                                        <?php else: ?>
                                        <button type="button" class="prob-clear-btn text-xs font-bold text-slate-400 hover:text-red-600 transition hidden">Clear</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Tab Content 3: Complimentary Leave -->
            <div id="tab-pane-complimentary" class="tab-pane hidden max-w-5xl mx-auto">
                <div class="mb-4 p-4 rounded-xl bg-white border border-slate-200 text-sm text-slate-600">
                    <p>Enter days per person and click <strong>Save complimentary leave</strong>. Each save sets a new 1-month expiry. Unused balance is cleared after expiry. Balance is deducted when they apply and restored if rejected.</p>
                </div>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm text-slate-600">Complimentary leave allocations expire 1 month after you save them.</p>
                        <button type="button" id="saveAllCmpl" class="px-5 py-2 bg-blue-600 text-white text-sm font-bold rounded-xl hover:bg-blue-700 shadow-sm transition">Save complimentary leave</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                                    <th class="px-6 py-3.5">Staff</th>
                                    <th class="px-6 py-3.5">Role</th>
                                    <th class="px-6 py-3.5">Department</th>
                                    <th class="px-6 py-3.5 w-40">Complimentary days</th>
                                    <th class="px-6 py-3.5">Expires</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($specialists as $sp): ?>
                                <?php
                                $spBal = (float)($sp['cmpl_balance'] ?? 0);
                                $spExp = trim((string)($sp['cmpl_balance_expires_at'] ?? ''));
                                $spExpired = $spBal > 0 && $spExp !== '' && leave_policy_cmpl_is_expired($spExp);
                                ?>
                                <tr class="hover:bg-slate-50/80 transition-colors">
                                    <td class="px-6 py-4 font-semibold text-slate-800"><?php echo htmlspecialchars((string)($sp['display_name'] ?? '')); ?></td>
                                    <td class="px-6 py-4 text-slate-600"><?php echo htmlspecialchars((string)($sp['role'] ?? '')); ?></td>
                                    <td class="px-6 py-4 text-slate-600"><?php echo htmlspecialchars((string)($sp['department_name'] ?? '')); ?></td>
                                    <td class="px-6 py-4">
                                        <input type="number" min="0" max="99" step="0.5"
                                               class="cmpl-input w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition"
                                               data-user-id="<?php echo (int)($sp['id'] ?? 0); ?>"
                                               value="<?php echo htmlspecialchars(rtrim(rtrim(number_format($spBal, 2, '.', ''), '0'), '.')); ?>">
                                    </td>
                                    <td class="px-6 py-4 text-sm <?php echo $spExpired ? 'text-rose-600 font-semibold' : 'text-slate-600'; ?>">
                                        <?php if ($spBal <= 0): ?>
                                            —
                                        <?php elseif ($spExp === ''): ?>
                                            On next save (+1 month)
                                        <?php elseif ($spExpired): ?>
                                            Expired <?php echo htmlspecialchars(date('j M Y, g:i A', strtotime($spExp))); ?>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars(date('j M Y, g:i A', strtotime($spExp))); ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($specialists)): ?>
                                <tr><td colspan="5" class="px-6 py-10 text-center text-slate-500">No staff found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <script>
        // Tab switching logic
        function switchTab(tabId) {
            document.querySelectorAll('.tab-pane').forEach(el => el.classList.add('hidden'));
            document.getElementById('tab-pane-' + tabId).classList.remove('hidden');

            const activeBtnClass = "bg-blue-600 text-white shadow-sm shadow-blue-500/20 hover:bg-blue-700";
            const inactiveBtnClass = "text-slate-600 hover:bg-slate-100 hover:text-slate-800";

            ['calendar', 'probation', 'complimentary'].forEach(id => {
                const btn = document.getElementById('tab-btn-' + id);
                if (id === tabId) {
                    btn.className = `flex-1 py-3 px-4 rounded-xl font-bold text-sm transition-all focus:outline-none flex items-center justify-center gap-2 ${activeBtnClass}`;
                } else {
                    btn.className = `flex-1 py-3 px-4 rounded-xl font-bold text-sm transition-all focus:outline-none flex items-center justify-center gap-2 ${inactiveBtnClass}`;
                }
            });

            // Update URL query parameters dynamically
            const url = new URL(window.location);
            url.searchParams.set('tab', tabId);
            window.history.pushState({}, '', url);
        }

        // Initialize active tab based on query param
        document.addEventListener('DOMContentLoaded', () => {
            const params = new URLSearchParams(window.location.search);
            let tab = params.get('tab') || 'calendar';
            if (!['calendar', 'probation', 'complimentary'].includes(tab)) {
                tab = 'calendar';
            }
            switchTab(tab);
        });

        // Toast/Alert helpers
        const alertBox = document.getElementById('ajaxAlert');
        function showAlert(message, isSuccess = true) {
            alertBox.textContent = message;
            alertBox.classList.remove('hidden');
            if (isSuccess) {
                alertBox.className = "max-w-5xl mx-auto mb-4 p-4 rounded-xl border text-sm font-semibold bg-emerald-50 border-emerald-200 text-emerald-700";
            } else {
                alertBox.className = "max-w-5xl mx-auto mb-4 p-4 rounded-xl border text-sm font-semibold bg-red-50 border-red-200 text-red-700";
            }
            // Auto hide after 5 seconds
            setTimeout(() => {
                alertBox.classList.add('hidden');
            }, 5000);
        }

        // Calendar presets listeners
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

        // Probation Cycles clear/save logic
        document.querySelectorAll('.prob-clear-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var row = btn.closest('tr');
                var inp = row ? row.querySelector('.prob-start-input') : null;
                if (inp) {
                    inp.value = '';
                }
            });
        });

        document.getElementById('saveAllProbation').addEventListener('click', function () {
            var rows = [];
            document.querySelectorAll('#tab-pane-probation tbody tr[data-user-id]').forEach(function (tr) {
                var uid = parseInt(tr.getAttribute('data-user-id'), 10);
                var inp = tr.querySelector('.prob-start-input');
                if (!uid || !inp) return;
                var val = (inp.value || '').trim();
                var orig = (inp.getAttribute('data-original') || '').trim();
                if (val === orig) return;
                rows.push({ user_id: uid, probation_start: val, clear: val === '' });
            });
            if (!rows.length) {
                showAlert('No changes to save.', false);
                return;
            }
            var btn = document.getElementById('saveAllProbation');
            btn.disabled = true;
            fetch('ajax_it_save_probation_cycle.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ rows: rows })
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                btn.disabled = false;
                showAlert(data.message || (data.ok ? 'Saved.' : 'Error'), !!data.ok);
                if (data.ok) {
                    setTimeout(function () { location.reload(); }, 900);
                }
            })
            .catch(function () { 
                btn.disabled = false;
                showAlert('Request failed.', false); 
            });
        });

        // Complimentary Leave save logic
        document.getElementById('saveAllCmpl').addEventListener('click', function() {
            var rows = [];
            document.querySelectorAll('.cmpl-input').forEach(function(inp) {
                var uid = parseInt(inp.getAttribute('data-user-id'), 10);
                if (uid > 0) {
                    rows.push({ user_id: uid, cmpl_balance: inp.value });
                }
            });
            var btn = document.getElementById('saveAllCmpl');
            btn.disabled = true;
            fetch('ajax_it_save_complimentary_leave.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json; charset=UTF-8' },
                body: JSON.stringify({ balances: rows }),
                credentials: 'same-origin'
            }).then(function(r) { return r.json(); }).then(function(d) {
                btn.disabled = false;
                showAlert(d.message || (d.ok ? 'Saved.' : 'Save failed.'), !!d.ok);
                if (d.ok) {
                    setTimeout(function () { location.reload(); }, 900);
                }
            }).catch(function() {
                btn.disabled = false;
                showAlert('Network error.', false);
            });
        });
    </script>
</body>
</html>

<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();
require_once __DIR__ . '/includes/leave_policy_settings.php';

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+05:30'");
leave_policy_ensure_quota_table($conn);

$leave_policy = leave_policy_get_settings($conn);
$global_cycle_label = leave_policy_format_leave_cycle_range(
    leave_policy_leave_year_bounds(date('Y-m-d'), $leave_policy)
);

$staff = [];
$sql = "SELECT u.id,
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
$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $uid = (int)$row['id'];
        $prob = trim((string)($row['probation_start'] ?? ''));
        $bounds = leave_policy_user_leave_year_bounds($conn, $uid, date('Y-m-d'), $leave_policy);
        $row['personal_cycle_label'] = ($prob !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $prob))
            ? leave_policy_format_leave_cycle_range($bounds)
            : '';
        $staff[] = $row;
    }
}
$conn->close();

$it_nav_active = 'probation_cycles';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Probation / personal cycle — IT Support</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: Inter, system-ui, sans-serif; }</style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden">
    <?php include __DIR__ . '/includes/it_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php
        $it_header_title = 'Probation / personal cycle';
        $it_header_subtitle = 'For staff on probation, set when their leave year and earned-leave accrual begin. Attendance before that date does not count toward EL.';
        $it_header_extra = '<a href="it_leave_calendar_cycle.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 rounded-lg font-bold text-xs shadow-sm transition-all">Global calendar cycle</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>
        <div class="flex-1 overflow-y-auto p-4 md:p-8">
            <div class="max-w-5xl mx-auto mb-4 p-4 rounded-xl bg-white/90 border border-slate-200 text-sm text-slate-600">
                <p>Organisation leave year (everyone else): <strong class="text-slate-800"><?php echo htmlspecialchars($global_cycle_label !== '' ? $global_cycle_label : '—'); ?></strong>.</p>
                <p class="mt-2">Set a <strong>cycle start date</strong> per person to start their own anniversary cycle from that day. Earned leave accrues from present attendance on and after that date only; carry-forward from before probation is not applied. Clear the date to return them to the global cycle.</p>
            </div>
            <div class="bg-white/90 border border-slate-200 rounded-2xl shadow-sm overflow-hidden max-w-5xl mx-auto">
                <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-slate-600">Use <strong>YYYY-MM-DD</strong> or <strong>DD-MM-YYYY</strong>. Leave blank and save to clear probation.</p>
                    <button type="button" id="saveAllProbation" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-bold hover:bg-blue-500">Save all</button>
                </div>
                <p id="probSaveMsg" class="hidden px-5 py-2 text-sm font-semibold"></p>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                                <th class="px-4 py-3">Staff</th>
                                <th class="px-4 py-3">Role</th>
                                <th class="px-4 py-3">Department</th>
                                <th class="px-4 py-3 w-44">Cycle start</th>
                                <th class="px-4 py-3">Personal cycle</th>
                                <th class="px-4 py-3 w-24"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($staff as $sp): ?>
                            <?php
                            $uid = (int)$sp['id'];
                            $probRaw = trim((string)($sp['probation_start'] ?? ''));
                            $probDisplay = ($probRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $probRaw))
                                ? date('d-m-Y', strtotime($probRaw))
                                : '';
                            ?>
                            <tr class="border-b border-slate-100 hover:bg-slate-50/80" data-user-id="<?php echo $uid; ?>">
                                <td class="px-4 py-3 font-semibold text-slate-800"><?php echo htmlspecialchars((string)$sp['display_name']); ?></td>
                                <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)$sp['role']); ?></td>
                                <td class="px-4 py-3 text-slate-500"><?php echo htmlspecialchars((string)($sp['department_name'] ?: '—')); ?></td>
                                <td class="px-4 py-3">
                                    <input type="text" class="prob-start-input w-full px-3 py-2 border border-slate-200 rounded-lg text-sm" placeholder="e.g. 15-06-2026" value="<?php echo htmlspecialchars($probDisplay); ?>" data-original="<?php echo htmlspecialchars($probDisplay); ?>">
                                </td>
                                <td class="px-4 py-3 text-slate-500 prob-cycle-label"><?php echo htmlspecialchars((string)($sp['personal_cycle_label'] ?: '—')); ?></td>
                                <td class="px-4 py-3">
                                    <?php if ($probDisplay !== ''): ?>
                                    <button type="button" class="prob-clear-btn text-xs font-bold text-red-600 hover:text-red-800">Clear</button>
                                    <?php else: ?>
                                    <button type="button" class="prob-clear-btn text-xs font-bold text-slate-400 hover:text-red-600 hidden">Clear</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
    <script>
    (function () {
        var msg = document.getElementById('probSaveMsg');
        function showMsg(text, ok) {
            if (!msg) return;
            msg.textContent = text;
            msg.className = 'px-5 py-2 text-sm font-semibold ' + (ok ? 'text-emerald-700 bg-emerald-50' : 'text-red-700 bg-red-50');
            msg.classList.remove('hidden');
        }
        document.querySelectorAll('.prob-clear-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var row = btn.closest('tr');
                var inp = row ? row.querySelector('.prob-start-input') : null;
                if (inp) inp.value = '';
            });
        });
        document.getElementById('saveAllProbation').addEventListener('click', function () {
            var rows = [];
            document.querySelectorAll('tbody tr[data-user-id]').forEach(function (tr) {
                var uid = parseInt(tr.getAttribute('data-user-id'), 10);
                var inp = tr.querySelector('.prob-start-input');
                if (!uid || !inp) return;
                var val = (inp.value || '').trim();
                var orig = (inp.getAttribute('data-original') || '').trim();
                if (val === orig) return;
                rows.push({ user_id: uid, probation_start: val, clear: val === '' });
            });
            if (!rows.length) {
                showMsg('No changes to save.', false);
                return;
            }
            fetch('ajax_it_save_probation_cycle.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ rows: rows })
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                showMsg(data.message || (data.ok ? 'Saved.' : 'Error'), !!data.ok);
                if (data.ok) {
                    setTimeout(function () { location.reload(); }, 900);
                }
            })
            .catch(function () { showMsg('Request failed.', false); });
        });
    })();
    </script>
</body>
</html>

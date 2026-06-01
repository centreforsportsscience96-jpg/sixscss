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
leave_policy_ensure_quota_table($conn);

$specialists = [];
$sql = "SELECT u.id,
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
$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $specialists[] = $row;
    }
}
$conn->close();

$it_nav_active = 'complimentary_leave';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complimentary leave — IT Support</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: Inter, system-ui, sans-serif; }</style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden">
    <?php include __DIR__ . '/includes/it_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php
        $it_header_title = 'Complimentary Leave';
        $it_header_subtitle = 'Set complimentary leave days for specialists and IT Support staff. Each allocation expires 1 month after you save it.';
        $it_header_extra = '<a href="it_attendance.php#leave-policies" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 rounded-lg font-bold text-xs shadow-sm transition-all">Leave policies</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>
        <div class="flex-1 overflow-y-auto p-4 md:p-8">
            <div class="bg-white/90 border border-slate-200 rounded-2xl shadow-sm overflow-hidden max-w-5xl mx-auto">
                <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-slate-600">Enter days per person and click <strong>Save all</strong>. Each save sets a new 1-month expiry. Unused balance is cleared after expiry. Balance is deducted when they apply and restored if rejected.</p>
                    <button type="button" id="saveAllCmpl" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-bold hover:bg-blue-500">Save all</button>
                </div>
                <p id="cmplSaveMsg" class="hidden px-5 py-2 text-sm font-semibold"></p>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                                <th class="px-4 py-3">Staff</th>
                                <th class="px-4 py-3">Role</th>
                                <th class="px-4 py-3">Department</th>
                                <th class="px-4 py-3 w-40">Complimentary days</th>
                                <th class="px-4 py-3">Expires</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($specialists as $sp): ?>
                            <?php
                            $spBal = (float)($sp['cmpl_balance'] ?? 0);
                            $spExp = trim((string)($sp['cmpl_balance_expires_at'] ?? ''));
                            $spExpired = $spBal > 0 && $spExp !== '' && leave_policy_cmpl_is_expired($spExp);
                            ?>
                            <tr class="border-b border-slate-100 hover:bg-slate-50/80">
                                <td class="px-4 py-2 font-semibold"><?php echo htmlspecialchars((string)($sp['display_name'] ?? '')); ?></td>
                                <td class="px-4 py-2 text-slate-600"><?php echo htmlspecialchars((string)($sp['role'] ?? '')); ?></td>
                                <td class="px-4 py-2 text-slate-600"><?php echo htmlspecialchars((string)($sp['department_name'] ?? '')); ?></td>
                                <td class="px-4 py-2">
                                    <input type="number" min="0" max="99" step="0.5"
                                           class="cmpl-input w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none"
                                           data-user-id="<?php echo (int)($sp['id'] ?? 0); ?>"
                                           value="<?php echo htmlspecialchars(rtrim(rtrim(number_format($spBal, 2, '.', ''), '0'), '.')); ?>">
                                </td>
                                <td class="px-4 py-2 text-sm <?php echo $spExpired ? 'text-rose-600 font-semibold' : 'text-slate-600'; ?>">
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
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No staff found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
    <script>
        document.getElementById('saveAllCmpl').addEventListener('click', function() {
            var rows = [];
            document.querySelectorAll('.cmpl-input').forEach(function(inp) {
                var uid = parseInt(inp.getAttribute('data-user-id'), 10);
                if (uid > 0) {
                    rows.push({ user_id: uid, cmpl_balance: inp.value });
                }
            });
            var msg = document.getElementById('cmplSaveMsg');
            var btn = document.getElementById('saveAllCmpl');
            btn.disabled = true;
            fetch('ajax_it_save_complimentary_leave.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json; charset=UTF-8' },
                body: JSON.stringify({ balances: rows }),
                credentials: 'same-origin'
            }).then(function(r) { return r.json(); }).then(function(d) {
                btn.disabled = false;
                msg.classList.remove('hidden');
                if (d.ok) {
                    msg.textContent = d.message || 'Saved.';
                    msg.className = 'px-5 py-2 text-sm font-semibold text-emerald-600';
                } else {
                    msg.textContent = d.message || 'Save failed.';
                    msg.className = 'px-5 py-2 text-sm font-semibold text-rose-600';
                }
            }).catch(function() {
                btn.disabled = false;
                msg.classList.remove('hidden');
                msg.textContent = 'Network error.';
                msg.className = 'px-5 py-2 text-sm font-semibold text-rose-600';
            });
        });
    </script>
</body>
</html>

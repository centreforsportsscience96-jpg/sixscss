<?php
// Leave Requests page for Frontdesk (also reachable by Admin/Super Admin/Director, since they share
// the same admin_sidebar.php navigation). Top section is personal (apply for leave, own quota, own
// recent history, via includes/leave_apply_ui.php); the table below is a read-only view of EVERY
// staff member's leave applications with status, for front-desk coverage/planning visibility —
// approving/rejecting stays on the dedicated director/super-admin/it leave-management pages.
require_once __DIR__ . '/includes/session_init.php';

$active_role = rbac_session_effective_role();
if (!isset($_SESSION['is_logged_in']) || !in_array($active_role, ['Admin', 'Frontdesk', 'Front Desk', 'Admin/Frontdesk', 'Super Admin', 'Director'], true)) {
    header('Location: login.html');
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');

require_once __DIR__ . '/includes/consultant_leave_helper.php';
require_once __DIR__ . '/includes/leave_policy_settings.php';
consultant_leave_ensure_schema($conn);

$rows = [];
$q = $conn->prepare(
    "SELECT c.*, COALESCE(u.full_name, u.username) AS applicant_name, u.role AS applicant_role,
            COALESCE(ho.full_name, ho.username) AS handover_name,
            COALESCE(rv.full_name, rv.username) AS reviewed_by_name
     FROM consultant_leave_applications c
     INNER JOIN users u ON u.id = c.user_id
     LEFT JOIN users ho ON ho.id = c.handover_duties_user_id
     LEFT JOIN users rv ON rv.id = c.reviewed_by
     ORDER BY FIELD(c.status, 'pending', 'approved', 'rejected', 'withdrawn'), c.created_at DESC
     LIMIT 500"
);
if ($q) {
    $q->execute();
    $res = $q->get_result();
    while ($res && ($r = $res->fetch_assoc())) {
        $rows[] = $r;
    }
    $q->close();
}
$conn->close();
// admin_sidebar.php looks for a still-open global $conn to reuse; leaving this variable set but
// closed made it try to read a property on a closed mysqli handle, which throws a fatal on PHP
// 8.1+ (the @ suppression on that check doesn't catch mysqli's Error exceptions) — unset it so
// the sidebar cleanly falls back to opening its own connection instead.
unset($conn);

$nav_active = 'leave_requests';
$leave_apply_role = 'Frontdesk';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>My Leave Requests — ILit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <style>body { font-family: Inter, system-ui, sans-serif; }</style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <header class="bg-white/80 backdrop-blur border-b border-white/50 px-4 md:px-8 py-5 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 min-w-0">
                <button id="mobile-menu-btn" class="md:hidden text-slate-500 hover:text-[#005af5]">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                </button>
                <div class="min-w-0">
                    <h1 class="text-xl font-black tracking-tight truncate">Leave Requests</h1>
                    <p class="text-xs text-slate-500 mt-0.5">Apply for your own leave above; every staff member's leave applications and their status are listed below.</p>
                </div>
            </div>
            <a href="admin_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20 whitespace-nowrap">&larr; Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8">
            <div class="max-w-6xl mx-auto mb-6">
                <?php require_once __DIR__ . '/includes/leave_apply_ui.php'; ?>
            </div>

            <div class="max-w-6xl mx-auto mb-3">
                <h2 class="text-sm font-black uppercase tracking-wider text-slate-500">All Staff Leave Requests</h2>
            </div>
            <div class="bg-white/90 border border-slate-200 rounded-2xl shadow-sm overflow-hidden max-w-6xl mx-auto">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                                <th class="px-4 py-3">Applicant</th>
                                <th class="px-4 py-3">Type</th>
                                <th class="px-4 py-3">From</th>
                                <th class="px-4 py-3">To</th>
                                <th class="px-4 py-3">Days</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Handover</th>
                                <th class="px-4 py-3">Reviewed By</th>
                                <th class="px-4 py-3">Reason</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $R): ?>
                                <?php
                                $st = strtolower(trim((string) ($R['status'] ?? '')));
                                $statusLabel = ucfirst($st !== '' ? $st : 'pending');
                                $statusClass = 'bg-amber-50 text-amber-700 border-amber-200';
                                if ($st === 'approved') {
                                    $statusClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                                } elseif ($st === 'rejected') {
                                    $statusClass = 'bg-rose-50 text-rose-700 border-rose-200';
                                } elseif ($st === 'withdrawn') {
                                    $statusClass = 'bg-slate-100 text-slate-500 border-slate-200';
                                }
                                $rid = (int) ($R['id'] ?? 0);
                                $is_own_row = (int) ($R['user_id'] ?? 0) === $user_id;
                                ?>
                                <tr class="border-b border-slate-100 hover:bg-slate-50/80" data-leave-row="<?php echo $rid; ?>">
                                    <td class="px-4 py-3 font-semibold">
                                        <?php echo htmlspecialchars((string) ($R['applicant_name'] ?? '')); ?>
                                        <span class="block text-[10px] font-normal text-slate-400"><?php echo htmlspecialchars((string) ($R['applicant_role'] ?? '')); ?></span>
                                    </td>
                                    <td class="px-4 py-3 font-semibold"><?php echo htmlspecialchars((string) ($R['leave_type'] ?? '')); ?></td>
                                    <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string) ($R['start_date'] ?? '')); ?></td>
                                    <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string) ($R['end_date'] ?? '')); ?></td>
                                    <td class="px-4 py-3"><?php echo htmlspecialchars(leave_policy_format_days_value($R['no_of_days'] ?? 0)); ?></td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full border text-[11px] font-bold <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span>
                                    </td>
                                    <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string) ($R['handover_name'] ?? '—')); ?></td>
                                    <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string) ($R['reviewed_by_name'] ?? '—')); ?></td>
                                    <td class="px-4 py-3 text-slate-600 max-w-xs truncate" title="<?php echo htmlspecialchars((string) ($R['reason'] ?? '')); ?>"><?php echo htmlspecialchars((string) ($R['reason'] ?? '') !== '' ? (string) $R['reason'] : '—'); ?></td>
                                    <td class="px-4 py-3 text-right">
                                        <?php if ($st === 'pending' && $is_own_row): ?>
                                            <button type="button" class="btn-withdraw-leave px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 text-xs font-bold" data-id="<?php echo $rid; ?>">Withdraw</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($rows)): ?>
                                <tr><td colspan="10" class="px-4 py-10 text-center text-slate-500">No leave applications have been submitted yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.btn-withdraw-leave');
            if (!btn) return;
            var id = btn.getAttribute('data-id');
            if (!id) return;
            if (!confirm('Withdraw this pending leave application? Its quota will be restored.')) return;
            btn.disabled = true;
            btn.textContent = 'Withdrawing…';
            var fd = new FormData();
            fd.set('application_id', id);
            fetch('ajax_withdraw_leave.php', { method: 'POST', credentials: 'same-origin', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.ok) throw new Error(data.message || 'Failed to withdraw leave application.');
                    window.location.reload();
                })
                .catch(function (e) {
                    alert(e.message || 'Failed to withdraw leave application.');
                    btn.disabled = false;
                    btn.textContent = 'Withdraw';
                });
        });
    </script>
</body>
</html>

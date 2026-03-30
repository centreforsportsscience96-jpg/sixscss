<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !in_array(($_SESSION['role'] ?? ''), ['Super Admin', 'Director'], true)) {
    header('Location: login.html');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);

$rows = [];
$q = $conn->query(
    "SELECT c.*, COALESCE(u.full_name, u.username) AS applicant_name, u.role AS applicant_role
     FROM consultant_leave_applications c
     INNER JOIN users u ON u.id = c.user_id
     ORDER BY FIELD(c.status, 'pending', 'approved', 'rejected'), c.created_at DESC
     LIMIT 300"
);
if ($q) {
    while ($r = $q->fetch_assoc()) {
        $rows[] = $r;
    }
}
$conn->close();

$nav_active = 'leave_requests';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave requests — Super Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: Inter, system-ui, sans-serif; }</style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden">
    <?php include __DIR__ . '/includes/super_admin_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <header class="border-b border-white/50 bg-white/80 backdrop-blur-xl px-4 md:px-8 py-4 flex items-center gap-3 flex-shrink-0">
            <button type="button" id="mobile-menu-btn" class="md:hidden text-slate-500 hover:text-[#005af5] p-1" aria-label="Open menu">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div>
                <h1 class="text-xl md:text-2xl font-bold tracking-tight">Leave requests</h1>
                <p class="text-slate-500 text-sm">Approve or reject applications from all roles. Approved leave blocks session allocation for that staff member on the scheduler.</p>
            </div>
        </header>
        <div class="flex-1 overflow-y-auto p-4 md:p-8">
            <div class="bg-white/90 border border-slate-200 rounded-2xl shadow-sm overflow-hidden max-w-7xl mx-auto">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                                <th class="px-3 py-3">Applicant</th>
                                <th class="px-3 py-3">Role</th>
                                <th class="px-3 py-3">Type</th>
                                <th class="px-3 py-3">From</th>
                                <th class="px-3 py-3">To</th>
                                <th class="px-3 py-3">Days</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Reason</th>
                                <th class="px-3 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $R): ?>
                            <?php
                            $st = strtolower((string) ($R['status'] ?? ''));
                            $pid = (int) ($R['id'] ?? 0);
                            ?>
                            <tr class="border-b border-slate-100 hover:bg-slate-50/80">
                                <td class="px-3 py-2 font-semibold"><?php echo htmlspecialchars((string) ($R['applicant_name'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-slate-600"><?php echo htmlspecialchars((string) ($R['applicant_role'] ?? '')); ?></td>
                                <td class="px-3 py-2"><?php echo htmlspecialchars((string) ($R['leave_type'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-slate-600"><?php echo htmlspecialchars((string) ($R['start_date'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-slate-600"><?php echo htmlspecialchars((string) ($R['end_date'] ?? '')); ?></td>
                                <td class="px-3 py-2"><?php echo (int) ($R['no_of_days'] ?? 0); ?></td>
                                <td class="px-3 py-2">
                                    <span class="font-bold <?php echo $st === 'approved' ? 'text-emerald-600' : ($st === 'rejected' ? 'text-rose-600' : 'text-amber-600'); ?>"><?php echo htmlspecialchars((string) ($R['status'] ?? '')); ?></span>
                                </td>
                                <td class="px-3 py-2 text-slate-600 max-w-xs truncate" title="<?php echo htmlspecialchars((string) ($R['reason'] ?? '')); ?>"><?php echo htmlspecialchars((string) ($R['reason'] ?? '')); ?></td>
                                <td class="px-3 py-2 whitespace-nowrap">
                                    <?php if ($st === 'pending'): ?>
                                    <button type="button" class="lv-act px-2 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-500" data-id="<?php echo $pid; ?>" data-act="approve">Approve</button>
                                    <button type="button" class="lv-act px-2 py-1 rounded-lg bg-rose-600 text-white text-xs font-bold hover:bg-rose-500 ml-1" data-id="<?php echo $pid; ?>" data-act="reject">Reject</button>
                                    <?php else: ?>
                                    <span class="text-slate-400 text-xs">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($rows)): ?>
                            <tr><td colspan="9" class="px-3 py-10 text-center text-slate-500">No applications.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
    <script>
    document.querySelectorAll('.lv-act').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = parseInt(btn.getAttribute('data-id'), 10);
            var act = btn.getAttribute('data-act');
            if (!confirm(act === 'approve' ? 'Approve this leave?' : 'Reject this leave?')) return;
            fetch('ajax_consultant_leave_action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ application_id: id, action: act }),
                credentials: 'same-origin'
            }).then(function(r) { return r.json(); }).then(function(d) {
                alert(d.message || (d.ok ? 'Updated' : 'Failed'));
                if (d.ok) location.reload();
            }).catch(function() { alert('Network error'); });
        });
    });
    </script>
</body>
</html>

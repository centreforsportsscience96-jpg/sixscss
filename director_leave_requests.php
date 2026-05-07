<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

rbac_require_director_dashboard();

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
    <title>Leave requests — Director</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: Inter, system-ui, sans-serif; }</style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden">
    <?php include __DIR__ . '/includes/director_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php
        $it_header_title = 'Leave Requests';
        $it_header_subtitle = 'Approve or reject applications to automatically update scheduler allocation.';
        $it_header_extra = '<a href="director_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>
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
                                $detailPayload = [
                                    'id' => $pid,
                                    'applicant_name' => (string) ($R['applicant_name'] ?? ''),
                                    'applicant_role' => (string) ($R['applicant_role'] ?? ''),
                                    'leave_type' => (string) ($R['leave_type'] ?? ''),
                                    'start_date' => (string) ($R['start_date'] ?? ''),
                                    'end_date' => (string) ($R['end_date'] ?? ''),
                                    'no_of_days' => (int) ($R['no_of_days'] ?? 0),
                                    'status' => (string) ($R['status'] ?? ''),
                                    'reason' => (string) ($R['reason'] ?? ''),
                                    'created_at' => (string) ($R['created_at'] ?? ''),
                                    'updated_at' => (string) ($R['updated_at'] ?? ''),
                                    'reviewed_by' => isset($R['reviewed_by']) ? (string) $R['reviewed_by'] : '',
                                    'reviewed_at' => isset($R['reviewed_at']) ? (string) $R['reviewed_at'] : '',
                                ];
                                $detailJson = htmlspecialchars(json_encode($detailPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr class="lv-row border-b border-slate-100 hover:bg-slate-50/80 cursor-pointer" data-request="<?php echo $detailJson; ?>" tabindex="0" role="button" aria-label="View leave request details">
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
    <div id="leaveDetailModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/40 p-4">
        <div class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h2 class="text-lg font-extrabold text-slate-800">Leave Request Details</h2>
                <button type="button" id="leaveDetailClose" class="rounded-lg px-3 py-1 text-sm font-bold text-slate-600 hover:bg-slate-100">Close</button>
            </div>
            <div class="grid grid-cols-1 gap-3 px-5 py-4 text-sm text-slate-700 md:grid-cols-2">
                <div><span class="font-bold text-slate-500">Application ID:</span> <span id="lvd-id">—</span></div>
                <div><span class="font-bold text-slate-500">Status:</span> <span id="lvd-status">—</span></div>
                <div><span class="font-bold text-slate-500">Applicant:</span> <span id="lvd-applicant">—</span></div>
                <div><span class="font-bold text-slate-500">Role:</span> <span id="lvd-role">—</span></div>
                <div><span class="font-bold text-slate-500">Leave Type:</span> <span id="lvd-type">—</span></div>
                <div><span class="font-bold text-slate-500">Days:</span> <span id="lvd-days">—</span></div>
                <div><span class="font-bold text-slate-500">From:</span> <span id="lvd-from">—</span></div>
                <div><span class="font-bold text-slate-500">To:</span> <span id="lvd-to">—</span></div>
                <div><span class="font-bold text-slate-500">Requested At:</span> <span id="lvd-created">—</span></div>
                <div><span class="font-bold text-slate-500">Last Updated:</span> <span id="lvd-updated">—</span></div>
                <div><span class="font-bold text-slate-500">Reviewed By:</span> <span id="lvd-reviewed-by">—</span></div>
                <div><span class="font-bold text-slate-500">Reviewed At:</span> <span id="lvd-reviewed-at">—</span></div>
                <div class="md:col-span-2"><span class="font-bold text-slate-500">Reason:</span> <div id="lvd-reason" class="mt-1 rounded-lg border border-slate-200 bg-slate-50 p-3 whitespace-pre-wrap">—</div></div>
            </div>
        </div>
    </div>
    <script>
        var leaveDetailModal = document.getElementById('leaveDetailModal');
        var leaveDetailClose = document.getElementById('leaveDetailClose');
        var detailMap = {
            id: document.getElementById('lvd-id'),
            status: document.getElementById('lvd-status'),
            applicant: document.getElementById('lvd-applicant'),
            role: document.getElementById('lvd-role'),
            type: document.getElementById('lvd-type'),
            days: document.getElementById('lvd-days'),
            from: document.getElementById('lvd-from'),
            to: document.getElementById('lvd-to'),
            created: document.getElementById('lvd-created'),
            updated: document.getElementById('lvd-updated'),
            reviewedBy: document.getElementById('lvd-reviewed-by'),
            reviewedAt: document.getElementById('lvd-reviewed-at'),
            reason: document.getElementById('lvd-reason')
        };

        function showLeaveDetails(data) {
            detailMap.id.textContent = data.id || '—';
            detailMap.status.textContent = data.status || '—';
            detailMap.applicant.textContent = data.applicant_name || '—';
            detailMap.role.textContent = data.applicant_role || '—';
            detailMap.type.textContent = data.leave_type || '—';
            detailMap.days.textContent = (typeof data.no_of_days !== 'undefined' ? data.no_of_days : '—');
            detailMap.from.textContent = data.start_date || '—';
            detailMap.to.textContent = data.end_date || '—';
            detailMap.created.textContent = data.created_at || '—';
            detailMap.updated.textContent = data.updated_at || '—';
            detailMap.reviewedBy.textContent = data.reviewed_by || '—';
            detailMap.reviewedAt.textContent = data.reviewed_at || '—';
            detailMap.reason.textContent = data.reason || '—';

            leaveDetailModal.classList.remove('hidden');
            leaveDetailModal.classList.add('flex');
        }

        function hideLeaveDetails() {
            leaveDetailModal.classList.add('hidden');
            leaveDetailModal.classList.remove('flex');
        }

        document.querySelectorAll('.lv-row').forEach(function(row) {
            row.addEventListener('click', function() {
                var raw = row.getAttribute('data-request');
                if (!raw) return;
                try {
                    showLeaveDetails(JSON.parse(raw));
                } catch (e) {}
            });
            row.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    row.click();
                }
            });
        });

        leaveDetailClose.addEventListener('click', hideLeaveDetails);
        leaveDetailModal.addEventListener('click', function(e) {
            if (e.target === leaveDetailModal) hideLeaveDetails();
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !leaveDetailModal.classList.contains('hidden')) {
                hideLeaveDetails();
            }
        });

        document.addEventListener('click', function(e) {
            var btn = e.target.closest('.lv-act');
            if (!btn) return;
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt(btn.getAttribute('data-id'), 10);
            var act = btn.getAttribute('data-act');
            if (!confirm(act === 'approve' ? 'Approve this leave?' : 'Reject this leave?')) return;
            fetch('ajax_consultant_leave_action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: new URLSearchParams({ application_id: String(id), action: String(act) }),
                credentials: 'same-origin'
            }).then(function(r) {
                return r.text().then(function(text) {
                    try {
                        return JSON.parse(text);
                    } catch (err) {
                        return { ok: false, message: text || 'Unexpected response from server.' };
                    }
                });
            }).then(function(d) {
                alert(d.message || (d.ok ? 'Updated' : 'Failed'));
                if (d.ok) location.reload();
            }).catch(function() { alert('Network error'); });
        });
    </script>
</body>
</html>


<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';

rbac_require_it_console_access();

$it_user_id = (int)($_SESSION['user_id'] ?? 0);
$detail_id = (int)($_GET['id'] ?? 0);

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
report_edit_ensure_tables($conn);

$pending_count = report_edit_count_pending_it($conn);

$list = [];
$q = "
    SELECT r.id, r.requester_user_id, r.context_type, r.context_id, r.subject, r.description, r.status,
           r.created_at, r.resolved_at, r.resolved_by_user_id,
           COALESCE(u.full_name, u.username, CONCAT('User #', r.requester_user_id)) AS requester_name,
            COALESCE(reg.full_name, preg.full_name, phreg.full_name, sncreg.full_name, nreg.full_name) AS athlete_name
    FROM report_edit_access_requests r
    LEFT JOIN users u ON u.id = r.requester_user_id
    LEFT JOIN biomech_cases bc ON r.context_type = 'biomech_case' AND bc.id = r.context_id
    LEFT JOIN psychology_session_reports psr ON r.context_type = 'psychology_report' AND psr.id = r.context_id
    LEFT JOIN physio_session_reports phr ON r.context_type = 'physio_session_report' AND phr.id = r.context_id
    LEFT JOIN snc_session_reports sncr ON r.context_type = 'snc_session_report' AND sncr.id = r.context_id
    LEFT JOIN nutrition_session_reports nsr ON r.context_type = 'nutrition_report' AND nsr.id = r.context_id
    LEFT JOIN registrations reg ON reg.id = bc.athlete_id
    LEFT JOIN registrations preg ON preg.id = psr.athlete_id
    LEFT JOIN physio_cases phc ON phc.id = phr.case_id
    LEFT JOIN registrations phreg ON phreg.id = phc.athlete_id
    LEFT JOIN registrations sncreg ON sncreg.id = sncr.athlete_id
    LEFT JOIN registrations nreg ON nreg.id = nsr.athlete_id
    ORDER BY (r.status = 'pending') DESC, r.created_at DESC
";
$res = $conn->query($q);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $list[] = $row;
    }
}

$detail = null;
if ($detail_id > 0) {
    $st = $conn->prepare("
        SELECT r.id, r.requester_user_id, r.context_type, r.context_id, r.subject, r.description, r.status,
               r.created_at, r.resolved_at, r.resolved_by_user_id,
               COALESCE(u.full_name, u.username, CONCAT('User #', r.requester_user_id)) AS requester_name,
               COALESCE(reg.full_name, preg.full_name, phreg.full_name, sncreg.full_name, nreg.full_name) AS athlete_name
        FROM report_edit_access_requests r
        LEFT JOIN users u ON u.id = r.requester_user_id
        LEFT JOIN biomech_cases bc ON r.context_type = 'biomech_case' AND bc.id = r.context_id
        LEFT JOIN psychology_session_reports psr ON r.context_type = 'psychology_report' AND psr.id = r.context_id
        LEFT JOIN physio_session_reports phr ON r.context_type = 'physio_session_report' AND phr.id = r.context_id
        LEFT JOIN snc_session_reports sncr ON r.context_type = 'snc_session_report' AND sncr.id = r.context_id
        LEFT JOIN nutrition_session_reports nsr ON r.context_type = 'nutrition_report' AND nsr.id = r.context_id
        LEFT JOIN registrations reg ON reg.id = bc.athlete_id
        LEFT JOIN registrations preg ON preg.id = psr.athlete_id
        LEFT JOIN physio_cases phc ON phc.id = phr.case_id
        LEFT JOIN registrations phreg ON phreg.id = phc.athlete_id
        LEFT JOIN registrations sncreg ON sncreg.id = sncr.athlete_id
        LEFT JOIN registrations nreg ON nreg.id = nsr.athlete_id
        WHERE r.id = ?
        LIMIT 1
    ");
    $st->bind_param('i', $detail_id);
    $st->execute();
    $detail = $st->get_result()->fetch_assoc();
    $st->close();
}

$conn->close();

$it_nav_active = 'requests';
$it_on_dashboard = false;
$page_title = 'Report edit requests';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> — IT</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Requests';
        $it_header_subtitle = 'Report edit access from specialists';
        $it_header_extra = $pending_count > 0 ? '<span class="text-xs font-bold px-3 py-1.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300">' . (int)$pending_count . ' pending</span>' : '';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 custom-scrollbar">
            <?php if ($detail): ?>
                <div class="max-w-4xl mx-auto">
                    <a href="it_requests.php" class="text-sm font-bold text-blue-600 hover:underline mb-4 inline-flex items-center gap-1">← Back to all requests</a>
                    <div class="bg-white/90 backdrop-blur-2xl border border-slate-200/80 rounded-2xl shadow-sm p-6 lg:p-8 space-y-6">
                        <div class="flex flex-wrap justify-between items-center gap-2 border-b border-slate-100 pb-4">
                            <div>
                                <span class="text-xs font-black uppercase tracking-wider text-slate-400">Request #<?php echo (int)$detail['id']; ?></span>
                                <h3 class="text-xl font-bold text-slate-800 mt-1"><?php echo htmlspecialchars((string)$detail['subject']); ?></h3>
                            </div>
                            <?php
                            $st = (string)$detail['status'];
                            $stc = $st === 'pending' ? 'bg-amber-50 text-amber-700 border-amber-200' : ($st === 'approved' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200');
                            ?>
                            <span class="text-xs font-bold px-3 py-1 rounded-full border uppercase tracking-wider <?php echo $stc; ?>"><?php echo htmlspecialchars($st); ?></span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm bg-slate-50/80 p-4 rounded-xl border border-slate-100">
                            <div>
                                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Requested By</p>
                                <p class="font-bold text-slate-800 mt-0.5"><?php echo htmlspecialchars((string)$detail['requester_name']); ?></p>
                            </div>
                            <div>
                                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Date</p>
                                <p class="font-semibold text-slate-700 mt-0.5"><?php echo date('M j, Y g:i A', strtotime((string)$detail['created_at'])); ?></p>
                            </div>
                            <div>
                                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Report Context</p>
                                <p class="font-semibold text-slate-700 mt-0.5"><?php echo htmlspecialchars(report_edit_context_label((string)$detail['context_type'], (int)$detail['context_id'])); ?></p>
                            </div>
                            <?php if (!empty(trim((string)($detail['athlete_name'] ?? '')))): ?>
                            <div>
                                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Athlete</p>
                                <p class="font-bold text-slate-800 mt-0.5"><?php echo htmlspecialchars(trim((string)$detail['athlete_name'])); ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2">Reason for Request</p>
                            <div class="text-sm text-slate-700 bg-white border border-slate-200/80 rounded-xl p-4 whitespace-pre-wrap leading-relaxed"><?php echo htmlspecialchars((string)$detail['description']); ?></div>
                        </div>
                        <?php if ($detail['status'] === 'pending'): ?>
                        <div class="flex flex-wrap gap-3 pt-4 border-t border-slate-100">
                            <button type="button" id="btnApprove" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold shadow-lg shadow-emerald-500/20 transition-all">Provide Access</button>
                            <button type="button" id="btnDecline" class="px-5 py-2.5 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 text-sm font-bold transition-all">Decline Access</button>
                        </div>
                        <p id="resolveMsg" class="text-sm text-red-600 hidden font-bold"></p>
                        <?php else: ?>
                        <div class="pt-4 border-t border-slate-100 text-xs text-slate-500">
                            <span>Resolved on <?php echo htmlspecialchars(date('M j, Y g:i A', strtotime((string)($detail['resolved_at'] ?? '')))); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($detail['status'] === 'pending'): ?>
                <script>
                (function() {
                    var id = <?php echo (int)$detail['id']; ?>;
                    var msg = document.getElementById('resolveMsg');
                    function go(action) {
                        msg.classList.add('hidden');
                        var fd = new FormData();
                        fd.append('request_id', String(id));
                        fd.append('action', action);
                        fetch('api_it_resolve_report_edit.php', { method: 'POST', body: fd })
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                if (d.ok) { window.location.href = 'it_requests.php'; return; }
                                msg.textContent = d.message || 'Could not update.';
                                msg.classList.remove('hidden');
                            })
                            .catch(function() {
                                msg.textContent = 'Network error.';
                                msg.classList.remove('hidden');
                            });
                    }
                    document.getElementById('btnApprove').addEventListener('click', function() { go('approve'); });
                    document.getElementById('btnDecline').addEventListener('click', function() { go('decline'); });
                })();
                </script>
                <?php endif; ?>

            <?php else: ?>
                <div class="max-w-7xl mx-auto w-full">
                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-slate-200/80 rounded-2xl overflow-hidden">
                        <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                            <div>
                                <h2 class="text-lg font-bold text-[#0a192f]">Report Edit Requests</h2>
                                <p class="text-slate-500 text-xs font-medium mt-0.5 mb-0">Specialists requesting access to edit finalized reports. Approving grants one-time edit access until saved.</p>
                            </div>
                            <span class="px-3 py-1 bg-blue-50 text-blue-600 rounded-full text-xs font-bold"><?php echo count($list); ?> Total</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[10px] font-bold border-b border-slate-100">
                                    <tr>
                                        <th class="px-6 py-4">Requested</th>
                                        <th class="px-6 py-4">Athlete</th>
                                        <th class="px-6 py-4">Specialist</th>
                                        <th class="px-6 py-4 min-w-[240px]">Reason</th>
                                        <th class="px-6 py-4 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php if (empty($list)): ?>
                                    <tr>
                                        <td colspan="5" class="px-6 py-12 text-center text-slate-400">No report edit requests found.</td>
                                    </tr>
                                    <?php else: ?>
                                        <?php foreach ($list as $row):
                                            $athlete_disp = trim((string)($row['athlete_name'] ?? ''));
                                            if ($athlete_disp === '') {
                                                $athlete_disp = '—';
                                            }
                                            $reason = trim((string)($row['description'] ?? ''));
                                            if ($reason === '') {
                                                $reason = trim((string)($row['subject'] ?? ''));
                                            }
                                            $rs = (string)$row['status'];
                                        ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors">
                                            <td class="px-6 py-5 text-slate-500 whitespace-nowrap text-xs font-medium"><?php echo date('Y-m-d H:i:s', strtotime((string)$row['created_at'])); ?></td>
                                            <td class="px-6 py-5 font-bold text-slate-800"><?php echo htmlspecialchars($athlete_disp); ?></td>
                                            <td class="px-6 py-5 text-slate-700 font-medium"><?php echo htmlspecialchars((string)$row['requester_name']); ?></td>
                                            <td class="px-6 py-5 text-slate-600 max-w-md">
                                                <span class="line-clamp-2" title="<?php echo htmlspecialchars($reason); ?>"><?php echo htmlspecialchars($reason); ?></span>
                                            </td>
                                            <td class="px-6 py-5 text-right whitespace-nowrap">
                                                <?php if ($rs === 'pending'): ?>
                                                    <a href="it_requests.php?id=<?php echo (int)$row['id']; ?>" class="inline-flex items-center px-4 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-md shadow-blue-500/20 transition-all">Review</a>
                                                <?php elseif ($rs === 'approved'): ?>
                                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Approved</span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-600 border border-slate-200"><?php echo htmlspecialchars(ucfirst($rs)); ?></span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>

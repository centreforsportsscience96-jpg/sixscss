<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/report_edit_access.php';

$allowed = ($_SESSION['role'] ?? '') === 'IT Support' || ($_SESSION['role'] ?? '') === 'Super Admin';
if (!isset($_SESSION['is_logged_in']) || !$allowed) {
    header('Location: login.html');
    exit;
}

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
           COALESCE(reg.full_name, preg.full_name, phreg.full_name, sncreg.full_name) AS athlete_name
    FROM report_edit_access_requests r
    LEFT JOIN users u ON u.id = r.requester_user_id
    LEFT JOIN biomech_cases bc ON r.context_type = 'biomech_case' AND bc.id = r.context_id
    LEFT JOIN psychology_session_reports psr ON r.context_type = 'psychology_report' AND psr.id = r.context_id
    LEFT JOIN physio_session_reports phr ON r.context_type = 'physio_session_report' AND phr.id = r.context_id
    LEFT JOIN snc_session_reports sncr ON r.context_type = 'snc_session_report' AND sncr.id = r.context_id
    LEFT JOIN registrations reg ON reg.id = bc.athlete_id
    LEFT JOIN registrations preg ON preg.id = psr.athlete_id
    LEFT JOIN physio_cases phc ON phc.id = phr.case_id
    LEFT JOIN registrations phreg ON phreg.id = phc.athlete_id
    LEFT JOIN registrations sncreg ON sncreg.id = sncr.athlete_id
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
               COALESCE(reg.full_name, preg.full_name, phreg.full_name, sncreg.full_name) AS athlete_name
        FROM report_edit_access_requests r
        LEFT JOIN users u ON u.id = r.requester_user_id
        LEFT JOIN biomech_cases bc ON r.context_type = 'biomech_case' AND bc.id = r.context_id
        LEFT JOIN psychology_session_reports psr ON r.context_type = 'psychology_report' AND psr.id = r.context_id
        LEFT JOIN physio_session_reports phr ON r.context_type = 'physio_session_report' AND phr.id = r.context_id
        LEFT JOIN snc_session_reports sncr ON r.context_type = 'snc_session_report' AND sncr.id = r.context_id
        LEFT JOIN registrations reg ON reg.id = bc.athlete_id
        LEFT JOIN registrations preg ON preg.id = psr.athlete_id
        LEFT JOIN physio_cases phc ON phc.id = phr.case_id
        LEFT JOIN registrations phreg ON phreg.id = phc.athlete_id
        LEFT JOIN registrations sncreg ON sncreg.id = sncr.athlete_id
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
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen">
<div class="flex h-screen overflow-hidden">
    <?php include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="flex-shrink-0 p-4 md:p-6 border-b border-white/50 bg-white/90 backdrop-blur flex justify-between items-center gap-3">
            <div class="flex items-center gap-3">
                <button type="button" id="mobile-menu-btn" class="md:hidden p-2 rounded-lg text-slate-500 hover:bg-white">☰</button>
                <div>
                    <h1 class="text-xl md:text-2xl font-black text-[#0a192f]">Requests</h1>
                    <p class="text-xs text-slate-500">Report edit access from specialists</p>
                </div>
            </div>
            <?php if ($pending_count > 0): ?>
            <span class="text-xs font-bold px-3 py-1.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300"><?php echo (int)$pending_count; ?> pending</span>
            <?php endif; ?>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-6">
            <?php if ($detail): ?>
                <div class="max-w-2xl mx-auto">
                    <a href="it_requests.php" class="text-sm text-blue-600 hover:underline mb-4 inline-block">← All requests</a>
                    <div class="bg-white/90 border border-white/50 rounded-2xl shadow-sm p-6 space-y-4">
                        <div class="flex flex-wrap justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Request #<?php echo (int)$detail['id']; ?></span>
                            <?php
                            $st = (string)$detail['status'];
                            $stc = $st === 'pending' ? 'bg-amber-100 text-amber-800 border-amber-300' : ($st === 'approved' ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-slate-100 text-slate-700 border-slate-300');
                            ?>
                            <span class="text-xs font-bold px-2 py-0.5 rounded border <?php echo $stc; ?>"><?php echo htmlspecialchars($st); ?></span>
                        </div>
                        <p class="text-sm text-slate-500">From <strong><?php echo htmlspecialchars((string)$detail['requester_name']); ?></strong> · <?php echo htmlspecialchars((string)$detail['created_at']); ?></p>
                        <p class="text-sm"><span class="text-slate-500">Report:</span> <?php echo htmlspecialchars(report_edit_context_label((string)$detail['context_type'], (int)$detail['context_id'])); ?></p>
                        <?php if (!empty(trim((string)($detail['athlete_name'] ?? '')))): ?>
                        <p class="text-sm"><span class="text-slate-500">Athlete:</span> <?php echo htmlspecialchars(trim((string)$detail['athlete_name'])); ?></p>
                        <?php endif; ?>
                        <div>
                            <p class="text-xs font-bold text-slate-500 uppercase mb-1">Subject</p>
                            <p class="text-[#0a192f] font-semibold"><?php echo nl2br(htmlspecialchars((string)$detail['subject'])); ?></p>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-slate-500 uppercase mb-1">Description</p>
                            <div class="text-sm text-slate-700 whitespace-pre-wrap"><?php echo htmlspecialchars((string)$detail['description']); ?></div>
                        </div>
                        <?php if ($detail['status'] === 'pending'): ?>
                        <div class="flex flex-wrap gap-3 pt-4 border-t border-slate-200">
                            <button type="button" id="btnApprove" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-bold">Provide Access</button>
                            <button type="button" id="btnDecline" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 text-sm font-bold">Decline Access</button>
                        </div>
                        <p id="resolveMsg" class="text-sm text-red-600 hidden"></p>
                        <?php else: ?>
                        <p class="text-xs text-slate-500">Resolved: <?php echo htmlspecialchars((string)($detail['resolved_at'] ?? '')); ?></p>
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
                <div class="max-w-6xl mx-auto">
                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                        <div class="p-4 md:p-6 border-b border-white/50">
                            <h2 class="text-lg font-bold text-[#0a192f]">Report edit requests</h2>
                            <p class="text-slate-500 text-sm mt-1 mb-0">Specialists requesting access to edit finalized reports. Approving grants one-time edit access until they save.</p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 uppercase tracking-wider text-xs">
                                    <tr>
                                        <th class="p-3 md:p-4 font-medium">Requested</th>
                                        <th class="p-3 md:p-4 font-medium">Athlete</th>
                                        <th class="p-3 md:p-4 font-medium">Specialist</th>
                                        <th class="p-3 md:p-4 font-medium min-w-[200px]">Reason</th>
                                        <th class="p-3 md:p-4 font-medium text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/50">
                                    <?php if (empty($list)): ?>
                                    <tr>
                                        <td colspan="5" class="p-10 text-center text-slate-500">No requests yet.</td>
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
                                        <tr class="hover:bg-white/80">
                                            <td class="p-3 md:p-4 text-slate-600 whitespace-nowrap"><?php echo htmlspecialchars((string)$row['created_at']); ?></td>
                                            <td class="p-3 md:p-4 font-medium text-[#0a192f]"><?php echo htmlspecialchars($athlete_disp); ?></td>
                                            <td class="p-3 md:p-4 text-slate-700"><?php echo htmlspecialchars((string)$row['requester_name']); ?></td>
                                            <td class="p-3 md:p-4 text-slate-600 max-w-md">
                                                <span class="line-clamp-2" title="<?php echo htmlspecialchars($reason); ?>"><?php echo htmlspecialchars($reason); ?></span>
                                            </td>
                                            <td class="p-3 md:p-4 text-right whitespace-nowrap">
                                                <?php if ($rs === 'pending'): ?>
                                                    <a href="it_requests.php?id=<?php echo (int)$row['id']; ?>" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#005af5] hover:bg-blue-700 text-white text-xs font-semibold">Review</a>
                                                <?php else: ?>
                                                    <span class="text-xs text-slate-400"><?php echo $rs === 'approved' ? 'Approved' : 'Declined'; ?></span>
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
</div>
</body>
</html>

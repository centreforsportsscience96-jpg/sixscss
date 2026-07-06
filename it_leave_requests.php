<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

$user_id = (int)($_SESSION['user_id'] ?? 0);
$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
require_once __DIR__ . '/includes/consultant_leave_helper.php';
require_once __DIR__ . '/includes/leave_policy_settings.php';
consultant_leave_ensure_schema($conn);

if (!consultant_leave_user_is_it_coordinator($conn, $user_id)) {
    $conn->close();
    header('Location: it_main_dashboard.php');
    exit;
}

$rows = [];
$q = $conn->prepare(
    "SELECT c.*, COALESCE(u.full_name, u.username) AS applicant_name, u.role AS applicant_role,
            COALESCE(ho.full_name, ho.username) AS handover_name,
            COALESCE(rv.full_name, rv.username) AS reviewed_by_name
     FROM consultant_leave_applications c
     INNER JOIN users u ON u.id = c.user_id
     LEFT JOIN users ho ON ho.id = c.handover_duties_user_id
     LEFT JOIN users rv ON rv.id = c.reviewed_by
     WHERE (LOWER(TRIM(u.role)) = 'it support' OR LOWER(TRIM(c.role)) = 'it support') AND c.status != 'withdrawn'
     ORDER BY FIELD(c.status, 'pending', 'approved', 'rejected'), c.created_at DESC
     LIMIT 300"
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

$it_nav_active = 'leave_requests';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave requests — IT Support</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: Inter, system-ui, sans-serif; }</style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden">
    <?php include __DIR__ . '/includes/it_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php
        $it_header_title = 'Leave Requests';
        $it_header_subtitle = 'IT Support team leave applications. Director approves or rejects; approved leave updates scheduler allocation.';
        $it_header_extra = '<a href="it_main_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>
        <div class="flex-1 overflow-y-auto p-4 md:p-8">
            <div class="bg-white/90 border border-slate-200 rounded-2xl shadow-sm overflow-hidden max-w-7xl mx-auto">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                                <th class="px-3 py-3">Applicant</th>
                                <th class="px-3 py-3">Type</th>
                                <th class="px-3 py-3">From</th>
                                <th class="px-3 py-3">To</th>
                                <th class="px-3 py-3">Days</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Handover</th>
                                <th class="px-3 py-3">Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $R): ?>
                                <?php
                                $st = strtolower((string)($R['status'] ?? ''));
                                $detailPayload = [
                                    'id' => (int)($R['id'] ?? 0),
                                    'applicant_name' => (string)($R['applicant_name'] ?? ''),
                                    'applicant_role' => (string)($R['applicant_role'] ?? ''),
                                    'leave_type' => (string)($R['leave_type'] ?? ''),
                                    'start_date' => (string)($R['start_date'] ?? ''),
                                    'end_date' => (string)($R['end_date'] ?? ''),
                                        'no_of_days' => (float)($R['no_of_days'] ?? 0),
                                    'status' => (string)($R['status'] ?? ''),
                                    'reason' => (string)($R['reason'] ?? ''),
                                    'handover_name' => (string)($R['handover_name'] ?? ''),
                                    'created_at' => (string)($R['created_at'] ?? ''),
                                    'reviewed_by_name' => (string)($R['reviewed_by_name'] ?? ''),
                                    'reviewed_at' => (string)($R['reviewed_at'] ?? ''),
                                ];
                                $detailJson = htmlspecialchars(json_encode($detailPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr class="lv-row border-b border-slate-100 hover:bg-slate-50/80 cursor-pointer" data-request="<?php echo $detailJson; ?>" tabindex="0" role="button" aria-label="View leave request details">
                                    <td class="px-3 py-2 font-semibold"><?php echo htmlspecialchars((string)($R['applicant_name'] ?? '')); ?></td>
                                    <td class="px-3 py-2"><?php echo htmlspecialchars((string)($R['leave_type'] ?? '')); ?></td>
                                    <td class="px-3 py-2 text-slate-600"><?php echo htmlspecialchars((string)($R['start_date'] ?? '')); ?></td>
                                    <td class="px-3 py-2 text-slate-600"><?php echo htmlspecialchars((string)($R['end_date'] ?? '')); ?></td>
                                    <td class="px-3 py-2"><?php echo (int)($R['no_of_days'] ?? 0); ?></td>
                                        <td class="px-3 py-2"><?php echo htmlspecialchars(leave_policy_format_days_value($R['no_of_days'] ?? 0)); ?></td>
                                    <td class="px-3 py-2">
                                        <span class="font-bold <?php echo $st === 'approved' ? 'text-emerald-600' : ($st === 'rejected' ? 'text-rose-600' : 'text-amber-600'); ?>"><?php echo htmlspecialchars((string)($R['status'] ?? '')); ?></span>
                                    </td>
                                    <td class="px-3 py-2 text-slate-600"><?php echo htmlspecialchars((string)($R['handover_name'] ?? '—')); ?></td>
                                    <td class="px-3 py-2 text-slate-600 max-w-xs truncate" title="<?php echo htmlspecialchars((string)($R['reason'] ?? '')); ?>"><?php echo htmlspecialchars((string)($R['reason'] ?? '')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($rows)): ?>
                                <tr><td colspan="8" class="px-3 py-10 text-center text-slate-500">No IT Support leave applications.</td></tr>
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
                <div><span class="font-bold text-slate-500">Applicant:</span> <span id="lvd-applicant">—</span></div>
                <div><span class="font-bold text-slate-500">Status:</span> <span id="lvd-status">—</span></div>
                <div><span class="font-bold text-slate-500">Leave Type:</span> <span id="lvd-type">—</span></div>
                <div><span class="font-bold text-slate-500">Days:</span> <span id="lvd-days">—</span></div>
                <div><span class="font-bold text-slate-500">From:</span> <span id="lvd-from">—</span></div>
                <div><span class="font-bold text-slate-500">To:</span> <span id="lvd-to">—</span></div>
                <div><span class="font-bold text-slate-500">Handover:</span> <span id="lvd-handover">—</span></div>
                <div class="md:col-span-2">
                    <label for="lvd-created-input" class="font-bold text-slate-500 block mb-1">Requested At</label>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="datetime-local" id="lvd-created-input" class="flex-1 min-w-[12rem] rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none">
                        <button type="button" id="lvd-save-created" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-xs font-bold hover:bg-blue-500">Save</button>
                    </div>
                    <p id="lvd-created-msg" class="hidden mt-1 text-xs font-semibold"></p>
                </div>
                <div><span class="font-bold text-slate-500">Reviewed By:</span> <span id="lvd-reviewed-by">—</span></div>
                <div><span class="font-bold text-slate-500">Reviewed At:</span> <span id="lvd-reviewed-at">—</span></div>
                <div class="md:col-span-2"><span class="font-bold text-slate-500">Reason:</span> <div id="lvd-reason" class="mt-1 rounded-lg border border-slate-200 bg-slate-50 p-3 whitespace-pre-wrap">—</div></div>
            </div>
        </div>
    </div>
    <script>
        var leaveDetailModal = document.getElementById('leaveDetailModal');
        var leaveDetailClose = document.getElementById('leaveDetailClose');
        var leaveCreatedInput = document.getElementById('lvd-created-input');
        var leaveSaveCreatedBtn = document.getElementById('lvd-save-created');
        var leaveCreatedMsg = document.getElementById('lvd-created-msg');
        var activeLeaveId = 0;
        var activeLeaveRow = null;

        function sqlToDatetimeLocal(value) {
            if (!value) return '';
            var s = String(value).trim().replace(' ', 'T');
            if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/.test(s)) {
                return s.slice(0, 16);
            }
            if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(s)) {
                return s;
            }
            return '';
        }

        function datetimeLocalToSql(value) {
            if (!value) return '';
            return String(value).replace('T', ' ') + ':00';
        }

        function showLeaveDetails(data, row) {
            activeLeaveId = parseInt(data.id, 10) || 0;
            activeLeaveRow = row || null;
            document.getElementById('lvd-applicant').textContent = data.applicant_name || '—';
            document.getElementById('lvd-status').textContent = data.status || '—';
            document.getElementById('lvd-type').textContent = data.leave_type || '—';
            document.getElementById('lvd-days').textContent = (typeof data.no_of_days !== 'undefined' ? data.no_of_days : '—');
            document.getElementById('lvd-from').textContent = data.start_date || '—';
            document.getElementById('lvd-to').textContent = data.end_date || '—';
            document.getElementById('lvd-handover').textContent = data.handover_name || '—';
            leaveCreatedInput.value = sqlToDatetimeLocal(data.created_at || '');
            leaveCreatedMsg.className = 'hidden mt-1 text-xs font-semibold';
            leaveCreatedMsg.textContent = '';
            document.getElementById('lvd-reviewed-by').textContent = data.reviewed_by_name || '—';
            document.getElementById('lvd-reviewed-at').textContent = data.reviewed_at || '—';
            document.getElementById('lvd-reason').textContent = data.reason || '—';
            leaveDetailModal.classList.remove('hidden');
            leaveDetailModal.classList.add('flex');
        }

        function hideLeaveDetails() {
            leaveDetailModal.classList.add('hidden');
            leaveDetailModal.classList.remove('flex');
            activeLeaveId = 0;
            activeLeaveRow = null;
        }

        document.querySelectorAll('.lv-row').forEach(function(row) {
            row.addEventListener('click', function() {
                var raw = row.getAttribute('data-request');
                if (!raw) return;
                try { showLeaveDetails(JSON.parse(raw), row); } catch (e) {}
            });
            row.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    row.click();
                }
            });
        });

        function normalizeRequestedAtForSave(value) {
            if (!value) return '';
            var v = String(value).trim().replace('T', ' ');
            var dmy = v.match(/^(\d{2})-(\d{2})-(\d{4}) (\d{2}):(\d{2})(?::(\d{2}))?$/);
            if (dmy) {
                return dmy[3] + '-' + dmy[2] + '-' + dmy[1] + ' ' + dmy[4] + ':' + dmy[5] + (dmy[6] ? (':' + dmy[6]) : ':00');
            }
            if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test(v)) {
                return v + ':00';
            }
            return v.replace('T', ' ');
        }

        leaveSaveCreatedBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            if (activeLeaveId <= 0) return;
            var val = normalizeRequestedAtForSave(leaveCreatedInput.value);
            if (!val) {
                leaveCreatedMsg.textContent = 'Please choose a date and time.';
                leaveCreatedMsg.className = 'mt-1 text-xs font-semibold text-rose-600';
                return;
            }
            leaveSaveCreatedBtn.disabled = true;
            fetch('ajax_it_update_leave_requested_at.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: new URLSearchParams({
                    application_id: String(activeLeaveId),
                    requested_at: val
                }),
                credentials: 'same-origin'
            }).then(function(r) {
                return r.json();
            }).then(function(d) {
                leaveSaveCreatedBtn.disabled = false;
                if (!d.ok) {
                    leaveCreatedMsg.textContent = d.message || 'Update failed';
                    leaveCreatedMsg.className = 'mt-1 text-xs font-semibold text-rose-600';
                    return;
                }
                var saved = d.created_at || datetimeLocalToSql(val);
                leaveCreatedInput.value = sqlToDatetimeLocal(saved);
                leaveCreatedMsg.textContent = d.message || 'Saved';
                leaveCreatedMsg.className = 'mt-1 text-xs font-semibold text-emerald-600';
                if (activeLeaveRow) {
                    try {
                        var payload = JSON.parse(activeLeaveRow.getAttribute('data-request') || '{}');
                        payload.created_at = saved;
                        activeLeaveRow.setAttribute('data-request', JSON.stringify(payload));
                    } catch (err) {}
                }
            }).catch(function() {
                leaveSaveCreatedBtn.disabled = false;
                leaveCreatedMsg.textContent = 'Network error';
                leaveCreatedMsg.className = 'mt-1 text-xs font-semibold text-rose-600';
            });
        });

        leaveCreatedInput.addEventListener('click', function(e) { e.stopPropagation(); });

        leaveDetailClose.addEventListener('click', hideLeaveDetails);
        leaveDetailModal.addEventListener('click', function(e) {
            if (e.target === leaveDetailModal) hideLeaveDetails();
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !leaveDetailModal.classList.contains('hidden')) hideLeaveDetails();
        });
    </script>
</body>
</html>

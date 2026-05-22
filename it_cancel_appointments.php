<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/appointment_cancellation_sync.php';

date_default_timezone_set('Asia/Kolkata');
rbac_require_it_console_access();

$filter_status = strtolower(trim((string)($_GET['status'] ?? 'scheduled')));
if (!in_array($filter_status, ['scheduled', 'cancelled', 'all'], true)) {
    $filter_status = 'scheduled';
}
$filter_from = trim((string)($_GET['from'] ?? ''));
$filter_to = trim((string)($_GET['to'] ?? ''));

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');

// Repair rows where appointments were cancelled but appointment_requests/registrations were left active.
$repair_tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
if ($repair_tbl && $repair_tbl->num_rows > 0) {
    $repair_res = $conn->query("
        SELECT id, registration_id, staff_id, department_id, start_time, end_time, status
        FROM appointments
        WHERE LOWER(TRIM(COALESCE(status,''))) = 'cancelled'
          AND start_time >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
        ORDER BY start_time DESC
        LIMIT 250
    ");
    if ($repair_res) {
        while ($repair_row = $repair_res->fetch_assoc()) {
            appointment_cancellation_sync_related_records($conn, $repair_row);
        }
    }
}

$appointments = [];
$tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
if ($tbl && $tbl->num_rows > 0) {
    $where = ['1=1'];
    if ($filter_status === 'scheduled') {
        $where[] = "LOWER(COALESCE(a.status,'')) = 'scheduled'";
    } elseif ($filter_status === 'cancelled') {
        $where[] = "LOWER(COALESCE(a.status,'')) = 'cancelled'";
    }
    if ($filter_from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter_from)) {
        $where[] = "DATE(a.start_time) >= '" . $conn->real_escape_string($filter_from) . "'";
    }
    if ($filter_to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter_to)) {
        $where[] = "DATE(a.start_time) <= '" . $conn->real_escape_string($filter_to) . "'";
    }
    $sql = "
        SELECT a.id, a.registration_id, a.staff_id, a.start_time, a.end_time, a.status,
               r.full_name AS client_name, COALESCE(r.category, '') AS client_category,
               COALESCE(u.full_name, u.username, CONCAT('Staff #', a.staff_id)) AS specialist_name,
               d.name AS department_name
        FROM appointments a
        LEFT JOIN registrations r ON r.id = a.registration_id
        LEFT JOIN staff s ON s.staff_id = a.staff_id
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = a.department_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY a.start_time DESC
        LIMIT 500
    ";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $appointments[] = $row;
        }
    }
}
$conn->close();

$it_nav_active = 'cancel_appointments';
$it_on_dashboard = false;
$page_title = 'Cancel appointments';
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
        <?php
        $it_header_title = 'Cancel appointments';
        $it_header_subtitle = 'View and cancel booked appointments across the centre';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-4 md:p-6">
            <form method="get" class="bg-white/90 border border-white/50 rounded-2xl p-4 mb-6 flex flex-wrap gap-4 items-end">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Status</label>
                    <select name="status" class="border border-slate-200 rounded-lg px-3 py-2 text-sm">
                        <option value="scheduled"<?php echo $filter_status === 'scheduled' ? ' selected' : ''; ?>>Scheduled</option>
                        <option value="cancelled"<?php echo $filter_status === 'cancelled' ? ' selected' : ''; ?>>Cancelled</option>
                        <option value="all"<?php echo $filter_status === 'all' ? ' selected' : ''; ?>>All</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">From</label>
                    <input type="date" name="from" value="<?php echo htmlspecialchars($filter_from, ENT_QUOTES, 'UTF-8'); ?>" class="border border-slate-200 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">To</label>
                    <input type="date" name="to" value="<?php echo htmlspecialchars($filter_to, ENT_QUOTES, 'UTF-8'); ?>" class="border border-slate-200 rounded-lg px-3 py-2 text-sm">
                </div>
                <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-lg text-sm font-bold">Apply</button>
                <a href="it_cancel_appointments.php" class="px-4 py-2 border border-slate-200 rounded-lg text-sm font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
            </form>

            <div id="cancelPageMsg" class="hidden mb-4 rounded-xl px-4 py-3 text-sm font-medium"></div>

            <div class="bg-white/90 border border-white/50 rounded-2xl shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider">
                            <tr>
                                <th class="p-4 font-semibold">ID</th>
                                <th class="p-4 font-semibold">Client</th>
                                <th class="p-4 font-semibold">Specialist</th>
                                <th class="p-4 font-semibold">Department</th>
                                <th class="p-4 font-semibold">Start</th>
                                <th class="p-4 font-semibold">Status</th>
                                <th class="p-4 font-semibold text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                        <?php if (empty($appointments)): ?>
                            <tr>
                                <td colspan="7" class="p-10 text-center text-slate-500">No appointments match your filters.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($appointments as $ap): ?>
                                <?php
                                $st = strtolower((string)($ap['status'] ?? ''));
                                $can_cancel = ($st === 'scheduled');
                                $start_fmt = $ap['start_time'] ? date('d M Y, g:i A', strtotime((string)$ap['start_time'])) : '—';
                                ?>
                                <tr class="hover:bg-slate-50/80" data-appt-id="<?php echo (int)$ap['id']; ?>">
                                    <td class="p-4 font-mono text-xs">#<?php echo (int)$ap['id']; ?></td>
                                    <td class="p-4">
                                        <span class="font-semibold text-[#0a192f]"><?php echo htmlspecialchars((string)($ap['client_name'] ?? '—')); ?></span>
                                        <?php if (!empty($ap['client_category'])): ?>
                                            <span class="block text-xs text-slate-500"><?php echo htmlspecialchars((string)$ap['client_category']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4"><?php echo htmlspecialchars((string)($ap['specialist_name'] ?? '—')); ?></td>
                                    <td class="p-4"><?php echo htmlspecialchars((string)($ap['department_name'] ?? '—')); ?></td>
                                    <td class="p-4 whitespace-nowrap"><?php echo htmlspecialchars($start_fmt); ?></td>
                                    <td class="p-4">
                                        <span class="text-xs font-bold px-2 py-0.5 rounded border <?php echo $st === 'cancelled' ? 'bg-slate-100 text-slate-600 border-slate-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'; ?>">
                                            <?php echo htmlspecialchars((string)($ap['status'] ?? '')); ?>
                                        </span>
                                    </td>
                                    <td class="p-4 text-right">
                                        <?php if ($can_cancel): ?>
                                            <button type="button" class="js-cancel-appt px-3 py-1.5 rounded-lg bg-red-600 hover:bg-red-500 text-white text-xs font-bold" data-id="<?php echo (int)$ap['id']; ?>">
                                                Cancel
                                            </button>
                                        <?php else: ?>
                                            <span class="text-slate-400 text-xs">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="text-xs text-slate-500 mt-4">IT Support can cancel without the usual athlete cancellation deadline. Up to 500 rows shown.</p>
        </div>
    </main>
</div>
<script>
(function () {
    var msgEl = document.getElementById('cancelPageMsg');
    function showMsg(text, ok) {
        msgEl.textContent = text;
        msgEl.className = 'mb-4 rounded-xl px-4 py-3 text-sm font-medium ' + (ok ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200');
        msgEl.classList.remove('hidden');
    }
    document.querySelectorAll('.js-cancel-appt').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = btn.getAttribute('data-id');
            if (!id) return;
            if (!confirm('Cancel appointment #' + id + '? This cannot be undone from this screen.')) return;
            btn.disabled = true;
            var fd = new FormData();
            fd.append('appointment_id', id);
            fetch('cancel_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.ok) {
                        showMsg(d.message || 'Appointment cancelled.', true);
                        var row = document.querySelector('tr[data-appt-id="' + id + '"]');
                        if (row) {
                            var statusCell = row.querySelector('td:nth-child(6) span');
                            if (statusCell) {
                                statusCell.textContent = 'Cancelled';
                                statusCell.className = 'text-xs font-bold px-2 py-0.5 rounded border bg-slate-100 text-slate-600 border-slate-200';
                            }
                            btn.remove();
                        }
                    } else {
                        showMsg(d.message || 'Cancellation failed.', false);
                        btn.disabled = false;
                    }
                })
                .catch(function () {
                    showMsg('Network error.', false);
                    btn.disabled = false;
                });
        });
    });
})();
</script>
</body>
</html>

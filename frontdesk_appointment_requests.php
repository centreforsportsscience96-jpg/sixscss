<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$effective = rbac_session_effective_role();
if (!rbac_user_is_admin_equivalent($effective) && !in_array($effective, ['Super Admin', 'IT Support', 'Director'], true)) {
    header('Location: login.html');
    exit;
}

// Use $db (not $conn): admin_sidebar.php uses global $conn and may run queries on it.
// Closing or leaving a dead mysqli in $conn before including the sidebar causes a fatal error and a blank page.
$db = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($db->connect_error) {
    die('Database connection failed.');
}
$db->set_charset('utf8mb4');

$requests = [];
$tbl = $db->query("SHOW TABLES LIKE 'appointment_requests'");
if ($tbl && $tbl->num_rows > 0) {
    $sql = "
        SELECT ar.id, ar.registration_id, ar.department_id, ar.requested_date, ar.slot_start_time, ar.slot_end_time,
               ar.status, ar.assigned_staff_id, ar.assigned_at, ar.created_at,
               r.full_name AS athlete_name, r.phone AS athlete_phone, r.email AS athlete_email,
               d.name AS department_name,
               s.full_name AS specialist_name,
               (SELECT COUNT(*) 
                FROM registrations r2 
                WHERE r2.phone = r.phone 
                  AND r2.full_name = r.full_name 
                  AND r2.phone IS NOT NULL 
                  AND r2.phone != ''
               ) AS session_count
        FROM appointment_requests ar
        INNER JOIN registrations r ON r.id = ar.registration_id
        LEFT JOIN departments d ON d.id = ar.department_id
        LEFT JOIN staff s ON s.staff_id = ar.assigned_staff_id
        ORDER BY ar.created_at DESC
    ";
    $res = $db->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $requests[] = $row;
        }
    }
}

$db->close();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booked Appointments — Front Desk</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes appt-row-alert {
            0%, 100% { box-shadow: 0 0 0 1px rgba(220, 38, 38, 0.45), 0 0 18px rgba(220, 38, 38, 0.28); }
            50% { box-shadow: 0 0 0 2px rgba(220, 38, 38, 0.75), 0 0 26px rgba(220, 38, 38, 0.45); }
        }
        .appt-row-needs-assignment {
            animation: appt-row-alert 2s ease-in-out infinite;
            background-color: rgba(254, 242, 242, 0.95);
        }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $nav_active = 'appt_requests'; include __DIR__ . '/includes/admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 relative z-10">
        <header class="flex-shrink-0 p-4 md:p-6 border-b border-white/50 bg-white/80 backdrop-blur flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <button type="button" id="mobile-menu-btn" class="md:hidden p-2 rounded-lg text-slate-500 hover:bg-white">☰</button>
                <div>
                    <h1 class="text-xl md:text-2xl font-black text-[#0a192f]">Booked Appointments</h1>
                    <p class="text-xs text-slate-500 mt-1">Athlete booking requests. Rows in <span class="text-red-600 font-semibold">red</span> are still waiting for the department HOD to assign a specialist.</p>
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-6">
            <div class="max-w-7xl mx-auto bg-white/90 border border-white/50 rounded-2xl shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-600 text-xs uppercase tracking-wider">
                            <tr>
                                <th class="px-4 py-3 font-semibold">ID</th>
                                <th class="px-4 py-3 font-semibold">Athlete</th>
                                <th class="px-4 py-3 font-semibold">Contact</th>
                                <th class="px-4 py-3 font-semibold">Session #</th>
                                <th class="px-4 py-3 font-semibold">Department</th>
                                <th class="px-4 py-3 font-semibold">Requested date</th>
                                <th class="px-4 py-3 font-semibold">Time slot</th>
                                <th class="px-4 py-3 font-semibold">Status</th>
                                <th class="px-4 py-3 font-semibold">Assigned specialist</th>
                                <th class="px-4 py-3 font-semibold">Submitted</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($requests)): ?>
                                <tr>
                                    <td colspan="9" class="px-4 py-12 text-center text-slate-500">No Booked Appointments yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($requests as $r): ?>
                                    <?php
                                    $st = strtolower(trim((string) ($r['status'] ?? '')));
                                    $is_stable = ($st === 'assigned' || $st === 'auto_assigned');
                                    $rowClass = $is_stable ? 'hover:bg-slate-50/80' : 'appt-row-needs-assignment';
                                    $ss = is_string($r['slot_start_time'] ?? null) ? substr((string) $r['slot_start_time'], 0, 5) : '';
                                    $se = is_string($r['slot_end_time'] ?? null) ? substr((string) $r['slot_end_time'], 0, 5) : '';
                                    $slotLabel = $ss . ($se !== '' && $se !== $ss ? ' – ' . $se : '');
                                    $contact = trim((string) ($r['athlete_phone'] ?? ''));
                                    if ($contact === '') {
                                        $contact = trim((string) ($r['athlete_email'] ?? ''));
                                    }
                                    if ($contact === '') {
                                        $contact = '—';
                                    }
                                    ?>
                                    <tr class="<?php echo htmlspecialchars($rowClass, ENT_QUOTES, 'UTF-8'); ?> transition-colors">
                                        <td class="px-4 py-3 font-mono text-xs"><?php echo (int) $r['id']; ?></td>
                                        <td class="px-4 py-3 font-semibold text-[#0a192f]"><?php echo htmlspecialchars((string) ($r['athlete_name'] ?? '—')); ?></td>
                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars($contact); ?></td>
                                        <td class="px-4 py-3 font-bold text-blue-600">
                                            <span class="px-2 py-0.5 rounded bg-blue-50 border border-blue-100">#<?php echo (int)($r['session_count'] ?? 1); ?></span>
                                        </td>
                                        <td class="px-4 py-3"><?php echo htmlspecialchars((string) ($r['department_name'] ?? '—')); ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap"><?php echo htmlspecialchars((string) ($r['requested_date'] ?? '')); ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap"><?php echo htmlspecialchars($slotLabel); ?></td>
                                        <td class="px-4 py-3">
                                            <?php if ($st === 'assigned'): ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-xs font-bold">Assigned</span>
                                            <?php elseif ($st === 'auto_assigned'): ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-xs font-bold">Auto Assigned</span>
                                            <?php else: ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-md bg-red-100 text-red-800 text-xs font-bold"><?php echo htmlspecialchars((string) ($r['status'] ?? 'pending')); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 text-slate-700"><?php echo htmlspecialchars((string) ($r['specialist_name'] ?? '') !== '' ? (string) $r['specialist_name'] : '—'); ?></td>
                                        <td class="px-4 py-3 text-slate-500 text-xs whitespace-nowrap"><?php echo htmlspecialchars((string) ($r['created_at'] ?? '')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</body>
</html>

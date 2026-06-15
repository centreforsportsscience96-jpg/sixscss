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
$todayCount = 0;

$tbl = $db->query("SHOW TABLES LIKE 'appointment_requests'");
if ($tbl && $tbl->num_rows > 0) {
    $hasSessionAllocations = false;
    $saTbl = $db->query("SHOW TABLES LIKE 'session_allocations'");
    if ($saTbl && $saTbl->num_rows > 0) {
        $hasSessionAllocations = true;
    }
    $hasAppointments = false;
    $apTbl = $db->query("SHOW TABLES LIKE 'appointments'");
    if ($apTbl && $apTbl->num_rows > 0) {
        $hasAppointments = true;
    }

    if ($hasSessionAllocations) {
        $sessionCountExpr = "
               GREATEST(
                   (
                       SELECT COUNT(*) + 1
                       FROM session_allocations sa
                       WHERE sa.registration_id = ar.registration_id
                         AND COALESCE(sa.session_type, 'regular') = 'regular'
                         AND LOWER(COALESCE(sa.status, '')) != 'cancelled'
                         AND (
                             sa.scheduled_date < ar.requested_date
                             OR (
                                 sa.scheduled_date = ar.requested_date
                                 AND TIME(sa.scheduled_time) < TIME(ar.slot_start_time)
                             )
                         )
                   ),
                   (
                       SELECT COUNT(*)
                       FROM appointment_requests ar2
                       WHERE ar2.registration_id = ar.registration_id
                         AND LOWER(COALESCE(ar2.status, '')) != 'cancelled'
                         AND (
                             ar2.requested_date < ar.requested_date
                             OR (
                                 ar2.requested_date = ar.requested_date
                                 AND TIME(ar2.slot_start_time) < TIME(ar.slot_start_time)
                             )
                             OR (
                                 ar2.requested_date = ar.requested_date
                                 AND TIME(ar2.slot_start_time) = TIME(ar.slot_start_time)
                                 AND ar2.id <= ar.id
                             )
                         )
                   )
               ) AS session_count";
        $exactSessionDepartmentJoin = "
        LEFT JOIN session_allocations sa_exact
          ON sa_exact.registration_id = ar.registration_id
         AND sa_exact.staff_id = ar.assigned_staff_id
         AND sa_exact.scheduled_date = ar.requested_date
         AND TIME(sa_exact.scheduled_time) = TIME(ar.slot_start_time)
         AND LOWER(COALESCE(sa_exact.status, '')) != 'cancelled'
         AND sa_exact.id = (
             SELECT MAX(sa2.id)
             FROM session_allocations sa2
             WHERE sa2.registration_id = ar.registration_id
               AND sa2.staff_id = ar.assigned_staff_id
               AND sa2.scheduled_date = ar.requested_date
               AND TIME(sa2.scheduled_time) = TIME(ar.slot_start_time)
               AND LOWER(COALESCE(sa2.status, '')) != 'cancelled'
         )
        LEFT JOIN departments d_session ON d_session.id = sa_exact.department_id";
        $exactSessionDepartmentName = "d_session.name";
    } else {
        $sessionCountExpr = "
               (
                   SELECT COUNT(*)
                   FROM appointment_requests ar2
                   WHERE ar2.registration_id = ar.registration_id
                     AND LOWER(COALESCE(ar2.status, '')) != 'cancelled'
                     AND (
                         ar2.requested_date < ar.requested_date
                         OR (
                             ar2.requested_date = ar.requested_date
                             AND TIME(ar2.slot_start_time) < TIME(ar.slot_start_time)
                         )
                         OR (
                             ar2.requested_date = ar.requested_date
                             AND TIME(ar2.slot_start_time) = TIME(ar.slot_start_time)
                             AND ar2.id <= ar.id
                         )
                   )
               ) AS session_count";
        $exactSessionDepartmentJoin = "";
        $exactSessionDepartmentName = "''";
    }
    if ($hasAppointments) {
        $exactAppointmentDepartmentJoin = "
        LEFT JOIN appointments a_exact
          ON a_exact.registration_id = ar.registration_id
         AND a_exact.staff_id = ar.assigned_staff_id
         AND DATE(a_exact.start_time) = ar.requested_date
         AND TIME(a_exact.start_time) = TIME(ar.slot_start_time)
         AND LOWER(TRIM(COALESCE(a_exact.status,''))) != 'cancelled'
         AND a_exact.id = (
             SELECT MAX(a2.id)
             FROM appointments a2
             WHERE a2.registration_id = ar.registration_id
               AND a2.staff_id = ar.assigned_staff_id
               AND DATE(a2.start_time) = ar.requested_date
               AND TIME(a2.start_time) = TIME(ar.slot_start_time)
               AND LOWER(TRIM(COALESCE(a2.status,''))) != 'cancelled'
         )
        LEFT JOIN appointments a_cancelled
          ON a_cancelled.registration_id = ar.registration_id
         AND a_cancelled.staff_id = ar.assigned_staff_id
         AND DATE(a_cancelled.start_time) = ar.requested_date
         AND TIME(a_cancelled.start_time) = TIME(ar.slot_start_time)
         AND LOWER(TRIM(COALESCE(a_cancelled.status,''))) = 'cancelled'
        LEFT JOIN departments d_appt ON d_appt.id = a_exact.department_id";
        $exactAppointmentDepartmentName = "d_appt.name";
    } else {
        $exactAppointmentDepartmentJoin = "";
        $exactAppointmentDepartmentName = "''";
    }

    $cancelledJoin = $hasAppointments
        ? ", (a_cancelled.id IS NOT NULL) AS is_appt_cancelled"
        : ", 0 AS is_appt_cancelled";
    $sql = "
        SELECT ar.id, ar.registration_id, ar.department_id, ar.requested_date, ar.slot_start_time, ar.slot_end_time,
               ar.status, ar.assigned_staff_id, ar.assigned_at, ar.created_at,
               r.full_name AS athlete_name, r.phone AS athlete_phone, r.email AS athlete_email,
               CASE
                   WHEN COALESCE($exactAppointmentDepartmentName, '') != '' THEN $exactAppointmentDepartmentName
                   WHEN COALESCE(d1.name, '') != '' THEN d1.name
                   WHEN COALESCE($exactSessionDepartmentName, '') != '' THEN $exactSessionDepartmentName
                   ELSE COALESCE(d1.name, d2.name)
               END AS department_name,
               s.full_name AS specialist_name,
               $sessionCountExpr
               $cancelledJoin
        FROM appointment_requests ar
        INNER JOIN registrations r ON r.id = ar.registration_id
        LEFT JOIN departments d1 ON d1.id = ar.department_id
        LEFT JOIN departments d2 ON d2.id = r.allotted_department_id
        LEFT JOIN staff s ON s.staff_id = ar.assigned_staff_id
        $exactAppointmentDepartmentJoin
        $exactSessionDepartmentJoin
        ORDER BY ar.created_at DESC
    ";
    $res = $db->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $requests[] = $row;
        }
    }

    // KPI Fetching
    $today = date('Y-m-d');
    $todayCount = 0;
    $tcRes = $db->query("SELECT COUNT(*) AS total FROM appointment_requests WHERE requested_date = '$today' AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled','rejected')");
    if ($tcRes) {
        $todayCount = (int)$tcRes->fetch_assoc()['total'];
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
            
            <div class="flex items-center gap-3 w-full md:w-auto">
                <div class="relative flex-shrink-0">
                    <input type="date" id="appointmentDateFilter" 
                        class="pl-3 pr-8 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition-all shadow-sm cursor-pointer text-slate-600 font-semibold">
                    <button type="button" id="clearDateFilter" class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 font-bold text-[10px]">✕</button>
                </div>
                
                <div class="relative flex-1 max-w-xs md:max-w-md w-full">
                    <input type="text" id="appointmentSearch" placeholder="Search athlete, ID, department or specialist..." 
                        class="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition-all shadow-sm">
                    <div class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-6">
            <div class="max-w-7xl mx-auto">
                <!-- KPI Section -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                    <div class="bg-white/80 backdrop-blur p-4 rounded-2xl border border-white/50 shadow-sm flex items-center gap-4 group hover:shadow-md transition-all">
                        <div class="p-3 bg-blue-50 text-blue-600 rounded-xl group-hover:scale-110 transition-transform">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Today's Bookings</p>
                            <p class="text-2xl font-black text-[#0a192f]"><?php echo $todayCount; ?></p>
                        </div>
                    </div>


                </div>

                <div class="bg-white/90 border border-white/50 rounded-2xl shadow-sm overflow-hidden">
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
                                    <td colspan="10" class="px-4 py-12 text-center text-slate-500">No Booked Appointments yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($requests as $r): ?>
                                    <?php
                                    $st = strtolower(trim((string) ($r['status'] ?? '')));
                                    $is_cancelled = ($st === 'cancelled')
                                        || ($st === 'rejected')
                                        || !empty($r['is_appt_cancelled']);
                                    $is_stable = !$is_cancelled && in_array($st, ['assigned', 'auto_assigned', 'confirmed', 'scheduled', 'booked'], true);
                                    $rowClass = $is_cancelled
                                        ? 'bg-red-50/90 hover:bg-red-50'
                                        : ($is_stable ? 'hover:bg-slate-50/80' : 'appt-row-needs-assignment');
                                    $ss = is_string($r['slot_start_time'] ?? null) ? substr((string) $r['slot_start_time'], 0, 5) : '';
                                    $se = is_string($r['slot_end_time'] ?? null) ? substr((string) $r['slot_end_time'], 0, 5) : '';
                                    $slotLabel = $ss . ($se !== '' ? ' - ' . $se : '');
                                    $contact = trim((string) ($r['athlete_phone'] ?? ''));
                                    if ($contact === '') {
                                        $contact = trim((string) ($r['athlete_email'] ?? ''));
                                    }
                                    if ($contact === '') {
                                        $contact = '—';
                                    }
                                    ?>
                                    <tr class="<?php echo htmlspecialchars($rowClass, ENT_QUOTES, 'UTF-8'); ?> transition-colors" data-requested-date="<?php echo htmlspecialchars((string) ($r['requested_date'] ?? '')); ?>">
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
                                            <?php if ($is_cancelled): ?>
                                                <span class="text-red-600 font-bold">Cancelled</span>
                                            <?php elseif ($st === 'assigned' || $st === 'auto_assigned' || $st === 'booked'): ?>
                                                <span class="text-emerald-600 font-bold">Assigned to <?php echo htmlspecialchars((string) ($r['specialist_name'] ?? 'specialist')); ?></span>
                                            <?php else: ?>
                                                <span class="text-orange-500 italic">Pending assignment</span>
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
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('appointmentSearch');
            const dateInput = document.getElementById('appointmentDateFilter');
            const clearDateBtn = document.getElementById('clearDateFilter');
            const tableRows = document.querySelectorAll('tbody tr');
            
            function applyFilters() {
                const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
                const selectedDate = dateInput ? dateInput.value : '';

                if (selectedDate) {
                    clearDateBtn.classList.remove('hidden');
                } else {
                    clearDateBtn.classList.add('hidden');
                }

                tableRows.forEach(row => {
                    // Skip the "No results" row if it exists
                    if (row.cells.length < 2) return;

                    const rowText = row.textContent.toLowerCase();
                    const rowDate = row.getAttribute('data-requested-date') || '';

                    const matchesText = rowText.includes(query);
                    const matchesDate = !selectedDate || (rowDate === selectedDate);

                    if (matchesText && matchesDate) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            }

            if (searchInput) {
                searchInput.addEventListener('input', applyFilters);
            }

            if (dateInput) {
                dateInput.addEventListener('change', applyFilters);
            }

            if (clearDateBtn) {
                clearDateBtn.addEventListener('click', function() {
                    dateInput.value = '';
                    applyFilters();
                });
            }

            // Mobile menu toggle logic
            const mobileMenuBtn = document.getElementById('mobile-menu-btn');
            const sidebar = document.querySelector('aside');
            if (mobileMenuBtn && sidebar) {
                mobileMenuBtn.addEventListener('click', function() {
                    sidebar.classList.toggle('-translate-x-full');
                });
            }
        });
    </script>
</body>
</html>

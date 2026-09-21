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

    // Bidirectional repair: if an appointment is 'scheduled', but its corresponding appointment_requests is 'cancelled'
    // AND session_allocations is 'cancelled' (cancelled from scheduler or frontdesk), sync appointments to 'Cancelled'.
    $conn->query("
        UPDATE appointments a
        INNER JOIN appointment_requests ar
            ON ar.registration_id = a.registration_id
           AND ar.requested_date = DATE(a.start_time)
           AND TIME(ar.slot_start_time) = TIME(a.start_time)
           AND (a.staff_id = 0 OR a.staff_id IS NULL OR ar.assigned_staff_id = a.staff_id)
           AND LOWER(TRIM(COALESCE(ar.status, ''))) = 'cancelled'
        LEFT JOIN session_allocations sa
            ON sa.registration_id = a.registration_id
           AND sa.scheduled_date = DATE(a.start_time)
           AND TIME(sa.scheduled_time) = TIME(a.start_time)
        SET a.status = 'Cancelled', a.updated_at = NOW()
        WHERE LOWER(TRIM(COALESCE(a.status, ''))) = 'scheduled'
          AND a.start_time >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
          AND (sa.id IS NULL OR LOWER(TRIM(COALESCE(sa.status, ''))) = 'cancelled')
    ");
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
        SELECT a.id, a.registration_id, a.start_time, a.end_time, a.status,
               COALESCE(NULLIF(a.staff_id, 0), NULLIF(ar.assigned_staff_id, 0), NULLIF(r.allotted_staff_id, 0), 0) AS staff_id,
               COALESCE(NULLIF(a.department_id, 0), u.department_id, ar.department_id, r.allotted_department_id, 0) AS department_id,
               r.full_name AS client_name, COALESCE(r.category, '') AS client_category,
               COALESCE(
                   NULLIF(TRIM(CASE WHEN INSTR(COALESCE(up.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(up.full_name, '') END), ''),
                   NULLIF(TRIM(CASE WHEN INSTR(COALESCE(s.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(s.full_name, '') END), ''),
                   NULLIF(TRIM(CASE WHEN INSTR(COALESCE(u.full_name, ''), '@') > 0 THEN '' ELSE COALESCE(u.full_name, '') END), ''),
                   NULLIF(TRIM(u.username), ''),
                   CONCAT('Staff #', COALESCE(NULLIF(a.staff_id, 0), NULLIF(ar.assigned_staff_id, 0), NULLIF(r.allotted_staff_id, 0)))
               ) AS specialist_name,
               COALESCE(d.name, s.department, '') AS department_name
        FROM appointments a
        LEFT JOIN registrations r ON r.id = a.registration_id
        LEFT JOIN appointment_requests ar ON ar.id = (
            SELECT MAX(ar2.id)
            FROM appointment_requests ar2
            WHERE ar2.registration_id = a.registration_id
              AND ar2.requested_date = DATE(a.start_time)
              AND (
                  TIME(ar2.slot_start_time) = TIME(a.start_time)
                  OR (a.staff_id > 0 AND ar2.assigned_staff_id = a.staff_id)
              )
              AND LOWER(COALESCE(ar2.status, '')) NOT IN ('cancelled', 'rejected')
        )
        LEFT JOIN staff s ON s.staff_id = COALESCE(NULLIF(a.staff_id, 0), NULLIF(ar.assigned_staff_id, 0), NULLIF(r.allotted_staff_id, 0))
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN departments d ON d.id = COALESCE(NULLIF(a.department_id, 0), u.department_id, ar.department_id, r.allotted_department_id)
        WHERE " . implode(' AND ', $where) . "
        GROUP BY a.id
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

// Departments for the "Book an Appointment" sub-tab (excludes non-bookable management departments and IT Support).
$booking_departments = [];
$dept_res = $conn->query("SELECT id, name FROM departments WHERE (is_bookable = 1 OR is_bookable IS NULL) AND name != 'IT Support' ORDER BY name ASC");
if ($dept_res) {
    while ($row = $dept_res->fetch_assoc()) {
        $booking_departments[] = $row;
    }
}

$conn->close();

$it_nav_active = 'cancel_appointments';
$it_on_dashboard = false;
$page_title = 'Appointments';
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
<div class="flex h-screen overflow-hidden">
    <?php include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Appointments';
        $it_header_subtitle = 'View, cancel, and book appointments across the centre';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-4 md:p-6">

            <!-- Sub-tabs -->
            <div class="inline-flex bg-white/80 border border-slate-200 rounded-2xl p-1 shadow-sm mb-6">
                <button type="button" id="apptTabCancelBtn"
                    class="appt-subtab-btn px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all bg-[#005af5] text-white shadow-lg shadow-blue-500/20">Cancel
                    Appointments</button>
                <button type="button" id="apptTabBookBtn"
                    class="appt-subtab-btn px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600 hover:bg-white/80">Book
                    an Appointment</button>
            </div>

            <!-- ==================== Cancel Appointments panel (unchanged behaviour) ==================== -->
            <div id="apptCancelPanel">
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
                                    <tr class="hover:bg-slate-50/80"
                                        data-appt-id="<?php echo (int)$ap['id']; ?>"
                                        data-dept-id="<?php echo (int)($ap['department_id'] ?? 0); ?>"
                                        data-staff-id="<?php echo (int)($ap['staff_id'] ?? 0); ?>"
                                        data-client-name="<?php echo htmlspecialchars((string)($ap['client_name'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-dept-name="<?php echo htmlspecialchars((string)($ap['department_name'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-spec-name="<?php echo htmlspecialchars((string)($ap['specialist_name'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-start-fmt="<?php echo htmlspecialchars($start_fmt, ENT_QUOTES, 'UTF-8'); ?>">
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
                                                <div class="inline-flex items-center justify-end gap-2">
                                                    <button type="button" class="js-change-specialist px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-colors" data-id="<?php echo (int)$ap['id']; ?>">
                                                        Change Specialist
                                                    </button>
                                                    <button type="button" class="js-change-department px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-white text-xs font-bold transition-colors" data-id="<?php echo (int)$ap['id']; ?>">
                                                        Change Department
                                                    </button>
                                                    <button type="button" class="js-cancel-appt px-3 py-1.5 rounded-lg bg-red-600 hover:bg-red-500 text-white text-xs font-bold transition-colors" data-id="<?php echo (int)$ap['id']; ?>">
                                                        Cancel
                                                    </button>
                                                </div>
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

            <!-- ==================== Book an Appointment panel ==================== -->
            <div id="apptBookPanel" class="hidden">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

                    <!-- Patient search & list -->
                    <div class="lg:col-span-4 bg-white/90 border border-white/50 rounded-2xl shadow-sm overflow-hidden flex flex-col">
                        <div class="p-4 border-b border-slate-100">
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1.5">Search Patient</label>
                            <input type="text" id="bookPatientSearch" placeholder="Search by name or ID…"
                                class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-blue-500">
                            <p class="text-[10px] text-slate-400 font-semibold mt-1.5">Interns are excluded from this list.</p>
                        </div>
                        <div id="bookPatientList" class="flex-1 overflow-y-auto max-h-[520px] divide-y divide-slate-100">
                            <p class="p-6 text-center text-xs font-bold text-slate-400">Loading patients…</p>
                        </div>
                    </div>

                    <!-- Booking form -->
                    <div class="lg:col-span-8 bg-white/90 border border-white/50 rounded-2xl shadow-sm p-6">
                        <div id="bookSelectedPatientBox" class="hidden mb-5 p-4 bg-blue-50 border border-blue-200 rounded-xl flex items-center justify-between">
                            <div>
                                <p class="text-[10px] font-black text-blue-500 uppercase tracking-widest">Booking for</p>
                                <p id="bookSelectedPatientName" class="text-sm font-black text-[#0a192f]"></p>
                            </div>
                            <button type="button" id="bookClearPatientBtn" class="text-xs font-bold text-blue-600 hover:text-blue-800">Change</button>
                        </div>
                        <div id="bookNoPatientMsg" class="mb-5 p-4 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-400 text-center">
                            Select a patient from the list to start booking.
                        </div>

                        <div id="bookFormFields" class="hidden space-y-5">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1.5">Department</label>
                                    <select id="bookDepartmentSelect" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-blue-500">
                                        <option value="">Select department…</option>
                                        <?php foreach ($booking_departments as $d): ?>
                                            <option value="<?php echo (int)$d['id']; ?>" data-name="<?php echo htmlspecialchars($d['name'], ENT_QUOTES); ?>">
                                                <?php echo htmlspecialchars($d['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1.5">Date</label>
                                    <input type="date" id="bookDateInput" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-blue-500">
                                </div>
                            </div>

                            <div id="bookSpecialistSection" class="hidden">
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Specialist</label>
                                <div id="bookSpecialistList" class="flex flex-wrap gap-2"></div>
                            </div>

                            <div id="bookSlotSection" class="hidden">
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Available Slots</label>
                                <div id="bookSlotList" class="flex flex-wrap gap-2"></div>
                            </div>

                            <div id="bookSummaryBox" class="hidden p-4 bg-emerald-50 border border-emerald-200 rounded-xl">
                                <p class="text-[10px] font-black text-emerald-600 uppercase tracking-widest mb-1">Ready to book</p>
                                <p id="bookSummaryText" class="text-sm font-bold text-[#0a192f]"></p>
                            </div>

                            <div id="bookMsg" class="hidden rounded-xl px-4 py-3 text-sm font-medium"></div>

                            <button type="button" id="bookConfirmBtn" disabled
                                class="w-full py-3 bg-slate-300 text-white rounded-xl text-sm font-bold uppercase tracking-widest transition-all disabled:cursor-not-allowed">
                                Book Appointment
                            </button>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </main>
</div>

<!-- Change Specialist Modal -->
<div id="changeSpecialistModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 z-50 hidden">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-100 max-w-md w-full p-6 transition-all transform scale-100">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <h3 class="text-base font-extrabold text-[#0a192f]">Change Assigned Specialist</h3>
            <button type="button" id="closeChangeSpecModalBtn" class="text-slate-400 hover:text-slate-600 text-lg font-bold">✕</button>
        </div>
        
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 mb-4 space-y-1.5 text-xs text-slate-600">
            <p><span class="font-bold text-slate-800">Appointment ID:</span> <span id="csModalApptId" class="font-mono"></span></p>
            <p><span class="font-bold text-slate-800">Client:</span> <span id="csModalClient"></span></p>
            <p><span class="font-bold text-slate-800">Department:</span> <span id="csModalDept"></span></p>
            <p><span class="font-bold text-slate-800">Date & Time:</span> <span id="csModalStart"></span></p>
            <p><span class="font-bold text-slate-800">Current Specialist:</span> <span id="csModalCurrentSpec" class="font-bold text-blue-600"></span></p>
        </div>

        <form id="changeSpecialistForm">
            <input type="hidden" id="csModalApptIdInput" name="appointment_id" value="">
            <div class="mb-5">
                <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Select New Specialist</label>
                <select id="csModalSelect" name="new_staff_id" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-blue-500 bg-white">
                    <option value="">Loading specialists…</option>
                </select>
            </div>

            <div id="csModalMsg" class="hidden mb-4 rounded-xl px-4 py-2.5 text-xs font-medium"></div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button" id="cancelChangeSpecModalBtn" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition-colors">
                    Cancel
                </button>
                <button type="submit" id="saveChangeSpecBtn" class="px-5 py-2 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-colors">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Change Department Modal -->
<div id="changeDeptModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 z-50 hidden">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-100 max-w-md w-full p-6 transition-all transform scale-100">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <h3 class="text-base font-extrabold text-[#0a192f]">Change Department</h3>
            <button type="button" id="closeChangeDeptModalBtn" class="text-slate-400 hover:text-slate-600 text-lg font-bold">✕</button>
        </div>

        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 mb-4 space-y-1.5 text-xs text-slate-600">
            <p><span class="font-bold text-slate-800">Appointment ID:</span> <span id="cdModalApptId" class="font-mono"></span></p>
            <p><span class="font-bold text-slate-800">Client:</span> <span id="cdModalClient"></span></p>
            <p><span class="font-bold text-slate-800">Specialist:</span> <span id="cdModalSpec"></span></p>
            <p><span class="font-bold text-slate-800">Date & Time:</span> <span id="cdModalStart"></span></p>
            <p><span class="font-bold text-slate-800">Current Department:</span> <span id="cdModalCurrentDept" class="font-bold text-amber-600"></span></p>
        </div>

        <form id="changeDeptForm">
            <input type="hidden" id="cdModalApptIdInput" name="appointment_id" value="">
            <div class="mb-5">
                <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Select Correct Department</label>
                <select id="cdModalSelect" name="new_department_id" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-blue-500 bg-white">
                    <option value="">Select department…</option>
                    <?php foreach ($booking_departments as $d): ?>
                        <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="text-[10px] text-slate-400 font-semibold mt-1.5">The assigned specialist must already be mapped to the department you pick.</p>
            </div>

            <div id="cdModalMsg" class="hidden mb-4 rounded-xl px-4 py-2.5 text-xs font-medium"></div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button" id="cancelChangeDeptModalBtn" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition-colors">
                    Cancel
                </button>
                <button type="submit" id="saveChangeDeptBtn" class="px-5 py-2 rounded-lg bg-amber-500 hover:bg-amber-400 text-white text-xs font-bold transition-colors">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    // ---------- Sub-tab switching ----------
    var cancelPanel = document.getElementById('apptCancelPanel');
    var bookPanel = document.getElementById('apptBookPanel');
    var cancelBtn = document.getElementById('apptTabCancelBtn');
    var bookBtn = document.getElementById('apptTabBookBtn');
    var activeCls = 'appt-subtab-btn px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all bg-[#005af5] text-white shadow-lg shadow-blue-500/20';
    var inactiveCls = 'appt-subtab-btn px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600 hover:bg-white/80';

    cancelBtn.addEventListener('click', function () {
        cancelPanel.classList.remove('hidden');
        bookPanel.classList.add('hidden');
        cancelBtn.className = activeCls;
        bookBtn.className = inactiveCls;
    });
    bookBtn.addEventListener('click', function () {
        bookPanel.classList.remove('hidden');
        cancelPanel.classList.add('hidden');
        bookBtn.className = activeCls;
        cancelBtn.className = inactiveCls;
        if (!bookPatientsLoaded) loadPatientList('');
    });

    // ---------- Cancel Appointments logic (unchanged) ----------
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
                        var rows = document.querySelectorAll('tr[data-appt-id="' + id + '"]');
                        rows.forEach(function (row) {
                            var statusCell = row.querySelector('td:nth-child(6) span');
                            if (statusCell) {
                                statusCell.textContent = 'Cancelled';
                                statusCell.className = 'text-xs font-bold px-2 py-0.5 rounded border bg-slate-100 text-slate-600 border-slate-200';
                            }
                            var actCell = row.querySelector('td:nth-child(7)');
                            if (actCell) {
                                actCell.innerHTML = '<span class="text-slate-400 text-xs">—</span>';
                            }
                        });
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

    // ---------- Book an Appointment logic ----------
    var bookPatientsLoaded = false;
    var bookState = {
        patientId: null,
        patientName: null,
        departmentId: null,
        departmentName: null,
        date: null,
        staffId: null,
        staffName: null,
        time: null,
        timeLabel: null,
    };

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = str === null || str === undefined ? '' : String(str);
        return div.innerHTML;
    }

    function showBookMsg(text, ok) {
        var el = document.getElementById('bookMsg');
        el.textContent = text;
        el.className = 'rounded-xl px-4 py-3 text-sm font-medium ' + (ok ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200');
        el.classList.remove('hidden');
    }

    function renderPatientList(clients) {
        var list = document.getElementById('bookPatientList');
        if (!clients || clients.length === 0) {
            list.innerHTML = '<p class="p-6 text-center text-xs font-bold text-slate-400">No matching patients found.</p>';
            return;
        }
        list.innerHTML = clients.map(function (c) {
            return '<button type="button" class="book-patient-btn w-full text-left px-4 py-3 hover:bg-blue-50 transition-colors" data-id="' + c.id + '" data-name="' + escapeHtml(c.full_name) + '">' +
                '<span class="block text-sm font-bold text-[#0a192f]">' + escapeHtml(c.full_name) + '</span>' +
                '<span class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">' + escapeHtml(c.category || '—') + (c.sport_type ? ' · ' + escapeHtml(c.sport_type) : '') + '</span>' +
                '</button>';
        }).join('');
        list.querySelectorAll('.book-patient-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                selectPatient(parseInt(btn.getAttribute('data-id'), 10), btn.getAttribute('data-name'));
            });
        });
    }

    var patientSearchDebounce = null;
    function loadPatientList(q) {
        var list = document.getElementById('bookPatientList');
        list.innerHTML = '<p class="p-6 text-center text-xs font-bold text-slate-400">Loading…</p>';
        fetch('api_it_bookable_clients.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) {
                    return r.text().then(function (t) {
                        try {
                            var parsed = JSON.parse(t);
                            if (parsed && parsed.message) throw new Error(parsed.message);
                        } catch (e) {}
                        throw new Error('HTTP ' + r.status + ' ' + r.statusText);
                    });
                }
                return r.json();
            })
            .then(function (data) {
                bookPatientsLoaded = true;
                if (!data || !data.ok) {
                    list.innerHTML = '<p class="p-6 text-center text-xs font-bold text-rose-500">' + escapeHtml((data && data.message) || 'Failed to load patients') + '</p>';
                    return;
                }
                renderPatientList(data.clients || []);
            })
            .catch(function (err) {
                console.error('loadPatientList error:', err);
                list.innerHTML = '<p class="p-6 text-center text-xs font-bold text-rose-500">' + escapeHtml(err.message || 'Network error.') + '</p>';
            });
    }
    document.getElementById('bookPatientSearch').addEventListener('input', function () {
        var q = this.value.trim();
        clearTimeout(patientSearchDebounce);
        patientSearchDebounce = setTimeout(function () { loadPatientList(q); }, 280);
    });

    function resetBookingForm(keepPatient) {
        bookState.departmentId = null;
        bookState.departmentName = null;
        bookState.date = null;
        bookState.staffId = null;
        bookState.staffName = null;
        bookState.time = null;
        bookState.timeLabel = null;
        document.getElementById('bookDepartmentSelect').value = '';
        document.getElementById('bookDateInput').value = '';
        document.getElementById('bookSpecialistSection').classList.add('hidden');
        document.getElementById('bookSpecialistList').innerHTML = '';
        document.getElementById('bookSlotSection').classList.add('hidden');
        document.getElementById('bookSlotList').innerHTML = '';
        document.getElementById('bookSummaryBox').classList.add('hidden');
        document.getElementById('bookMsg').classList.add('hidden');
        var confirmBtn = document.getElementById('bookConfirmBtn');
        confirmBtn.disabled = true;
        confirmBtn.className = 'w-full py-3 bg-slate-300 text-white rounded-xl text-sm font-bold uppercase tracking-widest transition-all disabled:cursor-not-allowed';
        if (!keepPatient) {
            bookState.patientId = null;
            bookState.patientName = null;
            document.getElementById('bookSelectedPatientBox').classList.add('hidden');
            document.getElementById('bookNoPatientMsg').classList.remove('hidden');
            document.getElementById('bookFormFields').classList.add('hidden');
        }
    }

    function selectPatient(id, name) {
        bookState.patientId = id;
        bookState.patientName = name;
        document.getElementById('bookSelectedPatientName').textContent = name;
        document.getElementById('bookSelectedPatientBox').classList.remove('hidden');
        document.getElementById('bookNoPatientMsg').classList.add('hidden');
        document.getElementById('bookFormFields').classList.remove('hidden');
        resetBookingForm(true);
        // Sensible default date: today
        var today = new Date().toISOString().slice(0, 10);
        document.getElementById('bookDateInput').value = today;
        document.getElementById('bookDateInput').min = today;
    }
    document.getElementById('bookClearPatientBtn').addEventListener('click', function () {
        resetBookingForm(false);
    });

    function maybeLoadSpecialists() {
        var deptSelect = document.getElementById('bookDepartmentSelect');
        var date = document.getElementById('bookDateInput').value;
        var deptId = deptSelect.value;
        document.getElementById('bookSpecialistSection').classList.add('hidden');
        document.getElementById('bookSlotSection').classList.add('hidden');
        document.getElementById('bookSummaryBox').classList.add('hidden');
        document.getElementById('bookConfirmBtn').disabled = true;
        bookState.staffId = null;
        bookState.time = null;
        if (!deptId || !date) return;

        bookState.departmentId = deptId;
        bookState.departmentName = deptSelect.options[deptSelect.selectedIndex].getAttribute('data-name');
        bookState.date = date;

        var specialistList = document.getElementById('bookSpecialistList');
        var specialistSection = document.getElementById('bookSpecialistSection');
        specialistSection.classList.remove('hidden');
        specialistList.innerHTML = '<p class="text-xs font-bold text-slate-400">Loading specialists…</p>';

        fetch('get_in_office_specialists.php?department_id=' + encodeURIComponent(deptId) + '&date=' + encodeURIComponent(date) + '&include_all=1&override_same_day_deadline=1')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var specialists = (data && data.specialists) || [];
                if (specialists.length === 0) {
                    specialistList.innerHTML = '<p class="text-xs font-bold text-slate-400">No specialists available for this department.</p>';
                    return;
                }
                specialistList.innerHTML = '';
                specialists.forEach(function (s) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'book-specialist-btn px-4 py-2 rounded-xl border-2 border-slate-200 text-sm font-bold text-slate-600 hover:border-blue-300 transition-all';
                    btn.textContent = s.full_name;
                    btn.addEventListener('click', function () {
                        document.querySelectorAll('.book-specialist-btn').forEach(function (b) {
                            b.className = 'book-specialist-btn px-4 py-2 rounded-xl border-2 border-slate-200 text-sm font-bold text-slate-600 hover:border-blue-300 transition-all';
                        });
                        btn.className = 'book-specialist-btn px-4 py-2 rounded-xl border-2 border-blue-600 bg-blue-50 text-sm font-bold text-blue-700 transition-all';
                        bookState.staffId = s.staff_id;
                        bookState.staffName = s.full_name;
                        loadSlots();
                    });
                    specialistList.appendChild(btn);
                });
            })
            .catch(function () {
                specialistList.innerHTML = '<p class="text-xs font-bold text-rose-500">Failed to load specialists.</p>';
            });
    }
    document.getElementById('bookDepartmentSelect').addEventListener('change', maybeLoadSpecialists);
    document.getElementById('bookDateInput').addEventListener('change', maybeLoadSpecialists);

    function loadSlots() {
        document.getElementById('bookSlotSection').classList.add('hidden');
        document.getElementById('bookSummaryBox').classList.add('hidden');
        document.getElementById('bookConfirmBtn').disabled = true;
        bookState.time = null;
        if (!bookState.staffId || !bookState.date) return;

        var slotSection = document.getElementById('bookSlotSection');
        var slotList = document.getElementById('bookSlotList');
        slotSection.classList.remove('hidden');
        slotList.innerHTML = '<p class="text-xs font-bold text-slate-400">Loading slots…</p>';

        var url = 'get_available_slots.php?staff_id=' + encodeURIComponent(bookState.staffId) +
            '&date=' + encodeURIComponent(bookState.date) +
            '&department=' + encodeURIComponent(bookState.departmentName) +
            '&override_same_day_deadline=1';
        fetch(url)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) {
                    slotList.innerHTML = '<p class="text-xs font-bold text-rose-500">' + escapeHtml(data.message || 'Failed to load slots') + '</p>';
                    return;
                }
                if (data.in_office_required) {
                    slotList.innerHTML = '<p class="text-xs font-bold text-amber-600">This specialist is not currently checked in for a same-day booking.</p>';
                    return;
                }
                var slots = data.slots || [];
                if (slots.length === 0) {
                    slotList.innerHTML = '<p class="text-xs font-bold text-slate-400">No open slots for this specialist on this date.</p>';
                    return;
                }
                slotList.innerHTML = '';
                slots.forEach(function (s) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'book-slot-btn px-3 py-2 rounded-lg border-2 border-slate-200 text-xs font-bold text-slate-600 hover:border-blue-300 transition-all';
                    btn.textContent = s.label;
                    btn.addEventListener('click', function () {
                        document.querySelectorAll('.book-slot-btn').forEach(function (b) {
                            b.className = 'book-slot-btn px-3 py-2 rounded-lg border-2 border-slate-200 text-xs font-bold text-slate-600 hover:border-blue-300 transition-all';
                        });
                        btn.className = 'book-slot-btn px-3 py-2 rounded-lg border-2 border-blue-600 bg-blue-50 text-xs font-bold text-blue-700 transition-all';
                        bookState.time = s.time;
                        bookState.timeLabel = s.label;
                        updateSummary();
                    });
                    slotList.appendChild(btn);
                });
            })
            .catch(function () {
                slotList.innerHTML = '<p class="text-xs font-bold text-rose-500">Failed to load slots.</p>';
            });
    }

    function updateSummary() {
        var box = document.getElementById('bookSummaryBox');
        var confirmBtn = document.getElementById('bookConfirmBtn');
        if (!bookState.patientId || !bookState.staffId || !bookState.time) {
            box.classList.add('hidden');
            confirmBtn.disabled = true;
            confirmBtn.className = 'w-full py-3 bg-slate-300 text-white rounded-xl text-sm font-bold uppercase tracking-widest transition-all disabled:cursor-not-allowed';
            return;
        }
        box.classList.remove('hidden');
        document.getElementById('bookSummaryText').textContent =
            bookState.patientName + ' with ' + bookState.staffName + ' (' + bookState.departmentName + ') on ' +
            bookState.date + ', ' + bookState.timeLabel;
        confirmBtn.disabled = false;
        confirmBtn.className = 'w-full py-3 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-sm font-bold uppercase tracking-widest transition-all';
    }

    document.getElementById('bookConfirmBtn').addEventListener('click', function () {
        if (!bookState.patientId || !bookState.staffId || !bookState.time) return;
        var btn = this;
        btn.disabled = true;
        btn.textContent = 'Booking…';
        document.getElementById('bookMsg').classList.add('hidden');

        var fd = new FormData();
        fd.append('registration_id', bookState.patientId);
        fd.append('staff_id', bookState.staffId);
        fd.append('department_id', bookState.departmentId);
        fd.append('appointment_date', bookState.date);
        fd.append('appointment_time', bookState.time);
        fd.append('express_booking', '1');
        fd.append('override_same_day_deadline', '1');

        fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                btn.disabled = false;
                btn.textContent = 'Book Appointment';
                if (d.ok) {
                    showBookMsg(d.message || 'Appointment booked successfully.', true);
                    resetBookingForm(false);
                    document.getElementById('bookPatientSearch').value = '';
                    loadPatientList('');
                } else {
                    showBookMsg(d.message || 'Booking failed.', false);
                }
            })
            .catch(function () {
                btn.disabled = false;
                btn.textContent = 'Book Appointment';
                showBookMsg('Network error.', false);
            });
    });

    // ---------- Change Specialist logic ----------
    function showCSMsg(text, ok) {
        var csModalMsg = document.getElementById('csModalMsg');
        if (!csModalMsg) return;
        csModalMsg.textContent = text;
        csModalMsg.className = 'mb-4 rounded-xl px-4 py-2.5 text-xs font-medium ' + (ok ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200');
        csModalMsg.classList.remove('hidden');
    }

    function closeCSModal() {
        var csModal = document.getElementById('changeSpecialistModal');
        var csModalMsg = document.getElementById('csModalMsg');
        var csForm = document.getElementById('changeSpecialistForm');
        if (csModal) csModal.classList.add('hidden');
        if (csModalMsg) csModalMsg.classList.add('hidden');
        if (csForm) csForm.reset();
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('#closeChangeSpecModalBtn') || e.target.closest('#cancelChangeSpecModalBtn')) {
            closeCSModal();
            return;
        }

        var btn = e.target.closest('.js-change-specialist');
        if (!btn) return;

        var apptId = btn.getAttribute('data-id');
        var row = btn.closest('tr') || document.querySelector('tr[data-appt-id="' + apptId + '"]');
        if (!row) return;

        var deptId = row.getAttribute('data-dept-id');
        var deptName = row.getAttribute('data-dept-name') || '—';
        var clientName = row.getAttribute('data-client-name') || '—';
        var currentSpecName = row.getAttribute('data-spec-name') || '—';
        var currentStaffId = row.getAttribute('data-staff-id');
        var startFmt = row.getAttribute('data-start-fmt') || '—';

        var csModal = document.getElementById('changeSpecialistModal');
        var csSelectEl = document.getElementById('csModalSelect');
        var csModalMsg = document.getElementById('csModalMsg');
        var csSaveBtn = document.getElementById('saveChangeSpecBtn');

        document.getElementById('csModalApptId').textContent = '#' + apptId;
        document.getElementById('csModalApptIdInput').value = apptId;
        document.getElementById('csModalClient').textContent = clientName;
        document.getElementById('csModalDept').textContent = deptName;
        document.getElementById('csModalStart').textContent = startFmt;
        document.getElementById('csModalCurrentSpec').textContent = currentSpecName;

        if (csModalMsg) csModalMsg.classList.add('hidden');
        if (csSelectEl) csSelectEl.innerHTML = '<option value="">Loading specialists…</option>';
        if (csSaveBtn) csSaveBtn.disabled = true;

        if (csModal) csModal.classList.remove('hidden');

        fetch('api_it_get_department_specialists.php?department_id=' + encodeURIComponent(deptId) + '&appointment_id=' + encodeURIComponent(apptId))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!csSelectEl) return;
                if (!data.ok) {
                    csSelectEl.innerHTML = '<option value="">' + escapeHtml(data.message || 'No specialists found') + '</option>';
                    return;
                }
                if (!data.specialists || data.specialists.length === 0) {
                    csSelectEl.innerHTML = '<option value="">No specialists found for this department</option>';
                    return;
                }
                csSelectEl.innerHTML = '<option value="">Select a specialist…</option>' +
                    data.specialists.map(function (s) {
                        var isCurrent = String(s.staff_id) === String(currentStaffId);
                        return '<option value="' + s.staff_id + '"' + (isCurrent ? ' selected' : '') + '>' +
                            escapeHtml(s.full_name) + (isCurrent ? ' (Current)' : '') +
                            '</option>';
                    }).join('');
                if (csSaveBtn) csSaveBtn.disabled = false;
            })
            .catch(function (err) {
                if (csSelectEl) csSelectEl.innerHTML = '<option value="">Error loading specialists</option>';
            });
    });

    var csForm = document.getElementById('changeSpecialistForm');
    if (csForm) {
        csForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var csSelectEl = document.getElementById('csModalSelect');
            var csSaveBtn = document.getElementById('saveChangeSpecBtn');
            var apptId = document.getElementById('csModalApptIdInput').value;
            var newStaffId = csSelectEl ? csSelectEl.value : '';
            if (!apptId || !newStaffId) {
                showCSMsg('Please select a specialist.', false);
                return;
            }

            if (csSaveBtn) {
                csSaveBtn.disabled = true;
                csSaveBtn.textContent = 'Saving…';
            }
            var csModalMsg = document.getElementById('csModalMsg');
            if (csModalMsg) csModalMsg.classList.add('hidden');

            var fd = new FormData();
            fd.append('appointment_id', apptId);
            fd.append('new_staff_id', newStaffId);

            fetch('api_it_change_appointment_specialist.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (csSaveBtn) {
                        csSaveBtn.disabled = false;
                        csSaveBtn.textContent = 'Save Changes';
                    }
                    if (data.ok) {
                        showMsg(data.message || 'Specialist updated successfully.', true);
                        var row = document.querySelector('tr[data-appt-id="' + apptId + '"]');
                        if (row) {
                            row.setAttribute('data-staff-id', data.new_specialist_id);
                            row.setAttribute('data-spec-name', data.new_specialist_name);
                            var specCell = row.querySelector('td:nth-child(3)');
                            if (specCell) {
                                specCell.textContent = data.new_specialist_name;
                            }
                        }
                        closeCSModal();
                    } else {
                        showCSMsg(data.message || 'Failed to change specialist.', false);
                    }
                })
                .catch(function () {
                    if (csSaveBtn) {
                        csSaveBtn.disabled = false;
                        csSaveBtn.textContent = 'Save Changes';
                    }
                    showCSMsg('Network error occurred.', false);
                });
        });
    }

    // ---------- Change Department logic ----------
    function showCDMsg(text, ok) {
        var cdModalMsg = document.getElementById('cdModalMsg');
        if (!cdModalMsg) return;
        cdModalMsg.textContent = text;
        cdModalMsg.className = 'mb-4 rounded-xl px-4 py-2.5 text-xs font-medium ' + (ok ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200');
        cdModalMsg.classList.remove('hidden');
    }

    function closeCDModal() {
        var cdModal = document.getElementById('changeDeptModal');
        var cdModalMsg = document.getElementById('cdModalMsg');
        var cdForm = document.getElementById('changeDeptForm');
        if (cdModal) cdModal.classList.add('hidden');
        if (cdModalMsg) cdModalMsg.classList.add('hidden');
        if (cdForm) cdForm.reset();
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('#closeChangeDeptModalBtn') || e.target.closest('#cancelChangeDeptModalBtn')) {
            closeCDModal();
            return;
        }

        var btn = e.target.closest('.js-change-department');
        if (!btn) return;

        var apptId = btn.getAttribute('data-id');
        var row = btn.closest('tr') || document.querySelector('tr[data-appt-id="' + apptId + '"]');
        if (!row) return;

        var deptId = row.getAttribute('data-dept-id');
        var deptName = row.getAttribute('data-dept-name') || '—';
        var clientName = row.getAttribute('data-client-name') || '—';
        var specName = row.getAttribute('data-spec-name') || '—';
        var startFmt = row.getAttribute('data-start-fmt') || '—';

        var cdModal = document.getElementById('changeDeptModal');
        var cdSelectEl = document.getElementById('cdModalSelect');
        var cdModalMsg = document.getElementById('cdModalMsg');

        document.getElementById('cdModalApptId').textContent = '#' + apptId;
        document.getElementById('cdModalApptIdInput').value = apptId;
        document.getElementById('cdModalClient').textContent = clientName;
        document.getElementById('cdModalSpec').textContent = specName;
        document.getElementById('cdModalStart').textContent = startFmt;
        document.getElementById('cdModalCurrentDept').textContent = deptName;

        if (cdModalMsg) cdModalMsg.classList.add('hidden');
        if (cdSelectEl) {
            Array.prototype.forEach.call(cdSelectEl.options, function (opt) {
                opt.selected = (opt.value !== '' && opt.value === String(deptId));
            });
        }

        if (cdModal) cdModal.classList.remove('hidden');
    });

    var cdForm = document.getElementById('changeDeptForm');
    if (cdForm) {
        cdForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var cdSelectEl = document.getElementById('cdModalSelect');
            var cdSaveBtn = document.getElementById('saveChangeDeptBtn');
            var apptId = document.getElementById('cdModalApptIdInput').value;
            var newDeptId = cdSelectEl ? cdSelectEl.value : '';
            if (!apptId || !newDeptId) {
                showCDMsg('Please select a department.', false);
                return;
            }

            if (cdSaveBtn) {
                cdSaveBtn.disabled = true;
                cdSaveBtn.textContent = 'Saving…';
            }
            var cdModalMsg = document.getElementById('cdModalMsg');
            if (cdModalMsg) cdModalMsg.classList.add('hidden');

            var fd = new FormData();
            fd.append('appointment_id', apptId);
            fd.append('new_department_id', newDeptId);

            fetch('api_it_change_appointment_department.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (cdSaveBtn) {
                        cdSaveBtn.disabled = false;
                        cdSaveBtn.textContent = 'Save Changes';
                    }
                    if (data.ok) {
                        showMsg(data.message || 'Department updated successfully.', true);
                        var row = document.querySelector('tr[data-appt-id="' + apptId + '"]');
                        if (row) {
                            row.setAttribute('data-dept-id', data.new_department_id);
                            row.setAttribute('data-dept-name', data.new_department_name);
                            var deptCell = row.querySelector('td:nth-child(4)');
                            if (deptCell) {
                                deptCell.textContent = data.new_department_name;
                            }
                        }
                        closeCDModal();
                    } else {
                        showCDMsg(data.message || 'Failed to change department.', false);
                    }
                })
                .catch(function () {
                    if (cdSaveBtn) {
                        cdSaveBtn.disabled = false;
                        cdSaveBtn.textContent = 'Save Changes';
                    }
                    showCDMsg('Network error occurred.', false);
                });
        });
    }
})();
</script>
</body>
</html>

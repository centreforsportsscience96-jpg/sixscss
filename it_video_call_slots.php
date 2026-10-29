<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();
require_once __DIR__ . '/includes/video_call_helpers.php';

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');

ensure_video_call_schema($conn);

// Preload departments
$departments = [];
$d_res = $conn->query("SELECT id, name FROM departments WHERE is_bookable = 1 OR is_bookable IS NULL ORDER BY name ASC");
if ($d_res) {
    while ($r = $d_res->fetch_assoc()) {
        $departments[] = $r;
    }
}

// Preload specialists with mapped departments (excluding Super Admin, Director, Admin, IT Support, etc.)
$specialists = [];
$s_res = $conn->query("
    SELECT DISTINCT s.staff_id, s.full_name,
           GROUP_CONCAT(DISTINCT COALESCE(udm.department_id, u.department_id)) AS dept_ids,
           GROUP_CONCAT(DISTINCT d.name SEPARATOR ', ') AS dept_names
    FROM staff s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN user_department_mapping udm ON udm.user_id = u.id
    LEFT JOIN departments d ON (d.id = udm.department_id OR d.id = u.department_id)
    WHERE (u.active IS NULL OR u.active = 1)
      AND COALESCE(u.suspended, 0) = 0
      AND LOWER(TRIM(u.role)) NOT IN ('athlete', 'visitor', 'intern', 'super admin', 'super user', 'director', 'admin', 'it support', 'centre head', 'accountant')
    GROUP BY s.staff_id
    ORDER BY s.full_name ASC
");
if ($s_res) {
    while ($r = $s_res->fetch_assoc()) {
        $specialists[] = [
            'staff_id' => (int)$r['staff_id'],
            'full_name' => trim((string)$r['full_name']),
            'dept_ids' => trim((string)($r['dept_ids'] ?? '')),
            'dept_names' => trim((string)($r['dept_names'] ?? ''))
        ];
    }
}

// Top KPI counts
$total_slots = 0;
$available_slots = 0;
$booked_slots = 0;
$active_specialists = 0;

$kpi_res = $conn->query("
    SELECT 
        COUNT(*) AS total,
        SUM(CASE WHEN is_booked = 0 AND is_active = 1 THEN 1 ELSE 0 END) AS available,
        SUM(CASE WHEN is_booked = 1 THEN 1 ELSE 0 END) AS booked,
        COUNT(DISTINCT staff_id) AS spec_count
    FROM specialist_video_call_slots
");
if ($kpi_res && ($row = $kpi_res->fetch_assoc())) {
    $total_slots = (int)($row['total'] ?? 0);
    $available_slots = (int)($row['available'] ?? 0);
    $booked_slots = (int)($row['booked'] ?? 0);
    $active_specialists = (int)($row['spec_count'] ?? 0);
}

$it_nav_active = 'video_call_slots';
$it_header_title = 'Video Call Slots Management';
$it_header_subtitle = 'Configure and manage available video call appointment slots for specialists, including Google Meet & Zoom meeting links.';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Video Call Slots — IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>

<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <?php include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php require __DIR__ . '/includes/it_header.php'; ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="max-w-7xl mx-auto space-y-6">

                <!-- KPI Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="bg-white/80 backdrop-blur-xl border border-white/60 p-5 rounded-2xl shadow-sm flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-2xl font-bold">📹</div>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Configured Slots</p>
                            <h3 id="kpiTotalSlots" class="text-2xl font-black text-slate-800"><?php echo $total_slots; ?></h3>
                        </div>
                    </div>
                    <div class="bg-white/80 backdrop-blur-xl border border-white/60 p-5 rounded-2xl shadow-sm flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-2xl font-bold">🟢</div>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Available For Booking</p>
                            <h3 id="kpiAvailableSlots" class="text-2xl font-black text-emerald-600"><?php echo $available_slots; ?></h3>
                        </div>
                    </div>
                    <div class="bg-white/80 backdrop-blur-xl border border-white/60 p-5 rounded-2xl shadow-sm flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center text-2xl font-bold">👥</div>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Booked Appointments</p>
                            <h3 id="kpiBookedSlots" class="text-2xl font-black text-purple-600"><?php echo $booked_slots; ?></h3>
                        </div>
                    </div>
                    <div class="bg-white/80 backdrop-blur-xl border border-white/60 p-5 rounded-2xl shadow-sm flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-2xl font-bold">👨‍⚕️</div>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Specialists With Slots</p>
                            <h3 id="kpiSpecialists" class="text-2xl font-black text-slate-800"><?php echo $active_specialists; ?></h3>
                        </div>
                    </div>
                </div>

                <!-- Alert Message Box -->
                <div id="alertBox" class="hidden p-4 rounded-xl text-sm font-semibold flex items-center justify-between transition-all">
                    <span id="alertMsg"></span>
                    <button type="button" onclick="hideAlert()" class="text-slate-400 hover:text-slate-600 ml-4">✕</button>
                </div>

                <!-- Configure Slots Card -->
                <div class="bg-white/80 backdrop-blur-xl border border-white/60 rounded-2xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex items-center justify-between">
                        <div>
                            <h2 class="text-lg font-black text-slate-800 flex items-center gap-2">
                                <span>➕</span> Configure Video Call Slots
                            </h2>
                            <p class="text-xs font-medium text-slate-500 mt-0.5">Add single or multiple bookable video call slots for specialists.</p>
                        </div>
                        <div class="flex items-center gap-2 bg-slate-100/80 p-1 rounded-xl text-xs font-bold">
                            <button type="button" id="btnModeSingle" onclick="setSlotMode('single')" class="px-3 py-1.5 rounded-lg bg-white text-blue-600 shadow-sm transition">Single Slot</button>
                            <button type="button" id="btnModeBulk" onclick="setSlotMode('bulk')" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-blue-600 transition">Slot Generator (Range)</button>
                        </div>
                    </div>

                    <form id="createSlotForm" onsubmit="handleCreateSlots(event)" class="p-6 space-y-5">
                        <input type="hidden" id="formMode" value="single">

                                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <!-- Department -->
                            <div>
                                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Department</label>
                                <select id="slotDept" onchange="onDeptChange()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                                    <option value="">— All / Any Department —</option>
                                    <?php foreach ($departments as $d): ?>
                                        <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Specialist -->
                            <div>
                                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Specialist (Meeting Host) <span class="text-red-500">*</span></label>
                                <select id="slotSpecialist" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                                    <option value="">— Select Specialist —</option>
                                    <?php foreach ($specialists as $s): ?>
                                        <option value="<?php echo (int)$s['staff_id']; ?>" data-dept-ids="<?php echo htmlspecialchars($s['dept_ids'] ?? ''); ?>">
                                            <?php echo htmlspecialchars($s['full_name']); ?><?php echo !empty($s['dept_names']) ? ' (' . htmlspecialchars($s['dept_names']) . ')' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Date Scheduling Configuration Section -->
                        <div class="bg-gradient-to-br from-blue-50/70 via-indigo-50/40 to-slate-50/80 border border-blue-100/90 rounded-2xl p-4 sm:p-5 shadow-xs space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-blue-100/80">
                                <div>
                                    <label class="block text-xs font-black uppercase tracking-wider text-slate-800 flex items-center gap-1.5">
                                        <span>📅</span> Date Scheduling Option <span class="text-red-500">*</span>
                                    </label>
                                    <p class="text-[11px] font-medium text-slate-500 mt-0.5">Choose between daily repetition or a custom date range for these slots.</p>
                                </div>
                                
                                <!-- Toggle Buttons for the 2 Date Options -->
                                <input type="hidden" id="dateMode" value="everyday">
                                <div class="inline-flex p-1 bg-white border border-slate-200 rounded-xl shadow-xs text-xs font-bold">
                                    <button type="button" id="btnDateModeEveryday" onclick="setDateMode('everyday')" class="px-3.5 py-1.5 rounded-lg bg-[#005af5] text-white shadow-sm transition flex items-center gap-1.5 font-bold">
                                        <span>🔁</span> 1. Apply for Everyday
                                    </button>
                                    <button type="button" id="btnDateModeCustom" onclick="setDateMode('custom_range')" class="px-3.5 py-1.5 rounded-lg text-slate-600 hover:text-blue-600 transition flex items-center gap-1.5 font-bold">
                                        <span>📆</span> 2. Apply for Custom Date Range
                                    </button>
                                </div>
                            </div>

                            <!-- Option 1: Apply for Everyday -->
                            <div id="sectionDateEveryday" class="space-y-3">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                            Start From Date <span class="text-red-500">*</span>
                                        </label>
                                        <input type="date" id="everydayStartDate" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>" onchange="updateDateSummary()" class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                            Repeat Period <span class="text-red-500">*</span>
                                        </label>
                                        <select id="everydayDuration" onchange="updateDateSummary()" class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                                            <option value="7">Next 7 Days (1 Week)</option>
                                            <option value="14">Next 14 Days (2 Weeks)</option>
                                            <option value="30" selected>Next 30 Days (1 Month)</option>
                                            <option value="60">Next 60 Days (2 Months)</option>
                                            <option value="90">Next 90 Days (3 Months)</option>
                                            <option value="180">Next 180 Days (6 Months)</option>
                                            <option value="365">Next 365 Days (1 Year)</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 text-xs font-semibold text-blue-900 bg-white/90 border border-blue-200/80 rounded-xl px-3.5 py-2.5">
                                    <span>ℹ️</span>
                                    <span id="everydaySummary">Slots will be generated daily for the next 30 days starting from today.</span>
                                </div>
                            </div>

                            <!-- Option 2: Apply for Custom Date Range -->
                            <div id="sectionDateCustom" class="space-y-3 hidden">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                            From Date <span class="text-red-500">*</span>
                                        </label>
                                        <input type="date" id="customStartDate" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>" onchange="onCustomStartDateChange()" class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                            To Date <span class="text-red-500">*</span>
                                        </label>
                                        <input type="date" id="customEndDate" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>" onchange="updateDateSummary()" class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                                    </div>
                                </div>

                                <div>
                                    <div class="flex items-center justify-between mb-1.5">
                                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                            Days of Week
                                        </label>
                                        <div class="flex items-center gap-2 text-[11px] font-bold">
                                            <button type="button" onclick="setAllCustomDays(true)" class="text-blue-600 hover:underline">Select All</button>
                                            <span class="text-slate-300">|</span>
                                            <button type="button" onclick="setWeekdaysOnly()" class="text-blue-600 hover:underline">Weekdays Only</button>
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-700 cursor-pointer hover:bg-slate-50 transition">
                                            <input type="checkbox" name="customDays" value="Mon" checked onchange="updateDateSummary()" class="rounded text-blue-600 focus:ring-0"> Mon
                                        </label>
                                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-700 cursor-pointer hover:bg-slate-50 transition">
                                            <input type="checkbox" name="customDays" value="Tue" checked onchange="updateDateSummary()" class="rounded text-blue-600 focus:ring-0"> Tue
                                        </label>
                                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-700 cursor-pointer hover:bg-slate-50 transition">
                                            <input type="checkbox" name="customDays" value="Wed" checked onchange="updateDateSummary()" class="rounded text-blue-600 focus:ring-0"> Wed
                                        </label>
                                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-700 cursor-pointer hover:bg-slate-50 transition">
                                            <input type="checkbox" name="customDays" value="Thu" checked onchange="updateDateSummary()" class="rounded text-blue-600 focus:ring-0"> Thu
                                        </label>
                                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-700 cursor-pointer hover:bg-slate-50 transition">
                                            <input type="checkbox" name="customDays" value="Fri" checked onchange="updateDateSummary()" class="rounded text-blue-600 focus:ring-0"> Fri
                                        </label>
                                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-700 cursor-pointer hover:bg-slate-50 transition">
                                            <input type="checkbox" name="customDays" value="Sat" checked onchange="updateDateSummary()" class="rounded text-blue-600 focus:ring-0"> Sat
                                        </label>
                                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-700 cursor-pointer hover:bg-slate-50 transition">
                                            <input type="checkbox" name="customDays" value="Sun" checked onchange="updateDateSummary()" class="rounded text-blue-600 focus:ring-0"> Sun
                                        </label>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 text-xs font-semibold text-blue-900 bg-white/90 border border-blue-200/80 rounded-xl px-3.5 py-2.5">
                                    <span>ℹ️</span>
                                    <span id="customSummary">Slots will be created for the selected dates.</span>
                                </div>
                            </div>
                        </div>

                        <!-- Time Config Grid -->
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 pt-2">
                            <!-- Start Time -->
                            <div>
                                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5" id="labelStartTime">Start Time <span class="text-red-500">*</span></label>
                                <input type="time" id="slotStartTime" required value="10:00" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                            </div>

                            <!-- End Time -->
                            <div>
                                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5" id="labelEndTime">End Time <span class="text-red-500">*</span></label>
                                <input type="time" id="slotEndTime" required value="10:30" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                            </div>

                            <!-- Duration (Bulk mode only) -->
                            <div id="bulkDurationWrap" class="hidden">
                                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Slot Duration</label>
                                <select id="slotDuration" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                                    <option value="15">15 Minutes</option>
                                    <option value="30" selected>30 Minutes</option>
                                    <option value="45">45 Minutes</option>
                                    <option value="60">60 Minutes</option>
                                </select>
                            </div>

                            <!-- Platform -->
                            <div>
                                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Platform <span class="text-red-500">*</span></label>
                                <select id="slotPlatform" onchange="onPlatformChange()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                                    <option value="Google Meet" selected>Google Meet</option>
                                    <option value="Zoom">Zoom</option>
                                </select>
                            </div>
                        </div>

                        <!-- Meeting Link Section -->
                        <div class="pt-2">
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider">
                                    Meeting Link <span class="text-slate-400 font-normal normal-case">(Auto-generated or custom)</span>
                                </label>
                                <button type="button" onclick="generateNewLink()" class="text-xs font-bold text-blue-600 hover:text-blue-700 flex items-center gap-1">
                                    <span>🔄</span> Generate Fresh Link
                                </button>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="relative flex-1">
                                    <span id="platformIcon" class="absolute left-3.5 top-2.5 text-lg">📹</span>
                                    <input type="url" id="slotMeetingLink" placeholder="https://meet.google.com/..." class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-3.5 py-2.5 text-sm font-mono text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                                </div>
                                <button type="button" onclick="testCurrentLink()" class="px-4 py-2.5 border border-slate-200 hover:bg-slate-50 text-slate-600 text-xs font-bold rounded-xl transition">
                                    Test Link ↗
                                </button>
                            </div>
                            <p class="text-[11px] text-slate-400 mt-1.5">
                                Leave blank to auto-generate a secure unique meeting room link for each slot.
                            </p>
                        </div>

                        <!-- Submit Button -->
                        <div class="flex justify-end pt-3">
                            <button type="submit" id="btnSubmitSlots" class="px-6 py-3 bg-[#005af5] hover:bg-blue-600 text-white font-bold text-sm rounded-xl shadow-lg shadow-blue-500/20 transition flex items-center gap-2">
                                <span>➕</span> Save Video Call Slot(s)
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Slots List & Filter Card -->
                <div class="bg-white/80 backdrop-blur-xl border border-white/60 rounded-2xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-black text-slate-800 flex items-center gap-2">
                                <span>📋</span> Configured Video Call Slots
                            </h2>
                            <p class="text-xs font-medium text-slate-500 mt-0.5">Filter, monitor bookings, or toggle slot availability.</p>
                        </div>

                        <!-- Filters -->
                        <div class="flex flex-wrap items-center gap-2.5">
                            <select id="filterDept" onchange="onFilterDeptChange()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-700 outline-none">
                                <option value="0">All Departments</option>
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                                <?php endforeach; ?>
                            </select>

                            <select id="filterSpecialist" onchange="loadSlotsTable()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-700 outline-none">
                                <option value="0">All Specialists</option>
                                <?php foreach ($specialists as $s): ?>
                                    <option value="<?php echo (int)$s['staff_id']; ?>"><?php echo htmlspecialchars($s['full_name']); ?></option>
                                <?php endforeach; ?>
                            </select>

                            <input type="date" id="filterDate" onchange="loadSlotsTable()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-700 outline-none">

                            <select id="filterStatus" onchange="loadSlotsTable()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-700 outline-none">
                                <option value="all">All Statuses</option>
                                <option value="available">🟢 Available Only</option>
                                <option value="booked">🔵 Booked Only</option>
                                <option value="inactive">⚪ Inactive Only</option>
                            </select>

                            <button type="button" onclick="resetFilters()" class="px-3 py-1.5 text-xs font-bold text-slate-500 hover:text-slate-800 transition">
                                Reset
                            </button>
                        </div>
                    </div>

                    <!-- Slots Table -->
                    <div class="overflow-x-auto custom-scrollbar">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-slate-50/70 border-b border-slate-200/80 text-[11px] font-black uppercase tracking-wider text-slate-500">
                                    <th class="p-4">Specialist &amp; Dept</th>
                                    <th class="p-4">Date &amp; Time</th>
                                    <th class="p-4">Platform</th>
                                    <th class="p-4">Meeting Link</th>
                                    <th class="p-4">Booking Status</th>
                                    <th class="p-4 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="slotsTableBody" class="divide-y divide-slate-100">
                                <tr>
                                    <td colspan="6" class="p-8 text-center text-slate-400 font-medium">Loading configured slots...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <script>
                document.addEventListener('DOMContentLoaded', function() {
            onDeptChange();
            onFilterDeptChange();
            generateNewLink();
            updateDateSummary();
            loadSlotsTable();
        });

        function setDateMode(mode) {
            const inputMode = document.getElementById('dateMode');
            const btnEveryday = document.getElementById('btnDateModeEveryday');
            const btnCustom = document.getElementById('btnDateModeCustom');
            const secEveryday = document.getElementById('sectionDateEveryday');
            const secCustom = document.getElementById('sectionDateCustom');

            if (mode === 'custom_range') {
                inputMode.value = 'custom_range';
                btnCustom.className = 'px-3.5 py-1.5 rounded-lg bg-[#005af5] text-white shadow-sm transition flex items-center gap-1.5 font-bold';
                btnEveryday.className = 'px-3.5 py-1.5 rounded-lg text-slate-600 hover:text-blue-600 transition flex items-center gap-1.5 font-bold';
                secEveryday.classList.add('hidden');
                secCustom.classList.remove('hidden');
            } else {
                inputMode.value = 'everyday';
                btnEveryday.className = 'px-3.5 py-1.5 rounded-lg bg-[#005af5] text-white shadow-sm transition flex items-center gap-1.5 font-bold';
                btnCustom.className = 'px-3.5 py-1.5 rounded-lg text-slate-600 hover:text-blue-600 transition flex items-center gap-1.5 font-bold';
                secEveryday.classList.remove('hidden');
                secCustom.classList.add('hidden');
            }
            updateDateSummary();
        }

        function onCustomStartDateChange() {
            const startInput = document.getElementById('customStartDate');
            const endInput = document.getElementById('customEndDate');
            if (startInput.value) {
                endInput.min = startInput.value;
                if (!endInput.value || endInput.value < startInput.value) {
                    endInput.value = startInput.value;
                }
            }
            updateDateSummary();
        }

        function setAllCustomDays(checked) {
            document.querySelectorAll('input[name="customDays"]').forEach(cb => { cb.checked = checked; });
            updateDateSummary();
        }

        function setWeekdaysOnly() {
            const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'];
            document.querySelectorAll('input[name="customDays"]').forEach(cb => {
                cb.checked = weekdays.includes(cb.value);
            });
            updateDateSummary();
        }

        function formatDateStr(d) {
            const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            return d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
        }

        function updateDateSummary() {
            const mode = document.getElementById('dateMode').value;
            if (mode === 'everyday') {
                const startVal = document.getElementById('everydayStartDate').value;
                const durationVal = parseInt(document.getElementById('everydayDuration').value, 10) || 30;
                const summary = document.getElementById('everydaySummary');
                if (!startVal) {
                    summary.textContent = 'Please choose a start date.';
                    return;
                }
                const sDate = new Date(startVal + 'T00:00:00');
                const eDate = new Date(sDate.getTime() + (durationVal - 1) * 86400000);
                summary.textContent = `Slots will be generated every single day from ${formatDateStr(sDate)} to ${formatDateStr(eDate)} (${durationVal} days total).`;
            } else {
                const startVal = document.getElementById('customStartDate').value;
                const endVal = document.getElementById('customEndDate').value;
                const summary = document.getElementById('customSummary');
                if (!startVal || !endVal) {
                    summary.textContent = 'Please choose both from and to dates.';
                    return;
                }
                const sDate = new Date(startVal + 'T00:00:00');
                const eDate = new Date(endVal + 'T00:00:00');
                if (eDate < sDate) {
                    summary.textContent = 'End date cannot be earlier than start date.';
                    return;
                }

                const checkedDays = Array.from(document.querySelectorAll('input[name="customDays"]:checked')).map(cb => cb.value);
                if (checkedDays.length === 0) {
                    summary.textContent = '⚠️ Please select at least one day of the week.';
                    return;
                }

                const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                let count = 0;
                let cur = new Date(sDate.getTime());
                while (cur <= eDate) {
                    const dayName = dayNames[cur.getDay()];
                    if (checkedDays.includes(dayName)) {
                        count++;
                    }
                    cur.setDate(cur.getDate() + 1);
                }

                if (startVal === endVal) {
                    summary.textContent = `Slots will be generated for 1 day: ${formatDateStr(sDate)}.`;
                } else {
                    summary.textContent = `Slots will be generated for ${count} day(s) between ${formatDateStr(sDate)} and ${formatDateStr(eDate)} on selected weekdays (${checkedDays.join(', ')}).`;
                }
            }
        }

        function showAlert(msg, type = 'success') {
            const box = document.getElementById('alertBox');
            const txt = document.getElementById('alertMsg');
            txt.textContent = msg;
            box.className = 'p-4 rounded-xl text-sm font-semibold flex items-center justify-between transition-all ' + 
                (type === 'success' ? 'bg-emerald-50 border border-emerald-200 text-emerald-800' : 'bg-red-50 border border-red-200 text-red-800');
            box.classList.remove('hidden');
            setTimeout(() => { box.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }, 100);
        }

        function hideAlert() {
            document.getElementById('alertBox').classList.add('hidden');
        }

        function setSlotMode(mode) {
            const formMode = document.getElementById('formMode');
            const btnSingle = document.getElementById('btnModeSingle');
            const btnBulk = document.getElementById('btnModeBulk');
            const bulkWrap = document.getElementById('bulkDurationWrap');
            const labelStart = document.getElementById('labelStartTime');
            const labelEnd = document.getElementById('labelEndTime');

            if (mode === 'bulk') {
                formMode.value = 'bulk';
                btnBulk.className = 'px-3 py-1.5 rounded-lg bg-white text-blue-600 shadow-sm transition';
                btnSingle.className = 'px-3 py-1.5 rounded-lg text-slate-600 hover:text-blue-600 transition';
                bulkWrap.classList.remove('hidden');
                labelStart.textContent = 'Window Start *';
                labelEnd.textContent = 'Window End *';
                document.getElementById('slotEndTime').value = '13:00';
            } else {
                formMode.value = 'single';
                btnSingle.className = 'px-3 py-1.5 rounded-lg bg-white text-blue-600 shadow-sm transition';
                btnBulk.className = 'px-3 py-1.5 rounded-lg text-slate-600 hover:text-blue-600 transition';
                bulkWrap.classList.add('hidden');
                labelStart.textContent = 'Start Time *';
                labelEnd.textContent = 'End Time *';
                document.getElementById('slotEndTime').value = '10:30';
            }
        }

        const allSpecialists = <?php echo json_encode($specialists); ?>;

        function onDeptChange() {
            const deptId = document.getElementById('slotDept').value;
            const specSelect = document.getElementById('slotSpecialist');
            const curVal = specSelect.value;
            specSelect.innerHTML = '<option value="">— Select Specialist —</option>';

            const filtered = allSpecialists.filter(s => {
                if (!deptId) return true;
                const ids = (s.dept_ids || '').split(',').map(x => x.trim()).filter(Boolean);
                return ids.includes(String(deptId));
            });

            if (filtered.length === 0) {
                const emptyOpt = document.createElement('option');
                emptyOpt.value = '';
                emptyOpt.textContent = '— No specialists mapped to this department —';
                specSelect.appendChild(emptyOpt);
                return;
            }

            filtered.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.staff_id;
                opt.textContent = s.full_name + (s.dept_names ? ' (' + s.dept_names + ')' : '');
                specSelect.appendChild(opt);
            });

            if (curVal && filtered.some(s => String(s.staff_id) === String(curVal))) {
                specSelect.value = curVal;
            }
        }

        function onFilterDeptChange() {
            const deptId = document.getElementById('filterDept').value;
            const filterSpecSelect = document.getElementById('filterSpecialist');
            const curVal = filterSpecSelect.value;
            filterSpecSelect.innerHTML = '<option value="0">All Specialists</option>';

            const filtered = allSpecialists.filter(s => {
                if (!deptId || deptId === '0') return true;
                const ids = (s.dept_ids || '').split(',').map(x => x.trim()).filter(Boolean);
                return ids.includes(String(deptId));
            });

            filtered.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.staff_id;
                opt.textContent = s.full_name;
                filterSpecSelect.appendChild(opt);
            });

            if (curVal && filtered.some(s => String(s.staff_id) === String(curVal))) {
                filterSpecSelect.value = curVal;
            }
            loadSlotsTable();
        }

        function onPlatformChange() {
            const platform = document.getElementById('slotPlatform').value;
            const icon = document.getElementById('platformIcon');
            icon.textContent = (platform === 'Zoom') ? '🟦' : '📹';
            generateNewLink();
        }

        function generateNewLink() {
            const platform = document.getElementById('slotPlatform').value;
            fetch('ajax_video_call_slots.php?action=generate_link&platform=' + encodeURIComponent(platform))
                .then(r => r.json())
                .then(d => {
                    if (d.ok && d.link) {
                        document.getElementById('slotMeetingLink').value = d.link;
                    }
                })
                .catch(() => {});
        }

        function testCurrentLink() {
            const link = document.getElementById('slotMeetingLink').value.trim();
            if (!link) {
                alert('Please enter or generate a meeting link first.');
                return;
            }
            window.open(link, '_blank');
        }

                function handleCreateSlots(e) {
            e.preventDefault();
            hideAlert();

            const specId = document.getElementById('slotSpecialist').value;
            if (!specId) {
                showAlert('Please select a Specialist (Meeting Host).', 'error');
                return;
            }

            const dateMode = document.getElementById('dateMode').value;
            if (dateMode === 'custom_range') {
                const checkedDays = Array.from(document.querySelectorAll('input[name="customDays"]:checked')).map(cb => cb.value);
                if (checkedDays.length === 0) {
                    showAlert('Please select at least one day of the week for the custom date range.', 'error');
                    return;
                }
            }

            const btn = document.getElementById('btnSubmitSlots');
            btn.disabled = true;
            btn.innerHTML = '<span>⏳</span> Saving Slots...';

            const fd = new FormData();
            fd.append('action', 'create_slots');
            fd.append('staff_id', specId);
            fd.append('department_id', document.getElementById('slotDept').value);
            fd.append('date_mode', dateMode);

            if (dateMode === 'everyday') {
                const sDate = document.getElementById('everydayStartDate').value;
                fd.append('start_date', sDate);
                fd.append('slot_date', sDate);
                fd.append('repeat_days', document.getElementById('everydayDuration').value);
            } else {
                const sDate = document.getElementById('customStartDate').value;
                const eDate = document.getElementById('customEndDate').value;
                const checkedDays = Array.from(document.querySelectorAll('input[name="customDays"]:checked')).map(cb => cb.value);
                fd.append('start_date', sDate);
                fd.append('slot_date', sDate);
                fd.append('end_date', eDate);
                fd.append('days_of_week', checkedDays.join(','));
            }

            fd.append('start_time', document.getElementById('slotStartTime').value);
            fd.append('end_time', document.getElementById('slotEndTime').value);
            fd.append('platform', document.getElementById('slotPlatform').value);
            fd.append('meeting_link', document.getElementById('slotMeetingLink').value.trim());
            
            const isBulk = document.getElementById('formMode').value === 'bulk';
            fd.append('is_bulk', isBulk ? '1' : '0');
            if (isBulk) {
                fd.append('duration_minutes', document.getElementById('slotDuration').value);
            }

            fetch('ajax_video_call_slots.php', {
                method: 'POST',
                body: fd
            })
            .then(r => r.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = '<span>➕</span> Save Video Call Slot(s)';
                if (data.ok) {
                    showAlert(data.message || 'Slots created successfully!', 'success');
                    loadSlotsTable();
                    refreshKpis();
                } else {
                    showAlert(data.message || 'Failed to create slots.', 'error');
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.innerHTML = '<span>➕</span> Save Video Call Slot(s)';
                showAlert('Network error while saving slots: ' + err, 'error');
            });
        }

        function loadSlotsTable() {
            const tbody = document.getElementById('slotsTableBody');
            const deptId = document.getElementById('filterDept') ? document.getElementById('filterDept').value : '0';
            const staffId = document.getElementById('filterSpecialist').value;
            const date = document.getElementById('filterDate').value;
            const status = document.getElementById('filterStatus').value;

            let url = 'ajax_video_call_slots.php?action=list_slots';
            if (deptId && deptId !== '0') url += '&department_id=' + deptId;
            if (staffId > 0) url += '&staff_id=' + staffId;
            if (date) url += '&date=' + encodeURIComponent(date);
            if (status) url += '&status=' + encodeURIComponent(status);

            fetch(url)
                .then(r => r.json())
                .then(d => {
                    if (!d.ok || !d.slots || d.slots.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="6" class="p-8 text-center text-slate-400 font-medium">No video call slots found matching filters. Configure one above!</td></tr>';
                        return;
                    }

                    let html = '';
                    d.slots.forEach(s => {
                        const isBooked = (s.is_booked === 1);
                        const isActive = (s.is_active === 1);

                        // Platform badge
                        const isZoom = (s.platform && s.platform.toLowerCase().includes('zoom'));
                        const platformBadge = isZoom 
                            ? '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200">🟦 Zoom</span>'
                            : '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">📹 Google Meet</span>';

                        // Status badge
                        let statusBadge = '';
                        if (isBooked) {
                            statusBadge = `
                                <div class="flex flex-col">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-purple-100 text-purple-800 border border-purple-200 w-fit">
                                        🔵 Booked
                                    </span>
                                    <span class="text-xs font-bold text-slate-800 mt-1">${escapeHtml(s.athlete_name || 'Athlete')}</span>
                                    ${s.athlete_phone ? `<span class="text-[11px] text-slate-500">${escapeHtml(s.athlete_phone)}</span>` : ''}
                                    ${s.athlete_email ? `<span class="text-[11px] text-blue-600">${escapeHtml(s.athlete_email)}</span>` : ''}
                                </div>`;
                        } else if (!isActive) {
                            statusBadge = '<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-500 border border-slate-200">⚪ Inactive</span>';
                        } else {
                            statusBadge = '<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">🟢 Available</span>';
                        }

                        // Actions
                        let actionsHtml = '<div class="flex items-center justify-end gap-2">';
                        if (!isBooked) {
                            const toggleTxt = isActive ? 'Deactivate' : 'Activate';
                            const toggleClass = isActive ? 'text-amber-600 hover:bg-amber-50' : 'text-emerald-600 hover:bg-emerald-50';
                            actionsHtml += `<button type="button" onclick="toggleSlot(${s.id}, ${isActive ? 0 : 1})" class="px-2.5 py-1 text-xs font-bold border border-slate-200 rounded-lg ${toggleClass} transition">${toggleTxt}</button>`;
                            actionsHtml += `<button type="button" onclick="deleteSlot(${s.id})" class="px-2.5 py-1 text-xs font-bold border border-red-200 text-red-600 hover:bg-red-50 rounded-lg transition">Delete</button>`;
                        } else {
                            actionsHtml += `<span class="text-xs text-slate-400 font-medium">Booked</span>`;
                        }
                        actionsHtml += '</div>';

                        html += `
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="p-4">
                                    <div class="font-bold text-slate-900">${escapeHtml(s.specialist_name)} <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[10px] font-black bg-indigo-50 text-indigo-700 border border-indigo-200">👑 Host</span></div>
                                    <div class="text-xs text-slate-500 font-medium">${escapeHtml(s.department_name || 'General')}</div>
                                </td>
                                <td class="p-4">
                                    <div class="font-bold text-slate-800">${escapeHtml(s.formatted_date)}</div>
                                    <div class="text-xs text-slate-600 font-medium font-mono">${escapeHtml(s.formatted_time)}</div>
                                </td>
                                <td class="p-4">${platformBadge}</td>
                                <td class="p-4">
                                    <div class="flex items-center gap-1.5 max-w-xs">
                                        <a href="${escapeHtml(s.meeting_link)}" target="_blank" rel="noopener noreferrer" class="text-xs font-mono text-blue-600 hover:underline truncate max-w-[180px]">
                                            ${escapeHtml(s.meeting_link)}
                                        </a>
                                        <button type="button" onclick="copyLink('${escapeHtml(s.meeting_link)}')" class="p-1 text-slate-400 hover:text-slate-600 rounded text-xs" title="Copy Meeting Link">📋</button>
                                    </div>
                                </td>
                                <td class="p-4">${statusBadge}</td>
                                <td class="p-4 text-right">${actionsHtml}</td>
                            </tr>
                        `;
                    });

                    tbody.innerHTML = html;
                })
                .catch(err => {
                    tbody.innerHTML = `<tr><td colspan="6" class="p-8 text-center text-red-500 font-medium">Error loading slots: ${err}</td></tr>`;
                });
        }

        function toggleSlot(id, newStatus) {
            const fd = new FormData();
            fd.append('action', 'toggle_status');
            fd.append('slot_id', id);
            fd.append('is_active', newStatus);

            fetch('ajax_video_call_slots.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (d.ok) {
                        loadSlotsTable();
                        refreshKpis();
                    } else {
                        alert(d.message || 'Failed to update slot.');
                    }
                });
        }

        function deleteSlot(id) {
            if (!confirm('Are you sure you want to delete this video call slot?')) return;

            const fd = new FormData();
            fd.append('action', 'delete_slot');
            fd.append('slot_id', id);

            fetch('ajax_video_call_slots.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (d.ok) {
                        showAlert('Slot deleted successfully', 'success');
                        loadSlotsTable();
                        refreshKpis();
                    } else {
                        alert(d.message || 'Failed to delete slot.');
                    }
                });
        }

        function copyLink(link) {
            navigator.clipboard.writeText(link).then(() => {
                showAlert('Meeting link copied to clipboard!', 'success');
            }).catch(() => {
                prompt('Copy this meeting link:', link);
            });
        }

        function resetFilters() {
            if (document.getElementById('filterDept')) document.getElementById('filterDept').value = '0';
            document.getElementById('filterSpecialist').value = '0';
            document.getElementById('filterDate').value = '';
            document.getElementById('filterStatus').value = 'all';
            onFilterDeptChange();
        }

        function refreshKpis() {
            fetch('ajax_video_call_slots.php?action=list_slots')
                .then(r => r.json())
                .then(d => {
                    if (d.ok && d.slots) {
                        const total = d.slots.length;
                        const available = d.slots.filter(s => s.is_booked === 0 && s.is_active === 1).length;
                        const booked = d.slots.filter(s => s.is_booked === 1).length;
                        const specs = new Set(d.slots.map(s => s.staff_id)).size;

                        document.getElementById('kpiTotalSlots').textContent = total;
                        document.getElementById('kpiAvailableSlots').textContent = available;
                        document.getElementById('kpiBookedSlots').textContent = booked;
                        document.getElementById('kpiSpecialists').textContent = specs;
                    }
                });
        }

        function escapeHtml(str) {
            if (!str) return '';
            return String(str).replace(/[&<>"']/g, function(m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
            });
        }
    </script>
</body>
</html>


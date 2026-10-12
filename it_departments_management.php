<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}

// Load logic for Department Management tab
$tab_logic_only = true;
require_once __DIR__ . '/it_departments_mgmt_tab.php';

// Handle Duration Update
$success_msg = '';
$error_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_durations'])) {
    $dept_id = (int) ($_POST['dept_id'] ?? 0);
    $session_dur = (int) ($_POST['session_duration'] ?? 30);
    $break_dur = (int) ($_POST['break_duration'] ?? 5);

    if ($dept_id > 0) {
        $stmt = $conn->prepare("UPDATE departments SET session_duration = ?, break_duration = ? WHERE id = ?");
        $stmt->bind_param("iii", $session_dur, $break_dur, $dept_id);
        if ($stmt->execute()) {
            $success_msg = "Durations updated successfully.";
        } else {
            $error_msg = "Failed to update durations.";
        }
        $stmt->close();
    }
}

// Fetch all available departments with durations and type
$departments = [];
$dept_res = $conn->query("SELECT id, name, session_duration, break_duration, COALESCE(dept_type, 'clinical') AS dept_type, COALESCE(is_bookable, 1) AS is_bookable FROM departments ORDER BY name ASC");
if ($dept_res) {
    while ($row = $dept_res->fetch_assoc()) {
        $departments[] = $row;
    }
}

// Fetch specialists and their current mappings
// Roles included: Specialist, Centre Head, Department Head
$specialists = [];
$spec_query = "
    SELECT u.id, COALESCE(NULLIF(TRIM(u.full_name), ''), u.username) AS display_name, u.role
    FROM users u
    WHERE u.role NOT IN ('Athlete', 'Visitor')
      AND (u.active IS NULL OR u.active = 1)
    ORDER BY display_name ASC
";
$spec_res = $conn->query($spec_query);
if ($spec_res) {
    while ($u = $spec_res->fetch_assoc()) {
        $u['full_name'] = $u['display_name'];
        $uid = (int) $u['id'];

        // Get mappings for this user
        $mappings = [];
        $map_stmt = $conn->prepare("
            SELECT udm.department_id, d.name AS dept_name, udm.is_hod, udm.is_primary
            FROM user_department_mapping udm
            INNER JOIN departments d ON d.id = udm.department_id
            WHERE udm.user_id = ?
        ");
        if ($map_stmt) {
            $map_stmt->bind_param("i", $uid);
            $map_stmt->execute();
            $map_res = $map_stmt->get_result();
            while ($m = $map_res->fetch_assoc()) {
                $mappings[] = [
                    'dept_id' => (int) $m['department_id'],
                    'dept_name' => $m['dept_name'],
                    'is_hod' => (bool) $m['is_hod'],
                    'is_primary' => (bool) $m['is_primary']
                ];
            }
            $map_stmt->close();
        }

        $u['mappings'] = $mappings;
        $specialists[] = $u;
    }
}

// Group specialists by department for the Patient Management tab's drill-down list.
$specialists_by_dept = [];
foreach ($specialists as $s) {
    foreach ($s['mappings'] as $m) {
        $specialists_by_dept[$m['dept_id']][] = [
            'user_id' => (int) $s['id'],
            'name' => $s['full_name'],
            'role' => $s['role'],
            'is_hod' => $m['is_hod'],
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Departments Management — IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        @keyframes slide-up {
            from {
                transform: translateY(10px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .animate-in {
            animation: slide-up 0.3s ease-out forwards;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #e2e8f0;
            border-radius: 10px;
        }

        /* Toggle Switch Style */
        .toggle-checkbox:checked {
            transform: translateX(100%);
            background-color: #3b82f6;
        }

        .toggle-checkbox:checked+.toggle-label {
            background-color: #bfdbfe;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <?php $it_nav_active = 'departments';
    include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Departments Management';
        $it_header_subtitle = 'Map specialists to multiple departments and assign HOD roles.';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="max-w-6xl mx-auto">

                <!-- Success/Error Messages -->
                <?php if ($success_msg): ?>
                    <div
                        class="mb-6 p-4 bg-green-50 border border-green-200 text-green-700 rounded-2xl text-sm font-bold flex items-center gap-3 animate-in">
                        <span>✅</span> <?php echo $success_msg; ?>
                    </div>
                <?php endif; ?>
                <?php if ($error_msg): ?>
                    <div
                        class="mb-6 p-4 bg-red-50 border border-red-200 text-red-700 rounded-2xl text-sm font-bold flex items-center gap-3 animate-in">
                        <span>⚠️</span> <?php echo $error_msg; ?>
                    </div>
                <?php endif; ?>

                <!-- Tab Controls -->
                <div
                    class="flex gap-4 mb-8 bg-white/50 backdrop-blur-xl p-2 rounded-2xl border border-white/50 w-fit animate-in">
                    <button onclick="switchTab('dept-mgmt')" id="tab-btn-dept-mgmt"
                        class="px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all bg-[#005af5] text-white shadow-lg shadow-blue-500/20">Department
                        Management</button>
                    <button onclick="switchTab('mapping')" id="tab-btn-mapping"
                        class="px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600 hover:bg-white/80">Specialist
                        Mapping</button>
                    <button onclick="switchTab('durations')" id="tab-btn-durations"
                        class="px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600 hover:bg-white/80">Session
                        Duration</button>
                    <button onclick="switchTab('old-imports')" id="tab-btn-old-imports"
                        class="px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600 hover:bg-white/80">Old
                        Imports</button>
                    <button onclick="switchTab('patient-mgmt')" id="tab-btn-patient-mgmt"
                        class="px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600 hover:bg-white/80">Patient
                        Management</button>
                </div>

                <!-- Department Management Panel -->
                <?php 
                $tab_logic_only = false;
                require __DIR__ . '/it_departments_mgmt_tab.php'; 
                ?>

                <!-- Specialist Mapping Panel -->
                <div id="mapping-panel" class="hidden animate-in">
                    <!-- Info Section -->
                    <div class="mb-8 p-6 bg-blue-600 rounded-3xl text-white shadow-xl shadow-blue-500/20">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center text-2xl">🏢
                            </div>
                            <div>
                                <h2 class="text-xl font-black">Multi-Department Matrix</h2>
                                <p class="text-blue-100 text-sm font-medium mt-1">Designate Primary departments (for
                                    login defaults) and HOD status (for queue management) across all clinical verticals.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Specialist Overview Table -->
                    <div
                        class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden">
                        <div class="p-6 border-b border-white/50 flex justify-between items-center bg-slate-50/30">
                            <h3 class="font-black text-[#0a192f] uppercase tracking-widest text-xs">Specialist Directory
                            </h3>
                            <div
                                class="text-[10px] font-bold text-slate-400 uppercase bg-slate-100 px-3 py-1 rounded-full">
                                <?php echo count($specialists); ?> Active Specialists
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left">
                                <thead>
                                    <tr
                                        class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                        <th class="p-5">Name & Role</th>
                                        <th class="p-5">Assigned Departments</th>
                                        <th class="p-5">Roles</th>
                                        <th class="p-5 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 italic-last-row-fix">
                                    <?php foreach ($specialists as $s): ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors">
                                            <td class="p-5">
                                                <div class="flex flex-col">
                                                    <span
                                                        class="text-sm font-black text-[#0a192f]"><?php echo htmlspecialchars($s['full_name']); ?></span>
                                                    <span
                                                        class="text-[10px] font-bold text-slate-400 uppercase tracking-widest"><?php echo htmlspecialchars($s['role']); ?>
                                                        (ID: <?php echo $s['id']; ?>)</span>
                                                </div>
                                            </td>
                                            <td class="p-5">
                                                <div class="flex flex-wrap gap-1.5">
                                                    <?php if (empty($s['mappings'])): ?>
                                                        <span class="text-[10px] font-bold text-slate-400 italic">No departments
                                                            assigned</span>
                                                    <?php else: ?>
                                                        <?php foreach ($s['mappings'] as $m): ?>
                                                            <span
                                                                class="px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-widest <?php echo $m['is_primary'] ? 'bg-blue-600 text-white shadow-sm shadow-blue-500/20' : 'bg-slate-100 text-slate-600 border border-slate-200'; ?>">
                                                                <?php echo htmlspecialchars($m['dept_name']); ?>
                                                                <?php if ($m['is_primary']): ?> (P)<?php endif; ?>
                                                            </span>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="p-5">
                                                <div class="flex flex-wrap gap-1.5">
                                                    <?php
                                                    $hod_depts = array_filter($s['mappings'], function ($m) {
                                                        return $m['is_hod'];
                                                    });
                                                    if (empty($hod_depts)): ?>
                                                        <span class="text-[10px] font-bold text-slate-400 opacity-50">–</span>
                                                    <?php else: ?>
                                                        <span
                                                            class="px-2.5 py-1 bg-amber-50 text-amber-700 border border-amber-200 rounded-lg text-[9px] font-black uppercase tracking-widest">
                                                            HOD (<?php echo count($hod_depts); ?>)
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="p-5 text-right">
                                                <button type="button"
                                                    class="edit-mapping-btn px-4 py-2 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-lg shadow-slate-200 active:scale-95"
                                                    data-user-id="<?php echo $s['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($s['full_name']); ?>"
                                                    data-mappings='<?php echo json_encode($s['mappings']); ?>'>
                                                    Edit Mapping
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Session Duration Panel -->
                <div id="durations-panel" class="hidden animate-in">
                    <!-- Info Section -->
                    <div class="mb-8 p-6 bg-indigo-600 rounded-3xl text-white shadow-xl shadow-indigo-500/20">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center text-2xl">🕒
                            </div>
                            <div>
                                <h2 class="text-xl font-black">Session & Break Intervals</h2>
                                <p class="text-indigo-100 text-sm font-medium mt-1">Configure clinical session lengths
                                    and buffer times. Changes reflect in booking slots and specialist timelines.</p>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($departments as $d): ?>
                            <div
                                class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 p-6 flex flex-col hover:border-blue-200 transition-all hover:shadow-blue-200/20 group">
                                <div class="flex justify-between items-start mb-6">
                                    <div class="flex flex-col">
                                        <h4 class="text-sm font-black text-[#0a192f] uppercase tracking-wider">
                                            <?php echo htmlspecialchars($d['name']); ?>
                                        </h4>
                                        <span class="text-[10px] font-bold text-slate-400">Department ID:
                                            <?php echo $d['id']; ?></span>
                                    </div>
                                    <div
                                        class="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center group-hover:bg-blue-600 group-hover:text-white transition-colors">
                                        ⏱️
                                    </div>
                                </div>

                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="dept_id" value="<?php echo $d['id']; ?>">
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label
                                                class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Session
                                                (Min)</label>
                                            <input type="number" name="session_duration"
                                                value="<?php echo $d['session_duration']; ?>"
                                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-sm font-black text-[#0a192f] focus:bg-white focus:border-blue-500 outline-none transition-all">
                                        </div>
                                        <div>
                                            <label
                                                class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Break
                                                (Min)</label>
                                            <input type="number" name="break_duration"
                                                value="<?php echo $d['break_duration']; ?>"
                                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-sm font-black text-[#0a192f] focus:bg-white focus:border-blue-500 outline-none transition-all">
                                        </div>
                                    </div>
                                    <button type="submit" name="update_durations"
                                        class="w-full py-3 bg-[#0a192f] text-white rounded-xl text-[10px] font-black uppercase tracking-[0.2em] hover:bg-blue-600 transition-all shadow-lg active:scale-95">
                                        Save Changes
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Old Imports Panel -->
                <div id="old-imports-panel" class="hidden animate-in">
                    <!-- Info Section -->
                    <div class="mb-8 p-6 bg-emerald-600 rounded-3xl text-white shadow-xl shadow-emerald-500/20">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center text-2xl">📥
                            </div>
                            <div>
                                <h2 class="text-xl font-black">Data Migration & Old Imports</h2>
                                <p class="text-emerald-100 text-sm font-medium mt-1">Upload historical data via Excel
                                    files (.xlsx). Choose the correct module below to import Athlete Registrations,
                                    Session Packs, or Reports.</p>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">

                        <?php foreach ($departments as $d): ?>
                            <!-- Department Import -->
                            <div
                                class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 p-6 flex flex-col hover:border-emerald-200 transition-all text-center group">
                                <div class="flex justify-center mb-4">
                                    <div
                                        class="w-12 h-12 bg-emerald-50 text-emerald-600 rounded-xl flex items-center justify-center text-2xl shadow-inner group-hover:scale-110 transition-transform">
                                        🗂️</div>
                                </div>
                                <h3 class="font-black text-[#0a192f] text-lg mb-1 uppercase tracking-tight">
                                    <?php echo htmlspecialchars($d['name']); ?></h3>
                                <p class="text-[10px] text-slate-500 mb-6 font-medium tracking-widest uppercase">Upload Dept
                                    Data</p>

                                <form id="import-dept-form-<?php echo $d['id']; ?>" class="mt-auto space-y-4">
                                    <input type="hidden" name="import_type" value="department">
                                    <input type="hidden" name="dept_id" value="<?php echo $d['id']; ?>">
                                    <label
                                        class="block w-full border-2 border-dashed border-slate-300 rounded-2xl p-6 cursor-pointer hover:border-emerald-500 hover:bg-emerald-50 transition-all">
                                        <span class="block text-2xl mb-2">📊</span>
                                        <span class="block text-xs font-bold text-slate-600 group-hover:text-emerald-600"
                                            id="dept-filename-<?php echo $d['id']; ?>">Select Excel File</span>
                                        <input type="file" name="import_file" accept=".xlsx" class="hidden"
                                            onchange="document.getElementById('dept-filename-<?php echo $d['id']; ?>').textContent = this.files[0] ? this.files[0].name : 'Select Excel File';">
                                    </label>
                                    <button type="submit"
                                        class="w-full py-3 bg-[#0a192f] text-white rounded-xl text-[10px] font-black uppercase tracking-[0.2em] hover:bg-emerald-600 transition-all shadow-lg active:scale-95 import-btn">
                                        Import to <?php echo htmlspecialchars($d['name']); ?>
                                    </button>
                                    <div class="status-msg text-xs font-bold text-center mt-2 hidden"></div>
                                </form>
                            </div>
                        <?php endforeach; ?>

                    </div>
                </div>

                <!-- Patient Management Panel -->
                <div id="patient-mgmt-panel" class="hidden animate-in">
                    <!-- Info Section -->
                    <div class="mb-8 p-6 bg-purple-600 rounded-3xl text-white shadow-xl shadow-purple-500/20">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center text-2xl">🧑‍⚕️
                            </div>
                            <div>
                                <h2 class="text-xl font-black">Department → Specialist → Patients</h2>
                                <p class="text-purple-100 text-sm font-medium mt-1">Drill down to see every patient
                                    assigned to a specialist, along with completed sessions, client type, billing
                                    status, and package details.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Department / Specialist selectors -->
                    <div
                        class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 p-5 mb-6 flex flex-wrap items-end gap-4">
                        <div class="flex-1 min-w-[220px]">
                            <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Department</label>
                            <select id="pmDeptSelect"
                                class="w-full px-4 py-2.5 text-sm font-bold border border-slate-200 rounded-xl bg-white text-slate-700 focus:outline-none focus:border-blue-500">
                                <option value="">Select a department…</option>
                                <?php foreach ($departments as $d): ?>
                                    <?php if (strcasecmp(trim($d['name']), 'IT Support') === 0) continue; ?>
                                    <option value="<?php echo $d['id']; ?>">
                                        <?php echo htmlspecialchars($d['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex-1 min-w-[220px]">
                            <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Specialist
                                <span id="pmSpecCount" class="normal-case font-semibold text-slate-300"></span></label>
                            <select id="pmSpecSelect" disabled
                                class="w-full px-4 py-2.5 text-sm font-bold border border-slate-200 rounded-xl bg-white text-slate-700 focus:outline-none focus:border-blue-500 disabled:bg-slate-50 disabled:text-slate-400">
                                <option value="">Select a department first…</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-6">
                        <!-- Patients section -->
                        <div
                            class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden">
                            <div class="p-5 border-b border-white/50 bg-slate-50/30">
                                <div class="flex items-center justify-between gap-3 flex-wrap mb-3">
                                    <div class="inline-flex bg-white border border-slate-200 rounded-xl p-1">
                                        <button type="button" id="pmTabAssignedBtn"
                                            class="pm-list-tab-btn px-4 py-2 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all bg-[#005af5] text-white shadow-sm">Assigned
                                            Patients</button>
                                        <button type="button" id="pmTabRegisteredBtn"
                                            class="pm-list-tab-btn px-4 py-2 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600">Patients
                                            Registered</button>
                                    </div>
                                    <span id="pmPatientCount"
                                        class="text-[10px] font-bold text-slate-400 uppercase bg-slate-100 px-2.5 py-1 rounded-full hidden"></span>
                                </div>
                                <p id="pmSelectedSpecName" class="text-[10px] font-bold text-slate-400 mb-3">No
                                    specialist selected</p>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <label class="text-[9px] font-black text-slate-400 uppercase tracking-widest">From</label>
                                    <input type="date" id="pmDateFrom"
                                        class="px-3 py-1.5 text-xs font-bold border border-slate-200 rounded-lg bg-white text-slate-700 focus:outline-none focus:border-blue-500">
                                    <label class="text-[9px] font-black text-slate-400 uppercase tracking-widest">To</label>
                                    <input type="date" id="pmDateTo"
                                        class="px-3 py-1.5 text-xs font-bold border border-slate-200 rounded-lg bg-white text-slate-700 focus:outline-none focus:border-blue-500">
                                    <button type="button" id="pmDateClearBtn"
                                        class="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest text-slate-400 hover:text-rose-500 transition-colors">Clear</button>
                                    <span id="pmDateHint" class="text-[9px] text-slate-300 font-bold">Filters completed sessions &amp; billing counts to this date range</span>
                                </div>
                            </div>
                            <div id="pmChartWrap" class="hidden p-5 border-b border-white/50 flex items-center gap-6 flex-wrap">
                                <div class="w-32 h-32 shrink-0">
                                    <canvas id="pmClientTypeChart"></canvas>
                                </div>
                                <div>
                                    <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-2">Client
                                        Type Breakdown</p>
                                    <div class="flex flex-col gap-1.5" id="pmChartLegend"></div>
                                </div>
                            </div>
                            <div class="overflow-x-auto max-h-[560px] overflow-y-auto custom-scrollbar">
                                <table class="w-full text-left text-sm">
                                    <thead class="sticky top-0 z-10">
                                        <tr
                                            class="bg-slate-50 border-b border-slate-100 text-[9px] font-black text-slate-400 uppercase tracking-widest">
                                            <th class="p-4">Patient</th>
                                            <th class="p-4 text-center">Completed</th>
                                            <th class="p-4 text-center">Client Type</th>
                                            <th class="p-4 text-center">Billing</th>
                                            <th class="p-4">Package</th>
                                        </tr>
                                    </thead>
                                    <tbody id="pmPatientTbody" class="divide-y divide-slate-100">
                                        <tr>
                                            <td colspan="5" class="p-10 text-center text-xs font-bold text-slate-400">
                                                Select a department, then a specialist, to view their patients.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- Mapping Modal -->
    <div id="mappingModal"
        class="fixed inset-0 bg-[#0a192f]/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-white w-full max-w-2xl rounded-3xl shadow-2xl overflow-hidden animate-in">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                <div>
                    <h2 class="text-lg font-black text-[#0a192f]">Edit Department Mapping</h2>
                    <p id="modalUserName" class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">
                    </p>
                </div>
                <button type="button"
                    class="close-modal w-8 h-8 flex items-center justify-center text-slate-400 hover:text-red-500 transition-colors">✕</button>
            </div>

            <div class="p-6 max-h-[60vh] overflow-y-auto custom-scrollbar">
                <input type="hidden" id="modalUserId">

                <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] mb-4">Department Access &
                    Permissions</p>

                <div class="space-y-3">
                    <?php foreach ($departments as $d): ?>
                        <div class="dept-row flex items-center justify-between p-4 bg-slate-50 border border-slate-200 rounded-2xl hover:border-blue-200 transition-colors group"
                            data-dept-id="<?php echo $d['id']; ?>">
                            <div class="flex items-center gap-4">
                                <label class="flex items-center gap-3 cursor-pointer">
                                    <input type="checkbox"
                                        class="dept-checkbox w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20 focus:ring-offset-0">
                                    <span
                                        class="text-sm font-black text-[#0a192f] group-hover:text-blue-600 transition-colors uppercase tracking-tight"><?php echo htmlspecialchars($d['name']); ?></span>
                                </label>
                            </div>

                            <div class="flex items-center gap-6">
                                <!-- Primary Toggle -->
                                <div class="flex flex-col items-center gap-1">
                                    <span class="text-[8px] font-black text-slate-400 uppercase">Primary</span>
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="radio" name="primary_dept" value="<?php echo $d['id']; ?>"
                                            class="primary-radio hidden">
                                        <div
                                            class="radio-ui w-5 h-5 rounded-full border-2 border-slate-300 flex items-center justify-center transition-all">
                                            <div class="w-2.5 h-2.5 rounded-full bg-blue-600 scale-0 transition-transform">
                                            </div>
                                        </div>
                                    </label>
                                </div>

                                <!-- HOD Toggle -->
                                <div class="flex flex-col items-center gap-1">
                                    <span class="text-[8px] font-black text-slate-400 uppercase font-bold">HOD</span>
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="checkbox"
                                            class="hod-checkbox w-5 h-5 rounded border-slate-300 text-amber-500 focus:ring-amber-500/20">
                                    </label>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="p-6 bg-slate-50 border-t border-slate-100 flex gap-3 justify-end">
                <button type="button"
                    class="close-modal px-6 py-2.5 text-slate-500 text-xs font-black uppercase tracking-widest hover:text-slate-800 transition-colors">Cancel</button>
                <button type="button" id="saveMappingBtn"
                    class="px-8 py-2.5 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-black uppercase tracking-widest transition-all shadow-lg shadow-blue-500/20 active:scale-95">Save
                    Changes</button>
            </div>
        </div>
    </div>

    <script>
        function switchTab(tab) {
            const deptMgmtPanel = document.getElementById('dept-mgmt-panel');
            const mappingPanel = document.getElementById('mapping-panel');
            const durationsPanel = document.getElementById('durations-panel');
            const oldImportsPanel = document.getElementById('old-imports-panel');
            const patientMgmtPanel = document.getElementById('patient-mgmt-panel');

            const deptMgmtBtn = document.getElementById('tab-btn-dept-mgmt');
            const mappingBtn = document.getElementById('tab-btn-mapping');
            const durationsBtn = document.getElementById('tab-btn-durations');
            const oldImportsBtn = document.getElementById('tab-btn-old-imports');
            const patientMgmtBtn = document.getElementById('tab-btn-patient-mgmt');

            const activeBtnClass = 'px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all bg-[#005af5] text-white shadow-lg shadow-blue-500/20';
            const inactiveBtnClass = 'px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600 hover:bg-white/80';

            deptMgmtPanel.classList.add('hidden');
            mappingPanel.classList.add('hidden');
            durationsPanel.classList.add('hidden');
            oldImportsPanel.classList.add('hidden');
            patientMgmtPanel.classList.add('hidden');

            deptMgmtBtn.className = inactiveBtnClass;
            mappingBtn.className = inactiveBtnClass;
            durationsBtn.className = inactiveBtnClass;
            oldImportsBtn.className = inactiveBtnClass;
            patientMgmtBtn.className = inactiveBtnClass;

            if (tab === 'dept-mgmt') {
                deptMgmtPanel.classList.remove('hidden');
                deptMgmtBtn.className = activeBtnClass;
            } else if (tab === 'mapping') {
                mappingPanel.classList.remove('hidden');
                mappingBtn.className = activeBtnClass;
            } else if (tab === 'old-imports') {
                oldImportsPanel.classList.remove('hidden');
                oldImportsBtn.className = activeBtnClass;
            } else if (tab === 'patient-mgmt') {
                patientMgmtPanel.classList.remove('hidden');
                patientMgmtBtn.className = activeBtnClass;
            } else {
                durationsPanel.classList.remove('hidden');
                durationsBtn.className = activeBtnClass;
            }
            window.location.hash = tab;
        }

        window.onload = function () {
            const hash = window.location.hash.replace('#', '');
            if (hash === 'mapping' || hash === 'durations' || hash === 'old-imports' || hash === 'patient-mgmt') {
                switchTab(hash);
            } else {
                switchTab('dept-mgmt');
            }
        };

        // Handle Imports Submit
        document.querySelectorAll('form[id^="import-"]').forEach(form => {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                const fileInput = this.querySelector('input[type="file"]');
                const msgBox = this.querySelector('.status-msg');
                const btn = this.querySelector('.import-btn');

                if (!fileInput.files || fileInput.files.length === 0) {
                    msgBox.textContent = 'Please select a file.';
                    msgBox.className = 'status-msg text-xs font-bold text-center mt-2 text-rose-500 block';
                    return;
                }

                btn.disabled = true;
                btn.textContent = 'Uploading...';
                msgBox.textContent = '';
                msgBox.classList.add('hidden');

                const formData = new FormData(this);

                fetch('ajax_import_old_data.php', {
                    method: 'POST',
                    body: formData
                })
                    .then(res => res.json())
                    .then(data => {
                        btn.disabled = false;
                        btn.textContent = 'Upload & Import';
                        msgBox.classList.remove('hidden');
                        if (data.ok) {
                            msgBox.textContent = '✅ ' + data.message;
                            msgBox.className = 'status-msg text-xs font-bold text-center mt-2 text-emerald-600 block';
                            this.reset();
                            this.querySelector('span[id$="-filename"]').textContent = 'Select Excel File';
                        } else {
                            msgBox.textContent = '⚠️ ' + (data.error || 'Import failed.');
                            msgBox.className = 'status-msg text-xs font-bold text-center mt-2 text-rose-500 block';
                        }
                    })
                    .catch(err => {
                        btn.disabled = false;
                        btn.textContent = 'Upload & Import';
                        msgBox.textContent = '⚠️ Network error during upload.';
                        msgBox.className = 'status-msg text-xs font-bold text-center mt-2 text-rose-500 block';
                    });
            });
        });

        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('mappingModal');
            const closeBtns = document.querySelectorAll('.close-modal');
            const editBtns = document.querySelectorAll('.edit-mapping-btn');
            const saveBtn = document.getElementById('saveMappingBtn');

            const modalUserId = document.getElementById('modalUserId');
            const modalUserName = document.getElementById('modalUserName');

            // Handle Edit button click
            editBtns.forEach(btn => {
                btn.addEventListener('click', function () {
                    const userId = this.getAttribute('data-user-id');
                    const userName = this.getAttribute('data-name');
                    const mappings = JSON.parse(this.getAttribute('data-mappings') || '[]');

                    modalUserId.value = userId;
                    modalUserName.textContent = userName;

                    // Reset modal states
                    document.querySelectorAll('.dept-checkbox').forEach(cb => cb.checked = false);
                    document.querySelectorAll('.primary-radio').forEach(r => r.checked = false);
                    document.querySelectorAll('.hod-checkbox').forEach(cb => cb.checked = false);
                    document.querySelectorAll('.radio-ui').forEach(ui => ui.classList.remove('border-blue-600'));
                    document.querySelectorAll('.radio-ui div').forEach(dot => dot.classList.replace('scale-100', 'scale-0'));

                    // Populate mappings
                    mappings.forEach(m => {
                        const row = document.querySelector(`.dept-row[data-dept-id="${m.dept_id}"]`);
                        if (row) {
                            row.querySelector('.dept-checkbox').checked = true;
                            if (m.is_primary) {
                                const radio = row.querySelector('.primary-radio');
                                radio.checked = true;
                                syncRadioUI(radio);
                            }
                            if (m.is_hod) {
                                row.querySelector('.hod-checkbox').checked = true;
                            }
                        }
                    });

                    modal.classList.remove('hidden');
                });
            });

            // Radio UI sync
            function syncRadioUI(radio) {
                document.querySelectorAll('.radio-ui').forEach(ui => ui.classList.remove('border-blue-600'));
                document.querySelectorAll('.radio-ui div').forEach(dot => dot.classList.replace('scale-100', 'scale-0'));

                if (radio.checked) {
                    const ui = radio.nextElementSibling;
                    ui.classList.add('border-blue-600');
                    ui.querySelector('div').classList.replace('scale-0', 'scale-100');

                    // If primary is selected, ensure the department checkbox is also selected
                    const row = radio.closest('.dept-row');
                    const cb = row.querySelector('.dept-checkbox');
                    cb.checked = true;
                }
            }

            document.querySelectorAll('.primary-radio').forEach(radio => {
                radio.addEventListener('change', () => syncRadioUI(radio));
            });

            // Close modal
            closeBtns.forEach(btn => {
                btn.addEventListener('click', () => modal.classList.add('hidden'));
            });

            // Handle Save
            saveBtn.addEventListener('click', function () {
                const userId = modalUserId.value;
                const mappings = [];
                let hasPrimary = false;

                document.querySelectorAll('.dept-row').forEach(row => {
                    const deptId = row.getAttribute('data-dept-id');
                    const isChecked = row.querySelector('.dept-checkbox').checked;
                    const isPrimary = row.querySelector('.primary-radio').checked;
                    const isHod = row.querySelector('.hod-checkbox').checked;

                    if (isChecked || isPrimary || isHod) {
                        mappings.push({
                            dept_id: parseInt(deptId),
                            is_primary: isPrimary ? 1 : 0,
                            is_hod: isHod ? 1 : 0
                        });
                        if (isPrimary) hasPrimary = true;
                    }
                });

                if (mappings.length > 0 && !hasPrimary) {
                    alert('Please designate one department as Primary.');
                    return;
                }

                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving...';

                fetch('ajax_update_user_departments.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        user_id: parseInt(userId),
                        mappings: mappings
                    })
                })
                    .then(res => res.json())
                    .then(data => {
                        if (data.ok) {
                            window.location.reload();
                        } else {
                            alert('Error: ' + (data.error || 'Server processing failed'));
                            saveBtn.disabled = false;
                            saveBtn.textContent = 'Save Changes';
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        alert('Network error - check IT console logs');
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save Changes';
                    });
            });
        });

        // ---- Patient Management: Department -> Specialist -> Patients drill-down ----
        var PM_SPECIALISTS_BY_DEPT = <?php echo json_encode($specialists_by_dept, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        var pmCurrentSelection = null; // { userId, deptId, name }
        var pmCurrentListType = 'assigned'; // 'assigned' | 'registered'
        var PM_DATE_HINTS = {
            assigned: 'Filters completed sessions &amp; billing counts to this date range',
            registered: 'Shows patients whose registration date falls in this range (and who this specialist has seen)'
        };

        function pmEscapeHtml(str) {
            var div = document.createElement('div');
            div.textContent = str === null || str === undefined ? '' : String(str);
            return div.innerHTML;
        }

        function pmClientTypeBadge(type) {
            var cls = 'bg-emerald-50 text-emerald-700 border-emerald-200';
            if (type === 'DYES') cls = 'bg-blue-50 text-blue-700 border-blue-200';
            else if (type === 'VIP') cls = 'bg-violet-50 text-violet-700 border-violet-200';
            return '<span class="px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-widest border ' + cls + '">' + pmEscapeHtml(type) + '</span>';
        }

        function pmRenderPatientRow(p) {
            var pkg = p.package;
            var pkgHtml = '<span class="text-slate-300 text-xs">— No active package —</span>';
            if (pkg) {
                pkgHtml = '<div class="text-xs font-bold text-[#0a192f]">' + pmEscapeHtml(pkg.package_name || 'Package') + '</div>' +
                    '<div class="text-[10px] text-slate-400 font-bold mt-0.5">' + pkg.used_sessions + ' / ' + pkg.total_sessions + ' used · ' + pkg.remaining_sessions + ' left' +
                    (pkg.validity_end_date ? ' · valid till ' + pmEscapeHtml(pkg.validity_end_date) : '') + '</div>';
            }
            return '<tr class="hover:bg-slate-50/50 transition-colors">' +
                '<td class="p-4 text-sm font-bold text-[#0a192f]">' + pmEscapeHtml(p.name) + '</td>' +
                '<td class="p-4 text-center text-xs font-black text-slate-600">' + p.completed_sessions + '</td>' +
                '<td class="p-4 text-center">' + pmClientTypeBadge(p.client_type) + '</td>' +
                '<td class="p-4 text-center text-[10px] font-bold leading-relaxed">' +
                '<span class="text-emerald-600">' + p.billing.billed + ' billed</span><br>' +
                '<span class="text-amber-600">' + p.billing.remaining + ' pending</span>' +
                '</td>' +
                '<td class="p-4">' + pkgHtml + '</td>' +
                '</tr>';
        }

        function pmResetPatientTable(msg) {
            document.getElementById('pmSelectedSpecName').textContent = 'No specialist selected';
            document.getElementById('pmPatientCount').classList.add('hidden');
            document.getElementById('pmPatientTbody').innerHTML =
                '<tr><td colspan="5" class="p-10 text-center text-xs font-bold text-slate-400">' + pmEscapeHtml(msg) + '</td></tr>';
            pmHideChart();
        }

        var pmClientTypeChartInstance = null;

        function pmHideChart() {
            document.getElementById('pmChartWrap').classList.add('hidden');
        }

        function pmRenderClientTypeChart(patients) {
            var counts = { DYES: 0, Paid: 0, VIP: 0 };
            patients.forEach(function (p) {
                if (counts.hasOwnProperty(p.client_type)) counts[p.client_type]++;
                else counts.Paid++;
            });

            var wrap = document.getElementById('pmChartWrap');
            wrap.classList.remove('hidden');

            var legend = document.getElementById('pmChartLegend');
            var swatches = { DYES: '#3b82f6', Paid: '#10b981', VIP: '#8b5cf6' };
            legend.innerHTML = Object.keys(counts).map(function (k) {
                return '<div class="flex items-center gap-2 text-xs font-bold text-slate-600">' +
                    '<span class="w-2.5 h-2.5 rounded-full" style="background:' + swatches[k] + '"></span>' +
                    k + ': ' + counts[k] + '</div>';
            }).join('');

            var ctx = document.getElementById('pmClientTypeChart').getContext('2d');
            if (pmClientTypeChartInstance) {
                pmClientTypeChartInstance.destroy();
            }
            pmClientTypeChartInstance = new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: Object.keys(counts),
                    datasets: [{
                        data: Object.values(counts),
                        backgroundColor: [swatches.DYES, swatches.Paid, swatches.VIP],
                        borderWidth: 2,
                        borderColor: '#ffffff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } }
                }
            });
        }

        function pmLoadSpecialistPatients(userId, deptId, name) {
            pmCurrentSelection = { userId: userId, deptId: deptId, name: name };
            document.getElementById('pmSelectedSpecName').textContent = name;
            var tbody = document.getElementById('pmPatientTbody');
            tbody.innerHTML = '<tr><td colspan="5" class="p-10 text-center text-xs font-bold text-slate-400">Loading…</td></tr>';
            var countEl = document.getElementById('pmPatientCount');
            countEl.classList.add('hidden');
            pmHideChart();

            var url = 'ajax_patient_management.php?action=get_specialist_patients&list_type=' + encodeURIComponent(pmCurrentListType) +
                '&user_id=' + encodeURIComponent(userId) + '&department_id=' + encodeURIComponent(deptId);
            var dateFrom = document.getElementById('pmDateFrom').value;
            var dateTo = document.getElementById('pmDateTo').value;
            if (dateFrom) url += '&date_from=' + encodeURIComponent(dateFrom);
            if (dateTo) url += '&date_to=' + encodeURIComponent(dateTo);

            fetch(url)
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.ok) {
                        tbody.innerHTML = '<tr><td colspan="5" class="p-10 text-center text-xs font-bold text-rose-500">' + pmEscapeHtml(data.message || 'Failed to load patients') + '</td></tr>';
                        return;
                    }
                    var patients = data.patients || [];
                    countEl.textContent = patients.length + ' patient' + (patients.length === 1 ? '' : 's');
                    countEl.classList.remove('hidden');
                    if (patients.length === 0) {
                        var emptyMsg = data.message || (pmCurrentListType === 'registered'
                            ? 'No patients registered in this date range for this specialist.'
                            : 'No patients found for this specialist in this department.');
                        tbody.innerHTML = '<tr><td colspan="5" class="p-10 text-center text-xs font-bold text-slate-400">' + pmEscapeHtml(emptyMsg) + '</td></tr>';
                        return;
                    }
                    tbody.innerHTML = patients.map(pmRenderPatientRow).join('');
                    pmRenderClientTypeChart(patients);
                })
                .catch(function () {
                    tbody.innerHTML = '<tr><td colspan="5" class="p-10 text-center text-xs font-bold text-rose-500">Network error loading patients.</td></tr>';
                });
        }

        function pmRenderSpecialistList(deptId) {
            var select = document.getElementById('pmSpecSelect');
            var specs = PM_SPECIALISTS_BY_DEPT[deptId] || [];
            var countEl = document.getElementById('pmSpecCount');
            countEl.textContent = specs.length ? ('(' + specs.length + ')') : '';

            if (!deptId) {
                select.disabled = true;
                select.innerHTML = '<option value="">Select a department first…</option>';
                return;
            }

            if (specs.length === 0) {
                select.disabled = true;
                select.innerHTML = '<option value="">No specialists mapped to this department</option>';
                return;
            }

            select.disabled = false;
            select.innerHTML = '<option value="">Select a specialist…</option>' + specs.map(function (s) {
                return '<option value="' + s.user_id + '">' + pmEscapeHtml(s.name) + (s.is_hod ? ' (HOD)' : '') + '</option>';
            }).join('');
        }

        document.getElementById('pmDeptSelect').addEventListener('change', function () {
            var deptId = this.value;
            pmCurrentSelection = null;
            pmRenderSpecialistList(deptId);
            pmResetPatientTable(deptId ? 'Select a specialist to view their patients.' : 'Select a department, then a specialist, to view their patients.');
        });

        document.getElementById('pmSpecSelect').addEventListener('change', function () {
            var deptId = document.getElementById('pmDeptSelect').value;
            var userId = this.value;
            if (!userId) {
                pmCurrentSelection = null;
                pmResetPatientTable('Select a specialist to view their patients.');
                return;
            }
            var name = this.options[this.selectedIndex].text;
            pmLoadSpecialistPatients(userId, deptId, name);
        });

        // Date filter: re-runs the currently selected specialist's query with the new range.
        ['pmDateFrom', 'pmDateTo'].forEach(function (id) {
            document.getElementById(id).addEventListener('change', function () {
                if (pmCurrentSelection) {
                    pmLoadSpecialistPatients(pmCurrentSelection.userId, pmCurrentSelection.deptId, pmCurrentSelection.name);
                }
            });
        });
        document.getElementById('pmDateClearBtn').addEventListener('click', function () {
            document.getElementById('pmDateFrom').value = '';
            document.getElementById('pmDateTo').value = '';
            if (pmCurrentSelection) {
                pmLoadSpecialistPatients(pmCurrentSelection.userId, pmCurrentSelection.deptId, pmCurrentSelection.name);
            }
        });

        // Assigned Patients / Patients Registered sub-tabs.
        var pmActiveTabClass = 'pm-list-tab-btn px-4 py-2 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all bg-[#005af5] text-white shadow-sm';
        var pmInactiveTabClass = 'pm-list-tab-btn px-4 py-2 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600';

        function pmSwitchListType(listType) {
            if (pmCurrentListType === listType) return;
            pmCurrentListType = listType;
            document.getElementById('pmTabAssignedBtn').className = listType === 'assigned' ? pmActiveTabClass : pmInactiveTabClass;
            document.getElementById('pmTabRegisteredBtn').className = listType === 'registered' ? pmActiveTabClass : pmInactiveTabClass;
            document.getElementById('pmDateHint').innerHTML = PM_DATE_HINTS[listType];
            if (pmCurrentSelection) {
                pmLoadSpecialistPatients(pmCurrentSelection.userId, pmCurrentSelection.deptId, pmCurrentSelection.name);
            } else {
                pmResetPatientTable('Select a department, then a specialist, to view their patients.');
            }
        }

        document.getElementById('pmTabAssignedBtn').addEventListener('click', function () { pmSwitchListType('assigned'); });
        document.getElementById('pmTabRegisteredBtn').addEventListener('click', function () { pmSwitchListType('registered'); });
    </script>

</body>

</html>
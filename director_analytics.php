<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
rbac_require_director_dashboard();

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }
$conn->set_charset('utf8mb4');

// Ensure schema is up to date
if (function_exists('dept_session_ensure_session_allocations_department_column')) {
    dept_session_ensure_session_allocations_department_column($conn);
}
$conn->query("CREATE TABLE IF NOT EXISTS it_tickets (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, status ENUM('Pending','Completed') DEFAULT 'Pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");

$snc_cols = $conn->query("SHOW COLUMNS FROM snc_session_reports LIKE 'created_at'");
if ($snc_cols && $snc_cols->num_rows === 0) {
    $conn->query("ALTER TABLE snc_session_reports ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
}

// --- 1. Filter Logic ---
$date_range = $_GET['date_range'] ?? '7days';
$dept_id = (int)($_GET['dept_id'] ?? 0);
$sport_filter = $_GET['sport'] ?? 'All';

$start_date = date('Y-m-d', strtotime('-7 days'));
$end_date = date('Y-m-d');

if ($date_range === 'today') {
    $start_date = date('Y-m-d');
} elseif ($date_range === '30days') {
    $start_date = date('Y-m-d', strtotime('-30 days'));
} elseif ($date_range === 'custom' && !empty($_GET['from']) && !empty($_GET['to'])) {
    $start_date = $_GET['from'];
    $end_date = $_GET['to'];
}

$where_reg = " WHERE reg_date BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'";
if ($sport_filter !== 'All') {
    $where_reg .= " AND sport_type = '" . $conn->real_escape_string($sport_filter) . "'";
}

// --- 2. Executive KPI Data ---

// Total Athlete Throughput
$throughput_res = $conn->query("SELECT COUNT(*) as c FROM registrations $where_reg");
$throughput = ($throughput_res && $r = $throughput_res->fetch_assoc()) ? (int)$r['c'] : 0;

// Clinical Efficiency (Approx from session_allocations)
$efficiency_sql = "
    SELECT AVG(TIMESTAMPDIFF(MINUTE, created_at, updated_at)) as avg_mins 
    FROM session_allocations 
    WHERE status = 'Completed' 
    AND updated_at BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
";
$eff_res = $conn->query($efficiency_sql);
$efficiency = ($eff_res && $r = $eff_res->fetch_assoc()) ? round((float)$r['avg_mins'], 1) : 0;

// Active Medical Load (Physio/Rehab open cases)
$medical_load_sql = "
    SELECT COUNT(*) as c FROM registrations r
    LEFT JOIN departments d ON d.id = r.allotted_department_id
    WHERE (d.name LIKE '%Physio%' OR d.name LIKE '%Rehab%')
    AND COALESCE(r.appointment_status,'') NOT IN ('Completed', 'Cancelled')
";
$med_res = $conn->query($medical_load_sql);
$medical_load = ($med_res && $r = $med_res->fetch_assoc()) ? (int)$r['c'] : 0;

// Inventory Health (Out of stock or low)
$inventory_health_res = $conn->query("SELECT COUNT(*) as c FROM frontdesk_inventory_items WHERE remaining_quantity = 0");
$inventory_health = ($inventory_health_res && $r = $inventory_health_res->fetch_assoc()) ? (int)$r['c'] : 0;

// --- 3. Visual Analytics Data ---

// Departmental Workload (Bar Chart)
$dept_workload = [];
$dw_res = $conn->query("
    SELECT d.name, COUNT(sa.id) as count 
    FROM session_allocations sa
    INNER JOIN departments d ON d.id = sa.department_id
    WHERE sa.created_at BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
    GROUP BY d.id
");
while ($dw_res && $row = $dw_res->fetch_assoc()) {
    $dept_workload[] = $row;
}

// Injury Matrix (Doughnut - Placeholder logic based on runner assessments)
$injury_matrix_data = [
    'Low Back' => 0,
    'Knee' => 0,
    'Ankle' => 0,
    'Foot' => 0,
    'Other' => 0
];
$im_res = $conn->query("SELECT form_payload FROM biomech_runner_assessments WHERE status = 'Submitted'");
while ($im_res && $row = $im_res->fetch_assoc()) {
    $payload = json_decode($row['form_payload'], true);
    if (is_array($payload)) {
        if (!empty($payload['injury_low_back_pain'])) $injury_matrix_data['Low Back']++;
        if (!empty($payload['injury_knee_pain'])) $injury_matrix_data['Knee']++;
        if (!empty($payload['injury_ankle_pain'])) $injury_matrix_data['Ankle']++;
        if (!empty($payload['injury_foot_pain'])) $injury_matrix_data['Foot']++;
    }
}

// Revenue vs Attendance (Combined Chart)
$revenue_data = [];
$rev_res = $conn->query("
    SELECT DATE(created_at) as date, SUM(total_amount) as total 
    FROM invoices 
    WHERE created_at BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
    GROUP BY DATE(created_at)
    ORDER BY date ASC
");
while ($rev_res && $row = $rev_res->fetch_assoc()) {
    $revenue_data[$row['date']] = (float)$row['total'];
}

$attendance_data = [];
$att_res = $conn->query("
    SELECT DATE(reg_date) as date, COUNT(*) as count 
    FROM registrations 
    WHERE reg_date BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
    GROUP BY DATE(reg_date)
    ORDER BY date ASC
");
while ($att_res && $row = $att_res->fetch_assoc()) {
    $attendance_data[$row['date']] = (int)$row['count'];
}

// Merge dates for the chart
$all_dates = array_unique(array_merge(array_keys($revenue_data), array_keys($attendance_data)));
sort($all_dates);

// Team Readiness (Line Chart - Mock/Placeholder based on S&C RPE)
$readiness_trend = [];
$snc_res = $conn->query("
    SELECT DATE(created_at) as date, AVG(10 - session_rpe) as readiness 
    FROM snc_session_reports 
    WHERE created_at BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
    GROUP BY DATE(created_at)
    ORDER BY date ASC
");
while ($snc_res && $row = $snc_res->fetch_assoc()) {
    $readiness_trend[] = ['date' => $row['date'], 'value' => round((float)$row['readiness'], 1)];
}

// --- 4. Critical Intelligence Tables ---


// --- 4. Financial & Operational Intelligence ---

// 1. Revenue Contribution by Specialist
$spec_revenue = [];
$sr_res = $conn->query("
    SELECT s.full_name, SUM(i.total_amount) as revenue
    FROM invoices i
    INNER JOIN registrations r ON r.id = i.athlete_id
    INNER JOIN staff s ON s.staff_id = r.allotted_staff_id
    WHERE i.created_at BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
    GROUP BY s.staff_id
    ORDER BY revenue DESC
");
while ($sr_res && $row = $sr_res->fetch_assoc()) {
    $spec_revenue[] = $row;
}

// 2. Departmental Revenue Breakdown
$dept_revenue = [];
$dr_res = $conn->query("
    SELECT d.name as department, SUM(i.total_amount) as revenue
    FROM invoices i
    INNER JOIN registrations r ON r.id = i.athlete_id
    INNER JOIN departments d ON d.id = r.allotted_department_id
    WHERE i.created_at BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
    GROUP BY d.id
");
while ($dr_res && $row = $dr_res->fetch_assoc()) {
    $dept_revenue[] = $row;
}

// 3. Staff Throughput & Efficiency
$staff_efficiency = [];
$se_res = $conn->query("
    SELECT s.full_name, COUNT(DISTINCT r.id) as throughput, SUM(COALESCE(i.total_amount, 0)) as revenue
    FROM staff s
    INNER JOIN registrations r ON r.allotted_staff_id = s.staff_id
    LEFT JOIN invoices i ON i.athlete_id = r.id AND i.created_at BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
    WHERE r.reg_date BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
    GROUP BY s.staff_id
    ORDER BY throughput DESC
");
while ($se_res && $row = $se_res->fetch_assoc()) {
    $staff_efficiency[] = $row;
}

// 4. Referral Source Analytics
$referral_sources = [];
$rs_res = $conn->query("
    SELECT COALESCE(NULLIF(referred_by, ''), 'Direct') as source, COUNT(*) as count
    FROM registrations
    WHERE reg_date BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59'
    GROUP BY source
    ORDER BY count DESC
");
while ($rs_res && $row = $rs_res->fetch_assoc()) {
    $referral_sources[] = $row;
}

// IT System Status
$it_status = [];
$total_it_tickets = 0;
$it_res = $conn->query("SELECT status, COUNT(*) as count FROM it_tickets GROUP BY status");
while ($it_res && $row = $it_res->fetch_assoc()) {
    $it_status[] = $row;
    $total_it_tickets += (int)$row['count'];
}

// Dynamic filters
$all_depts = [];
$dr = $conn->query("SELECT id, name FROM departments ORDER BY name");
while($dr && $row = $dr->fetch_assoc()) $all_depts[] = $row;

$all_sports = [];
$sr = $conn->query("SELECT DISTINCT sport_type FROM registrations WHERE sport_type != '' ORDER BY sport_type");
while($sr && $row = $sr->fetch_assoc()) $all_sports[] = $row['sport_type'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Director Intelligence Hub | Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Outfit', sans-serif; background: #f8fafc; color: #1e293b; }
        .glass { background: rgba(255, 255, 255, 0.7); backdrop-filter: blur(12px); border: 1px solid rgba(255, 255, 255, 0.4); }
        .mystic-card { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .mystic-card:hover { transform: translateY(-5px); box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.1); }
        .custom-scrollbar::-webkit-scrollbar { width: 8px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        .kpi-gradient-1 { background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%); }
        .kpi-gradient-2 { background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%); }
        .kpi-gradient-3 { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
        .kpi-gradient-4 { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <?php $nav_active = 'analytics'; include 'includes/director_sidebar.php'; ?>

    <main class="flex-1 flex flex-col min-h-0 overflow-hidden relative">
        <!-- Background Orbs -->
        <div class="absolute top-[-10%] right-[-5%] w-[40%] h-[40%] bg-blue-400/10 blur-[120px] rounded-full -z-10"></div>
        <div class="absolute bottom-[-10%] left-[-5%] w-[30%] h-[30%] bg-indigo-400/10 blur-[100px] rounded-full -z-10"></div>

        <!-- Sticky Intelligence Filter Bar -->
        <header class="sticky top-0 z-30 glass border-b border-slate-200/50 px-4 sm:px-8 py-4">
            <div class="flex flex-col lg:flex-row justify-between items-center gap-4 sm:gap-6">
                <div>
                    <h1 class="text-xl sm:text-2xl font-black text-slate-800 tracking-tight flex items-center gap-3">
                        <i class="fas fa-brain text-blue-600"></i>
                        Director Intelligence <span class="text-blue-600 font-medium">Hub</span>
                    </h1>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-[0.2em] mt-1">Real-time Decision Support System</p>
                </div>

                <form method="GET" class="flex flex-wrap items-center gap-2 sm:gap-3 bg-white/50 p-2 rounded-2xl border border-slate-200/60 shadow-sm w-full lg:w-auto">
                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-xl border border-slate-100 flex-1 sm:flex-initial">
                        <i class="fas fa-calendar text-slate-400 text-xs"></i>
                        <select name="date_range" class="text-xs font-bold text-slate-700 bg-transparent outline-none cursor-pointer w-full" onchange="this.form.submit()">
                            <option value="today" <?php echo $date_range === 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="7days" <?php echo $date_range === '7days' ? 'selected' : ''; ?>>Last 7 Days</option>
                            <option value="30days" <?php echo $date_range === '30days' ? 'selected' : ''; ?>>Last 30 Days</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-xl border border-slate-100 flex-1 sm:flex-initial">
                        <i class="fas fa-building text-slate-400 text-xs"></i>
                        <select name="dept_id" class="text-xs font-bold text-slate-700 bg-transparent outline-none cursor-pointer w-full" onchange="this.form.submit()">
                            <option value="0">All Departments</option>
                            <?php foreach($all_depts as $d): ?>
                                <option value="<?php echo $d['id']; ?>" <?php echo $dept_id === (int)$d['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-xl border border-slate-100 flex-1 sm:flex-initial">
                        <i class="fas fa-running text-slate-400 text-xs"></i>
                        <select name="sport" class="text-xs font-bold text-slate-700 bg-transparent outline-none cursor-pointer w-full" onchange="this.form.submit()">
                            <option value="All">All Sports</option>
                            <?php foreach($all_sports as $s): ?>
                                <option value="<?php echo htmlspecialchars($s); ?>" <?php echo $sport_filter === $s ? 'selected' : ''; ?>><?php echo htmlspecialchars($s); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="button" onclick="window.print()" class="w-10 h-10 flex items-center justify-center bg-slate-800 text-white rounded-xl hover:bg-slate-900 transition shadow-lg shadow-slate-200">
                        <i class="fas fa-file-export text-xs"></i>
                    </button>
                </form>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-4 sm:p-8 custom-scrollbar">
            <!-- Executive KPI Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
                <div class="mystic-card p-6 rounded-[2rem] kpi-gradient-1 text-white shadow-xl shadow-indigo-100">
                    <div class="flex justify-between items-start mb-4">
                        <div class="w-12 h-12 rounded-2xl bg-white/20 flex items-center justify-center text-xl">
                            <i class="fas fa-users-line"></i>
                        </div>
                        <span class="text-[10px] font-black bg-white/20 px-2 py-1 rounded-lg uppercase">Live</span>
                    </div>
                    <h3 class="text-3xl font-black mb-1"><?php echo $throughput; ?></h3>
                    <p class="text-xs font-bold text-indigo-100 uppercase tracking-widest">Athlete Throughput</p>
                </div>

                <div class="mystic-card p-6 rounded-[2rem] kpi-gradient-2 text-white shadow-xl shadow-sky-100">
                    <div class="flex justify-between items-start mb-4">
                        <div class="w-12 h-12 rounded-2xl bg-white/20 flex items-center justify-center text-xl">
                            <i class="fas fa-clock-rotate-left"></i>
                        </div>
                        <span class="text-[10px] font-black bg-white/20 px-2 py-1 rounded-lg uppercase">Efficiency</span>
                    </div>
                    <h3 class="text-3xl font-black mb-1"><?php echo $efficiency; ?> <span class="text-sm font-medium">min</span></h3>
                    <p class="text-xs font-bold text-sky-100 uppercase tracking-widest">Avg. Clinical Time</p>
                </div>

                <div class="mystic-card p-6 rounded-[2rem] kpi-gradient-3 text-white shadow-xl shadow-amber-100">
                    <div class="flex justify-between items-start mb-4">
                        <div class="w-12 h-12 rounded-2xl bg-white/20 flex items-center justify-center text-xl">
                            <i class="fas fa-house-medical-flag"></i>
                        </div>
                        <span class="text-[10px] font-black bg-white/20 px-2 py-1 rounded-lg uppercase">Alert</span>
                    </div>
                    <h3 class="text-3xl font-black mb-1"><?php echo $medical_load; ?></h3>
                    <p class="text-xs font-bold text-amber-100 uppercase tracking-widest">Active Medical Load</p>
                </div>

                <div class="mystic-card p-6 rounded-[2rem] kpi-gradient-4 text-white shadow-xl shadow-emerald-100">
                    <div class="flex justify-between items-start mb-4">
                        <div class="w-12 h-12 rounded-2xl bg-white/20 flex items-center justify-center text-xl">
                            <i class="fas fa-box-open"></i>
                        </div>
                        <span class="text-[10px] font-black bg-white/20 px-2 py-1 rounded-lg uppercase">Inventory</span>
                    </div>
                    <h3 class="text-3xl font-black mb-1"><?php echo $inventory_health; ?></h3>
                    <p class="text-xs font-bold text-emerald-100 uppercase tracking-widest">Stock-Out Alerts</p>
                </div>
            </div>            <!-- Financial & Operational Intelligence Section -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-10">
                <!-- Revenue by Specialist -->
                <div class="glass p-8 rounded-[2.5rem] shadow-sm">
                    <div class="flex justify-between items-center mb-8">
                        <div>
                            <h3 class="text-lg font-black text-slate-800 tracking-tight">Revenue by Specialist</h3>
                            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-1">Top performance by sum of paid invoices</p>
                        </div>
                        <div class="flex gap-2">
                            <button onclick="exportToCSV('specRevenue')" class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:bg-blue-100 hover:text-blue-600 transition flex items-center justify-center text-xs" title="Export CSV">
                                <i class="fas fa-download"></i>
                            </button>
                            <button onclick="toggleDetails('specRevenueTable')" class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:bg-blue-100 hover:text-blue-600 transition flex items-center justify-center text-xs" title="View Details">
                                <i class="fas fa-table"></i>
                            </button>
                        </div>
                    </div>
                    <div class="h-64">
                        <canvas id="specRevenueChart"></canvas>
                    </div>
                    <div id="specRevenueTable" class="hidden mt-6 overflow-x-auto">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-400 font-black uppercase tracking-widest">
                                <tr><th class="p-3 text-left">Specialist</th><th class="p-3 text-right">Revenue</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-bold">
                                <?php foreach($spec_revenue as $r): ?>
                                <tr><td class="p-3 text-slate-700"><?php echo htmlspecialchars($r['full_name']); ?></td><td class="p-3 text-right text-blue-600">Rs. <?php echo number_format($r['revenue'], 2); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Departmental Revenue -->
                <div class="glass p-8 rounded-[2.5rem] shadow-sm">
                    <div class="flex justify-between items-center mb-8">
                        <div>
                            <h3 class="text-lg font-black text-slate-800 tracking-tight">Departmental Breakdown</h3>
                            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-1">Revenue distribution by clinical unit</p>
                        </div>
                        <button onclick="toggleDetails('deptRevenueTable')" class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:bg-blue-100 hover:text-blue-600 transition flex items-center justify-center text-xs">
                            <i class="fas fa-table"></i>
                        </button>
                    </div>
                    <div class="h-64">
                        <canvas id="deptRevenueChart"></canvas>
                    </div>
                    <div id="deptRevenueTable" class="hidden mt-6 overflow-x-auto">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-400 font-black uppercase tracking-widest">
                                <tr><th class="p-3 text-left">Department</th><th class="p-3 text-right">Revenue</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-bold">
                                <?php foreach($dept_revenue as $r): ?>
                                <tr><td class="p-3 text-slate-700"><?php echo htmlspecialchars($r['department']); ?></td><td class="p-3 text-right text-blue-600">Rs. <?php echo number_format($r['revenue'], 2); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Staff Throughput & Efficiency -->
                <div class="glass p-8 rounded-[2.5rem] shadow-sm lg:col-span-2">
                    <div class="flex justify-between items-center mb-8">
                        <div>
                            <h3 class="text-lg font-black text-slate-800 tracking-tight">Staff Throughput & Efficiency</h3>
                            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-1">Athlete volume vs Revenue generation</p>
                        </div>
                        <div class="flex gap-4 items-center">
                            <span class="flex items-center gap-2 text-[10px] font-bold text-slate-400"><span class="w-2 h-2 rounded bg-indigo-500"></span> ATHLETES</span>
                            <span class="flex items-center gap-2 text-[10px] font-bold text-slate-400"><span class="w-2 h-2 rounded bg-amber-400"></span> REVENUE</span>
                            <button onclick="toggleDetails('staffEffTable')" class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:bg-blue-100 hover:text-blue-600 transition flex items-center justify-center text-xs">
                                <i class="fas fa-table"></i>
                            </button>
                        </div>
                    </div>
                    <div class="h-80">
                        <canvas id="staffEffChart"></canvas>
                    </div>
                    <div id="staffEffTable" class="hidden mt-6 overflow-x-auto">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-400 font-black uppercase tracking-widest">
                                <tr><th class="p-3 text-left">Staff Member</th><th class="p-3 text-right">Athletes Seen</th><th class="p-3 text-right">Revenue Generated</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-bold">
                                <?php foreach($staff_efficiency as $r): ?>
                                <tr><td class="p-3 text-slate-700"><?php echo htmlspecialchars($r['full_name']); ?></td><td class="p-3 text-right text-indigo-600"><?php echo $r['throughput']; ?></td><td class="p-3 text-right text-amber-600">Rs. <?php echo number_format($r['revenue'], 2); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Referral Source Analytics -->
                <div class="glass p-8 rounded-[2.5rem] shadow-sm lg:col-span-2">
                    <div class="flex justify-between items-center mb-8">
                        <div>
                            <h3 class="text-lg font-black text-slate-800 tracking-tight">Referral Source Analytics</h3>
                            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-1">Growth tracking by referral network</p>
                        </div>
                        <button onclick="toggleDetails('referralTable')" class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:bg-blue-100 hover:text-blue-600 transition flex items-center justify-center text-xs">
                            <i class="fas fa-table"></i>
                        </button>
                    </div>
                    <div class="h-64">
                        <canvas id="referralChart"></canvas>
                    </div>
                    <div id="referralTable" class="hidden mt-6 overflow-x-auto">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-400 font-black uppercase tracking-widest">
                                <tr><th class="p-3 text-left">Source</th><th class="p-3 text-right">Count</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-bold">
                                <?php foreach($referral_sources as $r): ?>
                                <tr><td class="p-3 text-slate-700"><?php echo htmlspecialchars($r['source']); ?></td><td class="p-3 text-right text-blue-600"><?php echo $r['count']; ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Intelligence Tables -->
            <div class="grid grid-cols-1 gap-8">

                <!-- IT System Status -->
                <div class="glass rounded-[2.5rem] overflow-hidden shadow-sm">
                    <div class="p-8 pb-4 border-b border-slate-100 flex justify-between items-center">
                        <div>
                            <h3 class="text-lg font-black text-slate-800 tracking-tight">IT Infrastructure Status</h3>
                            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-1">Total Tickets Raised: <?php echo $total_it_tickets; ?></p>
                        </div>
                        <span class="flex items-center gap-2 text-[10px] font-bold text-emerald-500"><span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span> ALL SYSTEMS NORMAL</span>
                    </div>
                    <div class="p-8">
                        <div class="space-y-6">
                            <?php 
                            $status_map = ['Pending' => 'bg-amber-500', 'Completed' => 'bg-emerald-500'];
                            foreach($it_status as $st): 
                            ?>
                            <div>
                                <div class="flex justify-between items-center mb-2">
                                    <span class="text-xs font-black text-slate-500 uppercase tracking-widest"><?php echo $st['status']; ?> Tickets</span>
                                    <span class="text-sm font-black text-slate-800"><?php echo $st['count']; ?></span>
                                </div>
                                <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="<?php echo $status_map[$st['status']] ?? 'bg-blue-500'; ?> h-full" style="width: <?php echo min(100, $st['count'] * 10); ?>%"></div>
                                </div>
                            </div>
                            <?php endforeach; if(empty($it_status)): ?>
                                <p class="text-center text-slate-400 font-medium py-10">No IT tickets logged.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    function toggleDetails(id) {
        const el = document.getElementById(id);
        el.classList.toggle('hidden');
    }

    function exportToCSV(type) {
        let data = [];
        let filename = '';
        
        if (type === 'specRevenue') {
            data = <?php echo json_encode($spec_revenue); ?>;
            filename = 'specialist_revenue.csv';
        }

        if (!data.length) return;

        const csvContent = "data:text/csv;charset=utf-8," 
            + Object.keys(data[0]).join(",") + "\n"
            + data.map(row => Object.values(row).join(",")).join("\n");

        const encodedUri = encodeURI(csvContent);
        const link = document.createElement("a");
        link.setAttribute("href", encodedUri);
        link.setAttribute("download", filename);
        document.body.appendChild(link);
        link.click();
    }

    document.addEventListener('DOMContentLoaded', function() {
        // 1. Specialist Revenue (Horizontal Bar)
        new Chart(document.getElementById('specRevenueChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($spec_revenue, 'full_name')); ?>,
                datasets: [{
                    label: 'Revenue',
                    data: <?php echo json_encode(array_column($spec_revenue, 'revenue')); ?>,
                    backgroundColor: 'rgba(99, 102, 241, 0.8)',
                    borderRadius: 8,
                    indexAxis: 'y'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { 
                    x: { beginAtZero: true, grid: { color: '#f1f5f9' } },
                    y: { grid: { display: false } }
                }
            }
        });

        // 2. Departmental Revenue (Pie)
        new Chart(document.getElementById('deptRevenueChart'), {
            type: 'pie',
            data: {
                labels: <?php echo json_encode(array_column($dept_revenue, 'department')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($dept_revenue, 'revenue')); ?>,
                    backgroundColor: ['#6366f1', '#0ea5e9', '#f59e0b', '#10b981', '#64748b'],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'right', labels: { usePointStyle: true, font: { weight: '700', size: 10 } } }
                }
            }
        });

        // 3. Staff Throughput & Efficiency (Combo)
        new Chart(document.getElementById('staffEffChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($staff_efficiency, 'full_name')); ?>,
                datasets: [
                    {
                        type: 'bar',
                        label: 'Athletes Seen',
                        data: <?php echo json_encode(array_column($staff_efficiency, 'throughput')); ?>,
                        backgroundColor: 'rgba(99, 102, 241, 0.4)',
                        borderRadius: 6,
                        yAxisID: 'y'
                    },
                    {
                        type: 'line',
                        label: 'Revenue Generated',
                        data: <?php echo json_encode(array_column($staff_efficiency, 'revenue')); ?>,
                        borderColor: '#f59e0b',
                        borderWidth: 3,
                        pointRadius: 4,
                        pointBackgroundColor: '#fff',
                        fill: false,
                        tension: 0.4,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { type: 'linear', display: true, position: 'left', title: { display: true, text: 'Athlete Count', font: { size: 10, weight: 'bold' } } },
                    y1: { type: 'linear', display: true, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'Revenue (Rs.)', font: { size: 10, weight: 'bold' } } }
                }
            }
        });

        // 4. Referral Source Analytics (Doughnut)
        new Chart(document.getElementById('referralChart'), {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_column($referral_sources, 'source')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($referral_sources, 'count')); ?>,
                    backgroundColor: ['#4f46e5', '#0ea5e9', '#f59e0b', '#10b981', '#94a3b8'],
                    borderWidth: 0,
                    cutout: '70%'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'right', labels: { usePointStyle: true, font: { weight: '700', size: 10 } } }
                }
            }
        });
    });

    </script>
</body>
</html>
<?php $conn->close(); ?>

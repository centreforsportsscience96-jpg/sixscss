<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}
$conn->set_charset('utf8mb4');
dept_session_backfill_existing_departments($conn);

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$is_hod = false;
$hod_department_id = 0;
$hod_department_name = '';
$user_departments = [];
$staff_id = null;

if ($user_id > 0) {
    $cr = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
    if ($cr && $cr->num_rows > 0) {
        $stmt = $conn->prepare("SELECT staff_id FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && ($row = $r->fetch_assoc()) && isset($row['staff_id'])) {
            $staff_id = (int) $row['staff_id'];
        }
        $stmt->close();
    }
    if ($staff_id === null) {
        $stmt = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $r = $stmt->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $staff_id = (int) $row['staff_id'];
            }
            $stmt->close();
        }
    }

    $map_stmt = $conn->prepare("
        SELECT udm.department_id, d.name AS dept_name, udm.is_hod, udm.is_primary
        FROM user_department_mapping udm
        INNER JOIN departments d ON d.id = udm.department_id
        WHERE udm.user_id = ?
    ");
    if ($map_stmt) {
        $map_stmt->bind_param("i", $user_id);
        $map_stmt->execute();
        $map_res = $map_stmt->get_result();
        while ($m_row = $map_res->fetch_assoc()) {
            $user_departments[] = [
                'id' => (int) $m_row['department_id'],
                'name' => trim($m_row['dept_name']),
                'is_hod' => (bool) $m_row['is_hod'],
                'is_primary' => (bool) $m_row['is_primary']
            ];
        }
        $map_stmt->close();
    }

    $hod_candidates = array_filter($user_departments, function ($d) {
        return $d['is_hod'];
    });

    $legacy_hod_check = $conn->prepare("SELECT is_hod, role, department_id FROM users WHERE id = ? LIMIT 1");
    if ($legacy_hod_check) {
        $legacy_hod_check->bind_param("i", $user_id);
        $legacy_hod_check->execute();
        $legacy_res = $legacy_hod_check->get_result()->fetch_assoc();
        $legacy_hod_check->close();
        if ($legacy_res && ($legacy_res['is_hod'] == 1 || $legacy_res['role'] === 'Department Head' || $legacy_res['role'] === 'Centre Head')) {
            $legacy_dept_id = (int) $legacy_res['department_id'];
            $already_in = false;
            foreach ($hod_candidates as $hc) {
                if ($hc['id'] === $legacy_dept_id) { $already_in = true; break; }
            }
            if (!$already_in && $legacy_dept_id > 0) {
                $dn_q = $conn->query("SELECT name FROM departments WHERE id = $legacy_dept_id LIMIT 1");
                $dn_r = $dn_q ? $dn_q->fetch_assoc() : null;
                $hod_candidates[] = [
                    'id' => $legacy_dept_id,
                    'name' => $dn_r ? trim($dn_r['name']) : 'Department #' . $legacy_dept_id,
                    'is_hod' => true,
                    'is_primary' => true
                ];
            }
        }
    }

    if (!empty($hod_candidates)) {
        $is_hod = true;
        $active_id = $_SESSION['active_hod_dept_id'] ?? 0;
        $active_found = null;
        if ($active_id > 0) {
            foreach ($hod_candidates as $hc) {
                if ($hc['id'] === $active_id) { $active_found = $hc; break; }
            }
        }
        if (!$active_found) {
            foreach ($hod_candidates as $hc) {
                if ($hc['is_primary']) { $active_found = $hc; break; }
            }
        }
        if (!$active_found) {
            $active_found = reset($hod_candidates);
        }

        if ($active_found) {
            $hod_department_id = $active_found['id'];
            $hod_department_name = $active_found['name'];
            $_SESSION['active_hod_dept_id'] = $hod_department_id;
        }
    }
}

if (!$is_hod || $hod_department_id <= 0) {
    // If not an HOD or no department resolved, fallback to dashboard
    header("Location: specialist_dashboard.php");
    exit;
}

// Ensure columns exist (prevent crashes)
$conn->query("CREATE TABLE IF NOT EXISTS it_tickets (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, status ENUM('Pending','Completed') DEFAULT 'Pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
$reg_cols = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_status'");
if ($reg_cols && $reg_cols->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN appointment_status VARCHAR(64) DEFAULT 'Allotted'");
}

// --- Filter Logic ---
$date_range = $_GET['date_range'] ?? '30days';
$staff_filter = (int)($_GET['staff_id'] ?? 0);

$start_date = date('Y-m-d', strtotime('-30 days'));
$end_date = date('Y-m-d');

if ($date_range === 'today') {
    $start_date = date('Y-m-d');
} elseif ($date_range === '7days') {
    $start_date = date('Y-m-d', strtotime('-7 days'));
} elseif ($date_range === 'custom' && !empty($_GET['from']) && !empty($_GET['to'])) {
    $start_date = $conn->real_escape_string($_GET['from']);
    $end_date = $conn->real_escape_string($_GET['to']);
}

$where_reg = " WHERE r.appointment_date BETWEEN '$start_date' AND '$end_date' AND r.allotted_department_id = $hod_department_id";
if ($staff_filter > 0) {
    $where_reg .= " AND r.allotted_staff_id = $staff_filter";
}

$where_inv = " WHERE i.created_at BETWEEN '$start_date 00:00:00' AND '$end_date 23:59:59' AND r.allotted_department_id = $hod_department_id";
if ($staff_filter > 0) {
    $where_inv .= " AND r.allotted_staff_id = $staff_filter";
}

// --- Data Fetching ---

// 1. Total Appointments
$appts_res = $conn->query("SELECT COUNT(*) as c FROM registrations r $where_reg");
$total_appointments = ($appts_res && $row = $appts_res->fetch_assoc()) ? (int)$row['c'] : 0;

// 2. Completed Appointments
$appts_completed_res = $conn->query("SELECT COUNT(*) as c FROM registrations r $where_reg AND r.appointment_status = 'Completed'");
$completed_appointments = ($appts_completed_res && $row = $appts_completed_res->fetch_assoc()) ? (int)$row['c'] : 0;

// 3. Total Revenue
$rev_res = $conn->query("
    SELECT SUM(i.total_amount) as total 
    FROM invoices i 
    INNER JOIN registrations r ON r.id = i.athlete_id 
    $where_inv
");
$total_revenue = ($rev_res && $row = $rev_res->fetch_assoc()) ? (float)$row['total'] : 0;

// 3b. DYES Patients & Paid Patients (Safe Check)
$has_billing_category = false;
$has_amount_paid = false;
$check_bc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'billing_category'");
if ($check_bc && $check_bc->num_rows > 0) {
    $has_billing_category = true;
}
$check_ap = $conn->query("SHOW COLUMNS FROM registrations LIKE 'amount_paid'");
if ($check_ap && $check_ap->num_rows > 0) {
    $has_amount_paid = true;
}

$dyes_patients = 0;
if ($has_billing_category) {
    $dyes_res = $conn->query("SELECT COUNT(*) as c FROM registrations r $where_reg AND r.billing_category = 'DYES'");
    $dyes_patients = ($dyes_res && $row = $dyes_res->fetch_assoc()) ? (int)$row['c'] : 0;
}

$paid_patients = 0;
if ($has_amount_paid) {
    $paid_res = $conn->query("
        SELECT COUNT(*) as c 
        FROM registrations r 
        $where_reg 
        AND NULLIF(NULLIF(TRIM(COALESCE(r.amount_paid,'')),''),'N/A') IS NOT NULL
        AND CAST(NULLIF(NULLIF(TRIM(COALESCE(r.amount_paid,'')),''),'N/A') AS DECIMAL(12,2)) > 0
    ");
    $paid_patients = ($paid_res && $row = $paid_res->fetch_assoc()) ? (int)$row['c'] : 0;
}

// 4. Revenue Trend (Line Chart)
$revenue_trend = [];
$rt_res = $conn->query("
    SELECT DATE(i.created_at) as date, SUM(i.total_amount) as total 
    FROM invoices i 
    INNER JOIN registrations r ON r.id = i.athlete_id 
    $where_inv
    GROUP BY DATE(i.created_at)
    ORDER BY date ASC
");
while ($rt_res && $row = $rt_res->fetch_assoc()) {
    $revenue_trend[$row['date']] = (float)$row['total'];
}

// 5. Appointment Trend (Line Chart)
$appt_trend = [];
$at_res = $conn->query("
    SELECT r.appointment_date as date, COUNT(*) as count 
    FROM registrations r 
    $where_reg
    GROUP BY r.appointment_date
    ORDER BY date ASC
");
while ($at_res && $row = $at_res->fetch_assoc()) {
    $appt_trend[$row['date']] = (int)$row['count'];
}

// Ensure all dates are present in both arrays for Chart.js
$all_dates = array_unique(array_merge(array_keys($revenue_trend), array_keys($appt_trend)));
sort($all_dates);
$chart_dates = [];
$chart_revenue = [];
$chart_appts = [];
foreach ($all_dates as $d) {
    $chart_dates[] = date('M d', strtotime($d));
    $chart_revenue[] = $revenue_trend[$d] ?? 0;
    $chart_appts[] = $appt_trend[$d] ?? 0;
}

// 6. Specialist Performance (Bar Chart & Table)
$specialists_data = [];
$spec_res = $conn->query("
    SELECT 
        s.staff_id, 
        s.full_name, 
        COUNT(DISTINCT r.id) as appts, 
        SUM(COALESCE(i.total_amount, 0)) as revenue
    FROM staff s
    INNER JOIN registrations r ON r.allotted_staff_id = s.staff_id
    LEFT JOIN invoices i ON i.athlete_id = r.id AND DATE(i.created_at) BETWEEN '$start_date' AND '$end_date'
    WHERE r.appointment_date BETWEEN '$start_date' AND '$end_date' 
    AND r.allotted_department_id = $hod_department_id
    GROUP BY s.staff_id
    ORDER BY revenue DESC, appts DESC
");
while ($spec_res && $row = $spec_res->fetch_assoc()) {
    $display_name = trim($row['full_name']);
    if (strpos($display_name, '@') !== false) {
        $display_name = ucfirst(explode('@', $display_name)[0]);
    }
    $row['full_name'] = $display_name;
    $specialists_data[] = $row;
}

// 7. Appointments by Specialist (Pie Chart)
$pie_labels = [];
$pie_data = [];
foreach ($specialists_data as $spec) {
    if ((int)$spec['appts'] > 0) {
        $pie_labels[] = $spec['full_name'];
        $pie_data[] = (int)$spec['appts'];
    }
}



// Fetch all staff in department for filter
$dept_staff = [];
$ds_res = $conn->query("SELECT staff_id, full_name FROM staff WHERE department = '" . $conn->real_escape_string($hod_department_name) . "' OR staff_id IN (SELECT user_id FROM user_department_mapping WHERE department_id = $hod_department_id)");
if ($ds_res) {
    while($row = $ds_res->fetch_assoc()) {
        $display_name = trim($row['full_name']);
        if (strpos($display_name, '@') !== false) {
            $display_name = ucfirst(explode('@', $display_name)[0]);
        }
        $dept_staff[$row['staff_id']] = $display_name;
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HOD Analytics | Sports Science Engine</title>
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
        .kpi-gradient-5 { background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%); }
        .kpi-gradient-6 { background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%); }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <?php $nav_active = 'analytics'; include 'includes/specialist_sidebar.php'; ?>

    <main class="flex-1 flex flex-col min-h-0 overflow-hidden relative">
        <div class="absolute top-[-10%] right-[-5%] w-[40%] h-[40%] bg-blue-400/10 blur-[120px] rounded-full -z-10"></div>
        <div class="absolute bottom-[-10%] left-[-5%] w-[30%] h-[30%] bg-emerald-400/10 blur-[100px] rounded-full -z-10"></div>

        <header class="h-[100px] min-h-[100px] bg-white/90 backdrop-blur-2xl shadow-sm border-b border-white/50 z-30 relative px-6 flex justify-between items-center shrink-0">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" class="md:hidden mr-2 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight flex items-center gap-3">
                        <i class="fas fa-chart-line text-blue-600"></i>
                        HOD Analytics <span class="text-blue-600 font-medium">Dashboard</span>
                    </h1>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Department: <?php echo htmlspecialchars($hod_department_name); ?></p>
                </div>
            </div>

            <div class="flex items-center gap-4 ml-auto shrink-0">
                <form method="GET" class="flex flex-wrap items-center gap-3 bg-white/50 p-2 rounded-2xl border border-slate-200/60 shadow-sm" id="filterForm">
                    
                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-xl border border-slate-100">
                        <i class="fas fa-calendar text-slate-400 text-xs"></i>
                        <select name="date_range" id="date_range" class="text-xs font-bold text-slate-700 bg-transparent outline-none cursor-pointer" onchange="toggleCustomDates()">
                            <option value="today" <?php echo $date_range === 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="7days" <?php echo $date_range === '7days' ? 'selected' : ''; ?>>Last 7 Days</option>
                            <option value="30days" <?php echo $date_range === '30days' ? 'selected' : ''; ?>>Last 30 Days</option>
                            <option value="custom" <?php echo $date_range === 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                        </select>
                    </div>
                    
                    <div id="custom_dates" class="items-center gap-2 <?php echo $date_range === 'custom' ? 'flex' : 'hidden'; ?>">
                        <input type="date" name="from" value="<?php echo htmlspecialchars($_GET['from'] ?? ''); ?>" class="text-xs px-3 py-2 bg-white rounded-xl border border-slate-100 outline-none">
                        <span class="text-xs text-slate-400 font-bold">to</span>
                        <input type="date" name="to" value="<?php echo htmlspecialchars($_GET['to'] ?? ''); ?>" class="text-xs px-3 py-2 bg-white rounded-xl border border-slate-100 outline-none">
                    </div>

                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-xl border border-slate-100">
                        <i class="fas fa-user-md text-slate-400 text-xs"></i>
                        <select name="staff_id" class="text-xs font-bold text-slate-700 bg-transparent outline-none cursor-pointer" onchange="this.form.submit()">
                            <option value="0">All Specialists</option>
                            <?php foreach($dept_staff as $id => $name): ?>
                                <option value="<?php echo $id; ?>" <?php echo $staff_filter === (int)$id ? 'selected' : ''; ?>><?php echo htmlspecialchars($name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="p-2 bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition">
                        <i class="fas fa-sync-alt text-xs"></i>
                    </button>
                </form>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto custom-scrollbar p-8">
            <div class="max-w-7xl mx-auto space-y-8">
                
                <!-- KPI Cards -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-6">
                    <div class="mystic-card rounded-3xl p-6 text-white kpi-gradient-1 relative overflow-hidden">
                        <div class="absolute right-0 top-0 opacity-10 transform translate-x-4 -translate-y-4">
                            <i class="fas fa-rupee-sign text-8xl"></i>
                        </div>
                        <p class="text-white/80 text-xs font-bold uppercase tracking-wider mb-2">Total Revenue</p>
                        <h3 class="text-4xl font-black tracking-tight flex items-baseline gap-2">
                            <span class="text-xl">₹</span><?php echo number_format($total_revenue, 2); ?>
                        </h3>
                    </div>

                    <div class="mystic-card rounded-3xl p-6 text-white kpi-gradient-2 relative overflow-hidden">
                        <div class="absolute right-0 top-0 opacity-10 transform translate-x-4 -translate-y-4">
                            <i class="fas fa-users text-8xl"></i>
                        </div>
                        <p class="text-white/80 text-xs font-bold uppercase tracking-wider mb-2">Total Appointments</p>
                        <h3 class="text-4xl font-black tracking-tight"><?php echo number_format($total_appointments); ?></h3>
                    </div>

                    <div class="mystic-card rounded-3xl p-6 text-white kpi-gradient-4 relative overflow-hidden">
                        <div class="absolute right-0 top-0 opacity-10 transform translate-x-4 -translate-y-4">
                            <i class="fas fa-check-circle text-8xl"></i>
                        </div>
                        <p class="text-white/80 text-xs font-bold uppercase tracking-wider mb-2">Completed Sessions</p>
                        <h3 class="text-4xl font-black tracking-tight"><?php echo number_format($completed_appointments); ?></h3>
                    </div>

                    <div class="mystic-card rounded-3xl p-6 text-white kpi-gradient-5 relative overflow-hidden">
                        <div class="absolute right-0 top-0 opacity-10 transform translate-x-4 -translate-y-4">
                            <i class="fas fa-medal text-8xl"></i>
                        </div>
                        <p class="text-white/80 text-xs font-bold uppercase tracking-wider mb-2">DYES Patients</p>
                        <h3 class="text-4xl font-black tracking-tight"><?php echo number_format($dyes_patients); ?></h3>
                    </div>

                    <div class="mystic-card rounded-3xl p-6 text-white kpi-gradient-6 relative overflow-hidden">
                        <div class="absolute right-0 top-0 opacity-10 transform translate-x-4 -translate-y-4">
                            <i class="fas fa-wallet text-8xl"></i>
                        </div>
                        <p class="text-white/80 text-xs font-bold uppercase tracking-wider mb-2">Paid Patients</p>
                        <h3 class="text-4xl font-black tracking-tight"><?php echo number_format($paid_patients); ?></h3>
                    </div>

                </div>



                <!-- Charts Section -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="bg-white rounded-3xl p-6 border border-slate-100 shadow-sm">
                        <h3 class="text-slate-800 font-bold mb-6 flex items-center gap-2">
                            <i class="fas fa-chart-area text-blue-500"></i> Revenue vs Appointments Trend
                        </h3>
                        <div class="h-64">
                            <canvas id="trendChart"></canvas>
                        </div>
                    </div>

                    <div class="bg-white rounded-3xl p-6 border border-slate-100 shadow-sm">
                        <h3 class="text-slate-800 font-bold mb-6 flex items-center gap-2">
                            <i class="fas fa-user-md text-emerald-500"></i> Specialist Revenue Performance
                        </h3>
                        <div class="h-64">
                            <canvas id="specRevenueChart"></canvas>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div class="bg-white rounded-3xl p-6 border border-slate-100 shadow-sm lg:col-span-1">
                        <h3 class="text-slate-800 font-bold mb-6 flex items-center gap-2">
                            <i class="fas fa-chart-pie text-violet-500"></i> Appointment Contribution
                        </h3>
                        <div class="h-64 flex justify-center">
                            <canvas id="specPieChart"></canvas>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-3xl p-6 border border-slate-100 shadow-sm lg:col-span-2">
                        <h3 class="text-slate-800 font-bold mb-6 flex items-center gap-2">
                            <i class="fas fa-medal text-amber-500"></i> Top Performing Specialists
                        </h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead>
                                    <tr class="text-slate-400 font-bold uppercase tracking-wider border-b border-slate-100">
                                        <th class="pb-4">Specialist</th>
                                        <th class="pb-4 text-right">Appointments</th>
                                        <th class="pb-4 text-right">Revenue</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($specialists_data)): ?>
                                        <tr><td colspan="3" class="py-4 text-center text-slate-400">No performance data found for the selected period.</td></tr>
                                    <?php else: ?>
                                        <?php foreach($specialists_data as $idx => $s): ?>
                                        <tr class="border-b border-slate-50 last:border-0 hover:bg-slate-50/50 transition">
                                            <td class="py-4 flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full <?php echo $idx === 0 ? 'bg-amber-100 text-amber-600' : 'bg-blue-100 text-blue-600'; ?> flex items-center justify-center font-bold">
                                                    <?php echo $idx === 0 ? '<i class="fas fa-trophy text-xs"></i>' : ($idx + 1); ?>
                                                </div>
                                                <span class="font-bold text-slate-700"><?php echo htmlspecialchars($s['full_name']); ?></span>
                                            </td>
                                            <td class="py-4 text-right font-medium text-slate-600"><?php echo number_format($s['appts']); ?></td>
                                            <td class="py-4 text-right font-black text-emerald-600">₹<?php echo number_format($s['revenue']); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <script>
        function toggleCustomDates() {
            const select = document.getElementById('date_range');
            const customDates = document.getElementById('custom_dates');
            if (select.value === 'custom') {
                customDates.classList.remove('hidden');
                customDates.classList.add('flex');
            } else {
                customDates.classList.add('hidden');
                customDates.classList.remove('flex');
                document.getElementById('filterForm').submit();
            }
        }

        // Initialize Charts
        document.addEventListener("DOMContentLoaded", function() {
            Chart.defaults.font.family = "'Outfit', sans-serif";
            Chart.defaults.color = '#94a3b8';

            // 1. Trend Chart (Revenue & Appts)
            const trendCtx = document.getElementById('trendChart').getContext('2d');
            new Chart(trendCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode($chart_dates); ?>,
                    datasets: [
                        {
                            label: 'Revenue (₹)',
                            data: <?php echo json_encode($chart_revenue); ?>,
                            borderColor: '#3b82f6',
                            backgroundColor: 'rgba(59, 130, 246, 0.1)',
                            borderWidth: 3,
                            tension: 0.4,
                            fill: true,
                            yAxisID: 'y'
                        },
                        {
                            label: 'Appointments',
                            data: <?php echo json_encode($chart_appts); ?>,
                            borderColor: '#10b981',
                            backgroundColor: 'transparent',
                            borderWidth: 3,
                            borderDash: [5, 5],
                            tension: 0.4,
                            yAxisID: 'y1'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: { legend: { position: 'top' } },
                    scales: {
                        y: { type: 'linear', display: true, position: 'left', grid: { borderDash: [4, 4] } },
                        y1: { type: 'linear', display: true, position: 'right', grid: { drawOnChartArea: false } },
                        x: { grid: { display: false } }
                    }
                }
            });

            // 2. Specialist Revenue Chart
            const specData = <?php echo json_encode(array_slice($specialists_data, 0, 10)); ?>; // Top 10
            const specLabels = specData.map(d => d.full_name.split(' ')[0]);
            const specRevenues = specData.map(d => d.revenue);

            const specCtx = document.getElementById('specRevenueChart').getContext('2d');
            new Chart(specCtx, {
                type: 'bar',
                data: {
                    labels: specLabels,
                    datasets: [{
                        label: 'Revenue generated',
                        data: specRevenues,
                        backgroundColor: '#6366f1',
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, grid: { borderDash: [4, 4] } },
                        x: { grid: { display: false } }
                    }
                }
            });

            // 3. Appointments by Specialist (Pie)
            const pieLabels = <?php echo json_encode($pie_labels); ?>;
            const pieVals = <?php echo json_encode($pie_data); ?>;

            const pieCtx = document.getElementById('specPieChart').getContext('2d');
            new Chart(pieCtx, {
                type: 'pie',
                data: {
                    labels: pieLabels,
                    datasets: [{
                        data: pieVals,
                        backgroundColor: ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#0ea5e9', '#ec4899', '#14b8a6'],
                        borderWidth: 0,
                        hoverOffset: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' }
                    }
                }
            });
        });
    </script>
</body>
</html>

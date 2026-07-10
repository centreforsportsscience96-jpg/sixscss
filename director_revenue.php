<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/revenue_time_filter.php';
require_once __DIR__ . '/includes/revenue_dashboard_helpers.php';

rbac_require_director_dashboard();

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}

$action = $_GET['action'] ?? '';
if ($action === 'get_department_revenue') {
    $start = $_GET['start_date'] ?? '';
    $end = $_GET['end_date'] ?? '';
    
    $sql = "
        SELECT 
            COALESCE(d.id, 0) AS department_id,
            COALESCE(d.name, 'Unassigned Department') AS department_name,
            COALESCE(s.staff_id, 0) AS staff_id,
            COALESCE(NULLIF(TRIM(up.full_name), ''), s.full_name, 'Unassigned Specialist') AS specialist_name,
            SUM(" . revenue_paid_amount_expression() . ") AS revenue_amount
        FROM registrations r
        LEFT JOIN departments d ON d.id = COALESCE(r.allotted_department_id, r.referred_to_department_id)
        LEFT JOIN staff s ON s.staff_id = r.allotted_staff_id
        LEFT JOIN user_profiles up ON up.user_id = s.user_id
        WHERE " . revenue_paid_where_clause();
    if ($start !== '' && $end !== '') {
        $sql .= " AND " . revenue_payment_date_expression($conn) . " BETWEEN ? AND ?";
    }
    $sql .= " GROUP BY d.id, d.name, s.staff_id, s.full_name, up.full_name ORDER BY department_name ASC, revenue_amount DESC";
    
    $stmt = $conn->prepare($sql);
    if ($start !== '' && $end !== '') {
        $stmt->bind_param('ss', $start, $end);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $depts = [];
    while ($row = $result->fetch_assoc()) {
        $dept_id = (int)$row['department_id'];
        $dept_name = $row['department_name'];
        $staff_id = (int)$row['staff_id'];
        $spec_name = $row['specialist_name'];
        $rev = (float)$row['revenue_amount'];
        
        if (!isset($depts[$dept_id])) {
            $depts[$dept_id] = [
                'id' => $dept_id,
                'name' => $dept_name,
                'total_revenue' => 0.0,
                'specialists' => []
            ];
        }
        
        $depts[$dept_id]['total_revenue'] += $rev;
        $depts[$dept_id]['specialists'][] = [
            'id' => $staff_id,
            'name' => $spec_name,
            'revenue' => $rev
        ];
    }
    $stmt->close();
    
    uasort($depts, function($a, $b) {
        return $b['total_revenue'] <=> $a['total_revenue'];
    });
    $depts = array_values($depts);
    
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'departments' => $depts]);
    $conn->close();
    exit;
}

if ($action === 'get_specialist_chart') {
    $staff_id = (int)($_GET['staff_id'] ?? 0);
    $sql = "
        SELECT 
            COALESCE(r.billing_category, 'Regular') AS category_name,
            COUNT(DISTINCT r.id) AS patient_count
        FROM registrations r
        WHERE r.id IN (
            SELECT DISTINCT registration_id FROM appointments WHERE staff_id = ? AND status = 'Completed'
            UNION
            SELECT DISTINCT registration_id FROM session_allocations WHERE staff_id = ? AND LOWER(status) = 'completed'
            UNION
            SELECT DISTINCT id FROM registrations WHERE allotted_staff_id = ? AND appointment_status = 'Completed'
        )
        GROUP BY COALESCE(r.billing_category, 'Regular')
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iii', $staff_id, $staff_id, $staff_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $counts = [
        'DYES' => 0,
        'GETHNAA' => 0,
        'VIP' => 0,
        'Regular / Others' => 0
    ];
    while ($row = $result->fetch_assoc()) {
        $cat = strtoupper(trim((string)$row['category_name']));
        $cnt = (int)$row['patient_count'];
        if ($cat === 'DYES') {
            $counts['DYES'] += $cnt;
        } elseif ($cat === 'GETHNA' || $cat === 'GETHNAA') {
            $counts['GETHNAA'] += $cnt;
        } elseif ($cat === 'VIP') {
            $counts['VIP'] += $cnt;
        } else {
            $counts['Regular / Others'] += $cnt;
        }
    }
    $stmt->close();
    
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'counts' => $counts]);
    $conn->close();
    exit;
}

$time_filter = revenue_normalize_time_filter($_GET['time_filter'] ?? null);
$range = revenue_resolve_date_range($time_filter, $_GET['start_date'] ?? null, $_GET['end_date'] ?? null);
$start_date = $range['start_date'];
$end_date = $range['end_date'];
$previous_range = revenue_previous_period_range($start_date, $end_date);
$time_filter_options = revenue_available_time_filters();
$range_label = revenue_date_range_label($time_filter, $start_date, $end_date);
$current_summary = revenue_fetch_summary($conn, $start_date, $end_date);
$previous_summary = revenue_fetch_summary($conn, $previous_range['start_date'], $previous_range['end_date']);
$completed_bills = revenue_fetch_completed_bills($conn, $start_date, $end_date, 150);

$conn->close();

$show_comparison = $start_date !== '' && $end_date !== '';
$revenue_growth = $show_comparison ? revenue_growth_percentage($current_summary['total_revenue'], $previous_summary['total_revenue']) : null;
$intern_growth = $show_comparison ? revenue_growth_percentage($current_summary['intern_revenue'], $previous_summary['intern_revenue']) : null;
$athlete_growth = $show_comparison ? revenue_growth_percentage($current_summary['athlete_revenue'], $previous_summary['athlete_revenue']) : null;
$visitor_growth = $show_comparison ? revenue_growth_percentage($current_summary['visitor_revenue'], $previous_summary['visitor_revenue']) : null;

function revenue_fmt_money($n)
{
    return 'Rs. ' . number_format((float) $n, 2);
}

function revenue_fmt_growth(?float $value): string
{
    return $value === null ? 'No previous-period baseline' : sprintf('%+.1f%% vs previous period', $value);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Revenue - Director | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 999px; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $nav_active = 'revenue'; include __DIR__ . '/includes/director_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Revenue Analytics';
        $it_header_subtitle = 'Unified date-range view for revenue, GST, and completed billing.';
        $it_header_extra = '<a href="director_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">

            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 mb-8">
                <div id="internRevenueCard" class="xl:col-span-5 bg-white/95 backdrop-blur-2xl border border-white/60 rounded-3xl p-5 md:p-6 lg:p-8 shadow-xl shadow-slate-200/50 min-h-[220px] flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest leading-relaxed mb-2">Total Revenue</p>
                            <p class="text-3xl sm:text-4xl md:text-5xl font-black text-[#0a192f] tracking-tight"><?php echo revenue_fmt_money($current_summary['total_revenue']); ?></p>
                        </div>
                        <span class="inline-flex items-center rounded-full bg-emerald-50 text-emerald-700 px-3 py-1 text-[10px] font-black uppercase tracking-[0.16em]">Primary KPI</span>
                    </div>
                    <p class="text-[11px] font-bold mt-5 <?php echo $revenue_growth !== null && $revenue_growth < 0 ? 'text-red-500' : 'text-emerald-600'; ?>">
                        <?php echo revenue_fmt_growth($revenue_growth); ?>
                    </p>
                </div>

                <div class="xl:col-span-7 grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div class="bg-blue-600 border border-blue-500 rounded-3xl p-5 md:p-6 shadow-xl shadow-blue-200/50 text-white min-h-[220px] flex flex-col justify-between">
                        <div>
                            <p class="text-[10px] text-blue-100 font-black uppercase tracking-widest leading-relaxed mb-2">Revenue From Interns</p>
                            <p class="text-2xl md:text-lg lg:text-2xl xl:text-3xl font-black tracking-tight"><?php echo revenue_fmt_money($current_summary['intern_revenue']); ?></p>
                        </div>
                        <p class="text-[11px] font-bold mt-4"><?php echo revenue_fmt_growth($intern_growth); ?></p>
                    </div>

                    <div class="bg-indigo-600 border border-indigo-500 rounded-3xl p-5 md:p-6 shadow-xl shadow-indigo-200/50 text-white min-h-[220px] flex flex-col justify-between">
                        <div>
                            <p class="text-[10px] text-indigo-100 font-black uppercase tracking-widest leading-relaxed mb-2">Revenue From Athletes</p>
                            <p class="text-2xl md:text-lg lg:text-2xl xl:text-3xl font-black tracking-tight"><?php echo revenue_fmt_money($current_summary['athlete_revenue']); ?></p>
                        </div>
                        <p class="text-[11px] font-bold mt-4"><?php echo revenue_fmt_growth($athlete_growth); ?></p>
                    </div>

                    <div class="bg-amber-500 border border-amber-400 rounded-3xl p-5 md:p-6 shadow-xl shadow-amber-200/50 text-white min-h-[220px] flex flex-col justify-between">
                        <div>
                            <p class="text-[10px] text-amber-50 font-black uppercase tracking-widest leading-relaxed mb-2">Revenue From Visitors</p>
                            <p class="text-2xl md:text-lg lg:text-2xl xl:text-3xl font-black tracking-tight"><?php echo revenue_fmt_money($current_summary['visitor_revenue']); ?></p>
                        </div>
                        <p class="text-[11px] font-bold mt-4"><?php echo revenue_fmt_growth($visitor_growth); ?></p>
                    </div>
                </div>

            </div>

            <!-- Tab Navigation -->
            <div class="flex items-center gap-2 mb-6 border-b border-slate-200">
                <button id="tabBills" class="px-5 py-3 text-sm font-bold border-b-2 border-blue-600 text-blue-600 transition-all focus:outline-none">
                    Completed Bills
                </button>
                <button id="tabDepartment" class="px-5 py-3 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-[#0a192f] transition-all focus:outline-none">
                    Department
                </button>
            </div>

            <!-- Tab 1: Completed Bills (Existing) -->
            <div id="billsContent">
                <section class="bg-white/90 backdrop-blur-2xl border border-white/60 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden">
                    <div class="px-6 py-5 border-b border-slate-100">
                        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                            <div>
                                <h3 class="text-base font-black text-[#0a192f]">Completed Bills</h3>
                                <p class="text-xs text-slate-500 font-semibold mt-1"><?php echo htmlspecialchars($range_label, ENT_QUOTES, 'UTF-8'); ?><?php if ($completed_bills): ?> · <?php echo number_format(count($completed_bills)); ?> records shown<?php endif; ?></p>
                            </div>
                            <div class="flex flex-col md:flex-row gap-3 lg:items-center w-full lg:w-auto">
                                <div class="w-full md:w-[220px]">
                                    <input type="search" id="billSearch" placeholder="Search name or payment mode" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 transition-all">
                                </div>
                                <form method="get" id="revenueFilterForm" class="flex flex-col sm:flex-row gap-3 w-full lg:w-auto">
                                    <select id="timeFilter" name="time_filter" class="w-full sm:w-[190px] bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 transition-all">
                                        <?php foreach ($time_filter_options as $option_key => $option_label): ?>
                                            <option value="<?php echo htmlspecialchars($option_key, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $time_filter === $option_key ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($option_label, ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div id="customRangeWrap" class="hidden flex flex-col sm:flex-row gap-3">
                                        <input type="date" id="startDateVisible" value="<?php echo htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8'); ?>" class="w-full sm:w-[150px] bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 transition-all">
                                        <input type="date" id="endDateVisible" value="<?php echo htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8'); ?>" class="w-full sm:w-[150px] bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 transition-all">
                                    </div>
                                    <input type="hidden" id="startDate" name="start_date" value="<?php echo htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" id="endDate" name="end_date" value="<?php echo htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" class="px-5 py-3 bg-slate-900 text-white hover:bg-slate-700 rounded-xl text-sm font-bold transition-all shadow-lg shadow-slate-300/40">
                                        Apply
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="overflow-x-auto custom-scrollbar">
                        <table class="min-w-full text-sm">
                            <thead class="bg-slate-50/80">
                                <tr class="text-left">
                                    <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Date</th>
                                    <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Name</th>
                                    <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Category</th>
                                    <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Amount</th>
                                    <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">GST</th>
                                    <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Payment Mode</th>
                                </tr>
                            </thead>
                            <tbody id="completedBillsTable" class="divide-y divide-slate-100">
                                <?php if (!$completed_bills): ?>
                                    <tr>
                                        <td colspan="6" class="px-6 py-10 text-center text-slate-500 text-sm font-semibold">No completed bills found for this date range.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($completed_bills as $bill): ?>
                                        <tr class="bill-row hover:bg-slate-50/80 transition-colors">
                                            <td class="px-6 py-4 text-xs font-semibold text-slate-500"><?php echo htmlspecialchars((string) ($bill['transaction_date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="px-6 py-4 text-sm font-bold text-[#0a192f]"><?php echo htmlspecialchars((string) ($bill['full_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="px-6 py-4 text-xs font-bold text-slate-600 uppercase"><?php echo htmlspecialchars((string) ($bill['category'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="px-6 py-4 text-sm font-black text-[#0a192f]"><?php echo revenue_fmt_money((float) ($bill['amount_paid_numeric'] ?? 0)); ?></td>
                                            <td class="px-6 py-4 text-xs font-bold text-emerald-700"><?php echo revenue_fmt_money((float) ($bill['gst_amount'] ?? 0)); ?></td>
                                            <td class="px-6 py-4 text-xs font-semibold text-slate-500"><?php echo htmlspecialchars((string) ($bill['payment_mode'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <!-- Tab 2: Department Content -->
            <div id="departmentContent" class="hidden space-y-6">
                <!-- Filters Section -->
                <div class="bg-white/90 backdrop-blur-2xl border border-white/60 rounded-3xl p-6 shadow-xl shadow-slate-200/50 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <h3 class="text-base font-black text-[#0a192f]">Department & Specialist Revenue</h3>
                        <p class="text-xs text-slate-500 font-semibold mt-1" id="deptRangeLabel">All Time</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <!-- Quick Filters -->
                        <div class="flex items-center bg-slate-100 rounded-xl p-1">
                            <button id="btnQuickAll" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-white shadow-sm text-slate-800 transition-all">All Time</button>
                            <button id="btnQuick7" class="px-3 py-1.5 text-xs font-bold rounded-lg text-slate-500 hover:text-[#0a192f] transition-all">Last 7 Days</button>
                            <button id="btnQuick30" class="px-3 py-1.5 text-xs font-bold rounded-lg text-slate-500 hover:text-[#0a192f] transition-all">Last 30 Days</button>
                        </div>
                        
                        <!-- Custom Date Picker -->
                        <div class="flex items-center gap-2">
                            <input type="date" id="deptStartDate" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20 transition-all">
                            <span class="text-xs text-slate-400 font-bold">to</span>
                            <input type="date" id="deptEndDate" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20 transition-all">
                            <button id="btnApplyDeptFilter" class="px-4 py-2 bg-slate-900 text-white hover:bg-slate-700 rounded-xl text-xs font-bold transition-all">
                                Apply
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Department List Container -->
                <div class="bg-white/90 backdrop-blur-2xl border border-white/60 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden p-6">
                    <div class="divide-y divide-slate-100" id="deptRevenueList">
                        <div class="py-10 text-center text-slate-500 text-sm font-semibold">Loading department revenue...</div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Specialist Pie Chart Modal -->
    <div id="specialistModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-300">
        <div class="bg-white rounded-3xl border border-slate-100 shadow-2xl w-full max-w-md overflow-hidden transform scale-95 opacity-0 transition-all duration-300" id="modalCard">
            <!-- Header -->
            <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-black text-[#0a192f]" id="modalSpecialistName">Specialist Details</h3>
                    <p class="text-xs text-slate-400 font-bold">Patient Attendance Distribution</p>
                </div>
                <button id="closeModal" class="w-8 h-8 flex items-center justify-center rounded-full bg-slate-50 hover:bg-slate-100 text-slate-400 hover:text-slate-600 transition-all text-xl font-bold">
                    &times;
                </button>
            </div>
            <!-- Body -->
            <div class="p-6 flex flex-col items-center justify-center min-h-[300px]">
                <div class="w-64 h-64 relative">
                    <canvas id="specialistPieChart"></canvas>
                </div>
                <!-- Total attended -->
                <div class="mt-4 text-xs text-slate-500 font-semibold" id="modalTotalAttended">
                    Total Attended: 0
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            var timeFilterEl = document.getElementById('timeFilter');
            var customRangeWrap = document.getElementById('customRangeWrap');
            var startDateEl = document.getElementById('startDate');
            var endDateEl = document.getElementById('endDate');
            var startDateVisibleEl = document.getElementById('startDateVisible');
            var endDateVisibleEl = document.getElementById('endDateVisible');
            var billSearchEl = document.getElementById('billSearch');
            var filterForm = document.getElementById('revenueFilterForm');

            function formatDate(date) {
                var y = date.getFullYear();
                var m = String(date.getMonth() + 1).padStart(2, '0');
                var d = String(date.getDate()).padStart(2, '0');
                return y + '-' + m + '-' + d;
            }

            function resolveRange(filterKey) {
                var now = new Date();
                var start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                var end = new Date(now.getFullYear(), now.getMonth(), now.getDate());

                if (filterKey === 'this_week') {
                    var weekday = start.getDay();
                    var mondayOffset = weekday === 0 ? -6 : (1 - weekday);
                    start.setDate(start.getDate() + mondayOffset);
                    end = new Date(start);
                    end.setDate(start.getDate() + 6);
                } else if (filterKey === 'this_month') {
                    start = new Date(now.getFullYear(), now.getMonth(), 1);
                    end = new Date(now.getFullYear(), now.getMonth() + 1, 0);
                } else if (filterKey === 'this_quarter') {
                    var quarterStartMonth = Math.floor(now.getMonth() / 3) * 3;
                    start = new Date(now.getFullYear(), quarterStartMonth, 1);
                    end = new Date(now.getFullYear(), quarterStartMonth + 3, 0);
                } else if (filterKey === 'half_year') {
                    var halfStartMonth = now.getMonth() < 6 ? 0 : 6;
                    start = new Date(now.getFullYear(), halfStartMonth, 1);
                    end = new Date(now.getFullYear(), halfStartMonth + 6, 0);
                } else if (filterKey === 'financial_year') {
                    var fyStartYear = now.getMonth() >= 3 ? now.getFullYear() : now.getFullYear() - 1;
                    start = new Date(fyStartYear, 3, 1);
                    end = new Date(fyStartYear + 1, 3, 0);
                }

                return { start: formatDate(start), end: formatDate(end) };
            }

            function syncFilterUi() {
                var filterKey = timeFilterEl ? timeFilterEl.value : 'this_month';
                var isCustom = filterKey === 'custom_range';
                if (customRangeWrap) {
                    customRangeWrap.classList.toggle('hidden', !isCustom);
                }
                if (!isCustom) {
                    var range = resolveRange(filterKey);
                    if (startDateEl) startDateEl.value = range.start;
                    if (endDateEl) endDateEl.value = range.end;
                    if (startDateVisibleEl) startDateVisibleEl.value = range.start;
                    if (endDateVisibleEl) endDateVisibleEl.value = range.end;
                }
            }

            if (timeFilterEl) {
                timeFilterEl.addEventListener('change', syncFilterUi);
                syncFilterUi();
            }

            if (filterForm) {
                filterForm.addEventListener('submit', function () {
                    if (timeFilterEl && timeFilterEl.value === 'custom_range') {
                        if (startDateEl && startDateVisibleEl) startDateEl.value = startDateVisibleEl.value || '';
                        if (endDateEl && endDateVisibleEl) endDateEl.value = endDateVisibleEl.value || '';
                    }
                });
            }

            if (billSearchEl) {
                billSearchEl.addEventListener('input', function () {
                    var query = (billSearchEl.value || '').toLowerCase().trim();
                    var rows = document.querySelectorAll('.bill-row');
                    rows.forEach(function (row) {
                        row.style.display = row.textContent.toLowerCase().indexOf(query) !== -1 ? '' : 'none';
                    });
                });
            }

            // Tab switching logic
            var tabBills = document.getElementById('tabBills');
            var tabDepartment = document.getElementById('tabDepartment');
            var billsContent = document.getElementById('billsContent');
            var departmentContent = document.getElementById('departmentContent');

            function switchTab(active) {
                if (active === 'bills') {
                    tabBills.classList.add('border-blue-600', 'text-blue-600');
                    tabBills.classList.remove('border-transparent', 'text-slate-500');
                    tabDepartment.classList.remove('border-blue-600', 'text-blue-600');
                    tabDepartment.classList.add('border-transparent', 'text-slate-500');
                    billsContent.classList.remove('hidden');
                    departmentContent.classList.add('hidden');
                } else {
                    tabDepartment.classList.add('border-blue-600', 'text-blue-600');
                    tabDepartment.classList.remove('border-transparent', 'text-slate-500');
                    tabBills.classList.remove('border-blue-600', 'text-blue-600');
                    tabBills.classList.add('border-transparent', 'text-slate-500');
                    departmentContent.classList.remove('hidden');
                    billsContent.classList.add('hidden');
                    loadDepartmentRevenue(); // Load data when clicking Department tab
                }
            }

            if (tabBills) tabBills.addEventListener('click', function() { switchTab('bills'); });
            if (tabDepartment) tabDepartment.addEventListener('click', function() { switchTab('department'); });

            // Department tab parameters
            var currentDeptFilter = 'all'; // 'all', '7days', '30days', 'custom'
            var deptStart = '';
            var deptEnd = '';

            var btnQuickAll = document.getElementById('btnQuickAll');
            var btnQuick7 = document.getElementById('btnQuick7');
            var btnQuick30 = document.getElementById('btnQuick30');
            var deptStartDate = document.getElementById('deptStartDate');
            var deptEndDate = document.getElementById('deptEndDate');
            var btnApplyDeptFilter = document.getElementById('btnApplyDeptFilter');
            var deptRevenueList = document.getElementById('deptRevenueList');
            var deptRangeLabel = document.getElementById('deptRangeLabel');

            function getPastDate(days) {
                var d = new Date();
                d.setDate(d.getDate() - days);
                return formatDate(d);
            }

            function setActiveQuickFilterBtn(activeBtn) {
                [btnQuickAll, btnQuick7, btnQuick30].forEach(function(btn) {
                    if (btn) {
                        btn.classList.remove('bg-white', 'shadow-sm', 'text-slate-800');
                        btn.classList.add('text-slate-500', 'hover:text-[#0a192f]');
                    }
                });
                if (activeBtn) {
                    activeBtn.classList.add('bg-white', 'shadow-sm', 'text-slate-800');
                    activeBtn.classList.remove('text-slate-500', 'hover:text-[#0a192f]');
                }
            }

            if (btnQuickAll) {
                btnQuickAll.addEventListener('click', function() {
                    currentDeptFilter = 'all';
                    deptStart = '';
                    deptEnd = '';
                    deptStartDate.value = '';
                    deptEndDate.value = '';
                    setActiveQuickFilterBtn(btnQuickAll);
                    loadDepartmentRevenue();
                });
            }

            if (btnQuick7) {
                btnQuick7.addEventListener('click', function() {
                    currentDeptFilter = '7days';
                    deptStart = getPastDate(6); // Last 7 days including today (today - 6 to today)
                    deptEnd = formatDate(new Date());
                    deptStartDate.value = deptStart;
                    deptEndDate.value = deptEnd;
                    setActiveQuickFilterBtn(btnQuick7);
                    loadDepartmentRevenue();
                });
            }

            if (btnQuick30) {
                btnQuick30.addEventListener('click', function() {
                    currentDeptFilter = '30days';
                    deptStart = getPastDate(29); // Last 30 days including today
                    deptEnd = formatDate(new Date());
                    deptStartDate.value = deptStart;
                    deptEndDate.value = deptEnd;
                    setActiveQuickFilterBtn(btnQuick30);
                    loadDepartmentRevenue();
                });
            }

            if (btnApplyDeptFilter) {
                btnApplyDeptFilter.addEventListener('click', function() {
                    currentDeptFilter = 'custom';
                    deptStart = deptStartDate.value || '';
                    deptEnd = deptEndDate.value || '';
                    setActiveQuickFilterBtn(null); // Clear quick filter active states
                    loadDepartmentRevenue();
                });
            }

            function loadDepartmentRevenue() {
                deptRevenueList.innerHTML = '<div class="py-10 text-center text-slate-500 text-sm font-semibold">Loading department revenue...</div>';
                
                // Update range label text
                if (currentDeptFilter === 'all') {
                    deptRangeLabel.textContent = 'All Time';
                } else {
                    var sLabel = deptStart ? new Date(deptStart).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '';
                    var eLabel = deptEnd ? new Date(deptEnd).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '';
                    deptRangeLabel.textContent = sLabel + ' - ' + eLabel;
                }

                var url = 'director_revenue.php?action=get_department_revenue&start_date=' + encodeURIComponent(deptStart) + '&end_date=' + encodeURIComponent(deptEnd);
                fetch(url)
                    .then(function(res) { return res.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            renderDepartmentRevenue(data.departments);
                        } else {
                            deptRevenueList.innerHTML = '<div class="py-10 text-center text-red-500 text-sm font-semibold">Error loading data.</div>';
                        }
                    })
                    .catch(function(err) {
                        console.error(err);
                        deptRevenueList.innerHTML = '<div class="py-10 text-center text-red-500 text-sm font-semibold">Network error.</div>';
                    });
            }

            function formatMoney(amount) {
                return 'Rs. ' + parseFloat(amount).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function renderDepartmentRevenue(departments) {
                if (departments.length === 0) {
                    deptRevenueList.innerHTML = '<div class="py-10 text-center text-slate-500 text-sm font-semibold">No revenue recorded in this date range.</div>';
                    return;
                }

                var html = '';
                departments.forEach(function(dept) {
                    var formattedTotal = formatMoney(dept.total_revenue);
                    
                    html += '<div class="py-5 first:pt-0 last:pb-0">';
                    html += '  <div class="flex items-center justify-between cursor-pointer py-2 hover:bg-slate-50/50 rounded-xl px-2 transition-all" onclick="toggleDeptCollapse(' + dept.id + ')">';
                    html += '    <div class="flex items-center gap-3">';
                    html += '      <span class="text-sm font-black text-[#0a192f]">' + escapeHtml(dept.name) + '</span>';
                    html += '      <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">' + dept.specialists.length + ' Specialists</span>';
                    html += '    </div>';
                    html += '    <div class="flex items-center gap-3">';
                    html += '      <span class="text-sm font-black text-[#0a192f]">' + formattedTotal + '</span>';
                    html += '      <svg id="chevron-' + dept.id + '" class="w-4 h-4 text-slate-400 transform transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>';
                    html += '    </div>';
                    html += '  </div>';
                    
                    html += '  <div id="subList-' + dept.id + '" class="pl-4 pr-2 mt-2 space-y-2">';
                    dept.specialists.forEach(function(spec) {
                        var specTotal = formatMoney(spec.revenue);
                        html += '    <div class="flex items-center justify-between py-2 border-b border-slate-50 last:border-0 pl-3">';
                        html += '      <span class="text-xs font-semibold text-slate-600 hover:text-blue-600 hover:underline cursor-pointer flex items-center gap-1.5" onclick="showSpecialistChart(' + spec.id + ', \'' + escapeJs(spec.name) + '\')">';
                        html += '        <svg class="w-3.5 h-3.5 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>';
                        html += '        ' + escapeHtml(spec.name);
                        html += '      </span>';
                        html += '      <span class="text-xs font-black text-slate-700">' + specTotal + '</span>';
                        html += '    </div>';
                    });
                    html += '  </div>';
                    html += '</div>';
                });

                deptRevenueList.innerHTML = html;
            }

            // Global functions for inline onclick handlers (needs window scope)
            window.toggleDeptCollapse = function(deptId) {
                var subList = document.getElementById('subList-' + deptId);
                var chevron = document.getElementById('chevron-' + deptId);
                if (subList) {
                    var isHidden = subList.classList.toggle('hidden');
                    if (chevron) {
                        if (isHidden) {
                            chevron.classList.add('-rotate-90');
                        } else {
                            chevron.classList.remove('-rotate-90');
                        }
                    }
                }
            };

            // Modal and Chart.js integration
            var specialistModal = document.getElementById('specialistModal');
            var modalCard = document.getElementById('modalCard');
            var modalSpecialistName = document.getElementById('modalSpecialistName');
            var modalTotalAttended = document.getElementById('modalTotalAttended');
            var closeModal = document.getElementById('closeModal');
            var myPieChart = null;

            window.showSpecialistChart = function(staffId, staffName) {
                modalSpecialistName.textContent = staffName;
                
                // Show modal overlay
                specialistModal.classList.remove('hidden');
                setTimeout(function() {
                    modalCard.classList.remove('scale-95', 'opacity-0');
                    modalCard.classList.add('scale-100', 'opacity-100');
                }, 10);

                var url = 'director_revenue.php?action=get_specialist_chart&staff_id=' + staffId;
                fetch(url)
                    .then(function(res) { return res.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            var labels = Object.keys(data.counts);
                            var values = Object.values(data.counts);
                            var total = values.reduce(function(a, b) { return a + b; }, 0);
                            
                            modalTotalAttended.textContent = 'Total Attended: ' + total + ' unique patients';

                            // Render pie chart
                            var ctx = document.getElementById('specialistPieChart').getContext('2d');
                            if (myPieChart) {
                                myPieChart.destroy();
                            }
                            
                            myPieChart = new Chart(ctx, {
                                type: 'pie',
                                data: {
                                    labels: labels,
                                    datasets: [{
                                        data: values,
                                        backgroundColor: [
                                            '#3b82f6', // blue-500 (DYES)
                                            '#10b981', // emerald-500 (GETHNAA)
                                            '#8b5cf6', // violet-500 (VIP)
                                            '#94a3b8'  // slate-400 (Regular/Others)
                                        ],
                                        borderWidth: 2,
                                        borderColor: '#ffffff'
                                    }]
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    plugins: {
                                        legend: {
                                            position: 'bottom',
                                            labels: {
                                                boxWidth: 12,
                                                font: {
                                                    size: 11,
                                                    weight: 'bold',
                                                    family: "'Inter', sans-serif"
                                                },
                                                color: '#0a192f'
                                            }
                                        }
                                    }
                                }
                            });
                        }
                    })
                    .catch(function(err) {
                        console.error(err);
                    });
            };

            function hideModal() {
                modalCard.classList.remove('scale-100', 'opacity-100');
                modalCard.classList.add('scale-95', 'opacity-0');
                setTimeout(function() {
                    specialistModal.classList.add('hidden');
                }, 300);
            }

            if (closeModal) closeModal.addEventListener('click', hideModal);
            if (specialistModal) {
                specialistModal.addEventListener('click', function(e) {
                    if (e.target === specialistModal) {
                        hideModal();
                    }
                });
            }

            function escapeHtml(str) {
                if (!str) return '';
                return str.replace(/&/g, '&amp;')
                          .replace(/</g, '&lt;')
                          .replace(/>/g, '&gt;')
                          .replace(/"/g, '&quot;')
                          .replace(/'/g, '&#039;');
            }

            function escapeJs(str) {
                if (!str) return '';
                return str.replace(/\\/g, '\\\\')
                          .replace(/'/g, "\\'")
                          .replace(/"/g, '\\"');
            }

        })();
    </script>
</body>
</html>

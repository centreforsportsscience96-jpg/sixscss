<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/revenue_time_filter.php';
require_once __DIR__ . '/includes/revenue_dashboard_helpers.php';

rbac_require_super_admin_or_director();

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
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
    <title>Revenue - Super Admin | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 999px; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $nav_active = 'revenue'; include __DIR__ . '/includes/super_admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Revenue Analytics';
        $it_header_subtitle = 'Unified date-range view for revenue, GST, and completed billing.';
        $it_header_extra = '<a href="' . rbac_super_admin_area_dashboard_href() . '" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>
        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">

            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 mb-8">
                <div class="xl:col-span-5 bg-white/95 backdrop-blur-2xl border border-white/60 rounded-3xl p-7 md:p-8 shadow-xl shadow-slate-200/50 min-h-[220px] flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest leading-relaxed mb-2">Total Revenue</p>
                            <p class="text-4xl md:text-5xl font-black text-[#0a192f] tracking-tight"><?php echo revenue_fmt_money($current_summary['total_revenue']); ?></p>
                        </div>
                        <span class="inline-flex items-center rounded-full bg-emerald-50 text-emerald-700 px-3 py-1 text-[10px] font-black uppercase tracking-[0.16em]">Primary KPI</span>
                    </div>
                    <p class="text-[11px] font-bold mt-5 <?php echo $revenue_growth !== null && $revenue_growth < 0 ? 'text-red-500' : 'text-emerald-600'; ?>">
                        <?php echo revenue_fmt_growth($revenue_growth); ?>
                    </p>
                </div>

                <div class="xl:col-span-7 grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div class="bg-blue-600 border border-blue-500 rounded-3xl p-7 shadow-xl shadow-blue-200/50 text-white min-h-[220px] flex flex-col justify-between">
                        <div>
                            <p class="text-[10px] text-blue-100 font-black uppercase tracking-widest leading-relaxed mb-2">Revenue From Interns</p>
                            <p class="text-3xl md:text-4xl font-black tracking-tight"><?php echo revenue_fmt_money($current_summary['intern_revenue']); ?></p>
                        </div>
                        <p class="text-[11px] font-bold mt-4"><?php echo revenue_fmt_growth($intern_growth); ?></p>
                    </div>

                    <div class="bg-indigo-600 border border-indigo-500 rounded-3xl p-7 shadow-xl shadow-indigo-200/50 text-white min-h-[220px] flex flex-col justify-between">
                        <div>
                            <p class="text-[10px] text-indigo-100 font-black uppercase tracking-widest leading-relaxed mb-2">Revenue From Athletes</p>
                            <p class="text-3xl md:text-4xl font-black tracking-tight"><?php echo revenue_fmt_money($current_summary['athlete_revenue']); ?></p>
                        </div>
                        <p class="text-[11px] font-bold mt-4"><?php echo revenue_fmt_growth($athlete_growth); ?></p>
                    </div>

                    <div class="bg-amber-500 border border-amber-400 rounded-3xl p-7 shadow-xl shadow-amber-200/50 text-white min-h-[220px] flex flex-col justify-between">
                        <div>
                            <p class="text-[10px] text-amber-50 font-black uppercase tracking-widest leading-relaxed mb-2">Revenue From Visitors</p>
                            <p class="text-3xl md:text-4xl font-black tracking-tight"><?php echo revenue_fmt_money($current_summary['visitor_revenue']); ?></p>
                        </div>
                        <p class="text-[11px] font-bold mt-4"><?php echo revenue_fmt_growth($visitor_growth); ?></p>
                    </div>
                </div>

            </div>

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
    </main>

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

        })();
    </script>
</body>
</html>

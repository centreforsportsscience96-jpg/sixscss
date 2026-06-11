<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_accountant_dashboard();

// Prevent browser caching so database changes are always dynamically shown
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { 
    die("Database Connection Failed."); 
}

$view_month = isset($_GET['m']) ? (int)$_GET['m'] : (int)date('m');
$view_year = isset($_GET['y']) ? (int)$_GET['y'] : (int)date('Y');

// Resolve the payment date column fallback (handles dynamic schema updates)
$hasPaymentDate = $conn->query("SHOW COLUMNS FROM registrations LIKE 'payment_date'")->num_rows > 0;
$dateExpr = $hasPaymentDate ? "COALESCE(`payment_date`, reg_date)" : "reg_date";
$amountExpr = "CAST(NULLIF(REPLACE(TRIM(COALESCE(amount_paid,'')), ',', ''), '') AS DECIMAL(12,2))";

// --- Queries for summary boxes ---
// 1. Intern revenue
$stmt = $conn->prepare("SELECT COALESCE(SUM($amountExpr), 0) AS total FROM registrations WHERE category = 'intern' AND MONTH($dateExpr) = ? AND YEAR($dateExpr) = ?");
$stmt->bind_param("ii", $view_month, $view_year);
$stmt->execute();
$intern_revenue = (float)$stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// 2. Athlete revenue
$stmt = $conn->prepare("SELECT COALESCE(SUM($amountExpr), 0) AS total FROM registrations WHERE category IN ('athlete', 'special_athlete') AND MONTH($dateExpr) = ? AND YEAR($dateExpr) = ?");
$stmt->bind_param("ii", $view_month, $view_year);
$stmt->execute();
$athlete_revenue = (float)$stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// 3. Visitor revenue
$stmt = $conn->prepare("SELECT COALESCE(SUM($amountExpr), 0) AS total FROM registrations WHERE category = 'visitor' AND MONTH($dateExpr) = ? AND YEAR($dateExpr) = ?");
$stmt->bind_param("ii", $view_month, $view_year);
$stmt->execute();
$visitor_revenue = (float)$stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// 4. Overall Grand Total
$grand_total = $intern_revenue + $athlete_revenue + $visitor_revenue;

// --- Query all completed payments for table ---
$stmt = $conn->prepare("
    SELECT id, full_name, category, amount_paid, payment_mode, utr_no, phone, $dateExpr AS transaction_date
    FROM registrations
    WHERE TRIM(COALESCE(amount_paid,'')) != ''
      AND MONTH($dateExpr) = ?
      AND YEAR($dateExpr) = ?
    ORDER BY $dateExpr DESC, id DESC
");
$stmt->bind_param("ii", $view_month, $view_year);
$stmt->execute();
$payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// --- Query total expenditures for summary card ---
$total_expenditure = 0.0;
$stmt = $conn->prepare("SELECT COALESCE(SUM(total_amount), 0) AS total FROM expenditures WHERE MONTH(created_at) = ? AND YEAR(created_at) = ?");
$stmt->bind_param("ii", $view_month, $view_year);
$stmt->execute();
$total_expenditure = (float)$stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// --- Query all expenditures for table ---
$expenditures_list = [];
$stmt = $conn->prepare("
    SELECT id, bill_name, total_amount, created_at
    FROM expenditures
    WHERE MONTH(created_at) = ? AND YEAR(created_at) = ?
    ORDER BY created_at DESC, id DESC
");
$stmt->bind_param("ii", $view_month, $view_year);
$stmt->execute();
$res_exp = $stmt->get_result();
while ($row = $res_exp->fetch_assoc()) {
    $exp_id = (int)$row['id'];
    $items = [];
    $stmt_items = $conn->prepare("SELECT product_name, amount FROM expenditure_items WHERE expenditure_id = ?");
    $stmt_items->bind_param("i", $exp_id);
    $stmt_items->execute();
    $res_items = $stmt_items->get_result();
    while ($item_row = $res_items->fetch_assoc()) {
        $items[] = $item_row;
    }
    $stmt_items->close();
    $row['items'] = $items;
    $expenditures_list[] = $row;
}
$stmt->close();

$conn->close();

function formatCurrency($val) {
    return '₹' . number_format((float)$val, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Accountant Dashboard | Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        
        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php 
    $nav_active = 'dashboard';
    include __DIR__ . '/includes/accountant_sidebar.php'; 
    ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Accountant Dashboard';
        $it_header_subtitle = 'Review and analyze completed payments received from the Front Desk.';
        $it_header_extra = '';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            
            <!-- Summary Metric Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-6 mb-8">
                <!-- Total Collections -->
                <div class="bg-white/95 backdrop-blur-2xl border border-white/60 p-6 rounded-3xl shadow-md flex items-center justify-between">
                    <div>
                        <p class="text-slate-400 text-xs font-black uppercase tracking-wider">Total Collections</p>
                        <p class="text-3xl font-black text-[#005af5] mt-1"><?php echo formatCurrency($grand_total); ?></p>
                        <p class="text-slate-400 text-[10px] font-bold mt-1">Sum of all categories</p>
                    </div>
                    <div class="w-12 h-12 rounded-2xl bg-blue-100 flex items-center justify-center text-blue-600 text-2xl shadow-inner">💰</div>
                </div>

                <!-- Intern Revenue -->
                <div class="bg-white/95 backdrop-blur-2xl border border-white/60 p-6 rounded-3xl shadow-md flex items-center justify-between">
                    <div>
                        <p class="text-slate-400 text-xs font-black uppercase tracking-wider">Intern Revenue</p>
                        <p class="text-3xl font-black text-amber-500 mt-1"><?php echo formatCurrency($intern_revenue); ?></p>
                        <p class="text-slate-400 text-[10px] font-bold mt-1">Internship registrations</p>
                    </div>
                    <div class="w-12 h-12 rounded-2xl bg-amber-50 flex items-center justify-center text-amber-500 text-2xl shadow-inner">🎓</div>
                </div>

                <!-- Athlete Revenue -->
                <div class="bg-white/95 backdrop-blur-2xl border border-white/60 p-6 rounded-3xl shadow-md flex items-center justify-between">
                    <div>
                        <p class="text-slate-400 text-xs font-black uppercase tracking-wider">Athlete Revenue</p>
                        <p class="text-3xl font-black text-emerald-600 mt-1"><?php echo formatCurrency($athlete_revenue); ?></p>
                        <p class="text-slate-400 text-[10px] font-bold mt-1">Session packages & clinical</p>
                    </div>
                    <div class="w-12 h-12 rounded-2xl bg-emerald-50 flex items-center justify-center text-emerald-600 text-2xl shadow-inner">🏃</div>
                </div>

                <!-- Visitor Revenue -->
                <div class="bg-white/95 backdrop-blur-2xl border border-white/60 p-6 rounded-3xl shadow-md flex items-center justify-between">
                    <div>
                        <p class="text-slate-400 text-xs font-black uppercase tracking-wider">Visitor Revenue</p>
                        <p class="text-3xl font-black text-indigo-600 mt-1"><?php echo formatCurrency($visitor_revenue); ?></p>
                        <p class="text-slate-400 text-[10px] font-bold mt-1">Walk-ins & evaluations</p>
                    </div>
                    <div class="w-12 h-12 rounded-2xl bg-indigo-50 flex items-center justify-center text-indigo-600 text-2xl shadow-inner">👤</div>
                </div>

                <!-- Expenditures/Purchases -->
                <div class="bg-white/95 backdrop-blur-2xl border border-white/60 p-6 rounded-3xl shadow-md flex items-center justify-between">
                    <div>
                        <p class="text-slate-400 text-xs font-black uppercase tracking-wider">Expenditures / Purchases</p>
                        <p class="text-3xl font-black text-red-500 mt-1"><?php echo formatCurrency($total_expenditure); ?></p>
                        <p class="text-slate-400 text-[10px] font-bold mt-1">Other bills recorded</p>
                    </div>
                    <div class="w-12 h-12 rounded-2xl bg-red-50 flex items-center justify-center text-red-500 text-2xl shadow-inner">💸</div>
                </div>
            </div>

            <!-- Table and Filters panel -->
            <section class="bg-white/90 backdrop-blur-2xl border border-white/60 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden mb-8">
                <div class="p-6 border-b border-slate-100">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div>
                            <h3 class="text-base font-black text-[#0a192f]">Completed Payments History</h3>
                            <p class="text-xs text-slate-500 font-semibold mt-1">
                                Month Period: <?php echo date('F Y', mktime(0, 0, 0, $view_month, 1, $view_year)); ?> · 
                                <?php echo count($payments); ?> transaction(s) found
                            </p>
                        </div>
                        <div class="flex flex-col sm:flex-row gap-3 items-center w-full lg:w-auto">
                            <!-- Search Bar -->
                            <div class="w-full sm:w-[260px] relative">
                                <input type="search" id="paymentSearch" placeholder="Search by name, code or mode..." class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-4 py-3 text-sm font-semibold text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 transition-all">
                                <span class="absolute left-3.5 top-3.5 text-slate-400">🔍</span>
                            </div>
                            
                            <!-- Month Filters Form -->
                            <form method="get" class="flex items-center gap-3 w-full sm:w-auto">
                                <select name="m" onchange="this.form.submit()" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 transition-all">
                                    <?php
                                    for ($month = 1; $month <= 12; $month++) {
                                        $m_label = date('F', mktime(0, 0, 0, $month, 1));
                                        $sel = ($month === $view_month) ? 'selected' : '';
                                        echo "<option value=\"$month\" $sel>$m_label</option>";
                                    }
                                    ?>
                                </select>
                                <select name="y" onchange="this.form.submit()" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 transition-all">
                                    <?php
                                    $curr_year = (int)date('Y');
                                    for ($year = $curr_year - 2; $year <= $curr_year + 2; $year++) {
                                        $sel = ($year === $view_year) ? 'selected' : '';
                                        echo "<option value=\"$year\" $sel>$year</option>";
                                    }
                                    ?>
                                </select>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Payments Table Container -->
                <div class="overflow-x-auto max-h-[400px] overflow-y-auto custom-scrollbar">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50/80 sticky top-0 z-10">
                            <tr class="text-left border-b border-slate-100">
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Transaction Date</th>
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Name</th>
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Category</th>
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Contact No.</th>
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Amount Paid</th>
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Payment Mode</th>
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">UTR / Reference</th>
                            </tr>
                        </thead>
                        <tbody id="paymentsTableBody" class="divide-y divide-slate-100">
                            <?php if (empty($payments)): ?>
                                <tr>
                                    <td colspan="7" class="px-6 py-12 text-center text-slate-400 font-medium text-sm">
                                        No completed payments found for the selected month.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($payments as $p): 
                                    $cat_label = ucwords(str_replace('_', ' ', $p['category'] ?? ''));
                                ?>
                                    <tr class="payment-row hover:bg-slate-50/70 transition-colors">
                                        <td class="px-6 py-4 text-xs font-semibold text-slate-500 whitespace-nowrap">
                                            <?php echo htmlspecialchars(!empty($p['transaction_date']) ? date('M j, Y g:i A', strtotime($p['transaction_date'])) : '—'); ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm font-bold text-[#0a192f]">
                                            <?php echo htmlspecialchars($p['full_name'] ?? ''); ?>
                                        </td>
                                        <td class="px-6 py-4 text-xs">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full font-bold uppercase tracking-wide text-[10px] <?php 
                                                if (($p['category'] ?? '') === 'intern') {
                                                    echo 'bg-amber-100 text-amber-800';
                                                } elseif (in_array(($p['category'] ?? ''), ['athlete', 'special_athlete'], true)) {
                                                    echo 'bg-emerald-100 text-emerald-800';
                                                } else {
                                                    echo 'bg-indigo-100 text-indigo-800';
                                                }
                                            ?>">
                                                <?php echo htmlspecialchars($cat_label); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-xs font-semibold text-slate-500">
                                            <?php echo htmlspecialchars($p['phone'] ?? '—'); ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm font-black text-emerald-700">
                                            <?php echo formatCurrency($p['amount_paid'] ?? 0); ?>
                                        </td>
                                        <td class="px-6 py-4 text-xs font-semibold text-slate-600">
                                            <?php echo htmlspecialchars($p['payment_mode'] ?? '—'); ?>
                                        </td>
                                        <td class="px-6 py-4 text-xs font-mono text-slate-500">
                                            <?php echo htmlspecialchars($p['utr_no'] ?? '—'); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Expenditures & Purchases History Section -->
            <section class="bg-white/90 backdrop-blur-2xl border border-white/60 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden">
                <div class="p-6 border-b border-slate-100">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-black text-[#0a192f]">Expenditures & Purchases History</h3>
                            <p class="text-xs text-slate-500 font-semibold mt-1">
                                Month Period: <?php echo date('F Y', mktime(0, 0, 0, $view_month, 1, $view_year)); ?> · 
                                <?php echo count($expenditures_list); ?> bill(s) recorded
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Expenditures Table Container -->
                <div class="overflow-x-auto max-h-[300px] overflow-y-auto custom-scrollbar">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50/80 sticky top-0 z-10">
                            <tr class="text-left border-b border-slate-100">
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Date Added</th>
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Bill Name / Description</th>
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Items Breakdown</th>
                                <th class="px-6 py-4 text-[10px] font-black uppercase tracking-[0.18em] text-slate-500">Total Amount</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($expenditures_list)): ?>
                                <tr>
                                    <td colspan="4" class="px-6 py-12 text-center text-slate-400 font-medium text-sm">
                                        No expenditures found for the selected month.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($expenditures_list as $exp): ?>
                                    <tr class="hover:bg-slate-50/70 transition-colors">
                                        <td class="px-6 py-4 text-xs font-semibold text-slate-500 whitespace-nowrap">
                                            <?php echo htmlspecialchars(!empty($exp['created_at']) ? date('M j, Y g:i A', strtotime($exp['created_at'])) : '—'); ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm font-bold text-[#0a192f]">
                                            <?php echo htmlspecialchars($exp['bill_name']); ?>
                                        </td>
                                        <td class="px-6 py-4 text-xs text-slate-600">
                                            <div class="space-y-1">
                                                <?php foreach ($exp['items'] as $item): ?>
                                                    <div>• <?php echo htmlspecialchars($item['product_name']); ?>: <span class="font-semibold text-slate-700"><?php echo formatCurrency($item['amount']); ?></span></div>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 text-sm font-black text-red-600">
                                            <?php echo formatCurrency($exp['total_amount']); ?>
                                        </td>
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
        document.addEventListener('DOMContentLoaded', function() {
            var searchInput = document.getElementById('paymentSearch');
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    var query = (this.value || '').toLowerCase().trim();
                    var rows = document.querySelectorAll('.payment-row');
                    rows.forEach(function(row) {
                        row.style.display = row.textContent.toLowerCase().indexOf(query) !== -1 ? '' : 'none';
                    });
                });
            }
        });
    </script>
</body>
</html>

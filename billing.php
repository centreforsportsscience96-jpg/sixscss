<?php
session_start();

if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Admin';

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// Revenue = sum of amount_paid per category (amount_paid is VARCHAR; cast to numeric for sum)
$intern_revenue = 0;
$athlete_revenue = 0;
$visitor_revenue = 0;

$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(TRIM(COALESCE(amount_paid,'')),'') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE category = 'intern'");
if ($r && $row = $r->fetch_assoc()) $intern_revenue = (float)($row['total'] ?? 0);

$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(TRIM(COALESCE(amount_paid,'')),'') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE category IN ('athlete', 'special_athlete')");
if ($r && $row = $r->fetch_assoc()) $athlete_revenue = (float)($row['total'] ?? 0);

$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(TRIM(COALESCE(amount_paid,'')),'') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE category = 'visitor'");
if ($r && $row = $r->fetch_assoc()) $visitor_revenue = (float)($row['total'] ?? 0);

// Completed bills: has amount_paid set and > 0
$completed_bills = [];
$q_completed = $conn->query("SELECT id, full_name, category, amount_paid, payment_mode, reg_date FROM registrations WHERE TRIM(COALESCE(amount_paid,'')) != '' AND CAST(NULLIF(TRIM(amount_paid),'') AS DECIMAL(10,2)) > 0 ORDER BY reg_date DESC");
if ($q_completed) {
    while ($row = $q_completed->fetch_assoc()) $completed_bills[] = $row;
}

// Pending bills: no amount_paid or zero
$pending_bills = [];
$q_pending = $conn->query("SELECT id, full_name, category, phone, reg_date FROM registrations WHERE (amount_paid IS NULL OR TRIM(COALESCE(amount_paid,'')) = '' OR CAST(NULLIF(TRIM(amount_paid),'') AS DECIMAL(10,2)) = 0) ORDER BY reg_date DESC");
if ($q_pending) {
    while ($row = $q_pending->fetch_assoc()) $pending_bills[] = $row;
}

$conn->close();

function fmtMoney($n) {
    return '₹' . number_format($n, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing - Front Desk | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Centre for Sports Science
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php echo htmlspecialchars($active_role); ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1">
            <a href="admin_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard Hub</a>
            <a href="scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Central Scheduler</a>
            <a href="interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🎓 Interns</a>
            <a href="billing.php" class="block px-4 py-3 bg-green-600/20 border border-green-500/50 text-green-400 rounded-lg font-medium transition">💰 Billing</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">Billing</h1>
                <p class="text-gray-400 text-sm mt-1">Revenue from Interns, Athletes, and Visitors (amount paid).</p>
            </div>
            <a href="admin_dashboard.php" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Revenue from Interns</p>
                        <p class="text-3xl font-bold text-yellow-400 mt-1"><?php echo fmtMoney($intern_revenue); ?></p>
                        <p class="text-gray-500 text-xs mt-1">Amount paid by Interns</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-400 text-2xl">🎓</div>
                </div>
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Revenue from Athletes</p>
                        <p class="text-3xl font-bold text-blue-400 mt-1"><?php echo fmtMoney($athlete_revenue); ?></p>
                        <p class="text-gray-500 text-xs mt-1">Amount paid by Athletes</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-400 text-2xl">🏃</div>
                </div>
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Revenue from Visitors</p>
                        <p class="text-3xl font-bold text-green-400 mt-1"><?php echo fmtMoney($visitor_revenue); ?></p>
                        <p class="text-gray-500 text-xs mt-1">Amount paid by Visitors</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-green-400 text-2xl">👁️</div>
                </div>
            </div>
            <div class="mt-8 bg-gray-800 border border-gray-700 p-6 rounded-2xl">
                <h2 class="text-lg font-bold border-b border-gray-700 pb-2 mb-3">Total Revenue</h2>
                <p class="text-2xl font-bold text-white"><?php echo fmtMoney($intern_revenue + $athlete_revenue + $visitor_revenue); ?></p>
            </div>

            <!-- Completed Bills -->
            <div class="mt-8 bg-gray-800 border border-gray-700 p-6 rounded-2xl">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-700 pb-2 mb-3">
                    <h2 class="text-lg font-bold">Completed Bills</h2>
                    <label class="flex items-center gap-2 text-sm text-gray-400">
                        <span>Filter:</span>
                        <select id="filterCompleted" class="bg-gray-700 border border-gray-600 text-white rounded-lg px-3 py-2 text-sm focus:border-green-500 outline-none">
                            <option value="">All</option>
                            <option value="intern">Interns</option>
                            <option value="athlete">Athletes</option>
                            <option value="visitor">Visitors</option>
                        </select>
                    </label>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="text-gray-400 text-sm border-b border-gray-700">
                                <th class="pb-3 pr-4">Name</th>
                                <th class="pb-3 pr-4">Category</th>
                                <th class="pb-3 pr-4">Amount paid</th>
                                <th class="pb-3 pr-4">Payment mode</th>
                                <th class="pb-3">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (count($completed_bills) === 0) {
                                echo "<tr id=\"completedEmpty\" data-bill-category=\"\"><td colspan='5' class='py-6 text-center text-gray-500'>No completed bills yet.</td></tr>";
                            } else {
                                echo "<tr id=\"completedNoMatch\" class=\"hidden\" data-bill-category=\"\"><td colspan='5' class='py-6 text-center text-gray-500'>No completed bills for this filter.</td></tr>";
                                foreach ($completed_bills as $b) {
                                    $cat = strtolower(trim($b['category'] ?? ''));
                                    $filter_cat = ($cat === 'special_athlete') ? 'athlete' : $cat;
                                    $cat_display = ucwords(str_replace('_', ' ', $b['category'] ?? ''));
                                    $amt = isset($b['amount_paid']) && trim((string)$b['amount_paid']) !== '' ? fmtMoney((float)str_replace(',', '', $b['amount_paid'])) : '—';
                                    $mode = trim($b['payment_mode'] ?? '') ?: '—';
                                    $date = !empty($b['reg_date']) ? date('M j, Y', strtotime($b['reg_date'])) : '—';
                                    echo "<tr class='bill-row completed-row border-b border-gray-700/50 hover:bg-gray-700/30' data-bill-category=\"" . htmlspecialchars($filter_cat) . "\">";
                                    echo "<td class='py-3 pr-4 font-medium text-white'>" . htmlspecialchars($b['full_name'] ?? '') . "</td>";
                                    echo "<td class='py-3 pr-4 text-gray-300'>" . htmlspecialchars($cat_display) . "</td>";
                                    echo "<td class='py-3 pr-4 text-green-400 font-medium'>" . $amt . "</td>";
                                    echo "<td class='py-3 pr-4 text-gray-400'>" . htmlspecialchars($mode) . "</td>";
                                    echo "<td class='py-3 text-gray-400'>" . $date . "</td>";
                                    echo "</tr>";
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pending Bills -->
            <div class="mt-8 bg-gray-800 border border-gray-700 p-6 rounded-2xl">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-700 pb-2 mb-3">
                    <h2 class="text-lg font-bold">Pending Bills</h2>
                    <label class="flex items-center gap-2 text-sm text-gray-400">
                        <span>Filter:</span>
                        <select id="filterPending" class="bg-gray-700 border border-gray-600 text-white rounded-lg px-3 py-2 text-sm focus:border-green-500 outline-none">
                            <option value="">All</option>
                            <option value="intern">Interns</option>
                            <option value="athlete">Athletes</option>
                            <option value="visitor">Visitors</option>
                        </select>
                    </label>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="text-gray-400 text-sm border-b border-gray-700">
                                <th class="pb-3 pr-4">Name</th>
                                <th class="pb-3 pr-4">Category</th>
                                <th class="pb-3 pr-4">Phone</th>
                                <th class="pb-3">Registration date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (count($pending_bills) === 0) {
                                echo "<tr id=\"pendingEmpty\" data-bill-category=\"\"><td colspan='4' class='py-6 text-center text-gray-500'>No pending bills.</td></tr>";
                            } else {
                                echo "<tr id=\"pendingNoMatch\" class=\"hidden\" data-bill-category=\"\"><td colspan='4' class='py-6 text-center text-gray-500'>No pending bills for this filter.</td></tr>";
                                foreach ($pending_bills as $b) {
                                    $cat = strtolower(trim($b['category'] ?? ''));
                                    $filter_cat = ($cat === 'special_athlete') ? 'athlete' : $cat;
                                    $cat_display = ucwords(str_replace('_', ' ', $b['category'] ?? ''));
                                    $date = !empty($b['reg_date']) ? date('M j, Y', strtotime($b['reg_date'])) : '—';
                                    echo "<tr class='bill-row pending-row border-b border-gray-700/50 hover:bg-gray-700/30' data-bill-category=\"" . htmlspecialchars($filter_cat) . "\">";
                                    echo "<td class='py-3 pr-4 font-medium text-white'>" . htmlspecialchars($b['full_name'] ?? '') . "</td>";
                                    echo "<td class='py-3 pr-4 text-gray-300'>" . htmlspecialchars($cat_display) . "</td>";
                                    echo "<td class='py-3 pr-4 text-gray-400'>" . htmlspecialchars($b['phone'] ?? '—') . "</td>";
                                    echo "<td class='py-3 text-gray-400'>" . $date . "</td>";
                                    echo "</tr>";
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
    <script>
    (function() {
        function filterTable(selectId, rowClass, emptyId, noMatchId) {
            var sel = document.getElementById(selectId);
            if (!sel) return;
            var value = (sel.value || '').toLowerCase();
            var rows = document.querySelectorAll('tr.' + rowClass);
            var emptyRow = document.getElementById(emptyId);
            var noMatchRow = document.getElementById(noMatchId);
            var visible = 0;
            rows.forEach(function(tr) {
                var cat = (tr.getAttribute('data-bill-category') || '').toLowerCase();
                var show = !value || cat === value;
                tr.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            if (noMatchRow) {
                noMatchRow.classList.toggle('hidden', visible > 0 || rows.length === 0);
            }
        }
        function initFilters() {
            var completedSel = document.getElementById('filterCompleted');
            var pendingSel = document.getElementById('filterPending');
            if (completedSel) {
                completedSel.addEventListener('change', function() { filterTable('filterCompleted', 'completed-row', 'completedEmpty', 'completedNoMatch'); });
            }
            if (pendingSel) {
                pendingSel.addEventListener('change', function() { filterTable('filterPending', 'pending-row', 'pendingEmpty', 'pendingNoMatch'); });
            }
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initFilters);
        else initFilters();
    })();
    </script>
</body>
</html>

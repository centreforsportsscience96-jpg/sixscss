<?php
require_once __DIR__ . '/includes/session_init.php';

// Prevent browser caching so DB changes are always reflected
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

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

$admin_user_id = (int)($_SESSION['user_id'] ?? 0);
$admin_has_internship_coordinator = false;
if ($admin_user_id > 0) {
    $ap = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $admin_user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
    if ($ap && $ap->num_rows > 0) $admin_has_internship_coordinator = true;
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Billing - Front Desk | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    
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


    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


    
    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden"></div>
<aside id="mobile-sidebar" class="w-64 bg-gray-800 border-r border-gray-700 fixed inset-y-0 left-0 z-50 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col min-h-0 overflow-hidden">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Centre for Sports Science
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php echo htmlspecialchars($active_role); ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <?php if ($admin_has_internship_coordinator): ?>
            <a href="internship_coordinator.php" class="block px-4 py-3 text-amber-400 hover:text-amber-300 hover:bg-amber-600/10 rounded-lg border border-amber-500/40 transition">🎓 Internship Coordinator</a>
            <?php endif; ?>
            <a href="admin_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard Hub</a>
            <a href="admin_attendance.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 My Attendance</a>
            <a href="my_profile.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👤 My Profile</a>
            <a href="central_scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Live Calendar</a>
            <a href="interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🎓 Interns</a>
            <a href="billing.php" class="block px-4 py-3 bg-green-600/20 border border-green-500/50 text-green-400 rounded-lg font-medium transition">💰 Billing</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">

            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-gray-400 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center flex-1">


            <div>
                <h1 class="text-2xl font-bold">Billing</h1>
                <p class="text-gray-400 text-sm mt-1">Revenue from Interns, Athletes, and Visitors (amount paid).</p>
            </div>
            <a href="admin_dashboard.php" class="bg-gray-600 hover:bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased0 text-white px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </div>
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
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-2 text-sm text-gray-400">
                            <span>Search:</span>
                            <input type="text" id="searchCompleted" placeholder="Name, category, amount..." class="bg-gray-700 border border-gray-600 text-white rounded-lg px-3 py-2 text-sm w-48 focus:border-green-500 outline-none placeholder-gray-500">
                        </label>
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
                </div>
                <div class="overflow-x-auto overflow-y-auto max-h-[320px] border border-gray-700/50 rounded-lg">
                    <table class="w-full text-left">
                        <thead class="sticky top-0 bg-gray-800 z-10">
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
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-2 text-sm text-gray-400">
                            <span>Search:</span>
                            <input type="text" id="searchPending" placeholder="Name, category, phone..." class="bg-gray-700 border border-gray-600 text-white rounded-lg px-3 py-2 text-sm w-48 focus:border-green-500 outline-none placeholder-gray-500">
                        </label>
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
                </div>
                <div class="overflow-x-auto overflow-y-auto max-h-[320px] border border-gray-700/50 rounded-lg">
                    <table class="w-full text-left">
                        <thead class="sticky top-0 bg-gray-800 z-10">
                            <tr class="text-gray-400 text-sm border-b border-gray-700">
                                <th class="pb-3 pr-4">Name</th>
                                <th class="pb-3 pr-4">Category</th>
                                <th class="pb-3 pr-4">Phone</th>
                                <th class="pb-3 pr-4">Registration date</th>
                                <th class="pb-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (count($pending_bills) === 0) {
                                echo "<tr id=\"pendingEmpty\" data-bill-category=\"\"><td colspan='5' class='py-6 text-center text-gray-500'>No pending bills.</td></tr>";
                            } else {
                                echo "<tr id=\"pendingNoMatch\" class=\"hidden\" data-bill-category=\"\"><td colspan='5' class='py-6 text-center text-gray-500'>No pending bills for this filter.</td></tr>";
                                foreach ($pending_bills as $b) {
                                    $cat = strtolower(trim($b['category'] ?? ''));
                                    $filter_cat = ($cat === 'special_athlete') ? 'athlete' : $cat;
                                    $cat_display = ucwords(str_replace('_', ' ', $b['category'] ?? ''));
                                    $date = !empty($b['reg_date']) ? date('M j, Y', strtotime($b['reg_date'])) : '—';
                                    $rid = (int)($b['id'] ?? 0);
                                    $pname = htmlspecialchars($b['full_name'] ?? '');
                                    $pphone = htmlspecialchars($b['phone'] ?? '');
                                    echo "<tr class='bill-row pending-row border-b border-gray-700/50 hover:bg-gray-700/30' data-bill-category=\"" . htmlspecialchars($filter_cat) . "\" data-reg-id=\"" . $rid . "\" data-name=\"" . $pname . "\" data-phone=\"" . $pphone . "\">";
                                    echo "<td class='py-3 pr-4 font-medium text-white'>" . $pname . "</td>";
                                    echo "<td class='py-3 pr-4 text-gray-300'>" . htmlspecialchars($cat_display) . "</td>";
                                    echo "<td class='py-3 pr-4 text-gray-400'>" . $pphone . "</td>";
                                    echo "<td class='py-3 pr-4 text-gray-400'>" . $date . "</td>";
                                    echo "<td class='py-3'><div class='flex flex-wrap gap-2'><button type='button' class='billing-pay-btn px-3 py-1.5 bg-green-600 hover:bg-green-500 text-white text-sm rounded-lg border border-green-600 transition' data-reg-id='" . $rid . "' data-name=\"" . htmlspecialchars($b['full_name'] ?? '', ENT_QUOTES) . "\">Pay</button><button type='button' class='billing-invoice-btn px-3 py-1.5 bg-amber-600 hover:bg-amber-500 text-white text-sm rounded-lg border border-amber-600 transition' data-reg-id='" . $rid . "' data-name=\"" . htmlspecialchars($b['full_name'] ?? '', ENT_QUOTES) . "\">Invoice</button></div></td>";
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

    <!-- Payment Receipt / Acknowledgement modal -->
    <div id="paymentReceiptModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" id="paymentReceiptBackdrop"></div>
            <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-lg">
                <div class="p-4 border-b border-gray-700 flex justify-between items-center">
                    <h3 class="text-lg font-bold">Payment Receipt / Acknowledgement</h3>
                    <div class="flex items-center gap-2">
                        <button type="button" id="receiptEditBtn" class="hidden px-3 py-1.5 text-sm bg-gray-600 hover:bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased0 rounded-lg transition">Edit Receipt</button>
                        <button type="button" id="receiptCloseBtn" class="text-gray-400 hover:text-white p-1 rounded">✕</button>
                    </div>
                </div>
                <div id="receiptFormView" class="p-6">
                    <input type="hidden" id="receiptRegId" value="">
                    <p id="receiptRegName" class="text-gray-400 text-sm mb-4"></p>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-400 mb-1">Amount (Rs.)</label>
                            <input type="text" id="receiptAmount" class="w-full bg-gray-700 border border-gray-600 rounded-lg px-3 py-2 text-white" placeholder="e.g. 500" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-400 mb-1">Payment mode</label>
                            <select id="receiptPaymentMode" class="w-full bg-gray-700 border border-gray-600 rounded-lg px-3 py-2 text-white">
                                <option value="Cash">Cash</option>
                                <option value="Online payment">Online payment</option>
                                <option value="Card">Card</option>
                                <option value="UPI">UPI</option>
                                <option value="Auto-Paid">Auto-Paid</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-400 mb-1">UTR / Reference (optional)</label>
                            <input type="text" id="receiptUtr" class="w-full bg-gray-700 border border-gray-600 rounded-lg px-3 py-2 text-white" placeholder="">
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" id="receiptCancelBtn" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Cancel</button>
                        <button type="button" id="receiptCompleteBtn" class="px-4 py-2 rounded-lg bg-green-600 text-white hover:bg-green-500 transition">Complete Payment</button>
                    </div>
                </div>
                <div id="receiptPrintView" class="hidden p-6">
                    <div id="receiptContent" class="bg-white text-black p-6 rounded-lg max-w-md mx-auto" style="font-family: sans-serif;">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <p class="font-bold text-lg">CENTRE FOR SPORTS SCIENCE</p>
                                <p class="text-sm">Sports & Business Solutions Pvt. Ltd.</p>
                                <p class="text-sm">Sri Kanteerava Outdoor Stadium · Bangalore ·</p>
                                <p class="text-sm">+91 97311 28396</p>
                            </div>
                            <div class="text-right">
                                <p class="font-bold">RECEIPT</p>
                                <p id="receiptNo" class="text-sm"></p>
                                <p id="receiptDate" class="text-sm"></p>
                            </div>
                        </div>
                        <div class="border-t border-b border-gray-300 py-3 my-3">
                            <p class="text-sm"><span class="text-gray-600">Received from:</span> <strong id="receiptFrom"></strong></p>
                            <p class="text-sm text-gray-600">ID: <span id="receiptId"></span></p>
                        </div>
                        <div class="flex justify-between items-center py-2">
                            <span class="text-gray-600">Amount:</span>
                            <strong class="text-xl" id="receiptAmountDisplay"></strong>
                        </div>
                        <p class="text-sm text-gray-600">Amount in words: <span id="receiptWords"></span></p>
                        <div class="border border-gray-300 rounded p-3 mt-4">
                            <p class="font-medium text-sm">For</p>
                            <p class="text-sm">Reference: <span id="receiptRef"></span></p>
                            <p class="text-sm">Payment Mode: <span id="receiptModeDisplay"></span></p>
                        </div>
                        <p class="text-center text-sm text-gray-500 mt-4">Digitally Signed</p>
                        <div class="flex justify-between text-xs text-gray-500 mt-6 pt-3 border-t">
                            <span>Computer generated receipt.</span>
                            <span>FOR CENTRE FOR SPORTS SCIENCE</span>
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2 no-print">
                        <button type="button" id="receiptDownloadPrintBtn" class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition">Download / Print</button>
                        <button type="button" id="receiptCloseReceiptBtn" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tax Invoice modal -->
    <div id="taxInvoiceModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" id="taxInvoiceBackdrop"></div>
            <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-4xl max-h-[90vh] overflow-hidden flex flex-col">
                <div class="p-4 border-b border-gray-700 flex justify-between items-center">
                    <h3 class="text-lg font-bold">Tax Invoice</h3>
                    <button type="button" id="taxInvoiceCloseBtn" class="text-gray-400 hover:text-white p-1 rounded">✕</button>
                </div>
                <div class="p-6 overflow-y-auto flex-1">
                    <div id="taxInvoiceContent" class="bg-white text-black p-8 rounded-lg mx-auto" style="font-family: sans-serif; max-width: 700px;">
                        <h2 class="text-center text-xl font-bold mb-6">TAX INVOICE</h2>
                        <div class="grid grid-cols-2 gap-6 mb-6">
                            <div>
                                <p class="font-bold">CENTRE FOR SPORTS SCIENCE</p>
                                <p class="text-sm">Sports Business Solutions Pvt. Ltd.</p>
                                <p class="text-sm">Sri Kanteerava Outdoor Stadium, Bangalore</p>
                                <p class="text-sm">+91 97311 28396</p>
                                <p class="text-sm">GST No.: 29ADZFS3168H1Z6</p>
                            </div>
                            <div class="text-right text-sm">
                                <p>Invoice No. <input type="text" id="invNo" class="border border-gray-300 px-2 py-1 w-48" placeholder="BILL-APT..."></p>
                                <p class="mt-1">Dated <input type="date" id="invDate" class="border border-gray-300 px-2 py-1"></p>
                                <p class="mt-1">Mode/Terms of Payment <input type="text" id="invPaymentMode" class="border border-gray-300 px-2 py-1 w-32" placeholder="Auto-Paid"></p>
                                <p class="mt-1">Reference No. <input type="text" id="invRef" class="border border-gray-300 px-2 py-1 w-40" placeholder="Same as Invoice No."></p>
                            </div>
                        </div>
                        <div class="border border-gray-300 rounded p-3 mb-4">
                            <p class="text-sm font-medium text-gray-600">Billed to</p>
                            <p><input type="text" id="invBilledName" class="border border-gray-300 px-2 py-1 w-full" placeholder="Client Name"></p>
                            <p class="mt-1"><input type="text" id="invBilledAddr" class="border border-gray-300 px-2 py-1 w-full" placeholder="Address"></p>
                        </div>
                        <table class="w-full border-collapse border border-gray-300 text-sm mb-4">
                            <thead>
                                <tr class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased">
                                    <th class="border border-gray-300 p-2">Sl No.</th>
                                    <th class="border border-gray-300 p-2">Description of Services</th>
                                    <th class="border border-gray-300 p-2">HSN/SAC</th>
                                    <th class="border border-gray-300 p-2">Quantity</th>
                                    <th class="border border-gray-300 p-2">Rate</th>
                                    <th class="border border-gray-300 p-2">per</th>
                                    <th class="border border-gray-300 p-2">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="border border-gray-300 p-2">1</td>
                                    <td class="border border-gray-300 p-2"><input type="text" id="invDesc" class="border border-gray-300 px-2 py-1 w-full" value="Physiotherapy / Strength & Conditioning Sessions"></td>
                                    <td class="border border-gray-300 p-2">9993</td>
                                    <td class="border border-gray-300 p-2"><input type="number" id="invQty" class="border border-gray-300 px-2 py-1 w-16" value="1" min="1"></td>
                                    <td class="border border-gray-300 p-2"><input type="number" id="invRate" class="border border-gray-300 px-2 py-1 w-24" value="500" min="0" step="0.01"></td>
                                    <td class="border border-gray-300 p-2">Session</td>
                                    <td class="border border-gray-300 p-2" id="invAmountCell">500.00</td>
                                </tr>
                                <tr class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased">
                                    <td class="border border-gray-300 p-2" colspan="2">CGST @ 5%</td>
                                    <td class="border border-gray-300 p-2" colspan="3">5%</td>
                                    <td class="border border-gray-300 p-2" id="invCgstCell">25.00</td>
                                </tr>
                                <tr class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased">
                                    <td class="border border-gray-300 p-2" colspan="2">SGST @ 5%</td>
                                    <td class="border border-gray-300 p-2" colspan="3">5%</td>
                                    <td class="border border-gray-300 p-2" id="invSgstCell">25.00</td>
                                </tr>
                                <tr class="font-bold">
                                    <td class="border border-gray-300 p-2" colspan="6">Total</td>
                                    <td class="border border-gray-300 p-2" id="invTotalCell">550.00</td>
                                </tr>
                            </tbody>
                        </table>
                        <p class="text-sm mb-4">Amount Chargeable (in words): <strong id="invWords">FIVE HUNDRED FIFTY RUPEES ONLY</strong></p>
                        <table class="w-full border-collapse border border-gray-300 text-sm mb-4">
                            <thead>
                                <tr class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased">
                                    <th class="border border-gray-300 p-2">HSN/SAC</th>
                                    <th class="border border-gray-300 p-2">Taxable Value</th>
                                    <th class="border border-gray-300 p-2">CGST Rate</th>
                                    <th class="border border-gray-300 p-2">CGST Amount</th>
                                    <th class="border border-gray-300 p-2">SGST Rate</th>
                                    <th class="border border-gray-300 p-2">SGST Amount</th>
                                    <th class="border border-gray-300 p-2">Total Tax</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="border border-gray-300 p-2">9993</td>
                                    <td class="border border-gray-300 p-2" id="invTaxableCell">500.00</td>
                                    <td class="border border-gray-300 p-2">5%</td>
                                    <td class="border border-gray-300 p-2" id="invCgstAmountCell">25.00</td>
                                    <td class="border border-gray-300 p-2">5%</td>
                                    <td class="border border-gray-300 p-2" id="invSgstAmountCell">25.00</td>
                                    <td class="border border-gray-300 p-2" id="invTaxTotalCell">50.00</td>
                                </tr>
                            </tbody>
                        </table>
                        <p class="text-sm mb-4">Tax Amount (In words): <strong id="invTaxWords">FIFTY RUPEES ONLY</strong></p>
                        <div class="grid grid-cols-2 gap-4 text-sm">
                            <div>
                                <p class="font-medium">Declaration:</p>
                                <p>We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.</p>
                            </div>
                            <div class="text-right">
                                <p class="font-medium">Company's Bank Details</p>
                                <p>A/c Holder: Six Sports & Business Solutions INC</p>
                                <p>Bank: Canara Bank</p>
                                <p>A/c No.: 0284201007444</p>
                                <p>Branch & IFS Code: CNRB0000444</p>
                            </div>
                        </div>
                        <p class="text-right text-sm mt-6">for CENTRE FOR SPORTS SCIENCE<br>Authorised Signatory</p>
                    </div>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" id="taxInvoicePrintBtn" class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition">Print Invoice</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        function filterTable(selectId, searchInputId, rowClass, emptyId, noMatchId) {
            var sel = document.getElementById(selectId);
            var searchInput = searchInputId ? document.getElementById(searchInputId) : null;
            var catValue = (sel && sel.value ? sel.value : '').toLowerCase();
            var searchStr = (searchInput && searchInput.value ? searchInput.value : '').toLowerCase().trim();
            var rows = document.querySelectorAll('tr.' + rowClass);
            var noMatchRow = document.getElementById(noMatchId);
            var visible = 0;
            rows.forEach(function(tr) {
                var cat = (tr.getAttribute('data-bill-category') || '').toLowerCase();
                var catMatch = !catValue || cat === catValue;
                var rowText = (tr.textContent || '').toLowerCase();
                var searchMatch = !searchStr || rowText.indexOf(searchStr) !== -1;
                var show = catMatch && searchMatch;
                tr.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            if (noMatchRow) {
                noMatchRow.classList.toggle('hidden', visible > 0 || rows.length === 0);
            }
        }
        function initFilters() {
            function runCompleted() { filterTable('filterCompleted', 'searchCompleted', 'completed-row', 'completedEmpty', 'completedNoMatch'); }
            function runPending() { filterTable('filterPending', 'searchPending', 'pending-row', 'pendingEmpty', 'pendingNoMatch'); }
            var completedSel = document.getElementById('filterCompleted');
            var pendingSel = document.getElementById('filterPending');
            var searchCompleted = document.getElementById('searchCompleted');
            var searchPending = document.getElementById('searchPending');
            if (completedSel) completedSel.addEventListener('change', runCompleted);
            if (searchCompleted) searchCompleted.addEventListener('input', runCompleted);
            if (pendingSel) pendingSel.addEventListener('change', runPending);
            if (searchPending) searchPending.addEventListener('input', runPending);
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initFilters);
        else initFilters();

        // --- Payment Receipt modal ---
        function numberToWordsRupees(n) {
            var ones = ['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
            var tens = ['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
            var num = Math.floor(Math.abs(n));
            if (num === 0) return 'Zero';
            function upTo99(x) {
                if (x < 20) return ones[x];
                return (tens[Math.floor(x/10)] + ' ' + ones[x%10]).trim();
            }
            function upTo999(x) {
                if (x < 100) return upTo99(x);
                return (ones[Math.floor(x/100)] + ' Hundred ' + upTo99(x%100)).trim();
            }
            if (num < 1000) return upTo999(num) + ' Rupees Only';
            if (num < 100000) return (upTo999(Math.floor(num/1000)) + ' Thousand ' + upTo999(num%1000)).trim() + ' Rupees Only';
            if (num < 10000000) return (upTo999(Math.floor(num/100000)) + ' Lakh ' + (Math.floor((num%100000)/1000) ? upTo999(Math.floor((num%100000)/1000)) + ' Thousand ' : '') + upTo999(num%1000)).trim() + ' Rupees Only';
            return num + ' Rupees Only';
        }
        var receiptModal = document.getElementById('paymentReceiptModal');
        var receiptFormView = document.getElementById('receiptFormView');
        var receiptPrintView = document.getElementById('receiptPrintView');
        var receiptRegId = document.getElementById('receiptRegId');
        var receiptRegName = document.getElementById('receiptRegName');
        var receiptAmount = document.getElementById('receiptAmount');
        var receiptPaymentMode = document.getElementById('receiptPaymentMode');
        var receiptUtr = document.getElementById('receiptUtr');
        function openReceiptModal(regId, name) {
            receiptRegId.value = regId;
            receiptRegName.textContent = 'Registration: ' + (name || '');
            receiptAmount.value = '';
            receiptPaymentMode.value = 'Cash';
            receiptUtr.value = '';
            receiptFormView.classList.remove('hidden');
            receiptPrintView.classList.add('hidden');
            document.getElementById('receiptEditBtn').classList.add('hidden');
            receiptModal.classList.remove('hidden');
        }
        function showReceiptView(amount, mode, refNo, fromName) {
            var receiptNo = 'BILL-APT' + Date.now() + (Math.random().toString(36).slice(2, 6)).toUpperCase();
            var today = new Date().toISOString().slice(0, 10);
            document.getElementById('receiptNo').textContent = 'Receipt No: ' + receiptNo;
            document.getElementById('receiptDate').textContent = 'Date: ' + today;
            document.getElementById('receiptFrom').textContent = fromName || '';
            document.getElementById('receiptId').textContent = 'CSS' + (receiptRegId.value ? receiptRegId.value : '') + (today.replace(/-/g, '').slice(2));
            document.getElementById('receiptAmountDisplay').textContent = 'Rs. ' + parseFloat(amount).toFixed(2);
            document.getElementById('receiptWords').textContent = numberToWordsRupees(parseFloat(amount));
            document.getElementById('receiptRef').textContent = refNo || receiptNo;
            document.getElementById('receiptModeDisplay').textContent = mode || '—';
            receiptFormView.classList.add('hidden');
            receiptPrintView.classList.remove('hidden');
            document.getElementById('receiptEditBtn').classList.remove('hidden');
        }
        function closeReceiptModal() {
            receiptModal.classList.add('hidden');
            window.location.reload();
        }
        document.querySelectorAll('.billing-pay-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                openReceiptModal(this.getAttribute('data-reg-id'), this.getAttribute('data-name'));
            });
        });
        document.getElementById('receiptCloseBtn').addEventListener('click', closeReceiptModal);
        document.getElementById('paymentReceiptBackdrop').addEventListener('click', closeReceiptModal);
        document.getElementById('receiptCancelBtn').addEventListener('click', closeReceiptModal);
        document.getElementById('receiptCompleteBtn').addEventListener('click', function() {
            var regId = receiptRegId.value;
            var amount = (receiptAmount.value || '').trim();
            var mode = (receiptPaymentMode.value || '').trim() || 'Cash';
            var utr = (receiptUtr.value || '').trim();
            if (!regId || !amount || isNaN(parseFloat(amount))) {
                alert('Please enter a valid amount.');
                return;
            }
            var fd = new FormData();
            fd.append('registration_id', regId);
            fd.append('amount_paid', amount);
            fd.append('payment_mode', mode);
            fd.append('utr_no', utr);
            fetch('process_payment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data && data.ok) {
                        showReceiptView(amount, mode, utr || null, receiptRegName.textContent.replace('Registration: ', ''));
                    } else {
                        alert(data && data.message ? data.message : 'Payment could not be recorded.');
                    }
                })
                .catch(function() { alert('Network error.'); });
        });
        document.getElementById('receiptEditBtn').addEventListener('click', function() {
            receiptPrintView.classList.add('hidden');
            receiptFormView.classList.remove('hidden');
            this.classList.add('hidden');
        });
        document.getElementById('receiptDownloadPrintBtn').addEventListener('click', function() {
            var content = document.getElementById('receiptContent');
            var win = window.open('', '_blank');
            win.document.write('<html><head><title>Receipt</title><style>body{ margin:0; padding:16px; font-family:sans-serif; }
        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style></head><body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>
' + content.innerHTML + '
    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');
            
            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }
                
                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body></html>');
            win.document.close();
            win.focus();
            setTimeout(function() { win.print(); win.close(); }, 300);
        });
        document.getElementById('receiptCloseReceiptBtn').addEventListener('click', closeReceiptModal);

        // --- Tax Invoice modal ---
        var invModal = document.getElementById('taxInvoiceModal');
        var invNo = document.getElementById('invNo');
        var invDate = document.getElementById('invDate');
        var invPaymentMode = document.getElementById('invPaymentMode');
        var invRef = document.getElementById('invRef');
        var invBilledName = document.getElementById('invBilledName');
        var invBilledAddr = document.getElementById('invBilledAddr');
        var invQty = document.getElementById('invQty');
        var invRate = document.getElementById('invRate');
        var invAmountCell = document.getElementById('invAmountCell');
        var invCgstCell = document.getElementById('invCgstCell');
        var invSgstCell = document.getElementById('invSgstCell');
        var invTotalCell = document.getElementById('invTotalCell');
        var invWords = document.getElementById('invWords');
        var invTaxableCell = document.getElementById('invTaxableCell');
        var invCgstAmountCell = document.getElementById('invCgstAmountCell');
        var invSgstAmountCell = document.getElementById('invSgstAmountCell');
        var invTaxTotalCell = document.getElementById('invTaxTotalCell');
        var invTaxWords = document.getElementById('invTaxWords');
        function updateInvoiceTotals() {
            var qty = Math.max(0, parseFloat(invQty.value) || 0);
            var rate = Math.max(0, parseFloat(invRate.value) || 0);
            var amt = Math.round(qty * rate * 100) / 100;
            var cgst = Math.round(amt * 5) / 100;
            var sgst = Math.round(amt * 5) / 100;
            var total = amt + cgst + sgst;
            invAmountCell.textContent = amt.toFixed(2);
            invCgstCell.textContent = cgst.toFixed(2);
            invSgstCell.textContent = sgst.toFixed(2);
            invTotalCell.textContent = total.toFixed(2);
            invTaxableCell.textContent = amt.toFixed(2);
            invCgstAmountCell.textContent = cgst.toFixed(2);
            invSgstAmountCell.textContent = sgst.toFixed(2);
            invTaxTotalCell.textContent = (cgst + sgst).toFixed(2);
            invWords.textContent = numberToWordsRupees(total).toUpperCase();
            invTaxWords.textContent = numberToWordsRupees(cgst + sgst).toUpperCase();
        }
        invQty.addEventListener('input', updateInvoiceTotals);
        invRate.addEventListener('input', updateInvoiceTotals);
        document.querySelectorAll('.billing-invoice-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                invBilledName.value = this.getAttribute('data-name') || '';
                invBilledAddr.value = '';
                invDate.value = new Date().toISOString().slice(0, 10);
                invNo.value = 'BILL-APT' + Date.now();
                invRef.value = invNo.value;
                invPaymentMode.value = 'Auto-Paid';
                invQty.value = '1';
                invRate.value = '500';
                updateInvoiceTotals();
                invModal.classList.remove('hidden');
            });
        });
        document.getElementById('taxInvoiceCloseBtn').addEventListener('click', function() { invModal.classList.add('hidden'); });
        document.getElementById('taxInvoiceBackdrop').addEventListener('click', function() { invModal.classList.add('hidden'); });
        document.getElementById('taxInvoicePrintBtn').addEventListener('click', function() {
            var content = document.getElementById('taxInvoiceContent');
            var win = window.open('', '_blank');
            win.document.write('<html><head><title>Tax Invoice</title><style>body{ margin:0; padding:16px; font-family:sans-serif; } input{border:none; border-bottom:1px solid #ccc; background:transparent;}
        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style></head><body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>
' + content.innerHTML + '
    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');
            
            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }
                
                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body></html>');
            win.document.close();
            win.focus();
            setTimeout(function() { win.print(); win.close(); }, 300);
        });
    })();
    </script>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');
            
            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }
                
                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body>
</html>



<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $conn_check = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_check->connect_error) {
        $p = $conn_check->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) $has_coordinator_permission = true;
        $conn_check->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission) {
    header("Location: " . ($role === 'Admin' ? 'admin_dashboard.php' : 'specialist_dashboard.php'));
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database connection failed."); }

// Ensure certificate_issued exists (Past interns should not count toward batch capacity)
$cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr_cert || $cr_cert->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}

// Table for batch program start date (day 1 for all interns in that batch)
$conn->query("CREATE TABLE IF NOT EXISTS batch_start_dates (
    batch_code VARCHAR(20) PRIMARY KEY,
    start_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Start Batch: set today as day 1 for this batch
$start_batch_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'start_batch') {
    $batch_code = trim($_POST['batch_code'] ?? '');
    if (preg_match('/^[0-9]{3}\/[0-9]{2}\/[0-9]{2}$/', $batch_code)) {
        $today = date('Y-m-d');
        $st = $conn->prepare("INSERT INTO batch_start_dates (batch_code, start_date) VALUES (?, ?) ON DUPLICATE KEY UPDATE start_date = VALUES(start_date)");
        if ($st) {
            $st->bind_param("ss", $batch_code, $today);
            $st->execute();
            $st->close();
            $start_batch_msg = 'Batch ' . htmlspecialchars($batch_code) . ' started. Day 1 for all interns in this batch is ' . date('M j, Y', strtotime($today)) . '.';
        }
    }
}

// Batch link format: 001/MM/YY. Cap 50 per batch; when full, next is 002/MM/YY.
$batch_cap = 50;

$generated_slug = null;
$generated_url = null;
$start_date_display = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_date'])) {
    $start_date = trim($_POST['start_date'] ?? '');
    if ($start_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
        $ts = strtotime($start_date);
        if ($ts !== false) {
            $generated_slug = date('m/y', $ts); // e.g. 03/26
            $base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'ilitmysport.com');
            $path = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
            if ($path === '' || $path === '.') $path = '/';
            else $path .= '/';
            $generated_url = $base . $path . 'register.html?batch=' . rawurlencode($generated_slug);
            $start_date_display = date('F Y', $ts);
        }
    }
}

// List batch link registrations: batches in format 001/MM/YY (3 digits + / + MM/YY)
$batch_counts = [];
$rr = $conn->query("SELECT batch_code, COUNT(*) AS c
                     FROM registrations
                     WHERE category = 'intern'
                       AND COALESCE(certificate_issued, 0) = 0
                       AND batch_code LIKE '___/__/__'
                       AND LENGTH(batch_code) = 9
                     GROUP BY batch_code
                     ORDER BY batch_code");
if ($rr && $rr->num_rows > 0) {
    while ($r = $rr->fetch_assoc()) {
        $batch_counts[$r['batch_code']] = (int)$r['c'];
    }
}

// Batch start dates (for "Start Batch" — day 1 for interns in that batch)
$batch_start_dates = [];
if (!empty($batch_counts)) {
    $codes = array_keys($batch_counts);
    foreach ($codes as $code) {
        $esc = $conn->real_escape_string($code);
        $sd = $conn->query("SELECT start_date FROM batch_start_dates WHERE batch_code = '" . $esc . "' LIMIT 1");
        if ($sd && $sd->num_rows > 0) {
            $row = $sd->fetch_assoc();
            $batch_start_dates[$code] = $row['start_date'];
        }
    }
}

$dashboard_url = ($role === 'Admin') ? 'admin_dashboard.php' : 'specialist_dashboard.php';
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Batch Link | Internship Coordinator</title>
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

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-white border-r border-slate-200 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 transition duration-300 flex flex-col min-h-0">
        <div class="p-6 border-b border-slate-100">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2 text-slate-800">
                <span class="text-amber-500 text-2xl">⚡</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2 font-medium">Internship Coordinator</p>
        </div>
        <nav class="p-4 space-y-2 flex-1 overflow-y-auto w-full">
            <a href="internship_coordinator.php" class="block px-4 py-3 rounded-lg text-sm transition text-slate-600 hover:text-blue-600 hover:bg-blue-50">🎓 Internship Coordinator</a>
            <a href="batch_link.php" class="block px-4 py-3 rounded-lg text-sm transition bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm">🔗 Batch Link</a>
            <a href="internship_assessments.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">📝 Assessments</a>
            <a href="manage_holidays.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">📅 Manage Holidays</a>
            <a href="manage_colleges.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">🏫 College</a>
            <a href="<?php echo htmlspecialchars($dashboard_url); ?>" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">← Back to Dashboard</a>
        </nav>
        <div class="p-4 border-t border-slate-100">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-50 text-red-600 hover:bg-red-600 hover:text-white border border-red-200 rounded-lg transition font-medium text-sm">Logout</a>
        </div>
    </aside>
    <main class="flex-1 flex flex-col h-screen overflow-hidden">
        <header class="bg-white/50 backdrop-blur-md z-10 relative p-6 flex justify-between items-center border-b border-slate-200 shadow-sm">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800">Batch Link</h1>
                    <p class="text-slate-500 text-sm mt-1">Generate and manage registration links for intern batches.</p>
                </div>
            </div>
        </header>
        <div class="flex-1 overflow-auto p-6 bg-slate-50/50">
            <?php if ($start_batch_msg !== ''): ?>
            <div class="mb-4 p-4 bg-green-900/30 border border-green-500/50 text-green-300 rounded-xl"><?php echo $start_batch_msg; ?></div>
            <?php endif; ?>
            <div class="max-w-2xl space-y-6">
                <div class="bg-white border border-slate-200 shadow-sm rounded-2xl p-6">
                    <h2 class="text-lg font-bold text-slate-800 mb-4">Generate batch link</h2>
                    <form method="post" action="batch_link.php" class="space-y-4">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">Batch start date</label>
                            <input type="date" name="start_date" required class="w-full max-w-xs px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none transition-shadow shadow-sm" value="<?php echo htmlspecialchars($_POST['start_date'] ?? date('Y-m-d')); ?>">
                            <p class="text-slate-500 text-xs mt-1 font-medium">Month and year from this date are used for the link (e.g. 001/03/26).</p>
                        </div>
                        <button type="submit" class="px-5 py-2.5 bg-amber-500 hover:bg-amber-600 text-white font-semibold rounded-lg shadow-sm transition-colors">Generate link</button>
                    </form>

                    <?php if ($generated_url !== null): ?>
                    <div class="mt-6 p-5 bg-amber-50 border border-amber-200 rounded-xl shadow-sm">
                        <p class="text-amber-800 font-semibold mb-3">Share this registration link<?php if ($start_date_display): ?> for <?php echo htmlspecialchars($start_date_display); ?><?php endif; ?>:</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="text" id="batchUrl" readonly value="<?php echo htmlspecialchars($generated_url); ?>" class="flex-1 min-w-0 px-3 py-2 bg-white border border-amber-300 rounded-lg text-amber-900 text-sm font-mono shadow-sm focus:outline-none">
                            <button type="button" onclick="copyBatchUrl()" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white font-semibold rounded-lg shadow-sm transition-colors whitespace-nowrap">Copy link</button>
                            <a href="batch_link.php" class="px-4 py-2 bg-white hover:bg-slate-50 text-slate-700 font-semibold rounded-lg transition-colors whitespace-nowrap border border-slate-300 shadow-sm">Remove link</a>
                        </div>
                        <p class="text-amber-700/80 text-xs mt-3 font-medium">Interns registering via this link will be assigned to batch 001/<?php echo htmlspecialchars($generated_slug); ?>. When <?php echo $batch_cap; ?> registrations are reached, the next intern is automatically assigned to 002/<?php echo htmlspecialchars($generated_slug); ?>, and so on.</p>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden">
                    <div class="p-5 border-b border-slate-100 bg-slate-50/50">
                        <h2 class="text-lg font-bold text-slate-800">Batch link usage (by batch code)</h2>
                        <p class="text-slate-500 text-sm mt-1">Interns registered via batch links appear under codes 001/MM/YY, 002/MM/YY, etc. (max <?php echo $batch_cap; ?> per batch). Click &quot;Start Batch&quot; to set Day 1 of the 24-day program for all interns in that batch.</p>
                    </div>
                    <div class="overflow-x-auto w-full custom-scrollbar block">
                        <?php if (!empty($batch_counts)): ?>
                        <table class="w-full text-sm text-left whitespace-nowrap">
                            <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                                <tr>
                                    <th class="p-4">Batch code</th>
                                    <th class="p-4">Registrations</th>
                                    <th class="p-4">Status</th>
                                    <th class="p-4">Start Batch</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($batch_counts as $code => $cnt): 
                                    $batch_started = isset($batch_start_dates[$code]);
                                    $start_date_str = $batch_started ? $batch_start_dates[$code] : '';
                                ?>
                                <tr class="hover:bg-slate-50 transition-colors">
                                    <td class="p-4 font-mono font-semibold text-slate-800 bg-slate-50/50"><?php echo htmlspecialchars($code); ?></td>
                                    <td class="p-4 text-slate-700 font-medium"><?php echo $cnt; ?> / <?php echo $batch_cap; ?></td>
                                    <td class="p-4">
                                        <?php if ($cnt >= $batch_cap): ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-50 text-red-600 border border-red-200">Full</span>
                                        <span class="text-slate-500 text-xs ml-2">next registration will use next batch</span>
                                        <?php else: ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-600 border border-emerald-200">Open</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4">
                                        <?php if ($batch_started): ?>
                                        <span class="text-emerald-600 font-semibold text-xs inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Started <?php echo date('M j, Y', strtotime($start_date_str)); ?></span>
                                        <?php else: ?>
                                        <form method="post" action="batch_link.php" class="inline">
                                            <input type="hidden" name="action" value="start_batch">
                                            <input type="hidden" name="batch_code" value="<?php echo htmlspecialchars($code); ?>">
                                            <button type="submit" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white font-semibold rounded-lg text-xs transition-colors shadow-sm">Start Batch</button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <p class="p-6 text-center text-slate-500">No batch-link registrations yet. Generate a link and share it so interns can register.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <script>
        function copyBatchUrl() {
            var el = document.getElementById('batchUrl');
            if (!el) return;
            el.select();
            el.setSelectionRange(0, 99999);
            try {
                navigator.clipboard.writeText(el.value);
                var btn = document.querySelector('button[onclick="copyBatchUrl()"]');
                if (btn) { var t = btn.textContent; btn.textContent = 'Copied!'; setTimeout(function() { btn.textContent = t; }, 2000); }
            } catch (e) {}
        }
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



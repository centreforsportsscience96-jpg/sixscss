<?php
require_once __DIR__ . '/includes/session_init.php';

// Prevent browser caching so DB changes (e.g. registration date) are always reflected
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

$selected_college = isset($_GET['college']) ? trim($_GET['college']) : '';
$selected_batch = isset($_GET['batch']) ? (int)$_GET['batch'] : null;
if ($selected_batch <= 0) $selected_batch = null;

$colleges = [];
$cr = $conn->query("SELECT DISTINCT college FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND college IS NOT NULL AND TRIM(college) != '' ORDER BY college");
if ($cr && $cr->num_rows > 0) {
    while ($row = $cr->fetch_assoc()) $colleges[] = $row['college'];
}

$base_sql = "SELECT * FROM registrations WHERE category = 'intern'";
$count_sql = "SELECT COUNT(*) FROM registrations WHERE category = 'intern'";
$params = [];
$types = '';
if ($selected_college !== '') {
    $base_sql .= " AND college = ?";
    $count_sql .= " AND college = ?";
    $params[] = $selected_college;
    $types .= 's';
}
if ($selected_batch !== null) {
    $base_sql .= " AND batch_number = ?";
    $count_sql .= " AND batch_number = ?";
    $params[] = $selected_batch;
    $types .= 'i';
}
$base_sql .= " ORDER BY batch_number ASC, reg_date DESC";

if (!empty($params)) {
    $stmt = $conn->prepare($count_sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $intern_count = $stmt->get_result()->fetch_row()[0] ?? 0;
    $stmt->close();
    $stmt = $conn->prepare($base_sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $interns = $stmt->get_result();
    $stmt->close();
} else {
    $intern_count = $conn->query($count_sql)->fetch_row()[0] ?? 0;
    $interns = $conn->query($base_sql);
}

$batch_counts = [];
$batch_res = $conn->query("SELECT batch_number, COUNT(*) AS c FROM registrations WHERE category = 'intern' AND batch_number IS NOT NULL GROUP BY batch_number ORDER BY batch_number");
if ($batch_res) while ($r = $batch_res->fetch_assoc()) $batch_counts[(int)$r['batch_number']] = (int)$r['c'];
$current_batch = $batch_counts ? max(array_keys($batch_counts)) : 0;
$cap_per_batch = 50;

$admin_user_id = (int)($_SESSION['user_id'] ?? 0);
$admin_has_internship_coordinator = false;
if ($admin_user_id > 0) {
    $ap = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $admin_user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
    if ($ap && $ap->num_rows > 0) $admin_has_internship_coordinator = true;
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
    <title>Interns - Front Desk | I Lit My Sport</title>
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
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Centre for Sports Science
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php echo htmlspecialchars($active_role); ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <?php if ($admin_has_internship_coordinator): ?>
            <a href="internship_coordinator.php" class="block px-4 py-3 text-amber-400 hover:text-amber-300 hover:bg-amber-600/10 rounded-lg border border-amber-500/40 transition">🎓 Internship Coordinator</a>
            <?php endif; ?>
            <a href="admin_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">&#127968; Dashboard Hub</a>
            <a href="internal_messages.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">&#128424; Messages &amp; Notifications</a>
            <a href="admin_attendance.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">&#128203; My Attendance</a>
            <a href="my_profile.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">&#128100; My Profile</a>
            <a href="central_scheduler.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">&#128197; Live Calendar</a>
            <a href="interns.php" class="block px-4 py-3 bg-blue-100 text-[#005af5] font-semibold rounded-lg transition">&#127891; Interns</a>
            <a href="billing.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">&#128176; Billing</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]">Interns</h1>
                <p class="text-slate-500 text-sm mt-1">All registrations with category <strong>Intern</strong>.</p>
            </div>
            <a href="admin_dashboard.php" class="bg-white hover:bg-slate-50 text-[#0a192f] border border-slate-200 shadow-sm px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="mb-6 flex flex-wrap items-center gap-4">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 px-6 py-3 rounded-xl">
                    <span class="text-slate-500 text-sm">Total Interns</span>
                    <span class="text-2xl font-bold text-yellow-400 ml-2"><?php echo (int)$intern_count; ?></span>
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 px-6 py-3 rounded-xl">
                    <span class="text-slate-500 text-sm">Current batch</span>
                    <span class="text-2xl font-bold text-[#0a192f] ml-2"><?php echo $current_batch ? 'Batch ' . $current_batch : '—'; ?></span>
                </div>
                <div class="text-slate-500 text-sm">Cap: <?php echo $cap_per_batch; ?> per batch</div>
                <?php if (!empty($batch_counts)): ?>
                <div class="flex flex-wrap gap-2 items-center">
                    <?php if ($selected_batch !== null): ?>
                        <?php
                        $url_all = 'interns.php';
                        if ($selected_college !== '') $url_all .= '?college=' . urlencode($selected_college);
                        ?>
                        <a href="<?php echo htmlspecialchars($url_all); ?>" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-[#0a192f] rounded-lg text-xs font-medium transition border border-slate-200">All batches</a>
                    <?php endif; ?>
                    <?php foreach ($batch_counts as $bn => $cnt): ?>
                        <?php
                        $url = 'interns.php?batch=' . (int)$bn;
                        if ($selected_college !== '') $url .= '&college=' . urlencode($selected_college);
                        $active = ($selected_batch === (int)$bn);
                        ?>
                        <a href="<?php echo htmlspecialchars($url); ?>" class="px-3 py-1.5 rounded-lg text-xs font-medium transition <?php echo $active ? 'bg-[#005af5] text-white border border-blue-500' : 'bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200'; ?>">Batch <?php echo (int)$bn; ?>: <?php echo (int)$cnt; ?>/<?php echo $cap_per_batch; ?></a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-white/50 flex flex-wrap items-center justify-between gap-4">
                    <h2 class="text-lg font-bold text-[#0a192f]">Intern Registrations<?php if ($selected_batch !== null): ?> <span class="text-yellow-400 font-normal">(Batch <?php echo $selected_batch; ?>)</span><?php endif; ?></h2>
                    <div class="flex items-center gap-3 flex-wrap">
                        <?php
                        $export_params = [];
                        if ($selected_college !== '') $export_params['college'] = $selected_college;
                        if ($selected_batch !== null) $export_params['batch'] = $selected_batch;
                        $export_qs = $export_params ? '?' . http_build_query($export_params) : '';
                        ?>
                        <input type="text" id="internNameSearch" placeholder="Search by name or date registered..." class="bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg min-w-[220px] focus:border-[#005af5] outline-none placeholder-slate-400" autocomplete="off">
                        <a href="export_interns_names.php<?php echo $export_qs; ?>" class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-4 py-2 rounded-lg font-medium transition text-sm">📥 Export Excel (Names)</a>
                        <label for="collegeFilter" class="text-slate-500 text-sm">College</label>
                        <select id="collegeFilter" class="bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg min-w-[200px] focus:border-[#005af5] outline-none">
                            <option value="">All colleges</option>
                            <?php foreach ($colleges as $c): ?>
                            <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $selected_college === $c ? 'selected' : ''; ?>><?php echo htmlspecialchars($c); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="overflow-auto max-h-[calc(100vh-20rem)] border border-white/50 rounded-xl">
                    <table class="w-full text-left border-collapse min-w-[900px]">
                        <thead class="sticky top-0 bg-white/90 backdrop-blur-sm z-10 shadow-sm">
                            <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                <th class="p-4 font-medium whitespace-nowrap">Batch</th>
                                <th class="p-4 font-medium whitespace-nowrap">Batch code</th>
                                <th class="p-4 font-medium whitespace-nowrap">Name</th>
                                <th class="p-4 font-medium whitespace-nowrap">Aadhaar</th>
                                <th class="p-4 font-medium whitespace-nowrap">College / Course</th>
                                <th class="p-4 font-medium whitespace-nowrap">Contact</th>
                                <th class="p-4 font-medium whitespace-nowrap">Amount paid</th>
                                <th class="p-4 font-medium whitespace-nowrap">Payment</th>
                                <th class="p-4 font-medium whitespace-nowrap">Photo</th>
                                <th class="p-4 font-medium whitespace-nowrap">NOC</th>
                                <th class="p-4 font-medium whitespace-nowrap">Date Registered</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/50 text-sm">
                            <?php
                            if ($interns && $interns->num_rows > 0) {
                                while ($row = $interns->fetch_assoc()) {
                                    $college = $row['college'] ?? '—';
                                    $course = ($row['course_type'] ?? '') . ($row['degree_year'] ? ' / ' . $row['degree_year'] : '');
                                    $payment = $row['payment_mode'] ?? '—';
                                    if (!empty($row['utr_no']) && ($row['payment_mode'] ?? '') === 'Online payment') {
                                        $payment = 'Online (UTR: ' . htmlspecialchars($row['utr_no']) . ')';
                                    }
                                    $aadhaar = $row['aadhaar_number'] ?? '';
                                    $aadhaar_display = (strlen($aadhaar) === 12) ? ('XXXX XXXX ' . substr($aadhaar, -4)) : '—';
                                    $photo_path = $row['photo_path'] ?? '';
                                    $noc_path = $row['noc_path'] ?? '';
                                    $noc_brought = !empty($row['noc_brought']);
                                    $photo_verified = !empty($row['photo_verified']);
                                    $noc_verified = !empty($row['noc_verified']);
                                    $amount_paid = $row['amount_paid'] ?? '';
                                    $batch_num = isset($row['batch_number']) && $row['batch_number'] !== null && $row['batch_number'] !== '' ? (int)$row['batch_number'] : null;
                                    $adm_initial = strtoupper(substr($row['full_name'] ?? '?', 0, 1));
                                    $adm_avatar = $photo_path
                                        ? "<span class='inline-flex items-center gap-2'><span class='w-10 h-10 rounded-full bg-gray-700 border border-slate-200 overflow-hidden flex-shrink-0 relative inline-flex'><img src='" . htmlspecialchars($photo_path, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-gray-700 flex items-center justify-center text-sm font-bold text-slate-500' style='display:none'>" . htmlspecialchars($adm_initial) . "</span></span>" . htmlspecialchars($row['full_name']) . "</span>"
                                        : "<span class='inline-flex items-center gap-2'><span class='w-10 h-10 rounded-full bg-gray-700 border border-slate-200 flex items-center justify-center text-sm font-bold text-slate-500 flex-shrink-0'>" . htmlspecialchars($adm_initial) . "</span>" . htmlspecialchars($row['full_name']) . "</span>";
                                    $reg_date_display = isset($row['reg_date']) ? date('M j, Y g:i A', strtotime($row['reg_date'])) : '';
                                    $reg_date_raw = isset($row['reg_date']) ? date('Y-m-d', strtotime($row['reg_date'])) : '';
                                    $search_text = strtolower(($row['full_name'] ?? '') . ' ' . $reg_date_display . ' ' . $reg_date_raw);
                                    echo "<tr class='hover:bg-slate-50 transition intern-row' data-search='" . htmlspecialchars($search_text, ENT_QUOTES) . "'>";
                                    echo "<td class='p-4 font-medium text-white'>" . ($batch_num ? 'Batch ' . $batch_num : '—') . "</td>";
                                    echo "<td class='p-4 font-mono text-yellow-400'>" . htmlspecialchars($row['batch_code'] ?? '—') . "</td>";
                                    echo "<td class='p-4 font-bold'><a href='view_profile.php?id=" . (int)$row['id'] . "' class='block text-white hover:text-blue-400 transition'>" . $adm_avatar . "</a></td>";
                                    echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($aadhaar_display) . "</td>";
                                    echo "<td class='p-4 text-slate-600'>" . htmlspecialchars($college) . "<br><span class='text-slate-500 text-xs'>" . htmlspecialchars($course) . "</span></td>";
                                    echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($row['phone']) . "<br><span class='text-xs'>" . htmlspecialchars($row['email']) . "</span></td>";
                                    echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($amount_paid ?: '—') . "</td>";
                                    echo "<td class='p-4 text-slate-500'>" . $payment . "</td>";
                                    echo "<td class='p-4'>" . ($photo_path ? "<a href='" . htmlspecialchars($photo_path) . "' target='_blank' class='text-blue-400 hover:underline'>View</a>" : "—") . ($photo_verified ? " <span class='text-green-400 text-xs'>Verified</span>" : "") . "</td>";
                                    echo "<td class='p-4'>" . ($noc_path ? "<a href='" . htmlspecialchars($noc_path) . "' target='_blank' class='text-blue-400 hover:underline'>View</a>" : ($noc_brought ? 'Brought along' : '—')) . ($noc_verified ? " <span class='text-green-400 text-xs'>Received</span>" : "") . "</td>";
                                    echo "<td class='p-4 text-slate-500'>" . ($reg_date_display ?: '—') . "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='11' class='p-8 text-center text-slate-500'>No intern registrations yet.</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
<script>
document.getElementById('collegeFilter').addEventListener('change', function() {
    var val = this.value;
    window.location = val ? ('interns.php?college=' + encodeURIComponent(val)) : 'interns.php';
});
(function() {
    var searchEl = document.getElementById('internNameSearch');
    var rows = document.querySelectorAll('.intern-row');
    if (!searchEl || !rows.length) return;
    searchEl.addEventListener('input', function() {
        var q = (this.value || '').trim().toLowerCase();
        rows.forEach(function(tr) {
            var text = (tr.getAttribute('data-search') || '');
            tr.style.display = (q === '' || text.indexOf(q) !== -1) ? '' : 'none';
        });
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
<?php if (isset($conn)) $conn->close(); ?>


